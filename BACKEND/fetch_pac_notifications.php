<?php
/**
 * fetch_pac_notifications.php
 * Endpoint AJAX — récupère les PAC acceptés ou avec preuves MEO pour une date donnée
 * Paramètre POST : date au format JJ-MM-AAAA (ex: 31-03-2026)
 * Retourne JSON : { success, data:[], count }
 *
 * CORRECTION : pas de require identifier.php (cause redirection HTML qui casse JSON AJAX)
 *              on gère la session manuellement
 *              + UPPER() sur acceptation_pac pour gérer 'OUI' et 'Oui'
 *              + Prise en compte des profils Consultant et Utilisateur_Power
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json; charset=utf-8');

// Vérification de la session (sans redirection)
if (!isset($_SESSION['numat']) || empty($_SESSION['numat'])) {
    echo json_encode(['success' => false, 'message' => 'Session expirée. Veuillez vous reconnecter.']);
    exit;
}

$userProfile = isset($_SESSION['profil'])   ? $_SESSION['profil']   : '';
$codeserv    = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$codedirec   = isset($_SESSION['codedirec'])? $_SESSION['codedirec']: '';

// Définir les niveaux d'accès
$isAdmin      = ($userProfile === 'Administrateur' || $codeserv == 8);
$isConsultant = ($userProfile === 'Consultant');
$isPowerUser  = ($userProfile === 'Utilisateur_Power');

// Date : par défaut aujourd'hui au format JJ-MM-AAAA
$dateParam = isset($_POST['date']) ? trim($_POST['date']) : date('d-m-Y');

// Validation format JJ-MM-AAAA
if (!preg_match('/^\d{2}-\d{2}-\d{4}$/', $dateParam)) {
    echo json_encode(['success' => false, 'message' => 'Format de date invalide. Utilisez JJ-MM-AAAA (ex: 31-03-2026).']);
    exit;
}

try {
    /*
     * Requête avec jointures nécessaires pour les restrictions de droits
     * - service_anac : pour récupérer codeserv
     * - direction_anac : pour récupérer codedirec
     */
    $sql = "SELECT
                pac.idpac,
                pac.description_constat,
                pac.nature_constat,
                pac.statut,
                pac.acceptation_pac,
                pac.ref_preuves_mise_en_oeuvre,
                pac.datesaizi,
                pac.date_fin_prevue,
                pac.date_mise_en_oeuvre,
                pac.actions_correctives,
                pac.commentaire,
                pac.comater_acceptation_pac,
                os.code_source,
                os.source,
                ps.nomprocessus,
                ps.codeprocessus,
                ps.piloteprocessus,
                ps.copiloteprocessus,
                ps.codeserv,
                ra.responsable,
                us.nomag,
                us.prenag
            FROM plan_amelioration_continu_smq pac
            LEFT JOIN origine_source_smq     os  ON os.idorigine_source    = pac.idorigine_source
            LEFT JOIN processus_smq          ps  ON ps.idprocessus         = pac.idprocessus
            LEFT JOIN responsable_action_smq ra  ON ra.idresponsable       = pac.idresponsable
            LEFT JOIN user_smq               us  ON us.numat               = pac.numat
            LEFT JOIN service_anac           s   ON s.codeserv             = ps.codeserv
            LEFT JOIN direction_anac         d   ON d.codedirec            = s.codedirec
            WHERE pac.statut != 'Clôturé'
            AND (
                (UPPER(pac.acceptation_pac) = 'OUI'
                    AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_param)
                OR
                (UPPER(pac.ref_preuves_mise_en_oeuvre) = 'OUI'
                    AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_param2)
            )";

    // Restriction selon le profil
    if ($isConsultant) {
        // Consultant : tous les processus de sa direction
        $sql .= " AND d.codedirec = :codedirec";
    } elseif ($isPowerUser) {
        // Utilisateur_Power : uniquement son service
        $sql .= " AND ps.codeserv = :codeserv";
    } elseif (!$isAdmin) {
        // Sécurité : si aucun profil reconnu, ne rien retourner
        $sql .= " AND 1=0";
    }

    $sql .= " ORDER BY pac.datesaizi DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':date_param',  $dateParam, PDO::PARAM_STR);
    $stmt->bindValue(':date_param2', $dateParam, PDO::PARAM_STR);

    if ($isConsultant) {
        $stmt->bindValue(':codedirec', $codedirec, PDO::PARAM_STR);
    } elseif ($isPowerUser) {
        $stmt->bindValue(':codeserv', (int)$codeserv, PDO::PARAM_INT);
    }

    $stmt->execute();
    $pacs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Construire la référence PAC pour chaque ligne
    foreach ($pacs as &$pac) {
        $pac['ref_pac'] = strtoupper($pac['code_source'] ?? '') . str_pad($pac['idpac'], 4, '0', STR_PAD_LEFT);
    }
    unset($pac);

    echo json_encode([
        'success' => true,
        'date'    => $dateParam,
        'count'   => count($pacs),
        'data'    => $pacs
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    // Log l'erreur côté serveur sans l'exposer au client en prod
    error_log('[fetch_pac_notifications] Erreur PDO: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Erreur base de données. Consultez les logs serveur.',
        'debug'   => $e->getMessage()  // Retirer cette ligne en production
    ], JSON_UNESCAPED_UNICODE);
}
?>