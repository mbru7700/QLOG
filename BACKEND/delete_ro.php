<?php
/**
 * delete_ro.php
 * -----------------------------------------------------------------------------
 * Suppression d'un risque et de ses actions. CSRF + habilitation.
 * Refuse la suppression si une action a deja alimente le PAC (tracabilite),
 * sauf pour la cellule qualite / l'administrateur.
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('ro_commun.php');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') ro_json(['success' => false, 'message' => 'Methode non autorisee.']);
    if (!acc_csrf_check()) ro_json(['success' => false, 'message' => 'Jeton de securite invalide.']);

    $idro = acc_valid_id($_POST['idro'] ?? '');
    if ($idro === false) ro_json(['success' => false, 'message' => 'Identifiant invalide.']);

    $codeservUser = $_SESSION['codeserv'] ?? '';

    $st = $pdo->prepare("SELECT idprocessus, codeserv_direct FROM risque_opportunite_smq WHERE idro = ?");
    $st->execute([$idro]);
    $ro = $st->fetch(PDO::FETCH_ASSOC);
    if (!$ro) ro_json(['success' => false, 'message' => 'Risque introuvable.']);
    if (!ro_peut_gerer($ro['idprocessus'], $ro['codeserv_direct'], $codeservUser)) {
        ro_json(['success' => false, 'message' => "Vous n'etes pas habilite sur ce risque."]);
    }

    // Une action deja validee (PAC genere) bloque la suppression pour un pilote.
    $chk = $pdo->prepare("SELECT COUNT(*) FROM ro_action_smq WHERE idro = ? AND idpac_genere IS NOT NULL");
    $chk->execute([$idro]);
    if ((int)$chk->fetchColumn() > 0 && !acc_acces_total()) {
        ro_json(['success' => false, 'message' => "Ce risque a deja alimente le PAC et ne peut etre supprime. Contactez la cellule qualite."]);
    }

    $pdo->beginTransaction();
    $pdo->prepare("DELETE FROM ro_action_smq WHERE idro = ?")->execute([$idro]);
    $pdo->prepare("DELETE FROM risque_opportunite_smq WHERE idro = ?")->execute([$idro]);
    $pdo->commit();

    ro_json(['success' => true, 'message' => 'Risque supprime.']);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('delete_ro: ' . $e->getMessage());
    ro_json(['success' => false, 'message' => 'Erreur serveur.']);
}