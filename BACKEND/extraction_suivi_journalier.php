<?php
session_start();
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="SUIVI_JOURNALIER_PAC_' . date('Y-m-d') . '.xls"');
header('Cache-Control: max-age=0');

require_once('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Date d'aujourd'hui pour les conditions (au format DD-MM-YYYY)
$date_today = date('d-m-Y');

// Récupérer les filtres de l'URL
$filterOrigine = isset($_GET['filterOrigine']) ? $_GET['filterOrigine'] : '';
$filterProcessus = isset($_GET['filterProcessus']) ? $_GET['filterProcessus'] : '';
$filterNature = isset($_GET['filterNature']) ? $_GET['filterNature'] : '';
$filterStatut = isset($_GET['filterStatut']) ? $_GET['filterStatut'] : '';
$filterDateType = isset($_GET['filterDateType']) ? $_GET['filterDateType'] : '';
$filterDateValue = isset($_GET['filterDateValue']) ? $_GET['filterDateValue'] : '';
$filterEcheance = isset($_GET['filterEcheance']) ? $_GET['filterEcheance'] : '';

// Construire la requête SQL principale (sans pagination)
$sql = "SELECT origine_source_smq.code_source,
            plan_amelioration_continu_smq.idpac,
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
            plan_amelioration_continu_smq.nouvo_risque,
            plan_amelioration_continu_smq.critere_verification,
            plan_amelioration_continu_smq.comater_acceptation_pac,
            plan_amelioration_continu_smq.ref_preuve_dispo_server,
            plan_amelioration_continu_smq.acceptation_datereport1,
            plan_amelioration_continu_smq.acceptation_datereport2,
            user_smq.nomag,
            user_smq.prenag,
            user_smq.numat,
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
        LEFT JOIN user_smq on user_smq.numat=plan_amelioration_continu_smq.numat
        LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source=plan_amelioration_continu_smq.idorigine_source
        LEFT JOIN processus_smq ON processus_smq.idprocessus=plan_amelioration_continu_smq.idprocessus
        LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable=plan_amelioration_continu_smq.idresponsable
        LEFT JOIN service_anac on service_anac.codeserv=processus_smq.codeserv
        LEFT JOIN direction_anac ON direction_anac.codedirec=service_anac.codedirec
        WHERE plan_amelioration_continu_smq.statut != 'Clôturé'
        AND plan_amelioration_continu_smq.statut != 'Annulé'";

// Conditions supplémentaires pour le suivi journalier
$date_conditions = [];
$date_params = [];

// Déterminer quelles dates surveiller en fonction du filtre d'échéance
if ($filterEcheance === 'depassee') {
    $date_conditions[] = "(
        (plan_amelioration_continu_smq.date_fin_prevue IS NOT NULL AND plan_amelioration_continu_smq.date_fin_prevue != '0000-00-00' AND plan_amelioration_continu_smq.date_fin_prevue < CURDATE()) OR
        (plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' AND plan_amelioration_continu_smq.date_report_1 < CURDATE()) OR
        (plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' AND plan_amelioration_continu_smq.date_report_2 < CURDATE())
    )";
} elseif ($filterEcheance === '3jours') {
    $date_conditions[] = "(
        (plan_amelioration_continu_smq.date_fin_prevue IS NOT NULL AND plan_amelioration_continu_smq.date_fin_prevue != '0000-00-00'
         AND plan_amelioration_continu_smq.date_fin_prevue >= CURDATE()
         AND plan_amelioration_continu_smq.date_fin_prevue <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)) OR
        (plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00'
         AND plan_amelioration_continu_smq.date_report_1 >= CURDATE()
         AND plan_amelioration_continu_smq.date_report_1 <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)) OR
        (plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00'
         AND plan_amelioration_continu_smq.date_report_2 >= CURDATE()
         AND plan_amelioration_continu_smq.date_report_2 <= DATE_ADD(CURDATE(), INTERVAL 3 DAY))
    )";
} elseif ($filterEcheance === '7jours') {
    $date_conditions[] = "(
        (plan_amelioration_continu_smq.date_fin_prevue IS NOT NULL AND plan_amelioration_continu_smq.date_fin_prevue != '0000-00-00'
         AND plan_amelioration_continu_smq.date_fin_prevue >= CURDATE()
         AND plan_amelioration_continu_smq.date_fin_prevue <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)) OR
        (plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00'
         AND plan_amelioration_continu_smq.date_report_1 >= CURDATE()
         AND plan_amelioration_continu_smq.date_report_1 <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)) OR
        (plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00'
         AND plan_amelioration_continu_smq.date_report_2 >= CURDATE()
         AND plan_amelioration_continu_smq.date_report_2 <= DATE_ADD(CURDATE(), INTERVAL 7 DAY))
    )";
} elseif ($filterEcheance === 'acceptation') {
    $date_conditions[] = "(plan_amelioration_continu_smq.acceptation_pac = 'Oui' AND SUBSTRING_INDEX(plan_amelioration_continu_smq.datesaizi, ' ', 1) = :date_today)";
    $date_params[':date_today'] = $date_today;
} elseif ($filterEcheance === 'preuves') {
    $date_conditions[] = "(plan_amelioration_continu_smq.ref_preuves_mise_en_oeuvre!= '' AND SUBSTRING_INDEX(plan_amelioration_continu_smq.datesaizi, ' ', 1) = :date_today)";
    $date_params[':date_today'] = $date_today;
} else {
    $date_conditions[] = "(
        (plan_amelioration_continu_smq.acceptation_pac = 'Oui' AND SUBSTRING_INDEX(plan_amelioration_continu_smq.datesaizi, ' ', 1) = :date_today1) OR
        (plan_amelioration_continu_smq.ref_preuves_mise_en_oeuvre != '' AND SUBSTRING_INDEX(plan_amelioration_continu_smq.datesaizi, ' ', 1) = :date_today2) OR
        (
            (plan_amelioration_continu_smq.date_fin_prevue IS NOT NULL AND plan_amelioration_continu_smq.date_fin_prevue != '0000-00-00'
             AND plan_amelioration_continu_smq.date_fin_prevue <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)) OR
            (plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00'
             AND plan_amelioration_continu_smq.date_report_1 <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)) OR
            (plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00'
             AND plan_amelioration_continu_smq.date_report_2 <= DATE_ADD(CURDATE(), INTERVAL 3 DAY))
        )
    )";
    $date_params[':date_today1'] = $date_today;
    $date_params[':date_today2'] = $date_today;
}

if (!empty($date_conditions)) {
    $sql .= " AND (" . implode(' OR ', $date_conditions) . ")";
}

// Habilitation : processus affectés OU service direct de l'utilisateur.
// Accès total (Administrateur ou codeserv 8) : aucune restriction.
$accExtract = acc_clause_proc_ou_service_named('plan_amelioration_continu_smq.idprocessus', 'plan_amelioration_continu_smq.codeserv_direct', $codeserv, 'apExtJ');
$sql .= $accExtract['sql'];

// Appliquer les filtres de recherche
if (!empty($filterOrigine)) {
    $sql .= " AND plan_amelioration_continu_smq.idorigine_source = :filterOrigine";
}
if (!empty($filterProcessus)) {
    $sql .= " AND plan_amelioration_continu_smq.idprocessus = :filterProcessus";
}
if (!empty($filterNature)) {
    $sql .= " AND plan_amelioration_continu_smq.nature_constat = :filterNature";
}
if (!empty($filterStatut)) {
    $sql .= " AND plan_amelioration_continu_smq.statut = :filterStatut";
}

// Filtres de dates spécifiques
if (!empty($filterDateType) && !empty($filterDateValue)) {
    if ($filterDateType === 'date_fin_prevue') {
        $sql .= " AND plan_amelioration_continu_smq.date_fin_prevue = :filterDateValue";
    } elseif ($filterDateType === 'date_report_1') {
        $sql .= " AND plan_amelioration_continu_smq.date_report_1 = :filterDateValue";
    } elseif ($filterDateType === 'date_report_2') {
        $sql .= " AND plan_amelioration_continu_smq.date_report_2 = :filterDateValue";
    }
}

// Tri par urgence
$sql .= " ORDER BY
            CASE
                WHEN (
                    (plan_amelioration_continu_smq.date_fin_prevue IS NOT NULL AND plan_amelioration_continu_smq.date_fin_prevue != '0000-00-00' AND plan_amelioration_continu_smq.date_fin_prevue < CURDATE()) OR
                    (plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' AND plan_amelioration_continu_smq.date_report_1 < CURDATE()) OR
                    (plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' AND plan_amelioration_continu_smq.date_report_2 < CURDATE())
                ) THEN 1
                WHEN (
                    (plan_amelioration_continu_smq.date_fin_prevue IS NOT NULL AND plan_amelioration_continu_smq.date_fin_prevue != '0000-00-00'
                     AND plan_amelioration_continu_smq.date_fin_prevue >= CURDATE()
                     AND plan_amelioration_continu_smq.date_fin_prevue <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)) OR
                    (plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00'
                     AND plan_amelioration_continu_smq.date_report_1 >= CURDATE()
                     AND plan_amelioration_continu_smq.date_report_1 <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)) OR
                    (plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00'
                     AND plan_amelioration_continu_smq.date_report_2 >= CURDATE()
                     AND plan_amelioration_continu_smq.date_report_2 <= DATE_ADD(CURDATE(), INTERVAL 3 DAY))
                ) THEN 2
                ELSE 3
            END,
            CASE
                WHEN plan_amelioration_continu_smq.date_fin_prevue IS NOT NULL AND plan_amelioration_continu_smq.date_fin_prevue != '0000-00-00' THEN plan_amelioration_continu_smq.date_fin_prevue
                WHEN plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_1
                WHEN plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_2
                ELSE NULL
            END ASC";

$stmt = $pdo->prepare($sql);

// Bind des paramètres
foreach ($date_params as $key => $value) {
    $stmt->bindValue($key, $value, PDO::PARAM_STR);
}

// Bind des paramètres d'habilitation (processus et service direct)
foreach ($accExtract['params'] as $pk => $pv) {
    $stmt->bindValue($pk, $pv, PDO::PARAM_INT);
}

if (!empty($filterOrigine)) {
    $stmt->bindValue(':filterOrigine', $filterOrigine, PDO::PARAM_INT);
}
if (!empty($filterProcessus)) {
    $stmt->bindValue(':filterProcessus', $filterProcessus, PDO::PARAM_INT);
}
if (!empty($filterNature)) {
    $stmt->bindValue(':filterNature', $filterNature, PDO::PARAM_STR);
}
if (!empty($filterStatut)) {
    $stmt->bindValue(':filterStatut', $filterStatut, PDO::PARAM_STR);
}
if (!empty($filterDateType) && !empty($filterDateValue)) {
    $stmt->bindValue(':filterDateValue', $filterDateValue, PDO::PARAM_STR);
}

$stmt->execute();
$plans = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalPlans = count($plans);

// Fonction pour calculer le retard
function calculerRetardExcel($plan) {
    if (in_array($plan['statut'], ['Terminé', 'Clôturé', 'Annulé'])) {
        return 0;
    }

    $today = new DateTime();
    $dates = [];

    // Ajouter les dates non vides
    if ($plan['date_fin_prevue'] && $plan['date_fin_prevue'] != '0000-00-00') {
        $dates[] = new DateTime($plan['date_fin_prevue']);
    }
    if ($plan['date_report_1'] && $plan['date_report_1'] != '0000-00-00') {
        $dates[] = new DateTime($plan['date_report_1']);
    }
    if ($plan['date_report_2'] && $plan['date_report_2'] != '0000-00-00') {
        $dates[] = new DateTime($plan['date_report_2']);
    }

    if (empty($dates)) {
        return 0;
    }

    // Prendre la dernière date
    $derniere_date = end($dates);
    if ($derniere_date < $today) {
        $interval = $today->diff($derniere_date);
        return $interval->days;
    }

    return 0;
}

// Fonction pour déterminer la couleur d'alerte
function getAlertColor($date, $today) {
    if (!$date || $date == '0000-00-00') {
        return '#e9ecef'; // Gris pour non définie
    }

    $dateObj = new DateTime($date);
    $interval = $today->diff($dateObj);
    $days = $interval->days;

    if ($interval->invert) {
        return '#f8d7da'; // Rouge clair pour dépassée
    } elseif ($days <= 3) {
        return '#fff3cd'; // Jaune clair pour alerte
    } else {
        return '#d4edda'; // Vert clair pour normal
    }
}
?>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>SUIVI JOURNALIER DES PAC</title>
    <style type="text/css">
        body {
            font-family: "Candara", sans-serif;
            margin: 0;
            padding: 20px;
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 3px solid #03224c;
        }
        h1 {
            text-align: center;
            font-size: 28px;
            margin-bottom: 10px;
            color: #03224c;
        }
        h2 {
            font-size: 20px;
            margin-bottom: 5px;
            color: #03224c;
        }
        h3 {
            font-size: 16px;
            margin-bottom: 10px;
            color: #666;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            font-size: 12px;
        }
        th {
            background-color: #03224c;
            color: white;
            font-weight: bold;
            padding: 10px;
            text-align: center;
            border: 1px solid #03224c;
        }
        td {
            border: 1px solid #03224c;
            padding: 8px;
            text-align: left;
            vertical-align: top;
        }
        tr:nth-child(even) {
            background-color: #f8f9fa;
        }
        .retard {
            background-color: #f8d7da;
            color: #721c24;
            font-weight: bold;
        }
        .alerte {
            background-color: #fff3cd;
            color: #856404;
        }
        .ok {
            background-color: #d4edda;
            color: #155724;
        }
        .statut-ouvert {
            background-color: #dc3545;
            color: white;
            padding: 3px 8px;
            border-radius: 3px;
            font-weight: bold;
        }
        .statut-termine {
            background-color: #28a745;
            color: white;
            padding: 3px 8px;
            border-radius: 3px;
            font-weight: bold;
        }
        .statut-suspendue {
            background-color: #17a2b8;
            color: white;
            padding: 3px 8px;
            border-radius: 3px;
            font-weight: bold;
        }
        .nature-NC {
            background-color: #dc3545;
            color: white;
            padding: 2px 6px;
            border-radius: 3px;
        }
        .nature-PA {
            background-color: #ffc107;
            color: #212529;
            padding: 2px 6px;
            border-radius: 3px;
        }
        .nature-PS {
            background-color: #6f42c1;
            color: white;
            padding: 2px 6px;
            border-radius: 3px;
        }
        .nature-SA {
            background-color: #20c997;
            color: white;
            padding: 2px 6px;
            border-radius: 3px;
        }
        .nature-AA {
            background-color: #fd7e14;
            color: white;
            padding: 2px 6px;
            border-radius: 3px;
        }
        .footer {
            margin-top: 40px;
            text-align: center;
            font-style: italic;
            font-size: 14px;
            color: #666;
            border-top: 1px solid #dee2e6;
            padding-top: 20px;
        }
        .filters-info {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #03224c;
        }
        .date-cell {
            text-align: center;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>TABLEAU DE SUIVI JOURNALIER DES PLANS D'AMÉLIORATION CONTINUE (PAC)</h1>
        <h2>SYSTÈME DE MANAGEMENT DE LA QUALITÉ - ANAC GABON</h2>
        <h3>Date d'édition : <?php echo date('d/m/Y'); ?> à <?php echo date('H:i'); ?></h3>
        <h3>Nombre total de plans : <?php echo $totalPlans; ?></h3>

        <div class="filters-info">
            <strong>Filtres appliqués :</strong><br>
            <?php
            $filters = [];
            if ($filterEcheance) {
                $echeance_labels = [
                    'depassee' => 'Dates dépassées',
                    '3jours' => 'Échéance ≤ 3 jours',
                    '7jours' => 'Échéance ≤ 7 jours',
                    'acceptation' => 'Acceptés aujourd\'hui',
                    'preuves' => 'Preuves ajoutées aujourd\'hui'
                ];
                $filters[] = "Type d'échéance : " . ($echeance_labels[$filterEcheance] ?? $filterEcheance);
            }
            if ($filterOrigine) {
                $stO = $pdo->prepare("SELECT source FROM origine_source_smq WHERE idorigine_source = ?");
                $stO->execute([(int)$filterOrigine]);
                $origines = $stO->fetch();
                $filters[] = "Origine : " . ($origines['source'] ?? '');
            }
            if ($filterProcessus) {
                $stP = $pdo->prepare("SELECT codeprocessus, nomprocessus FROM processus_smq WHERE idprocessus = ?");
                $stP->execute([(int)$filterProcessus]);
                $process = $stP->fetch();
                $filters[] = "Processus : " . ($process['codeprocessus'] ?? '') . " - " . ($process['nomprocessus'] ?? '');
            }
            if ($filterNature) {
                $filters[] = "Nature : " . $filterNature;
            }
            if ($filterStatut) {
                $filters[] = "Statut : " . $filterStatut;
            }
            if (!empty($filters)) {
                echo htmlspecialchars(implode(' | ', $filters));
            } else {
                echo "Aucun filtre spécifique (tous les suivis)";
            }
            ?>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th width="80">Référence</th>
                <th width="200">Description</th>
                <th width="60">Nature</th>
                <th width="150">Processus</th>
                <th width="120">Responsable</th>
                <th width="100">Date Fin Prévue</th>
                <th width="100">Date Report 1</th>
                <th width="100">Date Report 2</th>
                <th width="80">Acceptation</th>
                <th width="70">Preuves</th>
                <th width="60">Retard (j)</th>
                <th width="80">Statut</th>
                <th width="150">Direction/Service</th>
                <th width="120">Saisi par</th>
                <th width="100">Date saisie</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $today = new DateTime();
            foreach ($plans as $plan):
                $retard = calculerRetardExcel($plan);
                $dateFinPrevue = $plan['date_fin_prevue'] != '0000-00-00' ? date('d/m/Y', strtotime($plan['date_fin_prevue'])) : '';
                $dateReport1 = $plan['date_report_1'] != '0000-00-00' ? date('d/m/Y', strtotime($plan['date_report_1'])) : '';
                $dateReport2 = $plan['date_report_2'] != '0000-00-00' ? date('d/m/Y', strtotime($plan['date_report_2'])) : '';
                $datesaizi = date('d/m/Y H:i', strtotime($plan['datesaizi']));
            ?>
            <tr>
                <td style="font-weight: bold; color: #03224c;">
                    <?= strtoupper(strtolower($plan['code_source'])) ?><?= str_pad($plan['idpac'], 4, '0', STR_PAD_LEFT) ?>
                </td>
                <td><?php echo htmlspecialchars($plan['description_constat']); ?></td>
                <td align="center"><span class="nature-<?php echo $plan['nature_constat']; ?>"><?php echo htmlspecialchars($plan['nature_constat']); ?></span></td>
                <td>
                    <strong><?php echo htmlspecialchars($plan['codeprocessus']); ?></strong><br>
                    <?php echo htmlspecialchars($plan['nomprocessus']); ?>
                </td>
                <td><?php echo htmlspecialchars($plan['responsable']); ?></td>
                <td class="date-cell" style="background-color: <?php echo getAlertColor($plan['date_fin_prevue'], $today); ?>;">
                    <?php echo $dateFinPrevue; ?>
                </td>
                <td class="date-cell" style="background-color: <?php echo getAlertColor($plan['date_report_1'], $today); ?>;">
                    <?php echo $dateReport1; ?>
                </td>
                <td class="date-cell" style="background-color: <?php echo getAlertColor($plan['date_report_2'], $today); ?>;">
                    <?php echo $dateReport2; ?>
                </td>
                <td align="center">
                    <?php if ($plan['acceptation_pac'] === 'Oui'): ?>
                        <span style="color: #28a745; font-weight: bold;">✓ Accepté</span>
                    <?php elseif ($plan['acceptation_pac'] === 'Non'): ?>
                        <span style="color: #dc3545; font-weight: bold;">✗ Non accepté</span>
                    <?php else: ?>
                        <span style="color: #6c757d;">En attente</span>
                    <?php endif; ?>
                </td>
                <td align="center">
                    <?php if (!empty($plan['ref_preuves_mise_en_oeuvre'])): ?>
                        <span style="color: #28a745; font-weight: bold;">✓ Oui</span>
                    <?php else: ?>
                        <span style="color: #dc3545; font-weight: bold;">✗ Non</span>
                    <?php endif; ?>
                </td>
                <td align="center" <?php echo $retard > 0 ? 'class="retard"' : 'class="ok"'; ?>>
                    <?php echo $retard > 0 ? '+' . $retard : '0'; ?>
                </td>
                <td align="center">
                    <span class="statut-<?php echo strtolower($plan['statut']); ?>">
                        <?php echo htmlspecialchars($plan['statut']); ?>
                    </span>
                </td>
                <td>
                    <strong><?php echo htmlspecialchars($plan['libdirec']); ?></strong><br>
                    <?php echo htmlspecialchars($plan['libserv']); ?> (<?php echo htmlspecialchars($plan['abrevserv']); ?>)
                </td>
                <td><?php echo htmlspecialchars($plan['nomag'] . ' ' . $plan['prenag']); ?></td>
                <td><?php echo $datesaizi; ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="footer">
        <p>
            ✍️ <strong>Extraction du système de suivi journalier des PAC - ANAC GABON</strong><br>
            📚 <em>CELLULE QUALITÉ - SYSTÈME DE MANAGEMENT DE LA QUALITÉ</em><br>
            🗓️ Généré le <strong><?php echo date('d/m/Y'); ?></strong> à <strong><?php echo date("H:i"); ?></strong><br>
            🔢 <strong><?php echo $totalPlans; ?> plan(s) d'amélioration</strong>
        </p>
        <p style="font-size: 12px; color: #999;">
            <strong>Légende des couleurs :</strong>
            <span style="background-color: #f8d7da; padding: 2px 5px; margin: 0 5px;">Dates dépassées</span>
            <span style="background-color: #fff3cd; padding: 2px 5px; margin: 0 5px;">Échéance ≤ 3 jours</span>
            <span style="background-color: #d4edda; padding: 2px 5px; margin: 0 5px;">Échéance normale</span>
        </p>
    </div>
</body>
</html>