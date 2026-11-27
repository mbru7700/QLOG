<?php
/**
 * tdb_save_valeurs.php
 * -----------------------------------------------------------------------------
 * Enregistrement des valeurs mensuelles (base de donnees) d'un indicateur pour
 * une annee. Upsert mois par mois. CSRF + habilitation + validation serveur.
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

    $idindicateur = acc_valid_id($_POST['idindicateur'] ?? '');
    if ($idindicateur === false) tdb_json(['success' => false, 'message' => 'Indicateur invalide.']);

    $annee = (int)($_POST['annee'] ?? 0);
    if ($annee < 2000 || $annee > 2100) tdb_json(['success' => false, 'message' => 'Annee invalide.']);

    $st = $pdo->prepare("SELECT idprocessus, type_calcul, unite, format_pourcent, frequence, mode_calcul_texte, operandes_json FROM tdb_indicateur_smq WHERE idindicateur = ?");
    try { $st->execute([$idindicateur]); }
    catch (Throwable $e) {
        // operandes_json absente (migration non jouee) : relecture sans cette colonne.
        $st = $pdo->prepare("SELECT idprocessus, type_calcul, unite, format_pourcent, frequence, mode_calcul_texte FROM tdb_indicateur_smq WHERE idindicateur = ?");
        $st->execute([$idindicateur]);
    }
    $ind = $st->fetch(PDO::FETCH_ASSOC);
    if (!$ind) tdb_json(['success' => false, 'message' => 'Indicateur introuvable.']);
    if (!tdb_peut_gerer($ind['idprocessus'])) tdb_json(['success' => false, 'message' => "Non habilite sur ce processus."]);

    $isFormule = (($ind['type_calcul'] ?? '') === 'formule');
    $estDate = tdb_est_date($ind);

    // La colonne operandes_json de tdb_valeur_smq existe-t-elle ?
    $hasOpeCol = false;
    try { $pdo->query("SELECT operandes_json FROM tdb_valeur_smq LIMIT 0"); $hasOpeCol = true; }
    catch (Throwable $e) { $hasOpeCol = false; }
    if ($isFormule && !$hasOpeCol) tdb_json(['success' => false, 'message' => "Executez d'abord la migration du moteur de formule."]);

    // Codes d'operandes autorises pour cet indicateur.
    $codesAutorises = [];
    if ($isFormule) {
        foreach (tdb_decode_ope($ind['operandes_json'] ?? null) as $o) {
            if (isset($o['code']) && preg_match('/^[A-Z]$/', (string)$o['code'])) $codesAutorises[] = $o['code'];
        }
    }

    $nums = is_array($_POST['num'] ?? null) ? $_POST['num'] : [];
    $dens = is_array($_POST['den'] ?? null) ? $_POST['den'] : [];
    $opes = is_array($_POST['ope'] ?? null) ? $_POST['ope'] : [];   // ope[mois][code]

    $toNum = function ($v) {
        if ($v === null) return null;
        $v = trim((string)$v);
        if ($v === '') return null;
        $v = str_replace(',', '.', $v);
        return is_numeric($v) ? (float)$v : null;
    };

    // ---------------------------------------------------------------------
    // Validation metier : une valeur calculee ne peut pas depasser 100 %.
    // Controle serveur (OWASP : ne jamais se fier au blocage cote client).
    // ---------------------------------------------------------------------
    $fmtPct = (int)($ind['format_pourcent'] ?? 1) === 1;
    $freq   = strtoupper(substr(trim((string)($ind['frequence'] ?? 'M')), 0, 1));
    $labelPeriode = function (int $m) use ($freq, $annee): string {
        $moisFr = [1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril', 5 => 'Mai', 6 => 'Juin',
                   7 => 'Juillet', 8 => 'Août', 9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'];
        if ($freq === 'T') return 'T' . (int)ceil($m / 3) . ' ' . $annee;
        if ($freq === 'S') return ($m <= 6 ? '1er semestre ' : '2e semestre ') . $annee;
        if ($freq === 'A') return 'Année ' . $annee;
        return ($moisFr[$m] ?? ('Mois ' . $m)) . ' ' . $annee;
    };

    $erreurs = [];
    for ($m = 1; $m <= 12; $m++) {
        if ($isFormule) {
            if ($estDate) continue;                 // formule de dates (jours) : pas de plafond %.
            if (!$fmtPct) continue;                 // formule non exprimee en % : pas de plafond.
            $moisOpe = is_array($opes[$m] ?? null) ? $opes[$m] : [];
            $vals = [];
            foreach ($codesAutorises as $code) { $v = $toNum($moisOpe[$code] ?? null); if ($v !== null) $vals[$code] = $v; }
            if (count($vals) < count($codesAutorises) || empty($codesAutorises)) continue;
            if (function_exists('tdb_eval_formule')) {
                $r = tdb_eval_formule((string)($ind['mode_calcul_texte'] ?? ''), $vals);
                if ($r !== null && $r > 1.00000001) $erreurs[] = $labelPeriode($m);
            }
        } elseif (($ind['type_calcul'] ?? '') === 'ratio') {
            $num = $toNum($nums[$m] ?? null);
            $den = $toNum($dens[$m] ?? null);
            if ($num !== null && $den !== null && (float)$den != 0.0) {
                $p = $num / $den * 100;
                if ($p > 100.00000001) $erreurs[] = $labelPeriode($m);
            }
        } else {
            // Valeur saisie directement, exprimee en pourcentage.
            if ($fmtPct) {
                $num = $toNum($nums[$m] ?? null);
                if ($num !== null && $num > 100.00000001) $erreurs[] = $labelPeriode($m);
            }
        }
    }
    if (!empty($erreurs)) {
        tdb_json(['success' => false, 'message' => 'Valeurs non enregistrées : la valeur calculée dépasse 100 % pour ' . implode(', ', $erreurs) . '. Corrigez ces périodes avant d\'enregistrer.']);
    }

    $now = date('Y-m-d H:i:s');
    $pdo->beginTransaction();

    $colOpe = $hasOpeCol ? ', operandes_json' : '';
    $valOpe = $hasOpeCol ? ', :ope' : '';
    $setOpe = $hasOpeCol ? ', operandes_json = VALUES(operandes_json)' : '';
    $upsert = $pdo->prepare(
        "INSERT INTO tdb_valeur_smq (idindicateur, annee, mois, numerateur, denominateur, numat, datesaizi{$colOpe})
         VALUES (:idindicateur, :annee, :mois, :num, :den, :numat, :datesaizi{$valOpe})
         ON DUPLICATE KEY UPDATE numerateur = VALUES(numerateur), denominateur = VALUES(denominateur),
                                 numat = VALUES(numat), datesaizi = VALUES(datesaizi){$setOpe}");
    $del = $pdo->prepare("DELETE FROM tdb_valeur_smq WHERE idindicateur = ? AND annee = ? AND mois = ?");

    for ($m = 1; $m <= 12; $m++) {
        $num = null; $den = null; $opeJson = null;

        if ($isFormule) {
            $moisOpe = is_array($opes[$m] ?? null) ? $opes[$m] : [];
            $vals = [];
            foreach ($codesAutorises as $code) {
                $raw = $moisOpe[$code] ?? null;
                if ($estDate) {
                    // Operande date : on stocke la date au format AAAA-MM-JJ.
                    $raw = trim((string)$raw);
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) && strtotime($raw) !== false) $vals[$code] = $raw;
                } else {
                    $v = $toNum($raw);
                    if ($v !== null) $vals[$code] = $v;
                }
            }
            if (empty($vals)) { $del->execute([$idindicateur, $annee, $m]); continue; }
            $opeJson = json_encode($vals, JSON_UNESCAPED_UNICODE);
        } else {
            $num = $toNum($nums[$m] ?? null);
            $den = ($ind['type_calcul'] === 'ratio') ? $toNum($dens[$m] ?? null) : null;
            if ($num === null && $den === null) { $del->execute([$idindicateur, $annee, $m]); continue; }
        }

        $params = [
            ':idindicateur' => $idindicateur, ':annee' => $annee, ':mois' => $m,
            ':num' => $num, ':den' => $den, ':numat' => $numatUser, ':datesaizi' => $now,
        ];
        if ($hasOpeCol) $params[':ope'] = $opeJson;
        $upsert->execute($params);
    }

    // Tracer sur l'indicateur qui a saisi les valeurs et quand (colonne numat_maj
    // ajoutee par migration ; date_maj toujours mise a jour).
    try {
        $hasMaj = false;
        try { $pdo->query("SELECT numat_maj FROM tdb_indicateur_smq LIMIT 0"); $hasMaj = true; }
        catch (Throwable $e) { $hasMaj = false; }
        if ($hasMaj) {
            $pdo->prepare("UPDATE tdb_indicateur_smq SET date_maj = ?, numat_maj = ? WHERE idindicateur = ?")
                ->execute([$now, $numatUser, $idindicateur]);
        } else {
            $pdo->prepare("UPDATE tdb_indicateur_smq SET date_maj = ? WHERE idindicateur = ?")
                ->execute([$now, $idindicateur]);
        }
    } catch (Throwable $e) {
        error_log('tdb_save_valeurs maj indicateur: ' . $e->getMessage());
    }

    $pdo->commit();
    tdb_json(['success' => true, 'message' => 'Valeurs enregistrees.']);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('tdb_save_valeurs: ' . $e->getMessage());
    tdb_json(['success' => false, 'message' => "Erreur serveur lors de l'enregistrement des valeurs."]);
}