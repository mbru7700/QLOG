<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $idresponsable = $_POST['idresponsable'];
    $responsable = trim($_POST['responsable']);

    try {
        $stmt = $pdo->prepare("
            UPDATE `responsable_action_smq`
            SET `responsable` = ?
            WHERE `idresponsable` = ?
        ");
        $stmt->execute([$responsable, $idresponsable]);

        if ($stmt->rowCount() > 0) {
            header("Location: responsable_action.php?success=update");
        } else {
            header("Location: responsable_action.php?error=no_change");
        }
        exit();
    } catch (PDOException $e) {
        header("Location: responsable_action.php?error=database_error&msg=" . urlencode($e->getMessage()));
        exit();
    }
} else {
    header("Location: responsable_action.php?error=invalid_method");
    exit();
}
?>
