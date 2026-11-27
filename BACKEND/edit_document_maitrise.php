<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

if (isset($_GET['idmaitrisedoc'])) {
    $idmaitrisedoc = $_GET['idmaitrisedoc'];
    
    // Récupérer les données du document
    $sql = "SELECT * FROM maitrise_doc_smq WHERE idmaitrisedoc = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idmaitrisedoc]);
    $document = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($document) {
        // Récupérer les listes déroulantes
        $services = $pdo->query("SELECT service_anac.codeserv, service_anac.libserv, service_anac.abrevserv, direction_anac.codedirec, direction_anac.libdirec 
                                FROM service_anac 
                                LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec 
                                WHERE service_anac.codeserv!=1 
                                ORDER BY libserv ASC")->fetchAll(PDO::FETCH_ASSOC);

        $domaines = $pdo->query("SELECT iddomaine, nomdomaine, libel_domaine FROM domaine ORDER BY nomdomaine ASC")->fetchAll(PDO::FETCH_ASSOC);

        $processus = $pdo->query("SELECT idprocessus, nomprocessus, codeprocessus, piloteprocessus FROM processus_smq ORDER BY nomprocessus")->fetchAll(PDO::FETCH_ASSOC);

        $natures = $pdo->query("SELECT idnaturedoc, naturedoc, docnature FROM nature_document_smq ORDER BY naturedoc")->fetchAll(PDO::FETCH_ASSOC);

        // Convertir les dates au format YYYY-MM-DD pour les champs date
        $date_creation = $document['date_creation'] ? date('Y-m-d', strtotime($document['date_creation'])) : '';
        $date_revision = $document['date_revision'] ? date('Y-m-d', strtotime($document['date_revision'])) : '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier le Document</title>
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
        .input-group-edit { display: flex; }
        .input-group-edit select { flex: 1; border-right: none; border-top-right-radius: 0; border-bottom-right-radius: 0; }
        .input-group-edit .btn-add-edit { border-top-left-radius: 0; border-bottom-left-radius: 0; background-color: #28a745; color: white; border: 1px solid #28a745; }
        .input-group-edit .btn-add-edit:hover { background-color: #218838; border-color: #1e7e34; }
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
                            <center><strong><b>MODIFICATION DU DOCUMENT N° <?php echo $document['idmaitrisedoc']; ?></b></strong></center>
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
                    <h3 class="card-title mb-0">Formulaire de modification du document</h3>
                    <a href="maitrise_liste_document.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Retour
                    </a>
                </div>
                <div class="card-body">
                    <form method="POST" action="update_document_maitrise.php" enctype="multipart/form-data" id="editDocumentForm">
                        <input type="hidden" name="idmaitrisedoc" value="<?php echo $document['idmaitrisedoc']; ?>">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <!-- Entité avec bouton + -->
                                <div class="form-group">
                                    <label>Entité:</label>
                                    <div class="input-group-edit">
                                        <select name="codeserv" id="selectServiceEdit" class="form-control select2-edit" required>
                                            <option value="">Sélectionner une entité</option>
                                            <?php foreach ($services as $service): ?>
                                                <option value="<?php echo htmlspecialchars($service['codeserv']); ?>"
                                                        data-codedirec="<?php echo htmlspecialchars($service['codedirec']); ?>"
                                                        data-libdirec="<?php echo htmlspecialchars($service['libdirec']); ?>"
                                                        data-abrevserv="<?php echo htmlspecialchars($service['abrevserv']); ?>"
                                                        <?php echo ($document['codeserv'] == $service['codeserv']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($service['libserv']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="button" class="btn btn-add-edit" data-target="#modalService" title="Ajouter une entité">
                                            <i class="fas fa-plus"></i>
                                        </button>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label>Direction:</label>
                                    <input type="text" id="inputDirectionEdit" class="form-control" readonly>
                                </div>

                                <!-- Domaine avec bouton + -->
                                <div class="form-group">
                                    <label>Domaine:</label>
                                    <div class="input-group-edit">
                                        <select name="iddomaine" id="selectDomaineEdit" class="form-control select2-edit" required>
                                            <option value="">Sélectionner un domaine</option>
                                            <?php foreach ($domaines as $domaine): ?>
                                                <option value="<?php echo htmlspecialchars($domaine['iddomaine']); ?>"
                                                        data-libel-domaine="<?php echo htmlspecialchars($domaine['libel_domaine']); ?>"
                                                        <?php echo ($document['iddomaine'] == $domaine['iddomaine']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($domaine['nomdomaine']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="button" class="btn btn-add-edit" data-target="#modalDomaine" title="Ajouter un domaine">
                                            <i class="fas fa-plus"></i>
                                        </button>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label>Libellé Domaine:</label>
                                    <input type="text" id="inputLibelDomaineEdit" class="form-control" readonly>
                                </div>

                                <!-- Processus avec bouton + -->
                                <div class="form-group">
                                    <label>Processus:</label>
                                    <div class="input-group-edit">
                                        <select name="idprocessus" id="selectProcessusEdit" class="form-control select2-edit">
                                            <option value="">Sélectionner un processus</option>
                                            <?php foreach ($processus as $proc): ?>
                                                <option value="<?php echo htmlspecialchars($proc['idprocessus']); ?>"
                                                        data-codeprocessus="<?php echo htmlspecialchars($proc['codeprocessus']); ?>"
                                                        data-piloteprocessus="<?php echo htmlspecialchars($proc['piloteprocessus']); ?>"
                                                        <?php echo ($document['idprocessus'] == $proc['idprocessus']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($proc['nomprocessus']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="button" class="btn btn-add-edit" data-target="#modalProcessus" title="Ajouter un processus">
                                            <i class="fas fa-plus"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Code Processus:</label>
                                    <input type="text" id="inputCodeProcessusEdit" class="form-control" readonly>
                                </div>

                                <div class="form-group">
                                    <label>Pilote Processus:</label>
                                    <input type="text" id="inputPiloteProcessusEdit" class="form-control" readonly>
                                </div>

                                <!-- Nature du Document avec bouton + -->
                                <div class="form-group">
                                    <label>Nature du Document:</label>
                                    <div class="input-group-edit">
                                        <select name="idnaturedoc" id="selectNatureEdit" class="form-control select2-edit" required>
                                            <option value="">Sélectionner une nature</option>
                                            <?php foreach ($natures as $nature): ?>
                                                <option value="<?php echo htmlspecialchars($nature['idnaturedoc']); ?>"
                                                        data-docnature="<?php echo htmlspecialchars($nature['docnature']); ?>"
                                                        <?php echo ($document['idnaturedoc'] == $nature['idnaturedoc']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($nature['naturedoc']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="button" class="btn btn-add-edit" data-target="#modalNature" title="Ajouter une nature">
                                            <i class="fas fa-plus"></i>
                                        </button>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label>Code Nature:</label>
                                    <input type="text" id="inputCodeNatureEdit" class="form-control" readonly>
                                </div>

                                <div class="form-group">
                                    <label>Libellé du Document:</label>
                                    <textarea name="libelle_doc" class="form-control" rows="2" required><?php echo htmlspecialchars($document['libelle_doc']); ?></textarea>
                                </div>

                                <div class="form-group">
                                    <label>Utilisation:</label>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="utilisation" id="utilisationExterneEdit" value="E" <?php echo ($document['utilisation'] == 'E') ? 'checked' : ''; ?> required>
                                        <label class="form-check-label" for="utilisationExterneEdit">Externe</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="utilisation" id="utilisationInterneEdit" value="I" <?php echo ($document['utilisation'] == 'I') ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="utilisationInterneEdit">Interne</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="utilisation" id="utilisationMixteEdit" value="M" <?php echo ($document['utilisation'] == 'M') ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="utilisationMixteEdit">Interne et Externe</label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Numéro du Document:</label>
                                    <input type="text" name="numero_doc" class="form-control" value="<?php echo htmlspecialchars($document['numero_doc']); ?>" readonly>
                                </div>

                                <div class="form-group">
                                    <label>Date de Création:</label>
                                    <input type="date" name="date_creation" class="form-control" value="<?php echo htmlspecialchars($date_creation); ?>" required>
                                </div>

                                <div class="form-group">
                                    <label>Version:</label>
                                    <input type="text" name="version" class="form-control" value="<?php echo htmlspecialchars($document['version']); ?>" required>
                                </div>

                                <div class="form-group">
                                    <label>Date de Révision:</label>
                                    <input type="date" name="date_revision" class="form-control" value="<?php echo htmlspecialchars($date_revision); ?>">
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Action Menée:</label>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="action_mene" id="actionCreerEdit" value="CREER" <?php echo ($document['action_mene'] == 'CREER') ? 'checked' : ''; ?> required>
                                        <label class="form-check-label" for="actionCreerEdit">CREER</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="action_mene" id="actionReviserEdit" value="REVISER" <?php echo ($document['action_mene'] == 'REVISER') ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="actionReviserEdit">REVISER</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="action_mene" id="actionCodifierEdit" value="CODIFIER" <?php echo ($document['action_mene'] == 'CODIFIER') ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="actionCodifierEdit">CODIFIER</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="action_mene" id="actionMaitriseEdit" value="DOCUMENT_MAITRISE" <?php echo ($document['action_mene'] == 'DOCUMENT_MAITRISE') ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="actionMaitriseEdit">DOCUMENT MAITRISE</label>
                                    </div>
                                </div>

                                <div class="form-group" id="joindreDocGroupEdit" style="<?php echo ($document['action_mene'] == 'DOCUMENT_MAITRISE') ? 'display: block;' : 'display: none;'; ?>">
                                    <label>Joindre le Document Codifié:</label>
                                    <?php if ($document['joindre_doc_codifie']): ?>
                                        <div class="alert alert-info">
                                            <i class="fas fa-file-pdf"></i> <?php echo htmlspecialchars($document['joindre_doc_codifie']); ?>
                                            <br>
                                            <small>Choisir un nouveau fichier pour remplacer</small>
                                        </div>
                                    <?php endif; ?>
                                    <input type="file" name="joindre_doc_codifie" class="form-control" accept=".pdf,.doc,.docx">
                                </div>

                                <div class="form-group">
                                    <label>Ancien Code:</label>
                                    <input type="text" name="ancien_code" class="form-control" value="<?php echo htmlspecialchars($document['ancien_code']); ?>">
                                </div>
                            </div>
                        </div>

                        <div class="form-group text-right">
                            <a href="maitrise_liste_document.php" class="btn btn-secondary">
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
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- SweetAlert2 JS -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<!-- Select2 JS -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
$(document).ready(function() {
    // Initialiser Select2 pour les listes déroulantes
    $('.select2-edit').select2({
        width: '100%',
        placeholder: "Rechercher...",
        allowClear: true
    });
    
    // Gestion automatique des champs liés
    function updateLinkedFields() {
        // Service
        const selectedService = $('#selectServiceEdit').find('option:selected');
        $('#inputDirectionEdit').val(selectedService.data('libdirec') || '');
        
        // Domaine
        const selectedDomaine = $('#selectDomaineEdit').find('option:selected');
        $('#inputLibelDomaineEdit').val(selectedDomaine.data('libel-domaine') || '');
        
        // Processus
        const selectedProcessus = $('#selectProcessusEdit').find('option:selected');
        $('#inputCodeProcessusEdit').val(selectedProcessus.data('codeprocessus') || '');
        $('#inputPiloteProcessusEdit').val(selectedProcessus.data('piloteprocessus') || '');
        
        // Nature
        const selectedNature = $('#selectNatureEdit').find('option:selected');
        $('#inputCodeNatureEdit').val(selectedNature.data('docnature') || '');
    }
    
    // Mettre à jour les champs au chargement
    updateLinkedFields();
    
    // Mettre à jour les champs lors des changements
    $('#selectServiceEdit, #selectDomaineEdit, #selectProcessusEdit, #selectNatureEdit').on('change', updateLinkedFields);
    
    // Gestion des boutons "+" pour ouvrir les modales
    $('.btn-add-edit').on('click', function() {
        const targetModal = $(this).data('target');
        $(targetModal).modal('show');
    });
    
    // Gestion de l'affichage du champ fichier
    $('input[name="action_mene"]').change(function() {
        if (this.value === 'DOCUMENT_MAITRISE') {
            $('#joindreDocGroupEdit').show();
        } else {
            $('#joindreDocGroupEdit').hide();
        }
    });
});
</script>

<!-- Inclusion des modales -->
<?php include("modales_documents.php"); ?>

</body>
</html>
<?php
    } else {
        echo '<div class="alert alert-danger">Document non trouvé.</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID de document non fourni.</div>';
}
?>