<?php
/**
 * tdb_reconduire.php
 * -----------------------------------------------------------------------------
 * Reconduction d'indicateurs d'une annee vers une autre (meme processus).
 * Copie la definition des indicateurs choisis vers l'annee cible, sans copier
 * les valeurs mensuelles. Permet de ne pas re-saisir chaque annee les memes
 * indicateurs. CSRF + habilitation + PDO prepare.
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

    $anneeCible = (int)($_POST['annee_cible'] ?? 0);
    if ($anneeCible < 2000 || $anneeCible > 2100) tdb_json(['success' => false, 'message' => 'Annee cible invalide.']);

    $ids = $_POST['ids'] ?? [];
    if (!is_array($ids) || empty($ids)) tdb_json(['success' => false, 'message' => 'Aucun indicateur selectionne.']);

    // Indicateurs deja presents sur l'annee cible (eviter les doublons par libelle).
    $ex = $pdo->prepare("SELECT LOWER(TRIM(libelle)) FROM tdb_indicateur_smq WHERE idprocessus = ? AND annee = ?");
    $ex->execute([$idprocessus, $anneeCible]);
    $existants = array_fill_keys($ex->fetchAll(PDO::FETCH_COLUMN), true);

    $sel = $pdo->prepare("SELECT * FROM tdb_indicateur_smq WHERE idindicateur = ? AND idprocessus = ?");
    $ins = $pdo->prepare("INSERT INTO tdb_indicateur_smq
        (idprocessus, annee, numero, objectif, libelle, mode_calcul_texte, frequence, frequence_analyse,
         type_calcul, libelle_num, libelle_den, unite, format_pourcent, cible, sens, seuil_critique,
         idresponsable, en_avant, type_graphique, actif, numat, datesaizi, date_maj)
        VALUES
        (:idprocessus, :annee, :numero, :objectif, :libelle, :mode_texte, :frequence, :frequence_analyse,
         :type_calcul, :libelle_num, :libelle_den, :unite, :format_pourcent, :cible, :sens, :seuil,
         :idresponsable, :en_avant, :type_graphique, 1, :numat, :datesaizi, :date_maj)");

    $now = date('Y-m-d H:i:s');
    $copies = 0; $ignores = 0;
    $pdo->beginTransaction();
    foreach ($ids as $id) {
        $vid = acc_valid_id($id);
        if ($vid === false) continue;
        $sel->execute([$vid, $idprocessus]);
        $src = $sel->fetch(PDO::FETCH_ASSOC);
        if (!$src) continue;
        $cle = strtolower(trim((string)$src['libelle']));
        if (isset($existants[$cle])) { $ignores++; continue; }   // deja reconduit
        $ins->execute([
            ':idprocessus' => $idprocessus, ':annee' => $anneeCible, ':numero' => $src['numero'],
            ':objectif' => $src['objectif'], ':libelle' => $src['libelle'], ':mode_texte' => $src['mode_calcul_texte'],
            ':frequence' => $src['frequence'], ':frequence_analyse' => $src['frequence_analyse'],
            ':type_calcul' => $src['type_calcul'], ':libelle_num' => $src['libelle_num'], ':libelle_den' => $src['libelle_den'],
            ':unite' => $src['unite'], ':format_pourcent' => $src['format_pourcent'], ':cible' => $src['cible'],
            ':sens' => $src['sens'], ':seuil' => $src['seuil_critique'], ':idresponsable' => $src['idresponsable'],
            ':en_avant' => $src['en_avant'], ':type_graphique' => $src['type_graphique'],
            ':numat' => $numatUser, ':datesaizi' => $now, ':date_maj' => $now,
        ]);
        $existants[$cle] = true;
        $copies++;
    }
    $pdo->commit();

    $msg = $copies . ' indicateur(s) reconduit(s) sur ' . $anneeCible . '.';
    if ($ignores > 0) $msg .= ' ' . $ignores . ' deja present(s), ignore(s).';
    tdb_json(['success' => true, 'message' => $msg, 'copies' => $copies]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('tdb_reconduire: ' . $e->getMessage());
    tdb_json(['success' => false, 'message' => "Erreur serveur lors de la reconduction."]);
}