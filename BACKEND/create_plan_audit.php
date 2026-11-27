<?php
require_once('login-form/identifier.php');   // A01/A07 : session + authentification
require("../param_connexion_bdd/connexiondb.php");

// A05 : ne pas afficher les erreurs à l'écran en production, les journaliser
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: plan_audits.php");
    exit;
}

// Récupération des données du formulaire
$numat = $_POST['numat'] ?? '';
$datesaizi = $_POST['datesaizi'] ?? date('Y-m-d H:i:s');
$idnotification_audit = $_POST['idnotification_audit'] ?? '';
$idprogramme_audit = $_POST['idprogramme_audit'] ?? '';

// Périmètres d'audit
$perimetre_audit_serv = isset($_POST['perimetre_audit_serv']) ? 1 : 0;
$preciser_service = $_POST['preciser_service'] ?? '';
$perimetre_audit_proces = isset($_POST['perimetre_audit_proces']) ? 1 : 0;
$precise_processus = isset($_POST['precise_processus']) ? implode(', ', (array)$_POST['precise_processus']) : '';
$perimetre_audit_activ = isset($_POST['perimetre_audit_activ']) ? 1 : 0;
$precise_activite = $_POST['precise_activite'] ?? '';
$perimetre_audit_site = isset($_POST['perimetre_audit_site']) ? 1 : 0;
$precise_site = $_POST['precise_site'] ?? '';

// Répartition
$repartition = $_POST['repartition'] ?? [];

/**
 * Affiche un message SweetAlert puis redirige (sortie unique, échappée).
 */
function fin_plan_audit($titre, $texte, $icone) {
    $t = json_encode($titre, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    $x = json_encode($texte, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    $i = json_encode($icone, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({ title: $t, text: $x, icon: $i, confirmButtonText: 'OK', confirmButtonColor: '#03224c' })
                .then(() => { window.location.href = 'plan_audits.php'; });
        });
    </script>";
    exit;
}

try {
    $pdo->beginTransaction();

    // Insertion du plan
    $sql_plan = "INSERT INTO plan_audit_interne_smq (
        idnotification_audit, idprogramme_audit, perimetre_audit_serv,
        preciser_service, precise_processus, precise_activite, precise_site,
        perimetre_audit_proces, perimetre_audit_activ, perimetre_audit_site,
        numat, datesaizi
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt_plan = $pdo->prepare($sql_plan);
    $stmt_plan->execute([
        $idnotification_audit,
        $idprogramme_audit,
        $perimetre_audit_serv,
        $preciser_service,
        $precise_processus,
        $precise_activite,
        $precise_site,
        $perimetre_audit_proces,
        $perimetre_audit_activ,
        $perimetre_audit_site,
        $numat,
        $datesaizi
    ]);

    $idplan_audit_interne = $pdo->lastInsertId();

    // Insertion de la répartition (idreparation_plan_audit généré par AUTO_INCREMENT)
    if (!empty($repartition) && is_array($repartition)) {
        $sql_repartition = "INSERT INTO plan_audit_interne_repartition_smq (
            idplan_audit_interne, idprocessus, exigence_audit,
            auditeur, date, heure_debut, heure_fin
        ) VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt_repartition = $pdo->prepare($sql_repartition);

        foreach ($repartition as $row) {
            $exigences = isset($row['exigence_audit']) ? implode(', ', (array)$row['exigence_audit']) : '';
            $auditeurs = isset($row['auditeur']) ? implode(', ', (array)$row['auditeur']) : '';

            $stmt_repartition->execute([
                $idplan_audit_interne,
                $row['idprocessus'] ?? null,
                $exigences,
                $auditeurs,
                (!empty($row['date']) ? $row['date'] : null),
                (!empty($row['heure_debut']) ? $row['heure_debut'] : null),
                (!empty($row['heure_fin']) ? $row['heure_fin'] : null)
            ]);
        }
    }

    // Dates de la notification
    $sql_notif_dates = "SELECT date_periode_debut, date_periode_fin
                        FROM notification_audit_smq
                        WHERE idnotification_audit = ?";
    $stmt_notif_dates = $pdo->prepare($sql_notif_dates);
    $stmt_notif_dates->execute([$idnotification_audit]);
    $dates_notif = $stmt_notif_dates->fetch(PDO::FETCH_ASSOC);

    // Mettre à jour le programme
    $sql_update_programme = "UPDATE programme_audit_smq
                            SET statut = 'Réalisé',
                                daterealise_audit_debut = ?,
                                daterealise_audit_fin = ?
                            WHERE idprogramme_audit = ?";
    $stmt_update = $pdo->prepare($sql_update_programme);
    $stmt_update->execute([
        $dates_notif['date_periode_debut'] ?? null,
        $dates_notif['date_periode_fin'] ?? null,
        $idprogramme_audit
    ]);

    // Marquer la notification comme ayant un plan
    $stmt_update_notif = $pdo->prepare(
        "UPDATE notification_audit_smq SET plan_audit_realise = 'OUI' WHERE idnotification_audit = ?"
    );
    $stmt_update_notif->execute([$idnotification_audit]);

    $pdo->commit();

    fin_plan_audit('Succès !', "Plan d'audit créé avec succès ! ID: " . $idplan_audit_interne, 'success');

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('create_plan_audit: ' . $e->getMessage());
    fin_plan_audit('Erreur !', "Erreur serveur lors de la création du plan d'audit.", 'error');
}
?>