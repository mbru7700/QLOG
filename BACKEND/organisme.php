<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");
include_once('../param_connexion_bdd/requetes.php');

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20; // Nombre d'enregistrements par page
$offset = ($page - 1) * $limit;

// Filtrage par exploitant
$filterExploitant = isset($_GET['filterExploitant']) ? $_GET['filterExploitant'] : '';

// Requête SQL avec pagination et filtrage
$sql = "SELECT * FROM organisme";
if (!empty($filterExploitant)) {
    $sql .= " WHERE nomorga LIKE :filterExploitant";
}
$sql .= " ORDER BY idorga DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
if (!empty($filterExploitant)) {
    $stmt->bindValue(':filterExploitant', '%' . $filterExploitant . '%', PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$organismes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements pour la pagination
$countSql = "SELECT COUNT(*) FROM organisme";
if (!empty($filterExploitant)) {
    $countSql .= " WHERE nomorga LIKE :filterExploitant";
}
$countStmt = $pdo->prepare($countSql);
if (!empty($filterExploitant)) {
    $countStmt->bindValue(':filterExploitant', '%' . $filterExploitant . '%', PDO::PARAM_STR);
}
$countStmt->execute();
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Récupérer la liste des exploitants pour la liste déroulante
$stmt = $pdo->query("SELECT DISTINCT nomorga FROM organisme ORDER BY nomorga ASC");
$exploitants = $stmt->fetchAll(PDO::FETCH_COLUMN);
?>

<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
<!-- /.sidebar-menu -->
</div>
<!-- /.sidebar -->
</aside>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <center><strong><b>GESTION DES EXPLOITANTS</b></strong></center>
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
                    <h3 class="card-title">Liste des Exploitants enregistrés</h3>
                    <button type="button" class="btn btn-success" data-toggle="modal" data-target="#addModal">Ajouter un exploitant</button>
                </div>

                <div class="card-body">
                    <!-- Filtre par exploitant -->
                    <form method="GET" action="organisme.php">
    <select id="filterExploitant" name="filterExploitant" class="form-control select2" onchange="this.form.submit()">
        <option value="">Tous les exploitants</option>
        <?php foreach ($exploitants as $exploitant): ?>
            <option value="<?php echo htmlspecialchars($exploitant); ?>" <?php echo ($filterExploitant === $exploitant) ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($exploitant); ?>
            </option>
        <?php endforeach; ?>
    </select>
</form><br/>

                        <!-- <button type="submit" class="btn btn-primary" style="background-color: #007bff; border-color: #007bff;">
    <i class="fas fa-filter"></i> Filtrer
</button> -->

<button type="button" onclick="window.location.href='organisme.php';" class="btn" style="background-color: #fd7e14; border-color: #fd7e14; color: white;">
    <i class="fas fa-sync-alt"></i> Actualiser
</button>


                    </form>

                    <!-- Nombre total d'exploitants -->
                    <div class="mt-3">
                        <strong>Nombre total d'exploitants :</strong> <?php echo $totalRecords; ?>
                    </div>

                    <!-- Tableau des données -->
                    <table class="table table-bordered">
                        <thead>
                            <tr style="background-color:#03224c;color:white">
                                <th>ID#Exploitant</th>
                                <th>Nom</th>
                                <th>Lieu</th>
                                <th>Adresse</th>
                                <th>Téléphone</th>
                                <th>Email</th>
                                <th>Fax</th>
                                <th>Trigramme</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($organismes)): ?>
                                <tr>
                                    <td colspan="9" class="text-center">Aucune donnée trouvée.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($organismes as $organisme): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($organisme['idorga']); ?></td>
                                        <td><?php echo htmlspecialchars($organisme['nomorga']); ?></td>
                                        <td><?php echo htmlspecialchars($organisme['lieuorga']); ?></td>
                                        <td><?php echo htmlspecialchars($organisme['adresorga']); ?></td>
                                        <td><?php echo htmlspecialchars($organisme['telorga']); ?></td>
                                        <td><a href="mailto:<?php echo htmlspecialchars($organisme['emailorga']); ?>">
                                                <?php echo htmlspecialchars($organisme['emailorga']); ?></a>
                                        </td>
                                        <td><?php echo htmlspecialchars($organisme['faxorga']); ?></td>
                                        <td><?php echo htmlspecialchars($organisme['trigrorganisme']); ?></td>
                                        <td>
                                            <button type="button" class="btn btn-warning" data-toggle="modal" data-target="#editModal<?php echo $organisme['idorga']; ?>">Modifier</button>
                                        </td>
                                    </tr>

                                    <!-- Edit Modal -->
                                    <div class="modal fade" id="editModal<?php echo $organisme['idorga']; ?>" tabindex="-1" role="dialog" aria-labelledby="editModalLabel" aria-hidden="true">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
                                                <div class="modal-header" style="border-bottom: 2px solid white;">
                                                    <h5 class="modal-title" id="editModalLabel" style="font-size: 24px; font-weight: bold;">Modifier l'exploitant</h5>
                                                    <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                                                        <span aria-hidden="true">&times;</span>
                                                    </button>
                                                </div>
                                                <div class="modal-body">
                                                    <form method="POST" action="update_organisme.php">
                                                        <input type="hidden" name="idorga" value="<?php echo $organisme['idorga']; ?>">
                                                        <div class="form-group">
                                                            <label style="font-size: 18px;">Nom de l'exploitant:</label>
                                                            <input type="text" name="nomorga" class="form-control" value="<?php echo htmlspecialchars($organisme['nomorga']); ?>" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                                                        </div>
                                                        <div class="form-group">
                                                            <label style="font-size: 18px;">Lieu/Ville:</label>
                                                            <input type="text" name="lieuorga" class="form-control" value="<?php echo htmlspecialchars($organisme['lieuorga']); ?>" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                                                        </div>
                                                        <div class="form-group">
                                                            <label style="font-size: 18px;">Adresse:</label>
                                                            <textarea name="adresorga" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;"><?php echo htmlspecialchars($organisme['adresorga']); ?></textarea>
                                                        </div>
                                                        <div class="form-group">
                                                            <label style="font-size: 18px;">Téléphone:</label>
                                                            <input type="tel" name="telorga" class="form-control" value="<?php echo htmlspecialchars($organisme['telorga']); ?>" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                                                        </div>
                                                        <div class="form-group">
                                                            <label style="font-size: 18px;">Email:</label>
                                                            <input type="email" name="emailorga" class="form-control" value="<?php echo htmlspecialchars($organisme['emailorga']); ?>" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                                                        </div>
                                                        <div class="form-group">
                                                            <label style="font-size: 18px;">Fax:</label>
                                                            <input type="text" name="faxorga" class="form-control" value="<?php echo htmlspecialchars($organisme['faxorga']); ?>" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                                                        </div>
                                                        <div class="form-group">
                                                            <label style="font-size: 18px;">Trigramme:</label>
                                                            <input type="text" name="trigrorganisme" class="form-control" value="<?php echo htmlspecialchars($organisme['trigrorganisme']); ?>"  style="color:#2060a6; font-weight:bold; font-size: 16px;">
                                                        </div>
                                                        <div class="modal-footer" style="border-top: 2px solid white;">
                                                            <button type="button" class="btn btn-danger" data-dismiss="modal" style="font-size: 18px;">Fermer</button>
                                                            <button type="submit" class="btn btn-primary" style="background-color: white; color:green; font-size: 18px; font-weight: bold;">Enregistrer</button>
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

                    <!-- Pagination -->
                    <nav aria-label="Page navigation">
                        <ul class="pagination justify-content-center">
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page - 1; ?>&filterExploitant=<?php echo $filterExploitant; ?>" aria-label="Previous">
                                        <span aria-hidden="true">&laquo;</span>
                                    </a>
                                </li>
                            <?php endif; ?>

                            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&filterExploitant=<?php echo $filterExploitant; ?>"><?php echo $i; ?></a>
                                </li>
                            <?php endfor; ?>

                            <?php if ($page < $totalPages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page + 1; ?>&filterExploitant=<?php echo $filterExploitant; ?>" aria-label="Next">
                                        <span aria-hidden="true">&raquo;</span>
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1" role="dialog" aria-labelledby="addModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="addModalLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UN EXPLOITANT</h5>
                

                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button> 

                
            </div>
       
            <div class="modal-body">
                <form method="POST" action="create_organisme.php">
                    <div class="form-group">
                        <label style="font-size: 18px;">Nom de l'exploitant: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="nomorga" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Lieu/Ville de residence:<i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="lieuorga" class="form-control" placeholder="Obligatoire" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Adresse:<i style="color:red;font-weight:bold">*</i></label>
                        <textarea name="adresorga" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;"></textarea>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Téléphone:<i style="color:red;font-weight:bold">*</i></label>
                        <input type="tel" name="telorga" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Email:<i style="color:red;font-weight:bold">*</i></label>
                        <input type="email" name="emailorga" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Fax:</label>
                        <input type="text" name="faxorga" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Trigramme:</label>
                        <input type="text" name="trigrorganisme" placeholder="Obligatoire" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="modal-footer" style="border-top: 2px solid white;">
                        <button type="button" class="btn btn-danger" data-dismiss="modal" style="font-size: 18px;">Fermer</button>
                        <button type="submit" class="btn btn-success" style="background-color: white; color: green; font-size: 18px; font-weight: bold;">Enregistrer</button>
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
<!-- AdminLTE App -->
<script src="dist/js/adminlte.min.js"></script>
<!-- Initialisation de Select2 -->
<script>
    $(document).ready(function() {
        $('.select2').select2({
            placeholder: "Rechercher un exploitant",
            allowClear: true
        });
    });
</script>