<?php
/**
 * tdb_delete_analyse.php
 * -----------------------------------------------------------------------------
 * Suppression d'une analyse de contre-performance. CSRF + habilitation.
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

    // Suppression reservee a la cellule qualite / administration.
    if (!acc_acces_total()) tdb_json(['success' => false, 'message' => "Suppression reservee a la cellule qualite."]);

    $idanalyse = acc_valid_id($_POST['idanalyse'] ?? '');
    if ($idanalyse === false) tdb_json(['success' => false, 'message' => 'Identifiant invalide.']);

    $st = $pdo->prepare("SELECT idprocessus FROM tdb_analyse_smq WHERE idanalyse = ?");
    $st->execute([$idanalyse]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) tdb_json(['success' => false, 'message' => 'Analyse introuvable.']);

    $del = $pdo->prepare("DELETE FROM tdb_analyse_smq WHERE idanalyse = :id LIMIT 1");
    $del->bindValue(':id', $idanalyse, PDO::PARAM_INT);
    $del->execute();

    tdb_json(['success' => true, 'message' => 'Analyse supprimee.']);

} catch (Throwable $e) {
    error_log('tdb_delete_analyse: ' . $e->getMessage());
    tdb_json(['success' => false, 'message' => 'Erreur serveur.']);
}