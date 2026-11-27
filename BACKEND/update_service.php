<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $codeserv = $_POST['codeserv'];
    $libserv = trim($_POST['libserv']);
    $abrevserv = trim($_POST['abrevserv']);
    $codedirec = $_POST['codedirec'];

    // Vérifier si le service (libserv et abrevserv) existe déjà pour un autre service
    $checkStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `service_anac`
        WHERE `libserv` = ? AND `abrevserv` = ? AND `codeserv` != ?
    ");
    $checkStmt->execute([$libserv, $abrevserv, $codeserv]);
    $count = $checkStmt->fetchColumn();

    if ($count > 0) {
        header("Location: entites_services.php?error=service_exists");
        exit();
    }

    // Mettre à jour le service
    $stmt = $pdo->prepare("
        UPDATE `service_anac`
        SET `libserv` = ?, `abrevserv` = ?, `codedirec` = ?
        WHERE `codeserv` = ?
    ");

    if ($stmt->execute([$libserv, $abrevserv, $codedirec, $codeserv])) {
        header("Location: entites_services.php?success=update");
        exit();
    } else {
        header("Location: entites_services.php?error=database_error");
        exit();
    }
} else {
    header("Location: entites_services.php");
    exit();
}
?>
