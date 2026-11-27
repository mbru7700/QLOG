<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idnotification_audit = $_POST['idnotification_audit'] ?? '';
    $confirm = $_POST['confirm'] ?? '';
    
    if (empty($idnotification_audit) || $confirm !== 'yes') {
        echo json_encode(['success' => false, 'message' => 'Requête invalide']);
        exit;
    }

    try {
        // Commencer une transaction
        $pdo->beginTransaction();

        // Supprimer les auditeurs associés
        $sql_delete_auditeurs = "DELETE FROM auditeur_notifier_audit_smq WHERE idnotification_audit = ?";
        $stmt_auditeurs = $pdo->prepare($sql_delete_auditeurs);
        $stmt_auditeurs->execute([$idnotification_audit]);

        // Supprimer les processus associés
        $sql_delete_processus = "DELETE FROM processus_notifier_audit_smq WHERE idnotification_audit = ?";
        $stmt_processus = $pdo->prepare($sql_delete_processus);
        $stmt_processus->execute([$idnotification_audit]);

        // Supprimer la notification principale
        $sql_delete_notification = "DELETE FROM notification_audit_smq WHERE idnotification_audit = ?";
        $stmt_notification = $pdo->prepare($sql_delete_notification);
        $stmt_notification->execute([$idnotification_audit]);

        // Valider la transaction
        $pdo->commit();

        echo json_encode(['success' => true, 'message' => 'Fiche de notification supprimée avec succès']);

    } catch (PDOException $e) {
        // Annuler la transaction en cas d'erreur
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Erreur base de données: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
}
?>