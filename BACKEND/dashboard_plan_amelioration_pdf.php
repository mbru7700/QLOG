<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");
require_once('acces_processus.php');

// Fonction pour convertir les mois en français
function moisFrancais($mois) {
    $mois_fr = [
        '01' => 'Janvier', '02' => 'Février', '03' => 'Mars',
        '04' => 'Avril', '05' => 'Mai', '06' => 'Juin',
        '07' => 'Juillet', '08' => 'Août', '09' => 'Septembre',
        '10' => 'Octobre', '11' => 'Novembre', '12' => 'Décembre'
    ];
    return $mois_fr[$mois] ?? $mois;
}

// Récupération profil et service
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$isAdminOrServ8 = ($userProfile === 'Administrateur' || $codeserv == 8);

// Récupérer les paramètres de filtrage (identique au dashboard principal)
$filter_from = isset($_GET['date_from']) && $_GET['date_from'] !== '' ? $_GET['date_from'] : null;
$filter_to = isset($_GET['date_to']) && $_GET['date_to'] !== '' ? $_GET['date_to'] : null;
// Par défaut, l'analyse porte sur l'année en cours. "year" vide ou 0 = toutes les années.
if (isset($_GET['year'])) {
    $yParam = (int)$_GET['year'];
    $filter_year = ($_GET['year'] !== '' && $yParam > 0) ? $yParam : null;
} else {
    $filter_year = (int)date('Y');
}
$filter_process = isset($_GET['process']) && $_GET['process'] !== '' ? $_GET['process'] : null;
$filter_statut = isset($_GET['statut']) && $_GET['statut'] !== '' ? $_GET['statut'] : null;
$search_text = isset($_GET['q']) ? trim($_GET['q']) : '';

// Conditions SQL (identique au dashboard principal)
$whereClauses = [];
$params = [];

// Habilitation par processus : Administrateur et codeserv 8 voient tout,
// tout autre utilisateur ne voit que ses processus affectés. Un utilisateur
// sans processus ne voit rien. Filtrage côté serveur, requête préparée.
$accProc = acc_clause_proc_ou_service_named('plan_amelioration_continu_smq.idprocessus', 'plan_amelioration_continu_smq.codeserv_direct', $codeserv, 'apPdf');
if ($accProc['cond'] !== '') {
    $whereClauses[] = $accProc['cond'];
    foreach ($accProc['params'] as $pk => $pv) {
        $params[$pk] = $pv;
    }
}

// Période dates
if ($filter_from && $filter_to) {
    $whereClauses[] = "plan_amelioration_continu_smq.date_fin_prevue BETWEEN :date_from AND :date_to";
    $params[':date_from'] = $filter_from;
    $params[':date_to'] = $filter_to;
} elseif ($filter_year) {
    $whereClauses[] = "YEAR(plan_amelioration_continu_smq.date_fin_prevue) = :filter_year";
    $params[':filter_year'] = $filter_year;
}

// Processus
if ($filter_process) {
    $whereClauses[] = "processus_smq.idprocessus = :filter_process";
    $params[':filter_process'] = $filter_process;
}

// Statut
if ($filter_statut) {
    $whereClauses[] = "plan_amelioration_continu_smq.statut = :filter_statut";
    $params[':filter_statut'] = $filter_statut;
}

// Recherche textuelle (si utilisée dans le formulaire)
if ($search_text !== '') {
    $whereClauses[] = "(plan_amelioration_continu_smq.description_constat LIKE :search OR
                        plan_amelioration_continu_smq.correction LIKE :search OR
                        plan_amelioration_continu_smq.causes_constat LIKE :search OR
                        plan_amelioration_continu_smq.actions_correctives LIKE :search OR
                        plan_amelioration_continu_smq.collaborateurs LIKE :search OR
                        plan_amelioration_continu_smq.commentaire LIKE :search)";
    $params[':search'] = '%' . $search_text . '%';
}

// Fonction utilitaire pour construire WHERE
function buildWhereClause(array $baseClauses, string $extraCondition = ''): array {
    $clauses = $baseClauses;
    if ($extraCondition !== '') {
        $clauses[] = $extraCondition;
    }
    return count($clauses) > 0 ? [' WHERE ' . implode(' AND ', $clauses), true] : ['', false];
}

// Récupération des données pour le PDF
try {
    // 1. Indicateurs globaux
    [$whereSQL, $hasWhere] = buildWhereClause($whereClauses);

    $sql_total = "SELECT COUNT(*) FROM plan_amelioration_continu_smq
        LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
        $whereSQL";
    $stmt = $pdo->prepare($sql_total);
    $stmt->execute($params);
    $total_planifiees = (int)$stmt->fetchColumn();

    // Total réalisées (Terminé + Clôturé)
    $extra = "(plan_amelioration_continu_smq.statut = 'Terminé' OR plan_amelioration_continu_smq.statut = 'Clôturé')";
    [$whereSQL_realisees, $has_realisees] = buildWhereClause($whereClauses, $extra);
    $sql_realisees = "SELECT COUNT(*) FROM plan_amelioration_continu_smq
        LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
        $whereSQL_realisees";
    $stmt = $pdo->prepare($sql_realisees);
    $stmt->execute($params);
    $total_realisees = (int)$stmt->fetchColumn();

    // Total clôturées (Clôturé uniquement)
    $extra = "plan_amelioration_continu_smq.statut = :statut_cloture";
    [$whereSQL_cloture, $has_cloture] = buildWhereClause($whereClauses, $extra);
    $sql_cloture = "SELECT COUNT(*) FROM plan_amelioration_continu_smq
        LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
        $whereSQL_cloture";
    $params_cloture = $params;
    $params_cloture[':statut_cloture'] = 'Clôturé';
    $stmt = $pdo->prepare($sql_cloture);
    $stmt->execute($params_cloture);
    $total_cloturees = (int)$stmt->fetchColumn();

    // Total en retard
    $extra = "plan_amelioration_continu_smq.statut NOT IN ('Terminé','Clôturé','Annulé')
              AND (
                (plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' AND plan_amelioration_continu_smq.date_report_2 < CURDATE())
                OR (plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' AND plan_amelioration_continu_smq.date_report_2 IS NULL AND plan_amelioration_continu_smq.date_report_1 < CURDATE())
                OR ((plan_amelioration_continu_smq.date_report_1 IS NULL OR plan_amelioration_continu_smq.date_report_1 = '0000-00-00') AND (plan_amelioration_continu_smq.date_report_2 IS NULL OR plan_amelioration_continu_smq.date_report_2 = '0000-00-00') AND plan_amelioration_continu_smq.date_fin_prevue < CURDATE())
              )";
    [$whereSQL_retard, $has_retard] = buildWhereClause($whereClauses, $extra);
    $sql_retard = "SELECT COUNT(*) FROM plan_amelioration_continu_smq
        LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
        $whereSQL_retard";
    $stmt = $pdo->prepare($sql_retard);
    $stmt->execute($params);
    $total_retard = (int)$stmt->fetchColumn();

    // Taux
    $taux_realisation = $total_planifiees > 0 ? round(($total_realisees / $total_planifiees) * 100) : 0;
    $taux_cloture = $total_realisees > 0 ? round(($total_cloturees / $total_realisees) * 100) : 0;
    $pourcentage_retard = $total_planifiees > 0 ? round(($total_retard / $total_planifiees) * 100) : 0;

    // 2. Tableau par source
    $sql_by_source = "SELECT
        COALESCE(origine_source_smq.source, 'Sans source') AS source_action,
        COUNT(*) AS actions_planifiees,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut IN ('Terminé','Clôturé') THEN 1 ELSE 0 END) AS actions_terminees,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut NOT IN ('Terminé','Clôturé','Annulé')
              AND (
                (plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' AND plan_amelioration_continu_smq.date_report_2 < CURDATE())
                OR (plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' AND plan_amelioration_continu_smq.date_report_2 IS NULL AND plan_amelioration_continu_smq.date_report_1 < CURDATE())
                OR ((plan_amelioration_continu_smq.date_report_1 IS NULL OR plan_amelioration_continu_smq.date_report_1 = '0000-00-00') AND (plan_amelioration_continu_smq.date_report_2 IS NULL OR plan_amelioration_continu_smq.date_report_2 = '0000-00-00') AND plan_amelioration_continu_smq.date_fin_prevue < CURDATE())
              ) THEN 1 ELSE 0 END) AS actions_retard,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut = 'Clôturé' THEN 1 ELSE 0 END) AS actions_cloturees,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut = 'Annulé' THEN 1 ELSE 0 END) AS actions_annulees
    FROM plan_amelioration_continu_smq
    LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source = plan_amelioration_continu_smq.idorigine_source
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    $whereSQL
    GROUP BY origine_source_smq.source
    ORDER BY actions_planifiees DESC
    LIMIT 15";
    $stmt = $pdo->prepare($sql_by_source);
    $stmt->execute($params);
    $by_source = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Taux par processus
    $sql_by_process = "SELECT
        CONCAT(processus_smq.codeprocessus, ': ', processus_smq.nomprocessus) AS processus_label,
        COUNT(*) AS total_actions,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut IN ('Terminé','Clôturé') THEN 1 ELSE 0 END) AS realisees,
        ROUND((SUM(CASE WHEN plan_amelioration_continu_smq.statut IN ('Terminé','Clôturé') THEN 1 ELSE 0 END) / NULLIF(COUNT(*),0)) * 100) AS taux_realisation,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut = 'Clôturé' THEN 1 ELSE 0 END) AS cloturees,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut NOT IN ('Terminé','Clôturé','Annulé')
              AND (
                (plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' AND plan_amelioration_continu_smq.date_report_2 < CURDATE())
                OR (plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' AND plan_amelioration_continu_smq.date_report_2 IS NULL AND plan_amelioration_continu_smq.date_report_1 < CURDATE())
                OR ((plan_amelioration_continu_smq.date_report_1 IS NULL OR plan_amelioration_continu_smq.date_report_1 = '0000-00-00') AND (plan_amelioration_continu_smq.date_report_2 IS NULL OR plan_amelioration_continu_smq.date_report_2 = '0000-00-00') AND plan_amelioration_continu_smq.date_fin_prevue < CURDATE())
              ) THEN 1 ELSE 0 END) AS en_retard
    FROM plan_amelioration_continu_smq
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    $whereSQL
    GROUP BY processus_smq.codeprocessus, processus_smq.nomprocessus
    ORDER BY taux_realisation DESC, total_actions DESC
    LIMIT 15";
    $stmt = $pdo->prepare($sql_by_process);
    $stmt->execute($params);
    $by_process = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 4. Évolution mensuelle pour histogramme
    $sql_evolution = "SELECT
        DATE_FORMAT(
            CASE
                WHEN plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_2
                WHEN plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_1
                ELSE plan_amelioration_continu_smq.date_fin_prevue
            END, '%Y-%m'
        ) AS mois,
        COUNT(*) as total_actions,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut IN ('Terminé','Clôturé') THEN 1 ELSE 0 END) as actions_terminees,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut NOT IN ('Terminé','Clôturé','Annulé')
              AND (
                (plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' AND plan_amelioration_continu_smq.date_report_2 < CURDATE())
                OR (plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' AND plan_amelioration_continu_smq.date_report_2 IS NULL AND plan_amelioration_continu_smq.date_report_1 < CURDATE())
                OR ((plan_amelioration_continu_smq.date_report_1 IS NULL OR plan_amelioration_continu_smq.date_report_1 = '0000-00-00') AND (plan_amelioration_continu_smq.date_report_2 IS NULL OR plan_amelioration_continu_smq.date_report_2 = '0000-00-00') AND plan_amelioration_continu_smq.date_fin_prevue < CURDATE())
              ) THEN 1 ELSE 0 END) as actions_retard
    FROM plan_amelioration_continu_smq
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    $whereSQL
    AND (
        CASE
            WHEN plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_2
            WHEN plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_1
            ELSE plan_amelioration_continu_smq.date_fin_prevue
        END
    ) IS NOT NULL
    GROUP BY DATE_FORMAT(
        CASE
            WHEN plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_2
            WHEN plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_1
            ELSE plan_amelioration_continu_smq.date_fin_prevue
        END, '%Y-%m'
    )
    ORDER BY mois DESC
    LIMIT 12";
    $stmt = $pdo->prepare($sql_evolution);
    $stmt->execute($params);
    $evolution_data_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Convertir les mois en français et préparer pour histogramme
    $evolution_data = [];
    $histogram_labels = [];
    $histogram_totales = [];
    $histogram_terminees = [];
    $histogram_retard = [];

    foreach ($evolution_data_raw as $row) {
        if (!empty($row['mois'])) {
            list($annee, $mois) = explode('-', $row['mois']);
            $mois_fr = moisFrancais($mois);
            $label = substr($mois_fr, 0, 3) . ' ' . substr($annee, -2);

            $histogram_labels[] = $label;
            $histogram_totales[] = $row['total_actions'];
            $histogram_terminees[] = $row['actions_terminees'];
            $histogram_retard[] = $row['actions_retard'];
        }
    }

    // 5. Répartition par statut pour camembert donut
    $sql_statut = "SELECT
        plan_amelioration_continu_smq.statut,
        COUNT(*) as nombre
    FROM plan_amelioration_continu_smq
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    $whereSQL
    GROUP BY plan_amelioration_continu_smq.statut
    ORDER BY nombre DESC";
    $stmt = $pdo->prepare($sql_statut);
    $stmt->execute($params);
    $statut_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculer le total et les pourcentages pour le camembert
    $total_statut = array_sum(array_column($statut_data, 'nombre'));
    $camembert_labels = [];
    $camembert_data = [];
    $camembert_colors = [
        '#03224c', // Clôturé - Bleu ANAC
        '#28a745', // Terminé - Vert
        '#ff9800', // Ouvert - Orange
        '#dc3545', // Annulé - Rouge
        '#ffc107', // Suspendue - Jaune
        '#6c757d'  // Autres - Gris
    ];
    $color_index = 0;

    foreach ($statut_data as $row) {
        $camembert_labels[] = $row['statut'] . ' (' . $row['nombre'] . ')';
        $camembert_data[] = $row['nombre'];
        $color_index++;
    }

    // 6. Répartition par nature pour histogramme
    $sql_nature = "SELECT
        plan_amelioration_continu_smq.nature_constat,
        COUNT(*) as nombre
    FROM plan_amelioration_continu_smq
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    $whereSQL
    AND plan_amelioration_continu_smq.nature_constat IS NOT NULL
    AND plan_amelioration_continu_smq.nature_constat != ''
    GROUP BY plan_amelioration_continu_smq.nature_constat
    ORDER BY nombre DESC
    LIMIT 10";
    $stmt = $pdo->prepare($sql_nature);
    $stmt->execute($params);
    $nature_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Préparer données pour histogramme nature
    $histogram_nature_labels = [];
    $histogram_nature_data = [];
    $nature_colors = [
        '#3498db', '#2ecc71', '#e74c3c', '#f39c12', '#9b59b6',
        '#1abc9c', '#d35400', '#c0392b', '#16a085', '#8e44ad'
    ];

    foreach ($nature_data as $index => $row) {
        $histogram_nature_labels[] = $row['nature_constat'];
        $histogram_nature_data[] = $row['nombre'];
    }

} catch (PDOException $e) {
    die("Erreur base de données : " . htmlspecialchars($e->getMessage()));
}

// Récupération des noms pour l'affichage des filtres
$processus_nom = '';
if ($filter_process) {
    $stmt = $pdo->prepare("SELECT codeprocessus, nomprocessus FROM processus_smq WHERE idprocessus = ?");
    $stmt->execute([$filter_process]);
    $proc = $stmt->fetch();
    $processus_nom = $proc ? ($proc['codeprocessus'] ?? '') . ': ' . ($proc['nomprocessus'] ?? '') : '';
}

// Nombre de processus affectés (pour l'affichage de l'habilitation)
$nbProcessusHabilites = acc_acces_total() ? null : count(acc_processus_autorises());
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de Bord Plan d'Amélioration - ANAC</title>
    <link href="login-form/images/faviconLOGOANAC.ico" rel="icon">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Police Candara pour tout le document */
        @import url('https://fonts.googleapis.com/css2?family=Candara:wght@400;700&display=swap');
        
        * {
            font-family: 'Candara', Arial, sans-serif !important;
            box-sizing: border-box;
        }
        
        @media print {
            @page {
                size: A3 landscape;
                margin: 5mm 5mm;
            }
            body {
                margin: 0;
                padding: 0;
                font-family: 'Candara', Arial, sans-serif;
                font-size: 9pt;
                line-height: 1.1;
                background: white;
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
                width: 420mm; /* Largeur A3 */
            }
            .no-print {
                display: none !important;
            }
            .page-break {
                page-break-after: always;
            }
            .document-border {
                border: 3px solid #03224c !important;
                padding: 8px;
                min-height: 277mm; /* Hauteur A3 */
                overflow: hidden;
                background: white;
            }
            .table {
                border-collapse: collapse;
                width: 100%;
                margin-bottom: 5px;
                font-size: 8pt;
                page-break-inside: avoid;
            }
            .table-bordered {
                border: 1px solid #000;
            }
            .table-bordered th,
            .table-bordered td {
                border: 1px solid #000;
                padding: 4px 5px;
                vertical-align: middle;
                line-height: 1.0;
                text-align: center;
            }
            .table th {
                background-color: #d9e2f3 !important;
                font-weight: bold;
                text-align: center;
                color: #000;
                font-size: 9pt;
                padding: 6px 5px;
            }
            .section-title {
                background: linear-gradient(135deg, #03224c, #1a3a6c) !important;
                color: white;
                padding: 8px 12px;
                margin: 12px 0 10px 0;
                font-weight: bold;
                font-size: 11pt;
                border-radius: 4px;
                text-align: center;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            }
            .header-image {
                width: 100%;
                max-height: 80px;
                object-fit: contain;
                margin-bottom: 8px;
            }
            .document-title {
                font-size: 16pt;
                font-weight: bold;
                text-align: center;
                margin: 8px 0 12px 0;
                color: #03224c;
                text-transform: uppercase;
                letter-spacing: 1px;
            }
            .filtres-info {
                background-color: #f8f9fa;
                border: 1px solid #dee2e6;
                border-radius: 6px;
                padding: 12px;
                margin-bottom: 18px;
                font-size: 9pt;
                box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            }
            .filtres-title {
                font-weight: bold;
                color: #03224c;
                margin-bottom: 8px;
                font-size: 10pt;
                border-bottom: 1px solid #dee2e6;
                padding-bottom: 5px;
            }
            .indicateurs-grid {
                display: grid;
                grid-template-columns: repeat(6, 1fr);
                gap: 12px;
                margin-bottom: 18px;
            }
            .indicateur-card {
                border: 1px solid #dee2e6;
                border-radius: 10px;
                padding: 12px;
                text-align: center;
                background: white;
                box-shadow: 0 3px 6px rgba(0,0,0,0.1);
                height: 110px;
                display: flex;
                flex-direction: column;
                justify-content: center;
                transition: all 0.3s ease;
                position: relative;
                overflow: hidden;
            }
            .indicateur-titre {
                font-size: 9pt;
                font-weight: bold;
                color: #03224c;
                margin-bottom: 6px;
                text-transform: uppercase;
            }
            .indicateur-valeur {
                font-size: 20pt;
                font-weight: bold;
                color: #03224c !important; /* TEXTE EN BLEU */
                margin-bottom: 4px;
                text-shadow: 1px 1px 2px rgba(0,0,0,0.1);
            }
            .indicateur-icone {
                font-size: 18pt;
                margin-right: 6px;
            }
            .text-success { color: #28a745 !important; }
            .text-danger { color: #dc3545 !important; }
            .text-primary { color: #007bff !important; }
            .text-warning { color: #ff9800 !important; }
            .text-info { color: #17a2b8 !important; }
            .text-anac-blue { color: #03224c !important; font-weight: bold; }
            
            /* Styles pour données en bleu et gras */
            .data-blue-bold {
                color: #03224c !important;
                font-weight: bold !important;
                font-size: 10pt;
            }
            .data-large-blue {
                color: #03224c !important;
                font-weight: bold !important;
                font-size: 12pt;
            }
            
            /* Styles améliorés pour les badges */
            .badge {
                padding: 4px 10px;
                border-radius: 12px;
                font-size: 9pt;
                font-weight: bold;
                display: inline-block;
                min-width: 60px;
                text-align: center;
            }
            
            .badge-success {
                background: linear-gradient(135deg, #28a745, #218838) !important;
                color: white !important;
                box-shadow: 0 2px 4px rgba(40, 167, 69, 0.2);
            }
            
            .badge-primary {
                background: linear-gradient(135deg, #007bff, #0056b3) !important;
                color: white !important;
                box-shadow: 0 2px 4px rgba(0, 123, 255, 0.2);
            }
            
            .badge-warning {
                background: linear-gradient(135deg, #ffc107, #e0a800) !important;
                color: #212529 !important;
                box-shadow: 0 2px 4px rgba(255, 193, 7, 0.2);
            }
            
            .badge-info {
                background: linear-gradient(135deg, #17a2b8, #138496) !important;
                color: white !important;
                box-shadow: 0 2px 4px rgba(23, 162, 184, 0.2);
            }
            
            .badge-secondary {
                background: linear-gradient(135deg, #6c757d, #545b62) !important;
                color: white !important;
                box-shadow: 0 2px 4px rgba(108, 117, 125, 0.2);
            }
            
            .badge-orange {
                background: linear-gradient(135deg, #ff9800, #e68900) !important;
                color: white !important;
                box-shadow: 0 2px 4px rgba(255, 152, 0, 0.2);
            }
            
            .badge-blue-anac {
                background: linear-gradient(135deg, #03224c, #021a3d) !important;
                color: white !important;
                box-shadow: 0 2px 4px rgba(3, 34, 76, 0.3);
            }
            
            /* Styles pour les graphiques */
            .graph-container {
                margin-bottom: 18px;
                page-break-inside: avoid;
                border: 1px solid #e0e0e0;
                border-radius: 8px;
                padding: 12px;
                background: white;
                box-shadow: 0 3px 10px rgba(0,0,0,0.08);
                height: 300px;
                position: relative;
            }
            .graph-title {
                font-size: 11pt;
                font-weight: bold;
                color: #03224c;
                margin-bottom: 12px;
                text-align: center;
                border-bottom: 2px solid #f0f0f0;
                padding-bottom: 6px;
            }
            .graph-wrapper {
                height: 250px;
                width: 100%;
                position: relative;
            }
            
            /* Design moderne pour les tableaux */
            .table-modern {
                border: 1px solid #dee2e6;
                border-radius: 8px;
                overflow: hidden;
                box-shadow: 0 3px 10px rgba(0,0,0,0.08);
            }
            .table-modern thead {
                background: linear-gradient(135deg, #03224c, #1a3a6c) !important;
                color: white;
            }
            .table-modern th {
                border: none;
                padding: 10px 8px;
                font-weight: 600;
                text-align: center;
            }
            .table-modern td {
                border: 1px solid #e0e0e0;
                padding: 8px;
                vertical-align: middle;
            }
            .table-modern tbody tr:nth-child(even) {
                background-color: #f8f9fa;
            }
            .table-modern tbody tr:hover {
                background-color: #e9f7ef;
            }
            
            /* Grille de graphiques */
            .graph-grid {
                display: grid;
                grid-template-columns: repeat(2, 1fr);
                gap: 20px;
                margin-bottom: 25px;
            }
            .graph-grid-3 {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 20px;
                margin-bottom: 25px;
            }
            
            /* Section signature améliorée */
            .signature-section {
                margin-top: 25px;
                padding-top: 20px;
                border-top: 2px solid #03224c;
                page-break-inside: avoid;
            }
            .signature-line {
                border-bottom: 2px solid #000;
                width: 250px;
                margin: 25px auto 5px auto;
            }
            .signature-name {
                text-align: center;
                font-weight: bold;
                margin-top: 6px;
                font-size: 10pt;
                color: #03224c;
            }
            .signature-text {
                text-align: center;
                font-style: italic;
                color: #666;
                font-size: 9pt;
                margin-bottom: 4px;
            }
            .footer-info {
                text-align: center;
                font-size: 8pt;
                color: #666;
                margin-top: 10px;
                padding-top: 10px;
                border-top: 1px solid #dee2e6;
            }
            
            /* Styles pour les indicateurs colorés */
            .taux-excellent { color: #28a745; font-weight: bold; }
            .taux-bon { color: #17a2b8; font-weight: bold; }
            .taux-moyen { color: #ffc107; font-weight: bold; }
            .taux-faible { color: #dc3545; font-weight: bold; }
            
            /* Légende - RENDU VISIBLE */
            .legend-container {
                background: linear-gradient(135deg, #f8f9fa, #e9ecef);
                border: 2px solid #03224c;
                border-radius: 10px;
                padding: 15px;
                margin: 20px 0;
                box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            }
            .legend-title {
                color: #03224c;
                font-weight: bold;
                font-size: 12pt;
                text-align: center;
                margin-bottom: 15px;
                text-transform: uppercase;
                border-bottom: 2px solid #03224c;
                padding-bottom: 8px;
            }
            .legend-grid {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 12px;
            }
            .legend-item {
                display: flex;
                flex-direction: column;
                align-items: center;
                padding: 10px;
                background: white;
                border-radius: 8px;
                box-shadow: 0 2px 5px rgba(0,0,0,0.1);
                transition: transform 0.3s;
            }
            .legend-item:hover {
                transform: translateY(-3px);
            }
            .legend-color {
                width: 25px;
                height: 25px;
                border-radius: 50%;
                margin-bottom: 8px;
                border: 2px solid white;
                box-shadow: 0 2px 4px rgba(0,0,0,0.2);
            }
            .legend-text {
                font-weight: bold;
                color: #03224c;
                font-size: 10pt;
                text-align: center;
            }
            
            /* Styles pour camembert donut center */
            .donut-center {
                position: absolute;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                text-align: center;
                font-weight: bold;
            }
            .donut-total {
                font-size: 18pt;
                color: #03224c;
                line-height: 1;
            }
            .donut-label {
                font-size: 9pt;
                color: #666;
            }
        }
        
        /* Styles pour l'écran */
        @media screen {
            body {
                font-family: 'Candara', Arial, sans-serif;
                font-size: 11px;
                line-height: 1.2;
                margin: 20px;
                background-color: #f5f5f5;
            }
            .document-border {
                border: 3px solid #03224c;
                padding: 25px;
                background: white;
                max-width: 420mm;
                margin: 0 auto;
                box-shadow: 0 0 20px rgba(0,0,0,0.15);
                min-height: 297mm;
            }
            .table {
                border-collapse: collapse;
                width: 100%;
                margin-bottom: 15px;
            }
            .table-bordered {
                border: 1px solid #000;
            }
            .table-bordered th,
            .table-bordered td {
                border: 1px solid #000;
                padding: 8px;
                vertical-align: middle;
                text-align: center;
            }
            .table th {
                background-color: #d9e2f3;
                font-weight: bold;
                text-align: center;
                color: #000;
            }
            .section-title {
                background: linear-gradient(135deg, #03224c, #1a3a6c);
                color: white;
                padding: 12px 20px;
                margin: 20px 0 15px 0;
                font-weight: bold;
                border-radius: 8px;
                text-align: center;
                box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            }
            .header-image {
                width: 100%;
                max-height: 90px;
                object-fit: contain;
                margin-bottom: 15px;
            }
            .document-title {
                font-size: 22pt;
                font-weight: bold;
                text-align: center;
                margin: 15px 0 20px 0;
                color: #03224c;
                text-transform: uppercase;
                letter-spacing: 1.5px;
            }
            .filtres-info {
                background-color: #f8f9fa;
                border: 1px solid #dee2e6;
                border-radius: 8px;
                padding: 20px;
                margin-bottom: 25px;
                font-size: 12pt;
                box-shadow: 0 3px 6px rgba(0,0,0,0.05);
            }
            .filtres-title {
                font-weight: bold;
                color: #03224c;
                margin-bottom: 12px;
                font-size: 14pt;
                border-bottom: 2px solid #dee2e6;
                padding-bottom: 8px;
            }
            .indicateurs-grid {
                display: grid;
                grid-template-columns: repeat(6, 1fr);
                gap: 20px;
                margin-bottom: 30px;
            }
            .indicateur-card {
                border: 1px solid #dee2e6;
                border-radius: 12px;
                padding: 20px;
                text-align: center;
                background: white;
                box-shadow: 0 5px 15px rgba(0,0,0,0.08);
                transition: all 0.3s ease;
                height: 130px;
                display: flex;
                flex-direction: column;
                justify-content: center;
                position: relative;
                overflow: hidden;
            }
            .indicateur-card:hover {
                transform: translateY(-5px);
                box-shadow: 0 8px 25px rgba(0,0,0,0.15);
            }
            .indicateur-titre {
                font-size: 12pt;
                font-weight: bold;
                color: #03224c;
                margin-bottom: 10px;
                text-transform: uppercase;
            }
            .indicateur-valeur {
                font-size: 26pt;
                font-weight: bold;
                color: #03224c !important; /* TEXTE EN BLEU */
                margin-bottom: 8px;
                text-shadow: 1px 1px 3px rgba(0,0,0,0.1);
            }
            .indicateur-icone {
                font-size: 24pt;
                margin-right: 10px;
            }
            .text-success { color: #28a745 !important; }
            .text-danger { color: #dc3545 !important; }
            .text-primary { color: #007bff !important; }
            .text-warning { color: #ff9800 !important; }
            .text-info { color: #17a2b8 !important; }
            
            /* Styles pour les graphiques */
            .graph-container {
                margin-bottom: 25px;
                padding: 20px;
                border: 1px solid #e0e0e0;
                border-radius: 10px;
                background: white;
                box-shadow: 0 5px 15px rgba(0,0,0,0.08);
                transition: all 0.3s ease;
                height: 350px;
            }
            .graph-container:hover {
                box-shadow: 0 8px 25px rgba(0,0,0,0.12);
            }
            .graph-title {
                font-size: 14pt;
                font-weight: bold;
                color: #03224c;
                margin-bottom: 20px;
                text-align: center;
                border-bottom: 2px solid #f0f0f0;
                padding-bottom: 10px;
            }
            .graph-wrapper {
                height: 290px;
                width: 100%;
                position: relative;
            }
            
            .signature-section {
                margin-top: 40px;
                padding-top: 30px;
                border-top: 2px solid #03224c;
            }
            .signature-line {
                border-bottom: 2px solid #000;
                width: 300px;
                margin: 30px auto 8px auto;
            }
            .signature-name {
                text-align: center;
                font-weight: bold;
                margin-top: 10px;
                font-size: 12pt;
                color: #03224c;
            }
            .signature-text {
                text-align: center;
                font-style: italic;
                color: #666;
                font-size: 11pt;
                margin-bottom: 8px;
            }
            .footer-info {
                text-align: center;
                font-size: 10pt;
                color: #666;
                margin-top: 20px;
                padding-top: 15px;
                border-top: 1px solid #dee2e6;
            }
            
            /* Légende améliorée */
            .legend-container {
                background: linear-gradient(135deg, #f8f9fa, #e9ecef);
                border: 2px solid #03224c;
                border-radius: 10px;
                padding: 20px;
                margin: 25px 0;
                box-shadow: 0 6px 12px rgba(0,0,0,0.1);
            }
            .legend-title {
                color: #03224c;
                font-weight: bold;
                font-size: 14pt;
                text-align: center;
                margin-bottom: 20px;
                text-transform: uppercase;
                border-bottom: 2px solid #03224c;
                padding-bottom: 10px;
            }
            .legend-grid {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 15px;
            }
            .legend-item {
                display: flex;
                flex-direction: column;
                align-items: center;
                padding: 15px;
                background: white;
                border-radius: 10px;
                box-shadow: 0 3px 8px rgba(0,0,0,0.1);
                transition: all 0.3s ease;
            }
            .legend-item:hover {
                transform: translateY(-5px);
                box-shadow: 0 5px 15px rgba(0,0,0,0.15);
            }
            .legend-color {
                width: 30px;
                height: 30px;
                border-radius: 50%;
                margin-bottom: 10px;
                border: 3px solid white;
                box-shadow: 0 3px 6px rgba(0,0,0,0.2);
            }
            .legend-text {
                font-weight: bold;
                color: #03224c;
                font-size: 11pt;
                text-align: center;
            }
        }
        
        /* Styles communs */
        .text-center {
            text-align: center;
        }
        .text-left {
            text-align: left;
        }
        .text-right {
            text-align: right;
        }
        .mb-1 {
            margin-bottom: 5px;
        }
        .mb-2 {
            margin-bottom: 10px;
        }
        .mt-1 {
            margin-top: 5px;
        }
        .mt-2 {
            margin-top: 10px;
        }
        .compact-row {
            margin-bottom: 2px !important;
        }
        .row-graphs {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }
        
        /* Progress bars */
        .progress-container {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .progress {
            flex-grow: 1;
            height: 20px;
            border-radius: 10px;
            overflow: hidden;
            background-color: #e9ecef;
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.1);
        }
        .progress-bar {
            height: 100%;
            border-radius: 10px;
            transition: width 0.6s ease;
            box-shadow: 0 1px 3px rgba(0,0,0,0.2);
        }
        
        /* Donut chart center */
        .donut-center {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            text-align: center;
            font-weight: bold;
        }
        .donut-total {
            font-size: 24pt;
            color: #03224c;
            line-height: 1;
        }
        .donut-label {
            font-size: 10pt;
            color: #666;
        }

        /* Lisibilite des valeurs de filtres : texte noir sur fond clair (ecran et impression) */
        .filtres-info .badge {
            background: #eef2f7 !important;
            color: #000 !important;
            border: 1px solid #c3cfe0 !important;
            font-weight: bold;
            text-shadow: none;
            box-shadow: none;
        }
    </style>
</head>
<body>
    <div class="document-border">
        <!-- Boutons d'action (masqués à l'impression) -->
        <div class="no-print mb-3 text-center">
            <button onclick="window.print()" class="btn btn-success btn-sm">
                <i class="fas fa-print"></i> Imprimer PDF
            </button>
            <button onclick="window.close()" class="btn btn-secondary btn-sm">
                <i class="fas fa-times"></i> Fermer
            </button>
            <button onclick="window.history.back()" class="btn btn-primary btn-sm">
                <i class="fas fa-arrow-left"></i> Retour
            </button>
        </div>

        <!-- En-tête du document -->
        <img src="login-form/images/LOGOANAC.PNG" alt="En-tête ANAC" class="header-image">

        <div class="document-title">TABLEAU DE BORD - PLAN D'AMÉLIORATION CONTINU</div>

        <!-- Section des filtres appliqués -->
        <div class="filtres-info">
            <div class="filtres-title">FILTRES APPLIQUÉS</div>
            <div class="row">
                <div class="col-md-3">
                    <strong><i class="fas fa-calendar-day"></i> Date début :</strong> 
                    <span class="badge badge-info"><?php echo $filter_from ? htmlspecialchars($filter_from) : 'Toutes'; ?></span>
                </div>
                <div class="col-md-3">
                    <strong><i class="fas fa-calendar-day"></i> Date fin :</strong> 
                    <span class="badge badge-info"><?php echo $filter_to ? htmlspecialchars($filter_to) : 'Toutes'; ?></span>
                </div>
                <div class="col-md-2">
                    <strong><i class="fas fa-calendar-alt"></i> Année :</strong> 
                    <span class="badge badge-info"><?php echo $filter_year ? htmlspecialchars($filter_year) : 'Toutes'; ?></span>
                </div>
                <div class="col-md-2">
                    <strong><i class="fas fa-cogs"></i> Processus :</strong> 
                    <span class="badge badge-info"><?php echo $processus_nom ? htmlspecialchars($processus_nom) : 'Tous'; ?></span>
                </div>
                <div class="col-md-2">
                    <strong><i class="fas fa-chart-bar"></i> Statut :</strong> 
                    <span class="badge badge-info"><?php echo $filter_statut ? htmlspecialchars($filter_statut) : 'Tous'; ?></span>
                </div>
            </div>
            <?php if (!$isAdminOrServ8): ?>
                <div class="row mt-2">
                    <div class="col-md-6">
                        <strong><i class="fas fa-user-tag"></i> Profil utilisateur :</strong> 
                        <span class="badge badge-warning"><?php echo htmlspecialchars($userProfile); ?></span>
                    </div>
                    <div class="col-md-6">
                        <strong><i class="fas fa-project-diagram"></i> Habilitation :</strong> 
                        <span class="badge badge-warning">Limité à vos processus affectés (<?php echo (int)$nbProcessusHabilites; ?>)</span>
                    </div>
                </div>
            <?php else: ?>
                <div class="row mt-2">
                    <div class="col-md-12">
                        <strong><i class="fas fa-user-shield"></i> Profil :</strong> 
                        <span class="badge badge-success">Administrateur / Service 8 (tous les processus)</span>
                    </div>
                </div>
            <?php endif; ?>
            <?php if ($search_text !== ''): ?>
                <div class="row mt-2">
                    <div class="col-md-12">
                        <strong><i class="fas fa-search"></i> Recherche texte :</strong> 
                        <span class="badge badge-secondary">"<?php echo htmlspecialchars($search_text); ?>"</span>
                    </div>
                </div>
            <?php endif; ?>
            <div class="row mt-2">
                <div class="col-md-12">
                    <strong><i class="fas fa-chart-line"></i> Période d'analyse :</strong> 
                    <span class="badge badge-primary">
                        <?php 
                        if ($filter_from && $filter_to) {
                            echo "Du " . htmlspecialchars($filter_from) . " au " . htmlspecialchars($filter_to);
                        } elseif ($filter_year) {
                            echo "Année : " . htmlspecialchars($filter_year);
                        } else {
                            echo "Toutes périodes";
                        }
                        ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- INDICATEURS CLÉS DE PERFORMANCE - DONNÉES EN BLEU ET GRAS -->
        <div class="section-title">INDICATEURS CLÉS DE PERFORMANCE</div>
        <div class="indicateurs-grid">
            <div class="indicateur-card">
                <div class="indicateur-titre">Actions planifiées</div>
                <div class="indicateur-valeur text-anac-blue">
                    <i class="fas fa-calendar-check indicateur-icone text-primary"></i>
                    <?php echo '<span class="data-large-blue">' . number_format($total_planifiees) . '</span>'; ?>
                </div>
                <small>Total analysé</small>
            </div>
            
            <div class="indicateur-card">
                <div class="indicateur-titre">Actions réalisées</div>
                <div class="indicateur-valeur text-anac-blue">
                    <i class="fas fa-check-circle indicateur-icone text-success"></i>
                    <?php echo '<span class="data-large-blue">' . number_format($total_realisees) . '</span>'; ?>
                </div>
                <small>Terminé + Clôturé</small>
            </div>
            
            <div class="indicateur-card">
                <div class="indicateur-titre">Taux de réalisation</div>
                <div class="indicateur-valeur text-anac-blue">
                    <i class="fas fa-chart-line indicateur-icone"></i>
                    <?php echo '<span class="data-large-blue">' . $taux_realisation . '%</span>'; ?>
                </div>
                <small>
                    <?php if ($taux_realisation >= 80): ?>
                        <span class="taux-excellent">Excellent</span>
                    <?php elseif ($taux_realisation >= 60): ?>
                        <span class="taux-bon">Bon</span>
                    <?php elseif ($taux_realisation >= 40): ?>
                        <span class="taux-moyen">Moyen</span>
                    <?php else: ?>
                        <span class="taux-faible">À améliorer</span>
                    <?php endif; ?>
                </small>
            </div>
            
            <div class="indicateur-card">
                <div class="indicateur-titre">Actions clôturées</div>
                <div class="indicateur-valeur text-anac-blue">
                    <i class="fas fa-lock indicateur-icone text-primary"></i>
                    <?php echo '<span class="data-large-blue">' . number_format($total_cloturees) . '</span>'; ?>
                </div>
                <small>Validées et closes</small>
            </div>
            
            <div class="indicateur-card">
                <div class="indicateur-titre">Taux de clôture</div>
                <div class="indicateur-valeur text-anac-blue">
                    <i class="fas fa-percent indicateur-icone"></i>
                    <?php echo '<span class="data-large-blue">' . $taux_cloture . '%</span>'; ?>
                </div>
                <small>Clôturé / Réalisé</small>
            </div>
            
            <div class="indicateur-card">
                <div class="indicateur-titre">% Actions en retard</div>
                <div class="indicateur-valeur text-anac-blue">
                    <i class="fas fa-exclamation-triangle indicateur-icone text-danger"></i>
                    <?php echo '<span class="data-large-blue">' . $pourcentage_retard . '%</span>'; ?>
                </div>
                <small><?php echo number_format($total_retard); ?> actions critiques</small>
            </div>
        </div>

        <!-- GRAPHIQUES ANALYTIQUES - DESIGN MODERNE -->
        <div class="section-title">ANALYSE VISUELLE - GRAPHIQUES SYNTHÉTIQUES</div>
        
        <div class="graph-grid">
            <!-- Graphique Évolution Mensuelle - HISTOGRAMME -->
            <div class="graph-container">
                <div class="graph-title">
                    <i class="fas fa-chart-bar mr-2"></i>Évolution Mensuelle des Actions
                </div>
                <div class="graph-wrapper">
                    <canvas id="histogramEvolution"></canvas>
                </div>
            </div>
            
            <!-- Graphique Répartition par Statut - CAMEMBERT DONUT -->
            <div class="graph-container">
                <div class="graph-title">
                    <i class="fas fa-chart-pie mr-2"></i>Répartition par Statut
                </div>
                <div class="graph-wrapper">
                    <canvas id="donutStatut"></canvas>
                    <div class="donut-center">
                        <div class="donut-total"><?php echo $total_statut; ?></div>
                        <div class="donut-label">Total Actions</div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Graphique Répartition par Nature - HISTOGRAMME -->
        <div class="graph-container" style="height: 320px;">
            <div class="graph-title">
                <i class="fas fa-chart-bar mr-2"></i>Répartition par Nature des Constats
            </div>
            <div class="graph-wrapper" style="height: 260px;">
                <canvas id="histogramNature"></canvas>
            </div>
        </div>

        <!-- Tableau par source - DONNÉES EN BLEU ET GRAS -->
        <div class="section-title">MISE EN ŒUVRE DU PLAN D'AMÉLIORATION PAR SOURCE</div>
        <div class="table-responsive">
            <table class="table table-modern">
                <thead>
                    <tr>
                        <th>Source</th>
                        <th>Planifiées</th>
                        <th>Terminées</th>
                        <th>En retard</th>
                        <th>Clôturées</th>
                        <th>Annulées</th>
                        <th>Taux réalisation</th>
                        <th>Taux clôture</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($by_source)): ?>
                        <?php 
                        $total_plan = 0;
                        $total_term = 0;
                        $total_retard_src = 0;
                        $total_clot = 0;
                        $total_annul = 0;
                        ?>
                        <?php foreach ($by_source as $row): ?>
                            <?php
                            $taux_real = $row['actions_planifiees'] > 0 ? round(($row['actions_terminees'] / $row['actions_planifiees']) * 100) : 0;
                            $taux_clot = $row['actions_terminees'] > 0 ? round(($row['actions_cloturees'] / $row['actions_terminees']) * 100) : 0;
                            
                            $total_plan += $row['actions_planifiees'];
                            $total_term += $row['actions_terminees'];
                            $total_retard_src += $row['actions_retard'];
                            $total_clot += $row['actions_cloturees'];
                            $total_annul += $row['actions_annulees'];
                            ?>
                            <tr>
                                <td class="text-left font-weight-medium data-blue-bold"><?php echo htmlspecialchars($row['source_action'] ?? ''); ?></td>
                                <td class="data-blue-bold"><?php echo $row['actions_planifiees']; ?></td>
                                <td class="data-blue-bold"><?php echo $row['actions_terminees']; ?></td>
                                <td class="data-blue-bold"><?php echo $row['actions_retard']; ?></td>
                                <td class="data-blue-bold"><?php echo $row['actions_cloturees']; ?></td>
                                <td class="data-blue-bold"><?php echo $row['actions_annulees']; ?></td>
                                <td class="data-blue-bold"><?php echo $taux_real; ?>%</td>
                                <td class="data-blue-bold"><?php echo $taux_clot; ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        <!-- Ligne des totaux -->
                        <?php 
                        $taux_real_total = $total_plan > 0 ? round(($total_term / $total_plan) * 100) : 0;
                        $taux_clot_total = $total_term > 0 ? round(($total_clot / $total_term) * 100) : 0;
                        ?>
                        <tr class="bg-light font-weight-bold">
                            <td class="text-left data-large-blue">TOTAL GÉNÉRAL</td>
                            <td class="data-large-blue"><?php echo $total_plan; ?></td>
                            <td class="data-large-blue"><?php echo $total_term; ?></td>
                            <td class="data-large-blue"><?php echo $total_retard_src; ?></td>
                            <td class="data-large-blue"><?php echo $total_clot; ?></td>
                            <td class="data-large-blue"><?php echo $total_annul; ?></td>
                            <td class="data-large-blue"><?php echo $taux_real_total; ?>%</td>
                            <td class="data-large-blue"><?php echo $taux_clot_total; ?>%</td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                <i class="fas fa-info-circle fa-2x mb-2"></i><br>
                                Aucune donnée disponible par source
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Tableau par processus - DONNÉES EN BLEU ET GRAS -->
        <div class="section-title">TAUX DE MISE EN ŒUVRE PAR PROCESSUS - DÉTAIL ANALYTIQUE</div>
        <div class="table-responsive">
            <table class="table table-modern">
                <thead>
                    <tr>
                        <th style="width: 30%;">Processus</th>
                        <th>Total Actions</th>
                        <th>Réalisées</th>
                        <th>Clôturées</th>
                        <th>En retard</th>
                        <th>Taux réalisation</th>
                        <th>Performance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($by_process)): ?>
                        <?php foreach ($by_process as $row): ?>
                            <?php
                            // Déterminer la couleur selon le taux
                            $badge_class = 'badge-secondary';
                            $performance_text = 'Non évalué';
                            if ($row['taux_realisation'] >= 80) {
                                $badge_class = 'badge-success';
                                $performance_text = 'Excellent';
                            } elseif ($row['taux_realisation'] >= 60) {
                                $badge_class = 'badge-primary';
                                $performance_text = 'Bon';
                            } elseif ($row['taux_realisation'] >= 40) {
                                $badge_class = 'badge-warning';
                                $performance_text = 'Moyen';
                            } else {
                                $badge_class = 'badge-danger';
                                $performance_text = 'À améliorer';
                            }
                            ?>
                            <tr>
                                <td class="text-left font-weight-medium data-blue-bold"><?php echo htmlspecialchars($row['processus_label'] ?? ''); ?></td>
                                <td class="data-blue-bold"><?php echo $row['total_actions']; ?></td>
                                <td class="data-blue-bold"><?php echo $row['realisees']; ?></td>
                                <td class="data-blue-bold"><?php echo $row['cloturees']; ?></td>
                                <td class="data-blue-bold"><?php echo $row['en_retard']; ?></td>
                                <td class="data-blue-bold"><?php echo $row['taux_realisation']; ?>%</td>
                                <td><span class="badge <?php echo $badge_class; ?>"><?php echo $performance_text; ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                <i class="fas fa-cogs fa-2x mb-2"></i><br>
                                Aucune donnée disponible par processus
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- LÉGENDE DES INDICATEURS - RENDU VISIBLE -->
        <div class="section-title">LÉGENDE DES INDICATEURS</div>
        <div class="legend-container">
            <div class="legend-title">ÉCHELLE DE PERFORMANCE</div>
            <div class="legend-grid">
                <div class="legend-item">
                    <div class="legend-color" style="background: linear-gradient(135deg, #28a745, #218838);"></div>
                    <div class="legend-text">EXCELLENT</div>
                    <small class="text-muted">≥ 80%</small>
                </div>
                <div class="legend-item">
                    <div class="legend-color" style="background: linear-gradient(135deg, #007bff, #0056b3);"></div>
                    <div class="legend-text">BON</div>
                    <small class="text-muted">60% - 79%</small>
                </div>
                <div class="legend-item">
                    <div class="legend-color" style="background: linear-gradient(135deg, #ffc107, #e0a800);"></div>
                    <div class="legend-text">MOYEN</div>
                    <small class="text-muted">40% - 59%</small>
                </div>
                <div class="legend-item">
                    <div class="legend-color" style="background: linear-gradient(135deg, #dc3545, #c82333);"></div>
                    <div class="legend-text">À AMÉLIORER</div>
                    <small class="text-muted">&lt; 40%</small>
                </div>
            </div>
            <div class="mt-3 text-center">
                <div class="row">
                    <div class="col-md-4">
                        <i class="fas fa-circle text-success"></i>
                        <span class="data-blue-bold"> Clôturé :</span> Action validée et close
                    </div>
                    <div class="col-md-4">
                        <i class="fas fa-circle text-primary"></i>
                        <span class="data-blue-bold"> Terminé :</span> Action réalisée
                    </div>
                    <div class="col-md-4">
                        <i class="fas fa-circle text-danger"></i>
                        <span class="data-blue-bold"> En retard :</span> Action critique
                    </div>
                </div>
            </div>
        </div>

        <!-- Section Résumé Synthétique -->
        <div class="section-title">SYNTHÈSE ET RECOMMANDATIONS</div>
        <div class="row">
            <div class="col-md-12">
                <div class="filtres-info">
                    <div class="row">
                        <div class="col-md-4">
                            <h6><i class="fas fa-chart-pie text-primary"></i> PERFORMANCE GLOBALE</h6>
                            <p><strong>Taux de réalisation :</strong> 
                                <span class="data-blue-bold"><?php echo $taux_realisation; ?>%</span>
                            </p>
                            <p><strong>Taux de clôture :</strong> 
                                <span class="data-blue-bold"><?php echo $taux_cloture; ?>%</span>
                            </p>
                        </div>
                        <div class="col-md-4">
                            <h6><i class="fas fa-exclamation-triangle text-warning"></i> POINTS DE VIGILANCE</h6>
                            <p><strong>Actions en retard :</strong> 
                                <span class="data-blue-bold"><?php echo number_format($total_retard); ?> actions</span>
                            </p>
                            <p><strong>Pourcentage en retard :</strong> 
                                <span class="data-blue-bold"><?php echo $pourcentage_retard; ?>%</span>
                            </p>
                        </div>
                        <div class="col-md-4">
                            <h6><i class="fas fa-bullseye text-info"></i> OBJECTIFS</h6>
                            <p><strong>Amélioration requise :</strong> 
                                <?php 
                                $target_improvement = max(0, 80 - $taux_realisation);
                                if ($target_improvement > 0) {
                                    echo "<span class='data-blue-bold'>+{$target_improvement}% à atteindre</span>";
                                } else {
                                    echo "<span class='text-success'>Objectif atteint ✓</span>";
                                }
                                ?>
                            </p>
                            <p><strong>Priorité :</strong> 
                                <?php 
                                if ($total_retard > 5) {
                                    echo "<span class='data-blue-bold'>Haute - Actions en retard</span>";
                                } elseif ($taux_realisation < 60) {
                                    echo "<span class='data-blue-bold'>Moyenne - Amélioration globale</span>";
                                } else {
                                    echo "<span class='text-success'>Basse - Maintenance</span>";
                                }
                                ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section Signature -->
        <div class="signature-section">
            <div class="signature-text">Fait à Libreville, le <?php echo date('d/m/Y'); ?></div>
            <div class="signature-line"></div>
            <div class="signature-text">Le Responsable de la Cellule qualité & Gestion sécurité</div>
            <div class="signature-name">Eric Thibaut MOUSSOUAMI MOUSSIROU</div>
            <div class="signature-text">ANAC Gabon</div>
        </div>

        <!-- Pied de page -->
        <div class="footer-info mt-2">
            <div class="row">
                <div class="col-md-6 text-left">
                    <span class="data-blue-bold">Document généré le <?php echo date('d/m/Y à H:i'); ?> depuis QLOG</span>
                </div>
                <div class="col-md-6 text-right">
                    <span class="data-blue-bold">Code : QM-QUA-M2-I-I-041 - Version 01 - Page 1/1</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Font Awesome -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
    
    <script>
        // Données PHP converties en JavaScript
        const histogramLabels = <?php echo json_encode(array_reverse($histogram_labels)); ?>;
        const histogramTotales = <?php echo json_encode(array_reverse($histogram_totales)); ?>;
        const histogramTerminees = <?php echo json_encode(array_reverse($histogram_terminees)); ?>;
        const histogramRetard = <?php echo json_encode(array_reverse($histogram_retard)); ?>;
        
        const camembertLabels = <?php echo json_encode($camembert_labels); ?>;
        const camembertData = <?php echo json_encode($camembert_data); ?>;
        const camembertColors = <?php echo json_encode($camembert_colors); ?>;
        
        const natureLabels = <?php echo json_encode($histogram_nature_labels); ?>;
        const natureData = <?php echo json_encode($histogram_nature_data); ?>;
        const natureColors = <?php echo json_encode($nature_colors); ?>;

        // Histogramme Évolution Mensuelle
        const ctxEvolution = document.getElementById('histogramEvolution').getContext('2d');
        new Chart(ctxEvolution, {
            type: 'bar',
            data: {
                labels: histogramLabels,
                datasets: [
                    {
                        label: 'Total Actions',
                        data: histogramTotales,
                        backgroundColor: 'rgba(52, 152, 219, 0.8)',
                        borderColor: 'rgba(52, 152, 219, 1)',
                        borderWidth: 1,
                        borderRadius: 5,
                        borderSkipped: false
                    },
                    {
                        label: 'Terminées',
                        data: histogramTerminees,
                        backgroundColor: 'rgba(46, 204, 113, 0.8)',
                        borderColor: 'rgba(46, 204, 113, 1)',
                        borderWidth: 1,
                        borderRadius: 5,
                        borderSkipped: false
                    },
                    {
                        label: 'En retard',
                        data: histogramRetard,
                        backgroundColor: 'rgba(231, 76, 60, 0.8)',
                        borderColor: 'rgba(231, 76, 60, 1)',
                        borderWidth: 1,
                        borderRadius: 5,
                        borderSkipped: false
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            font: {
                                size: 10,
                                family: 'Candara'
                            },
                            color: '#03224c'
                        }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(3, 34, 76, 0.9)',
                        titleFont: {
                            size: 11,
                            family: 'Candara'
                        },
                        bodyFont: {
                            size: 10,
                            family: 'Candara'
                        }
                    }
                },
                scales: {
                    x: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            font: {
                                size: 9,
                                family: 'Candara'
                            },
                            color: '#03224c'
                        }
                    },
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: 'rgba(0,0,0,0.05)'
                        },
                        ticks: {
                            font: {
                                size: 9,
                                family: 'Candara'
                            },
                            color: '#03224c'
                        }
                    }
                }
            }
        });

        // Camembert Donut pour Répartition par Statut
        const ctxStatut = document.getElementById('donutStatut').getContext('2d');
        new Chart(ctxStatut, {
            type: 'doughnut',
            data: {
                labels: camembertLabels,
                datasets: [{
                    data: camembertData,
                    backgroundColor: [
                        '#03224c', // Clôturé
                        '#28a745', // Terminé
                        '#ff9800', // Ouvert
                        '#dc3545', // Annulé
                        '#ffc107', // Suspendue
                        '#6c757d'  // Autres
                    ],
                    borderColor: '#fff',
                    borderWidth: 2,
                    hoverOffset: 15
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '65%',
                plugins: {
                    legend: {
                        position: 'right',
                        labels: {
                            font: {
                                size: 10,
                                family: 'Candara'
                            },
                            color: '#03224c',
                            padding: 15,
                            usePointStyle: true,
                            pointStyle: 'circle'
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                const value = context.raw || 0;
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = Math.round((value / total) * 100);
                                return `${label}: ${value} (${percentage}%)`;
                            }
                        },
                        backgroundColor: 'rgba(3, 34, 76, 0.9)',
                        titleFont: {
                            size: 11,
                            family: 'Candara'
                        },
                        bodyFont: {
                            size: 10,
                            family: 'Candara'
                        }
                    }
                }
            }
        });

        // Histogramme Répartition par Nature
        const ctxNature = document.getElementById('histogramNature').getContext('2d');
        new Chart(ctxNature, {
            type: 'bar',
            data: {
                labels: natureLabels,
                datasets: [{
                    label: 'Nombre d\'actions',
                    data: natureData,
                    backgroundColor: natureColors,
                    borderColor: natureColors.map(color => color.replace('0.8', '1')),
                    borderWidth: 1,
                    borderRadius: 5,
                    borderSkipped: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: 'y',
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        backgroundColor: 'rgba(3, 34, 76, 0.9)',
                        titleFont: {
                            size: 11,
                            family: 'Candara'
                        },
                        bodyFont: {
                            size: 10,
                            family: 'Candara'
                        }
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        grid: {
                            color: 'rgba(0,0,0,0.05)'
                        },
                        ticks: {
                            font: {
                                size: 9,
                                family: 'Candara'
                            },
                            color: '#03224c'
                        }
                    },
                    y: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            font: {
                                size: 9,
                                family: 'Candara'
                            },
                            color: '#03224c'
                        }
                    }
                }
            }
        });

        // Auto-impression si demandé
        <?php if (isset($_GET['autoprint']) && $_GET['autoprint'] == '1'): ?>
        window.onload = function() {
            setTimeout(function() {
                window.print();
            }, 1000);
        }
        <?php endif; ?>
        
        // Amélioration de l'expérience utilisateur
        document.addEventListener('DOMContentLoaded', function() {
            // Ajouter des effets visuels aux cartes d'indicateurs
            const cards = document.querySelectorAll('.indicateur-card');
            cards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-5px)';
                    this.style.boxShadow = '0 10px 25px rgba(0,0,0,0.15)';
                });
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                    this.style.boxShadow = '0 5px 15px rgba(0,0,0,0.08)';
                });
            });
        });
    </script>
</body>
</html>