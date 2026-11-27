<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if (isset($_GET['idpac'])) {
    $idpac = $_GET['idpac'];

    if (!is_numeric($idpac)) {
        echo json_encode(['error' => 'ID de plan invalide']);
        exit;
    }

    try {
        $sql = "SELECT 
                plan_amelioration_continu_smq.idpac,
                plan_amelioration_continu_smq.nouvo_risque,
                plan_amelioration_continu_smq.critere_verification,
                
                plan_amelioration_continu_smq.description_constat,
                plan_amelioration_continu_smq.nature_constat,
                plan_amelioration_continu_smq.impact_constat,
                plan_amelioration_continu_smq.correction,
                plan_amelioration_continu_smq.delai_correction,
                plan_amelioration_continu_smq.causes_constat,
                plan_amelioration_continu_smq.actions_correctives,
                plan_amelioration_continu_smq.collaborateurs,
                plan_amelioration_continu_smq.date_fin_prevue,
                plan_amelioration_continu_smq.date_report_1,
                plan_amelioration_continu_smq.date_report_2,
                plan_amelioration_continu_smq.acceptation_pac,
                plan_amelioration_continu_smq.ref_preuves_mise_en_oeuvre,
                plan_amelioration_continu_smq.date_mise_en_oeuvre,
                plan_amelioration_continu_smq.date_verification_efficacite,
                plan_amelioration_continu_smq.action_efficace,
                plan_amelioration_continu_smq.nouveaux_risques_opportunites,
                plan_amelioration_continu_smq.statut,
                plan_amelioration_continu_smq.commentaire,
                personnel_anac.nomag,
                personnel_anac.prenag,
                personnel_anac.numat,
                plan_amelioration_continu_smq.datesaizi,
                responsable_action_smq.responsable,
                origine_source_smq.source,
                processus_smq.idprocessus,
                processus_smq.nomprocessus,
                processus_smq.codeprocessus,
                processus_smq.sponsorprocessus,
                processus_smq.piloteprocessus,
                processus_smq.copiloteprocessus,
                service_anac.libserv,
                service_anac.codeserv,
                service_anac.abrevserv,
                direction_anac.libdirec
            FROM plan_amelioration_continu_smq

            LEFT JOIN personnel_anac on personnel_anac.numat=plan_amelioration_continu_smq.numat
            LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source=plan_amelioration_continu_smq.idorigine_source
            LEFT JOIN processus_smq ON processus_smq.idprocessus=plan_amelioration_continu_smq.idprocessus
            LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable=plan_amelioration_continu_smq.idresponsable
            LEFT JOIN service_anac on service_anac.codeserv=processus_smq.codeserv
            LEFT JOIN direction_anac ON direction_anac.codedirec=service_anac.codedirec
            WHERE plan_amelioration_continu_smq.idpac = :idpac
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':idpac', $idpac, PDO::PARAM_INT);
        $stmt->execute();
        $planDetails = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($planDetails) {
            foreach ($planDetails as $key => $value) {
                if ($value === null) {
                    $planDetails[$key] = '';
                }
            }
            echo json_encode($planDetails);
        } else {
            echo json_encode(['error' => 'Plan non trouvé']);
        }
    } catch (PDOException $e) {
        echo json_encode(['error' => 'Erreur base de données: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['error' => 'ID de plan non fourni']);
}
?>