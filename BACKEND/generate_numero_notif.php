<?php
require("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json');

try {
    // Récupérer le dernier numéro
    $sql = "SELECT numero_notif FROM notification_audit_smq 
            ORDER BY idnotification_audit DESC 
            LIMIT 1";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $last_notif = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($last_notif && !empty($last_notif['numero_notif'])) {
        // Incrémenter le dernier numéro (3 positions)
        $last_number = intval($last_notif['numero_notif']);
        $new_number = str_pad($last_number + 1, 3, '0', STR_PAD_LEFT);
    } else {
        // Premier numéro
        $new_number = '001';
    }
    
    echo json_encode(['success' => true, 'numero_notif' => $new_number]);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
}
?>