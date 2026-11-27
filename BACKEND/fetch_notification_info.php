<?php
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if (isset($_GET['idnotification_audit'])) {
    $idnotification_audit = $_GET['idnotification_audit'];
    
    try {
        $sql = "SELECT 
                    DATE_FORMAT(date_periode_debut, '%d/%m/%Y') AS date_periode_debut,
                    DATE_FORMAT(date_periode_fin, '%d/%m/%Y') AS date_periode_fin,
                    objectif_audit,
                    annee_notif
                FROM notification_audit_smq 
                WHERE idnotification_audit = ?";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$idnotification_audit]);
        $notification = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($notification) {
            echo json_encode([
                'success' => true,
                'date_periode_debut' => $notification['date_periode_debut'],
                'date_periode_fin' => $notification['date_periode_fin'],
                'objectif_audit' => $notification['objectif_audit'],
                'annee_notif' => $notification['annee_notif']
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Notification non trouvée']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'ID manquant']);
}
?>