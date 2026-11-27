<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        $naturedoc = trim($_POST['naturedoc']);
        $docnature = trim($_POST['docnature']);
        $numat = $_POST['numat'];
        $datesaizi = $_POST['datesaizi'];

        // Vérifier si la nature de document existe déjà
        $checkStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM `nature_document_smq`
            WHERE `naturedoc` = ? AND `docnature` = ?
        ");
        $checkStmt->execute([$naturedoc, $docnature]);
        $count = $checkStmt->fetchColumn();

        if ($count > 0) {
            header("Location: Nature_document.php?error=nature_doc_exists");
            exit();
        }

        // Insérer la nouvelle nature de document
        $stmt = $pdo->prepare("
            INSERT INTO `nature_document_smq` (`naturedoc`, `docnature`, `numat`, `datesaizi`)
            VALUES (?, ?, ?, ?)
        ");

        if ($stmt->execute([$naturedoc, $docnature, $numat, $datesaizi])) {
            header("Location: Nature_document.php?success=add");
            exit();
        } else {
            header("Location: Nature_document.php?error=database_error");
            exit();
        }
    } catch (PDOException $e) {
        header("Location: Nature_document.php?error=database_error");
        exit();
    }
} else {
    header("Location: Nature_document.php");
    exit();
}
?>
