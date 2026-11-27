<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        $libserv = trim($_POST['libserv']);
        $abrevserv = trim($_POST['abrevserv']);
        $codedirec = $_POST['codedirec'];

        // Vérifier si le service (libserv et abrevserv) existe déjà
        $checkStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM `service_anac`
            WHERE `libserv` = ? AND `abrevserv` = ?
        ");
        $checkStmt->execute([$libserv, $abrevserv]);
        $count = $checkStmt->fetchColumn();

        if ($count > 0) {
            header("Location: entites_services.php?error=service_exists");
            exit();
        }

        // Insérer le nouveau service
        $stmt = $pdo->prepare("
            INSERT INTO `service_anac` (`libserv`, `abrevserv`, `codedirec`)
            VALUES (?, ?, ?)
        ");

        if ($stmt->execute([$libserv, $abrevserv, $codedirec])) {
            header("Location: entites_services.php?success=add");
            exit();
        } else {
            header("Location: entites_services.php?error=database_error");
            exit();
        }
    } catch (PDOException $e) {
        header("Location: entites_services.php?error=database_error");
        exit();
    }
} else {
    header("Location: entites_services.php");
    exit();
}
?>
