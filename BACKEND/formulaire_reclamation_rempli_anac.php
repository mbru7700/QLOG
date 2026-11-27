<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");
?>
<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
<!-- /.sidebar-menu -->
</div>
<!-- /.sidebar -->
</aside>
<!-- Content Wrapper -->
<div class="content-wrapper" style="background-color: #f8f9fa;">
    <!-- Content Header -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1 class="text-center" style="font-family: 'Candara', sans-serif; color: #03224c; font-weight: bold; font-size: 2.2rem;">
                        FORMULAIRE DE RÉCLAMATION CLIENT
                    </h1>
                </div>
            </div>
        </div>
    </section>
    <!-- Main Content -->
    <section class="content">
        <div class="container-fluid">
            <!-- Card avec ombre et bordure subtile -->
            <div class="card" style="border-radius: 10px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1); border: none;">
                <!-- En-tête de la carte avec dégradé -->
                <div class="card-header" style="background: linear-gradient(90deg, #03224c 0%, #0056b3 100%); color: white; border-radius: 10px 10px 0 0; padding: 15px;">
                    <div class="d-flex justify-content-between align-items-center">
                        <h3 class="mb-0" style="font-family: 'Candara', sans-serif; font-weight: bold;">
                            <i class="fas fa-file-alt mr-2"></i>Nouvelle Réclamation
                        </h3>
                    </div>
                </div>
                <!-- Corps de la carte -->
                <div class="card-body" style="padding: 25px; background-color: #fefefe;">
                    <!-- Barre de progression -->
                    <div class="progress mb-4" style="height: 6px; border-radius: 3px;">
                        <div id="formProgress" class="progress-bar" role="progressbar" style="width: 0%; background-color: #03224c; border-radius: 3px;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                    <!-- Formulaire -->
                    <form id="reclamationForm" method="POST" action="traitement_reclamation.php" class="needs-validation" novalidate>
                        <!-- Champ caché pour numat -->
                        <input type="hidden" name="numat" value="<?php echo isset($_SESSION['numat']) ? $_SESSION['numat'] : ''; ?>">

                        <!-- Étape 1: Type de demande et Canal utilisé -->
                        <div class="form-step active" id="step1">
                            <div class="row">
                                <div class="col-md-6 mb-4">
                                    <label class="form-label" style="font-weight: 600; color: #03224c; font-size: 1.1rem;">
                                        <i class="fas fa-question-circle mr-1"></i>TYPE DE DEMANDE <span class="text-danger">*</span>
                                    </label>
                                    <div class="d-flex">
                                        <div class="form-check mr-4" style="min-width: 120px;">
                                            <input class="form-check-input" type="radio" name="type_reclamation" id="type_reclamation" value="reclamation" required style="transform: scale(1.2);">
                                            <label class="form-check-label" for="type_reclamation" style="font-weight: 500; cursor: pointer;">
                                                <i class="fas fa-exclamation-triangle mr-1 text-warning"></i>Réclamation
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="type_reclamation" id="type_suggestion" value="suggestion" required style="transform: scale(1.2);">
                                            <label class="form-check-label" for="type_suggestion" style="font-weight: 500; cursor: pointer;">
                                                <i class="fas fa-lightbulb mr-1 text-info"></i>Suggestion
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-4">
                                    <label class="form-label" style="font-weight: 600; color: #03224c; font-size: 1.1rem;">
                                        <i class="fas fa-exchange-alt mr-1"></i>Canal utilisé <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-control custom-select" name="canal_utilise" required style="border: 1px solid #ced4da; border-radius: 5px; padding: 8px 12px; font-size: 1rem;">
                                        <option value="" selected disabled>-- Sélectionnez un canal --</option>
                                        <option value="Accueil">Accueil</option>
                                        <option value="Courrier">Courrier</option>
                                        <option value="E-mail">E-mail</option>
                                        <option value="Formulaire web">Formulaire web</option>
                                        <option value="Téléphone">Téléphone</option>
                                        <option value="Visite">Visite</option>
                                        <option value="Verbal">Verbal</option>
                                        <option value="Ecrit">Écrit</option>
                                    </select>
                                    <div class="invalid-feedback">Veuillez sélectionner un canal.</div>
                                </div>
                            </div>
                            <!-- Bouton Suivant -->
                            <div class="d-flex justify-content-end">
                                <button type="button" class="btn btn-primary" onclick="nextStep(2)" style="background-color: #03224c; border: none; font-weight: 600; padding: 8px 20px;">
                                    Suivant <i class="fas fa-arrow-right ml-1"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Étape 2: Type de réclamation/suggestion -->
                        <div class="form-step" id="step2">
                            <div class="mb-4">
                                <label class="form-label" style="font-weight: 600; color: #03224c; font-size: 1.1rem;">
                                    <i class="fas fa-list-ul mr-1"></i>LA RÉCLAMATION OU SUGGESTION CONCERNÉE <span class="text-danger">*</span>
                                </label>
                                <p class="text-muted mb-3" style="font-size: 0.95rem;">Cochez la ou les cases correspondantes</p>
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="reclamation_accueil_orientation" name="reclamation_accueil_orientation" value="Accueil et orientation à l'ANAC" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="reclamation_accueil_orientation" style="font-weight: 500; cursor: pointer;">
                                                Accueil et orientation à l'ANAC
                                            </label>
                                        </div>
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="reclamation_facturation_paiement" name="reclamation_facturation_paiement" value="Facturation et paiement" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="reclamation_facturation_paiement" style="font-weight: 500; cursor: pointer;">
                                                Facturation et paiement
                                            </label>
                                        </div>
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="reclamation_publication_documents" name="reclamation_publication_documents" value="Publication des documents techniques" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="reclamation_publication_documents" style="font-weight: 500; cursor: pointer;">
                                                Publication des documents techniques
                                            </label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="reclamation_rapports_supervision" name="reclamation_rapports_supervision" value="Rapports de supervision" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="reclamation_rapports_supervision" style="font-weight: 500; cursor: pointer;">
                                                Rapports de supervision
                                            </label>
                                        </div>
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="reclamation_delai_traitement" name="reclamation_delai_traitement" value="Délai de traitement de votre dossier" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="reclamation_delai_traitement" style="font-weight: 500; cursor: pointer;">
                                                Délai de traitement de votre dossier
                                            </label>
                                        </div>
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="reclamation_titres_aeronautiques" name="reclamation_titres_aeronautiques" value="Titres aéronautiques délivrés" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="reclamation_titres_aeronautiques" style="font-weight: 500; cursor: pointer;">
                                                Titres aéronautiques délivrés
                                            </label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="reclamation_interactions_traitement" name="reclamation_interactions_traitement" value="Interactions dans le traitement de votre dossier" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="reclamation_interactions_traitement" style="font-weight: 500; cursor: pointer;">
                                                Interactions dans le traitement
                                            </label>
                                        </div>
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="reclamation_aboutissement_demarche" name="reclamation_aboutissement_demarche" value="Aboutissement de votre démarche" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="reclamation_aboutissement_demarche" style="font-weight: 500; cursor: pointer;">
                                                Aboutissement de votre démarche
                                            </label>
                                        </div>
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="reclamation_autre" name="reclamation_autre" value="Autre" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="reclamation_autre" style="font-weight: 500; cursor: pointer;">
                                                Autre
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <!-- Champ "Autre" masqué -->
                                <div class="mt-3" id="reclamation_autre_champ" style="display: none;">
                                    <label for="reclamation_autre_texte" class="form-label" style="font-weight: 600; color: #03224c; font-size: 1rem;">
                                        Précisez votre réclamation/suggestion
                                    </label>
                                    <textarea class="form-control" id="reclamation_autre_texte" name="reclamation_autre_texte" rows="2" placeholder="Décrivez ici..." style="border: 1px solid #ced4da; border-radius: 5px; resize: none;"></textarea>
                                </div>
                            </div>
                            <!-- Boutons Précédent/Suivant -->
                            <div class="d-flex justify-content-between">
                                <button type="button" class="btn btn-outline-secondary" onclick="prevStep(1)" style="font-weight: 600; padding: 8px 20px;">
                                    <i class="fas fa-arrow-left mr-1"></i> Précédent
                                </button>
                                <button type="button" class="btn btn-primary" onclick="nextStep(3)" style="background-color: #03224c; border: none; font-weight: 600; padding: 8px 20px;">
                                    Suivant <i class="fas fa-arrow-right ml-1"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Étape 3: Type de démarche -->
                        <div class="form-step" id="step3">
                            <div class="mb-4">
                                <label class="form-label" style="font-weight: 600; color: #03224c; font-size: 1.1rem;">
                                    <i class="fas fa-tasks mr-1"></i>POUR QUELLE DÉMARCHE LE CLIENT S'EST-IL ADRESSÉ À L'ANAC? <span class="text-danger">*</span>
                                </label>
                                <p class="text-muted mb-3" style="font-size: 0.95rem;">Cochez la ou les cases correspondantes</p>
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="demarche_autorisations_survol" name="demarche_autorisations_survol" value="Autorisations de survol/atterrissage" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="demarche_autorisations_survol" style="font-weight: 500; cursor: pointer;">
                                                Autorisations de survol/atterrissage
                                            </label>
                                        </div>
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="demarche_certificat_navigabilite" name="demarche_certificat_navigabilite" value="Certificat de navigabilité des aéronefs" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="demarche_certificat_navigabilite" style="font-weight: 500; cursor: pointer;">
                                                Certificat de navigabilité
                                            </label>
                                        </div>
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="demarche_licence_exploitation" name="demarche_licence_exploitation" value="Licence d'exploitation/Certificat de transporteur aérien" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="demarche_licence_exploitation" style="font-weight: 500; cursor: pointer;">
                                                Licence d'exploitation
                                            </label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="demarche_agrement_organismes_entretien" name="demarche_agrement_organismes_entretien" value="Agrément des organismes d'entretien" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="demarche_agrement_organismes_entretien" style="font-weight: 500; cursor: pointer;">
                                                Agrément des organismes d'entretien
                                            </label>
                                        </div>
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="demarche_specifications_exploitation" name="demarche_specifications_exploitation" value="Spécifications d'exploitation" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="demarche_specifications_exploitation" style="font-weight: 500; cursor: pointer;">
                                                Spécifications d'exploitation
                                            </label>
                                        </div>
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="demarche_homologation_aerodrome" name="demarche_homologation_aerodrome" value="Homologation aérodrome/Hélistation" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="demarche_homologation_aerodrome" style="font-weight: 500; cursor: pointer;">
                                                Homologation aérodrome
                                            </label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="demarche_licences_qualifications" name="demarche_licences_qualifications" value="Licences et qualifications" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="demarche_licences_qualifications" style="font-weight: 500; cursor: pointer;">
                                                Licences et qualifications
                                            </label>
                                        </div>
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="demarche_certificat_aerodrome" name="demarche_certificat_aerodrome" value="Certificat d'aérodrome/Hélistation" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="demarche_certificat_aerodrome" style="font-weight: 500; cursor: pointer;">
                                                Certificat d'aérodrome
                                            </label>
                                        </div>
                                        <div class="form-check mb-2 custom-checkbox">
                                            <input class="form-check-input" type="checkbox" id="demarche_autre" name="demarche_autre" value="Autre" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="demarche_autre" style="font-weight: 500; cursor: pointer;">
                                                Autre
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <!-- Champ "Autre" masqué -->
                                <div class="mt-3" id="demarche_autre_champ" style="display: none;">
                                    <label for="demarche_autre_texte" class="form-label" style="font-weight: 600; color: #03224c; font-size: 1rem;">
                                        Précisez votre démarche
                                    </label>
                                    <textarea class="form-control" id="demarche_autre_texte" name="demarche_autre_texte" rows="2" placeholder="Décrivez ici..." style="border: 1px solid #ced4da; border-radius: 5px; resize: none;"></textarea>
                                </div>
                            </div>
                            <!-- Boutons Précédent/Suivant -->
                            <div class="d-flex justify-content-between">
                                <button type="button" class="btn btn-outline-secondary" onclick="prevStep(2)" style="font-weight: 600; padding: 8px 20px;">
                                    <i class="fas fa-arrow-left mr-1"></i> Précédent
                                </button>
                                <button type="button" class="btn btn-primary" onclick="nextStep(4)" style="background-color: #03224c; border: none; font-weight: 600; padding: 8px 20px;">
                                    Suivant <i class="fas fa-arrow-right ml-1"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Étape 4: Détails de la réclamation -->
                        <div class="form-step" id="step4">
                            <div class="mb-4">
                                <label for="details_reclamation" class="form-label" style="font-weight: 600; color: #03224c; font-size: 1.1rem;">
                                    <i class="fas fa-comment-alt mr-1"></i>Détails de la réclamation ou suggestion <span class="text-danger">*</span>
                                </label>
                                <textarea class="form-control" id="details_reclamation" name="details_reclamation" rows="4" placeholder="Décrivez en détail votre réclamation ou suggestion..." required style="border: 1px solid #ced4da; border-radius: 5px; resize: none;"></textarea>
                                <div class="invalid-feedback">Veuillez décrire la réclamation ou suggestion.</div>
                            </div>
                            <div class="mb-4">
                                <label for="date_reclamation" class="form-label" style="font-weight: 600; color: #03224c; font-size: 1.1rem;">
                                    <i class="fas fa-calendar-alt mr-1"></i>Date de la réclamation <span class="text-danger">*</span>
                                </label>
                                <input type="date" class="form-control" id="date_reclamation" name="date_reclamation" required style="border: 1px solid #ced4da; border-radius: 5px; padding: 8px 12px;">
                                <script>
    // Obtenir la date du jour au format YYYY-MM-DD
    var today = new Date();
    var dd = String(today.getDate()).padStart(2, '0');
    var mm = String(today.getMonth() + 1).padStart(2, '0'); // Les mois commencent à 0
    var yyyy = today.getFullYear();

    today = yyyy + '-' + mm + '-' + dd; // Format de la date : YYYY-MM-DD

    // Affecter la date minimale (empêcher de revenir en arrière)
    document.getElementById("date_reclamation").setAttribute("min", today);
</script>
                                <div class="invalid-feedback">Veuillez sélectionner une date.</div>
                            </div>
                            <!-- Boutons Précédent/Suivant -->
                            <div class="d-flex justify-content-between">
                                <button type="button" class="btn btn-outline-secondary" onclick="prevStep(3)" style="font-weight: 600; padding: 8px 20px;">
                                    <i class="fas fa-arrow-left mr-1"></i> Précédent
                                </button>
                                <button type="button" class="btn btn-primary" onclick="nextStep(5)" style="background-color: #03224c; border: none; font-weight: 600; padding: 8px 20px;">
                                    Suivant <i class="fas fa-arrow-right ml-1"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Étape 5: Coordonnées -->
                        <div class="form-step" id="step5">
                            <div class="mb-4">
                                <label class="form-label" style="font-weight: 600; color: #03224c; font-size: 1.1rem;">
                                    <i class="fas fa-user mr-1"></i>SOUHAITE-IL RECEVOIR UNE RÉPONSE PERSONNALISÉE ?
                                </label>
                                <p class="text-muted mb-3" style="font-size: 0.95rem;">Merci de nous indiquer son identité et vos coordonnées</p>
                                <div class="mb-3">
                                    <label class="form-label" style="font-weight: 500; color: #03224c; font-size: 1rem;">
                                        Type de demandeur
                                    </label>
                                    <div class="d-flex">
                                        <div class="form-check mr-4">
                                            <input class="form-check-input" type="radio" name="type_demandeur" id="type_personne" value="personne" checked style="transform: scale(1.2);">
                                            <label class="form-check-label" for="type_personne" style="font-weight: 500; cursor: pointer;">
                                                Personne physique
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="type_demandeur" id="type_entite" value="entite_morale" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="type_entite" style="font-weight: 500; cursor: pointer;">
                                                Entité morale
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="nom" class="form-label" style="font-weight: 500; color: #03224c; font-size: 1rem;">Nom</label>
                                        <input type="text" class="form-control" id="nom" name="nom" placeholder="Votre nom" style="border: 1px solid #ced4da; border-radius: 5px; padding: 8px 12px;">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="prenom" class="form-label" style="font-weight: 500; color: #03224c; font-size: 1rem;">Prénom</label>
                                        <input type="text" class="form-control" id="prenom" name="prenom" placeholder="Votre prénom" style="border: 1px solid #ced4da; border-radius: 5px; padding: 8px 12px;">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="email" class="form-label" style="font-weight: 500; color: #03224c; font-size: 1rem;">Adresse email</label>
                                        <input type="email" class="form-control" id="email" name="email" placeholder="votre.email@exemple.com" style="border: 1px solid #ced4da; border-radius: 5px; padding: 8px 12px;">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="telephone" class="form-label" style="font-weight: 500; color: #03224c; font-size: 1rem;">Téléphone</label>
                                        <input type="tel" class="form-control" id="telephone" name="telephone" placeholder="Votre numéro de téléphone" style="border: 1px solid #ced4da; border-radius: 5px; padding: 8px 12px;">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="adresse_physique" class="form-label" style="font-weight: 500; color: #03224c; font-size: 1rem;">Adresse physique</label>
                                    <textarea class="form-control" id="adresse_physique" name="adresse_physique" rows="2" placeholder="Votre adresse complète..." style="border: 1px solid #ced4da; border-radius: 5px; resize: none;"></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" style="font-weight: 500; color: #03224c; font-size: 1rem;">Avez-vous des pièces justificatives à joindre ?</label>
                                    <div class="d-flex">
                                        <div class="form-check mr-4">
                                            <input class="form-check-input" type="radio" name="pieces_justificatives" id="pieces_oui" value="oui" style="transform: scale(1.2);">
                                            <label class="form-check-label" for="pieces_oui" style="font-weight: 500; cursor: pointer;">
                                                OUI
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="pieces_justificatives" id="pieces_non" value="non" checked style="transform: scale(1.2);">
                                            <label class="form-check-label" for="pieces_non" style="font-weight: 500; cursor: pointer;">
                                                NON
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <!-- Champ "Pièces justificatives" masqué -->
                                <div class="mt-3" id="intitule_pieces_container" style="display: none;">
                                    <label for="intitule_pieces" class="form-label" style="font-weight: 500; color: #03224c; font-size: 1rem;">Intitulé(s) de(s) pièce(s)</label>
                                    <textarea class="form-control" id="intitule_pieces" name="intitule_pieces" rows="2" placeholder="Listez les pièces justificatives..." style="border: 1px solid #ced4da; border-radius: 5px; resize: none;"></textarea>
                                    <div class="form-text" style="font-size: 0.9rem; color: #6c757d;">Note: Les pièces physiques doivent être déposées à l'accueil de l'ANAC.</div>
                                </div>
                            </div>
                            <!-- Boutons Précédent/Soumettre -->
                            <div class="d-flex justify-content-between mt-4">
                                <button type="button" class="btn btn-outline-secondary" onclick="prevStep(4)" style="font-weight: 600; padding: 8px 20px;">
                                    <i class="fas fa-arrow-left mr-1"></i> Précédent
                                </button>
                                <button type="submit" class="btn btn-success" style="background-color: #28a745; border: none; font-weight: 600; padding: 8px 25px;">
                                    <i class="fas fa-paper-plane mr-1"></i> Soumettre
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>
</div>
<?php include("pied.php"); ?>
<!-- Font Awesome pour les icônes -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- Select2 -->
<script src="plugins/select2/js/select2.full.min.js"></script>
<!-- AdminLTE App -->
<script src="dist/js/adminlte.min.js"></script>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<!-- Script personnalisé -->
<script>
    // Variables globales
    let currentStep = 1;
    const totalSteps = 5;

    // Initialisation
    $(document).ready(function() {
        // Définir la date du jour par défaut
        const today = new Date().toISOString().split('T')[0];
        $('#date_reclamation').val(today);

        // Afficher la première étape
        $('.form-step').hide();
        $('#step1').show();

        // Mise à jour de la barre de progression
        updateProgress();

        // Gestion des cases "Autre"
        $('#reclamation_autre').change(function() {
            $('#reclamation_autre_champ').toggle(this.checked);
        });

        $('#demarche_autre').change(function() {
            $('#demarche_autre_champ').toggle(this.checked);
        });

        // Gestion des pièces justificatives
        $('input[name="pieces_justificatives"]').change(function() {
            $('#intitule_pieces_container').toggle(this.value === 'oui');
        });
    });

    // Fonction pour passer à l'étape suivante
    function nextStep(step) {
        if (!validateStep(currentStep)) {
            return;
        }

        $('#step' + currentStep).hide();
        $('#step' + step).show();
        currentStep = step;
        updateProgress();
    }

    // Fonction pour revenir à l'étape précédente
    function prevStep(step) {
        $('#step' + currentStep).hide();
        $('#step' + step).show();
        currentStep = step;
        updateProgress();
    }

    // Mettre à jour la barre de progression
    function updateProgress() {
        const progress = ((currentStep - 1) / (totalSteps - 1)) * 100;
        $('#formProgress').css('width', progress + '%').attr('aria-valuenow', progress);
    }

    // Fonction de validation générale
    function validateStep(step) {
        switch(step) {
            case 1:
                if (!$('input[name="type_reclamation"]:checked').length) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Champ manquant',
                        text: 'Veuillez sélectionner le type de demande.',
                        confirmButtonColor: '#03224c'
                    });
                    return false;
                }
                if (!$('select[name="canal_utilise"]').val()) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Champ manquant',
                        text: 'Veuillez sélectionner un canal utilisé.',
                        confirmButtonColor: '#03224c'
                    });
                    return false;
                }
                break;
            case 2:
                if (!$('input[name^="reclamation_"]:checked').length) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Champ manquant',
                        text: 'Veuillez sélectionner au moins un type de réclamation.',
                        confirmButtonColor: '#03224c'
                    });
                    return false;
                }
                break;
            case 3:
                if (!$('input[name^="demarche_"]:checked').length) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Champ manquant',
                        text: 'Veuillez sélectionner au moins un type de démarche.',
                        confirmButtonColor: '#03224c'
                    });
                    return false;
                }
                break;
            case 4:
                if (!$('#details_reclamation').val().trim()) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Champ manquant',
                        text: 'Veuillez décrire votre réclamation ou suggestion.',
                        confirmButtonColor: '#03224c'
                    });
                    return false;
                }
                if (!$('#date_reclamation').val()) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Champ manquant',
                        text: 'Veuillez sélectionner une date.',
                        confirmButtonColor: '#03224c'
                    });
                    return false;
                }
                break;
        }
        return true;
    }

    // Soumission du formulaire
    $('#reclamationForm').on('submit', function(e) {
        e.preventDefault();
        Swal.fire({
            title: 'Confirmer l\'envoi',
            text: 'Voulez-vous soumettre votre réclamation ?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#28a745',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Oui, soumettre',
            cancelButtonText: 'Annuler'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: 'traitement_reclamation.php',
                    type: 'POST',
                    data: $(this).serialize(),
                    success: function(response) {
                        try {
                            const data = JSON.parse(response);
                            Swal.fire({
                                icon: data.success ? 'success' : 'error',
                                title: data.success ? 'Succès' : 'Erreur',
                                text: data.message,
                                confirmButtonColor: '#03224c'
                            }).then(() => {
                                if (data.success) {
                                    window.location.reload();
                                }
                            });
                        } catch (e) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Erreur',
                                text: 'Une erreur inattendue est survenue.',
                                confirmButtonColor: '#03224c'
                            });
                        }
                    },
                    error: function() {
                        Swal.fire({
                            icon: 'error',
                            title: 'Erreur',
                            text: 'Une erreur est survenue lors de la soumission du formulaire.',
                            confirmButtonColor: '#03224c'
                        });
                    }
                });
            }
        });
    });
</script>
<!-- Style personnalisé -->
<style>
    /* Style pour les cases à cocher personnalisées */
    .custom-checkbox .form-check-input:checked {
        background-color: #03224c;
        border-color: #03224c;
    }
    .custom-checkbox .form-check-input {
        margin-top: 0.2rem;
    }
    /* Animation pour les étapes */
    .form-step {
        animation: fadeIn 0.5s ease-in-out;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    /* Style pour les boutons radio personnalisés */
    .form-check-input:checked {
        background-color: #03224c;
        border-color: #03224c;
    }
    /* Style pour les select personnalisés */
    .custom-select {
        appearance: none;
        background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
        background-repeat: no-repeat;
        background-position: right 0.75rem center;
        background-size: 1em;
        padding-right: 2.5rem;
    }
    /* Style pour les champs requis */
    .form-label .text-danger {
        font-size: 1.1rem;
    }
    /* Style pour les zones de texte */
    textarea.form-control {
        min-height: 80px;
    }
</style>
