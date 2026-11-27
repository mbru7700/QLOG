<?php
/**
 * tdb_rappel_reporting.php
 * -----------------------------------------------------------------------------
 * Rappels de reporting des indicateurs par email aux pilotes et co-pilotes.
 *
 *   action = 'apercu'  (defaut) : lecture seule. Retourne la liste des processus
 *                        en retard, les indicateurs et periodes non renseignes,
 *                        et les destinataires. Aucun email n'est envoye.
 *   action = 'envoyer' : envoie un email de rappel a chaque pilote / co-pilote
 *                        des processus en retard, puis journalise l'operation.
 *
 * Reserve a l'administration / cellule qualite (acc_acces_total()).
 * Securite (OWASP) : controle d'acces serveur, CSRF sur l'envoi, PDO prepare,
 * sorties JSON et emails echappes, journalisation des envois.
 * -----------------------------------------------------------------------------
 */

ini_set('display_errors', '0');
ob_start();

// Filet de securite : transforme toute erreur fatale (fichier manquant, etc.)
// en reponse JSON lisible, plutot qu'un 500 muet cote navigateur.
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        if (!headers_sent()) header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => false, 'message' => 'Erreur serveur : ' . $e['message']]);
    }
});

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('tdb_commun.php');
require_once('tdb_rappel_commun.php');

try {
    if (!acc_acces_total()) {
        tdb_json(['success' => false, 'message' => "Acces reserve a l'administration et a la cellule qualite."]);
    }

    $action = strtolower(trim((string)($_REQUEST['action'] ?? 'apercu')));
    $today  = new DateTime('today');

    // Filtres communs (valides cote serveur) : processus precis et/ou annee.
    $fProc = null;
    if (isset($_REQUEST['idprocessus']) && $_REQUEST['idprocessus'] !== '') {
        $fv = acc_valid_id($_REQUEST['idprocessus']);
        if ($fv !== false) $fProc = $fv;
    }
    $fAnnee = null;
    if (isset($_REQUEST['annee']) && $_REQUEST['annee'] !== '') {
        $av = (int)$_REQUEST['annee'];
        if ($av >= 2000 && $av <= 2100) $fAnnee = $av;
    }

    // ----------------------------------------------------------------- APERCU
    if ($action === 'apercu') {
        $retards = rr_collecter($pdo, $today, $fProc, $fAnnee);

        // Dernier envoi reussi (global et par processus) : evite de re-solliciter
        // les pilotes trop souvent.
        $dernierGlobal = null;
        $dernierMap = [];
        $fmt = function ($v) {
            if (!$v || $v === '0000-00-00 00:00:00') return null;
            try { $d = new DateTime($v); return $d->format('d/m/Y') . ' a ' . $d->format('H:i'); }
            catch (Throwable $e) { return null; }
        };
        try {
            $dernierGlobal = $fmt($pdo->query("SELECT MAX(datesaizi) FROM tdb_rappel_reporting_smq WHERE statut = 'envoye'")->fetchColumn());
            $rs = $pdo->query("SELECT idprocessus, MAX(datesaizi) AS d FROM tdb_rappel_reporting_smq WHERE statut = 'envoye' GROUP BY idprocessus")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rs as $row) { $dernierMap[(int)$row['idprocessus']] = $fmt($row['d']); }
        } catch (Throwable $e) {
            // Table de journal absente (migration non jouee) : pas de dernier envoi.
        }

        $out = [];
        $totInd = 0;
        $totDest = 0;
        foreach ($retards as $ip => $r) {
            $p = $r['proc'];
            if (!$p) continue;
            $dest  = rr_destinataires($p);
            $nbInd = count($r['items']);
            $totInd += $nbInd;
            $totDest += count(array_filter($dest, fn($d) => $d['valide']));
            $out[] = [
                'idprocessus'    => (int)$ip,
                'code'           => $p['codeprocessus'],
                'nom'            => $p['nomprocessus'],
                'destinataires'  => $dest,
                'nb_indicateurs' => $nbInd,
                'dernier_envoi'  => $dernierMap[(int)$ip] ?? null,
                'items'          => array_map(fn($it) => [
                    'libelle'  => $it['libelle'],
                    'periodes' => $it['periodes'],
                ], $r['items']),
            ];
        }

        // Listes pour alimenter les menus de choix (processus et annee).
        $listeProc = $pdo->query("SELECT idprocessus, codeprocessus, nomprocessus FROM processus_smq ORDER BY codeprocessus")->fetchAll(PDO::FETCH_ASSOC);
        $annees = array_map('intval', $pdo->query("SELECT DISTINCT annee FROM tdb_indicateur_smq WHERE annee > 0 ORDER BY annee DESC")->fetchAll(PDO::FETCH_COLUMN));

        tdb_json([
            'success'         => true,
            'today'           => $today->format('d/m/Y'),
            'dernier_envoi'   => $dernierGlobal,
            'processus'       => $out,
            'totaux'          => ['processus' => count($out), 'indicateurs' => $totInd, 'destinataires' => $totDest],
            'filtre'          => ['idprocessus' => $fProc, 'annee' => $fAnnee],
            'liste_processus' => array_map(fn($p) => ['id' => (int)$p['idprocessus'], 'code' => $p['codeprocessus'], 'nom' => $p['nomprocessus']], $listeProc),
            'annees'          => $annees,
        ]);
    }

    // ---------------------------------------------------------------- ENVOYER
    if ($action === 'envoyer') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') tdb_json(['success' => false, 'message' => 'Methode non autorisee.']);
        if (!acc_csrf_check()) tdb_json(['success' => false, 'message' => 'Jeton de securite invalide.']);

        $cfg = rr_config_mail();
        if (!$cfg) tdb_json(['success' => false, 'message' => "Configuration email absente. Creez config_mail_smq.php."]);

        $numat = $_SESSION['numat'] ?? null;

        // Filtres : envoi groupe (tous) ou cible sur un processus et/ou une annee.
        $retards = rr_collecter($pdo, $today, $fProc, $fAnnee);

        $sent = 0;
        $failed = 0;
        $skipped = 0;
        $details = [];

        foreach ($retards as $ip => $r) {
            $p = $r['proc'];
            if (!$p) continue;

            $nbInd      = count($r['items']);
            $periodeRef = rr_periode_ref($r['items']);
            $dest       = array_values(array_filter(rr_destinataires($p), fn($d) => $d['valide']));

            if (empty($dest)) {
                $skipped++;
                $details[] = ['processus' => $p['codeprocessus'], 'statut' => 'ignore', 'info' => 'Aucune adresse email valide'];
                rr_log($pdo, (int)$ip, '', $nbInd, $periodeRef, 'ignore', 'Aucune adresse email valide', $numat);
                continue;
            }

            $subject = 'QLOG SMQ - Rappel reporting des indicateurs (' . $p['codeprocessus'] . ')';

            $okAll  = true;
            $errs   = [];
            $emails = [];
            foreach ($dest as $d) {
                $html = rr_corps_mail($p, $r['items'], $today, $d['name'], $d['role']);
                $res  = rr_envoyer_mail($cfg, $d['email'], $d['name'], $subject, $html);
                $emails[] = $d['email'];
                if ($res['ok']) {
                    $sent++;
                } else {
                    $failed++;
                    $okAll = false;
                    $errs[] = $d['email'] . ': ' . $res['err'];
                }
            }

            rr_log($pdo, (int)$ip, implode(';', $emails), $nbInd, $periodeRef, $okAll ? 'envoye' : 'echec', $okAll ? null : implode(' | ', $errs), $numat);
            $details[] = [
                'processus'     => $p['codeprocessus'],
                'statut'        => $okAll ? 'envoye' : 'echec',
                'destinataires' => $emails,
                'info'          => $okAll ? null : implode(' | ', $errs),
            ];
        }

        tdb_json([
            'success' => true,
            'message' => "Rappels traites : $sent envoye(s), $failed echec(s), $skipped ignore(s).",
            'sent'    => $sent,
            'failed'  => $failed,
            'skipped' => $skipped,
            'details' => $details,
        ]);
    }

    tdb_json(['success' => false, 'message' => 'Action inconnue.']);

} catch (Throwable $e) {
    tdb_json(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
}