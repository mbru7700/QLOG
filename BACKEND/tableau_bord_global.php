<?php
/**
 * tableau_bord_global.php
 * -----------------------------------------------------------------------------
 * Vue globale des performances de tous les processus (administration / cellule
 * qualite). Classe les processus de la meilleure a la moins bonne performance,
 * pour une annee donnee, avec filtre par processus et par annee.
 *
 * Reserve a l'administrateur et a la cellule qualite (acc_acces_total).
 * Securite : controle d'acces serveur, PDO prepare, sortie echappee.
 */

require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");
require_once('acces_processus.php');
require_once('tdb_commun.php');

if (!acc_acces_total()) {
    echo '<div class="content-wrapper"><section class="content"><div class="container-fluid">';
    echo '<div class="alert alert-danger mt-3">Acces reserve a l\'administration et a la cellule qualite.</div>';
    echo '</div></section></div>';
    include("pied.php"); echo '</body></html>'; exit;
}

$annee = (int)($_GET['annee'] ?? date('Y'));
if ($annee < 2000 || $annee > 2100) $annee = (int)date('Y');
$fproc = acc_valid_id($_GET['idprocessus'] ?? '');

// Liste des processus (filtre eventuel).
if ($fproc !== false) {
    $sp = $pdo->prepare("SELECT idprocessus, codeprocessus, nomprocessus, piloteprocessus FROM processus_smq WHERE idprocessus = ?");
    $sp->execute([$fproc]);
    $procs = $sp->fetchAll(PDO::FETCH_ASSOC);
} else {
    $procs = $pdo->query("SELECT idprocessus, codeprocessus, nomprocessus, piloteprocessus FROM processus_smq ORDER BY codeprocessus")
        ->fetchAll(PDO::FETCH_ASSOC);
}

// Calcul de la performance globale par processus.
$lignes = [];
foreach ($procs as $p) {
    $dash = tdb_calculer_dashboard($pdo, (int)$p['idprocessus'], $annee);
    $tauxList = array_map(fn($r) => $r['taux'], $dash['indicateurs']);
    $nb = count($dash['indicateurs']);

    // M3 « Gerer le budget et la finance » : les donnees viennent aussi de FINEX.
    // On integre les trois taux d'execution budgetaires (base partagee).
    if ((int)$p['idprocessus'] === 3) {
        $fxTaux = tdb_m3_taux_atteinte($pdo, $annee);
        $tauxList = array_merge($tauxList, $fxTaux);
        $nb += count($fxTaux);
    }

    $g = tdb_performance_globale($tauxList);
    $lignes[] = [
        'proc' => $p,
        'nb'   => $nb,
        'perf' => $g['perf'],
        'appr' => $g['appr'],
    ];
}
// Tri de la meilleure a la moins bonne (les processus sans indicateur a la fin).
usort($lignes, function ($a, $b) {
    $pa = $a['perf']; $pb = $b['perf'];
    if ($pa === null && $pb === null) return 0;
    if ($pa === null) return 1;
    if ($pb === null) return -1;
    return $pb <=> $pa;
});

// Annees disponibles (depuis les indicateurs) + annee courante.
$anneesDispo = array_map('intval', $pdo->query("SELECT DISTINCT annee FROM tdb_indicateur_smq WHERE annee > 0 ORDER BY annee DESC")->fetchAll(PDO::FETCH_COLUMN));
$curY = (int)date('Y');
foreach ([$curY + 1, $curY, $curY - 1, $annee] as $y) { if (!in_array($y, $anneesDispo, true)) $anneesDispo[] = $y; }
rsort($anneesDispo);

$procAll = $pdo->query("SELECT idprocessus, codeprocessus, nomprocessus FROM processus_smq ORDER BY codeprocessus")->fetchAll(PDO::FETCH_ASSOC);

// Moyenne generale (processus evalues)
$vals = array_values(array_filter(array_map(fn($l) => $l['perf'], $lignes), fn($v) => $v !== null));
$moyenne = !empty($vals) ? array_sum($vals) / count($vals) : null;
?>
<?php include("menu.php"); ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
<style>
:root{--anac:#03224c;--anac2:#1e4a8e;}
.card-g{border:none;border-radius:14px;box-shadow:0 6px 24px rgba(0,0,0,.08);overflow:hidden;margin-bottom:18px;}
.hdr-g{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;padding:14px 20px;}
.rank{width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:800;color:#fff;}
.barwrap{background:#eef1f6;border-radius:8px;height:22px;overflow:hidden;position:relative;min-width:120px;}
.bar{height:100%;border-radius:8px;}
.bar-lbl{position:absolute;left:8px;top:0;line-height:22px;font-size:12px;font-weight:800;color:#1b2a4a;}
</style>
</div></aside>
<div class="content-wrapper">
<section class="content-header"><div class="container-fluid">
  <h1 style="color:var(--anac);font-weight:700">
    <i class="fas fa-ranking-star mr-2"></i>Performances globales des processus
    <small class="ml-2" style="font-size:14px;color:var(--anac2);">Classement par performance</small>
  </h1>
</div></section>

<section class="content"><div class="container-fluid">

<!-- Filtres -->
<div class="card card-g"><div class="card-body p-3">
  <form method="GET" class="form-row align-items-end">
    <div class="col-md-5 col-12 mb-2">
      <label class="small font-weight-bold mb-1">Processus</label>
      <select name="idprocessus" class="form-control form-control-sm select2-g">
        <option value="">Tous les processus</option>
        <?php foreach ($procAll as $p): ?>
        <option value="<?php echo (int)$p['idprocessus'];?>" <?php echo ((int)$p['idprocessus'] === (int)$fproc) ? 'selected' : '';?>>
          <?php echo htmlspecialchars($p['codeprocessus'] . ' - ' . $p['nomprocessus']);?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3 col-6 mb-2">
      <label class="small font-weight-bold mb-1">Annee</label>
      <select name="annee" class="form-control form-control-sm">
        <?php foreach ($anneesDispo as $y): ?>
        <option value="<?php echo $y;?>" <?php echo ($y === $annee) ? 'selected' : '';?>><?php echo $y;?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2 col-6 mb-2">
      <button class="btn btn-sm btn-block" style="background:var(--anac);color:#fff;"><i class="fas fa-filter mr-1"></i>Afficher</button>
    </div>
    <div class="col-md-2 col-12 mb-2 text-md-right">
      <div class="small text-muted">Moyenne generale</div>
      <div style="font-size:20px;font-weight:800;color:var(--anac);"><?php echo $moyenne === null ? '-' : number_format($moyenne * 100, 1, ',', ' ') . ' %';?></div>
    </div>
  </form>
</div></div>

<!-- Classement -->
<div class="card card-g">
  <div class="hdr-g"><h5 class="mb-0"><i class="fas fa-list-ol mr-2"></i>Classement <?php echo $annee;?></h5></div>
  <div class="card-body p-2">
    <div class="table-responsive">
      <table class="table table-hover mb-0" style="font-size:13px;">
        <thead><tr style="background:#f4f7fb;">
          <th class="text-center" width="50">Rang</th><th>Processus</th><th>Pilote</th>
          <th class="text-center">Indicateurs</th><th width="260">Performance</th><th class="text-center">Appreciation</th>
        </tr></thead>
        <tbody>
        <?php $rang = 1; foreach ($lignes as $l):
            $c = tdb_couleurs_appreciation($l['appr']);
            $pct = $l['perf'] === null ? null : $l['perf'] * 100;
            $largeur = $pct === null ? 0 : max(3, min(100, $pct));
        ?>
          <tr>
            <td class="text-center">
              <span class="rank" style="background:<?php echo $l['perf'] === null ? '#adb5bd' : $c['bd'];?>;"><?php echo $l['perf'] === null ? '-' : $rang++;?></span>
            </td>
            <td style="max-width:320px;white-space:normal;">
              <b><?php echo htmlspecialchars($l['proc']['codeprocessus'] ?? '');?></b>
              <?php echo htmlspecialchars($l['proc']['nomprocessus'] ?? '');?>
              <a href="tableaux_bord_processus.php?idprocessus=<?php echo (int)$l['proc']['idprocessus'];?>&annee=<?php echo $annee;?>"
                 class="ml-1 text-primary" title="Ouvrir le tableau de bord"><i class="fas fa-up-right-from-square"></i></a>
            </td>
            <td><?php echo htmlspecialchars($l['proc']['piloteprocessus'] ?? '-');?></td>
            <td class="text-center"><?php echo (int)$l['nb'];?></td>
            <td>
              <div class="barwrap">
                <div class="bar" style="width:<?php echo $largeur;?>%;background:<?php echo $l['perf'] === null ? '#ced4da' : $c['bd'];?>;"></div>
                <span class="bar-lbl"><?php echo $pct === null ? 'Non evalue' : number_format($pct, 1, ',', ' ') . ' %';?></span>
              </div>
            </td>
            <td class="text-center">
              <span style="background:<?php echo $c['bg'];?>;color:<?php echo $c['fg'];?>;border:1px solid <?php echo $c['bd'];?>;border-radius:12px;padding:3px 10px;font-size:11px;font-weight:700;white-space:nowrap;"><?php echo htmlspecialchars($c['lib']);?></span>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($lignes)): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">Aucun processus.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

</div></section>
</div>

<?php include("pied.php"); ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(function(){ $('.select2-g').select2({width:'100%'}); $('select[name=annee]').on('change',function(){ this.form.submit(); }); });
</script>
</body></html>