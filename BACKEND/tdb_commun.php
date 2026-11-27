<?php
/**
 * tdb_commun.php
 * -----------------------------------------------------------------------------
 * Fonctions communes au module « tableaux de bord de processus ».
 * A inclure APRES acces_processus.php et connexiondb.php.
 *
 * Toute la logique de cotation est cote serveur ; le JavaScript n'est qu'une
 * aide a la saisie et un affichage.
 */

if (!function_exists('tdb_json')) {
    function tdb_json(array $data): void
    {
        // Vide tous les niveaux de tampon (y compris ceux ouverts par un fichier
        // inclus) pour qu'aucun octet parasite (BOM, espace, avertissement) ne
        // precede le JSON. Sans cela la reponse peut devenir invalide cote client.
        while (ob_get_level() > 0) { @ob_end_clean(); }
        if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($json === false) { $json = json_encode(['success' => false, 'message' => 'Erreur d\'encodage.']); }
        echo $json;
        exit;
    }
}

if (!function_exists('tdb_peut_gerer')) {
    /**
     * L'utilisateur peut-il gerer le tableau de bord de ce processus ?
     * Administrateur et cellule qualite : tous. Pilote : ses processus affectes.
     */
    function tdb_peut_gerer($idprocessus): bool
    {
        if (acc_acces_total()) return true;
        if ($idprocessus === null || $idprocessus === '') return false;
        $autorises = array_map('intval', acc_processus_autorises());
        return in_array((int)$idprocessus, $autorises, true);
    }
}

if (!function_exists('tdb_mois_noms')) {
    function tdb_mois_noms(): array
    {
        return [1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril', 5 => 'Mai', 6 => 'Juin',
                7 => 'Juillet', 8 => 'Août', 9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'];
    }
}

if (!function_exists('tdb_mode_calcul_auto')) {
    /** Formule en toutes lettres, generee a partir de la definition. */
    function tdb_mode_calcul_auto(string $type, string $num, string $den, bool $pct): string
    {
        $num = trim($num); $den = trim($den);
        if ($type === 'ratio') {
            return '(' . $num . ' / ' . $den . ')' . ($pct ? ' x 100' : '');
        }
        if ($type === 'somme')   return 'Somme de : ' . $num;
        if ($type === 'dernier') return 'Dernière valeur de : ' . $num;
        return 'Moyenne de : ' . $num;
    }
}

if (!function_exists('tdb_formule_tokens')) {
    /**
     * Decoupe une formule en jetons. Autorise uniquement nombres, variables
     * (lettres/chiffres/_), operateurs + - * / et parentheses. Retourne null si
     * un caractere interdit est rencontre (securite : aucune evaluation de code).
     */
    function tdb_formule_tokens(string $f): ?array
    {
        $tokens = []; $i = 0; $n = strlen($f);
        while ($i < $n) {
            $c = $f[$i];
            if (ctype_space($c)) { $i++; continue; }
            if (strpos('+-*/()', $c) !== false) { $tokens[] = $c; $i++; continue; }
            if (ctype_digit($c) || $c === '.') {
                $num = '';
                while ($i < $n && (ctype_digit($f[$i]) || $f[$i] === '.')) { $num .= $f[$i]; $i++; }
                if (!is_numeric($num)) return null;
                $tokens[] = ['num', (float)$num]; continue;
            }
            if (ctype_alpha($c) || $c === '_') {
                $v = '';
                while ($i < $n && (ctype_alnum($f[$i]) || $f[$i] === '_')) { $v .= $f[$i]; $i++; }
                $tokens[] = ['var', $v]; continue;
            }
            return null;
        }
        return $tokens;
    }
}

if (!function_exists('tdb_eval_formule')) {
    /**
     * Evalue une formule arithmetique (+ - * / parentheses, moins unaire) avec
     * un jeu de variables. Analyse syntaxique maison (shunting-yard + RPN),
     * sans eval ni fonction : sur et conforme OWASP. Retourne null si la formule
     * est invalide, une variable manque, est nulle, ou en cas de division par zero.
     */
    function tdb_eval_formule(string $formule, array $vars): ?float
    {
        $toks = tdb_formule_tokens($formule);
        if ($toks === null || empty($toks)) return null;

        $output = []; $ops = [];
        $prec = ['u-' => 3, '*' => 2, '/' => 2, '+' => 1, '-' => 1];
        $prev = null;
        foreach ($toks as $t) {
            if (is_array($t) && $t[0] === 'num') { $output[] = $t; $prev = 'val'; }
            elseif (is_array($t) && $t[0] === 'var') {
                if (!array_key_exists($t[1], $vars) || $vars[$t[1]] === null || $vars[$t[1]] === '') return null;
                $output[] = ['num', (float)$vars[$t[1]]]; $prev = 'val';
            }
            elseif ($t === '(') { $ops[] = '('; $prev = '('; }
            elseif ($t === ')') {
                while (!empty($ops) && end($ops) !== '(') $output[] = array_pop($ops);
                if (empty($ops)) return null;
                array_pop($ops); $prev = 'val';
            }
            else {
                $op = $t;
                if ($op === '+' && ($prev === null || $prev === '(' || $prev === 'op')) { $prev = 'op'; continue; }
                if ($op === '-' && ($prev === null || $prev === '(' || $prev === 'op')) $op = 'u-';
                $p = $prec[$op];
                while (!empty($ops) && end($ops) !== '(') {
                    $pt = $prec[end($ops)] ?? 0;
                    if ($pt > $p || ($pt === $p && $op !== 'u-')) $output[] = array_pop($ops); else break;
                }
                $ops[] = $op; $prev = 'op';
            }
        }
        while (!empty($ops)) { $o = array_pop($ops); if ($o === '(') return null; $output[] = $o; }

        $st = [];
        foreach ($output as $o) {
            if (is_array($o) && $o[0] === 'num') { $st[] = $o[1]; }
            elseif ($o === 'u-') { if (empty($st)) return null; $st[] = -array_pop($st); }
            else {
                if (count($st) < 2) return null;
                $b = array_pop($st); $a = array_pop($st);
                if     ($o === '+') $st[] = $a + $b;
                elseif ($o === '-') $st[] = $a - $b;
                elseif ($o === '*') $st[] = $a * $b;
                elseif ($o === '/') { if ((float)$b == 0.0) return null; $st[] = $a / $b; }
                else return null;
            }
        }
        if (count($st) !== 1) return null;
        return (float)$st[0];
    }
}

if (!function_exists('tdb_formule_codes')) {
    /** Codes de variables (A, B, ...) reellement utilises dans une formule. */
    function tdb_formule_codes(string $formule): array
    {
        $toks = tdb_formule_tokens($formule);
        if ($toks === null) return [];
        $codes = [];
        foreach ($toks as $t) { if (is_array($t) && $t[0] === 'var') $codes[$t[1]] = true; }
        return array_keys($codes);
    }
}

if (!function_exists('tdb_formule_valide')) {
    /**
     * La formule est-elle valide et ne reference-t-elle que des operandes connus ?
     * $codes : liste des codes d'operandes definis pour l'indicateur.
     */
    function tdb_formule_valide(string $formule, array $codes): bool
    {
        $utilises = tdb_formule_codes($formule);
        if (empty($utilises)) return false;
        foreach ($utilises as $u) { if (!in_array($u, $codes, true)) return false; }
        // Test structurel : toutes les variables a 1 doit donner un resultat.
        $test = [];
        foreach ($codes as $c) $test[$c] = 1.0;
        return tdb_eval_formule($formule, $test) !== null;
    }
}

if (!function_exists('tdb_ope_numerique')) {
    /**
     * Convertit les valeurs d'operandes d'un mois en nombres exploitables par la
     * formule. En mode date (unite « jours »), chaque valeur est une date qui
     * devient un nombre de jours ; sinon la valeur doit etre numerique.
     * Les valeurs vides ou invalides sont ignorees.
     */
    function tdb_ope_numerique(array $opeRaw, bool $estDate): array
    {
        $vars = [];
        foreach ($opeRaw as $code => $val) {
            if ($val === null || $val === '') continue;
            if ($estDate) {
                $ts = strtotime((string)$val);
                if ($ts === false) continue;
                $vars[$code] = floor($ts / 86400);     // jours depuis l'epoque
            } else {
                $v = str_replace(',', '.', (string)$val);
                if (!is_numeric($v)) continue;
                $vars[$code] = (float)$v;
            }
        }
        return $vars;
    }
}

if (!function_exists('tdb_est_date')) {
    /** L'indicateur manipule-t-il des dates (unite « jours ») ? */
    function tdb_est_date(array $ind): bool
    {
        return mb_strtolower(trim((string)($ind['unite'] ?? ''))) === 'jours';
    }
}

if (!function_exists('tdb_decode_ope')) {
    /** Decode le JSON des operandes d'un mois en tableau code => valeur. */
    function tdb_decode_ope($json): array
    {
        if ($json === null || $json === '') return [];
        $d = json_decode((string)$json, true);
        return is_array($d) ? $d : [];
    }
}

if (!function_exists('tdb_valeur_mensuelle')) {
    /**
     * Valeur calculee d'un mois pour un indicateur, a partir du numerateur et
     * du denominateur saisis. Retourne null si non calculable.
     */
    function tdb_valeur_mensuelle(string $typeCalcul, $num, $den)
    {
        if ($typeCalcul === 'ratio') {
            if ($num === null || $den === null || (float)$den == 0.0) return null;
            return (float)$num / (float)$den;
        }
        // moyenne, somme, dernier : la valeur mensuelle est le numerateur saisi
        if ($num === null) return null;
        return (float)$num;
    }
}

if (!function_exists('tdb_resultat_annuel')) {
    /**
     * Resultat annuel consolide a partir des 12 valeurs saisies.
     * $valeurs : tableau mois => ['num'=>, 'den'=>] (mois absents = non saisis).
     */
    function tdb_resultat_annuel(string $typeCalcul, array $valeurs)
    {
        if ($typeCalcul === 'ratio') {
            $sn = 0.0; $sd = 0.0; $ok = false;
            foreach ($valeurs as $v) {
                if ($v['num'] !== null && $v['den'] !== null) { $sn += (float)$v['num']; $sd += (float)$v['den']; $ok = true; }
            }
            if (!$ok || $sd == 0.0) return null;
            return $sn / $sd;
        }
        // moyenne / somme / dernier sur les numerateurs saisis
        $nums = [];
        foreach ($valeurs as $m => $v) { if ($v['num'] !== null) $nums[$m] = (float)$v['num']; }
        if (empty($nums)) return null;
        if ($typeCalcul === 'somme')   return array_sum($nums);
        if ($typeCalcul === 'dernier') { ksort($nums); return end($nums); }
        // moyenne par defaut
        return array_sum($nums) / count($nums);
    }
}

if (!function_exists('tdb_periodes_def')) {
    /**
     * Definition des periodes d'affichage et de saisie selon la frequence.
     * M : 12 mois ; T : 4 trimestres ; S : 2 semestres ; A : 1 annee.
     * Chaque periode : label affiche, mois membres, colspan (sur 12 colonnes mois)
     * et mois representatif ou la valeur est stockee lors d'une saisie non mensuelle.
     * Pour un trimestre, la valeur equivaut au cumul de ses trois mois.
     */
    function tdb_periodes_def(string $frequence, int $annee): array
    {
        $noms = tdb_mois_noms();
        $f = strtoupper(trim($frequence));
        if ($f === 'T') {
            $p = [];
            for ($q = 1; $q <= 4; $q++) {
                $deb = ($q - 1) * 3 + 1;
                $p[] = ['label' => 'T' . $q . ' ' . $annee, 'mois' => [$deb, $deb + 1, $deb + 2], 'col' => 3, 'rep' => $deb + 2];
            }
            return $p;
        }
        if ($f === 'S') {
            return [
                ['label' => 'S1 ' . $annee, 'mois' => [1, 2, 3, 4, 5, 6],       'col' => 6, 'rep' => 6],
                ['label' => 'S2 ' . $annee, 'mois' => [7, 8, 9, 10, 11, 12],    'col' => 6, 'rep' => 12],
            ];
        }
        if ($f === 'A') {
            return [['label' => 'Année ' . $annee, 'mois' => range(1, 12), 'col' => 12, 'rep' => 12]];
        }
        $p = [];
        for ($m = 1; $m <= 12; $m++) {
            $p[] = ['label' => $noms[$m], 'mois' => [$m], 'col' => 1, 'rep' => $m];
        }
        return $p;
    }
}

if (!function_exists('tdb_valeur_periode')) {
    /**
     * Valeur consolidee d'une periode a partir des valeurs mensuelles stockees.
     * Ratio : somme des numerateurs / somme des denominateurs des mois membres.
     * Somme : cumul des numerateurs ; moyenne / derniere valeur : idem annuel.
     */
    function tdb_valeur_periode($ind, array $valAll, array $moisMembres)
    {
        $sub = [];
        foreach ($moisMembres as $m) { $sub[$m] = $valAll[$m] ?? ['num' => null, 'den' => null, 'ope' => []]; }
        if (is_array($ind)) return tdb_consolider($ind, $sub);
        return tdb_resultat_annuel((string)$ind, $sub);   // compat ancienne signature
    }
}

if (!function_exists('tdb_consolider')) {
    /**
     * Resultat consolide d'un indicateur sur un ensemble de mois.
     * Types classiques : ratio (somme num / somme den), somme, moyenne, dernier.
     * Type 'formule' : selon la consolidation choisie,
     *   - cumul   : formule appliquee a la somme de chaque operande,
     *   - moyenne : moyenne des resultats mensuels,
     *   - dernier : dernier resultat mensuel disponible.
     */
    function tdb_consolider(array $ind, array $valAll)
    {
        $type = $ind['type_calcul'] ?? 'ratio';
        if ($type === 'formule') {
            $formule = (string)($ind['mode_calcul_texte'] ?? '');
            $estDate = tdb_est_date($ind);
            // Les dates ne se cumulent pas : on moyenne les resultats mensuels.
            // Sinon, cumul = formule appliquee a la somme des operandes.
            $cons = $estDate ? 'moyenne' : ($ind['consolidation'] ?? 'cumul');
            if ($cons === 'cumul') {
                $sums = []; $any = false;
                foreach ($valAll as $v) {
                    foreach (tdb_ope_numerique($v['ope'] ?? [], false) as $k => $val) {
                        $sums[$k] = ($sums[$k] ?? 0.0) + $val; $any = true;
                    }
                }
                if (!$any) return null;
                return tdb_eval_formule($formule, $sums);
            }
            $res = [];
            foreach ($valAll as $m => $v) {
                $r = tdb_eval_formule($formule, tdb_ope_numerique($v['ope'] ?? [], $estDate));
                if ($r !== null) $res[$m] = $r;
            }
            if (empty($res)) return null;
            if ($cons === 'dernier') { ksort($res); return end($res); }
            return array_sum($res) / count($res);
        }
        return tdb_resultat_annuel($type, $valAll);
    }
}

if (!function_exists('tdb_taux_atteinte')) {
    /** Taux d'atteinte de la cible (0 a 1+), selon le sens de l'indicateur. */
    function tdb_taux_atteinte($resultat, $cible, string $sens): ?float
    {
        if ($resultat === null || $cible === null || (float)$cible == 0.0) return null;
        $r = (float)$resultat; $c = (float)$cible;
        if ($sens === 'decroissant') {
            // plus c'est bas, mieux c'est : atteinte = cible / resultat
            if ($r == 0.0) return 1.0;
            return $c / $r;
        }
        return $r / $c;
    }
}

if (!function_exists('tdb_appreciation')) {
    /**
     * Appreciation d'un indicateur : 'J' bon (atteint), 'K' moyen, 'L' critique.
     * Reprend la regle du classeur : atteint si cible atteinte, critique si le
     * taux d'atteinte est sous le seuil (80 % par defaut), moyen entre les deux.
     */
    function tdb_appreciation($resultat, $cible, string $sens, float $seuil): ?string
    {
        $taux = tdb_taux_atteinte($resultat, $cible, $sens);
        if ($taux === null) return null;
        if ($taux >= 1.0) return 'J';
        if ($taux < $seuil) return 'L';
        return 'K';
    }
}

if (!function_exists('tdb_couleurs_appreciation')) {
    function tdb_couleurs_appreciation(?string $a): array
    {
        switch ($a) {
            case 'J': return ['bg' => '#d4edda', 'fg' => '#155724', 'bd' => '#28a745', 'lib' => 'Atteint'];
            case 'K': return ['bg' => '#fff3cd', 'fg' => '#856404', 'bd' => '#f39c12', 'lib' => 'Moyen'];
            case 'L': return ['bg' => '#f8d7da', 'fg' => '#721c24', 'bd' => '#dc3545', 'lib' => 'Critique'];
            default:  return ['bg' => '#e9ecef', 'fg' => '#495057', 'bd' => '#ced4da', 'lib' => 'Non évalué'];
        }
    }
}

if (!function_exists('tdb_performance_globale')) {
    /**
     * Performance globale du processus : moyenne des taux d'atteinte (plafonnes
     * a 100 %) des indicateurs evalues. Retourne [perf (0..1) ou null, appreciation].
     */
    function tdb_performance_globale(array $tauxList): array
    {
        $vals = [];
        foreach ($tauxList as $t) {
            if ($t !== null) { $vals[] = min(1.0, (float)$t); }
        }
        if (empty($vals)) return ['perf' => null, 'appr' => null];
        $perf = array_sum($vals) / count($vals);
        if ($perf >= 0.90) $appr = 'J';
        elseif ($perf < 0.60) $appr = 'L';
        else $appr = 'K';
        return ['perf' => $perf, 'appr' => $appr];
    }
}

if (!function_exists('tdb_calculer_dashboard')) {
    /**
     * Construit le tableau de bord d'un processus pour une annee.
     * Retourne un tableau pret a afficher : indicateurs avec valeurs mensuelles,
     * resultat, appreciation, et la performance globale.
     */
    function tdb_calculer_dashboard(PDO $pdo, int $idprocessus, int $annee): array
    {
        // Colonne de suivi du dernier modificateur (compat avant migration).
        static $tdbHasNumatMaj = null;
        if ($tdbHasNumatMaj === null) {
            try { $pdo->query("SELECT numat_maj FROM tdb_indicateur_smq LIMIT 0"); $tdbHasNumatMaj = true; }
            catch (Throwable $e) { $tdbHasNumatMaj = false; }
        }
        $selEnr  = $tdbHasNumatMaj ? "um.nomag AS enr_nom, um.prenag AS enr_prenom," : "NULL AS enr_nom, NULL AS enr_prenom,";
        $joinEnr = $tdbHasNumatMaj ? "LEFT JOIN user_smq um ON um.numat = i.numat_maj" : "";

        $si = $pdo->prepare("SELECT i.*, r.responsable AS responsable_nom,
                                    {$selEnr} uc.nomag AS cre_nom, uc.prenag AS cre_prenom
                             FROM tdb_indicateur_smq i
                             LEFT JOIN responsable_action_smq r ON r.idresponsable = i.idresponsable
                             LEFT JOIN user_smq uc ON uc.numat = i.numat
                             {$joinEnr}
                             WHERE i.idprocessus = ? AND i.annee = ? AND i.actif = 1
                             ORDER BY i.numero, i.idindicateur");
        $si->execute([$idprocessus, $annee]);
        $indicateurs = $si->fetchAll(PDO::FETCH_ASSOC);

        // Champs prets a afficher : qui a enregistre en dernier, et quand.
        foreach ($indicateurs as &$__ind) {
            $majNom = trim(($__ind['enr_nom'] ?? '') . ' ' . ($__ind['enr_prenom'] ?? ''));
            $creNom = trim(($__ind['cre_nom'] ?? '') . ' ' . ($__ind['cre_prenom'] ?? ''));
            $__ind['enregistre_par'] = $majNom !== '' ? $majNom : $creNom;
            $__ind['enregistre_le']  = !empty($__ind['date_maj']) ? $__ind['date_maj'] : ($__ind['datesaizi'] ?? '');
            $__ind['cree_par']       = $creNom;
            $__ind['cree_le']        = $__ind['datesaizi'] ?? '';
        }
        unset($__ind);

        // Resultats de l'annee precedente, par libelle d'indicateur, pour comparer
        // le meme indicateur sur deux annees consecutives.
        $anneeN1 = $annee - 1;
        $resN1Map = [];
        $sp1 = $pdo->prepare("SELECT * FROM tdb_indicateur_smq
                              WHERE idprocessus = ? AND annee = ? AND actif = 1");
        $sp1->execute([$idprocessus, $anneeN1]);
        foreach ($sp1->fetchAll(PDO::FETCH_ASSOC) as $pind) {
            $sv1 = $pdo->prepare("SELECT * FROM tdb_valeur_smq WHERE idindicateur = ? AND annee = ?");
            $sv1->execute([$pind['idindicateur'], $anneeN1]);
            $valN1 = [];
            for ($m = 1; $m <= 12; $m++) { $valN1[$m] = ['num' => null, 'den' => null, 'ope' => []]; }
            foreach ($sv1->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $valN1[(int)$r['mois']] = [
                    'num' => $r['numerateur'] !== null ? (float)$r['numerateur'] : null,
                    'den' => $r['denominateur'] !== null ? (float)$r['denominateur'] : null,
                    'ope' => tdb_decode_ope($r['operandes_json'] ?? null),
                ];
            }
            $resN1Map[mb_strtolower(trim((string)$pind['libelle']))] = tdb_consolider($pind, $valN1);
        }

        $out = [];
        $tauxGlobaux = [];
        foreach ($indicateurs as $ind) {
            $sv = $pdo->prepare("SELECT * FROM tdb_valeur_smq WHERE idindicateur = ? AND annee = ?");
            $sv->execute([$ind['idindicateur'], $annee]);
            $valeurs = [];
            foreach ($sv->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $valeurs[(int)$row['mois']] = [
                    'num' => $row['numerateur'] !== null ? (float)$row['numerateur'] : null,
                    'den' => $row['denominateur'] !== null ? (float)$row['denominateur'] : null,
                    'ope' => tdb_decode_ope($row['operandes_json'] ?? null),
                ];
            }
            $estFormule = (($ind['type_calcul'] ?? '') === 'formule');
            $formule = (string)($ind['mode_calcul_texte'] ?? '');
            $estDate = tdb_est_date($ind);
            $mensuel = [];
            for ($m = 1; $m <= 12; $m++) {
                $v = $valeurs[$m] ?? ['num' => null, 'den' => null, 'ope' => []];
                $mensuel[$m] = $estFormule
                    ? tdb_eval_formule($formule, tdb_ope_numerique($v['ope'], $estDate))
                    : tdb_valeur_mensuelle($ind['type_calcul'], $v['num'], $v['den']);
            }
            $valAll = [];
            for ($m = 1; $m <= 12; $m++) { $valAll[$m] = $valeurs[$m] ?? ['num' => null, 'den' => null, 'ope' => []]; }
            $resultat = tdb_consolider($ind, $valAll);

            $seuil = (float)$ind['seuil_critique'];
            $appr  = tdb_appreciation($resultat, $ind['cible'], $ind['sens'], $seuil);
            $taux  = tdb_taux_atteinte($resultat, $ind['cible'], $ind['sens']);
            $tauxGlobaux[] = $taux;

            $resN1 = $resN1Map[mb_strtolower(trim((string)$ind['libelle']))] ?? null;

            // Periodes d'affichage selon la frequence (mois, trimestres, etc.).
            $periodes = [];
            foreach (tdb_periodes_def($ind['frequence'] ?? 'M', $annee) as $pdef) {
                $periodes[] = [
                    'label'  => $pdef['label'],
                    'col'    => $pdef['col'],
                    'rep'    => $pdef['rep'],
                    'valeur' => tdb_valeur_periode($ind, $valAll, $pdef['mois']),
                ];
            }

            $out[] = [
                'indicateur'  => $ind,
                'mensuel'     => $mensuel,
                'periodes'    => $periodes,
                'resultat'    => $resultat,
                'resultat_n1' => $resN1,
                'taux'        => $taux,
                'appreciation' => $appr,
            ];
        }

        $global = tdb_performance_globale($tauxGlobaux);
        return ['indicateurs' => $out, 'global' => $global, 'annee' => $annee, 'annee_n1' => $annee - 1];
    }
}

if (!function_exists('finex_m3_synthese')) {
    /**
     * Synthese budgetaire FINEX du processus M3 pour une annee (lecture seule
     * de la base partagee). Reprend la logique de l'endpoint FINEX dashboard_stats.
     * Utilisee par l'ecran M3 et par la vue des performances globales.
     */
    function finex_m3_synthese(PDO $pdo, int $annee): array
    {
        $pct = fn($num, $den) => ($den > 0) ? round($num / $den * 100, 1) : 0.0;
        $out = [
            'finexOk' => false, 'exercice' => false, 'budget' => null, 'budgetVote' => 0.0,
            'isRect' => false, 'statut' => null, 'depenses' => 0.0, 'depCharges' => 0.0,
            'depInvest' => 0.0, 'recettes' => 0.0, 'solde' => 0.0,
            'tauxDep' => 0.0, 'tauxRec' => 0.0, 'tauxGlobal' => 0.0,
            'trimTxDep' => [0, 0, 0, 0], 'trimTxRec' => [0, 0, 0, 0], 'trimTxGlob' => [0, 0, 0, 0],
            'trimDep' => [0, 0, 0, 0], 'trimRec' => [0, 0, 0, 0],
            'moisTxDep' => [], 'moisTxRec' => [], 'moisDep' => [], 'moisRec' => [], 'moisSolde' => [],
        ];
        try {
            $se = $pdo->prepare("SELECT id_exercice, budget_vote_ca, budget_rectifie, statut
                                 FROM exercices_finex WHERE annee = ? LIMIT 1");
            $se->execute([$annee]);
            $ex = $se->fetch(PDO::FETCH_ASSOC);
            $out['finexOk'] = true;
            if (!$ex) return $out;

            $out['exercice']   = true;
            $idEx              = (int)$ex['id_exercice'];
            $out['budgetVote'] = (float)$ex['budget_vote_ca'];
            $budgetRect        = ($ex['budget_rectifie'] !== null) ? (float)$ex['budget_rectifie'] : 0.0;
            $out['isRect']     = $budgetRect > 0;
            $budget            = $out['isRect'] ? $budgetRect : $out['budgetVote'];
            $out['budget']     = $budget;
            $out['statut']     = $ex['statut'] ?? null;

            $sd = $pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM decaissements_finex WHERE id_exercice = ?");
            $sd->execute([$idEx]); $out['depCharges'] = (float)$sd->fetchColumn();
            $si = $pdo->prepare("SELECT COALESCE(SUM(execution),0) FROM investissements_finex WHERE id_exercice = ?");
            $si->execute([$idEx]); $out['depInvest'] = (float)$si->fetchColumn();
            $out['depenses'] = $out['depCharges'] + $out['depInvest'];
            $sr = $pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM encaissements_finex WHERE id_exercice = ?");
            $sr->execute([$idEx]); $out['recettes'] = (float)$sr->fetchColumn();

            $depM = array_fill(1, 12, 0.0); $recM = array_fill(1, 12, 0.0);
            $qd = $pdo->prepare("SELECT mois, SUM(montant) AS m FROM decaissements_finex WHERE id_exercice = ? GROUP BY mois");
            $qd->execute([$idEx]);
            foreach ($qd->fetchAll(PDO::FETCH_ASSOC) as $r) { $mo = (int)$r['mois']; if ($mo >= 1 && $mo <= 12) $depM[$mo] += (float)$r['m']; }
            $qi = $pdo->prepare("SELECT mois, SUM(execution) AS m FROM investissements_finex WHERE id_exercice = ? AND mois IS NOT NULL GROUP BY mois");
            $qi->execute([$idEx]);
            foreach ($qi->fetchAll(PDO::FETCH_ASSOC) as $r) { $mo = (int)$r['mois']; if ($mo >= 1 && $mo <= 12) $depM[$mo] += (float)$r['m']; }
            $qr = $pdo->prepare("SELECT mois, SUM(montant) AS m FROM encaissements_finex WHERE id_exercice = ? GROUP BY mois");
            $qr->execute([$idEx]);
            foreach ($qr->fetchAll(PDO::FETCH_ASSOC) as $r) { $mo = (int)$r['mois']; if ($mo >= 1 && $mo <= 12) $recM[$mo] += (float)$r['m']; }

            $cdm = 0.0; $crm = 0.0;
            for ($m = 1; $m <= 12; $m++) {
                $cdm += $depM[$m]; $crm += $recM[$m];
                $out['moisDep'][] = $cdm; $out['moisRec'][] = $crm;
                $out['moisTxDep'][] = $pct($cdm, $budget); $out['moisTxRec'][] = $pct($crm, $budget);
                $out['moisSolde'][] = $crm - $cdm;
            }
            $cd = 0.0; $cr = 0.0;
            for ($i = 0; $i < 4; $i++) {
                for ($k = 1; $k <= 3; $k++) { $mo = $i * 3 + $k; $cd += $depM[$mo]; $cr += $recM[$mo]; }
                $out['trimDep'][$i] = $cd; $out['trimRec'][$i] = $cr;
                $out['trimTxDep'][$i] = $pct($cd, $budget); $out['trimTxRec'][$i] = $pct($cr, $budget);
                $out['trimTxGlob'][$i] = round(($out['trimTxDep'][$i] + $out['trimTxRec'][$i]) / 2, 1);
            }
            $out['tauxDep']    = $pct($out['depenses'], $budget);
            $out['tauxRec']    = $pct($out['recettes'], $budget);
            $out['tauxGlobal'] = round(($out['tauxDep'] + $out['tauxRec']) / 2, 1);
            $out['solde']      = $out['recettes'] - $out['depenses'];
        } catch (Throwable $e) {
            error_log('finex_m3_synthese: ' . $e->getMessage());
            $out['finexOk'] = false;
        }
        return $out;
    }
}

if (!function_exists('tdb_m3_taux_atteinte')) {
    /**
     * Taux d'atteinte (0..1+) des trois indicateurs budgetaires FINEX de M3,
     * pour alimenter la performance globale. Cible <= 95 %, sens « ne pas
     * depasser ». Tableau vide si aucun exercice FINEX pour l'annee.
     */
    function tdb_m3_taux_atteinte(PDO $pdo, int $annee): array
    {
        $S = finex_m3_synthese($pdo, $annee);
        if (empty($S['exercice'])) return [];
        $cible = 0.95;
        $out = [];
        foreach (['tauxDep', 'tauxRec', 'tauxGlobal'] as $k) {
            $a = tdb_taux_atteinte((float)$S[$k] / 100.0, $cible, 'decroissant');
            if ($a !== null) $out[] = $a;
        }
        return $out;
    }
}