<?php
require_once('../param_connexion_bdd/connexiondb.php');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idreclamation = isset($_POST['idreclamation']) ? (int)$_POST['idreclamation'] : 0;
    $confirm = isset($_POST['confirm']) ? $_POST['confirm'] : '';

    if ($idreclamation > 0 && $confirm === 'yes') {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("DELETE FROM `formulaire_reclamation_client_smq` WHERE `idreclamation` = ?");
            $stmt->execute([$idreclamation]);
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Réclamation supprimée avec succès.']);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Erreur lors de la suppression: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Requête invalide.']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée.']);
}
?>
