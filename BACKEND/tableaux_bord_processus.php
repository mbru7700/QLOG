<?php
/**
 * tableaux_bord_processus.php
 * -----------------------------------------------------------------------------
 * Module « Tableaux de bord de processus » (QLOG SMQ).
 *
 * Chaque pilote definit les indicateurs de ses processus, leur mode de calcul
 * et leur cible, saisit les valeurs mensuelles, et le tableau de bord se calcule
 * automatiquement (resultat annuel, appreciation, performance globale).
 *
 * Habilitation : un pilote ne voit que les tableaux de bord de ses processus
 * affectes ; administrateur et cellule qualite voient tout.
 *
 * Securite : controle d'acces serveur, CSRF, PDO prepare, sortie echappee.
 */

require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");
require_once('acces_processus.php');
require_once('tdb_commun.php');

$csrf = acc_csrf_token();
$isCQ = acc_acces_total();

// ---- Processus accessibles --------------------------------------------------
if ($isCQ) {
    $procAcc = $pdo->query("SELECT idprocessus, codeprocessus, nomprocessus FROM processus_smq ORDER BY codeprocessus")
        ->fetchAll(PDO::FETCH_ASSOC);
} else {
    $aut = array_map('intval', acc_processus_autorises());
    if (empty($aut)) {
        $procAcc = [];
    } else {
        $ph = implode(',', array_fill(0, count($aut), '?'));
        $sp = $pdo->prepare("SELECT idprocessus, codeprocessus, nomprocessus FROM processus_smq
                             WHERE idprocessus IN ($ph) ORDER BY codeprocessus");
        $sp->execute($aut);
        $procAcc = $sp->fetchAll(PDO::FETCH_ASSOC);
    }
}

// ---- Processus et annee selectionnes ---------------------------------------
$idSel = acc_valid_id($_GET['idprocessus'] ?? '');
$idsAcc = array_map(fn($p) => (int)$p['idprocessus'], $procAcc);
if ($idSel === false || !in_array((int)$idSel, $idsAcc, true)) {
    $idSel = $idsAcc[0] ?? false;    // premier accessible par defaut
}

$annee = (int)($_GET['annee'] ?? date('Y'));
if ($annee < 2000 || $annee > 2100) $annee = (int)date('Y');

// Processus M3 « Gerer le budget et la finance » (idprocessus = 3) : son tableau
// de bord n'est pas saisi dans QLOG mais consulte en lecture seule depuis FINEX.
$estM3 = ((int)$idSel === 3);

$proc = [];
$dash = ['indicateurs' => [], 'global' => ['perf' => null, 'appr' => null]];
$anneesDispo = [];
$anneesAvecIndic = [];

if ($idSel !== false) {
    $sp = $pdo->prepare("SELECT codeprocessus, nomprocessus, sponsorprocessus, piloteprocessus, copiloteprocessus
                         FROM processus_smq WHERE idprocessus = ?");
    $sp->execute([$idSel]);
    $proc = $sp->fetch(PDO::FETCH_ASSOC) ?: [];

    $dash = tdb_calculer_dashboard($pdo, (int)$idSel, $annee);

    $sa = $pdo->prepare("SELECT DISTINCT annee FROM tdb_indicateur_smq WHERE idprocessus = ? AND annee > 0 ORDER BY annee DESC");
    $sa->execute([$idSel]);
    $anneesAvecIndic = array_map('intval', $sa->fetchAll(PDO::FETCH_COLUMN));
    $anneesDispo = $anneesAvecIndic;
}
// Annees du processus a partir desquelles on peut reconduire (toute annee ayant des indicateurs).
$anneesSource = $anneesAvecIndic;
$curY = (int)date('Y');
foreach ([$curY + 1, $curY, $curY - 1, $annee] as $y) { if (!in_array($y, $anneesDispo, true)) $anneesDispo[] = $y; }
// Pour M3, les annees proviennent des exercices FINEX (base partagee).
if ($estM3) {
    try {
        $yx = array_map('intval', $pdo->query("SELECT DISTINCT annee FROM exercices_finex WHERE annee > 0 ORDER BY annee DESC")->fetchAll(PDO::FETCH_COLUMN));
        foreach ($yx as $y) { if (!in_array($y, $anneesDispo, true)) $anneesDispo[] = $y; }
    } catch (Throwable $e) { /* exercices_finex absente : annees par defaut conservees */ }
}
rsort($anneesDispo);

$mois = tdb_mois_noms();

// Responsables de suivi (liste deroulante, alimentee par responsable_action_smq)
$responsables = $pdo->query("SELECT idresponsable, responsable FROM responsable_action_smq ORDER BY responsable")
    ->fetchAll(PDO::FETCH_ASSOC);

// Historique des analyses des contre-performances (annee + processus courants)
$analyses = [];
if ($idSel !== false) {
    $san = $pdo->prepare("SELECT a.idanalyse, a.idindicateur, a.annee, a.mois, a.causes, a.actions_amelioration, a.delai,
                                 a.statut_validation, a.motif_rejet, a.nature_constat,
                                 COALESCE(a.libelle_indicateur, i.libelle) AS libelle
                          FROM tdb_analyse_smq a
                          LEFT JOIN tdb_indicateur_smq i ON i.idindicateur = a.idindicateur
                          WHERE a.idprocessus = ? AND a.annee = ?
                          ORDER BY a.datesaizi DESC, a.idanalyse DESC");
    $san->execute([$idSel, $annee]);
    $analyses = $san->fetchAll(PDO::FETCH_ASSOC);
}

/** Formatage d'une valeur selon l'indicateur (pourcentage ou valeur + unite). */
function tdb_fmt($val, array $ind): string
{
    if ($val === null) return '<span class="text-muted">-</span>';
    if ((int)$ind['format_pourcent'] === 1) {
        return number_format((float)$val * 100, 1, ',', ' ') . ' %';
    }
    $u = trim((string)$ind['unite']);
    $s = number_format((float)$val, ((float)$val == (int)$val) ? 0 : 2, ',', ' ');
    return htmlspecialchars($s . ($u !== '' && $u !== '%' ? ' ' . $u : ''));
}
function tdb_fmt_cible(array $ind): string
{
    $sym = (($ind['sens'] ?? 'croissant') === 'decroissant') ? '&le; ' : '&ge; ';
    return $sym . tdb_fmt((float)$ind['cible'], $ind);
}
/** Valeur d'en-tete : '-' si vide. */
function tdb_meta($v): string
{
    $v = trim((string)($v ?? ''));
    return htmlspecialchars($v !== '' ? $v : '-');
}
/** Badge de statut de validation d'une analyse. */
function tdb_statut_badge(?string $s): string
{
    $s = $s ?: 'Valide';
    if ($s === 'En attente')   { $bg = '#fff3cd'; $fg = '#856404'; $bd = '#f39c12'; $lib = 'En attente'; }
    elseif ($s === 'Rejete')   { $bg = '#f8d7da'; $fg = '#721c24'; $bd = '#dc3545'; $lib = 'Rejeté'; }
    else                       { $bg = '#d4edda'; $fg = '#155724'; $bd = '#28a745'; $lib = 'Validé'; }
    return '<span class="appr-badge" style="background:' . $bg . ';color:' . $fg . ';border:1px solid ' . $bd . ';">' . $lib . '</span>';
}
/**
 * Carte « Historique des analyses des contre-performances », commune aux
 * processus standards et a M3. Le pilote propose, la cellule qualite valide ou
 * rejette (le PAC est alimente a la validation).
 */
function tdb_render_analyses_card(array $analyses, array $mois, bool $peutGerer, bool $estCQ, string $addOnclick, int $annee): void
{
?>
<div class="card card-tdb">
  <div class="hdr-tdb d-flex justify-content-between align-items-center">
    <h5 class="mb-0"><i class="fas fa-triangle-exclamation mr-2"></i>Historique des analyses des contre-performances</h5>
    <div class="d-flex align-items-center flex-wrap" style="gap:8px;">
      <?php if ($estCQ): ?>
      <button class="btn btn-sm position-relative" style="background:#fff3cd;color:#856404;font-weight:700;border:1px solid #f39c12;" onclick="ouvrirAValiderTdb()" title="Analyses en attente de validation">
        <i class="fas fa-clipboard-check mr-1"></i>À valider<span id="tdbAValiderCount" class="badge badge-danger" style="display:none;position:absolute;top:-8px;right:-8px;">0</span>
      </button>
      <?php endif; ?>
      <button class="btn btn-sm position-relative" style="background:#fff;color:var(--anac);font-weight:700;" onclick="ouvrirNotifsTdb()" title="Mes notifications">
        <i class="fas fa-bell"></i><span id="tdbNotifCount" class="badge badge-danger" style="display:none;position:absolute;top:-8px;right:-8px;">0</span>
      </button>
      <?php if ($peutGerer): ?>
      <button class="btn btn-sm" style="background:#fff;color:var(--anac);font-weight:700;" onclick="<?php echo htmlspecialchars($addOnclick);?>"><i class="fas fa-plus mr-1"></i>Proposer une analyse</button>
      <?php endif; ?>
    </div>
  </div>
  <div class="card-body p-2">
    <div class="table-responsive">
      <table class="table table-bordered mb-0" style="font-size:12.5px;">
        <thead><tr style="background:#f4f7fb;">
          <th>Indicateur non atteint</th><th>Mois</th><th>Année</th>
          <th>Causes de la non-atteinte</th><th>Actions d'amélioration</th><th>Délai</th><th>Statut</th>
          <?php if ($peutGerer || $estCQ): ?><th class="text-center" width="120">Actions</th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php if (empty($analyses)): ?>
          <tr><td colspan="<?php echo ($peutGerer || $estCQ) ? 8 : 7;?>" class="text-center text-muted py-3">Aucune analyse pour <?php echo (int)$annee;?>.</td></tr>
        <?php else: foreach ($analyses as $a):
            $stv = $a['statut_validation'] ?? 'Valide';
        ?>
          <tr>
            <td style="max-width:200px;white-space:normal;"><?php echo htmlspecialchars($a['libelle'] ?? '-');?></td>
            <td><?php echo !empty($a['mois']) ? htmlspecialchars($mois[(int)$a['mois']] ?? '') : '-';?></td>
            <td><?php echo (int)$a['annee'];?></td>
            <td style="max-width:240px;white-space:normal;"><?php echo htmlspecialchars($a['causes'] ?? '');?></td>
            <td style="max-width:240px;white-space:normal;"><?php echo htmlspecialchars($a['actions_amelioration'] ?? '');?></td>
            <td><?php echo !empty($a['delai']) ? htmlspecialchars(date('d/m/Y', strtotime($a['delai']))) : '-';?></td>
            <td><?php echo tdb_statut_badge($stv);
              if ($stv === 'Rejete' && !empty($a['motif_rejet'])): ?>
              <i class="fas fa-circle-info text-danger ml-1" data-toggle="tooltip" title="<?php echo htmlspecialchars($a['motif_rejet']);?>"></i>
              <?php endif; ?>
            </td>
            <?php if ($peutGerer || $estCQ): ?>
            <td class="text-center" style="white-space:nowrap;">
              <?php if ($estCQ && $stv === 'En attente'): ?>
              <button class="btn btn-sm btn-outline-success" title="Valider et alimenter le PAC" onclick="validerAnalyse('<?php echo (int)$a['idanalyse'];?>')"><i class="fas fa-check"></i></button>
              <button class="btn btn-sm btn-outline-danger" title="Rejeter avec motif" onclick="rejeterAnalyse('<?php echo (int)$a['idanalyse'];?>')"><i class="fas fa-xmark"></i></button>
              <?php endif; ?>
              <?php if ($peutGerer && $stv === 'Rejete'):
                  $anData = json_encode([
                      'id' => (int)$a['idanalyse'], 'libelle' => $a['libelle'] ?? '', 'mois' => $a['mois'] ?? '',
                      'causes' => $a['causes'] ?? '', 'actions' => $a['actions_amelioration'] ?? '', 'delai' => $a['delai'] ?? '',
                  ], JSON_UNESCAPED_UNICODE);
              ?>
              <button class="btn btn-sm btn-outline-primary" title="Réanalyser et renvoyer en validation" data-an='<?php echo htmlspecialchars($anData, ENT_QUOTES);?>' onclick="reanalyser(this)"><i class="fas fa-rotate"></i></button>
              <?php endif; ?>
              <?php if ($estCQ): ?>
              <button class="btn btn-sm btn-outline-secondary" title="Supprimer" onclick="supprimerAnalyse('<?php echo (int)$a['idanalyse'];?>')"><i class="fas fa-trash"></i></button>
              <?php endif; ?>
            </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<script>window.__tdbOpener=function(){ <?php echo $addOnclick;?> };</script>
<?php
}
?>
<?php include("menu.php"); ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
<style>
:root{--anac:#03224c;--anac2:#1e4a8e;}
.card-tdb{border:none;border-radius:14px;box-shadow:0 6px 24px rgba(0,0,0,.08);overflow:hidden;margin-bottom:18px;}
.hdr-tdb{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;padding:14px 20px;}
.tdb-meta{display:flex;flex-wrap:wrap;gap:16px;}
.tdb-meta .it{min-width:160px;}
.tdb-meta .lb{font-size:10px;text-transform:uppercase;opacity:.8;font-weight:700;}
.tdb-meta .vl{font-size:14px;font-weight:700;}
.perf-box{border-radius:12px;padding:14px 18px;color:#fff;text-align:center;min-width:180px;}
.perf-box .pct{font-size:30px;font-weight:800;line-height:1;}
.perf-box .lb{font-size:11px;font-weight:600;opacity:.95;}
.tbl-tdb{font-size:12px;}
.tbl-tdb thead th{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;border:none;padding:8px 6px;font-size:11px;text-align:center;white-space:nowrap;}
.tbl-tdb td{text-align:center;vertical-align:middle;padding:6px;}
.tbl-tdb td.lib{text-align:left;font-weight:600;max-width:260px;white-space:normal;word-break:break-word;}
.appr-badge{display:inline-block;border-radius:12px;padding:3px 10px;font-size:11px;font-weight:700;white-space:nowrap;}
.freq-badge{background:#e9ecef;color:#495057;border-radius:8px;padding:2px 7px;font-size:10px;font-weight:700;}
.mois-cell{color:#495057;}
.periode-cell{background:#f3f6fb;border-left:2px solid #d4ddea;}
.periode-tag{display:block;font-size:9px;font-weight:700;color:var(--anac2);letter-spacing:.3px;margin-bottom:1px;text-transform:uppercase;}
.res-cell{font-weight:800;color:var(--anac);}
</style>
</div></aside>
<div class="content-wrapper">
<section class="content-header"><div class="container-fluid">
  <div class="d-flex justify-content-between align-items-center flex-wrap" style="gap:10px;">
    <h1 class="mb-0" style="color:var(--anac);font-weight:700">
      <i class="fas fa-gauge-high mr-2"></i>Tableaux de bord de processus
      <small class="ml-2" style="font-size:14px;color:var(--anac2);">Indicateurs, cibles et performance</small>
    </h1>
    <?php if ($isCQ): /* Admin / cellule qualite uniquement */ ?>
    <button type="button" class="btn btn-sm" style="background:#b36b00;color:#fff;font-weight:600;"
            onclick="ouvrirRappelReporting()" title="Envoyer un rappel de reporting aux pilotes et co-pilotes des processus en retard">
      <i class="fas fa-bell mr-1"></i>Rappel reporting
    </button>
    <?php endif; ?>
  </div>
</div></section>

<section class="content"><div class="container-fluid">

<?php if (empty($procAcc)): ?>
  <div class="alert alert-warning">Aucun processus ne vous est affecte. Contactez l'administrateur pour obtenir vos habilitations.</div>
<?php else: ?>

<!-- Selecteurs -->
<div class="card card-tdb"><div class="card-body p-3">
  <form method="GET" class="form-row align-items-end" id="formSel">
    <div class="col-md-6 col-12 mb-2">
      <label class="small font-weight-bold mb-1">Processus</label>
      <select name="idprocessus" id="selProcessus" class="form-control form-control-sm select2-tdb">
        <?php foreach ($procAcc as $p): ?>
        <option value="<?php echo (int)$p['idprocessus'];?>" <?php echo ((int)$p['idprocessus'] === (int)$idSel) ? 'selected' : '';?>>
          <?php echo htmlspecialchars($p['codeprocessus'] . ' - ' . $p['nomprocessus']);?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3 col-6 mb-2">
      <label class="small font-weight-bold mb-1">Annee</label>
      <select name="annee" id="selAnnee" class="form-control form-control-sm">
        <?php foreach ($anneesDispo as $y): ?>
        <option value="<?php echo $y;?>" <?php echo ($y === $annee) ? 'selected' : '';?>><?php echo $y;?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3 col-6 mb-2 d-flex" style="gap:6px;">
      <?php if ($idSel !== false && tdb_peut_gerer($idSel)): ?>
      <button type="button" class="btn btn-sm btn-block mb-1" style="background:var(--anac);color:#fff;" onclick="ouvrirGestion()">
        <i class="fas fa-sliders mr-1"></i>Gerer les indicateurs
      </button>
      <?php if (!empty($anneesSource)): ?>
      <button type="button" class="btn btn-sm btn-block btn-outline-secondary" onclick="ouvrirReconduction()">
        <i class="fas fa-rotate mr-1"></i>Reconduire des indicateurs
      </button>
      <?php endif; ?>
      <?php endif; ?>
    </div>
  </form>
</div></div>

<?php
$peutGerer = ($idSel !== false && tdb_peut_gerer($idSel));
$g = $dash['global'];
$gc = tdb_couleurs_appreciation($g['appr']);
$perfTxt = ($g['perf'] === null) ? '-' : number_format($g['perf'] * 100, 1, ',', ' ') . ' %';
?>

<?php if ($estM3): /* M3 : synthese budgetaire consultee depuis FINEX, puis ses propres indicateurs */ ?>
<?php include('tdb_finex_m3.php'); ?>
<div class="d-flex align-items-center mt-2 mb-2" style="gap:10px;">
  <h5 class="mb-0" style="color:var(--anac);font-weight:700;"><i class="fas fa-list-check mr-2"></i>Indicateurs propres au processus (saisis dans QLOG)</h5>
</div>
<?php endif; ?>

<!-- En-tete du tableau de bord -->
<div class="card card-tdb">
  <div class="hdr-tdb d-flex justify-content-between align-items-center flex-wrap" style="gap:14px;">
    <div class="tdb-meta">
      <div class="it"><div class="lb">Processus</div><div class="vl"><?php echo htmlspecialchars(($proc['codeprocessus'] ?? '') . ' ' . ($proc['nomprocessus'] ?? ''));?></div></div>
      <div class="it"><div class="lb">Sponsor</div><div class="vl"><?php echo tdb_meta($proc['sponsorprocessus'] ?? '');?></div></div>
      <div class="it"><div class="lb">Pilote</div><div class="vl"><?php echo tdb_meta($proc['piloteprocessus'] ?? '');?></div></div>
      <div class="it"><div class="lb">Co-pilote</div><div class="vl"><?php echo tdb_meta($proc['copiloteprocessus'] ?? '');?></div></div>
      <div class="it"><div class="lb">Annee</div><div class="vl"><?php echo $annee;?></div></div>
    </div>
    <div class="perf-box" style="background:<?php echo $gc['bd'];?>;">
      <div class="pct"><?php echo $perfTxt;?></div>
      <div class="lb">Performance globale</div>
      <div class="lb" style="margin-top:3px;"><?php echo htmlspecialchars($gc['lib']);?></div>
    </div>
  </div>

  <div class="card-body p-2">
    <!-- Graphiques des indicateurs mis en avant -->
    <div class="row" id="zoneGraphiques"></div>

    <?php if (empty($dash['indicateurs'])): ?>
      <div class="text-center py-5 text-muted">
        <i class="fas fa-chart-line fa-3x d-block mb-3"></i>
        Aucun indicateur défini pour ce processus en <?php echo (int)$annee;?>.
        <?php if ($peutGerer): ?>
        <div class="mt-3" style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
          <button class="btn" style="background:var(--anac);color:#fff;" onclick="ouvrirIndicateur()"><i class="fas fa-plus mr-1"></i>Créer un indicateur</button>
          <?php if (!empty($anneesSource)): ?>
          <button class="btn btn-outline-secondary" onclick="ouvrirReconduction()"><i class="fas fa-rotate mr-1"></i>Reconduire ceux de <?php echo (int)max($anneesSource);?></button>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-bordered tbl-tdb mb-0">
        <thead>
          <tr>
            <th>N°</th><th style="text-align:left;">Indicateur</th><th>Freq.</th>
            <?php foreach ($mois as $mn): ?><th><?php echo mb_substr($mn, 0, 3);?></th><?php endforeach; ?>
            <th>Cible</th>
            <th title="Responsable de suivi" data-toggle="tooltip">RS</th>
            <th style="background:#6b7a90;">Résultat <?php echo (int)$annee - 1;?></th>
            <th>Résultat <?php echo (int)$annee;?></th>
            <th>Appreciation</th>
            <th>Enregistré par</th>
            <?php if ($peutGerer): ?><th>Actions</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php $n = 1; foreach ($dash['indicateurs'] as $row):
            $ind = $row['indicateur'];
            $ac = tdb_couleurs_appreciation($row['appreciation']);
        ?>
          <tr>
            <td><?php echo $n++;?></td>
            <td class="lib">
              <?php echo htmlspecialchars($ind['libelle']);?>
              <div class="text-muted" style="font-size:10px;font-weight:400;">
                <?php echo htmlspecialchars($ind['mode_calcul_texte'] ?? ($ind['type_calcul'] === 'ratio'
                    ? ('(' . $ind['libelle_num'] . ' / ' . $ind['libelle_den'] . ')')
                    : $ind['libelle_num']));?>
              </div>
            </td>
            <td><span class="freq-badge"><?php echo htmlspecialchars($ind['frequence']);?></span></td>
            <?php foreach ($row['periodes'] as $pr): $estMois = ((int)$pr['col'] === 1); ?>
            <td class="mois-cell<?php echo $estMois ? '' : ' periode-cell';?>" colspan="<?php echo (int)$pr['col'];?>">
              <?php if (!$estMois): ?><span class="periode-tag"><?php echo htmlspecialchars($pr['label']);?></span><?php endif; ?>
              <?php echo tdb_fmt($pr['valeur'], $ind);?>
            </td>
            <?php endforeach; ?>
            <td><?php echo tdb_fmt_cible($ind);?></td>
            <td style="max-width:150px;white-space:normal;font-size:12px;">
              <?php if (!empty($ind['responsable_nom'])): ?>
                <span class="text-success"><?php echo htmlspecialchars($ind['responsable_nom']);?></span>
              <?php else: ?>
                <span class="font-weight-bold" style="color:#dc3545;">À définir</span>
              <?php endif; ?>
            </td>
            <td class="res-cell" style="color:#6c757d;"><?php echo tdb_fmt($row['resultat_n1'] ?? null, $ind);?></td>
            <td class="res-cell">
              <?php
                echo tdb_fmt($row['resultat'], $ind);
                $rc = $row['resultat']; $rp = $row['resultat_n1'] ?? null;
                if ($rc !== null && $rp !== null && (float)$rc != (float)$rp) {
                    $hausse = (float)$rc > (float)$rp;
                    // Pour un indicateur decroissant, une baisse est une amelioration.
                    $bon = (($ind['sens'] ?? 'croissant') === 'decroissant') ? !$hausse : $hausse;
                    $coul = $bon ? '#28a745' : '#dc3545';
                    $fle  = $hausse ? '&#9650;' : '&#9660;';
                    echo ' <span style="color:' . $coul . ';font-size:11px;" title="Comparaison avec ' . ((int)$annee - 1) . '">' . $fle . '</span>';
                }
              ?>
            </td>
            <td><span class="appr-badge" style="background:<?php echo $ac['bg'];?>;color:<?php echo $ac['fg'];?>;border:1px solid <?php echo $ac['bd'];?>;"><?php echo htmlspecialchars($ac['lib']);?></span></td>
            <td style="white-space:nowrap;font-size:12px;"
                <?php $__cre = trim((string)($ind['cree_par'] ?? '')); if ($__cre !== ''): ?>data-toggle="tooltip" title="Créé par <?php echo htmlspecialchars($__cre . (!empty($ind['cree_le']) ? ' le ' . date('d/m/Y H:i', strtotime($ind['cree_le'])) : ''));?>"<?php endif; ?>>
              <?php if (!empty($ind['enregistre_par'])): ?>
                <i class="fas fa-user-edit text-secondary mr-1"></i><?php echo htmlspecialchars($ind['enregistre_par']);?>
                <?php if (!empty($ind['enregistre_le'])): ?><div class="text-muted"><?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($ind['enregistre_le'])));?></div><?php endif; ?>
              <?php else: ?>
                <span class="text-muted">-</span>
              <?php endif; ?>
            </td>
            <?php if ($peutGerer): ?>
            <td style="white-space:nowrap;">
              <button class="btn btn-sm btn-outline-success" title="Saisir les valeurs" onclick="ouvrirSaisie('<?php echo (int)$ind['idindicateur'];?>')"><i class="fas fa-keyboard"></i></button>
              <button class="btn btn-sm btn-outline-primary" title="Modifier" onclick="ouvrirIndicateur('<?php echo (int)$ind['idindicateur'];?>')"><i class="fas fa-pen"></i></button>
              <button class="btn btn-sm btn-outline-danger" title="Supprimer" onclick="supprimerIndicateur('<?php echo (int)$ind['idindicateur'];?>')"><i class="fas fa-trash"></i></button>
            </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="p-2 d-flex flex-wrap" style="gap:14px;font-size:11px;color:#6c757d;">
      <span><span class="appr-badge" style="background:#d4edda;color:#155724;border:1px solid #28a745;">Atteint</span> cible atteinte</span>
      <span><span class="appr-badge" style="background:#fff3cd;color:#856404;border:1px solid #f39c12;">Moyen</span> proche de la cible</span>
      <span><span class="appr-badge" style="background:#f8d7da;color:#721c24;border:1px solid #dc3545;">Critique</span> sous le seuil</span>
      <span class="ml-auto">Freq. : M mensuelle, T trimestrielle, S semestrielle, A annuelle</span>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Historique des analyses des contre-performances -->
<?php tdb_render_analyses_card($analyses, $mois, $peutGerer, $isCQ, $estM3 ? 'ouvrirAnalyseM3()' : 'ouvrirAnalyse()', (int)$annee); ?>
<?php endif; // procAcc non vide ?>
</div></section>
</div><!-- /content-wrapper -->

<?php if ($isCQ): ?>
<!-- ===================== MODALE RAPPEL REPORTING (admin / CQ) ===================== -->
<style>#modalRappel, #modalRappel .modal-content{font-family:'Candara','Calibri','Segoe UI',Arial,sans-serif;}</style>
<div class="modal fade" id="modalRappel" tabindex="-1">
 <div class="modal-dialog modal-lg modal-dialog-scrollable">
  <div class="modal-content" style="border-radius:12px;">
    <div class="modal-header" style="background:var(--anac);color:#fff;">
      <h5 class="modal-title"><i class="fas fa-bell mr-2"></i>Rappel de reporting aux pilotes</h5>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <div class="form-row mb-2">
        <div class="col-md-7 mb-1">
          <label class="small font-weight-bold mb-1">Destinataires</label>
          <select id="rappelProc" class="form-control form-control-sm" onchange="chargerApercuRappel()">
            <option value="">Tous les processus (envoi groupé)</option>
          </select>
        </div>
        <div class="col-md-5 mb-1">
          <label class="small font-weight-bold mb-1">Année</label>
          <select id="rappelAnnee" class="form-control form-control-sm" onchange="chargerApercuRappel()">
            <option value="">Campagne en cours</option>
          </select>
        </div>
      </div>
      <div id="rappelBody"></div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
      <button type="button" class="btn" id="btnEnvoyerRappels" style="background:#03224c;color:#fff;" onclick="envoyerRappels()" disabled>
        <i class="fas fa-paper-plane mr-1"></i>Envoyer les rappels
      </button>
    </div>
  </div>
 </div>
</div>
<?php endif; ?>

<!-- ===================== MODALE GESTION DES INDICATEURS ===================== -->
<style>
#modalGestion .modal-dialog{max-width:96vw;width:96vw;margin:1rem auto;}
#modalGestion .modal-body{max-height:calc(100vh - 170px);overflow:auto;}
#modalGestion table{font-size:12px;}
#modalGestion td,#modalGestion th{vertical-align:middle;}
</style>
<div class="modal fade" id="modalGestion" tabindex="-1">
 <div class="modal-dialog modal-dialog-scrollable">
  <div class="modal-content" style="border-radius:14px;overflow:hidden;">
    <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
      <h5 class="modal-title"><i class="fas fa-sliders mr-2"></i>Indicateurs du processus</h5>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <div class="text-right mb-2"><button class="btn btn-sm" style="background:var(--anac);color:#fff;" onclick="ouvrirIndicateur()"><i class="fas fa-plus mr-1"></i>Nouvel indicateur</button></div>
      <div id="listeIndicateurs"></div>
    </div>
  </div>
 </div>
</div>

<!-- ===================== MODALE INDICATEUR (CREER / MODIFIER) ===================== -->
<div class="modal fade" id="modalIndicateur" tabindex="-1" data-backdrop="static">
 <div class="modal-dialog modal-xl modal-dialog-scrollable">
  <div class="modal-content" style="border-radius:14px;overflow:hidden;">
    <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
      <h5 class="modal-title"><i class="fas fa-chart-line mr-2"></i><span id="indTitre">Nouvel indicateur</span></h5>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <form id="formInd">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf);?>">
        <input type="hidden" name="idindicateur" id="indId" value="">
        <input type="hidden" name="annee" id="indAnnee" value="<?php echo (int)$annee;?>">

        <div class="form-group">
          <label class="small font-weight-bold">Processus concerné <span class="text-danger">*</span>
            <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Processus auquel se rattache l'indicateur. Seuls vos processus affectés apparaissent ; l'administrateur les voit tous."></i></label>
          <select class="form-control select2-ind" name="idprocessus" id="indProc">
            <?php foreach ($procAcc as $p): ?>
            <option value="<?php echo (int)$p['idprocessus'];?>" <?php echo ((int)$p['idprocessus'] === (int)$idSel) ? 'selected' : '';?>>
              <?php echo htmlspecialchars($p['codeprocessus'] . ' - ' . $p['nomprocessus']);?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="small font-weight-bold">Objectif
            <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Objectif qualité visé, par exemple : assurer la disponibilité des systèmes d'information."></i></label>
          <textarea class="form-control" name="objectif" id="indObjectif" rows="2"></textarea>
        </div>

        <div class="form-group">
          <label class="small font-weight-bold">Indicateur <span class="text-danger">*</span>
            <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Nom de l'indicateur, par exemple : taux d'équipements informatiques opérationnels."></i></label>
          <textarea class="form-control" name="libelle" id="indLibelle" rows="2"></textarea>
        </div>

        <div class="p-2 mb-2" style="background:#f4f7fb;border:1px solid #e3e6ea;border-radius:10px;">
          <div class="form-group mb-2">
            <label class="small font-weight-bold">Type de calcul
              <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Choisissez la façon dont la valeur de l'indicateur est obtenue : un ratio, un décompte, un résultat d'enquête, une moyenne, ou une formule libre."></i></label>
            <select class="form-control" name="type_calcul" id="indType" onchange="majTypeCalcul()">
              <option value="ratio">Ratio (numérateur ÷ dénominateur)</option>
              <option value="somme">Décompte (je compte un nombre d'éléments)</option>
              <option value="dernier">Résultat d'enquête ou d'évaluation (je saisis le résultat)</option>
              <option value="moyenne">Moyenne de valeurs saisies (note, maturité…)</option>
              <option value="formule">Formule personnalisée (A, B, différence de dates…)</option>
            </select>
            <div id="typeHint" class="small text-muted mt-1"></div>
          </div>
          <div id="blocNumDen">
          <div class="form-row">
            <div class="form-group col-md-6 mb-1">
              <label class="small font-weight-bold" id="lblNum">Numérateur <span class="text-danger">*</span>
                <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Donnée du numérateur, par exemple : nombre d'équipements opérationnels."></i></label>
              <textarea class="form-control" name="libelle_num" id="indNum" rows="2" oninput="majFormule()"></textarea>
            </div>
            <div class="form-group col-md-6 mb-1" id="blocDen">
              <label class="small font-weight-bold">Dénominateur <span class="text-danger">*</span>
                <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Donnée du dénominateur, par exemple : nombre total d'équipements."></i></label>
              <textarea class="form-control" name="libelle_den" id="indDen" rows="2" oninput="majFormule()"></textarea>
            </div>
          </div>
          <div class="form-group mb-0" id="blocMode">
            <label class="small font-weight-bold mb-1"><i class="fas fa-calculator mr-1 text-success"></i>Mode de calcul (formule générée automatiquement)</label>
            <textarea class="form-control" name="mode_calcul_texte" id="indModeTexte" rows="2" readonly
              style="background:#e9f7ef;color:#1e8449;font-weight:700;cursor:not-allowed;" placeholder="La formule s'écrit automatiquement à partir du numérateur et du dénominateur."></textarea>
          </div>
          </div>

          <!-- Formule personnalisée : operandes + formule libre -->
          <div id="blocFormule" style="display:none;">
            <div class="p-2 mb-2" style="background:#eef3ff;border:1px solid #d7e2ff;border-radius:10px;font-size:12px;color:#243b5a;">
              <b>Comment ça marche.</b> Vous listez vos données (opérandes). Chacune reçoit une lettre : A, B, C...
              Vous écrivez ensuite votre formule avec ces lettres et les opérateurs + (addition), - (soustraction),
              * (multiplication), / (division) et des parenthèses.
              Exemples : <code>A - B</code>, <code>A + B - C</code>, <code>(A - B) / B</code>, <code>A - B * 100</code>, <code>(A + B) / 2</code>.
              La multiplication et la division sont prioritaires sur l'addition et la soustraction, comme en mathématiques.
              <div class="mt-1"><b>Durée en jours.</b> Choisissez l'unité « jours » plus bas : vos opérandes deviennent des dates
              et la formule <code>B - A</code> donne le nombre de jours entre deux dates (par exemple 01/01/2025 et 31/12/2025).</div>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-1">
              <label class="small font-weight-bold mb-0"><i class="fas fa-list-ol mr-1 text-primary"></i>Opérandes (les données saisies chaque période)</label>
              <button type="button" class="btn btn-sm btn-outline-primary" onclick="addOpe()"><i class="fas fa-plus mr-1"></i>Ajouter un opérande</button>
            </div>
            <div id="opeList"></div>
            <div class="form-group mt-2 mb-1">
              <label class="small font-weight-bold mb-1"><i class="fas fa-square-root-variable mr-1 text-success"></i>Formule de calcul <span class="text-danger">*</span>
                <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Lettres des opérandes + opérateurs + - * / et parenthèses. Exemple : (A - B) / B"></i></label>
              <input type="text" class="form-control" id="indFormule" placeholder="Exemple : (A - B) / B   ou   A - B   ou   A - B * 100" oninput="previewFormule()" style="font-weight:700;">
            </div>
            <div id="formulePreview" class="small p-2 mb-1" style="border-radius:8px;background:#f4f7fb;border:1px solid #e3e6ea;">Définissez vos opérandes puis votre formule.</div>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group col-md-3">
            <label class="small font-weight-bold">Cible <span class="text-danger">*</span>
              <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Valeur à atteindre. En pourcentage, saisir directement 70 pour 70 %."></i></label>
            <div class="input-group">
              <div class="input-group-prepend"><span class="input-group-text" id="cibleSens">&ge;</span></div>
              <input type="text" class="form-control" name="cible" id="indCible" placeholder="70">
              <div class="input-group-append"><span class="input-group-text" id="cibleUnit">%</span></div>
            </div>
          </div>
          <div class="form-group col-md-3">
            <label class="small font-weight-bold">Sens
              <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="≥ : plus haut, mieux c'est. ≤ : plus bas, mieux c'est (incidents, échecs)."></i></label>
            <select class="form-control" name="sens" id="indSens" onchange="majSens()">
              <option value="croissant">≥ atteindre au moins</option>
              <option value="decroissant">≤ ne pas dépasser</option>
            </select>
          </div>
          <div class="form-group col-md-3">
            <label class="small font-weight-bold">Unité
              <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Unité affichée à côté du résultat. « % » pour un taux, « jours » pour une durée (saisie de dates), « /20 » pour une note, etc."></i></label>
            <select class="form-control" id="indUniteSel" onchange="majUnite()">
              <option value="%">% (pourcentage)</option>
              <option value="/20">/20 (note)</option>
              <option value="jours">jours (durée entre dates)</option>
              <option value="nombre">nombre</option>
              <option value="FCFA">FCFA</option>
              <option value="heures">heures</option>
              <option value="__autre">Autre...</option>
            </select>
            <input type="text" class="form-control mt-1" id="indUniteAutre" maxlength="20" placeholder="Votre unité" style="display:none;" oninput="majUnite()">
            <input type="hidden" name="unite" id="indUnite" value="%">
          </div>
          <div class="form-group col-md-3" id="blocPct">
            <label class="small font-weight-bold d-block">Affichage</label>
            <div class="custom-control custom-switch mt-2">
              <input type="checkbox" class="custom-control-input" id="indPct" name="format_pourcent" value="1" checked onchange="majSens()">
              <label class="custom-control-label" for="indPct">En pourcentage</label>
            </div>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group col-md-5">
            <label class="small font-weight-bold">Responsable de suivi
              <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Responsable du suivi de l'indicateur. Le bouton + permet d'en ajouter un sans quitter la page."></i></label>
            <div class="input-group">
              <select class="form-control select2-ind" name="idresponsable" id="indResp"><option value="">-- Choisir --</option>
                <?php foreach ($responsables as $r): ?>
                <option value="<?php echo (int)$r['idresponsable'];?>"><?php echo htmlspecialchars($r['responsable']);?></option>
                <?php endforeach; ?>
              </select>
              <div class="input-group-append"><button type="button" class="btn btn-outline-secondary" title="Ajouter un responsable" onclick="$('#respNomTdb').val('');$('#modalRespTdb').modal('show');"><i class="fas fa-plus"></i></button></div>
            </div>
          </div>
          <div class="form-group col-md-3">
            <label class="small font-weight-bold">Fréquence de reporting</label>
            <select class="form-control" name="frequence" id="indFreq">
              <option value="M">Mensuelle</option><option value="T">Trimestrielle</option>
              <option value="S">Semestrielle</option><option value="A">Annuelle</option>
            </select>
          </div>
          <div class="form-group col-md-2">
            <label class="small font-weight-bold">Fréq. d'analyse</label>
            <select class="form-control" name="frequence_analyse" id="indFreqAna">
              <option value="M">Mensuelle</option><option value="T">Trimestrielle</option>
              <option value="S">Semestrielle</option><option value="A">Annuelle</option>
            </select>
          </div>
          <div class="form-group col-md-2">
            <label class="small font-weight-bold">Seuil critique
              <i class="fas fa-circle-info text-info" data-toggle="tooltip" title="Sous ce taux d'atteinte, l'appréciation devient critique. 80 = 80 %."></i></label>
            <div class="input-group">
              <input type="text" class="form-control" name="seuil_critique" id="indSeuil" placeholder="80">
              <div class="input-group-append"><span class="input-group-text">%</span></div>
            </div>
          </div>
        </div>

        <div class="p-2" style="background:#eef3ff;border:1px solid #d7e2ff;border-radius:10px;">
          <div class="form-row align-items-center">
            <div class="form-group col-md-5 mb-1">
              <div class="custom-control custom-switch mt-2">
                <input type="checkbox" class="custom-control-input" id="indEnAvant" name="en_avant" value="1" onchange="$('#blocGraph').toggle(this.checked);">
                <label class="custom-control-label font-weight-bold" for="indEnAvant">Mettre cet indicateur en avant (graphique)</label>
              </div>
              <small class="text-muted">Les indicateurs mis en avant s'affichent en graphique en haut du tableau de bord.</small>
            </div>
            <div class="form-group col-md-4 mb-1" id="blocGraph" style="display:none;">
              <label class="small font-weight-bold">Type de graphique</label>
              <select class="form-control" name="type_graphique" id="indGraph">
                <option value="colonnes">Colonnes</option>
                <option value="barres">Barres</option>
                <option value="courbe">Courbe</option>
              </select>
            </div>
          </div>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary" data-dismiss="modal">Annuler</button>
      <button class="btn font-weight-bold" style="background:#1e8449;color:#fff;" onclick="enregistrerIndicateur()"><i class="fas fa-save mr-1"></i>Enregistrer</button>
    </div>
  </div>
 </div>
</div>

<!-- ===================== MODALE AJOUT RESPONSABLE ===================== -->
<div class="modal fade" id="modalRespTdb" tabindex="-1" data-backdrop="static">
 <div class="modal-dialog">
  <div class="modal-content" style="border-radius:12px;">
    <div class="modal-header" style="background:var(--anac);color:#fff;">
      <h6 class="modal-title"><i class="fas fa-user-plus mr-2"></i>Nouveau responsable de suivi</h6>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <label class="small font-weight-bold">Nom du responsable</label>
      <input type="text" class="form-control" id="respNomTdb" maxlength="150" placeholder="Nom et prénom ou fonction">
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary btn-sm" data-dismiss="modal">Annuler</button>
      <button class="btn btn-sm" style="background:var(--anac);color:#fff;" onclick="enregistrerResponsableTdb()"><i class="fas fa-save mr-1"></i>Ajouter</button>
    </div>
  </div>
 </div>
</div>

<!-- ===================== MODALE SAISIE DES VALEURS ===================== -->
<div class="modal fade" id="modalSaisie" tabindex="-1" data-backdrop="static">
 <div class="modal-dialog modal-lg">
  <div class="modal-content" style="border-radius:14px;overflow:hidden;">
    <div class="modal-header" style="background:linear-gradient(135deg,#1e8449,#28a745);color:#fff;">
      <h5 class="modal-title"><i class="fas fa-keyboard mr-2"></i>Saisie des valeurs</h5>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <div><b id="saiLibelle"></b><div class="text-muted" id="saiSous" style="font-size:12px;"></div></div>
        <div><label class="small font-weight-bold mb-0 mr-1">Annee</label>
          <select class="form-control form-control-sm d-inline-block" style="width:auto;" id="saiAnnee" onchange="chargerValeurs()"></select>
        </div>
      </div>
      <input type="hidden" id="saiId">
      <input type="hidden" id="saiType">
      <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0">
          <thead id="saiHead"><tr><th id="thPeriode">Mois</th><th id="thNum">Numerateur</th><th id="thDen">Denominateur</th><th>Valeur calculee</th></tr></thead>
          <tbody id="saiBody"></tbody>
        </table>
      </div>
      <div id="saiPeriodeInfo" class="small text-muted mt-2" style="display:none;">
        <i class="fas fa-circle-info mr-1"></i>Indicateur non mensuel : saisissez la valeur cumulée de chaque période (un trimestre correspond au cumul de ses trois mois).
      </div>
      <div id="saiAlerte" style="display:none;" class="mt-2"></div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary" data-dismiss="modal">Fermer</button>
      <button class="btn font-weight-bold" id="btnSaveVal" style="background:#1e8449;color:#fff;" onclick="enregistrerValeurs()"><i class="fas fa-save mr-1"></i>Enregistrer les valeurs</button>
    </div>
  </div>
 </div>
</div>

<!-- ===================== MODALE RECONDUCTION ===================== -->
<div class="modal fade" id="modalRecond" tabindex="-1" data-backdrop="static">
 <div class="modal-dialog modal-lg">
  <div class="modal-content" style="border-radius:14px;overflow:hidden;">
    <div class="modal-header" style="background:linear-gradient(135deg,#6d4c41,#8d6e63);color:#fff;">
      <h5 class="modal-title"><i class="fas fa-rotate mr-2"></i>Reconduire des indicateurs</h5>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <div class="form-row align-items-end mb-2">
        <div class="col-md-4">
          <label class="small font-weight-bold mb-1">Reprendre ceux de l'année</label>
          <select class="form-control form-control-sm" id="recSource" onchange="chargerReconduction()">
            <?php foreach ($anneesSource as $y): ?>
            <option value="<?php echo $y;?>"><?php echo $y;?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <label class="small font-weight-bold mb-1">Vers l'année</label>
          <select class="form-control form-control-sm" id="recCible">
            <?php foreach ($anneesDispo as $y): ?>
            <option value="<?php echo $y;?>" <?php echo ($y === ($curY + 1)) ? 'selected' : '';?>><?php echo $y;?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4 text-muted small">
          Cochez les indicateurs à reconduire. Vous pourrez ensuite les modifier un par un. Les valeurs
          mensuelles ne sont pas copiées.
        </div>
      </div>
      <div class="mb-1">
        <button type="button" class="btn btn-sm btn-link p-0" onclick="$('#recList input[type=checkbox]').prop('checked',true)">Tout cocher</button>
        <span class="text-muted">|</span>
        <button type="button" class="btn btn-sm btn-link p-0" onclick="$('#recList input[type=checkbox]').prop('checked',false)">Tout décocher</button>
      </div>
      <div id="recList"><div class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin"></i></div></div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary" data-dismiss="modal">Annuler</button>
      <button class="btn font-weight-bold" style="background:#6d4c41;color:#fff;" onclick="reconduire()"><i class="fas fa-rotate mr-1"></i>Reconduire</button>
    </div>
  </div>
 </div>
</div>

<!-- ===================== MODALE ANALYSE CONTRE-PERFORMANCE ===================== -->
<div class="modal fade" id="modalAnalyse" tabindex="-1" data-backdrop="static">
 <div class="modal-dialog modal-lg">
  <div class="modal-content" style="border-radius:14px;overflow:hidden;">
    <div class="modal-header" style="background:linear-gradient(135deg,#c0392b,#e74c3c);color:#fff;">
      <h5 class="modal-title"><i class="fas fa-triangle-exclamation mr-2"></i>Analyse d'une contre-performance</h5>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="anId" value="">
      <div class="form-row">
        <div class="form-group col-md-8">
          <label class="small font-weight-bold">Indicateur non atteint <span class="text-danger">*</span></label>
          <select class="form-control" id="anIndic"></select>
        </div>
        <div class="form-group col-md-4">
          <label class="small font-weight-bold">Mois concerné <span class="text-danger">*</span></label>
          <select class="form-control" id="anMois">
            <option value="">Choisir...</option>
            <?php foreach ($mois as $k => $mn): ?><option value="<?php echo $k;?>"><?php echo htmlspecialchars($mn);?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="form-group">
        <label class="small font-weight-bold">Causes de la non-atteinte <span class="text-danger">*</span></label>
        <textarea class="form-control" id="anCauses" rows="3"></textarea>
      </div>
      <div class="form-group">
        <label class="small font-weight-bold">Actions d'amélioration <span class="text-danger">*</span></label>
        <textarea class="form-control" id="anActions" rows="3"></textarea>
      </div>
      <div class="form-group col-md-4 p-0">
        <label class="small font-weight-bold">Délai de mise en œuvre <span class="text-danger">*</span></label>
        <input type="date" class="form-control" id="anDelai">
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" data-dismiss="modal">Annuler</button>
      <button type="button" class="btn font-weight-bold" style="background:#c0392b;color:#fff;" onclick="enregistrerAnalyse()"><i class="fas fa-save mr-1"></i>Proposer</button>
    </div>
  </div>
 </div>
</div>

<?php if ($isCQ): ?>
<!-- Centre de validation (cellule qualite) : analyses en attente -->
<div class="modal fade" id="modalAValider" tabindex="-1">
 <div class="modal-dialog modal-xl">
  <div class="modal-content" style="border-radius:14px;overflow:hidden;">
    <div class="modal-header" style="background:linear-gradient(135deg,#9a7d00,#c9a227);color:#fff;">
      <h5 class="modal-title"><i class="fas fa-clipboard-check mr-2"></i>Analyses en attente de validation</h5>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <div class="table-responsive">
        <table class="table table-bordered table-sm mb-0" style="font-size:12.5px;">
          <thead><tr style="background:#f4f7fb;">
            <th>Processus</th><th>Indicateur non atteint</th><th>Mois</th><th>Causes</th>
            <th>Actions d'amélioration</th><th>Délai</th><th>Proposée le</th><th class="text-center" width="120">Décision</th>
          </tr></thead>
          <tbody id="aValiderBody">
            <tr><td colspan="8" class="text-center text-muted py-3">Chargement...</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
 </div>
</div>
<?php endif; ?>

<?php include("pied.php"); ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
<?php
// Donnees des graphiques (indicateurs mis en avant)
$jsCharts = [];
foreach ($dash['indicateurs'] as $row) {
    $ind = $row['indicateur'];
    if ((int)($ind['en_avant'] ?? 0) !== 1) continue;
    $pct = (int)$ind['format_pourcent'] === 1;
    $vals = []; $labs = [];
    foreach ($row['periodes'] as $pr) {
        $v = $pr['valeur'];
        $vals[] = ($v === null) ? null : round($pct ? $v * 100 : (float)$v, 2);
        $labs[] = $pr['label'];
    }
    $jsCharts[] = [
        'label' => $ind['libelle'],
        'type'  => $ind['type_graphique'] ?? 'colonnes',
        'pct'   => $pct,
        'cible' => round($pct ? (float)$ind['cible'] * 100 : (float)$ind['cible'], 2),
        'valeurs' => $vals,
        'labels'  => $labs,
    ];
}
?>
const CHARTS = <?php echo json_encode($jsCharts, JSON_UNESCAPED_UNICODE);?>;
const INDICS = <?php echo json_encode(array_map(fn($r) => [
    'id' => (int)$r['indicateur']['idindicateur'],
    'libelle' => $r['indicateur']['libelle'],
    'appr' => $r['appreciation'],
], $dash['indicateurs']), JSON_UNESCAPED_UNICODE);?>;
const CSRF = <?php echo json_encode($csrf);?>;

/* ---------------- Rappel reporting par email (admin / cellule qualite) ---------------- */
function ouvrirRappelReporting(){
  $('#modalRappel').modal('show');
  chargerApercuRappel();
}
function peuplerSelectsRappel(d){
  let added=false;
  const $p=$('#rappelProc');
  if($p.children('option').length<=1 && d.liste_processus){
    d.liste_processus.forEach(x=>$p.append(new Option(x.code+' - '+x.nom, x.id)));
    added=true;
  }
  const $a=$('#rappelAnnee');
  if($a.children('option').length<=1 && Array.isArray(d.annees)){
    d.annees.forEach(y=>$a.append(new Option(y, y)));
    added=true;
  }
  if(added && $.fn.select2){
    ['#rappelProc','#rappelAnnee'].forEach(sel=>{
      const $s=$(sel);
      if($s.hasClass('select2-hidden-accessible')) $s.select2('destroy');
      $s.select2({dropdownParent:$('#modalRappel'), width:'100%'});
    });
  }
}
function chargerApercuRappel(){
  $('#rappelBody').html('<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin mr-2"></i>Analyse des indicateurs en retard...</div>');
  $('#btnEnvoyerRappels').prop('disabled',true);
  const fd=new FormData();
  fd.append('csrf_token',CSRF); fd.append('action','apercu');
  fd.append('idprocessus', $('#rappelProc').val()||'');
  fd.append('annee', $('#rappelAnnee').val()||'');
  fetch('tdb_rappel_reporting.php',{method:'POST',body:fd})
    .then(async r=>{const t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error('Reponse invalide ('+r.status+')');}})
    .then(d=>{
      if(!d.success){ $('#rappelBody').html('<div class="alert alert-danger mb-0">'+esc(d.message||'Erreur')+'</div>'); return; }
      peuplerSelectsRappel(d);
      window._rappelProcs=(d.processus||[]).map(p=>({id:p.idprocessus,code:p.code}));
      const banniere = d.dernier_envoi
        ? '<div class="alert alert-info py-2 mb-2" style="font-size:13px;"><i class="fas fa-clock-rotate-left mr-1"></i>Dernier envoi de rappels : <b>'+esc(d.dernier_envoi)+'</b></div>'
        : '<div class="alert alert-secondary py-2 mb-2" style="font-size:13px;"><i class="fas fa-clock-rotate-left mr-1"></i>Aucun rappel n\'a encore été envoyé.</div>';
      if(!d.processus || d.processus.length===0){
        $('#rappelBody').html(banniere+'<div class="alert alert-success mb-0"><i class="fas fa-circle-check mr-1"></i>Aucun retard de reporting au '+esc(d.today)+' pour ce choix. Rien à envoyer.</div>');
        $('#btnEnvoyerRappels').prop('disabled',true);
        return;
      }
      let h=banniere+'<div class="small text-muted mb-2">Au <b>'+esc(d.today)+'</b> : '+d.totaux.processus+' processus concerné(s), '+d.totaux.indicateurs+' indicateur(s) en retard, '+d.totaux.destinataires+' destinataire(s) valide(s).</div>';
      d.processus.forEach(p=>{
        const dst=(p.destinataires||[]).map(x=>'<span class="badge '+(x.valide?'badge-success':'badge-danger')+' mr-1">'+esc(x.role)+' : '+esc(x.email)+(x.valide?'':' (invalide)')+'</span>').join(' ');
        const li=(p.items||[]).map(it=>'<li>'+esc(it.libelle)+' <span class="text-muted">: '+esc((it.periodes||[]).join(', '))+'</span></li>').join('');
        const dern=p.dernier_envoi?'<div class="small text-muted mb-1"><i class="fas fa-clock mr-1"></i>Dernier rappel envoyé : '+esc(p.dernier_envoi)+'</div>':'';
        h+='<div class="border rounded p-2 mb-2"><div class="font-weight-bold">'+esc(p.code)+' '+esc(p.nom)+'</div>'+dern+
           '<div class="mb-1">'+(dst||'<span class="text-danger">Aucune adresse email renseignée</span>')+'</div>'+
           '<ul class="mb-0 pl-3" style="font-size:12px;">'+li+'</ul></div>';
      });
      $('#rappelBody').html(h);
      $('#btnEnvoyerRappels').prop('disabled', d.totaux.destinataires===0);
    })
    .catch(e=>{ $('#rappelBody').html('<div class="alert alert-danger mb-0">'+esc(e.message)+'</div>'); });
}
function envoyerRappels(){
  const procSel=$('#rappelProc').val()||'';
  const annee=$('#rappelAnnee').val()||'';
  let cibles = (procSel!=='') ? [procSel] : (window._rappelProcs||[]).map(p=>String(p.id));
  if(cibles.length===0){ Swal.fire({icon:'info',title:'Rien a envoyer',text:'Aucun processus en retard pour ce choix.',confirmButtonColor:'#03224c'}); return; }
  const portee = procSel ? 'au processus choisi' : ('à tous les processus en retard ('+cibles.length+')');
  Swal.fire({icon:'question',title:'Envoyer les rappels ?',text:'Un email sera adressé aux pilotes, co-pilotes et sponsors concernés, '+portee+'.',showCancelButton:true,confirmButtonText:'Envoyer',cancelButtonText:'Annuler',confirmButtonColor:'#03224c'})
  .then(res=>{ if(res.isConfirmed) lancerEnvoiRappels(cibles, annee); });
}
function lancerEnvoiRappels(cibles, annee){
  let i=0, sent=0, failed=0, skipped=0;
  const total=cibles.length;
  const police="font-family:'Candara','Calibri','Segoe UI',Arial,sans-serif;";
  Swal.fire({
    title:'Envoi des rappels en cours',
    html:'<div style="'+police+'">'+
         '<div class="mb-2 text-muted"><i class="fas fa-circle-notch fa-spin mr-1"></i>Merci de patienter, ne fermez pas cette fenêtre...</div>'+
         '<div class="progress" style="height:22px;"><div id="rappelBar" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width:0%;background:#03224c;font-weight:600;">0%</div></div>'+
         '<div id="rappelCount" class="small text-muted mt-2">0 / '+total+' processus</div></div>',
    allowOutsideClick:false, allowEscapeKey:false, showConfirmButton:false,
    didOpen:()=>{ etapeSuivante(); }
  });
  function majBarre(){
    const pct=Math.round((i/total)*100);
    $('#rappelBar').css('width',pct+'%').text(pct+'%');
    $('#rappelCount').text(i+' / '+total+' processus');
  }
  function etapeSuivante(){
    if(i>=total){
      $('#rappelBar').removeClass('progress-bar-animated');
      Swal.fire({icon:(failed>0?'warning':'success'),title:'Rappels traites',
        text:total+' processus traité(s) : '+sent+' email(s) envoyé(s), '+failed+' échec(s), '+skipped+' ignoré(s).',
        confirmButtonColor:'#03224c'});
      chargerApercuRappel();
      return;
    }
    const fd=new FormData();
    fd.append('csrf_token',CSRF); fd.append('action','envoyer');
    fd.append('idprocessus', cibles[i]); fd.append('annee', annee);
    fetch('tdb_rappel_reporting.php',{method:'POST',body:fd})
      .then(async r=>{const t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error('Reponse invalide ('+r.status+')');}})
      .then(d=>{ if(d.success){ sent+=(d.sent||0); failed+=(d.failed||0); skipped+=(d.skipped||0); } else { failed++; } })
      .catch(()=>{ failed++; })
      .finally(()=>{ i++; majBarre(); etapeSuivante(); });
  }
}
const ES_CQ = <?php echo $isCQ ? 'true' : 'false';?>;
const ID_PROC = <?php echo $idSel !== false ? (int)$idSel : 'null';?>;
const ANNEE = <?php echo (int)$annee;?>;
const MOIS = <?php echo json_encode(array_values($mois), JSON_UNESCAPED_UNICODE);?>;
const PEUT_GERER = <?php echo $peutGerer ? 'true':'false';?>;
function esc(s){const d=document.createElement('div');d.appendChild(document.createTextNode(String(s==null?'':s)));return d.innerHTML;}
function nf(v){ if(v===null||v===''||isNaN(v)) return ''; return (''+v).replace('.',','); }

if ($.fn.modal && $.fn.modal.Constructor){ $.fn.modal.Constructor.prototype._enforceFocus = function(){}; }

let RESP_TDB = <?php echo json_encode(array_map(fn($r)=>['id'=>(int)$r['idresponsable'],'label'=>$r['responsable']], $responsables), JSON_UNESCAPED_UNICODE);?>;

$(function(){
  $('[data-toggle="tooltip"]').tooltip({container:'body'});
  $('.select2-tdb').select2({width:'100%'});
  $('.select2-ind').select2({width:'100%', dropdownParent:$('#modalIndicateur')});
  // Changement de processus ou d'annee : recharger la page
  $('#selProcessus,#selAnnee').on('change', ()=>{ document.getElementById('formSel').submit(); });
  renderCharts();
});

/* ---------------- graphiques des indicateurs mis en avant ---------------- */
let chartInstances=[];
// Affiche la valeur sur chaque barre / point (lisible sans survol).
const valueLabelsTDB={
  id:'valueLabelsTDB',
  afterDatasetsDraw(chart){
    const {ctx}=chart; const horiz=chart.options.indexAxis==='y';
    ctx.save(); ctx.font='700 10px sans-serif';
    const ds=chart.data.datasets[0]; const meta=chart.getDatasetMeta(0);
    const suf=chart.$suffixe||'';
    meta.data.forEach((el,i)=>{ const v=ds.data[i]; if(v==null) return;
      ctx.fillStyle='#1b2a4a';
      const txt=(''+v).replace('.',',')+suf;
      if(horiz){ ctx.textAlign='left'; ctx.textBaseline='middle'; ctx.fillText(txt, el.x+6, el.y); }
      else { ctx.textAlign='center'; ctx.textBaseline='bottom'; ctx.fillText(txt, el.x, el.y-4); }
    });
    ctx.restore();
  }
};
function renderCharts(){
  const zone=document.getElementById('zoneGraphiques');
  if(!zone) return;
  chartInstances.forEach(c=>{try{c.destroy();}catch(e){}}); chartInstances=[];
  zone.innerHTML='';
  if(!CHARTS || CHARTS.length===0) return;
  CHARTS.forEach((c,idx)=>{
    const axe=(c.labels&&c.labels.length)?c.labels:MOIS.map(m=>m.substr(0,3));
    const col=document.createElement('div');
    col.className = CHARTS.length===1 ? 'col-12 mb-3' : 'col-lg-4 col-md-6 mb-3';
    // Le canvas est dans un conteneur a hauteur fixe (position:relative) : sans cela
    // Chart.js en mode responsive agrandit le graphique en boucle vers le bas.
    col.innerHTML='<div class="border rounded p-2" style="background:#fff;">'
      +'<div class="font-weight-bold text-center text-truncate" style="font-size:12.5px;color:#03224c;" title="'+esc(c.label)+'">'+esc(c.label)+'</div>'
      +'<div style="position:relative;height:200px;width:100%;"><canvas id="chart_'+idx+'"></canvas></div></div>';
    zone.appendChild(col);
    const ctx=document.getElementById('chart_'+idx).getContext('2d');
    const estCourbe=(c.type==='courbe');
    const estBarres=(c.type==='barres');
    const suffixe=c.pct?' %':'';
    const ds=[{
      label:c.label, data:c.valeurs,
      backgroundColor: estCourbe?'rgba(30,74,142,.15)':'rgba(30,74,142,.75)',
      borderColor:'#1e4a8e', borderWidth:2, tension:.3, spanGaps:true,
      pointRadius:estCourbe?3:0, fill:estCourbe, type: estCourbe?'line':'bar'
    },{
      label:'Cible', data:axe.map(()=>c.cible), type:'line',
      borderColor:'#dc3545', borderDash:[6,4], borderWidth:1.5, pointRadius:0, fill:false
    }];
    const ch=new Chart(ctx,{
      data:{labels:axe, datasets:ds},
      options:{
        indexAxis: estBarres?'y':'x',
        responsive:true, maintainAspectRatio:false,
        layout:{padding:{top:16, right:estBarres?42:0}},
        plugins:{legend:{display:false},
          tooltip:{callbacks:{label:(it)=>it.dataset.label+' : '+(it.raw==null?'-':it.raw+suffixe)}}},
        scales:{ [estBarres?'x':'y']:{ beginAtZero:true, ticks:{callback:v=>v+suffixe} } }
      },
      plugins:[valueLabelsTDB]
    });
    ch.$suffixe=suffixe;
    chartInstances.push(ch);
  });
}

/* ---------------- indicateur : type de calcul / formule / sens ---------------- */
function majTypeCalcul(){
  const t=$('#indType').val();
  const formule=(t==='formule'), ratio=(t==='ratio');
  var hints={
    'ratio':"Vous saisissez deux nombres par période (numérateur et dénominateur) ; le taux est calculé automatiquement.",
    'somme':"Vous comptez un nombre d'éléments par période (exemple : nombre de réclamations, documents délivrés). Les saisies sont additionnées.",
    'dernier':"Vous saisissez le résultat d'une enquête ou d'une évaluation (exemple : satisfaction client, évaluation de conformité). La dernière valeur saisie est retenue.",
    'moyenne':"Vous saisissez directement une valeur par période (exemple : moyenne des notes de maturité des processus). La moyenne des saisies est affichée.",
    'formule':"Vous définissez vos données (A, B…) et votre propre formule ci-dessous, y compris une différence de dates."
  };
  $('#typeHint').text(hints[t]||'');
  $('#blocNumDen, #blocMode').toggle(!formule);
  $('#blocFormule').toggle(formule);
  if(formule){
    if($('#opeList .ope-row').length===0){ addOpe('A',''); addOpe('B',''); }
    previewFormule();
  } else {
    $('#blocDen').toggle(ratio);
    $('#lblNum').html(ratio?'Numérateur <span class="text-danger">*</span>':'Donnée <span class="text-danger">*</span>');
    majFormule();
  }
}
function majFormule(){
  const t=$('#indType').val();
  const num=$('#indNum').val().trim()||'numérateur';
  const den=$('#indDen').val().trim()||'dénominateur';
  const pct=$('#indPct').is(':checked');
  let f='';
  if(t==='ratio') f='('+num+' / '+den+')'+(pct?' x 100':'');
  else if(t==='somme') f='Somme de : '+num;
  else if(t==='dernier') f='Dernière valeur de : '+num;
  else f='Moyenne de : '+num;
  $('#indModeTexte').val(f);
}
function majSens(){
  $('#cibleSens').html($('#indSens').val()==='decroissant'?'&le;':'&ge;');
  const pct=$('#indPct').is(':checked');
  $('#cibleUnit').text(pct?'%':($('#indUnite').val().trim()||'-'));
  majFormule();
}
var UNITES_CONNUES=['%','/20','jours','nombre','FCFA','heures'];
function setUniteUI(u){
  u=(u||'%');
  if(UNITES_CONNUES.indexOf(u)>=0){ $('#indUniteSel').val(u); $('#indUniteAutre').hide().val(''); }
  else { $('#indUniteSel').val('__autre'); $('#indUniteAutre').show().val(u); }
  $('#indUnite').val(u);
}
function majUnite(){
  var sel=$('#indUniteSel').val(), isAutre=(sel==='__autre');
  $('#indUniteAutre').toggle(isAutre);
  var u=isAutre ? ($('#indUniteAutre').val().trim()||'') : sel;
  $('#indUnite').val(u);
  var pct=(u==='%');
  $('#indPct').prop('checked', pct);
  $('#blocPct').toggle(pct);
  majSens();
}

/* ===== Moteur de formule cote client (miroir du serveur, aucun eval) ===== */
function jsFormuleTokens(f){
  var t=[],i=0,n=f.length;
  while(i<n){ var c=f[i];
    if(/\s/.test(c)){i++;continue;}
    if('+-*/()'.indexOf(c)>=0){t.push(c);i++;continue;}
    if(/[0-9.]/.test(c)){var num='';while(i<n&&/[0-9.]/.test(f[i])){num+=f[i];i++;} if(isNaN(parseFloat(num)))return null; t.push(['num',parseFloat(num)]);continue;}
    if(/[A-Za-z_]/.test(c)){var v='';while(i<n&&/[A-Za-z0-9_]/.test(f[i])){v+=f[i];i++;} t.push(['var',v]);continue;}
    return null;
  }
  return t;
}
function jsEvalFormule(formule, vars){
  var toks=jsFormuleTokens(formule); if(!toks||!toks.length)return null;
  var output=[],ops=[],prec={'u-':3,'*':2,'/':2,'+':1,'-':1},prev=null;
  for(var k=0;k<toks.length;k++){ var tk=toks[k];
    if(Array.isArray(tk)&&tk[0]==='num'){output.push(tk);prev='val';}
    else if(Array.isArray(tk)&&tk[0]==='var'){ var val=vars[tk[1]]; if(val===undefined||val===null||val===''||isNaN(parseFloat(val)))return null; output.push(['num',parseFloat(val)]);prev='val';}
    else if(tk==='('){ops.push('(');prev='(';}
    else if(tk===')'){ while(ops.length&&ops[ops.length-1]!=='(')output.push(ops.pop()); if(!ops.length)return null; ops.pop();prev='val';}
    else { var op=tk;
      if(op==='+'&&(prev===null||prev==='('||prev==='op')){prev='op';continue;}
      if(op==='-'&&(prev===null||prev==='('||prev==='op'))op='u-';
      var p=prec[op];
      while(ops.length&&ops[ops.length-1]!=='('){ var pt=prec[ops[ops.length-1]]||0; if(pt>p||(pt===p&&op!=='u-'))output.push(ops.pop()); else break; }
      ops.push(op);prev='op';
    }
  }
  while(ops.length){var o=ops.pop(); if(o==='(')return null; output.push(o);}
  var st=[];
  for(var j=0;j<output.length;j++){ var o2=output[j];
    if(Array.isArray(o2)&&o2[0]==='num')st.push(o2[1]);
    else if(o2==='u-'){if(!st.length)return null;st.push(-st.pop());}
    else{ if(st.length<2)return null; var b=st.pop(),a=st.pop();
      if(o2==='+')st.push(a+b); else if(o2==='-')st.push(a-b); else if(o2==='*')st.push(a*b);
      else if(o2==='/'){if(b===0)return null;st.push(a/b);} else return null; }
  }
  return st.length===1?st[0]:null;
}
var OPE_CODES='ABCDEFGHIJKL'.split('');
function addOpe(code,label){
  if($('#opeList .ope-row').length>=12){ Swal.fire({icon:'info',title:'12 opérandes maximum',confirmButtonColor:'#03224c'}); return; }
  var html='<div class="ope-row form-row align-items-center mb-1">'
    +'<div class="col-2 col-sm-1"><span class="badge badge-primary ope-code" style="font-size:14px;">A</span></div>'
    +'<div class="col-8 col-sm-10"><input type="text" class="form-control form-control-sm ope-lib" maxlength="200" placeholder="Nom de la donnée (ex : Chiffre d\'affaires réalisé)" oninput="previewFormule()"></div>'
    +'<div class="col-2 col-sm-1 text-right"><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeOpe(this)"><i class="fas fa-times"></i></button></div>'
    +'</div>';
  var $r=$(html); if(label) $r.find('.ope-lib').val(label); $('#opeList').append($r); renumOpe();
}
function removeOpe(btn){ $(btn).closest('.ope-row').remove(); renumOpe(); }
function renumOpe(){ $('#opeList .ope-row').each(function(i){ $(this).find('.ope-code').text(OPE_CODES[i]); $(this).attr('data-code',OPE_CODES[i]); }); previewFormule(); }
function getOperandes(){ var out=[]; $('#opeList .ope-row').each(function(i){ out.push({code:OPE_CODES[i], libelle:$(this).find('.ope-lib').val().trim()}); }); return out; }
function previewFormule(){
  var ops=getOperandes(), f=($('#indFormule').val()||'').trim(), el=$('#formulePreview');
  if(!ops.length){ el.html('Ajoutez au moins un opérande.').css('color','#856404'); return; }
  if(ops.some(function(o){return !o.libelle;})){ el.html('Nommez chaque opérande.').css('color','#856404'); return; }
  if(!f){ el.html('Saisissez la formule avec les lettres '+ops.map(function(o){return o.code;}).join(', ')+'.').css('color','#856404'); return; }
  var vars={}; ops.forEach(function(o){vars[o.code]=1;});
  if(jsEvalFormule(f,vars)===null){ el.html('<i class="fas fa-triangle-exclamation mr-1"></i>Formule invalide ou lettre inconnue.').css('color','#c0392b'); return; }
  var lib=f; ops.forEach(function(o){ lib=lib.replace(new RegExp('\\b'+o.code+'\\b','g'),'['+o.libelle+']'); });
  el.html('<i class="fas fa-check mr-1 text-success"></i>Formule valide : <b>'+esc(lib)+'</b>').css('color','#1e7e34');
}

/* ---------------- gestion (liste) ---------------- */
function ouvrirGestion(){
  $('#modalGestion').modal('show');
  chargerListeIndicateurs();
}
function fmtDateHeure(s){
  if(!s) return '';
  s=(''+s).trim();
  let m=s.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
  if(m) return m[3]+'/'+m[2]+'/'+m[1]+' '+m[4]+':'+m[5];
  m=s.match(/^(\d{4})-(\d{2})-(\d{2})/);
  if(m) return m[3]+'/'+m[2]+'/'+m[1];
  return s;
}
function chargerListeIndicateurs(){
  $('#listeIndicateurs').html('<div class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin"></i></div>');
  fetch('tdb_data.php?idprocessus='+ID_PROC+'&annee='+$('#selAnnee').val())
    .then(async r=>{const t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error('Reponse invalide ('+r.status+')');}})
    .then(d=>{
      if(!d.success){ $('#listeIndicateurs').html('<div class="alert alert-danger">'+esc(d.message)+'</div>'); return; }
      const inds=d.dashboard.indicateurs;
      if(inds.length===0){ $('#listeIndicateurs').html('<div class="text-center text-muted py-3">Aucun indicateur. Cliquez sur « Nouvel indicateur ».</div>'); return; }
      const FREQ={M:'Mensuelle',T:'Trimestrielle',S:'Semestrielle',A:'Annuelle'};
      let h='<div class="table-responsive"><table class="table table-sm table-bordered" style="font-size:12px;"><thead><tr>'+
        '<th>N°</th><th>Objectif</th><th>Indicateur</th><th>Mode de calcul</th><th>Cible</th>'+
        '<th>Responsable de suivi</th><th>Fréq. reporting</th><th>Fréq. analyse</th>'+
        '<th>Enregistré par</th><th class="text-center">Actions</th></tr></thead><tbody>';
      inds.forEach((row,i)=>{
        const ind=row.indicateur;
        const pct=parseInt(ind.format_pourcent)===1;
        const cibleAff=(ind.sens==='decroissant'?'≤ ':'≥ ')+(pct?(parseFloat(ind.cible)*100).toString().replace('.',',')+' %':(''+ind.cible).replace('.',','));
        const mode=ind.mode_calcul_texte|| (ind.type_calcul==='ratio'?('('+esc(ind.libelle_num)+' / '+esc(ind.libelle_den)+')'):esc(ind.libelle_num));
        h+=`<tr>
          <td>${i+1}</td>
          <td style="max-width:180px;white-space:normal;">${esc(ind.objectif||'')}</td>
          <td style="max-width:180px;white-space:normal;"><b>${esc(ind.libelle)}</b></td>
          <td style="max-width:200px;white-space:normal;">${esc(mode)}</td>
          <td>${esc(cibleAff)}</td>
          <td>${esc(ind.responsable_nom||'-')}</td>
          <td>${esc(FREQ[ind.frequence]||ind.frequence)}</td>
          <td>${esc(FREQ[ind.frequence_analyse]||ind.frequence_analyse||'-')}</td>
          <td style="white-space:nowrap;">${ind.enregistre_par?esc(ind.enregistre_par):'<span class="text-muted">-</span>'}${ind.enregistre_le?'<div class="text-muted">'+esc(fmtDateHeure(ind.enregistre_le))+'</div>':''}</td>
          <td class="text-center" style="white-space:nowrap;">
            <button class="btn btn-sm btn-outline-success" title="Saisir les valeurs" onclick="ouvrirSaisie('${ind.idindicateur}')"><i class="fas fa-keyboard"></i></button>
            <button class="btn btn-sm btn-outline-primary" title="Modifier" onclick="ouvrirIndicateur('${ind.idindicateur}')"><i class="fas fa-pen"></i></button>
            <button class="btn btn-sm btn-outline-danger" title="Supprimer" onclick="supprimerIndicateur('${ind.idindicateur}')"><i class="fas fa-trash"></i></button>
          </td></tr>`;
      });
      h+='</tbody></table></div>';
      $('#listeIndicateurs').html(h);
    })
    .catch(e=>{ $('#listeIndicateurs').html('<div class="alert alert-danger">'+esc(e.message)+'</div>'); });
}

/* ---------------- indicateur : creer / modifier ---------------- */
function nb(v){ let s=(''+v); if(s.indexOf('.')>=0){ s=s.replace(/0+$/,'').replace(/\.$/,''); } return s; }
function resetInd(){
  document.getElementById('formInd').reset();
  $('#indId').val(''); $('#indPct').prop('checked',true);
  $('#indType').val('ratio');
  $('#indModeTexte').val('');
  $('#opeList').empty(); $('#indFormule').val('');
  setUniteUI('%'); $('#blocPct').show();
  $('#indEnAvant').prop('checked',false); $('#blocGraph').hide(); $('#indGraph').val('colonnes');
  $('#indProc').val(ID_PROC!==null?String(ID_PROC):'').trigger('change.select2');
  $('#indResp').val('').trigger('change.select2');
  majTypeCalcul(); majSens();
}
function ouvrirIndicateur(id){
  if(!PEUT_GERER) return;
  resetInd();
  if(id){
    $('#indTitre').text('Modifier l\'indicateur');
    fetch('tdb_get_indicateur.php?idindicateur='+encodeURIComponent(id)+'&annee='+$('#selAnnee').val())
      .then(async r=>{const t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error('Reponse invalide ('+r.status+')');}})
      .then(d=>{
        if(!d.success){ Swal.fire({icon:'error',title:'Erreur',text:d.message,confirmButtonColor:'#dc3545'}); return; }
        const ind=d.indicateur;
        const pct=parseInt(ind.format_pourcent)===1;
        $('#indId').val(ind.idindicateur);
        $('#indProc').val(String(parseInt(ind.idprocessus))).trigger('change.select2');
        $('#indObjectif').val(ind.objectif||'');
        $('#indLibelle').val(ind.libelle);
        $('#indFreq').val(ind.frequence);
        $('#indFreqAna').val(ind.frequence_analyse||'T');
        $('#indType').val(ind.type_calcul);
        $('#indSens').val(ind.sens);
        $('#indNum').val(ind.libelle_num);
        $('#indDen').val(ind.libelle_den||'');
        // cible : stockee en fraction si pourcentage -> afficher x100 pour l'utilisateur
        $('#indCible').val(nb(pct ? (parseFloat(ind.cible)*100) : ind.cible));
        $('#indUnite').val(ind.unite);
        $('#indSeuil').val(nb(parseFloat(ind.seuil_critique)*100));
        $('#indPct').prop('checked', pct);
        $('#indResp').val(ind.idresponsable?String(parseInt(ind.idresponsable)):'').trigger('change.select2');
        $('#indEnAvant').prop('checked', parseInt(ind.en_avant)===1); $('#blocGraph').toggle(parseInt(ind.en_avant)===1);
        $('#indGraph').val(ind.type_graphique||'colonnes');
        // Formule personnalisée : reconstituer les opérandes et la formule.
        $('#opeList').empty();
        if(ind.type_calcul==='formule'){
          var ops=[]; try{ ops=JSON.parse(ind.operandes_json||'[]'); }catch(e){}
          ops.forEach(function(o){ addOpe(o.code, o.libelle); });
          $('#indFormule').val(ind.mode_calcul_texte||'');
        }
        setUniteUI(ind.unite||'%'); $('#blocPct').toggle((ind.unite||'%')==='%');
        majTypeCalcul(); majSens();
        if(ind.type_calcul!=='formule') majFormule();
        $('#modalIndicateur').modal('show');
      })
      .catch(e=>Swal.fire({icon:'error',title:'Erreur',text:e.message,confirmButtonColor:'#dc3545'}));
  } else {
    $('#indTitre').text('Nouvel indicateur');
    $('#modalIndicateur').modal('show');
  }
}
function enregistrerResponsableTdb(){
  const nom=$('#respNomTdb').val().trim();
  if(!nom){ Swal.fire({icon:'warning',title:'Nom requis',confirmButtonColor:'#03224c'}); return; }
  const fd=new FormData(); fd.append('csrf_token',CSRF); fd.append('responsable',nom);
  fetch('saveajax_responsable_ro.php',{method:'POST',body:fd})
    .then(async r=>{const t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error('Reponse invalide ('+r.status+')');}})
    .then(d=>{
      if(!d.success){ Swal.fire({icon:'error',title:'Impossible',text:d.message,confirmButtonColor:'#dc3545'}); return; }
      if(!RESP_TDB.some(r=>r.id==d.idresponsable)){
        RESP_TDB.push({id:d.idresponsable,label:d.responsable});
        $('#indResp').append(new Option(d.responsable, d.idresponsable, false, false));
      }
      $('#indResp').val(String(d.idresponsable)).trigger('change.select2');
      $('#modalRespTdb').modal('hide');
      Swal.fire({icon:'success',title:d.deja?'Déjà existant':'Ajouté',text:d.message,timer:1600,showConfirmButton:false});
    })
    .catch(e=>Swal.fire({icon:'error',title:'Erreur',text:e.message,confirmButtonColor:'#dc3545'}));
}
function enregistrerIndicateur(){
  const type=$('#indType').val();
  if(!$('#indProc').val()){ Swal.fire({icon:'warning',title:'Processus requis',text:'Choisissez le processus concerné.',confirmButtonColor:'#03224c'}); return; }
  if(!$('#indLibelle').val().trim()){ Swal.fire({icon:'warning',title:'Indicateur requis',confirmButtonColor:'#03224c'}); return; }
  if(type==='formule'){
    var ops=getOperandes();
    if(!ops.length || ops.some(function(o){return !o.libelle;})){ Swal.fire({icon:'warning',title:'Opérandes incomplets',text:'Définissez et nommez chaque opérande.',confirmButtonColor:'#03224c'}); return; }
    var ff=($('#indFormule').val()||'').trim(); var vars={}; ops.forEach(function(o){vars[o.code]=1;});
    if(!ff || jsEvalFormule(ff,vars)===null){ Swal.fire({icon:'warning',title:'Formule invalide',text:'Vérifiez la formule et les opérandes utilisés.',confirmButtonColor:'#03224c'}); return; }
  } else {
    if(!$('#indNum').val().trim()){ Swal.fire({icon:'warning',title:'Numérateur / donnée requis',confirmButtonColor:'#03224c'}); return; }
    if(type==='ratio' && !$('#indDen').val().trim()){ Swal.fire({icon:'warning',title:'Dénominateur requis',confirmButtonColor:'#03224c'}); return; }
  }
  if(!$('#indCible').val().trim()){ Swal.fire({icon:'warning',title:'Cible requise',confirmButtonColor:'#03224c'}); return; }
  const fd=new FormData(document.getElementById('formInd'));
  if(!$('#indPct').is(':checked')) fd.set('format_pourcent','0');
  if(type==='formule'){
    fd.set('operandes_json', JSON.stringify(getOperandes()));
    fd.set('formule', ($('#indFormule').val()||'').trim());
  }
  Swal.fire({title:'Enregistrement...',didOpen:()=>Swal.showLoading(),allowOutsideClick:false});
  fetch('tdb_save_indicateur.php',{method:'POST',body:fd})
    .then(async r=>{const t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error('Reponse invalide ('+r.status+') : '+t.slice(0,200));}})
    .then(d=>{
      if(d.success){ Swal.fire({icon:'success',title:'Enregistre',text:d.message,timer:1400,showConfirmButton:false}).then(()=>location.reload()); }
      else Swal.fire({icon:'error',title:'Impossible',text:d.message,confirmButtonColor:'#dc3545'});
    })
    .catch(e=>Swal.fire({icon:'error',title:'Erreur',text:e.message,confirmButtonColor:'#dc3545'}));
}
function supprimerIndicateur(id){
  Swal.fire({icon:'warning',title:'Supprimer cet indicateur ?',text:'Ses valeurs mensuelles seront aussi supprimees.',
    showCancelButton:true,confirmButtonColor:'#dc3545',confirmButtonText:'Supprimer',cancelButtonText:'Annuler'}).then(res=>{
    if(!res.isConfirmed) return;
    const fd=new FormData(); fd.append('csrf_token',CSRF); fd.append('idindicateur',id);
    fetch('tdb_delete_indicateur.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
      if(d.success){ Swal.fire({icon:'success',title:'Supprime',timer:1200,showConfirmButton:false}).then(()=>location.reload()); }
      else Swal.fire({icon:'error',title:'Impossible',text:d.message,confirmButtonColor:'#dc3545'});
    });
  });
}

/* ---------------- saisie des valeurs ---------------- */
let saiRatio=true; let saiPct=true;
let saiFormule=false; let saiFormuleExpr=''; let saiOperandes=[]; let saiEstDate=false;
function ouvrirSaisie(id){
  if(!PEUT_GERER) return;
  $('#saiId').val(id);
  // annees proposees : courante, -1, +1 et celle du filtre
  const yc=new Date().getFullYear();
  let ys=[...new Set([parseInt($('#selAnnee').val()), yc, yc-1, yc+1])].sort((a,b)=>b-a);
  $('#saiAnnee').html(ys.map(y=>`<option value="${y}" ${y==$('#selAnnee').val()?'selected':''}>${y}</option>`).join(''));
  $('#modalSaisie').modal('show');
  chargerValeurs();
}
/* Periodes de saisie selon la frequence : mois, trimestres, semestres ou annee.
   Le mois representatif (rep) porte la valeur stockee en base. */
function periodesSaisie(freq, annee){
  if(freq==='T'){ return [1,2,3,4].map(q=>({label:'T'+q+' '+annee, rep:q*3})); }
  if(freq==='S'){ return [{label:'S1 '+annee,rep:6},{label:'S2 '+annee,rep:12}]; }
  if(freq==='A'){ return [{label:'Année '+annee,rep:12}]; }
  return MOIS.map((mn,i)=>({label:mn, rep:i+1}));
}
function chargerValeurs(){
  const id=$('#saiId').val(); const annee=$('#saiAnnee').val();
  $('#saiBody').html('<tr><td colspan="4" class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin"></i></td></tr>');
  fetch('tdb_get_indicateur.php?idindicateur='+encodeURIComponent(id)+'&annee='+encodeURIComponent(annee))
    .then(async r=>{const t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error('Reponse invalide ('+r.status+')');}})
    .then(d=>{
      if(!d.success){ $('#saiBody').html('<tr><td colspan="4"><div class="alert alert-danger mb-0">'+esc(d.message)+'</div></td></tr>'); return; }
      const ind=d.indicateur;
      saiFormule=(ind.type_calcul==='formule');
      saiRatio=(ind.type_calcul==='ratio'); saiPct=(parseInt(ind.format_pourcent)===1);
      $('#saiType').val(ind.type_calcul);
      $('#saiLibelle').text(ind.libelle);
      const freq=(ind.frequence||'M').toUpperCase();
      const pers=periodesSaisie(freq, annee);
      $('#saiPeriodeInfo').toggle(freq!=='M');

      if(saiFormule){
        saiOperandes=[]; try{ saiOperandes=JSON.parse(ind.operandes_json||'[]'); }catch(e){}
        saiFormuleExpr=ind.mode_calcul_texte||'';
        saiEstDate=(((ind.unite||'')+'').toLowerCase()==='jours');
        $('#saiSous').text('Formule : '+saiFormuleExpr+(saiEstDate?'  (dates, résultat en jours)':''));
        let th='<tr><th>'+(freq==='M'?'Mois':'Période')+'</th>';
        saiOperandes.forEach(o=>{ th+='<th>'+esc(o.code)+' · '+esc(o.libelle)+(saiEstDate?' (date)':'')+'</th>'; });
        th+='<th>Résultat</th></tr>';
        $('#saiHead').html(th);
        const inType=saiEstDate?'date':'text';
        let h='';
        pers.forEach(p=>{
          const ope=((d.valeurs[p.rep]||{}).ope)||{};
          h+='<tr><td class="font-weight-bold">'+esc(p.label)+'</td>';
          saiOperandes.forEach(o=>{ const raw=ope[o.code]; const val=(raw!=null?(saiEstDate?(''+raw):nf(raw)):'');
            h+='<td><input type="'+inType+'" class="form-control form-control-sm sai-ope" data-m="'+p.rep+'" data-code="'+esc(o.code)+'" value="'+val+'" oninput="calcLigne('+p.rep+')"></td>'; });
          h+='<td class="sai-calc" data-m="'+p.rep+'">-</td></tr>';
        });
        $('#saiBody').html(h);
        saiDep={}; pers.forEach(p=>calcLigne(p.rep));
      } else {
        saiOperandes=[];
        $('#saiHead').html('<tr><th id="thPeriode">Mois</th><th id="thNum">Numerateur</th><th id="thDen">Denominateur</th><th>Valeur calculee</th></tr>');
        $('#saiSous').text(saiRatio?(ind.libelle_num+' / '+ind.libelle_den):ind.libelle_num);
        $('#thNum').text(saiRatio?ind.libelle_num:(ind.libelle_num+' (valeur)'));
        $('#thDen').toggle(saiRatio).text(ind.libelle_den||'');
        $('#thPeriode').text(freq==='M'?'Mois':'Période');
        let h='';
        pers.forEach(p=>{
          const v=d.valeurs[p.rep]||{};
          const num=v.num!=null?nf(v.num):''; const den=v.den!=null?nf(v.den):'';
          h+=`<tr>
            <td class="font-weight-bold">${esc(p.label)}</td>
            <td><input type="text" class="form-control form-control-sm sai-num" data-m="${p.rep}" value="${num}" oninput="calcLigne(${p.rep})"></td>
            <td class="sai-den-cell" ${saiRatio?'':'style="display:none;"'}><input type="text" class="form-control form-control-sm sai-den" data-m="${p.rep}" value="${den}" oninput="calcLigne(${p.rep})"></td>
            <td class="sai-calc" data-m="${p.rep}">-</td>
          </tr>`;
        });
        $('#saiBody').html(h);
        saiDep={}; pers.forEach(p=>calcLigne(p.rep));
      }
    })
    .catch(e=>{ $('#saiBody').html('<tr><td colspan="4"><div class="alert alert-danger mb-0">'+esc(e.message)+'</div></td></tr>'); });
}
/* Lecture robuste d'une reponse : detecte une page HTML (session expiree / redirection). */
const AJAX_HDR={'X-Requested-With':'XMLHttpRequest'};
function tdbParse(resp){
  return resp.text().then(function(t){
    var s=(t||'').trim();
    if(s.charAt(0)==='<'){ var e=new Error('__SESSION__'); e.__session=true; throw e; }
    try{ return JSON.parse(t); }catch(err){ throw new Error('Réponse invalide ('+resp.status+') : '+(s?s.slice(0,300):'(vide)')); }
  });
}
function tdbErr(e){
  if(e && e.__session){ Swal.fire({icon:'warning',title:'Session expirée',text:'Rechargez la page et reconnectez-vous.',confirmButtonColor:'#03224c'}); }
  else { Swal.fire({icon:'error',title:'Erreur',text:(e&&e.message)||'Erreur',confirmButtonColor:'#dc3545'}); }
}
/* ---------------- analyses des contre-performances ---------------- */
function ouvrirAnalyse(){
  if(!PEUT_GERER) return;
  if(!INDICS || INDICS.length===0){ Swal.fire({icon:'info',title:'Aucun indicateur',text:'Créez d\'abord des indicateurs pour cette année.',confirmButtonColor:'#03224c'}); return; }
  // Indicateurs non atteints (K/L) en premier. La valeur porte l'id, le texte le libelle.
  const tri=[...INDICS].sort((a,b)=>{const r=x=>x.appr==='L'?0:(x.appr==='K'?1:2);return r(a)-r(b);});
  let o='';
  tri.forEach(i=>{ o+=`<option value="${i.id}" data-lib="${esc(i.libelle)}">${esc(i.libelle)}</option>`; });
  $('#anIndic').html(o);
  $('#anId').val(''); $('#anMois').val(''); $('#anCauses').val(''); $('#anActions').val(''); $('#anDelai').val('');
  $('#modalAnalyse').modal('show');
}
function enregistrerAnalyse(){
  var $opt=$('#anIndic option:selected');
  var lib=($opt.data('lib')!==undefined && $opt.data('lib')!=='') ? $opt.data('lib') : $opt.text();
  var val=$('#anIndic').val();
  var idInd=/^\d+$/.test(String(val||'')) ? val : '';   // id reel (hors M3) ou vide
  if(!lib){ Swal.fire({icon:'warning',title:'Indicateur requis',confirmButtonColor:'#03224c'}); return; }
  if(!$('#anMois').val()){ Swal.fire({icon:'warning',title:'Mois requis',confirmButtonColor:'#03224c'}); return; }
  if(!$('#anCauses').val().trim()){ Swal.fire({icon:'warning',title:'Causes requises',confirmButtonColor:'#03224c'}); return; }
  if(!$('#anActions').val().trim()){ Swal.fire({icon:'warning',title:'Actions requises',confirmButtonColor:'#03224c'}); return; }
  if(!$('#anDelai').val()){ Swal.fire({icon:'warning',title:'Délai requis',confirmButtonColor:'#03224c'}); return; }
  const fd=new FormData();
  fd.append('csrf_token',CSRF); fd.append('idprocessus',ID_PROC); fd.append('annee',ANNEE);
  fd.append('idindicateur',idInd); fd.append('libelle_indicateur',lib); fd.append('mois',$('#anMois').val());
  fd.append('causes',$('#anCauses').val()); fd.append('actions_amelioration',$('#anActions').val());
  fd.append('delai',$('#anDelai').val()); fd.append('idanalyse',$('#anId').val()||'');
  Swal.fire({title:'Envoi...',didOpen:()=>Swal.showLoading(),allowOutsideClick:false});
  fetch('tdb_save_analyse.php',{method:'POST',body:fd,headers:AJAX_HDR})
    .then(tdbParse)
    .then(d=>{ if(d.success){ Swal.fire({icon:'success',title:'Proposée',text:d.message,timer:1800,showConfirmButton:false}).then(()=>location.reload()); }
      else Swal.fire({icon:'error',title:'Impossible',text:d.message,confirmButtonColor:'#dc3545'}); })
    .catch(tdbErr);
}
/* Réanalyser une analyse rejetée : réouvre la modale pré-remplie, renvoi en validation. */
function reanalyser(btn){
  var a; try{ a=JSON.parse(btn.getAttribute('data-an')); }catch(e){ return; }
  if(typeof window.__tdbOpener==='function'){ window.__tdbOpener(); }
  setTimeout(function(){
    $('#anId').val(a.id);
    var set=false;
    $('#anIndic option').each(function(){ var t=($(this).data('lib')!==undefined && $(this).data('lib')!=='')?$(this).data('lib'):$(this).text();
      if(String(t)===String(a.libelle)){ $(this).prop('selected',true); set=true; } });
    if(!set && a.libelle){ $('#anIndic').append('<option value="'+esc(a.libelle)+'" data-lib="'+esc(a.libelle)+'" selected>'+esc(a.libelle)+'</option>'); }
    $('#anMois').val(a.mois||''); $('#anCauses').val(a.causes||''); $('#anActions').val(a.actions||''); $('#anDelai').val(a.delai||'');
  }, 60);
}
/* ---- Validation des analyses par la cellule qualite + notifications ---- */
function validerAnalyse(id){
  try{ $('#modalAValider').modal('hide'); }catch(e){}
  Swal.fire({icon:'question',title:'Valider cette analyse ?',text:'Le plan d\'amélioration continu (PAC) sera alimenté automatiquement.',
    showCancelButton:true,confirmButtonColor:'#1e8449',confirmButtonText:'Valider',cancelButtonText:'Annuler'}).then(res=>{
    if(!res.isConfirmed) return;
    const fd=new FormData(); fd.append('csrf_token',CSRF); fd.append('idanalyse',id); fd.append('decision','oui');
    Swal.fire({title:'Validation...',didOpen:()=>Swal.showLoading(),allowOutsideClick:false});
    fetch('tdb_valider_analyse.php',{method:'POST',body:fd,headers:AJAX_HDR})
      .then(tdbParse)
      .then(d=>{ if(d.success){ Swal.fire({icon:'success',title:'Validée',text:d.message,timer:1800,showConfirmButton:false}).then(()=>location.reload()); }
        else Swal.fire({icon:'error',title:'Impossible',text:d.message,confirmButtonColor:'#dc3545'}); })
      .catch(tdbErr);
  });
}
function rejeterAnalyse(id){
  try{ $('#modalAValider').modal('hide'); }catch(e){}
  Swal.fire({title:'Motif du rejet',input:'textarea',inputPlaceholder:'Expliquez pourquoi l\'analyse n\'est pas validée...',
    showCancelButton:true,confirmButtonColor:'#dc3545',confirmButtonText:'Rejeter',cancelButtonText:'Annuler',
    inputValidator:v=>(!v||!v.trim())?'Le motif est obligatoire.':undefined}).then(res=>{
    if(!res.isConfirmed) return;
    const fd=new FormData(); fd.append('csrf_token',CSRF); fd.append('idanalyse',id); fd.append('decision','non'); fd.append('motif',res.value);
    Swal.fire({title:'Rejet...',didOpen:()=>Swal.showLoading(),allowOutsideClick:false});
    fetch('tdb_valider_analyse.php',{method:'POST',body:fd,headers:AJAX_HDR})
      .then(tdbParse)
      .then(d=>{ if(d.success){ Swal.fire({icon:'success',title:'Rejetée',text:d.message,timer:1800,showConfirmButton:false}).then(()=>location.reload()); }
        else Swal.fire({icon:'error',title:'Impossible',text:d.message,confirmButtonColor:'#dc3545'}); })
      .catch(tdbErr);
  });
}
function chargerNotifsTdb(){
  fetch('tdb_notifications.php?action=list',{headers:AJAX_HDR}).then(tdbParse).then(d=>{
    if(!d.success) return;
    const b=document.getElementById('tdbNotifCount'); if(!b) return;
    if(d.non_lues>0){ b.textContent=d.non_lues; b.style.display='inline-block'; } else { b.style.display='none'; }
    window.__tdbNotifs=d.notifications||[];
  }).catch(()=>{});
}
function renderNotifs(list){
  if(!list.length){ Swal.fire({icon:'info',title:'Aucune notification',confirmButtonColor:'#03224c'}); return; }
  let h='<div style="text-align:left;max-height:340px;overflow:auto;">';
  list.forEach(n=>{ h+=`<div style="border:1px solid #f0d0d0;background:#fff6f6;border-radius:8px;padding:8px 10px;margin-bottom:8px;">
    <div style="font-weight:700;color:#c0392b;">${esc(n.titre||'Notification')}</div>
    <div style="font-size:12.5px;">${esc(n.message||'')}</div>
    ${n.motif?('<div style="font-size:12px;margin-top:4px;"><b>Motif :</b> '+esc(n.motif)+'</div>'):''}
    <div class="text-muted" style="font-size:11px;margin-top:3px;">${esc(n.date_creation||'')}</div></div>`; });
  h+='</div>';
  Swal.fire({title:'Mes notifications',html:h,width:560,confirmButtonText:'Tout marquer comme lu',showCancelButton:true,cancelButtonText:'Fermer',confirmButtonColor:'#03224c'}).then(res=>{
    if(!res.isConfirmed) return;
    const fd=new FormData(); fd.append('csrf_token',CSRF); fd.append('action','read'); fd.append('idnotif','all');
    fetch('tdb_notifications.php',{method:'POST',body:fd,headers:AJAX_HDR}).then(tdbParse).then(()=>chargerNotifsTdb()).catch(()=>{});
  });
}
function ouvrirNotifsTdb(){
  // Chargement frais a l'ouverture (fiable meme si le compteur n'a pas encore charge).
  fetch('tdb_notifications.php?action=list',{headers:AJAX_HDR}).then(tdbParse).then(d=>{
    renderNotifs((d&&d.notifications)||[]);
  }).catch(tdbErr);
}
/* ---- Centre de validation de la cellule qualite : analyses en attente ---- */
function chargerAValiderTdb(){
  fetch('tdb_liste_attente_analyses.php',{headers:AJAX_HDR}).then(tdbParse).then(d=>{
    if(!d.success) return;
    window.__tdbAValider=d.analyses||[];
    const b=document.getElementById('tdbAValiderCount'); if(!b) return;
    if(d.total>0){ b.textContent=d.total; b.style.display='inline-block'; } else { b.style.display='none'; }
  }).catch(()=>{});
}
function ouvrirAValiderTdb(){
  const body=document.getElementById('aValiderBody'); if(!body) return;
  const list=window.__tdbAValider||[];
  if(!list.length){ body.innerHTML='<tr><td colspan="8" class="text-center text-muted py-3">Aucune analyse en attente.</td></tr>'; }
  else {
    let h='';
    list.forEach(a=>{
      const proc=((a.codeprocessus||'')+' '+(a.nomprocessus||'')).trim();
      const moisN = a.mois ? MOIS[parseInt(a.mois,10)-1] : '-';
      const delai = a.delai ? a.delai.split('-').reverse().join('/') : '-';
      h+=`<tr>
        <td>${esc(proc)}</td>
        <td style="max-width:160px;white-space:normal;">${esc(a.indicateur_libelle||'-')}</td>
        <td>${esc(moisN||'-')}</td>
        <td style="max-width:200px;white-space:normal;">${esc(a.causes||'')}</td>
        <td style="max-width:200px;white-space:normal;">${esc(a.actions_amelioration||'')}</td>
        <td>${esc(delai)}</td>
        <td>${esc((a.datesaizi||'').substring(0,10))}</td>
        <td class="text-center" style="white-space:nowrap;">
          <button class="btn btn-sm btn-outline-success" title="Valider et alimenter le PAC" onclick="validerAnalyse('${a.idanalyse}')"><i class="fas fa-check"></i></button>
          <button class="btn btn-sm btn-outline-danger" title="Rejeter avec motif" onclick="rejeterAnalyse('${a.idanalyse}')"><i class="fas fa-xmark"></i></button>
        </td></tr>`;
    });
    body.innerHTML=h;
  }
  $('#modalAValider').modal('show');
}
$(function(){ chargerNotifsTdb(); if(typeof ES_CQ!=='undefined' && ES_CQ){ chargerAValiderTdb(); } });
function supprimerAnalyse(id){
  Swal.fire({icon:'warning',title:'Supprimer cette analyse ?',showCancelButton:true,confirmButtonColor:'#dc3545',confirmButtonText:'Supprimer',cancelButtonText:'Annuler'}).then(res=>{
    if(!res.isConfirmed) return;
    const fd=new FormData(); fd.append('csrf_token',CSRF); fd.append('idanalyse',id);
    fetch('tdb_delete_analyse.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
      if(d.success){ Swal.fire({icon:'success',title:'Supprimé',timer:1100,showConfirmButton:false}).then(()=>location.reload()); }
      else Swal.fire({icon:'error',title:'Impossible',text:d.message,confirmButtonColor:'#dc3545'});
    });
  });
}

/* ---------------- reconduction d'une annee a l'autre ---------------- */
function ouvrirReconduction(){
  if(!PEUT_GERER) return;
  $('#modalRecond').modal('show');
  chargerReconduction();
}
function chargerReconduction(){
  const src=$('#recSource').val();
  $('#recList').html('<div class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin"></i></div>');
  fetch('tdb_data.php?idprocessus='+ID_PROC+'&annee='+encodeURIComponent(src))
    .then(async r=>{const t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error('Reponse invalide ('+r.status+')');}})
    .then(d=>{
      if(!d.success){ $('#recList').html('<div class="alert alert-danger">'+esc(d.message)+'</div>'); return; }
      const inds=d.dashboard.indicateurs;
      if(inds.length===0){ $('#recList').html('<div class="text-muted text-center py-3">Aucun indicateur sur '+esc(src)+'.</div>'); return; }
      let h='<div class="table-responsive"><table class="table table-sm table-bordered mb-0"><thead><tr><th style="width:36px;"></th><th>Indicateur</th><th>Mode de calcul</th><th>Cible</th></tr></thead><tbody>';
      inds.forEach(row=>{
        const ind=row.indicateur; const pct=parseInt(ind.format_pourcent)===1;
        const cible=(ind.sens==='decroissant'?'≤ ':'≥ ')+(pct?(parseFloat(ind.cible)*100).toString().replace('.',',')+' %':(''+ind.cible).replace('.',','));
        h+=`<tr><td class="text-center"><input type="checkbox" class="rec-chk" value="${ind.idindicateur}" checked></td>
          <td><b>${esc(ind.libelle)}</b></td><td style="font-size:11.5px;">${esc(ind.mode_calcul_texte||'')}</td><td>${esc(cible)}</td></tr>`;
      });
      h+='</tbody></table></div>';
      $('#recList').html(h);
    })
    .catch(e=>{ $('#recList').html('<div class="alert alert-danger">'+esc(e.message)+'</div>'); });
}
function reconduire(){
  const ids=$('#recList .rec-chk:checked').map(function(){return $(this).val();}).get();
  if(ids.length===0){ Swal.fire({icon:'warning',title:'Aucun indicateur coché',confirmButtonColor:'#03224c'}); return; }
  const cible=$('#recCible').val();
  if(cible===$('#recSource').val()){ Swal.fire({icon:'warning',title:'Années identiques',text:'Choisissez une année cible différente de l\'année source.',confirmButtonColor:'#03224c'}); return; }
  const fd=new FormData(); fd.append('csrf_token',CSRF); fd.append('idprocessus',ID_PROC); fd.append('annee_cible',cible);
  ids.forEach(id=>fd.append('ids[]',id));
  Swal.fire({title:'Reconduction...',didOpen:()=>Swal.showLoading(),allowOutsideClick:false});
  fetch('tdb_reconduire.php',{method:'POST',body:fd})
    .then(async r=>{const t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error('Reponse invalide ('+r.status+') : '+t.slice(0,200));}})
    .then(d=>{
      if(d.success){ Swal.fire({icon:'success',title:'Fait',text:d.message,timer:2000,showConfirmButton:false})
        .then(()=>{ window.location='tableaux_bord_processus.php?idprocessus='+ID_PROC+'&annee='+encodeURIComponent(cible); }); }
      else Swal.fire({icon:'error',title:'Impossible',text:d.message,confirmButtonColor:'#dc3545'});
    })
    .catch(e=>Swal.fire({icon:'error',title:'Erreur',text:e.message,confirmButtonColor:'#dc3545'}));
}

let saiDep={};   // suivi des depassements par periode : rep -> {dep:bool, label:string}
function majEtatSaisie(){
  const periodes=[];
  for(const m in saiDep){ if(saiDep[m] && saiDep[m].dep) periodes.push(saiDep[m].label); }
  const $btn=$('#btnSaveVal');
  if(periodes.length>0){
    $btn.prop('disabled',true).css({opacity:.5,cursor:'not-allowed'});
    $('#saiAlerte').html('<div class="alert alert-danger mb-0 py-2" style="font-size:13px;">'+
      '<i class="fas fa-triangle-exclamation mr-1"></i><b>Enregistrement bloqué.</b> La valeur calculée dépasse 100 % pour : '+
      periodes.map(esc).join(', ')+'. Corrigez le numérateur et le dénominateur de ces périodes ; le bouton se réactive automatiquement.</div>').show();
  } else {
    $btn.prop('disabled',false).css({opacity:'',cursor:''});
    $('#saiAlerte').hide().empty();
  }
}
function calcLigne(m){
  const $cell=$('.sai-calc[data-m="'+m+'"]');
  const lab=($cell.closest('tr').children().first().text()||('Periode '+m)).trim();
  let dep=false;
  if(saiFormule){
    var vars={}, hasAny=false;
    $('.sai-ope[data-m="'+m+'"]').each(function(){ var raw=($(this).val()||'').trim(); if(raw===''){return;}
      var num;
      if(saiEstDate){ var ts=Date.parse(raw); if(isNaN(ts))return; num=Math.floor(ts/86400000); }
      else { num=parseFloat(raw.replace(',','.')); if(isNaN(num))return; }
      vars[$(this).data('code')]=num; hasAny=true; });
    if(!hasAny){ $cell.text('-').css({color:'',fontWeight:''}).removeAttr('title'); }
    else {
      var rF=jsEvalFormule(saiFormuleExpr, vars);
      if(rF===null){ $cell.text('—').css({color:'#c0392b',fontWeight:'800'}).attr('title','Formule non calculable (donnée manquante ou division par zéro).'); }
      else {
        var dispF;
        if(saiPct){ dispF=(rF*100).toFixed(1).replace('.',',')+' %'; dep=(rF>1); }
        else if(saiEstDate){ dispF=Math.round(rF)+' j'; }
        else { dispF=(''+(Math.round(rF*1000)/1000)).replace('.',','); }
        $cell.text(dispF+(dep?'  ⚠':'')).css({color:dep?'#dc3545':'',fontWeight:dep?'800':''});
        if(dep) $cell.attr('title','Valeur supérieure à 100 %.'); else $cell.removeAttr('title');
      }
    }
  } else {
    const num=parseFloat(($('.sai-num[data-m="'+m+'"]').val()||'').replace(',','.'));
    let out='-';
    if(saiRatio){
      const den=parseFloat(($('.sai-den[data-m="'+m+'"]').val()||'').replace(',','.'));
      if(!isNaN(num)&&!isNaN(den)&&den!=0){ const p=num/den*100; out=p.toFixed(1).replace('.',',')+' %'; dep=(p>100); }
    } else {
      if(!isNaN(num)){ out=(''+num).replace('.',',')+(saiPct?' %':''); dep=(saiPct && num>100); }
    }
    $cell.text(out + (dep?'  ⚠':''));
    if(dep){ $cell.css({color:'#dc3545',fontWeight:'800'}).attr('title','Valeur supérieure à 100 %, vérifiez le numérateur et le dénominateur.'); }
    else{ $cell.css({color:'',fontWeight:''}).removeAttr('title'); }
  }
  saiDep[m]={dep:dep,label:lab};
  majEtatSaisie();
}
function enregistrerValeurs(){
  const enErreur=Object.keys(saiDep).filter(m=>saiDep[m] && saiDep[m].dep).map(m=>saiDep[m].label);
  if(enErreur.length>0){
    Swal.fire({icon:'warning',title:'Correction requise',html:'La valeur calculée dépasse 100 % pour :<br><b>'+enErreur.map(esc).join(', ')+'</b><br>Corrigez ces périodes avant d\'enregistrer.',confirmButtonColor:'#dc3545'});
    return;
  }
  const fd=new FormData();
  fd.append('csrf_token',CSRF); fd.append('idindicateur',$('#saiId').val()); fd.append('annee',$('#saiAnnee').val());
  if(saiFormule){
    $('.sai-ope').each(function(){ fd.append('ope['+$(this).data('m')+']['+$(this).data('code')+']', ($(this).val()||'').trim()); });
  } else {
    $('.sai-num').each(function(){ fd.append('num['+$(this).data('m')+']', $(this).val().trim()); });
    if(saiRatio){ $('.sai-den').each(function(){ fd.append('den['+$(this).data('m')+']', $(this).val().trim()); }); }
  }
  Swal.fire({title:'Enregistrement...',didOpen:()=>Swal.showLoading(),allowOutsideClick:false});
  fetch('tdb_save_valeurs.php',{method:'POST',body:fd,headers:AJAX_HDR})
    .then(tdbParse)
    .then(d=>{
      if(d.success){ Swal.fire({icon:'success',title:'Enregistre',text:d.message,timer:1400,showConfirmButton:false}).then(()=>location.reload()); }
      else Swal.fire({icon:'error',title:'Impossible',text:d.message,confirmButtonColor:'#dc3545'});
    })
    .catch(tdbErr);
}
</script>
</body></html>