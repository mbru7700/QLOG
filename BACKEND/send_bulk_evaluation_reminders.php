<?php
// Réponse strictement JSON. On neutralise tout affichage d'erreur et toute
// sortie parasite (avertissements des inclusions, trace du serveur mail) qui
// corromprait le JSON et ferait échouer sa lecture côté navigateur, alors
// même que les emails sont bien partis.
ini_set('display_errors', '0');
error_reporting(E_ALL);
ob_start();

// Les gros lots d'emails peuvent être longs : on retire la limite de temps
// et on poursuit même si le navigateur se déconnecte, pour ne pas couper l'envoi.
set_time_limit(0);
ignore_user_abort(true);

session_start();
require_once('login-form/identifier.php');
require_once("../param_connexion_bdd/connexiondb.php");
require_once("email_functions_evaluation.php");

/**
 * Émet une réponse JSON propre : supprime toute sortie accumulée dans le
 * tampon avant d'écrire le JSON, puis arrête le script.
 */
function repondreJson($data, $code = 200) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv    = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8);

if (!$isAdmin) {
    repondreJson(['success' => false, 'message' => 'Accès non autorisé.'], 403);
}

try {
    $filter_type = isset($_POST['filter_type']) ? $_POST['filter_type'] : 'seuil';
    $seuil_jours = isset($_POST['seuil_jours']) ? intval($_POST['seuil_jours']) : 30;
    $filters     = isset($_POST['filters'])     ? json_decode($_POST['filters'], true) : [];
    if (!is_array($filters)) {
        $filters = [];
    }

    $sql = "SELECT
                plan_amelioration_continu_smq.*,
                origine_source_smq.code_source,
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
            LEFT JOIN origine_source_smq     ON origine_source_smq.idorigine_source    = plan_amelioration_continu_smq.idorigine_source
            LEFT JOIN processus_smq          ON processus_smq.idprocessus              = plan_amelioration_continu_smq.idprocessus
            LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable   = plan_amelioration_continu_smq.idresponsable
            WHERE plan_amelioration_continu_smq.statut = 'Terminé'
            AND plan_amelioration_continu_smq.acceptation_pac = 'Oui'
            AND (plan_amelioration_continu_smq.date_verification_efficacite = '0000-00-00'
                 OR plan_amelioration_continu_smq.date_verification_efficacite IS NULL)
            AND plan_amelioration_continu_smq.date_mise_en_oeuvre IS NOT NULL
            AND plan_amelioration_continu_smq.date_mise_en_oeuvre != '0000-00-00'
            AND plan_amelioration_continu_smq.date_mise_en_oeuvre != '00/00/0000'";

    if ($filter_type === 'depassees') {
        // Évaluations au-delà de 3 mois (échéance dépassée).
        $sql .= " AND DATE_ADD(plan_amelioration_continu_smq.date_mise_en_oeuvre, INTERVAL 3 MONTH) < CURDATE()";
    } elseif ($filter_type === 'proche') {
        // Évaluations à venir dans le seuil de jours choisi.
        $sql .= " AND DATE_ADD(plan_amelioration_continu_smq.date_mise_en_oeuvre, INTERVAL 3 MONTH) >= CURDATE()
                 AND DATE_ADD(plan_amelioration_continu_smq.date_mise_en_oeuvre, INTERVAL 3 MONTH) <= DATE_ADD(CURDATE(), INTERVAL :seuil_jours DAY)";
    }
    // 'tous' : aucune restriction d'échéance, tous les plans à évaluer.

    $params = [];
    if (!empty($filters['filterOrigine']))   { $sql .= " AND plan_amelioration_continu_smq.idorigine_source = :filterOrigine";  $params[':filterOrigine']   = $filters['filterOrigine']; }
    if (!empty($filters['filterProcessus'])) { $sql .= " AND plan_amelioration_continu_smq.idprocessus = :filterProcessus";      $params[':filterProcessus'] = $filters['filterProcessus']; }
    if (!empty($filters['filterNature']))    { $sql .= " AND plan_amelioration_continu_smq.nature_constat = :filterNature";      $params[':filterNature']    = $filters['filterNature']; }
    if ($filter_type === 'proche')           { $params[':seuil_jours'] = $seuil_jours; }

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($plans)) {
        repondreJson(['success' => false, 'message' => "Aucun plan trouvé pour envoyer des rappels d'évaluation."]);
    }

    $emailManager = new EmailManagerEvaluation($pdo);
    $results      = $emailManager->sendBulkEvaluationReminders($plans, $seuil_jours, $filter_type);

    repondreJson([
        'success'       => true,
        'message'       => "Rappels d'évaluation envoyés pour " . $results['total'] . " plan(s).",
        'total_plans'   => $results['total'],
        'emails_sent'   => $results['sent'],
        'emails_failed' => $results['failed'],
        'details'       => $results['details']
    ]);

} catch (Throwable $e) {
    repondreJson(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()], 500);
}