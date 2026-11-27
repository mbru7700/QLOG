<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];
    $source = trim($_POST['source']);
    $code_source = trim($_POST['code_source']);

    // Vérifier si le code_source existe déjà
    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM `origine_source_smq` WHERE `code_source` = ?");
    $checkStmt->execute([$code_source]);
    $count = $checkStmt->fetchColumn();

    if ($count > 0) {
        header("Location: origine_source.php?error=code_source_exists");
        exit();
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO `origine_source_smq` (`source`, `code_source`, `numat`, `datesaizi`)
            VALUES (?, ?, ?, ?)
        ");
        if ($stmt->execute([$source, $code_source, $numat, $datesaizi])) {
            header("Location: origine_source.php?success=add");
            exit();
        } else {
            header("Location: origine_source.php?error=database_error");
            exit();
        }
    } catch (PDOException $e) {
        header("Location: origine_source.php?error=database_error&msg=" . urlencode($e->getMessage()));
        exit();
    }
} else {
    header("Location: origine_source.php");
    exit();
}
?>
