<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil et le codeserv de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdminOrServ8 = ($userProfile === 'Administrateur' || $codeserv == 8);

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Filtrage dynamique
$filterLibDirec = isset($_GET['filterLibDirec']) ? $_GET['filterLibDirec'] : '';

// Récupérer la liste des directions pour le filtre
$directionsList = $pdo->query("SELECT DISTINCT `libdirec` FROM `direction_anac` ORDER BY `libdirec` ASC")->fetchAll(PDO::FETCH_ASSOC);

// Requête SQL avec pagination et filtrage
$sql = "
    SELECT `codedirec`, `libdirec`
    FROM `direction_anac`
    WHERE 1=1
";

if (!empty($filterLibDirec)) {
    $sql .= " AND `libdirec` = :filterLibDirec";
}

$sql .= " ORDER BY `codedirec` DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);

if (!empty($filterLibDirec)) {
    $stmt->bindValue(':filterLibDirec', $filterLibDirec, PDO::PARAM_STR);
}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$directions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$countSql = "SELECT COUNT(*) FROM `direction_anac` WHERE 1=1";

if (!empty($filterLibDirec)) {
    $countSql .= " AND `libdirec` = :filterLibDirec";
}

$countStmt = $pdo->prepare($countSql);

if (!empty($filterLibDirec)) {
    $countStmt->bindValue(':filterLibDirec', $filterLibDirec, PDO::PARAM_STR);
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
                            <center><strong><b>GESTION DES DIRECTIONS</b></strong></center>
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
                            <i class="fas fa-plus"></i> Ajouter une direction
                        </button>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <!-- Filtres dynamiques -->
                    <form id="filterForm" method="GET" action="direction.php">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Direction:</label>
                                    <select name="filterLibDirec" class="form-control select2" onchange="this.form.submit()">
                                        <option value="">Toutes les directions</option>
                                        <?php foreach ($directionsList as $direction): ?>
                                            <option value="<?php echo htmlspecialchars($direction['libdirec']); ?>" <?php echo ($filterLibDirec === $direction['libdirec']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($direction['libdirec']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group" style="margin-top: 32px;">
                                    <a href="direction.php" class="btn btn-secondary">
                                        <i class="fas fa-undo"></i> Réinitialiser
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- Nombre total de directions -->
                    <div class="mt-3 mb-3">
                        <strong>Nombre total de directions :</strong>
                        <span class="badge badge-primary" style="font-size: 14px;"><?php echo $totalRecords; ?></span>
                    </div>

                    <!-- Tableau des directions -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>Code</th>
                                    <th>Libellé</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($directions)): ?>
                                    <tr>
                                        <td colspan="3" class="text-center text-muted py-4">
                                            <i class="fas fa-box-open fa-2x mb-2"></i><br>
                                            Aucune direction trouvée.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($directions as $direction): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($direction['codedirec']); ?></td>
                                            <td><strong><?php echo htmlspecialchars($direction['libdirec']); ?></strong></td>
                                            <td>
                                                <?php if ($isAdminOrServ8): ?>
                                                    <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#editModal<?php echo $direction['codedirec']; ?>">
                                                        <i class="fas fa-edit"></i> Modifier
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-muted">Lecture seule</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>

                                        <!-- Edit Modal -->
                                        <div class="modal fade" id="editModal<?php echo $direction['codedirec']; ?>" tabindex="-1" role="dialog">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header" style="background-color: #03224c; color: white;">
                                                        <h5 class="modal-title">Modifier la direction</h5>
                                                        <button type="button" class="close" data-dismiss="modal" style="color: white;">
                                                            <span>&times;</span>
                                                        </button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <form id="editForm<?php echo $direction['codedirec']; ?>" method="POST" action="update_direction.php">
                                                            <input type="hidden" name="codedirec" value="<?php echo $direction['codedirec']; ?>">
                                                            <div class="form-group">
                                                                <label>Libellé:</label>
                                                                <input type="text" name="libdirec" class="form-control" value="<?php echo htmlspecialchars($direction['libdirec']); ?>" required>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
                                                                <button type="button" class="btn btn-primary" onclick="submitEditForm(<?php echo $direction['codedirec']; ?>)">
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
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&filterLibDirec=<?php echo urlencode($filterLibDirec); ?>">
                                            <span>&laquo; Précédent</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>&filterLibDirec=<?php echo urlencode($filterLibDirec); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&filterLibDirec=<?php echo urlencode($filterLibDirec); ?>">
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
                <h5 class="modal-title">Ajouter une nouvelle direction</h5>
                <button type="button" class="close" data-dismiss="modal" style="color: white;">
                    <span>&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="addForm" method="POST" action="create_direction.php">
                    <div class="form-group">
                        <label>Libellé:</label>
                        <input type="text" name="libdirec" class="form-control" required placeholder="Ex: Direction Générale">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">
                            <i class="fas fa-times"></i> Fermer
                        </button>
                        <button type="button" class="btn btn-primary" onclick="submitAddForm()">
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
            text: '<?php echo $_GET['success'] == 'add' ? "Direction ajoutée avec succès !" : "Direction modifiée avec succès !"; ?>',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>

    <?php if (isset($_GET['error'])): ?>
        <?php
        $message = "";
        switch ($_GET['error']) {
            case 'libdirec_exists':
                $message = "Ce libellé de direction existe déjà. Veuillez en choisir un autre.";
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

    // Fonction pour soumettre le formulaire d'ajout
    function submitAddForm() {
        Swal.fire({
            title: 'Confirmer l\'ajout ?',
            text: "Voulez-vous vraiment ajouter cette direction ?",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#03224c',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Oui, ajouter !',
            cancelButtonText: 'Annuler'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('addForm').submit();
            }
        });
    }

    // Fonction pour soumettre le formulaire de modification
    function submitEditForm(codedirec) {
        Swal.fire({
            title: 'Confirmer la modification ?',
            text: "Voulez-vous vraiment modifier cette direction ?",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#03224c',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Oui, modifier !',
            cancelButtonText: 'Annuler'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('editForm' + codedirec).submit();
            }
        });
    }
</script>
