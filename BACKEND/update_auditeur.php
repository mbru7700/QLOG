<?php
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $idauditer = $_POST['idauditer'];
    $numat = $_POST['numat'];
    $nomauditer = $_POST['nomauditer'];
    $prenomauditer = $_POST['prenomauditer'];
    $codefct = $_POST['codefct'];
    $codeserv = $_POST['codeserv'];
    $qualification = $_POST['qualification'];
    $statut = $_POST['statut'];
    $champsaudit = isset($_POST['champsaudit']) ? implode(', ', $_POST['champsaudit']) : '';
    $sexe = $_POST['sexe'];
    $affectation = $_POST['affectation'];

    $stmt = $pdo->prepare("
        UPDATE auditeur_interne_smq
        SET numat = ?, nomauditer = ?, prenomauditer = ?, codefct = ?, codeserv = ?, qualification = ?, statut = ?, champsaudit = ?, sexe = ?, affectation = ?
        WHERE idauditer = ?
    ");

    if ($stmt->execute([$numat, $nomauditer, $prenomauditer, $codefct, $codeserv, $qualification, $statut, $champsaudit, $sexe, $affectation, $idauditer])) {
        header("Location: auditeur.php?success=update");
        exit();
    } else {
        header("Location: auditeur.php?error=database_error");
        exit();
    }
}
?>
