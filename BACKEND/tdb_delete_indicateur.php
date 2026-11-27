<?php
/**
 * tdb_delete_indicateur.php
 * -----------------------------------------------------------------------------
 * Suppression d'un indicateur et de ses valeurs. CSRF + habilitation.
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('tdb_commun.php');

try {
    // Journal de diagnostic : trace tout appel a la suppression, pour identifier
    // ce qui declencherait un effacement d'indicateur. Fichier BACKEND/tdb_debug.log.
    @file_put_contents(__DIR__ . '/tdb_debug.log',
        date('Y-m-d H:i:s') . " DELETE_INDICATEUR appelé idindicateur=" . ($_POST['idindicateur'] ?? '?')
        . " numat=" . ($_SESSION['numat'] ?? '?') . " ref=" . ($_SERVER['HTTP_REFERER'] ?? '-') . "\n",
        FILE_APPEND);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') tdb_json(['success' => false, 'message' => 'Methode non autorisee.']);
    if (!acc_csrf_check()) tdb_json(['success' => false, 'message' => 'Jeton de securite invalide.']);

    $idindicateur = acc_valid_id($_POST['idindicateur'] ?? '');
    if ($idindicateur === false) tdb_json(['success' => false, 'message' => 'Identifiant invalide.']);

    $st = $pdo->prepare("SELECT idprocessus FROM tdb_indicateur_smq WHERE idindicateur = ?");
    $st->execute([$idindicateur]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) tdb_json(['success' => false, 'message' => 'Indicateur introuvable.']);
    if (!tdb_peut_gerer($row['idprocessus'])) tdb_json(['success' => false, 'message' => "Non habilite sur ce processus."]);

    // Archivage (actif = 0) plutot qu'un effacement physique : l'indicateur et ses
    // valeurs sont conserves en base et simplement masques du tableau de bord.
    // Cela garantit qu'aucune action de l'application ne peut vider la table.
    $up = $pdo->prepare("UPDATE tdb_indicateur_smq SET actif = 0 WHERE idindicateur = :id LIMIT 1");
    $up->bindValue(':id', $idindicateur, PDO::PARAM_INT);
    $up->execute();

    tdb_json(['success' => true, 'message' => 'Indicateur archivé (retiré du tableau de bord).']);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('tdb_delete_indicateur: ' . $e->getMessage());
    tdb_json(['success' => false, 'message' => 'Erreur serveur.']);
}