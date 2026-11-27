<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");
require_once('acces_processus.php');

$userProfile = $_SESSION['profil']   ?? '';
$codeserv    = $_SESSION['codeserv'] ?? '';
$numat       = $_SESSION['numat']    ?? '';
$codedirec   = $_SESSION['codedirec']?? '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8 || $codedirec == 10);
$isConsultant= ($userProfile === 'Consultant');
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf_token'];

// ── Processus selon l'habilitation (processus affectés) ───────────────────
// Accès complet pour l'administration ; sinon uniquement les processus affectés.
if (acc_acces_total() || $isAdmin) {
    $processus = $pdo->query(
        "SELECT p.idprocessus, p.nomprocessus, p.codeprocessus, s.abrevserv
         FROM processus_smq p LEFT JOIN service_anac s ON s.codeserv=p.codeserv
         ORDER BY p.codeprocessus")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $procsAutorises = acc_processus_autorises();
    if (empty($procsAutorises)) {
        $processus = [];
    } else {
        $ph = implode(',', array_fill(0, count($procsAutorises), '?'));
        $st = $pdo->prepare(
            "SELECT p.idprocessus, p.nomprocessus, p.codeprocessus, s.abrevserv
             FROM processus_smq p LEFT JOIN service_anac s ON s.codeserv=p.codeserv
             WHERE p.idprocessus IN ($ph) ORDER BY p.codeprocessus");
        $st->execute(array_map('intval', $procsAutorises));
        $processus = $st->fetchAll(PDO::FETCH_ASSOC);
    }
}

// ── Services ──────────────────────────────────────────────────────────────
if ($isAdmin) {
    $services_form = $pdo->query(
        "SELECT codeserv,libserv,abrevserv FROM service_anac WHERE codeserv!=1 ORDER BY libserv"
    )->fetchAll(PDO::FETCH_ASSOC);
} else {
    $st = $pdo->prepare("SELECT codeserv,libserv,abrevserv FROM service_anac WHERE codeserv=?");
    $st->execute([$codeserv]); $services_form = $st->fetchAll(PDO::FETCH_ASSOC);
}
$nomSvcUser = '';
foreach ($services_form as $sv) {
    if ($sv['codeserv']==$codeserv) { $nomSvcUser=$sv['abrevserv'].' - '.$sv['libserv']; break; }
}

// ── Listes de reference ───────────────────────────────────────────────────
$textes_list = $pdo->query(
    "SELECT id, reference, titre, source, date_texte,
            CONCAT('[',reference,'] ',titre) AS label
     FROM lca_textes ORDER BY reference")->fetchAll(PDO::FETCH_ASSOC);

$domaines     = $pdo->query("SELECT iddomaine,nomdomaine FROM domaine ORDER BY nomdomaine")->fetchAll(PDO::FETCH_ASSOC);
$responsables = $pdo->query("SELECT idresponsable,responsable FROM responsable_action_smq ORDER BY responsable")->fetchAll(PDO::FETCH_ASSOC);

// ── Filtres + pagination ──────────────────────────────────────────────────
$fTexte = (int)($_GET['texte']??0);
$fAppl  = trim($_GET['appl']  ??'');
$fEval  = trim($_GET['eval']  ??'');
$search = trim($_GET['q']     ??'');
$limit  = 15;
$page   = max(1,(int)($_GET['page']??1));
$offset = ($page-1)*$limit;

$wh = ['1=1']; $params = [];
if ($fTexte) { $wh[] = 'e.texte_id=:tid';    $params[':tid']  = $fTexte; }
if ($fAppl)  { $wh[] = 'e.applicabilite=:ap'; $params[':ap']   = $fAppl; }
if ($fEval)  { $wh[] = 'e.evaluation=:ev';    $params[':ev']   = $fEval; }
if ($search) { $wh[] = '(e.exigence LIKE :s OR t.titre LIKE :s OR t.reference LIKE :s)';
               $params[':s'] = "%$search%"; }

// Restriction d'accès : hors administration, habilitation par processus
// (processus affectés à l'utilisateur) ou service direct de l'utilisateur.
if (!$isAdmin) {
    $accEval = acc_clause_proc_ou_service_named('e.idprocessus', 'e.codeserv_direct', $codeserv, 'apEvalL');
    $wh[] = ($accEval['cond'] !== '') ? $accEval['cond'] : '1=0';
    foreach ($accEval['params'] as $pk => $pv) { $params[$pk] = $pv; }
}

$whereSQL = implode(' AND ',$wh);
$joinEx   = "LEFT JOIN processus_smq pr ON pr.idprocessus=e.idprocessus
             LEFT JOIN service_anac svc_d ON svc_d.codeserv=e.codeserv_direct";

$cnt = $pdo->prepare(
    "SELECT COUNT(*) FROM lca_evaluation e LEFT JOIN lca_textes t ON t.id=e.texte_id $joinEx WHERE $whereSQL");
foreach ($params as $k=>$v) $cnt->bindValue($k,$v,PDO::PARAM_STR);
$cnt->execute(); $total=(int)$cnt->fetchColumn(); $totalPages=max(1,(int)ceil($total/$limit));

$lst = $pdo->prepare(
    "SELECT e.*, t.titre AS texte_titre, t.reference AS texte_ref,
            d.nomdomaine, ra.responsable AS resp_nom,
            pr.nomprocessus, pr.codeprocessus,
            svc_d.libserv AS svc_dir_lib, svc_d.abrevserv AS svc_dir_abrev
     FROM lca_evaluation e
     LEFT JOIN lca_textes t ON t.id=e.texte_id
     LEFT JOIN domaine d ON d.iddomaine=e.iddomaine
     LEFT JOIN responsable_action_smq ra ON ra.idresponsable=e.idresponsable
     $joinEx
     WHERE $whereSQL ORDER BY e.id DESC LIMIT :lim OFFSET :off");
foreach ($params as $k=>$v) $lst->bindValue($k,$v,PDO::PARAM_STR);
$lst->bindValue(':lim',$limit,PDO::PARAM_INT); $lst->bindValue(':off',$offset,PDO::PARAM_INT);
$lst->execute(); $evaluations = $lst->fetchAll(PDO::FETCH_ASSOC);

// KPIs
$kpiWh='1=1'; $kpiP=[];
if (!$isAdmin) {
    $accKpi = acc_clause_proc_ou_service('e.idprocessus', 'e.codeserv_direct', $codeserv);
    $kpiWh .= ($accKpi['cond'] !== '') ? ' AND ' . $accKpi['cond'] : ' AND 1=0';
    foreach ($accKpi['params'] as $pv) { $kpiP[] = $pv; }
}
$stk = $pdo->prepare(
    "SELECT COUNT(*) AS total,
            SUM(evaluation='Conforme') AS conformes,
            SUM(evaluation='Non conforme') AS non_conformes,
            SUM(applicabilite='Non applicable') AS na,
            SUM(idpac_genere IS NOT NULL) AS pac_generes
     FROM lca_evaluation e WHERE $kpiWh");
$stk->execute($kpiP); $stats = $stk->fetch(PDO::FETCH_ASSOC);
?>
<?php include("menu.php"); ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
<style>
:root{--anac:#03224c;--anac2:#1e4a8e;}
.card-eval{border:none;border-radius:14px;box-shadow:0 6px 24px rgba(0,0,0,.08);overflow:hidden;margin-bottom:20px;}
.hdr-eval{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;padding:18px 22px;}
.tbl-eval thead th{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;border:none;padding:12px 9px;font-size:12px;}
.tbl-eval tbody tr:hover{background:#f0f4ff;}
.badge-conf {background:#d4edda;color:#155724;border-radius:20px;padding:3px 10px;font-size:11px;font-weight:700;}
.badge-nonc {background:#f8d7da;color:#721c24;border-radius:20px;padding:3px 10px;font-size:11px;font-weight:700;}
.badge-na   {background:#e2e3e5;color:#383d41;border-radius:20px;padding:3px 10px;font-size:11px;font-weight:700;}
.badge-info-g{background:#cce5ff;color:#004085;border-radius:20px;padding:3px 10px;font-size:11px;font-weight:700;}
.kpi-lca{border:none;border-radius:12px;padding:16px;text-align:center;transition:.2s;color:#fff;}
.kpi-lca:hover{transform:translateY(-3px);box-shadow:0 8px 20px rgba(0,0,0,.12);}
.kpi-lca .val{font-size:26px;font-weight:800;}
.kpi-lca .lbl{font-size:12px;font-weight:600;opacity:.9;}
.eval-row{background:#f8f9fa;border:1.5px solid #dee2e6;border-radius:12px;padding:18px;margin-bottom:16px;position:relative;}
.eval-row:hover{border-color:var(--anac);}
.row-num{position:absolute;top:-12px;left:16px;background:var(--anac);color:#fff;border-radius:20px;padding:2px 12px;font-size:12px;font-weight:700;}
.btn-remove-row{position:absolute;top:10px;right:12px;background:#dc3545;color:#fff;border:none;border-radius:6px;padding:4px 10px;font-size:12px;cursor:pointer;}
.btn-add-row{background:linear-gradient(135deg,#28a745,#1e7e34);color:#fff;border:none;border-radius:8px;padding:10px 20px;font-weight:600;cursor:pointer;width:100%;margin-top:8px;}
.btn-add-row:hover{opacity:.9;}
.cond-sec{display:none;animation:fadeInC .25s;}
@keyframes fadeInC{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:translateY(0)}}
.sec-conf{background:#f0fff4;border:1.5px solid #28a745;border-radius:10px;padding:14px;margin-top:10px;}
.sec-nonc{background:#fff5f5;border:1.5px solid #dc3545;border-radius:10px;padding:14px;margin-top:10px;}
.sec-na  {background:#f8f9fa;border:1.5px solid #6c757d;border-radius:10px;padding:14px;margin-top:10px;}
.pac-alert{background:#fff3cd;border:1.5px solid #ffc107;border-radius:8px;padding:10px 14px;font-size:12.5px;}
.rdonly{background:#e9ecef!important;color:#495057;}
.mode-pill{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:20px;cursor:pointer;font-size:13px;font-weight:600;border:2px solid #dee2e6;background:#fff;color:#555;transition:all .2s;margin:0;}
.mode-pill.active{border-color:var(--anac);background:var(--anac);color:#fff;box-shadow:0 4px 12px rgba(3,34,76,.25);}
.select2-container{width:100%!important;}
.select2-container .select2-selection--single{height:38px!important;}
.select2-container--default .select2-selection--single .select2-selection__rendered{line-height:36px!important;}
.select2-container--default .select2-selection--single .select2-selection__arrow{height:36px!important;}
</style>
</div></aside>
<div class="content-wrapper">
<section class="content-header">
  <div class="container-fluid">
    <h1 style="color:var(--anac);font-weight:700"><i class="fas fa-clipboard-check mr-2"></i>LCA - Evaluation de la Conformite</h1>
  </div>
</section>
<section class="content"><div class="container-fluid">

<?php if (isset($_GET['msg'])): ?>
<script>document.addEventListener('DOMContentLoaded',()=>Swal.fire({
  icon:'<?php echo addslashes($_GET['type']??'info');?>',
  title:'<?php echo addslashes(htmlspecialchars($_GET['msg']??''));?>',
  timer:3500,timerProgressBar:true,confirmButtonColor:'#03224c'}));</script>
<?php endif; ?>

<!-- KPIs -->
<div class="row mb-3">
  <?php $kpis=[
    ['val'=>$stats['total']??0,'lbl'=>'Total','ico'=>'fa-clipboard-list','g1'=>'#03224c','g2'=>'#1e4a8e'],
    ['val'=>$stats['conformes']??0,'lbl'=>'Conformes','ico'=>'fa-check-circle','g1'=>'#28a745','g2'=>'#1e7e34'],
    ['val'=>$stats['non_conformes']??0,'lbl'=>'Non conformes','ico'=>'fa-times-circle','g1'=>'#dc3545','g2'=>'#c82333'],
    ['val'=>$stats['na']??0,'lbl'=>'Non applicables','ico'=>'fa-minus-circle','g1'=>'#6c757d','g2'=>'#545b62'],
    ['val'=>$stats['pac_generes']??0,'lbl'=>'PAC auto-generes','ico'=>'fa-robot','g1'=>'#fd7e14','g2'=>'#e55a00'],
  ]; foreach ($kpis as $k): ?>
  <div class="col-md-2 col-sm-6 mb-2">
    <div class="kpi-lca" style="background:linear-gradient(135deg,<?php echo $k['g1'];?>,<?php echo $k['g2'];?>);">
      <i class="fas <?php echo $k['ico'];?> fa-2x mb-1"></i>
      <div class="val"><?php echo $k['val'];?></div>
      <div class="lbl"><?php echo $k['lbl'];?></div>
    </div>
  </div>
  <?php endforeach; ?>
  <div class="col-md-2 col-sm-6 mb-2 d-flex align-items-center">
    <button class="btn w-100 font-weight-bold" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;border-radius:8px;padding:12px;"
            data-toggle="modal" data-target="#modalEval">
      <i class="fas fa-plus mr-1"></i>Nouvelle evaluation
    </button>
  </div>
</div>

<!-- Filtres -->
<div class="card card-eval">
  <div class="card-body p-3">
    <form method="GET" class="row align-items-end">
      <div class="col-md-4">
        <label class="small font-weight-bold">Texte reglementaire</label>
        <select name="texte" class="form-control form-control-sm">
          <option value="">Tous les textes</option>
          <?php foreach ($textes_list as $tl): ?>
          <option value="<?php echo $tl['id'];?>" <?php echo $fTexte==$tl['id']?'selected':'';?>>
            <?php echo htmlspecialchars($tl['label']);?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="small font-weight-bold">Applicabilite</label>
        <select name="appl" class="form-control form-control-sm">
          <option value="">Toutes</option>
          <?php foreach (['Applicable','Non applicable','Information generale'] as $a): ?>
          <option <?php echo $fAppl===$a?'selected':'';?>><?php echo $a;?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="small font-weight-bold">Evaluation</label>
        <select name="eval" class="form-control form-control-sm">
          <option value="">Toutes</option>
          <option <?php echo $fEval==='Conforme'?'selected':'';?>>Conforme</option>
          <option <?php echo $fEval==='Non conforme'?'selected':'';?>>Non conforme</option>
        </select>
      </div>
      <div class="col-md-2">
        <label class="small font-weight-bold">Recherche</label>
        <input type="text" name="q" value="<?php echo htmlspecialchars($search);?>" class="form-control form-control-sm" placeholder="Exigence...">
      </div>
      <div class="col-md-2 d-flex" style="gap:6px;">
        <button class="btn btn-primary btn-sm"><i class="fas fa-filter mr-1"></i>Filtrer</button>
        <a href="lca_evaluation.php" class="btn btn-secondary btn-sm"><i class="fas fa-undo"></i></a>
      </div>
    </form>
  </div>
</div>

<!-- Tableau -->
<div class="card card-eval">
  <div class="hdr-eval d-flex justify-content-between align-items-center">
    <h5 class="mb-0"><i class="fas fa-list-ol mr-2"></i>Evaluations
      <span style="background:rgba(255,255,255,.2);border-radius:20px;padding:2px 12px;font-size:14px;margin-left:8px;"><?php echo $total;?></span>
    </h5>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table tbl-eval mb-0">
        <thead>
          <tr><th>#</th><th>Texte / Ref.</th><th>N° Art.</th><th>Exigence</th>
          <th>Processus / Service</th><th>Applicabilite</th><th>Evaluation</th><th>PAC</th><th class="text-center">Actions</th></tr>
        </thead>
        <tbody>
        <?php if (empty($evaluations)): ?>
          <tr><td colspan="9" class="text-center py-5 text-muted">
            <i class="fas fa-search fa-3x d-block mb-2"></i>Aucun resultat.
          </td></tr>
        <?php else: $n=$offset+1; foreach ($evaluations as $ev): ?>
        <tr>
          <td style="color:var(--anac);font-weight:700;"><?php echo $n++;?></td>
          <td style="max-width:260px;white-space:normal;word-break:break-word;line-height:1.4;">
            <small class="text-muted d-block"><?php echo htmlspecialchars($ev['texte_ref']??'');?></small>
            <?php echo htmlspecialchars($ev['texte_titre']??'');?>
          </td>
          <td class="text-center"><?php echo htmlspecialchars($ev['numero_article']??'');?></td>
          <td style="max-width:320px;font-size:12.5px;white-space:normal;word-break:break-word;line-height:1.4;"><?php echo htmlspecialchars($ev['exigence']??'');?></td>
          <td style="max-width:220px;white-space:normal;word-break:break-word;line-height:1.4;">
            <?php if (!empty($ev['idprocessus'])): ?>
              <small><i class="fas fa-project-diagram text-primary mr-1"></i><?php echo htmlspecialchars(($ev['codeprocessus']??'').'-'.($ev['nomprocessus']??''));?></small>
            <?php elseif (!empty($ev['codeserv_direct'])): ?>
              <small><i class="fas fa-building text-warning mr-1"></i><?php echo htmlspecialchars(($ev['svc_dir_abrev']??'').' '.($ev['svc_dir_lib']??''));?></small>
            <?php else: echo '<span class="text-muted">-</span>'; endif; ?>
          </td>
          <td>
            <?php $aC=['Applicable'=>'badge-conf','Non applicable'=>'badge-na','Information generale'=>'badge-info-g'];
            $a=$ev['applicabilite']??''; ?>
            <span class="<?php echo $aC[$a]??'badge-na';?>"><?php echo htmlspecialchars($a);?></span>
          </td>
          <td>
            <?php if ($ev['evaluation']): ?>
            <span class="<?php echo $ev['evaluation']==='Conforme'?'badge-conf':'badge-nonc';?>"><?php echo htmlspecialchars($ev['evaluation']);?></span>
            <?php else: echo '<span class="text-muted">-</span>'; endif; ?>
          </td>
          <td class="text-center">
            <?php if ($ev['idpac_genere']): ?>
            <span style="background:var(--anac);color:#fff;border-radius:8px;padding:2px 8px;font-size:11px;font-weight:700;">#<?php echo $ev['idpac_genere'];?></span>
            <?php else: echo '-'; endif; ?>
          </td>
          <td class="text-center" style="white-space:nowrap;">
            <!-- Voir details -->
            <button class="btn btn-sm btn-info" onclick="viewEval(<?php echo $ev['id'];?>)" title="Voir details">
              <i class="fas fa-eye"></i>
            </button>
            <!-- Modifier - grise si valide par DJ -->
            <?php if ($ev['statut']==='Clôturée'): ?>
            <button class="btn btn-sm btn-secondary ml-1" disabled
                    title="Valide par la DJ - modification impossible"
                    style="opacity:.45;cursor:not-allowed;">
              <i class="fas fa-edit"></i>
            </button>
            <?php else: ?>
            <button class="btn btn-sm btn-warning ml-1" onclick="editEval(<?php echo $ev['id'];?>)" title="Modifier">
              <i class="fas fa-edit"></i>
            </button>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
            <?php if (($ev['statut']??'') === 'ClÃ´turÃ©e'): ?>
            <button class="btn btn-sm btn-secondary ml-1" disabled
                    title="ValidÃ© par la DJ - suppression impossible"
                    style="opacity:.45;cursor:not-allowed;">
              <i class="fas fa-trash"></i>
            </button>
            <?php else: ?>
            <button class="btn btn-sm btn-danger ml-1" onclick="deleteEval(<?php echo $ev['id'];?>)" title="Supprimer">
              <i class="fas fa-trash"></i>
            </button>
            <?php endif; ?>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php if ($totalPages>1): ?>
  <div class="card-footer d-flex justify-content-center">
    <nav><ul class="pagination pagination-sm mb-0">
    <?php for ($p=1;$p<=$totalPages;$p++): ?>
    <li class="page-item <?php echo $p==$page?'active':'';?>">
      <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET,['page'=>$p]));?>"><?php echo $p;?></a>
    </li>
    <?php endfor; ?>
    </ul></nav>
  </div>
  <?php endif; ?>
</div>
</div></section>

<!-- ════ MODALE SAISIE EVALUATION ════ -->
<div class="modal fade" id="modalEval" tabindex="-1" data-backdrop="static">
  <div class="modal-dialog modal-xl">
    <div class="modal-content" style="border-radius:14px;overflow:hidden;">
      <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
        <h5 class="modal-title"><i class="fas fa-clipboard-check mr-2"></i><span id="evalModalTitle">Nouvelle evaluation</span></h5>
        <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
      </div>
      <div class="modal-body" style="max-height:82vh;overflow-y:auto;">
        <form id="formEval" method="POST" action="create_lca_evaluation.php">
          <input type="hidden" name="csrf_token" value="<?php echo $csrf;?>">
          <input type="hidden" name="id"   id="evalId"   value="">
          <input type="hidden" name="mode" id="evalMode" value="multiple">
          <!-- Inputs finaux geres par JS, soumis au serveur -->
          <input type="hidden" name="idprocessus"    id="hid_idproc" value="">
          <input type="hidden" name="codeserv_direct" id="hid_csrv"   value="">

          <!-- En-tete : Texte + Date -->
          <div class="row mb-3" style="background:#f0f4ff;border-radius:10px;padding:14px 10px;margin:0 0 10px;">
            <div class="col-md-5">
              <label class="font-weight-bold" style="color:#03224c;">Texte reglementaire <span class="text-danger">*</span></label>
              <select name="texte_id" id="evalTexteId" class="form-control sel2m" required onchange="onTexteChange(this)">
                <option value="">Selectionner un texte...</option>
                <?php foreach ($textes_list as $tl): ?>
                <option value="<?php echo $tl['id'];?>"
                        data-ref="<?php echo htmlspecialchars($tl['reference']);?>"
                        data-source="<?php echo htmlspecialchars($tl['source']??'');?>"
                        data-date="<?php echo htmlspecialchars(($tl['date_texte'] && $tl['date_texte']!='0000-00-00')?$tl['date_texte']:'');?>">
                  <?php echo htmlspecialchars($tl['label']);?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="font-weight-bold" style="color:#6c757d;">Reference</label>
              <textarea id="evalRef" class="form-control rdonly" readonly rows="2" tabindex="-1" style="resize:none;font-size:12px;"></textarea>
            </div>
            <div class="col-md-2">
              <label class="font-weight-bold" style="color:#6c757d;">Source</label>
              <input type="text" id="evalSource" class="form-control rdonly" readonly tabindex="-1">
            </div>
            <div class="col-md-2">
              <label class="font-weight-bold" style="color:#6c757d;">Date de publication</label>
              <input type="date" name="date_saisie" id="evalDateSaisie" class="form-control rdonly" readonly tabindex="-1" value="">
            </div>
          </div>

          <!-- Processus / Service -->
          <div class="mb-3 p-3" style="background:#fff;border:1.5px solid #dee2e6;border-radius:10px;">
            <label class="font-weight-bold" style="color:#03224c;font-size:13.5px;">
              <i class="fas fa-sliders-h mr-2"></i>Rattachement <span class="text-danger">*</span>
            </label>
            <div class="d-flex mt-2 mb-3" style="gap:10px;">
              <label class="mode-pill active" id="pillProc" onclick="setLcaMode('processus')">
                <i class="fas fa-project-diagram mr-1"></i> Par Processus
              </label>
              <label class="mode-pill" id="pillSvc" onclick="setLcaMode('service')">
                <i class="fas fa-building mr-1"></i> Par Service
              </label>
            </div>
            <!-- Bloc Processus -->
            <div id="blocProc">
              <select id="selProcessus" class="form-control">
                <option value="">Selectionner un processus...</option>
                <?php foreach ($processus as $pr): ?>
                <option value="<?php echo $pr['idprocessus'];?>"
                        data-code="<?php echo htmlspecialchars($pr['codeprocessus']);?>">
                  <?php echo htmlspecialchars($pr['codeprocessus'].'-'.$pr['nomprocessus']);?>
                  <?php if (!empty($pr['abrevserv'])): ?>(<?php echo htmlspecialchars($pr['abrevserv']);?>)<?php endif; ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <!-- Bloc Service -->
            <div id="blocSvc" style="display:none;">
              <?php if ($isAdmin): ?>
              <select id="selService" class="form-control">
                <option value="">Selectionner un service...</option>
                <?php foreach ($services_form as $sv): ?>
                <option value="<?php echo $sv['codeserv'];?>">
                  <?php echo htmlspecialchars($sv['abrevserv'].' - '.$sv['libserv']);?>
                </option>
                <?php endforeach; ?>
              </select>
              <?php else: ?>
              <div class="form-control rdonly">
                <i class="fas fa-building mr-2 text-warning"></i>
                <?php echo htmlspecialchars($nomSvcUser ?: 'Service #'.$codeserv); ?>
              </div>
              <small class="text-muted"><i class="fas fa-lock mr-1"></i>Limite a votre service</small>
              <?php endif; ?>
            </div>
          </div>

          <!-- Lignes d'evaluation -->
          <div id="evalRowsContainer"></div>
          <div id="btnAddRowWrap" style="display:none;">
            <button type="button" class="btn-add-row" onclick="addEvalRow()">
              <i class="fas fa-plus mr-2"></i>Ajouter une autre exigence a evaluer
            </button>
          </div>

          <div class="text-right mt-4">
            <button type="button" class="btn btn-secondary mr-2" data-dismiss="modal">Annuler</button>
            <button type="submit" class="btn font-weight-bold" style="background:#03224c;color:#fff;border-radius:8px;padding:9px 28px;">
              <i class="fas fa-save mr-1"></i>Enregistrer tout
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- ════ MODALE VOIR DETAILS (lecture seule) ════ -->
<div class="modal fade" id="modalVoir" tabindex="-1">
  <div class="modal-dialog modal-xl">
    <div class="modal-content" style="border-radius:14px;overflow:hidden;">
      <div class="modal-header" style="background:linear-gradient(135deg,#17a2b8,#0d6e7e);color:#fff;padding:14px 22px;">
        <h5 class="modal-title"><i class="fas fa-eye mr-2"></i>Details de l'evaluation <span id="voirId" style="background:rgba(255,255,255,.2);border-radius:20px;padding:2px 10px;font-size:14px;"></span></h5>
        <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
      </div>
      <div class="modal-body" style="max-height:80vh;overflow-y:auto;background:#f8f9fa;">
        <!-- Bandeau texte reglementaire -->
        <div class="p-3 mb-3" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;border-radius:10px;">
          <div class="row align-items-center">
            <div class="col-md-6">
              <small style="opacity:.8;font-size:11px;">TITRE DU TEXTE</small>
              <div id="vTexte" style="font-weight:700;font-size:14px;"></div>
            </div>
            <div class="col-md-2">
              <small style="opacity:.8;font-size:11px;">REFERENCE</small>
              <div id="vRef" style="font-weight:600;font-size:13px;"></div>
            </div>
            <div class="col-md-2">
              <small style="opacity:.8;font-size:11px;">TYPE</small>
              <div id="vType" style="font-weight:600;font-size:13px;"></div>
            </div>
            <div class="col-md-1">
              <small style="opacity:.8;font-size:11px;">SOURCE</small>
              <div id="vSource" style="font-weight:600;font-size:13px;"></div>
            </div>
            <div class="col-md-1">
              <small style="opacity:.8;font-size:11px;">DATE</small>
              <div id="vDateTexte" style="font-weight:600;font-size:13px;"></div>
            </div>
          </div>
        </div>

        <!-- Rattachement + Domaine -->
        <div class="row mb-2">
          <div class="col-md-4">
            <label class="small font-weight-bold text-muted text-uppercase">Processus / Service</label>
            <div class="form-control rdonly" id="vRattach" style="min-height:36px;"></div>
          </div>
          <div class="col-md-4">
            <label class="small font-weight-bold text-muted text-uppercase">Domaine</label>
            <div class="form-control rdonly" id="vDomaine" style="min-height:36px;"></div>
          </div>
          <div class="col-md-2">
            <label class="small font-weight-bold text-muted text-uppercase">N° Article / §</label>
            <div class="form-control rdonly" id="vNumArt" style="min-height:36px;"></div>
          </div>
          <div class="col-md-2">
            <label class="small font-weight-bold text-muted text-uppercase">Date saisie</label>
            <div class="form-control rdonly" id="vDateSaisie" style="min-height:36px;"></div>
          </div>
        </div>

        <!-- Exigence -->
        <div class="mb-2">
          <label class="small font-weight-bold text-muted text-uppercase">Exigence</label>
          <textarea class="form-control rdonly" id="vExigence" readonly rows="3" style="resize:none;font-size:13px;"></textarea>
        </div>

        <!-- Applicabilite + Evaluation -->
        <div class="row mb-2">
          <div class="col-md-3">
            <label class="small font-weight-bold text-muted text-uppercase">Applicabilite</label>
            <div class="form-control rdonly" id="vAppl" style="min-height:36px;font-weight:600;"></div>
          </div>
          <div class="col-md-3">
            <label class="small font-weight-bold text-muted text-uppercase">Evaluation</label>
            <div class="form-control rdonly" id="vEval" style="min-height:36px;font-weight:600;"></div>
          </div>
          <div class="col-md-3">
            <label class="small font-weight-bold text-muted text-uppercase">Date de l'evaluation</label>
            <div class="form-control rdonly" id="vDateEval" style="min-height:36px;"></div>
          </div>
          <div class="col-md-3">
            <label class="small font-weight-bold text-muted text-uppercase">Methode d'evaluation</label>
            <div class="form-control rdonly" id="vMethode" style="min-height:36px;"></div>
          </div>
        </div>

        <!-- Charge de conformite -->
        <div class="row mb-2">
          <div class="col-md-4">
            <label class="small font-weight-bold text-muted text-uppercase">Charge de conformite</label>
            <div class="form-control rdonly" id="vResp" style="min-height:36px;"></div>
          </div>
          <div class="col-md-4">
            <label class="small font-weight-bold text-muted text-uppercase">Statut</label>
            <div class="form-control rdonly" id="vStatut" style="min-height:36px;font-weight:600;"></div>
          </div>
          <div class="col-md-4">
            <label class="small font-weight-bold text-muted text-uppercase">PAC genere</label>
            <div class="form-control rdonly" id="vPac" style="min-height:36px;"></div>
          </div>
        </div>

        <!-- Conforme : preuves -->
        <div id="voirConf" style="display:none;">
          <div class="p-2" style="background:#f0fff4;border:1.5px solid #28a745;border-radius:10px;">
            <label class="small font-weight-bold text-success text-uppercase">Preuves de la conformite</label>
            <textarea class="form-control" id="vPreuvesConf" readonly rows="2" style="resize:none;background:#f0fff4;border:none;"></textarea>
          </div>
        </div>

        <!-- Non conforme -->
        <div id="voirNonc" style="display:none;">
          <div class="p-2" style="background:#fff5f5;border:1.5px solid #dc3545;border-radius:10px;">
            <div class="row">
              <div class="col-md-6">
                <label class="small font-weight-bold text-danger text-uppercase">Preuves de non-conformite</label>
                <textarea class="form-control" id="vPreuvesNC" readonly rows="2" style="resize:none;background:#fff5f5;border:none;"></textarea>
              </div>
              <div class="col-md-6">
                <label class="small font-weight-bold text-danger text-uppercase">Actions de mise en oeuvre</label>
                <textarea class="form-control" id="vActions" readonly rows="2" style="resize:none;background:#fff5f5;border:none;"></textarea>
              </div>
            </div>
            <div class="row mt-2">
              <div class="col-md-4">
                <label class="small font-weight-bold text-danger text-uppercase">Date Fin Prevue (Echeance)</label>
                <div class="form-control rdonly" id="vEcheance" style="min-height:36px;"></div>
              </div>
              <div class="col-md-4">
                <label class="small font-weight-bold text-danger text-uppercase">Date de mise en oeuvre</label>
                <div class="form-control rdonly" id="vDateMEO" style="min-height:36px;"></div>
              </div>
            </div>
          </div>
        </div>

        <!-- Observations (Non applicable / Info) -->
        <div id="voirObs" class="mt-2" style="display:none;">
          <div class="p-2" style="background:#f8f9fa;border:1.5px solid #6c757d;border-radius:10px;">
            <label class="small font-weight-bold text-muted text-uppercase">Observations</label>
            <textarea class="form-control" id="vObs" readonly rows="2" style="resize:none;background:#f8f9fa;border:none;"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times mr-1"></i>Fermer</button>
      </div>
    </div>
  </div>
</div>

<!-- Sous-modale Domaine -->
<div class="modal fade" id="modalDomaine" tabindex="-1" style="z-index:1060;">
  <div class="modal-dialog modal-sm"><div class="modal-content" style="border-radius:12px;overflow:hidden;">
    <div class="modal-header" style="background:#28a745;color:#fff;">
      <h6 class="modal-title"><i class="fas fa-layer-group mr-1"></i>Nouveau domaine</h6>
      <button type="button" class="close" onclick="closeSub('modalDomaine')" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <input type="text" id="newDomNom" class="form-control" placeholder="Ex: Securite aerienne" maxlength="200">
      <small class="text-danger mt-1" id="errDom" style="display:none;"></small>
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary btn-sm" onclick="closeSub('modalDomaine')">Annuler</button>
      <button class="btn btn-success btn-sm" onclick="saveNewDomaine()"><i class="fas fa-save mr-1"></i>Ajouter</button>
    </div>
  </div></div>
</div>

<!-- Sous-modale Responsable -->
<div class="modal fade" id="modalResp" tabindex="-1" style="z-index:1060;">
  <div class="modal-dialog modal-sm"><div class="modal-content" style="border-radius:12px;overflow:hidden;">
    <div class="modal-header" style="background:#17a2b8;color:#fff;">
      <h6 class="modal-title"><i class="fas fa-user mr-1"></i>Nouveau charge de conformite</h6>
      <button type="button" class="close" onclick="closeSub('modalResp')" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <input type="text" id="newRespNom" class="form-control" placeholder="Prenom et Nom" maxlength="200">
      <small class="text-danger mt-1" id="errResp" style="display:none;"></small>
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary btn-sm" onclick="closeSub('modalResp')">Annuler</button>
      <button class="btn btn-info btn-sm text-white" onclick="saveNewResp()"><i class="fas fa-save mr-1"></i>Ajouter</button>
    </div>
  </div></div>
</div>

<?php include("pied.php"); ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
// ── Donnees globales ───────────────────────────────────────────────────────
let DOMAINES     = <?php echo json_encode(array_values(array_map(fn($d)=>['id'=>(int)$d['iddomaine'],'lib'=>$d['nomdomaine']],$domaines))); ?>;
let RESPONSABLES = <?php echo json_encode(array_values(array_map(fn($r)=>['id'=>(int)$r['idresponsable'],'lib'=>$r['responsable']],$responsables))); ?>;
const METHODES   = ['Audit','Reunion','Revue documentaire','Autres'];
const CSRF       = '<?php echo $csrf; ?>';
const IS_ADMIN   = <?php echo $isAdmin ? 'true' : 'false'; ?>;
const USER_CODESERV = '<?php echo htmlspecialchars($codeserv); ?>';
const TODAY      = '<?php echo date('Y-m-d'); ?>';

let rowCounter   = 0;
let currentDomTarget  = null;
let currentRespTarget = null;

// ── Init ───────────────────────────────────────────────────────────────────
$(document).ready(function(){
  // Select2 sur les filtres de la page (hors modal)
  $('select.form-control:not(.no-select2)').each(function(){
    if (!$(this).closest('.modal').length) {
      $(this).select2({ width:'100%' });
    }
  });

  $('#modalEval').on('show.bs.modal', function(){
    if ($('#evalId').val()==='') { rowCounter=0; addEvalRow(); }
  });

  // Select2 sur les selects de l'entete du modal (texte, processus, service)
  $('#modalEval').on('shown.bs.modal', function(){
    const opts = { dropdownParent: $('#modalEval'), width:'100%' };
    if (!$('#evalTexteId').data('select2'))  $('#evalTexteId').select2(opts);
    if (!$('#selProcessus').data('select2')) {
      $('#selProcessus').select2(opts)
        .off('change.proc').on('change.proc', function(){ syncProc(this); });
    }
    if (!$('#selService') .data('select2')) {
      $('#selService').select2(opts)
        .off('change.svc').on('change.svc', function(){ syncSvc(this); });
    }
  });

  $('#modalEval').on('hidden.bs.modal', function(){
    // Detruire Select2 du header pour reinit propre
    ['#evalTexteId','#selProcessus','#selService'].forEach(function(sel){
      try { if ($(sel).data('select2')) $(sel).select2('destroy'); } catch(e){}
    });
    resetForm();
  });
});

// ── Texte change ───────────────────────────────────────────────────────────
function onTexteChange(sel) {
  const opt = sel.options[sel.selectedIndex];
  $('#evalRef').val(opt.dataset.ref || '');
  $('#evalSource').val(opt.dataset.source || '');
  $('#evalDateSaisie').val(opt.dataset.date || '');
  $('#btnAddRowWrap').show();
}

// ── Sync Processus / Service → hidden inputs ────────────────────────────
function syncProc(sel) {
  $('#hid_idproc').val(sel.value);
  $('#hid_csrv').val('');
}
function syncSvc(sel) {
  $('#hid_csrv').val(sel.value);
  $('#hid_idproc').val('');
}

// ── Mode Processus / Service ───────────────────────────────────────────────
function setLcaMode(mode) {
  $('#pillProc').toggleClass('active', mode==='processus');
  $('#pillSvc').toggleClass('active',  mode==='service');
  if (mode==='processus') {
    $('#blocProc').show(); $('#blocSvc').hide();
    // Sync depuis le select processus actuel
    const pval = document.getElementById('selProcessus');
    $('#hid_idproc').val(pval ? pval.value : '');
    $('#hid_csrv').val('');
  } else {
    $('#blocProc').hide(); $('#blocSvc').show();
    $('#hid_idproc').val('');
    if (IS_ADMIN) {
      const sval = document.getElementById('selService');
      $('#hid_csrv').val(sval ? sval.value : '');
    } else {
      // Non-admin : service fixe
      $('#hid_csrv').val(USER_CODESERV);
    }
  }
}

// ── Generateur options ─────────────────────────────────────────────────────
function buildDomOpts(sel) {
  return '<option value="">Selectionner...</option>' +
    DOMAINES.map(d=>`<option value="${d.id}" ${sel==d.id?'selected':''}>${esc(d.lib)}</option>`).join('');
}
function buildRespOpts(sel) {
  return '<option value="">Selectionner...</option>' +
    RESPONSABLES.map(r=>`<option value="${r.id}" ${sel==r.id?'selected':''}>${esc(r.lib)}</option>`).join('');
}
function buildMethOpts(sel) {
  return '<option value="">Selectionner...</option>' +
    METHODES.map(m=>`<option ${sel===m?'selected':''}>${m}</option>`).join('');
}

// ── Generateur d'une ligne ─────────────────────────────────────────────────
// Naming strategy: conf_ prefix for conforme fields, nc_ prefix for non-conforme
// This prevents PHP from mixing up values from both sections
function addEvalRow(pf) {
  rowCounter++;
  const i = rowCounter;
  pf = pf || {};

  const html = `
<div class="eval-row" id="row-${i}">
  <span class="row-num">Exigence ${i}</span>
  ${i>1?`<button type="button" class="btn-remove-row" onclick="removeRow(${i})"><i class="fas fa-times"></i></button>`:''}
  <div class="row mt-3">
    <div class="col-md-2">
      <label class="small font-weight-bold">Numero de l'Article ou du Paragraphe</label>
      <input type="text" name="rows[${i}][numero_article]" class="form-control form-control-sm"
             placeholder="Art.12 para.3" value="${esc(pf.numero_article||'')}">
    </div>
    <div class="col-md-6">
      <label class="small font-weight-bold">Exigence <span class="text-danger">*</span></label>
      <textarea name="rows[${i}][exigence]" class="form-control form-control-sm" rows="2" required
                placeholder="Decrire l'exigence...">${esc(pf.exigence||'')}</textarea>
    </div>
    <div class="col-md-4">
      <label class="small font-weight-bold">Domaine</label>
      <div class="input-group" style="flex-wrap:nowrap;">
        <select name="rows[${i}][iddomaine]" id="selDom${i}" class="form-control form-control-sm" style="border-radius:6px 0 0 6px;">
          ${buildDomOpts(pf.iddomaine||'')}
        </select>
        <div class="input-group-append">
          <button type="button" class="btn btn-success btn-sm" style="border-radius:0 6px 6px 0;" onclick="openAddDomaine(${i})">+</button>
        </div>
      </div>
    </div>
  </div>
  <div class="row mt-2">
    <div class="col-md-3">
      <label class="small font-weight-bold">Applicabilite <span class="text-danger">*</span></label>
      <select name="rows[${i}][applicabilite]" id="selAppl${i}" class="form-control form-control-sm" required onchange="onAppl(${i})">
        <option value="">Selectionner...</option>
        <option ${pf.applicabilite==='Applicable'?'selected':''}>Applicable</option>
        <option ${pf.applicabilite==='Non applicable'?'selected':''}>Non applicable</option>
        <option ${pf.applicabilite==='Information generale'?'selected':''}>Information generale</option>
      </select>
    </div>
  </div>

  <!-- SECTION : Applicable -->
  <div id="secAppl${i}" class="cond-sec">
    <div class="row mt-2">
      <div class="col-md-12">
        <label class="small font-weight-bold">Evaluation <span class="text-danger">*</span></label>
        <div class="d-flex" style="gap:20px;">
          <label class="mb-0 font-weight-bold text-success" style="cursor:pointer;">
            <input type="radio" name="rows[${i}][evaluation]" value="Conforme"
                   ${pf.evaluation==='Conforme'?'checked':''} onchange="onEval(${i})"> Conforme
          </label>
          <label class="mb-0 font-weight-bold text-danger" style="cursor:pointer;">
            <input type="radio" name="rows[${i}][evaluation]" value="Non conforme"
                   ${pf.evaluation==='Non conforme'?'checked':''} onchange="onEval(${i})"> Non conforme
          </label>
        </div>
      </div>
    </div>

    <!-- Conforme : champs avec prefixe conf_ -->
    <div id="secConf${i}" class="sec-conf cond-sec">
      <div class="row mt-2">
        <div class="col-md-3">
          <label class="small font-weight-bold">Date de l'evaluation</label>
          <input type="date" name="rows[${i}][conf_date_eval]" class="form-control form-control-sm rdonly" readonly tabindex="-1" value="${esc(pf.conf_date_eval||TODAY)}">
        </div>
        <div class="col-md-3">
          <label class="small font-weight-bold">Methode</label>
          <select name="rows[${i}][conf_methode]" class="form-control form-control-sm">
            ${buildMethOpts(pf.conf_methode||'')}
          </select>
        </div>
        <div class="col-md-6">
          <label class="small font-weight-bold">Charge de conformite</label>
          <div class="input-group" style="flex-wrap:nowrap;">
            <select name="rows[${i}][conf_idresp]" id="selResp${i}_conf" class="form-control form-control-sm" style="border-radius:6px 0 0 6px;">
              ${buildRespOpts(pf.conf_idresp||'')}
            </select>
            <div class="input-group-append">
              <button type="button" class="btn btn-info btn-sm text-white" style="border-radius:0 6px 6px 0;" onclick="openAddResp('${i}_conf')">+</button>
            </div>
          </div>
        </div>
      </div>
      <div class="form-group mt-2 mb-0">
        <label class="small font-weight-bold">Preuves de la conformite</label>
        <textarea name="rows[${i}][conf_preuves]" class="form-control form-control-sm" rows="2"
                  placeholder="References documentaires...">${esc(pf.conf_preuves||'')}</textarea>
      </div>
    </div>

    <!-- Non conforme : champs avec prefixe nc_ -->
    <div id="secNonc${i}" class="sec-nonc cond-sec">
      <div class="pac-alert mb-2">
        <i class="fas fa-robot mr-1 text-warning"></i>
        <strong>Action automatique :</strong> Un PAC sera cree dans le module PAC.
      </div>
      <div class="row">
        <div class="col-md-3">
          <label class="small font-weight-bold">Date de l'evaluation</label>
          <input type="date" name="rows[${i}][nc_date_eval]" class="form-control form-control-sm rdonly" readonly tabindex="-1" value="${esc(pf.nc_date_eval||TODAY)}">
        </div>
        <div class="col-md-3">
          <label class="small font-weight-bold">Methode</label>
          <select name="rows[${i}][nc_methode]" class="form-control form-control-sm">
            ${buildMethOpts(pf.nc_methode||'')}
          </select>
        </div>
        <div class="col-md-3">
          <label class="small font-weight-bold">Charge de conformite</label>
          <div class="input-group" style="flex-wrap:nowrap;">
            <select name="rows[${i}][nc_idresp]" id="selResp${i}_nc" class="form-control form-control-sm" style="border-radius:6px 0 0 6px;">
              ${buildRespOpts(pf.nc_idresp||'')}
            </select>
            <div class="input-group-append">
              <button type="button" class="btn btn-info btn-sm text-white" style="border-radius:0 6px 6px 0;" onclick="openAddResp('${i}_nc')">+</button>
            </div>
          </div>
        </div>
        <div class="col-md-3">
          <label class="small font-weight-bold">Date Fin Prevue <span class="text-danger">*</span></label>
          <input type="date" name="rows[${i}][nc_echeances]" class="form-control form-control-sm" value="${esc(pf.nc_echeances||'')}">
        </div>
      </div>
      <div class="row mt-2">
        <div class="col-md-6">
          <label class="small font-weight-bold">Preuves de non-conformite</label>
          <textarea name="rows[${i}][nc_preuves_nc]" class="form-control form-control-sm" rows="2">${esc(pf.nc_preuves_nc||'')}</textarea>
        </div>
        <div class="col-md-6">
          <label class="small font-weight-bold">Actions de mise en oeuvre <span class="text-danger">*</span></label>
          <textarea name="rows[${i}][nc_actions]" class="form-control form-control-sm" rows="2"
                    placeholder="Actions correctives...">${esc(pf.nc_actions||'')}</textarea>
        </div>
      </div>
    </div>
  </div>

  <!-- Non applicable / Info generale -->
  <div id="secObs${i}" class="cond-sec">
    <div class="sec-na mt-2">
      <label class="small font-weight-bold">Observations</label>
      <textarea name="rows[${i}][observations]" class="form-control form-control-sm" rows="2"
                placeholder="Precisions...">${esc(pf.observations||'')}</textarea>
    </div>
  </div>
</div>`;

  $('#evalRowsContainer').append(html);
  if (pf.applicabilite) { onAppl(i); if (pf.evaluation) onEval(i); }
  reNumberRows();
  // Initialiser Select2 sur les selects de cette ligne apres ajout DOM
  setTimeout(function(){ initRowSelect2(i); }, 0);
}

function removeRow(i) { $(`#row-${i}`).remove(); reNumberRows(); }
function reNumberRows() {
  $('#evalRowsContainer .eval-row').each(function(n){ $(this).find('.row-num').text('Exigence '+(n+1)); });
}

// ── Conditions ────────────────────────────────────────────────────────────
function onAppl(i) {
  const v = $(`#selAppl${i}`).val();
  $(`#secAppl${i},#secObs${i},#secConf${i},#secNonc${i}`).hide();
  $(`[name="rows[${i}][evaluation]"]`).prop('checked',false);
  if (v==='Applicable')          $(`#secAppl${i}`).fadeIn(200);
  else if (v)                    $(`#secObs${i}`).fadeIn(200);
}
function onEval(i) {
  const v = $(`[name="rows[${i}][evaluation]"]:checked`).val();
  $(`#secConf${i},#secNonc${i}`).hide();
  if (v==='Conforme')            $(`#secConf${i}`).fadeIn(200);
  else if (v==='Non conforme')   $(`#secNonc${i}`).fadeIn(200);
}

// ── Domaine ────────────────────────────────────────────────────────────────
function openAddDomaine(i) { currentDomTarget=i; $('#newDomNom').val(''); $('#errDom').hide(); $('#modalDomaine').modal('show'); }
function closeSub(id) { $('#'+id).modal('hide'); }
function saveNewDomaine() {
  const nom = $('#newDomNom').val().trim();
  if (!nom) { $('#errDom').text('Nom obligatoire').show(); return; }
  $.post('ajax_lca_add_domaine.php',{nomdomaine:nom,csrf_token:CSRF},function(d){
    if (d.success) {
      DOMAINES.push({id:d.id,lib:d.libelle});
      const opt = `<option value="${d.id}">${esc(d.libelle)}</option>`;
      $('[id^="selDom"]').each(function(){ $(this).append(opt); });
      $(`#selDom${currentDomTarget}`).val(d.id);
      closeSub('modalDomaine');
      Swal.fire({icon:'success',title:'Domaine ajoute',timer:1300,showConfirmButton:false});
    } else { $('#errDom').text(d.message).show(); }
  },'json');
}

// ── Responsable ────────────────────────────────────────────────────────────
function openAddResp(t) { currentRespTarget=t; $('#newRespNom').val(''); $('#errResp').hide(); $('#modalResp').modal('show'); }
function saveNewResp() {
  const nom = $('#newRespNom').val().trim();
  if (!nom) { $('#errResp').text('Nom obligatoire').show(); return; }
  $.post('ajax_lca_add_responsable.php',{responsable:nom,csrf_token:CSRF},function(d){
    if (d.success) {
      RESPONSABLES.push({id:d.id,lib:d.libelle});
      const opt = `<option value="${d.id}">${esc(d.libelle)}</option>`;
      $('[id^="selResp"]').each(function(){ $(this).append(opt); });
      $(`#selResp${currentRespTarget}`).val(d.id);
      closeSub('modalResp');
      Swal.fire({icon:'success',title:'Responsable ajoute',timer:1300,showConfirmButton:false});
    } else { $('#errResp').text(d.message).show(); }
  },'json');
}

// ── Voir details ───────────────────────────────────────────────────────────
function viewEval(id) {
  $('#voirId').text('#'+id);
  $('#voirConf,#voirNonc,#voirObs').hide();
  $('#vTexte,#vRef,#vType,#vSource,#vDateTexte,#vRattach,#vDomaine,#vNumArt').html('');
  $('#vDateSaisie,#vExigence,#vAppl,#vEval,#vDateEval,#vMethode,#vResp,#vStatut,#vPac').html('');

  $.get('ajax_lca_get_eval.php',{id:id},function(d){
    if (!d.id) return;
    // Bandeau texte
    $('#vTexte').html(esc(d.texte_titre||''));
    $('#vRef').html(esc(d.texte_ref||''));
    $('#vType').html(esc(d.texte_type||''));
    $('#vSource').html(esc(d.texte_source||''));
    // Date texte
    if (d.date_texte && d.date_texte!='0000-00-00') {
      const dt = new Date(d.date_texte);
      $('#vDateTexte').html(dt.toLocaleDateString('fr-FR'));
    }
    // Info evaluation
    $('#vNumArt').html(esc(d.numero_article||''));
    $('#vDateSaisie').html(esc(d.date_saisie||''));
    $('#vDomaine').html(esc(d.nomdomaine||''));
    $('#vExigence').val(d.exigence||'');
    // Rattachement
    if (d.idprocessus) {
      $('#vRattach').html('<i class="fas fa-project-diagram text-primary mr-1"></i>'+esc((d.codeprocessus||'')+'-'+(d.nomprocessus||'')));
    } else if (d.codeserv_direct) {
      $('#vRattach').html('<i class="fas fa-building text-warning mr-1"></i>'+esc((d.svc_dir_abrev||'')+' - '+(d.svc_dir_lib||'')));
    } else {
      $('#vRattach').html('<span class="text-muted">Non defini</span>');
    }
    // Applicabilite avec badge couleur
    const aplColors={'Applicable':'#155724|#d4edda','Non applicable':'#383d41|#e2e3e5','Information generale':'#004085|#cce5ff'};
    const ac = (aplColors[d.applicabilite]||'#333|#fff').split('|');
    $('#vAppl').html(`<span style="color:${ac[0]};background:${ac[1]};border-radius:12px;padding:2px 10px;font-size:12px;">${esc(d.applicabilite||'')}</span>`);
    // Evaluation
    if (d.evaluation) {
      const eC = d.evaluation==='Conforme'?'#155724|#d4edda':'#721c24|#f8d7da';
      const ec = eC.split('|');
      $('#vEval').html(`<span style="color:${ec[0]};background:${ec[1]};border-radius:12px;padding:2px 10px;font-size:12px;">${esc(d.evaluation)}</span>`);
    }
    $('#vDateEval').html(esc(d.date_evaluation||''));
    $('#vMethode').html(esc(d.methode_evaluation||''));
    $('#vResp').html(esc(d.resp_nom||''));
    $('#vStatut').html(esc(d.statut||''));
    if (d.idpac_genere) {
      $('#vPac').html(`<span style="background:#03224c;color:#fff;border-radius:8px;padding:2px 8px;">PAC #${d.idpac_genere}</span>`);
    }
    // Sections conditionnelles
    if (d.applicabilite==='Applicable') {
      if (d.evaluation==='Conforme') {
        $('#vPreuvesConf').val(d.preuves_conformite||'');
        $('#voirConf').show();
      } else if (d.evaluation==='Non conforme') {
        $('#vPreuvesNC').val(d.preuves_non_conformite||'');
        $('#vActions').val(d.actions_mise_en_oeuvre||'');
        $('#vEcheance').html(esc(d.echeances||''));
        $('#vDateMEO').html(esc(d.date_mise_en_oeuvre||''));
        $('#voirNonc').show();
      }
    } else {
      $('#vObs').val(d.observations||'');
      $('#voirObs').show();
    }
    $('#modalVoir').modal('show');
  },'json');
}

// ── Edit ───────────────────────────────────────────────────────────────────
function editEval(id) {
  $.get('ajax_lca_get_eval.php',{id:id},function(d){
    if (!d.id) return;
    $('#evalId').val(d.id); $('#evalMode').val('single');
    $('#evalRowsContainer').empty(); rowCounter=0;

    // ── Entete ──────────────────────────────────────────────
    $('#evalTexteId').val(d.texte_id||'');
    // Forcer mise a jour Select2 si initialise
    if (typeof $.fn.select2 !== 'undefined') {
      try { $('#evalTexteId').trigger('change.select2'); } catch(e){}
    }
    $('#evalRef').val((d.texte_ref||'')+(d.texte_titre?'\n'+d.texte_titre:''));
    $('#evalSource').val(d.texte_source||'');
    $('#evalDateSaisie').val(d.date_saisie||'<?php echo date('Y-m-d');?>');

    // ── Rattachement Processus / Service ─────────────────────
    if (d.idprocessus && String(d.idprocessus)!=='0') {
      setLcaMode('processus');
      // Valeur brute puis Select2
      const selP = document.getElementById('selProcessus');
      if (selP) {
        selP.value = d.idprocessus;
        if (typeof $.fn.select2 !== 'undefined') {
          try { $('#selProcessus').trigger('change.select2'); } catch(e){}
        }
      }
      $('#hid_idproc').val(d.idprocessus);
      $('#hid_csrv').val('');
    } else if (d.codeserv_direct && String(d.codeserv_direct)!=='0') {
      setLcaMode('service');
      const selS = document.getElementById('selService');
      if (selS) {
        selS.value = d.codeserv_direct;
        if (typeof $.fn.select2 !== 'undefined') {
          try { $('#selService').trigger('change.select2'); } catch(e){}
        }
      }
      $('#hid_csrv').val(d.codeserv_direct);
      $('#hid_idproc').val('');
    } else {
      setLcaMode('processus'); // defaut
    }

    // ── Ligne evaluation avec prefill complet ────────────────
    addEvalRow({
      numero_article: d.numero_article||'',
      exigence:       d.exigence||'',
      iddomaine:      d.iddomaine||'',
      applicabilite:  d.applicabilite||'',
      evaluation:     d.evaluation||'',
      // Champs conforme
      conf_date_eval: d.evaluation==='Conforme'?(d.date_evaluation||''):'',
      conf_methode:   d.evaluation==='Conforme'?(d.methode_evaluation||''):'',
      conf_idresp:    d.evaluation==='Conforme'?(d.idresponsable||''):'',
      conf_preuves:   d.preuves_conformite||'',
      // Champs non conforme
      nc_date_eval:   d.evaluation==='Non conforme'?(d.date_evaluation||''):'',
      nc_methode:     d.evaluation==='Non conforme'?(d.methode_evaluation||''):'',
      nc_idresp:      d.evaluation==='Non conforme'?(d.idresponsable||''):'',
      nc_preuves_nc:  d.preuves_non_conformite||'',
      nc_actions:     d.actions_mise_en_oeuvre||'',
      nc_echeances:   d.echeances||'',
      observations:   d.observations||'',
    });

    // ── Forcer sections conditionnelles APRES que le DOM est cree ──
    setTimeout(function(){
      const rowIdx = 1;
      if (d.applicabilite) {
        $(`#selAppl${rowIdx}`).val(d.applicabilite);
        onAppl(rowIdx);
        if (d.evaluation) {
          $(`[name="rows[${rowIdx}][evaluation]"][value="${d.evaluation}"]`).prop('checked', true);
          onEval(rowIdx);
        }
      }
    }, 50);

    $('#btnAddRowWrap').hide();
    $('#evalModalTitle').text('Modifier evaluation #'+d.id);

    // Forcer rattachement apres affichage du modal
    const _idproc = d.idprocessus  ? String(d.idprocessus)  : '';
    const _csrv   = d.codeserv_direct ? String(d.codeserv_direct) : '';

    $('#modalEval').one('shown.bs.modal', function(){
      if (_idproc && _idproc !== '0') {
        setLcaMode('processus');
        // Utiliser Select2 val() si initialise, sinon native
        const selP = $('#selProcessus');
        if (selP.data('select2')) {
          selP.val(_idproc).trigger('change');
        } else {
          selP[0].value = _idproc;
        }
        $('#hid_idproc').val(_idproc);
        $('#hid_csrv').val('');
      } else if (_csrv && _csrv !== '0') {
        setLcaMode('service');
        $('#hid_csrv').val(_csrv);
        $('#hid_idproc').val('');
        const selS = $('#selService');
        if (selS.length) {
          if (selS.data('select2')) selS.val(_csrv).trigger('change');
          else selS[0].value = _csrv;
        }
      }
    });
    $('#modalEval').modal('show');
  },'json');
}

// ── Delete ─────────────────────────────────────────────────────────────────
function deleteEval(id) {
  Swal.fire({title:'Supprimer cette evaluation ?',icon:'warning',showCancelButton:true,
    confirmButtonColor:'#dc3545',cancelButtonColor:'#6c757d',
    confirmButtonText:'Oui, supprimer',cancelButtonText:'Annuler'
  }).then(r=>{
    if (!r.isConfirmed) return;
    $.post('delete_lca_evaluation.php',{id:id,csrf_token:CSRF},function(d){
      if (d.success)
        Swal.fire({icon:'success',title:'Supprime',timer:1500,timerProgressBar:true,confirmButtonColor:'#03224c'})
          .then(()=>location.reload());
      else Swal.fire({icon:'error',title:'Erreur',text:d.message});
    },'json');
  });
}

// ── Reset ──────────────────────────────────────────────────────────────────
function resetForm() {
  $('#evalId').val(''); $('#evalMode').val('multiple');
  $('#formEval')[0].reset();
  $('#evalRef,#evalSource').val('');
  $('#evalDateSaisie').val('<?php echo date('Y-m-d');?>');
  $('#evalRowsContainer').empty(); rowCounter=0;
  $('#btnAddRowWrap').hide();
  $('#evalModalTitle').text('Nouvelle evaluation');
  $('#hid_idproc,#hid_csrv').val('');
  setLcaMode('processus');
}

// ── Initialiser Select2 sur tous les selects d'une ligne ────────────────
function initRowSelect2(i) {
  const opts = { dropdownParent: $('#modalEval'), width: '100%' };
  // Applicabilite
  $('#selAppl'+i).select2(opts).off('change.appl').on('change.appl', function(){ onAppl(i); });
  // Domaine
  $('#selDom'+i).select2(opts);
  // Methode conforme
  $('[name="rows['+i+'][conf_methode]"]').select2(opts);
  // Responsable conforme
  $('#selResp'+i+'_conf').select2(opts);
  // Methode non conforme
  $('[name="rows['+i+'][nc_methode]"]').select2(opts);
  // Responsable non conforme
  $('#selResp'+i+'_nc').select2(opts);
}

// ── Helper ─────────────────────────────────────────────────────────────────
function esc(s) {
  const d=document.createElement('div');
  d.appendChild(document.createTextNode(String(s)));
  return d.innerHTML;
}
</script>
</body></html>