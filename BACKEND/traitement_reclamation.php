<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Récupération des données du formulaire
        $type_reclamation = $_POST['type_reclamation'] ?? '';
        $reclamation_accueil_orientation = isset($_POST['reclamation_accueil_orientation']) ? $_POST['reclamation_accueil_orientation'] : null;
        $reclamation_facturation_paiement = isset($_POST['reclamation_facturation_paiement']) ? $_POST['reclamation_facturation_paiement'] : null;
        $reclamation_publication_documents = isset($_POST['reclamation_publication_documents']) ? $_POST['reclamation_publication_documents'] : null;
        $reclamation_rapports_supervision = isset($_POST['reclamation_rapports_supervision']) ? $_POST['reclamation_rapports_supervision'] : null;
        $reclamation_delai_traitement = isset($_POST['reclamation_delai_traitement']) ? $_POST['reclamation_delai_traitement'] : null;
        $reclamation_titres_aeronautiques = isset($_POST['reclamation_titres_aeronautiques']) ? $_POST['reclamation_titres_aeronautiques'] : null;
        $reclamation_interactions_traitement = isset($_POST['reclamation_interactions_traitement']) ? $_POST['reclamation_interactions_traitement'] : null;
        $reclamation_aboutissement_demarche = isset($_POST['reclamation_aboutissement_demarche']) ? $_POST['reclamation_aboutissement_demarche'] : null;
        $reclamation_autre = isset($_POST['reclamation_autre']) ? $_POST['reclamation_autre'] : null;
        $reclamation_autre_texte = $_POST['reclamation_autre_texte'] ?? null;

        $demarche_autorisations_survol = isset($_POST['demarche_autorisations_survol']) ? $_POST['demarche_autorisations_survol'] : null;
        $demarche_certificat_navigabilite = isset($_POST['demarche_certificat_navigabilite']) ? $_POST['demarche_certificat_navigabilite'] : null;
        $demarche_licence_exploitation = isset($_POST['demarche_licence_exploitation']) ? $_POST['demarche_licence_exploitation'] : null;
        $demarche_agrement_organismes_entretien = isset($_POST['demarche_agrement_organismes_entretien']) ? $_POST['demarche_agrement_organismes_entretien'] : null;
        $demarche_specifications_exploitation = isset($_POST['demarche_specifications_exploitation']) ? $_POST['demarche_specifications_exploitation'] : null;
        $demarche_homologation_aerodrome = isset($_POST['demarche_homologation_aerodrome']) ? $_POST['demarche_homologation_aerodrome'] : null;
        $demarche_licences_qualifications = isset($_POST['demarche_licences_qualifications']) ? $_POST['demarche_licences_qualifications'] : null;
        $demarche_certificat_aerodrome = isset($_POST['demarche_certificat_aerodrome']) ? $_POST['demarche_certificat_aerodrome'] : null;
        $demarche_agrement_organisme_formation = isset($_POST['demarche_agrement_organisme_formation']) ? $_POST['demarche_agrement_organisme_formation'] : null;
        $demarche_acceptation_certification_personnel = isset($_POST['demarche_acceptation_certification_personnel']) ? $_POST['demarche_acceptation_certification_personnel'] : null;
        $demarche_certificat_medical = isset($_POST['demarche_certificat_medical']) ? $_POST['demarche_certificat_medical'] : null;
        $demarche_acceptation_equipements = isset($_POST['demarche_acceptation_equipements']) ? $_POST['demarche_acceptation_equipements'] : null;
        $demarche_approbation_manuel = isset($_POST['demarche_approbation_manuel']) ? $_POST['demarche_approbation_manuel'] : null;
        $demarche_autorisation_exploitation_drones = isset($_POST['demarche_autorisation_exploitation_drones']) ? $_POST['demarche_autorisation_exploitation_drones'] : null;
        $demarche_immatriculation_aeronefs = isset($_POST['demarche_immatriculation_aeronefs']) ? $_POST['demarche_immatriculation_aeronefs'] : null;
        $demarche_activites_formation = isset($_POST['demarche_activites_formation']) ? $_POST['demarche_activites_formation'] : null;
        $demarche_autre = isset($_POST['demarche_autre']) ? $_POST['demarche_autre'] : null;
        $demarche_autre_texte = $_POST['demarche_autre_texte'] ?? null;
        $demarche_activites_surveillance = isset($_POST['demarche_activites_surveillance']) ? $_POST['demarche_activites_surveillance'] : null;

        $details_reclamation = $_POST['details_reclamation'] ?? '';
        $date_reclamation = $_POST['date_reclamation'] ?? '';
        $type_demandeur = $_POST['type_demandeur'] ?? 'personne';
        $nom = $_POST['nom'] ?? '';
        $prenom = $_POST['prenom'] ?? '';
        $email = $_POST['email'] ?? '';
        $telephone = $__POST['telephone'] ?? '';
        $adresse_physique = $_POST['adresse_physique'] ?? '';
        $pieces_justificatives = $_POST['pieces_justificatives'] ?? 'non';
        $intitule_pieces = $_POST['intitule_pieces'] ?? '';
        
        $canal_utilise = $_POST['canal_utilise'] ?? '';
        $numat = $_POST['numat'] ?? '';
        

        // Vérification des champs obligatoires
        if (empty($type_reclamation) || empty($details_reclamation) || empty($date_reclamation)) {
            throw new Exception("Veuillez remplir tous les champs obligatoires.");
        }

        // Préparation de la requête d'insertion
        $sql = "INSERT INTO formulaire_reclamation_client_smq (
            idreclamation, date_soumission, reclamation_accueil_orientation, reclamation_facturation_paiement,
            reclamation_publication_documents, reclamation_rapports_supervision, reclamation_delai_traitement,
            reclamation_titres_aeronautiques, reclamation_interactions_traitement, reclamation_aboutissement_demarche,
            reclamation_autre, demarche_autorisations_survol, demarche_certificat_navigabilite,
            demarche_licence_exploitation, demarche_agrement_organismes_entretien, demarche_specifications_exploitation,
            demarche_homologation_aerodrome, demarche_licences_qualifications, demarche_certificat_aerodrome,
            demarche_agrement_organisme_formation, demarche_acceptation_certification_personnel, demarche_certificat_medical,
            demarche_acceptation_equipements, demarche_approbation_manuel, demarche_autorisation_exploitation_drones,
            demarche_immatriculation_aeronefs, demarche_activites_formation, demarche_autre, demarche_activites_surveillance,
            details_reclamation, date_reclamation, type_demandeur, nom, prenom, email, telephone,
            adresse_physique, pieces_justificatives, intitule_pieces, recevabilite, non_conformite,
            description_non_conformite, exigence, activite_corrective, nouveau_risque, type_reclamation,
            reclamation_autre_texte, demarche_autre_texte, canal_utilise, numat
        ) VALUES (
            NULL, NOW(), :reclamation_accueil_orientation, :reclamation_facturation_paiement,
            :reclamation_publication_documents, :reclamation_rapports_supervision, :reclamation_delai_traitement,
            :reclamation_titres_aeronautiques, :reclamation_interactions_traitement, :reclamation_aboutissement_demarche,
            :reclamation_autre, :demarche_autorisations_survol, :demarche_certificat_navigabilite,
            :demarche_licence_exploitation, :demarche_agrement_organismes_entretien, :demarche_specifications_exploitation,
            :demarche_homologation_aerodrome, :demarche_licences_qualifications, :demarche_certificat_aerodrome,
            :demarche_agrement_organisme_formation, :demarche_acceptation_certification_personnel, :demarche_certificat_medical,
            :demarche_acceptation_equipements, :demarche_approbation_manuel, :demarche_autorisation_exploitation_drones,
            :demarche_immatriculation_aeronefs, :demarche_activites_formation, :demarche_autre, :demarche_activites_surveillance,
            :details_reclamation, :date_reclamation, :type_demandeur, :nom, :prenom, :email, :telephone,
            :adresse_physique, :pieces_justificatives, :intitule_pieces, :recevabilite, :non_conformite,
            :description_non_conformite, :exigence, :activite_corrective, :nouveau_risque, :type_reclamation,
            :reclamation_autre_texte, :demarche_autre_texte, :canal_utilise, :numat
        )";

        $insert_reclamation = $pdo->prepare($sql);

        $params = [
            ':reclamation_accueil_orientation' => $reclamation_accueil_orientation,
            ':reclamation_facturation_paiement' => $reclamation_facturation_paiement,
            ':reclamation_publication_documents' => $reclamation_publication_documents,
            ':reclamation_rapports_supervision' => $reclamation_rapports_supervision,
            ':reclamation_delai_traitement' => $reclamation_delai_traitement,
            ':reclamation_titres_aeronautiques' => $reclamation_titres_aeronautiques,
            ':reclamation_interactions_traitement' => $reclamation_interactions_traitement,
            ':reclamation_aboutissement_demarche' => $reclamation_aboutissement_demarche,
            ':reclamation_autre' => $reclamation_autre,
            ':demarche_autorisations_survol' => $demarche_autorisations_survol,
            ':demarche_certificat_navigabilite' => $demarche_certificat_navigabilite,
            ':demarche_licence_exploitation' => $demarche_licence_exploitation,
            ':demarche_agrement_organismes_entretien' => $demarche_agrement_organismes_entretien,
            ':demarche_specifications_exploitation' => $demarche_specifications_exploitation,
            ':demarche_homologation_aerodrome' => $demarche_homologation_aerodrome,
            ':demarche_licences_qualifications' => $demarche_licences_qualifications,
            ':demarche_certificat_aerodrome' => $demarche_certificat_aerodrome,
            ':demarche_agrement_organisme_formation' => $demarche_agrement_organisme_formation,
            ':demarche_acceptation_certification_personnel' => $demarche_acceptation_certification_personnel,
            ':demarche_certificat_medical' => $demarche_certificat_medical,
            ':demarche_acceptation_equipements' => $demarche_acceptation_equipements,
            ':demarche_approbation_manuel' => $demarche_approbation_manuel,
            ':demarche_autorisation_exploitation_drones' => $demarche_autorisation_exploitation_drones,
            ':demarche_immatriculation_aeronefs' => $demarche_immatriculation_aeronefs,
            ':demarche_activites_formation' => $demarche_activites_formation,
            ':demarche_autre' => $demarche_autre,
            ':demarche_activites_surveillance' => $demarche_activites_surveillance,
            ':details_reclamation' => $details_reclamation,
            ':date_reclamation' => $date_reclamation,
            ':type_demandeur' => $type_demandeur,
            ':nom' => $nom,
            ':prenom' => $prenom,
            ':email' => $email,
            ':telephone' => $telephone,
            ':adresse_physique' => $adresse_physique,
            ':pieces_justificatives' => $pieces_justificatives,
            ':intitule_pieces' => $intitule_pieces,
            ':recevabilite' => NULL,
            ':non_conformite' => NULL,
            ':description_non_conformite' => NULL,
            ':exigence' => NULL,
            ':activite_corrective' => NULL,
            ':nouveau_risque' => NULL,
            ':type_reclamation' => $type_reclamation,
            ':reclamation_autre_texte' => $reclamation_autre_texte,
            ':demarche_autre_texte' => $demarche_autre_texte,
            ':canal_utilise' => $canal_utilise,
            ':numat' => $numat
        ];

        $insert_reclamation->execute($params);

        // Message de succès
        echo json_encode([
            'success' => true,
            'message' => "Votre réclamation a été soumise avec succès. Nous vous répondrons dans un délai maximum de cinq (05) jours ouvrés."
        ]);

    } catch (PDOException $e) {
        // Message d'erreur
        echo json_encode([
            'success' => false,
            'message' => "Erreur lors de l'enregistrement : " . $e->getMessage()
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'message' => "Méthode de requête non autorisée."
    ]);
}
?>
