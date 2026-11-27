<?php
// Récupérer les données pour les modales
$piloteprocessus = $pdo->query("SELECT CONCAT(personnel_anac.nomag, ' ', personnel_anac.prenag) AS piloteprocessus
    FROM personnel_anac
    ORDER BY (CONCAT(personnel_anac.nomag, ' ', personnel_anac.prenag)) ASC")->fetchAll(PDO::FETCH_ASSOC);

$sponsorprocessus = $pdo->query("SELECT CONCAT(personnel_anac.nomag, ' ', personnel_anac.prenag) AS sponsorprocessus
    FROM personnel_anac
    ORDER BY (CONCAT(personnel_anac.nomag, ' ', personnel_anac.prenag)) ASC")->fetchAll(PDO::FETCH_ASSOC);

$copiloteprocessus = $pdo->query("SELECT CONCAT(personnel_anac.nomag, ' ', personnel_anac.prenag) AS copiloteprocessus
    FROM personnel_anac
    ORDER BY (CONCAT(personnel_anac.nomag, ' ', personnel_anac.prenag)) ASC")->fetchAll(PDO::FETCH_ASSOC);

$servicesList = $pdo->query("SELECT service_anac.codeserv, service_anac.libserv, service_anac.abrevserv, direction_anac.codedirec, direction_anac.libdirec
    FROM `service_anac`
    LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
    WHERE service_anac.codeserv!=1")->fetchAll(PDO::FETCH_ASSOC);
?>

<!-- Modal Origine Source -->
<div class="modal fade" id="modalOrigine" tabindex="-1" role="dialog" aria-labelledby="modalOrigineLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalOrigineLabel" style="font-size: 24px; font-weight: bold;">AJOUTER UNE NOUVELLE ORIGINE DE SOURCE</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formOrigine" method="POST">
                    <input type="hidden" name="action" value="add_origine">
                    <input type="hidden" name="numat" value="<?php echo $numat; ?>">
                    <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s'); ?>">
                    <div class="form-group">
                        <label style="font-size: 18px;">Source: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="source" class="form-control" required placeholder="Ex: Audit interne" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Code source: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="code_source" class="form-control" required placeholder="Ex: AUD-INT" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="modal-footer" style="border-top: 2px solid white;">
                        <button type="button" class="btn btn-danger" data-dismiss="modal" style="font-size: 18px;">Fermer</button>
                        <button type="submit" class="btn btn-success" style="background-color: white; color: green; font-size: 18px; font-weight: bold;">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Processus -->
<div class="modal fade" id="modalProcessus" tabindex="-1" role="dialog" aria-labelledby="modalProcessusLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalProcessusLabel" style="font-size: 24px; font-weight: bold;">AJOUTER UN NOUVEAU PROCESSUS</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formProcessus" method="POST">
                    <input type="hidden" name="action" value="add_processus">
                    <input type="hidden" name="numat" value="<?php echo $numat; ?>">
                    <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s'); ?>">
                    
                    <div class="form-group">
                        <label style="font-size: 18px;">Nom du Processus: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="nomprocessus" class="form-control" required placeholder="Ex: Gestion des documents" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Code Processus: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="codeprocessus" class="form-control" required placeholder="Ex: GDOC" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Pilote du Processus: <i style="color:red;font-weight:bold">*</i></label>
                        <select name="piloteprocessus" class="form-control select2" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                            <option value="">Sélectionner un pilote</option>
                            <?php foreach ($piloteprocessus as $pilote): ?>
                                <option value="<?php echo htmlspecialchars($pilote['piloteprocessus']); ?>">
                                    <?php echo htmlspecialchars($pilote['piloteprocessus']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Sponsor du Processus:</label>
                        <select name="sponsorprocessus" class="form-control select2" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                            <option value="">Sélectionner un sponsor</option>
                            <?php foreach ($sponsorprocessus as $sponsor): ?>
                                <option value="<?php echo htmlspecialchars($sponsor['sponsorprocessus']); ?>">
                                    <?php echo htmlspecialchars($sponsor['sponsorprocessus']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Co-pilote du Processus:</label>
                        <select name="copiloteprocessus" class="form-control select2" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                            <option value="">Sélectionner un co-pilote</option>
                            <?php foreach ($copiloteprocessus as $copilote): ?>
                                <option value="<?php echo htmlspecialchars($copilote['copiloteprocessus']); ?>">
                                    <?php echo htmlspecialchars($copilote['copiloteprocessus']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Service: <i style="color:red;font-weight:bold">*</i></label>
                        <select name="codeserv" class="form-control select2" id="codeservAdd" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                            <option value="">Sélectionner un service</option>
                            <?php foreach ($servicesList as $service): ?>
                                <option value="<?php echo htmlspecialchars($service['codeserv']); ?>"
                                        data-abrevserv="<?php echo htmlspecialchars($service['abrevserv']); ?>"
                                        data-libdirec="<?php echo htmlspecialchars($service['libdirec']); ?>">
                                    <?php echo htmlspecialchars($service['libserv']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Abréviation:</label>
                        <input type="text" class="form-control" id="abrevservAdd" readonly style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Direction:</label>
                        <input type="text" class="form-control" id="libdirecAdd" readonly style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="modal-footer" style="border-top: 2px solid white;">
                        <button type="button" class="btn btn-danger" data-dismiss="modal" style="font-size: 18px;">Fermer</button>
                        <button type="submit" class="btn btn-success" style="background-color: white; color: green; font-size: 18px; font-weight: bold;">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Responsable -->
<div class="modal fade" id="modalResponsable" tabindex="-1" role="dialog" aria-labelledby="modalResponsableLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalResponsableLabel" style="font-size: 24px; font-weight: bold;">AJOUTER UN NOUVEAU RESPONSABLE</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formResponsable" method="POST">
                    <input type="hidden" name="action" value="add_responsable">
                    <input type="hidden" name="numat" value="<?php echo $numat; ?>">
                    <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s'); ?>">
                    <div class="form-group">
                        <label style="font-size: 18px;">Responsable: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="responsable" class="form-control" required placeholder="Ex: Responsable SMQ" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="modal-footer" style="border-top: 2px solid white;">
                        <button type="button" class="btn btn-danger" data-dismiss="modal" style="font-size: 18px;">Fermer</button>
                        <button type="submit" class="btn btn-success" style="background-color: white; color: green; font-size: 18px; font-weight: bold;">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Collaborateur -->
<div class="modal fade" id="modalCollaborateur" tabindex="-1" role="dialog" aria-labelledby="modalCollaborateurLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalCollaborateurLabel" style="font-size: 24px; font-weight: bold;">AJOUTER UN NOUVEAU COLLABORATEUR</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formCollaborateur" method="POST">
                    <input type="hidden" name="action" value="add_collaborateur">
                    <input type="hidden" name="numat" value="<?php echo $numat; ?>">
                    <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s'); ?>">
                    <div class="form-group">
                        <label style="font-size: 18px;">Collaborateur: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="collaborateur" class="form-control" required placeholder="Ex: Collaborateur SMQ" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="modal-footer" style="border-top: 2px solid white;">
                        <button type="button" class="btn btn-danger" data-dismiss="modal" style="font-size: 18px;">Fermer</button>
                        <button type="submit" class="btn btn-success" style="background-color: white; color: green; font-size: 18px; font-weight: bold;">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Gestion de l'envoi AJAX pour tous les formulaires modaux
$(document).ready(function() {
    // Fonction pour gérer l'envoi AJAX
    function handleAjaxSubmit(form, selectId, valueField, textField, modalId) {
        form.on('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            
            $.ajax({
                url: 'saveajax_plan_amelioration.php',
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function(response) {
                    console.log('Réponse reçue:', response);
                    
                    if (response.success) {
                        // Fermer la modal
                        $(modalId).modal('hide');
                        
                        // Réinitialiser le formulaire
                        form[0].reset();
                        
                        // Mettre à jour la liste déroulante
                        const select = $('#' + selectId);
                        const newOption = new Option(response.data.text, response.data.value, true, true);
                        select.append(newOption).trigger('change');
                        
                        // Afficher message de succès
                        Swal.fire({
                            icon: 'success',
                            title: 'Succès',
                            text: response.message,
                            confirmButtonColor: '#03224c',
                            timer: 3000
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Erreur',
                            text: response.message,
                            confirmButtonColor: '#03224c'
                        });
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Erreur AJAX:', error);
                    Swal.fire({
                        icon: 'error',
                        title: 'Erreur',
                        text: 'Une erreur est survenue lors de l\'enregistrement: ' + error,
                        confirmButtonColor: '#03224c'
                    });
                }
            });
        });
    }

    // Appliquer l'AJAX à tous les formulaires modaux
    handleAjaxSubmit($('#formOrigine'), 'selectOrigine', 'idorigine_source', 'source', '#modalOrigine');
    handleAjaxSubmit($('#formProcessus'), 'selectProcessus', 'idprocessus', 'nomprocessus', '#modalProcessus');
    handleAjaxSubmit($('#formResponsable'), 'selectResponsable', 'idresponsable', 'responsable', '#modalResponsable');
    handleAjaxSubmit($('#formCollaborateur'), 'selectCollaborateurs', 'idresponsable', 'collaborateur', '#modalCollaborateur');

    // Gestion automatique des champs pour la modal processus
    $('#codeservAdd').on('change', function() {
        const selectedOption = $(this).find('option:selected');
        const abrevserv = selectedOption.data('abrevserv');
        const libdirec = selectedOption.data('libdirec');
        $('#abrevservAdd').val(abrevserv || '');
        $('#libdirecAdd').val(libdirec || '');
    });
});
</script>