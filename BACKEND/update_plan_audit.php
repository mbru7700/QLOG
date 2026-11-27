<?php
/**
 * Mise à jour d'un plan d'audit interne et de sa répartition
 * ----------------------------------------------------------
 * Sécurité OWASP Top 10 :
 *  - A01 (Contrôle d'accès)   : authentification obligatoire via identifier.php
 *  - A01 (CSRF)               : jeton CSRF vérifié par hash_equals
 *  - A03 (Injection SQL)      : PDO + requêtes préparées uniquement, zéro concaténation
 *  - A05 (Mauvaise config)    : display_errors OFF, log_errors ON
 *  - Validation d'entrée      : identifiants INT ZEROFILL validés par ctype_digit
 *
 * CORRECTIF MÉTIER :
 *  La répartition est désormais mise à jour EN PLACE, ligne par ligne, via sa
 *  clé étrangère idreparation_plan_audit. Les modifications (date, heures,
 *  processus, exigences, auditeurs) sont donc prises en compte MÊME quand des
 *  fiches de synthèse sont déjà rattachées, sans jamais régénérer les ids
 *  (le lien fiche -> répartition reste intact).
 *  - Ligne existante (id fourni)  -> UPDATE en place
 *  - Ligne nouvelle (sans id)     -> INSERT
 *  - Ligne retirée du formulaire  -> DELETE, SAUF si une fiche y est rattachée
 */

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

// A01 (CSRF) : vérification du jeton
$csrf_recu = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !is_string($csrf_recu) || !hash_equals($_SESSION['csrf_token'], $csrf_recu)) {
    header("Location: plan_audits.php?message=" . urlencode("Jeton de sécurité invalide. Veuillez recharger la page.") . "&type=error");
    exit;
}

// Récupération des données du formulaire
$raw_idplan           = (string)($_POST['idplan_audit_interne'] ?? '');
$idnotification_audit = $_POST['idnotification_audit'] ?? '';
$idprogramme_audit    = $_POST['idprogramme_audit'] ?? '';

// Périmètres d'audit
$perimetre_audit_serv   = isset($_POST['perimetre_audit_serv']) ? 1 : 0;
$preciser_service       = $_POST['preciser_service'] ?? '';
$perimetre_audit_proces = isset($_POST['perimetre_audit_proces']) ? 1 : 0;
$precise_processus      = isset($_POST['precise_processus']) ? implode(', ', (array)$_POST['precise_processus']) : '';
$perimetre_audit_activ  = isset($_POST['perimetre_audit_activ']) ? 1 : 0;
$precise_activite       = $_POST['precise_activite'] ?? '';
$perimetre_audit_site   = isset($_POST['perimetre_audit_site']) ? 1 : 0;
$precise_site           = $_POST['precise_site'] ?? '';

// Répartition (tableau indexé ; chaque ligne peut porter un idreparation_plan_audit)
$repartition = $_POST['repartition'] ?? [];
if (!is_array($repartition)) {
    $repartition = [];
}

// Dates de la notification
$notification_date_debut = $_POST['notification_date_debut'] ?? '';
$notification_date_fin   = $_POST['notification_date_fin'] ?? '';

// A03/A04 : validation de l'identifiant (ctype_digit accepte les zéros en tête, INT ZEROFILL)
if ($raw_idplan === '' || !ctype_digit($raw_idplan) || (int)$raw_idplan <= 0) {
    header("Location: plan_audits.php?message=" . urlencode("Identifiant de plan invalide.") . "&type=error");
    exit;
}
$idplan_audit_interne = (int)$raw_idplan;

try {
    $pdo->beginTransaction();

    // 1) Mettre à jour l'en-tête du plan
    $sql_update_plan = "UPDATE plan_audit_interne_smq SET
        idnotification_audit = ?,
        idprogramme_audit = ?,
        perimetre_audit_serv = ?,
        preciser_service = ?,
        precise_processus = ?,
        precise_activite = ?,
        precise_site = ?,
        perimetre_audit_proces = ?,
        perimetre_audit_activ = ?,
        perimetre_audit_site = ?
        WHERE idplan_audit_interne = ?";
    $stmt_plan = $pdo->prepare($sql_update_plan);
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
        $idplan_audit_interne
    ]);

    // 2) Répartition : liste des lignes existantes en base
    $stmt_existants = $pdo->prepare(
        "SELECT idreparation_plan_audit FROM plan_audit_interne_repartition_smq WHERE idplan_audit_interne = ?"
    );
    $stmt_existants->execute([$idplan_audit_interne]);
    $idsExistants = array_map('strval', $stmt_existants->fetchAll(PDO::FETCH_COLUMN));

    // Lignes de répartition protégées (une fiche de synthèse y est rattachée)
    $stmt_verrou = $pdo->prepare(
        "SELECT DISTINCT idreparation_plan_audit
         FROM fiche_synthese_audit_smq
         WHERE idplan_audit_interne = ? AND idreparation_plan_audit IS NOT NULL"
    );
    $stmt_verrou->execute([$idplan_audit_interne]);
    $idsVerrouilles = array_map('strval', $stmt_verrou->fetchAll(PDO::FETCH_COLUMN));

    // Requêtes préparées pour l'UPSERT
    $stmt_update_rep = $pdo->prepare(
        "UPDATE plan_audit_interne_repartition_smq
         SET idprocessus = ?, exigence_audit = ?, auditeur = ?, date = ?, heure_debut = ?, heure_fin = ?
         WHERE idreparation_plan_audit = ? AND idplan_audit_interne = ?"
    );
    $stmt_insert_rep = $pdo->prepare(
        "INSERT INTO plan_audit_interne_repartition_smq
            (idplan_audit_interne, idprocessus, exigence_audit, auditeur, date, heure_debut, heure_fin)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    $idsConserves = [];   // ids existants effectivement présents dans le formulaire

    foreach ($repartition as $row) {
        if (!is_array($row)) {
            continue;
        }
        $rid       = isset($row['idreparation_plan_audit']) ? (string)$row['idreparation_plan_audit'] : '';
        $idproc    = (!empty($row['idprocessus']) ? $row['idprocessus'] : null);
        $exigences = isset($row['exigence_audit']) ? implode(', ', (array)$row['exigence_audit']) : '';
        $auditeurs = isset($row['auditeur']) ? implode(', ', (array)$row['auditeur']) : '';
        $d         = (!empty($row['date']) ? $row['date'] : null);
        $hd        = (!empty($row['heure_debut']) ? $row['heure_debut'] : null);
        $hf        = (!empty($row['heure_fin']) ? $row['heure_fin'] : null);

        if ($rid !== '' && ctype_digit($rid) && in_array($rid, $idsExistants, true)) {
            // Ligne existante : mise à jour EN PLACE (id conservé => fiches intactes)
            $stmt_update_rep->execute([$idproc, $exigences, $auditeurs, $d, $hd, $hf, (int)$rid, $idplan_audit_interne]);
            $idsConserves[] = $rid;
        } else {
            // Nouvelle ligne : insertion
            $stmt_insert_rep->execute([$idplan_audit_interne, $idproc, $exigences, $auditeurs, $d, $hd, $hf]);
        }
    }

    // 3) Supprimer les lignes retirées du formulaire, SAUF celles rattachées à une fiche
    $lignes_protegees = 0;
    $stmt_delete_rep = $pdo->prepare(
        "DELETE FROM plan_audit_interne_repartition_smq
         WHERE idreparation_plan_audit = ? AND idplan_audit_interne = ?"
    );
    foreach ($idsExistants as $exId) {
        if (!in_array($exId, $idsConserves, true)) {
            if (in_array($exId, $idsVerrouilles, true)) {
                $lignes_protegees++;   // fiche rattachée : on ne supprime pas
                continue;
            }
            $stmt_delete_rep->execute([(int)$exId, $idplan_audit_interne]);
        }
    }

    // 4) Dates du programme (dd/mm/yyyy -> yyyy-mm-dd)
    $date_debut_mysql = !empty($notification_date_debut) ? date('Y-m-d', strtotime(str_replace('/', '-', $notification_date_debut))) : null;
    $date_fin_mysql   = !empty($notification_date_fin) ? date('Y-m-d', strtotime(str_replace('/', '-', $notification_date_fin))) : null;

    $sql_update_programme = "UPDATE programme_audit_smq
                             SET statut = 'Réalisé',
                                 daterealise_audit_debut = ?,
                                 daterealise_audit_fin = ?
                             WHERE idprogramme_audit = ?";
    $stmt_update_prog = $pdo->prepare($sql_update_programme);
    $stmt_update_prog->execute([$date_debut_mysql, $date_fin_mysql, $idprogramme_audit]);

    $pdo->commit();

    $msg = "Plan d'audit modifié avec succès !";
    if ($lignes_protegees > 0) {
        $msg .= " (" . $lignes_protegees . " ligne(s) de répartition conservée(s) car des fiches de synthèse y sont rattachées : modifiées mais non supprimables.)";
    }
    header("Location: plan_audits.php?message=" . urlencode($msg) . "&type=success");
    exit;

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('update_plan_audit: ' . $e->getMessage());
    header("Location: plan_audits.php?message=" . urlencode("Erreur serveur lors de la modification du plan.") . "&type=error");
    exit;
}
?>