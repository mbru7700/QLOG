<?php
session_start();
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="FICHIER_DE_SUIVI_DES_DOCUMENTS.xls"');
require_once('../param_connexion_bdd/connexiondb.php');

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Construire la requête SQL en fonction du profil
$sql = "SELECT
        maitrise_doc_smq.idmaitrisedoc,
        service_anac.libserv AS origine,
        maitrise_doc_smq.libelle_doc AS intitule,
        domaine.nomdomaine AS domaine,
        domaine.libel_domaine,
        processus_smq.nomprocessus AS processus,
        processus_smq.codeprocessus AS code_processus,
        nature_document_smq.naturedoc AS nature,
        maitrise_doc_smq.utilisation,
       CONCAT(service_anac.abrevserv, '-', domaine.nomdomaine, '-', processus_smq.codeprocessus, '-', nature_document_smq.docnature, '-', maitrise_doc_smq.utilisation, '-', maitrise_doc_smq.numero_doc) AS numero,
        DATE_FORMAT(maitrise_doc_smq.date_revision, '%d/%m/%Y') AS date_revision,
        maitrise_doc_smq.version,
        DATE_FORMAT(maitrise_doc_smq.date_creation, '%d/%m/%Y') AS date_creation,
        maitrise_doc_smq.action_mene AS actions_a_meners,
        maitrise_doc_smq.ancien_code,
        personnel_anac.nomag,
        personnel_anac.prenag,
        maitrise_doc_smq.datesaizi

    FROM maitrise_doc_smq

    LEFT JOIN processus_smq ON processus_smq.idprocessus = maitrise_doc_smq.idprocessus
    LEFT JOIN service_anac ON service_anac.codeserv = maitrise_doc_smq.codeserv
    LEFT JOIN nature_document_smq ON nature_document_smq.idnaturedoc = maitrise_doc_smq.idnaturedoc
    LEFT JOIN domaine ON domaine.iddomaine = maitrise_doc_smq.iddomaine
    LEFT JOIN personnel_anac ON personnel_anac.numat = maitrise_doc_smq.numat
";

// Ajouter la condition WHERE si l'utilisateur n'est pas administrateur
if (!$isAdmin) {
    $sql .= " WHERE service_anac.codeserv = :codeserv";
}

$sql .= " ORDER BY maitrise_doc_smq.idmaitrisedoc DESC;";

$stmt = $pdo->prepare($sql);
if (!$isAdmin) {
    $stmt->bindParam(':codeserv', $codeserv, PDO::PARAM_INT);
}
$stmt->execute();
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalDocuments = count($documents);
?>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>FICHIER DE SUIVI DES DOCUMENTS</title>
    <style type="text/css">
        body {
            font-family: "Candara", sans-serif;
            margin: 0;
            padding: 20px;
        }
        .banner {
            text-align: center;
            margin-bottom: 20px;
        }
        .banner img {
            max-width: 100%;
            height: auto;
        }
        h1 {
            text-align: center;
            font-size: 24px;
            margin-bottom: 20px;
            color: #002D72;
        }
        h2 {
            font-size: 18px;
            margin-bottom: 10px;
            color: #002D72;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            border: 1px solid #002D72;
            padding: 8px;
            text-align: left;
        }
        th {
            background-color: #002D72;
            color: white;
        }
        tr:nth-child(even) {
            background-color: #f2f2f2;
        }
        .document-cree {
            background-color: #FFCCCC !important;
        }
        .document-revise {
            background-color: #FFFFCC !important;
        }
        .document-codifie {
            background-color: #CCCCFF !important;
        }
        .document-maitrise {
            background-color: #CCFFCC !important;
        }
        .footer {
            margin-top: 20px;
            text-align: center;
            font-style: italic;
            font-size: 30px;
        }
    </style>
</head>
<body>

    <div class="header">
        <h1>LISTE DES DOCUMENTS</h1>
        <h2>Nombre total de documents : <?php echo $totalDocuments; ?></h2>
        <h2>Code : QM-QUA-M2-F-I-024</h2>
        <h2>Version : 01</h2>
        <h2>Date d'édition : <?php echo date('d/m/Y'); ?></h2>
    </div>

    <table>
        <thead>
            <tr>
                <th>Origine</th>
                <th>Intitulé</th>
                <th>Domaine</th>
                <th>Processus</th>
                <th>Code Processus</th>
                <th>Nature</th>
                <th>Utilisation</th>
                <th>Numéro</th>
                <th>Date de révision</th>
                <th>Version</th>
                <th>Date de création</th>
                <th>Actions à mener</th>
                <th>Ancien code</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($documents as $document) {
                $rowClass = '';
                switch ($document['actions_a_meners']) {
                    case 'CREER':
                        $rowClass = 'document-cree';
                        break;
                    case 'REVISER':
                        $rowClass = 'document-revise';
                        break;
                    case 'CODIFIER':
                        $rowClass = 'document-codifie';
                        break;
                    case 'DOCUMENT_MAITRISE':
                        $rowClass = 'document-maitrise';
                        break;
                }
            ?>
            <tr class="<?php echo $rowClass; ?>">
                <td><?php echo htmlspecialchars($document['origine']); ?></td>
                <td><?php echo htmlspecialchars($document['intitule']); ?></td>
                <td><?php echo htmlspecialchars($document['domaine']); ?></td>
                <td><?php echo htmlspecialchars($document['processus']); ?></td>
                <td><?php echo htmlspecialchars($document['code_processus']); ?></td>
                <td><?php echo htmlspecialchars($document['nature']); ?></td>
                <td><?php echo htmlspecialchars($document['utilisation']); ?></td>
                <td><?php echo htmlspecialchars($document['numero']); ?></td>
                <td><?php echo htmlspecialchars($document['date_revision']); ?></td>
                <td><?php echo htmlspecialchars($document['version']); ?></td>
                <td><?php echo htmlspecialchars($document['date_creation']); ?></td>
                <td><?php echo htmlspecialchars($document['actions_a_meners']); ?></td>
                <td><?php echo htmlspecialchars($document['ancien_code']); ?></td>
            </tr>
            <?php } ?>
        </tbody>
    </table>

    <div class="footer">
        <p>
            ✍️ <strong>Edité depuis le système de suivi des documents</strong><br>
            📚 <em>CELLULE QUALITE ANAC -GABON</em><br>
            🗓️ Le <strong><?php echo date('d/m/Y'); ?></strong> à <strong><?php echo date("H:i"); ?></strong>
        </p>
    </div>
</body>
</html>
