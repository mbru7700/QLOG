<?php
session_start();
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="PLAN_AMELIORATION_CONTINUE.xls"');
require_once('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Récupérer les filtres depuis l'URL
$filterOrigine = isset($_GET['filterOrigine']) ? $_GET['filterOrigine'] : '';
$filterProcessus = isset($_GET['filterProcessus']) ? $_GET['filterProcessus'] : '';
$filterNature = isset($_GET['filterNature']) ? $_GET['filterNature'] : '';
$filterStatut = isset($_GET['filterStatut']) ? $_GET['filterStatut'] : '';

// Construire la requête SQL en fonction du profil et des filtres
$sql = "SELECT origine_source_smq.code_source,plan_amelioration_continu_smq.idpac,
            plan_amelioration_continu_smq.description_constat,
            plan_amelioration_continu_smq.nature_constat,
            origine_source_smq.source AS origine,
            plan_amelioration_continu_smq.impact_constat,
            plan_amelioration_continu_smq.correction,
            plan_amelioration_continu_smq.delai_correction,
            plan_amelioration_continu_smq.causes_constat,
            plan_amelioration_continu_smq.actions_correctives,
            processus_smq.nomprocessus AS processus,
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
            plan_amelioration_continu_smq.commentaire

        FROM plan_amelioration_continu_smq

        LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source=plan_amelioration_continu_smq.idorigine_source
        LEFT JOIN processus_smq ON processus_smq.idprocessus=plan_amelioration_continu_smq.idprocessus
        LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable=plan_amelioration_continu_smq.idresponsable
        LEFT JOIN service_anac on service_anac.codeserv=processus_smq.codeserv
        LEFT JOIN direction_anac ON direction_anac.codedirec=service_anac.codedirec
        WHERE 1=1";

$params = [];

// Habilitation : processus affectés OU service direct de l'utilisateur.
// Accès total (Administrateur ou codeserv 8) : aucune restriction.
$accExtract = acc_clause_proc_ou_service('plan_amelioration_continu_smq.idprocessus', 'plan_amelioration_continu_smq.codeserv_direct', $codeserv);
$sql .= $accExtract['sql'];
foreach ($accExtract['params'] as $v) { $params[] = $v; }

// Appliquer les filtres
if (!empty($filterOrigine)) {
    $sql .= " AND plan_amelioration_continu_smq.idorigine_source = ?";
    $params[] = $filterOrigine;
}
if (!empty($filterProcessus)) {
    $sql .= " AND plan_amelioration_continu_smq.idprocessus = ?";
    $params[] = $filterProcessus;
}
if (!empty($filterNature)) {
    $sql .= " AND plan_amelioration_continu_smq.nature_constat = ?";
    $params[] = $filterNature;
}
if (!empty($filterStatut)) {
    $sql .= " AND plan_amelioration_continu_smq.statut = ?";
    $params[] = $filterStatut;
}

$sql .= " ORDER BY plan_amelioration_continu_smq.idpac DESC;";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$plans = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalPlans = count($plans);
?>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>PLAN D'AMÉLIORATION CONTINUE</title>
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
        <h1>PLAN D'AMÉLIORATION CONTINUE</h1>
        <h2>Nombre total de plans : <?php echo $totalPlans; ?></h2>
        <h2>Date d'édition : <?php echo date('d/m/Y'); ?></h2>
    </div>

    <table>
        <thead>
            <tr>
                <th>Réf du constat</th>
                <th>Description du Constat</th>
                <th>Nature Constat</th>
                <th>Origine</th>
                <th>Impact du constat sur les résultats</th>
                <th>Correction</th>
                <th>Délai de correction</th>
                <th>Causes ayant généré le constat</th>
                <th>Actions correctives</th>
                <th>Processus</th>
                <th>Collaborateur(s)</th>
                <th>Date de fin prévue</th>
                <th>Date Report 1</th>
                <th>Date Report 2</th>
                <th>Acceptation du PAC</th>
                <th>Réf de preuves de mise en œuvre</th>
                <th>Date de mise en œuvre</th>
                <th>Vérification de l'efficacité de l'action (date)</th>
                <th>Action efficace ? (Oui/Non)</th>
                <th>Nouveau risques ou opportunités ?</th>
                <th>Statut</th>
                <th>Commentaire</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($plans as $plan): ?>
            <tr>
                <td><?php echo htmlspecialchars($plan['code_source']); ?><?php echo htmlspecialchars($plan['idpac']); ?></td>
                <td><?php echo htmlspecialchars($plan['description_constat']); ?></td>
                <td><?php echo htmlspecialchars($plan['nature_constat']); ?></td>
                <td><?php echo htmlspecialchars($plan['origine']); ?></td>
                <td><?php echo htmlspecialchars($plan['impact_constat']); ?></td>
                <td><?php echo htmlspecialchars($plan['correction']); ?></td>
                <td>
                    <?php
                        if ($plan['delai_correction'] && $plan['delai_correction'] != '0000-00-00') {
                            echo date('d/m/Y', strtotime($plan['delai_correction']));
                        }
                    ?>
                </td>
                <td><?php echo htmlspecialchars($plan['causes_constat']); ?></td>
                <td><?php echo htmlspecialchars($plan['actions_correctives']); ?></td>
                <td><?php echo htmlspecialchars($plan['processus']); ?></td>
                <td><?php echo htmlspecialchars($plan['collaborateurs']); ?></td>
                <td>
                    <?php
                        if ($plan['date_fin_prevue'] && $plan['date_fin_prevue'] != '0000-00-00') {
                            echo date('d/m/Y', strtotime($plan['date_fin_prevue']));
                        }
                    ?>
                </td>
                <td>
                    <?php
                        if ($plan['date_report_1'] && $plan['date_report_1'] != '0000-00-00') {
                            echo date('d/m/Y', strtotime($plan['date_report_1']));
                        }
                    ?>
                </td>
                <td>
                    <?php
                        if ($plan['date_report_2'] && $plan['date_report_2'] != '0000-00-00') {
                            echo date('d/m/Y', strtotime($plan['date_report_2']));
                        }
                    ?>
                </td>
                <td><?php echo htmlspecialchars($plan['acceptation_pac']); ?></td>
                <td><?php echo htmlspecialchars($plan['ref_preuves_mise_en_oeuvre']); ?></td>
                <td>
                    <?php
                        if ($plan['date_mise_en_oeuvre'] && $plan['date_mise_en_oeuvre'] != '0000-00-00') {
                            echo date('d/m/Y', strtotime($plan['date_mise_en_oeuvre']));
                        }
                    ?>
                </td>
                <td>
                    <?php
                        if ($plan['date_verification_efficacite'] && $plan['date_verification_efficacite'] != '0000-00-00') {
                            echo date('d/m/Y', strtotime($plan['date_verification_efficacite']));
                        }
                    ?>
                </td>
                <td><?php echo htmlspecialchars($plan['action_efficace']); ?></td>
                <td><?php echo htmlspecialchars($plan['nouveaux_risques_opportunites']); ?></td>
                <td><?php echo htmlspecialchars($plan['statut']); ?></td>
                <td><?php echo htmlspecialchars($plan['commentaire']); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="footer">
        <p>
            ✍️ <strong>Edité depuis le système de suivi des plans d'amélioration</strong><br>
            📚 <em>CELLULE QUALITE ANAC -GABON</em><br>
            🗓️ Le <strong><?php echo date('d/m/Y'); ?></strong> à <strong><?php echo date("H:i"); ?></strong>
        </p>
    </div>
</body>
</html>