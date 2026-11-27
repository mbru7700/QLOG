<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Récupération des données du formulaire
    $idmaitrisedoc = $_POST['idmaitrisedoc'] ?? '';
    
    if (empty($idmaitrisedoc)) {
        header("Location: maitrise_liste_document.php?message=" . urlencode("❌ ID de document manquant") . "&type=error");
        exit;
    }

    // Récupération de toutes les données du formulaire
    $idprocessus = $_POST['idprocessus'] ?? '';
    $idnaturedoc = $_POST['idnaturedoc'] ?? '';
    $codeserv = $_POST['codeserv'] ?? '';
    $iddomaine = $_POST['iddomaine'] ?? '';
    $libelle_doc = $_POST['libelle_doc'] ?? '';
    $utilisation = $_POST['utilisation'] ?? '';
    $numero_doc = $_POST['numero_doc'] ?? '';
    $date_creation = $_POST['date_creation'] ?? '';
    $version = $_POST['version'] ?? '';
    $date_revision = $_POST['date_revision'] ?? '';
    $action_mene = $_POST['action_mene'] ?? '';
    $ancien_code = $_POST['ancien_code'] ?? '';

    try {
        // Vérifier d'abord si le document existe
        $check_sql = "SELECT idmaitrisedoc, joindre_doc_codifie FROM maitrise_doc_smq WHERE idmaitrisedoc = ?";
        $check_stmt = $pdo->prepare($check_sql);
        $check_stmt->execute([$idmaitrisedoc]);
        $existing_document = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$existing_document) {
            header("Location: maitrise_liste_document.php?message=" . urlencode("❌ Document non trouvé") . "&type=error");
            exit;
        }

        // Gestion du fichier joint
        $joindre_doc_codifie = $existing_document['joindre_doc_codifie']; // Garder l'ancien fichier par défaut
        
        if (isset($_FILES['joindre_doc_codifie']) && $_FILES['joindre_doc_codifie']['error'] == UPLOAD_ERR_OK) {
            $uploadDir = 'GEDQLOG/';
            $fileName = str_replace(' ', '_', basename($_FILES['joindre_doc_codifie']['name']));
            $uploadFile = $uploadDir . $fileName;

            if (move_uploaded_file($_FILES['joindre_doc_codifie']['tmp_name'], $uploadFile)) {
                // Supprimer l'ancien fichier s'il existe
                if (!empty($existing_document['joindre_doc_codifie']) && file_exists($uploadDir . $existing_document['joindre_doc_codifie'])) {
                    unlink($uploadDir . $existing_document['joindre_doc_codifie']);
                }
                $joindre_doc_codifie = $fileName;
            }
        }

        // Préparation de la requête de mise à jour
        $sql = "UPDATE maitrise_doc_smq SET
                idprocessus = :idprocessus,
                idnaturedoc = :idnaturedoc,
                codeserv = :codeserv,
                iddomaine = :iddomaine,
                libelle_doc = :libelle_doc,
                utilisation = :utilisation,
                numero_doc = :numero_doc,
                date_creation = :date_creation,
                version = :version,
                date_revision = :date_revision,
                action_mene = :action_mene,
                ancien_code = :ancien_code,
                joindre_doc_codifie = :joindre_doc_codifie
            WHERE idmaitrisedoc = :idmaitrisedoc";

        $update_doc = $pdo->prepare($sql);

        $params = [
            ':idprocessus' => $idprocessus,
            ':idnaturedoc' => $idnaturedoc,
            ':codeserv' => $codeserv,
            ':iddomaine' => $iddomaine,
            ':libelle_doc' => $libelle_doc,
            ':utilisation' => $utilisation,
            ':numero_doc' => $numero_doc,
            ':date_creation' => $date_creation,
            ':version' => $version,
            ':date_revision' => $date_revision,
            ':action_mene' => $action_mene,
            ':ancien_code' => $ancien_code,
            ':joindre_doc_codifie' => $joindre_doc_codifie,
            ':idmaitrisedoc' => $idmaitrisedoc
        ];

        $update_doc->execute($params);

        // Message de succès
        $msg = urlencode("✅ Document modifié avec succès !");
        $type = "success";
        
        // Redirection vers la page de liste avec message
        header("Location: maitrise_liste_document.php?message=$msg&type=$type");
        exit;

    } catch (PDOException $e) {
        // Message d'erreur
        $msg = urlencode("❌ Erreur lors de la modification : " . $e->getMessage());
        $type = "error";
        header("Location: maitrise_liste_document.php?message=$msg&type=$type");
        exit;
    }
} else {
    // Redirection si la méthode n'est pas POST
    header("Location: maitrise_liste_document.php");
    exit;

    
}
?>