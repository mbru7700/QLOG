<?php
session_start();
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="PLANNING_AUDITS_'.$_GET['annee'].'.xls"');

require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

// Récupérer l'année depuis l'URL
$annee = isset($_GET['annee']) ? (int)$_GET['annee'] : date('Y');

// Récupérer la liste des processus
$processusList = $pdo->query("SELECT idprocessus, codeprocessus, nomprocessus FROM processus_smq ORDER BY codeprocessus ASC")->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les données du planning pour l'année sélectionnée
$planningData = [];
$stmt = $pdo->prepare("
    SELECT semaine, mois, idprocessus
    FROM planning_audit_smq
    WHERE annee = ?
    ORDER BY semaine, mois
");
$stmt->execute([$annee]);
$planningData = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Organiser les données par semaine
$planningBySemaine = [];
foreach ($planningData as $data) {
    $semaine = $data['semaine'];
    $idprocessus = $data['idprocessus'];
    if (!isset($planningBySemaine[$semaine])) {
        $planningBySemaine[$semaine] = [];
    }
    $planningBySemaine[$semaine][] = $idprocessus;
}

// Générer les mois et les couleurs
$mois = [
    1  => ['nom' => 'JANVIER',   'couleur' => '#d4f1f4'],
    2  => ['nom' => 'FEVRIER',   'couleur' => '#d4f4e1'],
    3  => ['nom' => 'MARS',      'couleur' => '#f9f4d4'],
    4  => ['nom' => 'AVRIL',     'couleur' => '#f9e1d4'],
    5  => ['nom' => 'MAI',       'couleur' => '#e8d4f9'],
    6  => ['nom' => 'JUIN',      'couleur' => '#f9d4e7'],
    7  => ['nom' => 'JUILLET',   'couleur' => '#e1d4f9'],
    8  => ['nom' => 'AOUT',      'couleur' => '#d4f9f4'],
    9  => ['nom' => 'SEPTEMBRE', 'couleur' => '#f4f9d4'],
    10 => ['nom' => 'OCTOBRE',   'couleur' => '#f9d4d4'],
    11 => ['nom' => 'NOVEMBRE',  'couleur' => '#d4f9e7'],
    12 => ['nom' => 'DECEMBRE',  'couleur' => '#f4d4f9']
];

// Générer les semaines pour chaque mois (logique visuelle)
$semainesParMois = [
    1  => range(1, 5),    // Janvier: S01-S05
    2  => range(6, 9),    // Février: S06-S09
    3  => range(10, 14),  // Mars: S10-S14
    4  => range(15, 18),  // Avril: S15-S18
    5  => range(19, 22),  // Mai: S19-S22
    6  => range(23, 26),  // Juin: S23-S26
    7  => range(27, 31),  // Juillet: S27-S31
    8  => range(32, 35),  // Août: S32-S35
    9  => range(36, 39),  // Septembre: S36-S39
    10 => range(40, 44),  // Octobre: S40-S44
    11 => range(45, 48),  // Novembre: S45-S48
    12 => range(49, 53)   // Décembre: S49-S53
];
?>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>PLANNING ANNUEL D'AUDITS - <?= $annee ?></title>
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
            text-align: center;
            vertical-align: middle;
        }
        th {
            background-color: #002D72;
            color: white;
        }
        .mois-header {
            background-color: #002D72;
            color: white;
        }
        .semaine-header {
            background-color: #f0f0f0;
            font-weight: bold;
        }
        .janvier { background-color: #d4f1f4; }
        .fevrier { background-color: #d4f4e1; }
        .mars { background-color: #f9f4d4; }
        .avril { background-color: #f9e1d4; }
        .mai { background-color: #e8d4f9; }
        .juin { background-color: #f9d4e7; }
        .juillet { background-color: #e1d4f9; }
        .aout { background-color: #d4f9f4; }
        .septembre { background-color: #f4f9d4; }
        .octobre { background-color: #f9d4d4; }
        .novembre { background-color: #d4f9e7; }
        .decembre { background-color: #f4d4f9; }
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
        <h1>PLANNING ANNUEL D'AUDITS - <?= $annee ?></h1>
        <h2>Code : QM-QUA-M2-L-I-033</h2>
        <h2>Version : 01</h2>
        <h2>Date d'édition : <?= date('d/m/Y'); ?></h2>
    </div>

    <table>
        <thead>
            <tr>
                <th rowspan="2" style="vertical-align: middle; text-align: center; background-color: #002D72; color: white;">Semaine</th>
                <?php
                // Afficher les en-têtes de mois avec le bon nombre de colonnes
                for ($m = 1; $m <= 12; $m++):
                    $nbSemaines = count($semainesParMois[$m]);
                ?>
                    <th colspan="<?= $nbSemaines; ?>" class="mois-header" style="background-color: <?= $mois[$m]['couleur']; ?>;">
                        <?= $mois[$m]['nom']; ?>
                    </th>
                <?php endfor; ?>
            </tr>
            <tr>
                <?php
                // Afficher les numéros de semaine
                for ($m = 1; $m <= 12; $m++):
                    foreach ($semainesParMois[$m] as $semaine):
                        $moisClass = strtolower($mois[$m]['nom']);
                ?>
                    <th class="semaine-header" style="background-color: <?= $mois[$m]['couleur']; ?>;">
                        S<?= str_pad($semaine, 2, '0', STR_PAD_LEFT); ?>
                    </th>
                <?php
                    endforeach;
                endfor;
                ?>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td style="background-color: #002D72; color: white; vertical-align: middle; text-align: center;">
                    <strong>Processus</strong>
                </td>
                <?php
                // Afficher les cellules de processus par semaine
                for ($m = 1; $m <= 12; $m++):
                    foreach ($semainesParMois[$m] as $semaine):
                        $moisClass = strtolower($mois[$m]['nom']);
                ?>
                    <td class="<?= $moisClass; ?>" style="vertical-align: top; min-width: 120px; padding: 5px;">
                        <?= isset($planningBySemaine[$semaine]) ?
                            implode("<br>", array_map(function($id) use ($processusList) {
                                foreach ($processusList as $p) {
                                    if ($p['idprocessus'] == $id) {
                                        return htmlspecialchars($p['codeprocessus']);
                                    }
                                }
                                return '';
                            }, $planningBySemaine[$semaine]))
                            : '--'; ?>
                    </td>
                <?php
                    endforeach;
                endfor;
                ?>
            </tr>
        </tbody>
    </table>

    <div class="footer">
        <p>
            ✍️ <strong>Edité depuis le système de suivi des audits internes</strong><br>
            📚 <em>CELLULE QUALITE ANAC - GABON</em><br>
            🗓️ Le <strong><?= date('d/m/Y'); ?></strong> à <strong><?= date("H:i"); ?></strong>
        </p>
    </div>
</body>
</html>
