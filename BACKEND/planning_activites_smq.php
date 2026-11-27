<?php
/**
 * ═══════════════════════════════════════════════════════════════════════
 * MODULE : PLANNING DES ACTIVITES DU SMQ  (Agenda générique SMQ)
 * ANAC GABON - SIGANAC / QLOG
 *
 * Rôles :
 *   - Admin / codeserv=8 (Cellule Qualité) : PLANIFIE les activités
 *       (par processus OU service, pour une année), coche les semaines.
 *   - Pilote / autres : définissent la DATE de réalisation (dans la semaine
 *       planifiée), reçoivent l'alerte J-7, passent Planifié -> Réalisé.
 *
 * Sécurité OWASP :
 *   A01 Access Control : $isAdmin requis pour planifier ; contrôles serveur.
 *   A03 Injection      : PDO + requêtes préparées partout.
 *   A05 Config         : htmlspecialchars sur toutes les sorties.
 *   Tables : activite_smq, planning_activite_smq (suffixe _smq).
 * ═══════════════════════════════════════════════════════════════════════
 */
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

$userProfile = $_SESSION['profil']    ?? '';
$codeserv    = $_SESSION['codeserv']  ?? '';
$codedirec   = $_SESSION['codedirec'] ?? '';
$numat       = $_SESSION['numat']     ?? '';

$isAdmin      = ($userProfile === 'Administrateur' || $codeserv == 8);
$isConsultant = ($userProfile === 'Consultant');
$isPowerUser  = ($userProfile === 'Utilisateur_Power');

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

$annee = !empty($_GET['annee']) ? (int)$_GET['annee'] : (int)date('Y');
// Vue : 'bi' = graphiques seuls | 'agenda'/'planif'/défaut = KPI + agenda + filtres
$vue = $_GET['vue'] ?? 'agenda';
$vueBI    = ($vue === 'bi');
$vuePlanif= ($vue === 'planif' || $vue === 'agenda' || $vue === '');

// ── Référentiels ────────────────────────────────────────────────────────
$activites = $pdo->query("SELECT idactivite, libelle, code_activite FROM activite_smq WHERE actif=1 ORDER BY idactivite")->fetchAll(PDO::FETCH_ASSOC);

// Processus selon profil
if ($isAdmin) {
    $processus = $pdo->query("SELECT p.idprocessus, p.nomprocessus, p.codeprocessus, p.codeserv,
                                     p.piloteprocessus, p.email_pilote, s.libserv, s.abrevserv
                              FROM processus_smq p
                              LEFT JOIN service_anac s ON s.codeserv=p.codeserv
                              ORDER BY p.codeprocessus")->fetchAll(PDO::FETCH_ASSOC);
    $services = $pdo->query("SELECT codeserv, libserv, abrevserv FROM service_anac WHERE codeserv!=1 ORDER BY libserv")->fetchAll(PDO::FETCH_ASSOC);
} elseif ($isConsultant) {
    $st=$pdo->prepare("SELECT p.idprocessus, p.nomprocessus, p.codeprocessus, p.codeserv,
                              p.piloteprocessus, p.email_pilote, s.libserv, s.abrevserv
                       FROM processus_smq p LEFT JOIN service_anac s ON s.codeserv=p.codeserv
                       WHERE s.codedirec=? ORDER BY p.codeprocessus");
    $st->execute([$codedirec]); $processus=$st->fetchAll(PDO::FETCH_ASSOC);
    $ss=$pdo->prepare("SELECT codeserv, libserv, abrevserv FROM service_anac WHERE codedirec=? AND codeserv!=1 ORDER BY libserv");
    $ss->execute([$codedirec]); $services=$ss->fetchAll(PDO::FETCH_ASSOC);
} else {
    $st=$pdo->prepare("SELECT p.idprocessus, p.nomprocessus, p.codeprocessus, p.codeserv,
                              p.piloteprocessus, p.email_pilote, s.libserv, s.abrevserv
                       FROM processus_smq p LEFT JOIN service_anac s ON s.codeserv=p.codeserv
                       WHERE p.codeserv=? ORDER BY p.codeprocessus");
    $st->execute([$codeserv]); $processus=$st->fetchAll(PDO::FETCH_ASSOC);
    $ss=$pdo->prepare("SELECT codeserv, libserv, abrevserv FROM service_anac WHERE codeserv=? ORDER BY libserv");
    $ss->execute([$codeserv]); $services=$ss->fetchAll(PDO::FETCH_ASSOC);
}

// ── Mois / semaines (charte Agenda SMQ) ──────────────────────────────────
// Répartition standard : chaque mois couvre ~4-5 semaines ISO
$moisNoms = [1=>'Janvier',2=>'Février',3=>'Mars',4=>'Avril',5=>'Mai',6=>'Juin',
             7=>'Juillet',8=>'Août',9=>'Septembre',10=>'Octobre',11=>'Novembre',12=>'Décembre'];
// Mapping semaine -> mois (approximatif ISO, comme dans l'agenda source)
function semaineToMois($s) {
    // 52 semaines réparties sur 12 mois
    $bornes = [1=>[1,4],2=>[5,8],3=>[9,13],4=>[14,17],5=>[18,22],6=>[23,26],
               7=>[27,30],8=>[31,35],9=>[36,39],10=>[40,43],11=>[44,48],12=>[49,52]];
    foreach ($bornes as $m=>$b) { if ($s>=$b[0] && $s<=$b[1]) return $m; }
    return 12;
}
function moisToSemaines($m) {
    $bornes = [1=>[1,4],2=>[5,8],3=>[9,13],4=>[14,17],5=>[18,22],6=>[23,26],
               7=>[27,30],8=>[31,35],9=>[36,39],10=>[40,43],11=>[44,48],12=>[49,52]];
    $r=[]; for($s=$bornes[$m][0];$s<=$bornes[$m][1];$s++) $r[]=$s; return $r;
}

// ── Filtres BI (impactent tous les visuels) : depuis GET ─────────────────
$fType   = in_array($_GET['ftype'] ?? '', ['processus','service'], true) ? $_GET['ftype'] : '';
$fCible  = isset($_GET['fcible']) && $_GET['fcible']!=='' ? (int)$_GET['fcible'] : 0;
$fStatut = in_array($_GET['fstatut'] ?? '', ['Planifié','Réalisé','Reporté','Annulé','Suspendu'], true) ? $_GET['fstatut'] : '';

// ── KPI Tableau de bord ──────────────────────────────────────────────────
$kpiWhere = "annee = :an"; $kpiParams=[':an'=>$annee];
if ($isConsultant) {
    $kpiWhere .= " AND (idprocessus IN (SELECT idprocessus FROM processus_smq p JOIN service_anac s ON s.codeserv=p.codeserv WHERE s.codedirec=:cd)
                        OR codeserv IN (SELECT codeserv FROM service_anac WHERE codedirec=:cd2))";
    $kpiParams[':cd']=$codedirec; $kpiParams[':cd2']=$codedirec;
} elseif ($isPowerUser) {
    $kpiWhere .= " AND (idprocessus IN (SELECT idprocessus FROM processus_smq WHERE codeserv=:cs) OR codeserv=:cs2)";
    $kpiParams[':cs']=$codeserv; $kpiParams[':cs2']=$codeserv;
}
// Application des filtres BI (type / cible / statut)
if ($fType==='processus') {
    $kpiWhere .= " AND type_planif='processus'";
    if ($fCible>0) { $kpiWhere .= " AND idprocessus=:fc"; $kpiParams[':fc']=$fCible; }
} elseif ($fType==='service') {
    $kpiWhere .= " AND type_planif='service'";
    if ($fCible>0) { $kpiWhere .= " AND codeserv=:fc"; $kpiParams[':fc']=$fCible; }
}
if ($fStatut!=='') { $kpiWhere .= " AND statut=:fst"; $kpiParams[':fst']=$fStatut; }
$k=$pdo->prepare("SELECT
    COUNT(*) AS total,
    SUM(statut='Réalisé') AS realisees,
    SUM(statut='Réalisé' AND date_realisation IS NOT NULL AND date_prevue IS NOT NULL AND date_realisation <= date_prevue) AS realisees_delai,
    SUM(statut='Planifié') AS planifiees,
    SUM(statut='Reporté') AS reportees
    FROM planning_activite_smq WHERE $kpiWhere");
$k->execute($kpiParams); $kpi=$k->fetch(PDO::FETCH_ASSOC);
$tauxReal   = $kpi['total']>0 ? round($kpi['realisees']/$kpi['total']*100,1) : 0;
$tauxDelai  = $kpi['realisees']>0 ? round($kpi['realisees_delai']/$kpi['realisees']*100,1) : 0;
$tauxReport = $kpi['total']>0 ? round($kpi['reportees']/$kpi['total']*100,1) : 0;

// KPI par processus (respecte les filtres BI cible/statut)
$kpiProcWhere = "pa.annee=:an AND pa.type_planif='processus'";
$kpiProcParams = [':an'=>$annee];
if ($fCible>0 && $fType==='processus') { $kpiProcWhere .= " AND pa.idprocessus=:fc"; $kpiProcParams[':fc']=$fCible; }
if ($fStatut!=='') { $kpiProcWhere .= " AND pa.statut=:fst"; $kpiProcParams[':fst']=$fStatut; }
if ($isConsultant) { $kpiProcWhere .= " AND p.codeserv IN (SELECT codeserv FROM service_anac WHERE codedirec=:cd)"; $kpiProcParams[':cd']=$codedirec; }
elseif ($isPowerUser) { $kpiProcWhere .= " AND p.codeserv=:cs"; $kpiProcParams[':cs']=$codeserv; }
$kpiProc=$pdo->prepare("SELECT p.codeprocessus, p.nomprocessus,
    COUNT(*) AS total, SUM(pa.statut='Réalisé') AS realisees
    FROM planning_activite_smq pa
    JOIN processus_smq p ON p.idprocessus=pa.idprocessus
    WHERE $kpiProcWhere
    GROUP BY p.idprocessus ORDER BY p.codeprocessus");
$kpiProc->execute($kpiProcParams); $kpiProcRows=$kpiProc->fetchAll(PDO::FETCH_ASSOC);

// ══ DONNÉES BI / TENDANCES ══
// Restriction profil réutilisable
$biWhere = $kpiWhere; $biParams = $kpiParams;

// 1) Répartition par statut (donut)
$stStmt=$pdo->prepare("SELECT statut, COUNT(*) AS nb FROM planning_activite_smq WHERE $biWhere GROUP BY statut");
$stStmt->execute($biParams);
$statutData=['Planifié'=>0,'Réalisé'=>0,'Reporté'=>0,'Annulé'=>0,'Suspendu'=>0];
foreach($stStmt->fetchAll(PDO::FETCH_ASSOC) as $r){ $k2=$r['statut']?:'Planifié'; if(isset($statutData[$k2])) $statutData[$k2]=(int)$r['nb']; }

// 2) Tendance mensuelle : planifiées (par mois) vs réalisées (par mois de réalisation)
$planParMois=array_fill(1,12,0); $realParMois=array_fill(1,12,0);
$pmStmt=$pdo->prepare("SELECT mois, COUNT(*) AS nb FROM planning_activite_smq WHERE $biWhere GROUP BY mois");
$pmStmt->execute($biParams);
foreach($pmStmt->fetchAll(PDO::FETCH_ASSOC) as $r){ $m=(int)$r['mois']; if($m>=1&&$m<=12) $planParMois[$m]=(int)$r['nb']; }
$rmStmt=$pdo->prepare("SELECT MONTH(date_realisation) AS m, COUNT(*) AS nb FROM planning_activite_smq
    WHERE $biWhere AND statut='Réalisé' AND date_realisation IS NOT NULL AND date_realisation!='0000-00-00' GROUP BY MONTH(date_realisation)");
$rmStmt->execute($biParams);
foreach($rmStmt->fetchAll(PDO::FETCH_ASSOC) as $r){ $m=(int)$r['m']; if($m>=1&&$m<=12) $realParMois[$m]=(int)$r['nb']; }

// 3) Tendance annuelle : taux de réalisation par année (toutes années, filtres hors année)
$trendWhere = "1=1"; $trendParams = [];
if ($isConsultant) { $trendWhere .= " AND (idprocessus IN (SELECT idprocessus FROM processus_smq p JOIN service_anac s ON s.codeserv=p.codeserv WHERE s.codedirec=:cd) OR codeserv IN (SELECT codeserv FROM service_anac WHERE codedirec=:cd2))"; $trendParams[':cd']=$codedirec; $trendParams[':cd2']=$codedirec; }
elseif ($isPowerUser) { $trendWhere .= " AND (idprocessus IN (SELECT idprocessus FROM processus_smq WHERE codeserv=:cs) OR codeserv=:cs2)"; $trendParams[':cs']=$codeserv; $trendParams[':cs2']=$codeserv; }
if ($fType==='processus') { $trendWhere .= " AND type_planif='processus'"; if($fCible>0){ $trendWhere.=" AND idprocessus=:fc"; $trendParams[':fc']=$fCible; } }
elseif ($fType==='service') { $trendWhere .= " AND type_planif='service'"; if($fCible>0){ $trendWhere.=" AND codeserv=:fc"; $trendParams[':fc']=$fCible; } }
if ($fStatut!=='') { $trendWhere .= " AND statut=:fst"; $trendParams[':fst']=$fStatut; }
$anStmt=$pdo->prepare("SELECT annee, COUNT(*) AS total, SUM(statut='Réalisé') AS realisees
    FROM planning_activite_smq WHERE $trendWhere GROUP BY annee ORDER BY annee");
$anStmt->execute($trendParams);
$trendAnnees=[]; $trendTaux=[];
foreach($anStmt->fetchAll(PDO::FETCH_ASSOC) as $r){
    $trendAnnees[]=(int)$r['annee'];
    $trendTaux[]=$r['total']>0?round($r['realisees']/$r['total']*100,1):0;
}

// ── Activités ÉCHUES (Admin / codeserv=8) : date prévue dépassée, non réalisées ──
$echues_count = 0;
if ($isAdmin) {
    $ec=$pdo->prepare("SELECT COUNT(*) FROM planning_activite_smq
                       WHERE annee=:an AND statut='Planifié'
                       AND date_prevue IS NOT NULL AND date_prevue!='0000-00-00'
                       AND date_prevue < CURDATE()");
    $ec->execute([':an'=>$annee]);
    $echues_count = (int)$ec->fetchColumn();
}

// Années disponibles
$anneesDispo = $pdo->query("SELECT DISTINCT annee FROM planning_activite_smq ORDER BY annee DESC")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array($annee,$anneesDispo)) array_unshift($anneesDispo,$annee);
if (empty($anneesDispo)) $anneesDispo=[$annee];
?>
<?php include("menu.php"); ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet"/>
<style>
:root{--anac:#03224c;--anac2:#1e4a8e;}
.pa-head{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;border-radius:12px;padding:16px 22px;margin-bottom:14px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;}
.pa-head h3{margin:0;font-weight:700;font-size:18px;}
.pa-card{background:#fff;border-radius:12px;box-shadow:0 3px 14px rgba(0,0,0,.08);margin-bottom:14px;overflow:hidden;}
.pa-card-h{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;padding:10px 16px;font-weight:700;font-size:14px;display:flex;justify-content:space-between;align-items:center;}
.kpi{border-radius:10px;padding:14px;color:#fff;text-align:center;box-shadow:0 3px 10px rgba(0,0,0,.1);}
.kpi .n{font-size:1.9rem;font-weight:900;line-height:1;}
.kpi .l{font-size:.78rem;opacity:.95;margin-top:4px;}
/* Grille agenda */
.agenda-wrap{overflow-x:auto;}
.agenda{border-collapse:collapse;font-size:11px;width:100%;min-width:1500px;}
.agenda th,.agenda td{border:1px solid #cfd6e0;text-align:center;padding:3px 4px;}
.agenda thead th{background:var(--anac);color:#fff;position:sticky;top:0;z-index:5;}
.agenda .mois-h{background:var(--anac2);color:#fff;font-weight:700;}
.agenda .act-c{text-align:left;min-width:250px;max-width:250px;font-size:11px;font-weight:600;color:#03224c;}
.agenda .proc-title{text-align:left !important;font-weight:800;font-size:13px;color:#03224c;padding:6px 14px;letter-spacing:.3px;}
.agenda .sem-cell{width:26px;height:26px;cursor:pointer;}
.agenda .sem-cell.on{background:#c850c0;color:#fff;font-weight:700;}
.agenda .sem-cell.realise{background:#1e8449;color:#fff;}
.agenda .sem-cell.annule{background:#c0392b;color:#fff;}
.agenda .sem-cell.suspendu{background:#7f8c8d;color:#fff;}
.agenda .sem-cell.reporte{background:#e67e22;color:#fff;}
.agenda .sem-cell:hover{outline:2px solid #ffc107;outline-offset:-2px;}
.badge-planif{background:#ffc107;color:#212529;border-radius:12px;padding:2px 8px;font-size:10px;font-weight:700;}
.badge-realise{background:#28a745;color:#fff;border-radius:12px;padding:2px 8px;font-size:10px;font-weight:700;}
.legend span{display:inline-flex;align-items:center;gap:4px;margin-right:14px;font-size:12px;}
.legend .box{width:14px;height:14px;border-radius:3px;display:inline-block;}
/* Radios stylés étape 1 */
.planif-radio{cursor:pointer;border:2px solid #dee2e6;border-radius:10px;padding:12px;text-align:center;transition:.2s;margin:0;font-weight:600;color:#555;background:#fff;}
.planif-radio:hover{border-color:#1e4a8e;}
.planif-radio input{display:none;}
.planif-radio input:checked+span{color:#03224c;}
.planif-radio:has(input:checked){border-color:#03224c;background:#eef3fb;box-shadow:0 0 0 3px rgba(3,34,76,.12);}
/* Lignes dynamiques de planification */
.plan-bloc{border:2px solid #03224c;border-radius:12px;margin-bottom:16px;overflow:hidden;}
.plan-bloc .pb-head{display:flex;align-items:center;gap:10px;background:linear-gradient(135deg,#03224c,#1e4a8e);padding:8px 12px;}
.plan-bloc .pb-num{color:#fff;font-weight:700;font-size:13px;white-space:nowrap;}
.plan-bloc .pb-sel{flex:1;}
.plan-bloc .pb-sel .form-control{height:32px;}
.plan-bloc .pb-remove{flex-shrink:0;background:#fff;}
.plan-bloc .pb-lignes{padding:10px;background:#fbfcfe;}
.plan-ligne{border:1.5px solid #dde3ec;border-radius:10px;padding:12px 12px 10px;margin-bottom:10px;background:#fff;position:relative;transition:.2s;}
.plan-ligne:hover{border-color:#1e4a8e;box-shadow:0 3px 12px rgba(0,0,0,.06);}
.plan-ligne .pl-head{display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin-bottom:10px;}
.plan-ligne .pl-num{position:absolute;top:-11px;left:14px;background:#03224c;color:#fff;border-radius:20px;font-size:11px;font-weight:700;padding:2px 12px;}
.plan-ligne .pl-remove{position:absolute;top:10px;right:12px;background:#dc3545;color:#fff;border:none;border-radius:6px;width:28px;height:28px;cursor:pointer;font-size:13px;}
.plan-ligne .pl-remove:hover{background:#c82333;}
.mini-agenda{border-collapse:collapse;font-size:8.5px;width:100%;table-layout:fixed;}
.mini-agenda th,.mini-agenda td{border:1px solid #cfd6e0;text-align:center;padding:1px;}
.mini-agenda thead th{background:#03224c;color:#fff;font-size:8px;}
.mini-agenda .mois-h{background:#1e4a8e;color:#fff;font-weight:700;}
.mini-agenda .sc{height:20px;cursor:pointer;padding:0;}
.mini-agenda .sc.on{background:#c850c0;color:#fff;font-weight:700;}
.mini-agenda .sc.lock{background:#1e8449;color:#fff;cursor:not-allowed;}
.mini-agenda .sc:not(.lock):hover{outline:2px solid #ffc107;outline-offset:-2px;}
</style>
</div></aside>

<div class="content-wrapper">
<section class="content-header" style="padding:12px 15px 4px;">
  <div class="container-fluid">
    <div class="pa-head">
      <div>
        <h3><i class="fas fa-calendar-alt mr-2"></i>Planning des Activités du SMQ</h3>
        <small style="opacity:.8;">Agenda générique - Suivi des activités qualité par processus et service</small>
      </div>
      <div class="d-flex align-items-center" style="gap:10px;">
        <?php if ($vuePlanif): ?>
        <form method="GET" class="d-flex align-items-center" style="gap:6px;margin:0;">
          <input type="hidden" name="vue" value="<?php echo htmlspecialchars($vue);?>">
          <label class="mb-0 small font-weight-bold" style="color:#fff;">Année :</label>
          <select name="annee" class="form-control form-control-sm" onchange="this.form.submit()" style="width:90px;">
            <?php foreach($anneesDispo as $y): ?>
            <option <?php echo $y==$annee?'selected':'';?>><?php echo (int)$y;?></option>
            <?php endforeach; ?>
          </select>
        </form>
        <?php if ($isAdmin): ?>
        <button class="btn btn-warning btn-sm font-weight-bold" onclick="ouvrirModalPlanifier()">
          <i class="fas fa-plus mr-1"></i>Planifier
        </button>
        <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<section class="content" style="padding:0 15px 12px;">
<div class="container-fluid">

  <?php if ($vuePlanif): ?>
  <!-- ══ KPI Tableau de bord ══ -->
  <div class="row" style="margin:0 -5px 4px;">
    <div class="col-md-3 px-1 mb-2">
      <div class="kpi" style="background:linear-gradient(135deg,#1a5276,#2e86c1);">
        <div class="n"><?php echo (int)$kpi['total'];?></div>
        <div class="l">Activités planifiées <?php echo $annee;?></div>
      </div>
    </div>
    <div class="col-md-3 px-1 mb-2">
      <div class="kpi" style="background:linear-gradient(135deg,#1e8449,#28a745);">
        <div class="n"><?php echo $tauxReal;?>%</div>
        <div class="l">Taux global réalisées (<?php echo (int)$kpi['realisees'];?>/<?php echo (int)$kpi['total'];?>)</div>
      </div>
    </div>
    <div class="col-md-3 px-1 mb-2">
      <div class="kpi" style="background:linear-gradient(135deg,#7d3c98,#9b59b6);">
        <div class="n"><?php echo $tauxDelai;?>%</div>
        <div class="l">Réalisées dans les délais</div>
      </div>
    </div>
    <div class="col-md-3 px-1 mb-2">
      <div class="kpi" style="background:linear-gradient(135deg,#e67e22,#f39c12);">
        <div class="n"><?php echo (int)$kpi['planifiees'];?></div>
        <div class="l">En attente de réalisation</div>
      </div>
    </div>
    <div class="col-md-3 px-1 mb-2">
      <div class="kpi" style="background:linear-gradient(135deg,#d35400,#e67e22);">
        <div class="n"><i class="fas fa-share mr-1" style="font-size:1.3rem;"></i><?php echo (int)$kpi['reportees'];?></div>
        <div class="l">Activités reportées (<?php echo $tauxReport;?>%)</div>
      </div>
    </div>
    <?php if ($isAdmin && $echues_count>0): ?>
    <div class="col-md-3 px-1 mb-2">
      <div class="kpi" style="background:linear-gradient(135deg,#c0392b,#e74c3c);cursor:pointer;" onclick="ouvrirModalEchues()" title="Voir les activités échues">
        <div class="n"><i class="fas fa-exclamation-triangle mr-1" style="font-size:1.3rem;"></i><?php echo (int)$echues_count;?></div>
        <div class="l">Activités échues (à traiter)</div>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- ══ Barre d'actions consultation ══ -->
  <div class="pa-card">
    <div class="pa-card-h">
      <span><i class="fas fa-eye mr-1"></i>Agenda <?php echo $annee;?> - Toutes les activités planifiées</span>
      <div>
        <button class="btn btn-sm btn-light" onclick="imprimerAgenda()" style="color:#03224c;font-weight:600;">
          <i class="fas fa-print mr-1"></i>Imprimer A3
        </button>
      </div>
    </div>
    <div style="padding:12px 16px;">
      <div class="row align-items-end mb-2">
        <div class="col-md-3">
          <label class="small font-weight-bold mb-1"><i class="fas fa-calendar-alt mr-1"></i>Année</label>
          <select id="filtreAnnee" class="form-control form-control-sm select2-filtre" onchange="changerAnnee(this.value)">
            <?php foreach($anneesDispo as $y): ?>
            <option value="<?php echo (int)$y;?>" <?php echo $y==$annee?'selected':'';?>><?php echo (int)$y;?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="small font-weight-bold mb-1"><i class="fas fa-filter mr-1"></i>Type</label>
          <select id="filtreType" class="form-control form-control-sm" onchange="appliquerFiltreAgenda()">
            <option value="">Tous</option>
            <option value="processus">Processus</option>
            <option value="service">Service</option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="small font-weight-bold mb-1">Sélection</label>
          <select id="filtreCible" class="form-control form-control-sm select2-filtre" onchange="appliquerFiltreAgenda()">
            <option value="">Tous</option>
          </select>
        </div>
        <div class="col-md-2">
          <label class="small font-weight-bold mb-1"><i class="fas fa-tasks mr-1"></i>Statut</label>
          <select id="filtreStatut" class="form-control form-control-sm" onchange="appliquerFiltreAgenda()">
            <option value="">Tous</option>
            <option value="Planifié">Planifié</option>
            <option value="Réalisé">Réalisé</option>
            <option value="Annulé">Annulé</option>
            <option value="Suspendu">Suspendu</option>
            <option value="Reporté">Reporté</option>
          </select>
        </div>
        <div class="col-md-2">
          <label class="small font-weight-bold mb-1" style="visibility:hidden;">.</label>
          <button class="btn btn-block" onclick="resetFiltreAgenda()"
                  style="background:linear-gradient(135deg,#6c757d,#495057);color:#fff;font-weight:600;border:none;border-radius:8px;box-shadow:0 2px 6px rgba(0,0,0,.15);">
            <i class="fas fa-sync-alt mr-1"></i>Réinitialiser
          </button>
        </div>
      </div>
      <div class="legend">
        <span><span class="box" style="background:#c850c0;"></span>Planifié</span>
        <span><span class="box" style="background:#1e8449;"></span>Réalisé</span>
        <span><span class="box" style="background:#c0392b;"></span>Annulé</span>
        <span><span class="box" style="background:#7f8c8d;"></span>Suspendu</span>
        <span><span class="box" style="background:#e67e22;"></span>Reporté</span>
        <span><span class="box" style="background:#fff;border:1px solid #ccc;"></span>Non planifié</span>
      </div>
      <div class="agenda-wrap mt-2" id="agendaGlobalContainer">
        <div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i></div>
      </div>
    </div>
  </div>
  <?php endif; /* fin vuePlanif */ ?>

  <?php if ($vueBI): ?>
  <!-- ══ FILTRES BI (impactent tous les visuels) ══ -->
  <div class="pa-card">
    <div class="pa-card-h"><i class="fas fa-filter mr-1"></i>Filtres - Analyse BI <?php echo $annee;?></div>
    <div style="padding:12px 16px;">
      <div class="row align-items-end">
        <div class="col-md-2">
          <label class="small font-weight-bold mb-1"><i class="fas fa-calendar-alt mr-1"></i>Année</label>
          <select id="biAnnee" class="form-control form-control-sm select2-bi" onchange="changerAnneeBI(this.value)">
            <?php foreach($anneesDispo as $y): ?>
            <option value="<?php echo (int)$y;?>" <?php echo $y==$annee?'selected':'';?>><?php echo (int)$y;?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="small font-weight-bold mb-1"><i class="fas fa-layer-group mr-1"></i>Type</label>
          <select id="biType" class="form-control form-control-sm" onchange="onBiTypeChange()">
            <option value="">Tous</option>
            <option value="processus">Processus</option>
            <option value="service">Service</option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="small font-weight-bold mb-1">Sélection (processus / service)</label>
          <select id="biCible" class="form-control form-control-sm select2-bi">
            <option value="">Tous</option>
          </select>
        </div>
        <div class="col-md-2">
          <label class="small font-weight-bold mb-1"><i class="fas fa-tasks mr-1"></i>Statut</label>
          <select id="biStatut" class="form-control form-control-sm" onchange="appliquerFiltreBI()">
            <option value="">Tous</option>
            <option value="Planifié">Planifié</option>
            <option value="Réalisé">Réalisé</option>
            <option value="Reporté">Reporté</option>
            <option value="Annulé">Annulé</option>
            <option value="Suspendu">Suspendu</option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="small font-weight-bold mb-1" style="visibility:hidden;">.</label>
          <button class="btn btn-block" onclick="resetFiltreBI()"
                  style="background:linear-gradient(135deg,#6c757d,#495057);color:#fff;font-weight:600;border:none;border-radius:8px;">
            <i class="fas fa-sync-alt mr-1"></i>Réinitialiser
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- ══ KPI par processus ══ -->
  <div class="pa-card">
    <div class="pa-card-h"><span><i class="fas fa-chart-bar mr-1"></i>Taux de réalisation par processus - <?php echo $annee;?></span></div>
    <div style="padding:12px 16px;">
      <?php if (empty($kpiProcRows)): ?>
        <div class="text-center py-3 text-muted">Aucune donnée pour ces filtres.</div>
      <?php else: foreach($kpiProcRows as $kp):
        $t=(int)$kp['total']; $r=(int)$kp['realisees']; $pct=$t>0?round($r/$t*100):0;
        $col=$pct>=80?'#28a745':($pct>=50?'#e67e22':'#c0392b');
      ?>
      <div class="mb-2">
        <div class="d-flex justify-content-between" style="font-size:12px;font-weight:600;">
          <span><?php echo htmlspecialchars($kp['codeprocessus'].' - '.$kp['nomprocessus']);?></span>
          <span style="color:<?php echo $col;?>"><?php echo $pct;?>% (<?php echo $r;?>/<?php echo $t;?>)</span>
        </div>
        <div style="background:#eee;border-radius:10px;height:10px;overflow:hidden;">
          <div style="width:<?php echo $pct;?>%;background:<?php echo $col;?>;height:100%;"></div>
        </div>
      </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
  <?php if (false): ?>
  <div class="pa-card">
    <div class="pa-card-h"><span><i class="fas fa-chart-bar mr-1"></i>Taux de réalisation par processus - <?php echo $annee;?></span></div>
    <div style="padding:12px 16px;">
      <?php foreach($kpiProcRows as $kp):
        $t=(int)$kp['total']; $r=(int)$kp['realisees']; $pct=$t>0?round($r/$t*100):0;
        $col=$pct>=80?'#28a745':($pct>=50?'#e67e22':'#c0392b');
      ?>
      <div class="mb-2">
        <div class="d-flex justify-content-between" style="font-size:12px;font-weight:600;">
          <span><?php echo htmlspecialchars($kp['codeprocessus'].' - '.$kp['nomprocessus']);?></span>
          <span style="color:<?php echo $col;?>"><?php echo $pct;?>% (<?php echo $r;?>/<?php echo $t;?>)</span>
        </div>
        <div style="background:#eee;border-radius:10px;height:10px;overflow:hidden;">
          <div style="width:<?php echo $pct;?>%;background:<?php echo $col;?>;height:100%;"></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- ══ ANALYSE BI : TENDANCES & GRAPHIQUES ══ -->
  <div class="row" style="margin:0 -5px;">
    <div class="col-md-6 px-1 mb-2">
      <div class="pa-card">
        <div class="pa-card-h"><i class="fas fa-chart-line mr-1"></i>Tendance mensuelle - Planifiées vs Réalisées (<?php echo $annee;?>)</div>
        <div style="padding:14px;height:300px;"><canvas id="chartMensuel"></canvas></div>
      </div>
    </div>
    <div class="col-md-3 px-1 mb-2">
      <div class="pa-card">
        <div class="pa-card-h"><i class="fas fa-chart-pie mr-1"></i>Répartition par statut</div>
        <div style="padding:14px;">
          <div style="height:200px;"><canvas id="chartStatut"></canvas></div>
          <div style="margin-top:10px;font-size:12px;" id="biStatutList"></div>
        </div>
      </div>
    </div>
    <div class="col-md-3 px-1 mb-2">
      <div class="pa-card">
        <div class="pa-card-h"><i class="fas fa-chart-line mr-1"></i>Courbe taux de réalisation par année</div>
        <div style="padding:14px;height:300px;"><canvas id="chartAnnuel"></canvas></div>
      </div>
    </div>
  </div>

  <!-- Histogramme taux de réalisation par année -->
  <div class="row" style="margin:0 -5px;">
    <div class="col-md-12 px-1 mb-2">
      <div class="pa-card">
        <div class="pa-card-h"><i class="fas fa-chart-bar mr-1"></i>Histogramme - Taux de réalisation par année</div>
        <div style="padding:14px;height:280px;"><canvas id="chartAnnuelBar"></canvas></div>
      </div>
    </div>
  </div>
  </div>
  <?php endif; /* fin vueBI */ ?>

</div>
</section>
</div>

<!-- ════ MODALE PLANIFIER (Admin) ════ -->
<div class="modal fade" id="modalPlanifier" tabindex="-1">
  <div class="modal-dialog modal-xl" style="max-width:96vw;">
    <div class="modal-content" style="border-radius:14px;">
      <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
        <h5 class="modal-title"><i class="fas fa-calendar-plus mr-2"></i>Planifier des activités</h5>
        <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
      </div>
      <div class="modal-body" style="max-height:78vh;overflow-y:auto;">
        <!-- Étape 1 : petite modale - choisir type + année seulement -->
        <div id="planStep1">
          <div class="alert alert-info" style="font-size:13px;">
            <i class="fas fa-info-circle mr-1"></i>Choisissez de planifier par <strong>processus</strong> ou par <strong>service</strong>, puis l'année. Vous pourrez ensuite ajouter plusieurs processus/services et activités.
          </div>
          <div class="row justify-content-center">
            <div class="col-md-5">
              <label class="small font-weight-bold">Planifier par</label>
              <div class="d-flex" style="gap:10px;">
                <label class="planif-radio flex-fill">
                  <input type="radio" name="planType" value="processus" checked>
                  <span><i class="fas fa-project-diagram mr-1"></i>Processus</span>
                </label>
                <label class="planif-radio flex-fill">
                  <input type="radio" name="planType" value="service">
                  <span><i class="fas fa-sitemap mr-1"></i>Service</span>
                </label>
              </div>
            </div>
            <div class="col-md-4">
              <label class="small font-weight-bold">Année de saisie</label>
              <input type="number" id="planAnnee" class="form-control text-center font-weight-bold"
                     value="<?php echo (int)$annee; ?>" min="2020" max="2100" style="font-size:18px;">
            </div>
          </div>
          <div class="text-center mt-4">
            <button class="btn btn-primary btn-lg" onclick="planChargerGrille()">
              <i class="fas fa-arrow-right mr-1"></i>Continuer vers la grille de planification
            </button>
          </div>
        </div>

        <!-- Étape 2 : plusieurs blocs processus/services simultanés -->
        <div id="planStep2" style="display:none;">
          <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap" style="gap:8px;">
            <span style="font-weight:700;color:#03224c;" id="planGrilleTitre"></span>
            <button class="btn btn-sm btn-outline-secondary" onclick="planRetour()"><i class="fas fa-arrow-left mr-1"></i>Retour</button>
          </div>

          <div class="alert alert-info" style="font-size:12.5px;padding:8px 12px;">
            <i class="fas fa-info-circle mr-1"></i>Vous pouvez planifier <strong>plusieurs <span class="planTypeLabel">processus</span></strong> en même temps. Chaque bloc = un <span class="planTypeLabel">processus</span> avec ses activités. Ajoutez autant de blocs et d'activités que nécessaire, puis enregistrez tout d'un coup.
          </div>

          <!-- Conteneur des blocs (un par processus) -->
          <div id="planBlocsContainer"></div>

          <button class="btn btn-outline-primary btn-block mt-2" onclick="ajouterBlocCible()">
            <i class="fas fa-folder-plus mr-1"></i>Ajouter un <span class="planTypeLabel">processus</span>
          </button>

          <div class="text-right mt-3">
            <button class="btn btn-success btn-lg" id="btnSavePlanif" onclick="enregistrerPlanif()">
              <i class="fas fa-save mr-1"></i>Enregistrer toute la planification
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ════ MODALE NOUVELLE ACTIVITE ════ -->
<div class="modal fade" id="modalActivite" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content" style="border-radius:12px;">
      <div class="modal-header" style="background:#1e8449;color:#fff;">
        <h5 class="modal-title"><i class="fas fa-plus-circle mr-2"></i>Ajouter une activité</h5>
        <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <label class="small font-weight-bold">Libellé de l'activité <span class="text-danger">*</span></label>
        <input type="text" id="newActLibelle" class="form-control mb-2" placeholder="Ex: Revue de processus...">
        <label class="small font-weight-bold">Code (optionnel)</label>
        <input type="text" id="newActCode" class="form-control" maxlength="20" placeholder="Ex: RPROC">
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-dismiss="modal">Annuler</button>
        <button class="btn btn-success" onclick="enregistrerActivite()"><i class="fas fa-save mr-1"></i>Ajouter</button>
      </div>
    </div>
  </div>
</div>

<!-- ════ MODALE DATE DE REALISATION / SUIVI ════ -->
<div class="modal fade" id="modalDatePrevue" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="border-radius:12px;">
      <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
        <h5 class="modal-title"><i class="fas fa-calendar-check mr-2"></i><span id="dpTitre">Suivi de l'activité</span></h5>
        <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <div id="dpInfo" class="alert alert-info" style="font-size:13px;"></div>
        <div id="dpReadonlyBanner" class="alert alert-secondary" style="display:none;font-size:13px;">
          <i class="fas fa-lock mr-1"></i>Cette activité est déjà <strong>réalisée</strong> : consultation en lecture seule.
        </div>
        <input type="hidden" id="dpIdPlanning">

        <label class="small font-weight-bold">Date de réalisation prévue (dans la semaine indiquée) <span class="text-danger">*</span></label>
        <input type="date" id="dpDate" class="form-control mb-3">

        <label class="small font-weight-bold">Statut</label>
        <select id="dpStatut" class="form-control mb-2" onchange="dpOnStatutChange()">
          <option value="Planifié">Planifié</option>
          <option value="Réalisé">Réalisé (activité effectuée)</option>
          <?php if ($isAdmin): ?>
          <option value="Suspendu">Suspendu</option>
          <option value="Annulé">Annulé</option>
          <?php endif; ?>
        </select>

        <!-- Date effective : uniquement si Réalisé -->
        <div id="dpDateRealZone" style="display:none;" class="mb-2">
          <label class="small font-weight-bold">Date effective de réalisation <span class="text-danger">*</span></label>
          <input type="date" id="dpDateReal" class="form-control">
          <label class="small font-weight-bold mt-2">Preuve du livrable (fichier / lien serveur)</label>
          <input type="text" id="dpPreuve" class="form-control" placeholder="Ex: \\serveur\qualite\preuve.pdf ou https://...">
          <small class="text-muted">Saisir un lien consultable (chemin réseau ou URL).</small>
          <div id="dpPreuveLink" style="margin-top:4px;"></div>
        </div>

        <!-- Motif : uniquement si Annulé ou Suspendu -->
        <div id="dpMotifZone" style="display:none;" class="mb-2">
          <label class="small font-weight-bold">Motif <span class="text-danger">*</span></label>
          <textarea id="dpMotif" class="form-control" rows="2" placeholder="Préciser le motif..."></textarea>
        </div>

        <!-- Décalage de semaine : ADMIN uniquement -->
        <?php if ($isAdmin): ?>
        <div id="dpDecalageZone" style="border:1.5px dashed #e67e22;border-radius:10px;padding:12px;margin-top:12px;background:#fff9f2;">
          <div style="font-weight:700;color:#e67e22;margin-bottom:6px;"><i class="fas fa-random mr-1"></i>Décaler l'activité vers une autre semaine (Admin)</div>
          <div class="row align-items-end">
            <div class="col-md-4">
              <label class="small font-weight-bold mb-1">Nouveau mois</label>
              <select id="dpDecMois" class="form-control form-control-sm" onchange="dpRemplirSemaines()"></select>
            </div>
            <div class="col-md-4">
              <label class="small font-weight-bold mb-1">Nouvelle semaine</label>
              <select id="dpDecSemaine" class="form-control form-control-sm"></select>
            </div>
            <div class="col-md-4">
              <button class="btn btn-warning btn-sm btn-block" onclick="decalerSemaine()"><i class="fas fa-random mr-1"></i>Décaler</button>
            </div>
          </div>
          <small class="text-muted">L'ancienne semaine sera supprimée au profit de la nouvelle.</small>
        </div>
        <?php endif; ?>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-dismiss="modal">Annuler</button>
        <button class="btn btn-primary" id="btnSaveDate" onclick="enregistrerDatePrevue()"><i class="fas fa-save mr-1"></i>Enregistrer</button>
      </div>
    </div>
  </div>
</div>

<!-- ════ MODALE ACTIVITÉS ÉCHUES (Admin) ════ -->
<div class="modal fade" id="modalEchues" tabindex="-1">
  <div class="modal-dialog modal-xl" style="max-width:92vw;">
    <div class="modal-content" style="border-radius:14px;overflow:hidden;">
      <div class="modal-header" style="background:linear-gradient(135deg,#c0392b,#e74c3c);color:#fff;">
        <div>
          <h5 class="modal-title mb-1"><i class="fas fa-exclamation-triangle mr-2"></i>Activités échues - à traiter</h5>
          <small style="opacity:.85;font-size:12px;">Activités dont la date prévue est dépassée et qui ne sont pas encore réalisées</small>
        </div>
        <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
      </div>
      <div class="modal-body" style="background:#f8f9fc;padding:18px;max-height:78vh;overflow-y:auto;">
        <div class="d-flex align-items-center justify-content-between flex-wrap mb-3" style="gap:10px;">
          <span style="font-size:14px;font-weight:600;color:#c0392b;">
            <i class="fas fa-list mr-1"></i><span id="echuesCount">0</span> activité(s) échue(s)
          </span>
          <div style="position:relative;">
            <i class="fas fa-search" style="position:absolute;left:12px;top:9px;color:#aaa;font-size:13px;"></i>
            <input type="text" id="echuesSearch" placeholder="Filtrer..." oninput="echuesFilter(this.value)"
                   style="padding:7px 14px 7px 34px;border:1.5px solid #dee2e6;border-radius:20px;font-size:13px;width:240px;outline:none;">
          </div>
        </div>
        <div id="echuesContainer"><div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-danger"></i></div></div>
      </div>
      <div class="modal-footer" style="background:#f8f9fa;">
        <small class="text-muted mr-auto"><i class="fas fa-info-circle mr-1"></i>Cliquez sur une activité pour définir/modifier la date de réalisation ou la marquer réalisée.</small>
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
      </div>
    </div>
  </div>
</div>

<?php include("pied.php"); ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
const CSRF = '<?php echo $csrf; ?>';
const IS_ADMIN = <?php echo $isAdmin ? 'true':'false'; ?>;
const ANNEE = <?php echo (int)$annee; ?>;
const F_TYPE   = '<?php echo htmlspecialchars($fType); ?>';
const F_CIBLE  = '<?php echo (int)$fCible; ?>';
const F_STATUT = '<?php echo htmlspecialchars($fStatut); ?>';
const BANNER = 'login-form/images/banierenteanac.png';
const MOIS_NOMS = <?php echo json_encode($moisNoms, JSON_UNESCAPED_UNICODE); ?>;
const ACTIVITES = <?php echo json_encode($activites, JSON_UNESCAPED_UNICODE); ?>;
const PROCESSUS = <?php echo json_encode($processus, JSON_UNESCAPED_UNICODE); ?>;
const SERVICES  = <?php echo json_encode($services, JSON_UNESCAPED_UNICODE); ?>;
// bornes semaines par mois (identique au PHP)
const MOIS_SEM = {1:[1,4],2:[5,8],3:[9,13],4:[14,17],5:[18,22],6:[23,26],7:[27,30],8:[31,35],9:[36,39],10:[40,43],11:[44,48],12:[49,52]};

$(function(){
    $('.select2').select2();
    <?php if ($vuePlanif): ?>chargerAgendaGlobal();<?php endif; ?>
    <?php if ($vueBI): ?>initFiltresBI(); initCharts();<?php endif; ?>
});

// ══════ Filtres BI (rechargent la page avec paramètres GET) ══════
function initFiltresBI(){
    // pré-remplir type / statut depuis le serveur
    var bt=document.getElementById('biType'); if(bt) bt.value=F_TYPE;
    var bs=document.getElementById('biStatut'); if(bs) bs.value=F_STATUT;
    remplirBiCible();
    // Init select2 sur cible + année
    if($('#biCible').length){
        $('#biCible').select2({width:'100%'});
        if(F_CIBLE!=='0'){ $('#biCible').val(F_CIBLE).trigger('change.select2'); }
        // Recharger uniquement quand l'utilisateur choisit une cible (pas au pré-remplissage)
        $('#biCible').on('select2:select', function(){ appliquerFiltreBI(); });
    }
    if($('#biAnnee').length){ $('#biAnnee').select2({width:'100%'}); }
}
function remplirBiCible(){
    var t=document.getElementById('biType').value;
    var sel=$('#biCible'); sel.empty().append('<option value="">Tous</option>');
    if(t==='processus'){ PROCESSUS.forEach(function(p){ sel.append('<option value="'+p.idprocessus+'">'+esc(p.codeprocessus+' - '+p.nomprocessus)+'</option>'); }); }
    else if(t==='service'){ SERVICES.forEach(function(s){ sel.append('<option value="'+s.codeserv+'">'+esc(s.libserv)+'</option>'); }); }
}
function changerAnneeBI(an){ if(an) rechargerBI({annee:an}); }
// Changement de TYPE : remplit la liste cible SANS recharger (l'utilisateur choisit ensuite sa cible)
function onBiTypeChange(){
    remplirBiCible();
    if($('#biCible').hasClass('select2-hidden-accessible')){ $('#biCible').val('').trigger('change.select2'); }
    else { $('#biCible').val(''); }
}
// Changement de CIBLE ou STATUT : recharge les visuels
function appliquerFiltreBI(){ rechargerBI({}); }
function resetFiltreBI(){ window.location.href='planning_activites_smq.php?vue=bi&annee='+<?php echo (int)date('Y'); ?>; }
function rechargerBI(extra){
    var an  = extra.annee || document.getElementById('biAnnee').value;
    var typ = document.getElementById('biType').value;
    var cib = document.getElementById('biCible').value;
    var sta = document.getElementById('biStatut').value;
    var params='vue=bi&annee='+encodeURIComponent(an);
    if(typ) params+='&ftype='+encodeURIComponent(typ);
    if(cib) params+='&fcible='+encodeURIComponent(cib);
    if(sta) params+='&fstatut='+encodeURIComponent(sta);
    window.location.href='planning_activites_smq.php?'+params;
}

// ══════ Graphiques BI (Chart.js) ══════
// Plugin : afficher pourcentage + valeur au centre de chaque part du donut
var donutLabelPlugin = {
  id:'donutLabels',
  afterDatasetsDraw:function(chart){
    if(chart.config.type!=='doughnut') return;
    var ctx=chart.ctx;
    var ds=chart.data.datasets[0];
    var total=ds.data.reduce(function(a,b){return a+(b||0);},0);
    if(total===0) return;
    var meta=chart.getDatasetMeta(0);
    meta.data.forEach(function(arc,i){
      var val=ds.data[i]; if(!val) return;
      var pct=Math.round(val/total*100);
      var pos=arc.tooltipPosition();
      ctx.save();
      ctx.fillStyle='#fff'; ctx.font='bold 11px Arial'; ctx.textAlign='center'; ctx.textBaseline='middle';
      ctx.fillText(val+' ('+pct+'%)', pos.x, pos.y);
      ctx.restore();
    });
  }
};

function initCharts(){
    if(typeof Chart==='undefined') return;
    Chart.defaults.font.size=11;
    // 1) Tendance mensuelle : planifiées vs réalisées
    var ctxM=document.getElementById('chartMensuel');
    if(ctxM){
        new Chart(ctxM.getContext('2d'),{type:'line',
            data:{labels:['Jan','Fev','Mar','Avr','Mai','Jun','Jul','Aou','Sep','Oct','Nov','Dec'],
                datasets:[
                    {label:'Planifiées',data:<?php echo json_encode(array_values($planParMois));?>,borderColor:'#c850c0',backgroundColor:'rgba(200,80,192,.12)',tension:.3,fill:true,borderWidth:2,pointRadius:3},
                    {label:'Réalisées',data:<?php echo json_encode(array_values($realParMois));?>,borderColor:'#1e8449',backgroundColor:'rgba(30,132,73,.12)',tension:.3,fill:true,borderWidth:2,pointRadius:3}
                ]},
            options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom'}},scales:{y:{beginAtZero:true,ticks:{precision:0}}}}
        });
    }
    // 2) Répartition par statut (donut avec valeur+% dans chaque part)
    var ctxS=document.getElementById('chartStatut');
    if(ctxS){
        var sd=<?php echo json_encode($statutData);?>;
        var stColors={'Planifié':'#c850c0','Réalisé':'#1e8449','Reporté':'#e67e22','Annulé':'#c0392b','Suspendu':'#7f8c8d'};
        var labels=Object.keys(sd), vals=Object.values(sd);
        var colors=labels.map(function(l){return stColors[l]||'#999';});
        new Chart(ctxS.getContext('2d'),{type:'doughnut',
            data:{labels:labels,datasets:[{data:vals,backgroundColor:colors,borderWidth:1}]},
            options:{responsive:true,maintainAspectRatio:false,cutout:'45%',plugins:{legend:{display:false},
                tooltip:{callbacks:{label:function(c){var t=c.dataset.data.reduce(function(a,b){return a+b;},0);var pc=t?Math.round(c.raw/t*100):0;return c.label+': '+c.raw+' ('+pc+'%)';}}}}},
            plugins:[donutLabelPlugin]
        });
        // Liste détaillée sous le donut
        var tot=vals.reduce(function(a,b){return a+b;},0);
        var html='';
        labels.forEach(function(l,i){
            var pc=tot?Math.round(vals[i]/tot*1000)/10:0;
            html+='<div class="d-flex justify-content-between align-items-center" style="padding:3px 0;border-bottom:1px solid #f0f0f0;">'+
                  '<span><span style="display:inline-block;width:11px;height:11px;border-radius:2px;background:'+colors[i]+';margin-right:6px;"></span>'+l+'</span>'+
                  '<span style="font-weight:700;color:'+colors[i]+';">'+vals[i]+' ('+pc+'%)</span></div>';
        });
        var zone=document.getElementById('biStatutList'); if(zone) zone.innerHTML=html;
    }
    // 3) Courbe taux de réalisation par année
    var ctxA=document.getElementById('chartAnnuel');
    if(ctxA){
        new Chart(ctxA.getContext('2d'),{type:'line',
            data:{labels:<?php echo json_encode($trendAnnees);?>,datasets:[{label:'Taux réalisé %',
                data:<?php echo json_encode($trendTaux);?>,
                borderColor:'#03224c',backgroundColor:'rgba(3,34,76,.12)',tension:.35,fill:true,borderWidth:2.5,
                pointRadius:5,pointBackgroundColor:'#1e4a8e'}]},
            options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{callbacks:{label:function(c){return c.raw+'%';}}}},scales:{y:{beginAtZero:true,max:100,ticks:{callback:function(v){return v+'%';}}}}}
        });
    }
    // 4) Histogramme taux de réalisation par année (barres)
    var ctxH=document.getElementById('chartAnnuelBar');
    if(ctxH){
        new Chart(ctxH.getContext('2d'),{type:'bar',
            data:{labels:<?php echo json_encode($trendAnnees);?>,datasets:[{label:'Taux réalisé %',
                data:<?php echo json_encode($trendTaux);?>,
                backgroundColor:<?php echo json_encode($trendAnnees);?>.map(function(y){return y==<?php echo (int)$annee;?>?'#03224c':'#5b9bd5';}),
                borderRadius:6}]},
            options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},
                tooltip:{callbacks:{label:function(c){return c.raw+'%';}}}},
                scales:{y:{beginAtZero:true,max:100,ticks:{callback:function(v){return v+'%';}}}}}
        });
    }
}

// ══════ Agenda global de l'année (tous processus + services) ══════
var _agendaGroupes = [];
function chargerAgendaGlobal(){
    var c=document.getElementById('agendaGlobalContainer');
    if(!c) return;
    c.innerHTML='<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i></div>';
    $.get('ajax_planning_activite.php',{action:'get_full_agenda',annee:ANNEE},function(res){
        if(!res.success){ c.innerHTML='<div class="alert alert-danger">'+esc(res.message||'Erreur')+'</div>'; return; }
        _agendaGroupes = res.groupes||[];
        remplirFiltreCible();
        renderAgendaGlobal(_agendaGroupes);
    },'json').fail(function(){ c.innerHTML='<div class="alert alert-danger">Erreur réseau.</div>'; });
}

// Remplit le sélecteur de cible selon le type choisi
function remplirFiltreCible(){
    var type=document.getElementById('filtreType').value;
    var sel=$('#filtreCible'); sel.empty().append('<option value="">Tous</option>');
    _agendaGroupes.forEach(function(g,gi){
        if(type && g.type!==type) return;
        sel.append('<option value="'+gi+'">'+esc(g.titre)+'</option>');
    });
    if($.fn.select2){ if(sel.hasClass('select2-hidden-accessible')) sel.select2('destroy'); sel.select2({width:'100%',placeholder:'Tous'}); }
}
function appliquerFiltreAgenda(){
    var type=document.getElementById('filtreType').value;
    var gi=document.getElementById('filtreCible').value;
    var statut=(document.getElementById('filtreStatut')||{}).value||'';
    // Recharger le sélecteur cible si on vient de changer le type
    if(document.activeElement && document.activeElement.id==='filtreType'){ remplirFiltreCible(); gi=''; }
    // Filtrage cible/type
    var filtres=_agendaGroupes.filter(function(g,idx){
        if(type && g.type!==type) return false;
        if(gi!=='' && String(idx)!==String(gi)) return false;
        return true;
    });
    // Filtrage par statut : ne garder que les activités ayant au moins une semaine du statut
    if(statut){
        filtres=filtres.map(function(g){
            var acts=g.activites.map(function(a){
                var sem={};
                Object.keys(a.semaines).forEach(function(s){ if(a.semaines[s].statut===statut) sem[s]=a.semaines[s]; });
                return {idactivite:a.idactivite,libelle:a.libelle,semaines:sem};
            }).filter(function(a){ return Object.keys(a.semaines).length>0; });
            return {type:g.type,titre:g.titre,activites:acts};
        }).filter(function(g){ return g.activites.length>0; });
    }
    renderAgendaGlobal(filtres);
}
function resetFiltreAgenda(){
    var anCourante = <?php echo (int)date('Y'); ?>;
    // Si l'année affichée diffère de l'année courante, recharger dessus (reset total)
    if(ANNEE !== anCourante){
        window.location.href='planning_activites_smq.php?annee='+anCourante;
        return;
    }
    // Reset local de TOUS les filtres (type, cible, statut, année)
    document.getElementById('filtreType').value='';
    var st=document.getElementById('filtreStatut'); if(st) st.value='';
    var fa=document.getElementById('filtreAnnee'); if(fa){ fa.value=String(anCourante); if($.fn.select2 && $(fa).hasClass('select2-hidden-accessible')) $(fa).trigger('change.select2'); }
    var sel=$('#filtreCible');
    remplirFiltreCible();
    sel.val('').trigger('change.select2');
    renderAgendaGlobal(_agendaGroupes);
}
// Changement d'année : recharge la page (KPI calculés côté serveur par année)
function changerAnnee(an){
    if(!an) return;
    window.location.href='planning_activites_smq.php?annee='+encodeURIComponent(an);
}

// En-tête mois/semaines commun
function agendaHeadHtml(){
    var h='<thead><tr><th class="act-c">Activité</th>';
    for(var m=1;m<=12;m++){ var span=MOIS_SEM[m][1]-MOIS_SEM[m][0]+1; h+='<th class="mois-h" colspan="'+span+'">'+MOIS_NOMS[m]+'</th>'; }
    h+='</tr><tr><th class="act-c"></th>';
    for(var s=1;s<=52;s++){ h+='<th>S'+String(s).padStart(2,'0')+'</th>'; }
    h+='</tr></thead>';
    return h;
}

function renderAgendaGlobal(groupes){
    var c=document.getElementById('agendaGlobalContainer');
    if(!groupes.length){
        c.innerHTML='<div class="text-center py-5 text-muted"><i class="fas fa-calendar-times fa-3x d-block mb-3"></i>Aucune activité planifiée pour '+ANNEE+'.</div>';
        return;
    }
    var html='<table class="agenda">'+agendaHeadHtml()+'<tbody>';
    groupes.forEach(function(g){
        // Couleur stable : basée sur la position d'origine dans la liste complète
        var origIdx = _agendaGroupes.indexOf(g);
        if(origIdx<0) origIdx=0;
        var bg = PALETTE[origIdx % PALETTE.length];
        // Bandeau titre du processus/service en ligne (pleine largeur)
        html+='<tr><td class="proc-title" colspan="53" style="background:'+bg+';color:#03224c;">'+
              '<i class="fas fa-'+(g.type==='processus'?'project-diagram':'sitemap')+' mr-1"></i>'+esc(g.titre)+'</td></tr>';
        g.activites.forEach(function(a){
            html+='<tr style="background:'+bg+'"><td class="act-c" style="background:'+bg+';" title="'+esc(a.libelle)+'">'+esc(a.libelle)+'</td>';
            for(var s=1;s<=52;s++){
                var cell=a.semaines[s];
                if(cell){
                    var cls='sem-cell on', ic='<i class="fas fa-clock"></i>';
                    if(cell.statut==='Réalisé'){ cls='sem-cell realise'; ic='<i class="fas fa-check"></i>'; }
                    else if(cell.statut==='Annulé'){ cls='sem-cell annule'; ic='<i class="fas fa-ban"></i>'; }
                    else if(cell.statut==='Suspendu'){ cls='sem-cell suspendu'; ic='<i class="fas fa-pause"></i>'; }
                    else if(cell.statut==='Reporté'){ cls='sem-cell reporte'; ic='<i class="fas fa-share"></i>'; }
                    var tip=esc(a.libelle)+' - S'+String(s).padStart(2,'0')+' ('+esc(cell.statut||'Planifié')+')';
                    if(cell.statut==='Reporté' && cell.report_sem){ tip+=' -> reporté en S'+String(cell.report_sem).padStart(2,'0')+(cell.date_report?' le '+esc(cell.date_report):''); }
                    else if(cell.date_prevue){ tip+=' - prévu '+cell.date_prevue; }
                    html+='<td class="'+cls+'" title="'+tip+'" onclick="ouvrirDatePrevue('+cell.idplanning+','+s+','+a.idactivite+')">'+ic+'</td>';
                } else { html+='<td></td>'; }
            }
            html+='</tr>';
        });
    });
    html+='</tbody></table>';
    c.innerHTML=html;
}

// ══════ Impression A3 de tout l'agenda ══════
// Palette de couleurs de fond par processus/service (cyclique, tons doux)
var PALETTE = ['#dbe9f7','#e3f2e0','#fde6e0','#f3e8f6','#fef6d9','#e0f4f4','#f0e6da','#e8ecf6','#f7e0ec','#e0f0e8','#f5ebe0','#e6eef8'];

function imprimerAgenda(){
    if(!_agendaGroupes.length){ Swal.fire({icon:'info',title:'Rien à imprimer',text:'Aucune activité planifiée.',timer:1800,showConfirmButton:false}); return; }
    var dateJour=new Date();
    var dj=String(dateJour.getDate()).padStart(2,'0')+'/'+String(dateJour.getMonth()+1).padStart(2,'0')+'/'+dateJour.getFullYear();

    // En-tête mois/semaines : colonne Activité figée à gauche
    var moisHead='<tr><th class="ac">Activité</th>';
    for(var m=1;m<=12;m++){ var span=MOIS_SEM[m][1]-MOIS_SEM[m][0]+1; moisHead+='<th class="mh" colspan="'+span+'">'+MOIS_NOMS[m]+'</th>'; }
    moisHead+='</tr><tr><th class="ac"></th>';
    for(var s=1;s<=52;s++){ moisHead+='<th>S'+String(s).padStart(2,'0')+'</th>'; }
    moisHead+='</tr>';

    // Corps : bandeau titre du processus en ligne (fond coloré), puis ses activités.
    var body='';
    _agendaGroupes.forEach(function(g,gi){
        var bg = PALETTE[gi % PALETTE.length];
        body+='<tr><td class="pt" colspan="53" style="background:'+bg+';">'+esc(g.titre)+'</td></tr>';
        g.activites.forEach(function(a){
            body+='<tr style="background:'+bg+'">';
            body+='<td class="ac" style="background:'+bg+';text-align:left">'+esc(a.libelle)+'</td>';
            for(var s=1;s<=52;s++){
                var cell=a.semaines[s];
                if(cell){
                    var cbg='#c850c0', tx='P';
                    if(cell.statut==='Réalisé'){ cbg='#1e8449'; tx='R'; }
                    else if(cell.statut==='Annulé'){ cbg='#c0392b'; tx='A'; }
                    else if(cell.statut==='Suspendu'){ cbg='#7f8c8d'; tx='S'; }
                    else if(cell.statut==='Reporté'){ cbg='#e67e22'; tx='Rp'; }
                    body+='<td style="background:'+cbg+';color:#fff;font-weight:700">'+tx+'</td>';
                } else { body+='<td></td>'; }
            }
            body+='</tr>';
        });
    });

    var legende='<div class="lg"><strong>Légende :</strong> '+
        '<span class="lgi" style="background:#c850c0">P</span> Planifié &nbsp;&nbsp;'+
        '<span class="lgi" style="background:#1e8449">R</span> Réalisé &nbsp;&nbsp;'+
        '<span class="lgi" style="background:#e67e22">Rp</span> Reporté &nbsp;&nbsp;'+
        '<span class="lgi" style="background:#c0392b">A</span> Annulé &nbsp;&nbsp;'+
        '<span class="lgi" style="background:#7f8c8d">S</span> Suspendu &nbsp;&nbsp;'+
        '<span class="lgi" style="background:#fff;border:1px solid #999"></span> Non planifié</div>';

    // Un seul signataire : le Directeur Général
    var signature='<table class="sg"><tbody>'+
        '<tr><td>Approuvé le</td></tr>'+
        '<tr><td>Le Directeur Général</td></tr>'+
        '<tr><td style="height:56px"></td></tr>'+
        '<tr><td style="font-weight:700">Général de Division Eric Tristan Franck MOUSSAVOU</td></tr>'+
        '</tbody></table>';

    var w=window.open('','_blank','width=1400,height=900');
    var doc='<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Agenda SMQ '+ANNEE+'</title>'+
        '<style>@page{size:A3 landscape;margin:6mm}'+
        '*{box-sizing:border-box}'+
        'body{font-family:Candara,Arial,sans-serif;font-size:9px;color:#03224c;margin:0;}'+
        '.ent{width:100%;border-bottom:3px solid #03224c;padding-bottom:8px;margin-bottom:10px;}'+
        '.ent .meta{float:right;text-align:right;font-size:10px;line-height:1.7;border:1px solid #9fb0c8;border-radius:6px;padding:6px 12px;}'+
        '.ent .bwrap{text-align:center;clear:none;}'+
        '.ent img{height:120px;max-width:92%;object-fit:contain;}'+
        'h2{color:#03224c;text-align:center;margin:8px 0;text-transform:uppercase;font-size:15px;letter-spacing:.5px;}'+
        'table.ag{border-collapse:collapse;width:100%;table-layout:fixed;}'+
        'table.ag th,table.ag td{border:1px solid #9fb0c8;text-align:center;padding:1px 2px;font-size:7.5px;overflow:hidden;}'+
        'table.ag thead th{background:#03224c;color:#fff;font-weight:700;}'+
        'table.ag thead th.mh{background:#1e4a8e;}'+
        'table.ag td.pt{font-weight:800;text-align:left;padding:3px 8px;font-size:9px;color:#03224c;}'+
        'table.ag .ac{width:170px;font-size:7.5px;}'+
        '.foot{display:flex;justify-content:space-between;align-items:flex-end;margin-top:14px;}'+
        '.lg{font-size:10px;}'+
        '.lgi{display:inline-block;width:22px;height:14px;border-radius:3px;color:#fff;text-align:center;font-weight:700;margin-right:3px;vertical-align:middle;}'+
        'table.sg{border-collapse:collapse;font-size:11px;min-width:340px;}'+
        'table.sg td{border:1px solid #666;padding:6px 16px;text-align:center;}'+
        '</style></head><body>'+
        '<div class="ent">'+
          '<div class="meta"><div><strong>QM-QUA-M2-I-I-067</strong></div>'+
          '<div>Version : 1</div><div>Édité le : '+dj+'</div></div>'+
          '<div class="bwrap"><img src="'+BANNER+'" alt="ANAC"></div>'+
        '</div>'+
        '<h2>Agenda des Activités du SMQ - Année '+ANNEE+'</h2>'+
        '<table class="ag">'+moisHead+'<tbody>'+body+'</tbody></table>'+
        '<div class="foot">'+
          '<div>'+legende+
            '<div style="margin-top:6px;color:#c0392b;font-weight:700;font-size:9px;">N.B : Les dates de réalisation sont définies par les pilotes.</div>'+
          '</div>'+
          '<div>'+signature+'</div>'+
        '</div>'+
        '<script>window.onload=function(){setTimeout(function(){window.print();},400);};<\/script>'+
        '</body></html>';
    w.document.write(doc); w.document.close(); w.focus();
}

// ══════ PLANIFIER (Admin) ══════
function ouvrirModalPlanifier(){
    document.getElementById('planStep1').style.display='';
    document.getElementById('planStep2').style.display='none';
    document.querySelector('input[name="planType"][value="processus"]').checked=true;
    $('#modalPlanifier').modal('show');
}

var _planCtx = {};       // {type, annee}
var _blocCounter = 0;    // compteur de blocs processus
var _ligneCounter = 0;   // compteur global de lignes activité
var _actLigneCtx = null; // ligne activité ciblée par le bouton +

// Étape 1 -> Étape 2
function planChargerGrille(){
    var type = document.querySelector('input[name="planType"]:checked').value;
    var an   = parseInt(document.getElementById('planAnnee').value,10);
    if(!an || an<2020){ Swal.fire({icon:'warning',title:'Année invalide',timer:1500,showConfirmButton:false}); return; }
    _planCtx={type:type,annee:an};
    var lbl = type==='processus'?'processus':'service';
    document.getElementById('planGrilleTitre').innerHTML='<i class="fas fa-calendar mr-1"></i>Planification par '+lbl+' - Année '+an;
    document.querySelectorAll('.planTypeLabel').forEach(function(el){ el.textContent=lbl; });
    // Réinitialiser les blocs
    document.getElementById('planBlocsContainer').innerHTML='';
    _blocCounter=0; _ligneCounter=0;
    ajouterBlocCible(); // premier bloc
    document.getElementById('planStep1').style.display='none';
    document.getElementById('planStep2').style.display='';
}
function planRetour(){ document.getElementById('planStep2').style.display='none'; document.getElementById('planStep1').style.display=''; }

// Ajoute un BLOC processus/service (sélecteur cible + ses lignes d'activités)
function ajouterBlocCible(){
    _blocCounter++;
    var bid=_blocCounter;
    var type=_planCtx.type;
    var lblType = type==='processus'?'Processus':'Service';
    var cibleOpts='<option value="">-- Choisir --</option>';
    if(type==='processus'){ PROCESSUS.forEach(function(p){ cibleOpts+='<option value="'+p.idprocessus+'">'+esc(p.codeprocessus+' - '+p.nomprocessus)+'</option>'; }); }
    else { SERVICES.forEach(function(s){ cibleOpts+='<option value="'+s.codeserv+'">'+esc(s.libserv)+'</option>'; }); }

    var div=document.createElement('div');
    div.className='plan-bloc';
    div.id='bloc-'+bid;
    div.innerHTML=
      '<div class="pb-head">'+
        '<span class="pb-num"><i class="fas fa-folder mr-1"></i>'+lblType+' '+bid+'</span>'+
        '<div class="pb-sel">'+
          '<select class="form-control form-control-sm bloc-cible" data-bloc="'+bid+'">'+cibleOpts+'</select>'+
        '</div>'+
        '<button type="button" class="btn btn-sm btn-outline-danger pb-remove" onclick="supprimerBloc('+bid+')" title="Supprimer ce bloc"><i class="fas fa-trash"></i></button>'+
      '</div>'+
      '<div class="pb-lignes" id="blocLignes-'+bid+'"></div>'+
      '<button class="btn btn-sm btn-outline-success btn-block mt-1" onclick="ajouterLigneActivite('+bid+')">'+
        '<i class="fas fa-plus-circle mr-1"></i>Ajouter une activité</button>';
    document.getElementById('planBlocsContainer').appendChild(div);

    // Select2 sur le sélecteur de cible (recherche facilitée)
    var cSel=div.querySelector('.bloc-cible');
    if($.fn.select2){
        $(cSel).select2({dropdownParent:$('#modalPlanifier'), width:'100%', placeholder:'-- Choisir --'});
    }
    cSel.addEventListener('change',function(){
        var cible=this.value;
        var cont=document.getElementById('blocLignes-'+bid);
        cont.innerHTML='';
        if(!cible){ ajouterLigneActivite(bid); return; }
        $.get('ajax_planning_activite.php',{action:'get_agenda',type:_planCtx.type,cible:cible,annee:_planCtx.annee},function(res){
            var data=(res.success&&res.data)?res.data:{};
            var actIds=Object.keys(data);
            if(actIds.length===0){ ajouterLigneActivite(bid); }
            else { actIds.forEach(function(ida){ ajouterLigneActivite(bid, ida, data[ida]); }); }
        },'json').fail(function(){ ajouterLigneActivite(bid); });
    });
    // Une première ligne vide
    ajouterLigneActivite(bid);
}
function supprimerBloc(bid){
    var el=document.getElementById('bloc-'+bid);
    if(el) el.remove();
    if(document.querySelectorAll('#planBlocsContainer .plan-bloc').length===0) ajouterBlocCible();
}

// Ajoute une ligne ACTIVITE dans un bloc donné
function ajouterLigneActivite(bid, preselActId, preselSemaines){
    _ligneCounter++;
    var id=_ligneCounter;
    var actOpts='<option value="">-- Choisir une activité --</option>';
    ACTIVITES.forEach(function(a){ actOpts+='<option value="'+a.idactivite+'"'+(String(preselActId)===String(a.idactivite)?' selected':'')+'>'+esc(a.libelle)+'</option>'; });

    var div=document.createElement('div');
    div.className='plan-ligne';
    div.id='pl-'+id;
    div.setAttribute('data-bloc',bid);
    div.innerHTML=
        '<button class="pl-remove" onclick="supprimerLigneActivite('+id+')" title="Supprimer cette activité"><i class="fas fa-times"></i></button>'+
        '<div class="pl-head">'+
          '<div style="min-width:280px;flex:1;"><label class="small font-weight-bold mb-1">Activité</label>'+
            '<div style="display:flex;gap:6px;">'+
              '<select class="form-control form-control-sm pl-activite" style="flex:1;">'+actOpts+'</select>'+
              '<button type="button" class="btn btn-sm btn-success" onclick="ouvrirModalActivite('+id+')" title="Créer une activité absente"><i class="fas fa-plus"></i></button>'+
            '</div>'+
          '</div>'+
        '</div>'+
        '<div><table class="mini-agenda" id="mini-'+id+'"></table></div>';
    document.getElementById('blocLignes-'+bid).appendChild(div);
    // Select2 sur le sélecteur d'activité (recherche facilitée)
    if($.fn.select2){
        $(div.querySelector('.pl-activite')).select2({dropdownParent:$('#modalPlanifier'), width:'100%', placeholder:'-- Choisir une activité --'});
    }
    buildMiniGrille(id);
    if(preselSemaines){
        var tbl=document.getElementById('mini-'+id);
        Object.keys(preselSemaines).forEach(function(sem){
            var td=tbl.querySelector('.sc[data-sem="'+sem+'"]');
            if(td){ td.classList.add('on'); td.innerHTML='<i class="fas fa-check"></i>';
                if(preselSemaines[sem].statut==='Réalisé'){ td.classList.add('lock'); td.title='Réalisé - verrouillé'; } }
        });
    }
}
function supprimerLigneActivite(id){
    var el=document.getElementById('pl-'+id);
    var bid=el?el.getAttribute('data-bloc'):null;
    if(el) el.remove();
    if(bid && document.querySelectorAll('#blocLignes-'+bid+' .plan-ligne').length===0) ajouterLigneActivite(bid);
}

function buildMiniGrille(id){
    var html='<thead><tr>';
    for(var m=1;m<=12;m++){ var span=MOIS_SEM[m][1]-MOIS_SEM[m][0]+1; html+='<th class="mois-h" colspan="'+span+'">'+MOIS_NOMS[m]+'</th>'; }
    html+='</tr><tr>';
    for(var s=1;s<=52;s++){ html+='<th>S'+String(s).padStart(2,'0')+'</th>'; }
    html+='</tr></thead><tbody><tr>';
    for(var s=1;s<=52;s++){ html+='<td class="sc" data-sem="'+s+'" onclick="toggleMini(this)"></td>'; }
    html+='</tr></tbody>';
    document.getElementById('mini-'+id).innerHTML=html;
}
function toggleMini(td){
    if(td.classList.contains('lock')) return;
    var on=td.classList.toggle('on');
    td.innerHTML = on?'<i class="fas fa-check"></i>':'';
}

// Enregistre TOUS les blocs (plusieurs processus à la fois)
function enregistrerPlanif(){
    // Regrouper par cible
    var parCible={};           // cible -> [{idactivite,semaine}]
    var erreur=null;
    document.querySelectorAll('#planBlocsContainer .plan-bloc').forEach(function(bloc){
        if(erreur) return;
        var cible=bloc.querySelector('.bloc-cible').value;
        var lignes=bloc.querySelectorAll('.plan-ligne');
        // Un bloc avec au moins une activité cochée doit avoir une cible
        var aDesCoches=false;
        lignes.forEach(function(l){ if(l.querySelector('.mini-agenda .sc.on')) aDesCoches=true; });
        if(!cible){
            if(aDesCoches){ erreur='Choisissez le '+_planCtx.type+' pour chaque bloc renseigné.'; }
            return;
        }
        var vus={};
        lignes.forEach(function(ligne){
            var act=ligne.querySelector('.pl-activite').value;
            if(!act) return;
            if(vus[act]){ erreur='La même activité est en double dans un bloc. Fusionnez-la.'; return; }
            vus[act]=true;
            var sems=ligne.querySelectorAll('.mini-agenda .sc.on');
            if(sems.length===0) return;
            if(!parCible[cible]) parCible[cible]=[];
            sems.forEach(function(td){ parCible[cible].push({idactivite:act,semaine:td.getAttribute('data-sem')}); });
        });
    });
    if(erreur){ Swal.fire({icon:'warning',title:'Vérification',text:erreur,confirmButtonColor:'#03224c'}); return; }
    var cibles=Object.keys(parCible);
    if(cibles.length===0){ Swal.fire({icon:'warning',title:'Rien à enregistrer',text:'Choisissez au moins un '+_planCtx.type+', une activité et cochez des semaines.',confirmButtonColor:'#03224c'}); return; }

    document.getElementById('btnSavePlanif').disabled=true;
    var done=0,total=cibles.length,okCount=0,errMsg='';
    cibles.forEach(function(cible){
        $.ajax({url:'ajax_planning_activite.php',method:'POST',dataType:'json',
            data:{action:'save_planif_multi',csrf:CSRF,type:_planCtx.type,cible:cible,annee:_planCtx.annee,items:JSON.stringify(parCible[cible])},
            success:function(res){ if(res.success) okCount++; else errMsg=res.message||'Erreur'; },
            error:function(){ errMsg='Erreur réseau'; },
            complete:function(){
                done++;
                if(done===total){
                    document.getElementById('btnSavePlanif').disabled=false;
                    if(okCount===total){
                        Swal.fire({icon:'success',title:'Planification enregistrée',text:okCount+' '+_planCtx.type+'(s) planifié(s).',timer:2200,showConfirmButton:false}).then(function(){ $('#modalPlanifier').modal('hide'); chargerAgendaGlobal(); });
                    } else {
                        Swal.fire({icon:'error',title:'Erreur partielle',text:errMsg||(okCount+'/'+total+' enregistrés')});
                    }
                }
            }
        });
    });
}

// ══════ Nouvelle activité ══════
function ouvrirModalActivite(ligneId){ _actLigneCtx=ligneId||null; document.getElementById('newActLibelle').value=''; document.getElementById('newActCode').value=''; $('#modalActivite').modal('show'); }
function enregistrerActivite(){
    var lib=document.getElementById('newActLibelle').value.trim();
    var code=document.getElementById('newActCode').value.trim();
    if(!lib){ Swal.fire({icon:'warning',title:'Libellé requis',timer:1500,showConfirmButton:false}); return; }
    $.ajax({url:'ajax_planning_activite.php',method:'POST',dataType:'json',
        data:{action:'add_activite',csrf:CSRF,libelle:lib,code:code},
        success:function(res){
            if(res.success){
                ACTIVITES.push({idactivite:res.idactivite,libelle:lib,code_activite:code});
                // Ajouter l'option à TOUS les sélecteurs d'activité (tous blocs) + maj select2
                document.querySelectorAll('#planBlocsContainer .pl-activite').forEach(function(sel){
                    var o=new Option(lib,res.idactivite); sel.add(o);
                    if($.fn.select2 && $(sel).hasClass('select2-hidden-accessible')) $(sel).trigger('change.select2');
                });
                if(_actLigneCtx){
                    var s=document.querySelector('#pl-'+_actLigneCtx+' .pl-activite');
                    if(s){ s.value=res.idactivite; if($.fn.select2 && $(s).hasClass('select2-hidden-accessible')) $(s).trigger('change'); }
                }
                $('#modalActivite').modal('hide');
                Swal.fire({icon:'success',title:'Activité ajoutée',timer:1400,showConfirmButton:false});
            } else { Swal.fire({icon:'error',title:'Erreur',text:res.message||'Echec'}); }
        },
        error:function(){ Swal.fire({icon:'error',title:'Erreur réseau'}); }
    });
}

// ══════ Activités échues (Admin) ══════
var _echuesData=[];
function ouvrirModalEchues(){
    document.getElementById('echuesContainer').innerHTML='<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-danger"></i></div>';
    $('#modalEchues').modal('show');
    $.get('ajax_planning_activite.php',{action:'get_echues',annee:ANNEE},function(res){
        if(!res.success){ document.getElementById('echuesContainer').innerHTML='<div class="alert alert-danger">'+esc(res.message||'Erreur')+'</div>'; return; }
        _echuesData=res.data||[];
        document.getElementById('echuesCount').textContent=_echuesData.length;
        afficherEchues(_echuesData);
    },'json').fail(function(){ document.getElementById('echuesContainer').innerHTML='<div class="alert alert-danger text-center">Erreur réseau.</div>'; });
}
function afficherEchues(data){
    if(!data.length){
        document.getElementById('echuesContainer').innerHTML='<div class="text-center py-5"><i class="fas fa-check-circle fa-3x mb-3 text-success d-block"></i><strong>Aucune activité échue.</strong><br><small class="text-muted">Tout est à jour.</small></div>';
        return;
    }
    var html='<div class="table-responsive" style="border-radius:10px;overflow:hidden;box-shadow:0 3px 12px rgba(0,0,0,.08);">'+
        '<table class="table table-hover mb-0" style="font-size:13px;"><thead style="background:#c0392b;color:#fff;"><tr>'+
        '<th>Processus / Service</th><th>Activité</th><th style="width:70px;">Semaine</th>'+
        '<th style="width:110px;">Date prévue</th><th style="width:90px;">Retard</th><th style="width:90px;" class="text-center">Action</th>'+
        '</tr></thead><tbody id="echuesTbody">';
    data.forEach(function(a){
        var srch=((a.titre||'')+' '+(a.activite||'')).toLowerCase();
        html+='<tr data-search="'+srch+'">'+
            '<td style="font-weight:600;">'+esc(a.titre||'-')+'</td>'+
            '<td>'+esc(a.activite||'-')+'</td>'+
            '<td class="text-center"><span style="background:#03224c;color:#fff;border-radius:12px;padding:2px 8px;font-size:11px;">S'+String(a.semaine).padStart(2,'0')+'</span></td>'+
            '<td>'+esc(a.date_prevue_fmt||'-')+'</td>'+
            '<td><span style="background:#f8d7da;color:#721c24;border-radius:12px;padding:2px 8px;font-size:11px;font-weight:700;">+'+a.retard_jours+' j</span></td>'+
            '<td class="text-center"><button class="btn btn-sm btn-danger" onclick="ouvrirDatePrevue('+a.idplanning+','+a.semaine+','+a.idactivite+')" title="Traiter"><i class="fas fa-calendar-check"></i></button></td>'+
            '</tr>';
    });
    html+='</tbody></table></div>';
    document.getElementById('echuesContainer').innerHTML=html;
}
function echuesFilter(q){
    q=(q||'').toLowerCase().trim();
    var tb=document.getElementById('echuesTbody'); if(!tb) return;
    var n=0;
    tb.querySelectorAll('tr').forEach(function(tr){
        var show=!q||(tr.getAttribute('data-search')||'').indexOf(q)!==-1;
        tr.style.display=show?'':'none'; if(show) n++;
    });
    document.getElementById('echuesCount').textContent=n;
}

// ══════ Date de réalisation (Pilote) ══════
var _dpCtx={}; // {idplanning,semaine,idactivite,statutActuel}
function ouvrirDatePrevue(idplanning, semaine, idactivite){
    var bornes = isoWeekDates(ANNEE, semaine);
    var act = (ACTIVITES.find(function(a){return a.idactivite==idactivite;})||{}).libelle||'';
    _dpCtx={idplanning:idplanning,semaine:semaine,idactivite:idactivite,statutActuel:'Planifié'};
    document.getElementById('dpIdPlanning').value=idplanning;
    document.getElementById('dpTitre').textContent='Suivi - '+act;
    document.getElementById('dpInfo').innerHTML='<strong>Activité :</strong> '+esc(act)+'<br><strong>Semaine :</strong> S'+String(semaine).padStart(2,'0')+
        ' ('+bornes.min+' au '+bornes.max+')<br>La date prévue doit être <strong>dans cette semaine</strong>.';
    var dp=document.getElementById('dpDate');
    dp.min=bornes.iso_min; dp.max=bornes.iso_max; dp.value='';
    document.getElementById('dpDateReal').value='';
    document.getElementById('dpPreuve').value='';
    document.getElementById('dpPreuveLink').innerHTML='';
    document.getElementById('dpMotif').value='';
    document.getElementById('dpReadonlyBanner').style.display='none';

    $.get('ajax_planning_activite.php',{action:'get_planning',id:idplanning},function(res){
        if(res.success && res.data){
            var d=res.data; _dpCtx.statutActuel=d.statut||'Planifié';
            if(d.date_prevue) dp.value=d.date_prevue;
            document.getElementById('dpStatut').value=d.statut||'Planifié';
            if(d.date_realisation) document.getElementById('dpDateReal').value=d.date_realisation;
            if(d.preuve_livrable){ document.getElementById('dpPreuve').value=d.preuve_livrable; majPreuveLink(d.preuve_livrable); }
            if(d.motif) document.getElementById('dpMotif').value=d.motif;
            dpOnStatutChange();
            appliquerPermissionsDate(d);
        }
        if(IS_ADMIN){ dpRemplirMois(semaine); }
    },'json');
    $('#modalDatePrevue').modal('show');
}

// Applique les règles de permission dans la modale
function appliquerPermissionsDate(d){
    var estRealise = (d.statut==='Réalisé');
    var estReporte = (d.statut==='Reporté');
    var datePassee = false;
    if(d.date_prevue){ datePassee = (new Date(d.date_prevue) < new Date(new Date().toDateString())); }
    var lecture = false;

    // Reporté -> lecture seule : afficher anciennes + nouvelles infos
    if(estReporte){
        lecture=true;
        var infoRep='<i class="fas fa-share mr-1"></i><strong>Activité reportée</strong> - consultation uniquement.';
        // Ancienne planification : semaine + mois + année
        var moisAnc=1; for(var mm=1;mm<=12;mm++){ if(_dpCtx.semaine>=MOIS_SEM[mm][0]&&_dpCtx.semaine<=MOIS_SEM[mm][1]){moisAnc=mm;break;} }
        infoRep+='<hr style="margin:6px 0;"><strong>Ancienne planification :</strong> Semaine S'+String(_dpCtx.semaine).padStart(2,'0')+' - '+MOIS_NOMS[moisAnc]+' '+ANNEE;
        if(d.date_prevue){ infoRep+=' (date prévue '+d.date_prevue.split('-').reverse().join('/')+')'; }
        // Nouvelle semaine : semaine + mois + année
        if(d.report_vers_semaine){
            var moisRep = d.report_vers_mois || (function(){for(var mm=1;mm<=12;mm++){if(d.report_vers_semaine>=MOIS_SEM[mm][0]&&d.report_vers_semaine<=MOIS_SEM[mm][1])return mm;}return 12;})();
            infoRep+='<br><strong>Reportée vers :</strong> Semaine S'+String(d.report_vers_semaine).padStart(2,'0')+' - '+MOIS_NOMS[moisRep]+' '+ANNEE;
        }
        if(d.date_report){ infoRep+='<br><small class="text-muted">Report effectué le '+esc(d.date_report)+'</small>'; }
        document.getElementById('dpReadonlyBanner').style.display='';
        document.getElementById('dpReadonlyBanner').innerHTML=infoRep;
    }
    // Réalisé -> tout grisé, lecture seule
    else if(estRealise){ lecture=true; document.getElementById('dpReadonlyBanner').style.display='';
        document.getElementById('dpReadonlyBanner').innerHTML='<i class="fas fa-lock mr-1"></i>Cette activité est déjà <strong>réalisée</strong> : consultation en lecture seule.'; }
    // Pilote (non admin) : ne peut pas modifier une date prévue déjà passée
    else if(!IS_ADMIN && datePassee){
        lecture=true;
        document.getElementById('dpReadonlyBanner').style.display='';
        document.getElementById('dpReadonlyBanner').innerHTML='<i class="fas fa-lock mr-1"></i>La date prévue est dépassée : seul un administrateur peut la modifier ou la décaler.';
    }

    ['dpDate','dpStatut','dpDateReal','dpMotif','dpPreuve'].forEach(function(idf){
        var el=document.getElementById(idf); if(el){ el.disabled=lecture; }
    });
    document.getElementById('btnSaveDate').style.display = lecture ? 'none' : '';
    // Décalage réservé admin, jamais sur Réalisé/Reporté
    var dec=document.getElementById('dpDecalageZone');
    if(dec){ dec.style.display = (IS_ADMIN && !estRealise && !estReporte) ? '' : 'none'; }
}

function dpOnStatutChange(){
    var st=document.getElementById('dpStatut').value;
    document.getElementById('dpDateRealZone').style.display = (st==='Réalisé')?'':'none';
    document.getElementById('dpMotifZone').style.display = (st==='Annulé'||st==='Suspendu')?'':'none';
}
// Affiche un lien cliquable si la preuve est une URL/chemin
function majPreuveLink(v){
    var zone=document.getElementById('dpPreuveLink'); if(!zone) return;
    v=(v||'').trim();
    if(v && (/^https?:\/\//i.test(v) || /^\\\\/.test(v) || /^\//.test(v))){
        zone.innerHTML='<a href="'+esc(v)+'" target="_blank" style="font-size:12px;"><i class="fas fa-external-link-alt mr-1"></i>Ouvrir la preuve</a>';
    } else { zone.innerHTML=''; }
}
document.addEventListener('input',function(e){ if(e.target && e.target.id==='dpPreuve') majPreuveLink(e.target.value); });

// Remplir mois/semaine pour le décalage (admin)
function dpRemplirMois(semActuelle){
    var selM=document.getElementById('dpDecMois'); if(!selM) return;
    selM.innerHTML='';
    for(var m=1;m<=12;m++){ selM.innerHTML+='<option value="'+m+'">'+MOIS_NOMS[m]+'</option>'; }
    // mois de la semaine actuelle
    var moisAct=1; for(var m=1;m<=12;m++){ if(semActuelle>=MOIS_SEM[m][0]&&semActuelle<=MOIS_SEM[m][1]){moisAct=m;break;} }
    selM.value=moisAct; dpRemplirSemaines();
}
function dpRemplirSemaines(){
    var m=parseInt(document.getElementById('dpDecMois').value,10);
    var selS=document.getElementById('dpDecSemaine'); selS.innerHTML='';
    for(var s=MOIS_SEM[m][0];s<=MOIS_SEM[m][1];s++){ selS.innerHTML+='<option value="'+s+'">S'+String(s).padStart(2,'0')+'</option>'; }
}
function decalerSemaine(){
    if(!IS_ADMIN) return;
    var nouvelleSem=parseInt(document.getElementById('dpDecSemaine').value,10);
    if(nouvelleSem===_dpCtx.semaine){ Swal.fire({icon:'info',title:'Même semaine',text:'Choisissez une semaine différente.',timer:1600,showConfirmButton:false}); return; }
    Swal.fire({
        title:'Décaler cette activité ?',
        html:'De <strong>S'+String(_dpCtx.semaine).padStart(2,'0')+'</strong> vers <strong>S'+String(nouvelleSem).padStart(2,'0')+'</strong>.<br>L\'ancienne semaine sera supprimée.',
        icon:'question',showCancelButton:true,confirmButtonColor:'#e67e22',cancelButtonText:'Annuler',confirmButtonText:'Décaler'
    }).then(function(r){
        if(!r.isConfirmed) return;
        $.ajax({url:'ajax_planning_activite.php',method:'POST',dataType:'json',
            data:{action:'decaler_semaine',csrf:CSRF,id:_dpCtx.idplanning,nouvelle_semaine:nouvelleSem},
            success:function(res){
                if(res.success){ Swal.fire({icon:'success',title:'Décalé',timer:1500,showConfirmButton:false}).then(function(){ $('#modalDatePrevue').modal('hide'); chargerAgendaGlobal(); }); }
                else { Swal.fire({icon:'error',title:'Erreur',text:res.message||'Echec'}); }
            },
            error:function(){ Swal.fire({icon:'error',title:'Erreur réseau'}); }
        });
    });
}

function enregistrerDatePrevue(){
    var id=document.getElementById('dpIdPlanning').value;
    var date=document.getElementById('dpDate').value;
    var statut=document.getElementById('dpStatut').value;
    var dateReal=document.getElementById('dpDateReal').value;
    var motif=document.getElementById('dpMotif').value.trim();
    var preuve=document.getElementById('dpPreuve').value.trim();
    // Date requise seulement pour Planifié et Réalisé
    if((statut==='Planifié'||statut==='Réalisé') && !date){ Swal.fire({icon:'warning',title:'Date prévue requise',timer:1600,showConfirmButton:false}); return; }
    if(statut==='Réalisé' && !dateReal){ Swal.fire({icon:'warning',title:'Date effective requise',timer:1800,showConfirmButton:false}); return; }
    if((statut==='Annulé'||statut==='Suspendu') && !motif){ Swal.fire({icon:'warning',title:'Motif requis',text:'Précisez le motif pour ce statut.',confirmButtonColor:'#03224c'}); return; }
    document.getElementById('btnSaveDate').disabled=true;
    $.ajax({url:'ajax_planning_activite.php',method:'POST',dataType:'json',
        data:{action:'set_date',csrf:CSRF,id:id,date_prevue:date,statut:statut,date_realisation:dateReal,motif:motif,preuve:preuve},
        success:function(res){
            document.getElementById('btnSaveDate').disabled=false;
            if(res.success){ Swal.fire({icon:'success',title:'Enregistré',timer:1600,showConfirmButton:false}).then(function(){ $('#modalDatePrevue').modal('hide'); chargerAgendaGlobal(); }); }
            else { Swal.fire({icon:'error',title:'Erreur',text:res.message||'Echec'}); }
        },
        error:function(){ document.getElementById('btnSaveDate').disabled=false; Swal.fire({icon:'error',title:'Erreur réseau'}); }
    });
}

// ══════ Utilitaires ══════
function esc(s){ return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }
// Dates ISO d'une semaine donnée (lundi->dimanche)
function isoWeekDates(year, week){
    var simple=new Date(year,0,1+(week-1)*7);
    var dow=simple.getDay();
    var monday=new Date(simple);
    if(dow<=4) monday.setDate(simple.getDate()-simple.getDay()+1);
    else monday.setDate(simple.getDate()+8-simple.getDay());
    var sunday=new Date(monday); sunday.setDate(monday.getDate()+6);
    function iso(d){ return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0'); }
    function fr(d){ return String(d.getDate()).padStart(2,'0')+'/'+String(d.getMonth()+1).padStart(2,'0')+'/'+d.getFullYear(); }
    return {iso_min:iso(monday),iso_max:iso(sunday),min:fr(monday),max:fr(sunday)};
}
</script>
</body></html>