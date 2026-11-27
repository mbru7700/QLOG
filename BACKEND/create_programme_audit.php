<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        $date_creation = $_POST['date_creation'];
        $annee = $_POST['annee'];
        $type_audit = $_POST['type_audit'];
        $systeme_concerne = $_POST['systeme_concerne'];
        $criteres_audit = $_POST['criteres_audit'];
        $processus_concerne = isset($_POST['processus_concerne']) ? implode('; ', $_POST['processus_concerne']) : 'Tous les processus';
        $auditeurs = $_POST['auditeurs'];
        $frequence = $_POST['frequence'];
        $periode = $_POST['periode'];
        $statut = $_POST['statut'];
        $observations = $_POST['observations'];

        $stmt = $pdo->prepare("
            INSERT INTO programme_audit_smq
            (annee, type_audit, systeme_concerne, criteres_audit, processus_concerne, auditeurs, frequence, periode, statut, observations, date_creation)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        if ($stmt->execute([$annee, $type_audit, $systeme_concerne, $criteres_audit, $processus_concerne, $auditeurs, $frequence, $periode, $statut, $observations, $date_creation])) {
            header("Location: programme_audits.php?success=add");
            exit();
        } else {
            header("Location: programme_audits.php?error=database_error");
            exit();
        }
    } catch (PDOException $e) {
        header("Location: programme_audits.php?error=database_error");
        exit();
    }
} else {
    header("Location: programme_audits.php");
    exit();
}
?>
