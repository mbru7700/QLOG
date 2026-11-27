<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $idnaturedoc = $_POST['idnaturedoc'];
    $naturedoc = trim($_POST['naturedoc']);
    $docnature = trim($_POST['docnature']);

    // Vérifier si la nature de document existe déjà pour un autre enregistrement
    $checkStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM nature_document_smq
        WHERE naturedoc = ? AND docnature = ? AND idnaturedoc != ?
    ");
    $checkStmt->execute([$naturedoc, $docnature, $idnaturedoc]);
    $count = $checkStmt->fetchColumn();

    if ($count > 0) {
        header("Location: Nature_document.php?error=nature_doc_exists");
        exit();
    }

    // Mettre à jour la nature de document
    $stmt = $pdo->prepare("
        UPDATE nature_document_smq
        SET naturedoc = ?, docnature = ?
        WHERE idnaturedoc = ?
    ");

    if ($stmt->execute([$naturedoc, $docnature, $idnaturedoc])) {
        header("Location: Nature_document.php?success=update");
        exit();
    } else {
        header("Location: Nature_document.php?error=database_error");
        exit();
    }
} else {
    header("Location: Nature_document.php");
    exit();
}
?>
