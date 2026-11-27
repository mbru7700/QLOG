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
$filterLibServ = isset($_GET['filterLibServ']) ? $_GET['filterLibServ'] : '';
$filterAbrevServ = isset($_GET['filterAbrevServ']) ? $_GET['filterAbrevServ'] : '';

// Récupérer la liste des services pour le filtre
$servicesList = $pdo->query("SELECT DISTINCT `libserv` FROM `service_anac` ORDER BY `libserv` ASC")->fetchAll(PDO::FETCH_ASSOC);

// Requête SQL avec pagination et filtrage
$sql = "SELECT service_anac.codeserv, service_anac.libserv, service_anac.abrevserv, direction_anac.codedirec, direction_anac.libdirec
    FROM `service_anac`
    LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
    WHERE service_anac.codeserv!=1 
";

if (!empty($filterLibServ)) {
    $sql .= " AND service_anac.libserv = :filterLibServ";
}

if (!empty($filterAbrevServ)) {
    $sql .= " AND service_anac.abrevserv LIKE :filterAbrevServ";
}

$sql .= " ORDER BY service_anac.codeserv DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);

if (!empty($filterLibServ)) {
    $stmt->bindValue(':filterLibServ', $filterLibServ, PDO::PARAM_STR);
}

if (!empty($filterAbrevServ)) {
    $stmt->bindValue(':filterAbrevServ', '%' . $filterAbrevServ . '%', PDO::PARAM_STR);
}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$services = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$countSql = "
    SELECT COUNT(*)
    FROM `service_anac`
    LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
    WHERE 1=1
";

if (!empty($filterLibServ)) {
    $countSql .= " AND service_anac.libserv = :filterLibServ";
}

if (!empty($filterAbrevServ)) {
    $countSql .= " AND service_anac.abrevserv LIKE :filterAbrevServ";
}

$countStmt = $pdo->prepare($countSql);

if (!empty($filterLibServ)) {
    $countStmt->bindValue(':filterLibServ', $filterLibServ, PDO::PARAM_STR);
}

if (!empty($filterAbrevServ)) {
    $countStmt->bindValue(':filterAbrevServ', '%' . $filterAbrevServ . '%', PDO::PARAM_STR);
}

$countStmt->execute();
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Récupérer la liste des directions pour le formulaire d'ajout/modification
$directionsList = $pdo->query("SELECT `codedirec`, `libdirec` FROM `direction_anac` ORDER BY `libdirec` ASC")->fetchAll(PDO::FETCH_ASSOC);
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
                            <center><strong><b>GESTION DES ENTITES |ORIGINES</b></strong></center>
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
                            <i class="fas fa-plus"></i> Ajouter une entite
                        </button>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <!-- Filtres dynamiques -->
                    <form id="filterForm" method="GET" action="entites_services.php">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Libellé de l'entite:</label>
                                    <select name="filterLibServ" class="form-control select2" onchange="this.form.submit()">
                                        <option value="">Toutes les entites</option>
                                        <?php foreach ($servicesList as $service): ?>
                                            <option value="<?php echo htmlspecialchars($service['libserv']); ?>" <?php echo ($filterLibServ === $service['libserv']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($service['libserv']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Abréviation de l'entite:</label>
                                    <input type="text" name="filterAbrevServ" class="form-control" value="<?php echo htmlspecialchars($filterAbrevServ); ?>" placeholder="Rechercher par abréviation...">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group" style="margin-top: 32px;">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search"></i> Rechercher
                                    </button>
                                    <a href="entites_services.php" class="btn btn-secondary">
                                        <i class="fas fa-undo"></i> Réinitialiser
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- Nombre total de services -->
                    <div class="mt-3 mb-3">
                        <strong>Nombre total des entites :</strong>
                        <span class="badge badge-primary" style="font-size: 14px;"><?php echo $totalRecords; ?></span>
                    </div>

                    <!-- Tableau des services -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>N°#ID</th>
                                    <th>Entite</th>
                                    <th>Abréviation</th>
                                    <th>Direction</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($services)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">
                                            <i class="fas fa-box-open fa-2x mb-2"></i><br>
                                            Aucun service trouvé.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($services as $service): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($service['codeserv']); ?></td>
                                            <td><strong><?php echo htmlspecialchars($service['libserv']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($service['abrevserv']); ?></td>
                                            <td><?php echo htmlspecialchars($service['libdirec']); ?></td>
                                            <td>
                                                <?php if ($isAdminOrServ8): ?>
                                                    <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#editModal<?php echo $service['codeserv']; ?>">
                                                        <i class="fas fa-edit"></i> Modifier
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-muted">Lecture seule</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>

                                        <!-- Edit Modal -->
                                        <div class="modal fade" id="editModal<?php echo $service['codeserv']; ?>" tabindex="-1" role="dialog">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header" style="background-color: #03224c; color: white;">
                                                        <h5 class="modal-title">Modifier le service</h5>
                                                        <button type="button" class="close" data-dismiss="modal" style="color: white;">
                                                            <span>&times;</span>
                                                        </button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <form id="editForm<?php echo $service['codeserv']; ?>" method="POST" action="update_service.php">
                                                            <input type="hidden" name="codeserv" value="<?php echo $service['codeserv']; ?>">
                                                            <div class="form-group">
                                                                <label>Libellé:</label>
                                                                <input type="text" name="libserv" class="form-control" value="<?php echo htmlspecialchars($service['libserv']); ?>" required>
                                                            </div>
                                                            <div class="form-group">
                                                                <label>Abréviation:</label>
                                                                <input type="text" name="abrevserv" class="form-control" value="<?php echo htmlspecialchars($service['abrevserv']); ?>" required>
                                                            </div>
                                                            <div class="form-group">
                                                                <label>Direction:</label>
                                                                <select name="codedirec" class="form-control select2" required>
                                                                    <?php foreach ($directionsList as $direction): ?>
                                                                        <option value="<?php echo htmlspecialchars($direction['codedirec']); ?>" <?php echo ($service['codedirec'] == $direction['codedirec']) ? 'selected' : ''; ?>>
                                                                            <?php echo htmlspecialchars($direction['libdirec']); ?>
                                                                        </option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
                                                                <button type="button" class="btn btn-primary" onclick="submitEditForm(<?php echo $service['codeserv']; ?>)">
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
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&filterLibServ=<?php echo urlencode($filterLibServ); ?>&filterAbrevServ=<?php echo urlencode($filterAbrevServ); ?>">
                                            <span>&laquo; Précédent</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>&filterLibServ=<?php echo urlencode($filterLibServ); ?>&filterAbrevServ=<?php echo urlencode($filterAbrevServ); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&filterLibServ=<?php echo urlencode($filterLibServ); ?>&filterAbrevServ=<?php echo urlencode($filterAbrevServ); ?>">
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
                <h5 class="modal-title">Ajouter un nouveau service</h5>
                <button type="button" class="close" data-dismiss="modal" style="color: white;">
                    <span>&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="addForm" method="POST" action="create_service.php">
                    <div class="form-group">
                        <label>Libellé:</label>
                        <input type="text" name="libserv" class="form-control" required placeholder="Ex: Service Informatique">
                    </div>
                    <div class="form-group">
                        <label>Abréviation:</label>
                        <input type="text" name="abrevserv" class="form-control" required placeholder="Ex: SI">
                    </div>
                    <div class="form-group">
                        <label>Direction:</label>
                        <select name="codedirec" class="form-control select2" required>
                            <option value="">Sélectionner une direction</option>
                            <?php foreach ($directionsList as $direction): ?>
                                <option value="<?php echo htmlspecialchars($direction['codedirec']); ?>">
                                    <?php echo htmlspecialchars($direction['libdirec']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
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
            text: '<?php echo $_GET['success'] == 'add' ? "Entité ajoutée avec succès !" : "Service modifié avec succès !"; ?>',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>

    <?php if (isset($_GET['error'])): ?>
        <?php
        $message = "";
        switch ($_GET['error']) {
            case 'service_exists':
                $message = "Ce service (libellé et abréviation) existe déjà. Veuillez en choisir un autre.";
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
            text: "Voulez-vous vraiment ajouter ce service ?",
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
    function submitEditForm(codeserv) {
        Swal.fire({
            title: 'Confirmer la modification ?',
            text: "Voulez-vous vraiment modifier ce service ?",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#03224c',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Oui, modifier !',
            cancelButtonText: 'Annuler'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('editForm' + codeserv).submit();
            }
        });
    }
</script>
