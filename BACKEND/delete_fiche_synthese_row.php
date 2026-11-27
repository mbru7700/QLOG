<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('../param_connexion_bdd/connexiondb.php');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
    exit;
}

// Récupérer les données
$idsaisir_bilan = isset($_POST['idsaisir_bilan']) ? intval($_POST['idsaisir_bilan']) : null;

if (!$idsaisir_bilan) {
    echo json_encode(['success' => false, 'message' => 'ID non fourni']);
    exit;
}

try {
    // Vérifier si la ligne existe
    $sql_check = "SELECT idsaisir_bilan FROM fiche_synthese_audit_saisir_bilan_smq WHERE idsaisir_bilan = ?";
    $stmt_check = $pdo->prepare($sql_check);
    $stmt_check->execute([$idsaisir_bilan]);
    $row = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Ligne non trouvée avec l\'ID : ' . $idsaisir_bilan]);
        exit;
    }

    // Supprimer la ligne
    $sql_delete = "DELETE FROM fiche_synthese_audit_saisir_bilan_smq WHERE idsaisir_bilan = ?";
    $stmt_delete = $pdo->prepare($sql_delete);
    $stmt_delete->execute([$idsaisir_bilan]);

    if ($stmt_delete->rowCount() > 0) {
        echo json_encode(['success' => true, 'message' => 'Ligne supprimée avec succès']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Aucune ligne supprimée']);
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
}