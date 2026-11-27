<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

$userProfile = $_SESSION['profil'] ?? '';
$codeserv    = $_SESSION['codeserv'] ?? '';
$numat       = $_SESSION['numat']    ?? '';
$codedirec   = $_SESSION['codedirec'] ?? '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8 || $codedirec == 10);

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

// Stats basiques
$stTotal   = (int)$pdo->query("SELECT COUNT(*) FROM lca_textes")->fetchColumn();
$stSource  = $pdo->query("SELECT source, COUNT(*) AS n FROM lca_textes WHERE source IS NOT NULL GROUP BY source ORDER BY n DESC")->fetchAll(PDO::FETCH_ASSOC);
$stExig    = (int)$pdo->query("SELECT COUNT(*) FROM lca_evaluation WHERE numero_article IS NOT NULL AND numero_article != ''")->fetchColumn();
$stNbPAC   = (int)$pdo->query("SELECT COUNT(*) FROM lca_evaluation WHERE idpac_genere IS NOT NULL")->fetchColumn();
$stNC      = (int)$pdo->query("SELECT COUNT(*) FROM lca_evaluation WHERE evaluation='Non conforme'")->fetchColumn();
$stConf    = (int)$pdo->query("SELECT COUNT(*) FROM lca_evaluation WHERE evaluation='Conforme'")->fetchColumn();

// Pagination
$limit  = 15;
$page   = max(1,(int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;
$search = trim($_GET['q'] ?? '');

// Types pour la modale
$types_stmt = $pdo->query("SELECT id, libelle FROM lca_type_texte ORDER BY libelle");
$types = $types_stmt->fetchAll(PDO::FETCH_ASSOC);

// Requête principale
$where  = $search ? "WHERE (t.reference LIKE :s OR t.titre LIKE :s OR tt.libelle LIKE :s)" : '';
$params = $search ? [':s' => "%$search%"] : [];

// Filtres supplementaires
// Stats pour KPIs
$st_total = (int)$pdo->query("SELECT COUNT(*) FROM lca_textes")->fetchColumn();
$st_types = (int)$pdo->query("SELECT COUNT(DISTINCT type_id) FROM lca_textes WHERE type_id IS NOT NULL")->fetchColumn();
$st_exig  = (int)$pdo->query("SELECT COUNT(*) FROM lca_evaluation WHERE numero_article IS NOT NULL AND numero_article != ''")->fetchColumn();
$st_nc    = (int)$pdo->query("SELECT COUNT(*) FROM lca_evaluation WHERE evaluation='Non conforme'")->fetchColumn();

$fType   = (int)($_GET['ftype']   ?? 0);
$fSource = trim($_GET['fsource'] ?? '');

if ($fType)   { if ($where) $where .= " AND "; else $where = "WHERE ";
                $where .= "t.type_id = :fty"; $params[':fty'] = $fType; }
if ($fSource) { if ($where) $where .= " AND "; else $where = "WHERE ";
                $where .= "t.source = :fso"; $params[':fso'] = $fSource; }

// Recalculer total avec nouveaux filtres
$total_stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM lca_textes t
     LEFT JOIN lca_type_texte tt ON tt.id = t.type_id
     $where");
foreach ($params as $k=>$v) $total_stmt->bindValue($k,$v,PDO::PARAM_STR);
$total_stmt->execute();
$total       = (int)$total_stmt->fetchColumn();
$totalPages  = max(1,(int)ceil($total/$limit));

$sql_stmt = $pdo->prepare(
    "SELECT t.*, tt.libelle AS type_libelle,
            (SELECT COUNT(*) FROM lca_evaluation e
             WHERE e.texte_id = t.id
             AND e.numero_article IS NOT NULL AND e.numero_article != ''
            ) AS nb_exigences
     FROM lca_textes t
     LEFT JOIN lca_type_texte tt ON tt.id = t.type_id
     $where
     ORDER BY t.id DESC
     LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) $sql_stmt->bindValue($k, $v, PDO::PARAM_STR);
$sql_stmt->bindValue(':lim', $limit,  PDO::PARAM_INT);
$sql_stmt->bindValue(':off', $offset, PDO::PARAM_INT);
$sql_stmt->execute();
$textes = $sql_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<?php include("menu.php"); ?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
:root{--anac:#03224c;--anac2:#1e4a8e;--gold:#c9a227;}
.card-lca{border:none;border-radius:14px;box-shadow:0 6px 24px rgba(0,0,0,.08);overflow:hidden;}
.card-header-lca{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;padding:20px 24px;}
.badge-source{border-radius:20px;padding:4px 12px;font-size:11px;font-weight:700;letter-spacing:.4px;}
.badge-nationale{background:#d4edda;color:#155724;}
.badge-internationale{background:#cce5ff;color:#004085;}
.badge-sous_régionale{background:#fff3cd;color:#856404;}
.badge-locale{background:#f8d7da;color:#721c24;}
.badge-autres{background:#e2e3e5;color:#383d41;}
.badge-nc{background:#dc3545;color:#fff;border-radius:6px;padding:2px 8px;font-size:11px;}
.tbl-lca thead th{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;border:none;padding:13px 10px;font-size:12.5px;}
.tbl-lca tbody tr:hover{background:#f0f4ff;transition:.15s;}
.num-exig{background:var(--anac);color:#fff;border-radius:20px;padding:3px 10px;font-size:12px;font-weight:700;}
.num-exig.zero{background:#adb5bd;}
.btn-add-lca{background:linear-gradient(135deg,var(--anac),var(--anac2));color:#fff;border:none;border-radius:8px;
             padding:10px 22px;font-weight:600;transition:all .2s;}
.btn-add-lca:hover{opacity:.88;color:#fff;transform:translateY(-2px);}
.search-box{border:1.5px solid #dee2e6;border-radius:8px;padding:8px 14px;font-size:14px;width:280px;}
.search-box:focus{border-color:var(--anac);outline:none;box-shadow:0 0 0 3px rgba(3,34,76,.1);}
</style>

</div></aside>
<div class="content-wrapper">
<section class="content-header">
  <div class="container-fluid">
    <div class="row align-items-center">
      <div class="col">
        <h1 style="color:var(--anac);font-weight:700">
          <i class="fas fa-balance-scale mr-2"></i>LCA - Liste des Textes Réglementaires
        </h1>
      </div>
    </div>
  </div>
</section>
<section class="content">
<div class="container-fluid">

  <!-- KPIs -->
<div class="row mb-3">
  <?php $kpisDef=[
    ['val'=>$st_total,'lbl'=>'Textes enregistres','ico'=>'fa-file-alt','g1'=>'#03224c','g2'=>'#1e4a8e'],
    ['val'=>$st_types,'lbl'=>'Types utilises','ico'=>'fa-tags','g1'=>'#6f42c1','g2'=>'#5a2d91'],
    ['val'=>$st_exig,'lbl'=>'Exigences identifiees','ico'=>'fa-list-check','g1'=>'#28a745','g2'=>'#1e7e34'],
    ['val'=>$st_nc,'lbl'=>'Non conformites','ico'=>'fa-times-circle','g1'=>'#dc3545','g2'=>'#c82333'],
  ]; foreach ($kpisDef as $k): ?>
  <div class="col-md-3 col-sm-6 mb-2">
    <div style="background:linear-gradient(135deg,<?php echo $k['g1'];?>,<?php echo $k['g2'];?>);color:#fff;
                border-radius:12px;padding:16px;text-align:center;transition:.2s;cursor:default;"
         onmouseover="this.style.transform='translateY(-3px)'" onmouseout="this.style.transform=''">
      <i class="fas <?php echo $k['ico'];?> fa-2x mb-1"></i>
      <div style="font-size:26px;font-weight:800;"><?php echo $k['val'];?></div>
      <div style="font-size:12px;font-weight:600;opacity:.9;"><?php echo $k['lbl'];?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<?php if (isset($_GET['msg'])): ?>
  <script>
  document.addEventListener('DOMContentLoaded',()=>{
    Swal.fire({icon:'<?php echo $_GET['type']??'info';?>',
      title:'<?php echo htmlspecialchars($_GET['msg']);?>',
      timer:3000,timerProgressBar:true,confirmButtonColor:'#03224c'});
  });
  </script>
  <?php endif; ?>

  <!-- Stats -->
  <div class="row mb-4">
    <?php $kStats=[
      ['v'=>$stTotal,'l'=>'Textes enregistres','g'=>'#03224c,#1e4a8e','i'=>'fa-file-alt'],
      ['v'=>$stExig,'l'=>'Exigences identifiees','g'=>'#6f42c1,#5a2d91','i'=>'fa-list-ol'],
      ['v'=>$stConf,'l'=>'Evaluations conformes','g'=>'#28a745,#1e7e34','i'=>'fa-check-circle'],
      ['v'=>$stNC,'l'=>'Non conformites','g'=>'#dc3545,#c82333','i'=>'fa-times-circle'],
      ['v'=>$stNbPAC,'l'=>'PAC auto-generes','g'=>'#fd7e14,#e55a00','i'=>'fa-robot'],
    ]; foreach ($kStats as $ks): ?>
    <div class="col mb-2">
      <div style="background:linear-gradient(135deg,<?php echo $ks['g'];?>);color:#fff;border-radius:12px;padding:16px;text-align:center;box-shadow:0 4px 16px rgba(0,0,0,.1);transition:.2s;"
           onmouseover="this.style.transform='translateY(-3px)'" onmouseout="this.style.transform=''">
        <i class="fas <?php echo $ks['i'];?> fa-2x mb-1"></i>
        <div style="font-size:26px;font-weight:800;"><?php echo $ks['v'];?></div>
        <div style="font-size:12px;font-weight:600;opacity:.9;"><?php echo $ks['l'];?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Toolbar + filtres dynamiques -->
  <form method="GET" id="filterForm" class="mb-3">
    <div class="card" style="border:none;border-radius:12px;box-shadow:0 4px 16px rgba(0,0,0,.07);">
      <div class="card-body p-3">
        <div class="row align-items-end" style="gap:0;">
          <div class="col-md-4">
            <label class="small font-weight-bold" style="color:#03224c;">Recherche libre</label>
            <div class="input-group">
              <div class="input-group-prepend">
                <span class="input-group-text" style="background:var(--anac);color:#fff;border:none;border-radius:8px 0 0 8px;"><i class="fas fa-search"></i></span>
              </div>
              <input name="q" value="<?php echo htmlspecialchars($search);?>"
                     placeholder="Reference, titre..."
                     class="form-control" style="border-radius:0 8px 8px 0;">
            </div>
          </div>
          <div class="col-md-3">
            <label class="small font-weight-bold" style="color:#03224c;">Type</label>
            <select name="ftype" class="form-control" onchange="this.form.submit()">
              <option value="">Tous les types</option>
              <?php foreach ($types as $ty): ?>
              <option value="<?php echo $ty['id'];?>" <?php echo $fType==$ty['id']?'selected':'';?>>
                <?php echo htmlspecialchars($ty['libelle']);?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2">
            <label class="small font-weight-bold" style="color:#03224c;">Source</label>
            <select name="fsource" class="form-control" onchange="this.form.submit()">
              <option value="">Toutes</option>
              <?php foreach (['Internationale','Sous_regionale','Nationale','Locale','Autres'] as $s): ?>
              <option <?php echo $fSource===$s?'selected':'';?>><?php echo $s;?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3 d-flex" style="gap:8px;">
            <button type="submit" class="btn btn-primary"><i class="fas fa-filter mr-1"></i>Filtrer</button>
            <?php if ($search||$fType||$fSource): ?>
            <a href="lca_textes.php" class="btn btn-outline-secondary"><i class="fas fa-undo mr-1"></i>Reset</a>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
            <button type="button" class="btn-add-lca ml-auto" data-toggle="modal" data-target="#modalAddTexte">
              <i class="fas fa-plus mr-1"></i>Nouveau
            </button>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </form>

  <!-- Tableau -->
  <div class="card card-lca">
    <div class="card-header-lca d-flex justify-content-between align-items-center">
      <h5 class="mb-0"><i class="fas fa-file-alt mr-2"></i>Textes réglementaires
        <span style="background:rgba(255,255,255,.2);border-radius:20px;padding:3px 12px;font-size:14px;margin-left:8px;">
          <?php echo $total;?> texte(s)
        </span>
      </h5>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table tbl-lca mb-0">
          <thead>
            <tr>
              <th style="width:55px;">N°</th>
              <th>Référence</th>
              <th>Date</th>
              <th>Titre</th>
              <th>Type</th>
              <th>Source</th>
              <th class="text-center">Art.</th>
              <th class="text-center">Exigences</th>
              <?php if ($isAdmin): ?><th class="text-center">Actions</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
          <?php if (empty($textes)): ?>
            <tr><td colspan="9" class="text-center py-5 text-muted">
              <i class="fas fa-inbox fa-3x d-block mb-2 text-muted"></i>
              Aucun texte enregistré.
              <?php if ($isAdmin): ?>Cliquez sur "Nouveau texte" pour commencer.<?php endif; ?>
            </td></tr>
          <?php else: ?>
            <?php $seq = $offset + 1; foreach ($textes as $t): ?>
            <?php
              $hasAll = !empty($t['reference']) && !empty($t['date_texte']) && !empty($t['titre']);
              $srcClass = 'badge-'.strtolower(str_replace(' ','_',$t['source'] ?? 'autres'));
            ?>
            <tr>
              <td class="text-center font-weight-bold" style="color:var(--anac);">
                <?php echo $hasAll ? $seq++ : '-'; ?>
              </td>
              <td><strong style="color:var(--anac);"><?php echo htmlspecialchars($t['reference']);?></strong></td>
              <td><?php echo $t['date_texte'] ? date('d/m/Y',strtotime($t['date_texte'])) : '-'; ?></td>
              <td style="max-width:360px;white-space:normal;word-break:break-word;line-height:1.4;">
                <?php echo htmlspecialchars($t['titre']); ?>
              </td>
              <td><span class="badge badge-secondary" style="font-size:11px;"><?php echo htmlspecialchars($t['type_libelle'] ?? '-');?></span></td>
              <td><span class="badge-source <?php echo $srcClass;?>"><?php echo htmlspecialchars($t['source'] ?? '-');?></span></td>
              <td class="text-center"><?php echo (int)$t['nombre_articles'];?></td>
              <td class="text-center">
                <span class="num-exig <?php echo $t['nb_exigences']>0?'':'zero';?>">
                  <?php echo (int)$t['nb_exigences'];?>
                </span>
              </td>
              <?php if ($isAdmin): ?>
              <td class="text-center">
                <button class="btn btn-sm btn-warning" onclick="editTexte(<?php echo $t['id'];?>)" title="Modifier">
                  <i class="fas fa-edit"></i>
                </button>
                <button class="btn btn-sm btn-danger ml-1" onclick="deleteTexte(<?php echo $t['id'];?>,'<?php echo addslashes($t['reference']);?>')" title="Supprimer">
                  <i class="fas fa-trash"></i>
                </button>
              </td>
              <?php endif; ?>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php if ($totalPages > 1): ?>
    <div class="card-footer d-flex justify-content-center">
      <nav><ul class="pagination pagination-sm mb-0">
        <?php for ($p=1;$p<=$totalPages;$p++): ?>
        <li class="page-item <?php echo $p==$page?'active':'';?>">
          <a class="page-link" href="?page=<?php echo $p;?>&q=<?php echo urlencode($search);?>"><?php echo $p;?></a>
        </li>
        <?php endfor; ?>
      </ul></nav>
    </div>
    <?php endif; ?>
  </div>

</div>
</section>

<!-- ════ MODALE AJOUT / EDITION TEXTE ════ -->
<div class="modal fade" id="modalAddTexte" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="border-radius:14px;overflow:hidden;">
      <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
        <h5 class="modal-title"><i class="fas fa-file-alt mr-2"></i><span id="modalTexteTitle">Nouveau texte réglementaire</span></h5>
        <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <form id="formTexte" method="POST" action="create_lca_texte.php">
          <input type="hidden" name="csrf_token" value="<?php echo $csrf;?>">
          <input type="hidden" name="id" id="ftId" value="">

          <div class="row">
            <div class="col-md-6">
              <div class="form-group">
                <label class="font-weight-bold text-primary">Référence <span class="text-danger">*</span></label>
                <input type="text" name="reference" id="ftRef" class="form-control" required maxlength="150"
                       placeholder="Ex: ANAC-2024-001">
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-group">
                <label class="font-weight-bold text-primary">Date du texte <span class="text-danger">*</span></label>
                <input type="date" name="date_texte" id="ftDate" class="form-control" required>
              </div>
            </div>
          </div>

          <div class="form-group">
            <label class="font-weight-bold text-primary">Titre <span class="text-danger">*</span></label>
            <textarea name="titre" id="ftTitre" class="form-control" rows="2" required maxlength="500"
                      placeholder="Titre complet du texte réglementaire..."></textarea>
          </div>

          <div class="row">
            <div class="col-md-5">
              <div class="form-group">
                <label class="font-weight-bold text-primary">Type <span class="text-danger">*</span></label>
                <div class="input-group">
                  <select name="type_id" id="ftType" class="form-control" required>
                    <option value="">Sélectionner...</option>
                    <?php foreach ($types as $ty): ?>
                    <option value="<?php echo $ty['id'];?>"><?php echo htmlspecialchars($ty['libelle']);?></option>
                    <?php endforeach; ?>
                  </select>
                  <div class="input-group-append">
                    <button type="button" class="btn btn-success" onclick="openAddType()" title="Ajouter un nouveau type">
                      <i class="fas fa-plus"></i>
                    </button>
                  </div>
                </div>
              </div>
            </div>
            <div class="col-md-4">
              <div class="form-group">
                <label class="font-weight-bold text-primary">Source <span class="text-danger">*</span></label>
                <select name="source" id="ftSource" class="form-control" required>
                  <option value="">Sélectionner...</option>
                  <?php foreach (['Internationale','Sous_régionale','Nationale','Locale','Autres'] as $s): ?>
                  <option value="<?php echo $s;?>"><?php echo $s;?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="col-md-3">
              <div class="form-group">
                <label class="font-weight-bold text-primary">Nombre d'articles</label>
                <input type="number" name="nombre_articles" id="ftArticles" class="form-control" min="0" value="0">
              </div>
            </div>
          </div>

          <div class="form-group">
            <label class="text-muted" style="font-size:13px;">
              <i class="fas fa-info-circle mr-1"></i>
              Le champ <strong>Nombre d'exigences identifiées</strong> est calculé automatiquement
              à partir des évaluations saisies pour ce texte.
            </label>
          </div>

          <div class="text-right mt-3">
            <button type="button" class="btn btn-secondary mr-2" data-dismiss="modal">Annuler</button>
            <button type="submit" class="btn" style="background:#03224c;color:#fff;border-radius:8px;padding:8px 24px;">
              <i class="fas fa-save mr-1"></i>Enregistrer
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Sous-modale ajout de type -->
<div class="modal fade" id="modalAddType" tabindex="-1" style="z-index:1060;">
  <div class="modal-dialog modal-sm">
    <div class="modal-content" style="border-radius:12px;">
      <div class="modal-header" style="background:#03224c;color:#fff;">
        <h6 class="modal-title"><i class="fas fa-tag mr-1"></i>Nouveau type</h6>
        <button type="button" class="close" onclick="closeAddType()" style="color:#fff;"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <input type="text" id="newTypeLibelle" class="form-control" placeholder="Ex: Note circulaire" maxlength="150">
        <small class="text-danger" id="errType" style="display:none;">Libellé obligatoire</small>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary btn-sm" onclick="closeAddType()">Annuler</button>
        <button class="btn btn-success btn-sm" onclick="saveNewType()"><i class="fas fa-save mr-1"></i>Ajouter</button>
      </div>
    </div>
  </div>
</div>

<?php include("pied.php"); ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
// ── Edit texte ───────────────────────────────────────────
function editTexte(id) {
  $.get('ajax_lca_get_texte.php', {id: id}, function(d) {
    if (!d.id) return;
    $('#ftId').val(d.id);
    $('#ftRef').val(d.reference);
    $('#ftDate').val(d.date_texte);
    $('#ftTitre').val(d.titre);
    $('#ftType').val(d.type_id);
    $('#ftSource').val(d.source);
    $('#ftArticles').val(d.nombre_articles);
    $('#modalTexteTitle').text('Modifier le texte');
    $('#modalAddTexte').modal('show');
  }, 'json');
}

// ── Delete texte ─────────────────────────────────────────
function deleteTexte(id, ref) {
  Swal.fire({
    title: 'Supprimer ce texte ?',
    html: 'Référence : <strong>' + ref + '</strong><br>Toutes les évaluations liées seront supprimées.',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#dc3545',
    cancelButtonColor: '#6c757d',
    confirmButtonText: 'Oui, supprimer',
    cancelButtonText: 'Annuler'
  }).then(r => {
    if (!r.isConfirmed) return;
    $.post('delete_lca_texte.php', {id: id, csrf_token: '<?php echo $csrf;?>'}, function(d) {
      if (d.success) {
        Swal.fire({icon:'success',title:'Supprimé',timer:1800,timerProgressBar:true,confirmButtonColor:'#03224c'})
          .then(()=>location.reload());
      } else {
        Swal.fire({icon:'error',title:'Erreur',text:d.message,confirmButtonColor:'#dc3545'});
      }
    }, 'json');
  });
}

// ── Reset modal on close ─────────────────────────────────
$('#modalAddTexte').on('hidden.bs.modal', function() {
  $('#ftId').val('');
  $('#formTexte')[0].reset();
  $('#modalTexteTitle').text('Nouveau texte réglementaire');
});

// ── Add type helpers ─────────────────────────────────────
function openAddType() {
  $('#newTypeLibelle').val('');
  $('#errType').hide();
  // Mask main modal backdrop, show sub-modal
  $('#modalAddType').css('z-index',1060).modal('show');
}
function closeAddType() { $('#modalAddType').modal('hide'); }

function saveNewType() {
  const lib = $('#newTypeLibelle').val().trim();
  if (!lib) { $('#errType').show(); return; }
  $.post('ajax_lca_add_type.php',
    {libelle: lib, csrf_token: '<?php echo $csrf;?>'},
    function(d) {
      if (d.success) {
        // Ajouter à la liste déroulante et sélectionner
        const opt = $('<option>').val(d.id).text(d.libelle);
        $('#ftType').append(opt).val(d.id);
        closeAddType();
        Swal.fire({icon:'success',title:'Type ajouté',timer:1500,timerProgressBar:true,showConfirmButton:false});
      } else {
        Swal.fire({icon:'error',title:'Erreur',text:d.message,confirmButtonColor:'#dc3545'});
      }
    }, 'json');
}
</script>
</body></html>