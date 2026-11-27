<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20; // Nombre d'enregistrements par page
$offset = ($page - 1) * $limit;

// Filtres
$filterAnnee = isset($_GET['filterAnnee']) ? $_GET['filterAnnee'] : '';
$filterMois = isset($_GET['filterMois']) ? (int)$_GET['filterMois'] : '';
$filterSemaine = isset($_GET['filterSemaine']) ? $_GET['filterSemaine'] : '';
$filterProcessus = isset($_GET['filterProcessus']) ? $_GET['filterProcessus'] : '';

// Construire la requête SQL avec filtres
$sql = "SELECT
            pl.idplanning,
            pl.annee,
            pl.semaine,
            pl.mois,
            pl.idprocessus,
            pl.date_creation AS date_creation_planning,
            pr.idprocessus AS id_processus_smq,
            pr.numat,
            pr.nomprocessus,
            pr.codeprocessus,
            pr.sponsorprocessus,
            pr.piloteprocessus,
            pr.copiloteprocessus,
            pr.codeserv
        FROM planning_audit_smq pl
        JOIN processus_smq pr ON pl.idprocessus = pr.idprocessus
        WHERE 1=1";

$params = [];
$paramTypes = [];

// Appliquer les filtres
if (!empty($filterAnnee)) {
    $sql .= " AND pl.annee = ?";
    $params[] = $filterAnnee;
    $paramTypes[] = PDO::PARAM_INT;
}

if (!empty($filterMois)) {
    $sql .= " AND pl.mois = ?";
    $params[] = $filterMois;
    $paramTypes[] = PDO::PARAM_INT;
}

if (!empty($filterSemaine)) {
    $sql .= " AND pl.semaine = ?";
    $params[] = $filterSemaine;
    $paramTypes[] = PDO::PARAM_INT;
}

if (!empty($filterProcessus)) {
    $sql .= " AND pr.idprocessus = ?";
    $params[] = $filterProcessus;
    $paramTypes[] = PDO::PARAM_INT;
}

$sql .= " ORDER BY pl.annee DESC, pl.semaine ASC, pr.nomprocessus ASC LIMIT ? OFFSET ?";

// Exécuter la requête principale
$stmt = $pdo->prepare($sql);
$paramIndex = 0;

foreach ($params as $param) {
    $stmt->bindValue(++$paramIndex, $param, $paramTypes[$paramIndex-1]);
}

$stmt->bindValue(++$paramIndex, $limit, PDO::PARAM_INT);
$stmt->bindValue(++$paramIndex, $offset, PDO::PARAM_INT);
$stmt->execute();
$plannings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements pour la pagination
$countSql = "SELECT COUNT(*) 
             FROM planning_audit_smq pl
             JOIN processus_smq pr ON pl.idprocessus = pr.idprocessus
             WHERE 1=1";

$countParams = [];
$countParamTypes = [];

if (!empty($filterAnnee)) {
    $countSql .= " AND pl.annee = ?";
    $countParams[] = $filterAnnee;
    $countParamTypes[] = PDO::PARAM_INT;
}

if (!empty($filterMois)) {
    $countSql .= " AND pl.mois = ?";
    $countParams[] = $filterMois;
    $countParamTypes[] = PDO::PARAM_INT;
}

if (!empty($filterSemaine)) {
    $countSql .= " AND pl.semaine = ?";
    $countParams[] = $filterSemaine;
    $countParamTypes[] = PDO::PARAM_INT;
}

if (!empty($filterProcessus)) {
    $countSql .= " AND pr.idprocessus = ?";
    $countParams[] = $filterProcessus;
    $countParamTypes[] = PDO::PARAM_INT;
}

$countStmt = $pdo->prepare($countSql);
$countParamIndex = 0;

foreach ($countParams as $param) {
    $countStmt->bindValue(++$countParamIndex, $param, $countParamTypes[$countParamIndex-1]);
}

$countStmt->execute();
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Récupérer les données pour les filtres
$annees = $pdo->query("SELECT DISTINCT annee FROM planning_audit_smq ORDER BY annee DESC")->fetchAll(PDO::FETCH_COLUMN);
$mois = [
    1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
    5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
    9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'
];
$semaines = $pdo->query("SELECT DISTINCT semaine FROM planning_audit_smq ORDER BY semaine ASC")->fetchAll(PDO::FETCH_COLUMN);
$processusList = $pdo->query("SELECT idprocessus, codeprocessus FROM processus_smq ORDER BY codeprocessus ASC")->fetchAll(PDO::FETCH_ASSOC);

// Calculer les statistiques dynamiques
$statsSql = "SELECT 
                COUNT(DISTINCT pl.idplanning) as total_plannings,
                COUNT(DISTINCT CASE WHEN pl.annee = YEAR(CURDATE()) THEN pl.idplanning END) as plannings_courante,
                COUNT(DISTINCT pr.idprocessus) as processus_uniques,
                COUNT(DISTINCT pl.annee) as annees_uniques
             FROM planning_audit_smq pl
             JOIN processus_smq pr ON pl.idprocessus = pr.idprocessus
             WHERE 1=1";

$statsParams = [];
$statsParamTypes = [];

if (!empty($filterAnnee)) {
    $statsSql .= " AND pl.annee = ?";
    $statsParams[] = $filterAnnee;
    $statsParamTypes[] = PDO::PARAM_INT;
}

if (!empty($filterMois)) {
    $statsSql .= " AND pl.mois = ?";
    $statsParams[] = $filterMois;
    $statsParamTypes[] = PDO::PARAM_INT;
}

if (!empty($filterSemaine)) {
    $statsSql .= " AND pl.semaine = ?";
    $statsParams[] = $filterSemaine;
    $statsParamTypes[] = PDO::PARAM_INT;
}

if (!empty($filterProcessus)) {
    $statsSql .= " AND pr.idprocessus = ?";
    $statsParams[] = $filterProcessus;
    $statsParamTypes[] = PDO::PARAM_INT;
}

$statsStmt = $pdo->prepare($statsSql);
$statsParamIndex = 0;

foreach ($statsParams as $param) {
    $statsStmt->bindValue(++$statsParamIndex, $param, $statsParamTypes[$statsParamIndex-1]);
}

$statsStmt->execute();
$statistiques = $statsStmt->fetch(PDO::FETCH_ASSOC);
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
                            <center><strong><b>TABLEAU DES PLANNINGS D'AUDITS</b></strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <!-- Cartes de statistiques -->
            <div class="row">
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h3><?php echo $statistiques['total_plannings']; ?></h3>
                            <p>Total Plannings</p>
                        </div>
                        <div class="icon">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-success">
                        <div class="inner">
                            <h3><?php echo $statistiques['plannings_courante']; ?></h3>
                            <p>Plannings Année <?php echo date('Y'); ?></p>
                        </div>
                        <div class="icon">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-warning">
                        <div class="inner">
                            <h3><?php echo $statistiques['processus_uniques']; ?></h3>
                            <p>Processus Concernés</p>
                        </div>
                        <div class="icon">
                            <i class="fas fa-list-alt"></i>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-danger">
                        <div class="inner">
                            <h3><?php echo $statistiques['annees_uniques']; ?></h3>
                            <p>Années Concernés</p>
                        </div>
                        <div class="icon">
                            <i class="fas fa-calendar"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card card-default">
                <div class="card-header d-flex justify-content-between align-items-center" style="background-color:#03224c;color:white">
                    <h3 class="card-title">Liste des Plannings d'Audits</h3>
                    <div>
                        <a href="planning_audits.php" class="btn btn-success">
                            <i class="fas fa-plus"></i> Nouveau Planning
                        </a>
                    </div>
                </div>

                <div class="card-body">
                    <!-- Filtres -->
                    <form method="GET" action="tableau_planning_audits.php" class="mb-4">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Année:</label>
                                    <select name="filterAnnee" class="form-control select2">
                                        <option value="">Toutes les années</option>
                                        <?php foreach ($annees as $annee): ?>
                                            <option value="<?php echo $annee; ?>" <?php echo ($filterAnnee == $annee) ? 'selected' : ''; ?>>
                                                <?php echo $annee; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Mois:</label>
                                    <select name="filterMois" class="form-control select2">
                                        <option value="">Tous les mois</option>
                                        <?php foreach ($mois as $key => $value): ?>
                                            <option value="<?php echo $key; ?>" <?php echo ($filterMois == $key) ? 'selected' : ''; ?>>
                                                <?php echo $value; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Semaine:</label>
                                    <select name="filterSemaine" class="form-control select2">
                                        <option value="">Toutes les semaines</option>
                                        <?php foreach ($semaines as $semaine): ?>
                                            <option value="<?php echo $semaine; ?>" <?php echo ($filterSemaine == $semaine) ? 'selected' : ''; ?>>
                                                S<?php echo str_pad($semaine, 2, '0', STR_PAD_LEFT); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Processus:</label>
                                    <select name="filterProcessus" class="form-control select2">
                                        <option value="">Tous les processus</option>
                                        <?php foreach ($processusList as $processus): ?>
                                            <option value="<?php echo $processus['idprocessus']; ?>" <?php echo ($filterProcessus == $processus['idprocessus']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($processus['codeprocessus']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-filter"></i> Filtrer
                                </button>
                                <button type="button" onclick="window.location.href='tableau_planning_audits.php';" class="btn" style="background-color: #fd7e14; border-color: #fd7e14; color: white;">
                                    <i class="fas fa-sync-alt"></i> Actualiser
                                </button>
                                <!-- <?php if ($totalRecords > 0): ?>
                                    <button type="button" class="btn btn-success" onclick="exportToExcel()">
                                        <i class="fas fa-file-excel"></i> Exporter Excel
                                    </button>
                                <?php endif; ?> -->
                            </div>
                        </div>
                    </form>

                    <!-- Nombre total d'enregistrements -->
                    <div class="mb-3">
                        <strong>Nombre total d'enregistrements :</strong> <?php echo $totalRecords; ?>
                    </div>

                    <!-- Tableau des données -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>ID Planning</th>
                                    <th>Année</th>
                                    <th>Semaine</th>
                                    <th>Mois</th>
                                    <th>Code Processus</th>
                                    <th>Nom Processus</th>
                                    <th>Sponsor</th>
                                    <th>Pilote</th>
                                    <th>Co-Pilote</th>
                                    <th>Date Création</th>
                                    <?php if ($isAdmin): ?>
                                        <th>Actions</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($plannings)): ?>
                                    <tr>
                                        <td colspan="<?php echo $isAdmin ? '11' : '10'; ?>" class="text-center">Aucune donnée trouvée.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($plannings as $planning): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($planning['idplanning']); ?></td>
                                            <td><?php echo htmlspecialchars($planning['annee']); ?></td>
                                            <td>S<?php echo str_pad($planning['semaine'], 2, '0', STR_PAD_LEFT); ?></td>
                                            <td><?php echo $mois[$planning['mois']] ?? 'Inconnu'; ?></td>
                                            <td><?php echo htmlspecialchars($planning['codeprocessus']); ?></td>
                                            <td><?php echo htmlspecialchars($planning['nomprocessus']); ?></td>
                                            <td><?php echo htmlspecialchars($planning['sponsorprocessus']); ?></td>
                                            <td><?php echo htmlspecialchars($planning['piloteprocessus']); ?></td>
                                            <td><?php echo htmlspecialchars($planning['copiloteprocessus']); ?></td>
                                            <td><?php echo date('d/m/Y H:i', strtotime($planning['date_creation_planning'])); ?></td>
                                            <?php if ($isAdmin): ?>
                                                <td>
                                                    
                                                    <button type="button" class="btn btn-danger btn-sm" onclick="confirmDelete(<?php echo $planning['idplanning']; ?>)">
                                                        <i class="fas fa-trash"></i> Supprimer
                                                    </button>
                                                </td>
                                            <?php endif; ?>
                                        </tr>

                            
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
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&filterAnnee=<?php echo $filterAnnee; ?>&filterMois=<?php echo $filterMois; ?>&filterSemaine=<?php echo $filterSemaine; ?>&filterProcessus=<?php echo $filterProcessus; ?>" aria-label="Previous">
                                            <span aria-hidden="true">&laquo;</span>
                                        </a>
                                    </li>
                                <?php endif; ?>

                                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>&filterAnnee=<?php echo $filterAnnee; ?>&filterMois=<?php echo $filterMois; ?>&filterSemaine=<?php echo $filterSemaine; ?>&filterProcessus=<?php echo $filterProcessus; ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>

                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&filterAnnee=<?php echo $filterAnnee; ?>&filterMois=<?php echo $filterMois; ?>&filterSemaine=<?php echo $filterSemaine; ?>&filterProcessus=<?php echo $filterProcessus; ?>" aria-label="Next">
                                            <span aria-hidden="true">&raquo;</span>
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

<?php include("pied.php"); ?>

<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- Select2 -->
<script src="plugins/select2/js/select2.full.min.js"></script>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<!-- AdminLTE App -->
<script src="dist/js/adminlte.min.js"></script>

<script>
$(document).ready(function() {
    $('.select2').select2({
        placeholder: "Sélectionner...",
        allowClear: true
    });
});

function confirmDelete(idplanning) {
    Swal.fire({
        title: 'Êtes-vous sûr?',
        text: "Vous ne pourrez pas revenir en arrière!",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Oui, supprimer!',
        cancelButtonText: 'Annuler'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = 'delete_planning.php?id=' + idplanning;
        }
    });
}

function exportToExcel() {
    // Récupérer les paramètres de filtrage actuels
    const params = new URLSearchParams(window.location.search);
    
    // Construire l'URL d'exportation
    let exportUrl = 'export_planning_excel.php?';
    
    if (params.get('filterAnnee')) exportUrl += 'filterAnnee=' + params.get('filterAnnee') + '&';
    if (params.get('filterMois')) exportUrl += 'filterMois=' + params.get('filterMois') + '&';
    if (params.get('filterSemaine')) exportUrl += 'filterSemaine=' + params.get('filterSemaine') + '&';
    if (params.get('filterProcessus')) exportUrl += 'filterProcessus=' + params.get('filterProcessus') + '&';
    
    window.location.href = exportUrl;
}
</script>