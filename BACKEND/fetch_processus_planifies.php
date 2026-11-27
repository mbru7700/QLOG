<?php
require("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['annee']) && isset($_POST['semaines'])) {
    $annee = $_POST['annee'];
    $semaines = $_POST['semaines'];
    
    // Si semaines est une chaîne, la convertir en tableau
    if (is_string($semaines)) {
        $semaines = explode(',', $semaines);
    }
    
    try {
        // Créer des placeholders pour la requête IN
        $placeholders = implode(',', array_fill(0, count($semaines), '?'));
        
        $sql = "SELECT DISTINCT p.idprocessus, p.nomprocessus, p.codeprocessus, pa.semaine
                FROM planning_audit_smq pa
                INNER JOIN processus_smq p ON p.idprocessus = pa.idprocessus
                WHERE pa.annee = ? AND pa.semaine IN ($placeholders)
                ORDER BY pa.semaine, p.nomprocessus";
        
        $stmt = $pdo->prepare($sql);
        
        // Construire le tableau de paramètres (année + semaines)
        $params = array_merge([$annee], $semaines);
        $stmt->execute($params);
        $processus = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'processus' => $processus]);
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Paramètres manquants']);
}
?>