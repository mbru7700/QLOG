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
?>

<!-- Modal Service -->
<div class="modal fade" id="modalService" tabindex="-1" role="dialog" aria-labelledby="modalServiceLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalServiceLabel" style="font-size: 24px; font-weight: bold;">AJOUTER UNE NOUVELLE ENTITÉ</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formService" method="POST">
                    <input type="hidden" name="action" value="add_service">
                    <div class="form-group">
                        <label style="font-size: 18px;">Libellé: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="libserv" class="form-control" required placeholder="Ex: Service Informatique" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Abréviation: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="abrevserv" class="form-control" required placeholder="Ex: SI" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Direction: <i style="color:red;font-weight:bold">*</i></label>
                        <select name="codedirec" class="form-control select2" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                            <option value="">Sélectionner une direction</option>
                            <?php foreach ($directions as $direction): ?>
                                <option value="<?php echo htmlspecialchars($direction['codedirec']); ?>">
                                    <?php echo htmlspecialchars($direction['libdirec']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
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

<!-- Modal Domaine -->
<div class="modal fade" id="modalDomaine" tabindex="-1" role="dialog" aria-labelledby="modalDomaineLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalDomaineLabel" style="font-size: 24px; font-weight: bold;">AJOUTER UN NOUVEAU DOMAINE</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formDomaine" method="POST">
                    <input type="hidden" name="action" value="add_domaine">
                    <div class="form-group">
                        <label style="font-size: 18px;">Nom du Domaine: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="nomdomaine" class="form-control" required placeholder="Ex: Qualité" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Libellé du Domaine: <i style="color:red;font-weight:bold">*</i></label>
                        <textarea name="libel_domaine" class="form-control" required placeholder="Description du domaine" style="color:#2060a6; font-weight:bold; font-size: 16px;"></textarea>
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
                    <input type="hidden" name="numat" value="<?php echo $stat8['numat']; ?>">
                    <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s', strtotime('-1 hour')); ?>">
                    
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
                        <select name="codeserv" class="form-control select2" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                            <option value="">Sélectionner un service</option>
                            <?php foreach ($services as $service): ?>
                                <option value="<?php echo htmlspecialchars($service['codeserv']); ?>">
                                    <?php echo htmlspecialchars($service['libserv']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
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

<!-- Modal Nature Document -->
<div class="modal fade" id="modalNature" tabindex="-1" role="dialog" aria-labelledby="modalNatureLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalNatureLabel" style="font-size: 24px; font-weight: bold;">AJOUTER UNE NOUVELLE NATURE DE DOCUMENT</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formNature" method="POST">
                    <input type="hidden" name="action" value="add_nature">
                    <input type="hidden" name="numat" value="<?php echo $stat8['numat']; ?>">
                    <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s', strtotime('-1 hour')); ?>">
                    
                    <div class="form-group">
                        <label style="font-size: 18px;">Nature du Document: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="naturedoc" class="form-control" required placeholder="Ex: Formulaire" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Code Nature: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="docnature" class="form-control" required placeholder="Ex: FORM" style="color:#2060a6; font-weight:bold; font-size: 16px;">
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
                url: 'saveajax_documents.php',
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
    handleAjaxSubmit($('#formService'), 'selectService', 'codeserv', 'libserv', '#modalService');
    handleAjaxSubmit($('#formDomaine'), 'selectDomaine', 'iddomaine', 'nomdomaine', '#modalDomaine');
    handleAjaxSubmit($('#formProcessus'), 'selectProcessus', 'idprocessus', 'nomprocessus', '#modalProcessus');
    handleAjaxSubmit($('#formNature'), 'selectNature', 'idnaturedoc', 'naturedoc', '#modalNature');
});
</script>