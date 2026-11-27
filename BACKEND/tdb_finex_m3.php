<?php
/**
 * tdb_finex_m3.php
 * -----------------------------------------------------------------------------
 * Tableau de bord du processus M3 « Gerer le budget et la finance ».
 *
 * Le suivi budgetaire est saisi et gere dans FINEX. QLOG et FINEX partagent la
 * meme base (siganac) : QLOG lit directement les tables FINEX en consultation et
 * reproduit la synthese financiere (cartes, graphiques), puis presente les trois
 * taux d'execution dans le meme tableau que les autres processus, en cumul
 * trimestriel, avec l'historique des analyses de contre-performances.
 *
 * Inclus par tableaux_bord_processus.php quand le processus selectionne est M3
 * (idprocessus = 3). Reutilise du parent : $pdo, $annee, $proc, $analyses,
 * $mois, $peutGerer, et les fonctions tdb_fmt / tdb_fmt_cible / tdb_couleurs_appreciation.
 *
 * Securite (OWASP) : requetes preparees, sortie echappee, aucune ecriture sur
 * les tables FINEX, lien FINEX en constante, acces filtre par l'habilitation du
 * parent. Les indicateurs FINEX sont enregistres (source = 'finex') pour relier
 * les analyses, sans ouvrir de saisie de valeurs.
 */

$FX_URL_DASHBOARD = getenv('FINEX_URL_DASHBOARD') ?: 'http://127.0.0.1/FINEX/dashboard';
$M3_IDPROC = 3;

// finex_m3_synthese() est definie dans tdb_commun.php (reutilisee par la vue
// des performances globales).

$S   = finex_m3_synthese($pdo, (int)$annee);          // annee courante
$S1  = finex_m3_synthese($pdo, (int)$annee - 1);      // annee precedente (resultat N-1)

$fxM = function ($v): string {
    if ($v === null) return '-';
    return number_format((float)$v, 0, ',', ' ') . ' FCFA';
};
$bLabel = $S['isRect'] ? 'Budget rectifié' : 'Budget voté';

// Appreciation budgetaire (resultat en fraction) : J conforme, K a surveiller, L depasse.
$apprBudget = function (?float $res): ?string {
    if ($res === null) return null;
    if ($res <= 0.95) return 'J';
    if ($res <= 1.00) return 'K';
    return 'L';
};

// Pseudo-indicateur pour reutiliser tdb_fmt / tdb_fmt_cible (pourcentage, plafond 95 %).
$indFmt = ['format_pourcent' => 1, 'unite' => '', 'cible' => 0.95, 'sens' => 'decroissant'];

// Construction des trois lignes d'indicateurs (valeurs en fraction).
$f = fn($pctVal) => ($pctVal === null) ? null : (float)$pctVal / 100.0;
$lignesM3 = [];
$mapResN  = ['dep' => $S['tauxDep'],  'rec' => $S['tauxRec'],  'glob' => $S['tauxGlobal']];
$mapResN1 = ['dep' => $S1['tauxDep'], 'rec' => $S1['tauxRec'], 'glob' => $S1['tauxGlobal']];
$mapTrim  = ['dep' => $S['trimTxDep'], 'rec' => $S['trimTxRec'], 'glob' => $S['trimTxGlob']];
$defLib   = ['dep' => "Taux d'exécution des dépenses", 'rec' => "Taux d'exécution des recettes", 'glob' => "Taux d'exécution global"];
$defSous  = ['dep' => 'dépenses cumulées / budget', 'rec' => 'recettes cumulées / budget', 'glob' => 'moyenne dépenses et recettes'];
foreach (['dep', 'rec', 'glob'] as $code) {
    $resN  = $S['exercice']  ? $f($mapResN[$code])  : null;
    $resN1 = $S1['exercice'] ? $f($mapResN1[$code]) : null;
    $periodes = [];
    for ($i = 0; $i < 4; $i++) {
        $periodes[] = ['label' => 'T' . ($i + 1) . ' ' . (int)$annee, 'valeur' => $S['exercice'] ? $f($mapTrim[$code][$i]) : null];
    }
    $lignesM3[] = [
        'libelle' => $defLib[$code], 'sous' => $defSous[$code],
        'periodes' => $periodes, 'resN' => $resN, 'resN1' => $resN1, 'appr' => $apprBudget($resN),
    ];
}
// Libelles des trois indicateurs pour la proposition d'analyse (aucun id : M3 vient de FINEX).
$m3IndicsJs = array_map(fn($c) => ['libelle' => $defLib[$c]], ['dep', 'rec', 'glob']);

// Donnees graphiques.
$m3js = [
    'annee' => (int)$annee, 'budgetBase' => $S['isRect'] ? 'budget rectifié' : 'budget voté',
    'trim'  => ['txDep' => $S['trimTxDep'], 'txRec' => $S['trimTxRec'], 'txGlob' => $S['trimTxGlob'], 'dep' => $S['trimDep'], 'rec' => $S['trimRec']],
    'synth' => ['txDep' => $S['tauxDep'], 'txRec' => $S['tauxRec'], 'dep' => $S['depenses'], 'rec' => $S['recettes']],
    'mois'  => ['txDep' => $S['moisTxDep'], 'txRec' => $S['moisTxRec'], 'dep' => $S['moisDep'], 'rec' => $S['moisRec'], 'solde' => $S['moisSolde']],
];
?>

<style>
.m3-stat{border-radius:14px;padding:16px 18px;color:#fff;position:relative;overflow:hidden;min-height:104px;box-shadow:0 6px 18px rgba(0,0,0,.08);}
.m3-stat .ic{position:absolute;right:14px;top:12px;font-size:30px;opacity:.28;}
.m3-stat .lab{font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.4px;opacity:.95;}
.m3-stat .val{font-size:1.32rem;font-weight:800;margin-top:4px;line-height:1.1;word-break:break-word;}
.m3-stat .sub{margin-top:5px;font-size:.72rem;font-weight:600;opacity:.92;}
.m3-blue{background:linear-gradient(135deg,#03224c,#1e4a8e);}
.m3-green{background:linear-gradient(135deg,#1e7e34,#28a745);}
.m3-red{background:linear-gradient(135deg,#a71d2a,#dc3545);}
.m3-gold{background:linear-gradient(135deg,#9a7d00,#c9a227);}
.m3-card{border:none;border-radius:14px;box-shadow:0 6px 20px rgba(0,0,0,.07);}
.m3-card .m3-head{background:#f4f7fb;border-bottom:1px solid #e3e9f2;padding:10px 14px;font-weight:700;color:var(--anac,#03224c);font-size:13px;}
.m3-interop{border-left:4px solid #1e4a8e;background:#eef3fb;border-radius:10px;padding:12px 16px;font-size:12.5px;color:#243b5a;}
</style>

<!-- Interoperabilite : en tete de la vue M3 -->
<div class="m3-interop mb-3">
  <b>Interopérabilité FINEX, QLOG.</b>
  Pour M3, QLOG n'ouvre aucune saisie : les données sont saisies et gérées dans FINEX, sur la base partagée,
  et affichées ici en consultation. Dépenses égale décaissements plus investissements, recettes égale
  encaissements, cumuls depuis janvier. Le bouton « Ouvrir dans FINEX » mène au détail complet.
</div>

<!-- ======= TABLEAU DE BORD M3 : SYNTHESE FINANCIERE (consultation FINEX) ======= -->
<div class="card card-tdb">
  <div class="hdr-tdb d-flex justify-content-between align-items-center flex-wrap" style="gap:14px;">
    <div class="tdb-meta">
      <div class="it"><div class="lb">Processus</div><div class="vl"><?php echo htmlspecialchars(($proc['codeprocessus'] ?? 'M3') . ' ' . ($proc['nomprocessus'] ?? 'Gérer le budget et la finance'));?></div></div>
      <div class="it"><div class="lb">Sponsor</div><div class="vl"><?php echo tdb_meta($proc['sponsorprocessus'] ?? '');?></div></div>
      <div class="it"><div class="lb">Pilote</div><div class="vl"><?php echo tdb_meta($proc['piloteprocessus'] ?? '');?></div></div>
      <div class="it"><div class="lb">Co-pilote</div><div class="vl"><?php echo tdb_meta($proc['copiloteprocessus'] ?? '');?></div></div>
      <div class="it"><div class="lb">Année</div><div class="vl"><?php echo (int)$annee;?></div></div>
      <?php if ($S['statut'] !== null): ?>
      <div class="it"><div class="lb">Exercice</div><div class="vl"><?php echo htmlspecialchars((string)$S['statut']);?></div></div>
      <?php endif; ?>
    </div>
    <div class="text-right">
      <span class="badge" style="background:#eef2f7;color:#03224c;border:1px solid #cfd8e6;font-size:11px;font-weight:700;padding:6px 10px;">
        <i class="fas fa-lock mr-1"></i>Données FINEX, consultation
      </span>
      <div class="mt-2">
        <a href="<?php echo htmlspecialchars($FX_URL_DASHBOARD);?>" target="_blank" rel="noopener noreferrer"
           class="btn btn-sm" style="background:#fff;color:var(--anac);font-weight:700;">
          <i class="fas fa-up-right-from-square mr-1"></i>Ouvrir dans FINEX
        </a>
      </div>
    </div>
  </div>

  <div class="card-body p-3">

    <?php if (!$S['finexOk']): ?>
      <div class="alert alert-warning mb-0">
        <i class="fas fa-triangle-exclamation mr-1"></i>
        Les tables budgétaires FINEX sont introuvables dans la base. Vérifiez que FINEX est installé sur la même base.
      </div>
    <?php elseif (!$S['exercice']): ?>
      <div class="alert alert-info mb-0">
        <i class="fas fa-circle-info mr-1"></i>
        Aucun exercice budgétaire FINEX n'est défini pour <?php echo (int)$annee;?>. Choisissez une autre année ou créez l'exercice dans FINEX.
      </div>
    <?php else: ?>

    <!-- Cartes de synthese -->
    <div class="row">
      <div class="col-6 col-xl mb-3">
        <div class="m3-stat m3-blue"><i class="fas fa-book ic"></i>
          <div class="lab"><?php echo htmlspecialchars($bLabel);?></div>
          <div class="val"><?php echo htmlspecialchars($fxM($S['budget']));?></div>
          <div class="sub"><?php echo $S['isRect'] ? ('Voté : ' . htmlspecialchars($fxM($S['budgetVote']))) : 'Référence d\'exécution';?></div>
        </div>
      </div>
      <div class="col-6 col-xl mb-3">
        <div class="m3-stat m3-green"><i class="fas fa-arrow-down ic"></i>
          <div class="lab">Encaissements</div>
          <div class="val"><?php echo htmlspecialchars($fxM($S['recettes']));?></div>
          <div class="sub">Taux d'exécution <?php echo number_format($S['tauxRec'], 1, ',', ' ');?> %</div>
        </div>
      </div>
      <div class="col-6 col-xl mb-3">
        <div class="m3-stat m3-red"><i class="fas fa-arrow-up ic"></i>
          <div class="lab">Dépenses totales</div>
          <div class="val"><?php echo htmlspecialchars($fxM($S['depenses']));?></div>
          <div class="sub">Charges + investissements, <?php echo number_format($S['tauxDep'], 1, ',', ' ');?> %</div>
        </div>
      </div>
      <div class="col-6 col-xl mb-3">
        <div class="m3-stat m3-gold"><i class="fas fa-gauge ic"></i>
          <div class="lab">Taux d'exécution global</div>
          <div class="val"><?php echo number_format($S['tauxGlobal'], 1, ',', ' ');?> %</div>
          <div class="sub">Moyenne dépenses / recettes</div>
        </div>
      </div>
      <div class="col-6 col-xl mb-3">
        <div class="m3-stat <?php echo ($S['solde'] >= 0) ? 'm3-green' : 'm3-red';?>"><i class="fas fa-scale-balanced ic"></i>
          <div class="lab">Solde</div>
          <div class="val"><?php echo htmlspecialchars($fxM($S['solde']));?></div>
          <div class="sub"><?php echo ($S['solde'] >= 0) ? 'Excédent (encaiss. &ge; décaiss.)' : 'Déficit (décaiss. &gt; encaiss.)';?></div>
        </div>
      </div>
    </div>

    <!-- Graphiques -->
    <div class="row">
      <div class="col-lg-7 mb-3">
        <div class="card m3-card h-100">
          <div class="m3-head"><i class="fas fa-chart-column mr-1"></i>Taux d'exécution par trimestre (cumulé)</div>
          <div class="card-body"><div style="position:relative;height:280px;"><canvas id="m3Trim"></canvas></div></div>
        </div>
      </div>
      <div class="col-lg-5 mb-3">
        <div class="card m3-card h-100">
          <div class="m3-head"><i class="fas fa-gauge-high mr-1"></i>Exécution vs <?php echo htmlspecialchars($m3js['budgetBase']);?></div>
          <div class="card-body"><div style="position:relative;height:280px;"><canvas id="m3Vs"></canvas></div></div>
        </div>
      </div>
      <div class="col-12 mb-3">
        <div class="card m3-card h-100">
          <div class="m3-head"><i class="fas fa-chart-line mr-1"></i>Taux d'exécution cumulé par mois</div>
          <div class="card-body"><div style="position:relative;height:320px;"><canvas id="m3Mois"></canvas></div></div>
        </div>
      </div>
      <div class="col-12 mb-3">
        <div class="card m3-card h-100">
          <div class="m3-head"><i class="fas fa-plus-minus mr-1"></i>Solde cumulé par mois (excédent / déficit)</div>
          <div class="card-body"><div style="position:relative;height:300px;"><canvas id="m3Solde"></canvas></div></div>
        </div>
      </div>
    </div>

    <!-- Tableau des indicateurs (cumul trimestriel), comme les autres processus -->
    <div class="table-responsive">
      <table class="table table-bordered tbl-tdb mb-0">
        <thead>
          <tr>
            <th>N°</th><th style="text-align:left;">Indicateur</th><th>Freq.</th>
            <?php foreach ($mois as $mn): ?><th><?php echo mb_substr($mn, 0, 3);?></th><?php endforeach; ?>
            <th>Cible</th>
            <th style="background:#6b7a90;">Résultat <?php echo (int)$annee - 1;?></th>
            <th>Résultat <?php echo (int)$annee;?></th>
            <th>Appreciation</th>
            <?php if ($peutGerer): ?><th>Actions</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php $n = 1; foreach ($lignesM3 as $row):
              $ac = tdb_couleurs_appreciation($row['appr']);
          ?>
          <tr>
            <td><?php echo $n++;?></td>
            <td class="lib"><?php echo htmlspecialchars($row['libelle']);?>
              <div class="text-muted" style="font-size:10px;font-weight:400;"><?php echo htmlspecialchars($row['sous']);?></div>
            </td>
            <td><span class="freq-badge">T</span></td>
            <?php foreach ($row['periodes'] as $pr): ?>
            <td class="mois-cell periode-cell" colspan="3">
              <span class="periode-tag"><?php echo htmlspecialchars($pr['label']);?></span>
              <?php echo tdb_fmt($pr['valeur'], $indFmt);?>
            </td>
            <?php endforeach; ?>
            <td><?php echo tdb_fmt_cible($indFmt);?></td>
            <td class="res-cell" style="color:#6c757d;"><?php echo tdb_fmt($row['resN1'], $indFmt);?></td>
            <td class="res-cell">
              <?php
                echo tdb_fmt($row['resN'], $indFmt);
                if ($row['resN'] !== null && $row['resN1'] !== null && (float)$row['resN'] != (float)$row['resN1']) {
                    $hausse = (float)$row['resN'] > (float)$row['resN1'];
                    // Indicateur plafond (decroissant) : une baisse est une amelioration.
                    $bon  = !$hausse;
                    $coul = $bon ? '#28a745' : '#dc3545';
                    $fle  = $hausse ? '&#9650;' : '&#9660;';
                    echo ' <span style="color:' . $coul . ';font-size:11px;" title="Comparaison avec ' . ((int)$annee - 1) . '">' . $fle . '</span>';
                }
              ?>
            </td>
            <td><span class="appr-badge" style="background:<?php echo $ac['bg'];?>;color:<?php echo $ac['fg'];?>;border:1px solid <?php echo $ac['bd'];?>;"><?php echo htmlspecialchars($ac['lib']);?></span></td>
            <?php if ($peutGerer): ?>
            <td style="white-space:nowrap;">
              <button class="btn btn-sm btn-outline-warning" title="Proposer une analyse de contre-performance"
                      onclick="ouvrirAnalyseM3(<?php echo htmlspecialchars(json_encode($row['libelle']), ENT_QUOTES);?>)"><i class="fas fa-triangle-exclamation"></i></button>
            </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="p-2 d-flex flex-wrap" style="gap:14px;font-size:11px;color:#6c757d;">
      <span><span class="appr-badge" style="background:#d4edda;color:#155724;border:1px solid #28a745;">Atteint</span> taux &le; 95 %</span>
      <span><span class="appr-badge" style="background:#fff3cd;color:#856404;border:1px solid #f39c12;">Moyen</span> entre 95 et 100 %</span>
      <span><span class="appr-badge" style="background:#f8d7da;color:#721c24;border:1px solid #dc3545;">Critique</span> au-delà de 100 %</span>
      <span class="ml-auto">Colonnes T1 à T4 cumulées depuis janvier (année à date).</span>
    </div>

    <?php endif; ?>
  </div>
</div>

<script>
/* Analyse de contre-performance pour M3 : les trois taux FINEX (libelles) plus
   les eventuels indicateurs propres a M3 saisis dans QLOG (INDICS). */
window.M3_INDICS = <?php echo json_encode($m3IndicsJs, JSON_UNESCAPED_UNICODE);?>;
function ouvrirAnalyseM3(preLib){
  var o='';
  (window.M3_INDICS||[]).forEach(function(i){ var d=document.createElement('div'); d.textContent=i.libelle;
    o+='<option value="'+d.innerHTML+'" data-lib="'+d.innerHTML+'">'+d.innerHTML+'</option>'; });
  (window.INDICS||[]).forEach(function(i){ o+='<option value="'+i.id+'" data-lib="'+esc(i.libelle)+'">'+esc(i.libelle)+'</option>'; });
  if(!o){ Swal.fire({icon:'info',title:'Aucun indicateur',confirmButtonColor:'#03224c'}); return; }
  $('#anIndic').html(o);
  if(preLib) $('#anIndic').val(preLib);
  $('#anId').val(''); $('#anMois').val(''); $('#anCauses').val(''); $('#anActions').val(''); $('#anDelai').val('');
  $('#modalAnalyse').modal('show');
}

/* Graphiques de synthese FINEX. */
(function(){
  var M3 = <?php echo json_encode($m3js, JSON_UNESCAPED_UNICODE);?>;
  function fFcfa(n){ return new Intl.NumberFormat('fr-FR').format(Math.round(n||0)) + ' FCFA'; }
  function fPct(n){ return (Math.round((n||0)*10)/10).toString().replace('.',',') + ' %'; }
  function compact(n){ n=n||0; var a=Math.abs(n);
    if(a>=1e9) return (n/1e9).toFixed(2).replace('.',',')+' Md';
    if(a>=1e6) return Math.round(n/1e6).toLocaleString('fr-FR')+' M';
    return new Intl.NumberFormat('fr-FR').format(Math.round(n)); }
  // Etiquettes de pourcentage sur chaque barre / point (lisibles sans survol).
  var pctLabels={id:'pctLabels',afterDatasetsDraw:function(chart){
    var ctx=chart.ctx, horiz=chart.options.indexAxis==='y';
    ctx.save(); ctx.font='700 10px sans-serif';
    chart.data.datasets.forEach(function(ds,di){ var meta=chart.getDatasetMeta(di); if(meta.hidden) return;
      meta.data.forEach(function(el,i){ var v=ds.data[i]; if(v==null) return;
        ctx.fillStyle=(ds.type==='line')?(ds.borderColor||'#9a7d00'):(Array.isArray(ds.backgroundColor)?ds.backgroundColor[i]:ds.backgroundColor)||'#333';
        if(horiz){ ctx.textAlign='left'; ctx.textBaseline='middle'; ctx.fillText(fPct(v), el.x+6, el.y); }
        else { ctx.textAlign='center'; ctx.textBaseline='bottom'; ctx.fillText(fPct(v), el.x, el.y-4); }
      });
    });
    ctx.restore();
  }};
  // Etiquettes de montant compact sur le graphique de solde.
  var soldeLabels={id:'soldeLabels',afterDatasetsDraw:function(chart){
    var ctx=chart.ctx, ds=chart.data.datasets[0], meta=chart.getDatasetMeta(0);
    ctx.save(); ctx.font='700 9px sans-serif'; ctx.textAlign='center';
    meta.data.forEach(function(el,i){ var v=ds.data[i]; if(v==null) return;
      ctx.fillStyle=v>=0?'#1E9C4B':'#D32F2F';
      if(v>=0){ ctx.textBaseline='bottom'; ctx.fillText(compact(v), el.x, el.y-4); }
      else { ctx.textBaseline='top'; ctx.fillText(compact(v), el.x, el.y+4); }
    });
    ctx.restore();
  }};
  function draw(){
    if(typeof Chart === 'undefined'){ return setTimeout(draw, 120); }
    if(!document.getElementById('m3Trim')){ return; }
    var mlabs=['Jan','Fév','Mar','Avr','Mai','Juin','Juil','Août','Sep','Oct','Nov','Déc'];
    var trLab=['T1 '+M3.annee,'T2 '+M3.annee,'T3 '+M3.annee,'T4 '+M3.annee];

    new Chart(document.getElementById('m3Trim'),{
      data:{labels:trLab,datasets:[
        {type:'bar',label:'Recettes',data:M3.trim.txRec,backgroundColor:'#1E9C4B',montants:M3.trim.rec,order:2},
        {type:'bar',label:'Dépenses',data:M3.trim.txDep,backgroundColor:'#D32F2F',montants:M3.trim.dep,order:2},
        {type:'line',label:'Global',data:M3.trim.txGlob,borderColor:'#9a7d00',backgroundColor:'#9a7d00',borderWidth:2,tension:.3,pointRadius:4,fill:false,order:1}
      ]},
      options:{responsive:true,maintainAspectRatio:false,layout:{padding:{top:20}},
        plugins:{legend:{position:'bottom'},tooltip:{callbacks:{label:function(c){
          if(c.dataset.type==='line') return 'Global : '+fPct(c.raw);
          var m=(c.dataset.montants||[])[c.dataIndex]||0; return c.dataset.label+' : '+fPct(c.raw)+'  ('+fFcfa(m)+')';}}}},
        scales:{y:{beginAtZero:true,ticks:{callback:function(v){return v+' %';}}}}},
      plugins:[pctLabels]
    });
    new Chart(document.getElementById('m3Vs'),{
      type:'bar',
      data:{labels:['Recettes','Dépenses'],datasets:[
        {label:'Taux',data:[M3.synth.txRec,M3.synth.txDep],backgroundColor:['#1E9C4B','#D32F2F'],montants:[M3.synth.rec,M3.synth.dep],borderRadius:6,barThickness:34}
      ]},
      options:{indexAxis:'y',responsive:true,maintainAspectRatio:false,layout:{padding:{right:52}},
        plugins:{legend:{display:false},tooltip:{callbacks:{label:function(c){
          var m=(c.dataset.montants||[])[c.dataIndex]||0; return fPct(c.raw)+' du budget  ('+fFcfa(m)+')';}}}},
        scales:{x:{beginAtZero:true,max:100,ticks:{callback:function(v){return v+' %';}}}}},
      plugins:[pctLabels]
    });
    new Chart(document.getElementById('m3Mois'),{
      type:'line',
      data:{labels:mlabs,datasets:[
        {label:'Dépenses',data:M3.mois.txDep,borderColor:'#D32F2F',backgroundColor:'rgba(211,47,47,.08)',tension:.3,pointRadius:3,fill:true,montants:M3.mois.dep},
        {label:'Recettes',data:M3.mois.txRec,borderColor:'#1E9C4B',backgroundColor:'rgba(30,156,75,.08)',tension:.3,pointRadius:3,fill:true,montants:M3.mois.rec}
      ]},
      options:{responsive:true,maintainAspectRatio:false,layout:{padding:{top:22}},
        plugins:{legend:{position:'bottom'},tooltip:{callbacks:{label:function(c){
          var m=(c.dataset.montants||[])[c.dataIndex]||0; return c.dataset.label+' : '+fPct(c.raw)+'  ('+fFcfa(m)+')';}}}},
        scales:{y:{beginAtZero:true,ticks:{callback:function(v){return v+' %';}}}}},
      plugins:[pctLabels]
    });
    var sv=M3.mois.solde||[];
    new Chart(document.getElementById('m3Solde'),{
      type:'bar',
      data:{labels:mlabs,datasets:[
        {label:'Solde',data:sv,backgroundColor:sv.map(function(v){return v>=0?'rgba(30,156,75,.85)':'rgba(211,47,47,.85)';}),
         borderColor:sv.map(function(v){return v>=0?'#1E9C4B':'#D32F2F';}),borderWidth:1,borderRadius:4}
      ]},
      options:{responsive:true,maintainAspectRatio:false,layout:{padding:{top:20,bottom:14}},
        plugins:{legend:{display:false},tooltip:{callbacks:{label:function(c){
          var v=c.raw||0; return (v>=0?'Excédent : ':'Déficit : ')+fFcfa(v);}}}},
        scales:{y:{ticks:{callback:function(v){return compact(v);}}}}},
      plugins:[soldeLabels]
    });
  }
  if(document.readyState==='complete'){ draw(); } else { window.addEventListener('load', draw); }
})();
</script>