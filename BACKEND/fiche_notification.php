<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur');

// Récupérer les listes déroulantes
$responsables = $pdo->query("SELECT idauditer, CONCAT(nomauditer, ' ', prenomauditer) AS responsable_auditeurs 
                            FROM auditeur_interne_smq 
                            WHERE qualification = 'Responsable d''Audit'
                            ORDER BY nomauditer")->fetchAll(PDO::FETCH_ASSOC);

$auditeurs = $pdo->query("SELECT idauditer, CONCAT(nomauditer, ' ', prenomauditer) AS auditeurs
                         FROM auditeur_interne_smq
                         ORDER BY nomauditer")->fetchAll(PDO::FETCH_ASSOC);

$annees = $pdo->query("SELECT annee FROM planning_audit_smq GROUP BY annee ORDER BY annee DESC")->fetchAll(PDO::FETCH_ASSOC);

$processus = $pdo->query("SELECT idprocessus, nomprocessus FROM processus_smq ORDER BY nomprocessus")->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les filtres
$filterAnnee = isset($_GET['filterAnnee']) ? $_GET['filterAnnee'] : '';
$filterType = isset($_GET['filterType']) ? $_GET['filterType'] : '';
$filterResponsable = isset($_GET['filterResponsable']) ? $_GET['filterResponsable'] : '';

// Pagination
$results_per_page = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $results_per_page;

// Requête SQL avec filtrage
$sql = "SELECT 
    na.idnotification_audit,
    na.numero_notif,
    DATE_FORMAT(na.date_notif, '%d/%m/%Y') AS date_notif,
    na.observation_notif,
    DATE_FORMAT(na.date_periode_debut, '%d/%m/%Y') AS date_periode_debut,
    DATE_FORMAT(na.date_periode_fin, '%d/%m/%Y') AS date_periode_fin,

    /* 🔴 ICI LA CORRECTION MAJEURE */
    na.responsable_auditeurs AS responsable_auditeurs,

    na.objectif_audit,
    na.type_audits,
    na.annee_notif,

    p.nomag,
    p.prenag,

    COUNT(DISTINCT pna.idprocessus) AS nb_processus,
    COUNT(DISTINCT ana.idauditer) AS nb_auditeurs

FROM notification_audit_smq na

LEFT JOIN user_smq p 
    ON p.numat = na.numat

LEFT JOIN processus_notifier_audit_smq pna 
    ON pna.idnotification_audit = na.idnotification_audit

LEFT JOIN auditeur_notifier_audit_smq ana 
    ON ana.idnotification_audit = na.idnotification_audit

        WHERE 1=1";

$params = [];
$types = [];

// Appliquer les filtres
if (!empty($filterAnnee)) {
    $sql .= " AND na.annee_notif = ?";
    $params[] = $filterAnnee;
    $types[] = PDO::PARAM_STR;
}
if (!empty($filterType)) {
    $sql .= " AND na.type_audits = ?";
    $params[] = $filterType;
    $types[] = PDO::PARAM_STR;
}
if (!empty($filterResponsable)) {
    $sql .= " AND na.responsable_auditeurs = ?";
    $params[] = $filterResponsable;
    $types[] = PDO::PARAM_INT;
}

$sql .= " GROUP BY na.idnotification_audit
          ORDER BY na.idnotification_audit DESC 
          LIMIT $offset, $results_per_page";

$stmt = $pdo->prepare($sql);
foreach ($params as $i => $param) {
    $stmt->bindValue($i+1, $param, $types[$i]);
}
$stmt->execute();
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$count_sql = "SELECT COUNT(DISTINCT na.idnotification_audit) as total 
              FROM notification_audit_smq na
              WHERE 1=1";
$count_params = [];
$count_types = [];

if (!empty($filterAnnee)) {
    $count_sql .= " AND na.annee_notif = ?";
    $count_params[] = $filterAnnee;
    $count_types[] = PDO::PARAM_STR;
}
if (!empty($filterType)) {
    $count_sql .= " AND na.type_audits = ?";
    $count_params[] = $filterType;
    $count_types[] = PDO::PARAM_STR;
}
if (!empty($filterResponsable)) {
    $count_sql .= " AND na.responsable_auditeurs = ?";
    $count_params[] = $filterResponsable;
    $count_types[] = PDO::PARAM_INT;
}

$count_stmt = $pdo->prepare($count_sql);
foreach ($count_params as $i => $param) {
    $count_stmt->bindValue($i+1, $param, $count_types[$i]);
}
$count_stmt->execute();
$total_notifications = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_notifications / $results_per_page);

// Statistiques par type d'audit
$stats_sql = "SELECT type_audits, COUNT(*) as count 
              FROM notification_audit_smq 
              WHERE 1=1";
$stats_params = [];
$stats_types = [];

if (!empty($filterAnnee)) {
    $stats_sql .= " AND annee_notif = ?";
    $stats_params[] = $filterAnnee;
    $stats_types[] = PDO::PARAM_STR;
}
if (!empty($filterType)) {
    $stats_sql .= " AND type_audits = ?";
    $stats_params[] = $filterType;
    $stats_types[] = PDO::PARAM_STR;
}
if (!empty($filterResponsable)) {
    $stats_sql .= " AND responsable_auditeurs = ?";
    $stats_params[] = $filterResponsable;
    $stats_types[] = PDO::PARAM_INT;
}

$stats_sql .= " GROUP BY type_audits";
$stats_stmt = $pdo->prepare($stats_sql);
foreach ($stats_params as $i => $param) {
    $stats_stmt->bindValue($i+1, $param, $stats_types[$i]);
}
$stats_stmt->execute();
$statistiques = $stats_stmt->fetchAll(PDO::FETCH_ASSOC);

function buildQueryString() {
    $queryString = '';
    $filters = ['filterAnnee', 'filterType', 'filterResponsable'];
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
    .select2-container .select2-selection--single {
        height: 38px !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 36px !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 36px !important;
    }
    .btn-action {
        margin: 2px;
        padding: 6px 10px;
        font-size: 0.85rem;
    }
    .btn-view {
        background-color: #17a2b8;
        color: white;
    }
    .btn-view:hover {
        background-color: #138496;
        color: white;
    }
    .btn-edit {
        background-color: #ffc107;
        color: #212529;
    }
    .btn-edit:hover {
        background-color: #e0a800;
        color: #212529;
    }
    .btn-delete {
        background-color: #dc3545;
        color: white;
    }
    .btn-delete:hover {
        background-color: #c82333;
        color: white;
    }
    .statistics-card {
        background: linear-gradient(135deg, #03224c, #1e4a8e);
        color: white;
        border-radius: 10px;
        padding: 20px;
        text-align: center;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
    }
    .statistics-number {
        font-size: 2.5rem;
        font-weight: bold;
        margin: 10px 0;
    }
    .statistics-label {
        font-size: 1rem;
        opacity: 0.9;
    }
    .form-section {
        margin-bottom: 20px;
        padding: 15px;
        border: 1px solid #e3e3e3;
        border-radius: 5px;
        background-color: #f9f9f9;
    }
    .dynamic-row {
        margin-bottom: 10px;
        padding: 10px;
        border: 1px solid #ddd;
        border-radius: 5px;
        background-color: #f8f9fa;
    }
    .btn-add-row {
        background-color: #28a745;
        color: white;
    }
    .btn-remove-row {
        background-color: #dc3545;
        color: white;
    }
    .card-form-section {
        border: 2px solid #03224c;
        border-radius: 10px;
        margin-bottom: 2rem;
    }
    .card-form-section .card-header {
        background: linear-gradient(135deg, #03224c, #1e4a8e);
        color: white;
        border-radius: 8px 8px 0 0 !important;
    }
    .total-notifications-highlight {
        color: yellow;
        font-weight: bold;
        font-size: 1.2rem;
    }
    .action-buttons {
        display: flex;
        gap: 5px;
        justify-content: center;
        flex-wrap: wrap;
    }
    .processus-table th, .processus-table td {
        text-align: center;
        vertical-align: middle;
    }
    .already-planned {
        background-color: #e9ecef !important;
        color: #6c757d !important;
    }
    .already-planned td {
        opacity: 0.6;
    }
    .select2-container--default .select2-selection--multiple {
        height: 38px !important;
    }
    .select2-container--default .select2-selection--multiple .select2-selection__choice {
        background-color: #03224c;
        color: white;
        border: 1px solid #03224c;
    }
    .checkbox-disabled {
        pointer-events: none;
        opacity: 0.5;
    }
</style>

<?php if (isset($_GET['message'])): ?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const message = "<?php echo htmlspecialchars($_GET['message']); ?>";
        const type = "<?php echo $_GET['type'] ?? 'info'; ?>";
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
    <!-- Content Header (Page header) -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-sm-8">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <strong>Gestion des Fiches de Notification d'Audit</strong>
                        </font>
                    </h1>
                </div>
                <div class="col-sm-4 text-right">
                    <!-- Extraction Excel -->
                    <a target="_blank"
                       title="Extraction des Fiches de Notification au format Excel"
                       onclick="return confirm('Êtes-vous sûr de vouloir extraire toutes les fiches de notification au format Excel ?');"
                       class="btn btn-outline-success extraction-btn"
                       href="extraction_notifications.php">
                        <img src="login-form/images/logoexcle.png" alt="Excel" style="height: 20px; width: auto; margin-right: 5px;">
                        EXTRACTION EXCEL
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-12">
                    <div class="card card-default" style="background-color:#03224c;color:white">
                        <div class="card-body text-center">
                            <h3 class="card-title">Gérer les fiches de notification d'audit</h3>
                            <button onclick="toggleNotificationForm()" class="btn btn-success" id="toggleForm">
                                <i class="fas fa-plus"></i> Créer une fiche de notification
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Formulaire de création de fiche de notification -->
    <section class="content form-section" id="notificationFormSection" style="display: none;">
        <div class="container-fluid">
            <div class="card card-default card-form-section">
                <div class="card-header">
                    <h3 class="card-title mb-0"><i class="fas fa-file-alt mr-2"></i>Formulaire de Fiche de Notification d'Audit</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="create_fiche_notification.php" id="notificationForm">
                        <input type="hidden" name="numat" value="<?php echo $numat; ?>">
                        <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s'); ?>">
                        
                        <!-- Bloc 1: Informations générales -->
                        <div class="form-section">
                            <h5><i class="fas fa-info-circle mr-2"></i>Informations Générales</h5>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Date de Notification:<i style="color:red;font-weight:bold">*</i></label>
                                        <input type="date" name="date_notif" id="date_notif" class="form-control" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Numéro de Notification:</label>
                                        <input type="text" id="numero_notif" class="form-control readonly-field" readonly>
                                        <small class="form-text text-muted">Généré automatiquement, avec année</small>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Responsable Auditeurs:<i style="color:red;font-weight:bold">*</i></label>
                                        <select name="responsable_auditeurs" class="form-control select2" required>
                                            <option value="">Sélectionner un responsable</option>
                                            <?php foreach ($responsables as $resp): ?>
                                                <option value="<?php echo htmlspecialchars($resp['responsable_auditeurs']); ?>">
                                                    <?php echo htmlspecialchars($resp['responsable_auditeurs']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Objectif de l'Audit:<i style="color:red;font-weight:bold">*</i></label>
                                        <textarea name="objectif_audit" class="form-control" rows="3" required placeholder="Décrire l'objectif de l'audit"></textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Observation:</label>
                                        <textarea name="observation_notif" class="form-control" rows="3" placeholder="Observations éventuelles"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bloc 2: Période et type d'audit -->
                        <div class="form-section">
                            <h5><i class="fas fa-calendar-alt mr-2"></i>Période et Type d'Audit</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Date Début Période:<i style="color:red;font-weight:bold">*</i></label>
                                        <input type="date" name="date_periode_debut" id="date_periode_debut" class="form-control" required>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Date Fin Période:<i style="color:red;font-weight:bold">*</i></label>
                                        <input type="date" name="date_periode_fin" id="date_periode_fin" class="form-control" required>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Type d'Audit:<i style="color:red;font-weight:bold">*</i></label>
                                        <select name="type_audits" class="form-control" required>
                                            <option value="">Sélectionner le type</option>
                                            <option value="Planifié">Planifié</option>
                                            <option value="Non Planifié">Non Planifié</option>
                                            <option value="Audit Interne">Audit Interne</option>
                                            <option value="Audit de certification / renouvellement">Audit de certification / renouvellement</option>
                                            <option value="Audit de suivi">Audit de suivi</option>
                                            <option value="Audit Interne | Indépendant">Audit Interne | Indépendant</option>
                                            <option value="Audit service">Audit service</option>
                                            <option value="Audit processus">Audit processus</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Année:<i style="color:red;font-weight:bold">*</i></label>
                                        <select name="annee_notif" id="selectAnnee" class="form-control" required>
                                            <option value="">Sélectionner l'année</option>
                                            <?php foreach ($annees as $annee): ?>
                                                <option value="<?php echo htmlspecialchars($annee['annee']); ?>">
                                                    <?php echo htmlspecialchars($annee['annee']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bloc 3: Sélection des processus -->
                        <div class="form-section">
                            <h5><i class="fas fa-sitemap mr-2"></i>Sélection des Processus à Auditer</h5>
                            <div class="row">
                                <div class="col-md-8">
                                    <div class="form-group">
                                        <label>Semaine(s):</label>
                                        <select name="semaine[]" id="selectSemaine" class="form-control select2-multiple" multiple disabled>
                                            <option value="">Sélectionner d'abord l'année</option>
                                        </select>
                                        <small class="form-text text-muted">Sélectionnez une ou plusieurs semaines</small>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>&nbsp;</label>
                                        <button type="button" id="btnAfficherProcessus" class="btn btn-primary btn-block" disabled>
                                            <i class="fas fa-search"></i> Afficher les Processus
                                        </button>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row mt-2">
                                <div class="col-md-6">
                                    <button type="button" id="btnToutCocher" class="btn btn-secondary btn-sm" disabled>
                                        <i class="fas fa-check-square"></i> Tout cocher
                                    </button>
                                    <button type="button" id="btnToutDecocher" class="btn btn-secondary btn-sm" disabled>
                                        <i class="fas fa-square"></i> Tout décocher
                                    </button>
                                </div>
                            </div>
                            
                            <div id="processusContainer" style="display: none; margin-top: 20px;">
                                <h6>Processus planifiés pour la période sélectionnée:</h6>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-striped processus-table">
                                        <thead>
                                            <tr>
                                                <th width="10%">Sélection</th>
                                                <th width="15%">Code</th>
                                                <th width="55%">Processus</th>
                                                <th width="20%">Semaine</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tbodyProcessus">
                                            <!-- Les processus seront chargés ici via AJAX -->
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Bloc 4: Sélection des auditeurs -->
                        <div class="form-section">
                            <h5><i class="fas fa-users mr-2"></i>Sélection des Auditeurs</h5>
                            <div id="auditeursContainer">
                                <div class="dynamic-row">
                                    <div class="row">
                                        <div class="col-md-10">
                                            <div class="form-group">
                                                <label>Auditeur:<i style="color:red;font-weight:bold">*</i></label>
                                                <select name="auditeurs[]" class="form-control select2-auditeur" required>
                                                    <option value="">Sélectionner un auditeur</option>
                                                    <?php foreach ($auditeurs as $auditeur): ?>
                                                        <option value="<?php echo htmlspecialchars($auditeur['idauditer']); ?>">
                                                            <?php echo htmlspecialchars($auditeur['auditeurs']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-2">
                                            <div class="form-group">
                                                <label>&nbsp;</label>
                                                <button type="button" class="btn btn-danger btn-block btn-remove-row" onclick="removeAuditeurRow(this)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <button type="button" class="btn btn-success btn-add-row" onclick="addAuditeurRow()">
                                <i class="fas fa-plus"></i> Ajouter un auditeur
                            </button>
                        </div>

                        <div class="form-group text-right mt-4">
                            <button type="button" onclick="toggleNotificationForm()" class="btn btn-secondary mr-2">
                                <i class="fas fa-times"></i> Annuler
                            </button>
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-save"></i> Enregistrer la Fiche
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- Statistiques -->
    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-3">
                    <div class="statistics-card">
                        <div class="statistics-number"><?php echo $total_notifications; ?></div>
                        <div class="statistics-label">Total des Fiches</div>
                        <small>Selon les filtres appliqués</small>
                    </div>
                </div>
                <?php foreach ($statistiques as $stat): ?>
                <div class="col-md-3">
                    <div class="statistics-card" style="background: linear-gradient(135deg, #28a745, #2ecc71);">
                        <div class="statistics-number"><?php echo $stat['count']; ?></div>
                        <div class="statistics-label"><?php echo htmlspecialchars($stat['type_audits']); ?></div>
                        <small>Type d'audit</small>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section><br/>

    <!-- Filtres -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">Filtres de Recherche</h3>
                </div>
                <div class="card-body">
                    <form method="GET" action="fiche_notification.php">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="filterAnnee">Année:</label>
                                    <select id="filterAnnee" name="filterAnnee" class="form-control select2">
                                        <option value="">Toutes les années</option>
                                        <?php foreach ($annees as $annee): ?>
                                            <option value="<?php echo htmlspecialchars($annee['annee']); ?>" <?php echo ($filterAnnee === $annee['annee']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($annee['annee']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="filterType">Type d'Audit:</label>
                                    <select id="filterType" name="filterType" class="form-control select2">
                                        <option value="">Tous les types</option>
                                        <option value="Planifié" <?php echo ($filterType === 'Planifié') ? 'selected' : ''; ?>>Planifié</option>
                                        <option value="Non Planifié" <?php echo ($filterType === 'Non Planifié') ? 'selected' : ''; ?>>Non Planifié</option>
                                        <option value="Audit Interne" <?php echo ($filterType === 'Audit Interne') ? 'selected' : ''; ?>>Audit Interne</option>
                                        <option value="Audit de certification / renouvellement" <?php echo ($filterType === 'Audit de certification / renouvellement') ? 'selected' : ''; ?>>Audit certification/renouvellement</option>
                                        <option value="Audit de suivi" <?php echo ($filterType === 'Audit de suivi') ? 'selected' : ''; ?>>Audit de suivi</option>
                                        <option value="Audit Interne | Indépendant" <?php echo ($filterType === 'Audit Interne | Indépendant') ? 'selected' : ''; ?>>Audit Interne | Indépendant</option>
                                        <option value="Audit service" <?php echo ($filterType === 'Audit service') ? 'selected' : ''; ?>>Audit service</option>
                                        <option value="Audit processus" <?php echo ($filterType === 'Audit processus') ? 'selected' : ''; ?>>Audit processus</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="filterResponsable">Responsable:</label>
                                    <select id="filterResponsable" name="filterResponsable" class="form-control select2">
                                        <option value="">Tous les responsables</option>
                                        <?php foreach ($responsables as $resp): ?>
                                            <option value="<?php echo htmlspecialchars($resp['idauditer']); ?>" <?php echo ($filterResponsable == $resp['idauditer']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($resp['responsable_auditeurs']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>&nbsp;</label>
                                    <button type="submit" class="btn btn-primary btn-block">Filtrer</button>
                                </div>
                            </div>
                        </div>
                        <a href="fiche_notification.php" class="btn btn-secondary">Réinitialiser</a>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- Tableau des Fiches de Notification -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">Liste des Fiches de Notification (<span class="total-notifications-highlight"><?php echo $total_notifications; ?></span> fiche(s))</h3>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>ID</th>
                                    <th>N° Notification</th>
                                    <th>Date Notification</th>
                                    <th>Responsable</th>
                                    <th>Type Audit</th>
                                    <th>Période</th>
                                    <th>Processus</th>
                                    <th>Auditeurs</th>
                                    <th>Saisi par</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($notifications)): ?>
                                    <tr>
                                        <td colspan="11" class="text-center">Aucune donnée trouvée.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($notifications as $notification): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($notification['idnotification_audit']); ?></td>
                                            <td><strong><?php echo htmlspecialchars($notification['numero_notif']); ?>-
                                        <?php echo htmlspecialchars($notification['annee_notif']); ?>
                                        </strong></td>
                                            <td><?php echo htmlspecialchars($notification['date_notif']); ?></td>
                                            <td><?php echo htmlspecialchars($notification['responsable_auditeurs']); ?></td>
                                            <td><?php echo htmlspecialchars($notification['type_audits']); ?></td>
                                            <td><?php echo htmlspecialchars($notification['date_periode_debut']); ?> au <?php echo htmlspecialchars($notification['date_periode_fin']); ?></td>
                                            <td class="text-center"><span class="badge badge-info"><?php echo htmlspecialchars($notification['nb_processus']); ?></span></td>
                                            <td class="text-center"><span class="badge badge-success"><?php echo htmlspecialchars($notification['nb_auditeurs']); ?></span></td>
                                            <td><?php echo htmlspecialchars($notification['nomag'] . ' ' . $notification['prenag']); ?></td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button class="btn btn-sm btn-success btn-action edit-notification"
                                                            data-id="<?php echo $notification['idnotification_audit']; ?>"
                                                            title="Modifier">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <?php if ($isAdmin): ?>
                                                        <button class="btn btn-sm btn-danger btn-action delete-notification"
                                                                data-id="<?php echo $notification['idnotification_audit']; ?>"
                                                                title="Supprimer">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <a href="imprimer_fiche_notification.php?idnotification_audit=<?php echo $notification['idnotification_audit']; ?>&autoprint=1" 
                                                       target="_blank" class="btn btn-sm btn-info btn-action" title="Imprimer automatiquement">
                                                        <i class="fas fa-print"></i>
                                                    </a>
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
                                            <a class="page-link" href="?page=<?php echo ($page - 1); ?><?php echo buildQueryString(); ?>" aria-label="Précédent">
                                                <span aria-hidden="true">&laquo;</span>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                    <li class="page-item disabled">
                                        <span class="page-link">
                                            Page <?php echo $page; ?> / <?php echo $total_pages; ?>
                                        </span>
                                    </li>
                                    <?php if ($page < $total_pages): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?page=<?php echo ($page + 1); ?><?php echo buildQueryString(); ?>" aria-label="Suivant">
                                                <span aria-hidden="true">&raquo;</span>
                                            </a>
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

    <!-- Modal pour afficher les détails de la notification -->
    <div class="modal fade" id="notificationDetailsModal" tabindex="-1" role="dialog" aria-labelledby="notificationDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color:#03224c;color:white">
                    <h5 class="modal-title" id="notificationDetailsModalLabel">Détails Complets de la Fiche de Notification</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body" id="notificationDetailsContent">
                    <!-- Les détails de la notification seront affichés ici -->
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
        // Fonction pour afficher/masquer le formulaire
        function toggleNotificationForm() {
            const formSection = document.getElementById('notificationFormSection');
            const toggleBtn = document.getElementById('toggleForm');
            if (formSection.style.display === 'none' || formSection.style.display === '') {
                formSection.style.display = 'block';
                toggleBtn.innerHTML = '<i class="fas fa-minus"></i> Masquer le formulaire';
                generateNumeroNotif();
                // Initialiser Select2 multiple pour les semaines
                $('#selectSemaine').select2({
                    placeholder: "Sélectionner une ou plusieurs semaines",
                    allowClear: true,
                    width: '100%'
                });
            } else {
                formSection.style.display = 'none';
                toggleBtn.innerHTML = '<i class="fas fa-plus"></i> Créer une fiche de notification';
            }
        }

        // Générer le numéro de notification
        function generateNumeroNotif() {
            $.ajax({
                url: 'generate_numero_notif.php',
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        $('#numero_notif').val(response.numero_notif);
                    } else {
                        $('#numero_notif').val('001');
                    }
                },
                error: function() {
                    $('#numero_notif').val('001');
                }
            });
        }

        // Pré-remplir les dates de début et fin de période en fonction de la date de notification
        $('#date_notif').on('change', function() {
            var dateNotif = new Date($(this).val());
            if (!isNaN(dateNotif.getTime())) {
                // Premier jour du mois
                var firstDay = new Date(dateNotif.getFullYear(), dateNotif.getMonth(), 1);
                // Dernier jour du mois
                var lastDay = new Date(dateNotif.getFullYear(), dateNotif.getMonth() + 1, 0);
                
                // Formater les dates en YYYY-MM-DD
                var format = function(date) {
                    var d = new Date(date);
                    var month = '' + (d.getMonth() + 1);
                    var day = '' + d.getDate();
                    var year = d.getFullYear();

                    if (month.length < 2) month = '0' + month;
                    if (day.length < 2) day = '0' + day;

                    return [year, month, day].join('-');
                };
                
                $('#date_periode_debut').val(format(firstDay));
                $('#date_periode_fin').val(format(lastDay));
                
                // Mettre à jour l'année dans le select si elle n'est pas déjà sélectionnée
                var annee = dateNotif.getFullYear().toString();
                if ($('#selectAnnee').val() !== annee) {
                    $('#selectAnnee').val(annee).trigger('change');
                }
            }
        });

        // Gestion des semaines selon l'année sélectionnée
        $('#selectAnnee').on('change', function() {
            const annee = $(this).val();
            if (annee) {
                $('#selectSemaine').prop('disabled', false);
                $.ajax({
                    url: 'fetch_semaines.php',
                    type: 'POST',
                    data: { annee: annee },
                    dataType: 'json',
                    success: function(response) {
                        $('#selectSemaine').empty();
                        $.each(response.semaines, function(index, semaine) {
                            $('#selectSemaine').append('<option value="' + semaine + '">Semaine ' + semaine + '</option>');
                        });
                        $('#btnAfficherProcessus').prop('disabled', false);
                        $('#btnToutCocher').prop('disabled', false);
                        $('#btnToutDecocher').prop('disabled', false);
                        
                        // Réinitialiser Select2
                        $('#selectSemaine').select2({
                            placeholder: "Sélectionner une ou plusieurs semaines",
                            allowClear: true,
                            width: '100%'
                        });
                    }
                });
            } else {
                $('#selectSemaine').prop('disabled', true).empty();
                $('#btnAfficherProcessus').prop('disabled', true);
                $('#btnToutCocher').prop('disabled', true);
                $('#btnToutDecocher').prop('disabled', true);
            }
        });

        // Afficher les processus planifiés pour les semaines sélectionnées
        // Dans la fonction qui charge les processus pour la création
$('#btnAfficherProcessus').on('click', function() {
    const annee = $('#selectAnnee').val();
    const semaines = $('#selectSemaine').val();
    
    if (annee && semaines && semaines.length > 0) {
        $('#processusContainer').show();
        $('#tbodyProcessus').html('<tr><td colspan="4" class="text-center"><i class="fas fa-spinner fa-spin"></i> Chargement des processus...</td></tr>');
        
        $.ajax({
            url: 'fetch_processus_planifies.php',
            type: 'POST',
            data: { 
                annee: annee, 
                semaines: semaines 
            },
            dataType: 'json',
            success: function(response) {
                $('#tbodyProcessus').empty();
                if (response.success && response.processus.length > 0) {
                    // Récupérer les processus déjà planifiés
                    $.ajax({
                        url: 'check_processus_deja_planifies.php',
                        type: 'POST',
                        data: { 
                            annee: annee,
                            semaines: semaines
                        },
                        dataType: 'json',
                        success: function(checkResponse) {
                            const processusDejaPlanifies = checkResponse.deja_planifies || [];
                            
                            let totalProcessus = 0;
                            let processusPlanifies = 0;
                            
                            $.each(response.processus, function(index, processus) {
                                const isDejaPlanifie = processusDejaPlanifies.includes(parseInt(processus.idprocessus));
                                const rowClass = isDejaPlanifie ? 'already-planned' : '';
                                const disabledAttr = isDejaPlanifie ? 'disabled' : '';
                                // Pour la création, on décoche les processus déjà planifiés
                                const checkedAttr = isDejaPlanifie ? '' : 'checked';
                                const titleText = isDejaPlanifie ? ' (Déjà planifié)' : '';
                                
                                totalProcessus++;
                                if (isDejaPlanifie) processusPlanifies++;
                                
                                $('#tbodyProcessus').append(
                                    '<tr class="' + rowClass + '">' +
                                    '<td>' +
                                    '<input type="checkbox" name="processus[]" value="' + processus.idprocessus + '" class="processus-checkbox" ' + checkedAttr + ' ' + disabledAttr + '>' +
                                    (isDejaPlanifie ? '<br><small class="text-muted" title="Ce processus est déjà planifié dans une autre notification">Déjà planifié</small>' : '') +
                                    '</td>' +
                                    '<td>' + (processus.codeprocessus || 'N/A') + '</td>' +
                                    '<td>' + processus.nomprocessus + titleText + '</td>' +
                                    '<td>Semaine ' + processus.semaine + '</td>' +
                                    '</tr>'
                                );
                            });
                            
                            // Afficher un message récapitulatif
                            if (totalProcessus > 0) {
                                $('#processusContainer h6').html('Processus planifiés pour la période sélectionnée: (' + processusPlanifies + '/' + totalProcessus + ' déjà planifiés)');
                            }
                        },
                        error: function() {
                            // En cas d'erreur, afficher tous les processus sans vérification
                            $.each(response.processus, function(index, processus) {
                                $('#tbodyProcessus').append(
                                    '<tr>' +
                                    '<td><input type="checkbox" name="processus[]" value="' + processus.idprocessus + '" checked></td>' +
                                    '<td>' + (processus.codeprocessus || 'N/A') + '</td>' +
                                    '<td>' + processus.nomprocessus + '</td>' +
                                    '<td>Semaine ' + processus.semaine + '</td>' +
                                    '</tr>'
                                );
                            });
                            $('#processusContainer').show();
                        }
                    });
                } else {
                    $('#tbodyProcessus').append('<tr><td colspan="4" class="text-center">Aucun processus planifié pour cette période</td></tr>');
                    $('#processusContainer').show();
                }
            },
            error: function() {
                $('#tbodyProcessus').html('<tr><td colspan="4" class="text-center text-danger">Erreur lors du chargement des processus</td></tr>');
                Swal.fire({
                    icon: 'error',
                    title: 'Erreur',
                    text: 'Impossible de charger les processus',
                    confirmButtonColor: '#03224c'
                });
            }
        });
    } else {
        Swal.fire({
            icon: 'warning',
            title: 'Attention',
            text: 'Veuillez sélectionner au moins une semaine',
            confirmButtonColor: '#03224c'
        });
    }
});

        // Bouton "Tout cocher"
        $('#btnToutCocher').on('click', function() {
            $('#tbodyProcessus input[type="checkbox"]:not(:disabled)').prop('checked', true);
        });

        // Bouton "Tout décocher"
        $('#btnToutDecocher').on('click', function() {
            $('#tbodyProcessus input[type="checkbox"]:not(:disabled)').prop('checked', false);
        });

        // Gestion des auditeurs dynamiques
        let auditeurCount = 1;
        
        function addAuditeurRow() {
            auditeurCount++;
            const newRow = `
                <div class="dynamic-row" id="auditeurRow${auditeurCount}">
                    <div class="row">
                        <div class="col-md-10">
                            <div class="form-group">
                                <label>Auditeur:<i style="color:red;font-weight:bold">*</i></label>
                                <select name="auditeurs[]" class="form-control select2-auditeur" required>
                                    <option value="">Sélectionner un auditeur</option>
                                    <?php foreach ($auditeurs as $auditeur): ?>
                                        <option value="<?php echo htmlspecialchars($auditeur['idauditer']); ?>">
                                            <?php echo htmlspecialchars($auditeur['auditeurs']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="form-group">
                                <label>&nbsp;</label>
                                <button type="button" class="btn btn-danger btn-block btn-remove-row" onclick="removeAuditeurRow(this)">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            $('#auditeursContainer').append(newRow);
            $('.select2-auditeur').select2();
        }

        function removeAuditeurRow(button) {
            if ($('.dynamic-row').length > 1) {
                $(button).closest('.dynamic-row').remove();
            } else {
                Swal.fire({
                    icon: 'warning',
                    title: 'Attention',
                    text: 'Au moins un auditeur est requis',
                    confirmButtonColor: '#03224c'
                });
            }
        }

        // Initialisation quand la page est chargée
        $(document).ready(function() {
            // Initialiser Select2
            $('.select2').select2();
            $('.select2-auditeur').select2();
            
            // Initialiser Select2 multiple pour les semaines si le formulaire est visible
            if ($('#notificationFormSection').is(':visible')) {
                $('#selectSemaine').select2({
                    placeholder: "Sélectionner une ou plusieurs semaines",
                    allowClear: true,
                    width: '100%'
                });
            }

            // Modifier la notification
            $('.edit-notification').click(function() {
                const notifId = $(this).data('id');
                Swal.fire({
                    title: 'Modifier la notification',
                    text: 'Voulez-vous modifier cette fiche de notification ? Vous serez redirigé vers la page de modification.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#03224c',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Oui, modifier',
                    cancelButtonText: 'Annuler'
                }).then((result) => {
                    if (result.isConfirmed) {
                        window.location.href = 'edit_fiche_notification.php?idnotification_audit=' + notifId;
                    }
                });
            });

            // Supprimer la notification
            $('.delete-notification').click(function() {
                const notifId = $(this).data('id');
                Swal.fire({
                    title: 'Êtes-vous sûr?',
                    text: "Cette action est irréversible! La fiche de notification sera définitivement supprimée.",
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
                            url: 'delete_fiche_notification.php',
                            type: 'POST',
                            data: {
                                idnotification_audit: notifId,
                                confirm: 'yes'
                            },
                            dataType: 'json',
                            success: function(response) {
                                if (response.success) {
                                    Swal.fire({
                                        title: 'Supprimé!',
                                        text: response.message,
                                        icon: 'success',
                                        confirmButtonColor: '#03224c'
                                    }).then(() => {
                                        location.reload();
                                    });
                                } else {
                                    Swal.fire({
                                        title: 'Erreur!',
                                        text: response.message,
                                        icon: 'error',
                                        confirmButtonColor: '#03224c'
                                    });
                                }
                            },
                            error: function(xhr, status, error) {
                                Swal.fire({
                                    title: 'Erreur!',
                                    text: 'Une erreur est survenue lors de la suppression: ' + error,
                                    icon: 'error',
                                    confirmButtonColor: '#03224c'
                                });
                            }
                        });
                    }
                });
            });
        });
    </script>