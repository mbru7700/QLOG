<?php
/**
 * activite_smq.php - CRUD du référentiel des activités du Planning SMQ
 * Réservé Admin / codeserv=8. Suppression bloquée si l'activité est déjà planifiée.
 * Sécurité OWASP : session, $isAdmin, PDO préparé, CSRF, htmlspecialchars.
 */
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

$userProfile = $_SESSION['profil']    ?? '';
$codeserv    = $_SESSION['codeserv']  ?? '';
$codedirec   = $_SESSION['codedirec'] ?? '';
$numat       = $_SESSION['numat']     ?? '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8);

// Accès réservé Admin
if (!$isAdmin) { header('Location: planning_activites_smq.php'); exit; }

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf_token'];

$msg=''; $msgType='';

// ── Traitement POST (create / update / delete) ──────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf'] ?? '')) {
        $msg='Jeton CSRF invalide.'; $msgType='error';
    } else {
        $op = $_POST['op'] ?? '';
        try {
            if ($op === 'create') {
                $lib=trim($_POST['libelle'] ?? ''); $code=trim($_POST['code_activite'] ?? '');
                if($lib===''||mb_strlen($lib)>255){ $msg='Libellé invalide.'; $msgType='error'; }
                else {
                    $c=$pdo->prepare("SELECT idactivite FROM activite_smq WHERE libelle=?"); $c->execute([$lib]);
                    if($c->fetch()){ $msg='Cette activité existe déjà.'; $msgType='error'; }
                    else {
                        $ins=$pdo->prepare("INSERT INTO activite_smq (libelle,code_activite,actif,numat,datesaizi) VALUES (?,?,1,?,?)");
                        $ins->execute([$lib,($code!==''?$code:null),$numat,date('d-m-Y H:i:s')]);
                        $msg='Activité ajoutée avec succès.'; $msgType='success';
                    }
                }
            }
            elseif ($op === 'update') {
                $id=(int)($_POST['idactivite'] ?? 0);
                $lib=trim($_POST['libelle'] ?? ''); $code=trim($_POST['code_activite'] ?? '');
                $actif=isset($_POST['actif'])?1:0;
                if($id<=0||$lib===''||mb_strlen($lib)>255){ $msg='Données invalides.'; $msgType='error'; }
                else {
                    $c=$pdo->prepare("SELECT idactivite FROM activite_smq WHERE libelle=? AND idactivite!=?"); $c->execute([$lib,$id]);
                    if($c->fetch()){ $msg='Ce libellé est déjà utilisé.'; $msgType='error'; }
                    else {
                        $up=$pdo->prepare("UPDATE activite_smq SET libelle=?,code_activite=?,actif=? WHERE idactivite=?");
                        $up->execute([$lib,($code!==''?$code:null),$actif,$id]);
                        $msg='Activité modifiée.'; $msgType='success';
                    }
                }
            }
            elseif ($op === 'delete') {
                $id=(int)($_POST['idactivite'] ?? 0);
                // Bloquer la suppression si déjà planifiée
                $chk=$pdo->prepare("SELECT COUNT(*) FROM planning_activite_smq WHERE idactivite=?"); $chk->execute([$id]);
                if((int)$chk->fetchColumn()>0){ $msg='Suppression impossible : cette activité est déjà utilisée dans une planification.'; $msgType='error'; }
                else {
                    $del=$pdo->prepare("DELETE FROM activite_smq WHERE idactivite=?"); $del->execute([$id]);
                    $msg='Activité supprimée.'; $msgType='success';
                }
            }
        } catch (Exception $e) { $msg='Erreur : '.$e->getMessage(); $msgType='error'; }
    }
}

// ── Liste des activités avec le nombre de planifications ────────────────
$activites = $pdo->query(
    "SELECT a.idactivite, a.libelle, a.code_activite, a.actif,
            (SELECT COUNT(*) FROM planning_activite_smq p WHERE p.idactivite=a.idactivite) AS nb_planif
     FROM activite_smq a ORDER BY a.idactivite DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<?php include("menu.php"); ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap4.min.css">
<style>
:root{--anac:#03224c;--anac2:#1e4a8e;}
.ac-head{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;border-radius:12px;padding:16px 22px;margin-bottom:14px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;}
.ac-head h3{margin:0;font-weight:700;font-size:18px;}
.ac-card{background:#fff;border-radius:12px;box-shadow:0 3px 14px rgba(0,0,0,.08);margin-bottom:14px;overflow:hidden;}
.ac-card-h{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;padding:10px 16px;font-weight:700;font-size:14px;}
table.dataTable thead th{background:var(--anac);color:#fff;}
.badge-actif{background:#28a745;color:#fff;border-radius:12px;padding:2px 10px;font-size:11px;font-weight:700;}
.badge-inactif{background:#95a5a6;color:#fff;border-radius:12px;padding:2px 10px;font-size:11px;font-weight:700;}
.badge-planif{background:#1e4a8e;color:#fff;border-radius:12px;padding:2px 10px;font-size:11px;font-weight:700;}
</style>
</div></aside>

<div class="content-wrapper">
<section class="content-header" style="padding:12px 15px 4px;">
  <div class="container-fluid">
    <div class="ac-head">
      <div>
        <h3><i class="fas fa-tags mr-2"></i>Référentiel des Activités SMQ</h3>
        <small style="opacity:.8;">Gestion des activités communes à tous les processus / services</small>
      </div>
      <div class="d-flex" style="gap:8px;">
        <a href="planning_activites_smq.php" class="btn btn-light btn-sm" style="color:#03224c;font-weight:600;"><i class="fas fa-arrow-left mr-1"></i>Retour planning</a>
        <button class="btn btn-warning btn-sm font-weight-bold" onclick="ouvrirAjout()"><i class="fas fa-plus mr-1"></i>Nouvelle activité</button>
      </div>
    </div>
  </div>
</section>

<section class="content" style="padding:0 15px 12px;">
<div class="container-fluid">
  <div class="ac-card">
    <div class="ac-card-h"><i class="fas fa-list mr-1"></i><?php echo count($activites);?> activité(s) au référentiel</div>
    <div style="padding:12px 16px;">
      <div class="table-responsive">
        <table id="tblActivites" class="table table-hover" style="width:100%;font-size:13px;">
          <thead><tr>
            <th style="width:60px;">#</th>
            <th>Libellé</th>
            <th style="width:120px;">Code</th>
            <th style="width:90px;">Statut</th>
            <th style="width:120px;">Planifications</th>
            <th style="width:120px;" class="text-center">Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach($activites as $a): ?>
            <tr>
              <td><?php echo (int)$a['idactivite'];?></td>
              <td style="font-weight:600;"><?php echo htmlspecialchars($a['libelle']);?></td>
              <td><?php echo $a['code_activite']?'<span class="badge-planif">'.htmlspecialchars($a['code_activite']).'</span>':'-';?></td>
              <td><?php echo $a['actif']?'<span class="badge-actif">Actif</span>':'<span class="badge-inactif">Inactif</span>';?></td>
              <td><?php echo (int)$a['nb_planif']>0?'<span class="badge-planif">'.(int)$a['nb_planif'].' planif.</span>':'<span class="text-muted">Aucune</span>';?></td>
              <td class="text-center">
                <button class="btn btn-sm btn-primary"
                        onclick='ouvrirEdit(<?php echo json_encode($a, JSON_HEX_APOS|JSON_HEX_QUOT);?>)'
                        title="Modifier"><i class="fas fa-edit"></i></button>
                <?php if((int)$a['nb_planif']===0): ?>
                <button class="btn btn-sm btn-danger"
                        onclick="confirmerSuppr(<?php echo (int)$a['idactivite'];?>,'<?php echo htmlspecialchars(addslashes($a['libelle']),ENT_QUOTES);?>')"
                        title="Supprimer"><i class="fas fa-trash"></i></button>
                <?php else: ?>
                <button class="btn btn-sm btn-secondary" disabled
                        title="Suppression impossible : déjà planifiée"><i class="fas fa-lock"></i></button>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
</section>
</div>

<!-- MODALE AJOUT / EDIT -->
<div class="modal fade" id="modalActivite" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content" style="border-radius:12px;">
      <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
        <h5 class="modal-title"><i class="fas fa-tag mr-2"></i><span id="modTitre">Nouvelle activité</span></h5>
        <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
      </div>
      <form method="POST">
        <div class="modal-body">
          <input type="hidden" name="csrf" value="<?php echo $csrf;?>">
          <input type="hidden" name="op" id="modOp" value="create">
          <input type="hidden" name="idactivite" id="modId" value="">
          <label class="small font-weight-bold">Libellé de l'activité <span class="text-danger">*</span></label>
          <input type="text" name="libelle" id="modLibelle" class="form-control mb-2" maxlength="255" required>
          <label class="small font-weight-bold">Code (optionnel)</label>
          <input type="text" name="code_activite" id="modCode" class="form-control mb-2" maxlength="20">
          <div id="modActifZone" style="display:none;">
            <label class="small font-weight-bold d-block">Statut</label>
            <label><input type="checkbox" name="actif" id="modActif" value="1" checked> Actif</label>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Annuler</button>
          <button type="submit" class="btn btn-success"><i class="fas fa-save mr-1"></i>Enregistrer</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Formulaire suppression caché -->
<form method="POST" id="formSuppr" style="display:none;">
  <input type="hidden" name="csrf" value="<?php echo $csrf;?>">
  <input type="hidden" name="op" value="delete">
  <input type="hidden" name="idactivite" id="supprId">
</form>

<?php include("pied.php"); ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap4.min.js"></script>
<script>
$(function(){
  $('#tblActivites').DataTable({
    language:{url:'https://cdn.datatables.net/plug-ins/1.13.6/i18n/fr-FR.json'},
    pageLength:25, order:[]
  });
  <?php if($msg): ?>
  Swal.fire({icon:'<?php echo $msgType;?>',title:'<?php echo $msgType==='success'?'Succès':'Attention';?>',text:<?php echo json_encode($msg);?>,confirmButtonColor:'#03224c'});
  <?php endif; ?>
});
function ouvrirAjout(){
  document.getElementById('modTitre').textContent='Nouvelle activité';
  document.getElementById('modOp').value='create';
  document.getElementById('modId').value='';
  document.getElementById('modLibelle').value='';
  document.getElementById('modCode').value='';
  document.getElementById('modActifZone').style.display='none';
  $('#modalActivite').modal('show');
}
function ouvrirEdit(a){
  document.getElementById('modTitre').textContent='Modifier l\'activité';
  document.getElementById('modOp').value='update';
  document.getElementById('modId').value=a.idactivite;
  document.getElementById('modLibelle').value=a.libelle||'';
  document.getElementById('modCode').value=a.code_activite||'';
  document.getElementById('modActifZone').style.display='';
  document.getElementById('modActif').checked=(a.actif==1);
  $('#modalActivite').modal('show');
}
function confirmerSuppr(id,lib){
  Swal.fire({
    title:'Supprimer cette activité ?',
    html:'<strong>'+lib+'</strong><br>Cette action est irréversible.',
    icon:'warning',showCancelButton:true,confirmButtonColor:'#dc3545',cancelButtonColor:'#6c757d',
    confirmButtonText:'Oui, supprimer',cancelButtonText:'Annuler'
  }).then(function(r){
    if(r.isConfirmed){ document.getElementById('supprId').value=id; document.getElementById('formSuppr').submit(); }
  });
}
</script>
</body></html>