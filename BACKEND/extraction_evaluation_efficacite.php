<?php
session_start();
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="SUIVI_EVALUATION_EFFICACITE_' . date('Y-m-d') . '.xls"');
header('Cache-Control: max-age=0');

require_once('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');

// Récupérer le profil, codeserv et numat de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

// Récupérer les filtres de l'URL
$filterOrigine = isset($_GET['filterOrigine']) ? $_GET['filterOrigine'] : '';
$filterProcessus = isset($_GET['filterProcessus']) ? $_GET['filterProcessus'] : '';
$filterNature = isset($_GET['filterNature']) ? $_GET['filterNature'] : '';
$filterSeuil = isset($_GET['filterSeuil']) ? $_GET['filterSeuil'] : '30';
$filterEtatEvaluation = isset($_GET['filterEtatEvaluation']) ? $_GET['filterEtatEvaluation'] : '';

// Construire la requête SQL principale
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
            processus_smq.email_pilote,
            processus_smq.email_copilote,
            processus_smq.email_sponsor,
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
        WHERE plan_amelioration_continu_smq.statut = 'Terminé'
        AND plan_amelioration_continu_smq.acceptation_pac = 'Oui'
        AND (plan_amelioration_continu_smq.date_verification_efficacite = '0000-00-00'
             OR plan_amelioration_continu_smq.date_verification_efficacite IS NULL)
        AND plan_amelioration_continu_smq.date_mise_en_oeuvre IS NOT NULL
        AND plan_amelioration_continu_smq.date_mise_en_oeuvre != '0000-00-00'
        AND plan_amelioration_continu_smq.date_mise_en_oeuvre != '00/00/0000'";

// Habilitation : processus affectés OU service direct de l'utilisateur.
// Accès total (Administrateur ou codeserv 8) : aucune restriction.
$accExtract = acc_clause_proc_ou_service_named('plan_amelioration_continu_smq.idprocessus', 'plan_amelioration_continu_smq.codeserv_direct', $codeserv, 'apExtE');
$sql .= $accExtract['sql'];

// Paramètres (habilitation + filtres de recherche)
$params = [];
foreach ($accExtract['params'] as $pk => $pv) {
    $params[$pk] = $pv;
}
if (!empty($filterOrigine)) {
    $sql .= " AND plan_amelioration_continu_smq.idorigine_source = :filterOrigine";
    $params[':filterOrigine'] = (int)$filterOrigine;
}
if (!empty($filterProcessus)) {
    $sql .= " AND plan_amelioration_continu_smq.idprocessus = :filterProcessus";
    $params[':filterProcessus'] = (int)$filterProcessus;
}
if (!empty($filterNature)) {
    $sql .= " AND plan_amelioration_continu_smq.nature_constat = :filterNature";
    $params[':filterNature'] = $filterNature;
}

// Filtrer par seuil de jours restants pour l'évaluation
if (!empty($filterSeuil)) {
    $seuil_jours = (int)$filterSeuil;
    if ($filterEtatEvaluation === 'depassee') {
        // Évaluations dépassées
        $sql .= " AND DATE_ADD(plan_amelioration_continu_smq.date_mise_en_oeuvre, INTERVAL 3 MONTH) < CURDATE()";
    } elseif ($filterEtatEvaluation === 'proche') {
        // Évaluations dans moins de X jours
        $sql .= " AND DATE_ADD(plan_amelioration_continu_smq.date_mise_en_oeuvre, INTERVAL 3 MONTH) >= CURDATE()
                 AND DATE_ADD(plan_amelioration_continu_smq.date_mise_en_oeuvre, INTERVAL 3 MONTH) <= DATE_ADD(CURDATE(), INTERVAL :seuil_jours DAY)";
        $params[':seuil_jours'] = $seuil_jours;
    } else {
        // Toutes les évaluations à venir (non dépassées)
        $sql .= " AND DATE_ADD(plan_amelioration_continu_smq.date_mise_en_oeuvre, INTERVAL 3 MONTH) >= CURDATE()";
    }
}

// Tri par date d'évaluation
$sql .= " ORDER BY DATE_ADD(plan_amelioration_continu_smq.date_mise_en_oeuvre, INTERVAL 3 MONTH) ASC";

$stmt = $pdo->prepare($sql);

foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}

$stmt->execute();
$plans = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalPlans = count($plans);

// Fonction pour calculer les informations d'évaluation
function getEvaluationInfoExcel($plan) {
    $info = [];

    if (!empty($plan['date_mise_en_oeuvre']) &&
        $plan['date_mise_en_oeuvre'] != '0000-00-00' &&
        $plan['date_mise_en_oeuvre'] != '00/00/0000') {

        try {
            $date_mise_en_oeuvre_obj = new DateTime($plan['date_mise_en_oeuvre']);
            $date_evaluation_obj = clone $date_mise_en_oeuvre_obj;
            $date_evaluation_obj->modify('+3 months');

            $now = new DateTime();
            $interval = $now->diff($date_evaluation_obj);
            $jours_restants = $interval->days;

            // Si la date est dans le passé, jours_restants est négatif
            if ($interval->invert) {
                $jours_restants = -$jours_restants;
            }

            $info['date_evaluation'] = $date_evaluation_obj->format('d/m/Y');
            $info['jours_restants'] = $jours_restants;
            $info['est_depassee'] = ($jours_restants < 0);

            // Déterminer le statut
            if ($jours_restants < 0) {
                $info['statut_evaluation'] = 'Dépassée';
                $info['couleur'] = '#f8d7da';
            } elseif ($jours_restants <= 7) {
                $info['statut_evaluation'] = 'Urgence';
                $info['couleur'] = '#fff3cd';
            } elseif ($jours_restants <= 30) {
                $info['statut_evaluation'] = 'Proche';
                $info['couleur'] = '#e3f2fd';
            } else {
                $info['statut_evaluation'] = 'Planifiée';
                $info['couleur'] = '#d4edda';
            }

        } catch (Exception $e) {
            $info['date_evaluation'] = 'Date invalide';
            $info['jours_restants'] = 0;
            $info['est_depassee'] = false;
            $info['statut_evaluation'] = 'Erreur';
            $info['couleur'] = '#e9ecef';
        }
    } else {
        $info['date_evaluation'] = 'Non définie';
        $info['jours_restants'] = 0;
        $info['est_depassee'] = false;
        $info['statut_evaluation'] = 'Date manquante';
        $info['couleur'] = '#e9ecef';
    }

    return $info;
}
?>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>SUIVI DES ÉVALUATIONS D'EFFICACITÉ</title>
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
            font-size: 11px;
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
            padding: 6px;
            text-align: left;
            vertical-align: top;
        }
        tr:nth-child(even) {
            background-color: #f8f9fa;
        }
        .depassee {
            background-color: #f8d7da;
            color: #721c24;
            font-weight: bold;
        }
        .urgence {
            background-color: #fff3cd;
            color: #856404;
        }
        .proche {
            background-color: #e3f2fd;
            color: #0c5460;
        }
        .planifiee {
            background-color: #d4edda;
            color: #155724;
        }
        .statut-termine {
            background-color: #28a745;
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
        .jours-cell {
            text-align: center;
            font-weight: bold;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>TABLEAU DE SUIVI DES ÉVALUATIONS D'EFFICACITÉ</h1>
        <h2>SYSTÈME DE MANAGEMENT DE LA QUALITÉ - ANAC GABON</h2>
        <h3>Date d'édition : <?php echo date('d/m/Y'); ?> à <?php echo date('H:i'); ?></h3>
        <h3>Nombre total d'évaluations à réaliser : <?php echo $totalPlans; ?></h3>

        <div class="filters-info">
            <strong>Filtres appliqués :</strong><br>
            <?php
            $filters = [];
            if ($filterEtatEvaluation) {
                $etat_labels = [
                    'depassee' => 'Évaluations dépassées',
                    'proche' => 'Évaluations proches'
                ];
                $filters[] = "État : " . ($etat_labels[$filterEtatEvaluation] ?? $filterEtatEvaluation);
            }
            if ($filterSeuil) {
                $filters[] = "Seuil : " . $filterSeuil . " jours";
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
            if (!empty($filters)) {
                echo htmlspecialchars(implode(' | ', $filters));
            } else {
                echo "Aucun filtre spécifique (toutes les évaluations)";
            }
            ?>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th width="80">Référence</th>
                <th width="180">Description</th>
                <th width="60">Nature</th>
                <th width="140">Processus</th>
                <th width="100">Responsable</th>
                <th width="90">Date Mise en Œuvre</th>
                <th width="100">Date d'Évaluation</th>
                <th width="80">Jours Restants</th>
                <th width="90">Statut Évaluation</th>
                <th width="120">Direction/Service</th>
                <th width="100">Saisi par</th>
                <th width="80">Date saisie</th>
                <th width="120">Emails Contacts</th>
            </tr>
        </thead>
        <tbody>
            <?php
            foreach ($plans as $plan):
                $evaluationInfo = getEvaluationInfoExcel($plan);
                $date_mise_oeuvre = $plan['date_mise_en_oeuvre'] != '0000-00-00' ? date('d/m/Y', strtotime($plan['date_mise_en_oeuvre'])) : '';
                $datesaizi = date('d/m/Y H:i', strtotime($plan['datesaizi']));

                // Récupérer les emails
                $emails = [];
                if (!empty($plan['email_pilote'])) $emails[] = $plan['email_pilote'];
                if (!empty($plan['email_copilote'])) $emails[] = $plan['email_copilote'];
                if (!empty($plan['email_sponsor'])) $emails[] = $plan['email_sponsor'];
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
                <td class="date-cell"><?php echo $date_mise_oeuvre; ?></td>
                <td class="date-cell" style="background-color: <?php echo $evaluationInfo['couleur']; ?>;">
                    <?php echo $evaluationInfo['date_evaluation']; ?>
                </td>
                <td class="jours-cell <?php echo strtolower($evaluationInfo['statut_evaluation']); ?>">
                    <?php
                        if ($evaluationInfo['jours_restants'] < 0) {
                            echo '+' . abs($evaluationInfo['jours_restants']);
                        } else {
                            echo $evaluationInfo['jours_restants'];
                        }
                    ?>
                </td>
                <td align="center" class="<?php echo strtolower($evaluationInfo['statut_evaluation']); ?>">
                    <?php echo $evaluationInfo['statut_evaluation']; ?>
                </td>
                <td>
                    <strong><?php echo htmlspecialchars($plan['libdirec']); ?></strong><br>
                    <?php echo htmlspecialchars($plan['libserv']); ?> (<?php echo htmlspecialchars($plan['abrevserv']); ?>)
                </td>
                <td><?php echo htmlspecialchars($plan['nomag'] . ' ' . $plan['prenag']); ?></td>
                <td><?php echo $datesaizi; ?></td>
                <td>
                    <?php
                        foreach ($emails as $email) {
                            echo htmlspecialchars($email) . '<br>';
                        }
                    ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="footer">
        <p>
            ✍️ <strong>Extraction du système de suivi des évaluations d'efficacité - ANAC GABON</strong><br>
            📚 <em>CELLULE QUALITÉ - SYSTÈME DE MANAGEMENT DE LA QUALITÉ</em><br>
            🗓️ Généré le <strong><?php echo date('d/m/Y'); ?></strong> à <strong><?php echo date("H:i"); ?></strong><br>
            🔢 <strong><?php echo $totalPlans; ?> évaluation(s) à réaliser</strong>
        </p>
        <p style="font-size: 12px; color: #999;">
            <strong>Légende des statuts :</strong>
            <span class="depassee" style="padding: 2px 5px; margin: 0 5px;">Dépassée</span>
            <span class="urgence" style="padding: 2px 5px; margin: 0 5px;">Urgence (≤ 7 jours)</span>
            <span class="proche" style="padding: 2px 5px; margin: 0 5px;">Proche (≤ 30 jours)</span>
            <span class="planifiee" style="padding: 2px 5px; margin: 0 5px;">Planifiée (> 30 jours)</span>
        </p>
    </div>
</body>
</html>