<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil et le codeserv de l'utilisateur connecté
$userProfile  = isset($_SESSION['profil'])    ? $_SESSION['profil']    : '';
$codeserv     = isset($_SESSION['codeserv'])  ? $_SESSION['codeserv']  : '';
$numat        = isset($_SESSION['numat'])     ? $_SESSION['numat']     : '';
$codedirec    = isset($_SESSION['codedirec']) ? $_SESSION['codedirec'] : '';

$isAdmin      = ($userProfile === 'Administrateur' || $codeserv == 8);
$isConsultant = ($userProfile === 'Consultant');

// Rediriger les utilisateurs non-autorisés (dashboard maîtrise = admin seulement)
// Les Consultants et Utilisateur_Power accèdent directement à maitrise_liste_document.php
if (!$isAdmin && !$isConsultant) {
    // Autoriser quand même l'accès en lecture filtrée
}

// Récupérer les années disponibles
$available_years = [date('Y')];
try {
    $years_sql = "SELECT DISTINCT YEAR(date_creation) as year FROM maitrise_doc_smq ORDER BY year DESC";
    $years_result = $pdo->query($years_sql);
    $available_years = $years_result->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    error_log("Erreur années: " . $e->getMessage());
}

// Récupérer les filtres
$selected_year = $_GET['year'] ?? date('Y');
$filterOrigine = $_GET['filterOrigine'] ?? '';
$filterDomaine = $_GET['filterDomaine'] ?? '';

// Récupérer les statistiques
$global_stats = [
    'total_documents' => 0,
    'total_creer' => 0,
    'total_reviser' => 0,
    'total_codifier' => 0,
    'total_maitrise' => 0,
    'total_externe' => 0,
    'total_interne' => 0,
    'total_mixte' => 0
];

try {
    $stats_sql = "SELECT 
        COUNT(*) as total_documents,
        SUM(CASE WHEN action_mene = 'CREER' THEN 1 ELSE 0 END) as total_creer,
        SUM(CASE WHEN action_mene = 'REVISER' THEN 1 ELSE 0 END) as total_reviser,
        SUM(CASE WHEN action_mene = 'CODIFIER' THEN 1 ELSE 0 END) as total_codifier,
        SUM(CASE WHEN action_mene = 'DOCUMENT_MAITRISE' THEN 1 ELSE 0 END) as total_maitrise,
        SUM(CASE WHEN utilisation = 'E' THEN 1 ELSE 0 END) as total_externe,
        SUM(CASE WHEN utilisation = 'I' THEN 1 ELSE 0 END) as total_interne,
        SUM(CASE WHEN utilisation = 'M' THEN 1 ELSE 0 END) as total_mixte
    FROM maitrise_doc_smq WHERE 1=1";
    
    $stats_params = [];
    
    // Consultant ET Utilisateur_Power voient toute leur direction
    $isDirectionView = ($isConsultant || $userProfile === 'Utilisateur_Power');
    if (!$isAdmin) {
        if ($isDirectionView) {
            // Filtrer par direction via JOIN service_anac → direction_anac
            $stats_sql = str_replace('FROM maitrise_doc_smq WHERE',
                'FROM maitrise_doc_smq LEFT JOIN service_anac sa2 ON sa2.codeserv=maitrise_doc_smq.codeserv LEFT JOIN direction_anac da2 ON da2.codedirec=sa2.codedirec WHERE',
                $stats_sql);
            $stats_sql .= " AND da2.codedirec = ?";
            $stats_params[] = $codedirec;
        } else {
            $stats_sql .= " AND codeserv = ?";
            $stats_params[] = $codeserv;
        }
    }
    
    if (!empty($selected_year) && $selected_year != 'all') {
        $stats_sql .= " AND YEAR(date_creation) = ?";
        $stats_params[] = $selected_year;
    }
    
    if (!empty($filterOrigine)) {
        $stats_sql .= " AND codeserv = ?";
        $stats_params[] = $filterOrigine;
    }
    
    if (!empty($filterDomaine)) {
        $stats_sql .= " AND iddomaine = ?";
        $stats_params[] = $filterDomaine;
    }
    
    $stmt = $pdo->prepare($stats_sql);
    $stmt->execute($stats_params);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($result) {
        $global_stats = array_map(function($value) {
            return $value ?? 0;
        }, $result);
    }
    
} catch (Exception $e) {
    error_log("Erreur statistiques: " . $e->getMessage());
}

// Récupérer les listes pour les filtres
$services = [];
$domaines = [];
try {
    $services = $pdo->query("SELECT codeserv, libserv FROM service_anac WHERE codeserv!=1 ORDER BY libserv ASC")->fetchAll(PDO::FETCH_ASSOC);
    $domaines = $pdo->query("SELECT iddomaine, nomdomaine FROM domaine ORDER BY nomdomaine ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Erreur listes: " . $e->getMessage());
}

// Calculer le taux de maîtrise
$taux_maitrise = $global_stats['total_documents'] > 0 ? 
    round(($global_stats['total_maitrise'] / $global_stats['total_documents']) * 100, 1) : 0;
?>

<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
</div>
<!-- /.sidebar -->
</aside>
<?php if ($isConsultant || $userProfile === 'Utilisateur_Power'): ?>
<!-- Bandeau Consultant -->
<style>.consultant-banner{background:linear-gradient(135deg,#17a2b8,#138496);color:white;padding:10px 20px;text-align:center;font-weight:600;font-size:14px;}</style>
<div class="consultant-banner">
    <i class="fas fa-building mr-2"></i>
    Tableau de bord documentaire — Vue Direction : <strong><?php echo htmlspecialchars($_SESSION['libdirec'] ?? ''); ?></strong>
</div>
<?php endif; ?>

<!-- Content Wrapper -->
<div class="content-wrapper">
    <!-- Content Header -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <center><strong><b>TABLEAU DE BORD DOCUMENTS</b></strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <!-- Filtres -->
            <div class="card card-default">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">Filtres d'Analyse</h3>
                </div>
                <div class="card-body">
                    <form method="GET" action="" class="row">
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Année</label>
                                <select name="year" class="form-control">
                                    <option value="all">Toutes les années</option>
                                    <?php foreach ($available_years as $year): ?>
                                        <option value="<?php echo $year; ?>" <?php echo $selected_year == $year ? 'selected' : ''; ?>>
                                            <?php echo $year; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Entité/Origine</label>
                                <select name="filterOrigine" class="form-control">
                                    <option value="">Toutes les entités</option>
                                    <?php foreach ($services as $service): ?>
                                        <option value="<?php echo $service['codeserv']; ?>" <?php echo $filterOrigine == $service['codeserv'] ? 'selected' : ''; ?>>
                                            <?php echo $service['libserv']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Domaine</label>
                                <select name="filterDomaine" class="form-control">
                                    <option value="">Tous les domaines</option>
                                    <?php foreach ($domaines as $domaine): ?>
                                        <option value="<?php echo $domaine['iddomaine']; ?>" <?php echo $filterDomaine == $domaine['iddomaine'] ? 'selected' : ''; ?>>
                                            <?php echo $domaine['nomdomaine']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group" style="margin-top: 32px;">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-filter"></i> Appliquer
                                </button>
                                <a href="?" class="btn btn-secondary">
                                    <i class="fas fa-undo"></i> Réinitialiser
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- KPIs Principaux -->
            <div class="row">
                <div class="col-md-2 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-primary"><i class="fas fa-file-alt"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Total Documents</span>
                            <span class="info-box-number"><?php echo $global_stats['total_documents']; ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-danger"><i class="fas fa-plus-circle"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Document à Créer</span>
                            <span class="info-box-number"><?php echo $global_stats['total_creer']; ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-warning"><i class="fas fa-edit"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Document à Réviser</span>
                            <span class="info-box-number"><?php echo $global_stats['total_reviser']; ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-info"><i class="fas fa-code"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Document à Codifier</span>
                            <span class="info-box-number"><?php echo $global_stats['total_codifier']; ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-success"><i class="fas fa-check-circle"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Document Maîtrisés</span>
                            <span class="info-box-number"><?php echo $global_stats['total_maitrise']; ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-purple"><i class="fas fa-chart-line"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Taux Maîtrise Documentaire</span>
                            <span class="info-box-number"><?php echo $taux_maitrise; ?>%</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Graphiques -->
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Répartition par Action à mener</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart-container" style="height: 300px;">
                                <canvas id="actionChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Répartition par Utilisation</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart-container" style="height: 300px;">
                                <canvas id="usageChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Informations détaillées -->
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Utilisation des Documents</h3>
                        </div>
                        <div class="card-body">
                            <div class="row text-center">
                                <div class="col-4">
                                    <div class="small-box bg-purple">
                                        <div class="inner">
                                            <h3><?php echo $global_stats['total_externe']; ?></h3>
                                            <p>Externe</p>
                                        </div>
                                        <div class="icon">
                                            <i class="fas fa-external-link-alt"></i>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="small-box bg-pink">
                                        <div class="inner">
                                            <h3><?php echo $global_stats['total_interne']; ?></h3>
                                            <p>Interne</p>
                                        </div>
                                        <div class="icon">
                                            <i class="fas fa-home"></i>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="small-box bg-orange">
                                        <div class="inner">
                                            <h3><?php echo $global_stats['total_mixte']; ?></h3>
                                            <p>Mixte(Externe + Interne)</p>
                                        </div>
                                        <div class="icon">
                                            <i class="fas fa-blender-phone"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Synthèse Analytique</h3>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-info">
                                <h4><i class="icon fas fa-info"></i> Période d'analyse</h4>
                                <p>
                                    <strong>Année :</strong> 
                                    <?php echo $selected_year == 'all' ? 'Toutes années' : $selected_year; ?>
                                </p>
                                <?php if (!empty($filterOrigine)): ?>
                                    <p><strong>Entité filtrée :</strong> 
                                        <?php 
                                        $selected_service = array_filter($services, function($s) use ($filterOrigine) {
                                            return $s['codeserv'] == $filterOrigine;
                                        });
                                        if (!empty($selected_service)) {
                                            echo reset($selected_service)['libserv'];
                                        }
                                        ?>
                                    </p>
                                <?php endif; ?>
                                <?php if (!empty($filterDomaine)): ?>
                                    <p><strong>Domaine filtré :</strong> 
                                        <?php 
                                        $selected_domaine = array_filter($domaines, function($d) use ($filterDomaine) {
                                            return $d['iddomaine'] == $filterDomaine;
                                        });
                                        if (!empty($selected_domaine)) {
                                            echo reset($selected_domaine)['nomdomaine'];
                                        }
                                        ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <div class="alert alert-success">
                                <h4><i class="icon fas fa-chart-line"></i> Performance</h4>
                                <p><strong>Taux de maîtrise :</strong> <?php echo $taux_maitrise; ?>%</p>
                                <p><strong>Total documents analysés :</strong> <?php echo $global_stats['total_documents']; ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Statistiques avancées -->
            <div class="row">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Répartition par Action (Détails)</h3>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="progress-group">
                                       A Créer
                                        <span class="float-right"><b><?php echo $global_stats['total_creer']; ?></b></span>
                                        <div class="progress progress-sm">
                                            <div class="progress-bar bg-danger" style="width: <?php echo $global_stats['total_documents'] > 0 ? ($global_stats['total_creer'] / $global_stats['total_documents'] * 100) : 0; ?>%"></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="progress-group">
                                        A Réviser
                                        <span class="float-right"><b><?php echo $global_stats['total_reviser']; ?></b></span>
                                        <div class="progress progress-sm">
                                            <div class="progress-bar bg-warning" style="width: <?php echo $global_stats['total_documents'] > 0 ? ($global_stats['total_reviser'] / $global_stats['total_documents'] * 100) : 0; ?>%"></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="progress-group">
                                        A Codifier
                                        <span class="float-right"><b><?php echo $global_stats['total_codifier']; ?></b></span>
                                        <div class="progress progress-sm">
                                            <div class="progress-bar bg-info" style="width: <?php echo $global_stats['total_documents'] > 0 ? ($global_stats['total_codifier'] / $global_stats['total_documents'] * 100) : 0; ?>%"></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="progress-group">
                                        Maîtriser
                                        <span class="float-right"><b><?php echo $global_stats['total_maitrise']; ?></b></span>
                                        <div class="progress progress-sm">
                                            <div class="progress-bar bg-success" style="width: <?php echo $global_stats['total_documents'] > 0 ? ($global_stats['total_maitrise'] / $global_stats['total_documents'] * 100) : 0; ?>%"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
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
<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
    // Graphique de répartition par action
    var actionCtx = document.getElementById('actionChart').getContext('2d');
    var actionChart = new Chart(actionCtx, {
        type: 'doughnut',
        data: {
            labels: ['Créer', 'Réviser', 'Codifier', 'Maîtriser'],
            datasets: [{
                data: [
                    <?php echo $global_stats['total_creer']; ?>,
                    <?php echo $global_stats['total_reviser']; ?>,
                    <?php echo $global_stats['total_codifier']; ?>,
                    <?php echo $global_stats['total_maitrise']; ?>
                ],
                backgroundColor: [
                    '#dc3545',
                    '#ffc107',
                    '#17a2b8', 
                    '#28a745'
                ],
                borderWidth: 2,
                borderColor: '#fff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom'
                }
            }
        }
    });

    // Graphique de répartition par utilisation
    var usageCtx = document.getElementById('usageChart').getContext('2d');
    var usageChart = new Chart(usageCtx, {
        type: 'bar',
        data: {
            labels: ['Externe', 'Interne', 'Mixte'],
            datasets: [{
                label: 'Nombre de Documents',
                data: [
                    <?php echo $global_stats['total_externe']; ?>,
                    <?php echo $global_stats['total_interne']; ?>,
                    <?php echo $global_stats['total_mixte']; ?>
                ],
                backgroundColor: [
                    '#6f42c1',
                    '#e83e8c',
                    '#fd7e14'
                ],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1
                    }
                }
            }
        }
    });

    // Animation des petites boîtes
    $(document).ready(function() {
        $('.small-box').hover(
            function() {
                $(this).css('transform', 'translateY(-5px)');
            },
            function() {
                $(this).css('transform', 'translateY(0)');
            }
        );
    });
</script>

<style>
    .bg-purple {
        background-color: #6f42c1 !important;
        color: white;
    }
    .bg-pink {
        background-color: #e83e8c !important;
        color: white;
    }
    .bg-orange {
        background-color: #fd7e14 !important;
        color: white;
    }
    .chart-container {
        position: relative;
    }
    .progress-group {
        margin-bottom: 1rem;
    }
</style>