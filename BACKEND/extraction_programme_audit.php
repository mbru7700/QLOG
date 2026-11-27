<?php
session_start();
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="FICHIER_DE_SUIVI_DES_PROGRAMMES_D_AUDIT.xls"');
require_once('../param_connexion_bdd/connexiondb.php');

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Construire la requête SQL en fonction du profil
$sql = "SELECT
        programme_audit_smq.idprogramme_audit,
        programme_audit_smq.annee,
        programme_audit_smq.type_audit,
        programme_audit_smq.systeme_concerne,
        programme_audit_smq.criteres_audit,
        programme_audit_smq.processus_concerne,
        programme_audit_smq.auditeurs,
        programme_audit_smq.frequence,
        programme_audit_smq.periode,
        programme_audit_smq.statut,
        programme_audit_smq.observations,
        DATE_FORMAT(programme_audit_smq.date_creation, '%d/%m/%Y') AS date_creation
    FROM programme_audit_smq
";

// Ajouter la condition WHERE si l'utilisateur n'est pas administrateur
if (!$isAdmin) {
    $sql .= " WHERE programme_audit_smq.codeserv = :codeserv";
}

$sql .= " ORDER BY programme_audit_smq.idprogramme_audit DESC;";

$stmt = $pdo->prepare($sql);

if (!$isAdmin) {
    $stmt->bindParam(':codeserv', $codeserv, PDO::PARAM_INT);
}

$stmt->execute();
$programmes = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalProgrammes = count($programmes);
?>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>FICHIER DE SUIVI DES PROGRAMMES D'AUDIT</title>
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
        .statut-realise {
            background-color: #28a745;
            color: white;
            padding: 5px 10px;
            border-radius: 15px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .statut-non-realise {
            background-color: #dc3545;
            color: white;
            padding: 5px 10px;
            border-radius: 15px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .statut-planifie {
            background-color: #ffc107;
            color: black;
            padding: 5px 10px;
            border-radius: 15px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .statut-non-planifie {
            background-color: #6c757d;
            color: white;
            padding: 5px 10px;
            border-radius: 15px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .footer {
            margin-top: 20px;
            text-align: center;
            font-style: italic;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>LISTE DES PROGRAMMES D'AUDIT</h1>
        <h2>Nombre total de programmes : <?php echo $totalProgrammes; ?></h2>
        <h2>Code : QM-QUA-M2-I-I-040</h2>
        <h2>Version : 01</h2>
        <h2>Date d'édition : <?php echo date('d/m/Y'); ?></h2>
    </div>
    <table>
        <thead>
            <tr>
                <th>N°#ID</th>
                <th>Date de création</th>
                <th>Année</th>
                <th>Type d'audit</th>
                <th>Système concerné</th>
                <th>Critères d'audit</th>
                <th>Processus concernés</th>
                <th>Auditeurs</th>
                <th>Fréquence</th>
                <th>Période</th>
                <th>Statut</th>
                <th>Observations</th>
                
            </tr>
        </thead>
        <tbody>
            <?php foreach ($programmes as $programme) { ?>
            <tr>
                <td><?php echo htmlspecialchars($programme['idprogramme_audit']); ?></td>
                <td><?php echo htmlspecialchars($programme['date_creation']); ?></td>
                <td><?php echo htmlspecialchars($programme['annee']); ?></td>
                <td><?php echo htmlspecialchars($programme['type_audit']); ?></td>
                <td><?php echo htmlspecialchars($programme['systeme_concerne']); ?></td>
                <td><?php echo htmlspecialchars($programme['criteres_audit']); ?></td>
                <td><?php echo htmlspecialchars($programme['processus_concerne']); ?></td>
                <td><?php echo htmlspecialchars($programme['auditeurs']); ?></td>
                <td><?php echo htmlspecialchars($programme['frequence']); ?></td>
                <td><?php echo htmlspecialchars($programme['periode']); ?></td>
                <td>
                    <?php
                    // Récupérer la valeur du statut
                    $statut = htmlspecialchars($programme['statut']);

                    // Déterminer la classe CSS en fonction du statut
                    $statutClass = '';
                    if ($statut == 'Réalisé') {
                        $statutClass = 'statut-realise';
                    } elseif ($statut == 'Non réalisé') {
                        $statutClass = 'statut-non-realise';
                    } elseif ($statut == 'Planifié') {
                        $statutClass = 'statut-planifie';
                    } elseif ($statut == 'Non Planifié') {
                        $statutClass = 'statut-non-planifie';
                    }

                    // Afficher le statut avec la classe CSS appropriée
                    echo "<span class='$statutClass'>$statut</span>";
                    ?>
                </td>
                <td><?php echo htmlspecialchars($programme['observations']); ?></td>
                
            </tr>
            <?php } ?>
        </tbody>
    </table>
    <div class="footer">
        <p>
            ✍️ <strong>Edité depuis le système de suivi des programmes d'audit</strong><br>
            📚 <em>CELLULE QUALITE ANAC - GABON</em><br>
            🗓️ Le <strong><?php echo date('d/m/Y'); ?></strong> à <strong><?php echo date("H:i"); ?></strong>
        </p>
    </div>
</body>
</html>
