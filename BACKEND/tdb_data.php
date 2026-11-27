<?php
/**
 * tdb_data.php
 * -----------------------------------------------------------------------------
 * Calcul du tableau de bord d'un processus pour une annee (JSON).
 * Utilise pour le changement d'annee et le rafraichissement apres saisie.
 * Habilitation : un pilote ne voit que ses processus affectes ; admin et
 * cellule qualite voient tout.
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('tdb_commun.php');

try {
    $idprocessus = acc_valid_id($_GET['idprocessus'] ?? '');
    if ($idprocessus === false) tdb_json(['success' => false, 'message' => 'Processus invalide.']);
    if (!tdb_peut_gerer($idprocessus)) tdb_json(['success' => false, 'message' => 'Acces non autorise a ce tableau de bord.']);

    $annee = (int)($_GET['annee'] ?? date('Y'));
    if ($annee < 2000 || $annee > 2100) $annee = (int)date('Y');

    $sp = $pdo->prepare("SELECT codeprocessus, nomprocessus, sponsorprocessus, piloteprocessus, copiloteprocessus
                         FROM processus_smq WHERE idprocessus = ?");
    $sp->execute([$idprocessus]);
    $proc = $sp->fetch(PDO::FETCH_ASSOC) ?: [];

    $dash = tdb_calculer_dashboard($pdo, (int)$idprocessus, $annee);

    tdb_json([
        'success' => true,
        'annee' => $annee,
        'processus' => $proc,
        'dashboard' => $dash,
    ]);

} catch (Throwable $e) {
    error_log('tdb_data: ' . $e->getMessage());
    tdb_json(['success' => false, 'message' => 'Erreur serveur.']);
}