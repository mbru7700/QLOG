<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Vérifier les privilèges administrateur
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Filtrage dynamique
$filterChapitre = isset($_GET['filterChapitre']) ? $_GET['filterChapitre'] : '';
$filterSousChapitre = isset($_GET['filterSousChapitre']) ? $_GET['filterSousChapitre'] : '';
$filterTitre = isset($_GET['filterTitre']) ? $_GET['filterTitre'] : '';

// Requête SQL avec pagination et filtrage
$sql = "SELECT id_exigence, chapitre, sous_chapitre, titre_exigence
        FROM exigences_iso9001_2015
        WHERE 1=1";

// Application des filtres
if (!empty($filterChapitre)) {
    $sql .= " AND chapitre = :filterChapitre";
}
if (!empty($filterSousChapitre)) {
    $sql .= " AND sous_chapitre LIKE :filterSousChapitre";
}
if (!empty($filterTitre)) {
    $sql .= " AND titre_exigence LIKE :filterTitre";
}

$sql .= " ORDER BY CAST(SUBSTRING_INDEX(chapitre, '.', 1) AS UNSIGNED), 
                   CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(chapitre, '.', 2), '.', -1) AS UNSIGNED),
                   CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(chapitre, '.', 3), '.', -1) AS UNSIGNED),
                   sous_chapitre
          LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);

if (!empty($filterChapitre)) {
    $stmt->bindValue(':filterChapitre', $filterChapitre, PDO::PARAM_STR);
}
if (!empty($filterSousChapitre)) {
    $stmt->bindValue(':filterSousChapitre', "%$filterSousChapitre%", PDO::PARAM_STR);
}
if (!empty($filterTitre)) {
    $stmt->bindValue(':filterTitre', "%$filterTitre%", PDO::PARAM_STR);
}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();
$exigences = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$countSql = "SELECT COUNT(*) FROM exigences_iso9001_2015 WHERE 1=1";

if (!empty($filterChapitre)) {
    $countSql .= " AND chapitre = :filterChapitre";
}
if (!empty($filterSousChapitre)) {
    $countSql .= " AND sous_chapitre LIKE :filterSousChapitre";
}
if (!empty($filterTitre)) {
    $countSql .= " AND titre_exigence LIKE :filterTitre";
}

$countStmt = $pdo->prepare($countSql);

if (!empty($filterChapitre)) {
    $countStmt->bindValue(':filterChapitre', $filterChapitre, PDO::PARAM_STR);
}
if (!empty($filterSousChapitre)) {
    $countStmt->bindValue(':filterSousChapitre', "%$filterSousChapitre%", PDO::PARAM_STR);
}
if (!empty($filterTitre)) {
    $countStmt->bindValue(':filterTitre', "%$filterTitre%", PDO::PARAM_STR);
}

$countStmt->execute();
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Récupérer les listes pour les filtres
$chapitresList = $pdo->query("SELECT DISTINCT chapitre FROM exigences_iso9001_2015 ORDER BY chapitre ASC")->fetchAll(PDO::FETCH_ASSOC);
$sousChapitresList = $pdo->query("SELECT DISTINCT sous_chapitre FROM exigences_iso9001_2015 ORDER BY sous_chapitre ASC")->fetchAll(PDO::FETCH_ASSOC);
$titresList = $pdo->query("SELECT DISTINCT titre_exigence FROM exigences_iso9001_2015 ORDER BY titre_exigence ASC")->fetchAll(PDO::FETCH_ASSOC);
?>

<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
</div>
<!-- /.sidebar -->
</aside>

<!-- Content Wrapper -->
<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <center>
                                <strong>
                                    <b>SYSTÈMES DE MANAGEMENT DE LA QUALITÉ — EXIGENCES</b><br>
                                    <small style="font-size: 0.6em; color: #666;">NORME INTERNATIONALE ISO 9001:2015</small>
                                </strong>
                            </center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default">
                <div class="card-header d-flex justify-content-between align-items-center" style="background-color:#03224c;color:white">
                    <?php if ($isAdmin): ?>
                        <button type="button" class="btn btn-success" data-toggle="modal" data-target="#addModal">
                            <i class="fas fa-plus-circle"></i> Ajouter des exigences
                        </button>
                    <?php endif; ?>
                    <!-- Extraction Excel -->
                    <a target="_blank"
                       title="Extraction des exigences ISO 9001:2015"
                       onclick="return confirm('Êtes-vous sûr de vouloir extraire cette liste au format Excel ?');"
                       class="btn btn-outline-success extraction-btn"
                       href="extraction_exigences_iso.php">
                        <img src="login-form/images/logoexcle.png" alt="Excel" style="height: 20px; width: auto; margin-right: 5px;">
                        EXTRACTION EXCEL
                    </a>
                </div>

                <div class="card-body">
                    <!-- Filtres dynamiques -->
                    <form id="filterForm" method="GET" action="exigence_norme_iso.php">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Chapitre:</label>
                                    <select name="filterChapitre" class="form-control select2">
                                        <option value="">Tous les chapitres</option>
                                        <?php foreach ($chapitresList as $chapitre): ?>
                                            <option value="<?php echo htmlspecialchars($chapitre['chapitre']); ?>" <?php echo ($filterChapitre == $chapitre['chapitre']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($chapitre['chapitre']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Sous-chapitre:</label>
                                    <select name="filterSousChapitre" class="form-control select2">
                                        <option value="">Tous les sous-chapitres</option>
                                        <?php foreach ($sousChapitresList as $sousChapitre): ?>
                                            <option value="<?php echo htmlspecialchars($sousChapitre['sous_chapitre']); ?>" <?php echo ($filterSousChapitre == $sousChapitre['sous_chapitre']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($sousChapitre['sous_chapitre']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Titre de l'exigence:</label>
                                    <select name="filterTitre" class="form-control select2">
                                        <option value="">Tous les titres</option>
                                        <?php foreach ($titresList as $titre): ?>
                                            <option value="<?php echo htmlspecialchars($titre['titre_exigence']); ?>" <?php echo ($filterTitre == $titre['titre_exigence']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($titre['titre_exigence']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group" style="margin-top: 32px;">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search"></i> Rechercher
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-12">
                                <a href="exigence_norme_iso.php" class="btn btn-secondary">
                                    <i class="fas fa-undo"></i> Réinitialiser
                                </a>
                            </div>
                        </div>
                    </form>

                    <!-- Nombre total d'exigences -->
                    <div class="mt-3 mb-3">
                        <strong>Nombre total d'exigences ISO 9001:2015 :</strong>
                        <span class="badge badge-primary" style="font-size: 14px;"><?php echo $totalRecords; ?></span>
                    </div>

                    <!-- Tableau des exigences -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>ID</th>
                                    <th>Chapitre</th>
                                    <th>Sous-chapitre</th>
                                    <th>Titre de l'exigence</th>
                                    <?php if ($isAdmin): ?>
                                        <th>Actions</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($exigences)): ?>
                                    <tr>
                                        <td colspan="<?php echo $isAdmin ? '5' : '4'; ?>" class="text-center text-muted py-4">
                                            <i class="fas fa-file-alt fa-2x mb-2"></i><br>
                                            Aucune exigence ISO 9001:2015 trouvée.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($exigences as $exigence): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($exigence['id_exigence']); ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($exigence['chapitre']); ?></strong>
                                            </td>
                                            <td><?php echo htmlspecialchars($exigence['sous_chapitre']); ?></td>
                                            <td>
                                                <button type="button" class="btn btn-link p-0 text-left" data-toggle="modal" data-target="#detailModal<?php echo $exigence['id_exigence']; ?>" style="text-decoration: none; color: #03224c;">
                                                    <?php 
                                                    $titre = htmlspecialchars($exigence['titre_exigence']);
                                                    echo strlen($titre) > 100 ? substr($titre, 0, 100) . '...' : $titre;
                                                    ?>
                                                </button>
                                            </td>
                                            <?php if ($isAdmin): ?>
                                                <td>
                                                    <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#editModal<?php echo $exigence['id_exigence']; ?>">
                                                        <i class="fas fa-edit"></i> Modifier
                                                    </button>
                                                    <button type="button" class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $exigence['id_exigence']; ?>)">
                                                        <i class="fas fa-trash"></i> Supprimer
                                                    </button>
                                                </td>
                                            <?php endif; ?>
                                        </tr>

                                        <!-- Modal de détail -->
                                        <div class="modal fade" id="detailModal<?php echo $exigence['id_exigence']; ?>" tabindex="-1" role="dialog">
                                            <div class="modal-dialog modal-lg">
                                                <div class="modal-content">
                                                    <div class="modal-header" style="background-color: #03224c; color: white;">
                                                        <h5 class="modal-title">
                                                            <i class="fas fa-file-alt"></i> Détail de l'exigence ISO 9001:2015
                                                        </h5>
                                                        <button type="button" class="close" data-dismiss="modal" style="color: white;">
                                                            <span>&times;</span>
                                                        </button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="card mb-3">
                                                            <div class="card-header" style="background-color: #f8f9fa;">
                                                                <h6 class="mb-0"><i class="fas fa-info-circle"></i> Informations de l'exigence</h6>
                                                            </div>
                                                            <div class="card-body">
                                                                <div class="row">
                                                                    <div class="col-md-4">
                                                                        <strong>Chapitre:</strong><br>
                                                                        <span class="badge badge-primary" style="font-size: 16px;"><?php echo htmlspecialchars($exigence['chapitre']); ?></span>
                                                                    </div>
                                                                    <div class="col-md-4">
                                                                        <strong>Sous-chapitre:</strong><br>
                                                                        <span class="badge badge-secondary" style="font-size: 16px;"><?php echo htmlspecialchars($exigence['sous_chapitre']); ?></span>
                                                                    </div>
                                                                    <div class="col-md-4">
                                                                        <strong>ID Exigence:</strong><br>
                                                                        <span class="badge badge-info" style="font-size: 16px;">#<?php echo htmlspecialchars($exigence['id_exigence']); ?></span>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="card">
                                                            <div class="card-header" style="background-color: #f8f9fa;">
                                                                <h6 class="mb-0"><i class="fas fa-align-left"></i> Titre de l'exigence</h6>
                                                            </div>
                                                            <div class="card-body">
                                                                <p style="text-align: justify; line-height: 1.6; font-size: 16px;">
                                                                    <?php echo nl2br(htmlspecialchars($exigence['titre_exigence'])); ?>
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-dismiss="modal">
                                                            <i class="fas fa-times"></i> Fermer
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Modal de modification CORRIGÉ -->
                                        <div class="modal fade" id="editModal<?php echo $exigence['id_exigence']; ?>" tabindex="-1" role="dialog">
                                            <div class="modal-dialog modal-lg">
                                                <div class="modal-content">
                                                    <div class="modal-header" style="background-color: #03224c; color: white;">
                                                        <h5 class="modal-title">
                                                            <i class="fas fa-edit"></i> Modifier l'exigence
                                                        </h5>
                                                        <button type="button" class="close" data-dismiss="modal" style="color: white;">
                                                            <span>&times;</span>
                                                        </button>
                                                    </div>
                                                    <form id="editForm<?php echo $exigence['id_exigence']; ?>" method="POST" action="update_exigence_iso.php">
                                                        <div class="modal-body">
                                                            <input type="hidden" name="id_exigence" value="<?php echo $exigence['id_exigence']; ?>">
                                                            <div class="row">
                                                                <div class="col-md-4">
                                                                    <div class="form-group">
                                                                        <label>Chapitre <span class="text-danger">*</span></label>
                                                                        <input type="text" name="chapitre" class="form-control" value="<?php echo htmlspecialchars($exigence['chapitre']); ?>" required>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-4">
                                                                    <div class="form-group">
                                                                        <label>Sous-chapitre <span class="text-danger">*</span></label>
                                                                        <input type="text" name="sous_chapitre" class="form-control" value="<?php echo htmlspecialchars($exigence['sous_chapitre']); ?>" required>
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-4">
                                                                    <div class="form-group">
                                                                        <label>ID Exigence</label>
                                                                        <input type="text" class="form-control" value="#<?php echo htmlspecialchars($exigence['id_exigence']); ?>" readonly>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="form-group">
                                                                <label>Titre de l'exigence <span class="text-danger">*</span></label>
                                                                <textarea name="titre_exigence" class="form-control" rows="5" required><?php echo htmlspecialchars($exigence['titre_exigence']); ?></textarea>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">
                                                                <i class="fas fa-times"></i> Fermer
                                                            </button>
                                                            <button type="submit" class="btn btn-primary">
                                                                <i class="fas fa-save"></i> Enregistrer
                                                            </button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Page navigation">
                            <ul class="pagination justify-content-center">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&filterChapitre=<?php echo urlencode($filterChapitre); ?>&filterSousChapitre=<?php echo urlencode($filterSousChapitre); ?>&filterTitre=<?php echo urlencode($filterTitre); ?>">
                                            <span>&laquo; Précédent</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>&filterChapitre=<?php echo urlencode($filterChapitre); ?>&filterSousChapitre=<?php echo urlencode($filterSousChapitre); ?>&filterTitre=<?php echo urlencode($filterTitre); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&filterChapitre=<?php echo urlencode($filterChapitre); ?>&filterSousChapitre=<?php echo urlencode($filterSousChapitre); ?>&filterTitre=<?php echo urlencode($filterTitre); ?>">
                                            <span>Suivant &raquo;</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Modal d'ajout -->
<div class="modal fade" id="addModal" tabindex="-1" role="dialog" aria-labelledby="addModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #03224c; color: white;">
                <h5 class="modal-title" id="addModalLabel">
                    <i class="fas fa-plus-circle"></i> Ajouter de nouvelles exigences ISO 9001:2015
                </h5>
                <button type="button" class="close" data-dismiss="modal" style="color: white;" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="addForm" method="POST" action="create_exigence_iso.php">
                    <div class="card mb-3">
                        <div class="card-header" style="background-color: #f8f9fa;">
                            <h6 class="mb-0"><i class="fas fa-book"></i> Informations du chapitre</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Chapitre <span class="text-danger">*</span></label>
                                        <input type="text" name="chapitre" class="form-control" placeholder="Ex: 4, 5.1, 6.2, 7.1.3, etc." required>
                                        <small class="form-text text-muted">
                                            Saisissez le numéro du chapitre (ex: 4, 5.1, 6.2, 7.1.3, etc.)
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center" style="background-color: #f8f9fa;">
                            <h6 class="mb-0"><i class="fas fa-list"></i> Sous-chapitres et exigences</h6>
                            <button type="button" class="btn btn-success btn-sm" id="addRowBtn">
                                <i class="fas fa-plus"></i> Ajouter une ligne
                            </button>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-bordered" id="exigencesTable">
                                    <thead>
                                        <tr style="background-color: #e9ecef;">
                                            <th width="25%">Sous-chapitre <span class="text-danger">*</span></th>
                                            <th width="65%">Titre de l'exigence <span class="text-danger">*</span></th>
                                            <th width="10%">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="exigencesBody">
                                        <tr>
                                            <td>
                                                <input type="text" name="sous_chapitre[]" class="form-control" placeholder="Ex: 4.1, 5.1.1, 6.2.2, etc." required>
                                            </td>
                                            <td>
                                                <textarea name="titre_exigence[]" class="form-control" rows="2" placeholder="Saisissez le titre de l'exigence..." required></textarea>
                                            </td>
                                            <td>
                                                <button type="button" class="btn btn-danger btn-sm remove-row" disabled>
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <small class="form-text text-muted">
                                Vous pouvez ajouter plusieurs sous-chapitres pour le même chapitre. Chaque ligne représente une exigence spécifique.
                            </small>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times"></i> Fermer
                </button>
                <button type="button" class="btn btn-primary" onclick="submitAddForm()">
                    <i class="fas fa-save"></i> Enregistrer toutes les exigences
                </button>
            </div>
        </div>
    </div>
</div>

<?php include("pied.php"); ?>

<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- Select2 -->
<script src="plugins/select2/js/select2.full.min.js"></script>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
$(document).ready(function() {
    // Initialiser Select2
    $('.select2').select2({
        width: '100%',
        placeholder: "Sélectionnez...",
        allowClear: true
    });

    // Gestion des lignes dynamiques
    let rowCount = 1;
    
    // Ajouter une nouvelle ligne
    $('#addRowBtn').click(function() {
        rowCount++;
        const newRow = `
            <tr>
                <td>
                    <input type="text" name="sous_chapitre[]" class="form-control" placeholder="Ex: 4.1, 5.1.1, 6.2.2, etc." required>
                </td>
                <td>
                    <textarea name="titre_exigence[]" class="form-control" rows="2" placeholder="Saisissez le titre de l'exigence..." required></textarea>
                </td>
                <td>
                    <button type="button" class="btn btn-danger btn-sm remove-row">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `;
        $('#exigencesBody').append(newRow);
        
        // Activer le bouton de suppression sur toutes les lignes sauf la première
        updateRemoveButtons();
    });

    // Supprimer une ligne
    $(document).on('click', '.remove-row', function() {
        if ($('#exigencesBody tr').length > 1) {
            $(this).closest('tr').remove();
            updateRemoveButtons();
        }
    });

    function updateRemoveButtons() {
        const rows = $('#exigencesBody tr');
        rows.each(function(index) {
            const removeBtn = $(this).find('.remove-row');
            if (rows.length === 1) {
                removeBtn.prop('disabled', true);
            } else {
                removeBtn.prop('disabled', false);
            }
        });
    }

    // Affichage des messages de succès/erreur
    <?php if (isset($_GET['success'])): ?>
        Swal.fire({
            icon: 'success',
            title: 'Succès',
            text: 'Exigence<?php echo $_GET['success'] == 'add' ? "s ajoutées" : " modifiée"; ?> avec succès !',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>

    <?php if (isset($_GET['error'])): ?>
        let errorMessage = 'Une erreur est survenue !';
        <?php if ($_GET['error'] == 'duplicate'): ?>
            errorMessage = 'Cette combinaison chapitre + sous-chapitre existe déjà !';
        <?php elseif ($_GET['error'] == 'database_error'): ?>
            errorMessage = 'Erreur de base de données !';
        <?php elseif ($_GET['error'] == 'delete_error'): ?>
            errorMessage = 'Erreur lors de la suppression !';
        <?php endif; ?>
        
        Swal.fire({
            icon: 'error',
            title: 'Erreur',
            text: errorMessage,
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>
});

// Fonction pour soumettre le formulaire d'ajout
function submitAddForm() {
    const form = document.getElementById('addForm');
    const chapitre = form.chapitre.value.trim();
    const sousChapitres = form.querySelectorAll('input[name="sous_chapitre[]"]');
    const titres = form.querySelectorAll('textarea[name="titre_exigence[]"]');
    
    // Validation des champs
    let isValid = true;
    let errorMessage = '';
    
    if (!chapitre) {
        isValid = false;
        errorMessage = 'Le champ "Chapitre" est obligatoire.';
    }
    
    for (let i = 0; i < sousChapitres.length; i++) {
        if (!sousChapitres[i].value.trim() || !titres[i].value.trim()) {
            isValid = false;
            errorMessage = 'Tous les champs "Sous-chapitre" et "Titre de l\'exigence" doivent être remplis.';
            break;
        }
    }
    
    if (!isValid) {
        Swal.fire({
            icon: 'error',
            title: 'Erreur de validation',
            text: errorMessage,
            confirmButtonColor: '#03224c'
        });
        return;
    }
    
    Swal.fire({
        title: 'Confirmer l\'ajout ?',
        html: `Vous êtes sur le point d'ajouter <strong>${sousChapitres.length}</strong> exigence(s) pour le chapitre <strong>${chapitre}</strong>.`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#03224c',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Oui, ajouter !',
        cancelButtonText: 'Annuler'
    }).then((result) => {
        if (result.isConfirmed) {
            form.submit();
        }
    });
}

// Fonction pour confirmer la suppression
function confirmDelete(id) {
    Swal.fire({
        title: 'Confirmer la suppression ?',
        text: "Cette action est irréversible !",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#03224c',
        confirmButtonText: 'Oui, supprimer !',
        cancelButtonText: 'Annuler'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = 'delete_exigence_iso.php?id=' + id;
        }
    });
}
</script>