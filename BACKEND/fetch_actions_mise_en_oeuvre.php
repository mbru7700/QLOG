<?php
/**
 * fetch_actions_mise_en_oeuvre.php
 * Endpoint AJAX (Admin uniquement) - Actions mises en oeuvre par les pilotes
 * en attente de suivi/cloture.
 *
 * Criteres :
 *   - acceptation_pac = 'Oui'
 *   - ref_preuves_mise_en_oeuvre non NULL et non vide (le user a saisi une reference de preuve)
 *   - ref_preuve_dispo_server non NULL et non vide
 *   - statut NOT IN ('Terminé','Clôturé')  (ou statut NULL)
 *
 * Tant que l'action n'est pas Terminee/Cloturee, elle reste dans la liste.
 *
 * Parametres GET :
 *   - count_only=1  -> retourne seulement { count } (pour le polling du badge)
 *   - (aucun)       -> retourne { success, data:[], count }
 *
 * IMPORTANT : pas de require identifier.php (evite la redirection HTML qui casse le JSON).
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Verification session (sans redirection)
if (!isset($_SESSION['numat']) || empty($_SESSION['numat'])) {
    echo json_encode(['success' => false, 'message' => 'Session expirée.']);
    exit;
}

$userProfile = isset($_SESSION['profil'])   ? $_SESSION['profil']   : '';
$codeserv    = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8);

// Reserve aux admins (le push cible les admins)
if (!$isAdmin) {
    echo json_encode(['success' => false, 'message' => 'Accès réservé aux administrateurs.', 'count' => 0]);
    exit;
}

// Clause commune : les 4 criteres de "mise en oeuvre en attente de suivi"
$whereMEO = "pac.acceptation_pac = 'Oui'
             AND pac.ref_preuves_mise_en_oeuvre IS NOT NULL AND pac.ref_preuves_mise_en_oeuvre != ''
             AND pac.ref_preuve_dispo_server IS NOT NULL AND pac.ref_preuve_dispo_server != ''
             AND (pac.statut IS NULL OR pac.statut NOT IN ('Terminé','Clôturé','Annulé','Suspendue'))";

// Mode compteur seul (pour le polling du badge)
if (isset($_GET['count_only']) && $_GET['count_only'] == '1') {
    $cnt = (int)$pdo->query("SELECT COUNT(*) FROM plan_amelioration_continu_smq pac WHERE $whereMEO")->fetchColumn();
    echo json_encode(['success' => true, 'count' => $cnt]);
    exit;
}

// Mode liste complete
try {
    $sql = "SELECT
                pac.idpac,
                os.code_source,
                CONCAT(COALESCE(os.code_source,'?'), LPAD(pac.idpac,4,'0')) AS ref_pac,
                pac.description_constat,
                pac.actions_correctives,
                pac.nature_constat,
                pac.ref_preuves_mise_en_oeuvre,
                pac.ref_preuve_dispo_server,
                pac.statut,
                pac.date_fin_prevue,
                DATE_FORMAT(pac.date_fin_prevue, '%d/%m/%Y') AS date_fin_prevue_fmt,
                pac.date_mise_en_oeuvre,
                ps.nomprocessus,
                ps.codeprocessus,
                ra.responsable
            FROM plan_amelioration_continu_smq pac
            LEFT JOIN origine_source_smq os ON os.idorigine_source = pac.idorigine_source
            LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
            LEFT JOIN responsable_action_smq ra ON ra.idresponsable = pac.idresponsable
            WHERE $whereMEO
            ORDER BY pac.date_mise_en_oeuvre DESC, pac.idpac DESC";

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