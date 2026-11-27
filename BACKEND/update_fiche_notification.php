<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Récupération des données du formulaire
    $idnotification_audit = $_POST['idnotification_audit'] ?? '';
    $numat = $_POST['numat'] ?? '';
    $date_notif = $_POST['date_notif'] ?? '';
    $observation_notif = $_POST['observation_notif'] ?? '';
    $date_periode_debut = $_POST['date_periode_debut'] ?? '';
    $date_periode_fin = $_POST['date_periode_fin'] ?? '';
    $responsable_auditeurs = $_POST['responsable_auditeurs'] ?? '';
    $objectif_audit = $_POST['objectif_audit'] ?? '';
    $type_audits = $_POST['type_audits'] ?? '';
    $annee_notif = $_POST['annee_notif'] ?? '';
    $auditeurs = $_POST['auditeurs'] ?? [];
    $processus = $_POST['processus'] ?? [];

    if (empty($idnotification_audit)) {
        header("Location: fiche_notification.php?message=" . urlencode("❌ ID de notification manquant") . "&type=error");
        exit;
    }

    // Vérifier si des processus ont été sélectionnés
    if (empty($processus)) {
        header("Location: fiche_notification.php?message=" . urlencode("❌ Veuillez sélectionner au moins un processus") . "&type=error");
        exit;
    }

    // Vérifier si des auditeurs ont été sélectionnés
    if (empty($auditeurs)) {
        header("Location: fiche_notification.php?message=" . urlencode("❌ Veuillez sélectionner au moins un auditeur") . "&type=error");
        exit;
    }

    try {
        // Commencer une transaction
        $pdo->beginTransaction();

        // Mettre à jour la notification principale
        $sql_update = "UPDATE notification_audit_smq SET
                        date_notif = ?,
                        observation_notif = ?,
                        date_periode_debut = ?,
                        date_periode_fin = ?,
                        responsable_auditeurs = ?,
                        objectif_audit = ?,
                        type_audits = ?,
                        annee_notif = ?
                    WHERE idnotification_audit = ?";

        $stmt_update = $pdo->prepare($sql_update);
        $stmt_update->execute([
            $date_notif,
            $observation_notif,
            $date_periode_debut,
            $date_periode_fin,
            $responsable_auditeurs,
            $objectif_audit,
            $type_audits,
            $annee_notif,
            $idnotification_audit
        ]);

        // Supprimer les anciens processus
        $sql_delete_processus = "DELETE FROM processus_notifier_audit_smq WHERE idnotification_audit = ?";
        $stmt_delete_processus = $pdo->prepare($sql_delete_processus);
        $stmt_delete_processus->execute([$idnotification_audit]);

        // Insérer les nouveaux processus
        if (!empty($processus)) {
            $sql_insert_processus = "INSERT INTO processus_notifier_audit_smq (idnotification_audit, idprocessus, numat, datesaizi) VALUES (?, ?, ?, NOW())";
            $stmt_insert_processus = $pdo->prepare($sql_insert_processus);
            foreach ($processus as $idprocessus) {
                $stmt_insert_processus->execute([$idnotification_audit, $idprocessus, $numat]);
            }
        }

        // Supprimer les anciens auditeurs
        $sql_delete_auditeurs = "DELETE FROM auditeur_notifier_audit_smq WHERE idnotification_audit = ?";
        $stmt_delete_auditeurs = $pdo->prepare($sql_delete_auditeurs);
        $stmt_delete_auditeurs->execute([$idnotification_audit]);

        // Insérer les nouveaux auditeurs
        if (!empty($auditeurs)) {
            $sql_insert_auditeurs = "INSERT INTO auditeur_notifier_audit_smq (idnotification_audit, idauditer, numat, datesaizi) VALUES (?, ?, ?, NOW())";
            $stmt_insert_auditeurs = $pdo->prepare($sql_insert_auditeurs);
            foreach ($auditeurs as $idauditer) {
                $stmt_insert_auditeurs->execute([$idnotification_audit, $idauditer, $numat]);
            }
        }

        // Valider la transaction
        $pdo->commit();

        // Message de succès
        $msg = urlencode("✅ Fiche de notification modifiée avec succès !");
        $type = "success";
        header("Location: fiche_notification.php?message=$msg&type=$type");
        exit;

    } catch (PDOException $e) {
        // Annuler la transaction en cas d'erreur
        $pdo->rollBack();
        
        // Message d'erreur
        $msg = urlencode("❌ Erreur lors de la modification : " . $e->getMessage());
        $type = "error";
        header("Location: fiche_notification.php?message=$msg&type=$type");
        exit;
    }
} else {
    header("Location: fiche_notification.php");
    exit;
}
?>