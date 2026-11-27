<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil et le codeserv de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Récupérer les années disponibles
$available_years = [date('Y')];
try {
    $years_sql = "SELECT DISTINCT YEAR(date_soumission) as year FROM formulaire_reclamation_client_smq ORDER BY year DESC";
    $years_result = $pdo->query($years_sql);
    $available_years = $years_result->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    error_log("Erreur années: " . $e->getMessage());
}

// Récupérer les filtres
$selected_year = $_GET['year'] ?? date('Y');
$filterType = $_GET['filterType'] ?? '';
$filterEtat = $_GET['filterEtat'] ?? '';
$filterRecevabilite = $_GET['filterRecevabilite'] ?? '';

// Récupérer les statistiques globales
$global_stats = [
    'total_reclamations' => 0,
    'total_reclamations_an' => 0,
    'total_suggestions_an' => 0,
    'total_reclamations_resolues' => 0,
    'total_reclamations_en_cours' => 0,
    'total_reclamations_litige' => 0,
    'total_reclamations_recevables' => 0,
    'total_reclamations_non_recevables' => 0,
    'taux_resolution' => 0
];

try {
    // Statistiques globales
    $stats_sql = "SELECT
        COUNT(*) as total_reclamations,
        SUM(CASE WHEN type_reclamation = 'reclamation' THEN 1 ELSE 0 END) as total_reclamations_an,
        SUM(CASE WHEN type_reclamation = 'suggestion' THEN 1 ELSE 0 END) as total_suggestions_an,
        SUM(CASE WHEN etat_reclamation = 'Résolu' THEN 1 ELSE 0 END) as total_reclamations_resolues,
        SUM(CASE WHEN etat_reclamation = 'En cours' THEN 1 ELSE 0 END) as total_reclamations_en_cours,
        SUM(CASE WHEN etat_reclamation = 'Litige' THEN 1 ELSE 0 END) as total_reclamations_litige,
        SUM(CASE WHEN recevabilite = 'Oui' THEN 1 ELSE 0 END) as total_reclamations_recevables,
        SUM(CASE WHEN recevabilite = 'Non' THEN 1 ELSE 0 END) as total_reclamations_non_recevables
    FROM formulaire_reclamation_client_smq WHERE 1=1";

    $stats_params = [];

    if (!$isAdmin) {
        $stats_sql .= " AND codeserv = ?";
        $stats_params[] = $codeserv;
    }

    if (!empty($selected_year) && $selected_year != 'all') {
        $stats_sql .= " AND YEAR(date_soumission) = ?";
        $stats_params[] = $selected_year;
    }

    if (!empty($filterType)) {
        $stats_sql .= " AND type_reclamation = ?";
        $stats_params[] = $filterType;
    }

    if (!empty($filterEtat)) {
        $stats_sql .= " AND etat_reclamation = ?";
        $stats_params[] = $filterEtat;
    }

    if (!empty($filterRecevabilite)) {
        $stats_sql .= " AND recevabilite = ?";
        $stats_params[] = $filterRecevabilite;
    }

    $stmt = $pdo->prepare($stats_sql);
    $stmt->execute($stats_params);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($result) {
        $global_stats = array_merge($global_stats, $result);
        $global_stats['taux_resolution'] = $global_stats['total_reclamations'] > 0 ?
            round(($global_stats['total_reclamations_resolues'] / $global_stats['total_reclamations']) * 100, 1) : 0;
    }

} catch (Exception $e) {
    error_log("Erreur statistiques: " . $e->getMessage());
}

// Récupérer les données pour les graphiques
$reclamations_par_mois = [];
try {
    $mois_sql = "SELECT MONTH(date_soumission) as mois, COUNT(*) as count
                 FROM formulaire_reclamation_client_smq
                 WHERE 1=1";

    $mois_params = [];

    if (!$isAdmin) {
        $mois_sql .= " AND codeserv = ?";
        $mois_params[] = $codeserv;
    }

    if (!empty($selected_year) && $selected_year != 'all') {
        $mois_sql .= " AND YEAR(date_soumission) = ?";
        $mois_params[] = $selected_year;
    }

    if (!empty($filterType)) {
        $mois_sql .= " AND type_reclamation = ?";
        $mois_params[] = $filterType;
    }

    if (!empty($filterEtat)) {
        $mois_sql .= " AND etat_reclamation = ?";
        $mois_params[] = $filterEtat;
    }

    if (!empty($filterRecevabilite)) {
        $mois_sql .= " AND recevabilite = ?";
        $mois_params[] = $filterRecevabilite;
    }

    $mois_sql .= " GROUP BY MONTH(date_soumission) ORDER BY MONTH(date_soumission)";

    $stmt = $pdo->prepare($mois_sql);
    $stmt->execute($mois_params);
    $reclamations_par_mois = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Initialiser tous les mois à 0
    $mois_data = array_fill(1, 12, 0);
    foreach ($reclamations_par_mois as $item) {
        $mois_data[$item['mois']] = $item['count'];
    }
    $reclamations_par_mois = $mois_data;

} catch (Exception $e) {
    error_log("Erreur mois: " . $e->getMessage());
}

// Récupérer les données pour le graphique par type
$reclamations_par_type = [];
try {
    $type_sql = "SELECT type_reclamation, COUNT(*) as count
                 FROM formulaire_reclamation_client_smq
                 WHERE 1=1";

    $type_params = [];

    if (!$isAdmin) {
        $type_sql .= " AND codeserv = ?";
        $type_params[] = $codeserv;
    }

    if (!empty($selected_year) && $selected_year != 'all') {
        $type_sql .= " AND YEAR(date_soumission) = ?";
        $type_params[] = $selected_year;
    }

    if (!empty($filterEtat)) {
        $type_sql .= " AND etat_reclamation = ?";
        $type_params[] = $filterEtat;
    }

    if (!empty($filterRecevabilite)) {
        $type_sql .= " AND recevabilite = ?";
        $type_params[] = $filterRecevabilite;
    }

    $type_sql .= " GROUP BY type_reclamation";

    $stmt = $pdo->prepare($type_sql);
    $stmt->execute($type_params);
    $reclamations_par_type = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Initialiser les types
    $type_data = [
        'reclamation' => 0,
        'suggestion' => 0
    ];
    foreach ($reclamations_par_type as $item) {
        $type_data[$item['type_reclamation']] = $item['count'];
    }
    $reclamations_par_type = $type_data;

} catch (Exception $e) {
    error_log("Erreur type: " . $e->getMessage());
}

// Récupérer les données pour le graphique par état
$reclamations_par_etat = [];
try {
    $etat_sql = "SELECT etat_reclamation, COUNT(*) as count
                 FROM formulaire_reclamation_client_smq
                 WHERE 1=1";

    $etat_params = [];

    if (!$isAdmin) {
        $etat_sql .= " AND codeserv = ?";
        $etat_params[] = $codeserv;
    }

    if (!empty($selected_year) && $selected_year != 'all') {
        $etat_sql .= " AND YEAR(date_soumission) = ?";
        $etat_params[] = $selected_year;
    }

    if (!empty($filterType)) {
        $etat_sql .= " AND type_reclamation = ?";
        $etat_params[] = $filterType;
    }

    if (!empty($filterRecevabilite)) {
        $etat_sql .= " AND recevabilite = ?";
        $etat_params[] = $filterRecevabilite;
    }

    $etat_sql .= " GROUP BY etat_reclamation";

    $stmt = $pdo->prepare($etat_sql);
    $stmt->execute($etat_params);
    $reclamations_par_etat = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Initialiser les états
    $etat_data = [
        'Résolu' => 0,
        'En cours' => 0,
        'Litige' => 0
    ];
    foreach ($reclamations_par_etat as $item) {
        $etat_data[$item['etat_reclamation']] = $item['count'];
    }
    $reclamations_par_etat = $etat_data;

} catch (Exception $e) {
    error_log("Erreur état: " . $e->getMessage());
}

// Récupérer les données pour le graphique par recevabilité
$reclamations_par_recevabilite = [];
try {
    $recevabilite_sql = "SELECT recevabilite, COUNT(*) as count
                         FROM formulaire_reclamation_client_smq
                         WHERE 1=1";

    $recevabilite_params = [];

    if (!$isAdmin) {
        $recevabilite_sql .= " AND codeserv = ?";
        $recevabilite_params[] = $codeserv;
    }

    if (!empty($selected_year) && $selected_year != 'all') {
        $recevabilite_sql .= " AND YEAR(date_soumission) = ?";
        $recevabilite_params[] = $selected_year;
    }

    if (!empty($filterType)) {
        $recevabilite_sql .= " AND type_reclamation = ?";
        $recevabilite_params[] = $filterType;
    }

    if (!empty($filterEtat)) {
        $recevabilite_sql .= " AND etat_reclamation = ?";
        $recevabilite_params[] = $filterEtat;
    }

    $recevabilite_sql .= " GROUP BY recevabilite";

    $stmt = $pdo->prepare($recevabilite_sql);
    $stmt->execute($recevabilite_params);
    $reclamations_par_recevabilite = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Initialiser les recevabilités
    $recevabilite_data = [
        'Oui' => 0,
        'Non' => 0
    ];
    foreach ($reclamations_par_recevabilite as $item) {
        $recevabilite_data[$item['recevabilite']] = $item['count'];
    }
    $reclamations_par_recevabilite = $recevabilite_data;

} catch (Exception $e) {
    error_log("Erreur recevabilité: " . $e->getMessage());
}
?>
<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
</div>
<!-- /.sidebar -->
</aside>

<!-- Content Wrapper -->
<div class="content-wrapper">
    <!-- Content Header -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <center><strong><b>TABLEAU DE BORD RÉCLAMATIONS CLIENTS</b></strong></center>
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
                                <label>Type</label>
                                <select name="filterType" class="form-control">
                                    <option value="">Tous les types</option>
                                    <option value="reclamation" <?php echo $filterType == 'reclamation' ? 'selected' : ''; ?>>Réclamations</option>
                                    <option value="suggestion" <?php echo $filterType == 'suggestion' ? 'selected' : ''; ?>>Suggestions</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>État</label>
                                <select name="filterEtat" class="form-control">
                                    <option value="">Tous les états</option>
                                    <option value="Résolu" <?php echo $filterEtat == 'Résolu' ? 'selected' : ''; ?>>Résolu</option>
                                    <option value="En cours" <?php echo $filterEtat == 'En cours' ? 'selected' : ''; ?>>En cours</option>
                                    <option value="Litige" <?php echo $filterEtat == 'Litige' ? 'selected' : ''; ?>>Litige</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Recevabilité</label>
                                <select name="filterRecevabilite" class="form-control">
                                    <option value="">Toutes</option>
                                    <option value="Oui" <?php echo $filterRecevabilite == 'Oui' ? 'selected' : ''; ?>>Recevables</option>
                                    <option value="Non" <?php echo $filterRecevabilite == 'Non' ? 'selected' : ''; ?>>Non recevables</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-12 text-center mt-3">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-filter"></i> Appliquer
                            </button>
                            <a href="?" class="btn btn-secondary">
                                <i class="fas fa-undo"></i> Réinitialiser
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- KPIs Principaux -->
            <div class="row">
                <div class="col-md-2 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-primary"><i class="fas fa-comments"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Total Réclamations</span>
                            <span class="info-box-number"><?php echo $global_stats['total_reclamations']; ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-danger"><i class="fas fa-exclamation-triangle"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Réclamations</span>
                            <span class="info-box-number"><?php echo $global_stats['total_reclamations_an']; ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-info"><i class="fas fa-lightbulb"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Suggestions</span>
                            <span class="info-box-number"><?php echo $global_stats['total_suggestions_an']; ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-success"><i class="fas fa-check-circle"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Résolues</span>
                            <span class="info-box-number"><?php echo $global_stats['total_reclamations_resolues']; ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-warning"><i class="fas fa-spinner"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">En cours</span>
                            <span class="info-box-number"><?php echo $global_stats['total_reclamations_en_cours']; ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-purple"><i class="fas fa-chart-line"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Taux Résolution</span>
                            <span class="info-box-number"><?php echo $global_stats['taux_resolution']; ?>%</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Graphiques -->
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Répartition par Mois (<?php echo $selected_year == 'all' ? 'Toutes années' : $selected_year; ?>)</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart-container" style="height: 300px;">
                                <canvas id="moisChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Répartition par Type</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart-container" style="height: 300px;">
                                <canvas id="typeChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Graphiques supplémentaires -->
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Répartition par État</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart-container" style="height: 300px;">
                                <canvas id="etatChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Répartition par Recevabilité</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart-container" style="height: 300px;">
                                <canvas id="recevabiliteChart"></canvas>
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
                            <h3 class="card-title">Statistiques par État</h3>
                        </div>
                        <div class="card-body">
                            <div class="row text-center">
                                <div class="col-4">
                                    <div class="small-box bg-success">
                                        <div class="inner">
                                            <h3><?php echo $reclamations_par_etat['Résolu']; ?></h3>
                                            <p>Résolues</p>
                                        </div>
                                        <div class="icon">
                                            <i class="fas fa-check-circle"></i>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="small-box bg-warning">
                                        <div class="inner">
                                            <h3><?php echo $reclamations_par_etat['En cours']; ?></h3>
                                            <p>En cours</p>
                                        </div>
                                        <div class="icon">
                                            <i class="fas fa-spinner"></i>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="small-box bg-danger">
                                        <div class="inner">
                                            <h3><?php echo $reclamations_par_etat['Litige']; ?></h3>
                                            <p>Litiges</p>
                                        </div>
                                        <div class="icon">
                                            <i class="fas fa-exclamation-triangle"></i>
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
                            <h3 class="card-title">Statistiques par Recevabilité</h3>
                        </div>
                        <div class="card-body">
                            <div class="row text-center">
                                <div class="col-6">
                                    <div class="small-box bg-success">
                                        <div class="inner">
                                            <h3><?php echo $reclamations_par_recevabilite['Oui']; ?></h3>
                                            <p>Recevables</p>
                                        </div>
                                        <div class="icon">
                                            <i class="fas fa-thumbs-up"></i>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="small-box bg-danger">
                                        <div class="inner">
                                            <h3><?php echo $reclamations_par_recevabilite['Non']; ?></h3>
                                            <p>Non recevables</p>
                                        </div>
                                        <div class="icon">
                                            <i class="fas fa-thumbs-down"></i>
                                        </div>
                                    </div>
                                </div>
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
                            <h3 class="card-title">Synthèse Analytique</h3>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-info">
                                <h4><i class="icon fas fa-info"></i> Période d'analyse</h4>
                                <p>
                                    <strong>Année :</strong>
                                    <?php echo $selected_year == 'all' ? 'Toutes années' : $selected_year; ?>
                                </p>
                                <?php if (!empty($filterType)): ?>
                                    <p><strong>Type filtré :</strong>
                                        <?php echo $filterType == 'reclamation' ? 'Réclamations' : 'Suggestions'; ?>
                                    </p>
                                <?php endif; ?>
                                <?php if (!empty($filterEtat)): ?>
                                    <p><strong>État filtré :</strong>
                                        <?php echo $filterEtat; ?>
                                    </p>
                                <?php endif; ?>
                                <?php if (!empty($filterRecevabilite)): ?>
                                    <p><strong>Recevabilité filtrée :</strong>
                                        <?php echo $filterRecevabilite; ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <div class="alert alert-success">
                                <h4><i class="icon fas fa-chart-line"></i> Performance</h4>
                                <p><strong>Taux de résolution :</strong> <?php echo $global_stats['taux_resolution']; ?>%</p>
                                <p><strong>Total réclamations analysées :</strong> <?php echo $global_stats['total_reclamations']; ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Répartition par action -->
            <div class="row">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Répartition par Type (Détails)</h3>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="progress-group">
                                        Réclamations
                                        <span class="float-right"><b><?php echo $reclamations_par_type['reclamation']; ?></b></span>
                                        <div class="progress progress-sm">
                                            <div class="progress-bar bg-danger" style="width: <?php echo $global_stats['total_reclamations'] > 0 ? ($reclamations_par_type['reclamation'] / $global_stats['total_reclamations'] * 100) : 0; ?>%"></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="progress-group">
                                        Suggestions
                                        <span class="float-right"><b><?php echo $reclamations_par_type['suggestion']; ?></b></span>
                                        <div class="progress progress-sm">
                                            <div class="progress-bar bg-info" style="width: <?php echo $global_stats['total_reclamations'] > 0 ? ($reclamations_par_type['suggestion'] / $global_stats['total_reclamations'] * 100) : 0; ?>%"></div>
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
    // Graphique de répartition par mois
    var moisCtx = document.getElementById('moisChart').getContext('2d');
    var moisChart = new Chart(moisCtx, {
        type: 'bar',
        data: {
            labels: ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'],
            datasets: [{
                label: 'Nombre de réclamations',
                data: <?php echo json_encode(array_values($reclamations_par_mois)); ?>,
                backgroundColor: '#03224c',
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

    // Graphique de répartition par type
    var typeCtx = document.getElementById('typeChart').getContext('2d');
    var typeChart = new Chart(typeCtx, {
        type: 'doughnut',
        data: {
            labels: ['Réclamations', 'Suggestions'],
            datasets: [{
                data: [
                    <?php echo $reclamations_par_type['reclamation']; ?>,
                    <?php echo $reclamations_par_type['suggestion']; ?>
                ],
                backgroundColor: [
                    '#dc3545',
                    '#17a2b8'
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

    // Graphique de répartition par état
    var etatCtx = document.getElementById('etatChart').getContext('2d');
    var etatChart = new Chart(etatCtx, {
        type: 'pie',
        data: {
            labels: ['Résolu', 'En cours', 'Litige'],
            datasets: [{
                data: [
                    <?php echo $reclamations_par_etat['Résolu']; ?>,
                    <?php echo $reclamations_par_etat['En cours']; ?>,
                    <?php echo $reclamations_par_etat['Litige']; ?>
                ],
                backgroundColor: [
                    '#28a745',
                    '#ffc107',
                    '#dc3545'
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

    // Graphique de répartition par recevabilité
    var recevabiliteCtx = document.getElementById('recevabiliteChart').getContext('2d');
    var recevabiliteChart = new Chart(recevabiliteCtx, {
        type: 'polarArea',
        data: {
            labels: ['Recevables', 'Non recevables'],
            datasets: [{
                data: [
                    <?php echo $reclamations_par_recevabilite['Oui']; ?>,
                    <?php echo $reclamations_par_recevabilite['Non']; ?>
                ],
                backgroundColor: [
                    '#28a745',
                    '#dc3545'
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
    .chart-container {
        position: relative;
    }
    .progress-group {
        margin-bottom: 1rem;
    }
</style>
