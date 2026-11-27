<?php
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['idplan_audit_interne']) && isset($_POST['confirm'])) {
    $idplan_audit_interne = $_POST['idplan_audit_interne'];
    
    try {
        // Récupérer le plan pour avoir l'ID de notification et programme
        $sql_plan = "SELECT idnotification_audit, idprogramme_audit FROM plan_audit_interne_smq WHERE idplan_audit_interne = ?";
        $stmt_plan = $pdo->prepare($sql_plan);
        $stmt_plan->execute([$idplan_audit_interne]);
        $plan = $stmt_plan->fetch(PDO::FETCH_ASSOC);
        
        if (!$plan) {
            echo json_encode(['success' => false, 'message' => 'Plan non trouvé']);
            exit;
        }
        
        $pdo->beginTransaction();
        
        // Supprimer la répartition
        $sql_delete_repartition = "DELETE FROM plan_audit_interne_repartition_smq WHERE idplan_audit_interne = ?";
        $stmt_repartition = $pdo->prepare($sql_delete_repartition);
        $stmt_repartition->execute([$idplan_audit_interne]);
        
        // Supprimer le plan
        $sql_delete_plan = "DELETE FROM plan_audit_interne_smq WHERE idplan_audit_interne = ?";
        $stmt_plan = $pdo->prepare($sql_delete_plan);
        $stmt_plan->execute([$idplan_audit_interne]);
        
        // Mettre à jour le statut du programme
        $sql_update_programme = "UPDATE programme_audit_smq SET statut = 'Non Réalisé' WHERE idprogramme_audit = ?";
        $stmt_update_programme = $pdo->prepare($sql_update_programme);
        $stmt_update_programme->execute([$plan['idprogramme_audit']]);
        
        // Mettre à jour la notification
        $sql_update_notification = "UPDATE notification_audit_smq SET plan_audit_realise = 'NON' WHERE idnotification_audit = ?";
        $stmt_update_notif = $pdo->prepare($sql_update_notification);
        $stmt_update_notif->execute([$plan['idnotification_audit']]);
        
        $pdo->commit();
        
        echo json_encode(['success' => true, 'message' => 'Plan d\'audit supprimé avec succès']);
        
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Requête invalide']);
}
?>