<?php
/**
 * get_ro.php
 * -----------------------------------------------------------------------------
 * Retourne en JSON le detail d'un risque et ses actions, pour consultation ou
 * edition. Verifie l'habilitation de l'utilisateur sur le processus/service.
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('ro_commun.php');

try {
    $idro = acc_valid_id($_GET['idro'] ?? '');
    if ($idro === false) ro_json(['success' => false, 'message' => 'Identifiant invalide.']);

    $codeservUser = $_SESSION['codeserv'] ?? '';

    $st = $pdo->prepare(
        "SELECT ro.*, p.nomprocessus, p.codeprocessus,
                s.libserv, s.abrevserv
         FROM risque_opportunite_smq ro
         LEFT JOIN processus_smq p ON p.idprocessus = ro.idprocessus
         LEFT JOIN service_anac s  ON s.codeserv = ro.codeserv_direct
         WHERE ro.idro = ?");
    $st->execute([$idro]);
    $ro = $st->fetch(PDO::FETCH_ASSOC);
    if (!$ro) ro_json(['success' => false, 'message' => 'Risque introuvable.']);

    if (!ro_peut_gerer($ro['idprocessus'], $ro['codeserv_direct'], $codeservUser)) {
        ro_json(['success' => false, 'message' => "Acces non autorise a ce risque."]);
    }

    $sa = $pdo->prepare(
        "SELECT a.idro_action, a.action_mettre_oeuvre, a.idresponsable, a.echeance,
                a.statut_validation, a.motif_rejet, a.idpac_genere,
                r.responsable
         FROM ro_action_smq a
         LEFT JOIN responsable_action_smq r ON r.idresponsable = a.idresponsable
         WHERE a.idro = ? ORDER BY a.idro_action");
    $sa->execute([$idro]);
    $actions = $sa->fetchAll(PDO::FETCH_ASSOC);

    ro_json(['success' => true, 'ro' => $ro, 'actions' => $actions]);

} catch (Throwable $e) {
    error_log('get_ro: ' . $e->getMessage());
    ro_json(['success' => false, 'message' => 'Erreur serveur.']);
}