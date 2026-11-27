<?php
require_once('login-form/identifier.php');          // démarre la session applicative + auth (en premier)
require_once(__DIR__ . '/security_fiche_synthese.php'); // se greffe dessus sans redémarrer la session
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// En production : ne pas afficher les erreurs (A05)
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// A07 : page protégée
fs_require_auth(false);
$numat = $_SESSION['numat'] ?? '';

// A03/A04 : validation stricte des paramètres
$idrepartition = fs_valid_id($_GET['idrepartition'] ?? null);
$idplan        = fs_valid_id($_GET['idplan'] ?? null);
$date          = isset($_GET['date']) ? $_GET['date'] : '';
$heureDebut    = isset($_GET['heureDebut']) ? $_GET['heureDebut'] : '';
$heureFin      = isset($_GET['heureFin']) ? $_GET['heureFin'] : '';

if ($idrepartition === false || $idplan === false) {
    echo '<div class="alert alert-danger">Paramètres invalides. Retour à <a href="fiche_synthese_audit.php">la liste</a>.</div>';
    include("pied.php");
    exit;
}

// Récupérer les informations de la répartition (requête préparée)
$sql_repartition = "SELECT
                        pr.*,
                        ps.nomprocessus,
                        ps.codeprocessus,
                        ps.piloteprocessus,
                        ps.copiloteprocessus,
                        CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit,
                        na.objectif_audit,
                        pa.criteres_audit
                    FROM plan_audit_interne_repartition_smq pr
                    LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
                    LEFT JOIN plan_audit_interne_smq pai ON pai.idplan_audit_interne = pr.idplan_audit_interne
                    LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pai.idnotification_audit
                    LEFT JOIN programme_audit_smq pa ON pa.idprogramme_audit = pai.idprogramme_audit
                    WHERE pr.idreparation_plan_audit = ? AND pr.idplan_audit_interne = ?";

$stmt_repartition = $pdo->prepare($sql_repartition);
$stmt_repartition->execute([$idrepartition, $idplan]);
$repartition = $stmt_repartition->fetch(PDO::FETCH_ASSOC);

if (!$repartition) {
    echo '<div class="alert alert-danger">Répartition non trouvée. Retour à <a href="fiche_synthese_audit.php">la liste</a>.</div>';
    include("pied.php");
    exit;
}

// Empêcher l'accès au formulaire si une fiche existe déjà pour cette répartition
$stmt_exist = $pdo->prepare("SELECT COUNT(*) FROM fiche_synthese_audit_smq WHERE idreparation_plan_audit = ?");
$stmt_exist->execute([$idrepartition]);
if ((int)$stmt_exist->fetchColumn() > 0) {
    echo '<div class="alert alert-warning">Une fiche de synthèse a déjà été saisie pour cette répartition. Retour à <a href="fiche_synthese_audit.php">la liste</a>.</div>';
    include("pied.php");
    exit;
}

// Liste des personnes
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
    <title>Saisie de Fiche de Synthèse</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/css/bootstrap.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
.select2-container--default .select2-selection--multiple .select2-selection__choice {
    background-color: #03224c !important; border-color: #03224c !important; color: white !important; font-weight: bold; padding: 3px 8px;
}
.select2-container--default .select2-selection--multiple .select2-selection__choice__remove { color: white !important; margin-right: 5px; }
.select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover { color: #ffc107 !important; background-color: transparent !important; }
.select2-container--default.select2-container--focus .select2-selection--multiple { border-color: #03224c !important; }
.select2-container--default .select2-results__option--highlighted[aria-selected] { background-color: #03224c !important; color: white !important; }
.select2-container--default .select2-results__option[aria-selected=true] { background-color: #1e4a8e !important; color: white !important; }
        .card-section { border: 2px solid #03224c; border-radius: 10px; margin-bottom: 2rem; }
        .card-section .card-header { background: linear-gradient(135deg, #03224c, #1e4a8e); color: white; border-radius: 8px 8px 0 0 !important; }
        .count-input { font-weight: bold; text-align: center; font-size: 1.2rem; }
        .count-input-pf { background-color: #d4edda; color: #155724; border-color: #c3e6cb; }
        .count-input-pa { background-color: #e2e3e5; color: #383d41; border-color: #d6d8db; }
        .count-input-ps { background-color: #fff3cd; color: #856404; border-color: #ffeaa7; }
        .count-input-nc { background-color: #f8d7da; color: #721c24; border-color: #f5c6cb; }
        .dynamic-table { font-size: 0.9rem; }
        .dynamic-table th { background-color: #f8f9fa; font-weight: bold; }
        .required:after { content: " *"; color: red; }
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
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <center><strong>SAISIE DE FICHE DE SYNTHÈSE D'AUDIT</strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <form method="POST" action="save_fiche_synthese_complete.php" id="ficheForm">
                <?php echo fs_csrf_field(); ?>
                <input type="hidden" name="numat" value="<?php echo htmlspecialchars($numat, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="datesaizi" value="<?php echo date('Y-m-d H:i:s'); ?>">
                <input type="hidden" name="idplan_audit_interne" value="<?php echo (int)$idplan; ?>">
                <input type="hidden" name="idrepartition_plan_audit" value="<?php echo (int)$idrepartition; ?>">

                <div class="card card-section">
                    <div class="card-header">
                        <h3 class="card-title mb-0"><i class="fas fa-info-circle mr-2"></i>INFORMATIONS DE LA RÉPARTITION</h3>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info">
                            <strong>Informations de la répartition:</strong><br>
                            N° Audit: <span class="badge badge-info"><?php echo htmlspecialchars($repartition['numero_audit'], ENT_QUOTES, 'UTF-8'); ?></span><br>
                            ID Plan: <span class="badge badge-info"><?php echo (int)$idplan; ?></span>
                            ID Répartition: <span class="badge badge-info"><?php echo (int)$idrepartition; ?></span>
                        </div>

                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="required">Date réalisation audit</label>
                                    <input type="date" name="date_realisation_audit" class="form-control" value="<?php echo htmlspecialchars($date, ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="required">Heure début</label>
                                    <input type="time" name="heure_debut_reali_audit" class="form-control" value="<?php echo htmlspecialchars($heureDebut, ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="required">Heure fin</label>
                                    <input type="time" name="heure_fin_reali_audit" class="form-control" value="<?php echo htmlspecialchars($heureFin, ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($repartition['nomprocessus'])): ?>
                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label>Processus/Activité:</label>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($repartition['codeprocessus'] . ' - ' . $repartition['nomprocessus'], ENT_QUOTES, 'UTF-8'); ?>" readonly>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php if (!empty($repartition['auditeur'])): ?>
                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label>Auditeurs:</label>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($repartition['auditeur'], ENT_QUOTES, 'UTF-8'); ?>" readonly>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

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
                                        echo !empty($repartition['exigence_audit']) ? htmlspecialchars($repartition['exigence_audit'], ENT_QUOTES, 'UTF-8') :
                                            "4.4 SM et ses processus\n6.1 Actions face aux risques et opportunités\n8.1 Planification et maîtrise opérationnelles";
                                    ?></textarea>
                                    <small class="text-muted">Référentiel(s) ou norme(s) auditée(s)</small>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label class="required">ACTIVITÉ AUDITÉE</label>
                                    <textarea name="activite_audite" class="form-control" rows="3" required><?php
                                        echo !empty($repartition['nomprocessus']) ?
                                            htmlspecialchars($repartition['codeprocessus'] . ' - ' . $repartition['nomprocessus'], ENT_QUOTES, 'UTF-8') :
                                            'Activité spécifique';
                                    ?></textarea>
                                    <small class="text-muted">Description de l'activité ou du processus audité</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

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
                                        <?php foreach ($personnes as $personne): ?>
                                            <option value="<?php echo htmlspecialchars($personne['personne_rencontre'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($personne['personne_rencontre'], ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="text-muted">Sélectionnez une ou plusieurs personnes</small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="required">Fonctions</label>
                                    <select name="fonction[]" id="fonction" class="form-control select2" multiple required>
                                        <?php foreach ($fonctions as $fonction): ?>
                                            <option value="<?php echo htmlspecialchars($fonction, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($fonction, ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="text-muted">Sélectionnez les fonctions correspondantes (même ordre que les personnes)</small>
                                </div>
                            </div>
                        </div>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong>Important:</strong> L'ordre de sélection des fonctions doit correspondre à l'ordre de sélection des personnes.
                        </div>
                    </div>
                </div>

                <div class="card card-section">
                    <div class="card-header">
                        <h3 class="card-title mb-0"><i class="fas fa-chart-bar mr-2"></i>BILAN AUDIT</h3>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="required">Points Forts (PF)</label>
                                    <input type="number" name="nbre_pf" id="nbre_pf" class="form-control count-input-pf" min="0" value="0" required onchange="updateDynamicTables()">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="required">Pistes d'Amélioration (PA)</label>
                                    <input type="number" name="nbre_pa" id="nbre_pa" class="form-control count-input-pa" min="0" value="0" required onchange="updateDynamicTables()">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="required">Points Sensibles (PS)</label>
                                    <input type="number" name="nbre_ps" id="nbre_ps" class="form-control count-input-ps" min="0" value="0" required onchange="updateDynamicTables()">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="required">Non-Conformités (NC)</label>
                                    <input type="number" name="nbre_nc" id="nbre_nc" class="form-control count-input-nc" min="0" value="0" required onchange="updateDynamicTables()">
                                </div>
                            </div>
                        </div>

                        <div id="table_pf_section" style="display: none;">
                            <h5><i class="fas fa-thumbs-up text-success mr-2"></i>SAISIE DES POINTS FORTS (PF)</h5>
                            <div class="table-responsive">
                                <table class="table table-bordered table-striped dynamic-table" id="table_pf">
                                    <thead><tr><th width="20%">Type</th><th>Description du Point Fort</th></tr></thead>
                                    <tbody id="tbody_pf"></tbody>
                                </table>
                            </div>
                        </div>

                        <div id="table_pa_section" style="display: none;">
                            <h5><i class="fas fa-chart-line text-secondary mr-2"></i>SAISIE DES PISTES D'AMÉLIORATION (PA)</h5>
                            <div class="alert alert-info"><i class="fas fa-info-circle"></i> Pas d'obligation d'action corrective par l'audité</div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-striped dynamic-table" id="table_pa">
                                    <thead><tr><th width="20%">Type</th><th>Description de la Piste d'Amélioration</th></tr></thead>
                                    <tbody id="tbody_pa"></tbody>
                                </table>
                            </div>
                        </div>

                        <div id="table_ps_section" style="display: none;">
                            <h5><i class="fas fa-exclamation-triangle text-warning mr-2"></i>SAISIE DES POINTS SENSIBLES (PS)</h5>
                            <div class="alert alert-warning"><i class="fas fa-exclamation-circle"></i> Obligation d'action corrective par l'audité</div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-striped dynamic-table" id="table_ps">
                                    <thead><tr><th width="15%">Type</th><th>Description du Point Sensible</th><th width="30%">Exigence(s) concernée(s)</th></tr></thead>
                                    <tbody id="tbody_ps"></tbody>
                                </table>
                            </div>
                        </div>

                        <div id="table_nc_section" style="display: none;">
                            <h5><i class="fas fa-times-circle text-danger mr-2"></i>SAISIE DES NON-CONFORMITÉS (NC)</h5>
                            <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> Avec obligation d'action corrective par l'audité</div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-striped dynamic-table" id="table_nc">
                                    <thead><tr><th width="15%">Type</th><th>Description de la Non-Conformité</th><th width="25%">Exigence(s) concernée(s)</th><th width="20%">Nouveau Risque Identifié</th><th width="20%">Preuve(s)</th></tr></thead>
                                    <tbody id="tbody_nc"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-body text-center">
                        <a href="fiche_synthese_audit.php" class="btn btn-secondary btn-lg mr-3"><i class="fas fa-arrow-left"></i> Annuler & Retour</a>
                        <button type="submit" class="btn btn-success btn-lg" onclick="return validateForm()"><i class="fas fa-save"></i> Enregistrer la Fiche Complète</button>
                    </div>
                </div>
            </form>
        </div>
    </section>
</div>

<?php include("pied.php"); ?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    // Suivi de l'ORDRE DE SÉLECTION (Select2 soumet sinon dans l'ordre du DOM = alphabétique)
    let ordrePersonnes = [];
    let ordreFonctions = [];

    $(document).ready(function() {
        $('.select2').select2({ placeholder: "Sélectionnez...", allowClear: true });

        $('#personne_rencontre')
            .on('select2:select', function(e) { ordrePersonnes.push(e.params.data.id); })
            .on('select2:unselect', function(e) { ordrePersonnes = ordrePersonnes.filter(v => v !== e.params.data.id); });
        $('#fonction')
            .on('select2:select', function(e) { ordreFonctions.push(e.params.data.id); })
            .on('select2:unselect', function(e) { ordreFonctions = ordreFonctions.filter(v => v !== e.params.data.id); });

        updateDynamicTables();
    });

    // Injecte les personnes et fonctions dans l'ordre réel de sélection (pairage correct)
    function injectOrderedSelections() {
        const form = document.getElementById('ficheForm');
        form.querySelectorAll('.ordered-injected').forEach(e => e.remove());

        // Repli : si le suivi est vide, utiliser l'ordre courant de Select2
        const persVals = ordrePersonnes.length ? ordrePersonnes : ($('#personne_rencontre').val() || []);
        const foncVals = ordreFonctions.length ? ordreFonctions : ($('#fonction').val() || []);

        // Empêcher la soumission dans l'ordre du DOM : retirer le name des <select>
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

    function updateDynamicTables() {
        updateTable('pf', 'PF');
        updateTable('pa', 'PA');
        updateTable('ps', 'PS');
        updateTable('nc', 'NC');
    }

    // Champs texte (name=...[]) à préserver pour chaque type de constat
    const FIELDS = {
        pf: ['saisir_pf'],
        pa: ['saisir_pa'],
        ps: ['saisir_ps', 'exigence_ps'],
        nc: ['saisir_nc', 'exigence_nc', 'nouvo_risque_nc', 'preuve_nc']
    };

    function buildRow(type, label, i) {
        if (type === 'pf') {
            return `<tr><td><input type="text" name="typeconstant_pf[]" value="${label}" class="form-control" readonly></td><td><textarea name="saisir_pf[]" class="form-control" rows="2" placeholder="Description du point fort ${i}" required></textarea></td></tr>`;
        } else if (type === 'pa') {
            return `<tr><td><input type="text" name="typeconstant_pa[]" value="${label}" class="form-control" readonly></td><td><textarea name="saisir_pa[]" class="form-control" rows="2" placeholder="Description de la piste d'amélioration ${i}" required></textarea></td></tr>`;
        } else if (type === 'ps') {
            return `<tr><td><input type="text" name="typeconstant_ps[]" value="${label}" class="form-control" readonly></td><td><textarea name="saisir_ps[]" class="form-control" rows="2" placeholder="Description du point sensible ${i}" required></textarea></td><td><textarea name="exigence_ps[]" class="form-control" rows="2" placeholder="Exigence(s) concernée(s) pour le point sensible ${i}" required></textarea></td></tr>`;
        } else if (type === 'nc') {
            return `<tr><td><input type="text" name="typeconstant_nc[]" value="${label}" class="form-control" readonly></td><td><textarea name="saisir_nc[]" class="form-control" rows="2" placeholder="Description de la non-conformité ${i}" required></textarea></td><td><textarea name="exigence_nc[]" class="form-control" rows="2" placeholder="Exigence(s) concernée(s) pour la NC ${i}" required></textarea></td><td><textarea name="nouvo_risque_nc[]" class="form-control" rows="2" placeholder="Nouveau risque identifié pour la NC ${i}"></textarea></td><td><textarea name="preuve_nc[]" class="form-control" rows="2" placeholder="Preuve(s) de la NC ${i}" required></textarea></td></tr>`;
        }
        return '';
    }

    function updateTable(type, label) {
        const count = parseInt(document.getElementById('nbre_' + type).value) || 0;
        const tableBody = document.getElementById('tbody_' + type);
        const section = document.getElementById('table_' + type + '_section');

        // 1. Mémoriser les valeurs déjà saisies (avant reconstruction)
        const saved = {};
        FIELDS[type].forEach(function(name) {
            saved[name] = Array.from(
                tableBody.querySelectorAll('textarea[name="' + name + '[]"]')
            ).map(function(t) { return t.value; });
        });

        // 2. Masquer la section si le nombre est 0
        if (count <= 0) {
            section.style.display = 'none';
            tableBody.innerHTML = '';
            return;
        }
        section.style.display = 'block';

        // 3. Reconstruire les lignes
        let rows = '';
        for (let i = 1; i <= count; i++) {
            rows += buildRow(type, label, i);
        }
        tableBody.innerHTML = rows;

        // 4. Réinjecter les valeurs mémorisées dans les lignes conservées
        FIELDS[type].forEach(function(name) {
            const nodes = tableBody.querySelectorAll('textarea[name="' + name + '[]"]');
            for (let i = 0; i < nodes.length && i < saved[name].length; i++) {
                nodes[i].value = saved[name][i];
            }
        });
    }

    function validateForm() {
        const personnes = $('#personne_rencontre').val();
        const fonctions = $('#fonction').val();
        if (personnes && fonctions && personnes.length !== fonctions.length) {
            Swal.fire({ icon: 'warning', title: 'Incohérence détectée', text: 'Le nombre de personnes rencontrées doit correspondre au nombre de fonctions sélectionnées.', confirmButtonColor: '#03224c' });
            return false;
        }
        const checks = [['nbre_pf', 'saisir_pf[]', 'Points Forts'], ['nbre_pa', 'saisir_pa[]', "Pistes d'Amélioration"], ['nbre_ps', 'saisir_ps[]', 'Points Sensibles'], ['nbre_nc', 'saisir_nc[]', 'Non-Conformités']];
        for (const [countId, name, libelle] of checks) {
            const n = parseInt($('#' + countId).val()) || 0;
            if (n > 0 && $('textarea[name="' + name + '"]').length !== n) {
                Swal.fire({ icon: 'error', title: 'Erreur de saisie', text: 'Le nombre de descriptions de ' + libelle + ' doit correspondre au nombre indiqué.', confirmButtonColor: '#03224c' });
                return false;
            }
        }
        // Tout est valide : soumettre les personnes/fonctions dans l'ordre de sélection
        injectOrderedSelections();
        return true;
    }
</script>
</body>
</html>