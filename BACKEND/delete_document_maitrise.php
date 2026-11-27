<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idmaitrisedoc = $_POST['idmaitrisedoc'] ?? '';
    $confirm = $_POST['confirm'] ?? '';
    
    if (empty($idmaitrisedoc) || $confirm !== 'yes') {
        echo json_encode(['success' => false, 'message' => 'Requête invalide']);
        exit;
    }

    try {
        // Vérifier d'abord si le document existe
        $check_sql = "SELECT idmaitrisedoc, joindre_doc_codifie FROM maitrise_doc_smq WHERE idmaitrisedoc = ?";
        $check_stmt = $pdo->prepare($check_sql);
        $check_stmt->execute([$idmaitrisedoc]);
        $document = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$document) {
            echo json_encode(['success' => false, 'message' => 'Document non trouvé']);
            exit;
        }

        // Supprimer le fichier joint s'il existe
        if (!empty($document['joindre_doc_codifie'])) {
            $filePath = 'GEDQLOG/' . $document['joindre_doc_codifie'];
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        // Supprimer le document de la base de données
        $delete_sql = "DELETE FROM maitrise_doc_smq WHERE idmaitrisedoc = ?";
        $delete_stmt = $pdo->prepare($delete_sql);
        $delete_stmt->execute([$idmaitrisedoc]);

        if ($delete_stmt->rowCount() > 0) {
            echo json_encode(['success' => true, 'message' => 'Document supprimé avec succès']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Erreur lors de la suppression']);
        }

    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur base de données: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
}
?>