<?php
//Pour récupérer la direction associée à un codedirec via AJAX 
require_once('../param_connexion_bdd/connexiondb.php');
if (isset($_GET['codedirec'])) {
    $codedirec = $_GET['codedirec'];
    $stmt = $pdo->prepare("SELECT libdirec FROM direction_anac WHERE codedirec = ?");
    $stmt->execute([$codedirec]);
    $direction = $stmt->fetch(PDO::FETCH_ASSOC);
    echo $direction ? $direction['libdirec'] : '';
}
?>
