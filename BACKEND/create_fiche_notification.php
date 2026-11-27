<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Récupération des données du formulaire
    $numat = $_POST['numat'] ?? '';
    $datesaizi = $_POST['datesaizi'] ?? '';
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

    // Vérifier si des processus ont été sélectionnés
    if (empty($processus)) {
        echo "
        <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                Swal.fire({
                    title: 'Erreur !',
                    text: 'Veuillez sélectionner au moins un processus',
                    icon: 'error',
                    confirmButtonText: 'OK'
                }).then(() => {
                    window.history.back();
                });
            });
        </script>
        ";
        exit;
    }

    // Vérifier si des auditeurs ont été sélectionnés
    if (empty($auditeurs)) {
        echo "
        <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                Swal.fire({
                    title: 'Erreur !',
                    text: 'Veuillez sélectionner au moins un auditeur',
                    icon: 'error',
                    confirmButtonText: 'OK'
                }).then(() => {
                    window.history.back();
                });
            });
        </script>
        ";
        exit;
    }

    try {
        // Générer le numéro de notification automatiquement
        $numero_notif = generateNumeroNotif($pdo);

        // Commencer une transaction
        $pdo->beginTransaction();

        // Insertion dans la table notification_audit_smq
        $sql_notification = "INSERT INTO notification_audit_smq (
            numero_notif, numat, date_notif, observation_notif, date_periode_debut, 
            date_periode_fin, responsable_auditeurs, objectif_audit, type_audits, annee_notif
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt_notification = $pdo->prepare($sql_notification);
        $stmt_notification->execute([
            $numero_notif,
            $numat,
            $date_notif,
            $observation_notif,
            $date_periode_debut,
            $date_periode_fin,
            $responsable_auditeurs,
            $objectif_audit,
            $type_audits,
            $annee_notif
        ]);

        // Récupérer l'ID de la notification insérée
        $idnotification_audit = $pdo->lastInsertId();

        // Insertion des processus dans processus_notifier_audit_smq
        if (!empty($processus)) {
            $sql_processus = "INSERT INTO processus_notifier_audit_smq (
                idnotification_audit, idprocessus, numat, datesaizi
            ) VALUES (?, ?, ?, ?)";

            $stmt_processus = $pdo->prepare($sql_processus);
            foreach ($processus as $idprocessus) {
                $stmt_processus->execute([
                    $idnotification_audit,
                    $idprocessus,
                    $numat,
                    $datesaizi
                ]);
            }
        }

        // Insertion des auditeurs dans auditeur_notifier_audit_smq
        if (!empty($auditeurs)) {
            $sql_auditeurs = "INSERT INTO auditeur_notifier_audit_smq (
                idnotification_audit, idauditer, numat, datesaizi
            ) VALUES (?, ?, ?, ?)";

            $stmt_auditeurs = $pdo->prepare($sql_auditeurs);
            foreach ($auditeurs as $idauditer) {
                $stmt_auditeurs->execute([
                    $idnotification_audit,
                    $idauditer,
                    $numat,
                    $datesaizi
                ]);
            }
        }

        // Valider la transaction
        $pdo->commit();

        // Message de succès
        echo "
        <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                Swal.fire({
                    title: 'Succès !',
                    text: 'Fiche de notification créée avec succès ! Numéro: $numero_notif',
                    icon: 'success',
                    confirmButtonText: 'OK'
                }).then(() => {
                    window.location.href = 'fiche_notification.php?message=" . urlencode("✅ Fiche de notification créée avec succès ! Numéro: $numero_notif") . "&type=success';
                });
            });
        </script>
        ";

    } catch (PDOException $e) {
        // Annuler la transaction en cas d'erreur
        $pdo->rollBack();
        
        // Message d'erreur
        echo "
        <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                Swal.fire({
                    title: 'Erreur !',
                    text: 'Erreur lors de la création : " . addslashes($e->getMessage()) . "',
                    icon: 'error',
                    confirmButtonText: 'OK'
                }).then(() => {
                    window.location.href = 'fiche_notification.php?message=" . urlencode("❌ Erreur lors de la création : " . $e->getMessage()) . "&type=error';
                });
            });
        </script>
        ";
    }
} else {
    header("Location: fiche_notification.php");
    exit;
}

// Fonction pour générer le numéro de notification automatiquement
function generateNumeroNotif($pdo) {
    // Récupérer le dernier numéro
    $sql = "SELECT numero_notif FROM notification_audit_smq 
            ORDER BY idnotification_audit DESC 
            LIMIT 1";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $last_notif = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($last_notif && !empty($last_notif['numero_notif'])) {
        // Incrémenter le dernier numéro (3 positions)
        $last_number = intval($last_notif['numero_notif']);
        $new_number = str_pad($last_number + 1, 3, '0', STR_PAD_LEFT);
    } else {
        // Premier numéro
        $new_number = '001';
    }
    
    return $new_number;
}
?>