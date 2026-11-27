<?php
session_start();
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        $chapitre = $_POST['chapitre'];
        $sousChapitres = $_POST['sous_chapitre'];
        $titreExigences = $_POST['titre_exigence'];
        
        $successCount = 0;
        $errorCount = 0;
        
        // Préparer la requête d'insertion
        $insertStmt = $pdo->prepare("
            INSERT INTO exigences_iso9001_2015 (chapitre, sous_chapitre, titre_exigence)
            VALUES (?, ?, ?)
        ");
        
        // Préparer la requête de vérification
        $checkStmt = $pdo->prepare("
            SELECT COUNT(*) FROM exigences_iso9001_2015 
            WHERE chapitre = ? AND sous_chapitre = ?
        ");
        
        // Traiter chaque ligne
        for ($i = 0; $i < count($sousChapitres); $i++) {
            $sousChapitre = trim($sousChapitres[$i]);
            $titreExigence = trim($titreExigences[$i]);
            
            // Vérifier si la combinaison chapitre + sous-chapitre existe déjà
            $checkStmt->execute([$chapitre, $sousChapitre]);
            $exists = $checkStmt->fetchColumn();
            
            if ($exists > 0) {
                $errorCount++;
                continue; // Passer à la ligne suivante
            }
            
            // Insérer la nouvelle exigence
            if ($insertStmt->execute([$chapitre, $sousChapitre, $titreExigence])) {
                $successCount++;
            } else {
                $errorCount++;
            }
        }
        
        // Redirection avec message approprié
        if ($successCount > 0) {
            if ($errorCount > 0) {
                // Certaines insertions ont échoué
                header("Location: exigence_norme_iso.php?success=add&warning=partial&success_count=" . $successCount . "&error_count=" . $errorCount);
            } else {
                // Toutes les insertions ont réussi
                header("Location: exigence_norme_iso.php?success=add");
            }
        } else {
            // Toutes les insertions ont échoué
            header("Location: exigence_norme_iso.php?error=duplicate");
        }
        exit();
        
    } catch (PDOException $e) {
        header("Location: exigence_norme_iso.php?error=database_error");
        exit();
    }
} else {
    header("Location: exigence_norme_iso.php");
    exit();
}
?>