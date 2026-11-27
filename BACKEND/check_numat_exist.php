<?php
/**
 * check_numat_exist.php
 * Vérifie si un matricule (numat) existe déjà dans la table user_smq
 * Appelé en AJAX depuis utilisateur.php lors de la sélection d'un agent
 * Retourne JSON : { "exists": true/false }
 */
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['numat'])) {
    echo json_encode(['exists' => false, 'error' => 'Paramètre manquant']);
    exit;
}

$numat = trim($_POST['numat']);

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as nb FROM user_smq WHERE numat = ?");
    $stmt->execute([$numat]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'exists' => ($result['nb'] > 0),
        'numat'  => $numat
    ]);
} catch (PDOException $e) {
    echo json_encode(['exists' => false, 'error' => 'Erreur base de données']);
}
?>