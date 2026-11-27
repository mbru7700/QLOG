<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        $id_exigence = $_POST['id_exigence'];
        $chapitre = $_POST['chapitre'];
        $sous_chapitre = $_POST['sous_chapitre'];
        $titre_exigence = $_POST['titre_exigence'];
        
        // Vérifier si la combinaison chapitre + sous-chapitre existe déjà (pour un autre enregistrement)
        $checkStmt = $pdo->prepare("
            SELECT COUNT(*) FROM exigences_iso9001_2015 
            WHERE chapitre = ? AND sous_chapitre = ? AND id_exigence != ?
        ");
        $checkStmt->execute([$chapitre, $sous_chapitre, $id_exigence]);
        $exists = $checkStmt->fetchColumn();
        
        if ($exists > 0) {
            header("Location: exigence_norme_iso.php?error=duplicate");
            exit();
        }
        
        // Mettre à jour l'exigence
        $updateStmt = $pdo->prepare("
            UPDATE exigences_iso9001_2015
            SET chapitre = ?, sous_chapitre = ?, titre_exigence = ?
            WHERE id_exigence = ?
        ");
        
        if ($updateStmt->execute([$chapitre, $sous_chapitre, $titre_exigence, $id_exigence])) {
            header("Location: exigence_norme_iso.php?success=update");
            exit();
        } else {
            header("Location: exigence_norme_iso.php?error=database_error");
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
?><?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        $id_exigence = $_POST['id_exigence'];
        $chapitre = $_POST['chapitre'];
        $sous_chapitre = $_POST['sous_chapitre'];
        $titre_exigence = $_POST['titre_exigence'];
        
        // Vérifier si la combinaison chapitre + sous-chapitre existe déjà (pour un autre enregistrement)
        $checkStmt = $pdo->prepare("
            SELECT COUNT(*) FROM exigences_iso9001_2015 
            WHERE chapitre = ? AND sous_chapitre = ? AND id_exigence != ?
        ");
        $checkStmt->execute([$chapitre, $sous_chapitre, $id_exigence]);
        $exists = $checkStmt->fetchColumn();
        
        if ($exists > 0) {
            header("Location: exigence_norme_iso.php?error=duplicate");
            exit();
        }
        
        // Mettre à jour l'exigence
        $updateStmt = $pdo->prepare("
            UPDATE exigences_iso9001_2015
            SET chapitre = ?, sous_chapitre = ?, titre_exigence = ?
            WHERE id_exigence = ?
        ");
        
        if ($updateStmt->execute([$chapitre, $sous_chapitre, $titre_exigence, $id_exigence])) {
            header("Location: exigence_norme_iso.php?success=update");
            exit();
        } else {
            header("Location: exigence_norme_iso.php?error=database_error");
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