<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile  = isset($_SESSION['profil'])    ? $_SESSION['profil']    : '';
$codeserv     = isset($_SESSION['codeserv'])  ? $_SESSION['codeserv']  : '';
$numat        = isset($_SESSION['numat'])     ? $_SESSION['numat']     : '';
$codedirec    = isset($_SESSION['codedirec']) ? $_SESSION['codedirec'] : '';

// Niveaux d'accès :
//  Admin           : profil=Administrateur OU codeserv=8 → tout voir + modifier
//  Consultant      : profil=Consultant → tous les donnees de SA DIRECTION (codedirec)
//  Utilisateur_Power : profil=Utilisateur_Power → uniquement son service (codeserv)
//  Autres          : idem codeserv
$isAdmin       = ($userProfile === 'Administrateur' || $codeserv == 8);
$isConsultant  = ($userProfile === 'Consultant');

// Récupérer les listes déroulantes
$services = $pdo->query("SELECT service_anac.codeserv, service_anac.libserv, service_anac.abrevserv, direction_anac.codedirec, direction_anac.libdirec
                        FROM service_anac
                        LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
                        WHERE service_anac.codeserv!=1
                        ORDER BY libserv ASC")->fetchAll(PDO::FETCH_ASSOC);
$domaines = $pdo->query("SELECT iddomaine, nomdomaine, libel_domaine FROM domaine ORDER BY nomdomaine ASC")->fetchAll(PDO::FETCH_ASSOC);
$processus = $pdo->query("SELECT idprocessus, nomprocessus, codeprocessus, piloteprocessus FROM processus_smq ORDER BY nomprocessus")->fetchAll(PDO::FETCH_ASSOC);
$natures = $pdo->query("SELECT idnaturedoc, naturedoc, docnature FROM nature_document_smq ORDER BY naturedoc")->fetchAll(PDO::FETCH_ASSOC);
$personnel = $pdo->query("SELECT numat, nomag, prenag FROM personnel_anac ORDER BY nomag, prenag")->fetchAll(PDO::FETCH_ASSOC);
$directions = $pdo->query("SELECT codedirec, libdirec FROM direction_anac ORDER BY libdirec")->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les filtres
$filterOrigine = isset($_GET['filterOrigine']) ? $_GET['filterOrigine'] : '';
$filterDomaine = isset($_GET['filterDomaine']) ? $_GET['filterDomaine'] : '';
$filterProcessus = isset($_GET['filterProcessus']) ? $_GET['filterProcessus'] : '';
$filterNature = isset($_GET['filterNature']) ? $_GET['filterNature'] : '';
$filterUtilisation = isset($_GET['filterUtilisation']) ? $_GET['filterUtilisation'] : '';
$filterActionMenee = isset($_GET['filterActionMenee']) ? $_GET['filterActionMenee'] : '';

// Pagination
$results_per_page = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $results_per_page;

// Requête SQL avec filtrage et permissions
$sql = "SELECT
            maitrise_doc_smq.idmaitrisedoc,
            service_anac.libserv AS origine,
            maitrise_doc_smq.libelle_doc,
            domaine.nomdomaine,
            domaine.libel_domaine,
            processus_smq.nomprocessus,
            processus_smq.codeprocessus,
            nature_document_smq.naturedoc,
            maitrise_doc_smq.utilisation,
           CONCAT(service_anac.abrevserv, '-', domaine.nomdomaine, '-', processus_smq.codeprocessus, '-', nature_document_smq.docnature, '-', maitrise_doc_smq.utilisation, '-', maitrise_doc_smq.numero_doc) AS numero_doc,
            DATE_FORMAT(maitrise_doc_smq.date_revision, '%d/%m/%Y') AS date_revision,
            DATE_FORMAT(maitrise_doc_smq.date_creation, '%d/%m/%Y') AS date_creation,
            maitrise_doc_smq.action_mene,
            maitrise_doc_smq.ancien_code,
            personnel_anac.nomag,
            personnel_anac.prenag,
            maitrise_doc_smq.datesaizi,
            maitrise_doc_smq.joindre_doc_codifie,
            maitrise_doc_smq.codeserv,
            maitrise_doc_smq.numat,
           
    DATEDIFF(CURDATE(), STR_TO_DATE(maitrise_doc_smq.date_creation, '%d/%m/%Y')) 
    AS delai_creation

   


        FROM maitrise_doc_smq

        LEFT JOIN processus_smq ON processus_smq.idprocessus = maitrise_doc_smq.idprocessus
        LEFT JOIN service_anac ON service_anac.codeserv = maitrise_doc_smq.codeserv
        LEFT JOIN nature_document_smq ON nature_document_smq.idnaturedoc = maitrise_doc_smq.idnaturedoc
        LEFT JOIN domaine ON domaine.iddomaine = maitrise_doc_smq.iddomaine
        LEFT JOIN personnel_anac ON personnel_anac.numat = maitrise_doc_smq.numat
        LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
        WHERE 1=1";

// Appliquer les filtres de permissions selon le profil
// Consultant ET Utilisateur_Power : voient tous les docs de leur DIRECTION
// Admin : tout voir
// Autres (Utilisateur standard) : uniquement leur service
$isDirectionView = ($isConsultant || $userProfile === 'Utilisateur_Power');
if ($isAdmin) {
    // Pas de restriction — voit tout
} elseif ($isDirectionView) {
    // Consultant / Utilisateur_Power : tous les docs de la direction
    $sql .= " AND direction_anac.codedirec = :usercodedirec";
} else {
    // Utilisateur standard : uniquement son service
    $sql .= " AND maitrise_doc_smq.codeserv = :usercodeserv";
}
// Appliquer les filtres de recherche
if (!empty($filterOrigine)) {
    $sql .= " AND maitrise_doc_smq.codeserv = :filterOrigine";
}
if (!empty($filterDomaine)) {
    $sql .= " AND maitrise_doc_smq.iddomaine = :filterDomaine";
}
if (!empty($filterProcessus)) {
    $sql .= " AND maitrise_doc_smq.idprocessus = :filterProcessus";
}
if (!empty($filterNature)) {
    $sql .= " AND maitrise_doc_smq.idnaturedoc = :filterNature";
}
if (!empty($filterUtilisation)) {
    $sql .= " AND maitrise_doc_smq.utilisation = :filterUtilisation";
}
if (!empty($filterActionMenee)) {
    $sql .= " AND maitrise_doc_smq.action_mene = :filterActionMenee";
}
$sql .= " ORDER BY maitrise_doc_smq.idmaitrisedoc DESC LIMIT $offset, $results_per_page";

$stmt = $pdo->prepare($sql);
// Bind des paramètres de permissions
if (!$isAdmin) {
    if ($isDirectionView) {
        $stmt->bindValue(':usercodedirec', $codedirec, PDO::PARAM_STR);
    } else {
        $stmt->bindValue(':usercodeserv', $codeserv, PDO::PARAM_INT);
    }
}
// Bind des paramètres de filtres
if (!empty($filterOrigine)) {
    $stmt->bindValue(':filterOrigine', $filterOrigine, PDO::PARAM_INT);
}
if (!empty($filterDomaine)) {
    $stmt->bindValue(':filterDomaine', $filterDomaine, PDO::PARAM_INT);
}
if (!empty($filterProcessus)) {
    $stmt->bindValue(':filterProcessus', $filterProcessus, PDO::PARAM_INT);
}
if (!empty($filterNature)) {
    $stmt->bindValue(':filterNature', $filterNature, PDO::PARAM_INT);
}
if (!empty($filterUtilisation)) {
    $stmt->bindValue(':filterUtilisation', $filterUtilisation, PDO::PARAM_STR);
}
if (!empty($filterActionMenee)) {
    $stmt->bindValue(':filterActionMenee', $filterActionMenee, PDO::PARAM_STR);
}
$stmt->execute();
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$count_sql = "SELECT COUNT(*) as total FROM maitrise_doc_smq LEFT JOIN service_anac sa_cnt ON sa_cnt.codeserv=maitrise_doc_smq.codeserv LEFT JOIN direction_anac da_cnt ON da_cnt.codedirec=sa_cnt.codedirec WHERE 1=1";
$count_params = [];
if (!$isAdmin) {
    if ($isDirectionView) {
        $count_sql .= " AND da_cnt.codedirec = ?";
        $count_params[] = $codedirec;
    } else {
        $count_sql .= " AND maitrise_doc_smq.codeserv = ?";
        $count_params[] = $codeserv;
    }
}
if (!empty($filterOrigine)) {
    $count_sql .= " AND codeserv = ?";
    $count_params[] = $filterOrigine;
}
if (!empty($filterDomaine)) {
    $count_sql .= " AND iddomaine = ?";
    $count_params[] = $filterDomaine;
}
if (!empty($filterProcessus)) {
    $count_sql .= " AND idprocessus = ?";
    $count_params[] = $filterProcessus;
}
if (!empty($filterNature)) {
    $count_sql .= " AND idnaturedoc = ?";
    $count_params[] = $filterNature;
}
if (!empty($filterUtilisation)) {
    $count_sql .= " AND utilisation = ?";
    $count_params[] = $filterUtilisation;
}
if (!empty($filterActionMenee)) {
    $count_sql .= " AND action_mene = ?";
    $count_params[] = $filterActionMenee;
}
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($count_params);
$total_documents = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_documents / $results_per_page);

// Statistiques par action menée
$count_crees_sql = "SELECT COUNT(*) as crees FROM maitrise_doc_smq WHERE action_mene = 'CREER'";
$count_reviser_sql = "SELECT COUNT(*) as reviser FROM maitrise_doc_smq WHERE action_mene = 'REVISER'";
$count_codifier_sql = "SELECT COUNT(*) as codifier FROM maitrise_doc_smq WHERE action_mene = 'CODIFIER'";
$count_maitrise_sql = "SELECT COUNT(*) as maitrise FROM maitrise_doc_smq WHERE action_mene = 'DOCUMENT_MAITRISE'";
$count_params_stats = [];
if (!$isAdmin) {
    $count_crees_sql .= " AND codeserv = ?";
    $count_reviser_sql .= " AND codeserv = ?";
    $count_codifier_sql .= " AND codeserv = ?";
    $count_maitrise_sql .= " AND codeserv = ?";
    $count_params_stats[] = $codeserv;
}
if (!empty($filterOrigine) || !empty($filterDomaine) || !empty($filterProcessus) || !empty($filterNature) || !empty($filterUtilisation) || !empty($filterActionMenee)) {
    $conditions = [];
    if (!empty($filterOrigine)) {
        $conditions[] = "codeserv = ?";
        $count_params_stats[] = $filterOrigine;
    }
    if (!empty($filterDomaine)) {
        $conditions[] = "iddomaine = ?";
        $count_params_stats[] = $filterDomaine;
    }
    if (!empty($filterProcessus)) {
        $conditions[] = "idprocessus = ?";
        $count_params_stats[] = $filterProcessus;
    }
    if (!empty($filterNature)) {
        $conditions[] = "idnaturedoc = ?";
        $count_params_stats[] = $filterNature;
    }
    if (!empty($filterUtilisation)) {
        $conditions[] = "utilisation = ?";
        $count_params_stats[] = $filterUtilisation;
    }
    if (!empty($filterActionMenee)) {
        $conditions[] = "action_mene = ?";
        $count_params_stats[] = $filterActionMenee;
    }
    if (!empty($conditions)) {
        $count_crees_sql .= " AND " . implode(" AND ", $conditions);
        $count_reviser_sql .= " AND " . implode(" AND ", $conditions);
        $count_codifier_sql .= " AND " . implode(" AND ", $conditions);
        $count_maitrise_sql .= " AND " . implode(" AND ", $conditions);
    }
}
$count_crees_stmt = $pdo->prepare($count_crees_sql);
$count_reviser_stmt = $pdo->prepare($count_reviser_sql);
$count_codifier_stmt = $pdo->prepare($count_codifier_sql);
$count_maitrise_stmt = $pdo->prepare($count_maitrise_sql);
$count_crees_stmt->execute($count_params_stats);
$count_reviser_stmt->execute($count_params_stats);
$count_codifier_stmt->execute($count_params_stats);
$count_maitrise_stmt->execute($count_params_stats);
$total_crees = $count_crees_stmt->fetch(PDO::FETCH_ASSOC)['crees'];
$total_reviser = $count_reviser_stmt->fetch(PDO::FETCH_ASSOC)['reviser'];
$total_codifier = $count_codifier_stmt->fetch(PDO::FETCH_ASSOC)['codifier'];
$total_maitrise = $count_maitrise_stmt->fetch(PDO::FETCH_ASSOC)['maitrise'];

function buildQueryString() {
    $queryString = '';
    $filters = ['filterOrigine', 'filterDomaine', 'filterProcessus', 'filterNature', 'filterUtilisation', 'filterActionMenee'];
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
    .input-group-addon {
        cursor: pointer;
    }
    .btn-add {
        background-color: #28a745;
        color: white;
        border: none;
        padding: 8px 12px;
        border-radius: 0 4px 4px 0;
    }
    .btn-add:hover {
        background-color: #218838;
        color: white;
    }
    .select2-container {
        width: 100% !important;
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
    .pdf-preview {
        max-width: 100%;
        height: 400px;
        border: 1px solid #ddd;
        border-radius: 4px;
    }
    .input-group-edit {
        display: flex;
    }
    .input-group-edit select {
        flex: 1;
        border-right: none;
        border-top-right-radius: 0;
        border-bottom-right-radius: 0;
    }
    .input-group-edit .btn-add-edit {
        border-top-left-radius: 0;
        border-bottom-left-radius: 0;
        background-color: #28a745;
        color: white;
        border: 1px solid #28a745;
    }
    .input-group-edit .btn-add-edit:hover {
        background-color: #218838;
        border-color: #1e7e34;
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
    .document-detail-section {
        margin-bottom: 20px;
        padding: 15px;
        border: 1px solid #e3e3e3;
        border-radius: 5px;
        background-color: #f9f9f9;
    }
    .document-detail-section h5 {
        color: #03224c;
        border-bottom: 2px solid #03224c;
        padding-bottom: 8px;
        margin-bottom: 15px;
    }
    .form-group {
        margin-bottom: 1.5rem;
    }
    .form-row-spaced {
        margin-bottom: 2rem;
        padding-bottom: 1rem;
        border-bottom: 1px solid #e9ecef;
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
    .form-section-title {
        font-size: 1.1rem;
        font-weight: 600;
        color: #03224c;
        margin-bottom: 1rem;
        padding-bottom: 0.5rem;
        border-bottom: 2px solid #03224c;
    }
    .readonly-field {
        background-color: #f8f9fa;
        border: 1px solid #ced4da;
        color: #6c757d;
    }
    .btn-generate {
        background-color: #17a2b8;
        color: white;
        border: none;
        padding: 8px 15px;
        border-radius: 4px;
        margin-top: 8px;
    }
    .btn-generate:hover {
        background-color: #138496;
        color: white;
    }
    .action-buttons {
        display: flex;
        gap: 5px;
        justify-content: center;
        flex-wrap: wrap;
    }
    /* Nouveaux styles pour la disposition en colonnes */
    .form-columns-container {
        display: flex;
        flex-wrap: wrap;
        gap: 20px;
        margin-bottom: 20px;
    }
    .form-column {
        flex: 1;
        min-width: 300px;
        background: #f8f9fa;
        padding: 20px;
        border-radius: 8px;
        border: 1px solid #dee2e6;
    }
    .form-column h5 {
        color: #03224c;
        border-bottom: 2px solid #03224c;
        padding-bottom: 10px;
        margin-bottom: 20px;
        font-size: 1.1rem;
        font-weight: bold;
    }
    /* Styles pour les badges d'action avec couleurs */
    .badge-action {
        font-size: 0.85rem;
        padding: 6px 12px;
        border-radius: 20px;
        font-weight: bold;
    }
    .badge-document-maitrise {
        background-color: #28a745;
        color: white;
    }
    .badge-creer {
        background-color: #dc3545;
        color: white;
    }
    .badge-reviser {
        background-color: #ffc107;
        color: #212529;
    }
    .badge-codifier {
        background-color: #17a2b8;
        color: white;
    }
    /* Styles pour les badges d'utilisation */
    .badge-utilisation {
        font-size: 0.85rem;
        padding: 6px 12px;
        border-radius: 20px;
        font-weight: bold;
    }
    .badge-utilisation-externe {
        background-color: #6f42c1;
        color: white;
    }
    .badge-utilisation-interne {
        background-color: #fd7e14;
        color: white;
    }
    .badge-utilisation-mixte {
        background-color: #20c997;
        color: white;
    }
    /* Mise en évidence du nombre total de documents */
    .total-documents-highlight {
        color:YELLOW;
        font-weight: bold;
        font-size: 1.2rem;
    }


    /* Style pour la cellule de délai dépassé */
.delai-depasse {
    background-color: #f8d7da; /* Rouge clair pour attirer l'attention */
    color: #721c24; /* Couleur du texte rouge foncé */
    font-weight: bold;
    padding: 10px;
    border-radius: 5px;
    text-align: center;
    font-size: 14px;
    border: 1px solid #f5c6cb; /* Bordure rouge clair */
}

/* Style pour le nombre de jours dépassés */
.nombre-delai {
    color: #c82333; /* Rouge vif pour mettre en valeur le nombre */
    font-size: 16px;
    font-weight: bold;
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
                            <strong>Gestion des Documents</strong>
                        </font>
                    </h1>
                </div>
                <div class="col-sm-4 text-right">
                    <!-- Extraction Excel -->
                    <a target="_blank"
                       title="Extraction du Tableau des Documents Maîtrisés au format Excel"
                       onclick="return confirm('Êtes-vous sûr de vouloir extraire tous les documents maîtrisés au format Excel ?');"
                       class="btn btn-outline-success extraction-btn"
                       href="extraction_documents.php">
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
                            <h3 class="card-title">Gérer la liste des documents</h3>
                            <button onclick="toggleDocumentForm()" class="btn btn-success" id="toggleForm">
                                <i class="fas fa-plus"></i> Ajouter un document
                            </button>
                        </div>
                    </div>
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
                        <div class="statistics-number"><?php echo $total_documents; ?></div>
                        <div class="statistics-label">Liste des Documents</div>
                        <small>Total selon les filtres appliqués</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="statistics-card" style="background: linear-gradient(135deg, #dc3545, #c82333);">
                        <div class="statistics-number"><?php echo $total_crees; ?></div>
                        <div class="statistics-label">Documents à Créer</div>
                        <small>Action: CREER</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="statistics-card" style="background: linear-gradient(135deg, #ffc107, #ffb300);">
                        <div class="statistics-number"><?php echo $total_reviser; ?></div>
                        <div class="statistics-label">Documents à Réviser</div>
                        <small>Action: REVISER</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="statistics-card" style="background: linear-gradient(135deg, #17a2b8, #138496);">
                        <div class="statistics-number"><?php echo $total_codifier; ?></div>
                        <div class="statistics-label">Documents à Codifier</div>
                        <small>Action: CODIFIER</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="statistics-card" style="background: linear-gradient(135deg, #28a745, #2ecc71);">
                        <div class="statistics-number"><?php echo $total_maitrise; ?></div>
                        <div class="statistics-label">Documents Maîtrisés</div>
                        <small>Action: DOCUMENT_MAITRISE</small>
                    </div>
                </div>
            </div>
        </div>
    </section><br/>
    <!-- Formulaire d'ajout de document -->
    <section class="content form-section" id="documentFormSection" style="display: none;">
        <div class="container-fluid">
            <div class="card card-default card-form-section">
                <div class="card-header">
                    <h3 class="card-title mb-0"><i class="fas fa-file-alt mr-2"></i>Formulaire d'Ajout de Document</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="create_document_maitrise.php" enctype="multipart/form-data" id="documentForm">
                        <input type="hidden" name="numat" value="<?php echo $numat; ?>">
                        <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s'); ?>">
                        <!-- DISPOSITION EN 3 COLONNES -->
                        <div class="form-columns-container">
                            <!-- Colonne 1: Informations de Base -->
                            <div class="form-column">
                                <h5><i class="fas fa-info-circle mr-2"></i>Informations de Base</h5>
                                <!-- Entité avec bouton + -->
                                <div class="form-group">
                                    <label>Entité/Origine:<i style="color:red;font-weight:bold">*</i></label>
                                    <div class="input-group">
                                        <select name="codeserv" id="selectService" class="form-control select2-search" required>
                                            <option value="">Sélectionner une entité</option>
                                            <?php foreach ($services as $service): ?>
                                                <option value="<?php echo htmlspecialchars($service['codeserv']); ?>"
                                                        data-codedirec="<?php echo htmlspecialchars($service['codedirec']); ?>"
                                                        data-libdirec="<?php echo htmlspecialchars($service['libdirec']); ?>"
                                                        data-abrevserv="<?php echo htmlspecialchars($service['abrevserv']); ?>">
                                                    <?php echo htmlspecialchars($service['libserv']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="input-group-append">
                                            <button type="button" class="btn btn-add" data-target="#modalService" title="Ajouter une nouvelle entité">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label>Direction:</label>
                                    <input type="text" id="inputDirection" class="form-control readonly-field" readonly>
                                </div>
                                <div class="form-group">
                                    <label>Code Entité:</label>
                                    <input type="text" id="inputCodeEntite" class="form-control readonly-field" readonly>
                                </div>
                                <!-- Nature du Document avec bouton + -->
                                <div class="form-group">
                                    <label>Nature du Document:<i style="color:red;font-weight:bold">*</i></label>
                                    <div class="input-group">
                                        <select name="idnaturedoc" id="selectNature" class="form-control select2-search" required>
                                            <option value="">Sélectionner une nature</option>
                                            <?php foreach ($natures as $nature): ?>
                                                <option value="<?php echo htmlspecialchars($nature['idnaturedoc']); ?>"
                                                        data-docnature="<?php echo htmlspecialchars($nature['docnature']); ?>">
                                                    <?php echo htmlspecialchars($nature['naturedoc']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="input-group-append">
                                            <button type="button" class="btn btn-add" data-target="#modalNature" title="Ajouter une nouvelle nature de document">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label>Code Nature:</label>
                                    <input type="text" id="inputCodeNature" class="form-control readonly-field" readonly>
                                </div>
                                <div class="form-group">
                                    <label>Utilisation:</label>
                                    <div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="utilisation" id="utilisationExterne" value="E" required>
                                            <label class="form-check-label" for="utilisationExterne">Externe</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="utilisation" id="utilisationInterne" value="I">
                                            <label class="form-check-label" for="utilisationInterne">Interne</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="utilisation" id="utilisationMixte" value="M">
                                            <label class="form-check-label" for="utilisationMixte">Mixte(Interne et Externe)</label>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label>Numéro du Document:<i style="color:red;font-weight:bold">*</i></label>
                                    <div class="input-group">
                                        <input type="text" id="inputNumeroDoc" name="numero_doc" class="form-control readonly-field" readonly>
                                    </div>
                                    <small class="form-text text-muted">Généré automatiquement</small>
                                </div>
                                <div class="form-group">
                                    <label>Libellé du Document:<i style="color:red;font-weight:bold">*</i></label>
                                    <textarea name="libelle_doc" class="form-control" rows="3" required placeholder="Saisir le libellé du document"></textarea>
                                </div>
                            </div>
                            <!-- Colonne 2: Domaines et Processus -->
                            <div class="form-column">
                                <h5><i class="fas fa-sitemap mr-2"></i>Domaines et Processus</h5>
                                <!-- Domaine avec bouton + -->
                                <div class="form-group">
                                    <label>Domaine:<i style="color:red;font-weight:bold">*</i></label>
                                    <div class="input-group">
                                        <select name="iddomaine" id="selectDomaine" class="form-control select2-search" required>
                                            <option value="">Sélectionner un domaine</option>
                                            <?php foreach ($domaines as $domaine): ?>
                                                <option value="<?php echo htmlspecialchars($domaine['iddomaine']); ?>"
                                                        data-libel-domaine="<?php echo htmlspecialchars($domaine['libel_domaine']); ?>">
                                                    <?php echo htmlspecialchars($domaine['nomdomaine']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="input-group-append">
                                            <button type="button" class="btn btn-add" data-target="#modalDomaine" title="Ajouter un nouveau domaine">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label>Libellé Domaine:</label>
                                    <input type="text" id="inputLibelDomaine" class="form-control readonly-field" readonly>
                                </div>
                                <!-- Processus avec bouton + -->
                                <div class="form-group">
                                    <label>Processus:</label>
                                    <div class="input-group">
                                        <select name="idprocessus" id="selectProcessus" class="form-control select2-search">
                                            <option value="">Sélectionner un processus</option>
                                            <?php foreach ($processus as $proc): ?>
                                                <option value="<?php echo htmlspecialchars($proc['idprocessus']); ?>"
                                                        data-codeprocessus="<?php echo htmlspecialchars($proc['codeprocessus']); ?>"
                                                        data-piloteprocessus="<?php echo htmlspecialchars($proc['piloteprocessus']); ?>">
                                                    <?php echo htmlspecialchars($proc['nomprocessus']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="input-group-append">
                                            <button type="button" class="btn btn-add" data-target="#modalProcessus" title="Ajouter un nouveau processus">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label>Code Processus:</label>
                                    <input type="text" id="inputCodeProcessus" class="form-control readonly-field" readonly>
                                </div>
                                <div class="form-group">
                                    <label>Pilote Processus: </label>
                                    <input type="text" id="inputPiloteProcessus" class="form-control readonly-field" readonly>
                                </div>
                            </div>
                            <!-- Colonne 3: Dates et Actions -->
                            <div class="form-column">
                                <h5><i class="fas fa-calendar-alt mr-2"></i>Dates et Actions</h5>
                                <div class="form-group">
            <label>Date de Création:<i style="color:red;font-weight:bold">*</i></label>
        
    <input type="date" name="date_creation" class="form-control" required id="date_creation">
        <script>
            // Obtenir la date du jour au format YYYY-MM-DD
            var today = new Date();
            var dd = String(today.getDate()).padStart(2, '0');
            var mm = String(today.getMonth() + 1).padStart(2, '0'); // Les mois commencent à 0
            var yyyy = today.getFullYear();
            today = yyyy + '-' + mm + '-' + dd; // Format de la date : YYYY-MM-DD

            // Affecter la date minimale (empêcher de revenir en arrière)
            document.getElementById("date_creation").setAttribute("min", today);
        </script>

                                </div>
                                <div class="form-group">
                                    <label>Version:<i style="color:red;font-weight:bold">*</i></label>
                                    <input type="text" name="version" class="form-control" placeholder="Ex: 1.0" required>
                                </div>
                                <div class="form-group">
                                    <label>Date de Révision:</label>
                                    <input type="date" name="date_revision" class="form-control">
                                </div>
                                <div class="form-group">
                                    <label>Action Menée:<i style="color:red;font-weight:bold">*</i></label>
                                    <div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="action_mene" id="actionCreer" value="CREER" required>
                                            <label class="form-check-label" for="actionCreer">CREER</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="action_mene" id="actionReviser" value="REVISER">
                                            <label class="form-check-label" for="actionReviser">REVISER</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="action_mene" id="actionCodifier" value="CODIFIER">
                                            <label class="form-check-label" for="actionCodifier">CODIFIER</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="action_mene" id="actionMaitrise" value="DOCUMENT_MAITRISE">
                                            <label class="form-check-label" for="actionMaitrise">DOCUMENT MAITRISE</label>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group" id="joindreDocGroup" style="display: none;">
                                    <label>Joindre le Document Codifié/Maîtrisé:</label>
                                    <input type="file" name="joindre_doc_codifie" class="form-control" accept=".pdf,.doc,.docx">
                                    <small class="form-text text-muted">Formats acceptés: PDF, DOC, DOCX</small>
                                </div>
                                <div class="form-group">
                                    <label>Ancien Code:</label>
                                    <input type="text" name="ancien_code" class="form-control" placeholder="Ancien code si révision">
                                </div>
                            </div>
                        </div>
                        <div class="form-group text-right mt-4">
                            <button type="button" onclick="toggleDocumentForm()" class="btn btn-secondary mr-2">
                                <i class="fas fa-times"></i> Annuler
                            </button>
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-save"></i> Enregistrer le Document
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>
    <!-- Filtres -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">Filtres de Recherche</h3>
                </div>
                <div class="card-body">
                    <form method="GET" action="maitrise_liste_document.php">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="filterOrigine">Origine/Entité:</label>
                                    <select id="filterOrigine" name="filterOrigine" class="form-control select2">
                                        <option value="">Toutes les origines</option>
                                        <?php foreach ($services as $service): ?>
                                            <option value="<?php echo htmlspecialchars($service['codeserv']); ?>" <?php echo ($filterOrigine === $service['codeserv']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($service['libserv']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="filterDomaine">Domaine:</label>
                                    <select id="filterDomaine" name="filterDomaine" class="form-control select2">
                                        <option value="">Tous les domaines</option>
                                        <?php foreach ($domaines as $domaine): ?>
                                            <option value="<?php echo htmlspecialchars($domaine['iddomaine']); ?>" <?php echo ($filterDomaine === $domaine['iddomaine']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($domaine['nomdomaine']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="filterProcessus">Processus:</label>
                                    <select id="filterProcessus" name="filterProcessus" class="form-control select2">
                                        <option value="">Tous les processus</option>
                                        <?php foreach ($processus as $proc): ?>
                                            <option value="<?php echo htmlspecialchars($proc['idprocessus']); ?>" <?php echo ($filterProcessus === $proc['idprocessus']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($proc['nomprocessus']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="filterNature">Nature:</label>
                                    <select id="filterNature" name="filterNature" class="form-control select2">
                                        <option value="">Toutes les natures</option>
                                        <?php foreach ($natures as $nature): ?>
                                            <option value="<?php echo htmlspecialchars($nature['idnaturedoc']); ?>" <?php echo ($filterNature === $nature['idnaturedoc']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($nature['naturedoc']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="filterUtilisation">Utilisation:</label>
                                    <select id="filterUtilisation" name="filterUtilisation" class="form-control select2">
                                        <option value="">Toutes les utilisations</option>
                                        <option value="E" <?php echo ($filterUtilisation === 'E') ? 'selected' : ''; ?>>Externe</option>
                                        <option value="I" <?php echo ($filterUtilisation === 'I') ? 'selected' : ''; ?>>Interne</option>
                                        <option value="M" <?php echo ($filterUtilisation === 'M') ? 'selected' : ''; ?>>Mixte</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="filterActionMenee">Action Menée:</label>
                                    <select id="filterActionMenee" name="filterActionMenee" class="form-control select2">
                                        <option value="">Toutes les actions</option>
                                        <option value="CREER" <?php echo ($filterActionMenee === 'CREER') ? 'selected' : ''; ?>>CREER</option>
                                        <option value="REVISER" <?php echo ($filterActionMenee === 'REVISER') ? 'selected' : ''; ?>>REVISER</option>
                                        <option value="CODIFIER" <?php echo ($filterActionMenee === 'CODIFIER') ? 'selected' : ''; ?>>CODIFIER</option>
                                        <option value="DOCUMENT_MAITRISE" <?php echo ($filterActionMenee === 'DOCUMENT_MAITRISE') ? 'selected' : ''; ?>>DOCUMENT MAITRISE</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Filtrer</button>
                        <a href="maitrise_liste_document.php" class="btn btn-secondary">Réinitialiser</a>
                    </form>
                </div>
            </div>
        </div>
    </section>
    <!-- Tableau des Documents Maîtrisés -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">Liste des Documents (<span class="total-documents-highlight"><?php echo $total_documents; ?></span> document(s))</h3>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>ID</th>
                                    <th>Origine</th>
                                    <th>Libellé Document</th>
                                    <th>Domaine</th>
                                    <th>Processus</th>
                                    <th>Nature</th>
                                    <th>Utilisation</th>
                                    <th>Code Document</th>
                                    <th>Date Création</th>
                                    <th>Delai Création</th>
                                     <th>Date Revision</th>
                                    <th>Action</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($documents)): ?>
                                    <tr>
                                        <td colspan="11" class="text-center">Aucune donnée trouvée.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($documents as $document):
                                        $canEdit = ($document['action_mene'] !== 'DOCUMENT_MAITRISE') && ($isAdmin || ($document['codeserv'] == $codeserv && $document['numat'] == $numat));
                                        $canDelete = ($document['action_mene'] !== 'DOCUMENT_MAITRISE') && ($isAdmin || $document['codeserv'] == 8);
                                        $isDocumentMaitrise = ($document['action_mene'] === 'DOCUMENT_MAITRISE');
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($document['idmaitrisedoc']); ?></td>
                                            <td><?php echo htmlspecialchars($document['origine']); ?></td>
                                            <td><?php echo htmlspecialchars($document['libelle_doc']); ?></td>
                                            <td><?php echo htmlspecialchars($document['nomdomaine']); ?></td>
                                            <td><?php echo htmlspecialchars($document['nomprocessus']); ?></td>
                                            <td><?php echo htmlspecialchars($document['naturedoc']); ?></td>
                                            <td>
                                                <?php
                                                $utilisationClass = '';
                                                switch($document['utilisation']) {
                                                    case 'E': $utilisationClass = 'badge-utilisation-externe'; break;
                                                    case 'I': $utilisationClass = 'badge-utilisation-interne'; break;
                                                    case 'M': $utilisationClass = 'badge-utilisation-mixte'; break;
                                                    default: $utilisationClass = '';
                                                }
                                                ?>
                                                <span class="badge-utilisation <?php echo $utilisationClass; ?>">
                                                    <?php
                                                    switch($document['utilisation']) {
                                                        case 'E': echo 'Externe'; break;
                                                        case 'I': echo 'Interne'; break;
                                                        case 'M': echo 'Mixte'; break;
                                                        default: echo htmlspecialchars($document['utilisation']);
                                                    }
                                                    ?>
                                                </span>
                                            </td>
                                           <td><span style="color:#0033a0; font-weight:bold;">
                                                <?php echo htmlspecialchars($document['numero_doc']); ?>
                                            </span></td>

                                            <td><?php echo htmlspecialchars($document['date_creation']); ?></td>
                                            <?php
                                                // Récupérer la date de création du document
                                                $date_creation = $document['date_creation'];
                                                // Convertir la date de création en format DateTime
                                                $date_creation = DateTime::createFromFormat('d/m/Y', $date_creation);

                                                // Récupérer la date du jour
                                                $date_aujourdhui = new DateTime();

                                                // Calculer le délai (en jours)
                                                $delai = $date_creation->diff($date_aujourdhui)->days;

                                                // Condition pour vérifier si le délai est dépassé
                                                if ($date_creation < $date_aujourdhui) {
                                                    // Si la date de création est inférieure à la date du jour, le délai est dépassé
                                                    echo "<td class='delai-depasse'>Délai dépassé de <span class='nombre-delai'>$delai</span> jours</td>";
                                                } else {
                                                    // Si la date de création n'est pas dépassée
                                                    echo "<td>" . htmlspecialchars($document['delai_creation']) . "</td>";
                                                }
                                                ?>

                                           <td>
                                                <?php 
                                                    echo ($document['date_revision'] == '00/00/0000' || $document['date_revision'] == '0000-00-00') 
                                                        ? '' 
                                                        : htmlspecialchars($document['date_revision']); 
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                $actionClass = '';
                                                switch($document['action_mene']) {
                                                    case 'DOCUMENT_MAITRISE': $actionClass = 'badge-document-maitrise'; break;
                                                    case 'CREER': $actionClass = 'badge-creer'; break;
                                                    case 'REVISER': $actionClass = 'badge-reviser'; break;
                                                    case 'CODIFIER': $actionClass = 'badge-codifier'; break;
                                                    default: $actionClass = '';
                                                }
                                                ?>
                                                <span class="badge-action <?php echo $actionClass; ?>">
                                                    <?php echo htmlspecialchars($document['action_mene']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button class="btn btn-sm btn-primary btn-action view-details"
                                                            data-id="<?php echo $document['idmaitrisedoc']; ?>"
                                                            title="Voir les détails">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <?php if ($canEdit): ?>
                                                        <button class="btn btn-sm btn-success btn-action edit-document"
                                                                data-id="<?php echo $document['idmaitrisedoc']; ?>"
                                                                title="Modifier">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if ($canDelete): ?>
                                                        <button class="btn btn-sm btn-danger btn-action delete-document"
                                                                data-id="<?php echo $document['idmaitrisedoc']; ?>"
                                                                title="Supprimer">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if (!empty($document['joindre_doc_codifie'])): ?>
                                                        <button class="btn btn-sm btn-info btn-action view-document"
                                                                data-file="<?php echo htmlspecialchars($document['joindre_doc_codifie']); ?>"
                                                                title="Voir le document">
                                                            <i class="fas fa-file-pdf"></i>
                                                        </button>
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
    <!-- Modal pour afficher les détails du document -->
    <div class="modal fade" id="documentDetailsModal" tabindex="-1" role="dialog" aria-labelledby="documentDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color:#03224c;color:white">
                    <h5 class="modal-title" id="documentDetailsModalLabel">Détails Complets du Document</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body" id="documentDetailsContent">
                    <!-- Les détails du document seront affichés ici -->
                </div>
            </div>
        </div>
    </div>
    <!-- Modal pour afficher le document -->
    <div class="modal fade" id="documentModal" tabindex="-1" role="dialog" aria-labelledby="documentModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color:#03224c;color:white">
                    <h5 class="modal-title" id="documentModalLabel">DOCUMENT JOINT</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body text-center">
                    <iframe id="documentViewer" class="pdf-preview" width="100%" height="600px" frameborder="0"></iframe>
                </div>
                <div class="modal-footer">
                    <a id="downloadDocument" class="btn btn-success" download>
                        <i class="fas fa-download"></i> Télécharger
                    </a>
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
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
        function toggleDocumentForm() {
            const formSection = document.getElementById('documentFormSection');
            const toggleBtn = document.getElementById('toggleForm');
            if (formSection.style.display === 'none' || formSection.style.display === '') {
                formSection.style.display = 'block';
                toggleBtn.innerHTML = '<i class="fas fa-minus"></i> Masquer le formulaire';
                // Générer le numéro automatiquement à l'ouverture
                generateNumeroDoc(false);
            } else {
                formSection.style.display = 'none';
                toggleBtn.innerHTML = '<i class="fas fa-plus"></i> Ajouter un document';
            }
        }
        // Initialisation quand la page est chargée
        document.addEventListener('DOMContentLoaded', function() {
            // Initialiser Select2 pour toutes les listes déroulantes
            $('.select2').select2();
            $('.select2-search').select2({
                width: '100%',
                placeholder: "Rechercher...",
                allowClear: true
            });
            // Gestion des boutons d'ajout
            $('.btn-add').click(function() {
                const targetModal = $(this).data('target');
                $(targetModal).modal('show');
            });
            // Gestion automatique des champs liés
            $('#selectService').on('change', function() {
                const selectedOption = $(this).find('option:selected');
                const libdirec = selectedOption.data('libdirec');
                const abrevserv = selectedOption.data('abrevserv');
                $('#inputDirection').val(libdirec || '');
                $('#inputCodeEntite').val(abrevserv || '');
                // Générer le numéro de document
                generateNumeroDoc(false);
            });
            $('#selectDomaine').on('change', function() {
                const selectedOption = $(this).find('option:selected');
                const libelDomaine = selectedOption.data('libel-domaine');
                $('#inputLibelDomaine').val(libelDomaine || '');
            });
            $('#selectProcessus').on('change', function() {
                const selectedOption = $(this).find('option:selected');
                const codeProcessus = selectedOption.data('codeprocessus');
                const piloteProcessus = selectedOption.data('piloteprocessus');
                $('#inputCodeProcessus').val(codeProcessus || '');
                $('#inputPiloteProcessus').val(piloteProcessus || '');
            });
            $('#selectNature').on('change', function() {
                const selectedOption = $(this).find('option:selected');
                const docNature = selectedOption.data('docnature');
                $('#inputCodeNature').val(docNature || '');
                // Générer le numéro de document
                generateNumeroDoc(false);
            });
            // Gestion de l'affichage du champ fichier
            $('input[name="action_mene"]').change(function() {
                if (this.value === 'DOCUMENT_MAITRISE') {
                    $('#joindreDocGroup').show();
                } else {
                    $('#joindreDocGroup').hide();
                }
            });
            // Générer le numéro de document avec appel AJAX
            function generateNumeroDoc(showAlert = false) {
                const serviceId = $('#selectService').val();
                const natureId = $('#selectNature').val();
                const utilisation = $('input[name="utilisation"]:checked').val();
                if (serviceId && natureId && utilisation) {
                    $.ajax({
                        url: 'generate_numero_doc.php',
                        type: 'POST',
                        data: {
                            codeserv: serviceId,
                            idnaturedoc: natureId,
                            utilisation: utilisation
                        },
                        dataType: 'json',
                        success: function(response) {
                            if (response.success) {
                                $('#inputNumeroDoc').val(response.numero_doc);
                                if (showAlert) {
                                    Swal.fire({
                                        icon: 'success',
                                        title: 'Numéro généré',
                                        text: 'Le numéro ' + response.numero_doc + ' a été généré avec succès',
                                        confirmButtonColor: '#03224c',
                                        timer: 2000
                                    });
                                }
                            } else {
                                $('#inputNumeroDoc').val('001');
                                if (showAlert) {
                                    Swal.fire({
                                        icon: 'error',
                                        title: 'Erreur',
                                        text: response.message,
                                        confirmButtonColor: '#03224c'
                                    });
                                }
                            }
                        },
                        error: function() {
                            $('#inputNumeroDoc').val('001');
                            if (showAlert) {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Erreur',
                                    text: 'Erreur lors de la génération du numéro',
                                    confirmButtonColor: '#03224c'
                                });
                            }
                        }
                    });
                } else {
                    $('#inputNumeroDoc').val('');
                }
            }
            $('input[name="utilisation"]').change(function() {
                generateNumeroDoc(false);
            });
            // Script pour gérer l'affichage des détails du document
            $('.view-details').click(function() {
                const docId = $(this).data('id');
                $('#documentDetailsContent').html('<div class="text-center"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Chargement des détails...</div>');
                $('#documentDetailsModal').modal('show');
                $.ajax({
                    url: 'fetch_document_details.php',
                    type: 'GET',
                    data: { idmaitrisedoc: docId },
                    dataType: 'json',
                    success: function(data) {
                        if (data && data.idmaitrisedoc) {
                            $('#documentDetailsContent').html(`
                                <div class="document-detail-section">
                                    <h5>Informations Générales</h5>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p><strong>ID Document:</strong> ${data.idmaitrisedoc || 'N/A'}</p>
                                            <p><strong>Origine:</strong> ${data.origine || 'N/A'}</p>
                                            <p><strong>Libellé Document:</strong> ${data.libelle_doc || 'N/A'}</p>
                                            <p><strong>Domaine:</strong> ${data.nomdomaine || 'N/A'}</p>
                                            <p><strong>Libellé Domaine:</strong> ${data.libel_domaine || 'N/A'}</p>
                                        </div>
                                        <div class="col-md-6">
                                            <p><strong>Processus:</strong> ${data.nomprocessus || 'N/A'}</p>
                                            <p><strong>Code Processus:</strong> ${data.codeprocessus || 'N/A'}</p>
                                            <p><strong>Nature:</strong> ${data.naturedoc || 'N/A'}</p>
                                            <p><strong>Utilisation:</strong> ${getUtilisationText(data.utilisation)}</p>
                                            <p><strong>Numéro Document:</strong> ${data.numero_doc || 'N/A'}</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="document-detail-section">
                                    <h5>Dates et Actions</h5>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p><strong>Date de Création:</strong> ${data.date_creation || 'N/A'}</p>
                                            <p><strong>Version:</strong> ${data.version || 'N/A'}</p>
                                            <p><strong>Date de Révision:</strong> ${data.date_revision || 'N/A'}</p>
                                        </div>
                                        <div class="col-md-6">
                                            <p><strong>Action Menée:</strong> ${data.action_mene || 'N/A'}</p>
                                            <p><strong>Ancien Code:</strong> ${data.ancien_code || 'N/A'}</p>
                                            <p><strong>Saisi par:</strong> ${data.nomag || 'N/A'} ${data.prenag || ''}</p>
                                            <p><strong>Date de Saisie:</strong> ${data.datesaizi || 'N/A'}</p>
                                        </div>
                                    </div>
                                </div>
                                ${data.joindre_doc_codifie ? `
                                <div class="document-detail-section">
                                    <h5>Document Joint</h5>
                                    <p><strong>Fichier:</strong> ${data.joindre_doc_codifie}</p>
                                    <div class="text-center mt-3">
                                        <button class="btn btn-info view-document-from-details" data-file="${data.joindre_doc_codifie}">
                                            <i class="fas fa-file-pdf me-1"></i> Voir le Document
                                        </button>
                                    </div>
                                </div>
                                ` : ''}
                            `);
                        } else {
                            $('#documentDetailsContent').html('<div class="alert alert-warning text-center">Aucune donnée trouvée pour ce document.</div>');
                        }
                    },
                    error: function(xhr, status, error) {
                        $('#documentDetailsContent').html('<div class="alert alert-danger text-center">Erreur lors du chargement des détails: ' + error + '</div>');
                    }
                });
            });
            function getUtilisationText(utilisation) {
                switch(utilisation) {
                    case 'E': return 'Externe';
                    case 'I': return 'Interne';
                    case 'M': return 'Mixte';
                    default: return utilisation;
                }
            }
            // Voir le document - depuis la modale
            $(document).on('click', '.view-document-from-details', function() {
                const fileName = $(this).data('file');
                openDocumentModal(fileName);
            });
            // Voir le document - depuis le tableau
            $(document).on('click', '.view-document', function() {
                const fileName = $(this).data('file');
                openDocumentModal(fileName);
            });
            function openDocumentModal(fileName) {
                const filePath = '../BACKEND/GEDQLOG/' + fileName;
                Swal.fire({
                    title: 'Ouvrir le document',
                    text: 'Voulez-vous ouvrir le document joint ?',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#03224c',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Oui, ouvrir',
                    cancelButtonText: 'Annuler'
                }).then((result) => {
                    if (result.isConfirmed) {
                        $('#documentViewer').attr('src', filePath);
                        $('#downloadDocument').attr('href', filePath).attr('download', fileName);
                        $('#documentModal').modal('show');
                    }
                });
            }
            // Modifier le document
            $('.edit-document').click(function() {
                const docId = $(this).data('id');
                Swal.fire({
                    title: 'Modifier le document',
                    text: 'Voulez-vous modifier ce document ? Vous serez redirigé vers la page de modification.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#03224c',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Oui, modifier',
                    cancelButtonText: 'Annuler'
                }).then((result) => {
                    if (result.isConfirmed) {
                        window.location.href = 'edit_document_maitrise.php?idmaitrisedoc=' + docId;
                    }
                });
            });
            // Supprimer le document
            $('.delete-document').click(function() {
                const docId = $(this).data('id');
                Swal.fire({
                    title: 'Êtes-vous sûr?',
                    text: "Cette action est irréversible! Le document sera définitivement supprimé.",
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
                            url: 'delete_document_maitrise.php',
                            type: 'POST',
                            data: {
                                idmaitrisedoc: docId,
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
    <!-- Inclusion des modales -->
    <?php include("modales_documents.php"); ?>