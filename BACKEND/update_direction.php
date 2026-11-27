<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $codedirec = $_POST['codedirec'];
    $libdirec = trim($_POST['libdirec']);

    // Vérifier si le libdirec existe déjà (pour une autre direction)
    $checkStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `direction_anac`
        WHERE `libdirec` = ? AND `codedirec` != ?
    ");
    $checkStmt->execute([$libdirec, $codedirec]);
    $count = $checkStmt->fetchColumn();

    if ($count > 0) {
        header("Location: direction.php?error=libdirec_exists");
        exit();
    }

    // Mettre à jour la direction
    $stmt = $pdo->prepare("
        UPDATE `direction_anac`
        SET `libdirec` = ?
        WHERE `codedirec` = ?
    ");

    if ($stmt->execute([$libdirec, $codedirec])) {
        header("Location: direction.php?success=update");
        exit();
    } else {
        header("Location: direction.php?error=database_error");
        exit();
    }
} else {
    header("Location: direction.php");
    exit();
}
?>
