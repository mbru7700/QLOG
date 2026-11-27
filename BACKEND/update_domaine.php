<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $iddomaine = $_POST['iddomaine'];
    $nomdomaine = trim($_POST['nomdomaine']);
    $libel_domaine = trim($_POST['libel_domaine']);

    // Vérifier si le nomdomaine existe déjà (pour un autre domaine)
    $checkStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `domaine`
        WHERE `nomdomaine` = ? AND `iddomaine` != ?
    ");
    $checkStmt->execute([$nomdomaine, $iddomaine]);
    $count = $checkStmt->fetchColumn();

    if ($count > 0) {
        header("Location: domaines.php?error=nomdomaine_exists");
        exit();
    }

    // Mettre à jour le domaine
    $stmt = $pdo->prepare("
        UPDATE `domaine`
        SET `nomdomaine` = ?, `libel_domaine` = ?
        WHERE `iddomaine` = ?
    ");

    if ($stmt->execute([$nomdomaine, $libel_domaine, $iddomaine])) {
        header("Location: domaines.php?success=update");
        exit();
    } else {
        header("Location: domaines.php?error=database_error");
        exit();
    }
} else {
    header("Location: domaines.php");
    exit();
}
?>
