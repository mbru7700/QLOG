<?php
/**
 * fetch_actions_sans_mise_en_oeuvre.php
 * Endpoint AJAX (TOUS LES USERS) - PAC acceptés mais dont la mise en oeuvre
 * n'a pas encore démarré.
 *
 * Critères :
 *   - acceptation_pac = 'Oui'
 *   - date_mise_en_oeuvre vide / '0000-00-00' / NULL  (pas encore démarrée)
 *
 * Filtrage par profil :
 *   - Admin        : tous les PAC
 *   - Consultant   : PAC des processus de sa direction (codedirec)
 *   - PowerUser    : PAC de son service (codeserv)
 *   - autre        : aucun accès
 *
 * Paramètres GET :
 *   - count_only=1  -> retourne seulement { count } (polling du badge)
 *   - (aucun)       -> retourne { success, count, data:[] }
 *
 * Sécurité OWASP : session vérifiée sans redirection, requêtes préparées PDO
 *                  (paramètres bindés), permissions serveur, sortie JSON stricte.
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
$codedirec   = isset($_SESSION['codedirec'])? $_SESSION['codedirec']: '';

$isAdmin      = ($userProfile === 'Administrateur' || $codeserv == 8);
$isConsultant = ($userProfile === 'Consultant');
$isPowerUser  = ($userProfile === 'Utilisateur_Power');

// Clause commune : les 2 critères "accepté sans mise en oeuvre"
$whereBase = "pac.acceptation_pac = 'Oui'
              AND (pac.date_mise_en_oeuvre IS NULL
                   OR pac.date_mise_en_oeuvre = '0000-00-00'
                   OR pac.date_mise_en_oeuvre = '')
              AND (pac.statut IS NULL OR pac.statut NOT IN ('Annulé','Suspendue'))";

// Restriction par profil (paramètre bindé)
$permWhere = '';
$permParams = [];
if ($isConsultant) {
    $permWhere = " AND d.codedirec = ?";
    $permParams[] = $codedirec;
} elseif ($isPowerUser) {
    $permWhere = " AND ps.codeserv = ?";
    $permParams[] = $codeserv;
} elseif (!$isAdmin) {
    $permWhere = " AND 1=0";
}

$joins = "LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
          LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
          LEFT JOIN direction_anac d ON d.codedirec = s.codedirec";

// Mode compteur seul (polling du badge)
if (isset($_GET['count_only']) && $_GET['count_only'] == '1') {
    $sql = "SELECT COUNT(*) FROM plan_amelioration_continu_smq pac $joins WHERE $whereBase $permWhere";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($permParams);
    echo json_encode(['success' => true, 'count' => (int)$stmt->fetchColumn()]);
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
                pac.acceptation_pac,
                pac.date_mise_en_oeuvre,
                pac.statut,
                pac.date_fin_prevue,
                DATE_FORMAT(pac.date_fin_prevue, '%d/%m/%Y') AS date_fin_prevue_fmt,
                ps.nomprocessus,
                ps.codeprocessus,
                ra.responsable
            FROM plan_amelioration_continu_smq pac
            LEFT JOIN origine_source_smq os ON os.idorigine_source = pac.idorigine_source
            LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
            LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
            LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
            LEFT JOIN responsable_action_smq ra ON ra.idresponsable = pac.idresponsable
            WHERE $whereBase $permWhere
            ORDER BY pac.idpac DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($permParams);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'count'   => count($data),
        'data'    => $data
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur SQL : ' . $e->getMessage(), 'count' => 0]);
}