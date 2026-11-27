<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['idpac']) && isset($_POST['confirm']) && $_POST['confirm'] === 'yes') {
    $idpac = $_POST['idpac'];
    
    try {
        // Vérifier si le plan existe
        $check_sql = "SELECT idpac, statut FROM plan_amelioration_continu_smq WHERE idpac = ?";
        $check_stmt = $pdo->prepare($check_sql);
        $check_stmt->execute([$idpac]);
        $plan = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$plan) {
            echo json_encode(['success' => false, 'message' => 'Plan non trouvé']);
            exit;
        }
        
        // Vérifier si le plan peut être supprimé (statut différent de "Clôturé")
        if ($plan['statut'] === 'Clôturé') {
            echo json_encode(['success' => false, 'message' => 'Impossible de supprimer un plan clôturé']);
            exit;
        }
        
        // Supprimer le plan
        $delete_sql = "DELETE FROM plan_amelioration_continu_smq WHERE idpac = ?";
        $delete_stmt = $pdo->prepare($delete_sql);
        $delete_stmt->execute([$idpac]);
        
        echo json_encode(['success' => true, 'message' => 'Plan supprimé avec succès']);
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur lors de la suppression: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Requête invalide']);
}
?>