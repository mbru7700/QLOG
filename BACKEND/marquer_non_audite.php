<?php
/**
 * marquer_non_audite.php
 * -----------------------------------------------------------------------------
 * Endpoint AJAX : déclarer une répartition comme "Audit réalisé : NON".
 * Crée une fiche de synthèse minimale marquée NON_REALISE avec le motif,
 * sans constatation, et marque la répartition comme saisie (fiche_synthez_saisie='Oui').
 * Le compteur X/Y progresse alors vers X/X : le rapport global devient générable.
 *
 * Sécurité OWASP Top 10 :
 *   A01 Contrôle d'accès  : fs_require_auth (session authentifiée)
 *   A01 CSRF              : fs_csrf_validate (POST csrf_token ou en-tête X-CSRF-Token)
 *   A01 IDOR              : la répartition doit appartenir au plan fourni
 *   A03 Injection SQL     : PDO + requêtes préparées uniquement
 *   A04 Validation        : fs_valid_id (INT ZEROFILL), motif obligatoire et borné
 *   A05 Config            : display_errors OFF, log_errors ON, réponse JSON générique
 */

require_once('login-form/identifier.php');                 // session + auth (en premier)
require_once(__DIR__ . '/security_fiche_synthese.php');    // CSRF, helpers, en-têtes
require("../param_connexion_bdd/connexiondb.php");

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: application/json; charset=utf-8');

// A01/A07 : authentification obligatoire (réponse JSON)
fs_require_auth(true);

// Méthode
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée.']);
    exit;
}

// A01 : CSRF
fs_csrf_validate(true);

// A04 : validation des entrées
$idplan = fs_valid_id($_POST['idplan_audit_interne'] ?? '');
$idrep  = fs_valid_id($_POST['idrepartition_plan_audit'] ?? '');
$motif  = trim((string)($_POST['motif_non_audit'] ?? ''));

if ($idplan === false || $idrep === false) {
    echo json_encode(['success' => false, 'message' => 'Identifiants de plan / répartition invalides.']);
    exit;
}
if ($motif === '') {
    echo json_encode(['success' => false, 'message' => 'Le motif du non-audit est obligatoire.']);
    exit;
}
if (mb_strlen($motif) > 1000) {
    $motif = mb_substr($motif, 0, 1000);
}

try {
    $pdo->beginTransaction();

    // A01 (IDOR) : la répartition doit exister ET appartenir au plan.
    // On récupère aussi date/heures (colonnes NOT NULL de la fiche).
    $stmt_check = $pdo->prepare(
        "SELECT `date`, heure_debut, heure_fin
         FROM plan_audit_interne_repartition_smq
         WHERE idreparation_plan_audit = ? AND idplan_audit_interne = ?
         FOR UPDATE"
    );
    $stmt_check->execute([$idrep, $idplan]);
    $rep = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if (!$rep) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Répartition introuvable pour ce plan.']);
        exit;
    }

    // Anti-doublon : une seule fiche par répartition
    $stmt_dup = $pdo->prepare(
        "SELECT COUNT(*) FROM fiche_synthese_audit_smq WHERE idreparation_plan_audit = ?"
    );
    $stmt_dup->execute([$idrep]);
    if ((int)$stmt_dup->fetchColumn() > 0) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Une fiche existe déjà pour cette répartition.']);
        exit;
    }

    // numat de l'utilisateur (colonne INT ZEROFILL NOT NULL) : 0 si absent/non numérique
    $numat_raw = (string)($_SESSION['numat'] ?? '');
    $numat = ctype_digit($numat_raw) ? (int)$numat_raw : 0;

    $datesaizi = date('Y-m-d H:i:s');

    // Fiche minimale NON_REALISE : aucune constatation, date/heures reprises de la répartition
    $sql = "INSERT INTO fiche_synthese_audit_smq (
                idplan_audit_interne, idreparation_plan_audit, numat, datesaizi,
                date_realisation_audit, heure_debut_reali_audit, heure_fin_reali_audit,
                nbre_pf, nbre_pa, nbre_ps, nbre_nc,
                statut_audit, motif_non_audit, pac_valide
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, 0, 'NON_REALISE', ?, '')";
    $stmt_ins = $pdo->prepare($sql);
    $stmt_ins->execute([
        $idplan,
        $idrep,
        $numat,
        $datesaizi,
        $rep['date'],
        $rep['heure_debut'],
        $rep['heure_fin'],
        $motif
    ]);

    // Drapeau de la répartition : comptabilisée comme traitée
    $pdo->prepare(
        "UPDATE plan_audit_interne_repartition_smq
         SET fiche_synthez_saisie = 'Oui'
         WHERE idreparation_plan_audit = ?"
    )->execute([$idrep]);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Processus marqué « Non audité ». La fiche est comptabilisée.'
    ]);
    exit;

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('marquer_non_audite: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => "Erreur serveur lors de l'enregistrement."]);
    exit;
}
?>