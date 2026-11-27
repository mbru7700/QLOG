<?php
require_once('login-form/identifier.php');                 // session + auth (A01/A07)
require_once(__DIR__ . '/security_fiche_synthese.php');    // CSRF + en-têtes + fuseau
require("../param_connexion_bdd/connexiondb.php");

error_reporting(E_ALL);
ini_set('display_errors', '0');   // A05 : pas d'affichage des erreurs en production
ini_set('log_errors', '1');

// Comité / QM habilité à téléverser le rapport final
$estAutorise = (($_SESSION['user_profile'] ?? '') === 'Administrateur') || (($_SESSION['codeserv'] ?? null) == 8);

// ---------------------------------------------------------------------------
// Traitement de l'upload du rapport (AVANT toute sortie HTML)
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_rapport') {

    // A01 : CSRF + contrôle de rôle
    fs_csrf_validate(false);
    if (!$estAutorise) {
        header("Location: rapport_audit.php?message=" . urlencode("Action réservée au comité / à la cellule qualité.") . "&type=error");
        exit;
    }

    $idprogramme_audit    = (ctype_digit((string)($_POST['idprogramme_audit'] ?? '')))    ? (int)$_POST['idprogramme_audit']    : 0;
    $idplan_audit_interne = (ctype_digit((string)($_POST['idplan_audit_interne'] ?? ''))) ? (int)$_POST['idplan_audit_interne'] : 0;

    $msg = "Aucun fichier sélectionné ou erreur de téléversement";
    $msg_type = 'error';

    if ($idprogramme_audit > 0 && isset($_FILES['rapport_final']) && $_FILES['rapport_final']['error'] === UPLOAD_ERR_OK) {
        $file     = $_FILES['rapport_final'];
        $fileName = $file['name'];
        $fileTmp  = $file['tmp_name'];
        $fileSize = $file['size'];
        $fileExt  = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        // A04/A08 : extension + taille + type MIME réel
        $allowedExt = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx'];
        $allowedMimes = [
            'application/pdf',
            'application/msword',
            'application/vnd.ms-excel',
            'application/vnd.ms-powerpoint',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/zip',            // conteneur des .docx/.xlsx/.pptx
            'application/x-ole-storage',  // conteneur des .doc/.xls/.ppt
            'application/CDFV2',
            'application/octet-stream'
        ];

        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime  = finfo_file($finfo, $fileTmp);
            finfo_close($finfo);
        }

        if (!in_array($fileExt, $allowedExt, true)) {
            $msg = "Format de fichier non autorisé. Formats acceptés : PDF, Word, Excel, PowerPoint";
        } elseif ($fileSize <= 0 || $fileSize >= 10485760) {
            $msg = "Fichier invalide ou trop volumineux (max 10 Mo)";
        } elseif ($mime !== '' && !in_array($mime, $allowedMimes, true)) {
            $msg = "Contenu du fichier non conforme au format attendu.";
        } else {
            // Dossier de stockage + protection contre l'exécution (A05/A08)
            $gedDir = __DIR__ . '/GEDQLOG';
            if (!is_dir($gedDir)) { @mkdir($gedDir, 0750, true); }
            $ht = $gedDir . '/.htaccess';
            if (!file_exists($ht)) {
                @file_put_contents($ht,
                    "php_flag engine off\nphp_admin_flag engine off\nOptions -Indexes\n" .
                    "<FilesMatch \"\\.(php|phtml|phar|phps|cgi|pl|py|sh)$\">\n Require all denied\n</FilesMatch>\n");
            }

            // Nom aléatoire + extension validée (jamais le nom d'origine)
            $newFileName = 'rapport_audit_' . $idplan_audit_interne . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $fileExt;
            $fileDestination = $gedDir . '/' . $newFileName;

            if (move_uploaded_file($fileTmp, $fileDestination)) {
                @chmod($fileDestination, 0640);
                try {
                    $stmt = $pdo->prepare("UPDATE programme_audit_smq SET rapport_audit = ? WHERE idprogramme_audit = ?");
                    $stmt->execute([$newFileName, $idprogramme_audit]);
                    $msg = "Rapport téléversé avec succès !";
                    $msg_type = 'success';
                } catch (PDOException $e) {
                    error_log('rapport_audit upload: ' . $e->getMessage());
                    @unlink($fileDestination); // rollback du fichier si la BDD échoue
                    $msg = "Erreur serveur lors de l'enregistrement.";
                }
            } else {
                $msg = "Erreur lors de l'enregistrement du fichier.";
            }
        }
    }

    header("Location: rapport_audit.php?message=" . urlencode($msg) . "&type=" . $msg_type);
    exit;
}

// Inclure l'entête HTML après le traitement POST
include("entete.php");

// Profil connecté
$userProfile = $_SESSION['user_profile'] ?? '';
$numat = $_SESSION['numat'] ?? '';
$isAdmin = ($userProfile === 'Administrateur');

// Message flash (A03 : type restreint à une liste blanche, message échappé)
$msg_type = in_array($_GET['type'] ?? '', ['success', 'error', 'warning', 'info'], true) ? $_GET['type'] : 'info';
$msg_text = isset($_GET['message']) ? (string)$_GET['message'] : '';
$msg_icon = $msg_type === 'success' ? 'check' : 'info';

// Filtre
$filterAudit = (isset($_GET['filterAudit']) && ctype_digit((string)$_GET['filterAudit'])) ? (int)$_GET['filterAudit'] : '';

// Pagination
$results_per_page = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $results_per_page;

$whereConditions = [];
$params = [];
$types = [];
if ($filterAudit !== '') {
    $whereConditions[] = "pa.idplan_audit_interne = ?";
    $params[] = $filterAudit;
    $types[] = PDO::PARAM_INT;
}
$whereClause = empty($whereConditions) ? '1=1' : implode(' AND ', $whereConditions);

// Audits pour le filtre
$audits_for_filter = $pdo->query("SELECT DISTINCT pa.idplan_audit_interne,
        CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit
    FROM plan_audit_interne_smq pa
    LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
    ORDER BY pa.idplan_audit_interne DESC")->fetchAll(PDO::FETCH_ASSOC);

// Audits + statistiques
$audits_sql = "SELECT
        pa.idplan_audit_interne,
        CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit,
        na.date_notif AS date_notification,
        COUNT(DISTINCT pr.idreparation_plan_audit) as total_repartitions,
        COUNT(DISTINCT CASE WHEN EXISTS (
            SELECT 1 FROM fiche_synthese_audit_smq f2
            WHERE f2.idreparation_plan_audit = pr.idreparation_plan_audit
        ) THEN pr.idreparation_plan_audit END) as fiches_saisies,
        pa.idprogramme_audit,
        pg.rapport_audit
    FROM plan_audit_interne_smq pa
    LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
    LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idplan_audit_interne = pa.idplan_audit_interne
    LEFT JOIN programme_audit_smq pg ON pg.idprogramme_audit = pa.idprogramme_audit
    WHERE $whereClause
    GROUP BY pa.idplan_audit_interne
    ORDER BY pa.idplan_audit_interne DESC";

$count_sql = "SELECT COUNT(DISTINCT pa.idplan_audit_interne) as total
    FROM plan_audit_interne_smq pa
    LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
    WHERE $whereClause";

$count_stmt = $pdo->prepare($count_sql);
foreach ($params as $i => $param) { $count_stmt->bindValue($i + 1, $param, $types[$i]); }
$count_stmt->execute();
$total_audits = (int)($count_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);
$total_pages = ceil($total_audits / $results_per_page);

$pagination_sql = $audits_sql . " LIMIT $offset, $results_per_page";
$audits_stmt = $pdo->prepare($pagination_sql);
foreach ($params as $i => $param) { $audits_stmt->bindValue($i + 1, $param, $types[$i]); }
$audits_stmt->execute();
$audits_paginated = $audits_stmt->fetchAll(PDO::FETCH_ASSOC);

$all_audits_stmt = $pdo->prepare($audits_sql);
foreach ($params as $i => $param) { $all_audits_stmt->bindValue($i + 1, $param, $types[$i]); }
$all_audits_stmt->execute();
$all_audits = $all_audits_stmt->fetchAll(PDO::FETCH_ASSOC);

function hasRapportProgramme($pdo, $idprogramme_audit) {
    if (!$idprogramme_audit) return false;
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM programme_audit_smq
        WHERE idprogramme_audit = ? AND rapport_audit IS NOT NULL AND rapport_audit != ''");
    $stmt->execute([$idprogramme_audit]);
    return $stmt->fetch(PDO::FETCH_ASSOC)['count'] > 0;
}
function getRapportFileName($pdo, $idprogramme_audit) {
    if (!$idprogramme_audit) return null;
    $stmt = $pdo->prepare("SELECT rapport_audit FROM programme_audit_smq
        WHERE idprogramme_audit = ? AND rapport_audit IS NOT NULL AND rapport_audit != '' LIMIT 1");
    $stmt->execute([$idprogramme_audit]);
    $r = $stmt->fetch(PDO::FETCH_ASSOC);
    return $r ? $r['rapport_audit'] : null;
}
function getRapportDownloadUrl($fileName) {
    // Nettoyer le nom pour empêcher tout parcours de répertoire (A01 Path Traversal)
    $base = basename((string)$fileName);
    if ($base !== '' && file_exists(__DIR__ . '/GEDQLOG/' . $base)) {
        return 'GEDQLOG/' . rawurlencode($base);
    }
    return null;
}
function buildQueryString() {
    $qs = '';
    if (isset($_GET['filterAudit']) && ctype_digit((string)$_GET['filterAudit'])) {
        $qs .= '&filterAudit=' . (int)$_GET['filterAudit'];
    }
    return $qs;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Rapports d'Audit</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        .card-section { border: 2px solid #03224c; border-radius: 10px; margin-bottom: 2rem; }
        .card-section .card-header { background: linear-gradient(135deg, #03224c, #1e4a8e); color: white; border-radius: 8px 8px 0 0 !important; }
        .statistics-card { background: linear-gradient(135deg, #03224c, #1e4a8e); color: white; border-radius: 10px; padding: 20px; text-align: center; box-shadow: 0 4px 6px rgba(0,0,0,0.1); transition: transform 0.3s; }
        .statistics-card:hover { transform: translateY(-5px); }
        .statistics-number { font-size: 2.5rem; font-weight: bold; margin: 10px 0; }
        .statistics-label { font-size: 1rem; opacity: 0.9; }
        .progress { height: 20px; border-radius: 10px; }
        .btn-action { margin: 2px; padding: 6px 10px; font-size: 0.85rem; }
        .btn-excel { background-color: #1d6f42; color: white; }
        .btn-excel:hover { background-color: #155d33; color: white; }
        .audit-status { font-weight: bold; padding: 5px 10px; border-radius: 5px; }
        .status-complete { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .status-incomplete { background-color: #fff3cd; color: #856404; border: 1px solid #ffeaa7; }
        .action-buttons { display: flex; flex-wrap: wrap; gap: 5px; }
        .filter-active { border-left: 4px solid #03224c !important; }
        .total-audits-highlight { background-color: #03224c; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold; }
    </style>
</head>
<body class="hold-transition sidebar-mini">
<div class="wrapper">

<?php include("menu.php"); ?>
</div>
</aside>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-sm-8">
                    <h1><font face="Candara" size="5" style="color:#03224c;font-weight:bold"><strong>GESTION DES RAPPORTS D'AUDIT</strong></font></h1>
                </div>
                <div class="col-sm-4 text-right">
                    <?php if ($filterAudit !== ''): ?>
                    <span class="badge badge-warning"><i class="fas fa-filter"></i> Filtre actif</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <?php if ($msg_text !== ''): ?>
    <section class="content">
        <div class="container-fluid">
            <div class="alert alert-<?php echo $msg_type; ?> alert-dismissible">
                <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
                <h5><i class="icon fas fa-<?php echo $msg_icon; ?>"></i> Message</h5>
                <?php echo htmlspecialchars($msg_text, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Filtres -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-section">
                <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-filter mr-2"></i>Filtres de Recherche</h3></div>
                <div class="card-body">
                    <form method="GET" action="rapport_audit.php">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="filterAudit">N° Audit:</label>
                                    <select id="filterAudit" name="filterAudit" class="form-control select2">
                                        <option value="">Tous les audits</option>
                                        <?php foreach ($audits_for_filter as $audit): ?>
                                            <option value="<?php echo (int)$audit['idplan_audit_interne']; ?>" <?php echo ($filterAudit !== '' && $filterAudit == $audit['idplan_audit_interne']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($audit['numero_audit']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>&nbsp;</label>
                                    <div class="d-flex">
                                        <button type="submit" class="btn btn-primary btn-block mr-2"><i class="fas fa-search"></i> Appliquer le filtre</button>
                                        <a href="rapport_audit.php" class="btn btn-secondary"><i class="fas fa-times"></i> Réinitialiser</a>
                                    </div>
                                </div>
                            </div>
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
                    <div class="statistics-card <?php echo ($filterAudit !== '') ? 'filter-active' : ''; ?>">
                        <div class="statistics-label">Total Audits</div>
                        <div class="statistics-number"><?php echo (int)$total_audits; ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <?php $total_complets = count(array_filter($all_audits, function($a){ return $a['total_repartitions'] > 0 && $a['fiches_saisies'] == $a['total_repartitions']; })); ?>
                    <div class="statistics-card <?php echo ($filterAudit !== '') ? 'filter-active' : ''; ?>">
                        <div class="statistics-label">Audits Complets</div>
                        <div class="statistics-number"><?php echo (int)$total_complets; ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <?php
                    $audits_avec_rapport = 0;
                    foreach ($all_audits as $a) { if ($a['idprogramme_audit'] && hasRapportProgramme($pdo, $a['idprogramme_audit'])) { $audits_avec_rapport++; } }
                    ?>
                    <div class="statistics-card <?php echo ($filterAudit !== '') ? 'filter-active' : ''; ?>">
                        <div class="statistics-label">Rapports Finalisés</div>
                        <div class="statistics-number"><?php echo (int)$audits_avec_rapport; ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <?php $total_pas_complets = count(array_filter($all_audits, function($a){ return $a['total_repartitions'] > 0 && $a['fiches_saisies'] < $a['total_repartitions']; })); ?>
                    <div class="statistics-card <?php echo ($filterAudit !== '') ? 'filter-active' : ''; ?>">
                        <div class="statistics-label">En Attente</div>
                        <div class="statistics-number"><?php echo (int)$total_pas_complets; ?></div>
                    </div>
                </div>
            </div>
        </div>
    </section><br/>

    <!-- Tableau des audits -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-section <?php echo ($filterAudit !== '') ? 'filter-active' : ''; ?>">
                <div class="card-header">
                    <h3 class="card-title mb-0">
                        <i class="fas fa-clipboard-list mr-2"></i>LISTE DES AUDITS
                        <span class="total-audits-highlight float-right"><?php echo (int)$total_audits; ?> audit(s)</span>
                    </h3>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover">
                            <thead>
                                <tr style="background-color:#03224c;color:white">
                                    <th>N° Audit</th><th>Date Notification</th><th>Statut Complétion</th><th>Fiches Saisies</th><th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($audits_paginated)): ?>
                                    <tr><td colspan="5" class="text-center">Aucun audit trouvé.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($audits_paginated as $audit): ?>
                                        <?php
                                        $fiches_restantes = $audit['total_repartitions'] - $audit['fiches_saisies'];
                                        $pourcentage = $audit['total_repartitions'] > 0 ? round(($audit['fiches_saisies'] / $audit['total_repartitions']) * 100, 2) : 0;
                                        $is_complete = ($audit['total_repartitions'] > 0 && $audit['fiches_saisies'] == $audit['total_repartitions']);
                                        $has_rapport = ($audit['idprogramme_audit'] && hasRapportProgramme($pdo, $audit['idprogramme_audit']));
                                        $rapport_file = getRapportFileName($pdo, $audit['idprogramme_audit']);
                                        $rapport_url = getRapportDownloadUrl($rapport_file);
                                        $idp = (int)$audit['idplan_audit_interne'];
                                        $idprog = (int)$audit['idprogramme_audit'];
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($audit['numero_audit']); ?></strong><br>
                                                <small class="text-muted">ID: <?php echo $idp; ?></small>
                                                <?php if ($filterAudit !== '' && $filterAudit == $audit['idplan_audit_interne']): ?><br><span class="badge badge-info">Filtré</span><?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($audit['date_notification']); ?></td>
                                            <td>
                                                <?php if ($audit['total_repartitions'] > 0): ?>
                                                    <div class="progress">
                                                        <div class="progress-bar <?php echo $is_complete ? 'bg-success' : ($pourcentage >= 50 ? 'bg-info' : 'bg-warning'); ?>" role="progressbar" style="width: <?php echo $pourcentage; ?>%;"><?php echo $pourcentage; ?>%</div>
                                                    </div>
                                                    <div class="mt-1 text-center">
                                                        <span class="audit-status <?php echo $is_complete ? 'status-complete' : 'status-incomplete'; ?>"><?php echo $is_complete ? 'Complet' : 'Incomplet'; ?></span>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted">Aucune répartition</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge badge-info"><?php echo (int)$audit['fiches_saisies']; ?></span> /
                                                <span class="badge badge-secondary"><?php echo (int)$audit['total_repartitions']; ?></span>
                                                <?php if ($fiches_restantes > 0): ?><br><small class="text-warning">Reste: <?php echo (int)$fiches_restantes; ?></small><?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <?php if ($is_complete): ?>
                                                        <?php if ($has_rapport && $rapport_url): ?>
                                                            <button type="button" class="btn btn-sm btn-info btn-action" data-toggle="modal" data-target="#viewRapportModal"
                                                                data-rapport-file="<?php echo htmlspecialchars($rapport_file, ENT_QUOTES, 'UTF-8'); ?>"
                                                                data-rapport-url="<?php echo htmlspecialchars($rapport_url, ENT_QUOTES, 'UTF-8'); ?>" title="Visualiser le rapport">
                                                                <i class="fas fa-eye"></i> Voir rapport
                                                            </button>
                                                        <?php elseif ($estAutorise): ?>
                                                            <button type="button" class="btn btn-sm btn-success btn-action" data-toggle="modal" data-target="#uploadRapportModal"
                                                                data-idplan-audit="<?php echo $idp; ?>" data-idprogramme-audit="<?php echo $idprog; ?>" title="Téléverser le rapport final">
                                                                <i class="fas fa-upload"></i> Téléverser rapport
                                                            </button>
                                                        <?php endif; ?>

                                                        <a href="rapport_audit_global_word.php?idaudit=<?php echo $idp; ?>" target="_blank" class="btn btn-sm btn-primary btn-action" title="Rapport Word"><i class="fas fa-file-word"></i> Word</a>
                                                        <a href="imprimer_rapport_audit_global.php?idaudit=<?php echo $idp; ?>" target="_blank" class="btn btn-sm btn-info btn-action" title="Imprimer le rapport global"><i class="fas fa-print"></i> PDF</a>
                                                        <a href="exporter_rapport_audit_excel.php?idaudit=<?php echo $idp; ?>" class="btn btn-sm btn-excel btn-action" title="Exporter en Excel"><i class="fas fa-file-excel"></i> Excel</a>
                                                    <?php else: ?>
                                                        <span class="text-muted">Audit incomplet</span>
                                                        <button type="button" class="btn btn-sm btn-primary btn-action" onclick="showRapportIncompletAlert(<?php echo $idp; ?>, <?php echo (int)$audit['fiches_saisies']; ?>, <?php echo (int)$audit['total_repartitions']; ?>)" title="Word"><i class="fas fa-file-word"></i> Word</button>
                                                        <button type="button" class="btn btn-sm btn-info btn-action" onclick="showRapportIncompletAlert(<?php echo $idp; ?>, <?php echo (int)$audit['fiches_saisies']; ?>, <?php echo (int)$audit['total_repartitions']; ?>)" title="PDF"><i class="fas fa-print"></i> PDF</button>
                                                    <?php endif; ?>

                                                    <a href="fiche_synthese_audit.php?filterAudit=<?php echo $idp; ?>" class="btn btn-sm btn-secondary btn-action" title="Voir les fiches"><i class="fas fa-eye"></i> Fiches</a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="row mt-3">
                        <div class="col-md-12 d-flex justify-content-center">
                            <nav aria-label="Page navigation">
                                <ul class="pagination">
                                    <?php if ($page > 1): ?>
                                        <li class="page-item"><a class="page-link" href="?page=<?php echo ($page - 1); ?><?php echo buildQueryString(); ?>" aria-label="Précédent"><span aria-hidden="true">&laquo;</span></a></li>
                                    <?php endif; ?>
                                    <li class="page-item disabled"><span class="page-link">Page <?php echo (int)$page; ?> / <?php echo (int)$total_pages; ?></span></li>
                                    <?php if ($page < $total_pages): ?>
                                        <li class="page-item"><a class="page-link" href="?page=<?php echo ($page + 1); ?><?php echo buildQueryString(); ?>" aria-label="Suivant"><span aria-hidden="true">&raquo;</span></a></li>
                                    <?php endif; ?>
                                </ul>
                            </nav>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Modal téléversement -->
<div class="modal fade" id="uploadRapportModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #03224c; color: white;">
                <h5 class="modal-title">Téléverser le Rapport Final</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white;"><span aria-hidden="true">&times;</span></button>
            </div>
            <form method="POST" action="rapport_audit.php" enctype="multipart/form-data" id="uploadRapportForm">
                <div class="modal-body">
                    <?php echo fs_csrf_field(); ?>
                    <input type="hidden" name="action" value="upload_rapport">
                    <input type="hidden" name="idplan_audit_interne" id="uploadIdplanAudit">
                    <input type="hidden" name="idprogramme_audit" id="uploadIdprogrammeAudit">
                    <div class="form-group">
                        <label for="rapport_final">Sélectionnez le rapport final</label>
                        <input type="file" class="form-control-file" id="rapport_final" name="rapport_final" required accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx">
                        <small class="form-text text-muted">Formats acceptés : PDF, Word, Excel, PowerPoint (max 10 Mo)</small>
                    </div>
                    <div class="alert alert-info"><i class="fas fa-info-circle"></i> Le rapport sera stocké de façon sécurisée et enregistré dans la base de données.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-upload"></i> Téléverser</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal visualisation -->
<div class="modal fade" id="viewRapportModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #03224c; color: white;">
                <h5 class="modal-title">Visualisation du Rapport</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white;"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body"><div id="rapportPreview"></div></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
                <a id="downloadRapportLink" href="#" class="btn btn-success" download><i class="fas fa-download"></i> Télécharger</a>
                <button type="button" class="btn btn-info" onclick="imprimerRapportModal()"><i class="fas fa-print"></i> Imprimer</button>
            </div>
        </div>
    </div>
</div>

<?php include("pied.php"); ?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
    $(document).ready(function() {
        $('.select2').select2();

        <?php if ($msg_text !== ''): ?>
        Swal.fire({
            icon: <?php echo json_encode($msg_type); ?>,
            title: <?php echo json_encode($msg_type === 'success' ? 'Succès !' : 'Information'); ?>,
            text: <?php echo json_encode($msg_text); ?>,
            confirmButtonColor: '#03224c',
            timer: <?php echo $msg_type === 'success' ? 3000 : 5000; ?>,
            timerProgressBar: true
        });
        if (window.history.replaceState) {
            const url = new URL(window.location);
            url.searchParams.delete('message'); url.searchParams.delete('type');
            window.history.replaceState({}, '', url);
        }
        <?php endif; ?>

        $('#uploadRapportModal').on('show.bs.modal', function (event) {
            var button = $(event.relatedTarget);
            $(this).find('#uploadIdplanAudit').val(button.data('idplan-audit'));
            $(this).find('#uploadIdprogrammeAudit').val(button.data('idprogramme-audit'));
        });

        $('#viewRapportModal').on('show.bs.modal', function (event) {
            var button = $(event.relatedTarget);
            var rapportFile = String(button.data('rapport-file') || '');
            var rapportUrl = String(button.data('rapport-url') || '');
            var extension = rapportFile.split('.').pop().toLowerCase();
            var preview = $('#rapportPreview');

            $('#downloadRapportLink').attr('href', rapportUrl).attr('download', rapportFile);
            var fileEsc = $('<div>').text(rapportFile).html(); // échappement anti-XSS côté client

            if (extension === 'pdf') {
                preview.html('<embed src="' + rapportUrl + '" type="application/pdf" width="100%" height="500px">' +
                    '<p class="text-center mt-2"><a href="' + rapportUrl + '" target="_blank" class="btn btn-sm btn-outline-primary"><i class="fas fa-external-link-alt"></i> Ouvrir dans un nouvel onglet</a></p>');
            } else {
                preview.html('<div class="alert alert-info"><h5><i class="fas fa-file"></i> Document</h5>' +
                    '<p>Ce document ne peut pas être prévisualisé directement. Veuillez le télécharger.</p>' +
                    '<p><strong>Fichier :</strong> ' + fileEsc + '</p></div>');
            }
        });

        $('#uploadRapportForm').on('submit', function(e) {
            var file = $('#rapport_final')[0].files[0];
            if (!file) { e.preventDefault(); Swal.fire({ icon: 'warning', title: 'Aucun fichier', text: 'Veuillez sélectionner un fichier.', confirmButtonColor: '#03224c' }); return false; }
            if (file.size > 10485760) { e.preventDefault(); Swal.fire({ icon: 'error', title: 'Fichier trop volumineux', text: 'Max 10 Mo.', confirmButtonColor: '#03224c' }); return false; }
            if (!/(\.pdf|\.doc|\.docx|\.xls|\.xlsx|\.ppt|\.pptx)$/i.test(file.name)) { e.preventDefault(); Swal.fire({ icon: 'error', title: 'Format non autorisé', text: 'PDF, Word, Excel, PowerPoint uniquement.', confirmButtonColor: '#03224c' }); return false; }
            e.preventDefault();
            Swal.fire({ title: 'Confirmer le téléversement ?', text: "Cette action est définitive.", icon: 'question', showCancelButton: true, confirmButtonColor: '#03224c', cancelButtonColor: '#6c757d', confirmButtonText: 'Oui, téléverser', cancelButtonText: 'Annuler' })
                .then((r) => { if (r.isConfirmed) { $(this).unbind('submit').submit(); } });
        });
    });

    function imprimerRapportModal() {
        var link = $('#downloadRapportLink').attr('href');
        if (link && link.split('.').pop().toLowerCase() === 'pdf') { window.open(link, '_blank'); }
        else { Swal.fire({ icon: 'info', title: 'Impression', text: 'Téléchargez le document puis ouvrez-le pour l\'imprimer.', confirmButtonColor: '#03224c' }); }
    }

    function showRapportIncompletAlert(idAudit, fichesSaisies, totalRepartitions) {
        Swal.fire({
            title: 'Rapport non disponible',
            html: '<div class="text-left"><p>Le rapport global ne peut être généré que lorsque toutes les fiches de synthèse ont été saisies.</p>' +
                  '<div class="alert alert-warning mt-3"><strong>Statut :</strong> ' + fichesSaisies + '/' + totalRepartitions + ' fiches saisies</div></div>',
            icon: 'warning', confirmButtonColor: '#03224c', confirmButtonText: 'Compris',
            showCancelButton: true, cancelButtonText: 'Voir les fiches', cancelButtonColor: '#6c757d', width: '600px'
        }).then((result) => {
            if (result.dismiss === Swal.DismissReason.cancel) { window.location.href = 'fiche_synthese_audit.php?filterAudit=' + encodeURIComponent(idAudit); }
        });
    }
</script>
</body>
</html>