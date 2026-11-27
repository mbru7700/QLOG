<?php
/**
 * Formulaire de modification d'un plan d'audit interne
 * ----------------------------------------------------
 * Sécurité OWASP Top 10 :
 *  - A01 (Contrôle d'accès)   : authentification obligatoire via identifier.php
 *  - A01 (CSRF)               : jeton CSRF généré et transmis au formulaire
 *  - A03 (Injection SQL)      : PDO + requêtes préparées uniquement, zéro concaténation
 *  - A03 (XSS)                : sorties échappées via htmlspecialchars / json_encode
 *  - A05 (Mauvaise config)    : display_errors OFF, log_errors ON
 *  - Validation d'entrée      : identifiant INT ZEROFILL validé par ctype_digit
 *
 * CORRECTIF MÉTIER :
 *  Chaque ligne de répartition existante transmet désormais son
 *  idreparation_plan_audit (champ caché), ce qui permet à update_plan_audit.php
 *  de la mettre à jour EN PLACE, même si une fiche de synthèse y est rattachée.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Jeton CSRF (A01) : généré une fois par session
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Validation stricte de l'identifiant (INT ZEROFILL => ctype_digit)
$raw_idplan = (string)($_GET['idplan_audit_interne'] ?? '');
if ($raw_idplan === '' || !ctype_digit($raw_idplan) || (int)$raw_idplan <= 0) {
    echo '<div class="alert alert-danger">Identifiant de plan manquant ou invalide.</div>';
    include("pied.php");
    exit;
}
$idplan_audit_interne = (int)$raw_idplan;

try {
    // Récupérer les données du plan
    $stmt = $pdo->prepare("SELECT * FROM plan_audit_interne_smq WHERE idplan_audit_interne = ?");
    $stmt->execute([$idplan_audit_interne]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$plan) {
        echo '<div class="alert alert-danger">Plan non trouvé.</div>';
        include("pied.php");
        exit;
    }

    $numat = $plan['numat'] ?? '';

    // Récupérer la répartition
    $stmt_repartition = $pdo->prepare("SELECT * FROM plan_audit_interne_repartition_smq WHERE idplan_audit_interne = ?");
    $stmt_repartition->execute([$idplan_audit_interne]);
    $repartition = $stmt_repartition->fetchAll(PDO::FETCH_ASSOC);

    // Récupérer l'année de la notification
    $annee_notification = '';
    if (!empty($plan['idnotification_audit'])) {
        $stmt_annee = $pdo->prepare("SELECT annee_notif FROM notification_audit_smq WHERE idnotification_audit = ?");
        $stmt_annee->execute([$plan['idnotification_audit']]);
        $result_annee = $stmt_annee->fetch(PDO::FETCH_ASSOC);
        $annee_notification = $result_annee ? $result_annee['annee_notif'] : '';
    }

    // Listes déroulantes (requêtes préparées : plus de concaténation)
    $stmt_notif = $pdo->prepare(
        "SELECT idnotification_audit, CONCAT(numero_notif, ' ', annee_notif) AS numero_audit
         FROM notification_audit_smq
         WHERE plan_audit_realise != 'OUI' OR idnotification_audit = ?
         ORDER BY idnotification_audit DESC"
    );
    $stmt_notif->execute([$plan['idnotification_audit']]);
    $notifications = $stmt_notif->fetchAll(PDO::FETCH_ASSOC);

    $stmt_prog = $pdo->prepare(
        "SELECT idprogramme_audit, annee, criteres_audit
         FROM programme_audit_smq
         WHERE statut != 'Réalisé' OR idprogramme_audit = ?
         ORDER BY annee DESC"
    );
    $stmt_prog->execute([$plan['idprogramme_audit']]);
    $programmes = $stmt_prog->fetchAll(PDO::FETCH_ASSOC);

    // Critères pour l'année sélectionnée
    $criteres_for_annee = [];
    if ($annee_notification) {
        $stmt_criteres = $pdo->prepare(
            "SELECT idprogramme_audit, criteres_audit
             FROM programme_audit_smq
             WHERE annee = ? AND (statut != 'Réalisé' OR idprogramme_audit = ?)"
        );
        $stmt_criteres->execute([$annee_notification, $plan['idprogramme_audit']]);
        $criteres_for_annee = $stmt_criteres->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    error_log('edit_plan_audit: ' . $e->getMessage());
    echo '<div class="alert alert-danger">Erreur serveur lors du chargement du plan.</div>';
    include("pied.php");
    exit;
}

$selectedProcessus = !empty($plan['precise_processus']) ? explode(', ', $plan['precise_processus']) : [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier le Plan d'Audit</title>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/css/bootstrap.min.css">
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
        .form-section { margin-bottom: 20px; padding: 15px; border: 1px solid #e3e3e3; border-radius: 5px; background-color: #f9f9f9; }
        .dynamic-section { display: none; margin-top: 10px; padding: 10px; border: 1px solid #ddd; border-radius: 5px; background-color: #f8f9fa; }
        .dynamic-section.active { display: block; }
        .card-form-section { border: 2px solid #03224c; border-radius: 10px; margin-bottom: 2rem; }
        .card-form-section .card-header { background: linear-gradient(135deg, #03224c, #1e4a8e); color: white; border-radius: 8px 8px 0 0 !important; }
        .processus-label { color: #000 !important; font-weight: bold; margin-bottom: 8px; display: block; }
        .checkbox-container { margin: 15px 0; padding: 10px; border: 1px solid #dee2e6; border-radius: 5px; background-color: white; }
        .btn-add-row { background-color: #28a745; color: white; }
        .btn-remove-row { background-color: #dc3545; color: white; }
        .repartition-table th { background-color: #03224c; color: white; text-align: center; vertical-align: middle; }
        .repartition-table td { vertical-align: middle; }
        .annee-readonly { background-color: #f8f9fa; cursor: not-allowed; }
    </style>
</head>
<body class="hold-transition sidebar-mini">
<div class="wrapper">

<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
</div>
<!-- /.sidebar -->
</aside>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <center><strong><b>MODIFICATION DU PLAN D'AUDIT ID: <?php echo htmlspecialchars((string)$plan['idplan_audit_interne']); ?></b></strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card card-default card-form-section">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h3 class="card-title mb-0">Formulaire de modification</h3>
                    <a href="plan_audits.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Retour
                    </a>
                </div>
                <div class="card-body">
                    <form method="POST" action="update_plan_audit.php" id="editPlanForm">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                        <input type="hidden" name="idplan_audit_interne" value="<?php echo htmlspecialchars((string)$plan['idplan_audit_interne']); ?>">
                        <input type="hidden" name="numat" value="<?php echo htmlspecialchars((string)$numat); ?>">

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
                                                    <?php echo ($plan['idnotification_audit'] == $notif['idnotification_audit']) ? 'selected' : ''; ?>
                                                    data-annee="<?php echo htmlspecialchars(explode(' ', $notif['numero_audit'])[1] ?? ''); ?>">
                                                    <?php echo htmlspecialchars($notif['numero_audit']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Année du Programme:</label>
                                        <input type="text" id="annee_programme" class="form-control annee-readonly"
                                               value="<?php echo htmlspecialchars($annee_notification); ?>" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bloc 2: Sélection du programme -->
                        <div class="form-section">
                            <h5><i class="fas fa-calendar mr-2"></i>Sélection du Programme d'Audit</h5>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Critères d'Audit:<i style="color:red;font-weight:bold">*</i></label>
                                        <select name="idprogramme_audit" id="selectCritere" class="form-control select2" required>
                                            <option value="">Sélectionner les critères</option>
                                            <?php foreach ($criteres_for_annee as $critere): ?>
                                                <option value="<?php echo htmlspecialchars($critere['idprogramme_audit']); ?>"
                                                    <?php echo ($plan['idprogramme_audit'] == $critere['idprogramme_audit']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($critere['criteres_audit']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>&nbsp;</label>
                                        <button type="button" id="btnLoadProcessus" class="btn btn-primary btn-block">
                                            <i class="fas fa-search"></i> Charger les Processus
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bloc 3: Périmètres d'audit -->
                        <div class="form-section">
                            <h5><i class="fas fa-bullseye mr-2"></i>Périmètres d'Audit</h5>

                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" id="check_service" name="perimetre_audit_serv" value="1"
                                        <?php echo $plan['perimetre_audit_serv'] ? 'checked' : ''; ?>>
                                    <strong>Audit par Service</strong>
                                </label>
                                <div id="service_section" class="dynamic-section <?php echo $plan['perimetre_audit_serv'] ? 'active' : ''; ?>">
                                    <div class="form-group mt-2">
                                        <label>Préciser le Service:</label>
                                        <textarea name="preciser_service" class="form-control" rows="2"><?php echo htmlspecialchars($plan['preciser_service']); ?></textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" id="check_processus" name="perimetre_audit_proces" value="1"
                                        <?php echo $plan['perimetre_audit_proces'] ? 'checked' : ''; ?>>
                                    <strong>Audit par Processus</strong>
                                </label>
                                <div id="processus_section" class="dynamic-section <?php echo $plan['perimetre_audit_proces'] ? 'active' : ''; ?>">
                                    <div class="form-group mt-2">
                                        <label class="processus-label">Sélectionner les Processus:</label>
                                        <select name="precise_processus[]" id="selectProcessus" class="form-control select2" multiple>
                                            <option value="">Sélectionner les processus</option>
                                        </select>
                                        <small class="form-text text-muted">Sélectionnez plusieurs processus</small>
                                    </div>
                                </div>
                            </div>

                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" id="check_activite" name="perimetre_audit_activ" value="1"
                                        <?php echo $plan['perimetre_audit_activ'] ? 'checked' : ''; ?>>
                                    <strong>Audit par Activité</strong>
                                </label>
                                <div id="activite_section" class="dynamic-section <?php echo $plan['perimetre_audit_activ'] ? 'active' : ''; ?>">
                                    <div class="form-group mt-2">
                                        <label>Préciser l'Activité:</label>
                                        <textarea name="precise_activite" class="form-control" rows="2"><?php echo htmlspecialchars($plan['precise_activite']); ?></textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" id="check_site" name="perimetre_audit_site" value="1"
                                        <?php echo $plan['perimetre_audit_site'] ? 'checked' : ''; ?>>
                                    <strong>Audit par Site</strong>
                                </label>
                                <div id="site_section" class="dynamic-section <?php echo $plan['perimetre_audit_site'] ? 'active' : ''; ?>">
                                    <div class="form-group mt-2">
                                        <label>Préciser le Site:</label>
                                        <textarea name="precise_site" class="form-control" rows="2"><?php echo htmlspecialchars($plan['precise_site']); ?></textarea>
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
                                        <?php if (!empty($repartition)): ?>
                                            <?php foreach ($repartition as $index => $row): $i = $index + 1; ?>
                                                <tr id="repartitionRow<?php echo $i; ?>">
                                                    <td>
                                                        <input type="hidden" name="repartition[<?php echo $i; ?>][idreparation_plan_audit]"
                                                               value="<?php echo htmlspecialchars((string)$row['idreparation_plan_audit']); ?>">
                                                        <input type="date" name="repartition[<?php echo $i; ?>][date]"
                                                               class="form-control" value="<?php echo htmlspecialchars((string)$row['date']); ?>" required>
                                                    </td>
                                                    <td>
                                                        <input type="time" name="repartition[<?php echo $i; ?>][heure_debut]"
                                                               class="form-control" value="<?php echo htmlspecialchars((string)$row['heure_debut']); ?>" required>
                                                    </td>
                                                    <td>
                                                        <input type="time" name="repartition[<?php echo $i; ?>][heure_fin]"
                                                               class="form-control" value="<?php echo htmlspecialchars((string)$row['heure_fin']); ?>" required>
                                                    </td>
                                                    <td>
                                                        <select name="repartition[<?php echo $i; ?>][idprocessus]"
                                                                class="form-control select2-processus" required
                                                                onchange="loadAuditeursForProcessusEdit(<?php echo $i; ?>, this.value)">
                                                            <option value="">Chargement...</option>
                                                        </select>
                                                    </td>
                                                    <td>
                                                        <select name="repartition[<?php echo $i; ?>][exigence_audit][]" class="form-control select2-exigence" multiple>
                                                            <option value="">Chargement...</option>
                                                        </select>
                                                    </td>
                                                    <td>
                                                        <select name="repartition[<?php echo $i; ?>][auditeur][]" class="form-control select2-auditeur" multiple>
                                                            <option value="">Chargement...</option>
                                                        </select>
                                                    </td>
                                                    <td>
                                                        <button type="button" class="btn btn-danger btn-sm" onclick="removeRepartitionRow(<?php echo $i; ?>)">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-success btn-add-row" onclick="addRepartitionRow()">
                                <i class="fas fa-plus"></i> Ajouter une ligne de répartition
                            </button>
                        </div>

                        <div class="form-group text-right mt-4">
                            <a href="plan_audits.php" class="btn btn-secondary mr-2">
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
    let repartitionRowCount = <?php echo (int)count($repartition); ?>;
    let notificationId = <?php echo json_encode((string)($plan['idnotification_audit'] ?? '')); ?>;

    $(document).ready(function() {
        $('.select2').select2();

        loadProcessusForPerimetreEdit();

        <?php if (!empty($repartition)): ?>
            <?php foreach ($repartition as $index => $row): ?>
                loadRepartitionDataEdit(
                    <?php echo $index + 1; ?>,
                    <?php echo json_encode((string)$row['idprocessus']); ?>,
                    <?php echo json_encode((string)$row['exigence_audit']); ?>,
                    <?php echo json_encode((string)$row['auditeur']); ?>
                );
            <?php endforeach; ?>
        <?php endif; ?>

        $('#check_service').change(function() { $('#service_section').toggleClass('active', $(this).is(':checked')); });
        $('#check_processus').change(function() { $('#processus_section').toggleClass('active', $(this).is(':checked')); });
        $('#check_activite').change(function() { $('#activite_section').toggleClass('active', $(this).is(':checked')); });
        $('#check_site').change(function() { $('#site_section').toggleClass('active', $(this).is(':checked')); });

        $('#selectAnnee').on('change', function() {
            const annee = $(this).val();
            const existingId = <?php echo json_encode((string)($plan['idprogramme_audit'] ?? '')); ?>;

            if (annee) {
                $.ajax({
                    url: 'fetch_criteres_audit.php',
                    type: 'GET',
                    data: { annee: annee, existing_id: existingId },
                    dataType: 'json',
                    success: function(data) {
                        $('#selectCritere').prop('disabled', false);
                        $('#selectCritere').html('<option value="">Sélectionner les critères</option>');

                        if (data.success && data.criteres.length > 0) {
                            $.each(data.criteres, function(index, critere) {
                                const isSelected = existingId == critere.idprogramme_audit;
                                $('#selectCritere').append(
                                    '<option value="' + critere.idprogramme_audit + '" ' +
                                    (isSelected ? 'selected' : '') + '>' +
                                    critere.criteres_audit +
                                    (critere.statut === 'Réalisé' ? ' (Déjà réalisé)' : '') +
                                    '</option>'
                                );
                            });
                        } else {
                            $('#selectCritere').append('<option value="">Aucun critère disponible</option>');
                        }
                        $('#selectCritere').select2();
                    },
                    error: function() {
                        $('#selectCritere').html('<option value="">Erreur de chargement</option>');
                    }
                });
            } else {
                $('#selectCritere').prop('disabled', true).html('<option value="">Sélectionner l\'année d\'abord</option>');
            }
        });

        $('#selectCritere').on('change', function() {
            if ($(this).val() && notificationId) {
                $('#btnLoadProcessus').prop('disabled', false);
            } else {
                $('#btnLoadProcessus').prop('disabled', true);
            }
        });

        $('#btnLoadProcessus').click(function() {
            const programmeId = $('#selectCritere').val();
            if (programmeId && notificationId) {
                loadProcessusForPerimetreEdit();
            }
        });
    });

    function loadProcessusForPerimetreEdit() {
        if (!notificationId) return;

        $.ajax({
            url: 'fetch_processus_codes_for_perimetre.php',
            type: 'GET',
            data: { idnotification_audit: notificationId },
            dataType: 'json',
            success: function(data) {
                if (data.success && data.processus.length > 0) {
                    $('#selectProcessus').html('');
                    const selectedProcessus = <?php echo json_encode($selectedProcessus); ?>;
                    $.each(data.processus, function(index, processus) {
                        const isSelected = selectedProcessus.includes(processus.codeprocessus);
                        $('#selectProcessus').append(
                            '<option value="' + processus.codeprocessus + '" ' +
                            (isSelected ? 'selected' : '') + '>' +
                            processus.codeprocessus + ' - ' + processus.nomprocessus +
                            '</option>'
                        );
                    });
                    $('#selectProcessus').select2({
                        placeholder: "Sélectionner les processus",
                        allowClear: true,
                        width: '100%'
                    });
                }
            }
        });
    }

    function loadRepartitionDataEdit(rowId, selectedProcessusId, selectedExigences, selectedAuditeurs) {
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
                        const isSelected = (selectedProcessusId == processus.idprocessus);
                        select.append(`<option value="${processus.idprocessus}"
                            data-codeprocessus="${processus.codeprocessus}"
                            ${isSelected ? 'selected' : ''}>
                            ${processus.codeprocessus} - ${processus.nomprocessus}
                        </option>`);

                        if (isSelected && processus.codeprocessus) {
                            loadAuditeursForRowEdit(rowId, processus.codeprocessus, selectedAuditeurs);
                        }
                    });
                }

                select.select2({
                    placeholder: "Sélectionner un processus",
                    allowClear: true,
                    width: '100%'
                }).on('change', function() {
                    const selectedOption = $(this).find('option:selected');
                    const codeProcessus = selectedOption.data('codeprocessus');

                    if (codeProcessus) {
                        loadAuditeursForRowEdit(rowId, codeProcessus, selectedAuditeurs);
                    } else {
                        loadAuditeursForRowEdit(rowId, null, selectedAuditeurs);
                    }
                });

                if (!selectedProcessusId) {
                    loadAuditeursForRowEdit(rowId, null, selectedAuditeurs);
                }
            },
            error: function() {
                const select = $(`select[name="repartition[${rowId}][idprocessus]"]`);
                select.html('<option value="">Erreur de chargement</option>');
            }
        });

        $.ajax({
            url: 'fetch_exigences.php',
            type: 'GET',
            dataType: 'json',
            success: function(data) {
                const select = $(`select[name="repartition[${rowId}][exigence_audit][]"]`);
                select.html('<option value="">Sélectionner les exigences</option>');

                if (data.success && data.exigences.length > 0) {
                    const exigencesArray = selectedExigences ? selectedExigences.split(',').map(e => e.trim()) : [];
                    $.each(data.exigences, function(index, exigence) {
                        const isSelected = exigencesArray.includes(exigence.exigence_audit);
                        select.append(`<option value="${exigence.exigence_audit}" ${isSelected ? 'selected' : ''}>${exigence.exigence_audit}</option>`);
                    });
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

    function loadAuditeursForRowEdit(rowId, codeProcessus, selectedAuditeurs) {
        let url = `fetch_auditeurs_for_repartition.php?idnotification_audit=${encodeURIComponent(notificationId)}`;
        if (codeProcessus) {
            url += `&codeProcessus=${encodeURIComponent(codeProcessus)}`;
        }

        $.ajax({
            url: url,
            type: 'GET',
            dataType: 'json',
            success: function(data) {
                const select = $(`select[name="repartition[${rowId}][auditeur][]"]`);
                select.html('<option value="">Sélectionner les auditeurs</option>');

                if (data.success && data.auditeurs && data.auditeurs.length > 0) {
                    const auditeursArray = selectedAuditeurs ? selectedAuditeurs.split(',').map(a => a.trim()) : [];

                    $.each(data.auditeurs, function(index, auditeur) {
                        const isSelected = auditeursArray.includes(auditeur.auditeur);
                        select.append(`<option value="${auditeur.auditeur}" ${isSelected ? 'selected' : ''}>${auditeur.auditeur}</option>`);
                    });

                    select.select2({
                        placeholder: "Sélectionner les auditeurs",
                        allowClear: true,
                        width: '100%'
                    });
                } else {
                    let message = "Aucun auditeur disponible";
                    if (codeProcessus && data.total_initial > 0) {
                        message = `Aucun auditeur disponible pour ${codeProcessus}`;
                    }
                    select.html(`<option value="">${message}</option>`);
                    select.select2({ placeholder: message, allowClear: false, width: '100%' });
                }
            },
            error: function() {
                const select = $(`select[name="repartition[${rowId}][auditeur][]"]`);
                select.html('<option value="">Erreur de chargement</option>');
            }
        });
    }

    // Compatibilité avec l'attribut onchange des lignes existantes
    function loadAuditeursForProcessusEdit(rowId, idprocessus) {
        const selectedOption = $(`select[name="repartition[${rowId}][idprocessus]"] option:selected`);
        const codeProcessus = selectedOption.data('codeprocessus');
        loadAuditeursForRowEdit(rowId, codeProcessus || null, null);
    }

    function addRepartitionRow() {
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
                    <div class="input-group">
                        <select name="repartition[${repartitionRowCount}][exigence_audit][]" class="form-control select2-exigence" multiple style="width: 85%;">
                            <option value="">Chargement des exigences...</option>
                        </select>
                        <div class="input-group-append">
                            <button type="button" class="btn btn-outline-primary"
                                    onclick="openExigenceModal(${repartitionRowCount})"
                                    title="Ajouter une exigence">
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
                    <button type="button" class="btn btn-danger btn-sm"
                            onclick="removeRepartitionRow(${repartitionRowCount})"
                            title="Supprimer cette ligne">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `;
        $('#repartitionBody').append(newRow);
        loadRepartitionDataEdit(repartitionRowCount, null, null, null);
    }

    function removeRepartitionRow(rowId) {
        $(`#repartitionRow${rowId}`).remove();
    }

    function openExigenceModal(rowId) {
        currentRowId = rowId;
        alert('Fonctionnalité d\'ajout d\'exigence à implémenter');
    }
</script>

</body>
</html>