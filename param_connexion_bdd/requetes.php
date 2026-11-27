<?php

setlocale(LC_CTYPE, 'fr_FR.UTF-8');
//session_start();
 include_once('connexiobddAJAX.php');
 //session_start();
$user = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
 //$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';//pour recuper le user connecter
 


// pour afficher le numat de celui ki se connecte pour enregistement  les donnees dans la bdd
$statreq1 = "SELECT numat FROM personnel_anac WHERE numat='$user'";
$statrep1 = mysqli_query($db, $statreq1) or die (mysqli_error($db));
$stat8 = mysqli_fetch_assoc($statrep1);



?>