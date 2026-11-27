<?php
/**
 * fetch_actions_evaluation_efficacite.php
 * Endpoint AJAX (Admin uniquement) - Actions Terminées dont l'efficacité
 * doit être évaluée (avant clôture finale).
 *
 * Critères :
 *   - action_efficace non NULL et non vide
 *   - nouveaux_risques_opportunites non NULL et non vide
 *   - date_verification_efficacite vide / '0000-00-00' / NULL (pas encore vérifiée)
 *   - statut = 'Terminé'
 *
 * Dès que date_verification_efficacite est renseignée, le PAC passe Clôturé
 * et disparaît de cette liste.
 *
 * Paramètres GET :
 *   - count_only=1  -> retourne seulement { count } (polling du badge)
 *   - (aucun)       -> retourne { success, count, data:[] }
 *
 * Sécurité OWASP : session vérifiée, requêtes préparées PDO, sortie JSON,
 *                  accès réservé aux admins, pas d'echo de données brutes non filtrées.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Vérification session (sans redirection HTML pour ne pas casser le JSON)
if (!isset($_SESSION['numat']) || empty($_SESSION['numat'])) {
    echo json_encode(['success' => false, 'message' => 'Session expirée.', 'count' => 0]);
    exit;
}

$userProfile = isset($_SESSION['profil'])   ? $_SESSION['profil']   : '';
$codeserv    = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8);

// Accès réservé aux admins
if (!$isAdmin) {
    echo json_encode(['success' => false, 'message' => 'Accès réservé aux administrateurs.', 'count' => 0]);
    exit;
}

// Clause commune : les 4 critères d'"évaluation d'efficacité à réaliser"
$whereEval = "pac.action_efficace IS NOT NULL AND pac.action_efficace != ''
              AND pac.nouveaux_risques_opportunites IS NOT NULL AND pac.nouveaux_risques_opportunites != ''
              AND (pac.date_verification_efficacite IS NULL
                   OR pac.date_verification_efficacite = '0000-00-00'
                   OR pac.date_verification_efficacite = '')
              AND pac.statut = 'Terminé'";

// Mode compteur seul (polling)
if (isset($_GET['count_only']) && $_GET['count_only'] == '1') {
    $cnt = (int)$pdo->query("SELECT COUNT(*) FROM plan_amelioration_continu_smq pac WHERE $whereEval")->fetchColumn();
    echo json_encode(['success' => true, 'count' => $cnt]);
    exit;
}

// Mode liste complète
try {
    $sql = "SELECT
                pac.idpac,
                os.code_source,
                CONCAT(COALESCE(os.code_source,'?'), LPAD(pac.idpac,4,'0')) AS ref_pac,
                pac.description_constat,
                pac.actions_correctives,
                pac.nature_constat,
                pac.action_efficace,
                pac.nouveaux_risques_opportunites,
                pac.date_verification_efficacite,
                pac.date_mise_en_oeuvre,
                DATE_FORMAT(pac.date_mise_en_oeuvre, '%d/%m/%Y') AS date_mise_en_oeuvre_fmt,
                pac.statut,
                pac.date_fin_prevue,
                DATE_FORMAT(pac.date_fin_prevue, '%d/%m/%Y') AS date_fin_prevue_fmt,
                ps.nomprocessus,
                ps.codeprocessus,
                ra.responsable
            FROM plan_amelioration_continu_smq pac
            LEFT JOIN origine_source_smq os ON os.idorigine_source = pac.idorigine_source
            LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
            LEFT JOIN responsable_action_smq ra ON ra.idresponsable = pac.idresponsable
            WHERE $whereEval
            ORDER BY pac.idpac DESC";

    $stmt = $pdo->query($sql);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'count'   => count($data),
        'data'    => $data
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur SQL : ' . $e->getMessage(), 'count' => 0]);
}