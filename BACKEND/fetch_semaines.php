<?php
require("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['annee'])) {
    $annee = $_POST['annee'];
    
    try {
        $sql = "SELECT DISTINCT semaine FROM planning_audit_smq 
                WHERE annee = ? 
                ORDER BY semaine";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$annee]);
        $semaines = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        echo json_encode(['success' => true, 'semaines' => $semaines]);
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Paramètre manquant']);
}
?>