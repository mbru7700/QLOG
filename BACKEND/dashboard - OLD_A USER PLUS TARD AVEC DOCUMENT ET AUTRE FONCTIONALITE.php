<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil et le codeserv de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Récupérer les années disponibles pour tous les modules
$available_years = [date('Y')];
try {
    // Années pour documents
    $years_sql_docs = "SELECT DISTINCT YEAR(date_creation) as year FROM maitrise_doc_smq ORDER BY year DESC";
    $years_result_docs = $pdo->query($years_sql_docs);
    $years_docs = $years_result_docs->fetchAll(PDO::FETCH_COLUMN);

    // Années pour plans d'amélioration
    $years_sql_pac = "SELECT DISTINCT YEAR(date_fin_prevue) as year FROM plan_amelioration_continu_smq WHERE date_fin_prevue IS NOT NULL AND date_fin_prevue != '0000-00-00' ORDER BY year DESC";
    $years_result_pac = $pdo->query($years_sql_pac);
    $years_pac = $years_result_pac->fetchAll(PDO::FETCH_COLUMN);

    // Années pour réclamations
    $years_sql_reclam = "SELECT DISTINCT YEAR(date_soumission) as year FROM formulaire_reclamation_client_smq ORDER BY year DESC";
    $years_result_reclam = $pdo->query($years_sql_reclam);
    $years_reclam = $years_result_reclam->fetchAll(PDO::FETCH_COLUMN);

    // Fusionner toutes les années disponibles
    $all_years = array_unique(array_merge($years_docs, $years_pac, $years_reclam));
    rsort($all_years);
    $available_years = $all_years;

} catch (Exception $e) {
    error_log("Erreur années: " . $e->getMessage());
}

// Récupérer les filtres
$selected_year = $_GET['year'] ?? date('Y');
$selected_module = $_GET['module'] ?? 'overview';
$filterOrigine = $_GET['filterOrigine'] ?? '';
$filterDomaine = $_GET['filterDomaine'] ?? '';
$filterProcessus = $_GET['filterProcessus'] ?? '';
$filterStatut = $_GET['filterStatut'] ?? '';
$filterType = $_GET['filterType'] ?? '';
$filterEtat = $_GET['filterEtat'] ?? '';
$filterRecevabilite = $_GET['filterRecevabilite'] ?? '';

// Récupérer les listes pour les filtres
$services = [];
$domaines = [];
$processus_list = [];
$origines = [];
$statuts = ['Ouvert', 'Terminé', 'Clôturé', 'Annulé', 'Suspendue'];
$natures = ['AU', 'NC', 'PA', 'PS'];
try {
    $services = $pdo->query("SELECT codeserv, libserv FROM service_anac WHERE codeserv!=1 ORDER BY libserv ASC")->fetchAll(PDO::FETCH_ASSOC);
    $domaines = $pdo->query("SELECT iddomaine, nomdomaine FROM domaine ORDER BY nomdomaine ASC")->fetchAll(PDO::FETCH_ASSOC);
    $processus_list = $pdo->query("SELECT idprocessus, codeprocessus, nomprocessus FROM processus_smq ORDER BY nomprocessus ASC")->fetchAll(PDO::FETCH_ASSOC);
    $origines = $pdo->query("SELECT idorigine_source, source FROM origine_source_smq ORDER BY source ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Erreur listes: " . $e->getMessage());
}

// Fonction pour construire les conditions WHERE
function buildWhereClause($isAdmin, $codeserv, $selected_year, $filterOrigine, $filterDomaine, $filterProcessus, $filterStatut, $filterType, $filterEtat, $filterRecevabilite, $module) {
    $whereConditions = [];
    $params = [];

    // Filtre par service si l'utilisateur n'est pas admin
    if (!$isAdmin) {
        $whereConditions[] = "codeserv = ?";
        $params[] = $codeserv;
    }

    // Filtre par année
    if (!empty($selected_year) && $selected_year != 'all') {
        $whereConditions[] = "YEAR(date_field) = ?";
        $params[] = $selected_year;
    }

    // Filtres spécifiques par module
    switch($module) {
        case 'documents':
            if (!empty($filterOrigine)) {
                $whereConditions[] = "codeserv = ?";
                $params[] = $filterOrigine;
            }
            if (!empty($filterDomaine)) {
                $whereConditions[] = "iddomaine = ?";
                $params[] = $filterDomaine;
            }
            break;

        case 'plans_amelioration':
            if (!empty($filterOrigine)) {
                $whereConditions[] = "idorigine_source = ?";
                $params[] = $filterOrigine;
            }
            if (!empty($filterProcessus)) {
                $whereConditions[] = "idprocessus = ?";
                $params[] = $filterProcessus;
            }
            if (!empty($filterStatut)) {
                $whereConditions[] = "statut = ?";
                $params[] = $filterStatut;
            }
            break;

        case 'reclamations':
            if (!empty($filterType)) {
                $whereConditions[] = "type_reclamation = ?";
                $params[] = $filterType;
            }
            if (!empty($filterEtat)) {
                $whereConditions[] = "etat_reclamation = ?";
                $params[] = $filterEtat;
            }
            if (!empty($filterRecevabilite)) {
                $whereConditions[] = "recevabilite = ?";
                $params[] = $filterRecevabilite;
            }
            break;
    }

    return [
        'where' => count($whereConditions) > 0 ? "WHERE " . implode(" AND ", $whereConditions) : "",
        'params' => $params
    ];
}

// Récupérer les statistiques globales pour chaque module
$global_stats = [
    'documents' => [
        'total_documents' => 0,
        'total_creer' => 0,
        'total_reviser' => 0,
        'total_codifier' => 0,
        'total_maitrise' => 0,
        'taux_maitrise' => 0
    ],
    'plans_amelioration' => [
        'total_plans' => 0,
        'total_realisees' => 0,
        'total_cloturees' => 0,
        'total_retard' => 0,
        'taux_realisation' => 0,
        'taux_cloture' => 0
    ],
    'reclamations' => [
        'total_reclamations' => 0,
        'total_reclamations_an' => 0,
        'total_suggestions_an' => 0,
        'total_reclamations_resolues' => 0,
        'taux_resolution' => 0
    ]
];

// Données pour graphiques
$chart_data = [
    'documents' => [
        'actions' => [],
        'evolution' => []
    ],
    'plans_amelioration' => [
        'statuts' => [],
        'mensuel' => [],
        'processus' => []
    ],
    'reclamations' => [
        'types' => [],
        'etats' => [],
        'mensuel' => [],
        'recevabilite' => []
    ]
];

// Statistiques pour le module Documents
try {
    $whereDocs = buildWhereClause($isAdmin, $codeserv, $selected_year, $filterOrigine, $filterDomaine, '', '', '', '', '', 'documents');
    $whereDocs['where'] = str_replace("date_field", "date_creation", $whereDocs['where']);

    $stats_sql_docs = "SELECT
        COUNT(*) as total_documents,
        SUM(CASE WHEN action_mene = 'CREER' THEN 1 ELSE 0 END) as total_creer,
        SUM(CASE WHEN action_mene = 'REVISER' THEN 1 ELSE 0 END) as total_reviser,
        SUM(CASE WHEN action_mene = 'CODIFIER' THEN 1 ELSE 0 END) as total_codifier,
        SUM(CASE WHEN action_mene = 'DOCUMENT_MAITRISE' THEN 1 ELSE 0 END) as total_maitrise
    FROM maitrise_doc_smq " . $whereDocs['where'];

    $stmt = $pdo->prepare($stats_sql_docs);
    $stmt->execute($whereDocs['params']);
    $result_docs = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($result_docs) {
        $global_stats['documents'] = array_merge($global_stats['documents'], $result_docs);
        $global_stats['documents']['taux_maitrise'] = $global_stats['documents']['total_documents'] > 0 ?
            round(($global_stats['documents']['total_maitrise'] / $global_stats['documents']['total_documents']) * 100, 1) : 0;
    }

    // Données pour graphique d'évolution mensuelle des documents
    $evolution_sql = "SELECT
        MONTH(date_creation) as mois,
        COUNT(*) as total,
        SUM(CASE WHEN action_mene = 'DOCUMENT_MAITRISE' THEN 1 ELSE 0 END) as maitrises
    FROM maitrise_doc_smq " . $whereDocs['where'] . "
    GROUP BY MONTH(date_creation)
    ORDER BY mois";

    $stmt = $pdo->prepare($evolution_sql);
    $stmt->execute($whereDocs['params']);
    $evolution_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Initialiser tous les mois à 0
    $mois_data = array_fill(1, 12, ['total' => 0, 'maitrises' => 0]);
    foreach ($evolution_data as $item) {
        $mois_data[$item['mois']] = [
            'total' => $item['total'],
            'maitrises' => $item['maitrises']
        ];
    }
    $chart_data['documents']['evolution'] = $mois_data;

} catch (Exception $e) {
    error_log("Erreur statistiques documents: " . $e->getMessage());
}

// Statistiques pour le module Plans d'Amélioration
try {
    $wherePac = buildWhereClause($isAdmin, $codeserv, $selected_year, $filterOrigine, '', $filterProcessus, $filterStatut, '', '', '', 'plans_amelioration');
    $wherePac['where'] = str_replace("date_field", "date_fin_prevue", $wherePac['where']);

    // Total des plans
    $total_sql = "SELECT COUNT(*) as total_plans
                 FROM plan_amelioration_continu_smq " . $wherePac['where'];
    $stmt = $pdo->prepare($total_sql);
    $stmt->execute($wherePac['params']);
    $total_result = $stmt->fetch(PDO::FETCH_ASSOC);
    $global_stats['plans_amelioration']['total_plans'] = $total_result['total_plans'];

    // Actions réalisées (Terminé + Clôturé)
    $realisees_sql = "SELECT COUNT(*) as total_realisees
                     FROM plan_amelioration_continu_smq " . $wherePac['where'] . "
                     AND statut IN ('Terminé', 'Clôturé')";
    $stmt = $pdo->prepare($realisees_sql);
    $stmt->execute($wherePac['params']);
    $realisees_result = $stmt->fetch(PDO::FETCH_ASSOC);
    $global_stats['plans_amelioration']['total_realisees'] = $realisees_result['total_realisees'];

    // Actions clôturées (Clôturé uniquement)
    $cloturees_sql = "SELECT COUNT(*) as total_cloturees
                     FROM plan_amelioration_continu_smq " . $wherePac['where'] . "
                     AND statut = 'Clôturé'";
    $stmt = $pdo->prepare($cloturees_sql);
    $stmt->execute($wherePac['params']);
    $cloturees_result = $stmt->fetch(PDO::FETCH_ASSOC);
    $global_stats['plans_amelioration']['total_cloturees'] = $cloturees_result['total_cloturees'];

    // Plans en retard
    $retard_sql = "SELECT COUNT(*) as total_retard
                  FROM plan_amelioration_continu_smq pac
                  LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                  " . $wherePac['where'] . "
                  AND pac.statut NOT IN ('Terminé', 'Clôturé', 'Annulé')
                  AND (
                      (pac.date_fin_prevue IS NOT NULL AND pac.date_fin_prevue != '0000-00-00' AND pac.date_fin_prevue < CURDATE()) OR
                      (pac.date_report_1 IS NOT NULL AND pac.date_report_1 != '0000-00-00' AND pac.date_report_1 < CURDATE()) OR
                      (pac.date_report_2 IS NOT NULL AND pac.date_report_2 != '0000-00-00' AND pac.date_report_2 < CURDATE())
                  )";

    $stmt = $pdo->prepare($retard_sql);
    $stmt->execute($wherePac['params']);
    $retard_result = $stmt->fetch(PDO::FETCH_ASSOC);
    $global_stats['plans_amelioration']['total_retard'] = $retard_result['total_retard'];

    // Calcul des taux
    $global_stats['plans_amelioration']['taux_realisation'] = ($global_stats['plans_amelioration']['total_plans'] > 0) ?
        round(($global_stats['plans_amelioration']['total_realisees'] / $global_stats['plans_amelioration']['total_plans']) * 100, 1) : 0;

    $global_stats['plans_amelioration']['taux_cloture'] = ($global_stats['plans_amelioration']['total_realisees'] > 0) ?
        round(($global_stats['plans_amelioration']['total_cloturees'] / $global_stats['plans_amelioration']['total_realisees']) * 100, 1) : 0;

    // Données pour graphique par statut
    $statuts_sql = "SELECT statut, COUNT(*) as count
                   FROM plan_amelioration_continu_smq " . $wherePac['where'] . "
                   GROUP BY statut";
    $stmt = $pdo->prepare($statuts_sql);
    $stmt->execute($wherePac['params']);
    $statuts_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $statuts_chart = [
        'Ouvert' => 0,
        'Terminé' => 0,
        'Clôturé' => 0,
        'Annulé' => 0,
        'Suspendue' => 0,
        'Réalisés' => $global_stats['plans_amelioration']['total_realisees']
    ];

    foreach ($statuts_data as $statut) {
        $statuts_chart[$statut['statut']] = $statut['count'];
    }
    $chart_data['plans_amelioration']['statuts'] = $statuts_chart;

    // Données pour graphique mensuel
    $mensuel_sql = "SELECT
        MONTH(date_fin_prevue) as mois,
        COUNT(*) as total,
        SUM(CASE WHEN statut = 'Terminé' THEN 1 ELSE 0 END) as termines
    FROM plan_amelioration_continu_smq " . $wherePac['where'] . "
    GROUP BY MONTH(date_fin_prevue)
    ORDER BY mois";

    $stmt = $pdo->prepare($mensuel_sql);
    $stmt->execute($wherePac['params']);
    $mensuel_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $mensuel_chart = array_fill(1, 12, ['total' => 0, 'termines' => 0]);
    foreach ($mensuel_data as $item) {
        $mensuel_chart[$item['mois']] = [
            'total' => $item['total'],
            'termines' => $item['termines']
        ];
    }
    $chart_data['plans_amelioration']['mensuel'] = $mensuel_chart;

    // Top processus
    $processus_sql = "SELECT ps.nomprocessus, COUNT(*) as count
                     FROM plan_amelioration_continu_smq pac
                     LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                     " . $wherePac['where'] . "
                     GROUP BY ps.nomprocessus
                     ORDER BY count DESC
                     LIMIT 8";
    $stmt = $pdo->prepare($processus_sql);
    $stmt->execute($wherePac['params']);
    $chart_data['plans_amelioration']['processus'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    error_log("Erreur statistiques PAC: " . $e->getMessage());
}

// Statistiques pour le module Réclamations
try {
    $whereReclam = buildWhereClause($isAdmin, $codeserv, $selected_year, '', '', '', '', $filterType, $filterEtat, $filterRecevabilite, 'reclamations');
    $whereReclam['where'] = str_replace("date_field", "date_soumission", $whereReclam['where']);

    $stats_sql_reclam = "SELECT
        COUNT(*) as total_reclamations,
        SUM(CASE WHEN type_reclamation = 'reclamation' THEN 1 ELSE 0 END) as total_reclamations_an,
        SUM(CASE WHEN type_reclamation = 'suggestion' THEN 1 ELSE 0 END) as total_suggestions_an,
        SUM(CASE WHEN etat_reclamation = 'Résolu' THEN 1 ELSE 0 END) as total_reclamations_resolues
    FROM formulaire_reclamation_client_smq " . $whereReclam['where'];

    $stmt = $pdo->prepare($stats_sql_reclam);
    $stmt->execute($whereReclam['params']);
    $result_reclam = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($result_reclam) {
        $global_stats['reclamations'] = array_merge($global_stats['reclamations'], $result_reclam);
        $global_stats['reclamations']['taux_resolution'] = $global_stats['reclamations']['total_reclamations'] > 0 ?
            round(($global_stats['reclamations']['total_reclamations_resolues'] / $global_stats['reclamations']['total_reclamations']) * 100, 1) : 0;
    }

    // Données pour graphique par type
    $types_sql = "SELECT type_reclamation, COUNT(*) as count
                 FROM formulaire_reclamation_client_smq " . $whereReclam['where'] . "
                 GROUP BY type_reclamation";
    $stmt = $pdo->prepare($types_sql);
    $stmt->execute($whereReclam['params']);
    $types_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $types_chart = [
        'reclamation' => 0,
        'suggestion' => 0
    ];

    foreach ($types_data as $type) {
        $types_chart[$type['type_reclamation']] = $type['count'];
    }
    $chart_data['reclamations']['types'] = $types_chart;

    // Données pour graphique par état
    $etats_sql = "SELECT etat_reclamation, COUNT(*) as count
                 FROM formulaire_reclamation_client_smq " . $whereReclam['where'] . "
                 GROUP BY etat_reclamation";
    $stmt = $pdo->prepare($etats_sql);
    $stmt->execute($whereReclam['params']);
    $etats_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $etats_chart = [
        'Résolu' => 0,
        'En cours' => 0,
        'Litige' => 0
    ];

    foreach ($etats_data as $etat) {
        $etats_chart[$etat['etat_reclamation']] = $etat['count'];
    }
    $chart_data['reclamations']['etats'] = $etats_chart;

    // Données pour graphique mensuel
    $mensuel_reclam_sql = "SELECT
        MONTH(date_soumission) as mois,
        COUNT(*) as total,
        SUM(CASE WHEN etat_reclamation = 'Résolu' THEN 1 ELSE 0 END) as resolues
    FROM formulaire_reclamation_client_smq " . $whereReclam['where'] . "
    GROUP BY MONTH(date_soumission)
    ORDER BY mois";

    $stmt = $pdo->prepare($mensuel_reclam_sql);
    $stmt->execute($whereReclam['params']);
    $mensuel_reclam_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $mensuel_reclam_chart = array_fill(1, 12, ['total' => 0, 'resolues' => 0]);
    foreach ($mensuel_reclam_data as $item) {
        $mensuel_reclam_chart[$item['mois']] = [
            'total' => $item['total'],
            'resolues' => $item['resolues']
        ];
    }
    $chart_data['reclamations']['mensuel'] = $mensuel_reclam_chart;

    // Données pour graphique par recevabilité
    $recevabilite_sql = "SELECT recevabilite, COUNT(*) as count
                        FROM formulaire_reclamation_client_smq " . $whereReclam['where'] . "
                        GROUP BY recevabilite";
    $stmt = $pdo->prepare($recevabilite_sql);
    $stmt->execute($whereReclam['params']);
    $recevabilite_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $recevabilite_chart = [
        'Oui' => 0,
        'Non' => 0
    ];

    foreach ($recevabilite_data as $recev) {
        $recevabilite_chart[$recev['recevabilite']] = $recev['count'];
    }
    $chart_data['reclamations']['recevabilite'] = $recevabilite_chart;

} catch (Exception $e) {
    error_log("Erreur statistiques réclamations: " . $e->getMessage());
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
                            <center><strong><b>TABLEAU DE BORD UNIFIÉ - SYSTÈME DE GESTION QUALITÉ</b></strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>
    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <!-- Navigation par modules -->
            <div class="card card-default mb-3">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">Navigation par Modules</h3>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-md-3">
                            <a href="?module=overview&year=<?php echo $selected_year; ?>" class="btn btn-lg btn-outline-primary <?php echo $selected_module == 'overview' ? 'active' : ''; ?>" style="width:100%;padding:15px;margin-bottom:10px;">
                                <i class="fas fa-tachometer-alt fa-2x mb-2"></i><br>
                                Vue d'Ensemble
                            </a>
                        </div>
                        <div class="col-md-3">
                            <a href="?module=documents&year=<?php echo $selected_year; ?>" class="btn btn-lg btn-outline-success <?php echo $selected_module == 'documents' ? 'active' : ''; ?>" style="width:100%;padding:15px;margin-bottom:10px;">
                                <i class="fas fa-file-alt fa-2x mb-2"></i><br>
                                Documents(Suivi documentaire)
                            </a>
                        </div>
                        <div class="col-md-3">
                            <a href="?module=plans_amelioration&year=<?php echo $selected_year; ?>" class="btn btn-lg btn-outline-warning <?php echo $selected_module == 'plans_amelioration' ? 'active' : ''; ?>" style="width:100%;padding:15px;margin-bottom:10px;">
                                <i class="fas fa-chart-line fa-2x mb-2"></i><br>
                                Plans d'Amélioration
                            </a>
                        </div>
                        <div class="col-md-3">
                            <a href="?module=reclamations&year=<?php echo $selected_year; ?>" class="btn btn-lg btn-outline-danger <?php echo $selected_module == 'reclamations' ? 'active' : ''; ?>" style="width:100%;padding:15px;margin-bottom:10px;">
                                <i class="fas fa-comments fa-2x mb-2"></i><br>
                                Réclamations Clients
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Filtres généraux -->
            <div class="card card-default mb-3">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">Filtres d'Analyse</h3>
                </div>
                <div class="card-body">
                    <form method="GET" action="" class="row">
                        <input type="hidden" name="module" value="<?php echo $selected_module; ?>">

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

                        <!-- Filtres spécifiques selon le module -->
                        <?php if ($selected_module == 'documents'): ?>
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
                        <?php elseif ($selected_module == 'plans_amelioration'): ?>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Origine/Source</label>
                                    <select name="filterOrigine" class="form-control">
                                        <option value="">Toutes les origines</option>
                                        <?php foreach ($origines as $origine): ?>
                                            <option value="<?php echo $origine['idorigine_source']; ?>" <?php echo $filterOrigine == $origine['idorigine_source'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($origine['source']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Processus</label>
                                    <select name="filterProcessus" class="form-control">
                                        <option value="">Tous les processus</option>
                                        <?php foreach ($processus_list as $proc): ?>
                                            <option value="<?php echo $proc['idprocessus']; ?>" <?php echo $filterProcessus == $proc['idprocessus'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($proc['codeprocessus'] . ' - ' . $proc['nomprocessus']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Statut</label>
                                    <select name="filterStatut" class="form-control">
                                        <option value="">Tous les statuts</option>
                                        <?php foreach ($statuts as $statut): ?>
                                            <option value="<?php echo $statut; ?>" <?php echo $filterStatut == $statut ? 'selected' : ''; ?>>
                                                <?php echo $statut; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        <?php elseif ($selected_module == 'reclamations'): ?>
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
                        <?php endif; ?>

                        <div class="col-md-3">
                            <div class="form-group" style="margin-top: 32px;">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-filter"></i> Appliquer
                                </button>
                                <a href="?module=<?php echo $selected_module; ?>" class="btn btn-secondary">
                                    <i class="fas fa-undo"></i> Réinitialiser
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            <!-- Vue d'ensemble -->
            <?php if ($selected_module == 'overview'): ?>
                <div class="row">
                    <!-- KPIs pour tous les modules -->
                    <div class="col-md-4">
                        <div class="card card-primary">
                            <div class="card-header">
                                <h3 class="card-title">Documents</h3>
                            </div>
                            <div class="card-body">
                                <div class="row text-center">
                                    <div class="col-6">
                                        <div class="info-box bg-light">
                                            <span class="info-box-icon bg-primary"><i class="fas fa-file-alt"></i></span>
                                            <div class="info-box-content">
                                                <span class="info-box-text">Total</span>
                                                <span class="info-box-number"><?php echo $global_stats['documents']['total_documents']; ?></span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="info-box bg-light">
                                            <span class="info-box-icon bg-success"><i class="fas fa-check-circle"></i></span>
                                            <div class="info-box-content">
                                                <span class="info-box-text">Taux Maîtrise</span>
                                                <span class="info-box-number"><?php echo $global_stats['documents']['taux_maitrise']; ?>%</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="progress-group mt-3">
                                    Documents Maîtrisés
                                    <span class="float-right"><b><?php echo $global_stats['documents']['total_maitrise']; ?></b>/<?php echo $global_stats['documents']['total_documents']; ?></span>
                                    <div class="progress progress-sm">
                                        <div class="progress-bar bg-success" style="width: <?php echo $global_stats['documents']['taux_maitrise']; ?>%"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="card card-warning">
                            <div class="card-header">
                                <h3 class="card-title">Plans d'Amélioration</h3>
                            </div>
                            <div class="card-body">
                                <div class="row text-center">
                                    <div class="col-6">
                                        <div class="info-box bg-light">
                                            <span class="info-box-icon bg-warning"><i class="fas fa-chart-line"></i></span>
                                            <div class="info-box-content">
                                                <span class="info-box-text">Total</span>
                                                <span class="info-box-number"><?php echo $global_stats['plans_amelioration']['total_plans']; ?></span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="info-box bg-light">
                                            <span class="info-box-icon bg-success"><i class="fas fa-percent"></i></span>
                                            <div class="info-box-content">
                                                <span class="info-box-text">Taux Réalisation</span>
                                                <span class="info-box-number"><?php echo $global_stats['plans_amelioration']['taux_realisation']; ?>%</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="progress-group mt-3">
                                    Plans Réalisés
                                    <span class="float-right"><b><?php echo $global_stats['plans_amelioration']['total_realisees']; ?></b>/<?php echo $global_stats['plans_amelioration']['total_plans']; ?></span>
                                    <div class="progress progress-sm">
                                        <div class="progress-bar bg-success" style="width: <?php echo $global_stats['plans_amelioration']['taux_realisation']; ?>%"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="card card-danger">
                            <div class="card-header">
                                <h3 class="card-title">Réclamations Clients</h3>
                            </div>
                            <div class="card-body">
                                <div class="row text-center">
                                    <div class="col-6">
                                        <div class="info-box bg-light">
                                            <span class="info-box-icon bg-danger"><i class="fas fa-comments"></i></span>
                                            <div class="info-box-content">
                                                <span class="info-box-text">Total</span>
                                                <span class="info-box-number"><?php echo $global_stats['reclamations']['total_reclamations']; ?></span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="info-box bg-light">
                                            <span class="info-box-icon bg-success"><i class="fas fa-check-circle"></i></span>
                                            <div class="info-box-content">
                                                <span class="info-box-text">Taux Résolution</span>
                                                <span class="info-box-number"><?php echo $global_stats['reclamations']['taux_resolution']; ?>%</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="progress-group mt-3">
                                    Réclamations Résolues
                                    <span class="float-right"><b><?php echo $global_stats['reclamations']['total_reclamations_resolues']; ?></b>/<?php echo $global_stats['reclamations']['total_reclamations']; ?></span>
                                    <div class="progress progress-sm">
                                        <div class="progress-bar bg-success" style="width: <?php echo $global_stats['reclamations']['taux_resolution']; ?>%"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Graphiques de synthèse -->
                <div class="row mt-3">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Synthèse des Performances par Module</h3>
                            </div>
                            <div class="card-body">
                                <div class="chart-container" style="height: 300px;">
                                    <canvas id="overviewChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Taux de Réussite par Module</h3>
                            </div>
                            <div class="card-body">
                                <div class="chart-container" style="height: 300px;">
                                    <canvas id="tauxReussiteChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- Module Documents -->
            <?php elseif ($selected_module == 'documents'): ?>
                <!-- KPIs pour Documents -->
                <div class="row">
                    <div class="col-md-2 col-6">
                        <div class="info-box">
                            <span class="info-box-icon bg-primary"><i class="fas fa-file-alt"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Total Documents</span>
                                <span class="info-box-number"><?php echo $global_stats['documents']['total_documents']; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="info-box">
                            <span class="info-box-icon bg-danger"><i class="fas fa-plus-circle"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">À Créer</span>
                                <span class="info-box-number"><?php echo $global_stats['documents']['total_creer']; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="info-box">
                            <span class="info-box-icon bg-warning"><i class="fas fa-edit"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">À Réviser</span>
                                <span class="info-box-number"><?php echo $global_stats['documents']['total_reviser']; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="info-box">
                            <span class="info-box-icon bg-info"><i class="fas fa-code"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">À Codifier</span>
                                <span class="info-box-number"><?php echo $global_stats['documents']['total_codifier']; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="info-box">
                            <span class="info-box-icon bg-success"><i class="fas fa-check-circle"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Maîtrisés</span>
                                <span class="info-box-number"><?php echo $global_stats['documents']['total_maitrise']; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="info-box">
                            <span class="info-box-icon bg-purple"><i class="fas fa-chart-line"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Taux Maîtrise</span>
                                <span class="info-box-number"><?php echo $global_stats['documents']['taux_maitrise']; ?>%</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Graphiques pour Documents -->
                <div class="row mt-3">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Répartition par Action à mener</h3>
                            </div>
                            <div class="card-body">
                                <div class="chart-container" style="height: 300px;">
                                    <canvas id="docActionChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Évolution Mensuelle des Documents</h3>
                            </div>
                            <div class="card-body">
                                <div class="chart-container" style="height: 300px;">
                                    <canvas id="docEvolutionChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Analyse détaillée -->
                <div class="row mt-3">
                    <div class="col-md-12">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Analyse de la Performance Documentaire</h3>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="small-box bg-primary">
                                            <div class="inner">
                                                <h3><?php echo $global_stats['documents']['total_creer']; ?></h3>
                                                <p>Documents à Créer</p>
                                            </div>
                                            <div class="icon">
                                                <i class="fas fa-plus-circle"></i>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="small-box bg-warning">
                                            <div class="inner">
                                                <h3><?php echo $global_stats['documents']['total_reviser'] + $global_stats['documents']['total_codifier']; ?></h3>
                                                <p>Documents en Révision/Codification</p>
                                            </div>
                                            <div class="icon">
                                                <i class="fas fa-edit"></i>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="small-box bg-success">
                                            <div class="inner">
                                                <h3><?php echo $global_stats['documents']['total_maitrise']; ?></h3>
                                                <p>Documents Maîtrisés</p>
                                            </div>
                                            <div class="icon">
                                                <i class="fas fa-check-circle"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- Module Plans d'Amélioration -->
            <?php elseif ($selected_module == 'plans_amelioration'): ?>
                <!-- KPIs pour Plans d'Amélioration -->
                <div class="row">
                    <div class="col-md-3">
                        <div class="stat-card primary-card">
                            <i class="fas fa-chart-line fa-2x"></i>
                            <div class="stat-number"><?php echo $global_stats['plans_amelioration']['total_plans']; ?></div>
                            <div class="stat-label">Total des Plans</div>
                            <small>Fin prévue en <?php echo $selected_year; ?></small>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card success-card">
                            <i class="fas fa-check-circle fa-2x"></i>
                            <div class="stat-number"><?php echo $global_stats['plans_amelioration']['total_realisees']; ?></div>
                            <div class="stat-label">Actions Réalisées</div>
                            <div class="progress">
                                <div class="progress-bar bg-light" style="width: <?php echo $global_stats['plans_amelioration']['taux_realisation']; ?>%"></div>
                            </div>
                            <small><?php echo $global_stats['plans_amelioration']['taux_realisation']; ?>% de réalisation</small>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card warning-card">
                            <i class="fas fa-clock fa-2x"></i>
                            <div class="stat-number"><?php echo $global_stats['plans_amelioration']['total_cloturees']; ?></div>
                            <div class="stat-label">Actions Clôturées</div>
                            <div class="progress">
                                <div class="progress-bar bg-light" style="width: <?php echo $global_stats['plans_amelioration']['taux_cloture']; ?>%"></div>
                            </div>
                            <small><?php echo $global_stats['plans_amelioration']['taux_cloture']; ?>% de clôture</small>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card retard-card">
                            <i class="fas fa-exclamation-triangle fa-2x"></i>
                            <div class="stat-number"><?php echo $global_stats['plans_amelioration']['total_retard']; ?></div>
                            <div class="stat-label">Plans en Retard</div>
                            <small>Délai dépassé</small>
                        </div>
                    </div>
                </div>

                <!-- Graphiques pour Plans d'Amélioration -->
                <div class="row mt-3">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Répartition par Statut</h3>
                            </div>
                            <div class="card-body">
                                <div class="chart-container" style="height: 300px;">
                                    <canvas id="pacStatusChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Évolution Mensuelle des Plans</h3>
                            </div>
                            <div class="card-body">
                                <div class="chart-container" style="height: 300px;">
                                    <canvas id="pacMonthlyChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Analyse détaillée -->
                <div class="row mt-3">
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Top Processus par Nombre de Plans</h3>
                            </div>
                            <div class="card-body">
                                <div class="chart-container" style="height: 300px;">
                                    <canvas id="pacProcessusChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Indicateurs de Performance</h3>
                            </div>
                            <div class="card-body">
                                <div class="text-center mb-4">
                                    <div class="display-4 text-success"><?php echo $global_stats['plans_amelioration']['taux_realisation']; ?>%</div>
                                    <p class="text-muted">Taux de réalisation global</p>
                                </div>
                                <div class="progress-group">
                                    Plans Réalisés
                                    <span class="float-right"><b><?php echo $global_stats['plans_amelioration']['total_realisees']; ?></b>/<?php echo $global_stats['plans_amelioration']['total_plans']; ?></span>
                                    <div class="progress progress-sm">
                                        <div class="progress-bar bg-success" style="width: <?php echo $global_stats['plans_amelioration']['taux_realisation']; ?>%"></div>
                                    </div>
                                </div>
                                <div class="progress-group">
                                    Plans Clôturés
                                    <span class="float-right"><b><?php echo $global_stats['plans_amelioration']['total_cloturees']; ?></b>/<?php echo $global_stats['plans_amelioration']['total_realisees']; ?></span>
                                    <div class="progress progress-sm">
                                        <div class="progress-bar bg-info" style="width: <?php echo $global_stats['plans_amelioration']['taux_cloture']; ?>%"></div>
                                    </div>
                                </div>
                                <div class="progress-group">
                                    Plans en Retard
                                    <span class="float-right"><b><?php echo $global_stats['plans_amelioration']['total_retard']; ?></b></span>
                                    <div class="progress progress-sm">
                                        <div class="progress-bar bg-danger" style="width: <?php echo $global_stats['plans_amelioration']['total_plans'] > 0 ? ($global_stats['plans_amelioration']['total_retard'] / $global_stats['plans_amelioration']['total_plans'] * 100) : 0; ?>%"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- Module Réclamations -->
            <?php elseif ($selected_module == 'reclamations'): ?>
                <!-- KPIs pour Réclamations -->
                <div class="row">
                    <div class="col-md-2 col-6">
                        <div class="info-box">
                            <span class="info-box-icon bg-primary"><i class="fas fa-comments"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Total Réclamations</span>
                                <span class="info-box-number"><?php echo $global_stats['reclamations']['total_reclamations']; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="info-box">
                            <span class="info-box-icon bg-danger"><i class="fas fa-exclamation-triangle"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Réclamations</span>
                                <span class="info-box-number"><?php echo $global_stats['reclamations']['total_reclamations_an']; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="info-box">
                            <span class="info-box-icon bg-info"><i class="fas fa-lightbulb"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Suggestions</span>
                                <span class="info-box-number"><?php echo $global_stats['reclamations']['total_suggestions_an']; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="info-box">
                            <span class="info-box-icon bg-success"><i class="fas fa-check-circle"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Résolues</span>
                                <span class="info-box-number"><?php echo $global_stats['reclamations']['total_reclamations_resolues']; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="info-box">
                            <span class="info-box-icon bg-warning"><i class="fas fa-spinner"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">En cours</span>
                                <span class="info-box-number"><?php echo $global_stats['reclamations']['total_reclamations'] - $global_stats['reclamations']['total_reclamations_resolues']; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="info-box">
                            <span class="info-box-icon bg-purple"><i class="fas fa-chart-line"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Taux Résolution</span>
                                <span class="info-box-number"><?php echo $global_stats['reclamations']['taux_resolution']; ?>%</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Graphiques pour Réclamations -->
                <div class="row mt-3">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Répartition par Type</h3>
                            </div>
                            <div class="card-body">
                                <div class="chart-container" style="height: 300px;">
                                    <canvas id="reclamTypeChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Répartition par État</h3>
                            </div>
                            <div class="card-body">
                                <div class="chart-container" style="height: 300px;">
                                    <canvas id="reclamEtatChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Analyse détaillée -->
                <div class="row mt-3">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Évolution Mensuelle des Réclamations</h3>
                            </div>
                            <div class="card-body">
                                <div class="chart-container" style="height: 300px;">
                                    <canvas id="reclamMonthlyChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Analyse par Recevabilité</h3>
                            </div>
                            <div class="card-body">
                                <div class="chart-container" style="height: 300px;">
                                    <canvas id="reclamRecevabiliteChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Indicateurs de performance -->
                <div class="row mt-3">
                    <div class="col-md-12">
                        <div class="card">
                            <div class="card-header" style="background-color:#03224c;color:white">
                                <h3 class="card-title">Indicateurs de Performance Client</h3>
                            </div>
                            <div class="card-body">
                                <div class="row text-center">
                                    <div class="col-md-3">
                                        <div class="small-box bg-primary">
                                            <div class="inner">
                                                <h3><?php echo $global_stats['reclamations']['taux_resolution']; ?>%</h3>
                                                <p>Taux de Résolution</p>
                                            </div>
                                            <div class="icon">
                                                <i class="fas fa-chart-line"></i>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="small-box bg-success">
                                            <div class="inner">
                                                <h3><?php echo $chart_data['reclamations']['recevabilite']['Oui']; ?></h3>
                                                <p>Réclamations Recevables</p>
                                            </div>
                                            <div class="icon">
                                                <i class="fas fa-thumbs-up"></i>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="small-box bg-warning">
                                            <div class="inner">
                                                <h3><?php echo $chart_data['reclamations']['etats']['En cours']; ?></h3>
                                                <p>Réclamations en Cours</p>
                                            </div>
                                            <div class="icon">
                                                <i class="fas fa-clock"></i>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="small-box bg-info">
                                            <div class="inner">
                                                <h3><?php echo $chart_data['reclamations']['types']['suggestion']; ?></h3>
                                                <p>Suggestions Clients</p>
                                            </div>
                                            <div class="icon">
                                                <i class="fas fa-lightbulb"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Actions rapides -->
            <div class="row mt-3">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Actions Rapides</h3>
                        </div>
                        <div class="card-body">
                            <div class="row text-center">
                                <?php if ($selected_module == 'documents'): ?>
                                    <div class="col-md-3">
                                        <a href="maitrise_liste_document.php" class="btn btn-primary btn-block">
                                            <i class="fas fa-list mr-2"></i>Voir tous les documents
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="maitrise_liste_document.php" class="btn btn-success btn-block">
                                            <i class="fas fa-plus mr-2"></i>Nouveau document
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="extraction_maitrise_liste_document.php" class="btn btn-info btn-block">
                                            <i class="fas fa-file-excel mr-2"></i>Export Excel
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="maitrise_liste_document.php?filter=maitrise" class="btn btn-warning btn-block">
                                            <i class="fas fa-check-circle mr-2"></i>Documents maîtrisés
                                        </a>
                                    </div>
                                <?php elseif ($selected_module == 'plans_amelioration'): ?>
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
                                        <a href="extraction_plan_amelioration.php" class="btn btn-info btn-block">
                                            <i class="fas fa-file-excel mr-2"></i>Export Excel
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="plan_amelioration_smq.php?filterStatut=Ouvert" class="btn btn-warning btn-block">
                                            <i class="fas fa-clock mr-2"></i>Plans en cours
                                        </a>
                                    </div>
                                <?php elseif ($selected_module == 'reclamations'): ?>
                                    <div class="col-md-3">
                                        <a href="gestion_reclamations.php" class="btn btn-primary btn-block">
                                            <i class="fas fa-list mr-2"></i>Voir toutes les réclamations
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="ajout_gestion_reclamations.php" class="btn btn-success btn-block">
                                            <i class="fas fa-plus mr-2"></i>Nouvelle réclamation
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="extraction_gestion_reclamations.php" class="btn btn-info btn-block">
                                            <i class="fas fa-file-excel mr-2"></i>Export Excel
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="gestion_reclamations.php?filterEtat=En cours" class="btn btn-warning btn-block">
                                            <i class="fas fa-spinner mr-2"></i>Réclamations en cours
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <div class="col-md-3">
                                        <a href="maitrise_liste_document.php" class="btn btn-primary btn-block">
                                            <i class="fas fa-file-alt mr-2"></i>Gestion Documents
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="plan_amelioration_smq.php" class="btn btn-warning btn-block">
                                            <i class="fas fa-chart-line mr-2"></i>Plans Amélioration
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="gestion_reclamations.php" class="btn btn-danger btn-block">
                                            <i class="fas fa-comments mr-2"></i>Réclamations Clients
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="extraction_global.php" class="btn btn-info btn-block">
                                            <i class="fas fa-file-excel mr-2"></i>Export Global
                                        </a>
                                    </div>
                                <?php endif; ?>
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
<!-- Select2 -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script>
    // Initialisation de Select2
    $(document).ready(function() {
        $('select').select2({
            width: '100%'
        });
    });

    // Graphique de synthèse pour la vue d'ensemble
    <?php if ($selected_module == 'overview'): ?>
    const overviewCtx = document.getElementById('overviewChart').getContext('2d');
    const overviewChart = new Chart(overviewCtx, {
        type: 'bar',
        data: {
            labels: ['Documents', 'Plans Amélioration', 'Réclamations'],
            datasets: [{
                label: 'Total',
                data: [
                    <?php echo $global_stats['documents']['total_documents']; ?>,
                    <?php echo $global_stats['plans_amelioration']['total_plans']; ?>,
                    <?php echo $global_stats['reclamations']['total_reclamations']; ?>
                ],
                backgroundColor: '#03224c',
                borderWidth: 0
            }, {
                label: 'Taux de Réussite (%)',
                data: [
                    <?php echo $global_stats['documents']['taux_maitrise']; ?>,
                    <?php echo $global_stats['plans_amelioration']['taux_realisation']; ?>,
                    <?php echo $global_stats['reclamations']['taux_resolution']; ?>
                ],
                backgroundColor: '#28a745',
                borderWidth: 0,
                type: 'line',
                yAxisID: 'y1'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: 'Quantité'
                    }
                },
                y1: {
                    position: 'right',
                    beginAtZero: true,
                    max: 100,
                    title: {
                        display: true,
                        text: 'Taux (%)'
                    },
                    grid: {
                        drawOnChartArea: false
                    }
                }
            }
        }
    });

    // Graphique des taux de réussite
    const tauxReussiteCtx = document.getElementById('tauxReussiteChart').getContext('2d');
    const tauxReussiteChart = new Chart(tauxReussiteCtx, {
        type: 'doughnut',
        data: {
            labels: ['Documents Maîtrisés', 'Plans Réalisés', 'Réclamations Résolues'],
            datasets: [{
                data: [
                    <?php echo $global_stats['documents']['taux_maitrise']; ?>,
                    <?php echo $global_stats['plans_amelioration']['taux_realisation']; ?>,
                    <?php echo $global_stats['reclamations']['taux_resolution']; ?>
                ],
                backgroundColor: [
                    '#03224c',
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
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.label + ': ' + context.raw + '%';
                        }
                    }
                }
            }
        }
    });
    <?php endif; ?>

    // Graphiques pour le module Documents
    <?php if ($selected_module == 'documents'): ?>
    const docActionCtx = document.getElementById('docActionChart').getContext('2d');
    const docActionChart = new Chart(docActionCtx, {
        type: 'doughnut',
        data: {
            labels: ['Créer', 'Réviser', 'Codifier', 'Maîtriser'],
            datasets: [{
                data: [
                    <?php echo $global_stats['documents']['total_creer']; ?>,
                    <?php echo $global_stats['documents']['total_reviser']; ?>,
                    <?php echo $global_stats['documents']['total_codifier']; ?>,
                    <?php echo $global_stats['documents']['total_maitrise']; ?>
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

    const docEvolutionCtx = document.getElementById('docEvolutionChart').getContext('2d');
    const docEvolutionChart = new Chart(docEvolutionCtx, {
        type: 'line',
        data: {
            labels: ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'],
            datasets: [{
                label: 'Total Documents',
                data: <?php echo json_encode(array_column($chart_data['documents']['evolution'], 'total')); ?>,
                borderColor: '#03224c',
                backgroundColor: 'rgba(3, 34, 76, 0.1)',
                tension: 0.4,
                fill: true
            }, {
                label: 'Documents Maîtrisés',
                data: <?php echo json_encode(array_column($chart_data['documents']['evolution'], 'maitrises')); ?>,
                borderColor: '#28a745',
                backgroundColor: 'rgba(40, 167, 69, 0.1)',
                tension: 0.4,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });
    <?php endif; ?>

    // Graphiques pour le module Plans d'Amélioration
    <?php if ($selected_module == 'plans_amelioration'): ?>
    const pacStatusCtx = document.getElementById('pacStatusChart').getContext('2d');
    const pacStatusChart = new Chart(pacStatusCtx, {
        type: 'pie',
        data: {
            labels: ['Ouverts', 'Terminés', 'Clôturés', 'Annulés', 'Suspendus', 'Réalisés'],
            datasets: [{
                data: [
                    <?php echo $chart_data['plans_amelioration']['statuts']['Ouvert']; ?>,
                    <?php echo $chart_data['plans_amelioration']['statuts']['Terminé']; ?>,
                    <?php echo $chart_data['plans_amelioration']['statuts']['Clôturé']; ?>,
                    <?php echo $chart_data['plans_amelioration']['statuts']['Annulé']; ?>,
                    <?php echo $chart_data['plans_amelioration']['statuts']['Suspendue']; ?>,
                    <?php echo $chart_data['plans_amelioration']['statuts']['Réalisés']; ?>
                ],
                backgroundColor: [
                    '#17a2b8',
                    '#28a745',
                    '#6c757d',
                    '#dc3545',
                    '#ffc107',
                    '#20c997'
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
                            return `${label}: ${value} (${percentage}%)`;
                        }
                    }
                }
            }
        }
    });

    const pacMonthlyCtx = document.getElementById('pacMonthlyChart').getContext('2d');
    const pacMonthlyChart = new Chart(pacMonthlyCtx, {
        type: 'bar',
        data: {
            labels: ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'],
            datasets: [{
                label: 'Total Plans',
                data: <?php echo json_encode(array_column($chart_data['plans_amelioration']['mensuel'], 'total')); ?>,
                backgroundColor: '#03224c',
                borderWidth: 0
            }, {
                label: 'Plans Terminés',
                data: <?php echo json_encode(array_column($chart_data['plans_amelioration']['mensuel'], 'termines')); ?>,
                backgroundColor: '#28a745',
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });

    const pacProcessusCtx = document.getElementById('pacProcessusChart').getContext('2d');
    const pacProcessusChart = new Chart(pacProcessusCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_column($chart_data['plans_amelioration']['processus'], 'nomprocessus')); ?>,
            datasets: [{
                label: 'Nombre de Plans',
                data: <?php echo json_encode(array_column($chart_data['plans_amelioration']['processus'], 'count')); ?>,
                backgroundColor: '#03224c',
                borderWidth: 0
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                x: {
                    beginAtZero: true
                }
            }
        }
    });
    <?php endif; ?>

    // Graphiques pour le module Réclamations
    <?php if ($selected_module == 'reclamations'): ?>
    const reclamTypeCtx = document.getElementById('reclamTypeChart').getContext('2d');
    const reclamTypeChart = new Chart(reclamTypeCtx, {
        type: 'doughnut',
        data: {
            labels: ['Réclamations', 'Suggestions'],
            datasets: [{
                data: [
                    <?php echo $chart_data['reclamations']['types']['reclamation']; ?>,
                    <?php echo $chart_data['reclamations']['types']['suggestion']; ?>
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

    const reclamEtatCtx = document.getElementById('reclamEtatChart').getContext('2d');
    const reclamEtatChart = new Chart(reclamEtatCtx, {
        type: 'pie',
        data: {
            labels: ['Résolu', 'En cours', 'Litige'],
            datasets: [{
                data: [
                    <?php echo $chart_data['reclamations']['etats']['Résolu']; ?>,
                    <?php echo $chart_data['reclamations']['etats']['En cours']; ?>,
                    <?php echo $chart_data['reclamations']['etats']['Litige']; ?>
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

    const reclamMonthlyCtx = document.getElementById('reclamMonthlyChart').getContext('2d');
    const reclamMonthlyChart = new Chart(reclamMonthlyCtx, {
        type: 'line',
        data: {
            labels: ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'],
            datasets: [{
                label: 'Total Réclamations',
                data: <?php echo json_encode(array_column($chart_data['reclamations']['mensuel'], 'total')); ?>,
                borderColor: '#03224c',
                backgroundColor: 'rgba(3, 34, 76, 0.1)',
                tension: 0.4,
                fill: true
            }, {
                label: 'Réclamations Résolues',
                data: <?php echo json_encode(array_column($chart_data['reclamations']['mensuel'], 'resolues')); ?>,
                borderColor: '#28a745',
                backgroundColor: 'rgba(40, 167, 69, 0.1)',
                tension: 0.4,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });

    const reclamRecevabiliteCtx = document.getElementById('reclamRecevabiliteChart').getContext('2d');
    const reclamRecevabiliteChart = new Chart(reclamRecevabiliteCtx, {
        type: 'polarArea',
        data: {
            labels: ['Recevables', 'Non recevables'],
            datasets: [{
                data: [
                    <?php echo $chart_data['reclamations']['recevabilite']['Oui']; ?>,
                    <?php echo $chart_data['reclamations']['recevabilite']['Non']; ?>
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
    <?php endif; ?>

    // Animation des cartes de statistiques
    $(document).ready(function() {
        $('.stat-card, .small-box').hover(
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
    /* Styles pour les cartes de statistiques */
    .stat-card {
        text-align: center;
        padding: 15px;
        border-radius: 8px;
        color: white;
        margin-bottom: 15px;
        transition: transform 0.3s ease;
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

    .primary-card {
        background: linear-gradient(135deg, #03224c, #1e4a8e);
    }

    .success-card {
        background: linear-gradient(135deg, #28a745, #20c997);
    }

    .warning-card {
        background: linear-gradient(135deg, #ffc107, #fd7e14);
    }

    .retard-card {
        background: linear-gradient(135deg, #dc3545, #c82333);
    }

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

    /* Styles pour les boutons de navigation */
    .btn-outline-primary.active {
        background-color: #03224c;
        border-color: #03224c;
        color: white;
    }

    .btn-outline-success.active {
        background-color: #28a745;
        border-color: #28a745;
        color: white;
    }

    .btn-outline-warning.active {
        background-color: #ffc107;
        border-color: #ffc107;
        color: #212529;
    }

    .btn-outline-danger.active {
        background-color: #dc3545;
        border-color: #dc3545;
        color: white;
    }
</style>
