<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        $numat = $_POST['numat'];
        $datesaizi = $_POST['datesaizi'];
        $nomprocessus = $_POST['nomprocessus'];
        $codeprocessus = $_POST['codeprocessus'];
        $sponsorprocessus = $_POST['sponsorprocessus'];
        $piloteprocessus = $_POST['piloteprocessus'];
        $copiloteprocessus = $_POST['copiloteprocessus'];
        $email_sponsor = $_POST['email_sponsor'];
        $email_pilote = $_POST['email_pilote'];
        $email_copilote = $_POST['email_copilote'];
        $codeserv = $_POST['codeserv'];

        $stmt = $pdo->prepare("
            INSERT INTO processus_smq
            (`numat`, `datesaizi`, `nomprocessus`, `codeprocessus`, `sponsorprocessus`, 
            `piloteprocessus`, `copiloteprocessus`, `email_sponsor`, `email_pilote`, `email_copilote`, `codeserv`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if ($stmt->execute([$numat, $datesaizi, $nomprocessus, $codeprocessus, $sponsorprocessus, $piloteprocessus, $copiloteprocessus, $email_sponsor, $email_pilote, $email_copilote, $codeserv])) {
            header("Location: processus.php?success=add");
            exit();
        } else {
            header("Location: processus.php?error=database_error");
            exit();
        }
    } catch (PDOException $e) {
        header("Location: processus.php?error=database_error");
        exit();
    }
} else {
    header("Location: processus.php");
    exit();
}
?>