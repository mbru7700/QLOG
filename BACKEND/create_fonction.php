<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        $libfct = trim($_POST['libfct']);

        // Vérifier si le libfct existe déjà
        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM `fonction_anac` WHERE `libfct` = ?");
        $checkStmt->execute([$libfct]);
        $count = $checkStmt->fetchColumn();

        if ($count > 0) {
            header("Location: fonction.php?error=libfct_exists");
            exit();
        }

        // Insérer la nouvelle fonction
        $stmt = $pdo->prepare("
            INSERT INTO `fonction_anac` (`libfct`)
            VALUES (?)
        ");

        if ($stmt->execute([$libfct])) {
            header("Location: fonction.php?success=add");
            exit();
        } else {
            header("Location: fonction.php?error=database_error");
            exit();
        }
    } catch (PDOException $e) {
        header("Location: fonction.php?error=database_error");
        exit();
    }
} else {
    header("Location: fonction.php");
    exit();
}
?>
