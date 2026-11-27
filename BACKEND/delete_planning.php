<?php
require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

// Vérifier que l'utilisateur est administrateur
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

if (!$isAdmin) {
    $_SESSION['error_message'] = "Vous n'avez pas les permissions nécessaires pour supprimer un planning.";
    header('Location: tableau_planning_audits.php');
    exit();
}

// Vérifier que l'ID est présent et valide
if (!isset($_GET['id']) || empty($_GET['id'])) {
    $_SESSION['error_message'] = "ID de planning manquant.";
    header('Location: tableau_planning_audits.php');
    exit();
}

$idplanning = (int)$_GET['id'];

if ($idplanning <= 0) {
    $_SESSION['error_message'] = "ID de planning invalide.";
    header('Location: tableau_planning_audits.php');
    exit();
}

try {
    // Vérifier d'abord si le planning existe
    $checkStmt = $pdo->prepare("SELECT * FROM planning_audit_smq WHERE idplanning = ?");
    $checkStmt->execute([$idplanning]);
    $planning = $checkStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$planning) {
        $_SESSION['error_message'] = "Le planning demandé n'existe pas.";
        header('Location: tableau_planning_audits.php');
        exit();
    }
    
    // Préparer et exécuter la suppression
    $deleteStmt = $pdo->prepare("DELETE FROM planning_audit_smq WHERE idplanning = ?");
    $deleteStmt->execute([$idplanning]);
    
    // Vérifier si la suppression a réussi
    if ($deleteStmt->rowCount() > 0) {
        $_SESSION['success_message'] = "Planning supprimé avec succès!";
        
        // Logger l'action
        error_log("SUPPRESSION PLANNING: Planning ID $idplanning supprimé par l'utilisateur " . ($_SESSION['numat'] ?? 'inconnu'));
    } else {
        $_SESSION['error_message'] = "Erreur lors de la suppression du planning.";
    }
    
} catch (PDOException $e) {
    // En cas d'erreur SQL
    $_SESSION['error_message'] = "Erreur technique lors de la suppression : " . $e->getMessage();
    error_log("ERREUR SUPPRESSION PLANNING: " . $e->getMessage());
} catch (Exception $e) {
    // En cas d'autres erreurs
    $_SESSION['error_message'] = "Erreur inattendue : " . $e->getMessage();
    error_log("ERREUR GENERALE SUPPRESSION PLANNING: " . $e->getMessage());
}

// Rediriger vers la page des plannings
header('Location: tableau_planning_audits.php');
exit();
?>