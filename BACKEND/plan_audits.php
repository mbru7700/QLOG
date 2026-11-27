<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur');

// Pagination
$results_per_page = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $results_per_page;

// Récupérer les listes déroulantes pour les filtres
$notifications = $pdo->query("SELECT idnotification_audit,
 CONCAT(numero_notif, ' ', annee_notif) AS numero_audit
  FROM notification_audit_smq 
  WHERE plan_audit_realise != 'OUI' 
  ")->fetchAll(PDO::FETCH_ASSOC);

$programmes = $pdo->query("SELECT idprogramme_audit, annee, criteres_audit 
FROM programme_audit_smq 
WHERE statut != 'Réalisé' ")->fetchAll(PDO::FETCH_ASSOC);

// Filtres
$filterNotification = isset($_GET['filterNotification']) ? $_GET['filterNotification'] : '';
$filterAnnee = isset($_GET['filterAnnee']) ? $_GET['filterAnnee'] : '';

// Requête SQL avec filtrage
$sql = "SELECT 
            plan_audit_interne_smq.idplan_audit_interne,
            plan_audit_interne_smq.perimetre_audit_serv,
            plan_audit_interne_smq.preciser_service,
            plan_audit_interne_smq.precise_processus,
            plan_audit_interne_smq.precise_activite,
            plan_audit_interne_smq.precise_site,
            plan_audit_interne_smq.perimetre_audit_proces,
            plan_audit_interne_smq.perimetre_audit_serv,
            plan_audit_interne_smq.perimetre_audit_activ,
            plan_audit_interne_smq.perimetre_audit_site,
            notification_audit_smq.idnotification_audit,
            notification_audit_smq.numero_notif,
            notification_audit_smq.annee_notif,
            DATE_FORMAT(notification_audit_smq.date_notif, '%d/%m/%Y') AS date_notif,
            notification_audit_smq.observation_notif,
            DATE_FORMAT(notification_audit_smq.date_periode_debut, '%d/%m/%Y') AS date_periode_debut,
            DATE_FORMAT(notification_audit_smq.date_periode_fin, '%d/%m/%Y') AS date_periode_fin,
            notification_audit_smq.objectif_audit,
            notification_audit_smq.type_audits,
            programme_audit_smq.annee,
            programme_audit_smq.criteres_audit,
            personnel_anac.nomag,
            personnel_anac.prenag,
            plan_audit_interne_smq.datesaizi
        FROM plan_audit_interne_smq
        LEFT JOIN notification_audit_smq ON notification_audit_smq.idnotification_audit = plan_audit_interne_smq.idnotification_audit
        LEFT JOIN programme_audit_smq ON programme_audit_smq.idprogramme_audit = plan_audit_interne_smq.idprogramme_audit
        LEFT JOIN personnel_anac ON personnel_anac.numat = plan_audit_interne_smq.numat
        WHERE 1=1";

$params = [];
$types = [];

if (!empty($filterNotification)) {
    $sql .= " AND plan_audit_interne_smq.idnotification_audit = ?";
    $params[] = $filterNotification;
    $types[] = PDO::PARAM_INT;
}

if (!empty($filterAnnee)) {
    $sql .= " AND programme_audit_smq.annee = ?";
    $params[] = $filterAnnee;
    $types[] = PDO::PARAM_STR;
}

$sql .= " ORDER BY plan_audit_interne_smq.idplan_audit_interne DESC 
          LIMIT $offset, $results_per_page";

$stmt = $pdo->prepare($sql);
foreach ($params as $i => $param) {
    $stmt->bindValue($i+1, $param, $types[$i]);
}
$stmt->execute();
$plans = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$count_sql = "SELECT COUNT(*) as total 
              FROM plan_audit_interne_smq pa
              LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
              LEFT JOIN programme_audit_smq pr ON pr.idprogramme_audit = pa.idprogramme_audit
              WHERE 1=1";
$count_params = [];
$count_types = [];

if (!empty($filterNotification)) {
    $count_sql .= " AND pa.idnotification_audit = ?";
    $count_params[] = $filterNotification;
    $count_types[] = PDO::PARAM_INT;
}

if (!empty($filterAnnee)) {
    $count_sql .= " AND pr.annee = ?";
    $count_params[] = $filterAnnee;
    $count_types[] = PDO::PARAM_STR;
}

$count_stmt = $pdo->prepare($count_sql);
foreach ($count_params as $i => $param) {
    $count_stmt->bindValue($i+1, $param, $count_types[$i]);
}
$count_stmt->execute();
$total_plans = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_plans / $results_per_page);

function buildQueryString() {
    $queryString = '';
    $filters = ['filterNotification', 'filterAnnee'];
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
    .select2-container .select2-selection--multiple {
        min-height: 38px !important;
    }
    .select2-container .select2-selection--multiple .select2-selection__rendered {
        box-sizing: border-box;
        list-style: none;
        margin: 0;
        padding: 0 5px;
        width: 100%;
    }
    .select2-container--default .select2-selection--multiple .select2-selection__choice {
        background-color: #03224c;
        border-color: #03224c;
        color: white;
    }
    .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
        color: white;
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
    .form-section {
        margin-bottom: 20px;
        padding: 15px;
        border: 1px solid #e3e3e3;
        border-radius: 5px;
        background-color: #f9f9f9;
    }
    .dynamic-section {
        display: none;
        margin-top: 10px;
        padding: 10px;
        border: 1px solid #ddd;
        border-radius: 5px;
        background-color: #f8f9fa;
    }
    .dynamic-section.active {
        display: block;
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
    .repartition-table th {
        background-color: #03224c;
        color: white;
        text-align: center;
        vertical-align: middle;
    }
    .repartition-table td {
        vertical-align: middle;
    }
    .action-buttons {
        display: flex;
        gap: 5px;
        justify-content: center;
        flex-wrap: wrap;
    }
    .checkbox-container {
        margin: 15px 0;
        padding: 10px;
        border: 1px solid #dee2e6;
        border-radius: 5px;
        background-color: white;
    }
    .checkbox-container input[type="checkbox"] {
        margin-right: 10px;
        transform: scale(1.2);
    }
    .checkbox-container label {
        font-weight: bold;
        color: #03224c;
        margin-bottom: 5px;
        display: block;
    }
    .processus-label {
        color: #000 !important;
        font-weight: bold;
        margin-bottom: 8px;
        display: block;
    }
    .form-text-processus {
        color: #6c757d;
        font-size: 0.875rem;
        margin-top: 5px;
        font-style: italic;
    }
    .input-group-exigence {
        width: 100%;
    }
    .btn-add-exigence {
        border-top-left-radius: 0;
        border-bottom-left-radius: 0;
    }
    .exigence-select-group {
        width: 100%;
    }
    .modal-details-content {
        font-size: 14px;
    }
    .modal-details-content h6 {
        color: #03224c;
        border-bottom: 2px solid #03224c;
        padding-bottom: 5px;
        margin-bottom: 15px;
    }
    .details-row {
        margin-bottom: 10px;
        padding-bottom: 10px;
        border-bottom: 1px solid #eee;
    }
    .details-label {
        font-weight: bold;
        color: #495057;
        min-width: 180px;
        display: inline-block;
    }
    .details-value {
        color: #212529;
    }
    .badge-perimetre {
        background-color: #03224c;
        color: white;
        margin-right: 5px;
        margin-bottom: 5px;
    }
    .table-details th {
        background-color: #f8f9fa;
        color: #03224c;
    }
    .annee-readonly {
        background-color: #f8f9fa;
        cursor: not-allowed;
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
                            <strong>Gestion des Plans d'Audit Interne</strong>
                        </font>
                    </h1>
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
                            <h3 class="card-title">Gérer les plans d'audit interne</h3>
                            <button onclick="togglePlanForm()" class="btn btn-success" id="toggleForm">
                                <i class="fas fa-plus"></i> Créer un plan d'audit
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Formulaire de création de plan d'audit -->
    <section class="content form-section" id="planFormSection" style="display: none;">
        <div class="container-fluid">
            <div class="card card-default card-form-section">
                <div class="card-header">
                    <h3 class="card-title mb-0"><i class="fas fa-clipboard-list mr-2"></i>Formulaire de Plan d'Audit Interne</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="create_plan_audit.php" id="planForm">
                        <input type="hidden" name="numat" value="<?php echo $numat; ?>">
                        <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s'); ?>">
                        
                        <!-- Bloc 1: Sélection de la notification -->
                        <div class="form-section">
                            <h5><i class="fas fa-file-alt mr-2"></i>Sélection de la Notification d'Audit</h5>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>N° Notification d'Audit:<i style="color:red;font-weight:bold">*</i></label>
                                        <select name="idnotification_audit" id="selectNotification" class="form-control select2" required>
                                            <option value="">Sélectionner une notification</option>
                                            <?php foreach ($notifications as $notif): ?>
                                                <option value="<?php echo htmlspecialchars($notif['idnotification_audit']); ?>"
                                                    data-numero="<?php echo explode(' ', $notif['numero_audit'])[0]; ?>"
                                                    data-annee="<?php echo explode(' ', $notif['numero_audit'])[1] ?? ''; ?>">
                                                    <?php echo htmlspecialchars($notif['numero_audit']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>&nbsp;</label>
                                        <button type="button" id="btnLoadNotificationDetails" class="btn btn-info btn-block" disabled>
                                            <i class="fas fa-sync-alt"></i> Charger les détails
                                        </button>
                                    </div>
                                </div>
                            </div>
                            
                            <div id="notificationDetails" class="mt-3" style="display: none;">
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>Période de Début Audit:</label>
                                            <input type="text" id="notification_debut" class="form-control" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>Période de Fin Audit:</label>
                                            <input type="text" id="notification_fin" class="form-control" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>Objectifs de l'audit :</label>
                                            <textarea id="notification_objectif" class="form-control" rows="2" readonly></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bloc 2: Sélection du programme -->
                        <div class="form-section">
                            <h5><i class="fas fa-calendar mr-2"></i>Sélection du Programme d'Audit</h5>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Année du Programme:<i style="color:red;font-weight:bold">*</i></label>
                                        <input type="text" name="annee_programme" id="annee_programme" 
                                               class="form-control annee-readonly" readonly required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Critères d'Audit:<i style="color:red;font-weight:bold">*</i></label>
                                        <select name="idprogramme_audit" id="selectCritere" class="form-control select2" required disabled>
                                            <option value="">Sélectionner les critères</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>&nbsp;</label>
                                        <button type="button" id="btnLoadProcessus" class="btn btn-primary btn-block" disabled>
                                            <i class="fas fa-search"></i> Charger les Processus
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bloc 3: Périmètres d'audit -->
                        <div class="form-section">
                            <h5><i class="fas fa-bullseye mr-2"></i>Périmètres d'Audit</h5>
                            
                            <!-- Service -->
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" id="check_service" name="perimetre_audit_serv" value="Service">
                                    <strong>Audit par Service</strong>
                                </label>
                                <div id="service_section" class="dynamic-section">
                                    <div class="form-group mt-2">
                                        <label>Préciser le Service:</label>
                                        <textarea name="preciser_service" class="form-control" rows="2" placeholder="Décrire le service à auditer..."></textarea>
                                    </div>
                                </div>
                            </div>

                            <!-- Processus -->
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" id="check_processus" name="perimetre_audit_proces" value="Processus">
                                    <strong>Audit par Processus</strong>
                                </label>
                                <div id="processus_section" class="dynamic-section">
                                    <div class="form-group mt-2">
                                        <label class="processus-label">Sélectionner les Processus:</label>
                                        <select name="precise_processus[]" id="selectProcessus" class="form-control select2" multiple>
                                            <option value="">Sélectionner les processus</option>
                                        </select>
                                        <small class="form-text text-muted form-text-processus">Sélectionnez plusieurs processus en maintenant Ctrl (ou Cmd sur Mac)</small>
                                    </div>
                                </div>
                            </div>

                            <!-- Activité -->
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" id="check_activite" name="perimetre_audit_activ" value="Activité">
                                    <strong>Audit par Activité</strong>
                                </label>
                                <div id="activite_section" class="dynamic-section">
                                    <div class="form-group mt-2">
                                        <label>Préciser l'Activité:</label>
                                        <textarea name="precise_activite" class="form-control" rows="2" placeholder="Décrire l'activité à auditer..."></textarea>
                                    </div>
                                </div>
                            </div>

                            <!-- Site -->
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" id="check_site" name="perimetre_audit_site" value="Site">
                                    <strong>Audit par Site</strong>
                                </label>
                                <div id="site_section" class="dynamic-section">
                                    <div class="form-group mt-2">
                                        <label>Préciser le Site:</label>
                                        <textarea name="precise_site" class="form-control" rows="2" placeholder="Décrire le site à auditer..."></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bloc 4: Répartition des audits -->
                        <div class="form-section">
                            <h5><i class="fas fa-table mr-2"></i>Répartition des Audits</h5>
                            <div class="table-responsive">
                                <table class="table table-bordered repartition-table" id="repartitionTable">
                                    <thead>
                                        <tr>
                                            <th width="12%">Date</th>
                                            <th width="10%">Heure Début</th>
                                            <th width="10%">Heure Fin</th>
                                            <th width="20%">Processus/Activités</th>
                                            <th width="25%">Exigences à Auditer</th>
                                            <th width="18%">Auditeur(s)</th>
                                            <th width="5%">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="repartitionBody">
                                        <!-- Lignes ajoutées dynamiquement -->
                                    </tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-success btn-add-row" onclick="addRepartitionRow()">
                                <i class="fas fa-plus"></i> Ajouter une ligne de répartition
                            </button>
                        </div>

                        <div class="form-group text-right mt-4">
                            <button type="button" onclick="togglePlanForm()" class="btn btn-secondary mr-2">
                                <i class="fas fa-times"></i> Annuler
                            </button>
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-save"></i> Enregistrer le Plan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- Mini Dashboard -->
    <section class="content">
        <div class="container-fluid">
            <?php include('mini_dashboard_plan_audits.php'); ?>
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
                    <form method="GET" action="plan_audits.php">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="filterNotification">Notification:</label>
                                    <select id="filterNotification" name="filterNotification" class="form-control select2">
                                        <option value="">Toutes les notifications</option>
                                        <?php foreach ($notifications as $notif): ?>
                                            <option value="<?php echo htmlspecialchars($notif['idnotification_audit']); ?>" 
                                                <?php echo ($filterNotification == $notif['idnotification_audit']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($notif['numero_audit']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="filterAnnee">Année Programme:</label>
                                    <select id="filterAnnee" name="filterAnnee" class="form-control select2">
                                        <option value="">Toutes les années</option>
                                        <?php 
                                        $annees_all = $pdo->query("SELECT DISTINCT annee FROM programme_audit_smq ORDER BY annee DESC")->fetchAll(PDO::FETCH_ASSOC);
                                        foreach ($annees_all as $annee): ?>
                                            <option value="<?php echo htmlspecialchars($annee['annee']); ?>" 
                                                <?php echo ($filterAnnee === $annee['annee']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($annee['annee']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>&nbsp;</label>
                                    <button type="submit" class="btn btn-primary btn-block">Filtrer</button>
                                </div>
                            </div>
                        </div>
                        <a href="plan_audits.php" class="btn btn-secondary">Réinitialiser</a>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- Tableau des Plans d'Audit -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">Liste des Plans d'Audit Interne (<span class="total-notifications-highlight"><?php echo $total_plans; ?></span> plan(s))</h3>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>ID#</th>
                                    <th>N° Notification</th>
                                    <th>Date d'audit</th>
                                    <th>Période d'audit</th>
                                    <th>Année Programme</th>
                                    <th>Critères Audit</th>
                                    <th>Périmètres</th>
                                    <th>Saisi par</th>
                                    <th>Date Saisie</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($plans)): ?>
                                    <tr>
                                        <td colspan="10" class="text-center">Aucun plan d'audit trouvé.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($plans as $plan): ?>
                                        <tr>
    <td><?php echo isset($plan['idplan_audit_interne']) ? htmlspecialchars($plan['idplan_audit_interne']) : ''; ?></td>
    <td>
        <strong>
            <?php 
            $numero_notif = isset($plan['numero_notif']) ? $plan['numero_notif'] : '';
            $annee_notif = isset($plan['annee_notif']) ? $plan['annee_notif'] : '';
            echo htmlspecialchars(trim($numero_notif . ' ' . $annee_notif));
            ?>
        </strong>
    </td>
    <td><?php echo isset($plan['date_notif']) ? htmlspecialchars($plan['date_notif']) : ''; ?></td>
    <td>
        <?php 
        $debut = isset($plan['date_periode_debut']) ? $plan['date_periode_debut'] : '';
        $fin = isset($plan['date_periode_fin']) ? $plan['date_periode_fin'] : '';
        
        if ($debut && $fin) {
            echo htmlspecialchars($debut . ' au ' . $fin);
        } elseif ($debut) {
            echo htmlspecialchars($debut);
        } elseif ($fin) {
            echo htmlspecialchars($fin);
        } else {
            echo '';
        }
        ?>
    </td>
    <td><?php echo isset($plan['annee']) ? htmlspecialchars($plan['annee']) : ''; ?></td>
    <td><?php echo isset($plan['criteres_audit']) ? htmlspecialchars($plan['criteres_audit']) : ''; ?></td>
    <td>
        <?php 
        $perimetres = [];
        if (isset($plan['perimetre_audit_serv']) && $plan['perimetre_audit_serv']) $perimetres[] = 'Service';
        if (isset($plan['perimetre_audit_proces']) && $plan['perimetre_audit_proces']) $perimetres[] = 'Processus';
        if (isset($plan['perimetre_audit_activ']) && $plan['perimetre_audit_activ']) $perimetres[] = 'Activité';
        if (isset($plan['perimetre_audit_site']) && $plan['perimetre_audit_site']) $perimetres[] = 'Site';
        
        if (!empty($perimetres)) {
            echo implode(', ', $perimetres);
        } else {
            echo '';
        }
        ?>
    </td>
    <td>
        <?php 
        $nom = isset($plan['nomag']) ? $plan['nomag'] : '';
        $prenom = isset($plan['prenag']) ? $plan['prenag'] : '';
        $nomComplet = trim($nom . ' ' . $prenom);
        echo !empty($nomComplet) ? htmlspecialchars($nomComplet) : '';
        ?>
    </td>
    <td><?php echo isset($plan['datesaizi']) ? htmlspecialchars($plan['datesaizi']) : ''; ?></td>
    <td>
        <div class="action-buttons">
            <?php if (isset($plan['idplan_audit_interne'])): ?>
                <button class="btn btn-sm btn-info btn-action view-plan"
                        data-id="<?php echo htmlspecialchars($plan['idplan_audit_interne']); ?>"
                        title="Voir détails">
                    <i class="fas fa-eye"></i>
                </button>
                <button class="btn btn-sm btn-warning btn-action edit-plan"
                        data-id="<?php echo htmlspecialchars($plan['idplan_audit_interne']); ?>"
                        title="Modifier">
                    <i class="fas fa-edit"></i>
                </button>
                <?php if (isset($isAdmin) && $isAdmin): ?>
                    <button class="btn btn-sm btn-danger btn-action delete-plan"
                            data-id="<?php echo htmlspecialchars($plan['idplan_audit_interne']); ?>"
                            title="Supprimer">
                        <i class="fas fa-trash"></i>
                    </button>
                <?php endif; ?>
                <a href="imprimer_plan_audit.php?idplan_audit_interne=<?php echo urlencode($plan['idplan_audit_interne']); ?>&autoprint=1" 
                   target="_blank" class="btn btn-sm btn-primary btn-action" title="Imprimer">
                    <i class="fas fa-print"></i>
                </a>
            <?php else: ?>
                <!-- Si pas d'ID, afficher message ou rien -->
                <span class="text-muted">N/A</span>
            <?php endif; ?>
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

    <!-- Modal pour afficher les détails du plan -->
    <div class="modal fade" id="planDetailsModal" tabindex="-1" role="dialog" aria-labelledby="planDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color:#03224c;color:white">
                    <h5 class="modal-title" id="planDetailsModalLabel">Détails Complets du Plan d'Audit</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body modal-details-content" id="planDetailsContent">
                    <!-- Les détails du plan seront affichés ici -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">
                        <i class="fas fa-times"></i> Fermer
                    </button>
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
    // Variables globales
    let repartitionRowCount = 0;
    let notificationId = null;
    let currentRowId = null;

    // Fonction pour afficher/masquer le formulaire
    function togglePlanForm() {
        const formSection = document.getElementById('planFormSection');
        const toggleBtn = document.getElementById('toggleForm');
        if (formSection.style.display === 'none' || formSection.style.display === '') {
            formSection.style.display = 'block';
            toggleBtn.innerHTML = '<i class="fas fa-minus"></i> Masquer le formulaire';
            resetForm();
        } else {
            formSection.style.display = 'none';
            toggleBtn.innerHTML = '<i class="fas fa-plus"></i> Créer un plan d\'audit';
        }
    }

    // Réinitialiser le formulaire
    function resetForm() {
        document.getElementById('planForm').reset();
        $('#notificationDetails').hide();
        $('#repartitionBody').empty();
        repartitionRowCount = 0;
        notificationId = null;
        $('.dynamic-section').removeClass('active');
        $('#selectCritere').prop('disabled', true).html('<option value="">Sélectionner les critères</option>');
        $('#btnLoadNotificationDetails').prop('disabled', true);
        $('#btnLoadProcessus').prop('disabled', true);
        $('#selectProcessus').html('<option value="">Sélectionner les processus</option>');
        $('.select2').val(null).trigger('change');
        $('#annee_programme').val('');
    }

    // Initialiser quand la page est chargée
    $(document).ready(function() {
        // Initialiser Select2
        $('.select2').select2();

        // Gestion de la sélection de notification
        $('#selectNotification').on('change', function() {
            notificationId = $(this).val();
            const selectedOption = $(this).find('option:selected');
            const anneeNotification = selectedOption.data('annee');
            
            if (notificationId) {
                $('#btnLoadNotificationDetails').prop('disabled', false);
                // Mettre à jour l'année du programme automatiquement
                $('#annee_programme').val(anneeNotification);
                
                // Charger les critères pour cette année
                if (anneeNotification) {
                    loadCriteresForAnnee(anneeNotification);
                }
                
                // Charger les processus pour la notification sélectionnée
                loadProcessusForNotification();
            } else {
                $('#btnLoadNotificationDetails').prop('disabled', true);
                $('#notificationDetails').hide();
                $('#annee_programme').val('');
                $('#selectProcessus').html('<option value="">Sélectionner les processus</option>');
                $('#selectCritere').prop('disabled', true).html('<option value="">Sélectionner les critères</option>');
            }
        });

        // Charger les détails de la notification
        $('#btnLoadNotificationDetails').click(function() {
            if (notificationId) {
                $.ajax({
                    url: 'fetch_notification_info.php',
                    type: 'GET',
                    data: { idnotification_audit: notificationId },
                    dataType: 'json',
                    success: function(data) {
                        if (data.success) {
                            $('#notification_debut').val(data.date_periode_debut);
                            $('#notification_fin').val(data.date_periode_fin);
                            $('#notification_objectif').val(data.objectif_audit);
                            $('#notification_date_debut').val(data.date_periode_debut);
                            $('#notification_date_fin').val(data.date_periode_fin);
                            $('#notificationDetails').show();
                        } else {
                            Swal.fire('Erreur', data.message, 'error');
                        }
                    }
                });
            }
        });

        // Activer le bouton de chargement des processus
        $('#selectCritere').on('change', function() {
            if ($(this).val() && notificationId) {
                $('#btnLoadProcessus').prop('disabled', false);
            } else {
                $('#btnLoadProcessus').prop('disabled', true);
            }
        });

        // Charger les processus pour la section périmètre
        $('#btnLoadProcessus').click(function() {
            const programmeId = $('#selectCritere').val();
            if (programmeId && notificationId) {
                loadProcessusForPerimetre();
            }
        });

        // Gestion des cases à cocher pour les périmètres
        $('#check_service').change(function() {
            if ($(this).is(':checked')) {
                $('#service_section').addClass('active');
                $('textarea[name="preciser_service"]').prop('required', true);
            } else {
                $('#service_section').removeClass('active');
                $('textarea[name="preciser_service"]').prop('required', false);
            }
        });

        $('#check_processus').change(function() {
            if ($(this).is(':checked')) {
                $('#processus_section').addClass('active');
                $('#selectProcessus').prop('required', true);
            } else {
                $('#processus_section').removeClass('active');
                $('#selectProcessus').prop('required', false);
            }
        });

        $('#check_activite').change(function() {
            if ($(this).is(':checked')) {
                $('#activite_section').addClass('active');
                $('textarea[name="precise_activite"]').prop('required', true);
            } else {
                $('#activite_section').removeClass('active');
                $('textarea[name="precise_activite"]').prop('required', false);
            }
        });

        $('#check_site').change(function() {
            if ($(this).is(':checked')) {
                $('#site_section').addClass('active');
                $('textarea[name="precise_site"]').prop('required', true);
            } else {
                $('#site_section').removeClass('active');
                $('textarea[name="precise_site"]').prop('required', false);
            }
        });

        // Gestion des boutons d'action
        $('.view-plan').click(function() {
            const planId = $(this).data('id');
            loadPlanDetails(planId);
        });

        $('.edit-plan').click(function() {
            const planId = $(this).data('id');
            window.location.href = 'edit_plan_audit.php?idplan_audit_interne=' + planId;
        });

        $('.delete-plan').click(function() {
            const planId = $(this).data('id');
            deletePlan(planId);
        });

        // Gestion des lignes d'exigences dans le modal
        $('#addExigenceRowBtn').click(function() {
            const newRow = `
                <tr>
                    <td>
                        <input type="text" name="sous_chapitre[]" class="form-control" placeholder="Ex: 4.1, 5.1.1, 6.2.2, etc." required>
                    </td>
                    <td>
                        <textarea name="titre_exigence[]" class="form-control" rows="2" placeholder="Saisissez le titre de l'exigence..." required></textarea>
                    </td>
                    <td>
                        <button type="button" class="btn btn-danger btn-sm remove-exigence-row">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
            `;
            $('#exigencesBody').append(newRow);
            
            // Activer tous les boutons de suppression
            $('.remove-exigence-row').prop('disabled', false);
        });

        // Déléguer l'événement pour les boutons de suppression des lignes d'exigences
        $(document).on('click', '.remove-exigence-row', function() {
            if ($('#exigencesBody tr').length > 1) {
                $(this).closest('tr').remove();
            }
        });
    });

    // Charger les critères pour l'année sélectionnée
    function loadCriteresForAnnee(annee) {
        if (!annee) return;
        
        $.ajax({
            url: 'fetch_criteres_audit.php',
            type: 'GET',
            data: { annee: annee },
            dataType: 'json',
            success: function(data) {
                $('#selectCritere').prop('disabled', false);
                $('#selectCritere').html('<option value="">Sélectionner les critères</option>');
                if (data.success && data.criteres.length > 0) {
                    $.each(data.criteres, function(index, critere) {
                        $('#selectCritere').append('<option value="' + critere.idprogramme_audit + '">' + critere.criteres_audit + '</option>');
                    });
                } else {
                    $('#selectCritere').append('<option value="">Aucun critère disponible pour cette année</option>');
                }
                $('#selectCritere').select2();
            },
            error: function() {
                $('#selectCritere').html('<option value="">Erreur de chargement</option>');
            }
        });
    }

    // Charger les processus pour la notification sélectionnée (pour la section périmètre)
    function loadProcessusForNotification() {
        if (!notificationId) return;
        
        $.ajax({
            url: 'fetch_processus_codes_for_perimetre.php',
            type: 'GET',
            data: { idnotification_audit: notificationId },
            dataType: 'json',
            success: function(data) {
                if (data.success && data.processus.length > 0) {
                    $('#selectProcessus').html('');
                    $.each(data.processus, function(index, processus) {
                        $('#selectProcessus').append(
                            '<option value="' + processus.codeprocessus + '">' + 
                            processus.codeprocessus + ' - ' + processus.nomprocessus + 
                            '</option>'
                        );
                    });
                    // Activer Select2 pour la sélection multiple
                    $('#selectProcessus').select2({
                        placeholder: "Sélectionner les processus",
                        allowClear: true,
                        width: '100%'
                    });
                } else {
                    $('#selectProcessus').html('<option value="">Aucun processus disponible</option>');
                }
            },
            error: function() {
                $('#selectProcessus').html('<option value="">Erreur de chargement</option>');
            }
        });
    }

    // Charger les processus pour la section périmètre
    function loadProcessusForPerimetre() {
        const programmeId = $('#selectCritere').val();
        if (!programmeId || !notificationId) return;
        
        $.ajax({
            url: 'fetch_processus_codes_for_perimetre.php',
            type: 'GET',
            data: { 
                idnotification_audit: notificationId,
                idprogramme_audit: programmeId 
            },
            dataType: 'json',
            success: function(data) {
                if (data.success) {
                    $('#selectProcessus').html('');
                    $.each(data.processus, function(index, processus) {
                        $('#selectProcessus').append(
                            '<option value="' + processus.codeprocessus + '">' + 
                            processus.codeprocessus + ' - ' + processus.nomprocessus + 
                            '</option>'
                        );
                    });
                    // Activer Select2 pour la sélection multiple
                    $('#selectProcessus').select2({
                        placeholder: "Sélectionner les processus",
                        allowClear: true,
                        width: '100%'
                    });
                } else {
                    Swal.fire('Information', data.message, 'info');
                }
            }
        });
    }

    // Ajouter une ligne de répartition
    function addRepartitionRow() {
        if (!notificationId) {
            Swal.fire('Attention', 'Veuillez d\'abord sélectionner une notification', 'warning');
            return;
        }

        repartitionRowCount++;
        const newRow = `
            <tr id="repartitionRow${repartitionRowCount}">
                <td>
                    <input type="date" name="repartition[${repartitionRowCount}][date]" class="form-control" required>
                </td>
                <td>
                    <input type="time" name="repartition[${repartitionRowCount}][heure_debut]" class="form-control" required>
                </td>
                <td>
                    <input type="time" name="repartition[${repartitionRowCount}][heure_fin]" class="form-control" required>
                </td>
                <td>
                    <select name="repartition[${repartitionRowCount}][idprocessus]" class="form-control select2-processus" required style="width: 100%;">
                        <option value="">Chargement des processus...</option>
                    </select>
                </td>
                <td>
                    <div class="input-group exigence-select-group">
                        <select name="repartition[${repartitionRowCount}][exigence_audit][]" class="form-control select2-exigence" multiple style="width: 85%;">
                            <option value="">Chargement des exigences...</option>
                        </select>
                        <div class="input-group-append">
                            <button type="button" class="btn btn-outline-primary btn-add-exigence" onclick="openExigenceModal(${repartitionRowCount})" title="Ajouter une exigence">
                                <i class="fas fa-plus"></i>
                            </button>
                        </div>
                    </div>
                </td>
                <td>
                    <select name="repartition[${repartitionRowCount}][auditeur][]" class="form-control select2-auditeur" multiple style="width: 100%;">
                        <option value="">Chargement des auditeurs...</option>
                    </select>
                </td>
                <td>
                    <button type="button" class="btn btn-danger btn-sm" onclick="removeRepartitionRow(${repartitionRowCount})" title="Supprimer cette ligne">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `;
        $('#repartitionBody').append(newRow);
        
        // Charger les données dynamiques
        loadRepartitionData(repartitionRowCount);
    }

    // Charger les données pour une ligne de répartition
    function loadRepartitionData(rowId) {
        console.log(`Chargement des données pour la ligne ${rowId}, Notification: ${notificationId}`);
        
        // Charger les processus (avec ID pour la répartition)
        $.ajax({
            url: 'fetch_processus_for_repartition.php',
            type: 'GET',
            data: { idnotification_audit: notificationId },
            dataType: 'json',
            success: function(data) {
                const select = $(`select[name="repartition[${rowId}][idprocessus]"]`);
                select.html('<option value="">Sélectionner un processus</option>');
                
                if (data.success && data.processus.length > 0) {
                    $.each(data.processus, function(index, processus) {
                        select.append(`<option value="${processus.idprocessus}" 
                            data-codeprocessus="${processus.codeprocessus}"
                            title="${processus.nomprocessus}">
                            ${processus.codeprocessus} - ${processus.nomprocessus}
                        </option>`);
                    });
                    console.log(`${data.processus.length} processus chargés pour la ligne ${rowId}`);
                } else {
                    select.append('<option value="">Aucun processus disponible</option>');
                    console.warn('Aucun processus disponible');
                }
                
                select.select2({
                    placeholder: "Sélectionner un processus",
                    allowClear: true,
                    width: '100%'
                }).on('change', function() {
                    const selectedOption = $(this).find('option:selected');
                    const processusId = selectedOption.val();
                    const codeProcessus = selectedOption.data('codeprocessus');
                    
                    console.log(`Processus sélectionné ligne ${rowId}:`, {
                        id: processusId,
                        code: codeProcessus,
                        text: selectedOption.text()
                    });
                    
                    if (codeProcessus) {
                        // Recharger les auditeurs avec filtrage
                        loadAuditeursForRow(rowId, codeProcessus);
                    } else {
                        // Charger tous les auditeurs (sans filtre)
                        loadAuditeursForRow(rowId, null);
                    }
                });
            },
            error: function(xhr, status, error) {
                console.error('Erreur chargement processus:', error);
                const select = $(`select[name="repartition[${rowId}][idprocessus]"]`);
                select.html('<option value="">Erreur de chargement</option>');
            }
        });

        // Charger les exigences
        loadExigencesForRow(rowId);

        // Charger les auditeurs (sans filtre initial)
        loadAuditeursForRow(rowId, null);
    }

    // Charger les auditeurs avec filtrage par code processus
    function loadAuditeursForRow(rowId, codeProcessus) {
        console.log(`Chargement auditeurs ligne ${rowId}, CodeProcessus:`, codeProcessus);
        
        // Construire l'URL avec les paramètres
        let url = `fetch_auditeurs_for_repartition.php?idnotification_audit=${encodeURIComponent(notificationId)}`;
        if (codeProcessus) {
            url += `&codeProcessus=${encodeURIComponent(codeProcessus)}`;
        }
        
        $.ajax({
            url: url,
            type: 'GET',
            dataType: 'json',
            success: function(data) {
                console.log(`Réponse auditeurs ligne ${rowId}:`, data);
                
                const select = $(`select[name="repartition[${rowId}][auditeur][]"]`);
                select.html('<option value="">Sélectionner les auditeurs</option>');
                
                if (data.success && data.auditeurs && data.auditeurs.length > 0) {
                    $.each(data.auditeurs, function(index, auditeur) {
                        select.append(`<option value="${auditeur.auditeur}">${auditeur.auditeur}</option>`);
                    });
                    
                    // Message d'information
                    if (codeProcessus) {
                        const message = `Filtrage pour ${codeProcessus}: ${data.total_filtre} auditeur(s) disponible(s) sur ${data.total_initial}`;
                        console.log(message);
                        
                        // Afficher un message temporaire
                        if (data.total_filtre === 0) {
                            select.after(`
                                <div class="alert alert-warning alert-dismissible fade show mt-2" role="alert">
                                    <i class="fas fa-exclamation-triangle"></i> 
                                    Aucun auditeur disponible pour le processus ${codeProcessus}. 
                                    Tous les auditeurs ont ce code dans leurs critères d'audit.
                                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                        <span aria-hidden="true">&times;</span>
                                    </button>
                                </div>
                            `);
                        }
                    }
                    
                    // Appliquer Select2
                    select.select2({
                        placeholder: "Sélectionner les auditeurs",
                        allowClear: true,
                        width: '100%'
                    });
                    
                } else {
                    let message = "Aucun auditeur disponible";
                    if (codeProcessus && data.total_initial > 0) {
                        message = `Aucun auditeur disponible pour le processus ${codeProcessus} (tous exclus)`;
                    }
                    
                    select.html(`<option value="">${message}</option>`);
                    select.select2({
                        placeholder: message,
                        allowClear: false,
                        width: '100%'
                    });
                    
                    console.warn(message, data);
                }
                
                // Afficher les informations de débogage dans la console
                if (data.debug) {
                    console.table(data.debug);
                }
            },
            error: function(xhr, status, error) {
                console.error(`Erreur chargement auditeurs ligne ${rowId}:`, error);
                const select = $(`select[name="repartition[${rowId}][auditeur][]"]`);
                select.html('<option value="">Erreur de chargement</option>');
                select.select2({
                    placeholder: "Erreur de chargement",
                    allowClear: false,
                    width: '100%'
                });
            }
        });
    }

    // Fonction pour charger les exigences
    function loadExigencesForRow(rowId) {
        $.ajax({
            url: 'fetch_exigences.php',
            type: 'GET',
            dataType: 'json',
            success: function(data) {
                const select = $(`select[name="repartition[${rowId}][exigence_audit][]"]`);
                select.html('<option value="">Sélectionner les exigences</option>');
                
                if (data.success && data.exigences.length > 0) {
                    $.each(data.exigences, function(index, exigence) {
                        select.append(`<option value="${exigence.exigence_audit}">${exigence.exigence_audit}</option>`);
                    });
                } else {
                    select.append('<option value="">Aucune exigence disponible</option>');
                }
                
                select.select2({
                    placeholder: "Sélectionner les exigences",
                    allowClear: true,
                    width: '100%'
                });
            },
            error: function() {
                const select = $(`select[name="repartition[${rowId}][exigence_audit][]"]`);
                select.html('<option value="">Erreur de chargement</option>');
            }
        });
    }

    // Supprimer une ligne de répartition
    function removeRepartitionRow(rowId) {
        $(`#repartitionRow${rowId}`).remove();
    }

    // Ouvrir le modal pour ajouter des exigences
    function openExigenceModal(rowId) {
        currentRowId = rowId;
        $('#addExigenceForm')[0].reset();
        $('#exigencesBody').html(`
            <tr>
                <td>
                    <input type="text" name="sous_chapitre[]" class="form-control" placeholder="Ex: 4.1, 5.1.1, 6.2.2, etc." required>
                </td>
                <td>
                    <textarea name="titre_exigence[]" class="form-control" rows="2" placeholder="Saisissez le titre de l'exigence..." required></textarea>
                </td>
                <td>
                    <button type="button" class="btn btn-danger btn-sm remove-exigence-row" disabled>
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `);
        $('#exigenceModal').modal('show');
    }

    // Sauvegarder les nouvelles exigences
    function saveExigences() {
        const formData = new FormData(document.getElementById('addExigenceForm'));
        
        // Valider le formulaire
        const chapitre = formData.get('chapitre');
        const sousChapitres = formData.getAll('sous_chapitre[]');
        const titres = formData.getAll('titre_exigence[]');
        
        if (!chapitre || sousChapitres.some(s => !s) || titres.some(t => !t)) {
            Swal.fire('Erreur', 'Veuillez remplir tous les champs obligatoires', 'error');
            return;
        }
        
        $.ajax({
            url: 'create_exigence_iso.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    // Recharger les exigences pour la ligne courante
                    loadExigencesForRow(currentRowId);
                    
                    $('#exigenceModal').modal('hide');
                    Swal.fire({
                        title: 'Succès !',
                        text: response.message,
                        icon: 'success',
                        confirmButtonColor: '#03224c'
                    });
                } else {
                    Swal.fire('Erreur', response.message, 'error');
                }
            },
            error: function(xhr, status, error) {
                Swal.fire('Erreur', 'Une erreur est survenue: ' + error, 'error');
            }
        });
    }

    // Charger les détails d'un plan
    function loadPlanDetails(planId) {
        $('#planDetailsContent').html('<div class="text-center"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Chargement des détails...</div>');
        $('#planDetailsModal').modal('show');
        
        $.ajax({
            url: 'fetch_plan_details_complet.php',
            type: 'GET',
            data: { idplan_audit_interne: planId },
            dataType: 'json',
            success: function(data) {
                if (data.success) {
                    // Construire le HTML des détails
                    let detailsHtml = `
                        <div class="container-fluid">
                            <div class="row">
                                <div class="col-md-12">
                                    <h6><i class="fas fa-info-circle mr-2"></i>Informations Générales</h6>
                                    <div class="details-row">
                                        <span class="details-label">N° Notification:</span>
                                        <span class="details-value">
                                            ${data.numero_notif || ''} ${data.annee_notif || ''}
                                        </span>
                                    </div>

                                    <div class="details-row">
                                        <span class="details-label">Date Notification:</span>
                                        <span class="details-value">${data.date_notif || 'N/A'}</span>
                                    </div>
                                    <div class="details-row">
                                        <span class="details-label">Période d'Audit:</span>
                                        <span class="details-value">${data.date_periode_debut || 'N/A'} au ${data.date_periode_fin || 'N/A'}</span>
                                    </div>
                                    <div class="details-row">
                                        <span class="details-label">Objectif de l'Audit:</span>
                                        <span class="details-value">${data.objectif_audit || 'N/A'}</span>
                                    </div>
                                    <div class="details-row">
                                        <span class="details-label">Année Programme:</span>
                                        <span class="details-value">${data.annee || 'N/A'}</span>
                                    </div>
                                    <div class="details-row">
                                        <span class="details-label">Critères d'Audit:</span>
                                        <span class="details-value">${data.criteres_audit || 'N/A'}</span>
                                    </div>
                                    <div class="details-row">
                                        <span class="details-label">Type d'Audit:</span>
                                        <span class="details-value">${data.type_audits || 'N/A'}</span>
                                    </div>
                                    
                                    <h6 class="mt-4"><i class="fas fa-bullseye mr-2"></i>Périmètres d'Audit</h6>
                                    <div class="details-row">
                                        <span class="details-label">Types de Périmètres:</span>
                                        <span class="details-value">`;
                    
                    // Ajouter les périmètres
                    let perimetres = [];
                    if (data.perimetre_audit_serv) perimetres.push('Service');
                    if (data.perimetre_audit_proces) perimetres.push('Processus');
                    if (data.perimetre_audit_activ) perimetres.push('Activité');
                    if (data.perimetre_audit_site) perimetres.push('Site');
                    
                    if (perimetres.length > 0) {
                        detailsHtml += perimetres.map(p => `<span class="badge badge-perimetre">${p}</span>`).join(' ');
                    } else {
                        detailsHtml += 'Aucun';
                    }
                    
                    detailsHtml += `</span></div>`;
                    
                    // Détails spécifiques des périmètres
                    if (data.preciser_service) {
                        detailsHtml += `
                            <div class="details-row">
                                <span class="details-label">Service précisé:</span>
                                <span class="details-value">${data.preciser_service}</span>
                            </div>`;
                    }
                    
                    if (data.precise_processus) {
                        detailsHtml += `
                            <div class="details-row">
                                <span class="details-label">Processus précisés:</span>
                                <span class="details-value">${data.precise_processus}</span>
                            </div>`;
                    }
                    
                    if (data.precise_activite) {
                        detailsHtml += `
                            <div class="details-row">
                                <span class="details-label">Activité précisée:</span>
                                <span class="details-value">${data.precise_activite}</span>
                            </div>`;
                    }
                    
                    if (data.precise_site) {
                        detailsHtml += `
                            <div class="details-row">
                                <span class="details-label">Site précisé:</span>
                                <span class="details-value">${data.precise_site}</span>
                            </div>`;
                    }
                    
                    // Répartition des audits
                    if (data.repartition && data.repartition.length > 0) {
                        detailsHtml += `
                            <h6 class="mt-4"><i class="fas fa-table mr-2"></i>Répartition des Audits</h6>
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm table-details">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Heure Début</th>
                                            <th>Heure Fin</th>
                                            <th>Processus</th>
                                            <th>Exigences</th>
                                            <th>Auditeurs</th>
                                        </tr>
                                    </thead>
                                    <tbody>`;
                        
                        data.repartition.forEach(function(rep) {
                            detailsHtml += `
                                <tr>
                                    <td>${rep.date || 'N/A'}</td>
                                    <td>${rep.heure_debut || 'N/A'}</td>
                                    <td>${rep.heure_fin || 'N/A'}</td>
                                    <td>${rep.processus || 'N/A'}</td>
                                    <td>${rep.exigence_audit ? rep.exigence_audit.split(',').map(e => `<div>${e.trim()}</div>`).join('') : 'N/A'}</td>
                                    <td>${rep.auditeur ? rep.auditeur.split(',').map(a => `<div>${a.trim()}</div>`).join('') : 'N/A'}</td>
                                </tr>`;
                        });
                        
                        detailsHtml += `</tbody></table></div>`;
                    }
                    
                    // Informations de saisie
                    detailsHtml += `
                        <h6 class="mt-4"><i class="fas fa-user-circle mr-2"></i>Informations de Saisie</h6>
                        <div class="details-row">
                            <span class="details-label">Saisi par:</span>
                            <span class="details-value">${data.nomag || 'N/A'} ${data.prenag || ''}</span>
                        </div>
                        <div class="details-row">
                            <span class="details-label">Date de saisie:</span>
                            <span class="details-value">${data.datesaizi || 'N/A'}</span>
                        </div>
                    </div>
                </div>
            </div>`;
                    
                    $('#planDetailsContent').html(detailsHtml);
                } else {
                    $('#planDetailsContent').html('<div class="alert alert-warning text-center">Aucune donnée trouvée pour ce plan.</div>');
                }
            },
            error: function(xhr, status, error) {
                $('#planDetailsContent').html('<div class="alert alert-danger text-center">Erreur lors du chargement des détails: ' + error + '</div>');
            }
        });
    }

    // Supprimer un plan
    function deletePlan(planId) {
        Swal.fire({
            title: 'Êtes-vous sûr?',
            text: "Cette action est irréversible! Le plan d'audit sera définitivement supprimé.",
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
                    url: 'delete_plan_audit.php',
                    type: 'POST',
                    data: {
                        idplan_audit_interne: planId,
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
    }
</script>