<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['numat'])) {
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit;
}

// Vérifier les paramètres requis
if (!isset($_POST['idsaisir_bilan']) || !isset($_POST['idfichesynthese'])) {
    echo json_encode(['success' => false, 'message' => 'Paramètres manquants']);
    exit;
}

$idsaisir_bilan = $_POST['idsaisir_bilan'];
$idfichesynthese = $_POST['idfichesynthese'];

try {
    // Convertir l'ID en entier pour la requête SQL (car il est stocké comme nombre)
    $idsaisir_bilan_int = (int)$idsaisir_bilan;
    
    // Supprimer la ligne
    $delete_sql = "DELETE FROM fiche_synthese_audit_saisir_bilan_smq 
                   WHERE idsaisir_bilan = ?";
    
    $delete_stmt = $pdo->prepare($delete_sql);
    $delete_stmt->execute([$idsaisir_bilan_int]);
    
    if ($delete_stmt->rowCount() > 0) {
        echo json_encode([
            'success' => true, 
            'message' => 'Ligne supprimée avec succès',
            'deleted_id' => $idsaisir_bilan,
            'fiche_id' => $idfichesynthese
        ]);
    } else {
        echo json_encode([
            'success' => false, 
            'message' => 'Aucune ligne supprimée - ID non trouvé ou déjà supprimé',
            'requested_id' => $idsaisir_bilan,
            'fiche_id' => $idfichesynthese
        ]);
    }
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false, 
        'message' => 'Erreur de base de données: ' . $e->getMessage(),
        'error_details' => $e->getMessage(),
        'requested_id' => $idsaisir_bilan,
        'fiche_id' => $idfichesynthese
    ]);
}
?>