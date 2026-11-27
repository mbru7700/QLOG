<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $codefct = $_POST['codefct'];
    $libfct = trim($_POST['libfct']);

    // Vérifier si le libfct existe déjà (pour une autre fonction)
    $checkStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `fonction_anac`
        WHERE `libfct` = ? AND `codefct` != ?
    ");
    $checkStmt->execute([$libfct, $codefct]);
    $count = $checkStmt->fetchColumn();

    if ($count > 0) {
        header("Location: fonction.php?error=libfct_exists");
        exit();
    }

    // Mettre à jour la fonction
    $stmt = $pdo->prepare("
        UPDATE `fonction_anac`
        SET `libfct` = ?
        WHERE `codefct` = ?
    ");

    if ($stmt->execute([$libfct, $codefct])) {
        header("Location: fonction.php?success=update");
        exit();
    } else {
        header("Location: fonction.php?error=database_error");
        exit();
    }
} else {
    header("Location: fonction.php");
    exit();
}
?>
