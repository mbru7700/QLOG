<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if (isset($_GET['id'])) {
    try {
        $id_exigence = $_GET['id'];
        
        $deleteStmt = $pdo->prepare("
            DELETE FROM exigences_iso9001_2015 
            WHERE id_exigence = ?
        ");
        
        if ($deleteStmt->execute([$id_exigence])) {
            header("Location: exigence_norme_iso.php?success=delete");
            exit();
        } else {
            header("Location: exigence_norme_iso.php?error=delete_error");
            exit();
        }
        
    } catch (PDOException $e) {
        header("Location: exigence_norme_iso.php?error=database_error");
        exit();
    }
} else {
    header("Location: exigence_norme_iso.php");
    exit();
}
?>