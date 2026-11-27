<?php
/**
 * risques_opportunites.php
 * -----------------------------------------------------------------------------
 * Module « Gestion des risques et opportunités » (QLOG SMQ).
 *
 * Habilitation :
 *   - Administrateur et cellule qualite (acc_acces_total) : voient tout et
 *     valident les actions.
 *   - Pilote : ne voit/gere que les RO rattaches a ses processus affectes ou a
 *     son service.
 *
 * Securite : controle d'acces serveur, CSRF, PDO prepare, sortie echappee.
 */

require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");
require_once('acces_processus.php');
require_once('ro_commun.php');

$csrf   = acc_csrf_token();
$isCQ   = acc_acces_total();                 // cellule qualite / administrateur
$codeservUser = $_SESSION['codeserv'] ?? '';
$numatUser    = $_SESSION['numat'] ?? '';

// ---- Liste des risques (filtree par habilitation) --------------------------
$accList = acc_clause_proc_ou_service('ro.idprocessus', 'ro.codeserv_direct', $codeservUser);

// Colonne numat_maj (dernier modificateur) presente ? Sinon on se rabat sur le createur.
$hasNumatMaj = false;
try { $pdo->query("SELECT numat_maj FROM risque_opportunite_smq LIMIT 0"); $hasNumatMaj = true; }
catch (Throwable $e) { $hasNumatMaj = false; }
$selMaj     = $hasNumatMaj ? "ro.numat_maj," : "NULL AS numat_maj,";
$selMajNom  = $hasNumatMaj ? "um.nomag AS maj_nom, um.prenag AS maj_prenom," : "NULL AS maj_nom, NULL AS maj_prenom,";
$joinMaj    = $hasNumatMaj ? "LEFT JOIN user_smq um ON um.numat = ro.numat_maj" : "";

$sqlList = "SELECT ro.idro, ro.idprocessus, ro.codeserv_direct, ro.description_risque,
                   ro.probabilite, ro.gravite, ro.criticite_initiale,
                   ro.criticite_residuelle, ro.niveau_exposition, ro.mode_degrade,
                   ro.datesaizi, ro.date_maj, ro.numat, {$selMaj}
                   uc.nomag AS cre_nom, uc.prenag AS cre_prenom, {$selMajNom}
                   p.codeprocessus, p.nomprocessus, s.abrevserv, s.libserv,
                   (SELECT COUNT(*) FROM ro_action_smq a WHERE a.idro = ro.idro) AS nb_actions,
                   (SELECT COUNT(*) FROM ro_action_smq a WHERE a.idro = ro.idro AND a.statut_validation='En attente') AS nb_attente,
                   (SELECT COUNT(*) FROM ro_action_smq a WHERE a.idro = ro.idro AND a.statut_validation='Valide') AS nb_valide,
                   (SELECT COUNT(*) FROM ro_action_smq a WHERE a.idro = ro.idro AND a.statut_validation='Rejete') AS nb_rejete
            FROM risque_opportunite_smq ro
            LEFT JOIN processus_smq p ON p.idprocessus = ro.idprocessus
            LEFT JOIN service_anac s  ON s.codeserv = ro.codeserv_direct
            LEFT JOIN user_smq uc ON uc.numat = ro.numat
            {$joinMaj}
            WHERE 1=1 " . $accList['sql'] . "
            ORDER BY ro.idro DESC";
$stL = $pdo->prepare($sqlList);
$stL->execute($accList['params']);
$risques = $stL->fetchAll(PDO::FETCH_ASSOC);

// ---- KPI (sur l'ensemble filtre) -------------------------------------------
$kpi = ['total' => 0, 'inacceptable' => 0, 'surveillance' => 0, 'acceptable' => 0, 'attente' => 0];
foreach ($risques as $r) {
    $kpi['total']++;
    if ($r['niveau_exposition'] === 'INACCEPTABLE') $kpi['inacceptable']++;
    elseif ($r['niveau_exposition'] === 'SURVEILLANCE') $kpi['surveillance']++;
    elseif ($r['niveau_exposition'] === 'ACCEPTABLE') $kpi['acceptable']++;
    $kpi['attente'] += (int)$r['nb_attente'];
}

// ---- Processus habilites (pour le formulaire) ------------------------------
if (acc_acces_total()) {
    $processus = $pdo->query(
        "SELECT idprocessus, codeprocessus, nomprocessus FROM processus_smq ORDER BY codeprocessus")
        ->fetchAll(PDO::FETCH_ASSOC);
} else {
    $procsAut = acc_processus_autorises();
    if (empty($procsAut)) {
        $processus = [];
    } else {
        $ph = implode(',', array_fill(0, count($procsAut), '?'));
        $sp = $pdo->prepare("SELECT idprocessus, codeprocessus, nomprocessus FROM processus_smq
                             WHERE idprocessus IN ($ph) ORDER BY codeprocessus");
        $sp->execute(array_map('intval', $procsAut));
        $processus = $sp->fetchAll(PDO::FETCH_ASSOC);
    }
}

// ---- Services (mode rattachement direct) -----------------------------------
if ($isCQ) {
    $services = $pdo->query("SELECT codeserv, abrevserv, libserv FROM service_anac WHERE codeserv != 1 ORDER BY libserv")
        ->fetchAll(PDO::FETCH_ASSOC);
} else {
    $sv = $pdo->prepare("SELECT codeserv, abrevserv, libserv FROM service_anac WHERE codeserv = ?");
    $sv->execute([(int)$codeservUser]);
    $services = $sv->fetchAll(PDO::FETCH_ASSOC);
}

// ---- Responsables (lignes d'action) ----------------------------------------
$responsables = $pdo->query("SELECT idresponsable, responsable FROM responsable_action_smq ORDER BY responsable")
    ->fetchAll(PDO::FETCH_ASSOC);

// ---- Compteur « actions a valider » (cellule qualite) ----------------------
$nbAttenteGlobal = 0;
if ($isCQ) {
    $nbAttenteGlobal = (int)$pdo->query(
        "SELECT COUNT(*) FROM ro_action_smq WHERE statut_validation='En attente'")->fetchColumn();
}

// ---- Compteur notifications non lues (utilisateur) -------------------------
$nbNotif = 0;
if ($numatUser !== '') {
    $sn = $pdo->prepare("SELECT COUNT(*) FROM notification_ro_smq WHERE numat_destinataire = ? AND lu = 0");
    $sn->execute([(int)$numatUser]);
    $nbNotif = (int)$sn->fetchColumn();
}

function ro_badge_exposition(?string $exp): string
{
    $c = ro_couleurs_exposition($exp);
    $txt = $exp ?: '-';
    return '<span style="background:' . $c['bg'] . ';color:' . $c['fg'] . ';border:1px solid ' . $c['bd']
         . ';border-radius:12px;padding:3px 10px;font-size:11px;font-weight:700;white-space:nowrap;">'
         . htmlspecialchars($txt) . '</span>';
}
?>
<?php include("menu.php"); ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap4.min.css">
<style>
:root{--anac:#03224c;--anac2:#1e4a8e;}
.card-ro{border:none;border-radius:14px;box-shadow:0 6px 24px rgba(0,0,0,.08);overflow:hidden;margin-bottom:18px;}
.hdr-ro{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;padding:14px 20px;}
.kpi-ro{border-radius:12px;padding:14px;text-align:center;color:#fff;transition:.2s;min-height:96px;}
.kpi-ro:hover{transform:translateY(-3px);}
.kpi-ro .val{font-size:26px;font-weight:800;line-height:1;}
.kpi-ro .lbl{font-size:11px;font-weight:600;opacity:.92;margin-top:6px;}
.tbl-ro thead th{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;border:none;padding:11px 9px;font-size:12px;}
.tbl-ro tbody tr:hover{background:#f0f4ff;}
.tbl-ro td{font-size:12.5px;vertical-align:middle;}
/* Stepper */
.ro-steps{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px;}
.ro-step{flex:1;min-width:150px;border:2px solid #dee2e6;border-radius:10px;padding:10px 12px;cursor:pointer;
         background:#fff;transition:.2s;display:flex;align-items:center;gap:10px;}
.ro-step .num{width:30px;height:30px;border-radius:50%;background:#e9ecef;color:#495057;display:flex;
         align-items:center;justify-content:center;font-weight:800;flex:0 0 auto;}
.ro-step .txt{font-size:12px;font-weight:700;color:#495057;line-height:1.2;}
.ro-step.active{border-color:var(--anac);background:#eef3ff;}
.ro-step.active .num{background:var(--anac);color:#fff;}
.ro-step.done .num{background:#28a745;color:#fff;}
.ro-step.done{border-color:#28a745;}
.ro-pane{display:none;}
.ro-pane.show{display:block;animation:roFade .25s ease;}
@keyframes roFade{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
.ro-field label{font-size:11px;font-weight:700;text-transform:uppercase;color:#6c757d;margin-bottom:3px;}
.ro-field textarea,.ro-field select,.ro-field input{font-size:13px;}
.ro-calc{background:#f8f9fa;border:1px solid #e3e6ea;border-radius:8px;padding:10px;text-align:center;}
.ro-calc .lbl{font-size:10px;text-transform:uppercase;color:#6c757d;font-weight:700;}
.ro-calc .val{font-size:20px;font-weight:800;color:var(--anac);}
.ro-conseil{display:flex;gap:12px;align-items:flex-start;border-radius:10px;padding:12px 14px;margin-top:6px;
            border-left:5px solid #ced4da;background:#f8f9fa;animation:roFade .25s ease;}
.ro-conseil .ic{font-size:20px;flex:0 0 auto;margin-top:2px;}
.ro-conseil .tx .t{font-weight:800;font-size:14px;}
.ro-conseil .tx .d{font-size:12.5px;margin-top:2px;}
/* Select2 : harmoniser la hauteur avec les champs Bootstrap */
.modal .select2-container--default .select2-selection--single{height:calc(1.5em + .5rem + 2px);border:1px solid #ced4da;border-radius:.2rem;}
.modal .select2-container--default .select2-selection--single .select2-selection__rendered{line-height:calc(1.5em + .4rem);font-size:13px;}
.modal .select2-container--default .select2-selection--single .select2-selection__arrow{height:calc(1.5em + .4rem);}
.action-row{border:1px solid #e3e6ea;border-radius:10px;padding:12px;margin-bottom:10px;background:#fcfdff;}
.badge-attente{background:#fff3cd;color:#856404;border-radius:10px;padding:2px 8px;font-size:11px;font-weight:700;}
.badge-valide{background:#d4edda;color:#155724;border-radius:10px;padding:2px 8px;font-size:11px;font-weight:700;}
.badge-rejete{background:#f8d7da;color:#721c24;border-radius:10px;padding:2px 8px;font-size:11px;font-weight:700;}
.ro-bell{position:relative;}
.ro-bell .count{position:absolute;top:-8px;right:-8px;background:#dc3545;color:#fff;border-radius:50%;
         font-size:10px;font-weight:800;padding:1px 6px;}
.ro-infobulle .count{position:absolute;top:-8px;right:-8px;background:#ff9800;color:#fff;border-radius:50%;
         font-size:10px;font-weight:800;padding:1px 6px;}
</style>
</div></aside>
<div class="content-wrapper">
<section class="content-header"><div class="container-fluid">
  <h1 style="color:var(--anac);font-weight:700">
    <i class="fas fa-shield-halved mr-2"></i>Gestion des risques et opportunités
    <small class="ml-2" style="font-size:14px;color:var(--anac2);">Registre des risques par processus</small>
  </h1>
</div></section>

<section class="content"><div class="container-fluid">

<!-- KPIs -->
<div class="row mb-2">
  <?php
  $cards = [
    ['v'=>$kpi['total'],       'l'=>'Risques (total)',       'g1'=>'#03224c','g2'=>'#1e4a8e','i'=>'fa-list-check'],
    ['v'=>$kpi['inacceptable'],'l'=>'Inacceptables',          'g1'=>'#c0392b','g2'=>'#e74c3c','i'=>'fa-triangle-exclamation'],
    ['v'=>$kpi['surveillance'],'l'=>'En surveillance',        'g1'=>'#d68910','g2'=>'#f39c12','i'=>'fa-eye'],
    ['v'=>$kpi['acceptable'],  'l'=>'Acceptables',            'g1'=>'#1e8449','g2'=>'#28a745','i'=>'fa-circle-check'],
    ['v'=>$kpi['attente'],     'l'=>'Actions en attente',     'g1'=>'#6d4c41','g2'=>'#8d6e63','i'=>'fa-hourglass-half'],
  ];
  $filtres = ['total'=>'','Inacceptables'=>'INACCEPTABLE','En surveillance'=>'SURVEILLANCE','Acceptables'=>'ACCEPTABLE'];
  foreach ($cards as $c):
    $f = $filtres[$c['l']] ?? ($c['l']==='Risques (total)' ? 'TOTAL' : ($c['l']==='Actions en attente' ? 'ATTENTE' : ''));
  ?>
  <div class="col-md col-6 mb-2">
    <div class="kpi-ro" title="Cliquer pour filtrer le tableau" style="cursor:pointer;background:linear-gradient(135deg,<?php echo $c['g1'];?>,<?php echo $c['g2'];?>);"
         onclick="filtrerKPI('<?php echo $f;?>')">
      <i class="fas <?php echo $c['i'];?> fa-lg mb-1"></i>
      <div class="val"<?php echo $c['l']==='Actions en attente' ? ' id="kpiAttente"' : '';?>><?php echo (int)$c['v'];?></div>
      <div class="lbl"><?php echo $c['l'];?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Barre d'actions -->
<div class="card card-ro"><div class="card-body p-3 d-flex flex-wrap align-items-center" style="gap:10px;">
  <button class="btn" style="background:var(--anac);color:#fff;" onclick="ouvrirFormRO()">
    <i class="fas fa-plus mr-1"></i>Nouveau risque
  </button>
  <button class="btn btn-outline-secondary" data-toggle="modal" data-target="#modalAide">
    <i class="fas fa-book mr-1"></i>Méthodologie &amp; matrice
  </button>
  <div class="ml-auto d-flex align-items-center" style="gap:14px;">
    <?php if ($isCQ): ?>
    <a href="#" class="ro-infobulle text-decoration-none" onclick="ouvrirValidation();return false;"
       title="Actions à valider par la cellule qualité" style="position:relative;color:var(--anac);">
      <i class="fas fa-clipboard-check fa-lg"></i>
      <span class="count" id="cptAttente" style="<?php echo $nbAttenteGlobal>0?'':'display:none;';?>"><?php echo $nbAttenteGlobal;?></span>
      <span class="ml-1" style="font-size:12px;font-weight:700;">A valider</span>
    </a>
    <?php endif; ?>
    <a href="#" class="ro-bell text-decoration-none" onclick="ouvrirNotifs();return false;"
       title="Mes notifications" style="position:relative;color:var(--anac);">
      <i class="fas fa-bell fa-lg"></i>
      <span class="count" id="cptNotif" style="<?php echo $nbNotif>0?'':'display:none;';?>"><?php echo $nbNotif;?></span>
    </a>
  </div>
</div></div>

<!-- Filtres dynamiques -->
<?php
$optsRattach = [];
foreach ($risques as $r) {
    if (!empty($r['idprocessus'])) {
        $lab = trim(($r['codeprocessus'] ?? '') . ' - ' . ($r['nomprocessus'] ?? ''));
    } elseif (!empty($r['codeserv_direct'])) {
        $lab = trim(($r['abrevserv'] ?? '') . ' ' . ($r['libserv'] ?? ''));
    } else { $lab = ''; }
    if ($lab !== '') $optsRattach[$lab] = true;
}
ksort($optsRattach);
?>
<div class="card card-ro"><div class="card-body p-3">
  <div class="form-row align-items-end">
    <div class="col-md-4 col-6 mb-2">
      <label class="small font-weight-bold mb-1">Processus / Service</label>
      <select id="fltRattach" class="form-control form-control-sm select2-flt">
        <option value="">Tous</option>
        <?php foreach (array_keys($optsRattach) as $lab): ?>
        <option value="<?php echo htmlspecialchars($lab, ENT_QUOTES);?>"><?php echo htmlspecialchars($lab);?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3 col-6 mb-2">
      <label class="small font-weight-bold mb-1">Exposition</label>
      <select id="fltExpo" class="form-control form-control-sm">
        <option value="">Toutes</option>
        <option value="INACCEPTABLE">Inacceptable</option>
        <option value="SURVEILLANCE">Surveillance</option>
        <option value="ACCEPTABLE">Acceptable</option>
      </select>
    </div>
    <div class="col-md-3 col-6 mb-2">
      <label class="small font-weight-bold mb-1">Actions</label>
      <select id="fltStatut" class="form-control form-control-sm">
        <option value="">Toutes</option>
        <option value="en attente">En attente</option>
        <option value="validee">Validees</option>
        <option value="rejetee">Rejetees</option>
      </select>
    </div>
    <div class="col-md-2 col-6 mb-2">
      <button class="btn btn-outline-secondary btn-sm btn-block" onclick="reinitFiltres()"><i class="fas fa-undo mr-1"></i>Reinitialiser</button>
    </div>
  </div>
</div></div>

<!-- Tableau -->
<div class="card card-ro">
  <div class="hdr-ro"><h5 class="mb-0"><i class="fas fa-table-list mr-2"></i>Registre des risques</h5></div>
  <div class="card-body p-2">
    <div class="table-responsive">
      <table class="table tbl-ro" id="tblRO" style="width:100%">
        <thead><tr>
          <th>#</th><th>Processus / Service</th><th>Description du risque</th>
          <th class="text-center">P</th><th class="text-center">G</th>
          <th class="text-center">C. init.</th><th class="text-center">C. résid.</th>
          <th class="text-center">Exposition</th><th class="text-center">Actions</th>
          <th>Enregistré par</th>
          <th class="text-center" width="130">Opérations</th>
        </tr></thead>
        <tbody>
        <?php foreach ($risques as $r):
            $rattach = '-';
            if (!empty($r['idprocessus'])) {
                $rattach = '<i class="fas fa-project-diagram text-primary mr-1"></i>'
                    . htmlspecialchars(($r['codeprocessus'] ?? '') . ' - ' . ($r['nomprocessus'] ?? ''));
            } elseif (!empty($r['codeserv_direct'])) {
                $rattach = '<i class="fas fa-building text-warning mr-1"></i>'
                    . htmlspecialchars(($r['abrevserv'] ?? '') . ' ' . ($r['libserv'] ?? ''));
            }
            $statuts = '';
            if ((int)$r['nb_attente'] > 0) {
                $cl = $isCQ ? 'badge-attente mr-1" style="cursor:pointer;" onclick="ouvrirValidation(\''.(int)$r['idro'].'\')" title="Cliquer pour valider ce risque' : 'badge-attente mr-1';
                $statuts .= '<span class="'.$cl.'">'.$r['nb_attente'].' en attente</span>';
            }
            if ((int)$r['nb_valide']  > 0) $statuts .= '<span class="badge-valide mr-1">'.$r['nb_valide'].' validee(s)</span>';
            if ((int)$r['nb_rejete']  > 0) $statuts .= '<span class="badge-rejete mr-1">'.$r['nb_rejete'].' rejetee(s)</span>';
            if ($statuts === '') $statuts = '<span class="text-muted">aucune</span>';

            // Qui a enregistre en dernier (modificateur, sinon createur), avec date et heure.
            $majNom = trim(($r['maj_nom'] ?? '') . ' ' . ($r['maj_prenom'] ?? ''));
            $creNom = trim(($r['cre_nom'] ?? '') . ' ' . ($r['cre_prenom'] ?? ''));
            $qui = $majNom !== '' ? $majNom : ($creNom !== '' ? $creNom : ('Matricule ' . (int)($r['numat_maj'] ?? $r['numat'])));
            $quand = !empty($r['date_maj']) ? date('d/m/Y H:i', strtotime($r['date_maj']))
                   : (!empty($r['datesaizi']) ? date('d/m/Y H:i', strtotime($r['datesaizi'])) : '');
            $tipCre = $creNom !== '' ? ('Cree par ' . $creNom . (!empty($r['datesaizi']) ? ' le ' . date('d/m/Y H:i', strtotime($r['datesaizi'])) : '')) : '';
        ?>
          <tr>
            <td style="font-weight:700;color:var(--anac);"><?php echo (int)$r['idro'];?></td>
            <td style="max-width:200px;white-space:normal;word-break:break-word;"><?php echo $rattach;?></td>
            <td style="max-width:320px;white-space:normal;word-break:break-word;"><?php echo htmlspecialchars($r['description_risque'] ?? '');?></td>
            <td class="text-center"><?php echo (int)$r['probabilite'];?></td>
            <td class="text-center"><?php echo (int)$r['gravite'];?></td>
            <td class="text-center font-weight-bold"><?php echo (int)$r['criticite_initiale'];?></td>
            <td class="text-center font-weight-bold"><?php echo (int)$r['criticite_residuelle'];?></td>
            <td class="text-center"><?php echo ro_badge_exposition($r['niveau_exposition']);?></td>
            <td style="min-width:120px;"><?php echo $statuts;?></td>
            <td style="white-space:nowrap;font-size:12px;" <?php echo $tipCre !== '' ? 'data-toggle="tooltip" title="'.htmlspecialchars($tipCre).'"' : '';?>>
              <i class="fas fa-user-edit text-secondary mr-1"></i><?php echo htmlspecialchars($qui);?>
              <?php if ($quand !== ''): ?><div class="text-muted"><?php echo htmlspecialchars($quand);?></div><?php endif; ?>
            </td>
            <td class="text-center" style="white-space:nowrap;">
              <?php if ($isCQ && (int)$r['nb_attente'] > 0): ?>
              <button class="btn btn-sm btn-success" title="Valider les actions de ce risque" onclick="ouvrirValidation('<?php echo (int)$r['idro'];?>')"><i class="fas fa-clipboard-check"></i></button>
              <?php endif; ?>
              <button class="btn btn-sm btn-outline-info" title="Voir" onclick="voirRO(<?php echo (int)$r['idro'];?>)"><i class="fas fa-eye"></i></button>
              <button class="btn btn-sm btn-outline-primary" title="Modifier" onclick="editerRO(<?php echo (int)$r['idro'];?>)"><i class="fas fa-pen"></i></button>
              <button class="btn btn-sm btn-outline-danger" title="Supprimer" onclick="supprimerRO(<?php echo (int)$r['idro'];?>)"><i class="fas fa-trash"></i></button>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

</div></section>
</div><!-- /content-wrapper -->

<?php
// Donnees pour le JavaScript (processus / services / responsables / etat CQ)
$jsProcessus = array_map(fn($p) => ['id'=>(int)$p['idprocessus'],'label'=>$p['codeprocessus'].' - '.$p['nomprocessus']], $processus);
$jsServices  = array_map(fn($s) => ['id'=>(int)$s['codeserv'],'label'=>$s['abrevserv'].' - '.$s['libserv']], $services);
$jsResp      = array_map(fn($r) => ['id'=>(int)$r['idresponsable'],'label'=>$r['responsable']], $responsables);
?>

<!-- ===================== MODALE FORMULAIRE (ASSISTANT 4 ETAPES) ===================== -->
<div class="modal fade" id="modalRO" tabindex="-1" data-backdrop="static">
 <div class="modal-dialog modal-xl">
  <div class="modal-content" style="border-radius:14px;overflow:hidden;">
    <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
      <h5 class="modal-title"><i class="fas fa-shield-halved mr-2"></i><span id="roTitre">Nouveau risque</span></h5>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <form id="formRO">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf);?>">
        <input type="hidden" name="idro" id="roId" value="">

        <!-- Etapes -->
        <div class="ro-steps">
          <div class="ro-step active" data-step="1" onclick="allerEtape(1)"><div class="num">1</div><div class="txt">Processus</div></div>
          <div class="ro-step" data-step="2" onclick="allerEtape(2)"><div class="num">2</div><div class="txt">Identification &amp; analyse</div></div>
          <div class="ro-step" data-step="3" onclick="allerEtape(3)"><div class="num">3</div><div class="txt">Évaluation</div></div>
          <div class="ro-step" data-step="4" onclick="allerEtape(4)"><div class="num">4</div><div class="txt">Traitement</div></div>
        </div>

        <!-- Etape 1 : PROCESSUS -->
        <div class="ro-pane show" data-pane="1">
          <div class="row">
            <div class="col-md-5 ro-field mb-2">
              <label>Rattachement <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Choisissez si le risque concerne un processus précis ou directement votre service."></i></label>
              <select class="form-control form-control-sm" id="modeRattach" name="mode_rattachement" onchange="basculerRattach()">
                <option value="processus">Par processus</option>
                <option value="service">Par service</option>
              </select>
            </div>
            <div class="col-md-7 ro-field mb-2" id="blocProcessus">
              <label>Processus <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Processus auquel se rapporte le risque. Seuls vos processus affectés apparaissent."></i></label>
              <select class="form-control form-control-sm select2-ro" id="roProcessus" name="idprocessus">
                <option value="">-- Choisir --</option>
                <?php foreach ($processus as $p): ?>
                <option value="<?php echo (int)$p['idprocessus'];?>"><?php echo htmlspecialchars($p['codeprocessus'].' - '.$p['nomprocessus']);?></option>
                <?php endforeach; ?>
              </select>
              <?php if (empty($processus)): ?>
              <small class="text-danger">Aucun processus ne vous est affecte. Contactez l'administrateur.</small>
              <?php endif; ?>
            </div>
            <div class="col-md-7 ro-field mb-2" id="blocService" style="display:none;">
              <label>Service <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Service concerné si le risque n'est pas rattaché à un processus."></i></label>
              <select class="form-control form-control-sm select2-ro" id="roService" name="codeserv_direct">
                <option value="">-- Choisir --</option>
                <?php foreach ($services as $s): ?>
                <option value="<?php echo (int)$s['codeserv'];?>"><?php echo htmlspecialchars($s['abrevserv'].' - '.$s['libserv']);?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="ro-field mb-2">
            <label>Activité / Tâche <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Activité ou tâche concernée par le risque (ex : réaliser la revue de processus)."></i></label>
            <textarea class="form-control" name="activite_tache" rows="2"></textarea>
          </div>
          <div class="ro-field mb-2">
            <label>Résultats attendus / Objectif <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Résultat ou objectif visé par cette activité."></i></label>
            <textarea class="form-control" name="resultats_attendus" rows="2"></textarea>
          </div>
        </div>

        <!-- Etape 2 : IDENTIFICATION ET ANALYSE -->
        <div class="ro-pane" data-pane="2">
          <div class="ro-field mb-2">
            <label>Description du risque <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Ce qui peut mal se passer : formulez l'événement redouté (ex : actions du SMQ non mises en œuvre)."></i></label>
            <textarea class="form-control" name="description_risque" rows="2"></textarea>
          </div>
          <div class="ro-field mb-2">
            <label>Cause / Événement à l'origine du risque <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Origine ou événement déclencheur du risque (ex : absence de suivi)."></i></label>
            <textarea class="form-control" name="cause_origine" rows="2"></textarea>
          </div>
          <div class="ro-field mb-2">
            <label>Effet / Conséquences <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Impact si le risque se réalise (ex : non-atteinte des objectifs qualité)."></i></label>
            <textarea class="form-control" name="effet_consequence" rows="2"></textarea>
          </div>
        </div>

        <!-- Etape 3 : EVALUATION -->
        <div class="ro-pane" data-pane="3">
          <div class="row">
            <div class="col-md-3 ro-field mb-2">
              <label>Probabilité (1-4) <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Chance de survenue : 1 tres faible, 2 faible, 3 forte, 4 tres forte."></i></label>
              <select class="form-control form-control-sm" name="probabilite" id="roProba">
                <option value="">-- Choisir --</option>
                <option value="1">1 - Très faible (1 fois par an)</option>
                <option value="2">2 - Faible (1 fois par semestre)</option>
                <option value="3">3 - Forte (1 fois par trimestre)</option>
                <option value="4">4 - Très forte (1 fois ou plus par mois)</option>
              </select>
            </div>
            <div class="col-md-3 ro-field mb-2">
              <label>Gravité (1-4) <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Gravité des conséquences : 1 mineure, 2 significative, 3 importante, 4 majeure."></i></label>
              <select class="form-control form-control-sm" name="gravite" id="roGravite">
                <option value="">-- Choisir --</option>
                <option value="1">1 - Mineure</option>
                <option value="2">2 - Significative</option>
                <option value="3">3 - Importante</option>
                <option value="4">4 - Majeure</option>
              </select>
            </div>
            <div class="col-md-6 ro-field mb-2">
              <label>Criticité initiale (P x G) <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Calcul automatique = Probabilité x Gravité (note de 1 à 16)."></i></label>
              <div class="ro-calc"><div class="val" id="roCritInit">-</div></div>
            </div>
          </div>
          <div class="ro-field mb-2">
            <label>Mesures existantes / éléments objectifs <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Dispositifs déjà en place pour maîtriser le risque : procédures, contrôles, outils, réunions."></i></label>
            <textarea class="form-control" name="mesures_existantes" rows="2"></textarea>
          </div>
          <div class="row">
            <div class="col-md-4 ro-field mb-2">
              <label>Niveau de maîtrise (1-4) <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Efficacité réelle des mesures : 1 aucune, 2 insuffisante, 3 suffisante, 4 complète."></i></label>
              <select class="form-control form-control-sm" name="niveau_maitrise" id="roMaitrise">
                <option value="">-- Choisir --</option>
                <option value="1">1 - Aucune (dispositif absent)</option>
                <option value="2">2 - Insuffisante (partiel, irrégulier)</option>
                <option value="3">3 - Suffisante (adapté et appliqué)</option>
                <option value="4">4 - Complète (démontré et efficace)</option>
              </select>
            </div>
            <div class="col-md-4 ro-field mb-2">
              <label>Criticité résiduelle <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Calcul automatique = criticité initiale / niveau de maîtrise, arrondi à l'entier supérieur."></i></label>
              <div class="ro-calc"><div class="val" id="roCritResid">-</div></div>
            </div>
            <div class="col-md-4 ro-field mb-2">
              <label>Niveau d'exposition <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Calcul automatique : 10 a 16 inacceptable, 5 a 9 surveillance, 1 a 4 acceptable."></i></label>
              <div class="ro-calc"><div class="val" id="roExposition" style="font-size:16px;">-</div></div>
            </div>
          </div>
          <!-- Conseil automatique selon la criticite et l'exposition -->
          <div id="roConseil" class="ro-conseil" style="display:none;">
            <div class="ic"><i class="fas fa-lightbulb"></i></div>
            <div class="tx"><div class="t" id="roConseilT"></div><div class="d" id="roConseilD"></div></div>
          </div>
        </div>

        <!-- Etape 4 : TRAITEMENT -->
        <div class="ro-pane" data-pane="4">
          <div class="row" id="blocModeDegrade" style="display:none;">
            <div class="col-md-4 ro-field mb-2">
              <label>Mode dégradé ? <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Solution de repli temporaire si le risque se réalise. Demandé seulement si exposition inacceptable."></i></label>
              <select class="form-control form-control-sm" name="mode_degrade" id="roModeDegrade" onchange="toggleRefDegrade()">
                <option value="">--</option><option>OUI</option><option>NON</option>
              </select>
              <small class="text-muted">Affiche car exposition INACCEPTABLE.</small>
            </div>
            <div class="col-md-8 ro-field mb-2" id="blocRefDegrade" style="display:none;">
              <label>Référence / disposition du mode dégradé <span class="text-danger">*</span> <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Référence de la procédure ou disposition prévue pour le mode dégradé."></i></label>
              <textarea class="form-control" name="reference_mode_degrade" rows="2"></textarea>
            </div>
          </div>

          <div class="d-flex justify-content-between align-items-center mb-2">
            <label class="mb-0" style="font-size:12px;font-weight:700;text-transform:uppercase;color:#6c757d;">
              Plan d'action (action, responsable, echeance)
            </label>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="ajouterAction()"><i class="fas fa-plus mr-1"></i>Ajouter une ligne</button>
          </div>
          <div id="listeActions"></div>
          <small class="text-muted">Une action complete sera soumise a la cellule qualite ; apres validation, elle alimente le PAC automatiquement.</small>
        </div>

        <div class="d-flex justify-content-between mt-4">
          <button type="button" class="btn btn-secondary" id="btnPrec" onclick="etapePrecedente()" style="visibility:hidden;">
            <i class="fas fa-arrow-left mr-1"></i>Précédent
          </button>
          <div>
            <button type="button" class="btn" id="btnSuiv" style="background:var(--anac);color:#fff;" onclick="etapeSuivante()">
              Suivant<i class="fas fa-arrow-right ml-1"></i>
            </button>
            <button type="button" class="btn font-weight-bold" id="btnEnregistrer" style="background:#1e8449;color:#fff;display:none;" onclick="enregistrerRO()">
              <i class="fas fa-save mr-1"></i>Enregistrer
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>
 </div>
</div>

<!-- ===================== MODALE AJOUT RESPONSABLE ===================== -->
<div class="modal fade" id="modalResp" tabindex="-1" data-backdrop="static">
 <div class="modal-dialog">
  <div class="modal-content" style="border-radius:12px;">
    <div class="modal-header" style="background:var(--anac);color:#fff;">
      <h6 class="modal-title"><i class="fas fa-user-plus mr-2"></i>Nouveau responsable</h6>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <label class="small font-weight-bold">Nom du responsable</label>
      <input type="text" class="form-control" id="respNom" maxlength="150" placeholder="Nom et prenom">
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary btn-sm" data-dismiss="modal">Annuler</button>
      <button class="btn btn-sm" style="background:var(--anac);color:#fff;" onclick="enregistrerResponsable()"><i class="fas fa-save mr-1"></i>Ajouter</button>
    </div>
  </div>
 </div>
</div>

<!-- ===================== MODALE VALIDATION CELLULE QUALITE ===================== -->
<div class="modal fade" id="modalValidation" tabindex="-1" data-backdrop="static">
 <div class="modal-dialog modal-xl">
  <div class="modal-content" style="border-radius:14px;overflow:hidden;">
    <div class="modal-header" style="background:linear-gradient(135deg,#6d4c41,#8d6e63);color:#fff;">
      <h5 class="modal-title"><i class="fas fa-clipboard-check mr-2"></i>Actions a valider (cellule qualite)</h5>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <div id="listeValidation"><div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin"></i> Chargement...</div></div>
    </div>
  </div>
 </div>
</div>

<!-- ===================== MODALE NOTIFICATIONS ===================== -->
<div class="modal fade" id="modalNotifs" tabindex="-1">
 <div class="modal-dialog">
  <div class="modal-content" style="border-radius:14px;overflow:hidden;">
    <div class="modal-header" style="background:var(--anac);color:#fff;">
      <h6 class="modal-title"><i class="fas fa-bell mr-2"></i>Mes notifications</h6>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body" id="listeNotifs" style="max-height:60vh;overflow:auto;"></div>
    <div class="modal-footer"><button class="btn btn-sm btn-outline-secondary" onclick="toutLu()">Tout marquer comme lu</button></div>
  </div>
 </div>
</div>

<!-- ===================== MODALE DETAIL (VOIR) ===================== -->
<div class="modal fade" id="modalVoir" tabindex="-1">
 <div class="modal-dialog modal-lg">
  <div class="modal-content" style="border-radius:14px;overflow:hidden;">
    <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
      <h5 class="modal-title"><i class="fas fa-eye mr-2"></i>Detail du risque <span id="voirId"></span></h5>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body" id="voirCorps"></div>
  </div>
 </div>
</div>

<!-- ===================== MODALE AIDE / METHODOLOGIE ===================== -->
<div class="modal fade" id="modalAide" tabindex="-1">
 <div class="modal-dialog modal-lg">
  <div class="modal-content" style="border-radius:14px;overflow:hidden;">
    <div class="modal-header" style="background:var(--anac);color:#fff;">
      <h6 class="modal-title"><i class="fas fa-book mr-2"></i>Méthodologie de cotation</h6>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body" style="font-size:13px;">
      <p><b>Criticité initiale</b> = Probabilité x Gravité (note de 1 a 16).</p>
      <p><b>Criticité résiduelle</b> = Criticité initiale / Niveau de maitrise, arrondie à l'entier supérieur.</p>
      <p><b>Niveau d'exposition</b> (à partir de la criticité résiduelle) :</p>
      <table class="table table-sm table-bordered">
        <thead><tr><th>Score</th><th>Niveau</th><th>Décision</th><th>Délai</th></tr></thead>
        <tbody>
          <tr style="background:#f8d7da;"><td>10 a 16</td><td><b>INACCEPTABLE</b></td><td>Action indispensable</td><td>Dans le mois</td></tr>
          <tr style="background:#fff3cd;"><td>5 a 9</td><td><b>SURVEILLANCE</b></td><td>Action préventive + surveillance</td><td>30 a 60 jours</td></tr>
          <tr style="background:#d4edda;"><td>1 a 4</td><td><b>ACCEPTABLE</b></td><td>Pas de traitement obligatoire</td><td>Long terme</td></tr>
        </tbody>
      </table>
      <p class="mb-1"><b>Niveau de maîtrise</b> : 1 aucune, 2 insuffisante, 3 suffisante, 4 complète.</p>
      <p class="mb-0"><b>Probabilité</b> : 1 tres faible, 2 faible, 3 forte, 4 tres forte. <b>Gravité</b> : 1 mineure, 2 significative, 3 importante, 4 majeure.</p>
    </div>
  </div>
 </div>
</div>

<?php include("pied.php"); ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap4.min.js"></script>
<script>
const CSRF = <?php echo json_encode($csrf);?>;
const RESP = <?php echo json_encode($jsResp, JSON_UNESCAPED_UNICODE);?>;
const IS_CQ = <?php echo $isCQ ? 'true':'false';?>;
let etapeCourante = 1;
let expoCourante = null;
let actionSeq = 0;

function esc(s){const d=document.createElement('div');d.appendChild(document.createTextNode(String(s==null?'':s)));return d.innerHTML;}

// Neutralise le piege de focus de Bootstrap (sinon la saisie dans une fenetre
// SweetAlert2 ouverte au-dessus d'une modale reste grisee).
if ($.fn.modal && $.fn.modal.Constructor){ $.fn.modal.Constructor.prototype._enforceFocus = function(){}; }

let dtRO=null;
$(function(){
  $('[data-toggle="tooltip"]').tooltip({container:'body'});
  dtRO = $('#tblRO').DataTable({
    language:{url:'https://cdn.datatables.net/plug-ins/1.13.6/i18n/fr-FR.json'},
    order:[[0,'desc']], pageLength:10
  });
  $('.select2-ro').select2({width:'100%', dropdownParent:$('#modalRO')});
  $('.select2-flt').select2({width:'100%'});
  // Listes d'evaluation en Select2 (ergonomie) + recalcul automatique
  $('#roProba,#roGravite,#roMaitrise').select2({
    width:'100%', minimumResultsForSearch:Infinity, dropdownParent:$('#modalRO')
  }).on('change', recalculer);
  // Filtres dynamiques du tableau
  $('#fltRattach').on('change', ()=>dtRO.column(1).search($('#fltRattach').val(),false,false).draw());
  $('#fltExpo').on('change', ()=>dtRO.column(7).search($('#fltExpo').val(),false,false).draw());
  $('#fltStatut').on('change', ()=>dtRO.column(8).search($('#fltStatut').val(),false,false).draw());
});
function filtrerKPI(f){
  if(f==='ATTENTE'){
    if(IS_CQ){ ouvrirValidation(); return; }
    reinitFiltres(); $('#fltStatut').val('en attente').trigger('change'); scrollTableau(); return;
  }
  reinitFiltres();
  if(f && f!=='TOTAL'){ $('#fltExpo').val(f).trigger('change'); }
  scrollTableau();
}
function reinitFiltres(){
  $('#fltRattach').val('').trigger('change.select2');
  $('#fltExpo').val(''); $('#fltStatut').val('');
  if(dtRO){ dtRO.column(1).search(''); dtRO.column(7).search(''); dtRO.column(8).search('').draw(); }
}
function scrollTableau(){ document.getElementById('tblRO').scrollIntoView({behavior:'smooth',block:'start'}); }

/* ---------------- options responsables ---------------- */
function optionsResponsables(selId){
  let o='<option value="">-- Choisir --</option>';
  RESP.forEach(r=>{o+=`<option value="${r.id}" ${selId==r.id?'selected':''}>${esc(r.label)}</option>`;});
  return o;
}

/* ---------------- stepper ---------------- */
function allerEtape(n){
  if(n>etapeCourante){ for(let s=etapeCourante;s<n;s++){ if(!validerEtape(s)){montrerEtape(s);return;} } }
  montrerEtape(n);
}
function montrerEtape(n){
  etapeCourante=n;
  $('.ro-pane').removeClass('show');
  $('.ro-pane[data-pane="'+n+'"]').addClass('show');
  $('.ro-step').each(function(){
    const s=+$(this).data('step');
    $(this).toggleClass('active',s===n);
    $(this).toggleClass('done',s<n);
  });
  $('#btnPrec').css('visibility', n===1?'hidden':'visible');
  $('#btnSuiv').toggle(n<4);
  $('#btnEnregistrer').toggle(n===4);
  if(n===4) rafraichirModeDegrade();
}
function etapeSuivante(){ if(validerEtape(etapeCourante)) montrerEtape(Math.min(4,etapeCourante+1)); }
function etapePrecedente(){ montrerEtape(Math.max(1,etapeCourante-1)); }

function champ(name){ return $('#formRO [name="'+name+'"]'); }

function validerEtape(n){
  if(n===1){
    const mode=champ('mode_rattachement').val();
    if(mode==='processus' && !$('#roProcessus').val()) return motif(1,'Sélectionnez un processus.');
    if(mode==='service'   && !$('#roService').val())   return motif(1,'Sélectionnez un service.');
    if(!champ('activite_tache').val().trim())   return motif(1,'Renseignez l\'activité / tâche.');
    if(!champ('resultats_attendus').val().trim())return motif(1,'Renseignez les résultats attendus.');
  }
  if(n===2){
    if(!champ('description_risque').val().trim())return motif(2,'Renseignez la description du risque.');
    if(!champ('cause_origine').val().trim())     return motif(2,'Renseignez la cause / origine.');
    if(!champ('effet_consequence').val().trim()) return motif(2,'Renseignez l\'effet / conséquences.');
  }
  if(n===3){
    if(!$('#roProba').val())   return motif(3,'Choisissez la probabilité.');
    if(!$('#roGravite').val()) return motif(3,'Choisissez la gravité.');
    if(!champ('mesures_existantes').val().trim())return motif(3,'Renseignez les mesures existantes.');
    if(!$('#roMaitrise').val())return motif(3,'Choisissez le niveau de maîtrise.');
  }
  if(n===4){
    if(expoCourante==='INACCEPTABLE'){
      if(!$('#roModeDegrade').val()) return motif(4,'Précisez le mode dégradé (OUI/NON).');
      if($('#roModeDegrade').val()==='OUI' && !champ('reference_mode_degrade').val().trim())
        return motif(4,'Renseignez la référence du mode dégradé.');
    }
    const act=collecterActions();
    if(act.incomplet) return motif(4,'Complétez chaque ligne d\'action (action, responsable, échéance).');
    if(expoCourante!=='ACCEPTABLE' && act.lignes.length===0)
      return motif(4,'Au moins une action est requise pour une exposition '+expoCourante+'.');
  }
  return true;
}
function motif(etape,texte){
  Swal.fire({icon:'warning',title:'Étape '+etape+' incomplète',text:texte,confirmButtonColor:'#03224c'});
  montrerEtape(etape);
  return false;
}

/* ---------------- rattachement ---------------- */
function basculerRattach(){
  const mode=$('#modeRattach').val();
  $('#blocProcessus').toggle(mode==='processus');
  $('#blocService').toggle(mode==='service');
}

/* ---------------- calculs ---------------- */
function recalculer(){
  const p=parseInt($('#roProba').val())||0;
  const g=parseInt($('#roGravite').val())||0;
  const m=parseInt($('#roMaitrise').val())||0;
  let ci='', cr='', expo='';
  if(p&&g){ ci=p*g; }
  if(ci!=='' && m){ cr=Math.ceil(ci/m); }
  if(cr!==''){ expo = cr>=10?'INACCEPTABLE':(cr>=5?'SURVEILLANCE':'ACCEPTABLE'); }
  $('#roCritInit').text(ci===''?'-':ci);
  $('#roCritResid').text(cr===''?'-':cr);
  const col={INACCEPTABLE:['#f8d7da','#721c24'],SURVEILLANCE:['#fff3cd','#856404'],ACCEPTABLE:['#d4edda','#155724']};
  const e=$('#roExposition');
  if(expo){ e.text(expo).css({background:col[expo][0],color:col[expo][1],'border-radius':'8px','padding':'2px 6px'}); }
  else{ e.text('-').css({background:'transparent',color:'#03224c'}); }
  expoCourante=expo||null;
  majConseil(expo);
  majDatesProposees();
  rafraichirModeDegrade();
}
/* Conseil automatique affiche a l'utilisateur selon le resultat obtenu. */
function majConseil(expo){
  const box=$('#roConseil');
  if(!expo){ box.hide(); return; }
  const cfg={
    INACCEPTABLE:{bd:'#dc3545',bg:'#fdecea',fg:'#721c24',ic:'fa-triangle-exclamation',
      t:'Exposition INACCEPTABLE : action indispensable.',
      d:"Définissez au moins une action corrective et traitez-la dans le mois en cours. Précisez le mode dégradé ci-dessous."},
    SURVEILLANCE:{bd:'#ff9800',bg:'#fff8e1',fg:'#8a5a00',ic:'fa-eye',
      t:'Exposition SURVEILLANCE : action préventive et suivi.',
      d:"Prévoyez une action préventive et une surveillance. Délai conseillé : 30 à 60 jours."},
    ACCEPTABLE:{bd:'#28a745',bg:'#eafaf0',fg:'#155724',ic:'fa-circle-check',
      t:'Exposition ACCEPTABLE : pas de traitement obligatoire.',
      d:"Une action d'amélioration reste possible (long terme, 365 jours maximum si une action est décidée)."}
  }[expo];
  box.css({'border-left-color':cfg.bd,'background':cfg.bg});
  box.find('.ic').css('color',cfg.bd).html('<i class="fas '+cfg.ic+'"></i>');
  $('#roConseilT').css('color',cfg.fg).text(cfg.t);
  $('#roConseilD').css('color',cfg.fg).text(cfg.d);
  box.show();
}
function rafraichirModeDegrade(){
  const show = expoCourante==='INACCEPTABLE';
  $('#blocModeDegrade').toggle(show);
  if(!show){ $('#roModeDegrade').val(''); $('#blocRefDegrade').hide(); champ('reference_mode_degrade').val(''); }
}
function toggleRefDegrade(){ $('#blocRefDegrade').toggle($('#roModeDegrade').val()==='OUI'); }

/* ---------------- actions dynamiques ---------------- */
function ajouterAction(data){
  data=data||{};
  const uid=++actionSeq;
  const fige = data.statut && data.statut!=='En attente';
  const html=`<div class="action-row" id="act_${uid}">
    <input type="hidden" class="act-id" value="${data.idro_action||''}">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <span class="badge badge-pill" style="background:#03224c;color:#fff;">Ligne d'action</span>
      <span>
        ${data.statut?badgeStatut(data.statut):''}
        ${fige?'':`<button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 ml-2" title="Retirer cette ligne" onclick="retirerAction(${uid},'${data.statut||''}')"><i class="fas fa-trash"></i></button>`}
      </span>
    </div>
    <div class="ro-field mb-2">
      <label class="mb-1">Action à mettre en œuvre <span class="text-danger">*</span></label>
      <textarea class="form-control form-control-sm act-texte" rows="2" placeholder="Décrivez l'action corrective ou préventive à réaliser" ${fige?'readonly':''}>${esc(data.action||'')}</textarea>
    </div>
    <div class="row">
      <div class="col-md-7 mb-1 ro-field">
        <label class="mb-1">Responsable <span class="text-danger">*</span></label>
        <div class="input-group input-group-sm">
          <select class="form-control act-resp" ${fige?'disabled':''}>${optionsResponsables(data.idresponsable)}</select>
          <div class="input-group-append"><button type="button" class="btn btn-outline-secondary" title="Ajouter un responsable absent de la liste" onclick="ouvrirResp(${uid})"><i class="fas fa-plus"></i></button></div>
        </div>
      </div>
      <div class="col-md-5 mb-1 ro-field">
        <label class="mb-1">Échéance <span class="text-danger">*</span></label>
        <input type="date" class="form-control form-control-sm act-ech" value="${data.echeance||''}" ${fige?'readonly':''} oninput="this.dataset.auto='';">
        <small class="text-muted act-hint" style="font-size:10.5px;"></small>
      </div>
    </div>
    ${data.motif_rejet?`<div class="alert alert-danger py-1 px-2 mt-1 mb-0" style="font-size:12px;"><b>Motif de rejet :</b> ${esc(data.motif_rejet)}</div>`:''}
  </div>`;
  $('#listeActions').append(html);
  // Select2 sur le responsable (recherche, saisie assistee).
  $('#act_'+uid+' .act-resp').select2({width:'100%', dropdownParent:$('#modalRO'), placeholder:'Rechercher un responsable...'});
  // Date d'echeance proposee automatiquement selon l'exposition (si vide).
  if(!data.echeance && expoCourante){
    const row=$('#act_'+uid);
    row.find('.act-ech').val(dateProposee(expoCourante)).attr('data-auto','1');
    row.find('.act-hint').text(libelleDelai(expoCourante));
  }
}
/* Delai conseille et date proposee selon le niveau d'exposition. */
function joursDelai(expo){ return expo==='INACCEPTABLE'?30:(expo==='SURVEILLANCE'?60:365); }
function libelleDelai(expo){
  if(expo==='INACCEPTABLE') return 'Proposé : dans le mois (30 j).';
  if(expo==='SURVEILLANCE') return 'Proposé : 30 à 60 jours.';
  if(expo==='ACCEPTABLE')   return 'Proposé : long terme (365 j max).';
  return '';
}
function dateProposee(expo){
  const d=new Date(); d.setDate(d.getDate()+joursDelai(expo));
  return d.toISOString().slice(0,10);
}
function majDatesProposees(){
  if(!expoCourante) return;
  $('#listeActions .action-row').each(function(){
    const inp=$(this).find('.act-ech');
    if(inp.val()==='' || inp.attr('data-auto')==='1'){
      inp.val(dateProposee(expoCourante)).attr('data-auto','1');
      $(this).find('.act-hint').text(libelleDelai(expoCourante));
    }
  });
}
function badgeStatut(s){
  if(s==='Valide') return '<span class="badge-valide">Validee</span>';
  if(s==='Rejete') return '<span class="badge-rejete">Rejetee</span>';
  return '<span class="badge-attente">En attente</span>';
}
function retirerAction(uid,statut){
  if(statut==='Valide'){ Swal.fire({icon:'info',title:'Action validee',text:'Une action deja validee ne peut etre retiree.',confirmButtonColor:'#03224c'}); return; }
  $('#act_'+uid).remove();
}
let respCibleUid=null;
function ouvrirResp(uid){ respCibleUid=uid; $('#respNom').val(''); $('#modalResp').modal('show'); }

function collecterActions(){
  const lignes=[]; let incomplet=false;
  $('#listeActions .action-row').each(function(){
    const act=$(this).find('.act-texte').val().trim();
    const idr=$(this).find('.act-resp').val();
    const ech=$(this).find('.act-ech').val();
    const ida=$(this).find('.act-id').val();
    if(!act && !idr && !ech) return;
    if(!act || !idr || !ech){ incomplet=true; return; }
    lignes.push({idro_action:ida||'', action_mettre_oeuvre:act, idresponsable:idr, echeance:ech});
  });
  return {lignes, incomplet};
}

/* ---------------- ouvrir / reset form ---------------- */
function resetForm(){
  document.getElementById('formRO').reset();
  $('#roId').val(''); $('#listeActions').empty();
  $('#roCritInit,#roCritResid').text('-'); $('#roExposition').text('-').css({background:'transparent'});
  expoCourante=null; $('#modeRattach').val('processus'); basculerRattach();
  $('#roProcessus,#roService').val('').trigger('change');
  $('#roProba,#roGravite,#roMaitrise').val('').trigger('change');
  $('#roConseil').hide();
  montrerEtape(1);
}
function ouvrirFormRO(){
  resetForm();
  $('#roTitre').text('Nouveau risque');
  ajouterAction();
  $('#modalRO').modal('show');
}

/* ---------------- enregistrer ---------------- */
function enregistrerRO(){
  for(let s=1;s<=4;s++){ if(!validerEtape(s)){ return; } }
  const fd=new FormData(document.getElementById('formRO'));
  const act=collecterActions().lignes;
  act.forEach((a,i)=>{
    fd.append(`actions[${i}][idro_action]`,a.idro_action);
    fd.append(`actions[${i}][action_mettre_oeuvre]`,a.action_mettre_oeuvre);
    fd.append(`actions[${i}][idresponsable]`,a.idresponsable);
    fd.append(`actions[${i}][echeance]`,a.echeance);
  });
  Swal.fire({title:'Enregistrement...',didOpen:()=>Swal.showLoading(),allowOutsideClick:false});
  fetch('saveajax_ro.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.success){
      Swal.fire({icon:'success',title:'Enregistré',text:d.message,confirmButtonColor:'#03224c'}).then(()=>location.reload());
    }else{
      if(d.etape) montrerEtape(d.etape);
      Swal.fire({icon:'error',title:'Impossible',text:d.message||'Erreur',confirmButtonColor:'#dc3545'});
    }
  }).catch(()=>Swal.fire({icon:'error',title:'Erreur reseau',confirmButtonColor:'#dc3545'}));
}

/* ---------------- responsable ---------------- */
function enregistrerResponsable(){
  const nom=$('#respNom').val().trim();
  if(!nom){ Swal.fire({icon:'warning',title:'Nom requis',confirmButtonColor:'#03224c'}); return; }
  const fd=new FormData(); fd.append('csrf_token',CSRF); fd.append('responsable',nom);
  fetch('saveajax_responsable_ro.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.success){
      RESP.push({id:d.idresponsable,label:d.responsable});
      RESP.sort((a,b)=>a.label.localeCompare(b.label));
      $('#listeActions .act-resp').each(function(){
        const cur = ($(this).closest('.action-row').attr('id')==='act_'+respCibleUid) ? d.idresponsable : $(this).val();
        $(this).html(optionsResponsables(cur)).trigger('change.select2');
      });
      $('#modalResp').modal('hide');
      Swal.fire({icon:'success',title:d.deja?'Déjà existant':'Ajouté',text:d.message,timer:2000,showConfirmButton:false});
    }else{ Swal.fire({icon:'error',title:'Impossible',text:d.message,confirmButtonColor:'#dc3545'}); }
  }).catch(()=>Swal.fire({icon:'error',title:'Erreur reseau',confirmButtonColor:'#dc3545'}));
}

/* ---------------- voir / editer / supprimer ---------------- */
function voirRO(idro){
  fetch('get_ro.php?idro='+idro).then(r=>r.json()).then(d=>{
    if(!d.success){ Swal.fire({icon:'error',title:'Erreur',text:d.message,confirmButtonColor:'#dc3545'}); return; }
    const ro=d.ro;
    const rat = ro.idprocessus ? (esc(ro.codeprocessus)+' - '+esc(ro.nomprocessus))
              : (ro.codeserv_direct ? (esc(ro.abrevserv)+' - '+esc(ro.libserv)) : '-');
    const col={INACCEPTABLE:['#f8d7da','#721c24'],SURVEILLANCE:['#fff3cd','#856404'],ACCEPTABLE:['#d4edda','#155724']}[ro.niveau_exposition]||['#e9ecef','#495057'];
    let acts='';
    d.actions.forEach(a=>{
      acts+=`<tr><td>${esc(a.action_mettre_oeuvre)}</td><td>${esc(a.responsable||'-')}</td><td>${esc(a.echeance||'-')}</td><td>${badgeStatut(a.statut_validation)}${a.motif_rejet?'<br><small class="text-danger">'+esc(a.motif_rejet)+'</small>':''}</td></tr>`;
    });
    if(!acts) acts='<tr><td colspan="4" class="text-center text-muted">Aucune action</td></tr>';
    $('#voirId').text('n° '+ro.idro);
    $('#voirCorps').html(`
      <div class="mb-2"><b>Rattachement :</b> ${rat}</div>
      <div class="row">
        <div class="col-md-6 mb-2"><b>Activité / Tâche :</b><div class="border rounded p-2 bg-light">${esc(ro.activite_tache)}</div></div>
        <div class="col-md-6 mb-2"><b>Résultats attendus :</b><div class="border rounded p-2 bg-light">${esc(ro.resultats_attendus)}</div></div>
      </div>
      <div class="mb-2"><b>Description du risque :</b><div class="border rounded p-2 bg-light">${esc(ro.description_risque)}</div></div>
      <div class="row">
        <div class="col-md-6 mb-2"><b>Cause / origine :</b><div class="border rounded p-2 bg-light">${esc(ro.cause_origine)}</div></div>
        <div class="col-md-6 mb-2"><b>Effet / conséquences :</b><div class="border rounded p-2 bg-light">${esc(ro.effet_consequence)}</div></div>
      </div>
      <div class="row text-center mb-2">
        <div class="col"><small class="text-muted">Probabilité</small><div class="font-weight-bold">${esc(ro.probabilite)}</div></div>
        <div class="col"><small class="text-muted">Gravité</small><div class="font-weight-bold">${esc(ro.gravite)}</div></div>
        <div class="col"><small class="text-muted">Crit. initiale</small><div class="font-weight-bold">${esc(ro.criticite_initiale)}</div></div>
        <div class="col"><small class="text-muted">Maîtrise</small><div class="font-weight-bold">${esc(ro.niveau_maitrise)}</div></div>
        <div class="col"><small class="text-muted">Crit. résiduelle</small><div class="font-weight-bold">${esc(ro.criticite_residuelle)}</div></div>
        <div class="col"><small class="text-muted">Exposition</small><div><span style="background:${col[0]};color:${col[1]};border-radius:8px;padding:2px 8px;font-weight:700;font-size:12px;">${esc(ro.niveau_exposition)}</span></div></div>
      </div>
      <div class="mb-2"><b>Mesures existantes :</b><div class="border rounded p-2 bg-light">${esc(ro.mesures_existantes)}</div></div>
      ${ro.mode_degrade?`<div class="mb-2"><b>Mode dégradé :</b> ${esc(ro.mode_degrade)} ${ro.reference_mode_degrade?' - '+esc(ro.reference_mode_degrade):''}</div>`:''}
      <b>Plan d'action :</b>
      <table class="table table-sm table-bordered mt-1"><thead><tr><th>Action</th><th>Responsable</th><th>Échéance</th><th>Statut</th></tr></thead><tbody>${acts}</tbody></table>
    `);
    $('#modalVoir').modal('show');
  });
}

function editerRO(idro){
  fetch('get_ro.php?idro='+idro).then(r=>r.json()).then(d=>{
    if(!d.success){ Swal.fire({icon:'error',title:'Erreur',text:d.message,confirmButtonColor:'#dc3545'}); return; }
    resetForm();
    $('#roTitre').text('Modifier le risque n° '+d.ro.idro);
    const ro=d.ro;
    $('#roId').val(ro.idro);
    if(ro.idprocessus){ $('#modeRattach').val('processus'); basculerRattach(); $('#roProcessus').val(String(parseInt(ro.idprocessus))).trigger('change'); }
    else if(ro.codeserv_direct){ $('#modeRattach').val('service'); basculerRattach(); $('#roService').val(String(parseInt(ro.codeserv_direct))).trigger('change'); }
    champ('activite_tache').val(ro.activite_tache||'');
    champ('resultats_attendus').val(ro.resultats_attendus||'');
    champ('description_risque').val(ro.description_risque||'');
    champ('cause_origine').val(ro.cause_origine||'');
    champ('effet_consequence').val(ro.effet_consequence||'');
    $('#roProba').val(String(ro.probabilite||'')).trigger('change');
    $('#roGravite').val(String(ro.gravite||'')).trigger('change');
    champ('mesures_existantes').val(ro.mesures_existantes||'');
    $('#roMaitrise').val(String(ro.niveau_maitrise||'')).trigger('change');
    recalculer();
    if(ro.mode_degrade){ $('#roModeDegrade').val(ro.mode_degrade); toggleRefDegrade(); champ('reference_mode_degrade').val(ro.reference_mode_degrade||''); }
    d.actions.forEach(a=>ajouterAction({
      idro_action:a.idro_action, action:a.action_mettre_oeuvre, idresponsable:a.idresponsable,
      echeance:a.echeance, statut:a.statut_validation, motif_rejet:a.motif_rejet
    }));
    if(d.actions.length===0) ajouterAction();
    montrerEtape(1);
    $('#modalRO').modal('show');
  });
}

function supprimerRO(idro){
  Swal.fire({icon:'warning',title:'Supprimer ce risque ?',text:'Cette action est irréversible.',showCancelButton:true,
    confirmButtonColor:'#dc3545',cancelButtonText:'Annuler',confirmButtonText:'Supprimer'}).then(res=>{
    if(!res.isConfirmed) return;
    const fd=new FormData(); fd.append('csrf_token',CSRF); fd.append('idro',idro);
    fetch('delete_ro.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
      if(d.success){ Swal.fire({icon:'success',title:'Supprimé',text:d.message,timer:1500,showConfirmButton:false}).then(()=>location.reload()); }
      else Swal.fire({icon:'error',title:'Impossible',text:d.message,confirmButtonColor:'#dc3545'});
    });
  });
}

/* ---------------- validation cellule qualite ---------------- */
function ligneInfo(label,val){
  if(val===null||val===undefined||val==='') return '';
  return `<div class="col-md-6 mb-2"><div class="small text-muted font-weight-bold text-uppercase" style="font-size:10px;">${label}</div><div class="border rounded p-2 bg-light" style="font-size:12.5px;white-space:pre-wrap;">${esc(val)}</div></div>`;
}
function ouvrirValidation(idro){
  $('#modalValidation').modal('show');
  $('#listeValidation').html('<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin"></i> Chargement...</div>');
  const url = (idro!==undefined && idro!==null && idro!=='') ? ('liste_attente_ro.php?idro='+encodeURIComponent(idro)) : 'liste_attente_ro.php';
  fetch(url)
    .then(async r=>{ const t=await r.text(); try{ return JSON.parse(t); }catch(e){ throw new Error('Reponse invalide ('+r.status+') : '+t.slice(0,300)); } })
    .then(d=>{
    if(!d.success){ $('#listeValidation').html('<div class="alert alert-danger">'+esc(d.message)+'</div>'); return; }
    if(d.total===0){ $('#listeValidation').html('<div class="text-center text-muted py-4"><i class="fas fa-check-circle fa-2x d-block mb-2"></i>Aucune action en attente.</div>'); return; }
    const col={INACCEPTABLE:['#f8d7da','#721c24'],SURVEILLANCE:['#fff3cd','#856404'],ACCEPTABLE:['#d4edda','#155724']};
    let h='<p class="text-muted">'+d.total+' action(s) en attente. Vérifiez le détail du risque avant de décider.</p>';
    d.actions.forEach(a=>{
      const rat=a.codeprocessus?(esc(a.codeprocessus)+' - '+esc(a.nomprocessus)):(a.abrevserv?(esc(a.abrevserv)+' '+esc(a.libserv||'')):'-');
      const c=col[a.niveau_exposition]||['#e9ecef','#495057'];
      h+=`<div class="card mb-3" id="valcard_${a.idro_action}" style="border:1px solid #e3e6ea;border-radius:12px;">
        <div class="card-header d-flex justify-content-between align-items-center" style="background:#f4f7fb;">
          <div><b>RO n° ${a.idro}</b> &nbsp; <i class="fas fa-project-diagram text-primary"></i> ${rat}</div>
          <span style="background:${c[0]};color:${c[1]};border-radius:10px;padding:3px 10px;font-weight:700;font-size:12px;">${esc(a.niveau_exposition||'-')}</span>
        </div>
        <div class="card-body">
          <div class="row text-center mb-2">
            <div class="col"><div class="small text-muted">Probabilité</div><b>${esc(a.probabilite)}</b></div>
            <div class="col"><div class="small text-muted">Gravité</div><b>${esc(a.gravite)}</b></div>
            <div class="col"><div class="small text-muted">Crit. initiale</div><b>${esc(a.criticite_initiale)}</b></div>
            <div class="col"><div class="small text-muted">Maîtrise</div><b>${esc(a.niveau_maitrise)}</b></div>
            <div class="col"><div class="small text-muted">Crit. résiduelle</div><b>${esc(a.criticite_residuelle)}</b></div>
          </div>
          <div class="row">
            ${ligneInfo('Activité / Tâche',a.activite_tache)}
            ${ligneInfo('Résultats attendus',a.resultats_attendus)}
            ${ligneInfo('Description du risque',a.description_risque)}
            ${ligneInfo('Cause / origine',a.cause_origine)}
            ${ligneInfo('Effet / conséquences',a.effet_consequence)}
            ${ligneInfo('Mesures existantes',a.mesures_existantes)}
            ${a.mode_degrade?ligneInfo('Mode dégradé',a.mode_degrade+(a.reference_mode_degrade?' - '+a.reference_mode_degrade:'')):''}
          </div>
          <div class="p-2 mt-1 rounded" style="background:#eef3ff;border:1px solid #d7e2ff;">
            <div class="row">
              ${ligneInfo('Action à mettre en œuvre',a.action_mettre_oeuvre)}
              <div class="col-md-3 mb-2"><div class="small text-muted font-weight-bold text-uppercase" style="font-size:10px;">Responsable</div><div class="border rounded p-2 bg-white" style="font-size:12.5px;">${esc(a.responsable||'-')}</div></div>
              <div class="col-md-3 mb-2"><div class="small text-muted font-weight-bold text-uppercase" style="font-size:10px;">Échéance</div><div class="border rounded p-2 bg-white" style="font-size:12.5px;">${esc(a.echeance||'-')}</div></div>
            </div>
          </div>
          <!-- Zone de rejet (motif) integree -->
          <div class="mt-2" id="rejet_${a.idro_action}" style="display:none;">
            <label class="font-weight-bold text-danger mb-1" style="font-size:12.5px;"><i class="fas fa-comment-alt mr-1"></i>Motif du rejet <span class="text-danger">*</span></label>
            <textarea class="form-control" id="motif_${a.idro_action}" rows="3" placeholder="Expliquez pourquoi cette action est rejetée..."></textarea>
            <div class="text-right mt-2">
              <button class="btn btn-sm btn-secondary" onclick="annulerRejet('${a.idro_action}')">Annuler</button>
              <button class="btn btn-sm btn-danger" onclick="confirmerRejet('${a.idro_action}')"><i class="fas fa-times mr-1"></i>Confirmer le rejet</button>
            </div>
          </div>
        </div>
        <div class="card-footer text-right" id="footer_${a.idro_action}">
          <button class="btn btn-success" onclick="validerOui('${a.idro_action}')"><i class="fas fa-check mr-1"></i>Valider (alimente le PAC)</button>
          <button class="btn btn-danger" onclick="ouvrirRejet('${a.idro_action}')"><i class="fas fa-times mr-1"></i>Rejeter</button>
        </div>
      </div>`;
    });
    $('#listeValidation').html(h);
  })
  .catch(e=>{ $('#listeValidation').html('<div class="alert alert-danger" style="font-size:12px;white-space:pre-wrap;">'+esc(e.message)+'</div>'); });
}
function ouvrirRejet(ida){ $('#rejet_'+ida).slideDown(120); $('#footer_'+ida).hide(); setTimeout(()=>$('#motif_'+ida).focus(),150); }
function annulerRejet(ida){ $('#rejet_'+ida).slideUp(120); $('#footer_'+ida).show(); }
function confirmerRejet(ida){
  const motif=$('#motif_'+ida).val().trim();
  if(!motif){ Swal.fire({icon:'warning',title:'Motif requis',text:'Saisissez le motif du rejet.',confirmButtonColor:'#dc3545'}); return; }
  envoyerDecision(ida,'non',motif);
}
function validerOui(ida){
  Swal.fire({icon:'question',title:'Valider cette action ?',text:'Le PAC sera alimenté automatiquement.',showCancelButton:true,
    confirmButtonColor:'#1e8449',confirmButtonText:'Valider',cancelButtonText:'Annuler'}).then(res=>{
    if(res.isConfirmed) envoyerDecision(ida,'oui','');
  });
}
function envoyerDecision(ida,dec,motif){
  const fd=new FormData(); fd.append('csrf_token',CSRF); fd.append('idro_action',ida); fd.append('decision',dec); fd.append('motif',motif);
  Swal.fire({title:'Traitement...',didOpen:()=>Swal.showLoading(),allowOutsideClick:false});
  fetch('valider_ro_action.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.success){
      $('#valcard_'+ida).slideUp(150,function(){ $(this).remove();
        if($('#listeValidation .card').length===0){ setTimeout(()=>location.reload(),600); }
      });
      // Decrementer les compteurs (infobulle + carte KPI) a chaque action traitee.
      const c=$('#cptAttente'); let n=Math.max(0,parseInt(c.text()||'0')-1); c.text(n); c.toggle(n>0);
      const k=$('#kpiAttente'); if(k.length){ k.text(Math.max(0,parseInt(k.text()||'0')-1)); }
      Swal.fire({icon:'success',title:'Fait',text:d.message,timer:2200,showConfirmButton:false});
    }else Swal.fire({icon:'error',title:'Impossible',text:d.message,confirmButtonColor:'#dc3545'});
  }).catch(()=>Swal.fire({icon:'error',title:'Erreur reseau',confirmButtonColor:'#dc3545'}));
}

/* ---------------- notifications ---------------- */
function ouvrirNotifs(){
  $('#modalNotifs').modal('show');
  $('#listeNotifs').html('<div class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin"></i> Chargement...</div>');
  fetch('notifications_ro.php?action=list',{headers:{'Accept':'application/json'}})
    .then(async r=>{ const t=await r.text(); try{ return JSON.parse(t); }catch(e){ throw new Error('Reponse invalide ('+r.status+') : '+t.slice(0,300)); } })
    .then(d=>{
      if(!d.success){ $('#listeNotifs').html('<div class="alert alert-danger">'+esc(d.message)+'</div>'); return; }
      if(!d.notifications || d.notifications.length===0){ $('#listeNotifs').html('<div class="text-center text-muted py-3"><i class="fas fa-inbox fa-2x d-block mb-2"></i>Aucune notification.</div>'); return; }
      let h='';
      d.notifications.forEach(n=>{
        h+=`<div class="border rounded p-2 mb-2 notif-item" id="notif_${n.idnotif}" style="background:#fff8e1;">
          <div class="d-flex justify-content-between align-items-start">
            <div class="font-weight-bold" style="font-size:13px;">${esc(n.titre)} <span class="badge badge-warning">nouveau</span></div>
            <button class="btn btn-sm btn-outline-success py-0 px-1 ml-2" title="Marquer comme lu" onclick="marquerLu('${n.idnotif}')"><i class="fas fa-check"></i></button>
          </div>
          <div style="font-size:12.5px;">${esc(n.message)}</div>
          ${n.motif?`<div class="alert alert-danger py-1 px-2 mt-1 mb-0" style="font-size:12px;"><b>Motif :</b> ${esc(n.motif)}</div>`:''}
          <div class="text-muted" style="font-size:11px;">${esc(n.date_creation)}</div>
        </div>`;
      });
      $('#listeNotifs').html(h);
    })
    .catch(e=>{ $('#listeNotifs').html('<div class="alert alert-danger" style="font-size:12px;white-space:pre-wrap;">'+esc(e.message)+'</div>'); });
}
function majCompteurNotif(n){
  const c=$('#cptNotif'); c.text(n); c.toggle(n>0);
}
function marquerLu(idnotif){
  const fd=new FormData(); fd.append('csrf_token',CSRF); fd.append('idnotif',idnotif);
  fetch('notifications_ro.php?action=read',{method:'POST',body:fd})
    .then(async r=>{ const t=await r.text(); try{ return JSON.parse(t); }catch(e){ throw new Error('Reponse invalide ('+r.status+')'); } })
    .then(d=>{
      if(!d.success){ Swal.fire({icon:'error',title:'Erreur',text:d.message||'Action impossible',confirmButtonColor:'#dc3545'}); return; }
      $('#notif_'+idnotif).slideUp(150,function(){
        $(this).remove();
        majCompteurNotif(Math.max(0, parseInt($('#cptNotif').text()||'0')-1));
        if($('#listeNotifs .notif-item').length===0){
          $('#listeNotifs').html('<div class="text-center text-muted py-3"><i class="fas fa-inbox fa-2x d-block mb-2"></i>Aucune notification.</div>');
        }
      });
    })
    .catch(e=>{ Swal.fire({icon:'error',title:'Erreur',text:e.message,confirmButtonColor:'#dc3545'}); });
}
function toutLu(){
  if($('#listeNotifs .notif-item').length===0){ return; }
  const fd=new FormData(); fd.append('csrf_token',CSRF); fd.append('idnotif','all');
  fetch('notifications_ro.php?action=read',{method:'POST',body:fd})
    .then(async r=>{ const t=await r.text(); try{ return JSON.parse(t); }catch(e){ throw new Error('Reponse invalide ('+r.status+')'); } })
    .then(d=>{
      if(!d.success){ Swal.fire({icon:'error',title:'Erreur',text:d.message||'Action impossible',confirmButtonColor:'#dc3545'}); return; }
      majCompteurNotif(0);
      $('#listeNotifs').html('<div class="text-center text-muted py-3"><i class="fas fa-inbox fa-2x d-block mb-2"></i>Aucune notification.</div>');
    })
    .catch(e=>{ Swal.fire({icon:'error',title:'Erreur',text:e.message,confirmButtonColor:'#dc3545'}); });
}
</script>
</body></html>