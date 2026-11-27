<?php
require("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['annee']) && isset($_POST['semaines'])) {
    $annee = $_POST['annee'];
    $semaines = $_POST['semaines'];
    $exclude_idnotification_audit = isset($_POST['exclude_idnotification_audit']) ? $_POST['exclude_idnotification_audit'] : null;
    
    // Si semaines est une chaîne, la convertir en tableau
    if (is_string($semaines)) {
        $semaines = explode(',', $semaines);
    }
    
    try {
        // Créer des placeholders pour la requête IN
        $placeholders = implode(',', array_fill(0, count($semaines), '?'));
        
        // Requête pour récupérer les processus déjà planifiés
        $sql = "SELECT DISTINCT pna.idprocessus
                FROM processus_notifier_audit_smq pna
                INNER JOIN notification_audit_smq na ON na.idnotification_audit = pna.idnotification_audit
                INNER JOIN planning_audit_smq pa ON pa.idprocessus = pna.idprocessus
                WHERE na.annee_notif = ? AND pa.semaine IN ($placeholders) AND pa.annee = ?";
        
        // Ajouter la condition d'exclusion si un ID est fourni
        if ($exclude_idnotification_audit) {
            $sql .= " AND na.idnotification_audit != ?";
        }
        
        $stmt = $pdo->prepare($sql);
        
        // Construire le tableau de paramètres
        $params = [$annee];
        foreach ($semaines as $semaine) {
            $params[] = $semaine;
        }
        $params[] = $annee;
        
        if ($exclude_idnotification_audit) {
            $params[] = $exclude_idnotification_audit;
        }
        
        $stmt->execute($params);
        $deja_planifies = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        echo json_encode(['success' => true, 'deja_planifies' => $deja_planifies]);
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage(), 'deja_planifies' => []]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Paramètres manquants', 'deja_planifies' => []]);
}
?>