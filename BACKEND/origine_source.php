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
$filterSource = isset($_GET['filterSource']) ? $_GET['filterSource'] : '';
$filterCodeSource = isset($_GET['filterCodeSource']) ? $_GET['filterCodeSource'] : '';

// Récupérer la liste distincte des sources pour la liste déroulante
$sourcesList = [];
$listStmt = $pdo->query("SELECT DISTINCT `source` FROM `origine_source_smq` ORDER BY `source` ASC");
$sourcesList = $listStmt->fetchAll(PDO::FETCH_COLUMN, 0);

// Requête SQL avec pagination et filtrage
$sql = "
    SELECT os.idorigine_source, os.source, os.code_source, os.datesaizi, pa.nomag, pa.prenag
    FROM origine_source_smq os
    LEFT JOIN personnel_anac pa ON pa.numat = os.numat
    WHERE 1=1
";
if (!empty($filterSource)) {
    $sql .= " AND os.source = :filterSource";
}
if (!empty($filterCodeSource)) {
    $sql .= " AND os.code_source LIKE :filterCodeSource";
}
$sql .= " ORDER BY os.idorigine_source DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
if (!empty($filterSource)) {
    $stmt->bindValue(':filterSource', $filterSource, PDO::PARAM_STR);
}
if (!empty($filterCodeSource)) {
    $stmt->bindValue(':filterCodeSource', '%' . $filterCodeSource . '%', PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$origineSources = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$countSql = "
    SELECT COUNT(*)
    FROM origine_source_smq os
    LEFT JOIN personnel_anac pa ON pa.numat = os.numat
    WHERE 1=1
";
if (!empty($filterSource)) {
    $countSql .= " AND os.source = :filterSource";
}
if (!empty($filterCodeSource)) {
    $countSql .= " AND os.code_source LIKE :filterCodeSource";
}
$countStmt = $pdo->prepare($countSql);
if (!empty($filterSource)) {
    $countStmt->bindValue(':filterSource', $filterSource, PDO::PARAM_STR);
}
if (!empty($filterCodeSource)) {
    $countStmt->bindValue(':filterCodeSource', '%' . $filterCodeSource . '%', PDO::PARAM_STR);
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
                            <center><strong><b>GESTION DES ORIGINES DE SOURCE</b></strong></center>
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
                            <i class="fas fa-plus"></i> Ajouter une origine de source
                        </button>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <!-- Filtres dynamiques -->
                    <form id="filterForm" method="GET" action="origine_source.php">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Source:</label>
                                    <select name="filterSource" class="form-control">
                                        <option value="">-- Toutes les sources --</option>
                                        <?php foreach ($sourcesList as $sourceOption): ?>
                                            <option value="<?php echo htmlspecialchars($sourceOption); ?>" <?php echo ($filterSource === $sourceOption) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($sourceOption); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Code source:</label>
                                    <input type="text" name="filterCodeSource" class="form-control" value="<?php echo htmlspecialchars($filterCodeSource); ?>" placeholder="Rechercher par code source...">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group" style="margin-top: 32px;">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search"></i> Rechercher
                                    </button>
                                    <a href="origine_source.php" class="btn btn-secondary">
                                        <i class="fas fa-undo"></i> Réinitialiser
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>
                    <!-- Nombre total d'origines de source -->
                    <div class="mt-3 mb-3">
                        <strong>Nombre total d'origines de source :</strong>
                        <span class="badge badge-primary" style="font-size: 14px;"><?php echo $totalRecords; ?></span>
                    </div>
                    <!-- Tableau des origines de source -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>N°#ID</th>
                                    <th>Date de saisie</th>
                                    <th>Agent d'operation</th>
                                    <th>Source</th>
                                    <th>Code source</th>
                                    
                                   
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($origineSources)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">
                                            <i class="fas fa-box-open fa-2x mb-2"></i><br>
                                            Aucune origine de source trouvée.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($origineSources as $origineSource): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($origineSource['idorigine_source']); ?></td>
                                            <td><?php echo htmlspecialchars($origineSource['datesaizi']); ?></td>
                                            <td><?php echo htmlspecialchars($origineSource['nomag']); ?>
                                                <?php echo htmlspecialchars($origineSource['prenag']); ?> 
                                            </td>
                                          
                                            <td><strong><?php echo htmlspecialchars($origineSource['source']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($origineSource['code_source']); ?></td>

                                           
                                            <td>
                                                <?php if ($isAdminOrServ8): ?>
                                                    <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#editModal<?php echo $origineSource['idorigine_source']; ?>">
                                                        <i class="fas fa-edit"></i> Modifier
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-muted">Lecture seule</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <!-- Edit Modal -->
                                        <div class="modal fade" id="editModal<?php echo $origineSource['idorigine_source']; ?>" tabindex="-1" role="dialog" aria-labelledby="editModalLabel<?php echo $origineSource['idorigine_source']; ?>" aria-hidden="true">
                                            <div class="modal-dialog" role="document">
                                                <div class="modal-content">
                                                    <div class="modal-header" style="background-color: #03224c; color: white;">
                                                        <h5 class="modal-title" id="editModalLabel<?php echo $origineSource['idorigine_source']; ?>">Modifier l'origine de source</h5>
                                                        <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white;">
                                                            <span aria-hidden="true">&times;</span>
                                                        </button>
                                                    </div>
                                                    <form method="POST" action="update_origine_source.php">
                                                        <div class="modal-body">
                                                            <input type="hidden" name="idorigine_source" value="<?php echo $origineSource['idorigine_source']; ?>">
                                                            <div class="form-group">
                                                                <label for="source">Source:</label>
                                                                <input type="text" class="form-control" id="source" name="source" value="<?php echo htmlspecialchars($origineSource['source']); ?>" required>
                                                            </div>
                                                            <div class="form-group">
                                                                <label for="code_source">Code source:</label>
                                                                <input type="text" class="form-control" id="code_source" name="code_source" value="<?php echo htmlspecialchars($origineSource['code_source']); ?>" required>
                                                            </div>
                                                            <div class="form-group">
                                                                <label for="nomag">Agent de saisie:</label>
                                                                <input type="text" class="form-control" id="nomag" value="<?php echo htmlspecialchars($origineSource['nomag']); ?>" readonly>
                                                            </div>
                                                            <div class="form-group">
                                                                <label for="prenag">Prénom de l'agent:</label>
                                                                <input type="text" class="form-control" id="prenag" value="<?php echo htmlspecialchars($origineSource['prenag']); ?>" readonly>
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
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&filterSource=<?php echo urlencode($filterSource); ?>&filterCodeSource=<?php echo urlencode($filterCodeSource); ?>">
                                            <span>&laquo; Précédent</span>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>&filterSource=<?php echo urlencode($filterSource); ?>&filterCodeSource=<?php echo urlencode($filterCodeSource); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&filterSource=<?php echo urlencode($filterSource); ?>&filterCodeSource=<?php echo urlencode($filterCodeSource); ?>">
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
                <h5 class="modal-title" id="addModalLabel">Ajouter une nouvelle origine de source</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="POST" action="create_origine_source.php">
                <div class="modal-body">
                    <input type="hidden" name="numat" value="<?php echo $_SESSION['numat']; ?>">
                    <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s'); ?>">
                    <div class="form-group">
                        <label for="source">Source:</label>
                        <input type="text" class="form-control" id="source" name="source" required placeholder="Ex: Audit interne">
                    </div>
                    <div class="form-group">
                        <label for="code_source">Code source:</label>
                        <input type="text" class="form-control" id="code_source" name="code_source" required placeholder="Ex: AUD-INT">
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
            text: '<?php echo $_GET['success'] == 'add' ? "Origine de source ajoutée avec succès !" : "Origine de source modifiée avec succès !"; ?>',
            confirmButtonColor: '#03224c'
        });
    <?php endif; ?>
    <?php if (isset($_GET['error'])): ?>
        <?php
        $message = "";
        switch ($_GET['error']) {
            case 'code_source_exists':
                $message = "Ce code source existe déjà. Veuillez en choisir un autre.";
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
