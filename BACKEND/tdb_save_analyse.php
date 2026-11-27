=<?php
/**
 * tdb_save_analyse.php
 * -----------------------------------------------------------------------------
 * Proposition (ou re-soumission) d'une analyse de contre-performance par le
 * pilote du processus. L'analyse est enregistree dans tdb_analyse_smq avec le
 * statut « En attente ». La cellule qualite la valide ou la rejette ensuite.
 *
 * Si un idanalyse rejete (ou deja en attente) du meme processus est fourni,
 * l'analyse est mise a jour et renvoyee en validation (« reanalyser »), au lieu
 * de creer un doublon.
 *
 * Tous les champs sont obligatoires : indicateur, mois, causes, actions, delai.
 *
 * Securite (OWASP) : CSRF, habilitation sur le processus, PDO prepare,
 * validation serveur, sortie JSON.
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

    $numatUser = $_SESSION['numat'] ?? null;

    $idprocessus = acc_valid_id($_POST['idprocessus'] ?? '');
    if ($idprocessus === false) tdb_json(['success' => false, 'message' => 'Processus invalide.']);
    if (!tdb_peut_gerer($idprocessus)) tdb_json(['success' => false, 'message' => "Vous n'etes pas habilite sur ce processus."]);

    $annee = (int)($_POST['annee'] ?? date('Y'));
    if ($annee < 2000 || $annee > 2100) $annee = (int)date('Y');

    // Indicateur : identifiant optionnel (s'il appartient au processus) + libelle obligatoire.
    $idindicateur = null;
    $idRaw = acc_valid_id($_POST['idindicateur'] ?? '');
    if ($idRaw !== false) {
        $ck = $pdo->prepare("SELECT idprocessus FROM tdb_indicateur_smq WHERE idindicateur = ?");
        $ck->execute([$idRaw]);
        $ri = $ck->fetch(PDO::FETCH_ASSOC);
        if ($ri && (int)$ri['idprocessus'] === (int)$idprocessus) $idindicateur = $idRaw;
    }

    $libelleInd = trim((string)($_POST['libelle_indicateur'] ?? ''));
    if ($libelleInd === '') tdb_json(['success' => false, 'message' => "L'indicateur non atteint est obligatoire."]);
    if (mb_strlen($libelleInd) > 255) $libelleInd = mb_substr($libelleInd, 0, 255);

    // Mois obligatoire.
    $moisRaw = $_POST['mois'] ?? '';
    $mois = (ctype_digit((string)$moisRaw) && (int)$moisRaw >= 1 && (int)$moisRaw <= 12) ? (int)$moisRaw : null;
    if ($mois === null) tdb_json(['success' => false, 'message' => 'Le mois concerne est obligatoire.']);

    $causes  = trim((string)($_POST['causes'] ?? ''));
    $actions = trim((string)($_POST['actions_amelioration'] ?? ''));
    if ($causes === '')  tdb_json(['success' => false, 'message' => 'Les causes sont obligatoires.']);
    if ($actions === '') tdb_json(['success' => false, 'message' => "Les actions d'amelioration sont obligatoires."]);
    if (mb_strlen($causes) > 5000)  $causes = mb_substr($causes, 0, 5000);
    if (mb_strlen($actions) > 5000) $actions = mb_substr($actions, 0, 5000);

    // Delai obligatoire (date valide).
    $delaiRaw = trim((string)($_POST['delai'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $delaiRaw)) tdb_json(['success' => false, 'message' => 'Le delai de mise en oeuvre est obligatoire.']);
    $delai = $delaiRaw;

    $nature = 'AA';   // valeur par defaut imposee

    // Re-soumission d'une analyse existante (rejetee ou en attente) du meme processus.
    $idEdit = acc_valid_id($_POST['idanalyse'] ?? '');
    if ($idEdit !== false) {
        $c = $pdo->prepare("SELECT idprocessus, statut_validation FROM tdb_analyse_smq WHERE idanalyse = ?");
        $c->execute([$idEdit]);
        $r = $c->fetch(PDO::FETCH_ASSOC);
        if ($r && (int)$r['idprocessus'] === (int)$idprocessus && in_array($r['statut_validation'], ['Rejete', 'En attente'], true)) {
            $up = $pdo->prepare("UPDATE tdb_analyse_smq SET
                    idindicateur = :idindicateur, libelle_indicateur = :libelle, annee = :annee, mois = :mois,
                    causes = :causes, actions_amelioration = :actions, nature_constat = :nature, delai = :delai,
                    statut_validation = 'En attente', motif_rejet = NULL, valide_numat = NULL,
                    date_validation = NULL, idpac_genere = NULL, numat = :numat, datesaizi = :datesaizi
                    WHERE idanalyse = :ida");
            $up->execute([
                ':idindicateur' => $idindicateur, ':libelle' => $libelleInd, ':annee' => $annee, ':mois' => $mois,
                ':causes' => $causes, ':actions' => $actions, ':nature' => $nature, ':delai' => $delai,
                ':numat' => $numatUser, ':datesaizi' => date('Y-m-d H:i:s'), ':ida' => $idEdit,
            ]);
            tdb_json(['success' => true, 'message' => 'Analyse renvoyee a la cellule qualite pour validation.']);
        }
    }

    $st = $pdo->prepare("INSERT INTO tdb_analyse_smq
        (idprocessus, idindicateur, libelle_indicateur, annee, mois, causes, actions_amelioration,
         nature_constat, delai, statut_validation, numat, datesaizi)
        VALUES (:idprocessus, :idindicateur, :libelle, :annee, :mois, :causes, :actions,
         :nature, :delai, 'En attente', :numat, :datesaizi)");
    $st->execute([
        ':idprocessus' => $idprocessus, ':idindicateur' => $idindicateur, ':libelle' => $libelleInd,
        ':annee' => $annee, ':mois' => $mois, ':causes' => $causes, ':actions' => $actions,
        ':nature' => $nature, ':delai' => $delai, ':numat' => $numatUser, ':datesaizi' => date('Y-m-d H:i:s'),
    ]);

    tdb_json(['success' => true, 'message' => 'Analyse proposee. Elle sera validee par la cellule qualite.']);

} catch (Throwable $e) {
    error_log('tdb_save_analyse: ' . $e->getMessage());
    tdb_json(['success' => false, 'message' => "Erreur serveur lors de l'enregistrement de l'analyse."]);
}