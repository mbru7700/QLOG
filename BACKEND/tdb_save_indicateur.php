<?php
/**
 * tdb_save_indicateur.php
 * -----------------------------------------------------------------------------
 * Creation / mise a jour d'un indicateur de tableau de bord.
 *
 * Types de calcul : ratio, moyenne, somme, dernier, et « formule » (calcul
 * dynamique defini par l'utilisateur : operandes nommes A, B, ... et formule
 * arithmetique + - * / parentheses, evaluee cote serveur sans eval).
 *
 * Securite : session, habilitation processus, CSRF, PDO prepare, validation
 * serveur, formule verifiee par un analyseur maison (OWASP).
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('tdb_commun.php');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') tdb_json(['success' => false, 'message' => 'Methode non autorisee.']);
    if (!acc_csrf_check()) tdb_json(['success' => false, 'message' => 'Jeton de securite invalide. Rechargez la page.']);

    $numatUser = $_SESSION['numat'] ?? null;

    $idprocessus = acc_valid_id($_POST['idprocessus'] ?? '');
    if ($idprocessus === false) tdb_json(['success' => false, 'message' => 'Processus invalide.']);
    if (!tdb_peut_gerer($idprocessus)) tdb_json(['success' => false, 'message' => "Vous n'etes pas habilite sur ce processus."]);

    $annee = (int)($_POST['annee'] ?? date('Y'));
    if ($annee < 2000 || $annee > 2100) $annee = (int)date('Y');

    $libelle = trim((string)($_POST['libelle'] ?? ''));
    if ($libelle === '')           tdb_json(['success' => false, 'message' => "Le libelle de l'indicateur est obligatoire."]);
    if (mb_strlen($libelle) > 255) $libelle = mb_substr($libelle, 0, 255);

    $frequence = strtoupper(trim((string)($_POST['frequence'] ?? 'M')));
    if (!in_array($frequence, ['M', 'T', 'S', 'A'], true)) $frequence = 'M';

    $typeCalcul = trim((string)($_POST['type_calcul'] ?? 'ratio'));
    if (!in_array($typeCalcul, ['ratio', 'moyenne', 'somme', 'dernier', 'formule'], true)) $typeCalcul = 'ratio';

    // Les colonnes du moteur dynamique existent-elles (migration jouee) ?
    $hasFormuleCols = false;
    try { $pdo->query("SELECT operandes_json, consolidation FROM tdb_indicateur_smq LIMIT 0"); $hasFormuleCols = true; }
    catch (Throwable $e) { $hasFormuleCols = false; }

    $operandesJson = null;
    $consolidation = 'cumul';

    if ($typeCalcul === 'formule') {
        if (!$hasFormuleCols) tdb_json(['success' => false, 'message' => "Executez d'abord la migration du moteur de formule."]);

        // Operandes definis par l'utilisateur : [{code:'A', libelle:'...'}].
        $operandes = [];
        $dec = json_decode((string)($_POST['operandes_json'] ?? ''), true);
        if (is_array($dec)) {
            foreach ($dec as $o) {
                $code = strtoupper(trim((string)($o['code'] ?? '')));
                $lib  = trim((string)($o['libelle'] ?? ''));
                if (preg_match('/^[A-Z]$/', $code) && $lib !== '' && !isset($operandes[$code])) {
                    $operandes[$code] = mb_substr($lib, 0, 200);
                }
            }
        }
        if (count($operandes) < 1) tdb_json(['success' => false, 'message' => 'Definissez au moins un operande (A, B, ...).']);
        if (count($operandes) > 12) tdb_json(['success' => false, 'message' => '12 operandes au maximum.']);

        $formule = trim((string)($_POST['formule'] ?? ($_POST['mode_calcul_texte'] ?? '')));
        if ($formule === '') tdb_json(['success' => false, 'message' => 'La formule de calcul est obligatoire.']);
        if (mb_strlen($formule) > 500) $formule = mb_substr($formule, 0, 500);

        $codes = array_keys($operandes);
        if (!tdb_formule_valide($formule, $codes)) {
            tdb_json(['success' => false, 'message' => 'Formule invalide : verifiez les operateurs, les parentheses et que chaque lettre correspond a un operande defini.']);
        }

        // Consolidation deduite automatiquement : moyenne pour des dates (jours),
        // cumul sinon. Plus de choix a la charge de l'utilisateur.
        $modeCalculTexte = $formule;
        $libelleNum = 'Formule';
        $libelleDen = '';
        $operandesJson = json_encode(
            array_map(fn($c) => ['code' => $c, 'libelle' => $operandes[$c]], $codes),
            JSON_UNESCAPED_UNICODE
        );
    } else {
        $libelleNum = trim((string)($_POST['libelle_num'] ?? ''));
        if ($libelleNum === '') tdb_json(['success' => false, 'message' => 'Le nom de la donnee (numerateur) est obligatoire.']);
        if (mb_strlen($libelleNum) > 200) $libelleNum = mb_substr($libelleNum, 0, 200);

        $libelleDen = trim((string)($_POST['libelle_den'] ?? ''));
        if ($typeCalcul === 'ratio') {
            if ($libelleDen === '') tdb_json(['success' => false, 'message' => 'Le nom du denominateur est obligatoire pour un ratio.']);
        } else {
            $libelleDen = '';
        }
        if (mb_strlen($libelleDen) > 200) $libelleDen = mb_substr($libelleDen, 0, 200);

        $modeCalculTexte = trim((string)($_POST['mode_calcul_texte'] ?? ''));
    }

    $unite = trim((string)($_POST['unite'] ?? '%'));
    if (mb_strlen($unite) > 20) $unite = mb_substr($unite, 0, 20);
    $formatPourcent = (isset($_POST['format_pourcent']) && $_POST['format_pourcent'] == '1') ? 1 : 0;
    // Une unite en jours n'est jamais un pourcentage.
    if (mb_strtolower($unite) === 'jours') $formatPourcent = 0;
    if ($typeCalcul === 'formule') {
        $consolidation = (mb_strtolower($unite) === 'jours') ? 'moyenne' : 'cumul';
    }

    $cibleRaw = str_replace([',', '%', ' '], ['.', '', ''], (string)($_POST['cible'] ?? ''));
    if ($cibleRaw === '' || !is_numeric($cibleRaw)) tdb_json(['success' => false, 'message' => 'La cible doit etre un nombre.']);
    $cible = (float)$cibleRaw;
    if ($formatPourcent) $cible = $cible / 100.0;

    $sens = trim((string)($_POST['sens'] ?? 'croissant'));
    if (!in_array($sens, ['croissant', 'decroissant'], true)) $sens = 'croissant';

    $objectif = trim((string)($_POST['objectif'] ?? ''));
    if (mb_strlen($objectif) > 2000) $objectif = mb_substr($objectif, 0, 2000);

    $frequenceAnalyse = strtoupper(trim((string)($_POST['frequence_analyse'] ?? 'T')));
    if (!in_array($frequenceAnalyse, ['M', 'T', 'S', 'A'], true)) $frequenceAnalyse = 'T';

    $idresponsable = acc_valid_id($_POST['idresponsable'] ?? '');
    $idresponsable = ($idresponsable === false) ? null : $idresponsable;

    if ($typeCalcul !== 'formule' && $modeCalculTexte === '') {
        $modeCalculTexte = tdb_mode_calcul_auto($typeCalcul, $libelleNum, $libelleDen, $formatPourcent === 1);
    }
    if (mb_strlen($modeCalculTexte) > 2000) $modeCalculTexte = mb_substr($modeCalculTexte, 0, 2000);

    $seuilRaw = str_replace(',', '.', (string)($_POST['seuil_critique'] ?? '0.80'));
    $seuil = is_numeric($seuilRaw) ? (float)$seuilRaw : 0.80;
    if ($seuil > 1) $seuil = $seuil / 100.0;
    if ($seuil <= 0 || $seuil >= 1) $seuil = 0.80;

    $enAvant = (isset($_POST['en_avant']) && $_POST['en_avant'] == '1') ? 1 : 0;
    $typeGraphique = trim((string)($_POST['type_graphique'] ?? 'colonnes'));
    if (!in_array($typeGraphique, ['colonnes', 'courbe', 'barres'], true)) $typeGraphique = 'colonnes';

    $numero = (int)($_POST['numero'] ?? 0);
    $now = date('Y-m-d H:i:s');
    $idindicateur = acc_valid_id($_POST['idindicateur'] ?? '');

    // Colonnes du moteur dynamique ajoutees conditionnellement (compat avant migration).
    $colFx = $hasFormuleCols ? ', operandes_json, consolidation' : '';
    $valFx = $hasFormuleCols ? ', :operandes_json, :consolidation' : '';
    $setFx = $hasFormuleCols ? ', operandes_json = :operandes_json, consolidation = :consolidation' : '';

    // Colonne de suivi du dernier modificateur (compat avant migration).
    $hasNumatMaj = false;
    try { $pdo->query("SELECT numat_maj FROM tdb_indicateur_smq LIMIT 0"); $hasNumatMaj = true; }
    catch (Throwable $e) { $hasNumatMaj = false; }
    $colMaj = $hasNumatMaj ? ', numat_maj' : '';
    $valMaj = $hasNumatMaj ? ', :numat_maj' : '';
    $setMaj = $hasNumatMaj ? ', numat_maj = :numat_maj' : '';

    if ($idindicateur === false) {
        if ($numero <= 0) {
            $sx = $pdo->prepare("SELECT COALESCE(MAX(numero),0)+1 FROM tdb_indicateur_smq WHERE idprocessus = ?");
            $sx->execute([$idprocessus]);
            $numero = (int)$sx->fetchColumn();
        }
        $sql = "INSERT INTO tdb_indicateur_smq
                (idprocessus, annee, numero, objectif, libelle, mode_calcul_texte, frequence, frequence_analyse,
                 type_calcul, libelle_num, libelle_den, unite, format_pourcent, cible, sens, seuil_critique,
                 idresponsable, en_avant, type_graphique, actif, numat, datesaizi, date_maj{$colFx}{$colMaj})
                VALUES
                (:idprocessus, :annee, :numero, :objectif, :libelle, :mode_texte, :frequence, :frequence_analyse,
                 :type_calcul, :libelle_num, :libelle_den, :unite, :format_pourcent, :cible, :sens, :seuil,
                 :idresponsable, :en_avant, :type_graphique, 1, :numat, :datesaizi, :date_maj{$valFx}{$valMaj})";
        $st = $pdo->prepare($sql);
        $params = [
            ':idprocessus' => $idprocessus, ':annee' => $annee, ':numero' => $numero, ':objectif' => ($objectif === '' ? null : $objectif),
            ':libelle' => $libelle, ':mode_texte' => $modeCalculTexte, ':frequence' => $frequence,
            ':frequence_analyse' => $frequenceAnalyse, ':type_calcul' => $typeCalcul, ':libelle_num' => $libelleNum,
            ':libelle_den' => ($libelleDen === '' ? null : $libelleDen), ':unite' => $unite,
            ':format_pourcent' => $formatPourcent, ':cible' => $cible, ':sens' => $sens, ':seuil' => $seuil,
            ':idresponsable' => $idresponsable, ':en_avant' => $enAvant, ':type_graphique' => $typeGraphique,
            ':numat' => $numatUser, ':datesaizi' => $now, ':date_maj' => $now,
        ];
        if ($hasFormuleCols) { $params[':operandes_json'] = $operandesJson; $params[':consolidation'] = $consolidation; }
        if ($hasNumatMaj) $params[':numat_maj'] = $numatUser;
        $st->execute($params);
        tdb_json(['success' => true, 'message' => 'Indicateur cree.', 'idindicateur' => (int)$pdo->lastInsertId()]);
    } else {
        $ck = $pdo->prepare("SELECT idprocessus FROM tdb_indicateur_smq WHERE idindicateur = ?");
        $ck->execute([$idindicateur]);
        $row = $ck->fetch(PDO::FETCH_ASSOC);
        if (!$row) tdb_json(['success' => false, 'message' => 'Indicateur introuvable.']);
        if (!tdb_peut_gerer($row['idprocessus'])) tdb_json(['success' => false, 'message' => "Non habilite sur ce processus."]);

        $sql = "UPDATE tdb_indicateur_smq SET
                    objectif = :objectif, libelle = :libelle, mode_calcul_texte = :mode_texte,
                    frequence = :frequence, frequence_analyse = :frequence_analyse, type_calcul = :type_calcul,
                    libelle_num = :libelle_num, libelle_den = :libelle_den, unite = :unite,
                    format_pourcent = :format_pourcent, cible = :cible, sens = :sens,
                    seuil_critique = :seuil, idresponsable = :idresponsable,
                    en_avant = :en_avant, type_graphique = :type_graphique, date_maj = :date_maj{$setFx}{$setMaj}
                WHERE idindicateur = :id";
        $st = $pdo->prepare($sql);
        $params = [
            ':objectif' => ($objectif === '' ? null : $objectif), ':libelle' => $libelle,
            ':mode_texte' => $modeCalculTexte, ':frequence' => $frequence, ':frequence_analyse' => $frequenceAnalyse,
            ':type_calcul' => $typeCalcul, ':libelle_num' => $libelleNum,
            ':libelle_den' => ($libelleDen === '' ? null : $libelleDen), ':unite' => $unite,
            ':format_pourcent' => $formatPourcent, ':cible' => $cible, ':sens' => $sens,
            ':seuil' => $seuil, ':idresponsable' => $idresponsable,
            ':en_avant' => $enAvant, ':type_graphique' => $typeGraphique, ':date_maj' => $now, ':id' => $idindicateur,
        ];
        if ($hasFormuleCols) { $params[':operandes_json'] = $operandesJson; $params[':consolidation'] = $consolidation; }
        if ($hasNumatMaj) $params[':numat_maj'] = $numatUser;
        $st->execute($params);
        tdb_json(['success' => true, 'message' => 'Indicateur mis a jour.', 'idindicateur' => $idindicateur]);
    }

} catch (Throwable $e) {
    error_log('tdb_save_indicateur: ' . $e->getMessage());
    tdb_json(['success' => false, 'message' => "Erreur serveur lors de l'enregistrement de l'indicateur."]);
}