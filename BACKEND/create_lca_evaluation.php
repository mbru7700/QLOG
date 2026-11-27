<?php
session_start();
require("../param_connexion_bdd/connexiondb.php");

function sendAlert($msg, $type='error'){
    $c = $type==='success' ? '#03224c' : '#dc3545';
    $safe = addslashes(htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'));
    echo "<!DOCTYPE html><html><head>
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script></head><body>
    <script>document.addEventListener('DOMContentLoaded',()=>Swal.fire({
        title:'$safe',icon:'$type',confirmButtonColor:'$c',confirmButtonText:\"D'ACCORD\"
    }).then(()=>window.location.href='lca_evaluation.php'));</script></body></html>";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: lca_evaluation.php'); exit; }
if (empty($_SESSION['profil']))             sendAlert('Session expiree. Reconnectez-vous.');
if (!hash_equals($_SESSION['csrf_token']??'',$_POST['csrf_token']??'')) sendAlert('Token CSRF invalide.');

$numat      = (int)($_SESSION['numat'] ?? 0);
$texteId    = (int)($_POST['texte_id'] ?? 0);
$dateSaisie = trim($_POST['date_saisie'] ?? date('Y-m-d'));
$mode       = trim($_POST['mode'] ?? 'multiple'); // single = edition, multiple = insertion
$editId     = !empty($_POST['id']) ? (int)$_POST['id'] : 0;
$rows       = $_POST['rows'] ?? [];

if (!$texteId) sendAlert('Texte reglementaire obligatoire.', 'warning');
if (empty($rows)) sendAlert('Aucune ligne a enregistrer.', 'warning');

// ── Processus / Service (exclusif) ────────────────────────────────────────
$idprocRaw     = trim($_POST['idprocessus']     ?? '');
$codesrvRaw    = trim($_POST['codeserv_direct'] ?? '');
$idprocessus   = ($idprocRaw  !== '' && $idprocRaw  !== '0') ? (int)$idprocRaw  : null;
$codesrvDirect = ($codesrvRaw !== '' && $codesrvRaw !== '0') ? (int)$codesrvRaw : null;
// Exclusion mutuelle stricte
if ($codesrvDirect) { $idprocessus   = null; }
elseif ($idprocessus) { $codesrvDirect = null; }

try {
    $datesaizi  = date('d-m-Y H:i:s');
    $nbInserted = 0;
    $nbPac      = 0;

    foreach ($rows as $row) {
        $na   = trim($row['numero_article'] ?? '');
        $ex   = trim($row['exigence']       ?? '');
        $idd  = !empty($row['iddomaine'])  ? (int)$row['iddomaine'] : null;
        $appl = trim($row['applicabilite'] ?? '');
        $eval = trim($row['evaluation']    ?? '');
        $obs  = trim($row['observations']  ?? '');

        // Champs selon type evaluation
        if ($eval === 'Conforme') {
            $deEv = trim($row['conf_date_eval'] ?? '') ?: null;
            $me   = trim($row['conf_methode']   ?? '') ?: null;
            $ir   = !empty($row['conf_idresp']) ? (int)$row['conf_idresp'] : null;
            $pc   = trim($row['conf_preuves']   ?? '');
            $pnc  = ''; $am = ''; $ech = null;
        } elseif ($eval === 'Non conforme') {
            $deEv = trim($row['nc_date_eval']  ?? '') ?: null;
            $me   = trim($row['nc_methode']    ?? '') ?: null;
            $ir   = !empty($row['nc_idresp'])  ? (int)$row['nc_idresp'] : null;
            $pc   = '';
            $pnc  = trim($row['nc_preuves_nc'] ?? '');
            $am   = trim($row['nc_actions']    ?? '');
            $ech  = trim($row['nc_echeances']  ?? '') ?: null;
        } else {
            $deEv = null; $me = null; $ir = null;
            $pc = ''; $pnc = ''; $am = ''; $ech = null;
        }

        if (!$ex || !$appl) continue; // ignorer lignes vides

        // ── Mode EDITION (single) ────────────────────────────────
        if ($mode === 'single' && $editId > 0) {
            $su = $pdo->prepare("UPDATE lca_evaluation SET
                texte_id=:tid, date_saisie=:dsa,
                idprocessus=:iproc, codeserv_direct=:csrv,
                numero_article=:na, exigence=:ex, iddomaine=:idd,
                applicabilite=:ap, evaluation=:ev,
                date_evaluation=:de, methode_evaluation=:me, idresponsable=:ir,
                preuves_conformite=:pc, preuves_non_conformite=:pnc,
                actions_mise_en_oeuvre=:am, echeances=:ech, observations=:obs
                WHERE id=:eid");
            $su->bindValue(':tid',  $texteId,      PDO::PARAM_INT);
            $su->bindValue(':dsa',  $dateSaisie,   PDO::PARAM_STR);
            $su->bindValue(':iproc', $idprocessus,   $idprocessus   ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $su->bindValue(':csrv',  $codesrvDirect, $codesrvDirect ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $su->bindValue(':na',   $na,            PDO::PARAM_STR);
            $su->bindValue(':ex',   $ex,            PDO::PARAM_STR);
            $su->bindValue(':idd',  $idd,           $idd   ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $su->bindValue(':ap',   $appl,          PDO::PARAM_STR);
            $su->bindValue(':ev',   $eval ?: null,  $eval  ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $su->bindValue(':de',   $deEv,          $deEv  ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $su->bindValue(':me',   $me,            $me    ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $su->bindValue(':ir',   $ir,            $ir    ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $su->bindValue(':pc',   $pc,            PDO::PARAM_STR);
            $su->bindValue(':pnc',  $pnc,           PDO::PARAM_STR);
            $su->bindValue(':am',   $am,            PDO::PARAM_STR);
            $su->bindValue(':ech',  $ech,           $ech   ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $su->bindValue(':obs',  $obs,           PDO::PARAM_STR);
            $su->bindValue(':eid',  $editId,        PDO::PARAM_INT);
            $su->execute();
            sendAlert('Evaluation modifiee avec succes.', 'success');
        }

        // ── Mode INSERTION (multiple) ───────────────────────────
        $idpac = null;

        // Auto-PAC si Applicable + Non conforme
        if ($appl === 'Applicable' && $eval === 'Non conforme') {
            $sp = $pdo->prepare(
                "INSERT INTO plan_amelioration_continu_smq
                 (description_constat,nature_constat,idorigine_source,
                  date_fin_prevue,idresponsable,statut,numat,datesaizi,
                  impact_constat,correction,delai_correction,causes_constat,
                  actions_correctives,collaborateurs,date_report_1,date_report_2,
                  acceptation_pac,ref_preuves_mise_en_oeuvre,date_mise_en_oeuvre,
                  date_verification_efficacite,action_efficace,nouveaux_risques_opportunites,
                  commentaire,nouvo_risque,critere_verification,comater_acceptation_pac,
                  ref_preuve_dispo_server,acceptation_datereport1,acceptation_datereport2,
                  idprocessus,codeserv_direct)
                 VALUES(:desc,'NC',8,:datefin,:idr,'Ouvert',:nu,:ds,
                        '','',null,'',
                        :actions,'',null,null,
                        '','',null,null,'','',
                        '','','','','','','',
                        :iproc_pac,:csrv_pac)");
            $sp->bindValue(':desc',     $ex,            PDO::PARAM_STR);
            $sp->bindValue(':datefin',  $ech,           $ech  ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $sp->bindValue(':idr',      $ir ?: '',      PDO::PARAM_STR);
            $sp->bindValue(':nu',       $numat,         PDO::PARAM_INT);
            $sp->bindValue(':ds',       $datesaizi,     PDO::PARAM_STR);
            $sp->bindValue(':actions',  $am,            PDO::PARAM_STR);
            $sp->bindValue(':iproc_pac',$idprocessus,   $idprocessus   ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $sp->bindValue(':csrv_pac', $codesrvDirect, $codesrvDirect ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $sp->execute();
            $idpac = (int)$pdo->lastInsertId();
            $nbPac++;
        }

        // INSERT evaluation
        $si = $pdo->prepare("INSERT INTO lca_evaluation
            (texte_id, date_saisie, idprocessus, codeserv_direct,
             numero_article, exigence, iddomaine, applicabilite, evaluation,
             date_evaluation, methode_evaluation, idresponsable,
             preuves_conformite, preuves_non_conformite, actions_mise_en_oeuvre,
             echeances, observations, idpac_genere, numat, datesaizi)
            VALUES
            (:tid, :dsa, :iproc, :csrv,
             :na, :ex, :idd, :ap, :ev,
             :de, :me, :ir,
             :pc, :pnc, :am,
             :ech, :obs, :ipg, :nu, :ds)");
        $si->bindValue(':tid',  $texteId,      PDO::PARAM_INT);
        $si->bindValue(':dsa',  $dateSaisie,   PDO::PARAM_STR);
        $si->bindValue(':iproc', $idprocessus,   $idprocessus   ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $si->bindValue(':csrv',  $codesrvDirect, $codesrvDirect ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $si->bindValue(':na',   $na,           PDO::PARAM_STR);
        $si->bindValue(':ex',   $ex,           PDO::PARAM_STR);
        $si->bindValue(':idd',  $idd,          $idd   ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $si->bindValue(':ap',   $appl,         PDO::PARAM_STR);
        $si->bindValue(':ev',   $eval ?: null, $eval  ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $si->bindValue(':de',   $deEv,         $deEv  ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $si->bindValue(':me',   $me,           $me    ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $si->bindValue(':ir',   $ir,           $ir    ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $si->bindValue(':pc',   $pc,           PDO::PARAM_STR);
        $si->bindValue(':pnc',  $pnc,          PDO::PARAM_STR);
        $si->bindValue(':am',   $am,           PDO::PARAM_STR);
        $si->bindValue(':ech',  $ech,          $ech   ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $si->bindValue(':obs',  $obs,          PDO::PARAM_STR);
        $si->bindValue(':ipg',  $idpac,        $idpac ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $si->bindValue(':nu',   $numat,        PDO::PARAM_INT);
        $si->bindValue(':ds',   $datesaizi,    PDO::PARAM_STR);
        $si->execute();
        $nbInserted++;
    }

    if ($nbInserted === 0 && $mode !== 'single') {
        sendAlert('Aucune ligne valide (exigence et applicabilite obligatoires).', 'warning');
    }
    $msg = "$nbInserted evaluation(s) enregistree(s).";
    if ($nbPac > 0) $msg .= " $nbPac PAC auto-genere(s).";
    sendAlert($msg, 'success');

} catch (PDOException $e) {
    sendAlert('Erreur BDD : ' . $e->getMessage());
}