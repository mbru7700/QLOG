<?php
require_once('login-form/identifier.php');                 // session applicative + auth (en premier)
require_once(__DIR__ . '/security_fiche_synthese.php');    // CSRF / fuseau / en-têtes (facultatif mais conseillé)
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('log_errors', '1');

// Comité = profil Administrateur OU service codeserv == 8 (autonome)
$isAdmin = (($_SESSION['user_profile'] ?? '') === 'Administrateur') || (($_SESSION['codeserv'] ?? null) == 8);
if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
$csrf = $_SESSION['csrf_token'];

if (isset($_GET['idfichesynthese'])) {
    $idfichesynthese = $_GET['idfichesynthese'];

    // Récupérer les données principales
    $sql_main = "SELECT f.*,
                        CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit,
                        pr.exigence_audit,
                        ps.nomprocessus,
                        ps.codeprocessus,
                        pr.auditeur,
                        pr.idreparation_plan_audit
                 FROM fiche_synthese_audit_smq f
                 LEFT JOIN plan_audit_interne_smq pa ON pa.idplan_audit_interne = f.idplan_audit_interne
                 LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
                 LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idreparation_plan_audit = f.idreparation_plan_audit
                 LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
                 WHERE f.idfichesynthese = ?";

    $stmt_main = $pdo->prepare($sql_main);
    $stmt_main->execute([$idfichesynthese]);
    $fiche = $stmt_main->fetch(PDO::FETCH_ASSOC);

    if (!$fiche) {
        echo '<div class="alert alert-danger">Fiche non trouvée.</div>';
        include("pied.php");
        exit;
    }

    // Verrou : une fiche validée et transmise au PAC n'est plus modifiable (OWASP A01)
    if (($fiche['pac_valide'] ?? '') === 'Oui') {
        echo '<div class="alert alert-info m-4"><i class="fas fa-lock"></i> Cette fiche a été validée et transmise au PAC : elle n\'est plus modifiable. <a href="fiche_synthese_audit.php">Retour à la liste</a></div>';
        include("pied.php");
        exit;
    }

    // Récupérer les données du bilan
    $sql_bilan = "SELECT * FROM fiche_synthese_audit_bilan_smq
                  WHERE idfichesynthese = ?";

    $stmt_bilan = $pdo->prepare($sql_bilan);
    $stmt_bilan->execute([$idfichesynthese]);
    $bilan = $stmt_bilan->fetch(PDO::FETCH_ASSOC);

    // Récupérer les données détaillées
    $sql_details = "SELECT fs.* FROM fiche_synthese_audit_saisir_bilan_smq fs
                    LEFT JOIN fiche_synthese_audit_bilan_smq fb ON fb.idsaisir_synthese = fs.idsaisir_synthese
                    WHERE fb.idfichesynthese = ?
                    ORDER BY
                        CASE fs.typeconstant
                            WHEN 'PF' THEN 1
                            WHEN 'PA' THEN 2
                            WHEN 'PS' THEN 3
                            WHEN 'NC' THEN 4
                            ELSE 5
                        END,
                        fs.idsaisir_bilan";

    $stmt_details = $pdo->prepare($sql_details);
    $stmt_details->execute([$idfichesynthese]);
    $details = $stmt_details->fetchAll(PDO::FETCH_ASSOC);

    // Organiser les données par type
    $points_forts = array_filter($details, function($item) {
        return $item['typeconstant'] === 'PF' && !empty($item['saisir_pf']);
    });

    $points_amelioration = array_filter($details, function($item) {
        return $item['typeconstant'] === 'PA' && !empty($item['saisir_ps']);
    });

    $points_sensibles = array_filter($details, function($item) {
        return $item['typeconstant'] === 'PS' && !empty($item['saisir_ps']);
    });

    $non_conformites = array_filter($details, function($item) {
        return $item['typeconstant'] === 'NC' && !empty($item['saisir_nc']);
    });

    // Convertir les IDs en chaînes de caractères pour éviter les problèmes d'octal
    $points_forts = array_map(function($item) {
        $item['idsaisir_bilan'] = (string)$item['idsaisir_bilan'];
        return $item;
    }, $points_forts);

    $points_amelioration = array_map(function($item) {
        $item['idsaisir_bilan'] = (string)$item['idsaisir_bilan'];
        return $item;
    }, $points_amelioration);

    $points_sensibles = array_map(function($item) {
        $item['idsaisir_bilan'] = (string)$item['idsaisir_bilan'];
        return $item;
    }, $points_sensibles);

    $non_conformites = array_map(function($item) {
        $item['idsaisir_bilan'] = (string)$item['idsaisir_bilan'];
        return $item;
    }, $non_conformites);

    // Récupérer la liste des personnes
    $personnes = $pdo->query("SELECT CONCAT(nomag, ' ', prenag) AS personne_rencontre
                              FROM personnel_anac
                              WHERE numat != '0000'
                              ORDER BY CONCAT(nomag, ' ', prenag) ASC")->fetchAll(PDO::FETCH_ASSOC);

    $fonctions = ['Sponsor', 'Pilote', 'Copilote', 'Membre', 'Observateur', 'Autres'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modification de Fiche de Synthèse</title>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/css/bootstrap.min.css">
    <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .card-section { border: 2px solid #03224c; border-radius: 10px; margin-bottom: 2rem; }
        .card-section .card-header {
            background: linear-gradient(135deg, #03224c, #1e4a8e);
            color: white; border-radius: 8px 8px 0 0 !important;
        }
        .count-input { font-weight: bold; text-align: center; font-size: 1.2rem; }
        .count-input-pf { background-color: #d4edda; color: #155724; border-color: #c3e6cb; }
        .count-input-pa { background-color: #e2e3e5; color: #383d41; border-color: #d6d8db; }
        .count-input-ps { background-color: #fff3cd; color: #856404; border-color: #ffeaa7; }
        .count-input-nc { background-color: #f8d7da; color: #721c24; border-color: #f5c6cb; }
        .dynamic-table { font-size: 0.9rem; }
        .dynamic-table th { background-color: #f8f9fa; font-weight: bold; }
        .dynamic-table td { vertical-align: middle !important; }
        .required:after { content: " *"; color: red; }
        .select2-container--default .select2-selection--multiple { min-height: 38px !important; }
        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background-color: #03224c !important; border-color: #03224c !important; color: white !important; font-weight: bold; padding: 3px 8px;
        }
        .select2-container--default .select2-selection--multiple .select2-selection__choice__remove { color: white !important; margin-right: 5px; }
        .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover { color: #ffc107 !important; background-color: transparent !important; }
        .select2-container--default.select2-container--focus .select2-selection--multiple { border-color: #03224c !important; }
        .select2-container--default .select2-results__option--highlighted[aria-selected] { background-color: #03224c !important; color: white !important; }
        .select2-container--default .select2-results__option[aria-selected=true] { background-color: #1e4a8e !important; color: white !important; }
        .delete-row-btn { transition: all 0.3s ease; min-width: 100px; }
        .delete-row-btn.btn-danger { border-color: #dc3545; color: white; background-color: #dc3545; }
        .delete-row-btn.btn-danger:hover { background-color: #c82333; border-color: #bd2130; }
        .delete-row-btn.btn-warning { border-color: #ffc107; color: #212529; background-color: #ffc107; animation: pulse 2s infinite; }
        .delete-row-btn.btn-warning:hover { background-color: #e0a800; border-color: #d39e00; }
        .delete-row-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .delete-row-btn:disabled:hover { background-color: #6c757d; border-color: #6c757d; }
        .is-invalid { border-color: #dc3545 !important; background-color: #fff5f5 !important; }
        .warning-message { background-color: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 10px; border-radius: 5px; margin-bottom: 15px; font-size: 0.9rem; }
        .alert-note { background-color: #d1ecf1; border: 1px solid #bee5eb; color: #0c5460; padding: 8px; border-radius: 4px; margin: 5px 0; font-size: 0.85rem; }
        .row-number { font-weight: bold; color: #03224c; text-align: center; font-size: 1.1rem; }
        .row-id { font-weight: bold; color: #6c757d; text-align: center; font-size: 0.9rem; font-family: monospace; }
        .action-buttons { display: flex; justify-content: center; gap: 5px; }
        .table-responsive { overflow-x: auto; }
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(255, 193, 7, 0.7); }
            70% { box-shadow: 0 0 0 10px rgba(255, 193, 7, 0); }
            100% { box-shadow: 0 0 0 0 rgba(255, 193, 7, 0); }
        }
        .id-exists { color: #28a745; font-weight: bold; }
        .id-new { color: #6c757d; font-style: italic; }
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
                            <center><strong>MODIFICATION DE FICHE DE SYNTHÈSE D'AUDIT ID: <?php echo htmlspecialchars($idfichesynthese); ?></strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <form method="POST" action="update_fiche_synthese_dynamic.php" id="ficheForm">
                <input type="hidden" name="idfichesynthese" value="<?php echo htmlspecialchars($idfichesynthese); ?>">
                <input type="hidden" name="numat" value="<?php echo htmlspecialchars($numat); ?>">
                <input type="hidden" name="idplan_audit_interne" value="<?php echo htmlspecialchars($fiche['idplan_audit_interne']); ?>">
                <input type="hidden" name="idrepartition_plan_audit" value="<?php echo htmlspecialchars($fiche['idreparation_plan_audit']); ?>">
                <input type="hidden" name="datesaizi" value="<?php echo date('Y-m-d H:i:s'); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="valider_pac" id="valider_pac" value="0">

                <!-- Section 1: Informations de la répartition -->
                <div class="card card-section">
                    <div class="card-header">
                        <h3 class="card-title mb-0"><i class="fas fa-info-circle mr-2"></i>INFORMATIONS DE LA RÉPARTITION</h3>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info">
                            <strong>Informations de la répartition:</strong><br>
                            N° Audit: <span class="badge badge-info"><?php echo htmlspecialchars($fiche['numero_audit']); ?></span><br>
                            ID Plan: <span class="badge badge-info"><?php echo htmlspecialchars($fiche['idplan_audit_interne']); ?></span>
                            ID Fiche: <span class="badge badge-info"><?php echo htmlspecialchars($idfichesynthese); ?></span>
                        </div>

                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="required">Date réalisation audit</label>
                                    <input type="date" name="date_realisation_audit" class="form-control"
                                           value="<?php echo htmlspecialchars($fiche['date_realisation_audit']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="required">Heure début</label>
                                    <input type="time" name="heure_debut_reali_audit" class="form-control"
                                           value="<?php echo htmlspecialchars($fiche['heure_debut_reali_audit']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="required">Heure fin</label>
                                    <input type="time" name="heure_fin_reali_audit" class="form-control"
                                           value="<?php echo htmlspecialchars($fiche['heure_fin_reali_audit']); ?>" required>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($fiche['nomprocessus'])): ?>
                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label>Processus/Activité:</label>
                                    <input type="text" class="form-control"
                                           value="<?php echo htmlspecialchars($fiche['codeprocessus'] . ' - ' . $fiche['nomprocessus']); ?>"
                                           readonly>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php if (!empty($fiche['auditeur'])): ?>
                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label>Auditeurs:</label>
                                    <input type="text" class="form-control"
                                           value="<?php echo htmlspecialchars($fiche['auditeur']); ?>"
                                           readonly>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Section 2: Champs de l'audit -->
                <div class="card card-section">
                    <div class="card-header">
                        <h3 class="card-title mb-0"><i class="fas fa-clipboard-list mr-2"></i>CHAMPS DE L'AUDIT</h3>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label class="required">RÉFÉRENTIEL D'AUDIT</label>
                                    <textarea name="referentiel_audit" class="form-control" rows="3" required><?php
                                        echo isset($bilan['referentiel_audit']) ? htmlspecialchars($bilan['referentiel_audit']) :
                                            (!empty($fiche['exigence_audit']) ? htmlspecialchars($fiche['exigence_audit']) :
                                            "4.4 SM et ses processus\n6.1 Actions face aux risques et opportunités\n8.1 Planification et maîtrise opérationnelles");
                                    ?></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label class="required">ACTIVITÉ AUDITÉE</label>
                                    <textarea name="activite_audite" class="form-control" rows="3" required><?php
                                        echo isset($bilan['activite_audite']) ? htmlspecialchars($bilan['activite_audite']) :
                                            (!empty($fiche['nomprocessus']) ?
                                            htmlspecialchars($fiche['codeprocessus'] . ' - ' . $fiche['nomprocessus']) :
                                            'Activité spécifique');
                                    ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 3: Personnes rencontrées -->
                <div class="card card-section">
                    <div class="card-header">
                        <h3 class="card-title mb-0"><i class="fas fa-users mr-2"></i>PERSONNES RENCONTRÉES</h3>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="required">Personnes rencontrées</label>
                                    <select name="personne_rencontre[]" id="personne_rencontre" class="form-control select2" multiple required>
                                        <?php
                                        $selected_personnes = isset($bilan['personne_rencontre']) ?
                                            explode(', ', $bilan['personne_rencontre']) : [];
                                        ?>
                                        <?php foreach ($personnes as $personne): ?>
                                            <option value="<?php echo htmlspecialchars($personne['personne_rencontre']); ?>"
                                                <?php echo in_array($personne['personne_rencontre'], $selected_personnes) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($personne['personne_rencontre']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="required">Fonctions</label>
                                    <select name="fonction[]" id="fonction" class="form-control select2" multiple required>
                                        <?php
                                        $selected_fonctions = isset($bilan['fonction']) ?
                                            explode(', ', $bilan['fonction']) : [];
                                        ?>
                                        <?php foreach ($fonctions as $fonction): ?>
                                            <option value="<?php echo htmlspecialchars($fonction); ?>"
                                                <?php echo in_array($fonction, $selected_fonctions) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($fonction); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong>Important:</strong> L'ordre de sélection des fonctions doit correspondre à l'ordre de sélection des personnes.
                        </div>
                    </div>
                </div>

                <!-- Section 4: Bilan audit -->
                <div class="card card-section">
                    <div class="card-header">
                        <h3 class="card-title mb-0"><i class="fas fa-chart-bar mr-2"></i>BILAN AUDIT</h3>
                    </div>
                    <div class="card-body">
                        <div class="warning-message">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong>FONCTIONNEMENT DE LA SUPPRESSION :</strong><br>
                            • <strong>Suppr 1 (Bouton rouge)</strong> : Décrémente le compteur dans le bilan général<br>
                            • <strong>Suppr 2 (Bouton jaune)</strong> : Supprime définitivement la ligne des détails<br>
                            • <strong>Important</strong> : Cliquez d'abord sur le bouton rouge, puis sur le bouton jaune
                        </div>

                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="required">Points Forts (PF)</label>
                                    <div class="input-group">
                                        <input type="number" name="nbre_pf" id="nbre_pf" class="form-control count-input-pf"
                                               min="0" value="<?php echo htmlspecialchars($fiche['nbre_pf']); ?>" required
                                               onchange="updateDynamicTables()">
                                        <div class="input-group-append"><span class="input-group-text"><i class="fas fa-thumbs-up text-success"></i></span></div>
                                    </div>
                                    <small class="text-muted">Nombre actuel: <?php echo count($points_forts); ?></small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="required">Pistes d'Amélioration (PA)</label>
                                    <div class="input-group">
                                        <input type="number" name="nbre_pa" id="nbre_pa" class="form-control count-input-pa"
                                               min="0" value="<?php echo htmlspecialchars($fiche['nbre_pa']); ?>" required
                                               onchange="updateDynamicTables()">
                                        <div class="input-group-append"><span class="input-group-text"><i class="fas fa-chart-line text-secondary"></i></span></div>
                                    </div>
                                    <small class="text-muted">Nombre actuel: <?php echo count($points_amelioration); ?></small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="required">Points Sensibles (PS)</label>
                                    <div class="input-group">
                                        <input type="number" name="nbre_ps" id="nbre_ps" class="form-control count-input-ps"
                                               min="0" value="<?php echo htmlspecialchars($fiche['nbre_ps']); ?>" required
                                               onchange="updateDynamicTables()">
                                        <div class="input-group-append"><span class="input-group-text"><i class="fas fa-exclamation-triangle text-warning"></i></span></div>
                                    </div>
                                    <small class="text-muted">Nombre actuel: <?php echo count($points_sensibles); ?></small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="required">Non-Conformités (NC)</label>
                                    <div class="input-group">
                                        <input type="number" name="nbre_nc" id="nbre_nc" class="form-control count-input-nc"
                                               min="0" value="<?php echo htmlspecialchars($fiche['nbre_nc']); ?>" required
                                               onchange="updateDynamicTables()">
                                        <div class="input-group-append"><span class="input-group-text"><i class="fas fa-times-circle text-danger"></i></span></div>
                                    </div>
                                    <small class="text-muted">Nombre actuel: <?php echo count($non_conformites); ?></small>
                                </div>
                            </div>
                        </div>

                        <input type="hidden" id="ids_to_delete_pf" name="ids_to_delete_pf" value="">
                        <input type="hidden" id="ids_to_delete_pa" name="ids_to_delete_pa" value="">
                        <input type="hidden" id="ids_to_delete_ps" name="ids_to_delete_ps" value="">
                        <input type="hidden" id="ids_to_delete_nc" name="ids_to_delete_nc" value="">

                        <!-- Tableau Points Forts -->
                        <div id="table_pf_section" style="display: <?php echo !empty($points_forts) ? 'block' : 'none'; ?>;">
                            <h5>
                                <i class="fas fa-thumbs-up text-success mr-2"></i>
                                SAISIE DES POINTS FORTS (PF)
                                <span class="badge badge-success ml-2" id="count_pf_badge"><?php echo count($points_forts); ?></span>
                            </h5>
                            <div class="table-responsive">
                                <table class="table table-bordered table-striped dynamic-table" id="table_pf">
                                    <thead>
                                        <tr>
                                            <th width="10%">ID</th>
                                            <th width="5%">N°</th>
                                            <th width="15%">Type</th>
                                            <th>Description du Point Fort</th>
                                            <th width="15%">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbody_pf">
                                        <?php foreach ($points_forts as $index => $point): ?>
                                        <tr id="row_pf_<?php echo $point['idsaisir_bilan']; ?>" data-id="<?php echo $point['idsaisir_bilan']; ?>">
                                            <td class="row-id id-exists"><?php echo $point['idsaisir_bilan']; ?></td>
                                            <td class="row-number"><?php echo $index + 1; ?></td>
                                            <td>
                                                <input type="hidden" name="idsaisir_bilan_pf[]" value="<?php echo $point['idsaisir_bilan']; ?>">
                                                <input type="text" name="typeconstant_pf[]" value="PF" class="form-control" readonly>
                                            </td>
                                            <td>
                                                <textarea name="saisir_pf[]" class="form-control" rows="2" required><?php echo htmlspecialchars($point['saisir_pf']); ?></textarea>
                                            </td>
                                            <td class="text-center action-buttons">
                                                <button type="button" class="btn btn-sm btn-danger delete-btn-step1"
                                                        onclick="markForDeletion('pf', <?php echo $index + 1; ?>, '<?php echo $point['idsaisir_bilan']; ?>')">
                                                    <i class="fas fa-minus-circle"></i> Suppr 1
                                                </button>
                                                <button type="button" class="btn btn-sm btn-warning delete-btn-step2"
                                                        onclick="deletePermanently('pf', <?php echo $index + 1; ?>, '<?php echo $point['idsaisir_bilan']; ?>')" style="display:none;">
                                                    <i class="fas fa-trash"></i> Suppr 2
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Tableau Pistes d'Amélioration -->
                        <div id="table_pa_section" style="display: <?php echo !empty($points_amelioration) ? 'block' : 'none'; ?>;">
                            <h5>
                                <i class="fas fa-chart-line text-secondary mr-2"></i>
                                SAISIE DES PISTES D'AMÉLIORATION (PA)
                                <span class="badge badge-secondary ml-2" id="count_pa_badge"><?php echo count($points_amelioration); ?></span>
                            </h5>
                            <div class="alert-note">
                                <i class="fas fa-info-circle"></i> Pas d'obligation d'action corrective par l'audité
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-striped dynamic-table" id="table_pa">
                                    <thead>
                                        <tr>
                                            <th width="10%">ID</th>
                                            <th width="5%">N°</th>
                                            <th width="15%">Type</th>
                                            <th>Description de la Piste d'Amélioration</th>
                                            <th width="15%">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbody_pa">
                                        <?php foreach ($points_amelioration as $index => $point): ?>
                                        <tr id="row_pa_<?php echo $point['idsaisir_bilan']; ?>" data-id="<?php echo $point['idsaisir_bilan']; ?>">
                                            <td class="row-id id-exists"><?php echo $point['idsaisir_bilan']; ?></td>
                                            <td class="row-number"><?php echo $index + 1; ?></td>
                                            <td>
                                                <input type="hidden" name="idsaisir_bilan_pa[]" value="<?php echo $point['idsaisir_bilan']; ?>">
                                                <input type="text" name="typeconstant_pa[]" value="PA" class="form-control" readonly>
                                            </td>
                                            <td>
                                                <textarea name="saisir_pa[]" class="form-control" rows="2" required><?php echo htmlspecialchars($point['saisir_ps']); ?></textarea>
                                            </td>
                                            <td class="text-center action-buttons">
                                                <button type="button" class="btn btn-sm btn-danger delete-btn-step1"
                                                        onclick="markForDeletion('pa', <?php echo $index + 1; ?>, '<?php echo $point['idsaisir_bilan']; ?>')">
                                                    <i class="fas fa-minus-circle"></i> Suppr 1
                                                </button>
                                                <button type="button" class="btn btn-sm btn-warning delete-btn-step2"
                                                        onclick="deletePermanently('pa', <?php echo $index + 1; ?>, '<?php echo $point['idsaisir_bilan']; ?>')" style="display:none;">
                                                    <i class="fas fa-trash"></i> Suppr 2
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Tableau Points Sensibles -->
                        <div id="table_ps_section" style="display: <?php echo !empty($points_sensibles) ? 'block' : 'none'; ?>;">
                            <h5>
                                <i class="fas fa-exclamation-triangle text-warning mr-2"></i>
                                SAISIE DES POINTS SENSIBLES (PS)
                                <span class="badge badge-warning ml-2" id="count_ps_badge"><?php echo count($points_sensibles); ?></span>
                            </h5>
                            <div class="alert-note">
                                <i class="fas fa-exclamation-circle"></i> Obligation d'action corrective par l'audité
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-striped dynamic-table" id="table_ps">
                                    <thead>
                                        <tr>
                                            <th width="10%">ID</th>
                                            <th width="5%">N°</th>
                                            <th width="12%">Type</th>
                                            <th>Description du Point Sensible</th>
                                            <th width="22%">Exigence(s) concernée(s)</th>
                                            <th width="15%">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbody_ps">
                                        <?php foreach ($points_sensibles as $index => $point): ?>
                                        <tr id="row_ps_<?php echo $point['idsaisir_bilan']; ?>" data-id="<?php echo $point['idsaisir_bilan']; ?>">
                                            <td class="row-id id-exists"><?php echo $point['idsaisir_bilan']; ?></td>
                                            <td class="row-number"><?php echo $index + 1; ?></td>
                                            <td>
                                                <input type="hidden" name="idsaisir_bilan_ps[]" value="<?php echo $point['idsaisir_bilan']; ?>">
                                                <input type="text" name="typeconstant_ps[]" value="PS" class="form-control" readonly>
                                            </td>
                                            <td>
                                                <textarea name="saisir_ps[]" class="form-control" rows="2" required><?php echo htmlspecialchars($point['saisir_ps']); ?></textarea>
                                            </td>
                                            <td>
                                                <textarea name="exigence_ps[]" class="form-control" rows="2" required><?php echo htmlspecialchars($point['exigence_ps']); ?></textarea>
                                            </td>
                                            <td class="text-center action-buttons">
                                                <button type="button" class="btn btn-sm btn-danger delete-btn-step1"
                                                        onclick="markForDeletion('ps', <?php echo $index + 1; ?>, '<?php echo $point['idsaisir_bilan']; ?>')">
                                                    <i class="fas fa-minus-circle"></i> Suppr 1
                                                </button>
                                                <button type="button" class="btn btn-sm btn-warning delete-btn-step2"
                                                        onclick="deletePermanently('ps', <?php echo $index + 1; ?>, '<?php echo $point['idsaisir_bilan']; ?>')" style="display:none;">
                                                    <i class="fas fa-trash"></i> Suppr 2
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Tableau Non-Conformités -->
                        <div id="table_nc_section" style="display: <?php echo !empty($non_conformites) ? 'block' : 'none'; ?>;">
                            <h5>
                                <i class="fas fa-times-circle text-danger mr-2"></i>
                                SAISIE DES NON-CONFORMITÉS (NC)
                                <span class="badge badge-danger ml-2" id="count_nc_badge"><?php echo count($non_conformites); ?></span>
                            </h5>
                            <div class="alert-note">
                                <i class="fas fa-exclamation-circle"></i> Avec obligation d'action corrective par l'audité
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-striped dynamic-table" id="table_nc">
                                    <thead>
                                        <tr>
                                            <th width="10%">ID</th>
                                            <th width="5%">N°</th>
                                            <th width="12%">Type</th>
                                            <th>Description de la Non-Conformité</th>
                                            <th width="18%">Exigence(s) concernée(s)</th>
                                            <th width="15%">Nouveau Risque Identifié</th>
                                            <th width="15%">Preuve(s)</th>
                                            <th width="15%">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbody_nc">
                                        <?php foreach ($non_conformites as $index => $point): ?>
                                        <tr id="row_nc_<?php echo $point['idsaisir_bilan']; ?>" data-id="<?php echo $point['idsaisir_bilan']; ?>">
                                            <td class="row-id id-exists"><?php echo $point['idsaisir_bilan']; ?></td>
                                            <td class="row-number"><?php echo $index + 1; ?></td>
                                            <td>
                                                <input type="hidden" name="idsaisir_bilan_nc[]" value="<?php echo $point['idsaisir_bilan']; ?>">
                                                <input type="text" name="typeconstant_nc[]" value="NC" class="form-control" readonly>
                                            </td>
                                            <td>
                                                <textarea name="saisir_nc[]" class="form-control" rows="2" required><?php echo htmlspecialchars($point['saisir_nc']); ?></textarea>
                                            </td>
                                            <td>
                                                <textarea name="exigence_nc[]" class="form-control" rows="2" required><?php echo htmlspecialchars($point['exigence_nc']); ?></textarea>
                                            </td>
                                            <td>
                                                <textarea name="nouvo_risque_nc[]" class="form-control" rows="2"><?php echo htmlspecialchars($point['nouvo_risque_nc']); ?></textarea>
                                            </td>
                                            <td>
                                                <textarea name="preuve_nc[]" class="form-control" rows="2" required><?php echo htmlspecialchars($point['preuve_nc']); ?></textarea>
                                            </td>
                                            <td class="text-center action-buttons">
                                                <button type="button" class="btn btn-sm btn-danger delete-btn-step1"
                                                        onclick="markForDeletion('nc', <?php echo $index + 1; ?>, '<?php echo $point['idsaisir_bilan']; ?>')">
                                                    <i class="fas fa-minus-circle"></i> Suppr 1
                                                </button>
                                                <button type="button" class="btn btn-sm btn-warning delete-btn-step2"
                                                        onclick="deletePermanently('nc', <?php echo $index + 1; ?>, '<?php echo $point['idsaisir_bilan']; ?>')" style="display:none;">
                                                    <i class="fas fa-trash"></i> Suppr 2
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Boutons d'action -->
                <div class="card">
                    <div class="card-body text-center">
                        <a href="fiche_synthese_audit.php" class="btn btn-secondary btn-lg mr-3">
                            <i class="fas fa-arrow-left"></i> Annuler
                        </a>
                        <button type="submit" class="btn btn-success btn-lg mr-3" onclick="return validateForm()">
                            <i class="fas fa-save"></i> Enregistrer les modifications
                        </button>
                        <?php if ($isAdmin): ?>
                            <?php if (isset($fiche['pac_valide']) && $fiche['pac_valide'] === 'Oui'): ?>
                                <button type="button" class="btn btn-outline-success btn-lg" disabled>
                                    <i class="fas fa-check-double"></i> PAC déjà alimenté
                                </button>
                            <?php else: ?>
                                <button type="button" class="btn btn-primary btn-lg" onclick="enregistrerEtValiderPAC()">
                                    <i class="fas fa-clipboard-check"></i> Enregistrer &amp; valider le PAC (Comité)
                                </button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </section>
</div>

<?php include("pied.php"); ?>

<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- Select2 JS -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<!-- SweetAlert2 JS -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    // Jeton CSRF pour la validation du PAC
    const CSRF_TOKEN = "<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>";
    const CURRENT_FICHE_ID = "<?php echo (int)$idfichesynthese; ?>";

    // Enregistre la fiche (modifications) PUIS valide le PAC, en une seule action.
    // Le formulaire est soumis à update_fiche_synthese_dynamic.php avec valider_pac=1,
    // qui enregistre d'abord les modifications, puis alimente le PAC sur les données fraîches.
    function enregistrerEtValiderPAC() {
        Swal.fire({
            title: 'Enregistrer et valider le PAC ?',
            html: "Les modifications seront d'abord enregistrées, puis les constats (PA, PS, NC) seront transmis au Plan d'Amélioration Continue. Action réservée au comité et irréversible.",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#03224c',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Oui, enregistrer et transmettre',
            cancelButtonText: 'Annuler'
        }).then((r) => {
            if (!r.isConfirmed) return;
            if (!validateForm()) return;                 // mêmes contrôles que l'enregistrement
            document.getElementById('valider_pac').value = '1';
            document.getElementById('ficheForm').submit();
        });
    }

    // Données existantes pour l'édition - avec IDs convertis en chaînes
    const existingData = {
        pf: <?php echo json_encode(array_values($points_forts), JSON_NUMERIC_CHECK); ?>,
        pa: <?php echo json_encode(array_values($points_amelioration), JSON_NUMERIC_CHECK); ?>,
        ps: <?php echo json_encode(array_values($points_sensibles), JSON_NUMERIC_CHECK); ?>,
        nc: <?php echo json_encode(array_values($non_conformites), JSON_NUMERIC_CHECK); ?>
    };

    let idsToDelete = { pf: [], pa: [], ps: [], nc: [] };
    let markedForDeletion = {};

    // Ordre de sélection personnes/fonctions, initialisé depuis les données enregistrées
    const STORED_PERSONNES = <?php echo json_encode(isset($bilan['personne_rencontre']) && $bilan['personne_rencontre'] !== '' ? array_map('trim', explode(',', $bilan['personne_rencontre'])) : [], JSON_UNESCAPED_UNICODE); ?>;
    const STORED_FONCTIONS = <?php echo json_encode(isset($bilan['fonction']) && $bilan['fonction'] !== '' ? array_map('trim', explode(',', $bilan['fonction'])) : [], JSON_UNESCAPED_UNICODE); ?>;
    let ordrePersonnes = STORED_PERSONNES.slice();
    let ordreFonctions = STORED_FONCTIONS.slice();

    $(document).ready(function() {
        $('.select2').select2({ placeholder: "Sélectionnez...", allowClear: true });

        $('#personne_rencontre')
            .on('select2:select', function(e) { ordrePersonnes.push(e.params.data.id); })
            .on('select2:unselect', function(e) { ordrePersonnes = ordrePersonnes.filter(v => v !== e.params.data.id); });
        $('#fonction')
            .on('select2:select', function(e) { ordreFonctions.push(e.params.data.id); })
            .on('select2:unselect', function(e) { ordreFonctions = ordreFonctions.filter(v => v !== e.params.data.id); });

        updateBadges();
    });

    // Injecte les personnes et fonctions dans l'ordre réel de sélection (pairage correct)
    function injectOrderedSelections() {
        const form = document.getElementById('ficheForm');
        form.querySelectorAll('.ordered-injected').forEach(e => e.remove());

        const persVals = ordrePersonnes.length ? ordrePersonnes : ($('#personne_rencontre').val() || []);
        const foncVals = ordreFonctions.length ? ordreFonctions : ($('#fonction').val() || []);

        document.getElementById('personne_rencontre').removeAttribute('name');
        document.getElementById('fonction').removeAttribute('name');

        const addHidden = (name, value) => {
            const inp = document.createElement('input');
            inp.type = 'hidden'; inp.name = name; inp.value = value; inp.className = 'ordered-injected';
            form.appendChild(inp);
        };
        persVals.forEach(v => addHidden('personne_rencontre[]', v));
        foncVals.forEach(v => addHidden('fonction[]', v));
    }

    function updateBadges() {
        $('#count_pf_badge').text($('#tbody_pf tr').length);
        $('#count_pa_badge').text($('#tbody_pa tr').length);
        $('#count_ps_badge').text($('#tbody_ps tr').length);
        $('#count_nc_badge').text($('#tbody_nc tr').length);
    }

    // Suppr 1 : Marquer pour suppression (décrémenter le compteur)
    function markForDeletion(type, rowNumber, existingId) {
        const exists = existingData[type].some(item => item.idsaisir_bilan == existingId);
        if (!exists) {
            Swal.fire({ title: 'Erreur!', html: `L'ID <strong>${existingId}</strong> n'existe pas dans les données de type ${type.toUpperCase()}.`, icon: 'error', confirmButtonColor: '#dc3545' });
            return;
        }

        const countInput = document.getElementById('nbre_' + type);
        const requestedCount = parseInt(countInput.value) || 0;

        Swal.fire({
            title: 'Suppr 1 : Marquer pour suppression',
            html: `<div class="text-left">
                   <p>Cette action va décrémenter le compteur <strong>${type.toUpperCase()}</strong> et marquer la ligne pour suppression.</p>
                   <p class="text-muted">ID: <strong>${existingId}</strong> — Ligne: <strong>${rowNumber}</strong></p>
                   </div>`,
            icon: 'warning', showCancelButton: true,
            confirmButtonColor: '#dc3545', cancelButtonColor: '#6c757d',
            confirmButtonText: 'Continuer', cancelButtonText: 'Annuler', width: 500
        }).then((result) => {
            if (result.isConfirmed) {
                if (rowNumber <= requestedCount && requestedCount > 0) {
                    countInput.value = requestedCount - 1;
                }
                markedForDeletion[`${type}_${existingId}`] = { type: type, rowNumber: rowNumber, existingId: existingId };
                $(`#row_${type}_${existingId} .delete-btn-step1`).hide();
                $(`#row_${type}_${existingId} .delete-btn-step2`).show();
                $(`#row_${type}_${existingId}`).addClass('table-danger');
                Swal.fire({ title: 'Marquée pour suppression!', html: `Cliquez sur le bouton jaune "Suppr 2" pour supprimer définitivement.`, icon: 'success', confirmButtonColor: '#03224c', timer: 3000 });
            }
        });
    }

    // Suppr 2 : Supprimer définitivement
    function deletePermanently(type, rowNumber, existingId) {
        const exists = existingData[type].some(item => item.idsaisir_bilan == existingId);
        if (!exists) {
            Swal.fire({ title: 'Erreur!', html: `L'ID <strong>${existingId}</strong> n'existe pas dans les données.`, icon: 'error', confirmButtonColor: '#dc3545' });
            return;
        }

        Swal.fire({
            title: 'Suppr 2 : Suppression définitive',
            html: `<div class="text-left">
                   <p>Supprime définitivement la ligne de la base de données (irréversible).</p>
                   <p class="text-danger">ID à supprimer: <strong>${existingId}</strong> — Type: <strong>${type.toUpperCase()}</strong></p>
                   </div>`,
            icon: 'warning', showCancelButton: true,
            confirmButtonColor: '#ffc107', cancelButtonColor: '#6c757d',
            confirmButtonText: 'Supprimer définitivement', cancelButtonText: 'Annuler', width: 500
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({ title: 'Suppression en cours...', allowOutsideClick: false, didOpen: () => { Swal.showLoading(); } });
                $.ajax({
                    url: 'ajax_delete_detail_row.php',
                    type: 'POST',
                    data: { idsaisir_bilan: existingId, idfichesynthese: CURRENT_FICHE_ID },
                    dataType: 'json',
                    success: function(response) {
                        Swal.close();
                        if (response.success) {
                            $(`#row_${type}_${existingId}`).remove();
                            delete markedForDeletion[`${type}_${existingId}`];
                            removeFromExistingData(type, existingId);
                            renumberRows(type);
                            updateBadges();
                            Swal.fire({ title: 'Supprimée définitivement!', html: `ID: <strong>${existingId}</strong>`, icon: 'success', confirmButtonColor: '#03224c', timer: 3000 });
                        } else {
                            Swal.fire({ title: 'Erreur de suppression!', html: `${response.message || 'La suppression a échoué'}`, icon: 'error', confirmButtonColor: '#dc3545' });
                        }
                    },
                    error: function(xhr, status, error) {
                        Swal.close();
                        Swal.fire({ title: 'Erreur de connexion!', html: `Erreur: ${error}`, icon: 'error', confirmButtonColor: '#dc3545' });
                    }
                });
            }
        });
    }

    function removeFromExistingData(type, idToRemove) {
        if (existingData[type]) {
            existingData[type] = existingData[type].filter(item => String(item.idsaisir_bilan) !== String(idToRemove));
        }
    }

    function renumberRows(type) {
        const rows = $(`#tbody_${type} tr`);
        rows.each(function(index) {
            const newNumber = index + 1;
            $(this).find('.row-number').text(newNumber);
            if (type === 'pf') {
                $(this).find('textarea[name="saisir_pf[]"]').attr('placeholder', `Description du point fort ${newNumber}`);
            } else if (type === 'pa') {
                $(this).find('textarea[name="saisir_pa[]"]').attr('placeholder', `Description de la piste d'amélioration ${newNumber}`);
            } else if (type === 'ps') {
                $(this).find('textarea[name="saisir_ps[]"]').attr('placeholder', `Description du point sensible ${newNumber}`);
                $(this).find('textarea[name="exigence_ps[]"]').attr('placeholder', `Exigence(s) concernée(s) pour le point sensible ${newNumber}`);
            } else if (type === 'nc') {
                $(this).find('textarea[name="saisir_nc[]"]').attr('placeholder', `Description de la non-conformité ${newNumber}`);
                $(this).find('textarea[name="exigence_nc[]"]').attr('placeholder', `Exigence(s) concernée(s) pour la NC ${newNumber}`);
                $(this).find('textarea[name="nouvo_risque_nc[]"]').attr('placeholder', `Nouveau risque identifié pour la NC ${newNumber}`);
                $(this).find('textarea[name="preuve_nc[]"]').attr('placeholder', `Preuve(s) de la NC ${newNumber}`);
            }
        });
    }

    function updateDynamicTables() {
        const types = ['pf', 'pa', 'ps', 'nc'];
        types.forEach(type => {
            const countInput = document.getElementById('nbre_' + type);
            if (!countInput) return;
            const requestedCount = parseInt(countInput.value) || 0;
            const existingCount = existingData[type] ? existingData[type].length : 0;
            const section = document.getElementById('table_' + type + '_section');
            if (requestedCount > 0 || existingCount > 0) {
                section.style.display = 'block';
            } else {
                section.style.display = 'none';
                return;
            }
            if (requestedCount > existingCount) {
                addNewRows(type, requestedCount - existingCount);
            }
        });
        updateBadges();
    }

    function addNewRows(type, numberOfNewRows) {
        const tableBody = document.getElementById('tbody_' + type);
        if (!tableBody) return;
        let label = type.toUpperCase();
        let currentRowCount = tableBody.rows.length;

        for (let i = 0; i < numberOfNewRows; i++) {
            const newRowNumber = currentRowCount + i + 1;
            const tempId = 'new_' + type + '_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
            let row = '';
            if (type === 'pf') {
                row = `
                    <tr id="row_${type}_${tempId}" data-id="${tempId}">
                        <td class="row-id id-new">Nouveau</td>
                        <td class="row-number">${newRowNumber}</td>
                        <td><input type="text" name="typeconstant_pf[]" value="${label}" class="form-control" readonly></td>
                        <td><textarea name="saisir_pf[]" class="form-control" rows="2" placeholder="Description du point fort ${newRowNumber}" required></textarea></td>
                        <td class="text-center action-buttons">
                            <button type="button" class="btn btn-sm btn-danger" onclick="deleteNewRow('${type}', '${tempId}', ${newRowNumber})"><i class="fas fa-trash"></i> Supprimer</button>
                        </td>
                    </tr>`;
            } else if (type === 'pa') {
                row = `
                    <tr id="row_${type}_${tempId}" data-id="${tempId}">
                        <td class="row-id id-new">Nouveau</td>
                        <td class="row-number">${newRowNumber}</td>
                        <td><input type="text" name="typeconstant_pa[]" value="${label}" class="form-control" readonly></td>
                        <td><textarea name="saisir_pa[]" class="form-control" rows="2" placeholder="Description de la piste d'amélioration ${newRowNumber}" required></textarea></td>
                        <td class="text-center action-buttons">
                            <button type="button" class="btn btn-sm btn-danger" onclick="deleteNewRow('${type}', '${tempId}', ${newRowNumber})"><i class="fas fa-trash"></i> Supprimer</button>
                        </td>
                    </tr>`;
            } else if (type === 'ps') {
                row = `
                    <tr id="row_${type}_${tempId}" data-id="${tempId}">
                        <td class="row-id id-new">Nouveau</td>
                        <td class="row-number">${newRowNumber}</td>
                        <td><input type="text" name="typeconstant_ps[]" value="${label}" class="form-control" readonly></td>
                        <td><textarea name="saisir_ps[]" class="form-control" rows="2" placeholder="Description du point sensible ${newRowNumber}" required></textarea></td>
                        <td><textarea name="exigence_ps[]" class="form-control" rows="2" placeholder="Exigence(s) concernée(s) pour le point sensible ${newRowNumber}" required></textarea></td>
                        <td class="text-center action-buttons">
                            <button type="button" class="btn btn-sm btn-danger" onclick="deleteNewRow('${type}', '${tempId}', ${newRowNumber})"><i class="fas fa-trash"></i> Supprimer</button>
                        </td>
                    </tr>`;
            } else if (type === 'nc') {
                row = `
                    <tr id="row_${type}_${tempId}" data-id="${tempId}">
                        <td class="row-id id-new">Nouveau</td>
                        <td class="row-number">${newRowNumber}</td>
                        <td><input type="text" name="typeconstant_nc[]" value="${label}" class="form-control" readonly></td>
                        <td><textarea name="saisir_nc[]" class="form-control" rows="2" placeholder="Description de la non-conformité ${newRowNumber}" required></textarea></td>
                        <td><textarea name="exigence_nc[]" class="form-control" rows="2" placeholder="Exigence(s) concernée(s) pour la NC ${newRowNumber}" required></textarea></td>
                        <td><textarea name="nouvo_risque_nc[]" class="form-control" rows="2" placeholder="Nouveau risque identifié pour la NC ${newRowNumber}"></textarea></td>
                        <td><textarea name="preuve_nc[]" class="form-control" rows="2" placeholder="Preuve(s) de la NC ${newRowNumber}" required></textarea></td>
                        <td class="text-center action-buttons">
                            <button type="button" class="btn btn-sm btn-danger" onclick="deleteNewRow('${type}', '${tempId}', ${newRowNumber})"><i class="fas fa-trash"></i> Supprimer</button>
                        </td>
                    </tr>`;
            }
            tableBody.insertAdjacentHTML('beforeend', row);
        }
    }

    function deleteNewRow(type, tempId, rowNumber) {
        const countInput = document.getElementById('nbre_' + type);
        const requestedCount = parseInt(countInput.value) || 0;
        Swal.fire({
            title: 'Supprimer la nouvelle ligne',
            text: 'Voulez-vous vraiment supprimer cette nouvelle ligne ?',
            icon: 'warning', showCancelButton: true,
            confirmButtonColor: '#dc3545', cancelButtonColor: '#6c757d',
            confirmButtonText: 'Supprimer', cancelButtonText: 'Annuler'
        }).then((result) => {
            if (result.isConfirmed) {
                if (requestedCount > 0) { countInput.value = requestedCount - 1; }
                $(`#row_${type}_${tempId}`).remove();
                renumberRows(type);
                updateBadges();
                Swal.fire({ title: 'Supprimée!', text: 'La nouvelle ligne a été supprimée.', icon: 'success', confirmButtonColor: '#03224c' });
            }
        });
    }

    function validateForm() {
        const pendingCount = Object.keys(markedForDeletion).length;
        if (pendingCount > 0) {
            Swal.fire({ title: 'Suppressions en attente', html: `Il y a ${pendingCount} ligne(s) marquée(s). Cliquez d'abord sur les boutons jaunes "Suppr 2".`, icon: 'warning', confirmButtonColor: '#03224c' });
            return false;
        }
        const personnes = $('#personne_rencontre').val();
        const fonctions = $('#fonction').val();
        if (personnes && fonctions && personnes.length !== fonctions.length) {
            Swal.fire({ icon: 'warning', title: 'Incohérence détectée', text: 'Le nombre de personnes doit correspondre au nombre de fonctions.', confirmButtonColor: '#03224c' });
            return false;
        }
        const nbre = { pf: parseInt($('#nbre_pf').val()) || 0, pa: parseInt($('#nbre_pa').val()) || 0, ps: parseInt($('#nbre_ps').val()) || 0, nc: parseInt($('#nbre_nc').val()) || 0 };
        const current = { pf: $('#tbody_pf tr').length, pa: $('#tbody_pa tr').length, ps: $('#tbody_ps tr').length, nc: $('#tbody_nc tr').length };
        const libelle = { pf: 'Points Forts', pa: "Pistes d'Amélioration", ps: 'Points Sensibles', nc: 'Non-Conformités' };
        for (const t of ['pf','pa','ps','nc']) {
            if (current[t] < nbre[t]) {
                Swal.fire({ icon: 'error', title: 'Erreur de saisie', html: `Le nombre de ${libelle[t]} (${current[t]}) est inférieur au nombre indiqué (${nbre[t]}).`, confirmButtonColor: '#03224c' });
                return false;
            }
        }
        let hasEmpty = false;
        const checkFields = [
            ['saisir_pf[]', nbre.pf], ['saisir_pa[]', nbre.pa],
            ['saisir_ps[]', nbre.ps], ['exigence_ps[]', nbre.ps],
            ['saisir_nc[]', nbre.nc], ['exigence_nc[]', nbre.nc], ['preuve_nc[]', nbre.nc]
        ];
        checkFields.forEach(([name, n]) => {
            $(`textarea[name="${name}"]`).each(function(index) {
                if (index < n && $(this).val().trim() === '') { hasEmpty = true; $(this).addClass('is-invalid'); }
                else { $(this).removeClass('is-invalid'); }
            });
        });
        if (hasEmpty) {
            Swal.fire({ icon: 'error', title: 'Champs obligatoires manquants', text: 'Veuillez remplir tous les champs obligatoires (en rouge).', confirmButtonColor: '#03224c' });
            return false;
        }
        // Tout est valide : soumettre les personnes/fonctions dans l'ordre de sélection
        injectOrderedSelections();
        return true;
    }
</script>
</body>
</html>
<?php
} else {
    echo '<div class="alert alert-danger">ID de fiche non fourni.</div>';
}
?>