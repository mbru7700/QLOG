<?php
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $chapitre = $_POST['chapitre'] ?? '';
    $sous_chapitres = $_POST['sous_chapitre'] ?? [];
    $titre_exigences = $_POST['titre_exigence'] ?? [];
    
    if (empty($chapitre) || empty($sous_chapitres) || empty($titre_exigences)) {
        echo json_encode(['success' => false, 'message' => 'Tous les champs sont requis']);
        exit;
    }
    
    // Vérifier que tous les tableaux ont la même taille
    if (count($sous_chapitres) !== count($titre_exigences)) {
        echo json_encode(['success' => false, 'message' => 'Données incohérentes']);
        exit;
    }
    
    try {
        $pdo->beginTransaction();
        
        $sql = "INSERT INTO exigences_iso9001_2015 (chapitre, sous_chapitre, titre_exigence) VALUES (?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        
        $inserted = 0;
        for ($i = 0; $i < count($sous_chapitres); $i++) {
            if (!empty($sous_chapitres[$i]) && !empty($titre_exigences[$i])) {
                $stmt->execute([
                    trim($chapitre),
                    trim($sous_chapitres[$i]),
                    trim($titre_exigences[$i])
                ]);
                $inserted++;
            }
        }
        
        $pdo->commit();
        
        if ($inserted > 0) {
            echo json_encode(['success' => true, 'message' => $inserted . ' exigence(s) ajoutée(s) avec succès']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Aucune exigence valide à insérer']);
        }
        
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
}
?>