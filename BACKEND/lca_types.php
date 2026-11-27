<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

$userProfile = $_SESSION['profil'] ?? '';
$codeserv    = $_SESSION['codeserv'] ?? '';
$numat       = $_SESSION['numat'] ?? '';
$codedirec   = $_SESSION['codedirec'] ?? '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8 || $codedirec == 10);
if (!$isAdmin) { header('Location: lca_evaluation.php'); exit; }
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf_token'];

$search = trim($_GET['q'] ?? '');
$msg    = $_GET['msg']  ?? '';
$msgType= $_GET['type'] ?? 'info';

// Stats globales
$totalTypes   = (int)$pdo->query("SELECT COUNT(*) FROM lca_type_texte")->fetchColumn();
$totalUtilises= (int)$pdo->query("SELECT COUNT(DISTINCT type_id) FROM lca_textes WHERE type_id IS NOT NULL")->fetchColumn();
$totalSansType= (int)$pdo->query("SELECT COUNT(*) FROM lca_textes WHERE type_id IS NULL")->fetchColumn();
$totalTextes  = (int)$pdo->query("SELECT COUNT(*) FROM lca_textes")->fetchColumn();

// Liste + utilisation, filtre, ordre decroissant
$where  = $search ? "WHERE t.libelle LIKE :s" : '';
$params = $search ? [':s' => "%$search%"] : [];

$types = $pdo->prepare(
    "SELECT t.id, t.libelle, t.datesaizi,
            (SELECT COUNT(*) FROM lca_textes tx WHERE tx.type_id = t.id) AS nb_use
     FROM lca_type_texte t
     $where
     ORDER BY t.id DESC"
);
foreach ($params as $k => $v) $types->bindValue($k, $v, PDO::PARAM_STR);
$types->execute();
$types = $types->fetchAll(PDO::FETCH_ASSOC);
?>
<?php include("menu.php"); ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root{--anac:#03224c;--anac2:#1e4a8e;}
.card-t{border:none;border-radius:14px;box-shadow:0 6px 24px rgba(0,0,0,.08);overflow:hidden;}
.hdr-t{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;padding:18px 22px;}
.tbl-t thead th{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;border:none;padding:12px 10px;}
.tbl-t tbody tr:hover{background:#f0f4ff;}
.kpi{border:none;border-radius:12px;padding:16px;text-align:center;color:#fff;transition:.2s;}
.kpi:hover{transform:translateY(-3px);box-shadow:0 8px 20px rgba(0,0,0,.12);}
.kpi .val{font-size:28px;font-weight:800;}
.kpi .lbl{font-size:12px;font-weight:600;opacity:.9;}
.search-box{border:1.5px solid #dee2e6;border-radius:8px;padding:8px 14px;font-size:14px;width:280px;transition:.2s;}
.search-box:focus{border-color:var(--anac);outline:none;box-shadow:0 0 0 3px rgba(3,34,76,.1);}
.badge-use{border-radius:20px;padding:3px 12px;font-size:12px;font-weight:700;}
.bar-mini{height:6px;border-radius:3px;background:#e9ecef;overflow:hidden;margin-top:3px;}
.bar-mini-fill{height:100%;border-radius:3px;background:linear-gradient(90deg,#03224c,#1e4a8e);transition:.6s;}
</style>
</div></aside>
<div class="content-wrapper">
<section class="content-header">
  <div class="container-fluid">
    <h1 style="color:var(--anac);font-weight:700"><i class="fas fa-tags mr-2"></i>LCA - Types de Textes Reglementaires</h1>
  </div>
</section>
<section class="content"><div class="container-fluid">

<?php if ($msg): ?>
<script>document.addEventListener('DOMContentLoaded',()=>Swal.fire({
  icon:'<?php echo $msgType;?>',title:'<?php echo addslashes(htmlspecialchars($msg));?>',
  timer:3000,timerProgressBar:true,confirmButtonColor:'#03224c'}));</script>
<?php endif; ?>

<!-- KPIs -->
<div class="row mb-4">
  <div class="col-md-3 mb-2">
    <div class="kpi" style="background:linear-gradient(135deg,#03224c,#1e4a8e);">
      <div class="val"><?php echo $totalTypes;?></div>
      <div class="lbl">Types definis</div>
    </div>
  </div>
  <div class="col-md-3 mb-2">
    <div class="kpi" style="background:linear-gradient(135deg,#28a745,#1e7e34);">
      <div class="val"><?php echo $totalUtilises;?></div>
      <div class="lbl">Types utilises</div>
    </div>
  </div>
  <div class="col-md-3 mb-2">
    <div class="kpi" style="background:linear-gradient(135deg,#fd7e14,#e55a00);">
      <div class="val"><?php echo $totalSansType;?></div>
      <div class="lbl">Textes sans type</div>
    </div>
  </div>
  <div class="col-md-3 mb-2">
    <div class="kpi" style="background:linear-gradient(135deg,#6f42c1,#5a2d91);">
      <div class="val"><?php echo $totalTextes;?></div>
      <div class="lbl">Textes total</div>
    </div>
  </div>
</div>

<!-- Toolbar -->
<div class="d-flex align-items-center justify-content-between mb-3 flex-wrap" style="gap:10px;">
  <form method="GET" class="d-flex" style="gap:8px;">
    <div class="input-group" style="width:320px;">
      <div class="input-group-prepend">
        <span class="input-group-text" style="background:var(--anac);color:#fff;border:none;border-radius:8px 0 0 8px;">
          <i class="fas fa-search"></i>
        </span>
      </div>
      <input name="q" value="<?php echo htmlspecialchars($search);?>"
             placeholder="Rechercher un type..."
             class="form-control" style="border-radius:0 8px 8px 0;border-left:none;"
             oninput="this.form.submit()">
    </div>
    <?php if ($search): ?>
    <a href="lca_types.php" class="btn btn-outline-secondary btn-sm d-flex align-items-center">
      <i class="fas fa-times mr-1"></i>Effacer
    </a>
    <?php endif; ?>
  </form>
  <button class="btn font-weight-bold" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;border-radius:8px;padding:10px 22px;"
          data-toggle="modal" data-target="#modalType">
    <i class="fas fa-plus mr-1"></i>Nouveau type
  </button>
</div>

<!-- Tableau -->
<div class="card card-t">
  <div class="hdr-t d-flex justify-content-between align-items-center">
    <h5 class="mb-0"><i class="fas fa-list mr-2"></i>Types de textes
      <span style="background:rgba(255,255,255,.2);border-radius:20px;padding:2px 12px;font-size:14px;margin-left:8px;">
        <?php echo count($types);?>
      </span>
    </h5>
    <?php if ($search): ?>
    <span class="badge badge-warning" style="font-size:12px;">Filtre actif: "<?php echo htmlspecialchars($search);?>"</span>
    <?php endif; ?>
  </div>
  <div class="card-body p-0">
    <table class="table tbl-t mb-0">
      <thead>
        <tr>
          <th width="60"># ID</th>
          <th>Libelle du type</th>
          <th class="text-center" width="200">Utilisation</th>
          <th width="150">Date saisie</th>
          <th class="text-center" width="130">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php if (empty($types)): ?>
        <tr><td colspan="5" class="text-center py-5 text-muted">
          <i class="fas fa-inbox fa-3x d-block mb-2"></i>
          <?php echo $search ? 'Aucun type correspond a "'.$search.'"' : 'Aucun type defini.'; ?>
        </td></tr>
      <?php else: foreach ($types as $t):
        $pct = $totalTextes > 0 ? round(($t['nb_use']/$totalTextes)*100,0) : 0;
      ?>
        <tr>
          <td class="font-weight-bold" style="color:var(--anac);">#<?php echo $t['id'];?></td>
          <td>
            <span style="font-size:15px;font-weight:600;"><?php echo htmlspecialchars($t['libelle']);?></span>
          </td>
          <td>
            <div class="d-flex align-items-center" style="gap:8px;">
              <div style="flex:1;">
                <div class="d-flex justify-content-between" style="font-size:12px;">
                  <span class="font-weight-600"><?php echo $t['nb_use'];?> texte<?php echo $t['nb_use']!=1?'s':'';?></span>
                  <span class="text-muted"><?php echo $pct;?>%</span>
                </div>
                <div class="bar-mini">
                  <div class="bar-mini-fill" style="width:<?php echo $pct;?>%;"></div>
                </div>
              </div>
            </div>
          </td>
          <td class="text-muted" style="font-size:12px;"><?php echo $t['datesaizi'] ? htmlspecialchars($t['datesaizi']) : '-'; ?></td>
          <td class="text-center">
            <button class="btn btn-sm btn-warning"
                    onclick="editType(<?php echo $t['id'];?>,'<?php echo addslashes(htmlspecialchars($t['libelle']));?>')"
                    title="Modifier">
              <i class="fas fa-edit"></i>
            </button>
            <button class="btn btn-sm btn-danger ml-1"
                    onclick="deleteType(<?php echo $t['id'];?>,'<?php echo addslashes(htmlspecialchars($t['libelle']));?>',<?php echo $t['nb_use'];?>)"
                    title="<?php echo $t['nb_use']>0?'Utilise - suppression impossible':'Supprimer';?>"
                    <?php echo $t['nb_use']>0?'disabled':'';?>>
              <i class="fas fa-trash"></i>
            </button>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
</div></section>

<!-- Modale ajout/edition -->
<div class="modal fade" id="modalType" tabindex="-1">
  <div class="modal-dialog"><div class="modal-content" style="border-radius:14px;overflow:hidden;">
    <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
      <h6 class="modal-title"><i class="fas fa-tag mr-1"></i><span id="typeModalTitle">Nouveau type</span></h6>
      <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
    </div>
    <div class="modal-body">
      <form method="POST" action="create_lca_type.php" id="formType">
        <input type="hidden" name="csrf_token" value="<?php echo $csrf;?>">
        <input type="hidden" name="id" id="typeId" value="">
        <div class="form-group">
          <label class="font-weight-bold">Libelle du type <span class="text-danger">*</span></label>
          <input type="text" name="libelle" id="typeLibelle" class="form-control" required
                 maxlength="150" placeholder="Ex: Note de service">
          <small class="text-muted">Le libelle doit etre unique.</small>
        </div>
        <div class="text-right mt-3">
          <button type="button" class="btn btn-secondary mr-2" data-dismiss="modal">Annuler</button>
          <button type="submit" class="btn" style="background:#03224c;color:#fff;border-radius:8px;padding:8px 22px;">
            <i class="fas fa-save mr-1"></i>Enregistrer
          </button>
        </div>
      </form>
    </div>
  </div></div>
</div>

<?php include("pied.php"); ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
function editType(id, lib) {
  $('#typeId').val(id);
  $('#typeLibelle').val(lib);
  $('#typeModalTitle').text('Modifier le type');
  $('#modalType').modal('show');
}
$('#modalType').on('hidden.bs.modal', function(){
  $('#typeId').val(''); $('#typeLibelle').val('');
  $('#typeModalTitle').text('Nouveau type');
});
function deleteType(id, lib, nb) {
  if (nb > 0) {
    Swal.fire({icon:'warning',title:'Suppression impossible',
      html:'Ce type est utilise par <strong>'+nb+'</strong> texte(s). Modifiez d\'abord ces textes.',
      confirmButtonColor:'#03224c'});
    return;
  }
  Swal.fire({title:'Supprimer "'+lib+'" ?',icon:'warning',showCancelButton:true,
    confirmButtonColor:'#dc3545',cancelButtonColor:'#6c757d',
    confirmButtonText:'Oui, supprimer',cancelButtonText:'Annuler'
  }).then(r=>{
    if (!r.isConfirmed) return;
    $.post('delete_lca_type.php',{id:id,csrf_token:'<?php echo $csrf;?>'},function(d){
      if (d.success)
        Swal.fire({icon:'success',title:'Supprime',timer:1500,timerProgressBar:true,confirmButtonColor:'#03224c'})
          .then(()=>location.reload());
      else Swal.fire({icon:'error',title:'Erreur',text:d.message,confirmButtonColor:'#dc3545'});
    },'json');
  });
}
</script>
</body></html>