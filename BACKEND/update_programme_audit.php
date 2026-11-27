<?php
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $idprogramme_audit = $_POST['idprogramme_audit'];
    $annee = $_POST['annee'];
    $type_audit = $_POST['type_audit'];
    $systeme_concerne = $_POST['systeme_concerne'];
    $criteres_audit = $_POST['criteres_audit'];
    $processus_concerne = isset($_POST['processus_concerne']) ? implode('; ', $_POST['processus_concerne']) : '';
    $auditeurs = $_POST['auditeurs'];
    $frequence = $_POST['frequence'];
    $periode = $_POST['periode'];
    $statut = $_POST['statut'];
    $observations = $_POST['observations'];
    $current_rapport = $_POST['current_rapport'] ?? '';
    
    // Gestion du fichier rapport
    $rapport_audit = $current_rapport;
    
    if (isset($_FILES['rapport_audit']) && $_FILES['rapport_audit']['error'] == UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/GEDQLOG/';
        
        // Créer le dossier s'il n'existe pas
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $file = $_FILES['rapport_audit'];
        $fileName = $file['name'];
        $fileTmp = $file['tmp_name'];
        $fileSize = $file['size'];
        $fileError = $file['error'];
        
        // Extraire l'extension
        $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        
        // Extensions autorisées
        $allowedExt = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx'];
        
        if (in_array($fileExt, $allowedExt)) {
            if ($fileError === 0) {
                if ($fileSize < 10485760) { // 10MB max
                    // Créer un nom de fichier unique en gardant le nom original
                    // Nettoyer le nom du fichier
                    $safeFileName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $fileName);
                    // Ajouter timestamp pour éviter les conflits
                    $newFileName = time() . '_' . $safeFileName;
                    $fileDestination = $uploadDir . $newFileName;
                    
                    if (move_uploaded_file($fileTmp, $fileDestination)) {
                        // Supprimer l'ancien fichier s'il existe
                        if (!empty($current_rapport) && file_exists($uploadDir . $current_rapport)) {
                            unlink($uploadDir . $current_rapport);
                        }
                        $rapport_audit = $newFileName;
                    } else {
                        header("Location: programme_audits.php?error=upload_error");
                        exit();
                    }
                } else {
                    header("Location: programme_audits.php?error=file_too_large");
                    exit();
                }
            }
        } else {
            header("Location: programme_audits.php?error=invalid_format");
            exit();
        }
    } elseif ($statut !== 'Réalisé' && !empty($current_rapport)) {
        // Si le statut n'est plus "Réalisé" mais qu'il y avait un rapport, le supprimer
        $uploadDir = __DIR__ . '/GEDQLOG/';
        if (file_exists($uploadDir . $current_rapport)) {
            unlink($uploadDir . $current_rapport);
        }
        $rapport_audit = '';
    }
    
    // Mettre à jour la date de réalisation si le statut est "Réalisé"
    $daterealise_audit_debut = null;
    $daterealise_audit_fin = null;
    
    if ($statut === 'Réalisé' && !empty($rapport_audit)) {
        $daterealise_audit_debut = date('Y-m-d');
        $daterealise_audit_fin = date('Y-m-d');
    }
    
    $stmt = $pdo->prepare("UPDATE programme_audit_smq
        SET annee = ?, type_audit = ?, systeme_concerne = ?, criteres_audit = ?, 
            processus_concerne = ?, auditeurs = ?, frequence = ?, periode = ?, 
            statut = ?, observations = ?, rapport_audit = ?,
            daterealise_audit_debut = ?, daterealise_audit_fin = ?
        WHERE idprogramme_audit = ?
    ");

    if ($stmt->execute([$annee, $type_audit, $systeme_concerne, $criteres_audit, 
                       $processus_concerne, $auditeurs, $frequence, $periode, 
                       $statut, $observations, $rapport_audit,
                       $daterealise_audit_debut, $daterealise_audit_fin, $idprogramme_audit])) {
        header("Location: programme_audits.php?success=update");
        exit();
    } else {
        header("Location: programme_audits.php?error=database_error");
        exit();
    }
}
?>