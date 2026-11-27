<?php
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

try {
    $sql = "SELECT DISTINCT 
                CONCAT(chapitre, ' ', sous_chapitre, ' ', titre_exigence) AS exigence_audit
            FROM exigences_iso9001_2015
            ORDER BY 
                CAST(chapitre AS DECIMAL(10,2)) ASC,
                CAST(sous_chapitre AS DECIMAL(10,2)) ASC,
                titre_exigence ASC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $exigences = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'exigences' => $exigences]);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
}
?>