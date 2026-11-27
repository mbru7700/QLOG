<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if (isset($_GET['idmaitrisedoc'])) {
    $idmaitrisedoc = $_GET['idmaitrisedoc'];

    if (!is_numeric($idmaitrisedoc)) {
        echo json_encode(['error' => 'ID de document invalide']);
        exit;
    }

    try {
        $sql = "
            SELECT 
                maitrise_doc_smq.idmaitrisedoc,
                service_anac.libserv AS origine,
                maitrise_doc_smq.libelle_doc,
                domaine.nomdomaine,
                domaine.libel_domaine,
                processus_smq.nomprocessus,
                processus_smq.codeprocessus,
                nature_document_smq.naturedoc,
                maitrise_doc_smq.utilisation,
                maitrise_doc_smq.numero_doc,
                DATE_FORMAT(maitrise_doc_smq.date_revision, '%d/%m/%Y') AS date_revision,
                DATE_FORMAT(maitrise_doc_smq.date_creation, '%d/%m/%Y') AS date_creation,
                maitrise_doc_smq.version,
                maitrise_doc_smq.action_mene,
                maitrise_doc_smq.ancien_code,
                personnel_anac.nomag,
                personnel_anac.prenag,
                maitrise_doc_smq.datesaizi,
                maitrise_doc_smq.joindre_doc_codifie
            FROM maitrise_doc_smq
            LEFT JOIN processus_smq ON processus_smq.idprocessus = maitrise_doc_smq.idprocessus
            LEFT JOIN service_anac ON service_anac.codeserv = maitrise_doc_smq.codeserv
            LEFT JOIN nature_document_smq ON nature_document_smq.idnaturedoc = maitrise_doc_smq.idnaturedoc
            LEFT JOIN domaine ON domaine.iddomaine = maitrise_doc_smq.iddomaine
            LEFT JOIN personnel_anac ON personnel_anac.numat = maitrise_doc_smq.numat
            WHERE maitrise_doc_smq.idmaitrisedoc = :idmaitrisedoc
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':idmaitrisedoc', $idmaitrisedoc, PDO::PARAM_INT);
        $stmt->execute();
        $documentDetails = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($documentDetails) {
            foreach ($documentDetails as $key => $value) {
                if ($value === null) {
                    $documentDetails[$key] = '';
                }
            }
            echo json_encode($documentDetails);
        } else {
            echo json_encode(['error' => 'Document non trouvé']);
        }
    } catch (PDOException $e) {
        echo json_encode(['error' => 'Erreur base de données: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['error' => 'ID de document non fourni']);
}
?>