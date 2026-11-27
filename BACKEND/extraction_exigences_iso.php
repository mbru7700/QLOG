<?php
session_start();
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="EXIGENCES_ISO_9001_2015.xls"');
require_once('../param_connexion_bdd/connexiondb.php');

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Construire la requête SQL
$sql = "SELECT
        id_exigence,
        chapitre,
        sous_chapitre,
        titre_exigence
    FROM exigences_iso9001_2015
";

$sql .= " ORDER BY CAST(SUBSTRING_INDEX(chapitre, '.', 1) AS UNSIGNED), 
                 CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(chapitre, '.', 2), '.', -1) AS UNSIGNED),
                 CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(chapitre, '.', 3), '.', -1) AS UNSIGNED),
                 sous_chapitre";

$stmt = $pdo->prepare($sql);
$stmt->execute();
$exigences = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalExigences = count($exigences);
?>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>EXIGENCES ISO 9001:2015</title>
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
            color: #03224c;
        }
        h2 {
            font-size: 18px;
            margin-bottom: 10px;
            color: #03224c;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            border: 1px solid #03224c;
            padding: 8px;
            text-align: left;
        }
        th {
            background-color: #03224c;
            color: white;
        }
        tr:nth-child(even) {
            background-color: #f2f2f2;
        }
        .footer {
            margin-top: 20px;
            text-align: center;
            font-style: italic;
            font-size: 14px;
        }
        .chapitre-principal {
            background-color: #e6f2ff !important;
            font-weight: bold;
        }
        .sous-chapitre {
            background-color: #f0f8ff !important;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>SYSTÈMES DE MANAGEMENT DE LA QUALITÉ — EXIGENCES</h1>
        <h2>NORME INTERNATIONALE ISO 9001:2015</h2>
        <h2>Nombre total d'exigences : <?php echo $totalExigences; ?></h2>
        <h2>Date d'édition : <?php echo date('d/m/Y'); ?></h2>
    </div>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Chapitre</th>
                <th>Sous-chapitre</th>
                <th>Titre de l'exigence</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $currentChapitre = '';
            foreach ($exigences as $exigence) {
                $rowClass = '';
                if ($exigence['chapitre'] != $currentChapitre) {
                    $rowClass = 'chapitre-principal';
                    $currentChapitre = $exigence['chapitre'];
                } else {
                    $rowClass = 'sous-chapitre';
                }
            ?>
            <tr class="<?php echo $rowClass; ?>">
                <td><?php echo htmlspecialchars($exigence['id_exigence']); ?></td>
                <td><strong><?php echo htmlspecialchars($exigence['chapitre']); ?></strong></td>
                <td><?php echo htmlspecialchars($exigence['sous_chapitre']); ?></td>
                <td><?php echo htmlspecialchars($exigence['titre_exigence']); ?></td>
            </tr>
            <?php } ?>
        </tbody>
    </table>
    <div class="footer">
        <p>
            ✍️ <strong>Edité depuis le système de gestion des exigences ISO 9001:2015</strong><br>
            📚 <em>CELLULE QUALITE ANAC - GABON</em><br>
            🗓️ Le <strong><?php echo date('d/m/Y'); ?></strong> à <strong><?php echo date("H:i"); ?></strong>
        </p>
    </div>
</body>
</html>