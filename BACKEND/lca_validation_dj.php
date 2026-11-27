<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

$userProfile = $_SESSION['profil']   ?? '';
$codeserv    = $_SESSION['codeserv'] ?? '';
$codedirec   = $_SESSION['codedirec']?? '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8 || $codedirec == 10);
$isDJ        = ($codedirec == 10);
$canAccess   = $isAdmin || $isDJ;
if (!$canAccess) { header('Location: lca_evaluation.php'); exit; }
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf_token'];

// Filtres
$fTexte    = (int)($_GET['texte']     ?? 0);
$fProc     = (int)($_GET['fproc']     ?? 0);
$fService  = (int)($_GET['fservice']  ?? 0);
$search    = trim($_GET['q']          ?? '');
$limit     = 20;
$page      = max(1,(int)($_GET['page']??1));
$offset    = ($page-1)*$limit;

// WHERE : uniquement Conforme + Applicable
$wh = ["e.evaluation='Conforme'", "e.applicabilite='Applicable'"]; $params=[];
if ($fTexte)  { $wh[] = 'e.texte_id=:tid';   $params[':tid']   = $fTexte; }
if ($fProc)   { $wh[] = 'e.idprocessus=:pid'; $params[':pid']   = $fProc; }
if ($fService){ $wh[] = '(e.codeserv_direct=:csrv OR e.idprocessus IN (SELECT idprocessus FROM processus_smq WHERE codeserv=:csrv2))';
                $params[':csrv'] = $fService; $params[':csrv2'] = $fService; }
if ($search)  { $wh[] = '(e.exigence LIKE :s OR t.reference LIKE :s)'; $params[':s']="%$search%"; }
$whereSQL = implode(' AND ', $wh);

$joinEx = "LEFT JOIN processus_smq pr ON pr.idprocessus=e.idprocessus
           LEFT JOIN service_anac svc_d ON svc_d.codeserv=e.codeserv_direct
           LEFT JOIN service_anac svc_p ON svc_p.codeserv=pr.codeserv";

$cnt = $pdo->prepare("SELECT COUNT(*) FROM lca_evaluation e LEFT JOIN lca_textes t ON t.id=e.texte_id $joinEx WHERE $whereSQL");
$cnt->execute($params); $total=(int)$cnt->fetchColumn(); $totalPages=max(1,(int)ceil($total/$limit));

$lst = $pdo->prepare("SELECT e.*,
    t.reference AS texte_ref, t.titre AS texte_titre,
    d.nomdomaine, ra.responsable AS resp_nom,
    pr.idprocessus AS pr_id, pr.codeprocessus, pr.nomprocessus,
    pr.email_pilote, pr.email_copilote, pr.piloteprocessus, pr.copiloteprocessus,
    svc_d.libserv AS svc_dir_lib, svc_d.abrevserv AS svc_dir_abrev,
    svc_p.libserv AS svc_p_lib, svc_p.abrevserv AS svc_p_abrev
  FROM lca_evaluation e
  LEFT JOIN lca_textes t ON t.id=e.texte_id
  LEFT JOIN domaine d ON d.iddomaine=e.iddomaine
  LEFT JOIN responsable_action_smq ra ON ra.idresponsable=e.idresponsable
  $joinEx
  WHERE $whereSQL ORDER BY e.id DESC LIMIT :lim OFFSET :off");
foreach ($params as $k=>$v) $lst->bindValue($k,$v,PDO::PARAM_STR);
$lst->bindValue(':lim',$limit,PDO::PARAM_INT); $lst->bindValue(':off',$offset,PDO::PARAM_INT);
$lst->execute(); $evals=$lst->fetchAll(PDO::FETCH_ASSOC);

// Listes filtres
$textes_f  = $pdo->query("SELECT id,reference,titre FROM lca_textes ORDER BY reference")->fetchAll(PDO::FETCH_ASSOC);
$processus_f= $pdo->query("SELECT idprocessus,codeprocessus,nomprocessus FROM processus_smq ORDER BY codeprocessus")->fetchAll(PDO::FETCH_ASSOC);
$services_f = $pdo->query("SELECT codeserv,abrevserv,libserv FROM service_anac WHERE codeserv!=1 ORDER BY libserv")->fetchAll(PDO::FETCH_ASSOC);

// KPIs
$kpi = $pdo->query("SELECT
    SUM(evaluation='Conforme' AND applicabilite='Applicable') AS total,
    SUM(evaluation='Conforme' AND applicabilite='Applicable' AND statut='Clôturée') AS valides,
    SUM(evaluation='Conforme' AND applicabilite='Applicable' AND (statut IS NULL OR statut != 'Clôturée')) AS en_attente
    FROM lca_evaluation")->fetch(PDO::FETCH_ASSOC);
?>
<?php include("menu.php"); ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
<style>
:root{--dj:#03224c;--dj2:#1e4a8e;--anac:#03224c;--anac2:#1e4a8e;}
.card-dj{border:none;border-radius:14px;box-shadow:0 6px 24px rgba(0,0,0,.08);overflow:hidden;margin-bottom:18px;}
.hdr-dj{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;padding:14px 20px;}
.tbl-dj thead th{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;border:none;padding:11px 9px;font-size:12px;}
.tbl-dj tbody tr:hover{background:#faf5ff;}
.kpi-dj{border-radius:12px;padding:14px;text-align:center;color:#fff;transition:.2s;}
.kpi-dj:hover{transform:translateY(-3px);}
.kpi-dj .val{font-size:24px;font-weight:800;}
.kpi-dj .lbl{font-size:11px;font-weight:600;opacity:.9;}
.btn-valid{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;border:none;
           border-radius:6px;padding:5px 10px;font-size:12px;cursor:pointer;}
.btn-valid:hover{opacity:.88;}
.rdonly-dj{background:#e9ecef;color:#495057;border:1px solid #ced4da;border-radius:6px;
           padding:8px 12px;font-size:13px;min-height:36px;}
/* OUI/NON cards */
.oui-non-card{border:2px solid #dee2e6;border-radius:10px;padding:16px;cursor:pointer;
              text-align:center;transition:all .2s;background:#fff;}
.oui-non-card:hover{transform:translateY(-3px);box-shadow:0 6px 18px rgba(0,0,0,.1);}
.oui-non-card.oui-active{background:#d4edda;border-color:#28a745;color:#155724;}
.oui-non-card.non-active{background:#f8d7da;border-color:#dc3545;color:#721c24;}
.oui-non-card .ico{font-size:28px;margin-bottom:6px;}
.oui-non-card .lbl{font-size:16px;font-weight:800;}
/* Email toggle */
.email-toggle{border:1.5px solid #17a2b8;border-radius:8px;padding:12px;background:#e8f9fc;margin-top:10px;}
@keyframes fadeInDown{from{opacity:0;transform:translateY(-10px)}to{opacity:1;transform:translateY(0)}}
.fade-in{animation:fadeInDown .3s ease;}
.badge-conf{background:#d4edda;color:#155724;border-radius:12px;padding:3px 8px;font-size:11px;font-weight:700;}
.badge-valide{background:#03224c;color:#fff;border-radius:12px;padding:3px 8px;font-size:11px;font-weight:700;}
</style>
</div></aside>
<div class="content-wrapper">
<section class="content-header">
  <div class="container-fluid">
    <h1 style="color:var(--anac);font-weight:700">
      <i class="fas fa-gavel mr-2"></i>LCA - Validation DJ
      <small class="ml-2" style="font-size:14px;color:var(--anac2);">Direction des Affaires Juridiques</small>
    </h1>
  </div>
</section>
<section class="content"><div class="container-fluid">

<?php if (isset($_GET['msg'])): ?>
<script>document.addEventListener('DOMContentLoaded',()=>Swal.fire({
  icon:'<?php echo $_GET['type']??'info';?>',
  title:'<?php echo addslashes(htmlspecialchars($_GET['msg']??''));?>',
  timer:3500,timerProgressBar:true,confirmButtonColor:'#03224c'}));</script>
<?php endif; ?>

<!-- KPIs -->
<div class="row mb-3">
  <?php $kpis=[
    ['val'=>$kpi['total']??0,'lbl'=>'Total evaluations Conformes','g1'=>'#03224c','g2'=>'#1e4a8e','ico'=>'fa-clipboard-list'],
    ['val'=>$kpi['en_attente']??0,'lbl'=>'En attente de validation','g1'=>'#c0392b','g2'=>'#e74c3c','ico'=>'fa-clock'],
    ['val'=>$kpi['valides']??0,'lbl'=>'Validees par la DJ','g1'=>'#1e8449','g2'=>'#28a745','ico'=>'fa-check-double'],
  ]; foreach ($kpis as $k): ?>
  <div class="col-md-4 mb-2">
    <div class="kpi-dj" style="background:linear-gradient(135deg,<?php echo $k['g1'];?>,<?php echo $k['g2'];?>);">
      <i class="fas <?php echo $k['ico'];?> fa-2x mb-1"></i>
      <div class="val"><?php echo $k['val'];?></div>
      <div class="lbl"><?php echo $k['lbl'];?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Filtres -->
<div class="card card-dj">
  <div class="card-body p-3">
    <form method="GET" class="row align-items-end">
      <div class="col-md-3">
        <label class="small font-weight-bold">Texte reglementaire</label>
        <select name="texte" class="form-control form-control-sm s2f">
          <option value="">Tous les textes</option>
          <?php foreach ($textes_f as $tf): ?>
          <option value="<?php echo $tf['id'];?>" <?php echo $fTexte==$tf['id']?'selected':'';?>>
            [<?php echo htmlspecialchars($tf['reference']);?>] <?php echo htmlspecialchars(mb_strimwidth($tf['titre'],0,45,'...'));?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="small font-weight-bold">Processus</label>
        <select name="fproc" class="form-control form-control-sm s2f">
          <option value="">Tous</option>
          <?php foreach ($processus_f as $pr): ?>
          <option value="<?php echo $pr['idprocessus'];?>" <?php echo $fProc==$pr['idprocessus']?'selected':'';?>>
            <?php echo htmlspecialchars($pr['codeprocessus'].'-'.mb_strimwidth($pr['nomprocessus'],0,35,'...'));?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="small font-weight-bold">Service</label>
        <select name="fservice" class="form-control form-control-sm s2f">
          <option value="">Tous</option>
          <?php foreach ($services_f as $sv): ?>
          <option value="<?php echo $sv['codeserv'];?>" <?php echo $fService==$sv['codeserv']?'selected':'';?>>
            <?php echo htmlspecialchars($sv['abrevserv'].' - '.mb_strimwidth($sv['libserv'],0,30,'...'));?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="small font-weight-bold">Recherche</label>
        <input type="text" name="q" value="<?php echo htmlspecialchars($search);?>" class="form-control form-control-sm" placeholder="Exigence, ref...">
      </div>
      <div class="col-md-2 d-flex" style="gap:6px;">
        <button class="btn btn-sm" style="background:var(--anac);color:#fff;"><i class="fas fa-filter mr-1"></i>Filtrer</button>
        <a href="lca_validation_dj.php" class="btn btn-secondary btn-sm"><i class="fas fa-undo"></i></a>
      </div>
    </form>
  </div>
</div>

<!-- Tableau -->
<div class="card card-dj">
  <div class="hdr-dj d-flex justify-content-between align-items-center">
    <h5 class="mb-0"><i class="fas fa-list-check mr-2"></i>Evaluations Conformes a valider
      <span style="background:rgba(255,255,255,.2);border-radius:20px;padding:2px 12px;font-size:14px;margin-left:8px;"><?php echo $total;?></span>
    </h5>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table tbl-dj mb-0">
        <thead>
          <tr><th>#</th><th>Ref / Titre</th><th>Exigence</th><th>Domaine</th>
          <th>Processus / Service</th><th>Statut DJ</th><th class="text-center" width="100">Action</th></tr>
        </thead>
        <tbody>
        <?php if (empty($evals)): ?>
          <tr><td colspan="7" class="text-center py-5 text-muted">
            <i class="fas fa-inbox fa-3x d-block mb-2"></i>Aucune evaluation conforme en attente.
          </td></tr>
        <?php else: $n=$offset+1; foreach ($evals as $ev): ?>
        <tr>
          <td style="color:var(--anac);font-weight:700;"><?php echo $n++;?></td>
          <td style="max-width:240px;white-space:normal;word-break:break-word;line-height:1.4;">
            <small class="text-muted d-block" style="font-size:11px;"><?php echo htmlspecialchars($ev['texte_ref']??'');?></small>
            <?php echo htmlspecialchars($ev['texte_titre']??'');?>
          </td>
          <td style="max-width:320px;font-size:12px;white-space:normal;word-break:break-word;line-height:1.4;"><?php echo htmlspecialchars($ev['exigence']??'');?></td>
          <td><span class="badge badge-secondary" style="font-size:11px;"><?php echo htmlspecialchars($ev['nomdomaine']??'-');?></span></td>
          <td style="font-size:11px;max-width:220px;white-space:normal;word-break:break-word;line-height:1.4;">
            <?php if (!empty($ev['idprocessus'])): ?>
              <i class="fas fa-project-diagram text-primary mr-1"></i>
              <?php echo htmlspecialchars(($ev['codeprocessus']??'').'-'.($ev['nomprocessus']??''));?>
            <?php elseif (!empty($ev['codeserv_direct'])): ?>
              <i class="fas fa-building text-warning mr-1"></i>
              <?php echo htmlspecialchars(($ev['svc_dir_abrev']??'').' '.($ev['svc_dir_lib']??''));?>
            <?php else: echo '-'; endif; ?>
          </td>
          <td>
            <?php if ($ev['statut']==='Clôturée'): ?>
            <span class="badge-valide"><i class="fas fa-check mr-1"></i>Validee DJ</span>
            <?php else: ?>
            <span class="badge-conf">En attente</span>
            <?php endif; ?>
          </td>
          <td class="text-center">
            <?php if ($ev['statut']!=='Clôturée'): ?>
            <button class="btn-valid"
                    data-id="<?php echo $ev['id'];?>"
                    data-email-pilote="<?php echo htmlspecialchars($ev['email_pilote']??'',ENT_QUOTES);?>"
                    data-email-copilote="<?php echo htmlspecialchars($ev['email_copilote']??'',ENT_QUOTES);?>"
                    data-pilote="<?php echo htmlspecialchars($ev['piloteprocessus']??'',ENT_QUOTES);?>"
                    data-copilote="<?php echo htmlspecialchars($ev['copiloteprocessus']??'',ENT_QUOTES);?>"
                    onclick="openValidation(this)">
              <i class="fas fa-gavel mr-1"></i>Valider
            </button>
            <?php else: ?>
            <span class="text-muted" style="font-size:11px;"><i class="fas fa-lock mr-1"></i>Cloture</span>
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
      <a class="page-link" style="<?php echo $p==$page?'background:var(--anac);border-color:var(--anac);':'';?>"
         href="?<?php echo http_build_query(array_merge($_GET,['page'=>$p]));?>"><?php echo $p;?></a>
    </li>
    <?php endfor; ?>
    </ul></nav>
  </div>
  <?php endif; ?>
</div>
</div></section>

<!-- ════ MODALE VALIDATION DJ ════ -->
<div class="modal fade" id="modalValid" tabindex="-1" data-backdrop="static">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="border-radius:14px;overflow:hidden;">
      <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
        <h5 class="modal-title"><i class="fas fa-gavel mr-2"></i>Validation DJ - Evaluation <span id="vdId"></span></h5>
        <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <form id="formValidDJ" method="POST" action="create_lca_validation_dj.php">
          <input type="hidden" name="csrf_token" value="<?php echo $csrf;?>">
          <input type="hidden" name="id" id="vdEvalId" value="">
          <input type="hidden" name="decision" id="vdDecision" value="">
          <input type="hidden" name="email_pilote"   id="vdEmailPilote"   value="">
          <input type="hidden" name="email_copilote" id="vdEmailCopilote" value="">
          <input type="hidden" name="pilote"   id="vdPilote"   value="">
          <input type="hidden" name="copilote" id="vdCopilote" value="">

          <!-- Details complets de l'evaluation (comme la modale Voir) -->
          <!-- Bandeau texte reglementaire -->
          <div class="p-3 mb-2" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;border-radius:10px;">
            <div class="row align-items-center">
              <div class="col-md-6">
                <small style="opacity:.75;font-size:10px;text-transform:uppercase;">TITRE DU TEXTE</small>
                <div id="vdTexte" style="font-weight:700;font-size:13px;"></div>
              </div>
              <div class="col-md-2">
                <small style="opacity:.75;font-size:10px;text-transform:uppercase;">REFERENCE</small>
                <div id="vdRef" style="font-weight:600;font-size:12px;"></div>
              </div>
              <div class="col-md-2">
                <small style="opacity:.75;font-size:10px;text-transform:uppercase;">TYPE</small>
                <div id="vdType" style="font-weight:600;font-size:12px;"></div>
              </div>
              <div class="col-md-2">
                <small style="opacity:.75;font-size:10px;text-transform:uppercase;">SOURCE</small>
                <div id="vdSource" style="font-weight:600;font-size:12px;"></div>
              </div>
            </div>
          </div>
          <!-- Rattachement + Domaine + Article + Date saisie -->
          <div class="row mb-2">
            <div class="col-md-4">
              <label class="small font-weight-bold text-muted text-uppercase" style="font-size:10px;">Processus / Service</label>
              <div class="rdonly-dj" id="vdRattach" style="min-height:34px;font-size:12.5px;"></div>
            </div>
            <div class="col-md-3">
              <label class="small font-weight-bold text-muted text-uppercase" style="font-size:10px;">Domaine</label>
              <div class="rdonly-dj" id="vdDomaine" style="min-height:34px;font-size:12.5px;"></div>
            </div>
            <div class="col-md-2">
              <label class="small font-weight-bold text-muted text-uppercase" style="font-size:10px;">N° Article / §</label>
              <div class="rdonly-dj" id="vdNumArt" style="min-height:34px;font-size:12.5px;"></div>
            </div>
            <div class="col-md-3">
              <label class="small font-weight-bold text-muted text-uppercase" style="font-size:10px;">Date saisie</label>
              <div class="rdonly-dj" id="vdDateSaisie" style="min-height:34px;font-size:12.5px;"></div>
            </div>
          </div>
          <!-- Exigence -->
          <div class="mb-2">
            <label class="small font-weight-bold text-muted text-uppercase" style="font-size:10px;">Exigence</label>
            <div class="rdonly-dj" id="vdExigence" style="min-height:50px;white-space:pre-wrap;font-size:12.5px;"></div>
          </div>
          <!-- Applicabilite + Evaluation + Date eval + Methode + Charge -->
          <div class="row mb-2">
            <div class="col-md-3">
              <label class="small font-weight-bold text-muted text-uppercase" style="font-size:10px;">Applicabilite</label>
              <div id="vdAppl" class="rdonly-dj" style="min-height:34px;font-size:12px;"></div>
            </div>
            <div class="col-md-3">
              <label class="small font-weight-bold text-muted text-uppercase" style="font-size:10px;">Evaluation</label>
              <div id="vdEvalBadge" class="rdonly-dj" style="min-height:34px;font-size:12px;"></div>
            </div>
            <div class="col-md-3">
              <label class="small font-weight-bold text-muted text-uppercase" style="font-size:10px;">Date de l'evaluation</label>
              <div class="rdonly-dj" id="vdDate" style="min-height:34px;font-size:12px;"></div>
            </div>
            <div class="col-md-3">
              <label class="small font-weight-bold text-muted text-uppercase" style="font-size:10px;">Methode</label>
              <div class="rdonly-dj" id="vdMethode" style="min-height:34px;font-size:12px;"></div>
            </div>
          </div>
          <div class="row mb-2">
            <div class="col-md-4">
              <label class="small font-weight-bold text-muted text-uppercase" style="font-size:10px;">Charge de conformite</label>
              <div class="rdonly-dj" id="vdResp" style="min-height:34px;font-size:12px;"></div>
            </div>
          </div>
          <!-- Preuves de conformite -->
          <div class="mb-2" id="vdBlockConf">
            <label class="small font-weight-bold text-muted text-uppercase" style="font-size:10px;">Preuves de la conformite</label>
            <div class="rdonly-dj" id="vdPreuvesConf" style="min-height:46px;white-space:pre-wrap;font-size:12.5px;"></div>
          </div>

          <!-- Question DJ -->
          <div class="text-center mb-3">
            <h6 class="font-weight-bold" style="color:#03224c;font-size:15px;">
              <i class="fas fa-question-circle mr-2"></i>
              La DJ valide-t-elle les preuves de conformite presentees ?
            </h6>
          </div>

          <div class="row justify-content-center mb-3" style="gap:0;">
            <div class="col-md-4">
              <div class="oui-non-card" id="cardOui" onclick="selectDecision('oui')">
                <div class="ico">✅</div>
                <div class="lbl">OUI</div>
                <div class="text-muted" style="font-size:12px;margin-top:4px;">Je valide l'evaluation</div>
              </div>
            </div>
            <div class="col-md-4">
              <div class="oui-non-card" id="cardNon" onclick="selectDecision('non')">
                <div class="ico">❌</div>
                <div class="lbl">NON</div>
                <div class="text-muted" style="font-size:12px;margin-top:4px;">Je rejette l'evaluation</div>
              </div>
            </div>
          </div>

          <!-- Zone OUI : notification email -->
          <div id="zoneOui" style="display:none;" class="fade-in">
            <div class="email-toggle">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="notifier_email" id="chkEmail" value="1">
                <label class="form-check-label font-weight-bold" for="chkEmail" style="color:#1e4a8e;">
                  <i class="fas fa-envelope mr-1"></i>
                  Notifier le Pilote et le Copilote par email
                </label>
              </div>
              <div id="emailInfo" style="font-size:12px;color:#555;margin-top:8px;display:none;">
                <i class="fas fa-users mr-1 text-primary"></i>
                Pilote : <span id="infoEmailPilote" class="font-weight-bold"></span><br>
                Copilote : <span id="infoEmailCopilote" class="font-weight-bold"></span>
              </div>
            </div>
          </div>

          <!-- Zone NON : observation -->
          <div id="zoneNon" style="display:none;" class="fade-in">
            <div class="p-3" style="background:#fff5f5;border:1.5px solid #dc3545;border-radius:10px;">
              <div class="alert alert-warning py-2 mb-2" style="font-size:12.5px;">
                <i class="fas fa-exclamation-triangle mr-1"></i>
                Cette evaluation sera automatiquement modifiee en <strong>Non conforme</strong>
                et un PAC sera cree dans le module PAC.
              </div>
              <label class="font-weight-bold text-danger">
                <i class="fas fa-comment-alt mr-1"></i>Motif de rejet / Observation <span class="text-danger">*</span>
              </label>
              <textarea name="observations" id="obsNon" class="form-control mt-1" rows="4"
                        placeholder="Expliquer pourquoi la DJ rejette cette evaluation..." style="border-color:#dc3545;"></textarea>
            </div>
          </div>

          <div class="text-right mt-4">
            <button type="button" class="btn btn-secondary mr-2" data-dismiss="modal">Annuler</button>
            <button type="submit" id="btnSave" class="btn font-weight-bold" style="background:#03224c;color:#fff;border-radius:8px;padding:9px 26px;" disabled>
              <i class="fas fa-save mr-1"></i>Enregistrer la decision DJ
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php include("pied.php"); ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function(){
  // Select2 sur les filtres de la page
  $('.s2f').select2({width:'100%'});
});

// ── Ouvrir la modale de validation ─────────────────────────────────────────
function openValidation(btn) {
  const id           = btn.dataset.id;
  const emailPilote  = btn.dataset.emailPilote   || '';
  const emailCopilote= btn.dataset.emailCopilote || '';
  const pilote       = btn.dataset.pilote        || '';
  const copilote     = btn.dataset.copilote      || '';

  $('#vdEvalId').val(id);
  $('#vdEmailPilote').val(emailPilote);
  $('#vdEmailCopilote').val(emailCopilote);
  $('#vdPilote').val(pilote);
  $('#vdCopilote').val(copilote);
  $('#vdDecision').val('');

  // Reset UI
  $('#cardOui,#cardNon').removeClass('oui-active non-active');
  $('#zoneOui,#zoneNon').hide();
  $('#chkEmail').prop('checked',false);
  $('#emailInfo').hide();
  $('#obsNon').val('').removeAttr('required');
  $('#btnSave').prop('disabled',true);
  $('#vdId').text('#'+id);

  // Charger les details via AJAX
  $.get('ajax_lca_get_eval.php',{id:id},function(d){
    // Bandeau
    $('#vdTexte').html(esc(d.texte_titre||''));
    $('#vdRef').html(esc(d.texte_ref||''));
    $('#vdType').html(esc(d.texte_type||''));
    $('#vdSource').html(esc(d.texte_source||''));
    // Rattachement
    if (d.idprocessus) {
      $('#vdRattach').html('<i class="fas fa-project-diagram text-primary mr-1"></i>'+esc((d.codeprocessus||'')+'-'+(d.nomprocessus||'')));
    } else if (d.codeserv_direct) {
      $('#vdRattach').html('<i class="fas fa-building text-warning mr-1"></i>'+esc((d.svc_dir_abrev||'')+' - '+(d.svc_dir_lib||'')));
    } else { $('#vdRattach').text('-'); }
    // Autres champs
    $('#vdDomaine').text(d.nomdomaine||'-');
    $('#vdNumArt').text(d.numero_article||'-');
    $('#vdDateSaisie').text(d.date_saisie||'-');
    $('#vdExigence').text(d.exigence||'-');
    // Badges applicabilite + evaluation
    const aColors={'Applicable':'color:#155724;background:#d4edda','Non applicable':'color:#383d41;background:#e2e3e5','Information generale':'color:#004085;background:#cce5ff'};
    const aStyle = aColors[d.applicabilite]||'';
    $('#vdAppl').html(`<span style="border-radius:12px;padding:2px 8px;font-size:11px;font-weight:700;${aStyle}">${esc(d.applicabilite||'-')}</span>`);
    const eStyle = d.evaluation==='Conforme'?'color:#155724;background:#d4edda':(d.evaluation==='Non conforme'?'color:#721c24;background:#f8d7da':'');
    $('#vdEvalBadge').html(d.evaluation?`<span style="border-radius:12px;padding:2px 8px;font-size:11px;font-weight:700;${eStyle}">${esc(d.evaluation)}</span>`:'<span class="text-muted">-</span>');
    // Champs evaluation
    $('#vdDate').text(d.date_evaluation||'-');
    $('#vdMethode').text(d.methode_evaluation||'-');
    $('#vdResp').text(d.resp_nom||'-');
    $('#vdPreuvesConf').text(d.preuves_conformite||'-');
  },'json');

  // Afficher info email si disponible
  if (emailPilote) {
    $('#infoEmailPilote').text(pilote+' ('+emailPilote+')');
    $('#infoEmailCopilote').text(copilote ? copilote+' ('+(emailCopilote||'-')+')' : 'Non defini');
    $('#emailInfo').show();
  }

  $('#modalValid').modal('show');
}

// ── Selectionner OUI ou NON ────────────────────────────────────────────────
function selectDecision(dec) {
  $('#vdDecision').val(dec);
  $('#btnSave').prop('disabled',false);

  if (dec === 'oui') {
    $('#cardOui').addClass('oui-active'); $('#cardNon').removeClass('non-active');
    $('#zoneOui').show(); $('#zoneNon').hide();
    $('#obsNon').removeAttr('required').val('');
  } else {
    $('#cardNon').addClass('non-active'); $('#cardOui').removeClass('oui-active');
    $('#zoneNon').show(); $('#zoneOui').hide();
    $('#obsNon').attr('required','required');
    $('#chkEmail').prop('checked',false);
  }
}

// Afficher/masquer email info au hover du checkbox
$('#chkEmail').on('change',function(){
  // L'info est deja affichee si email_pilote existe
});

// ── Helper esc ─────────────────────────────────────────────────────────────
function esc(s){ const d=document.createElement('div'); d.appendChild(document.createTextNode(String(s||''))); return d.innerHTML; }

// ── Loading + disable bouton sur submit ─────────────────────────────────────
$('#formValidDJ').on('submit', function(e){
  const dec = $('#vdDecision').val();
  if (!dec) { e.preventDefault();
    Swal.fire({icon:'warning',title:'Decision requise',text:'Veuillez choisir OUI ou NON.',confirmButtonColor:'#03224c'}); return; }
  if (dec==='non' && !$('#obsNon').val().trim()) { e.preventDefault();
    Swal.fire({icon:'warning',title:'Motif requis',text:'Veuillez saisir le motif de rejet.',confirmButtonColor:'#dc3545'}); return; }
  // Griser le bouton et afficher loading
  $('#btnSave').prop('disabled',true)
    .html('<i class="fas fa-spinner fa-spin mr-2"></i>Envoi en cours... Veuillez patienter');
  Swal.fire({
    title:'Traitement en cours',
    html:'Enregistrement et envoi du mail...',
    allowOutsideClick:false,
    allowEscapeKey:false,
    didOpen:()=>Swal.showLoading()
  });
});

// ── Validation avant soumission ────────────────────────────────────────────
// (gestion injectée ci-dessus dans le handler submit)
$('#formValidDJX').on('submit',function(e){
  const dec = $('#vdDecision').val();
  if (!dec) {
    e.preventDefault();
    Swal.fire({icon:'warning',title:'Decision requise',text:'Veuillez choisir OUI ou NON.',confirmButtonColor:'#03224c'});
    return;
  }
  if (dec === 'non' && !$('#obsNon').val().trim()) {
    e.preventDefault();
    Swal.fire({icon:'warning',title:'Motif requis',text:'Veuillez saisir le motif de rejet.',confirmButtonColor:'#dc3545'});
    return;
  }
});
</script>
</body></html>