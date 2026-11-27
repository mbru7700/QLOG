<?php
require_once('login-form/identifier.php');                 // session + auth
require_once(__DIR__ . '/security_fiche_synthese.php');    // fuseau + en-têtes + helpers
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// ---------------------------------------------------------------------------
// Lecture + validation des filtres (A03/A04)
// ---------------------------------------------------------------------------
function fs_date_or($val, $default) {
    $d = DateTime::createFromFormat('Y-m-d', (string)$val);
    return ($d && $d->format('Y-m-d') === $val) ? $val : $default;
}
$date_debut = fs_date_or($_GET['date_debut'] ?? '', date('Y-m-01', strtotime('-1 month')));
$date_fin   = fs_date_or($_GET['date_fin'] ?? '', date('Y-m-t'));

$processus_filter = (isset($_GET['processus']) && ctype_digit((string)$_GET['processus'])) ? (int)$_GET['processus'] : '';
$auditeur_filter  = (isset($_GET['auditeur']) && ctype_digit((string)$_GET['auditeur'])) ? (int)$_GET['auditeur'] : '';

// Période précédente (même durée, décalée d'un mois) pour comparaison
$date_debut_precedent = date('Y-m-d', strtotime($date_debut . ' -1 month'));
$date_fin_precedent   = date('Y-m-d', strtotime($date_fin . ' -1 month'));

// ---------------------------------------------------------------------------
// FILTRE COMMUN appliqué à TOUTES les requêtes : liaison par clé étrangère
//   fiche -> répartition -> processus, puis conditions processus / auditeur.
//   La jointure FK est 1:1 (une répartition par fiche), donc aucun SUM gonflé.
// ---------------------------------------------------------------------------
$filtre_join = " LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idreparation_plan_audit = f.idreparation_plan_audit
                 LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus ";
$filtre_where = "";
$filtre_params = [];
if ($processus_filter !== '') { $filtre_where .= " AND pr.idprocessus = ? "; $filtre_params[] = $processus_filter; }
if ($auditeur_filter !== '')  { $filtre_where .= " AND f.numat = ? ";        $filtre_params[] = $auditeur_filter; }

// Helper : exécute une requête en fusionnant les paramètres de période + filtres
function fs_run($pdo, $sql, $periodeParams, $filtre_params) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge($periodeParams, $filtre_params));
    return $stmt;
}

// ---------------------------------------------------------------------------
// Statistiques globales (période courante)
// ---------------------------------------------------------------------------
$sql_stats = "SELECT
    COUNT(DISTINCT f.idfichesynthese) as total_fiches,
    SUM(f.nbre_pf) as total_pf, SUM(f.nbre_pa) as total_pa,
    SUM(f.nbre_ps) as total_ps, SUM(f.nbre_nc) as total_nc,
    COUNT(DISTINCT f.idplan_audit_interne) as total_audits
FROM fiche_synthese_audit_smq f $filtre_join
WHERE f.date_realisation_audit BETWEEN ? AND ? $filtre_where";
$stats = fs_run($pdo, $sql_stats, [$date_debut, $date_fin], $filtre_params)->fetch(PDO::FETCH_ASSOC);

// Statistiques période précédente (mêmes filtres)
$sql_stats_prec = "SELECT
    COUNT(DISTINCT f.idfichesynthese) as total_fiches_prec,
    SUM(f.nbre_pf) as total_pf_prec, SUM(f.nbre_pa) as total_pa_prec,
    SUM(f.nbre_ps) as total_ps_prec, SUM(f.nbre_nc) as total_nc_prec
FROM fiche_synthese_audit_smq f $filtre_join
WHERE f.date_realisation_audit BETWEEN ? AND ? $filtre_where";
$stats_prec = fs_run($pdo, $sql_stats_prec, [$date_debut_precedent, $date_fin_precedent], $filtre_params)->fetch(PDO::FETCH_ASSOC);

// Normaliser (éviter les null)
foreach (['total_fiches','total_pf','total_pa','total_ps','total_nc','total_audits'] as $k) { $stats[$k] = (int)($stats[$k] ?? 0); }
foreach (['total_fiches_prec','total_pf_prec','total_pa_prec','total_ps_prec','total_nc_prec'] as $k) { $stats_prec[$k] = (int)($stats_prec[$k] ?? 0); }

function calculerEvolution($actuel, $precedent) {
    if ($precedent == 0) return $actuel > 0 ? 100 : 0;
    return round((($actuel - $precedent) / $precedent) * 100, 1);
}

$total_constats = $stats['total_pf'] + $stats['total_pa'] + $stats['total_ps'] + $stats['total_nc'];
$total_constats_prec = $stats_prec['total_pf_prec'] + $stats_prec['total_pa_prec'] + $stats_prec['total_ps_prec'] + $stats_prec['total_nc_prec'];

$taux_conformite = $total_constats > 0 ? round((($stats['total_pf'] + $stats['total_pa']) / $total_constats) * 100, 1) : 0;
$taux_conformite_prec = $total_constats_prec > 0 ? round((($stats_prec['total_pf_prec'] + $stats_prec['total_pa_prec']) / $total_constats_prec) * 100, 1) : 0;
$evolution_conformite = calculerEvolution($taux_conformite, $taux_conformite_prec);

$taux_nc = $total_constats > 0 ? round(($stats['total_nc'] / $total_constats) * 100, 1) : 0;
$taux_nc_prec = $total_constats_prec > 0 ? round(($stats_prec['total_nc_prec'] / $total_constats_prec) * 100, 1) : 0;
$evolution_nc = calculerEvolution($taux_nc, $taux_nc_prec);

$ratio_pf_nc = ($stats['total_nc'] > 0) ? round($stats['total_pf'] / $stats['total_nc'], 2) : ($stats['total_pf'] > 0 ? $stats['total_pf'] : 0);

// ---------------------------------------------------------------------------
// Évolution mensuelle
// ---------------------------------------------------------------------------
$sql_mois = "SELECT
    DATE_FORMAT(f.date_realisation_audit, '%Y-%m') as mois,
    DATE_FORMAT(f.date_realisation_audit, '%b %Y') as mois_format,
    COUNT(DISTINCT f.idfichesynthese) as nb_fiches,
    SUM(f.nbre_pf) as total_pf, SUM(f.nbre_pa) as total_pa,
    SUM(f.nbre_ps) as total_ps, SUM(f.nbre_nc) as total_nc
FROM fiche_synthese_audit_smq f $filtre_join
WHERE f.date_realisation_audit BETWEEN ? AND ? $filtre_where
GROUP BY DATE_FORMAT(f.date_realisation_audit, '%Y-%m')
ORDER BY mois";
$data_mois = fs_run($pdo, $sql_mois, [$date_debut, $date_fin], $filtre_params)->fetchAll(PDO::FETCH_ASSOC);

// Listes pour les filtres
$processus = $pdo->query("SELECT DISTINCT ps.idprocessus, ps.nomprocessus, ps.codeprocessus FROM processus_smq ps ORDER BY ps.codeprocessus")->fetchAll(PDO::FETCH_ASSOC);
$auditeurs = $pdo->query("SELECT DISTINCT p.numat, CONCAT(p.nomauditer, ' ', p.prenomauditer) as nom_complet
    FROM auditeur_interne_smq p WHERE p.nomauditer IS NOT NULL AND p.prenomauditer IS NOT NULL
    ORDER BY p.nomauditer, p.prenomauditer")->fetchAll(PDO::FETCH_ASSOC);

// ---------------------------------------------------------------------------
// Fiches récentes (liaison FK = plus de doublons ni de processus erroné)
// ---------------------------------------------------------------------------
$sql_recent = "SELECT
    f.idfichesynthese, f.date_realisation_audit,
    f.nbre_pf, f.nbre_pa, f.nbre_ps, f.nbre_nc,
    ps.nomprocessus, ps.codeprocessus,
    CONCAT(na.numero_notif, ' ', na.annee_notif) as numero_audit
FROM fiche_synthese_audit_smq f
LEFT JOIN plan_audit_interne_smq pa ON f.idplan_audit_interne = pa.idplan_audit_interne
LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idreparation_plan_audit = f.idreparation_plan_audit
LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
WHERE f.date_realisation_audit BETWEEN ? AND ? $filtre_where
ORDER BY f.date_realisation_audit DESC, f.idfichesynthese DESC
LIMIT 10";
$fiches_recentes = fs_run($pdo, $sql_recent, [$date_debut, $date_fin], $filtre_params)->fetchAll(PDO::FETCH_ASSOC);

// ---------------------------------------------------------------------------
// Statistiques par processus (liaison FK = chiffres distincts par processus)
// ---------------------------------------------------------------------------
$sql_processus_stats = "SELECT
    ps.codeprocessus, ps.nomprocessus,
    COUNT(DISTINCT f.idfichesynthese) as nb_fiches,
    SUM(f.nbre_pf) as total_pf, SUM(f.nbre_pa) as total_pa,
    SUM(f.nbre_ps) as total_ps, SUM(f.nbre_nc) as total_nc,
    (SUM(f.nbre_pf) + SUM(f.nbre_pa) + SUM(f.nbre_ps) + SUM(f.nbre_nc)) as total_constats
FROM fiche_synthese_audit_smq f
LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idreparation_plan_audit = f.idreparation_plan_audit
LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
WHERE f.date_realisation_audit BETWEEN ? AND ? AND ps.idprocessus IS NOT NULL $filtre_where
GROUP BY ps.idprocessus
ORDER BY total_nc DESC, nb_fiches DESC
LIMIT 10";
$processus_stats = fs_run($pdo, $sql_processus_stats, [$date_debut, $date_fin], $filtre_params)->fetchAll(PDO::FETCH_ASSOC);

// ---------------------------------------------------------------------------
// Tendance par jour de la semaine
// ---------------------------------------------------------------------------
$sql_tendance_jour = "SELECT
    DAYNAME(f.date_realisation_audit) as jour_semaine,
    COUNT(DISTINCT f.idfichesynthese) as nb_fiches,
    SUM(f.nbre_nc) as total_nc
FROM fiche_synthese_audit_smq f $filtre_join
WHERE f.date_realisation_audit BETWEEN ? AND ? $filtre_where
GROUP BY DAYNAME(f.date_realisation_audit)
ORDER BY FIELD(DAYNAME(f.date_realisation_audit), 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')";
$tendance_jour = fs_run($pdo, $sql_tendance_jour, [$date_debut, $date_fin], $filtre_params)->fetchAll(PDO::FETCH_ASSOC);

// ---------------------------------------------------------------------------
// Audits nécessitant un suivi (plus de NC)
// ---------------------------------------------------------------------------
$sql_top_nc = "SELECT
    CONCAT(na.numero_notif, ' ', na.annee_notif) as numero_audit,
    COUNT(DISTINCT f.idfichesynthese) as nb_fiches,
    SUM(f.nbre_nc) as total_nc, SUM(f.nbre_pf) as total_pf, SUM(f.nbre_ps) as total_ps,
    pa.idplan_audit_interne
FROM fiche_synthese_audit_smq f
LEFT JOIN plan_audit_interne_smq pa ON f.idplan_audit_interne = pa.idplan_audit_interne
LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
$filtre_join
WHERE f.date_realisation_audit BETWEEN ? AND ? $filtre_where
GROUP BY pa.idplan_audit_interne
HAVING SUM(f.nbre_nc) > 0
ORDER BY total_nc DESC
LIMIT 5";
$top_nc = fs_run($pdo, $sql_top_nc, [$date_debut, $date_fin], $filtre_params)->fetchAll(PDO::FETCH_ASSOC);
?>

<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
</div>
</aside>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <center><strong><b>TABLEAU DE BORD - ANALYSE DES AUDITS INTERNES</b></strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <!-- Filtres -->
            <div class="card card-default">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">Filtres de période et sélection</h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-minus"></i></button>
                    </div>
                </div>
                <div class="card-body">
                    <form method="GET" action="" class="row" id="filtresForm">
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Date début</label>
                                <input type="date" name="date_debut" class="form-control auto-filtre" value="<?php echo htmlspecialchars($date_debut, ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Date fin</label>
                                <input type="date" name="date_fin" class="form-control auto-filtre" value="<?php echo htmlspecialchars($date_fin, ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Processus</label>
                                <select name="processus" class="form-control select2 auto-filtre">
                                    <option value="">Tous les processus</option>
                                    <?php foreach ($processus as $proc): ?>
                                        <option value="<?php echo (int)$proc['idprocessus']; ?>" <?php echo ($processus_filter !== '' && $processus_filter == $proc['idprocessus']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($proc['codeprocessus'] . ' - ' . $proc['nomprocessus']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Auditeur</label>
                                <select name="auditeur" class="form-control select2 auto-filtre">
                                    <option value="">Tous les auditeurs</option>
                                    <?php foreach ($auditeurs as $aud): ?>
                                        <option value="<?php echo (int)$aud['numat']; ?>" <?php echo ($auditeur_filter !== '' && $auditeur_filter == $aud['numat']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($aud['nom_complet']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Appliquer les filtres</button>
                            <a href="dashboard_fiche_synthese_audit.php" class="btn btn-secondary"><i class="fas fa-sync-alt"></i> Réinitialiser</a>
                            <small class="text-muted ml-2">Les visuels se mettent à jour automatiquement à chaque changement de filtre.</small>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Indicateurs de Performance -->
            <div class="row">
                <div class="col-lg-2 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h3><?php echo $stats['total_fiches']; ?></h3>
                            <p>Fiches de synthèse</p>
                            <div style="font-size: 12px;">
                                <?php
                                $evolution_fiches = calculerEvolution($stats['total_fiches'], $stats_prec['total_fiches_prec']);
                                $icon_fiches = $evolution_fiches >= 0 ? 'fa-arrow-up' : 'fa-arrow-down';
                                $color_fiches = $evolution_fiches >= 0 ? 'success' : 'danger';
                                ?>
                                <i class="fas <?php echo $icon_fiches; ?> text-<?php echo $color_fiches; ?>"></i>
                                <?php echo abs($evolution_fiches); ?>% vs période précédente
                            </div>
                        </div>
                        <div class="icon"><i class="fas fa-file-alt"></i></div>
                        <a href="#" class="small-box-footer"><?php echo date('d/m/Y', strtotime($date_debut)); ?> - <?php echo date('d/m/Y', strtotime($date_fin)); ?></a>
                    </div>
                </div>

                <div class="col-lg-2 col-6">
                    <div class="small-box bg-success">
                        <div class="inner">
                            <h3><?php echo $taux_conformite; ?>%</h3>
                            <p>Taux de Conformité</p>
                            <div style="font-size: 12px;">
                                <?php $icon_conformite = $evolution_conformite >= 0 ? 'fa-arrow-up' : 'fa-arrow-down'; $color_conformite = $evolution_conformite >= 0 ? 'success' : 'danger'; ?>
                                <i class="fas <?php echo $icon_conformite; ?> text-<?php echo $color_conformite; ?>"></i>
                                <?php echo abs($evolution_conformite); ?>% vs période précédente
                            </div>
                        </div>
                        <div class="icon"><i class="fas fa-chart-line"></i></div>
                        <a href="#" class="small-box-footer">PF + PA / Total</a>
                    </div>
                </div>

                <div class="col-lg-2 col-6">
                    <div class="small-box bg-danger">
                        <div class="inner">
                            <h3><?php echo $taux_nc; ?>%</h3>
                            <p>Taux de Non-Conformités</p>
                            <div style="font-size: 12px;">
                                <?php $icon_nc = $evolution_nc <= 0 ? 'fa-arrow-down' : 'fa-arrow-up'; $color_nc = $evolution_nc <= 0 ? 'success' : 'danger'; ?>
                                <i class="fas <?php echo $icon_nc; ?> text-<?php echo $color_nc; ?>"></i>
                                <?php echo abs($evolution_nc); ?>% vs période précédente
                            </div>
                        </div>
                        <div class="icon"><i class="fas fa-exclamation-circle"></i></div>
                        <a href="#" class="small-box-footer">NC / Total</a>
                    </div>
                </div>

                <div class="col-lg-2 col-6">
                    <div class="small-box bg-warning">
                        <div class="inner">
                            <h3><?php echo $ratio_pf_nc; ?></h3>
                            <p>Ratio PF/NC</p>
                            <div style="font-size: 12px;">
                                <?php
                                $ratio_pf_nc_prec = ($stats_prec['total_nc_prec'] > 0) ? round($stats_prec['total_pf_prec'] / $stats_prec['total_nc_prec'], 2) : ($stats_prec['total_pf_prec'] > 0 ? $stats_prec['total_pf_prec'] : 0);
                                $evolution_ratio = calculerEvolution($ratio_pf_nc, $ratio_pf_nc_prec);
                                $icon_ratio = $evolution_ratio >= 0 ? 'fa-arrow-up' : 'fa-arrow-down';
                                $color_ratio = $evolution_ratio >= 0 ? 'success' : 'danger';
                                ?>
                                <i class="fas <?php echo $icon_ratio; ?> text-<?php echo $color_ratio; ?>"></i>
                                <?php echo abs($evolution_ratio); ?>%
                            </div>
                        </div>
                        <div class="icon"><i class="fas fa-balance-scale"></i></div>
                        <a href="#" class="small-box-footer">Points Forts par NC</a>
                    </div>
                </div>

                <div class="col-lg-2 col-6">
                    <div class="small-box" style="background-color:#6c757d;color:white">
                        <div class="inner">
                            <h3><?php echo $stats['total_audits']; ?></h3>
                            <p>Audits réalisés</p>
                            <div style="font-size: 12px;">
                                <?php $avg_fiches_audit = $stats['total_audits'] > 0 ? round($stats['total_fiches'] / $stats['total_audits'], 1) : 0; ?>
                                <i class="fas fa-calculator"></i> <?php echo $avg_fiches_audit; ?> fiches/audit
                            </div>
                        </div>
                        <div class="icon"><i class="fas fa-clipboard-check"></i></div>
                        <a href="#" class="small-box-footer">Programmes d'audit</a>
                    </div>
                </div>

                <div class="col-lg-2 col-6">
                    <div class="small-box" style="background-color:#17a2b8;color:white">
                        <div class="inner">
                            <h3><?php echo $total_constats; ?></h3>
                            <p>Total Constatations</p>
                            <div style="font-size: 12px;">
                                <?php $evolution_constats = calculerEvolution($total_constats, $total_constats_prec); $icon_constats = $evolution_constats >= 0 ? 'fa-arrow-up' : 'fa-arrow-down'; $color_constats = $evolution_constats >= 0 ? 'success' : 'danger'; ?>
                                <i class="fas <?php echo $icon_constats; ?> text-<?php echo $color_constats; ?>"></i> <?php echo abs($evolution_constats); ?>%
                            </div>
                        </div>
                        <div class="icon"><i class="fas fa-chart-bar"></i></div>
                        <a href="#" class="small-box-footer">PF + PA + PS + NC</a>
                    </div>
                </div>
            </div>

            <!-- Graphiques -->
            <div class="row">
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Évolution mensuelle des constatations</h3>
                        </div>
                        <div class="card-body"><div class="chart"><canvas id="lineChart" style="min-height:300px;height:300px;max-height:300px;max-width:100%;"></canvas></div></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white">
                            <h3 class="card-title">Répartition des constatations</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart"><canvas id="pieChart" style="min-height:250px;height:250px;max-height:250px;max-width:100%;"></canvas></div>
                            <div class="mt-3">
                                <div class="progress" style="height: 20px;">
                                    <div class="progress-bar bg-success" style="width: <?php echo $taux_conformite; ?>%">Conformité: <?php echo $taux_conformite; ?>%</div>
                                    <div class="progress-bar bg-danger" style="width: <?php echo $taux_nc; ?>%">NC: <?php echo $taux_nc; ?>%</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Cartes par catégorie -->
            <div class="row">
                <?php
                $cats = [
                    ['Points Forts', $stats['total_pf'], $stats_prec['total_pf_prec'], 'success', 'fa-thumbs-up'],
                    ['Pistes d\'Amélioration', $stats['total_pa'], $stats_prec['total_pa_prec'], 'secondary', 'fa-chart-line'],
                    ['Points Sensibles', $stats['total_ps'], $stats_prec['total_ps_prec'], 'warning', 'fa-exclamation-triangle'],
                    ['Non-Conformités', $stats['total_nc'], $stats_prec['total_nc_prec'], 'danger', 'fa-times-circle'],
                ];
                foreach ($cats as $c):
                    $pct = $total_constats > 0 ? round(($c[1] / $total_constats) * 100, 1) : 0;
                    $evo = calculerEvolution($c[1], $c[2]);
                    $ic = $evo >= 0 ? 'fa-arrow-up' : 'fa-arrow-down';
                    $co = $evo >= 0 ? 'success' : 'danger';
                ?>
                <div class="col-lg-3 col-6">
                    <div class="info-box bg-gradient-<?php echo $c[3]; ?>">
                        <span class="info-box-icon"><i class="fas <?php echo $c[4]; ?>"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text"><?php echo $c[0]; ?></span>
                            <span class="info-box-number"><?php echo $c[1]; ?></span>
                            <div class="progress"><div class="progress-bar" style="width: <?php echo $pct; ?>%"></div></div>
                            <span class="progress-description">
                                <?php echo $pct; ?>% du total
                                <span class="float-right text-<?php echo $co; ?>"><i class="fas <?php echo $ic; ?>"></i> <?php echo abs($evo); ?>%</span>
                            </span>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Top des processus par NC -->
            <div class="row">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white"><h3 class="card-title">Top des processus par NC</h3></div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover">
                                    <thead>
                                        <tr><th>Processus</th><th class="text-center">NC</th><th class="text-center">PF</th><th class="text-center">PS</th><th class="text-center">Total</th><th class="text-center">Ratio PF/NC</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($processus_stats)): ?>
                                            <tr><td colspan="6" class="text-center">Aucune donnée pour ces filtres.</td></tr>
                                        <?php else: foreach ($processus_stats as $proc):
                                            $ratio_proc = $proc['total_nc'] > 0 ? round($proc['total_pf'] / $proc['total_nc'], 2) : ($proc['total_pf'] > 0 ? $proc['total_pf'] : 0);
                                        ?>
                                        <tr>
                                            <td><small><?php echo htmlspecialchars($proc['codeprocessus']); ?></small><br><strong><?php echo htmlspecialchars($proc['nomprocessus']); ?></strong></td>
                                            <td class="text-center"><span class="badge bg-danger"><?php echo (int)$proc['total_nc']; ?></span></td>
                                            <td class="text-center"><span class="badge bg-success"><?php echo (int)$proc['total_pf']; ?></span></td>
                                            <td class="text-center"><span class="badge bg-warning"><?php echo (int)$proc['total_ps']; ?></span></td>
                                            <td class="text-center"><span class="badge bg-primary"><?php echo (int)$proc['total_constats']; ?></span></td>
                                            <td class="text-center"><span class="badge <?php echo $ratio_proc >= 2 ? 'bg-success' : ($ratio_proc >= 1 ? 'bg-warning' : 'bg-danger'); ?>"><?php echo $ratio_proc; ?></span></td>
                                        </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tendance par jour -->
            <div class="row">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white"><h3 class="card-title">Tendance des audits par jour de la semaine</h3></div>
                        <div class="card-body"><div class="chart"><canvas id="barChart" style="min-height:250px;height:250px;max-height:250px;max-width:100%;"></canvas></div></div>
                    </div>
                </div>
            </div>

            <!-- Fiches récentes -->
            <div class="card">
                <div class="card-header" style="background-color:#03224c;color:white"><h3 class="card-title">Fiches de synthèse récentes</h3></div>
                <div class="card-body table-responsive p-0">
                    <table class="table table-hover text-nowrap">
                        <thead>
                            <tr style="background-color:#f8f9fa">
                                <th>ID Fiche</th><th>Date réalisation</th><th>N° Audit</th><th>Processus</th>
                                <th class="text-center">PF</th><th class="text-center">PA</th><th class="text-center">PS</th><th class="text-center">NC</th><th>Total</th><th>Ratio PF/NC</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($fiches_recentes)): ?>
                                <tr><td colspan="10" class="text-center">Aucune fiche trouvée pour la période sélectionnée</td></tr>
                            <?php else: foreach ($fiches_recentes as $fiche):
                                $total = $fiche['nbre_pf'] + $fiche['nbre_pa'] + $fiche['nbre_ps'] + $fiche['nbre_nc'];
                                $ratio = $fiche['nbre_nc'] > 0 ? round($fiche['nbre_pf'] / $fiche['nbre_nc'], 2) : ($fiche['nbre_pf'] > 0 ? $fiche['nbre_pf'] : 0);
                            ?>
                                <tr>
                                    <td>FS-<?php echo str_pad($fiche['idfichesynthese'], 4, '0', STR_PAD_LEFT); ?></td>
                                    <td><?php echo date('d/m/Y', strtotime($fiche['date_realisation_audit'])); ?></td>
                                    <td><?php echo htmlspecialchars($fiche['numero_audit'] ?? 'N/A'); ?></td>
                                    <td><small><?php echo htmlspecialchars($fiche['codeprocessus'] ?? ''); ?></small><br><?php echo htmlspecialchars($fiche['nomprocessus'] ?? 'Non spécifié'); ?></td>
                                    <td class="text-center"><span class="badge bg-success"><?php echo (int)$fiche['nbre_pf']; ?></span></td>
                                    <td class="text-center"><span class="badge bg-secondary"><?php echo (int)$fiche['nbre_pa']; ?></span></td>
                                    <td class="text-center"><span class="badge bg-warning"><?php echo (int)$fiche['nbre_ps']; ?></span></td>
                                    <td class="text-center"><span class="badge bg-danger"><?php echo (int)$fiche['nbre_nc']; ?></span></td>
                                    <td><span class="badge bg-primary"><?php echo $total; ?></span></td>
                                    <td><span class="badge <?php echo $ratio >= 2 ? 'bg-success' : ($ratio >= 1 ? 'bg-warning' : 'bg-danger'); ?>"><?php echo $ratio; ?></span></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Audits nécessitant un suivi -->
            <div class="row">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header" style="background-color:#03224c;color:white"><h3 class="card-title">Audits nécessitant un suivi particulier</h3></div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover">
                                    <thead>
                                        <tr><th>N° Audit</th><th class="text-center">Fiches</th><th class="text-center">PF</th><th class="text-center">PS</th><th class="text-center">NC</th><th class="text-center">Ratio PF/NC</th><th class="text-center">Actions</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($top_nc)): ?>
                                            <tr><td colspan="7" class="text-center">Aucun audit avec des non-conformités</td></tr>
                                        <?php else: foreach ($top_nc as $audit):
                                            $ratio_audit = $audit['total_nc'] > 0 ? round($audit['total_pf'] / $audit['total_nc'], 2) : ($audit['total_pf'] > 0 ? $audit['total_pf'] : 0);
                                        ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($audit['numero_audit']); ?></strong></td>
                                            <td class="text-center"><span class="badge bg-info"><?php echo (int)$audit['nb_fiches']; ?></span></td>
                                            <td class="text-center"><span class="badge bg-success"><?php echo (int)$audit['total_pf']; ?></span></td>
                                            <td class="text-center"><span class="badge bg-warning"><?php echo (int)$audit['total_ps']; ?></span></td>
                                            <td class="text-center"><span class="badge bg-danger"><?php echo (int)$audit['total_nc']; ?></span></td>
                                            <td class="text-center"><span class="badge <?php echo $ratio_audit >= 2 ? 'bg-success' : ($ratio_audit >= 1 ? 'bg-warning' : 'bg-danger'); ?>"><?php echo $ratio_audit; ?></span></td>
                                            <td class="text-center"><a href="imprimer_rapport_audit_global.php?idaudit=<?php echo (int)$audit['idplan_audit_interne']; ?>" class="btn btn-sm btn-success" title="Voir rapport" target="_blank"><i class="fas fa-file-pdf"></i> Rapport</a></td>
                                        </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<?php include("pied.php"); ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="plugins/jquery/jquery.min.js"></script>
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="plugins/select2/js/select2.full.min.js"></script>
<script src="dist/js/adminlte.min.js"></script>

<script>
$(document).ready(function() {
    $('.select2').select2({ placeholder: "Sélectionner...", allowClear: true });

    // Les filtres impactent les visuels automatiquement : soumission au changement
    $('#filtresForm').on('change', '.auto-filtre', function() {
        $('#filtresForm').submit();
    });

    const moisLabels = <?php echo json_encode(array_column($data_mois, 'mois_format')); ?>;
    const dataPF = <?php echo json_encode(array_map('intval', array_column($data_mois, 'total_pf'))); ?>;
    const dataPA = <?php echo json_encode(array_map('intval', array_column($data_mois, 'total_pa'))); ?>;
    const dataPS = <?php echo json_encode(array_map('intval', array_column($data_mois, 'total_ps'))); ?>;
    const dataNC = <?php echo json_encode(array_map('intval', array_column($data_mois, 'total_nc'))); ?>;

    new Chart(document.getElementById('lineChart').getContext('2d'), {
        type: 'line',
        data: { labels: moisLabels, datasets: [
            { label: 'Points Forts', data: dataPF, borderColor: '#28a745', backgroundColor: 'rgba(40,167,69,0.1)', tension: 0.3, fill: true, borderWidth: 2 },
            { label: "Pistes d'Amélioration", data: dataPA, borderColor: '#6c757d', backgroundColor: 'rgba(108,117,125,0.1)', tension: 0.3, fill: true, borderWidth: 2 },
            { label: 'Points Sensibles', data: dataPS, borderColor: '#ffc107', backgroundColor: 'rgba(255,193,7,0.1)', tension: 0.3, fill: true, borderWidth: 2 },
            { label: 'Non-Conformités', data: dataNC, borderColor: '#dc3545', backgroundColor: 'rgba(220,53,69,0.1)', tension: 0.3, fill: true, borderWidth: 2 }
        ]},
        options: { responsive: true, plugins: { legend: { position: 'top' }, title: { display: true, text: 'Évolution des constatations par mois' } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
    });

    new Chart(document.getElementById('pieChart').getContext('2d'), {
        type: 'doughnut',
        data: { labels: ['Points Forts', "Pistes d'Amélioration", 'Points Sensibles', 'Non-Conformités'],
            datasets: [{ data: [<?php echo $stats['total_pf']; ?>, <?php echo $stats['total_pa']; ?>, <?php echo $stats['total_ps']; ?>, <?php echo $stats['total_nc']; ?>],
                backgroundColor: ['#28a745','#6c757d','#ffc107','#dc3545'], borderWidth: 2, hoverOffset: 15 }] },
        options: { responsive: true, plugins: { legend: { position: 'bottom' },
            tooltip: { callbacks: { label: function(c) { const t = c.dataset.data.reduce((a,b)=>a+b,0); const p = t ? Math.round((c.raw/t)*100) : 0; return `${c.label}: ${c.raw} (${p}%)`; } } } }, cutout: '50%' }
    });

    const joursData = <?php echo json_encode($tendance_jour); ?>;
    const joursMap = { 'Monday':'Lundi','Tuesday':'Mardi','Wednesday':'Mercredi','Thursday':'Jeudi','Friday':'Vendredi','Saturday':'Samedi','Sunday':'Dimanche' };
    const joursLabels = joursData.map(i => joursMap[i.jour_semaine] || i.jour_semaine);
    const joursNC = joursData.map(i => parseInt(i.total_nc) || 0);
    const joursFiches = joursData.map(i => parseInt(i.nb_fiches) || 0);

    new Chart(document.getElementById('barChart').getContext('2d'), {
        type: 'bar',
        data: { labels: joursLabels, datasets: [
            { label: 'Non-Conformités', data: joursNC, backgroundColor: 'rgba(220,53,69,0.7)', borderColor: 'rgba(220,53,69,1)', borderWidth: 1 },
            { label: 'Fiches de synthèse', data: joursFiches, backgroundColor: 'rgba(0,123,255,0.7)', borderColor: 'rgba(0,123,255,1)', borderWidth: 1 }
        ]},
        options: { responsive: true, plugins: { legend: { position: 'top' } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
    });
});
</script>

<style>
.small-box { border-radius: 10px; transition: all 0.3s ease; box-shadow: 0 1px 3px rgba(0,0,0,0.12); }
.small-box:hover { transform: translateY(-5px); box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
.small-box .icon { font-size: 60px; opacity: 0.9; }
.small-box .inner h3 { font-size: 28px; font-weight: bold; margin-bottom: 5px; }
.small-box .inner p { font-size: 16px; margin-bottom: 5px; }
.card { border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); border: none; margin-bottom: 20px; }
.card-header { border-radius: 10px 10px 0 0 !important; }
.badge { font-size: 12px; padding: 5px 10px; border-radius: 20px; font-weight: 600; }
.chart { position: relative; height: 250px; }
.info-box { border-radius: 10px; margin-bottom: 15px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); transition: all 0.3s ease; }
.info-box-icon { border-radius: 10px 0 0 10px; display: flex; align-items: center; justify-content: center; font-size: 30px; }
.info-box-text { font-size: 14px; font-weight: bold; text-transform: uppercase; }
.info-box-number { font-size: 24px; font-weight: bold; margin: 5px 0; }
.progress { height: 8px; border-radius: 4px; margin: 8px 0; }
.bg-gradient-success { background: linear-gradient(135deg, #28a745 0%, #20c997 100%); color: white; }
.bg-gradient-secondary { background: linear-gradient(135deg, #6c757d 0%, #5a6268 100%); color: white; }
.bg-gradient-warning { background: linear-gradient(135deg, #ffc107 0%, #e0a800 100%); color: white; }
.bg-gradient-danger { background: linear-gradient(135deg, #dc3545 0%, #c82333 100%); color: white; }
.table th { background-color: #03224c; color: white; border: none; }
</style>