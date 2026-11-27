<?php
/**
 * valider_pac_fiche.php
 * Validation par le comité : alimente le PAC (plan_amelioration_continu_smq)
 * à partir des constats PA / PS / NC d'une fiche de synthèse.
 * Déclenché sur action explicite (bouton), jamais automatiquement.
 * Idempotent : une fiche déjà validée ne peut pas être réinjectée.
 * Sécurité OWASP : authentification + rôle Administrateur (comité) + CSRF + PDO préparé.
 */
ob_start(); // tampon : garde un JSON propre même si identifier.php émet une sortie
require_once(__DIR__ . '/login-form/identifier.php');   // session applicative réelle
require_once(__DIR__ . '/security_fiche_synthese.php'); // CSRF + helpers (session déjà active)
require(__DIR__ . "/../param_connexion_bdd/connexiondb.php");
if (ob_get_level() > 0) { ob_end_clean(); }

header('Content-Type: application/json; charset=utf-8');

// A01/A07 : réservé au comité (profil Administrateur OU service codeserv == 8)
fs_require_auth(true);
$estComite = (($_SESSION['user_profile'] ?? '') === 'Administrateur') || (($_SESSION['codeserv'] ?? null) == 8);
if (!$estComite) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Action réservée au comité.']);
    exit;
}
// A01 CSRF
fs_csrf_validate(true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée.']);
    exit;
}

// Validation de l'identifiant (ctype_digit : accepte les zéros en tête, INT ZEROFILL)
$raw_idfiche = (string)($_POST['idfichesynthese'] ?? '');
if ($raw_idfiche === '' || !ctype_digit($raw_idfiche) || (int)$raw_idfiche <= 0) {
    echo json_encode(['success' => false, 'message' => 'Identifiant de fiche invalide.']);
    exit;
}
$idfichesynthese = (int)$raw_idfiche;

try {
    $pdo->beginTransaction();

    // 1. Charger la fiche (verrou de ligne pour éviter une double validation concurrente)
    $stmt_fiche = $pdo->prepare(
        "SELECT idplan_audit_interne, idreparation_plan_audit, numat, pac_valide
         FROM fiche_synthese_audit_smq
         WHERE idfichesynthese = ? FOR UPDATE"
    );
    $stmt_fiche->execute([$idfichesynthese]);
    $fiche = $stmt_fiche->fetch(PDO::FETCH_ASSOC);

    if (!$fiche) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Fiche non trouvée.']);
        exit;
    }

    // 2. Anti-doublon : déjà transmise au PAC
    if (($fiche['pac_valide'] ?? '') === 'Oui') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Cette fiche a déjà été transmise au PAC.']);
        exit;
    }

    $numat = $fiche['numat'];

    // 3. Processus concerné (via la répartition liée à la fiche)
    $idprocessus = null;
    if (!empty($fiche['idreparation_plan_audit'])) {
        $stmt_proc = $pdo->prepare(
            "SELECT idprocessus FROM plan_audit_interne_repartition_smq
             WHERE idreparation_plan_audit = ?"
        );
        $stmt_proc->execute([$fiche['idreparation_plan_audit']]);
        $idprocessus = $stmt_proc->fetchColumn();
        if ($idprocessus === false) { $idprocessus = null; }
    }

    // 4. Lire les constats PA / PS / NC de la fiche
    $stmt_det = $pdo->prepare(
        "SELECT typeconstant, saisir_ps, saisir_nc, nouvo_risque_nc
         FROM fiche_synthese_audit_saisir_bilan_smq
         WHERE idfichesynthese = ? AND typeconstant IN ('PA','PS','NC')"
    );
    $stmt_det->execute([$idfichesynthese]);
    $constats = $stmt_det->fetchAll(PDO::FETCH_ASSOC);

    $datesaizi = date('Y-m-d H:i:s'); // heure locale (fuseau fixé dans le helper)
    $inseres = 0;

    $sql_pac = "INSERT INTO plan_amelioration_continu_smq
        (idfichesynthese, description_constat, nature_constat, idorigine_source, idprocessus,
         statut, numat, datesaizi, nouveaux_risques_opportunites, nouvo_risque)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt_pac = $pdo->prepare($sql_pac);

    foreach ($constats as $c) {
        $type = $c['typeconstant'];
        // PA et PS sont stockés dans saisir_ps ; NC dans saisir_nc
        $description = ($type === 'NC') ? trim($c['saisir_nc']) : trim($c['saisir_ps']);
        if ($description === '') { continue; }

        $nouveaux = ($type === 'NC') ? ($c['nouvo_risque_nc'] ?? '') : '';
        $nouvo_risque_flag = ($type === 'NC' && trim((string)($c['nouvo_risque_nc'] ?? '')) !== '') ? 'Oui' : 'Non';

        $stmt_pac->execute([
            $idfichesynthese,
            $description,
            $type,            // nature_constat : PA / PS / NC
            '0004',           // idorigine_source (audit interne)
            $idprocessus,
            'Ouvert',
            $numat,
            $datesaizi,
            $nouveaux,
            $nouvo_risque_flag
        ]);
        $inseres++;
    }

    // 5. Marquer la fiche comme transmise
    $stmt_flag = $pdo->prepare(
        "UPDATE fiche_synthese_audit_smq SET pac_valide = 'Oui' WHERE idfichesynthese = ?"
    );
    $stmt_flag->execute([$idfichesynthese]);

    $pdo->commit();

    echo json_encode([
        'success'  => true,
        'inserted' => $inseres,
        'message'  => $inseres . ' constat(s) transmis au PAC avec succès.'
    ]);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('valider_pac_fiche: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erreur serveur lors de la validation du PAC.']);
}
?>