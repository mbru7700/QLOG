<?php
session_start();
require_once('login-form/identifier.php');
require_once("../param_connexion_bdd/connexiondb.php");
require_once("email_functions.php");

header('Content-Type: application/json');

// Vérifier les permissions
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv    = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8);

if (!$isAdmin) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Accès non autorisé.']);
    exit;
}

try {
    $filter  = isset($_POST['filter'])  ? $_POST['filter']  : 'tous';
    $filters = isset($_POST['filters']) ? json_decode($_POST['filters'], true) : [];

    // ===========================================================
    // MODIFICATION : WHERE statut = 'Ouvert' uniquement
    // (anciennement : NOT IN ('Clôturé', 'Annulé'))
    // ===========================================================
    $sql = "SELECT 
                plan_amelioration_continu_smq.*,
                origine_source_smq.code_source,
                user_smq.nomag,
                user_smq.prenag,
                processus_smq.nomprocessus,
                processus_smq.codeprocessus,
                processus_smq.piloteprocessus,
                processus_smq.copiloteprocessus,
                processus_smq.sponsorprocessus,
                processus_smq.email_pilote,
                processus_smq.email_copilote,
                processus_smq.email_sponsor,
                origine_source_smq.source,
                responsable_action_smq.responsable
            FROM plan_amelioration_continu_smq
            LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source = plan_amelioration_continu_smq.idorigine_source
            LEFT JOIN user_smq ON user_smq.numat = plan_amelioration_continu_smq.numat
            LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
            LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable = plan_amelioration_continu_smq.idresponsable
            WHERE plan_amelioration_continu_smq.statut = 'Ouvert'";

    // Conditions de date selon le filtre
    $conditions = [];
    $params     = [];

    if ($filter === 'retards') {
        $conditions[] = "(
            (plan_amelioration_continu_smq.date_fin_prevue IS NOT NULL AND plan_amelioration_continu_smq.date_fin_prevue != '0000-00-00'
             AND plan_amelioration_continu_smq.date_fin_prevue < CURDATE()) OR
            (plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00'
             AND plan_amelioration_continu_smq.date_report_1 < CURDATE()) OR
            (plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00'
             AND plan_amelioration_continu_smq.date_report_2 < CURDATE())
        )";
    } else {
        $date_today   = date('d-m-Y');
        $conditions[] = "(
            (plan_amelioration_continu_smq.acceptation_pac = 'Oui' AND SUBSTRING_INDEX(plan_amelioration_continu_smq.datesaizi, ' ', 1) = :date_today1) OR
            (plan_amelioration_continu_smq.ref_preuves_mise_en_oeuvre != '' AND SUBSTRING_INDEX(plan_amelioration_continu_smq.datesaizi, ' ', 1) = :date_today2) OR
            (
                (plan_amelioration_continu_smq.date_fin_prevue IS NOT NULL AND plan_amelioration_continu_smq.date_fin_prevue != '0000-00-00'
                 AND plan_amelioration_continu_smq.date_fin_prevue <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)) OR
                (plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00'
                 AND plan_amelioration_continu_smq.date_report_1 <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)) OR
                (plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00'
                 AND plan_amelioration_continu_smq.date_report_2 <= DATE_ADD(CURDATE(), INTERVAL 3 DAY))
            )
        )";
        $params[':date_today1'] = $date_today;
        $params[':date_today2'] = $date_today;
    }

    if (!empty($conditions)) {
        $sql .= " AND (" . implode(' OR ', $conditions) . ")";
    }

    // Appliquer les filtres supplémentaires
    if (isset($filters['filterOrigine']) && !empty($filters['filterOrigine'])) {
        $sql .= " AND plan_amelioration_continu_smq.idorigine_source = :filterOrigine";
        $params[':filterOrigine'] = $filters['filterOrigine'];
    }
    if (isset($filters['filterProcessus']) && !empty($filters['filterProcessus'])) {
        $sql .= " AND plan_amelioration_continu_smq.idprocessus = :filterProcessus";
        $params[':filterProcessus'] = $filters['filterProcessus'];
    }
    if (isset($filters['filterNature']) && !empty($filters['filterNature'])) {
        $sql .= " AND plan_amelioration_continu_smq.nature_constat = :filterNature";
        $params[':filterNature'] = $filters['filterNature'];
    }

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($plans)) {
        echo json_encode(['success' => false, 'message' => 'Aucun plan avec statut "Ouvert" trouvé pour envoyer des rappels.']);
        exit;
    }

    $emailManager = new EmailManager($pdo);
    $results      = $emailManager->sendBulkReminders($plans);

    echo json_encode([
        'success'      => true,
        'message'      => 'Rappels envoyés pour ' . $results['total'] . ' plan(s) (statut Ouvert).',
        'total_plans'  => $results['total'],
        'emails_sent'  => $results['sent'],
        'emails_failed'=> $results['failed'],
        'details'      => $results['details']
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
}
?>