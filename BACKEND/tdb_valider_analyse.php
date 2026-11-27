<?php
/**
 * tdb_valider_analyse.php
 * -----------------------------------------------------------------------------
 * Appreciation d'une analyse de contre-performance par la cellule qualite.
 *   decision = 'oui' -> l'analyse alimente automatiquement le PAC
 *                       (plan_amelioration_continu_smq) et passe a « Valide ».
 *   decision = 'non' -> l'analyse passe a « Rejete » avec motif, et le pilote
 *                       qui l'a proposee recoit une notification interne.
 *
 * Correspondances vers le PAC :
 *   Indicateur non atteint   -> description_constat
 *   Causes de la non-atteinte -> causes_constat
 *   Actions d'amelioration   -> actions_correctives
 *   Delai de mise en oeuvre  -> date_fin_prevue
 *
 * Reserve a la cellule qualite / administrateur (acc_acces_total()).
 * Securite (OWASP) : CSRF, controle d'acces, PDO prepare, transaction.
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('tdb_commun.php');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') tdb_json(['success' => false, 'message' => 'Methode non autorisee.']);
    if (!acc_csrf_check()) tdb_json(['success' => false, 'message' => 'Jeton de securite invalide.']);
    if (!acc_acces_total()) tdb_json(['success' => false, 'message' => 'Seule la cellule qualite peut valider une analyse.']);

    $idanalyse = acc_valid_id($_POST['idanalyse'] ?? '');
    if ($idanalyse === false) tdb_json(['success' => false, 'message' => 'Analyse invalide.']);

    $decision = strtolower(trim((string)($_POST['decision'] ?? '')));
    if ($decision !== 'oui' && $decision !== 'non') tdb_json(['success' => false, 'message' => 'Decision invalide.']);

    $numatCQ = $_SESSION['numat'] ?? null;
    $now = date('Y-m-d H:i:s');

    $st = $pdo->prepare("SELECT a.*, COALESCE(a.libelle_indicateur, i.libelle) AS indicateur_libelle
                         FROM tdb_analyse_smq a
                         LEFT JOIN tdb_indicateur_smq i ON i.idindicateur = a.idindicateur
                         WHERE a.idanalyse = ?");
    $st->execute([$idanalyse]);
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if (!$a) tdb_json(['success' => false, 'message' => 'Analyse introuvable.']);
    if (($a['statut_validation'] ?? '') !== 'En attente') {
        tdb_json(['success' => false, 'message' => 'Cette analyse a deja ete traitee (' . htmlspecialchars((string)$a['statut_validation']) . ').']);
    }

    $pdo->beginTransaction();

    if ($decision === 'oui') {
        // Correspondances vers le PAC :
        //   nature_constat fixe a 'AA', idorigine_source fixe a 14,
        //   causes -> causes_constat, actions d'amelioration -> correction,
        //   delai -> date_fin_prevue. description_constat n'est plus alimente.
        $idOrigine = 14;
        $nature    = 'AA';
        $delai     = (!empty($a['delai']) && $a['delai'] !== '0000-00-00') ? $a['delai'] : '';

        $sqlPac = "INSERT INTO plan_amelioration_continu_smq (
            description_constat, nature_constat, idorigine_source, impact_constat,
            correction, delai_correction, causes_constat, actions_correctives,
            idprocessus, collaborateurs, date_fin_prevue, date_report_1,
            date_report_2, acceptation_pac, ref_preuves_mise_en_oeuvre,
            date_mise_en_oeuvre, date_verification_efficacite, action_efficace,
            nouveaux_risques_opportunites, statut, commentaire, numat, datesaizi,
            idresponsable, nouvo_risque, critere_verification, comater_acceptation_pac,
            ref_preuve_dispo_server, acceptation_datereport1, acceptation_datereport2
        ) VALUES (
            '', :nature_constat, :idorigine_source, '',
            :correction, '', :causes_constat, '',
            :idprocessus, '', :date_fin_prevue, '',
            '', '', '',
            '', '', '',
            '', 'Ouvert', '', :numat, :datesaizi,
            NULL, '', '', '',
            '', '', ''
        )";
        $sp = $pdo->prepare($sqlPac);
        $sp->execute([
            ':nature_constat'   => $nature,
            ':idorigine_source' => $idOrigine,
            ':correction'       => (string)$a['actions_amelioration'],
            ':causes_constat'   => (string)$a['causes'],
            ':idprocessus'      => $a['idprocessus'] ?: null,
            ':date_fin_prevue'  => $delai,
            ':numat'            => $numatCQ,
            ':datesaizi'        => date('d-m-Y H:i:s'),
        ]);
        $idpac = (int)$pdo->lastInsertId();

        $up = $pdo->prepare("UPDATE tdb_analyse_smq
                SET statut_validation = 'Valide', motif_rejet = NULL,
                    valide_numat = :numat, date_validation = :dt, idpac_genere = :idpac
                WHERE idanalyse = :ida AND statut_validation = 'En attente'");
        $up->execute([':numat' => $numatCQ, ':dt' => $now, ':idpac' => $idpac, ':ida' => $idanalyse]);

        $pdo->commit();
        tdb_json(['success' => true, 'message' => 'Analyse validee. Le PAC a ete alimente automatiquement.', 'idpac' => $idpac]);

    } else {
        $motif = trim((string)($_POST['motif'] ?? ''));
        if ($motif === '') { $pdo->rollBack(); tdb_json(['success' => false, 'message' => 'Le motif de rejet est obligatoire.']); }
        if (mb_strlen($motif) > 5000) $motif = mb_substr($motif, 0, 5000);

        $up = $pdo->prepare("UPDATE tdb_analyse_smq
                SET statut_validation = 'Rejete', motif_rejet = :motif,
                    valide_numat = :numat, date_validation = :dt
                WHERE idanalyse = :ida AND statut_validation = 'En attente'");
        $up->execute([':motif' => $motif, ':numat' => $numatCQ, ':dt' => $now, ':ida' => $idanalyse]);

        if (!empty($a['numat'])) {
            $msg = "Votre analyse de contre-performance (" . (string)$a['indicateur_libelle'] . ") n'a pas ete validee par la cellule qualite.";
            $nt = $pdo->prepare("INSERT INTO tdb_notification_smq
                    (numat_destinataire, idanalyse, type_notif, titre, message, motif, lu, date_creation)
                    VALUES (:dest, :ida, 'REJET', :titre, :message, :motif, 0, :dt)");
            $nt->execute([
                ':dest' => (int)$a['numat'], ':ida' => $idanalyse,
                ':titre' => 'Analyse de contre-performance non validee',
                ':message' => $msg, ':motif' => $motif, ':dt' => $now,
            ]);
        }

        $pdo->commit();
        tdb_json(['success' => true, 'message' => 'Analyse rejetee. Le pilote a ete notifie du motif.']);
    }

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('tdb_valider_analyse: ' . $e->getMessage());
    tdb_json(['success' => false, 'message' => 'Erreur serveur lors de la validation.']);
}