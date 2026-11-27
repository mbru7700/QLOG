<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        $libdirec = trim($_POST['libdirec']);

        // Vérifier si le libdirec existe déjà
        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM `direction_anac` WHERE `libdirec` = ?");
        $checkStmt->execute([$libdirec]);
        $count = $checkStmt->fetchColumn();

        if ($count > 0) {
            header("Location: direction.php?error=libdirec_exists");
            exit();
        }

        // Insérer la nouvelle direction
        $stmt = $pdo->prepare("
            INSERT INTO `direction_anac` (`libdirec`)
            VALUES (?)
        ");

        if ($stmt->execute([$libdirec])) {
            header("Location: direction.php?success=add");
            exit();
        } else {
            header("Location: direction.php?error=database_error");
            exit();
        }
    } catch (PDOException $e) {
        header("Location: direction.php?error=database_error");
        exit();
    }
} else {
    header("Location: direction.php");
    exit();
}
?>
