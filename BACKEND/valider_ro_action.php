<?php
/**
 * valider_ro_action.php
 * -----------------------------------------------------------------------------
 * Appreciation d'une action de risque par la cellule qualite.
 *   decision = 'oui' -> l'action alimente automatiquement le PAC
 *                       (plan_amelioration_continu_smq) et passe a « Valide ».
 *   decision = 'non' -> l'action passe a « Rejete » avec motif, et le pilote
 *                       createur du RO recoit une notification interne (push).
 *
 * Reserve a la cellule qualite / administrateur (acc_acces_total()).
 * CSRF + PDO prepare + transaction.
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('ro_commun.php');

// Origine « Analyse des risques et opportunites » dans origine_source_smq.
const RO_IDORIGINE_SOURCE = 2;

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') ro_json(['success' => false, 'message' => 'Methode non autorisee.']);
    if (!acc_csrf_check()) ro_json(['success' => false, 'message' => 'Jeton de securite invalide.']);
    if (!acc_acces_total()) ro_json(['success' => false, 'message' => 'Seule la cellule qualite peut valider une action.']);

    $idAction = acc_valid_id($_POST['idro_action'] ?? '');
    if ($idAction === false) ro_json(['success' => false, 'message' => 'Action invalide.']);

    $decision = strtolower(trim((string)($_POST['decision'] ?? '')));
    if ($decision !== 'oui' && $decision !== 'non') ro_json(['success' => false, 'message' => 'Decision invalide.']);

    $numatCQ = $_SESSION['numat'] ?? null;
    $now = date('Y-m-d H:i:s');

    // Charger l'action + le risque parent.
    $st = $pdo->prepare(
        "SELECT a.idro_action, a.idro, a.action_mettre_oeuvre, a.idresponsable,
                a.echeance, a.statut_validation, a.idpac_genere,
                ro.description_risque, ro.niveau_exposition,
                ro.idprocessus, ro.codeserv_direct, ro.numat AS numat_pilote
         FROM ro_action_smq a
         JOIN risque_opportunite_smq ro ON ro.idro = a.idro
         WHERE a.idro_action = ?");
    $st->execute([$idAction]);
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if (!$a) ro_json(['success' => false, 'message' => 'Action introuvable.']);
    if ($a['statut_validation'] !== 'En attente') {
        ro_json(['success' => false, 'message' => 'Cette action a deja ete traitee (' . htmlspecialchars($a['statut_validation']) . ').']);
    }

    $pdo->beginTransaction();

    if ($decision === 'oui') {
        // ---- Nature du constat selon le niveau d'exposition -----------------
        //   INACCEPTABLE -> NC (non-conformite)
        //   SURVEILLANCE -> PS (point sensible / surveillance)
        //   ACCEPTABLE   -> PA (point d'amelioration / acceptable)
        switch ($a['niveau_exposition']) {
            case 'INACCEPTABLE': $natureConstat = 'NC'; break;
            case 'SURVEILLANCE': $natureConstat = 'PS'; break;
            case 'ACCEPTABLE':   $natureConstat = 'PA'; break;
            default:             $natureConstat = 'PA'; break;
        }
        // ---- Alimentation automatique du PAC --------------------------------
        $sqlPac = "INSERT INTO plan_amelioration_continu_smq
            (nature_constat, idorigine_source, idprocessus,
             actions_correctives, date_fin_prevue, statut, numat, datesaizi,
             idresponsable, codeserv_direct,
             nouvo_risque, critere_verification, comater_acceptation_pac,
             ref_preuve_dispo_server, acceptation_datereport1, acceptation_datereport2)
            VALUES
            (:nature_constat, :idorigine_source, :idprocessus,
             :actions_correctives, :date_fin_prevue, 'Ouvert', :numat, :datesaizi,
             :idresponsable, :codeserv_direct,
             '', '', '', '', '', '')";
        $sp = $pdo->prepare($sqlPac);
        $sp->execute([
            ':nature_constat'      => $natureConstat,
            ':idorigine_source'    => RO_IDORIGINE_SOURCE,
            ':idprocessus'         => $a['idprocessus'] ?: null,
            ':actions_correctives' => $a['action_mettre_oeuvre'],
            ':date_fin_prevue'     => $a['echeance'],
            ':numat'               => $numatCQ,
            ':datesaizi'           => $now,
            ':idresponsable'       => $a['idresponsable'] ?: null,
            ':codeserv_direct'     => $a['codeserv_direct'] !== null ? (int)$a['codeserv_direct'] : null,
        ]);
        $idpac = (int)$pdo->lastInsertId();

        $up = $pdo->prepare("UPDATE ro_action_smq
                SET statut_validation = 'Valide', motif_rejet = NULL,
                    valide_numat = :numat, date_validation = :dt, idpac_genere = :idpac
                WHERE idro_action = :ida AND statut_validation = 'En attente'");
        $up->execute([':numat' => $numatCQ, ':dt' => $now, ':idpac' => $idpac, ':ida' => $idAction]);

        $pdo->commit();
        ro_json(['success' => true, 'message' => 'Action validee. Le PAC a ete alimente automatiquement.', 'idpac' => $idpac]);

    } else {
        // ---- Rejet avec motif + notification au pilote ----------------------
        $motif = trim((string)($_POST['motif'] ?? ''));
        if ($motif === '') { $pdo->rollBack(); ro_json(['success' => false, 'message' => 'Le motif de rejet est obligatoire.']); }
        if (mb_strlen($motif) > 5000) $motif = mb_substr($motif, 0, 5000);

        $up = $pdo->prepare("UPDATE ro_action_smq
                SET statut_validation = 'Rejete', motif_rejet = :motif,
                    valide_numat = :numat, date_validation = :dt
                WHERE idro_action = :ida AND statut_validation = 'En attente'");
        $up->execute([':motif' => $motif, ':numat' => $numatCQ, ':dt' => $now, ':ida' => $idAction]);

        if ($a['numat_pilote'] !== null && $a['numat_pilote'] !== '') {
            $msg = "Votre action de risque (RO no " . (int)$a['idro'] . ") n'a pas ete validee par la cellule qualite.";
            $nt = $pdo->prepare("INSERT INTO notification_ro_smq
                    (numat_destinataire, idro, idro_action, type_notif, titre, message, motif, lu, date_creation)
                    VALUES (:dest, :idro, :ida, 'REJET', :titre, :message, :motif, 0, :dt)");
            $nt->execute([
                ':dest' => (int)$a['numat_pilote'],
                ':idro' => (int)$a['idro'],
                ':ida'  => $idAction,
                ':titre' => 'Action de risque non validee',
                ':message' => $msg,
                ':motif' => $motif,
                ':dt' => $now,
            ]);
        }

        $pdo->commit();
        ro_json(['success' => true, 'message' => 'Action rejetee. Le pilote a ete notifie du motif.']);
    }

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('valider_ro_action: ' . $e->getMessage());
    ro_json(['success' => false, 'message' => "Erreur serveur lors de la validation."]);
}