<?php
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if (isset($_GET['idnotification_audit']) && isset($_GET['idprogramme_audit'])) {
    $idnotification_audit = $_GET['idnotification_audit'];
    $idprogramme_audit = $_GET['idprogramme_audit'];
    
    try {
        $sql = "SELECT DISTINCT p.idprocessus, p.codeprocessus, p.nomprocessus
                FROM processus_notifier_audit_smq pna
                INNER JOIN processus_smq p ON p.idprocessus = pna.idprocessus
                WHERE pna.idnotification_audit = ?
                ORDER BY p.codeprocessus";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$idnotification_audit]);
        $processus = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'processus' => $processus]);
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Paramètres manquants']);
}
?>