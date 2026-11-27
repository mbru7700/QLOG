<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

if (isset($_GET['idnotification_audit'])) {
    $idnotification_audit = $_GET['idnotification_audit'];
    
    // Récupérer les données de la notification
    $sql = "SELECT * FROM notification_audit_smq WHERE idnotification_audit = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idnotification_audit]);
    $notification = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($notification) {
        // Récupérer les processus associés
        $sql_processus = "SELECT idprocessus FROM processus_notifier_audit_smq WHERE idnotification_audit = ?";
        $stmt_processus = $pdo->prepare($sql_processus);
        $stmt_processus->execute([$idnotification_audit]);
        $processus_associes = $stmt_processus->fetchAll(PDO::FETCH_COLUMN);

        // Récupérer les auditeurs associés
        $sql_auditeurs = "SELECT idauditer FROM auditeur_notifier_audit_smq WHERE idnotification_audit = ?";
        $stmt_auditeurs = $pdo->prepare($sql_auditeurs);
        $stmt_auditeurs->execute([$idnotification_audit]);
        $auditeurs_associes = $stmt_auditeurs->fetchAll(PDO::FETCH_COLUMN);

        // Récupérer les listes déroulantes
        $responsables = $pdo->query("SELECT idauditer, CONCAT(nomauditer, ' ', prenomauditer) AS responsable_auditeurs 
                                    FROM auditeur_interne_smq 
                                    WHERE qualification = 'Responsable d''Audit'
                                    ORDER BY nomauditer")->fetchAll(PDO::FETCH_ASSOC);

        $auditeurs = $pdo->query("SELECT idauditer, CONCAT(nomauditer, ' ', prenomauditer) AS auditeurs
                                 FROM auditeur_interne_smq
                                 ORDER BY nomauditer")->fetchAll(PDO::FETCH_ASSOC);

        $annees = $pdo->query("SELECT annee FROM planning_audit_smq GROUP BY annee ORDER BY annee DESC")->fetchAll(PDO::FETCH_ASSOC);

        $processus = $pdo->query("SELECT idprocessus, nomprocessus, codeprocessus FROM processus_smq ORDER BY nomprocessus")->fetchAll(PDO::FETCH_ASSOC);

        // Convertir les dates au format YYYY-MM-DD pour les champs date
        $date_notif = $notification['date_notif'] ? date('Y-m-d', strtotime($notification['date_notif'])) : '';
        $date_periode_debut = $notification['date_periode_debut'] ? date('Y-m-d', strtotime($notification['date_periode_debut'])) : '';
        $date_periode_fin = $notification['date_periode_fin'] ? date('Y-m-d', strtotime($notification['date_periode_fin'])) : '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier la Fiche de Notification</title>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/css/bootstrap.min.css">
    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .select2-container .select2-selection--single { height: 38px !important; }
        .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 36px !important; }
        .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px !important; }
        .form-section { margin-bottom: 20px; padding: 15px; border: 1px solid #e3e3e3; border-radius: 5px; background-color: #f9f9f9; }
        .dynamic-row { margin-bottom: 10px; padding: 10px; border: 1px solid #ddd; border-radius: 5px; background-color: #f8f9fa; }
        .btn-add-row { background-color: #28a745; color: white; }
        .btn-remove-row { background-color: #dc3545; color: white; }
        .card-header-custom { background-color: #03224c; color: white; }
    </style>
</head>
<body class="hold-transition sidebar-mini">
<div class="wrapper">

<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
<!-- /.sidebar-menu -->
</div>
<!-- /.sidebar -->
</aside>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <center><strong><b>MODIFICATION DE LA FICHE DE NOTIFICATION N° <?php echo $notification['numero_notif']; ?></b></strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default">
                <div class="card-header d-flex justify-content-between align-items-center card-header-custom">
                    <h3 class="card-title mb-0">Formulaire de modification</h3>
                    <a href="fiche_notification.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Retour
                    </a>
                </div>
                <div class="card-body">
                    <form method="POST" action="update_fiche_notification.php" id="editNotificationForm">
                        <input type="hidden" name="idnotification_audit" value="<?php echo $notification['idnotification_audit']; ?>">
                        <input type="hidden" name="numat" value="<?php echo $numat; ?>">
                        
                        <!-- Bloc 1: Informations générales -->
                        <div class="form-section">
                            <h5><i class="fas fa-info-circle mr-2"></i>Informations Générales</h5>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Date de Notification:<i style="color:red;font-weight:bold">*</i></label>
                                        <input type="date" name="date_notif" class="form-control" value="<?php echo htmlspecialchars($date_notif); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Numéro de Notification:</label>
                                        <input type="text" name="numero_notif" class="form-control" value="<?php echo htmlspecialchars($notification['numero_notif']); ?>" readonly>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Responsable Auditeurs:<i style="color:red;font-weight:bold">*</i></label>
                                        <select name="responsable_auditeurs" class="form-control select2" required>
                                            <option value="">Sélectionner un responsable</option>
                                            <?php foreach ($responsables as $resp): ?>
                                                <option value="<?php echo htmlspecialchars($resp['responsable_auditeurs']); ?>" 
                                                    <?php echo ($notification['responsable_auditeurs'] == $resp['idauditer']) ? 'selected' : ''; ?>>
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
                                        <textarea name="objectif_audit" class="form-control" rows="3" required><?php echo htmlspecialchars($notification['objectif_audit']); ?></textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Observation:</label>
                                        <textarea name="observation_notif" class="form-control" rows="3"><?php echo htmlspecialchars($notification['observation_notif']); ?></textarea>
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
                                        <input type="date" name="date_periode_debut" class="form-control" value="<?php echo htmlspecialchars($date_periode_debut); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Date Fin Période:<i style="color:red;font-weight:bold">*</i></label>
                                        <input type="date" name="date_periode_fin" class="form-control" value="<?php echo htmlspecialchars($date_periode_fin); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Type d'Audit:<i style="color:red;font-weight:bold">*</i></label>
                                        <select name="type_audits" class="form-control" required>
                                            <option value="">Sélectionner le type</option>
                                            <option value="Audit Interne" <?php echo ($notification['type_audits'] == 'Audit Interne') ? 'selected' : ''; ?>>Audit Interne</option>
                                            <option value="Audit de certification / renouvellement" <?php echo ($notification['type_audits'] == 'Audit de certification / renouvellement') ? 'selected' : ''; ?>>Audit certification/renouvellement</option>
                                            <option value="Audit de suivi" <?php echo ($notification['type_audits'] == 'Audit de suivi') ? 'selected' : ''; ?>>Audit de suivi</option>
                                            <option value="Audit Interne | Indépendant" <?php echo ($notification['type_audits'] == 'Audit Interne | Indépendant') ? 'selected' : ''; ?>>Audit Interne | Indépendant</option>
                                            <option value="Audit service" <?php echo ($notification['type_audits'] == 'Audit service') ? 'selected' : ''; ?>>Audit service</option>
                                            <option value="Audit processus" <?php echo ($notification['type_audits'] == 'Audit processus') ? 'selected' : ''; ?>>Audit processus</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Année:<i style="color:red;font-weight:bold">*</i></label>
                                        <select name="annee_notif" class="form-control" required>
                                            <option value="">Sélectionner l'année</option>
                                            <?php foreach ($annees as $annee): ?>
                                                <option value="<?php echo htmlspecialchars($annee['annee']); ?>" 
                                                    <?php echo ($notification['annee_notif'] == $annee['annee']) ? 'selected' : ''; ?>>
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
                            <h5><i class="fas fa-sitemap mr-2"></i>Processus à Auditer</h5>
                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Sélection</th>
                                            <th>Processus</th>
                                            <th>Code</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($processus as $proc): ?>
                                            <tr>
                                                <td>
                                                    <input type="checkbox" name="processus[]" value="<?php echo htmlspecialchars($proc['idprocessus']); ?>"
                                                        <?php echo in_array($proc['idprocessus'], $processus_associes) ? 'checked' : ''; ?>>
                                                </td>
                                                <td><?php echo htmlspecialchars($proc['nomprocessus']); ?></td>
                                                <td><?php echo htmlspecialchars($proc['codeprocessus']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Bloc 4: Sélection des auditeurs -->
                        <div class="form-section">
                            <h5><i class="fas fa-users mr-2"></i>Auditeurs Assignés</h5>
                            <div id="auditeursContainer">
                                <?php foreach ($auditeurs_associes as $index => $idauditer): ?>
                                    <div class="dynamic-row" id="auditeurRow<?php echo $index + 1; ?>">
                                        <div class="row">
                                            <div class="col-md-10">
                                                <div class="form-group">
                                                    <label>Auditeur:<i style="color:red;font-weight:bold">*</i></label>
                                                    <select name="auditeurs[]" class="form-control select2-auditeur" required>
                                                        <option value="">Sélectionner un auditeur</option>
                                                        <?php foreach ($auditeurs as $auditeur): ?>
                                                            <option value="<?php echo htmlspecialchars($auditeur['idauditer']); ?>"
                                                                <?php echo ($idauditer == $auditeur['idauditer']) ? 'selected' : ''; ?>>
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
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="btn btn-success btn-add-row" onclick="addAuditeurRow()">
                                <i class="fas fa-plus"></i> Ajouter un auditeur
                            </button>
                        </div>

                        <div class="form-group text-right mt-4">
                            <a href="fiche_notification.php" class="btn btn-secondary mr-2">
                                <i class="fas fa-times"></i> Annuler
                            </a>
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-save"></i> Enregistrer les modifications
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>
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
$(document).ready(function() {
    // Initialiser Select2
    $('.select2').select2();
    $('.select2-auditeur').select2();

    let auditeurCount = <?php echo count($auditeurs_associes); ?>;
    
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

    window.addAuditeurRow = addAuditeurRow;
    window.removeAuditeurRow = removeAuditeurRow;
});
</script>

</body>
</html>
<?php
    } else {
        echo '<div class="alert alert-danger">Notification non trouvée.</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID de notification non fourni.</div>';
}
?>