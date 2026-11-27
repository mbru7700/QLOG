<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil, le codeserv et le numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdminOrServ8 = ($userProfile === 'Administrateur' || $codeserv == 8);

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Filtrage dynamique
$filterNatureDoc = isset($_GET['filterNatureDoc']) ? $_GET['filterNatureDoc'] : '';
$filterdocnature = isset($_GET['filterdocnature']) ? $_GET['filterdocnature'] : '';

// Récupérer la liste des natures de document pour le filtre
$natureDocsList = $pdo->query("SELECT DISTINCT `naturedoc` FROM `nature_document_smq` ORDER BY `naturedoc` ASC")->fetchAll(PDO::FETCH_ASSOC);

// Requête SQL avec pagination et filtrage
$sql = "
    SELECT nature_document_smq.idnaturedoc, nature_document_smq.naturedoc, nature_document_smq.docnature, nature_document_smq.datesaizi, personnel_anac.nomag, personnel_anac.prenag, personnel_anac.numat
    FROM `nature_document_smq`
    LEFT JOIN personnel_anac ON personnel_anac.numat = nature_document_smq.numat
    WHERE 1=1
";

if (!empty($filterNatureDoc)) {
    $sql .= " AND nature_document_smq.naturedoc = :filterNatureDoc";
}

if (!empty($filterdocnature)) {
    $sql .= " AND nature_document_smq.docnature LIKE :filterdocnature";
}

$sql .= " ORDER BY nature_document_smq.idnaturedoc DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);

if (!empty($filterNatureDoc)) {
    $stmt->bindValue(':filterNatureDoc', $filterNatureDoc, PDO::PARAM_STR);
}

if (!empty($filterdocnature)) {
    $stmt->bindValue(':filterdocnature', '%' . $filterdocnature . '%', PDO::PARAM_STR);
}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$natureDocs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$countSql = "
    SELECT COUNT(*)
    FROM `nature_document_smq`
    LEFT JOIN personnel_anac ON personnel_anac.numat = nature_document_smq.numat
    WHERE 1=1
";

if (!empty($filterNatureDoc)) {
    $countSql .= " AND nature_document_smq.naturedoc = :filterNatureDoc";
}

if (!empty($filterdocnature)) {
    $countSql .= " AND nature_document_smq.docnature LIKE :filterdocnature";
}

$countStmt = $pdo->prepare($countSql);

if (!empty($filterNatureDoc)) {
    $countStmt->bindValue(':filterNatureDoc', $filterNatureDoc, PDO::PARAM_STR);
}

if (!empty($filterdocnature)) {
    $countStmt->bindValue(':filterdocnature', '%' . $filterdocnature . '%', PDO::PARAM_STR);
}

$countStmt->execute();
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);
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
                            <center><strong><b>GESTION DES NATURES DE DOCUMENTS</b></strong></center>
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
                    <?php if ($isAdminOrServ8): ?>
                        <button type="button" class="btn btn-success" data-toggle="modal" data-target="#addModal">
                            <i class="fas fa-plus"></i> Ajouter une nature de document
                        </button>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <!-- Filtres dynamiques -->
                    <form id="filterForm" method="GET" action="Nature_document.php">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Nature du document:</label>
                                    <select name="filterNatureDoc" class="form-control select2" onchange="this.form.submit()">
                                        <option value="">Toutes les natures</option>
                                        <?php foreach ($natureDocsList as $natureDoc): ?>
                                            <option value="<?php echo htmlspecialchars($natureDoc['naturedoc']); ?>" <?php echo ($filterNatureDoc === $natureDoc['naturedoc']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($natureDoc['naturedoc']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Code Nature:</label>
                                    <input type="text" name="filterdocnature" class="form-control" value="<?php echo htmlspecialchars($filterdocnature); ?>" placeholder="Rechercher par document...">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group" style="margin-top: 32px;">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search"></i> Rechercher
                                    </button>
                                    <a href="Nature_document.php" class="btn btn-secondary">
                                        <i class="fas fa-undo"></i> Réinitialiser
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- Nombre total de natures de documents -->
                    <div class="mt-3 mb-3">
                        <strong>Nombre total de natures de documents :</strong>
                        <span class="badge badge-primary" style="font-size: 14px;"><?php echo $totalRecords; ?></span>
                    </div>

                    <!-- Tableau des natures de documents -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>ID</th>
                                    <th>Agent opération</th>
                                    <th>Nature du document</th>
                                    <th>Code Nature</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($natureDocs)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">
                                            <i class="fas fa-file-alt fa-2x mb-2"></i><br>
                                            Aucune nature de document trouvée.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($natureDocs as $natureDoc): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($natureDoc['idnaturedoc']); ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($natureDoc['nomag'] . ' ' . $natureDoc['prenag']); ?></strong><br>
                                                <small class="text-muted"><?php echo htmlspecialchars($natureDoc['datesaizi']); ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars($natureDoc['naturedoc']); ?></td>
                                            <td><?php echo htmlspecialchars($natureDoc['docnature']); ?></td>
                                            <td>
                                                <?php if ($isAdminOrServ8): ?>
                                                    <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#editModal<?php echo $natureDoc['idnaturedoc']; ?>">
                                                        <i class="fas fa-edit"></i> Modifier
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-muted">Lecture seule</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>

                                        <!-- Edit Modal -->
                                        <div class="modal fade" id="editModal<?php echo $natureDoc['idnaturedoc']; ?>" tabindex="-1" role="dialog">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header" style="background-color: #03224c; color: white;">
                                                        <h5 class="modal-title">Modifier la nature de document</h5>
                                                        <button type="button" class="close" data-dismiss="modal" style="color: white;">
                                                            <span>&times;</span>
                                                        </button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <form id="editForm<?php echo $natureDoc['idnaturedoc']; ?>" method="POST" action="update_nature_document.php">
                                                            <input type="hidden" name="idnaturedoc" value="<?php echo $natureDoc['idnaturedoc']; ?>">
                                                            <div class="form-group">
                                                                <label>Nature du document:</label>
                                                                <input type="text" name="naturedoc" class="form-control" value="<?php echo htmlspecialchars($natureDoc['naturedoc']); ?>" required>
                                                            </div>
                                                            <div class="form-group">
                                                                <label>Code Nature:</label>
                                                                <input type="text" name="docnature" class="form-control" value="<?php echo htmlspecialchars($natureDoc['docnature']); ?>" required>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
                                                                <button type="submit" class="btn btn-primary">
                                                                    <i class="fas fa-save"></i> Enregistrer
                                                                </button>
                                                            </div>
                                                        </form>
                                                    </div>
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
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&filterNatureDoc=<?php echo urlencode($filterNatureDoc); ?>&filterdocnature=<?php echo urlencode($filterdocnature); ?>">
                                            <span>&laquo; Précédent</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>&filterNatureDoc=<?php echo urlencode($filterNatureDoc); ?>&filterdocnature=<?php echo urlencode($filterdocnature); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&filterNatureDoc=<?php echo urlencode($filterNatureDoc); ?>&filterdocnature=<?php echo urlencode($filterdocnature); ?>">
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

<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #03224c; color: white;">
                <h5 class="modal-title">Ajouter une nouvelle nature de document</h5>
                <button type="button" class="close" data-dismiss="modal" style="color: white;">
                    <span>&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="addForm" method="POST" action="create_nature_document.php">
                    <div class="form-group">
                        <label>Nature du document:</label>
                        <input type="text" name="naturedoc" class="form-control" required placeholder="Ex: Procédure">
                    </div>
                    <div class="form-group">
                        <label>Document:</label>
                        <input type="text" name="docnature" class="form-control" required placeholder="Ex: P">
                    </div>
                    <input type="hidden" name="numat" value="<?php echo $numat; ?>">
                    <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y') . ' à ' . date("H:i:s", strtotime('now -1 Hour')); ?>">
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
        $('.select2').select2({
            width: '100%'
        });
    });

    // Affichage des messages de succès/erreur
    <?php if (isset($_GET['success'])): ?>
        Swal.fire({
            icon: 'success',
            title: 'Succès',
            text: '<?php echo $_GET['success'] == 'add' ? "Nature de document ajoutée avec succès !" : "Nature de document modifiée avec succès !"; ?>',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>

    <?php if (isset($_GET['error'])): ?>
        <?php
        $message = "";
        switch ($_GET['error']) {
            case 'nature_doc_exists':
                $message = "Cette nature de document (nature et document) existe déjà. Veuillez en choisir une autre.";
                break;
            case 'database_error':
                $message = "Erreur de base de données. Veuillez réessayer.";
                break;
            default:
                $message = "Une erreur est survenue.";
        }
        ?>
        Swal.fire({
            icon: 'error',
            title: 'Erreur',
            text: '<?php echo $message; ?>',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>
</script>
