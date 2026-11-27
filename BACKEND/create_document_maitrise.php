<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Récupération des données du formulaire
    $idprocessus = $_POST['idprocessus'] ?? '';
    $idnaturedoc = $_POST['idnaturedoc'] ?? '';
    $numat = $_POST['numat'] ?? '';
    $codeserv = $_POST['codeserv'] ?? '';
    $datesaizi = $_POST['datesaizi'] ?? '';
    $iddomaine = $_POST['iddomaine'] ?? '';
    $libelle_doc = $_POST['libelle_doc'] ?? '';
    $utilisation = $_POST['utilisation'] ?? '';
    $date_creation = $_POST['date_creation'] ?? '';
    $version = $_POST['version'] ?? '';
    $date_revision = $_POST['date_revision'] ?? '';
    $action_mene = $_POST['action_mene'] ?? '';
    $ancien_code = $_POST['ancien_code'] ?? '';

    try {
        // Générer le numéro de document automatiquement
        $numero_doc = generateNumeroDoc($pdo, $codeserv, $idnaturedoc, $utilisation);

        // Gestion du fichier joint
        $joindre_doc_codifie = '';
        if (isset($_FILES['joindre_doc_codifie']) && $_FILES['joindre_doc_codifie']['error'] == UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/GEDQLOG/';
            if (!file_exists($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            $fileName = str_replace(' ', '_', basename($_FILES['joindre_doc_codifie']['name']));
            $uploadFile = $uploadDir . $fileName;

            if (move_uploaded_file($_FILES['joindre_doc_codifie']['tmp_name'], $uploadFile)) {
                $joindre_doc_codifie = $fileName;
            }
        }

        // Préparation de la requête d'insertion
        $sql = "INSERT INTO maitrise_doc_smq (
            idprocessus, idnaturedoc, numat, codeserv, datesaizi, iddomaine, 
            libelle_doc, utilisation, numero_doc, date_creation, version, 
            date_revision, action_mene, ancien_code, joindre_doc_codifie
        ) VALUES (
            :idprocessus, :idnaturedoc, :numat, :codeserv, :datesaizi, :iddomaine,
            :libelle_doc, :utilisation, :numero_doc, :date_creation, :version,
            :date_revision, :action_mene, :ancien_code, :joindre_doc_codifie
        )";

        $insert_doc = $pdo->prepare($sql);
        $params = [
            ':idprocessus' => $idprocessus,
            ':idnaturedoc' => $idnaturedoc,
            ':numat' => $numat,
            ':codeserv' => $codeserv,
            ':datesaizi' => $datesaizi,
            ':iddomaine' => $iddomaine,
            ':libelle_doc' => $libelle_doc,
            ':utilisation' => $utilisation,
            ':numero_doc' => $numero_doc,
            ':date_creation' => $date_creation,
            ':version' => $version,
            ':date_revision' => $date_revision,
            ':action_mene' => $action_mene,
            ':ancien_code' => $ancien_code,
            ':joindre_doc_codifie' => $joindre_doc_codifie
        ];

        $insert_doc->execute($params);

        // Message de succès
        echo "
        <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                Swal.fire({
                    title: 'Succès !',
                    text: 'Document enregistré avec succès ! Numéro: $numero_doc',
                    icon: 'success',
                    confirmButtonText: 'D\\'ACCORD'
                }).then(() => {
                    window.location.href = 'maitrise_liste_document.php';
                });
            });
        </script>
        ";

    } catch (PDOException $e) {
        // Message d'erreur
        echo "
        <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                Swal.fire({
                    title: 'Erreur !',
                    text: 'Erreur lors de l\\'enregistrement : " . addslashes($e->getMessage()) . "',
                    icon: 'error',
                    confirmButtonText: 'D\\'ACCORD'
                }).then(() => {
                    window.location.href = 'maitrise_liste_document.php';
                });
            });
        </script>
        ";
    }
} else {
    header("Location: maitrise_liste_document.php");
    exit;
}

// Fonction pour générer le numéro de document automatiquement
function generateNumeroDoc($pdo, $codeserv, $idnaturedoc, $utilisation) {
    // Récupérer le dernier numéro pour cette combinaison
    $sql = "SELECT numero_doc FROM maitrise_doc_smq 
            WHERE codeserv = :codeserv 
            AND idnaturedoc = :idnaturedoc 
            AND utilisation = :utilisation 
            ORDER BY idmaitrisedoc DESC 
            LIMIT 1";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':codeserv' => $codeserv,
        ':idnaturedoc' => $idnaturedoc,
        ':utilisation' => $utilisation
    ]);
    
    $last_doc = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($last_doc && !empty($last_doc['numero_doc'])) {
        // Incrémenter le dernier numéro
        $last_number = intval($last_doc['numero_doc']);
        $new_number = str_pad($last_number + 1, 3, '0', STR_PAD_LEFT);
    } else {
        // Premier document pour cette combinaison
        $new_number = '001';
    }
    
    return $new_number;
}
?>