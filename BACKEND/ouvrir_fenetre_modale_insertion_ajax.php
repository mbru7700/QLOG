<?php
// Récupérer la liste des pays pour les modales
$pays = $pdo->query("SELECT idpays, nompays FROM pays_adna  GROUP BY nompays ORDER BY nompays")->fetchAll(PDO::FETCH_KEY_PAIR);
?>

<!-- Modal Type d'Incident -->
<div class="modal fade" id="modalTypeIncident" tabindex="-1" role="dialog" aria-labelledby="modalTypeIncidentLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalTypeIncidentLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UN TYPE D'INCIDENT</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formTypeIncident" method="POST">
                    <input type="hidden" name="action" value="add_type_incident">
                    <input type="hidden" name="datesaizi" class="form-control" value="<?php echo date('d/m/Y') . ' à ' . date("H:i", strtotime('now -1 Hour')); ?>" readonly style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    <input type="hidden" value="<?php echo $stat8['numat']; ?>" name="numat">
                    <div class="form-group">
                        <label style="font-size: 18px;">Code Type Incident: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="code_type_incident" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Libellé Type Incident: <i style="color:red;font-weight:bold">*</i></label>
                        <textarea name="libelle_type_incident" required class="form-control" style="color:blue;font-weight:bold" id="libelle_type_incident" placeholder="Obligatoire"></textarea>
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

<!-- Modal Phase de Vol -->
<div class="modal fade" id="modalPhaseVol" tabindex="-1" role="dialog" aria-labelledby="modalPhaseVolLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalPhaseVolLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UNE PHASE DE VOL</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formPhaseVol" method="POST">
                    <input type="hidden" name="action" value="add_phase_vol">
                    <input type="hidden" name="datesaizi" class="form-control" value="<?php echo date('d/m/Y') . ' à ' . date("H:i", strtotime('now -1 Hour')); ?>" readonly style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    <input type="hidden" value="<?php echo $stat8['numat']; ?>" name="numat">
                    <div class="form-group">
                        <label style="font-size: 18px;">Phase de Vol: <i style="color:red;font-weight:bold">*</i></label>
                        <textarea name="phase_vol" class="form-control" required style="color:blue;font-weight:bold" id="phase_vol" placeholder="Obligatoire"></textarea>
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

<!-- Modal Classe d'Événement -->
<div class="modal fade" id="modalClasseEvenement" tabindex="-1" role="dialog" aria-labelledby="modalClasseEvenementLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalClasseEvenementLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UNE CLASSE D'ÉVÉNEMENT</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formClasseEvenement" method="POST">
                    <input type="hidden" name="action" value="add_classe_evenement">
                    <input type="hidden" name="datesaizi" class="form-control" value="<?php echo date('d/m/Y') . ' à ' . date("H:i", strtotime('now -1 Hour')); ?>" readonly style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    <input type="hidden" value="<?php echo $stat8['numat']; ?>" name="numat">
                    <div class="form-group">
                        <label style="font-size: 18px;">Classe d'Événement: <i style="color:red;font-weight:bold">*</i></label>
                        <textarea name="classe_evenement" VALUE="" onKeyUp="javascript:this.value=this.value.toUpperCase();" required placeholder="Obligatoire" style="color:blue;font-weight:bold" class="form-control"></textarea>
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

<!-- Modal Exploitant -->
<div class="modal fade" id="modalExploitant" tabindex="-1" role="dialog" aria-labelledby="modalExploitantLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalExploitantLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UN EXPLOITANT</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formExploitant" method="POST">
                    <input type="hidden" name="action" value="add_exploitant">
                    <div class="form-group">
                        <label style="font-size: 18px;">Nom de l'exploitant: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="nomorga" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Lieu/Ville de residence:<i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="lieuorga" class="form-control" placeholder="Obligatoire" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Adresse:<i style="color:red;font-weight:bold">*</i></label>
                        <textarea name="adresorga" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;"></textarea>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Téléphone:<i style="color:red;font-weight:bold">*</i></label>
                        <input type="tel" name="telorga" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Email:<i style="color:red;font-weight:bold">*</i></label>
                        <input type="email" name="emailorga" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Fax:</label>
                        <input type="text" name="faxorga" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Trigramme:</label>
                        <input type="text" name="trigrorganisme" placeholder="Obligatoire" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;">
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

<!-- Modal Qualité du Notifiant -->
<div class="modal fade" id="modalQualiteNotifiant" tabindex="-1" role="dialog" aria-labelledby="modalQualiteNotifiantLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalQualiteNotifiantLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UNE QUALITE DU NOTIFIANT</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formQualiteNotifiant" method="POST">
                    <input type="hidden" name="action" value="add_qualite_notifiant">
                    <div class="form-group">
                        <label style="font-size: 18px;">Qualité du notifiant: <i style="color:red;font-weight:bold">*</i></label>
                        <textarea name="nomtypeorg" VALUE="" onKeyUp="javascript:this.value=this.value.toUpperCase();" required placeholder="Obligatoire" style="color:blue;font-weight:bold" class="form-control"></textarea>
                    </div>
                    <input type="hidden" name="datesaizi" class="form-control" value="<?php echo date('d/m/Y') . ' à ' . date("H:i", strtotime('now -1 Hour')); ?>" readonly style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    <input type="hidden" value="<?php echo $stat8['numat']; ?>" name="numat">
                    <div class="modal-footer" style="border-top: 2px solid white;">
                        <button type="button" class="btn btn-danger" data-dismiss="modal" style="font-size: 18px;">Fermer</button>
                        <button type="submit" class="btn btn-success" style="background-color: white; color: green; font-size: 18px; font-weight: bold;">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Aérodrome -->
<div class="modal fade" id="modalAerodrome" tabindex="-1" role="dialog" aria-labelledby="modalAerodromeLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalAerodromeLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UN AÉRODROME</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formAerodrome" method="POST">
                    <input type="hidden" name="action" value="add_aerodrome">
                    <div class="form-group">
                        <label style="font-size: 18px;">Indicateur d'emplacement /OACI: <i style="color:red;font-weight:bold">*</i></label>
                        <textarea name="nomaerodrome" placeholder="Obligatoire" required class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;" onKeyUp="javascript:this.value=this.value.toUpperCase();"></textarea>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Situation Géographique: <i style="color:red;font-weight:bold">*</i></label>
                        <select id="idpays_aerodrome" class="form-control" name="idpays" required>
                            <option value="">Choisir Le pays</option>
                            <?php foreach ($pays as $id => $nom): ?>
                                <option value="<?php echo $id; ?>" style="color:BLACK;font-weight:bold"><?php echo htmlspecialchars($nom); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Désignation Aérodrome:</label>
                        <textarea name="designaerodrome" placeholder="Facultatif" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;" onKeyUp="javascript:this.value=this.value.toUpperCase();"></textarea>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Type d'Aérodrome: <i style="color:red;font-weight:bold">*</i></label>
                        <div class="form-check">
                            <div class="radio">
                                <label for="radio1_aerodrome" class="form-check-label">
                                    <input type="radio" id="radio1_aerodrome" name="typeaerodrome" value="International" class="form-check-input" required>
                                    <span style="color:white;font-weight:bold">International</span>
                                </label>
                            </div>
                            <div class="radio">
                                <label for="radio2_aerodrome" class="form-check-label">
                                    <input type="radio" id="radio2_aerodrome" name="typeaerodrome" value="National" class="form-check-input">
                                    <span style="color:white;font-weight:bold">National</span>
                                </label>
                            </div>
                            <div class="radio">
                                <label for="radio3_aerodrome" class="form-check-label">
                                    <input type="radio" id="radio3_aerodrome" name="typeaerodrome" value="Homologué" class="form-check-input">
                                    <span style="color:white;font-weight:bold">Homologué</span>
                                </label>
                            </div>
                            <div class="radio">
                                <label for="radio4_aerodrome" class="form-check-label">
                                    <input type="radio" id="radio4_aerodrome" name="typeaerodrome" value="Non Homologué" class="form-check-input">
                                    <span style="color:white;font-weight:bold">Non Homologué</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="datesaizi" class="form-control" value="<?php echo date('d/m/Y') . ' à ' . date("H:i", strtotime('now -1 Hour')); ?>" readonly style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    <input type="hidden" name="numat" value="<?php echo $stat8['numat']; ?>">
                    <div class="modal-footer" style="border-top: 2px solid white;">
                        <button type="button" class="btn btn-danger" data-dismiss="modal" style="font-size: 18px;">Fermer</button>
                        <button type="submit" class="btn btn-success" style="background-color: white; color: green; font-size: 18px; font-weight: bold;">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Aéronef -->
<div class="modal fade" id="modalAeronef" tabindex="-1" role="dialog" aria-labelledby="modalAeronefLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalAeronefLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UN AÉRONEF</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formAeronef" method="POST">
                    <input type="hidden" name="action" value="add_aeronef">
                    <div class="form-group">
                        <label style="font-size: 18px;">Nature de l'Appareil: <i style="color:red;font-weight:bold">*</i></label>
                        <div>
                            <input type="radio" name="drone" title="Drone" id="Drone" value="OUI" onClick="saisieinactive()">
                            <label for="Drone"><b style="color:RED;font-weight:bold">Cet appareil est un drone</b></label><br>
                            <input type="radio" name="drone" title="Pas_Drone" id="Pas_Drone" value="NON" onClick="saisieactive()" checked="checked">
                            <label for="Pas_Drone" id="textePas_Drone"><b style="color:RED;font-weight:bold">Cet appareil n'est pas un drone</b></label>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6" id="immataeronefGroup">
                            <label style="font-size: 18px;">Immatriculation Aéronef:<i style="color:red;font-weight:bold">*</i></label>
                            <textarea name="immataeronef" required class="form-control" style="color:blue;font-weight:bold" id="immataeronef" placeholder="Saisir le Numéro d'Immatriculation Aéronef"></textarea>
                        </div>
                        <div class="form-group col-md-6" id="nomaeronefGroup">
                            <label style="font-size: 18px;">Type/Modèle de l'Aéronef: <i style="color:red;font-weight:bold">*</i></label>
                            <textarea name="nomaeronef" required class="form-control" style="color:blue;font-weight:bold" placeholder="Obligatoire"></textarea>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6" id="nbremoteurGroup">
                            <label style="font-size: 18px;">Catégorie du Drone:</label>
                            <textarea name="nbremoteur" class="form-control" style="color:blue;font-weight:bold" id="nbremoteur" placeholder="Obligatoire s'il s'agit d'un Drone"></textarea>
                        </div>
                        <div class="form-group col-md-6" id="tonnageGroup">
                            <label style="font-size: 18px;">Tonnage de l'Aéronef:</label>
                            <textarea name="tonnage" class="form-control" style="color:blue;font-weight:bold" placeholder="Facultatif"></textarea>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6" id="numserieGroup">
                            <label style="font-size: 18px;">Numéro de Série:</label>
                            <textarea name="numserie" class="form-control" style="color:blue;font-weight:bold" placeholder="Facultatif"></textarea>
                        </div>
                        <div class="form-group col-md-6" id="enverugurGroup">
                            <label style="font-size: 18px;">Classe du Drone:</label>
                            <textarea name="enverugur" class="form-control" style="color:blue;font-weight:bold" id="enverugur" placeholder="Obligatoire s'il s'agit d'un Drone"></textarea>
                        </div>
                    </div>
                    <input type="hidden" name="datesaizi" class="form-control" value="<?php echo date('d/m/Y') . ' à ' . date("H:i", strtotime('now -1 Hour')); ?>" readonly style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    <input type="hidden" name="numat" value="<?php echo $stat8['numat']; ?>">
                    <div class="modal-footer" style="border-top: 2px solid white;">
                        <button type="button" class="btn btn-danger" data-dismiss="modal" style="font-size: 18px;">Fermer</button>
                        <button type="submit" class="btn btn-success" style="background-color: white; color: green; font-size: 18px; font-weight: bold;">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Espace Aérien -->
<div class="modal fade" id="modalEspaceAerien" tabindex="-1" role="dialog" aria-labelledby="modalEspaceAerienLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalEspaceAerienLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UN ESPACE AÉRIEN</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formEspaceAerien" method="POST">
                    <input type="hidden" name="action" value="add_espace_aerien">
                    <div class="form-group">
                        <label style="font-size: 18px;">Lieu/Espace Aérien: <i style="color:red;font-weight:bold">*</i></label>
                        <textarea name="nomespace_aerien" VALUE="" onKeyUp="javascript:this.value=this.value.toUpperCase();" required placeholder="Obligatoire" style="color:blue;font-weight:bold" class="form-control"></textarea>
                    </div>
                    <input type="hidden" name="datesaizi" class="form-control" value="<?php echo date('d/m/Y') . ' à ' . date("H:i", strtotime('now -1 Hour')); ?>" readonly style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    <input type="hidden" name="numat" value="<?php echo $stat8['numat']; ?>">
                    <div class="modal-footer" style="border-top: 2px solid white;">
                        <button type="button" class="btn btn-danger" data-dismiss="modal" style="font-size: 18px;">Fermer</button>
                        <button type="submit" class="btn btn-success" style="background-color: white; color: green; font-size: 18px; font-weight: bold;">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Origine Événement -->
<div class="modal fade" id="modalOrigineEvenement" tabindex="-1" role="dialog" aria-labelledby="modalOrigineEvenementLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalOrigineEvenementLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UNE ORIGINE D'ÉVÉNEMENT</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formOrigineEvenement" method="POST">
                    <input type="hidden" name="action" value="add_origine_evenement">
                    <div class="form-group">
                        <label style="font-size: 18px;">Nom de l'origine: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="nomorga" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Lieu/Ville :<i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="lieuorga" class="form-control" placeholder="Obligatoire" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Adresse:<i style="color:red;font-weight:bold">*</i></label>
                        <textarea name="adresorga" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;"></textarea>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Téléphone:<i style="color:red;font-weight:bold">*</i></label>
                        <input type="tel" name="telorga" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Email:<i style="color:red;font-weight:bold">*</i></label>
                        <input type="email" name="emailorga" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Fax:</label>
                        <input type="text" name="faxorga" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Trigramme:</label>
                        <input type="text" name="trigrorganisme" placeholder="Obligatoire" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;">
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

<!-- Modal Trajet Arrivée -->
<div class="modal fade" id="modalTrajetArrive" tabindex="-1" role="dialog" aria-labelledby="modalTrajetArriveLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalTrajetArriveLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UN TRAJET D'ARRIVÉE</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formTrajetArrive" method="POST">
                    <input type="hidden" name="action" value="add_trajet_arrive">
                    <div class="form-group">
                        <label style="font-size: 18px;">Nom du trajet d'arrivée: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="nomaerodrome" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Situation Géographique: <i style="color:red;font-weight:bold">*</i></label>
                        <select id="idpays_trajet_arrive" class="form-control" name="idpays" required>
                            <option value="">Choisir Le pays</option>
                            <?php foreach ($pays as $id => $nom): ?>
                                <option value="<?php echo $id; ?>" style="color:BLACK;font-weight:bold"><?php echo htmlspecialchars($nom); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Désignation:</label>
                        <textarea name="designaerodrome" placeholder="Facultatif" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;"></textarea>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Type: <i style="color:red;font-weight:bold">*</i></label>
                        <div class="form-check">
                            <div class="radio">
                                <label for="radio1_trajet_arrive" class="form-check-label">
                                    <input type="radio" id="radio1_trajet_arrive" name="typeaerodrome" value="International" class="form-check-input" required>
                                    <span style="color:white;font-weight:bold">International</span>
                                </label>
                            </div>
                            <div class="radio">
                                <label for="radio2_trajet_arrive" class="form-check-label">
                                    <input type="radio" id="radio2_trajet_arrive" name="typeaerodrome" value="National" class="form-check-input">
                                    <span style="color:white;font-weight:bold">National</span>
                                </label>
                            </div>

                            <div class="radio">
                                <label for="radio3_aerodrome" class="form-check-label">
                                    <input type="radio" id="radio3_aerodrome" name="typeaerodrome" value="Homologué" class="form-check-input">
                                    <span style="color:white;font-weight:bold">Homologué</span>
                                </label>
                            </div>
                            <div class="radio">
                                <label for="radio4_aerodrome" class="form-check-label">
                                    <input type="radio" id="radio4_aerodrome" name="typeaerodrome" value="Non Homologué" class="form-check-input">
                                    <span style="color:white;font-weight:bold">Non Homologué</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="datesaizi" class="form-control" value="<?php echo date('d/m/Y') . ' à ' . date("H:i", strtotime('now -1 Hour')); ?>" readonly style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    <input type="hidden" name="numat" value="<?php echo $stat8['numat']; ?>">
                    <div class="modal-footer" style="border-top: 2px solid white;">
                        <button type="button" class="btn btn-danger" data-dismiss="modal" style="font-size: 18px;">Fermer</button>
                        <button type="submit" class="btn btn-success" style="background-color: white; color: green; font-size: 18px; font-weight: bold;">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Trajet Départ -->
<div class="modal fade" id="modalTrajetDepart" tabindex="-1" role="dialog" aria-labelledby="modalTrajetDepartLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalTrajetDepartLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UN TRAJET DE DÉPART</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formTrajetDepart" method="POST">
                    <input type="hidden" name="action" value="add_trajet_depart">
                    <div class="form-group">
                        <label style="font-size: 18px;">Nom du trajet de départ: <i style="color:red;font-weight:bold">*</i></label>
                        <input type="text" name="nomaerodrome" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Situation Géographique: <i style="color:red;font-weight:bold">*</i></label>
                        <select id="idpays_trajet_depart" class="form-control" name="idpays" required>
                            <option value="">Choisir Le pays</option>
                            <?php foreach ($pays as $id => $nom): ?>
                                <option value="<?php echo $id; ?>" style="color:BLACK;font-weight:bold"><?php echo htmlspecialchars($nom); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Désignation:</label>
                        <textarea name="designaerodrome" placeholder="Facultatif" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;"></textarea>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 18px;">Type: <i style="color:red;font-weight:bold">*</i></label>
                        <div class="form-check">
                            <div class="radio">
                                <label for="radio1_trajet_depart" class="form-check-label">
                                    <input type="radio" id="radio1_trajet_depart" name="typeaerodrome" value="International" class="form-check-input" required>
                                    <span style="color:white;font-weight:bold">International</span>
                                </label>
                            </div>
                            <div class="radio">
                                <label for="radio2_trajet_depart" class="form-check-label">
                                    <input type="radio" id="radio2_trajet_depart" name="typeaerodrome" value="National" class="form-check-input">
                                    <span style="color:white;font-weight:bold">National</span>
                                </label>
                            </div>
                            <div class="radio">
                                <label for="radio3_aerodrome" class="form-check-label">
                                    <input type="radio" id="radio3_aerodrome" name="typeaerodrome" value="Homologué" class="form-check-input">
                                    <span style="color:white;font-weight:bold">Homologué</span>
                                </label>
                            </div>
                            <div class="radio">
                                <label for="radio4_aerodrome" class="form-check-label">
                                    <input type="radio" id="radio4_aerodrome" name="typeaerodrome" value="Non Homologué" class="form-check-input">
                                    <span style="color:white;font-weight:bold">Non Homologué</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="datesaizi" class="form-control" value="<?php echo date('d/m/Y') . ' à ' . date("H:i", strtotime('now -1 Hour')); ?>" readonly style="color:#2060a6; font-weight:bold; font-size: 16px;">
                    <input type="hidden" name="numat" value="<?php echo $stat8['numat']; ?>">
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
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: #03224c; color: white; font-family: Candara;">
            <div class="modal-header" style="border-bottom: 2px solid white;">
                <h5 class="modal-title" id="modalResponsableLabel" style="font-size: 24px; font-weight: bold;">FORMULAIRE D'ENREGISTREMENT D'UN RESPONSABLE D'ÉVÉNEMENT</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; font-size: 28px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formResponsable" method="POST">
                    <input type="hidden" name="action" value="add_responsable">
                    <input type="hidden" name="dateheuresaisi" value="<?php echo date('d-m-Y') . ' à ' . date("H:i:s"); ?>" style="color:blue;font-weight:bold">
                    <input type="hidden" name="iduser" value="<?php echo $stat8['numat']; ?>">
                   
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label style="font-size: 18px;">Nom: <i style="color:red;font-weight:bold">*</i></label>
                            <input type="text" name="nompersoaero" placeholder="Obligatoire" class="form-control" required style="color:#2060a6; font-weight:bold; font-size: 16px;">
                        </div>
                        <div class="form-group col-md-6">
                            <label style="font-size: 18px;">Prénom:</label>
                            <input type="text" name="prenompersoaero" placeholder="Pas Obligatoire" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label style="font-size: 18px;">Date de Naissance:</label>
                            <input type="date" name="datenaispersoaero" placeholder="Pas Obligatoire" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                        </div>
                        <div class="form-group col-md-6">
                            <label style="font-size: 18px;">Lieu de Naissance:</label>
                            <input type="text" name="lieunaispersoaero" placeholder="Pas Obligatoire" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label style="font-size: 18px;">Adresse:</label>
                            <input type="text" name="adresspersoaero" placeholder="Pas Obligatoire" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                        </div>
                        <div class="form-group col-md-6">
                            <label style="font-size: 18px;">Téléphone:</label>
                            <input type="text" name="telpersoaero" placeholder="Pas Obligatoire" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label style="font-size: 18px;">Email:</label>
                            <input type="email" name="mailpersoaero" placeholder="Pas Obligatoire" class="form-control" style="color:#2060a6; font-weight:bold; font-size: 16px;">
                        </div>
                        <div class="form-group col-md-6">
                            <label style="font-size: 18px;">Sexe:</label>
                            <div class="radio">
                                <label>
                                    <input name="sexe" checked="checked" value="Masculin" type="radio" class="ace" />
                                    <span class="lbl" style="color:white;font-weight:bold"> Masculin</span>
                                </label>
                                <label>
                                    <input name="sexe" value="Feminin" type="radio" class="ace" />
                                    <span class="lbl" style="color:white;font-weight:bold"> Féminin</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label style="font-size: 18px;">Nationalité:</label>
                            <select id="IDPAYS" style="color:black;font-weight:bold" class="form-control" name="IDPAYS" data-rel="chosen">
                                <option value="">Choisir Nationalité</option>
                                <?php
                                $stmtPays = $pdo->query("SELECT UCASE(nompays) as nompays, idpays FROM pays_adna GROUP BY nompays ORDER BY nompays");
                                while ($rowPays = $stmtPays->fetch(PDO::FETCH_ASSOC)) {
                                    echo "<option value='{$rowPays['idpays']}'>{$rowPays['nompays']}</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="form-group col-md-6">
                            <label style="font-size: 18px;">Entité: <i style="color:red;font-weight:bold">*</i></label>
                            <select required id="idorga_responsable" class="form-control" name="idorga" style="color:black;font-weight:bold" data-rel="chosen">
                                <option value="">Choisir Entité</option>
                                <?php
                                $stmtOrga = $pdo->query("SELECT idorga, nomorga FROM organisme WHERE nomorga!='' GROUP BY nomorga ORDER BY nomorga");
                                while ($rowOrga = $stmtOrga->fetch(PDO::FETCH_ASSOC)) {
                                    echo "<option value='{$rowOrga['idorga']}'>{$rowOrga['nomorga']}</option>";
                                }
                                ?>
                            </select>
                        </div>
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
                url: 'saveajax.php',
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
                        select.prepend(newOption).trigger('change');
                        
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
    handleAjaxSubmit($('#formTypeIncident'), 'idtype_incident', 'idtype_incident', 'text', '#modalTypeIncident');
    handleAjaxSubmit($('#formPhaseVol'), 'idphase_vol', 'idphase_vol', 'phase_vol', '#modalPhaseVol');
    handleAjaxSubmit($('#formClasseEvenement'), 'idclasse_evenema', 'idclasse_evenema', 'classe_evenement', '#modalClasseEvenement');
    handleAjaxSubmit($('#formExploitant'), 'idorga', 'idorga', 'nomorga', '#modalExploitant');
    handleAjaxSubmit($('#formQualiteNotifiant'), 'idtypeorga_qualite_notifia', 'idtypeorga_qualite_notifia', 'nomtypeorg', '#modalQualiteNotifiant');
    handleAjaxSubmit($('#formAerodrome'), 'idaerodrome', 'idaerodrome', 'nomaerodrome', '#modalAerodrome');
    handleAjaxSubmit($('#formAeronef'), 'selectAeronef', 'idaeronef', 'immataeronef', '#modalAeronef');
    handleAjaxSubmit($('#formEspaceAerien'), 'idespace_aerien', 'idespace_aerien', 'nomespace_aerien', '#modalEspaceAerien');
    handleAjaxSubmit($('#formOrigineEvenement'), 'origine_evenement', 'nomorga', 'nomorga', '#modalOrigineEvenement');
    handleAjaxSubmit($('#formTrajetArrive'), 'trajet_arrive', 'idaerodrome', 'nomaerodrome', '#modalTrajetArrive');
    handleAjaxSubmit($('#formTrajetDepart'), 'trajet_depart', 'idaerodrome', 'nomaerodrome', '#modalTrajetDepart');
    handleAjaxSubmit($('#formResponsable'), 'idpersoaero', 'idpersoaero', 'nom', '#modalResponsable');

    // Fonctions pour la gestion des drones
    window.saisieinactive = function() {
        $('#nbremoteurGroup').show();
        $('#enverugurGroup').show();
        $('#immataeronefGroup label').html('Immatriculation Aéronef:');
    };

    window.saisieactive = function() {
        $('#nbremoteurGroup').hide();
        $('#enverugurGroup').hide();
        $('#immataeronefGroup label').html('Immatriculation Aéronef: <i style="color:red;font-weight:bold">*</i>');
    };

    // Initialisation
    saisieactive();
});
</script>