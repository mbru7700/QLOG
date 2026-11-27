<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

$userProfile = $_SESSION['profil']   ?? '';
$codeserv    = $_SESSION['codeserv'] ?? '';
$codedirec   = $_SESSION['codedirec']?? '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8 || $codedirec == 10);
$isConsultant= ($userProfile === 'Consultant');

$annee = !empty($_GET['annee']) ? (int)$_GET['annee'] : (int)date('Y');

// Restriction profil
$whereProf='1=1'; $profP=[];
if (!$isAdmin) {
    if ($isConsultant) {
        $whereProf="(e.idprocessus IN(SELECT p.idprocessus FROM processus_smq p LEFT JOIN service_anac s ON s.codeserv=p.codeserv LEFT JOIN direction_anac d ON d.codedirec=s.codedirec WHERE d.codedirec=?) OR e.codeserv_direct IN(SELECT codeserv FROM service_anac LEFT JOIN direction_anac d2 ON d2.codedirec=service_anac.codedirec WHERE d2.codedirec=?))";
        $profP[]=$codedirec; $profP[]=$codedirec;
    } else {
        $whereProf="(e.idprocessus IN(SELECT idprocessus FROM processus_smq WHERE codeserv=?) OR e.codeserv_direct=?)";
        $profP[]=$codeserv; $profP[]=$codeserv;
    }
}

// ── KPIs Textes : GLOBAUX (non filtres par annee - c'est le referentiel) ──
$nb_textes   = (int)$pdo->query("SELECT COUNT(*) FROM lca_textes")->fetchColumn();
$nb_articles = (int)$pdo->query("SELECT COALESCE(SUM(nombre_articles),0) FROM lca_textes")->fetchColumn();
$nb_articles_fmt = number_format($nb_articles, 0, ',', ' ');

// ── KPIs Evaluations : filtres par annee (YEAR(date_saisie)) ─────────────
// Utiliser uniquement des ? positionnels (compatible avec $profP qui utilise aussi ?)
$whereAnnee = $whereProf==='1=1' ? "YEAR(e.date_saisie)=?" : "($whereProf) AND YEAR(e.date_saisie)=?";
$profPAn = array_merge($profP, [$annee]); // $annee en dernier

$stk=$pdo->prepare("SELECT
    COUNT(*) AS total,
    SUM(e.evaluation='Conforme') AS conformes,
    SUM(e.evaluation='Non conforme') AS non_conformes,
    SUM(e.applicabilite='Non applicable') AS na,
    SUM(e.applicabilite='Information generale') AS info_gen,
    SUM(e.applicabilite='Applicable' AND e.evaluation IS NOT NULL AND e.evaluation!='') AS evaluees_appl
    FROM lca_evaluation e WHERE $whereAnnee");
$stk->execute($profPAn); $stats=$stk->fetch(PDO::FETCH_ASSOC);

$pct_eval = $stats['total']>0 ? round($stats['evaluees_appl']/$stats['total']*100) : 0;
$pct_conf = $stats['evaluees_appl']>0 ? round($stats['conformes']/$stats['evaluees_appl']*100,1) : 0;
$pct_nc   = $stats['evaluees_appl']>0 ? round($stats['non_conformes']/$stats['evaluees_appl']*100,1) : 0;

// ── PAC LCA : filtre par annee (YEAR(date_fin_prevue)) - meme logique que plan_amelioration_smq.php ──
$pac=$pdo->prepare("SELECT
    COUNT(*) AS ident,
    SUM(statut NOT IN('Terminé','Clôturé','Annulé')) AS plan,
    SUM(statut IN('Terminé','Clôturé')) AS term,
    SUM(statut NOT IN('Terminé','Clôturé','Annulé') AND date_fin_prevue<CURDATE() AND date_fin_prevue IS NOT NULL AND date_fin_prevue!='0000-00-00') AS retard,
    SUM(statut='Clôturé') AS clot,
    SUM(statut='Annulé') AS aban
    FROM plan_amelioration_continu_smq
    WHERE idorigine_source=8 AND YEAR(date_fin_prevue)=?");
$pac->execute([$annee]); $pac=$pac->fetch(PDO::FETCH_ASSOC);
$pct_real=$pac['ident']>0 ? round($pac['term']/$pac['ident']*100) : 0;

// ── Evolution annuelle (globale, max 4 ans) ───────────────────────────────
$evol_yr=$pdo->query("SELECT DISTINCT YEAR(date_saisie) AS yr FROM lca_evaluation WHERE date_saisie IS NOT NULL AND date_saisie!='0000-00-00' ORDER BY yr DESC LIMIT 4")->fetchAll(PDO::FETCH_COLUMN);
$evol_data=[];
foreach($evol_yr as $yr){
    $r=$pdo->query("SELECT ROUND(SUM(evaluation='Conforme')/NULLIF(SUM(evaluation IS NOT NULL AND evaluation!='' AND applicabilite='Applicable'),0)*100,0) FROM lca_evaluation WHERE YEAR(date_saisie)=$yr");
    $evol_data[$yr]=(int)($r->fetchColumn()??0);
}

// ── Stats par type : filtre annee ─────────────────────────────────────────
$by_type=$pdo->prepare("SELECT COALESCE(tt.libelle,'Non defini') AS lib,
    SUM(e.applicabilite='Applicable') AS appl,
    SUM(e.applicabilite='Non applicable') AS na,
    SUM(e.applicabilite='Applicable' AND e.evaluation='Conforme') AS ok,
    SUM(e.applicabilite='Applicable' AND e.evaluation='Non conforme') AS nok,
    SUM(e.evaluation IS NULL OR e.evaluation='') AS neval
    FROM lca_evaluation e
    LEFT JOIN lca_textes t ON t.id=e.texte_id
    LEFT JOIN lca_type_texte tt ON tt.id=t.type_id
    WHERE $whereAnnee GROUP BY tt.libelle ORDER BY COUNT(*) DESC LIMIT 8");
$by_type->execute($profPAn); $by_type=$by_type->fetchAll(PDO::FETCH_ASSOC);

// ── NC par texte : filtre annee ───────────────────────────────────────────
$nc_t=$pdo->prepare("SELECT t.titre, SUM(e.evaluation='Non conforme') AS nok
    FROM lca_evaluation e JOIN lca_textes t ON t.id=e.texte_id
    WHERE e.evaluation='Non conforme' AND $whereAnnee
    GROUP BY t.id ORDER BY nok DESC LIMIT 14");
$nc_t->execute($profPAn); $nc_t=$nc_t->fetchAll(PDO::FETCH_ASSOC);

// ── Evolution mensuelle : filtre annee ───────────────────────────────────
$ev_m=[];
for($m=1;$m<=12;$m++){
    $par=[':an'=>$annee,':m'=>$m];
    if($profP) { foreach($profP as $k=>$v) $par[$k]=$v; }
    $r=$pdo->prepare("SELECT ROUND(SUM(evaluation='Conforme')/NULLIF(SUM(evaluation IS NOT NULL AND evaluation!='' AND applicabilite='Applicable'),0)*100,0) FROM lca_evaluation e WHERE $whereAnnee AND MONTH(e.date_saisie)=?");
    $r->execute(array_merge($profPAn,[$m])); $ev_m[]=(int)($r->fetchColumn()??0);
}
$pac_m=[];
for($m=1;$m<=12;$m++){
    $r=$pdo->prepare("SELECT ROUND(SUM(statut IN('Terminé','Clôturé'))/NULLIF(COUNT(*),0)*100,0) FROM plan_amelioration_continu_smq WHERE idorigine_source=8 AND YEAR(date_fin_prevue)=? AND MONTH(date_fin_prevue)=?");
    $r->execute([$annee,$m]); $pac_m[]=(int)($r->fetchColumn()??0);
}
$mois=['Jan','Fev','Mar','Avr','Mai','Jun','Jul','Aou','Sep','Oct','Nov','Dec'];
$anneeDisp = $annee;
?>
<?php include("menu.php"); ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
<style>
:root{--anac:#03224c;--anac2:#1e4a8e;}
.db-body{background:#eef0f5;padding:0 8px 8px;}
.kp{border-radius:8px;padding:8px 10px;color:#fff;display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;}
.kp .n{font-size:19px;font-weight:900;line-height:1;}
.kp .l{font-size:10px;font-weight:600;line-height:1.3;max-width:85px;}
.c{background:#fff;border-radius:10px;box-shadow:0 2px 10px rgba(0,0,0,.08);overflow:hidden;margin-bottom:8px;}
.ch{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;padding:7px 12px;font-size:12px;font-weight:700;display:flex;justify-content:space-between;align-items:center;}
.btn-i{background:rgba(255,255,255,.2);border:1px solid rgba(255,255,255,.4);color:#fff;border-radius:50%;width:20px;height:20px;font-size:10px;cursor:pointer;padding:0;line-height:18px;text-align:center;transition:.2s;flex-shrink:0;}
.btn-i:hover{background:rgba(255,255,255,.45);}
.cb{padding:8px;}
.g-wrap{position:relative;height:78px;}
.g-num{position:absolute;bottom:0;width:100%;text-align:center;font-size:20px;font-weight:900;color:var(--anac);}
.et{width:100%;font-size:11px;border-collapse:collapse;}
.et td,.et th{padding:4px 7px;border:1px solid #dee2e6;text-align:center;}
.et thead{background:var(--anac);color:#fff;}
.pb{text-align:center;padding:3px 2px;}
.pb .v{font-size:14px;font-weight:800;}
.pb .l{font-size:9px;color:#666;line-height:1.2;}
/* Info modal */
.formula-box{background:#0d1117;color:#58a6ff;padding:12px 16px;border-radius:8px;font-family:'Courier New',monospace;font-size:12px;margin:10px 0;overflow-x:auto;border-left:4px solid #1e4a8e;}
.formula-box .kw{color:#ff7b72;}
.formula-box .fn{color:#d2a8ff;}
.formula-box .cm{color:#8b949e;font-style:italic;}
.ex-table{width:100%;border-collapse:collapse;margin-top:8px;font-size:12px;}
.ex-table th{background:#1e4a8e;color:#fff;padding:6px 10px;}
.ex-table td{padding:6px 10px;border:1px solid #dee2e6;}
.ex-table tr:nth-child(even){background:#f8f9fa;}
.result-box{background:#d4edda;border:1.5px solid #28a745;border-radius:8px;padding:10px 14px;font-size:13px;margin-top:10px;}
.warn-box{background:#fff3cd;border:1.5px solid #ffc107;border-radius:8px;padding:8px 12px;font-size:12px;margin-top:8px;}
</style>
</div></aside>
<div class="content-wrapper" style="min-height:unset;">
<section class="content-header" style="padding:10px 15px 5px;">
  <div class="container-fluid">
    <div class="d-flex align-items-center justify-content-between flex-wrap">
      <h1 style="color:#c0392b;font-weight:800;font-size:17px;border-bottom:3px solid #c0392b;padding-bottom:4px;margin:0;">
        <i class="fas fa-chart-bar mr-2"></i>Tableau de bord - Evaluation de la conformite
        <span style="background:#03224c;color:#fff;border-radius:20px;padding:2px 14px;font-size:13px;margin-left:10px;"><?php echo $anneeDisp;?></span>
      </h1>
      <form method="GET" class="d-flex align-items-center mt-1" style="gap:6px;">
        <label class="mb-0 small font-weight-bold">Annee :</label>
        <select name="annee" class="form-control form-control-sm" onchange="this.form.submit()" style="width:80px;">
          <?php for($y=date('Y');$y>=date('Y')-5;$y--): ?>
          <option <?php echo $y==$annee?'selected':'';?>><?php echo $y;?></option>
          <?php endfor; ?>
        </select>
        <a href="lca_dashboard.php" class="btn btn-outline-secondary btn-sm" title="Annee courante">
          <i class="fas fa-undo"></i>
        </a>
      </form>
    </div>
  </div>
</section>
<section class="content" style="padding:0 15px 10px;">
<div class="db-body">

<!-- ══ LIGNE 1 ══ -->
<div class="row" style="margin:0 -4px;">
  <!-- 4 KPIs -->
  <div class="col-md-3 px-1">
    <div class="row mx-0">
      <?php
      $kpi4=[
        ['n'=>$nb_textes,       'l'=>'Total textes',    'g1'=>'#1a5276','g2'=>'#2e86c1','ico'=>'fa-file-alt',     'key'=>'kpi_textes',   'global'=>true],
        ['n'=>$nb_articles_fmt, 'l'=>'Total articles',  'g1'=>'#1e8449','g2'=>'#28a745','ico'=>'fa-list-ol',      'key'=>'kpi_articles', 'global'=>true],
        ['n'=>(int)$stats['total'], 'l'=>'Total exigences '.$anneeDisp,'g1'=>'#7d3c98','g2'=>'#9b59b6','ico'=>'fa-tasks','key'=>'kpi_exig','global'=>false],
        ['n'=>(int)$stats['non_conformes'],'l'=>'Total NC '.$anneeDisp,'g1'=>'#c0392b','g2'=>'#e74c3c','ico'=>'fa-times-circle','key'=>'kpi_nc','global'=>false],
      ];
      foreach($kpi4 as $k): ?>
      <div class="col-6 px-1">
        <div class="kp" style="background:linear-gradient(135deg,<?php echo $k['g1'];?>,<?php echo $k['g2'];?>);">
          <div>
            <div class="n"><?php echo $k['n'];?></div>
            <div class="l"><?php echo $k['l'];?></div>
            <?php if(!$k['global']): ?><div style="font-size:9px;opacity:.7;"><i class="fas fa-filter mr-1"></i>filtre <?php echo $anneeDisp;?></div><?php endif; ?>
          </div>
          <div class="d-flex flex-column align-items-end" style="gap:4px;">
            <i class="fas <?php echo $k['ico'];?> fa-lg" style="opacity:.8;"></i>
            <button type="button" class="btn-i" onclick="showInfo('<?php echo $k['key'];?>')" title="Detail du calcul">&#9432;</button>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Taux + PAC -->
  <div class="col-md-3 px-1">
    <div class="c" style="height:160px;">
      <div class="ch">
        <span><i class="fas fa-percent mr-1"></i>Taux &amp; Plan d'actions <?php echo $anneeDisp;?></span>
        <button type="button" class="btn-i" onclick="showInfo('kpi_taux')" title="Detail du calcul">&#9432;</button>
      </div>
      <div class="cb py-1">
        <div class="row text-center mx-0 mb-1">
          <div class="col-6" style="border-right:1px solid #eee;">
            <div style="font-size:20px;font-weight:900;color:var(--anac);"><?php echo $pct_eval;?>%</div>
            <div style="font-size:9px;color:#666;">Taux evaluation<br><?php echo (int)$stats['evaluees_appl'];?> / <?php echo (int)$stats['total'];?></div>
          </div>
          <div class="col-6">
            <div style="font-size:20px;font-weight:900;color:#e67e22;"><?php echo $pct_real;?>%</div>
            <div style="font-size:9px;color:#666;font-weight:600;">% Real. PAC LCA</div>
          </div>
        </div>
        <div class="row text-center mx-0" style="font-size:9px;border-top:1px solid #eee;padding-top:3px;">
          <?php
$pac4=[
  [$pac['ident']??0,'Actions<br>identifiees','#1a5276'],
  [$pac['plan']??0, 'Actions<br>planifiees', '#e67e22'],
  [$pac['retard']??0,'En<br>retard',         '#c0392b'],
  [$pac['clot']??0, 'Cloturees',             '#28a745']
];
foreach($pac4 as $p): ?>
          <div class="col-3" style="text-align:center;padding:3px 1px;">
            <div style="font-size:15px;font-weight:800;color:<?php echo $p[2];?>;line-height:1;"><?php echo $p[0];?></div>
            <div style="font-size:8.5px;color:#555;line-height:1.3;margin-top:2px;"><?php echo $p[1];?></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Jauge -->
  <div class="col-md-2 px-1">
    <div class="c" style="height:128px;">
      <div class="ch">
        <span><i class="fas fa-tachometer-alt mr-1"></i>Conformite <?php echo $anneeDisp;?></span>
        <button type="button" class="btn-i" onclick="showInfo('kpi_conf')" title="Detail du calcul">&#9432;</button>
      </div>
      <div class="cb text-center py-0">
        <div class="g-wrap"><canvas id="gaugeC" style="max-height:80px;"></canvas>
          <div class="g-num"><?php echo $pct_conf;?>%</div>
        </div>
        <div style="font-size:9px;color:#666;">% CONF. AUX EXIGENCES EVALUEES</div>
      </div>
    </div>
  </div>

  <!-- Evolution annuelle -->
  <div class="col-md-4 px-1">
    <div class="c" style="height:128px;">
      <div class="ch">
        <span><i class="fas fa-chart-line mr-1"></i>Evolution conformite annuelle</span>
        <button type="button" class="btn-i" onclick="showInfo('kpi_evol_an')" title="Detail du calcul">&#9432;</button>
      </div>
      <div class="cb py-1">
        <table class="et mb-1">
          <thead><tr>
            <?php foreach($evol_yr as $yr): ?>
            <td style="<?php echo $yr==$anneeDisp?'border:2px solid #e67e22;':''?>"><?php echo $yr;?></td>
            <?php endforeach; ?><td>OBJ</td>
          </tr></thead>
          <tbody><tr>
            <?php foreach($evol_yr as $yr):
              $v=$evol_data[$yr]??0; $col=$v>=80?'#28a745':($v>=50?'#e67e22':'#c0392b');
            ?>
            <td style="font-weight:800;color:<?php echo $col;?>;<?php echo $yr==$anneeDisp?'border:2px solid #e67e22;':''?>"><?php echo $v?$v.'%':'-';?></td>
            <?php endforeach; ?>
            <td style="font-weight:800;color:#1a5276;">100%</td>
          </tr></tbody>
        </table>
        <div style="height:55px;"><canvas id="miniLine"></canvas></div>
      </div>
    </div>
  </div>
</div>

<!-- ══ LIGNE 2 ══ -->
<div class="row" style="margin:0 -4px;">
  <div class="col-md-5 px-1">
    <div class="c">
      <div class="ch">
        <span><i class="fas fa-chart-bar mr-1"></i>Exigences par type - <?php echo $anneeDisp;?></span>
        <button type="button" class="btn-i" onclick="showInfo('kpi_by_type')" title="Detail du calcul">&#9432;</button>
      </div>
      <div class="cb" style="height:220px;padding:6px 8px;"><canvas id="typeC"></canvas></div>
      <div class="px-2 pb-1" style="font-size:10px;display:flex;gap:8px;flex-wrap:wrap;">
        <?php foreach([['#1a5276','Applicable'],['#adb5bd','Non appl.'],['#28a745','Conforme'],['#c0392b','NC'],['#e0e0e0','Non eval.']] as $lg): ?>
        <span><span style="background:<?php echo $lg[0];?>;border-radius:2px;display:inline-block;width:10px;height:10px;vertical-align:middle;margin-right:2px;"></span><?php echo $lg[1];?></span>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <div class="col-md-3 px-1">
    <div class="c">
      <div class="ch">
        <span><i class="fas fa-chart-pie mr-1"></i>% NC par texte - <?php echo $anneeDisp;?></span>
        <button type="button" class="btn-i" onclick="showInfo('kpi_nc_texte')" title="Detail du calcul">&#9432;</button>
      </div>
      <div class="cb" style="height:250px;padding:4px;"><canvas id="ncC"></canvas></div>
    </div>
  </div>
  <div class="col-md-4 px-1">
    <div class="c">
      <div class="ch">
        <span><i class="fas fa-chart-line mr-1"></i>Conformite par mois - <?php echo $anneeDisp;?></span>
        <button type="button" class="btn-i" onclick="showInfo('kpi_evol_mois')" title="Detail du calcul">&#9432;</button>
      </div>
      <div class="cb" style="height:250px;padding:4px;"><canvas id="evMoisC"></canvas></div>
    </div>
  </div>
</div>

<!-- ══ LIGNE 3 ══ -->
<div class="row" style="margin:0 -4px;">
  <div class="col-md-5 px-1">
    <div class="c">
      <div class="ch">
        <span><i class="fas fa-chart-line mr-1"></i>Evolution PAC LCA - <?php echo $anneeDisp;?></span>
        <button type="button" class="btn-i" onclick="showInfo('kpi_pac_evol')" title="Detail du calcul">&#9432;</button>
      </div>
      <div class="cb" style="height:155px;padding:4px;"><canvas id="pacEvC"></canvas></div>
    </div>
  </div>
  <div class="col-md-7 px-1">
    <div class="c">
      <div class="ch">
        <span><i class="fas fa-chart-bar mr-1"></i>Mise en oeuvre des actions PAC - <?php echo $anneeDisp;?></span>
        <button type="button" class="btn-i" onclick="showInfo('kpi_pac_bars')" title="Detail du calcul">&#9432;</button>
      </div>
      <div class="cb" style="height:155px;padding:4px;"><canvas id="pacBarsC"></canvas></div>
    </div>
  </div>
</div>

</div>
</section>

<!-- ════ MODALE EXPLICATION CALCULS ════ -->
<div class="modal fade" id="modalInfo" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="border-radius:14px;overflow:hidden;">
      <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
        <h5 class="modal-title"><i class="fas fa-calculator mr-2"></i><span id="infoTitle"></span></h5>
        <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
      </div>
      <div class="modal-body" id="infoBody" style="max-height:75vh;overflow-y:auto;font-size:13px;line-height:1.7;"></div>
      <div class="modal-footer">
        <small class="text-muted mr-auto"><i class="fas fa-database mr-1"></i>Les requetes SQL sont testables dans phpMyAdmin > siganac > SQL</small>
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
      </div>
    </div>
  </div>
</div>

<?php include("pied.php"); ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
Chart.defaults.font.size=10; Chart.defaults.font.family='Arial,sans-serif';
const AN = <?php echo $anneeDisp;?>;

// Jauge
const pc=<?php echo $pct_conf;?>;
new Chart(document.getElementById('gaugeC').getContext('2d'),{type:'doughnut',
  data:{labels:['Conf','NC'],datasets:[{data:[pc,100-pc],backgroundColor:[pc>=80?'#28a745':(pc>=50?'#e67e22':'#c0392b'),'#e0e0e0'],borderWidth:0}]},
  options:{circumference:180,rotation:-90,cutout:'72%',responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{enabled:false}}}
});

// Mini ligne annuelle
const evolY=<?php echo json_encode(array_keys($evol_data));?>;
const evolV=<?php echo json_encode(array_values($evol_data));?>;
if(evolY.length>0){
  new Chart(document.getElementById('miniLine').getContext('2d'),{type:'line',
    data:{labels:evolY,datasets:[{data:evolV,borderColor:'#1a5276',backgroundColor:'rgba(26,82,118,.12)',tension:.4,fill:true,borderWidth:2,pointRadius:4,pointBackgroundColor:'#1a5276'}]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{callbacks:{label:ctx=>ctx.raw+'%'}}},
      scales:{y:{min:0,max:100,ticks:{callback:v=>v+'%',font:{size:9}}},x:{ticks:{font:{size:9}}}}}
  });
}

// Barres par type
new Chart(document.getElementById('typeC').getContext('2d'),{type:'bar',
  data:{labels:<?php echo json_encode(array_column($by_type,'lib'));?>,datasets:[
    {label:'Applicable',   data:<?php echo json_encode(array_column($by_type,'appl'));?>,backgroundColor:'#1a5276',stack:'s'},
    {label:'Non appl.',    data:<?php echo json_encode(array_column($by_type,'na'));?>,  backgroundColor:'#adb5bd',stack:'s'},
    {label:'Conforme',     data:<?php echo json_encode(array_column($by_type,'ok'));?>,  backgroundColor:'#28a745',stack:'s'},
    {label:'Non conforme', data:<?php echo json_encode(array_column($by_type,'nok'));?>, backgroundColor:'#c0392b',stack:'s'},
    {label:'Non eval.',    data:<?php echo json_encode(array_column($by_type,'neval'));?>,backgroundColor:'#e0e0e0',stack:'s'},
  ]},
  options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},
    scales:{x:{stacked:true,ticks:{font:{size:9},maxRotation:30}},y:{stacked:true,beginAtZero:true,ticks:{font:{size:9}}}}}
});

// Donut NC
const ncL=<?php echo json_encode(array_map(fn($r)=>mb_strimwidth($r['titre'],0,30,'…'),$nc_t));?>;
const ncV=<?php echo json_encode(array_column($nc_t,'nok'));?>;
const ncC=['#c0392b','#e74c3c','#e67e22','#f39c12','#d4ac0d','#28a745','#1abc9c','#3498db','#2980b9','#9b59b6','#34495e','#7f8c8d','#c0392b','#e67e22'];
if(ncV.length>0){
  new Chart(document.getElementById('ncC').getContext('2d'),{type:'doughnut',
    data:{labels:ncL,datasets:[{data:ncV,backgroundColor:ncC,borderWidth:1,hoverOffset:6}]},
    options:{responsive:true,maintainAspectRatio:false,cutout:'55%',
      plugins:{legend:{position:'right',labels:{font:{size:9},padding:4,usePointStyle:true,
        generateLabels:chart=>{const d=chart.data;const tot=d.datasets[0].data.reduce((a,b)=>a+b,0);
          return d.labels.map((l,i)=>({text:`${Math.round(d.datasets[0].data[i]/Math.max(1,tot)*100)}% ${l}`,fillStyle:d.datasets[0].backgroundColor[i],hidden:false,index:i}));}}},
        tooltip:{callbacks:{label:c=>`${c.label}: ${c.raw} NC`}}}}
  });
}

// Courbe mensuelle
const mL=<?php echo json_encode($mois);?>;
new Chart(document.getElementById('evMoisC').getContext('2d'),{type:'line',
  data:{labels:mL,datasets:[{data:<?php echo json_encode($ev_m);?>,borderColor:'#03224c',backgroundColor:'rgba(3,34,76,.08)',tension:.3,fill:true,borderWidth:2,pointRadius:3,pointBackgroundColor:'#03224c'}]},
  options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{callbacks:{label:c=>c.raw+'%'}}},
    scales:{y:{min:0,max:100,ticks:{callback:v=>v+'%',font:{size:9}}},x:{ticks:{font:{size:9}}}}}
});

// Courbe PAC
new Chart(document.getElementById('pacEvC').getContext('2d'),{type:'line',
  data:{labels:mL,datasets:[{data:<?php echo json_encode($pac_m);?>,borderColor:'#e67e22',backgroundColor:'rgba(230,126,34,.08)',tension:.3,fill:true,borderWidth:2,pointRadius:3,pointBackgroundColor:'#e67e22'}]},
  options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{callbacks:{label:c=>c.raw+'%'}}},
    scales:{y:{min:0,max:100,ticks:{callback:v=>v+'%',font:{size:9}}},x:{ticks:{font:{size:9}}}}}
});

// Barres PAC
const pBV=[<?php echo implode(',',[$pac['ident']??0,$pac['plan']??0,$pac['term']??0,$pac['retard']??0,$pac['clot']??0,$pac['aban']??0]);?>];
new Chart(document.getElementById('pacBarsC').getContext('2d'),{type:'bar',
  data:{labels:['Identifiees','Planifiees','Terminees','En retard','Cloturees','Abandonnees'],
    datasets:[{data:pBV,backgroundColor:['#1a5276','#e67e22','#28a745','#c0392b','#03224c','#7f8c8d'],borderRadius:4}]},
  options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},
    scales:{y:{beginAtZero:true,ticks:{stepSize:1,font:{size:9}}},x:{ticks:{font:{size:9}}}}}
});

// ══ EXPLICATIONS CALCULS ═══════════════════════════════════════════════════
const infos = {

kpi_textes:{titre:'Total Textes Reglementaires (global)',html:`
<p>Nombre de textes reglementaires enregistres dans le module <strong>Liste des Textes</strong>.
    Un texte reglementaire peut etre une Loi, un Decret, un Arrete, une Convention collective, etc.
    Chaque texte possede une reference unique, une date, un titre et une source.</p>
    <p><strong>Indicateur global</strong> : ne change pas selon l'annee. Represente le referentiel documentaire complet.</p>
<div class="formula-box">
<span class="cm">-- Requete SQL complete (testable dans phpMyAdmin > siganac > SQL)</span><br>
<span class="kw">SELECT</span> <span class="fn">COUNT</span>(*) <span class="kw">AS</span> nb_textes<br>
<span class="kw">FROM</span> lca_textes;
</div>
<p><strong>Exemple avec valeurs fictives :</strong></p>
<table class="ex-table">
<tr><th>id</th><th>reference</th><th>titre</th><th>source</th></tr>
<tr><td>1</td><td>Loi n°023/2016</td><td>Code de l'Aviation Civile</td><td>Nationale</td></tr>
<tr><td>2</td><td>Loi n°022/2021</td><td>Code du Travail</td><td>Nationale</td></tr>
<tr><td>3</td><td>Decret n°599/PR</td><td>Code Securite Sociale</td><td>Nationale</td></tr>
</table>
<div class="result-box"><i class="fas fa-check-circle text-success mr-1"></i><strong>Resultat : COUNT(*) = 3 textes enregistres</strong></div>`},

kpi_articles:{titre:'Total Articles (global)',html:`
<p>Nombre total d'articles (ou paragraphes) dans l'ensemble des textes reglementaires enregistres.
    Ce champ est saisi manuellement lors de l'enregistrement de chaque texte reglementaire.
    Format : separateur milliers = espace (ex: 4&nbsp;461).</p>
    <p><strong>Indicateur global</strong> : somme du champ "nombre_articles" saisi pour chaque texte.</p>
<div class="formula-box">
<span class="cm">-- Requete SQL complete</span><br>
<span class="kw">SELECT</span> <span class="fn">SUM</span>(nombre_articles) <span class="kw">AS</span> total_articles<br>
<span class="kw">FROM</span> lca_textes;
</div>
<p><strong>Exemple avec valeurs fictives :</strong></p>
<table class="ex-table">
<tr><th>Texte</th><th>nombre_articles</th></tr>
<tr><td>Code de l'Aviation Civile</td><td>303</td></tr>
<tr><td>Code du Travail</td><td>381</td></tr>
<tr><td>Code Securite Sociale</td><td>173</td></tr>
<tr><td>Code General des Impots</td><td>1 129</td></tr>
<tr><td>Code Marches Publics</td><td>257</td></tr>
<tr style="background:#d4edda;font-weight:700;"><td>TOTAL</td><td>2 243</td></tr>
</table>
<div class="result-box"><i class="fas fa-check-circle text-success mr-1"></i><strong>SUM = 2 243 articles</strong> (affiche avec separateur espace : <em>2 243</em>)</div>`},

kpi_exig:{titre:'Total Exigences Identifiees (filtre annee)',html:`
<p>Nombre total de lignes d'exigences saisies dans le module <strong>Evaluation de la Conformite</strong> pour l'annee <strong>${AN}</strong>.
    Une exigence est un article ou paragraphe specifique d'un texte reglementaire auquel l'organisation doit se conformer.
    Elle peut etre : Applicable, Non applicable ou Information generale.</p>
<div class="formula-box">
<span class="cm">-- Requete SQL complete (remplacez ${AN} par l'annee souhaitee)</span><br>
<span class="kw">SELECT</span> <span class="fn">COUNT</span>(*) <span class="kw">AS</span> total_exigences<br>
<span class="kw">FROM</span> lca_evaluation e<br>
<span class="kw">WHERE</span> <span class="fn">YEAR</span>(e.date_saisie) = ${AN};
</div>
<p><strong>Exemple avec valeurs fictives pour ${AN} :</strong></p>
<table class="ex-table">
<tr><th>id</th><th>texte</th><th>exigence (resume)</th><th>applicabilite</th><th>evaluation</th><th>date_saisie</th></tr>
<tr><td>1</td><td>Code Travail</td><td>Art.144 - Reglement interieur</td><td>Applicable</td><td>Conforme</td><td>${AN}-10-03</td></tr>
<tr><td>2</td><td>Code Travail</td><td>Art.195 - Duree du travail</td><td>Applicable</td><td>Conforme</td><td>${AN}-10-03</td></tr>
<tr><td>3</td><td>Code Travail</td><td>Art.202 - Travail de nuit</td><td>Non applicable</td><td>-</td><td>${AN}-10-03</td></tr>
<tr><td>4</td><td>Code Travail</td><td>Art.236 - Prevention risques</td><td>Applicable</td><td>Non conforme</td><td>${AN}-10-03</td></tr>
<tr><td>5</td><td>Code Travail</td><td>Art.263 - Service de sante</td><td>Applicable</td><td>Conforme</td><td>${AN}-10-03</td></tr>
</table>
<div class="result-box"><i class="fas fa-check-circle text-success mr-1"></i><strong>COUNT(*) = 5 exigences saisies en ${AN}</strong></div>`},

kpi_nc:{titre:'Total Non Conformites (filtre annee)',html:`
<p>Nombre d'exigences evaluees comme <strong>Non conformes</strong> en <strong>${AN}</strong>.
    Une non-conformite signifie que l'organisation ne respecte pas l'exigence reglementaire evaluee.
    Chaque NC genere automatiquement un Plan d'Amelioration Continue (PAC).</p>
<div class="formula-box">
<span class="cm">-- Requete SQL complete</span><br>
<span class="kw">SELECT</span> <span class="fn">COUNT</span>(*) <span class="kw">AS</span> total_nc<br>
<span class="kw">FROM</span> lca_evaluation e<br>
<span class="kw">WHERE</span> e.evaluation = <span style="color:#a8ff78;">'Non conforme'</span><br>
<span class="kw">AND</span> <span class="fn">YEAR</span>(e.date_saisie) = ${AN};
</div>
<p><strong>Exemple avec valeurs fictives :</strong></p>
<table class="ex-table">
<tr><th>Exigence</th><th>Applicabilite</th><th>Evaluation</th><th>Compte dans NC ?</th></tr>
<tr><td>Art.144 - Reglement interieur</td><td>Applicable</td><td style="color:#28a745;">Conforme</td><td>Non</td></tr>
<tr><td>Art.195 - Duree du travail</td><td>Applicable</td><td style="color:#28a745;">Conforme</td><td>Non</td></tr>
<tr><td>Art.202 - Travail de nuit</td><td>Non applicable</td><td>-</td><td>Non</td></tr>
<tr style="background:#f8d7da;"><td>Art.236 - Prevention risques</td><td>Applicable</td><td style="color:#c0392b;font-weight:700;">Non conforme</td><td><strong>OUI &#10004;</strong></td></tr>
<tr style="background:#f8d7da;"><td>Art.252 - Comite securite</td><td>Applicable</td><td style="color:#c0392b;font-weight:700;">Non conforme</td><td><strong>OUI &#10004;</strong></td></tr>
</table>
<div class="result-box"><i class="fas fa-check-circle text-success mr-1"></i><strong>COUNT(*) = 2 Non conformites detectees en ${AN}</strong><br>2 PAC ont ete crees automatiquement.</div>`},

kpi_taux:{titre:'Taux Evaluation & Plan d\'Actions (filtre annee)',html:`
<p><strong>Taux d'evaluation</strong> : proportion des exigences applicables ayant recu une evaluation (Conforme ou Non conforme) pour l'annee <strong>${AN}</strong>.</p>
    <p><strong>% Realisation PAC</strong> : proportion des plans d'actions LCA clotured ou terminees.</p>
    <table class="ex-table" style="margin-bottom:10px;">
    <tr><th>Indicateur PAC</th><th>Definition</th></tr>
    <tr><td><strong>Identifiees</strong></td><td>PAC crees suite aux NC LCA</td></tr>
    <tr><td><strong>Planifiees</strong></td><td>PAC en cours (non clotured)</td></tr>
    <tr><td><strong>En retard</strong></td><td>Date fin depassee et pas cloture</td></tr>
    <tr><td><strong>Cloturees</strong></td><td>PAC au statut Cloture</td></tr>
    </table>
<h6 class="mt-3">1. Taux d'evaluation</h6>
<div class="formula-box">
<span class="cm">-- MySQL : les alias ne peuvent pas etre references dans le meme SELECT</span><br>
<span class="cm">-- Solution : sous-requete. Remplacer ${AN} par l'annee souhaitee.</span><br>
<span class="kw">SELECT</span><br>
&nbsp;&nbsp;sub.total_exig,<br>
&nbsp;&nbsp;sub.evaluees,<br>
&nbsp;&nbsp;<span class="fn">ROUND</span>(sub.evaluees / <span class="fn">NULLIF</span>(sub.total_exig, 0) * 100, 0) <span class="kw">AS</span> taux_pct<br>
<span class="kw">FROM</span> (<br>
&nbsp;&nbsp;<span class="kw">SELECT</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="fn">COUNT</span>(*) <span class="kw">AS</span> total_exig,<br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="fn">SUM</span>(applicabilite = <span style="color:#a8ff78;">'Applicable'</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<span class="kw">AND</span> evaluation <span class="kw">IS NOT NULL</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<span class="kw">AND</span> evaluation != <span style="color:#a8ff78;">''</span>) <span class="kw">AS</span> evaluees<br>
&nbsp;&nbsp;<span class="kw">FROM</span> lca_evaluation e<br>
&nbsp;&nbsp;<span class="kw">WHERE</span> <span class="fn">YEAR</span>(e.date_saisie) = ${AN}<br>
) <span class="kw">AS</span> sub;
</div>
<table class="ex-table">
<tr><th>Total exigences</th><th>Evaluees (Applicable + evaluation saisie)</th><th>Taux</th></tr>
<tr><td>13</td><td>8</td><td style="font-weight:700;color:#03224c;">8 / 13 x 100 = 62%</td></tr>
</table>
<h6 class="mt-3">2. % Realisation PAC LCA</h6>
<div class="formula-box">
<span class="cm">-- Meme logique que plan_amelioration_smq.php</span><br>
<span class="cm">-- MySQL : les alias ne peuvent pas etre references dans le meme SELECT</span><br>
<span class="cm">-- ATTENTION : les statuts en base ont des accents : 'Terminé', 'Clôturé'</span><br>
<span class="kw">SELECT</span><br>
&nbsp;&nbsp;sub.identifiees,<br>
&nbsp;&nbsp;sub.terminees,<br>
&nbsp;&nbsp;<span class="fn">ROUND</span>(sub.terminees / <span class="fn">NULLIF</span>(sub.identifiees, 0) * 100, 0) <span class="kw">AS</span> pct_real<br>
<span class="kw">FROM</span> (<br>
&nbsp;&nbsp;<span class="kw">SELECT</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="fn">COUNT</span>(*) <span class="kw">AS</span> identifiees,<br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="fn">SUM</span>(statut <span class="kw">IN</span> (<span style="color:#a8ff78;">'Terminé','Clôturé'</span>)) <span class="kw">AS</span> terminees<br>
&nbsp;&nbsp;<span class="kw">FROM</span> plan_amelioration_continu_smq<br>
&nbsp;&nbsp;<span class="kw">WHERE</span> idorigine_source = 8 <span class="cm">-- 8 = LCA</span><br>
&nbsp;&nbsp;<span class="kw">AND</span> <span class="fn">YEAR</span>(date_fin_prevue) = ${AN}<br>
) <span class="kw">AS</span> sub;
</div>
<table class="ex-table">
<tr><th>PAC identifies</th><th>PAC terminees ou cloturees</th><th>% Realisation</th></tr>
<tr><td>3</td><td>1</td><td style="font-weight:700;color:#e67e22;">1 / 3 x 100 = 33%</td></tr>
</table>`},

kpi_conf:{titre:'Taux de Conformite aux Exigences Evaluees (filtre annee)',html:`
<p>Proportion des exigences <strong>Applicables evaluees</strong> classees Conformes en <strong>${AN}</strong>.</p>
<div class="formula-box">
<span class="cm">-- Requete SQL complete</span><br>
<span class="kw">SELECT</span><br>
&nbsp;&nbsp;sub.conformes,<br>
&nbsp;&nbsp;sub.evaluees_applicables,<br>
&nbsp;&nbsp;<span class="fn">ROUND</span>(sub.conformes / <span class="fn">NULLIF</span>(sub.evaluees_applicables, 0) * 100, 1) <span class="kw">AS</span> pct_conf<br>
<span class="kw">FROM</span> (<br>
&nbsp;&nbsp;<span class="kw">SELECT</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="fn">SUM</span>(evaluation = <span style="color:#a8ff78;">'Conforme'</span>) <span class="kw">AS</span> conformes,<br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="fn">SUM</span>(applicabilite = <span style="color:#a8ff78;">'Applicable'</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<span class="kw">AND</span> evaluation <span class="kw">IS NOT NULL</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<span class="kw">AND</span> evaluation != <span style="color:#a8ff78;">''</span>) <span class="kw">AS</span> evaluees_applicables<br>
&nbsp;&nbsp;<span class="kw">FROM</span> lca_evaluation e<br>
&nbsp;&nbsp;<span class="kw">WHERE</span> <span class="fn">YEAR</span>(e.date_saisie) = ${AN}<br>
) <span class="kw">AS</span> sub;
</div>
<p><strong>Exemple fictif :</strong></p>
<table class="ex-table">
<tr><th>Exigence</th><th>Applicabilite</th><th>Evaluation</th><th>Compte dans denominateur ?</th><th>Compte dans numerateur ?</th></tr>
<tr><td>Art.144</td><td>Applicable</td><td style="color:#28a745;">Conforme</td><td>OUI</td><td>OUI</td></tr>
<tr><td>Art.195</td><td>Applicable</td><td style="color:#28a745;">Conforme</td><td>OUI</td><td>OUI</td></tr>
<tr><td>Art.202</td><td>Non applicable</td><td>-</td><td style="color:#c0392b;">NON (exclue)</td><td>NON</td></tr>
<tr><td>Art.236</td><td>Applicable</td><td style="color:#c0392b;">Non conforme</td><td>OUI</td><td>NON</td></tr>
<tr><td>Art.263</td><td>Information generale</td><td>-</td><td style="color:#c0392b;">NON (exclue)</td><td>NON</td></tr>
</table>
<div class="result-box"><i class="fas fa-check-circle text-success mr-1"></i><strong>Conformes = 2 | Evaluees applicables = 3</strong><br>
Taux = 2 / 3 x 100 = <strong>66.7%</strong><br>
<em>Seuils : vert >= 80% | orange 50-79% | rouge < 50%</em></div>`},

kpi_evol_an:{titre:'Evolution de la Conformite Annuelle',html:`
<p>Taux de conformite recalcule pour chaque annee disponible. Tableau de bord sur plusieurs exercices.</p>
<div class="formula-box">
<span class="cm">-- Requete SQL pour une annee N (remplacer N par l'annee)</span><br>
<span class="kw">SELECT</span><br>
&nbsp;&nbsp;N <span class="kw">AS</span> annee,<br>
&nbsp;&nbsp;<span class="fn">ROUND</span>(<br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="fn">SUM</span>(evaluation = <span style="color:#a8ff78;">'Conforme'</span>)<br>
&nbsp;&nbsp;&nbsp;&nbsp;/ <span class="fn">NULLIF</span>(<br>
&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<span class="fn">SUM</span>(applicabilite = <span style="color:#a8ff78;">'Applicable'</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<span class="kw">AND</span> evaluation <span class="kw">IS NOT NULL</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<span class="kw">AND</span> evaluation != <span style="color:#a8ff78;">''</span>), 0<br>
&nbsp;&nbsp;&nbsp;&nbsp;) * 100, 0<br>
&nbsp;&nbsp;) <span class="kw">AS</span> taux_pct<br>
<span class="kw">FROM</span> lca_evaluation<br>
<span class="kw">WHERE</span> <span class="fn">YEAR</span>(date_saisie) = N;
</div>
<p><strong>Exemple fictif sur 3 ans :</strong></p>
<table class="ex-table">
<tr><th>Annee</th><th>Conformes</th><th>Evaluees applicables</th><th>Taux</th><th>Couleur</th></tr>
<tr><td>2022</td><td>4</td><td>6</td><td style="color:#e67e22;font-weight:700;">67%</td><td style="color:#e67e22;">Orange (50-79%)</td></tr>
<tr><td>2023</td><td>7</td><td>10</td><td style="color:#28a745;font-weight:700;">70%</td><td style="color:#28a745;">Vert (>= 80%)</td></tr>
<tr><td>2024</td><td>5</td><td>8</td><td style="color:#28a745;font-weight:700;">63%</td><td style="color:#e67e22;">Orange</td></tr>
</table>
<div class="warn-box">NULLIF(denom, 0) evite la division par zero si aucune evaluation n'a ete saisie cette annee.</div>`},

kpi_by_type:{titre:'Exigences par Type de Texte (filtre annee)',html:`
<p>Graphe en barres empilees montrant la repartition des exigences selon le type de texte en <strong>${AN}</strong>.</p>
<div class="formula-box">
<span class="cm">-- Requete SQL complete</span><br>
<span class="kw">SELECT</span><br>
&nbsp;&nbsp;<span class="fn">COALESCE</span>(tt.libelle, <span style="color:#a8ff78;">'Non defini'</span>) <span class="kw">AS</span> type_texte,<br>
&nbsp;&nbsp;<span class="fn">SUM</span>(e.applicabilite = <span style="color:#a8ff78;">'Applicable'</span>) <span class="kw">AS</span> applicables,<br>
&nbsp;&nbsp;<span class="fn">SUM</span>(e.applicabilite = <span style="color:#a8ff78;">'Non applicable'</span>) <span class="kw">AS</span> non_appl,<br>
&nbsp;&nbsp;<span class="fn">SUM</span>(e.applicabilite = <span style="color:#a8ff78;">'Applicable'</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="kw">AND</span> e.evaluation = <span style="color:#a8ff78;">'Conforme'</span>) <span class="kw">AS</span> conformes,<br>
&nbsp;&nbsp;<span class="fn">SUM</span>(e.applicabilite = <span style="color:#a8ff78;">'Applicable'</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="kw">AND</span> e.evaluation = <span style="color:#a8ff78;">'Non conforme'</span>) <span class="kw">AS</span> nc,<br>
&nbsp;&nbsp;<span class="fn">SUM</span>(e.evaluation <span class="kw">IS NULL</span> <span class="kw">OR</span> e.evaluation = <span style="color:#a8ff78;">''</span>) <span class="kw">AS</span> non_eval<br>
<span class="kw">FROM</span> lca_evaluation e<br>
<span class="kw">LEFT JOIN</span> lca_textes t <span class="kw">ON</span> t.id = e.texte_id<br>
<span class="kw">LEFT JOIN</span> lca_type_texte tt <span class="kw">ON</span> tt.id = t.type_id<br>
<span class="kw">WHERE</span> <span class="fn">YEAR</span>(e.date_saisie) = ${AN}<br>
<span class="kw">GROUP BY</span> tt.libelle<br>
<span class="kw">ORDER BY</span> <span class="fn">COUNT</span>(*) <span class="kw">DESC</span>;
</div>
<table class="ex-table">
<tr><th>Type</th><th>Applicable</th><th>Non appl.</th><th>Conforme</th><th>NC</th><th>Non eval.</th></tr>
<tr><td>Loi</td><td>5</td><td>3</td><td style="color:#28a745;">4</td><td style="color:#c0392b;">1</td><td>2</td></tr>
<tr><td>Decret</td><td>3</td><td>1</td><td style="color:#28a745;">1</td><td style="color:#c0392b;">2</td><td>0</td></tr>
<tr><td>Arrete</td><td>1</td><td>0</td><td style="color:#28a745;">0</td><td style="color:#c0392b;">1</td><td>0</td></tr>
</table>`},

kpi_nc_texte:{titre:'% NC par Texte Reglementaire (filtre annee)',html:`
<p>Donut montrant la part de chaque texte dans le total des Non Conformites en <strong>${AN}</strong>.</p>
<div class="formula-box">
<span class="cm">-- Requete SQL complete</span><br>
<span class="kw">SELECT</span><br>
&nbsp;&nbsp;t.titre,<br>
&nbsp;&nbsp;<span class="fn">SUM</span>(e.evaluation = <span style="color:#a8ff78;">'Non conforme'</span>) <span class="kw">AS</span> nb_nc<br>
<span class="kw">FROM</span> lca_evaluation e<br>
<span class="kw">JOIN</span> lca_textes t <span class="kw">ON</span> t.id = e.texte_id<br>
<span class="kw">WHERE</span> e.evaluation = <span style="color:#a8ff78;">'Non conforme'</span><br>
<span class="kw">AND</span> <span class="fn">YEAR</span>(e.date_saisie) = ${AN}<br>
<span class="kw">GROUP BY</span> t.id<br>
<span class="kw">ORDER BY</span> nb_nc <span class="kw">DESC</span>;
</div>
<p><strong>Exemple fictif - calcul du % :</strong></p>
<table class="ex-table">
<tr><th>Texte</th><th>NC</th><th>% = NC / Total NC * 100</th></tr>
<tr><td>Code du Travail</td><td>5</td><td style="font-weight:700;color:#c0392b;">5/9 = 56%</td></tr>
<tr><td>Code des Marches Publics</td><td>2</td><td style="font-weight:700;color:#e67e22;">2/9 = 22%</td></tr>
<tr><td>Code de l'Aviation Civile</td><td>2</td><td style="font-weight:700;color:#e67e22;">2/9 = 22%</td></tr>
<tr style="font-weight:700;background:#f8d7da;"><td>TOTAL</td><td>9</td><td>100%</td></tr>
</table>`},

kpi_evol_mois:{titre:'Evolution Conformite par Mois (filtre annee)',html:`
<p>Taux de conformite mois par mois pour <strong>${AN}</strong>. Permet de voir les periodes actives d'evaluation.</p>
<div class="formula-box">
<span class="cm">-- Requete SQL pour un mois M (ex: M=10 = octobre)</span><br>
<span class="kw">SELECT</span><br>
&nbsp;&nbsp;<span class="fn">ROUND</span>(<br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="fn">SUM</span>(evaluation = <span style="color:#a8ff78;">'Conforme'</span>)<br>
&nbsp;&nbsp;&nbsp;&nbsp;/ <span class="fn">NULLIF</span>(<span class="fn">SUM</span>(applicabilite = <span style="color:#a8ff78;">'Applicable'</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<span class="kw">AND</span> evaluation <span class="kw">IS NOT NULL</span><br>
&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<span class="kw">AND</span> evaluation != <span style="color:#a8ff78;">''</span>), 0) * 100, 0<br>
&nbsp;&nbsp;) <span class="kw">AS</span> taux_mois<br>
<span class="kw">FROM</span> lca_evaluation<br>
<span class="kw">WHERE</span> <span class="fn">YEAR</span>(date_saisie) = ${AN}<br>
<span class="kw">AND</span> <span class="fn">MONTH</span>(date_saisie) = 10; <span class="cm">-- octobre</span>
</div>
<table class="ex-table">
<tr><th>Mois</th><th>Conformes</th><th>Evaluees appl.</th><th>Taux du mois</th></tr>
<tr><td>Janvier</td><td>0</td><td>0</td><td style="color:#aaa;">0% (pas d'eval.)</td></tr>
<tr><td>Octobre</td><td>5</td><td>6</td><td style="color:#28a745;font-weight:700;">83%</td></tr>
<tr><td>Novembre</td><td>2</td><td>4</td><td style="color:#e67e22;font-weight:700;">50%</td></tr>
</table>
<div class="warn-box">Un mois a 0% = aucune evaluation saisie ce mois-la (pas une non-conformite).</div>`},

kpi_pac_evol:{titre:'Evolution Mise en Oeuvre des Actions PAC LCA (filtre annee)',html:`
<p>% d'actions PAC (issues des NC LCA) terminees mois par mois en <strong>${AN}</strong>. Logique identique a <em>plan_amelioration_smq.php</em>.</p>
<div class="formula-box">
<span class="cm">-- Requete SQL pour un mois M</span><br>
<span class="kw">SELECT</span><br>
&nbsp;&nbsp;<span class="fn">ROUND</span>(<br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="fn">SUM</span>(statut <span class="kw">IN</span> (<span style="color:#a8ff78;">'Termine','Cloture'</span>))<br>
&nbsp;&nbsp;&nbsp;&nbsp;/ <span class="fn">NULLIF</span>(<span class="fn">COUNT</span>(*), 0) * 100, 0<br>
&nbsp;&nbsp;) <span class="kw">AS</span> pct_realisation<br>
<span class="kw">FROM</span> plan_amelioration_continu_smq<br>
<span class="kw">WHERE</span> idorigine_source = 8<br>
<span class="kw">AND</span> <span class="fn">YEAR</span>(date_fin_prevue) = ${AN}<br>
<span class="kw">AND</span> <span class="fn">MONTH</span>(date_fin_prevue) = M;
</div>
<table class="ex-table">
<tr><th>Mois echeance</th><th>PAC dus</th><th>Termines/Clotures</th><th>% Realisation</th></tr>
<tr><td>Mars ${AN}</td><td>3</td><td>1</td><td style="color:#c0392b;font-weight:700;">33%</td></tr>
<tr><td>Juin ${AN}</td><td>2</td><td>2</td><td style="color:#28a745;font-weight:700;">100%</td></tr>
<tr><td>Septembre ${AN}</td><td>1</td><td>0</td><td style="color:#c0392b;font-weight:700;">0%</td></tr>
</table>`},

kpi_pac_bars:{titre:'Bilan Complet des Actions PAC LCA (filtre annee)',html:`
<p>Vue synthetique de toutes les actions PAC issues du module LCA (idorigine_source=8) pour <strong>${AN}</strong>.</p>
<div class="formula-box">
<span class="cm">-- Requete SQL complete</span><br>
<span class="kw">SELECT</span><br>
<span class="cm">-- ATTENTION : les statuts ont des accents dans la BDD</span><br>
&nbsp;&nbsp;<span class="fn">COUNT</span>(*) <span class="kw">AS</span> identifiees,<br>
&nbsp;&nbsp;<span class="fn">SUM</span>(statut <span class="kw">NOT IN</span> (<span style="color:#a8ff78;">'Terminé','Clôturé','Annulé'</span>)) <span class="kw">AS</span> planifiees,<br>
&nbsp;&nbsp;<span class="fn">SUM</span>(statut <span class="kw">IN</span> (<span style="color:#a8ff78;">'Terminé','Clôturé'</span>)) <span class="kw">AS</span> terminees,<br>
&nbsp;&nbsp;<span class="fn">SUM</span>(statut <span class="kw">NOT IN</span> (<span style="color:#a8ff78;">'Terminé','Clôturé','Annulé'</span>)<br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="kw">AND</span> date_fin_prevue &lt; <span class="fn">CURDATE</span>()<br>
&nbsp;&nbsp;&nbsp;&nbsp;<span class="kw">AND</span> date_fin_prevue <span class="kw">IS NOT NULL</span>) <span class="kw">AS</span> en_retard,<br>
&nbsp;&nbsp;<span class="fn">SUM</span>(statut = <span style="color:#a8ff78;">'Clôturé'</span>) <span class="kw">AS</span> cloturees,<br>
&nbsp;&nbsp;<span class="fn">SUM</span>(statut = <span style="color:#a8ff78;">'Annulé'</span>) <span class="kw">AS</span> abandonnees<br>
<span class="kw">FROM</span> plan_amelioration_continu_smq<br>
<span class="kw">WHERE</span> idorigine_source = 8<br>
<span class="kw">AND</span> <span class="fn">YEAR</span>(date_fin_prevue) = ${AN};
</div>
<table class="ex-table">
<tr><th>Indicateur</th><th>Valeur fictive</th><th>Interpretation</th></tr>
<tr><td style="color:#1a5276;font-weight:700;">Identifiees</td><td>6</td><td>6 PAC crees suite aux NC LCA</td></tr>
<tr><td style="color:#e67e22;font-weight:700;">Planifiees</td><td>4</td><td>4 PAC en cours (pas encore clotures)</td></tr>
<tr><td style="color:#28a745;font-weight:700;">Terminees</td><td>2</td><td>2 PAC resolus</td></tr>
<tr><td style="color:#c0392b;font-weight:700;">En retard</td><td>1</td><td>1 PAC dont l'echeance est depassee</td></tr>
<tr><td style="color:#03224c;font-weight:700;">Cloturees</td><td>2</td><td>2 PAC formellement clotured</td></tr>
<tr><td style="color:#7f8c8d;font-weight:700;">Abandonnees</td><td>0</td><td>Aucun PAC annule</td></tr>
</table>
<div class="result-box">% Realisation = Terminees / Identifiees = 2/6 x 100 = <strong>33%</strong></div>`}
};

function showInfo(key){
  const info=infos[key];
  if(!info) return;
  document.getElementById('infoTitle').textContent=info.titre;
  document.getElementById('infoBody').innerHTML=info.html;
  $('#modalInfo').modal('show');
}
</script>
</body></html>