<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        $nomdomaine = trim($_POST['nomdomaine']);
        $libel_domaine = trim($_POST['libel_domaine']);

        // Vérifier si le nomdomaine existe déjà
        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM `domaine` WHERE `nomdomaine` = ?");
        $checkStmt->execute([$nomdomaine]);
        $count = $checkStmt->fetchColumn();

        if ($count > 0) {
            header("Location: domaines.php?error=nomdomaine_exists");
            exit();
        }

        // Insérer le nouveau domaine
        $stmt = $pdo->prepare("
            INSERT INTO `domaine` (`nomdomaine`, `libel_domaine`)
            VALUES (?, ?)
        ");

        if ($stmt->execute([$nomdomaine, $libel_domaine])) {
            header("Location: domaines.php?success=add");
            exit();
        } else {
            header("Location: domaines.php?error=database_error");
            exit();
        }
    } catch (PDOException $e) {
        header("Location: domaines.php?error=database_error");
        exit();
    }
} else {
    header("Location: domaines.php");
    exit();
}
?>
