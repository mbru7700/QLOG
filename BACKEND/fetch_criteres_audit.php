<?php
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if (isset($_GET['annee'])) {
    $annee = $_GET['annee'];
    $existing_id = isset($_GET['existing_id']) ? $_GET['existing_id'] : 0;
    
    try {
        // Récupérer TOUS les critères pour l'année donnée
        // Inclure ceux qui sont "Réalisé" seulement s'ils correspondent à l'ID existant
        $sql = "SELECT idprogramme_audit, criteres_audit, statut 
                FROM programme_audit_smq 
                WHERE annee = ? 
                AND (statut != 'Réalisé' OR idprogramme_audit = ?)
                ORDER BY criteres_audit";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$annee, $existing_id]);
        $criteres = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'criteres' => $criteres]);
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Année manquante']);
}
?>