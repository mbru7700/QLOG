<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $idorigine_source = $_POST['idorigine_source'];
    $source = trim($_POST['source']);
    $code_source = trim($_POST['code_source']);

    // Vérifier si le code_source existe déjà (pour une autre entrée)
    $checkStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `origine_source_smq`
        WHERE `code_source` = ? AND `idorigine_source` != ?
    ");
    $checkStmt->execute([$code_source, $idorigine_source]);
    $count = $checkStmt->fetchColumn();

    if ($count > 0) {
        header("Location: origine_source.php?error=code_source_exists");
        exit();
    }

    try {
        $stmt = $pdo->prepare("
            UPDATE `origine_source_smq`
            SET `source` = ?, `code_source` = ?
            WHERE `idorigine_source` = ?
        ");
        if ($stmt->execute([$source, $code_source, $idorigine_source])) {
            header("Location: origine_source.php?success=update");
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
