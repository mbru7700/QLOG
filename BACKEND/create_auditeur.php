<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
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
        $date_creation = $_POST['date_creation'];

        // Vérifier si le numat existe déjà
        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM auditeur_interne_smq WHERE numat = ?");
        $checkStmt->execute([$numat]);
        $numatExists = $checkStmt->fetchColumn();

        if ($numatExists > 0) {
            header("Location: auditeur.php?error=numat_exists");
            exit();
        }

        $stmt = $pdo->prepare("
            INSERT INTO auditeur_interne_smq
            (numat, nomauditer, prenomauditer, codefct, codeserv, qualification, statut, champsaudit, sexe, affectation, date_creation)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        if ($stmt->execute([$numat, $nomauditer, $prenomauditer, $codefct, $codeserv, $qualification, $statut, $champsaudit, $sexe, $affectation, $date_creation])) {
            header("Location: auditeur.php?success=add");
            exit();
        } else {
            header("Location: auditeur.php?error=database_error");
            exit();
        }
    } catch (PDOException $e) {
        header("Location: auditeur.php?error=database_error");
        exit();
    }
} else {
    header("Location: auditeur.php");
    exit();
}
?>
