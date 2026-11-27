<?php
session_start();
require_once('login-form/identifier.php');
require_once("../param_connexion_bdd/connexiondb.php");
require_once("email_functions.php");

header('Content-Type: application/json');

$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv    = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8);

if (!$isAdmin) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Accès non autorisé.']);
    exit;
}

if (!isset($_POST['idpac']) || empty($_POST['idpac'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'ID du plan manquant.']);
    exit;
}

$idpac = intval($_POST['idpac']);

try {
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
            LEFT JOIN origine_source_smq     ON origine_source_smq.idorigine_source    = plan_amelioration_continu_smq.idorigine_source
            LEFT JOIN user_smq               ON user_smq.numat                         = plan_amelioration_continu_smq.numat
            LEFT JOIN processus_smq          ON processus_smq.idprocessus              = plan_amelioration_continu_smq.idprocessus
            LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable   = plan_amelioration_continu_smq.idresponsable
            WHERE plan_amelioration_continu_smq.idpac = ?";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idpac]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$plan) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Plan non trouvé.']);
        exit;
    }

    // MODIFICATION : envoi bloqué si statut != 'Ouvert' (géré dans EmailManager::getRecipientsForPlan)
    if ($plan['statut'] !== 'Ouvert') {
        echo json_encode([
            'success' => false,
            'message' => "Ce plan a le statut « {$plan['statut']} ». Le rappel n'est envoyé que pour les plans avec statut « Ouvert »."
        ]);
        exit;
    }

    $emailManager = new EmailManager($pdo);
    $recipients   = $emailManager->getRecipientsForPlan($plan);

    if (empty($recipients)) {
        echo json_encode(['success' => false, 'message' => 'Aucun destinataire à notifier pour ce plan (vérifiez les emails pilote/co-pilote).']);
        exit;
    }

    $results = $emailManager->sendReminderEmail($plan, $recipients);

    $sent   = 0;
    $failed = 0;
    foreach ($results as $result) {
        if ($result['success']) { $sent++; } else { $failed++; }
    }

    echo json_encode([
        'success' => true,
        'message' => "Rappel envoyé à {$sent} destinataire(s).",
        'sent'    => $sent,
        'failed'  => $failed
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
}
?>