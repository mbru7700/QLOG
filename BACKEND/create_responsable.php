<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];
    $responsable = trim($_POST['responsable']);

    try {
        $stmt = $pdo->prepare("
            INSERT INTO `responsable_action_smq` (`numat`, `datesaizi`, `responsable`)
            VALUES (?, ?, ?)
        ");
        if ($stmt->execute([$numat, $datesaizi, $responsable])) {
            header("Location: responsable_action.php?success=add");
            exit();
        } else {
            header("Location: responsable_action.php?error=database_error");
            exit();
        }
    } catch (PDOException $e) {
        header("Location: responsable_action.php?error=database_error&msg=" . urlencode($e->getMessage()));
        exit();
    }
} else {
    header("Location: responsable_action.php");
    exit();
}
?>
