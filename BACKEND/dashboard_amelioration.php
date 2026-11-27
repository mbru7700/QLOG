<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Récupérer les années disponibles pour le filtre (basé sur date_fin_prevue)
$years = $pdo->query("SELECT DISTINCT YEAR(date_fin_prevue) as year
                     FROM plan_amelioration_continu_smq
                     WHERE date_fin_prevue IS NOT NULL AND date_fin_prevue != '0000-00-00'
                     UNION 
                     SELECT DISTINCT YEAR(date_report_1) as year
                     FROM plan_amelioration_continu_smq
                     WHERE date_report_1 IS NOT NULL AND date_report_1 != '0000-00-00'
                     UNION 
                     SELECT DISTINCT YEAR(date_report_2) as year
                     FROM plan_amelioration_continu_smq
                     WHERE date_report_2 IS NOT NULL AND date_report_2 != '0000-00-00'
                     ORDER BY year DESC")->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les filtres
$selectedYear = isset($_GET['filterYear']) ? $_GET['filterYear'] : date('Y');
$filterOrigine = isset($_GET['filterOrigine']) ? $_GET['filterOrigine'] : '';
$filterProcessus = isset($_GET['filterProcessus']) ? $_GET['filterProcessus'] : '';
$filterNature = isset($_GET['filterNature']) ? $_GET['filterNature'] : '';
$filterStatut = isset($_GET['filterStatut']) ? $_GET['filterStatut'] : '';

// Récupérer les listes pour les filtres
$origines = $pdo->query("SELECT idorigine_source, source FROM origine_source_smq ORDER BY source ASC")->fetchAll(PDO::FETCH_ASSOC);
$processus = $pdo->query("SELECT idprocessus, nomprocessus, codeprocessus FROM processus_smq ORDER BY nomprocessus ASC")->fetchAll(PDO::FETCH_ASSOC);
$natures = ['AU', 'NC', 'PA', 'PS'];
$statuts = ['Ouvert', 'Terminé', 'Clôturé', 'Annulé', 'Suspendue'];

// Construire la clause WHERE pour les filtres
$whereConditions = ["(YEAR(pac.date_fin_prevue) = ? OR YEAR(pac.date_report_1) = ? OR YEAR(pac.date_report_2) = ?)"];
$queryParams = [$selectedYear, $selectedYear, $selectedYear];

if (!$isAdmin) {
    $whereConditions[] = "ps.codeserv = ?";
    $queryParams[] = $codeserv;
}
if (!empty($filterOrigine)) {
    $whereConditions[] = "pac.idorigine_source = ?";
    $queryParams[] = $filterOrigine;
}
if (!empty($filterProcessus)) {
    $whereConditions[] = "pac.idprocessus = ?";
    $queryParams[] = $filterProcessus;
}
if (!empty($filterNature)) {
    $whereConditions[] = "pac.nature_constat = ?";
    $queryParams[] = $filterNature;
}
if (!empty($filterStatut)) {
    $whereConditions[] = "pac.statut = ?";
    $queryParams[] = $filterStatut;
}
$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// Requête pour les statistiques par statut
$stats_sql = "SELECT statut, COUNT(*) as count
              FROM plan_amelioration_continu_smq pac
              LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
              $whereClause
              GROUP BY statut";
$stmt = $pdo->prepare($stats_sql);
$stmt->execute($queryParams);
$stats_by_status = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Initialiser les statistiques
$stats_data = [
    'Ouvert' => 0,
    'Terminé' => 0,
    'Clôturé' => 0,
    'Annulé' => 0,
    'Suspendue' => 0
];
foreach ($stats_by_status as $stat) {
    $stats_data[$stat['statut']] = $stat['count'];
}

// Statistiques par nature
$nature_sql = "SELECT nature_constat, COUNT(*) as count
               FROM plan_amelioration_continu_smq pac
               LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
               $whereClause
               GROUP BY nature_constat";
$stmt = $pdo->prepare($nature_sql);
$stmt->execute($queryParams);
$stats_by_nature = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistiques par mois pour le graphique (basé sur date_fin_prevue)
$monthly_sql = "SELECT
                MONTH(date_fin_prevue) as month,
                COUNT(*) as total,
                SUM(CASE WHEN statut IN ('Terminé', 'Clôturé') THEN 1 ELSE 0 END) as realises,
                SUM(CASE WHEN statut NOT IN ('Terminé', 'Clôturé', 'Annulé') THEN 1 ELSE 0 END) as ouverts
                FROM plan_amelioration_continu_smq pac
                LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                $whereClause
                GROUP BY MONTH(date_fin_prevue) ORDER BY month";
$stmt = $pdo->prepare($monthly_sql);
$stmt->execute($queryParams);
$monthly_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Préparer les données pour le graphique
$months = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jun', 'Jul', 'Aoû', 'Sep', 'Oct', 'Nov', 'Déc'];
$monthly_totals = array_fill(0, 12, 0);
$monthly_realises = array_fill(0, 12, 0);
$monthly_ouverts = array_fill(0, 12, 0);
foreach ($monthly_stats as $stat) {
    $month_index = $stat['month'] - 1;
    $monthly_totals[$month_index] = $stat['total'];
    $monthly_realises[$month_index] = $stat['realises'];
    $monthly_ouverts[$month_index] = $stat['ouverts'];
}

// CALCULS CORRIGÉS POUR LA RÉALISATION ET CLÔTURE
$total_plans_sql = "SELECT COUNT(*) as total
              FROM plan_amelioration_continu_smq pac
              LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
              $whereClause";
$stmt = $pdo->prepare($total_plans_sql);
$stmt->execute($queryParams);
$total_plans = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Actions réalisées = Terminé + Clôturé
$actions_realisees = $stats_data['Terminé'] + $stats_data['Clôturé'];

// Actions clôturées = Clôturé uniquement
$actions_cloturees = $stats_data['Clôturé'];

// Taux réalisation = (Réalisées / Total) × 100
$taux_realisation = $total_plans > 0 ? round(($actions_realisees / $total_plans) * 100, 2) : 0;

// Taux clôture = (Clôturées / Réalisées) × 100
$taux_cloture = $actions_realisees > 0 ? round(($actions_cloturees / $actions_realisees) * 100, 2) : 0;

// Plans en retard - CALCUL CORRIGÉ
$retard_sql = "SELECT COUNT(*) as count
               FROM plan_amelioration_continu_smq pac
               LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
               WHERE pac.statut NOT IN ('Terminé', 'Clôturé', 'Annulé')
               AND (
                   (pac.date_fin_prevue IS NOT NULL AND pac.date_fin_prevue != '0000-00-00' AND pac.date_fin_prevue < CURDATE()) OR
                   (pac.date_report_1 IS NOT NULL AND pac.date_report_1 != '0000-00-00' AND pac.date_report_1 < CURDATE()) OR
                   (pac.date_report_2 IS NOT NULL AND pac.date_report_2 != '0000-00-00' AND pac.date_report_2 < CURDATE())
               )
               AND (YEAR(pac.date_fin_prevue) = ? OR YEAR(pac.date_report_1) = ? OR YEAR(pac.date_report_2) = ?)";
$retard_params = [$selectedYear, $selectedYear, $selectedYear];

if (!$isAdmin) {
    $retard_sql .= " AND ps.codeserv = ?";
    $retard_params[] = $codeserv;
}
if (!empty($filterOrigine)) {
    $retard_sql .= " AND pac.idorigine_source = ?";
    $retard_params[] = $filterOrigine;
}
if (!empty($filterProcessus)) {
    $retard_sql .= " AND pac.idprocessus = ?";
    $retard_params[] = $filterProcessus;
}
if (!empty($filterNature)) {
    $retard_sql .= " AND pac.nature_constat = ?";
    $retard_params[] = $filterNature;
}
if (!empty($filterStatut)) {
    $retard_sql .= " AND pac.statut = ?";
    $retard_params[] = $filterStatut;
}

$stmt = $pdo->prepare($retard_sql);
$stmt->execute($retard_params);
$plans_retard = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Plans ouverts (ni Terminé ni Clôturé)
$plans_ouverts = $stats_data['Ouvert'] + $stats_data['Suspendue'];

// Derniers plans ajoutés
$recent_sql = "SELECT pac.idpac, pac.description_constat, pac.statut, pac.nature_constat,
                      pac.date_fin_prevue, pac.date_report_1, pac.date_report_2,
                      ps.nomprocessus, os.source
               FROM plan_amelioration_continu_smq pac
               LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
               LEFT JOIN origine_source_smq os ON os.idorigine_source = pac.idorigine_source
               $whereClause
               ORDER BY pac.date_fin_prevue DESC LIMIT 5";
$stmt = $pdo->prepare($recent_sql);
$stmt->execute($queryParams);
$recent_plans = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistiques par processus
$processus_sql = "SELECT ps.nomprocessus, COUNT(*) as count
                  FROM plan_amelioration_continu_smq pac
                  LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                  $whereClause
                  GROUP BY ps.nomprocessus ORDER BY count DESC LIMIT 8";
$stmt = $pdo->prepare($processus_sql);
$stmt->execute($queryParams);
$stats_by_processus = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistiques détaillées par nature
$nature_details = [
    'AU' => 0,
    'NC' => 0,
    'PA' => 0,
    'PS' => 0
];
foreach ($stats_by_nature as $nature) {
    $nature_details[$nature['nature_constat']] = $nature['count'];
}
?>

<!-- Sidebar Menu -->
<?php include("menu.php"); ?>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<!-- Font Awesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

<style>
    .dashboard-card {
        background: white;
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 20px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        border-left: 4px solid #03224c;
    }

    .stat-card {
        text-align: center;
        padding: 15px;
        border-radius: 8px;
        color: white;
        margin-bottom: 15px;
    }

    .stat-number {
        font-size: 2rem;
        font-weight: bold;
        margin: 10px 0;
    }

    .stat-label {
        font-size: 0.9rem;
        opacity: 0.9;
    }

    .progress {
        height: 8px;
        margin: 10px 0;
    }

    .chart-container {
        position: relative;
        height: 300px;
        width: 100%;
    }

    .small-chart-container {
        position: relative;
        height: 250px;
        width: 100%;
    }

    .badge-statut {
        font-size: 0.75rem;
        padding: 4px 8px;
        border-radius: 12px;
        font-weight: bold;
    }

    .badge-ouvert { background-color: #17a2b8; color: white; }
    .badge-termine { background-color: #28a745; color: white; }
    .badge-cloture { background-color: #6c757d; color: white; }
    .badge-annule { background-color: #dc3545; color: white; }
    .badge-suspendue { background-color: #ffc107; color: #212529; }

    .badge-nature {
        font-size: 0.7rem;
        padding: 3px 6px;
        border-radius: 10px;
        font-weight: bold;
    }

    .badge-AU { background-color: #007bff; color: white; }
    .badge-NC { background-color: #dc3545; color: white; }
    .badge-PA { background-color: #ffc107; color: #212529; }
    .badge-PS { background-color: #6f42c1; color: white; }

    .retard-card {
        background: linear-gradient(135deg, #dc3545, #c82333);
        color: white;
    }

    .success-card {
        background: linear-gradient(135deg, #28a745, #20c997);
        color: white;
    }

    .warning-card {
        background: linear-gradient(135deg, #ffc107, #fd7e14);
        color: white;
    }

    .info-card {
        background: linear-gradient(135deg, #17a2b8, #6f42c1);
        color: white;
    }

    .primary-card {
        background: linear-gradient(135deg, #03224c, #1e4a8e);
        color: white;
    }

    .recent-plan-item {
        border-left: 3px solid #03224c;
        padding: 10px 15px;
        margin-bottom: 10px;
        background: #f8f9fa;
        border-radius: 0 5px 5px 0;
    }

    .plan-description {
        font-size: 0.9rem;
        color: #495057;
        margin-bottom: 5px;
    }

    .plan-meta {
        font-size: 0.8rem;
        color: #6c757d;
    }

    .processus-bar {
        display: flex;
        align-items: center;
        margin-bottom: 8px;
    }

    .processus-name {
        flex: 0 0 120px;
        font-size: 0.8rem;
    }

    .processus-bar-inner {
        flex: 1;
        background: #e9ecef;
        border-radius: 4px;
        overflow: hidden;
    }

    .processus-bar-fill {
        height: 20px;
        background: linear-gradient(90deg, #03224c, #1e4a8e);
        border-radius: 4px;
        transition: width 0.3s ease;
    }

    .processus-count {
        flex: 0 0 30px;
        text-align: right;
        font-size: 0.8rem;
        font-weight: bold;
        color: #03224c;
    }

    .filter-section {
        background: #f8f9fa;
        padding: 15px;
        border-radius: 8px;
        margin-bottom: 20px;
        border: 1px solid #dee2e6;
    }

    .filter-row {
        margin-bottom: 10px;
    }

    .filter-label {
        font-weight: bold;
        color: #03224c;
        margin-bottom: 5px;
    }

    .small-box {
        border-radius: 0.25rem;
        box-shadow: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
        transition: transform 0.3s ease;
        margin-bottom: 15px;
    }

    .small-box:hover {
        transform: translateY(-5px);
    }

    .progress-group {
        margin-bottom: 1rem;
    }

    .realisation-stats {
        background: linear-gradient(135deg, #20c997, #17a2b8) !important;
    }

    .cloture-stats {
        background: linear-gradient(135deg, #6f42c1, #5a2d91) !important;
    }

    .stats-details {
        margin-top: 15px;
        padding: 10px;
        background: #f8f9fa;
        border-radius: 5px;
        font-size: 0.85rem;
    }

    .stats-detail-item {
        display: flex;
        justify-content: space-between;
        margin-bottom: 5px;
        padding: 3px 0;
        border-bottom: 1px solid #dee2e6;
    }

    .stats-detail-item:last-child {
        border-bottom: none;
    }
</style>

<!-- /.sidebar -->
</aside>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <strong>Tableau de Bord - Plans d'Amélioration Continue <i>(Bussiness Intelligence)</i></strong>
                        </font>
                    </h1>
                    <small class="text-muted">Analyse basée sur les dates de fin prévue et reports des plans</small>
                </div>
            </div>
        </div>
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <!-- Section Filtres -->
            <div class="dashboard-card">
                <h5 style="color:#03224c; border-bottom: 2px solid #03224c; padding-bottom: 10px;">
                    <i class="fas fa-filter mr-2"></i>Filtres d'Analyse
                </h5>

                <form method="GET" action="" id="filterForm">
                    <div class="row filter-row">
                        <!-- Filtre Année -->
                        <div class="col-md-3">
                            <div class="form-group">
                                <label class="filter-label">Année</label>
                                <select name="filterYear" id="filterYear" class="form-control select2">
                                    <option value="">Toutes les années</option>
                                    <?php foreach ($years as $year): ?>
                                        <option value="<?php echo $year['year']; ?>" <?php echo ($selectedYear == $year['year']) ? 'selected' : ''; ?>>
                                            <?php echo $year['year']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- Origine/Source -->
                        <div class="col-md-3">
                            <div class="form-group">
                                <label class="filter-label">Origine/Source</label>
                                <select name="filterOrigine" class="form-control select2">
                                    <option value="">Toutes les origines</option>
                                    <?php foreach ($origines as $origine): ?>
                                        <option value="<?php echo $origine['idorigine_source']; ?>" <?php echo ($filterOrigine == $origine['idorigine_source']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($origine['source']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- Processus -->
                        <div class="col-md-3">
                            <div class="form-group">
                                <label class="filter-label">Processus</label>
                                <select name="filterProcessus" class="form-control select2">
                                    <option value="">Tous les processus</option>
                                    <?php foreach ($processus as $proc): ?>
                                        <option value="<?php echo $proc['idprocessus']; ?>" <?php echo ($filterProcessus == $proc['idprocessus']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($proc['codeprocessus'] . ' - ' . $proc['nomprocessus']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- Nature -->
                        <div class="col-md-3">
                            <div class="form-group">
                                <label class="filter-label">Nature</label>
                                <select name="filterNature" class="form-control select2">
                                    <option value="">Toutes les natures</option>
                                    <?php foreach ($natures as $nature): ?>
                                        <option value="<?php echo $nature; ?>" <?php echo ($filterNature == $nature) ? 'selected' : ''; ?>>
                                            <?php echo $nature; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- Statut -->
                        <div class="col-md-3">
                            <div class="form-group">
                                <label class="filter-label">Statut</label>
                                <select name="filterStatut" class="form-control select2">
                                    <option value="">Tous les statuts</option>
                                    <?php foreach ($statuts as $statut): ?>
                                        <option value="<?php echo $statut; ?>" <?php echo ($filterStatut == $statut) ? 'selected' : ''; ?>>
                                            <?php echo $statut; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-12 text-right">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-filter"></i> Appliquer les Filtres
                            </button>
                            <a href="dashboard_amelioration.php" class="btn btn-secondary">
                                <i class="fas fa-undo"></i> Réinitialiser
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Cartes de statistiques principales -->
            <div class="row">
                <div class="col-md-2">
                    <div class="stat-card primary-card">
                        <i class="fas fa-chart-line fa-2x"></i>
                        <div class="stat-number"><?php echo $total_plans; ?></div>
                        <div class="stat-label">Total du PAC Enregistré</div>
                        <small><i>Année <?php echo $selectedYear ?: 'toutes'; ?></i></small>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card realisation-stats">
                        <i class="fas fa-check-circle fa-2x"></i>
                        <div class="stat-number"><?php echo $actions_realisees; ?></div>
                        <div class="stat-label">Actions Réalisées</div>
                        <small><i>Terminé + Clôturé</i></small>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card cloture-stats">
                        <i class="fas fa-flag-checkered fa-2x"></i>
                        <div class="stat-number"><?php echo $actions_cloturees; ?></div>
                        <div class="stat-label">Actions Clôturées</div>
                        <small><i>Clôturé uniquement</i></small>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card success-card">
                        <i class="fas fa-percentage fa-2x"></i>
                        <div class="stat-number"><?php echo $taux_realisation; ?>%</div>
                        <div class="stat-label">Taux Réalisation</div>
                        <small><i>Réalisées / Total</i></small>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card info-card">
                        <i class="fas fa-chart-pie fa-2x"></i>
                        <div class="stat-number"><?php echo $taux_cloture; ?>%</div>
                        <div class="stat-label">Taux Clôture</div>
                        <small><i>Clôturées / Réalisées</i></small>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card retard-card">
                        <i class="fas fa-exclamation-triangle fa-2x"></i>
                        <div class="stat-number"><?php echo $plans_retard; ?></div>
                        <div class="stat-label">Actions en Retard</div>
                        <small><i>Délai dépassé</i></small>
                    </div>
                </div>
            </div>

            <!-- Indicateurs de Performance -->
            <div class="row">
                <div class="col-md-6">
                    <div class="dashboard-card">
                        <h5 style="color:#03224c; border-bottom: 2px solid #03224c; padding-bottom: 10px;">
                            <i class="fas fa-chart-line mr-2"></i>Taux de Réalisation
                        </h5>
                        <div class="progress-group">
                            <strong>Réalisation globale du PAC</strong>
                            <span class="float-right"><b><?php echo $taux_realisation; ?>%</b></span>
                            <div class="progress progress-lg">
                                <div class="progress-bar bg-success" style="width: <?php echo $taux_realisation; ?>%">
                                    <?php echo $taux_realisation; ?>%
                                </div>
                            </div>
                            <small><?php echo $actions_realisees; ?> plans réalisés sur <?php echo $total_plans; ?> plans au total</small>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="dashboard-card">
                        <h5 style="color:#03224c; border-bottom: 2px solid #03224c; padding-bottom: 10px;">
                            <i class="fas fa-flag-checkered mr-2"></i>Taux de Clôture
                        </h5>
                        <div class="progress-group">
                            <strong>Clôture des actions réalisées</strong>
                            <span class="float-right"><b><?php echo $taux_cloture; ?>%</b></span>
                            <div class="progress progress-lg">
                                <div class="progress-bar bg-info" style="width: <?php echo $taux_cloture; ?>%">
                                    <?php echo $taux_cloture; ?>%
                                </div>
                            </div>
                            <small><?php echo $actions_cloturees; ?> plans clôturés sur <?php echo $actions_realisees; ?> plans réalisés</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Graphiques et détails -->
            <div class="row">
                <!-- Graphique d'évolution mensuelle -->
                <div class="col-md-8">
                    <div class="dashboard-card">
                        <h5 style="color:#03224c; border-bottom: 2px solid #03224c; padding-bottom: 10px;">
                            <i class="fas fa-chart-bar mr-2"></i>Évolution Mensuelle des Plans - Année <?php echo $selectedYear ?: 'toutes'; ?>
                        </h5>
                        <div class="chart-container">
                            <canvas id="monthlyChart"></canvas>
                        </div>
                    </div>
                </div>
                <!-- Répartition par statut -->
                <div class="col-md-4">
                    <div class="dashboard-card">
                        <h5 style="color:#03224c; border-bottom: 2px solid #03224c; padding-bottom: 10px;">
                            <i class="fas fa-chart-pie mr-2"></i>Répartition par Statut
                        </h5>
                        <div class="chart-container">
                            <canvas id="statusChart"></canvas>
                        </div>
                        <!-- Détails des actions réalisées -->
                        <div class="stats-details">
                            <div class="stats-detail-item">
                                <span><strong>Actions Réalisées:</strong></span>
                                <span><?php echo $actions_realisees; ?> (<?php echo $taux_realisation; ?>%)</span>
                            </div>
                            <div class="stats-detail-item">
                                <span>→ Terminés:</span>
                                <span><?php echo $stats_data['Terminé']; ?></span>
                            </div>
                            <div class="stats-detail-item">
                                <span>→ Clôturés:</span>
                                <span><?php echo $stats_data['Clôturé']; ?></span>
                            </div>
                            <div class="stats-detail-item">
                                <span><strong>Actions Clôturées:</strong></span>
                                <span><?php echo $actions_cloturees; ?> (<?php echo $taux_cloture; ?>%)</span>
                            </div>
                            <div class="stats-detail-item">
                                <span><strong>En cours:</strong></span>
                                <span><?php echo $plans_ouverts; ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <!-- Statistiques par nature -->
                <div class="col-md-4">
                    <div class="dashboard-card">
                        <h5 style="color:#03224c; border-bottom: 2px solid #03224c; padding-bottom: 10px;">
                            <i class="fas fa-tags mr-2"></i>Répartition par Nature
                        </h5>
                        <div class="small-chart-container">
                            <canvas id="natureChart"></canvas>
                        </div>
                    </div>
                </div>
                <!-- Top processus -->
                <div class="col-md-4">
                    <div class="dashboard-card">
                        <h5 style="color:#03224c; border-bottom: 2px solid #03224c; padding-bottom: 10px;">
                            <i class="fas fa-project-diagram mr-2"></i>Top Processus
                        </h5>
                        <div id="processusStats">
                            <?php if (!empty($stats_by_processus)): ?>
                                <?php
                                $max_count = max(array_column($stats_by_processus, 'count'));
                                foreach ($stats_by_processus as $processus):
                                    $percentage = $max_count > 0 ? ($processus['count'] / $max_count) * 100 : 0;
                                ?>
                                    <div class="processus-bar">
                                        <div class="processus-name" title="<?php echo htmlspecialchars($processus['nomprocessus']); ?>">
                                            <?php echo htmlspecialchars(substr($processus['nomprocessus'], 0, 15)); ?>
                                            <?php echo strlen($processus['nomprocessus']) > 15 ? '...' : ''; ?>
                                        </div>
                                        <div class="processus-bar-inner">
                                            <div class="processus-bar-fill" style="width: <?php echo $percentage; ?>%"></div>
                                        </div>
                                        <div class="processus-count"><?php echo $processus['count']; ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center text-muted py-4">
                                    <i class="fas fa-inbox fa-2x mb-3"></i>
                                    <p>Aucun processus trouvé</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <!-- Derniers plans ajoutés -->
                <div class="col-md-4">
                    <div class="dashboard-card">
                        <h5 style="color:#03224c; border-bottom: 2px solid #03224c; padding-bottom: 10px;">
                            <i class="fas fa-history mr-2"></i>Derniers Plans (Fin prévue)
                        </h5>
                        <div id="recentPlans">
                            <?php if (!empty($recent_plans)): ?>
                                <?php foreach ($recent_plans as $plan): ?>
                                    <div class="recent-plan-item">
                                        <div class="plan-description">
                                            <strong>#<?php echo $plan['idpac']; ?></strong> -
                                            <?php echo htmlspecialchars(substr($plan['description_constat'], 0, 60)); ?>
                                            <?php echo strlen($plan['description_constat']) > 60 ? '...' : ''; ?>
                                        </div>
                                        <div class="plan-meta">
                                            <span class="badge-statut badge-<?php echo strtolower($plan['statut']); ?>">
                                                <?php echo $plan['statut']; ?>
                                            </span>
                                            <span class="badge-nature badge-<?php echo $plan['nature_constat']; ?>">
                                                <?php echo $plan['nature_constat']; ?>
                                            </span>
                                            <br>
                                            <small>
                                                <i class="fas fa-project-diagram"></i> <?php echo htmlspecialchars(substr($plan['nomprocessus'], 0, 20)); ?>... |
                                                <i class="fas fa-calendar"></i>
                                                <?php echo $plan['date_fin_prevue'] ? date('d/m/Y', strtotime($plan['date_fin_prevue'])) : 'N/A'; ?>
                                            </small>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center text-muted py-4">
                                    <i class="fas fa-inbox fa-2x mb-3"></i>
                                    <p>Aucun plan trouvé pour <?php echo $selectedYear ?: 'cette période'; ?></p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Répartition par Nature (Détails) -->
            <div class="row">
                <div class="col-md-12">
                    <div class="dashboard-card">
                        <h5 style="color:#03224c; border-bottom: 2px solid #03224c; padding-bottom: 10px;">
                            <i class="fas fa-chart-pie mr-2"></i>Répartition par Nature - Détails
                        </h5>
                        <div class="row text-center">
                            <div class="col-md-3">
                                <div class="small-box bg-primary">
                                    <div class="inner">
                                        <h3><?php echo $nature_details['AU']; ?></h3>
                                        <p>Amélioration Utilisateur (AU)</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-user-check"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="small-box bg-danger">
                                    <div class="inner">
                                        <h3><?php echo $nature_details['NC']; ?></h3>
                                        <p>Non-Conformité (NC)</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-exclamation-triangle"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="small-box bg-warning">
                                    <div class="inner">
                                        <h3><?php echo $nature_details['PA']; ?></h3>
                                        <p>Piste(s) d'amélioration (PA)</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-tasks"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="small-box bg-info">
                                    <div class="inner">
                                        <h3><?php echo $nature_details['PS']; ?></h3>
                                        <p>Point(s) Sensibles (PS)</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-cogs"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Actions rapides -->
            <div class="row">
                <div class="col-md-12">
                    <div class="dashboard-card">
                        <h5 style="color:#03224c; border-bottom: 2px solid #03224c; padding-bottom: 10px;">
                            <i class="fas fa-bolt mr-2"></i>Actions Rapides
                        </h5>
                        <div class="row text-center">
                            <div class="col-md-3">
                                <a href="plan_amelioration_smq.php" class="btn btn-primary btn-block">
                                    <i class="fas fa-list mr-2"></i>Voir tous les plans
                                </a>
                            </div>
                            <div class="col-md-3">
                                <a href="plan_amelioration_smq.php" class="btn btn-success btn-block">
                                    <i class="fas fa-plus mr-2"></i>Nouveau PAC
                                </a>
                            </div>
                            <div class="col-md-3">
                                <a href="extraction_plan_amelioration.php?filterYear=<?php echo $selectedYear; ?>" class="btn btn-info btn-block">
                                    <i class="fas fa-file-excel mr-2"></i>Export Excel
                                </a>
                            </div>
                            <div class="col-md-3">
                                <a href="plan_amelioration_smq.php?filterStatut=Ouvert&filterYear=<?php echo $selectedYear; ?>" class="btn btn-warning btn-block">
                                    <i class="fas fa-clock mr-2"></i>Plans en cours
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- Select2 JS -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
// Initialisation de Select2
$(document).ready(function() {
    $('.select2').select2({
        width: '100%'
    });

    // Soumettre automatiquement le formulaire lorsque l'année change
    document.getElementById('filterYear').addEventListener('change', function() {
        document.getElementById('filterForm').submit();
    });
});

// Graphique d'évolution mensuelle
const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
const monthlyChart = new Chart(monthlyCtx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode($months); ?>,
        datasets: [
            {
                label: 'Total des plans',
                data: <?php echo json_encode($monthly_totals); ?>,
                borderColor: '#03224c',
                backgroundColor: 'rgba(3, 34, 76, 0.1)',
                tension: 0.4,
                fill: true,
                borderWidth: 2
            },
            {
                label: 'Plans réalisés',
                data: <?php echo json_encode($monthly_realises); ?>,
                borderColor: '#28a745',
                backgroundColor: 'rgba(40, 167, 69, 0.1)',
                tension: 0.4,
                fill: true,
                borderWidth: 2
            },
            {
                label: 'Plans ouverts',
                data: <?php echo json_encode($monthly_ouverts); ?>,
                borderColor: '#ffc107',
                backgroundColor: 'rgba(255, 193, 7, 0.1)',
                tension: 0.4,
                fill: true,
                borderWidth: 2
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            title: {
                display: true,
                text: 'Évolution des plans par mois (date de fin prévue)'
            },
            legend: {
                position: 'top',
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                title: {
                    display: true,
                    text: 'Nombre de plans'
                }
            },
            x: {
                title: {
                    display: true,
                    text: 'Mois'
                }
            }
        }
    }
});

// Graphique des statuts - MODIFIÉ POUR INCLURE LES ACTIONS TERMINÉES
const statusCtx = document.getElementById('statusChart').getContext('2d');
const statusChart = new Chart(statusCtx, {
    type: 'doughnut',
    data: {
        labels: [
            'Actions terminées (réalisées)', 
            'Ouverts', 
            'Suspendus', 
            'Annulés'
        ],
        datasets: [{
            data: [
                <?php echo $actions_realisees; ?>,
                <?php echo $stats_data['Ouvert']; ?>,
                <?php echo $stats_data['Suspendue']; ?>,
                <?php echo $stats_data['Annulé']; ?>
            ],
            backgroundColor: [
                '#28a745',  // Vert pour les actions terminées
                '#17a2b8',  // Bleu pour les ouverts
                '#ffc107',  // Jaune pour les suspendus
                '#dc3545'   // Rouge pour les annulés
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
            },
            tooltip: {
                callbacks: {
                    label: function(context) {
                        const label = context.label || '';
                        const value = context.raw || 0;
                        const total = context.dataset.data.reduce((a, b) => a + b, 0);
                        const percentage = total > 0 ? Math.round((value / total) * 100) : 0;
                        
                        // Affichage spécial pour les actions terminées
                        if (label === 'Actions terminées (réalisées)') {
                            return `${label}: ${value} (${percentage}%) - Détail: Terminés: <?php echo $stats_data['Terminé']; ?>, Clôturés: <?php echo $stats_data['Clôturé']; ?>`;
                        }
                        
                        return `${label}: ${value} (${percentage}%)`;
                    }
                }
            }
        }
    }
});

// Graphique des natures
const natureCtx = document.getElementById('natureChart').getContext('2d');
// Préparer les données pour les natures
const natureData = {
    'AU': 0,
    'NC': 0,
    'PA': 0,
    'PS': 0
};
<?php foreach ($stats_by_nature as $nature): ?>
    natureData['<?php echo $nature['nature_constat']; ?>'] = <?php echo $nature['count']; ?>;
<?php endforeach; ?>
const natureChart = new Chart(natureCtx, {
    type: 'bar',
    data: {
        labels: ['AU', 'NC', 'PA', 'PS'],
        datasets: [{
            label: 'Nombre de plans',
            data: [
                natureData.AU,
                natureData.NC,
                natureData.PA,
                natureData.PS
            ],
            backgroundColor: [
                '#007bff',
                '#dc3545',
                '#ffc107',
                '#6f42c1'
            ],
            borderWidth: 1
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                display: false
            },
            title: {
                display: true,
                text: 'Répartition par nature de constat'
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                title: {
                    display: true,
                    text: 'Nombre de plans'
                }
            },
            x: {
                title: {
                    display: true,
                    text: 'Nature du constat'
                }
            }
        }
    }
});

// Animation des barres de processus
document.addEventListener('DOMContentLoaded', function() {
    const barFills = document.querySelectorAll('.processus-bar-fill');
    barFills.forEach(bar => {
        const originalWidth = bar.style.width;
        bar.style.width = '0%';
        setTimeout(() => {
            bar.style.width = originalWidth;
        }, 100);
    });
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

<?php include("pied.php"); ?>