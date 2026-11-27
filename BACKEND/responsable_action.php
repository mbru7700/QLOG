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
$filterResponsable = isset($_GET['filterResponsable']) ? $_GET['filterResponsable'] : '';

// Récupérer la liste distincte des responsables pour la liste déroulante
$responsablesList = [];
$listStmt = $pdo->query("SELECT DISTINCT `responsable` FROM `responsable_action_smq` ORDER BY `responsable` ASC");
$responsablesList = $listStmt->fetchAll(PDO::FETCH_COLUMN, 0);

// Requête SQL avec pagination et filtrage
$sql = "
    SELECT ras.idresponsable, ras.datesaizi, ras.responsable, pa.nomag, pa.prenag
    FROM responsable_action_smq ras
    LEFT JOIN personnel_anac pa ON pa.numat = ras.numat
    WHERE 1=1
";
if (!empty($filterResponsable)) {
    $sql .= " AND ras.responsable = :filterResponsable";
}
$sql .= " ORDER BY ras.idresponsable DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
if (!empty($filterResponsable)) {
    $stmt->bindValue(':filterResponsable', $filterResponsable, PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$responsables = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$countSql = "
    SELECT COUNT(*)
    FROM responsable_action_smq ras
    LEFT JOIN personnel_anac pa ON pa.numat = ras.numat
    WHERE 1=1
";
if (!empty($filterResponsable)) {
    $countSql .= " AND ras.responsable = :filterResponsable";
}
$countStmt = $pdo->prepare($countSql);
if (!empty($filterResponsable)) {
    $countStmt->bindValue(':filterResponsable', $filterResponsable, PDO::PARAM_STR);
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
                            <center><strong><b>GESTION DES RESPONSABLES D'ACTION</b></strong></center>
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
                            <i class="fas fa-plus"></i> Ajouter un responsable
                        </button>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <!-- Filtres dynamiques -->
                    <form id="filterForm" method="GET" action="responsable_action.php">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Responsable:</label>
                                    <select name="filterResponsable" class="form-control">
                                        <option value="">-- Tous les responsables --</option>
                                        <?php foreach ($responsablesList as $responsableOption): ?>
                                            <option value="<?php echo htmlspecialchars($responsableOption); ?>" <?php echo ($filterResponsable === $responsableOption) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($responsableOption); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group" style="margin-top: 32px;">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search"></i> Rechercher
                                    </button>
                                    <a href="responsable_action.php" class="btn btn-secondary">
                                        <i class="fas fa-undo"></i> Réinitialiser
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>
                    <!-- Nombre total de responsables -->
                    <div class="mt-3 mb-3">
                        <strong>Nombre total de responsables :</strong>
                        <span class="badge badge-primary" style="font-size: 14px;"><?php echo $totalRecords; ?></span>
                    </div>
                    <!-- Tableau des responsables -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>ID</th>
                                    <th>Date de saisie</th>
                                    <th>Agent d'operation</th>
                                    <th>Responsable</th>
                                    
                                    
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($responsables)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">
                                            <i class="fas fa-box-open fa-2x mb-2"></i><br>
                                            Aucun responsable trouvé.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($responsables as $responsable): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($responsable['idresponsable']); ?></td>
                                            <td><?php echo htmlspecialchars($responsable['datesaizi']); ?></td>
                                            <td><?php echo htmlspecialchars($responsable['nomag']); ?>
                                                <?php echo htmlspecialchars($responsable['prenag']); ?>       
                                        </td>
                                            <td><strong><?php echo htmlspecialchars($responsable['responsable']); ?></strong></td>
                                            
                                           
                                            <td>
                                                <?php if ($isAdminOrServ8): ?>
                                                    <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#editModal<?php echo $responsable['idresponsable']; ?>">
                                                        <i class="fas fa-edit"></i> Modifier
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-muted">Lecture seule</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <!-- Edit Modal -->
                                        <div class="modal fade" id="editModal<?php echo $responsable['idresponsable']; ?>" tabindex="-1" role="dialog" aria-labelledby="editModalLabel<?php echo $responsable['idresponsable']; ?>" aria-hidden="true">
                                            <div class="modal-dialog" role="document">
                                                <div class="modal-content">
                                                    <div class="modal-header" style="background-color: #03224c; color: white;">
                                                        <h5 class="modal-title" id="editModalLabel<?php echo $responsable['idresponsable']; ?>">Modifier le responsable</h5>
                                                        <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white;">
                                                            <span aria-hidden="true">&times;</span>
                                                        </button>
                                                    </div>
                                                    <form method="POST" action="update_responsable.php">
                                                        <div class="modal-body">
                                                            <input type="hidden" name="idresponsable" value="<?php echo $responsable['idresponsable']; ?>">
                                                            <div class="form-group">
                                                                <label for="responsable">Responsable:</label>
                                                                <input type="text" class="form-control" id="responsable" name="responsable" value="<?php echo htmlspecialchars($responsable['responsable']); ?>" required>
                                                            </div>
                                                            <div class="form-group">
                                                                <label for="nomag">Agent de saisie:</label>
                                                                <input type="text" class="form-control" id="nomag" value="<?php echo htmlspecialchars($responsable['nomag']); ?>" readonly>
                                                            </div>
                                                            <div class="form-group">
                                                                <label for="prenag">Prénom de l'agent:</label>
                                                                <input type="text" class="form-control" id="prenag" value="<?php echo htmlspecialchars($responsable['prenag']); ?>" readonly>
                                                            </div>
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
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&filterResponsable=<?php echo urlencode($filterResponsable); ?>">
                                            <span>&laquo; Précédent</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>&filterResponsable=<?php echo urlencode($filterResponsable); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&filterResponsable=<?php echo urlencode($filterResponsable); ?>">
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
<div class="modal fade" id="addModal" tabindex="-1" role="dialog" aria-labelledby="addModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #03224c; color: white;">
                <h5 class="modal-title" id="addModalLabel">Ajouter un nouveau responsable</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="POST" action="create_responsable.php">
                <div class="modal-body">
                    <input type="hidden" name="numat" value="<?php echo $_SESSION['numat']; ?>">
                    <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s'); ?>">
                    <div class="form-group">
                        <label for="responsable">Responsable:</label>
                        <input type="text" class="form-control" id="responsable" name="responsable" required placeholder="Ex: Responsable SMQ">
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
<?php include("pied.php"); ?>
<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    // Affichage des messages de succès/erreur
    <?php if (isset($_GET['success'])): ?>
        Swal.fire({
            icon: 'success',
            title: 'Succès',
            text: '<?php echo $_GET['success'] == 'add' ? "Responsable ajouté avec succès !" : "Responsable modifié avec succès !"; ?>',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>
    <?php if (isset($_GET['error'])): ?>
        <?php
        $message = "";
        switch ($_GET['error']) {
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
