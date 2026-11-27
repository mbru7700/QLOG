<?php
/**
 * tdb_get_indicateur.php
 * -----------------------------------------------------------------------------
 * Detail d'un indicateur (pour edition) + ses valeurs mensuelles d'une annee.
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('tdb_commun.php');

try {
    $idindicateur = acc_valid_id($_GET['idindicateur'] ?? '');
    if ($idindicateur === false) tdb_json(['success' => false, 'message' => 'Identifiant invalide.']);

    $st = $pdo->prepare("SELECT i.*, r.responsable AS responsable_nom
                         FROM tdb_indicateur_smq i
                         LEFT JOIN responsable_action_smq r ON r.idresponsable = i.idresponsable
                         WHERE i.idindicateur = ?");
    $st->execute([$idindicateur]);
    $ind = $st->fetch(PDO::FETCH_ASSOC);
    if (!$ind) tdb_json(['success' => false, 'message' => 'Indicateur introuvable.']);
    if (!tdb_peut_gerer($ind['idprocessus'])) tdb_json(['success' => false, 'message' => 'Acces non autorise.']);

    $annee = (int)($_GET['annee'] ?? date('Y'));
    if ($annee < 2000 || $annee > 2100) $annee = (int)date('Y');

    $sv = $pdo->prepare("SELECT * FROM tdb_valeur_smq WHERE idindicateur = ? AND annee = ?");
    $sv->execute([$idindicateur, $annee]);
    $valeurs = [];
    foreach ($sv->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $valeurs[(int)$r['mois']] = [
            'num' => $r['numerateur'], 'den' => $r['denominateur'],
            'ope' => tdb_decode_ope($r['operandes_json'] ?? null),
        ];
    }

    tdb_json(['success' => true, 'indicateur' => $ind, 'annee' => $annee, 'valeurs' => $valeurs]);

} catch (Throwable $e) {
    error_log('tdb_get_indicateur: ' . $e->getMessage());
    tdb_json(['success' => false, 'message' => 'Erreur serveur.']);
}