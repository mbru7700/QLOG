<?php
require_once('../param_connexion_bdd/connexiondb.php');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idreclamation = isset($_POST['idreclamation']) ? (int)$_POST['idreclamation'] : 0;

    // Récupérer toutes les données du formulaire
    $date_soumission = $_POST['date_soumission'];
    $type_reclamation = $_POST['type_reclamation'];
    $recevabilite = $_POST['recevabilite'];
    $etat_reclamation = $_POST['etat_reclamation'];
    $date_reclamation = $_POST['date_reclamation'];
    $date_accus_reception = $_POST['date_accus_reception'];
    $date_reponse = $_POST['date_reponse'];
    $nom = $_POST['nom'];
    $prenom = $_POST['prenom'];
    $email = $_POST['email'];
    $telephone = $_POST['telephone'];
    $adresse_physique = $_POST['adresse_physique'];
    $details_reclamation = $_POST['details_reclamation'];
    $pieces_justificatives = $_POST['pieces_justificatives'];
    $intitule_pieces = $_POST['intitule_pieces'];

    // Récupérer les réclamations
    $reclamation_accueil_orientation = isset($_POST['reclamation_accueil_orientation']) ? '1' : '0';
    $reclamation_facturation_paiement = isset($_POST['reclamation_facturation_paiement']) ? '1' : '0';
    $reclamation_publication_documents = isset($_POST['reclamation_publication_documents']) ? '1' : '0';
    $reclamation_rapports_supervision = isset($_POST['reclamation_rapports_supervision']) ? '1' : '0';
    $reclamation_delai_traitement = isset($_POST['reclamation_delai_traitement']) ? '1' : '0';
    $reclamation_titres_aeronautiques = isset($_POST['reclamation_titres_aeronautiques']) ? '1' : '0';
    $reclamation_interactions_traitement = isset($_POST['reclamation_interactions_traitement']) ? '1' : '0';
    $reclamation_aboutissement_demarche = isset($_POST['reclamation_aboutissement_demarche']) ? '1' : '0';
    $reclamation_autre = isset($_POST['reclamation_autre']) ? '1' : '0';
    $reclamation_autre_texte = $_POST['reclamation_autre_texte'];

    // Récupérer les démarches
    $demarche_autorisations_survol = isset($_POST['demarche_autorisations_survol']) ? '1' : '0';
    $demarche_certificat_navigabilite = isset($_POST['demarche_certificat_navigabilite']) ? '1' : '0';
    $demarche_licence_exploitation = isset($_POST['demarche_licence_exploitation']) ? '1' : '0';
    $demarche_agrement_organismes_entretien = isset($_POST['demarche_agrement_organismes_entretien']) ? '1' : '0';
    $demarche_specifications_exploitation = isset($_POST['demarche_specifications_exploitation']) ? '1' : '0';
    $demarche_homologation_aerodrome = isset($_POST['demarche_homologation_aerodrome']) ? '1' : '0';
    $demarche_licences_qualifications = isset($_POST['demarche_licences_qualifications']) ? '1' : '0';
    $demarche_certificat_aerodrome = isset($_POST['demarche_certificat_aerodrome']) ? '1' : '0';
    $demarche_agrement_organisme_formation = isset($_POST['demarche_agrement_organisme_formation']) ? '1' : '0';
    $demarche_acceptation_certification_personnel = isset($_POST['demarche_acceptation_certification_personnel']) ? '1' : '0';
    $demarche_certificat_medical = isset($_POST['demarche_certificat_medical']) ? '1' : '0';
    $demarche_acceptation_equipements = isset($_POST['demarche_acceptation_equipements']) ? '1' : '0';
    $demarche_approbation_manuel = isset($_POST['demarche_approbation_manuel']) ? '1' : '0';
    $demarche_autorisation_exploitation_drones = isset($_POST['demarche_autorisation_exploitation_drones']) ? '1' : '0';
    $demarche_immatriculation_aeronefs = isset($_POST['demarche_immatriculation_aeronefs']) ? '1' : '0';
    $demarche_activites_formation = isset($_POST['demarche_activites_formation']) ? '1' : '0';
    $demarche_activites_surveillance = isset($_POST['demarche_activites_surveillance']) ? '1' : '0';
    $demarche_autre = isset($_POST['demarche_autre']) ? '1' : '0';
    $demarche_autre_texte = $_POST['demarche_autre_texte'];

    // Récupérer les données de traitement
    $non_conformite = $_POST['non_conformite'];
    $description_non_conformite = $_POST['description_non_conformite'];
    $exigence = $_POST['exigence'];
    $activite_corrective = $_POST['activite_corrective'];
    $nouveau_risque = $_POST['nouveau_risque'];

    if ($idreclamation > 0) {
        $update_sql = "UPDATE `formulaire_reclamation_client_smq` SET
                        `date_soumission` = :date_soumission,
                        `type_reclamation` = :type_reclamation,
                        `recevabilite` = :recevabilite,
                        `etat_reclamation` = :etat_reclamation,
                        `date_reclamation` = :date_reclamation,
                        `date_accus_reception` = :date_accus_reception,
                        `date_reponse` = :date_reponse,
                        `nom` = :nom,
                        `prenom` = :prenom,
                        `email` = :email,
                        `telephone` = :telephone,
                        `adresse_physique` = :adresse_physique,
                        `details_reclamation` = :details_reclamation,
                        `pieces_justificatives` = :pieces_justificatives,
                        `intitule_pieces` = :intitule_pieces,
                        `reclamation_accueil_orientation` = :reclamation_accueil_orientation,
                        `reclamation_facturation_paiement` = :reclamation_facturation_paiement,
                        `reclamation_publication_documents` = :reclamation_publication_documents,
                        `reclamation_rapports_supervision` = :reclamation_rapports_supervision,
                        `reclamation_delai_traitement` = :reclamation_delai_traitement,
                        `reclamation_titres_aeronautiques` = :reclamation_titres_aeronautiques,
                        `reclamation_interactions_traitement` = :reclamation_interactions_traitement,
                        `reclamation_aboutissement_demarche` = :reclamation_aboutissement_demarche,
                        `reclamation_autre` = :reclamation_autre,
                        `reclamation_autre_texte` = :reclamation_autre_texte,
                        `demarche_autorisations_survol` = :demarche_autorisations_survol,
                        `demarche_certificat_navigabilite` = :demarche_certificat_navigabilite,
                        `demarche_licence_exploitation` = :demarche_licence_exploitation,
                        `demarche_agrement_organismes_entretien` = :demarche_agrement_organismes_entretien,
                        `demarche_specifications_exploitation` = :demarche_specifications_exploitation,
                        `demarche_homologation_aerodrome` = :demarche_homologation_aerodrome,
                        `demarche_licences_qualifications` = :demarche_licences_qualifications,
                        `demarche_certificat_aerodrome` = :demarche_certificat_aerodrome,
                        `demarche_agrement_organisme_formation` = :demarche_agrement_organisme_formation,
                        `demarche_acceptation_certification_personnel` = :demarche_acceptation_certification_personnel,
                        `demarche_certificat_medical` = :demarche_certificat_medical,
                        `demarche_acceptation_equipements` = :demarche_acceptation_equipements,
                        `demarche_approbation_manuel` = :demarche_approbation_manuel,
                        `demarche_autorisation_exploitation_drones` = :demarche_autorisation_exploitation_drones,
                        `demarche_immatriculation_aeronefs` = :demarche_immatriculation_aeronefs,
                        `demarche_activites_formation` = :demarche_activites_formation,
                        `demarche_activites_surveillance` = :demarche_activites_surveillance,
                        `demarche_autre` = :demarche_autre,
                        `demarche_autre_texte` = :demarche_autre_texte,
                        `non_conformite` = :non_conformite,
                        `description_non_conformite` = :description_non_conformite,
                        `exigence` = :exigence,
                        `activite_corrective` = :activite_corrective,
                        `nouveau_risque` = :nouveau_risque
                        WHERE `idreclamation` = :idreclamation";

        $update_stmt = $pdo->prepare($update_sql);
        $update_stmt->execute([
            ':date_soumission' => $date_soumission,
            ':type_reclamation' => $type_reclamation,
            ':recevabilite' => $recevabilite,
            ':etat_reclamation' => $etat_reclamation,
            ':date_reclamation' => $date_reclamation,
            ':date_accus_reception' => $date_accus_reception,
            ':date_reponse' => $date_reponse,
            ':nom' => $nom,
            ':prenom' => $prenom,
            ':email' => $email,
            ':telephone' => $telephone,
            ':adresse_physique' => $adresse_physique,
            ':details_reclamation' => $details_reclamation,
            ':pieces_justificatives' => $pieces_justificatives,
            ':intitule_pieces' => $intitule_pieces,
            ':reclamation_accueil_orientation' => $reclamation_accueil_orientation,
            ':reclamation_facturation_paiement' => $reclamation_facturation_paiement,
            ':reclamation_publication_documents' => $reclamation_publication_documents,
            ':reclamation_rapports_supervision' => $reclamation_rapports_supervision,
            ':reclamation_delai_traitement' => $reclamation_delai_traitement,
            ':reclamation_titres_aeronautiques' => $reclamation_titres_aeronautiques,
            ':reclamation_interactions_traitement' => $reclamation_interactions_traitement,
            ':reclamation_aboutissement_demarche' => $reclamation_aboutissement_demarche,
            ':reclamation_autre' => $reclamation_autre,
            ':reclamation_autre_texte' => $reclamation_autre_texte,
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
            ':demarche_activites_surveillance' => $demarche_activites_surveillance,
            ':demarche_autre' => $demarche_autre,
            ':demarche_autre_texte' => $demarche_autre_texte,
            ':non_conformite' => $non_conformite,
            ':description_non_conformite' => $description_non_conformite,
            ':exigence' => $exigence,
            ':activite_corrective' => $activite_corrective,
            ':nouveau_risque' => $nouveau_risque,
            ':idreclamation' => $idreclamation
        ]);

        echo json_encode(['success' => true, 'message' => 'Réclamation mise à jour avec succès.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'ID de réclamation invalide.']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée.']);
}
?>
