<?php
session_start();
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="FICHIER_DE_SUIVI_DES_AUDITEURS_INTERNES.xls"');
require_once('../param_connexion_bdd/connexiondb.php');

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Liste des provinces du Gabon
$provincesGabon = [
    "Estuaire (Libreville)",
    "Haut-Ogooué (Franceville)",
    "Moyen-Ogooué (Lambaréné)",
    "Ngounié (Mouila)",
    "Nyanga (Tchibanga)",
    "Ogooué-Ivindo (Makokou)",
    "Ogooué-Lolo (Koulamoutou)",
    "Ogooué-Maritime (Port-Gentil)",
    "Woleu-Ntem (Oyem)"
];

// Construire la requête SQL en fonction du profil
$sql = "SELECT
        ai.idauditer,
        ai.numat,
        CONCAT(ai.nomauditer, ' ', ai.prenomauditer) AS nom_complet,
        fa.libfct AS fonction,
        sa.libserv AS service,
        ai.qualification,
        ai.statut,
        ai.affectation,
        ai.champsaudit,
        ai.sexe,
        DATE_FORMAT(ai.date_creation, '%d/%m/%Y') AS date_creation
    FROM auditeur_interne_smq ai
    LEFT JOIN fonction_anac fa ON fa.codefct = ai.codefct
    LEFT JOIN service_anac sa ON sa.codeserv = ai.codeserv
    LEFT JOIN direction_anac da ON da.codedirec = sa.codedirec
";

// Ajouter la condition WHERE si l'utilisateur n'est pas administrateur
if (!$isAdmin) {
    $sql .= " WHERE sa.codeserv = :codeserv";
}

$sql .= " ORDER BY ai.idauditer DESC;";

$stmt = $pdo->prepare($sql);

if (!$isAdmin) {
    $stmt->bindParam(':codeserv', $codeserv, PDO::PARAM_INT);
}

$stmt->execute();
$auditeurs = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalAuditeurs = count($auditeurs);
?>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>FICHIER DE SUIVI DES AUDITEURS INTERNES</title>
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
        .auditeur-renouvellement {
            background-color: #FFCCCC !important;
        }
        .auditeur-initial {
            background-color: #FFFFCC !important;
        }
        .auditeur-autres {
            background-color: #CCCCFF !important;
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
        <h1>LISTE DES AUDITEURS INTERNES</h1>
        <h2>Nombre total d'auditeurs internes : <?php echo $totalAuditeurs; ?></h2>
        <h2>Code : QM-QUA-M2-L-I-032</h2>
        <h2>Version : 01</h2>
        <h2>Date d'édition : <?php echo date('d/m/Y'); ?></h2>
    </div>
    <table>
        <thead>
            <tr>
                <th>N° Matricule</th>
                <th>Nom & Prénom</th>
                <th>Fonction</th>
                <th>Service</th>
                <th>Qualification</th>
                <th>Statut</th>
                <th>Affectation</th>
                <th>Champ d'audit (exceptés)</th>
                <th>Sexe</th>
                <th>Date de création</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($auditeurs as $auditeur) {
                $rowClass = '';
                switch ($auditeur['statut']) {
                    case 'Renouvellement':
                        $rowClass = 'auditeur-renouvellement';
                        break;
                    case 'Initial':
                        $rowClass = 'auditeur-initial';
                        break;
                    case 'Autres':
                        $rowClass = 'auditeur-autres';
                        break;
                }
            ?>
            <tr class="<?php echo $rowClass; ?>">
                <td><?php echo htmlspecialchars($auditeur['numat']); ?></td>
                <td><?php echo htmlspecialchars($auditeur['nom_complet']); ?></td>
                <td><?php echo htmlspecialchars($auditeur['fonction']); ?></td>
                <td><?php echo htmlspecialchars($auditeur['service']); ?></td>
                <td><?php echo htmlspecialchars($auditeur['qualification']); ?></td>
                <td><?php echo htmlspecialchars($auditeur['statut']); ?></td>
                <td><?php echo htmlspecialchars($auditeur['affectation']); ?></td>
                <td><?php echo htmlspecialchars($auditeur['champsaudit']); ?></td>
                <td><?php echo htmlspecialchars($auditeur['sexe']); ?></td>
                <td><?php echo htmlspecialchars($auditeur['date_creation']); ?></td>
            </tr>
            <?php } ?>
        </tbody>
    </table>
    <div class="footer">
        <p>
            ✍️ <strong>Edité depuis le système de suivi des auditeurs internes</strong><br>
            📚 <em>CELLULE QUALITE ANAC - GABON</em><br>
            🗓️ Le <strong><?php echo date('d/m/Y'); ?></strong> à <strong><?php echo date("H:i"); ?></strong>
        </p>
    </div>
</body>
</html>
