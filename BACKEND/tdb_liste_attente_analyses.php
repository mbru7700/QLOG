<?php
/**
 * tdb_liste_attente_analyses.php
 * -----------------------------------------------------------------------------
 * Analyses de contre-performance en attente de validation par la cellule qualite.
 * Reserve a la cellule qualite / administrateur (acc_acces_total()).
 * Securite (OWASP) : controle d'acces, PDO prepare, JSON assaini.
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('tdb_commun.php');

try {
    if (!acc_acces_total()) tdb_json(['success' => false, 'message' => 'Acces reserve a la cellule qualite.']);

    $idproc = acc_valid_id($_GET['idprocessus'] ?? '');
    $where = ($idproc !== false) ? ' AND a.idprocessus = :idproc ' : '';

    $sql = "SELECT a.idanalyse, a.idprocessus, a.annee, a.mois, a.causes, a.actions_amelioration,
                   a.nature_constat, a.delai, a.datesaizi,
                   COALESCE(a.libelle_indicateur, i.libelle) AS indicateur_libelle,
                   p.codeprocessus, p.nomprocessus
            FROM tdb_analyse_smq a
            LEFT JOIN tdb_indicateur_smq i ON i.idindicateur = a.idindicateur
            LEFT JOIN processus_smq p ON p.idprocessus = a.idprocessus
            WHERE a.statut_validation = 'En attente' " . $where .
           " ORDER BY a.datesaizi DESC, a.idanalyse DESC";
    $st = $pdo->prepare($sql);
    if ($idproc !== false) $st->bindValue(':idproc', $idproc, PDO::PARAM_INT);
    $st->execute();
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $fixUtf8 = function ($v) use (&$fixUtf8) {
        if (is_array($v)) return array_map($fixUtf8, $v);
        if (is_string($v) && !mb_check_encoding($v, 'UTF-8')) return mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
        return $v;
    };
    $rows = $fixUtf8($rows);

    tdb_json(['success' => true, 'total' => count($rows), 'analyses' => $rows]);

} catch (Throwable $e) {
    error_log('tdb_liste_attente_analyses: ' . $e->getMessage());
    tdb_json(['success' => false, 'message' => 'Erreur serveur.']);
}