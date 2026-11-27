<?php
require_once('login-form/identifier.php');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Formulaire de Réclamation Client - ANAC Gabon</title>
     <link href="login-form/images/faviconLOGOANAC.ico" rel="icon">
    <!-- Tell the browser to be responsive to screen width -->
    <style>
        :root {
            --anac-bleu: #03224c;
            --anac-vert: #00843d;
            --anac-jaune: #ffcd00;
            --anac-gris: #f8f9fa;
        }
        body {
            font-family: 'Candara', Arial, sans-serif;
            background: #f5f7fa;
            color: #333;
            margin: 0;
            padding: 0;
            min-height: 100vh;
        }
        .anac-header {
            background: var(--anac-bleu);
            color: white;
            padding: 15px 0;
            border-bottom: 5px solid var(--anac-jaune);
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0 20px;
        }
        .anac-logo {
            height: 60px;
        }
        .header-text {
            text-align: center;
            flex-grow: 1;
        }
        .header-text h1 {
            font-size: 1.5rem;
            margin: 0;
            color: white;
            font-weight: bold;
        }
        .header-text p {
            margin: 5px 0 0 0;
            font-size: 0.9rem;
            opacity: 0.9;
        }
        .main-container {
            max-width: 1000px;
            margin: 20px auto;
            padding: 0 20px;
        }
        .form-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 20px;
        }
        .card-header {
            background: var(--anac-bleu);
            color: white;
            padding: 20px;
            text-align: center;
            border-bottom: 4px solid var(--anac-jaune);
        }
        .card-header h2 {
            margin: 0;
            font-size: 1.3rem;
            font-weight: bold;
        }
        .card-body {
            padding: 25px;
        }
        .form-section {
            display: none;
            animation: fadeIn 0.5s ease-in;
        }
        .form-section.active {
            display: block;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .section-title {
            color: var(--anac-bleu);
            font-weight: bold;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--anac-jaune);
            font-size: 1.1rem;
        }
        .checkbox-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 10px;
            margin-bottom: 15px;
        }
        .checkbox-item {
            display: flex;
            align-items: center;
            padding: 10px 12px;
            background: white;
            border-radius: 6px;
            border: 2px solid #e9ecef;
            transition: all 0.3s ease;
            cursor: pointer;
            font-size: 0.9rem;
        }
        .checkbox-item:hover {
            border-color: var(--anac-jaune);
        }
        .checkbox-item input {
            margin-right: 10px;
            transform: scale(1.1);
        }
        .checkbox-item.checked {
            border-color: var(--anac-vert);
            background-color: rgba(0, 132, 61, 0.05);
        }
        .btn-anac {
            background: var(--anac-bleu);
            border: none;
            color: white;
            font-weight: bold;
            padding: 12px 30px;
            border-radius: 6px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }
        .btn-anac:hover {
            background: var(--anac-vert);
            color: white;
        }
        .btn-outline-anac {
            background: white;
            border: 2px solid var(--anac-bleu);
            color: var(--anac-bleu);
            font-weight: bold;
            padding: 10px 25px;
            border-radius: 6px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }
        .btn-outline-anac:hover {
            background: var(--anac-bleu);
            color: white;
        }
        .form-control {
            border: 2px solid #e9ecef;
            border-radius: 6px;
            padding: 10px 12px;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }
        .form-control:focus {
            border-color: var(--anac-jaune);
            box-shadow: 0 0 0 0.2rem rgba(255, 205, 0, 0.25);
        }
        .radio-group {
            display: flex;
            gap: 15px;
            margin-bottom: 15px;
        }
        .radio-item {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }
        .radio-item:hover {
            border-color: var(--anac-jaune);
        }
        .radio-item input {
            margin-right: 8px;
            transform: scale(1.1);
        }
        .radio-item.selected {
            border-color: var(--anac-vert);
            background-color: rgba(0, 132, 61, 0.05);
        }
        .alert-anac {
            background: var(--anac-vert);
            color: white;
            border: none;
            border-radius: 6px;
            padding: 15px;
            margin-bottom: 20px;
            font-size: 0.9rem;
        }
        .footer-info {
            background: var(--anac-bleu);
            color: white;
            padding: 15px;
            border-radius: 6px;
            margin-top: 20px;
            font-size: 0.8rem;
            text-align: center;
        }
        .navigation-buttons {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e9ecef;
        }
        .progress-container {
            background: white;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .progress-bar {
            height: 6px;
            background: #e9ecef;
            border-radius: 3px;
            overflow: hidden;
            margin-bottom: 10px;
        }
        .progress-fill {
            height: 100%;
            background: var(--anac-bleu);
            border-radius: 3px;
            transition: width 0.5s ease;
        }
        .progress-steps {
            display: flex;
            justify-content: space-between;
            font-size: 0.8rem;
            color: #6c757d;
        }
        .progress-step {
            text-align: center;
            flex: 1;
        }
        .progress-step.active {
            color: var(--anac-bleu);
            font-weight: bold;
        }
        .progress-step-number {
            display: inline-block;
            width: 25px;
            height: 25px;
            background: #e9ecef;
            border-radius: 50%;
            text-align: center;
            line-height: 25px;
            margin-right: 5px;
            font-size: 0.8rem;
        }
        .progress-step.active .progress-step-number {
            background: var(--anac-bleu);
            color: white;
        }
        .autre-champ {
            margin-top: 10px;
            padding: 12px;
            background: white;
            border-radius: 6px;
            border: 2px dashed var(--anac-jaune);
            display: none;
        }
        .type-reclamation-group {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            justify-content: center;
        }
        .type-reclamation-item {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: bold;
            font-size: 1rem;
        }
        .type-reclamation-item:hover {
            border-color: var(--anac-jaune);
        }
        .type-reclamation-item input {
            margin-right: 8px;
            transform: scale(1.2);
        }
        .type-reclamation-item.selected {
            border-color: var(--anac-vert);
            background-color: rgba(0, 132, 61, 0.1);
            color: var(--anac-vert);
        }
        .step-indicator {
            text-align: center;
            margin-bottom: 20px;
            color: var(--anac-bleu);
            font-weight: bold;
            font-size: 0.9rem;
        }
        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                text-align: center;
            }
            .anac-logo {
                margin-bottom: 10px;
                height: 50px;
            }
            .header-text h1 {
                font-size: 1.2rem;
            }
            .checkbox-grid {
                grid-template-columns: 1fr;
            }
            .radio-group {
                flex-direction: column;
                gap: 8px;
            }
            .type-reclamation-group {
                flex-direction: column;
                gap: 8px;
            }
            .card-body {
                padding: 20px;
            }
            .navigation-buttons {
                flex-direction: column;
                gap: 10px;
            }
            .navigation-buttons button {
                width: 100%;
            }
        }
    </style>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <!-- Header -->
    <div class="anac-header">
        <div class="header-content">
            <img src="login-form/images/banierenteanac.png" alt="ANAC Gabon" class="anac-logo">
            <div class="header-text">
                <h1>FORMULAIRE DE RÉCLAMATION CLIENT</h1>
                <p>Agence Nationale de l'Aviation Civile du Gabon</p>
            </div>
        </div>
    </div>
    <!-- Main Content -->
    <div class="main-container">
        <div class="form-card">
            <div class="card-header">
                <h2><i class="fas fa-comment-dots me-2"></i>Formulaire de Réclamation</h2>
            </div>
            <div class="card-body">
                <!-- Barre de progression -->
                <div class="progress-container">
                    <div class="progress-bar">
                        <div class="progress-fill" id="progressFill" style="width: 20%;"></div>
                    </div>
                    <div class="progress-steps">
                        <div class="progress-step active" data-step="1">
                            <span class="progress-step-number">1</span>
                            <span>Type</span>
                        </div>
                        <div class="progress-step" data-step="2">
                            <span class="progress-step-number">2</span>
                            <span>Réclamation</span>
                        </div>
                        <div class="progress-step" data-step="3">
                            <span class="progress-step-number">3</span>
                            <span>Démarche</span>
                        </div>
                        <div class="progress-step" data-step="4">
                            <span class="progress-step-number">4</span>
                            <span>Détails</span>
                        </div>
                        <div class="progress-step" data-step="5">
                            <span class="progress-step-number">5</span>
                            <span>Coordonnées</span>
                        </div>
                    </div>
                </div>
                <div class="alert alert-anac">
                    <h4 class="alert-heading"><i class="fas fa-info-circle me-2"></i>Information importante</h4>
                    <p class="mb-0">À remettre dans l'urne prévue à cet effet à l'accueil, ou à transmettre à l'adresse mail : gmanac@anac-gabon.com, ou à envoyer à l'adresse Direction générale de l'ANAC – B.P. 2212 Libreville (Gabon).</p>
                </div>
                <form id="reclamationForm" method="POST" action="traitement_reclamation.php">
                    <!-- Étape 1: Type Réclamation/Suggestion -->
                    <div class="form-section active" id="step1">
                        <div class="step-indicator">Étape 1 sur 5 - Type de demande</div>
                        <h3 class="section-title"><i class="fas fa-clipboard-check me-2"></i>TYPE DE DEMANDE</h3>
                        <p class="text-muted mb-3">Veuillez choisir le type de demande que vous souhaitez soumettre</p>
                        <div class="type-reclamation-group">
                            <div class="type-reclamation-item">
                                <input class="form-check-input" type="radio" name="type_reclamation" id="type_reclamation" value="reclamation" required>
                                <label class="form-check-label" for="type_reclamation">
                                    <i class="fas fa-exclamation-triangle me-2"></i>Réclamation
                                </label>
                            </div>
                            <div class="type-reclamation-item">
                                <input class="form-check-input" type="radio" name="type_reclamation" id="type_suggestion" value="suggestion" required>
                                <label class="form-check-label" for="type_suggestion">
                                    <i class="fas fa-lightbulb me-2"></i>Suggestion
                                </label>
                            </div>
                        </div>
                        <div class="navigation-buttons">
                            <div></div>
                            <button type="button" class="btn btn-anac" onclick="nextStep(2)">
                                Suivant <i class="fas fa-arrow-right ms-2"></i>
                            </button>
                        </div>
                    </div>
                    <!-- Étape 2: Type de réclamation/suggestion -->
                    <div class="form-section" id="step2">
                        <div class="step-indicator">Étape 2 sur 5 - Type de réclamation</div>
                        <h3 class="section-title"><i class="fas fa-clipboard-list me-2"></i>VOTRE RÉCLAMATION OU SUGGESTION CONCERNÉE</h3>
                        <p class="text-muted mb-3">Cochez la ou les cases correspondantes</p>
                        <div class="checkbox-grid">
                            <div class="checkbox-item">
                                <input type="checkbox" id="reclamation_accueil_orientation" name="reclamation_accueil_orientation" value="Accueil et orientation à l'ANAC">
                                <label for="reclamation_accueil_orientation">Accueil et orientation à l'ANAC</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="reclamation_facturation_paiement" name="reclamation_facturation_paiement" value="Facturation et paiement">
                                <label for="reclamation_facturation_paiement">Facturation et paiement</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="reclamation_publication_documents" name="reclamation_publication_documents" value="Publication des documents techniques">
                                <label for="reclamation_publication_documents">Publication des documents techniques</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="reclamation_rapports_supervision" name="reclamation_rapports_supervision" value="Rapports de supervision">
                                <label for="reclamation_rapports_supervision">Rapports de supervision</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="reclamation_delai_traitement" name="reclamation_delai_traitement" value="Délai de traitement de votre dossier">
                                <label for="reclamation_delai_traitement">Délai de traitement de votre dossier</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="reclamation_titres_aeronautiques" name="reclamation_titres_aeronautiques" value="Titres aéronautiques délivrés">
                                <label for="reclamation_titres_aeronautiques">Titres aéronautiques délivrés</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="reclamation_interactions_traitement" name="reclamation_interactions_traitement" value="Interactions dans le traitement de votre dossier">
                                <label for="reclamation_interactions_traitement">Interactions dans le traitement de votre dossier</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="reclamation_aboutissement_demarche" name="reclamation_aboutissement_demarche" value="Aboutissement de votre démarche">
                                <label for="reclamation_aboutissement_demarche">Aboutissement de votre démarche</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="reclamation_autre" name="reclamation_autre" value="Autre">
                                <label for="reclamation_autre">Autre</label>
                            </div>
                        </div>
                        <div class="autre-champ" id="reclamation_autre_champ">
                            <label for="reclamation_autre_texte" class="form-label fw-bold">Précisez votre réclamation/suggestion</label>
                            <textarea class="form-control" id="reclamation_autre_texte" name="reclamation_autre_texte" rows="2" placeholder="Veuillez préciser votre réclamation ou suggestion..."></textarea>
                        </div>
                        <div class="navigation-buttons">
                            <button type="button" class="btn btn-outline-anac" onclick="prevStep(1)">
                                <i class="fas fa-arrow-left me-2"></i> Précédent
                            </button>
                            <button type="button" class="btn btn-anac" onclick="nextStep(3)">
                                Suivant <i class="fas fa-arrow-right ms-2"></i>
                            </button>
                        </div>
                    </div>
                    <!-- Étape 3: Type de démarche -->
                    <div class="form-section" id="step3">
                        <div class="step-indicator">Étape 3 sur 5 - Type de démarche</div>
                        <h3 class="section-title"><i class="fas fa-tasks me-2"></i>POUR QUELLE DÉMARCHE VOUS ÊTES-VOUS ADRESSÉS À L'ANAC</h3>
                        <p class="text-muted mb-3">Cochez la ou les cases correspondantes</p>
                        <div class="checkbox-grid">
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_autorisations_survol" name="demarche_autorisations_survol" value="Autorisations de survol/atterrissage">
                                <label for="demarche_autorisations_survol">Autorisations de survol/atterrissage</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_certificat_navigabilite" name="demarche_certificat_navigabilite" value="Certificat de navigabilité des aéronefs">
                                <label for="demarche_certificat_navigabilite">Certificat de navigabilité des aéronefs</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_licence_exploitation" name="demarche_licence_exploitation" value="Licence d'exploitation/Certificat de transporteur aérien">
                                <label for="demarche_licence_exploitation">Licence d'exploitation/Certificat de transporteur aérien</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_agrement_organismes_entretien" name="demarche_agrement_organismes_entretien" value="Agrément des organismes d'entretien">
                                <label for="demarche_agrement_organismes_entretien">Agrément des organismes d'entretien</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_specifications_exploitation" name="demarche_specifications_exploitation" value="Spécifications d'exploitation">
                                <label for="demarche_specifications_exploitation">Spécifications d'exploitation</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_homologation_aerodrome" name="demarche_homologation_aerodrome" value="Homologation aérodrome/Hélistation">
                                <label for="demarche_homologation_aerodrome">Homologation aérodrome/Hélistation</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_licences_qualifications" name="demarche_licences_qualifications" value="Licences et qualifications">
                                <label for="demarche_licences_qualifications">Licences et qualifications</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_certificat_aerodrome" name="demarche_certificat_aerodrome" value="Certificat d'aérodrome/Hélistation">
                                <label for="demarche_certificat_aerodrome">Certificat d'aérodrome/Hélistation</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_agrement_organisme_formation" name="demarche_agrement_organisme_formation" value="Agrément d'organisme de formation">
                                <label for="demarche_agrement_organisme_formation">Agrément d'organisme de formation</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_acceptation_certification_personnel" name="demarche_acceptation_certification_personnel" value="Acceptation/certification de personnel">
                                <label for="demarche_acceptation_certification_personnel">Acceptation/certification de personnel</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_certificat_medical" name="demarche_certificat_medical" value="Certificat médical">
                                <label for="demarche_certificat_medical">Certificat médical</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_acceptation_equipements" name="demarche_acceptation_equipements" value="Acceptation des équipements">
                                <label for="demarche_acceptation_equipements">Acceptation des équipements</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_approbation_manuel" name="demarche_approbation_manuel" value="Approbation/Acceptation de manuel">
                                <label for="demarche_approbation_manuel">Approbation/Acceptation de manuel</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_autorisation_exploitation_drones" name="demarche_autorisation_exploitation_drones" value="Autorisation d'exploitation de drones">
                                <label for="demarche_autorisation_exploitation_drones">Autorisation d'exploitation de drones</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_immatriculation_aeronefs" name="demarche_immatriculation_aeronefs" value="Immatriculation des aéronefs">
                                <label for="demarche_immatriculation_aeronefs">Immatriculation des aéronefs</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_activites_formation" name="demarche_activites_formation" value="Activités de formation/sensibilisation">
                                <label for="demarche_activites_formation">Activités de formation/sensibilisation</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_autre" name="demarche_autre" value="Autre">
                                <label for="demarche_autre">Autre</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" id="demarche_activites_surveillance" name="demarche_activites_surveillance" value="Activités de surveillance">
                                <label for="demarche_activites_surveillance">Activités de surveillance</label>
                            </div>
                        </div>
                        <div class="autre-champ" id="demarche_autre_champ">
                            <label for="demarche_autre_texte" class="form-label fw-bold">Précisez votre démarche</label>
                            <textarea class="form-control" id="demarche_autre_texte" name="demarche_autre_texte" rows="2" placeholder="Veuillez préciser votre démarche..."></textarea>
                        </div>
                        <div class="navigation-buttons">
                            <button type="button" class="btn btn-outline-anac" onclick="prevStep(2)">
                                <i class="fas fa-arrow-left me-2"></i> Précédent
                            </button>
                            <button type="button" class="btn btn-anac" onclick="nextStep(4)">
                                Suivant <i class="fas fa-arrow-right ms-2"></i>
                            </button>
                        </div>
                    </div>
                    <!-- Étape 4: Détails de la réclamation -->
                    <div class="form-section" id="step4">
                        <div class="step-indicator">Étape 4 sur 5 - Détails de la réclamation</div>
                        <h3 class="section-title"><i class="fas fa-edit me-2"></i>QUELLES SONT VOS RÉCLAMATIONS OU SUGGESTIONS</h3>
                        <div class="mb-3">
                            <label for="details_reclamation" class="form-label fw-bold">Détails de votre réclamation ou suggestion <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="details_reclamation" name="details_reclamation" rows="4" placeholder="Veuillez décrire en détail votre réclamation ou suggestion..." required></textarea>
                            <div class="form-text">Décrivez précisément votre réclamation ou suggestion pour nous aider à mieux traiter votre demande.</div>
                        </div>
                        <div class="mb-3">
                            <label for="date_reclamation" class="form-label fw-bold">Date de la réclamation <span class="text-danger">*</span></label>
                            <input type="date" name="date_reclamation" class="form-control" required id="date_reclamation">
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
                        </div>
                        <div class="navigation-buttons">
                            <button type="button" class="btn btn-outline-anac" onclick="prevStep(3)">
                                <i class="fas fa-arrow-left me-2"></i> Précédent
                            </button>
                            <button type="button" class="btn btn-anac" onclick="nextStep(5)">
                                Suivant <i class="fas fa-arrow-right ms-2"></i>
                            </button>
                        </div>
                    </div>
                    <!-- Étape 5: Coordonnées -->
                    <div class="form-section" id="step5">
                        <div class="step-indicator">Étape 5 sur 5 - Coordonnées</div>
                        <h3 class="section-title"><i class="fas fa-user me-2"></i>VOUS SOUHAITEZ RECEVOIR UNE RÉPONSE PERSONNALISÉE ?</h3>
                        <p class="text-muted mb-3">Merci de nous indiquer votre identité et vos coordonnées</p>
                        <div class="mb-4">
                            <label class="form-label fw-bold">Type de demandeur</label>
                            <div class="radio-group">
                                <div class="radio-item">
                                    <input class="form-check-input" type="radio" name="type_demandeur" id="type_personne" value="personne" checked>
                                    <label class="form-check-label" for="type_personne">Personne physique</label>
                                </div>
                                <div class="radio-item">
                                    <input class="form-check-input" type="radio" name="type_demandeur" id="type_entite" value="entite_morale">
                                    <label class="form-check-label" for="type_entite">Entité morale</label>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="nom" class="form-label fw-bold">Nom</label>
                                    <input type="text" class="form-control" id="nom" name="nom" placeholder="Votre nom">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="prenom" class="form-label fw-bold">Prénom</label>
                                    <input type="text" class="form-control" id="prenom" name="prenom" placeholder="Votre prénom">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="email" class="form-label fw-bold">Adresse email</label>
                                    <input type="email" class="form-control" id="email" name="email" placeholder="votre.email@exemple.com">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="telephone" class="form-label fw-bold">Téléphone</label>
                                    <input type="tel" class="form-control" id="telephone" name="telephone" placeholder="Votre numéro de téléphone">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="adresse_physique" class="form-label fw-bold">Adresse physique</label>
                            <textarea class="form-control" id="adresse_physique" name="adresse_physique" rows="2" placeholder="Votre adresse complète..."></textarea>
                        </div>
                        <!-- Section Pièces jointes -->
                        <div class="mb-4">
                            <h4 class="section-title"><i class="fas fa-paperclip me-2"></i>PIÈCES JUSTIFICATIVES</h4>
                            <div class="mb-3">
                                <label class="form-label fw-bold">Avez-vous des pièces justificatives à joindre ?</label>
                                <div class="radio-group">
                                    <div class="radio-item">
                                        <input class="form-check-input" type="radio" name="pieces_justificatives" id="pieces_oui" value="oui">
                                        <label class="form-check-label" for="pieces_oui">OUI</label>
                                    </div>
                                    <div class="radio-item">
                                        <input class="form-check-input" type="radio" name="pieces_justificatives" id="pieces_non" value="non" checked>
                                        <label class="form-check-label" for="pieces_non">NON</label>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3" id="intitule_pieces_container" style="display: none;">
                                <label for="intitule_pieces" class="form-label fw-bold">Intitulé(s) de(s) pièce(s)</label>
                                <textarea class="form-control" id="intitule_pieces" name="intitule_pieces" rows="2" placeholder="Listez les pièces justificatives que vous souhaitez joindre..."></textarea>
                                <div class="form-text">Note: Les pièces physiques doivent être déposées à l'accueil de l'ANAC.</div>
                            </div>
                        </div>
                        <div class="navigation-buttons">
                            <button type="button" class="btn btn-outline-anac" onclick="prevStep(4)">
                                <i class="fas fa-arrow-left me-2"></i> Précédent
                            </button>
                            <button type="submit" class="btn btn-anac">
                                <i class="fas fa-paper-plane me-2"></i> Soumettre
                            </button>
                        </div>
                    </div>
                </form>
                <!-- Footer -->
                <div class="footer-info">
                    <p class="mb-0">
                        <i class="fas fa-map-marker-alt me-2"></i>BP 2212 Libreville · (GABON) ·
                        <i class="fas fa-phone me-2 ms-2"></i>Tél.: (241) 01 44 54 00 ·
                        <i class="fas fa-fax me-2 ms-2"></i>Fax: (241) 01 44 54 01 ·
                        <i class="fas fa-envelope me-2 ms-2"></i>E-mail : anac@anac-gabon.com ·
                        <i class="fas fa-globe me-2 ms-2"></i>www.anacgabon.org
                    </p>
                </div>
            </div>
        </div>
    </div>
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        let currentStep = 1;
        const totalSteps = 5;
        $(document).ready(function() {
            // Définir la date du jour par défaut
            const today = new Date().toISOString().split('T')[0];
            $('#date_reclamation').val(today);
            // Gestion de l'affichage du champ intitulé des pièces
            $('input[name="pieces_justificatives"]').change(function() {
                if ($(this).val() === 'oui') {
                    $('#intitule_pieces_container').slideDown();
                } else {
                    $('#intitule_pieces_container').slideUp();
                }
            });
            // Gestion des champs "Autre"
            $('#reclamation_autre').change(function() {
                if ($(this).is(':checked')) {
                    $('#reclamation_autre_champ').slideDown();
                } else {
                    $('#reclamation_autre_champ').slideUp();
                }
            });
            $('#demarche_autre').change(function() {
                if ($(this).is(':checked')) {
                    $('#demarche_autre_champ').slideDown();
                } else {
                    $('#demarche_autre_champ').slideUp();
                }
            });
            // Effet visuel pour les cases à cocher
            $('.checkbox-item input').change(function() {
                if ($(this).is(':checked')) {
                    $(this).closest('.checkbox-item').addClass('checked');
                } else {
                    $(this).closest('.checkbox-item').removeClass('checked');
                }
                updateProgress();
            });
            // Effet visuel pour les boutons radio
            $('.radio-item input').change(function() {
                $('.radio-item').removeClass('selected');
                $(this).closest('.radio-item').addClass('selected');
            });
            // Effet visuel pour le type de réclamation
            $('.type-reclamation-item input').change(function() {
                $('.type-reclamation-item').removeClass('selected');
                $(this).closest('.type-reclamation-item').addClass('selected');
                updateProgress();
            });
            // Initialisation de la progression
            updateProgress();
        });
        function nextStep(step) {
            if (!validateStep(currentStep)) {
                return;
            }
            $(`#step${currentStep}`).removeClass('active');
            $(`#step${step}`).addClass('active');
            currentStep = step;
            updateProgress();
        }
        function prevStep(step) {
            $(`#step${currentStep}`).removeClass('active');
            $(`#step${step}`).addClass('active');
            currentStep = step;
            updateProgress();
        }
        function validateStep(step) {
            let isValid = true;
            let errorMessage = '';
            switch(step) {
                case 1:
                    if ($('input[name="type_reclamation"]:checked').length === 0) {
                        isValid = false;
                        errorMessage = 'Veuillez sélectionner le type de demande (Réclamation ou Suggestion).';
                    }
                    break;
                case 2:
                    if ($('input[name^="reclamation_"]:checked').length === 0) {
                        isValid = false;
                        errorMessage = 'Veuillez sélectionner au moins un type de réclamation.';
                    }
                    break;
                case 3:
                    if ($('input[name^="demarche_"]:checked').length === 0) {
                        isValid = false;
                        errorMessage = 'Veuillez sélectionner au moins un type de démarche.';
                    }
                    break;
                case 4:
                    if ($('#details_reclamation').val().trim() === '') {
                        isValid = false;
                        errorMessage = 'Veuillez décrire votre réclamation ou suggestion.';
                    } else if ($('#date_reclamation').val() === '') {
                        isValid = false;
                        errorMessage = 'Veuillez indiquer la date.';
                    }
                    break;
            }
            if (!isValid) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Champ manquant',
                    text: errorMessage,
                    confirmButtonColor: '#03224c',
                    background: 'white'
                });
            }
            return isValid;
        }
        function updateProgress() {
            const progress = (currentStep / totalSteps) * 100;
            $('#progressFill').css('width', progress + '%');
            $('.progress-step').removeClass('active');
            for (let i = 1; i <= currentStep; i++) {
                $(`.progress-step[data-step="${i}"]`).addClass('active');
            }
        }
        // Validation finale du formulaire
        $('#reclamationForm').on('submit', function(e) {
            if (!validateStep(5)) {
                e.preventDefault();
                return;
            }
            e.preventDefault();
            Swal.fire({
                title: 'Confirmer l\'envoi',
                text: 'Voulez-vous soumettre votre réclamation ?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#03224c',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Oui, soumettre',
                cancelButtonText: 'Annuler',
                background: 'white'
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
                                    confirmButtonColor: '#03224c',
                                    background: 'white'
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
                                    confirmButtonColor: '#03224c',
                                    background: 'white'
                                });
                            }
                        },
                        error: function() {
                            Swal.fire({
                                icon: 'error',
                                title: 'Erreur',
                                text: 'Une erreur est survenue lors de la soumission du formulaire.',
                                confirmButtonColor: '#03224c',
                                background: 'white'
                            });
                        }
                    });
                }
            });
        });
    </script>
</body>
</html>
