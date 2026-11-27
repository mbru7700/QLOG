
<?php
//Ce fichier gère la session et empêche l'utilisateur d'accéder directement aux pages sans être authentifié.
session_start();

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}


$userProfile = $_SESSION['user_profile'];
$idorga = isset($_SESSION['idorga']) ? $_SESSION['idorga'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';//pour recuper le user connecter
$userName = isset($_SESSION['user_name']) ? $_SESSION['user_name'] : '';
$userPrenom = isset($_SESSION['user_prenom']) ? $_SESSION['user_prenom'] : '';
$currentPage = basename($_SERVER['PHP_SELF']);
?>
