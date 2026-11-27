<?php
session_start();
require_once('login-form/identifier.php');
require_once("../param_connexion_bdd/connexiondb.php");
require_once("email_functions_evaluation.php");

header('Content-Type: application/json');

// Vérifier les permissions
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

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
    // Récupérer les informations du plan avec les emails du processus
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
            LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source = plan_amelioration_continu_smq.idorigine_source
            LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
            LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable = plan_amelioration_continu_smq.idresponsable
            WHERE plan_amelioration_continu_smq.idpac = ?";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idpac]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$plan) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Plan non trouvé.']);
        exit;
    }
    
    // Vérifier que le plan est éligible pour l'évaluation
    if ($plan['statut'] !== 'Terminé' || $plan['acceptation_pac'] !== 'Oui') {
        echo json_encode(['success' => false, 'message' => 'Ce plan n\'est pas éligible pour l\'évaluation d\'efficacité.']);
        exit;
    }
    
    // Vérifier si l'évaluation n'a pas déjà été faite
    if ($plan['date_verification_efficacite'] && $plan['date_verification_efficacite'] != '0000-00-00') {
        echo json_encode(['success' => false, 'message' => 'L\'évaluation d\'efficacité a déjà été réalisée pour ce plan.']);
        exit;
    }
    
    // Calculer les jours restants pour l'évaluation
    $jours_restants = 0;
    $isOverdue = false;
    
    if (!empty($plan['date_mise_en_oeuvre']) && $plan['date_mise_en_oeuvre'] != '0000-00-00') {
        try {
            $date_mise_en_oeuvre_obj = new DateTime($plan['date_mise_en_oeuvre']);
            $date_evaluation_obj = clone $date_mise_en_oeuvre_obj;
            $date_evaluation_obj->modify('+3 months');
            
            $now = new DateTime();
            $interval = $now->diff($date_evaluation_obj);
            $jours_restants = $interval->days;
            
            if ($interval->invert) {
                $jours_restants = -$jours_restants;
                $isOverdue = true;
            }
        } catch (Exception $e) {
            // Date invalide
        }
    }
    
    // Initialiser le gestionnaire d'emails
    $emailManager = new EmailManagerEvaluation($pdo);
    
    // Récupérer les destinataires (pilote, co-pilote, et sponsor si en retard)
    $recipients = $emailManager->getRecipientsForEvaluation($plan, $isOverdue);
    
    if (empty($recipients)) {
        echo json_encode(['success' => false, 'message' => 'Aucun destinataire à notifier pour ce plan.']);
        exit;
    }
    
    // Envoyer les emails
    $results = $emailManager->sendEvaluationReminderEmail($plan, $recipients, $jours_restants);
    
    // Compter les succès et échecs
    $sent = 0;
    $failed = 0;
    
    foreach ($results as $result) {
        if ($result['success']) {
            $sent++;
        } else {
            $failed++;
        }
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Rappel d\'évaluation envoyé à ' . $sent . ' destinataire(s).',
        'sent' => $sent,
        'failed' => $failed,
        'is_overdue' => $isOverdue
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erreur: ' . $e->getMessage()
    ]);
}
?>