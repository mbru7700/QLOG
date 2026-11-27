<?php
require_once('login-form/identifier.php');          // démarre la session applicative + auth (en premier)
require_once(__DIR__ . '/security_fiche_synthese.php'); // se greffe dessus sans redémarrer la session
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// A07 : page protégée (en complément de identifier.php)
fs_require_auth(false);

// Récupérer le profil de l'utilisateur connecté
$userProfile = isset($_SESSION['user_profile']) ? $_SESSION['user_profile'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur');
// Comité habilité à valider le PAC : Administrateur OU service codeserv == 8
$isComite = ($userProfile === 'Administrateur') || ((isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : null) == 8);

// Pagination
$results_per_page = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) { $page = 1; }
$offset = ($page - 1) * $results_per_page;

// Filtres
$filterAudit = isset($_GET['filterAudit']) ? $_GET['filterAudit'] : '';
$filterProcessus = isset($_GET['filterProcessus']) ? $_GET['filterProcessus'] : '';

// Construire les conditions WHERE pour les filtres
$whereConditions = [];
$params = [];
$types = [];

if (!empty($filterAudit)) {
    $whereConditions[] = "f.idplan_audit_interne = ?";
    $params[] = $filterAudit;
    $types[] = PDO::PARAM_INT;
}

if (!empty($filterProcessus)) {
    $whereConditions[] = "ps.codeprocessus = ?";
    $params[] = $filterProcessus;
    $types[] = PDO::PARAM_STR;
}

$whereClause = empty($whereConditions) ? '1=1' : implode(' AND ', $whereConditions);

// Listes déroulantes pour les filtres (basées sur les fiches existantes)
$audits_sql = "SELECT DISTINCT
        f.idplan_audit_interne,
        CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit
    FROM fiche_synthese_audit_smq f
    LEFT JOIN plan_audit_interne_smq pa ON pa.idplan_audit_interne = f.idplan_audit_interne
    LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
    ORDER BY f.idplan_audit_interne DESC";
$audits = $pdo->query($audits_sql)->fetchAll(PDO::FETCH_ASSOC);

// Processus pour filtre : liaison par clé étrangère (plus de jointure date/heure)
$processus_sql = "SELECT DISTINCT
        ps.codeprocessus,
        ps.nomprocessus
    FROM fiche_synthese_audit_smq f
    LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idreparation_plan_audit = f.idreparation_plan_audit
    LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
    WHERE ps.codeprocessus IS NOT NULL
    ORDER BY ps.codeprocessus";
$processus_list = $pdo->query($processus_sql)->fetchAll(PDO::FETCH_ASSOC);

// Requête principale : liaison par clé étrangère
$sql = "SELECT
            f.idfichesynthese,
            f.idplan_audit_interne,
            f.idreparation_plan_audit,
            f.date_realisation_audit,
            f.heure_debut_reali_audit,
            f.heure_fin_reali_audit,
            f.nbre_pf,
            f.nbre_pa,
            f.nbre_ps,
            f.nbre_nc,
            f.datesaizi,
            f.pac_valide,
            f.statut_audit,
            f.motif_non_audit,
            CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit,
            p.nomag,
            p.prenag,
            pr.idreparation_plan_audit AS pr_idrep,
            pr.auditeur,
            pr.exigence_audit,
            ps.codeprocessus,
            ps.nomprocessus,
            pr.fiche_synthez_saisie
        FROM fiche_synthese_audit_smq f
        LEFT JOIN plan_audit_interne_smq pa ON pa.idplan_audit_interne = f.idplan_audit_interne
        LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
        LEFT JOIN user_smq p ON p.numat = f.numat
        LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idreparation_plan_audit = f.idreparation_plan_audit
        LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
        WHERE $whereClause
        ORDER BY f.idfichesynthese DESC
        LIMIT $offset, $results_per_page";

$stmt = $pdo->prepare($sql);
foreach ($params as $i => $param) {
    $stmt->bindValue($i + 1, $param, $types[$i]);
}
$stmt->execute();
$fiches = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Comptage total (avec filtres)
$count_sql = "SELECT COUNT(*) as total
            FROM fiche_synthese_audit_smq f
            LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idreparation_plan_audit = f.idreparation_plan_audit
            LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
            WHERE $whereClause";

$count_stmt = $pdo->prepare($count_sql);
foreach ($params as $i => $param) {
    $count_stmt->bindValue($i + 1, $param, $types[$i]);
}
$count_stmt->execute();
$total_fiches = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_fiches / $results_per_page);

// Statistiques globales (avec filtres)
$stats_sql = "SELECT
                SUM(f.nbre_pf) as total_pf,
                SUM(f.nbre_pa) as total_pa,
                SUM(f.nbre_ps) as total_ps,
                SUM(f.nbre_nc) as total_nc,
                COUNT(*) as total_fiches
            FROM fiche_synthese_audit_smq f
            LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idreparation_plan_audit = f.idreparation_plan_audit
            LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
            WHERE $whereClause";
$stats_stmt = $pdo->prepare($stats_sql);
foreach ($params as $i => $param) {
    $stats_stmt->bindValue($i + 1, $param, $types[$i]);
}
$stats_stmt->execute();
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

if (!$stats) {
    $stats = ['total_pf' => 0, 'total_pa' => 0, 'total_ps' => 0, 'total_nc' => 0, 'total_fiches' => 0];
}

// Statistiques par audit : comptage basé sur l'existence réelle de la fiche (clé étrangère)
$stats_audit_sql = "SELECT
        pa.idplan_audit_interne,
        CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit,
        COUNT(DISTINCT pr.idreparation_plan_audit) as total_repartitions,
        COUNT(DISTINCT f.idreparation_plan_audit) as fiches_saisies
    FROM plan_audit_interne_smq pa
    LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
    LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idplan_audit_interne = pa.idplan_audit_interne
    LEFT JOIN fiche_synthese_audit_smq f ON f.idreparation_plan_audit = pr.idreparation_plan_audit
    LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
    WHERE EXISTS (
        SELECT 1 FROM fiche_synthese_audit_smq f2
        WHERE f2.idplan_audit_interne = pa.idplan_audit_interne
    )";

$stats_audit_conditions = [];
$stats_audit_params = [];
$stats_audit_types = [];

if (!empty($filterAudit)) {
    $stats_audit_conditions[] = "pa.idplan_audit_interne = ?";
    $stats_audit_params[] = $filterAudit;
    $stats_audit_types[] = PDO::PARAM_INT;
}

if (!empty($filterProcessus)) {
    $stats_audit_conditions[] = "ps.codeprocessus = ?";
    $stats_audit_params[] = $filterProcessus;
    $stats_audit_types[] = PDO::PARAM_STR;
}

if (!empty($stats_audit_conditions)) {
    $stats_audit_sql .= " AND " . implode(' AND ', $stats_audit_conditions);
}

$stats_audit_sql .= " GROUP BY pa.idplan_audit_interne
    ORDER BY pa.idplan_audit_interne DESC";

$stats_audit_stmt = $pdo->prepare($stats_audit_sql);
foreach ($stats_audit_params as $i => $param) {
    $stats_audit_stmt->bindValue($i + 1, $param, $stats_audit_types[$i]);
}
$stats_audit_stmt->execute();
$stats_audit = $stats_audit_stmt->fetchAll(PDO::FETCH_ASSOC);

// Audits pour le formulaire de création : ceux qui ont encore des répartitions sans fiche
$audits_for_form = $pdo->query("SELECT DISTINCT
        pa.idplan_audit_interne,
        CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit
    FROM plan_audit_interne_smq pa
    LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
    WHERE EXISTS (
        SELECT 1 FROM plan_audit_interne_repartition_smq pr
        WHERE pr.idplan_audit_interne = pa.idplan_audit_interne
        AND NOT EXISTS (
            SELECT 1 FROM fiche_synthese_audit_smq f
            WHERE f.idreparation_plan_audit = pr.idreparation_plan_audit
        )
    )
    ORDER BY pa.idplan_audit_interne DESC")->fetchAll(PDO::FETCH_ASSOC);

function buildQueryString() {
    $queryString = '';
    $filters = ['filterAudit', 'filterProcessus'];
    foreach ($filters as $filter) {
        if (isset($_GET[$filter]) && !empty($_GET[$filter])) {
            $queryString .= '&' . $filter . '=' . urlencode($_GET[$filter]);
        }
    }
    return $queryString;
}
?>

<!-- Sidebar Menu -->
<?php include("menu.php"); ?>

<!-- SweetAlert2 CSS -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<!-- Font Awesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    .select2-container .select2-selection--multiple { min-height: 38px !important; }
    .select2-container--default .select2-selection--multiple .select2-selection__choice {
        background-color: #03224c; border-color: #03224c; color: white;
    }
    .btn-action { margin: 2px; padding: 6px 10px; font-size: 0.85rem; }
    .btn-view { background-color: #17a2b8; color: white; }
    .btn-view:hover { background-color: #138496; color: white; }
    .btn-edit { background-color: #ffc107; color: #212529; }
    .btn-edit:hover { background-color: #e0a800; color: #212529; }
    .btn-delete { background-color: #dc3545; color: white; }
    .btn-delete:hover { background-color: #c82333; color: white; }
    .statistics-card {
        background: linear-gradient(135deg, #03224c, #1e4a8e); color: white; border-radius: 10px;
        padding: 20px; text-align: center; box-shadow: 0 4px 6px rgba(0,0,0,0.1); transition: transform 0.3s;
    }
    .statistics-card:hover { transform: translateY(-5px); }
    .statistics-number { font-size: 2.5rem; font-weight: bold; margin: 10px 0; }
    .statistics-label { font-size: 1rem; opacity: 0.9; }
    .card-form-section { border: 2px solid #03224c; border-radius: 10px; margin-bottom: 2rem; }
    .card-form-section .card-header {
        background: linear-gradient(135deg, #03224c, #1e4a8e); color: white; border-radius: 8px 8px 0 0 !important;
    }
    .table-repartition { font-size: 0.9rem; }
    .table-repartition th { background-color: #03224c; color: white; text-align: center; vertical-align: middle; }
    .processus-code { font-weight: bold; color: #03224c; }
    .list-title { font-weight: bold; font-size: 0.85rem; color: #495057; margin-bottom: 3px; }
    .exigence-list, .audite-list, .auditeur-list { list-style-type: none; padding-left: 0; margin-bottom: 0; }
    .exigence-list li, .audite-list li, .auditeur-list li { padding: 2px 0; font-size: 0.85rem; }
    .count-badge { padding: 5px 10px; border-radius: 5px; font-weight: bold; font-size: 1.2rem; }
    .count-pf { background-color: #28a745; color: white; }
    .count-pa { background-color: #6c757d; color: white; }
    .count-ps { background-color: #ffc107; color: #212529; }
    .count-nc { background-color: #dc3545; color: white; }
    .compact-table td { padding: 8px !important; }
    .tight-section { margin-bottom: 10px !important; padding-bottom: 5px !important; }
    .badge-auditeur { margin: 2px; font-size: 0.75rem; }
    .id-badge { font-size: 0.7rem; padding: 2px 4px; margin: 1px; }
    .total-notifications-highlight {
        background-color: #03224c; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;
    }
    .filter-active { border-left: 4px solid #03224c !important; }
</style>

<?php if (isset($_GET['message'])): ?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const message = "<?php echo htmlspecialchars($_GET['message'], ENT_QUOTES, 'UTF-8'); ?>";
        const type = "<?php echo htmlspecialchars($_GET['type'] ?? 'info', ENT_QUOTES, 'UTF-8'); ?>";
        Swal.fire({
            icon: type,
            title: type === 'success' ? 'Succès' : (type === 'error' ? 'Erreur' : 'Information'),
            text: message,
            confirmButtonColor: '#03224c',
            timer: 4000,
            timerProgressBar: true
        });
    });
</script>
<?php endif; ?>

</div>
<!-- /.sidebar -->
</aside>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-sm-8">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <strong>Gestion des Fiches de Synthèse d'Audit</strong>
                        </font>
                    </h1>
                </div>
                <div class="col-sm-4 text-right">
                    <?php if (!empty($filterAudit) || !empty($filterProcessus)): ?>
                    <span class="badge badge-warning"><i class="fas fa-filter"></i> Filtres actifs</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-12">
                    <div class="card card-default" style="background-color:#03224c;color:white">
                        <div class="card-body text-center">
                            <h3 class="card-title">Gérer les fiches de synthèse d'audit</h3>
                            <button onclick="toggleForm()" class="btn btn-success" id="toggleForm">
                                <i class="fas fa-plus"></i> Créer une fiche de synthèse
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Formulaire de création -->
    <section class="content form-section" id="ficheFormSection" style="display: none;">
        <div class="container-fluid">
            <div class="card card-default card-form-section">
                <div class="card-header">
                    <h3 class="card-title mb-0"><i class="fas fa-clipboard-check mr-2"></i>Formulaire de Fiche de Synthèse d'Audit</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="" id="ficheForm">
                        <?php echo fs_csrf_field(); ?>
                        <input type="hidden" name="numat" value="<?php echo htmlspecialchars($numat, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="datesaizi" value="<?php echo date('Y-m-d H:i:s'); ?>">

                        <div class="form-section">
                            <h5><i class="fas fa-search mr-2"></i>Sélection de l'Audit</h5>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>N° Audit:<i style="color:red;font-weight:bold">*</i></label>
                                        <select name="idplan_audit_interne" id="selectAudit" class="form-control select2" required>
                                            <option value="">Sélectionner un audit</option>
                                            <?php foreach ($audits_for_form as $audit): ?>
                                                <option value="<?php echo htmlspecialchars($audit['idplan_audit_interne'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <?php echo htmlspecialchars($audit['numero_audit'], ENT_QUOTES, 'UTF-8'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>&nbsp;</label>
                                        <button type="button" id="btnLoadAuditDetails" class="btn btn-info btn-block">
                                            <i class="fas fa-sync-alt"></i> Charger les détails
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="auditDetailsSection" class="form-section" style="display: none;">
                            <h5><i class="fas fa-info-circle mr-2"></i>Informations de l'Audit</h5>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Date Notification:</label>
                                        <input type="text" id="audit_date_notif" class="form-control" readonly>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Période d'Audit:</label>
                                        <input type="text" id="audit_periode" class="form-control" readonly>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Objectif de l'Audit:</label>
                                        <textarea id="audit_objectif" class="form-control" rows="2" readonly></textarea>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Type d'Audit:</label>
                                        <input type="text" id="audit_type" class="form-control" readonly>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Critères d'Audit:</label>
                                        <input type="text" id="audit_criteres" class="form-control" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="repartitionSection" class="form-section" style="display: none;">
                            <h5><i class="fas fa-table mr-2"></i>RÉPARTITION DES AUDITS
                                <span id="repartitionSaisieCount" class="badge badge-dark ml-2" style="font-size:0.9rem;"></span>
                            </h5>
                            <div class="input-group mb-2">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><i class="fas fa-search"></i></span>
                                </div>
                                <input type="text" id="repartitionSearch" class="form-control"
                                       placeholder="Rechercher un processus, un code ou un auditeur...">
                                <div class="input-group-append">
                                    <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('repartitionSearch').value='';filterRepartition();">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            </div>
                            <small class="text-muted d-block mb-2" id="repartitionCount"></small>
                            <div class="table-responsive">
                                <table class="table table-bordered compact-table table-repartition">
                                    <thead>
                                        <tr>
                                            <th width="8%">ID Rep.</th>
                                            <th width="8%">ID Plan</th>
                                            <th width="10%">Date</th>
                                            <th width="8%">Heure</th>
                                            <th width="15%">Processus/Activité</th>
                                            <th width="22%">Exigences à auditer</th>
                                            <th width="15%">Audités</th>
                                            <th width="12%">Auditeurs</th>
                                            <th width="4%">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody id="repartitionTableBody"></tbody>
                                </table>
                            </div>
                        </div>

                        <div class="form-group text-right mt-4">
                            <button type="button" onclick="toggleForm()" class="btn btn-secondary mr-2">
                                <i class="fas fa-times"></i> Annuler
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- Statistiques globales -->
    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-3">
                    <div class="statistics-card <?php echo (!empty($filterAudit) || !empty($filterProcessus)) ? 'filter-active' : ''; ?>">
                        <div class="statistics-label">Nombre(s) Points Forts</div>
                        <div class="statistics-number count-pf"><?php echo (int)($stats['total_pf'] ?? 0); ?></div>
                        <div class="statistics-label">
                            <?php if (!empty($filterAudit) || !empty($filterProcessus)): ?><small><i class="fas fa-filter"></i> Filtre appliqué</small><?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="statistics-card <?php echo (!empty($filterAudit) || !empty($filterProcessus)) ? 'filter-active' : ''; ?>">
                        <div class="statistics-label">Nombre(s) Pistes d'Amélioration</div>
                        <div class="statistics-number count-pa"><?php echo (int)($stats['total_pa'] ?? 0); ?></div>
                        <div class="statistics-label">
                            <?php if (!empty($filterAudit) || !empty($filterProcessus)): ?><small><i class="fas fa-filter"></i> Filtre appliqué</small><?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="statistics-card <?php echo (!empty($filterAudit) || !empty($filterProcessus)) ? 'filter-active' : ''; ?>">
                        <div class="statistics-label">Nombre(s) Points Sensibles</div>
                        <div class="statistics-number count-ps"><?php echo (int)($stats['total_ps'] ?? 0); ?></div>
                        <div class="statistics-label">
                            <?php if (!empty($filterAudit) || !empty($filterProcessus)): ?><small><i class="fas fa-filter"></i> Filtre appliqué</small><?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="statistics-card <?php echo (!empty($filterAudit) || !empty($filterProcessus)) ? 'filter-active' : ''; ?>">
                        <div class="statistics-label">Nombre(s) Non-Conformités</div>
                        <div class="statistics-number count-nc"><?php echo (int)($stats['total_nc'] ?? 0); ?></div>
                        <div class="statistics-label">
                            <?php if (!empty($filterAudit) || !empty($filterProcessus)): ?><small><i class="fas fa-filter"></i> Filtre appliqué</small><?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section><br/>

    <!-- Statistiques par audit -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default <?php echo (!empty($filterAudit) || !empty($filterProcessus)) ? 'filter-active' : ''; ?>">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">
                        Statistiques par Audit
                        <?php if (!empty($filterAudit) || !empty($filterProcessus)): ?>
                        <span class="badge badge-warning float-right"><i class="fas fa-filter"></i> Filtres actifs</span>
                        <?php endif; ?>
                    </h3>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>N° Audit</th>
                                    <th>Total Répartitions</th>
                                    <th>Fiches Saisies</th>
                                    <th>Fiches Restantes</th>
                                    <th>% Complété</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($stats_audit)): ?>
                                    <tr><td colspan="5" class="text-center">Aucune statistique disponible</td></tr>
                                <?php else: ?>
                                    <?php foreach ($stats_audit as $stat): ?>
                                        <?php
                                        $fiches_restantes = $stat['total_repartitions'] - $stat['fiches_saisies'];
                                        $pourcentage = $stat['total_repartitions'] > 0 ? round(($stat['fiches_saisies'] / $stat['total_repartitions']) * 100, 2) : 0;
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($stat['numero_audit'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <?php if ($filterAudit == $stat['idplan_audit_interne']): ?>
                                                <span class="badge badge-info">Filtré</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="badge badge-info"><?php echo (int)$stat['total_repartitions']; ?></span></td>
                                            <td><span class="badge badge-success"><?php echo (int)$stat['fiches_saisies']; ?></span></td>
                                            <td><span class="badge badge-warning"><?php echo (int)$fiches_restantes; ?></span></td>
                                            <td>
                                                <div class="progress" style="height: 20px;">
                                                    <div class="progress-bar <?php echo $pourcentage == 100 ? 'bg-success' : ($pourcentage >= 50 ? 'bg-info' : 'bg-warning'); ?>"
                                                         role="progressbar" style="width: <?php echo $pourcentage; ?>%;"
                                                         aria-valuenow="<?php echo $pourcentage; ?>" aria-valuemin="0" aria-valuemax="100">
                                                        <?php echo $pourcentage; ?>%
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <br/>

    <!-- Filtres -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">Filtres de Recherche</h3>
                </div>
                <div class="card-body">
                    <form method="GET" action="fiche_synthese_audit.php">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="filterAudit">N° Audit:</label>
                                    <select id="filterAudit" name="filterAudit" class="form-control select2">
                                        <option value="">Tous les audits</option>
                                        <?php foreach ($audits as $audit): ?>
                                            <option value="<?php echo htmlspecialchars($audit['idplan_audit_interne'], ENT_QUOTES, 'UTF-8'); ?>"
                                                <?php echo ($filterAudit == $audit['idplan_audit_interne']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($audit['numero_audit'], ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="filterProcessus">Processus:</label>
                                    <select id="filterProcessus" name="filterProcessus" class="form-control select2">
                                        <option value="">Tous les processus</option>
                                        <?php foreach ($processus_list as $proc): ?>
                                            <option value="<?php echo htmlspecialchars($proc['codeprocessus'], ENT_QUOTES, 'UTF-8'); ?>"
                                                <?php echo ($filterProcessus === $proc['codeprocessus']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($proc['codeprocessus'] . ' - ' . $proc['nomprocessus'], ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>&nbsp;</label>
                                    <div class="d-flex">
                                        <button type="submit" class="btn btn-primary btn-block mr-2"><i class="fas fa-search"></i> Appliquer les filtres</button>
                                        <a href="fiche_synthese_audit.php" class="btn btn-secondary"><i class="fas fa-times"></i> Réinitialiser</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- Tableau des Fiches de Synthèse -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">
                        Liste des Fiches de Synthèse d'Audit
                        <span class="total-notifications-highlight"><?php echo (int)$total_fiches; ?> fiche(s)</span>
                        <?php if (!empty($filterAudit) || !empty($filterProcessus)): ?>
                        <span class="badge badge-warning float-right"><i class="fas fa-filter"></i> Filtres actifs</span>
                        <?php endif; ?>
                    </h3>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>ID#</th>
                                    <th>N° Audit</th>
                                    <th>Date Réalisation</th>
                                    <th>Heure</th>
                                    <th>Processus</th>
                                    <th>Auditeurs</th>
                                    <th>PF</th>
                                    <th>PA</th>
                                    <th>PS</th>
                                    <th>NC</th>
                                    <th>Saisi par</th>
                                    <th>Date Saisie</th>
                                    <th>Statut PAC</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($fiches)): ?>
                                    <tr><td colspan="14" class="text-center">Aucune fiche de synthèse trouvée.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($fiches as $fiche): ?>
                                        <tr>
                                            <td>
                                                <?php echo htmlspecialchars($fiche['idfichesynthese'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php if (!empty($fiche['idreparation_plan_audit'])): ?>
                                                    <br><small class="text-muted">Rep: <?php echo htmlspecialchars($fiche['idreparation_plan_audit'], ENT_QUOTES, 'UTF-8'); ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($fiche['numero_audit'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <br><small class="text-muted">ID Plan: <?php echo htmlspecialchars($fiche['idplan_audit_interne'], ENT_QUOTES, 'UTF-8'); ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars($fiche['date_realisation_audit'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars($fiche['heure_debut_reali_audit'] . ' - ' . $fiche['heure_fin_reali_audit'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>
                                                <?php if (!empty($fiche['codeprocessus'])): ?>
                                                    <span class="processus-code"><?php echo htmlspecialchars($fiche['codeprocessus'], ENT_QUOTES, 'UTF-8'); ?></span><br>
                                                    <small><?php echo htmlspecialchars($fiche['nomprocessus'], ENT_QUOTES, 'UTF-8'); ?></small>
                                                <?php else: ?>
                                                    <span class="text-muted">Non spécifié</span>
                                                <?php endif; ?>
                                                <?php if (($fiche['statut_audit'] ?? 'REALISE') === 'NON_REALISE'): ?>
                                                    <div class="mt-1">
                                                        <span class="badge badge-danger"><i class="fas fa-ban"></i> Non audité</span>
                                                        <?php if (!empty($fiche['motif_non_audit'])): ?>
                                                            <div class="text-muted mt-1" style="font-size:0.75rem;"><strong>Motif :</strong> <?php echo htmlspecialchars($fiche['motif_non_audit'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($fiche['auditeur'])): ?>
                                                    <?php foreach (explode(',', $fiche['auditeur']) as $auditeur): $trimmed = trim($auditeur); if (!empty($trimmed)): ?>
                                                        <span class="badge badge-secondary badge-auditeur"><?php echo htmlspecialchars($trimmed, ENT_QUOTES, 'UTF-8'); ?></span>
                                                    <?php endif; endforeach; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">Non spécifié</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="count-badge count-pf"><?php echo (int)$fiche['nbre_pf']; ?></span></td>
                                            <td><span class="count-badge count-pa"><?php echo (int)$fiche['nbre_pa']; ?></span></td>
                                            <td><span class="count-badge count-ps"><?php echo (int)$fiche['nbre_ps']; ?></span></td>
                                            <td><span class="count-badge count-nc"><?php echo (int)$fiche['nbre_nc']; ?></span></td>
                                            <td><?php echo htmlspecialchars($fiche['nomag'] . ' ' . $fiche['prenag'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars($fiche['datesaizi'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="text-center">
                                                <?php if (($fiche['pac_valide'] ?? '') === 'Oui'): ?>
                                                    <span class="badge badge-success"><i class="fas fa-check"></i> Transmis</span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">À valider</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button class="btn btn-sm btn-info btn-action view-fiche" data-id="<?php echo (int)$fiche['idfichesynthese']; ?>" title="Voir détails"><i class="fas fa-eye"></i></button>
                                                    <?php if (($fiche['pac_valide'] ?? '') !== 'Oui'): ?>
                                                        <button class="btn btn-sm btn-warning btn-action edit-fiche" data-id="<?php echo (int)$fiche['idfichesynthese']; ?>" title="Modifier"><i class="fas fa-edit"></i></button>
                                                        <?php if ($isAdmin): ?>
                                                            <button class="btn btn-sm btn-danger btn-action delete-fiche" data-id="<?php echo (int)$fiche['idfichesynthese']; ?>" title="Supprimer"><i class="fas fa-trash"></i></button>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    <a href="imprimer_fiche_synthese.php?idfichesynthese=<?php echo (int)$fiche['idfichesynthese']; ?>&autoprint=1" target="_blank" class="btn btn-sm btn-primary btn-action" title="Imprimer"><i class="fas fa-print"></i></a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <!-- Pagination -->
                    <div class="row mt-3">
                        <div class="col-md-12 d-flex justify-content-center">
                            <nav aria-label="Page navigation">
                                <ul class="pagination">
                                    <?php if ($page > 1): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?page=<?php echo ($page - 1); ?><?php echo buildQueryString(); ?>" aria-label="Précédent"><span aria-hidden="true">&laquo;</span></a>
                                        </li>
                                    <?php endif; ?>
                                    <li class="page-item disabled"><span class="page-link">Page <?php echo (int)$page; ?> / <?php echo (int)$total_pages; ?></span></li>
                                    <?php if ($page < $total_pages): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?page=<?php echo ($page + 1); ?><?php echo buildQueryString(); ?>" aria-label="Suivant"><span aria-hidden="true">&raquo;</span></a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </nav>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Modal détails -->
    <div class="modal fade" id="ficheDetailsModal" tabindex="-1" role="dialog" aria-labelledby="ficheDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color:#03224c;color:white">
                    <h5 class="modal-title" id="ficheDetailsModalLabel">Détails Complets de la Fiche de Synthèse</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body modal-details-content" id="ficheDetailsContent"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times"></i> Fermer</button>
                </div>
            </div>
        </div>
    </div>

    <?php include("pied.php"); ?>

    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- Select2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        // Jeton CSRF transmis aux appels AJAX modifiant l'état
        const CSRF_TOKEN = "<?php echo htmlspecialchars(fs_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>";

        let currentAuditId = null;

        function toggleForm() {
            const formSection = document.getElementById('ficheFormSection');
            const toggleBtn = document.getElementById('toggleForm');
            if (formSection.style.display === 'none' || formSection.style.display === '') {
                formSection.style.display = 'block';
                toggleBtn.innerHTML = '<i class="fas fa-minus"></i> Masquer le formulaire';
                resetForm();
            } else {
                formSection.style.display = 'none';
                toggleBtn.innerHTML = '<i class="fas fa-plus"></i> Créer une fiche de synthèse';
            }
        }

        function resetForm() {
            document.getElementById('ficheForm').reset();
            $('#auditDetailsSection').hide();
            $('#repartitionSection').hide();
            $('#repartitionTableBody').empty();
            currentAuditId = null;
            $('.select2').val(null).trigger('change');
        }

        // Filtre la liste des répartitions selon la recherche saisie
        function filterRepartition() {
            const q = (document.getElementById('repartitionSearch').value || '').toLowerCase().trim();
            const rows = document.querySelectorAll('#repartitionTableBody tr');
            let visibles = 0;
            rows.forEach(function(tr) {
                const match = tr.textContent.toLowerCase().indexOf(q) !== -1;
                tr.style.display = match ? '' : 'none';
                if (match) visibles++;
            });
            const info = document.getElementById('repartitionCount');
            if (info) {
                info.textContent = q === ''
                    ? (rows.length + ' répartition(s)')
                    : (visibles + ' résultat(s) sur ' + rows.length);
            }
        }

        $(document).ready(function() {
            $('.select2').select2();
            $('#repartitionSearch').on('keyup', filterRepartition);

            $('#selectAudit').on('change', function() {
                currentAuditId = $(this).val();
                $('#btnLoadAuditDetails').prop('disabled', !currentAuditId);
                if (!currentAuditId) {
                    $('#auditDetailsSection').hide();
                    $('#repartitionSection').hide();
                }
            });

            $('#btnLoadAuditDetails').click(function() {
                if (currentAuditId) { loadAuditDetails(currentAuditId); }
            });

            $('.view-fiche').click(function() { loadFicheDetails($(this).data('id')); });
            $('.edit-fiche').click(function() {
                window.location.href = 'edit_fiche_synthese_complete.php?idfichesynthese=' + encodeURIComponent($(this).data('id'));
            });
            $('.delete-fiche').click(function() { deleteFiche($(this).data('id')); });
        });

        function loadAuditDetails(auditId) {
            $.ajax({
                url: 'fetch_audit_details.php',
                type: 'GET',
                cache: false,
                data: { idplan_audit_interne: auditId },
                dataType: 'json',
                success: function(data) {
                    if (data.success) {
                        $('#audit_date_notif').val(data.date_notif);
                        $('#audit_periode').val(data.date_periode_debut + ' au ' + data.date_periode_fin);
                        $('#audit_objectif').val(data.objectif_audit);
                        $('#audit_type').val(data.type_audits);
                        $('#audit_criteres').val(data.criteres_audit);
                        $('#auditDetailsSection').show();
                        loadRepartition(auditId);
                    } else {
                        Swal.fire('Erreur', data.message, 'error');
                    }
                },
                error: function(xhr) {
                    Swal.fire('Erreur technique', 'Détails audit : ' + xhr.status + ' ' + (xhr.responseText || '').substring(0, 300), 'error');
                }
            });
        }

        function loadRepartition(auditId) {
            $.ajax({
                url: 'fetch_repartition_audit.php',
                type: 'GET',
                cache: false,
                data: { idplan_audit_interne: auditId },
                dataType: 'json',
                error: function(xhr) {
                    Swal.fire('Erreur technique', 'Répartition : ' + xhr.status + ' ' + (xhr.responseText || '').substring(0, 300), 'error');
                },
                success: function(data) {
                    if (data.success && data.repartitions.length > 0) {
                        $('#repartitionTableBody').empty();
                        $('#repartitionSearch').val('');

                        // Compteur X/Y en direct (répartitions traitées = fiche saisie)
                        var totalRep = data.repartitions.length;
                        var saisiesRep = data.repartitions.filter(function(r) { return r.fiche_synthez_saisie === 'Oui'; }).length;
                        $('#repartitionSaisieCount').text('Fiches saisies : ' + saisiesRep + '/' + totalRep);

                        $.each(data.repartitions, function(index, rep) {
                            const repartitionId = rep.idreparation_plan_audit;
                            const planId = rep.idplan_audit_interne;
                            const dateOriginal = rep.date_original || '';
                            const heureDebut = rep.heure_debut || '';
                            const heureFin = rep.heure_fin || '';

                            // Cellule d'action selon l'état de la fiche
                            let actionCell;
                            if (rep.fiche_synthez_saisie === 'Oui') {
                                if (rep.statut_audit === 'NON_REALISE') {
                                    const motif = escapeHtmlFS(rep.motif_non_audit || '');
                                    actionCell = '<span class="badge badge-danger">Non audité</span>'
                                        + (motif !== '' ? '<div class="text-muted mt-1" style="font-size:0.75rem;"><strong>Motif :</strong> ' + motif + '</div>' : '');
                                } else {
                                    actionCell = '<span class="badge badge-success">Déjà saisi</span>';
                                }
                            } else {
                                actionCell = '<button type="button" class="btn btn-sm btn-primary" onclick="openSaisieModal(\'' + repartitionId + '\', \'' + planId + '\', \'' + dateOriginal + '\', \'' + heureDebut + '\', \'' + heureFin + '\')"><i class="fas fa-edit"></i> Saisir</button>';
                            }

                            const row = `
                                <tr>
                                    <td class="text-center"><span class="badge badge-secondary id-badge">${repartitionId}</span></td>
                                    <td class="text-center"><span class="badge badge-info id-badge">${planId}</span></td>
                                    <td>${rep.date_audit}</td>
                                    <td>${rep.heure_debut}-${rep.heure_fin}</td>
                                    <td>
                                        ${rep.codeprocessus ?
                                            `<span class="processus-code">${rep.codeprocessus}</span><br>${rep.nomprocessus}` :
                                            `<span class="processus-code">ACT</span><br>Activité spécifique`}
                                    </td>
                                    <td>
                                        <div class="list-title">Exigences :</div>
                                        <ul class="exigence-list">
                                            ${rep.exigence_audit ?
                                                rep.exigence_audit.split(',').map(e => `<li>${e.trim()}</li>`).join('') :
                                                '<li>4.4 SM et ses processus</li><li>6.1 Actions face aux risques et opportunités</li><li>8.1 Planification et maîtrise opérationnelles</li>'}
                                        </ul>
                                    </td>
                                    <td>
                                        <div class="list-title">Audités :</div>
                                        <ul class="audite-list">
                                            ${(rep.piloteprocessus || rep.copiloteprocessus) ?
                                                `${rep.piloteprocessus ? `<li>${rep.piloteprocessus}</li>` : ''}
                                                 ${rep.copiloteprocessus ? `<li>${rep.copiloteprocessus}</li>` : ''}` :
                                                '<li>À définir</li>'}
                                        </ul>
                                    </td>
                                    <td>
                                        <div class="list-title">Auditeurs :</div>
                                        <ul class="auditeur-list">
                                            ${rep.auditeur ?
                                                rep.auditeur.split(',').map(a => `<li>${a.trim()}</li>`).join('') :
                                                '<li>À définir</li>'}
                                        </ul>
                                    </td>
                                    <td>${actionCell}</td>
                                </tr>`;
                            $('#repartitionTableBody').append(row);
                        });
                        $('#repartitionSection').show();
                        filterRepartition();
                    } else {
                        Swal.fire({
                            title: 'Information',
                            text: (data && data.message) ? data.message : "Aucune répartition n'est disponible pour ce numéro d'audit.",
                            icon: 'warning',
                            confirmButtonColor: '#03224c'
                        });
                        $('#repartitionSection').hide();
                    }
                }
            });
        }

        // Jeton CSRF de la session (pour les POST AJAX)
        const FS_CSRF = <?php echo json_encode(fs_csrf_token()); ?>;

        // Échappement HTML côté client (anti-XSS à l'insertion dans le DOM)
        function escapeHtmlFS(str) {
            return $('<div>').text(str == null ? '' : str).html();
        }

        function openSaisieModal(repartitionId, planId, date, heureDebut, heureFin) {
            repartitionId = parseInt(repartitionId);
            planId = parseInt(planId);
            if (isNaN(repartitionId) || repartitionId <= 0) { Swal.fire('Erreur', 'ID de répartition invalide', 'error'); return; }
            if (isNaN(planId) || planId <= 0) { Swal.fire('Erreur', 'ID de plan invalide', 'error'); return; }

            // Étape 1 : le processus a-t-il réellement été audité ?
            Swal.fire({
                title: 'Audit réalisé ?',
                text: "Ce processus a-t-il été audité ?",
                icon: 'question',
                showDenyButton: true,
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                denyButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Oui, audit réalisé',
                denyButtonText: 'Non, non audité',
                cancelButtonText: 'Annuler'
            }).then((result) => {
                if (result.isConfirmed) {
                    // OUI : ouverture du formulaire de saisie habituel
                    window.location.href = 'Saisie_Fiche_Synthese.php?idrepartition=' + repartitionId +
                                          '&idplan=' + planId +
                                          '&date=' + encodeURIComponent(date) +
                                          '&heureDebut=' + encodeURIComponent(heureDebut) +
                                          '&heureFin=' + encodeURIComponent(heureFin);
                } else if (result.isDenied) {
                    // NON : saisir le motif puis comptabiliser la fiche comme "Non audité"
                    demanderMotifNonAudite(repartitionId, planId);
                }
            });
        }

        // Étape 2 (branche NON) : motif obligatoire puis enregistrement
        function demanderMotifNonAudite(repartitionId, planId) {
            Swal.fire({
                title: 'Motif du non-audit',
                input: 'textarea',
                inputLabel: 'Pourquoi ce processus n\'a-t-il pas été audité ?',
                inputPlaceholder: 'Ex : indisponibilité du pilote, activité non opérationnelle sur la période, report...',
                inputAttributes: { 'aria-label': 'Motif du non-audit', 'maxlength': '1000' },
                showCancelButton: true,
                confirmButtonColor: '#03224c',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Enregistrer (Non audité)',
                cancelButtonText: 'Annuler',
                inputValidator: (value) => {
                    if (!value || value.trim() === '') {
                        return 'Le motif est obligatoire.';
                    }
                }
            }).then((result) => {
                if (!result.isConfirmed) { return; }
                const motif = result.value.trim();

                Swal.fire({ title: 'Enregistrement...', didOpen: () => Swal.showLoading(), allowOutsideClick: false });

                $.ajax({
                    url: 'marquer_non_audite.php',
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        idrepartition_plan_audit: repartitionId,
                        idplan_audit_interne: planId,
                        motif_non_audit: motif,
                        csrf_token: FS_CSRF
                    },
                    success: function(resp) {
                        if (resp && resp.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Processus Non audité',
                                text: resp.message || 'La fiche est comptabilisée.',
                                confirmButtonColor: '#03224c'
                            }).then(() => {
                                // Rafraîchir la répartition : le compteur X/Y progresse et la ligne bascule en "Non audité"
                                loadRepartition(planId);
                            });
                        } else {
                            Swal.fire('Erreur', (resp && resp.message) ? resp.message : "Échec de l'enregistrement.", 'error');
                        }
                    },
                    error: function(xhr) {
                        Swal.fire('Erreur technique', 'Non audité : ' + xhr.status + ' ' + (xhr.responseText || '').substring(0, 300), 'error');
                    }
                });
            });
        }

        function loadFicheDetails(ficheId) {
            $('#ficheDetailsContent').html('<div class="text-center"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Chargement des détails...</div>');
            $('#ficheDetailsModal').modal('show');
            $.ajax({
                url: 'fetch_fiche_details.php',
                type: 'GET',
                data: { idfichesynthese: ficheId },
                dataType: 'json',
                success: function(data) {
                    if (data.success) {
                        let auditeursHtml = '';
                        if (data.auditeur) {
                            auditeursHtml = data.auditeur.split(',').map(a => `<span class="badge badge-secondary">${a.trim()}</span>`).join(' ');
                        }
                        let exigencesHtml = '';
                        if (data.exigence_audit) {
                            exigencesHtml = '<ul>' + data.exigence_audit.split(',').map(e => `<li>${e.trim()}</li>`).join('') + '</ul>';
                        }
                        const detailsHtml = `
                            <div class="container-fluid">
                                <div class="row">
                                    <div class="col-md-12">
                                        <h6><i class="fas fa-info-circle mr-2"></i>Informations Générales</h6>
                                        <div class="details-row"><span class="details-label">ID Fiche:</span> <span class="details-value">${data.idfichesynthese}</span></div>
                                        <div class="details-row"><span class="details-label">ID Plan:</span> <span class="details-value badge badge-info">${data.idplan_audit_interne}</span></div>
                                        ${data.idreparation_plan_audit ? `<div class="details-row"><span class="details-label">ID Répartition:</span> <span class="details-value badge badge-secondary">${data.idreparation_plan_audit}</span></div>` : ''}
                                        <div class="details-row"><span class="details-label">N° Audit:</span> <span class="details-value">${data.numero_audit}</span></div>
                                        <div class="details-row"><span class="details-label">Date réalisation:</span> <span class="details-value">${data.date_realisation_audit}</span></div>
                                        <div class="details-row"><span class="details-label">Heure:</span> <span class="details-value">${data.heure_debut_reali_audit} - ${data.heure_fin_reali_audit}</span></div>
                                        ${data.codeprocessus ? `<div class="details-row"><span class="details-label">Processus:</span> <span class="details-value">${data.codeprocessus} - ${data.nomprocessus}</span></div>` : ''}
                                        ${auditeursHtml ? `<div class="details-row"><span class="details-label">Auditeurs:</span> <span class="details-value">${auditeursHtml}</span></div>` : ''}
                                        ${exigencesHtml ? `<div class="details-row"><span class="details-label">Exigences auditées:</span> <div class="details-value">${exigencesHtml}</div></div>` : ''}
                                        <h6 class="mt-4"><i class="fas fa-chart-bar mr-2"></i>Statistiques</h6>
                                        <div class="row text-center">
                                            <div class="col-md-3"><div class="count-badge count-pf" style="display:inline-block;padding:10px 20px;">${data.nbre_pf}<br>Points Forts</div></div>
                                            <div class="col-md-3"><div class="count-badge count-pa" style="display:inline-block;padding:10px 20px;">${data.nbre_pa}<br>Pistes Amélioration</div></div>
                                            <div class="col-md-3"><div class="count-badge count-ps" style="display:inline-block;padding:10px 20px;">${data.nbre_ps}<br>Points Sensibles</div></div>
                                            <div class="col-md-3"><div class="count-badge count-nc" style="display:inline-block;padding:10px 20px;">${data.nbre_nc}<br>Non-Conformités</div></div>
                                        </div>
                                        <h6 class="mt-4"><i class="fas fa-user-circle mr-2"></i>Informations de Saisie</h6>
                                        <div class="details-row"><span class="details-label">Saisi par:</span> <span class="details-value">${data.nomag} ${data.prenag}</span></div>
                                        <div class="details-row"><span class="details-label">Date de saisie:</span> <span class="details-value">${data.datesaizi}</span></div>
                                    </div>
                                </div>
                            </div>`;
                        $('#ficheDetailsContent').html(detailsHtml);
                    } else {
                        $('#ficheDetailsContent').html('<div class="alert alert-warning text-center">Aucune donnée trouvée pour cette fiche.</div>');
                    }
                },
                error: function(xhr, status, error) {
                    $('#ficheDetailsContent').html('<div class="alert alert-danger text-center">Erreur lors du chargement des détails.</div>');
                }
            });
        }

        function deleteFiche(ficheId) {
            Swal.fire({
                title: 'Êtes-vous sûr?',
                text: "Cette action est irréversible ! La fiche de synthèse sera définitivement supprimée.",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Oui, supprimer!',
                cancelButtonText: 'Annuler',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: 'delete_fiche_synthese_audit.php',
                        type: 'POST',
                        headers: { 'X-CSRF-Token': CSRF_TOKEN },
                        data: { idfichesynthese: ficheId, confirm: 'yes', csrf_token: CSRF_TOKEN },
                        dataType: 'json',
                        success: function(response) {
                            if (response.success) {
                                Swal.fire({ title: 'Supprimé!', text: response.message, icon: 'success', confirmButtonColor: '#03224c' })
                                    .then(() => { location.reload(); });
                            } else {
                                Swal.fire({ title: 'Erreur!', text: response.message, icon: 'error', confirmButtonColor: '#03224c' });
                            }
                        },
                        error: function() {
                            Swal.fire({ title: 'Erreur!', text: 'Une erreur est survenue lors de la suppression.', icon: 'error', confirmButtonColor: '#03224c' });
                        }
                    });
                }
            });
        }
    </script>