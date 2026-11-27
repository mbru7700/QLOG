<?php
// dashboard.php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once('login-form/identifier.php');
include("entete.php");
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
$codedirec = isset($_SESSION['codedirec']) ? $_SESSION['codedirec'] : '';
$isAdminOrServ8 = ($userProfile === 'Administrateur' || $codeserv == 8);
$isConsultant = ($userProfile === 'Consultant');

// Pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Filtres
$filter_from = isset($_GET['date_from']) && $_GET['date_from'] !== '' ? $_GET['date_from'] : null;
$filter_to = isset($_GET['date_to']) && $_GET['date_to'] !== '' ? $_GET['date_to'] : null;
// Par défaut, l'analyse porte sur l'année en cours.
// Si "year" est présent dans l'URL mais vide, l'utilisateur a choisi "Toutes les années".
if (isset($_GET['year'])) {
    $yParam = (int)$_GET['year'];
    // '' ou 0 (dates 0000-00-00) = Toutes les années
    $filter_year = ($_GET['year'] !== '' && $yParam > 0) ? $yParam : null;
} else {
    $filter_year = (int)date('Y');
}
$filter_process = isset($_GET['process']) && $_GET['process'] !== '' ? $_GET['process'] : null;
$filter_statut = isset($_GET['statut']) && $_GET['statut'] !== '' ? $_GET['statut'] : null;
$search_text = isset($_GET['q']) ? trim($_GET['q']) : '';

// Conditions SQL
$whereClauses = [];
$params = [];

// Habilitation par processus (remplace la restriction direction/service).
// Accès total : aucune restriction. Sinon : uniquement les processus affectés.
$accProc = acc_clause_proc_ou_service_named('plan_amelioration_continu_smq.idprocessus', 'plan_amelioration_continu_smq.codeserv_direct', $codeserv, 'apDash');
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

// Fonction utilitaire pour construire WHERE
function buildWhereClause(array $baseClauses, string $extraCondition = ''): array {
    $clauses = $baseClauses;
    if ($extraCondition !== '') {
        $clauses[] = $extraCondition;
    }
    return count($clauses) > 0 ? [' WHERE ' . implode(' AND ', $clauses), true] : ['', false];
}

// Récupération des données
try {
    // 1. Indicateurs globaux
    [$whereSQL, $hasWhere] = buildWhereClause($whereClauses);
    $sql_total = "SELECT COUNT(*) FROM plan_amelioration_continu_smq
        LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
        LEFT JOIN personnel_anac ON personnel_anac.numat = plan_amelioration_continu_smq.numat
        LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source = plan_amelioration_continu_smq.idorigine_source
        LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
        LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
        $whereSQL";
    $stmt = $pdo->prepare($sql_total);
    $stmt->execute($params);
    $total_planifiees = (int)$stmt->fetchColumn();

    // Total réalisées (Terminé + Clôturé)
    $extra = "(plan_amelioration_continu_smq.statut = 'Terminé' OR plan_amelioration_continu_smq.statut = 'Clôturé')";
    [$whereSQL_realisees, $has_realisees] = buildWhereClause($whereClauses, $extra);
    $sql_realisees = "SELECT COUNT(*) FROM plan_amelioration_continu_smq
        LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
        LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
        LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
        $whereSQL_realisees";
    $stmt = $pdo->prepare($sql_realisees);
    $stmt->execute($params);
    $total_realisees = (int)$stmt->fetchColumn();

    // Total clôturées (Clôturé uniquement)
    $extra = "plan_amelioration_continu_smq.statut = :statut_cloture";
    [$whereSQL_cloture, $has_cloture] = buildWhereClause($whereClauses, $extra);
    $sql_cloture = "SELECT COUNT(*) FROM plan_amelioration_continu_smq
        LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
        LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
        LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
        $whereSQL_cloture";
    $params_cloture = $params;
    $params_cloture[':statut_cloture'] = 'Clôturé';
    $stmt = $pdo->prepare($sql_cloture);
    $stmt->execute($params_cloture);
    $total_cloturees = (int)$stmt->fetchColumn();

    // Total en retard : action ouverte dont l'échéance effective (dernier
    // report renseigné) est dépassée. Un report futur annule le retard.
    $extra = "plan_amelioration_continu_smq.statut = 'Ouvert'
              AND " . exprEcheanceEffective('plan_amelioration_continu_smq') . " < CURDATE()";
    [$whereSQL_retard, $has_retard] = buildWhereClause($whereClauses, $extra);
    $sql_retard = "SELECT COUNT(*) FROM plan_amelioration_continu_smq
        LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
        LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
        LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
        $whereSQL_retard";
    $stmt = $pdo->prepare($sql_retard);
    $stmt->execute($params);
    $total_retard = (int)$stmt->fetchColumn();

    // Liste complète des actions en retard (pour le suivi) : mêmes filtres et
    // même habilitation par processus que le tableau de bord.
    $sql_retard_list = "SELECT
        origine_source_smq.code_source,
        plan_amelioration_continu_smq.idpac,
        plan_amelioration_continu_smq.description_constat,
        plan_amelioration_continu_smq.statut,
        responsable_action_smq.responsable,
        origine_source_smq.source,
        processus_smq.codeprocessus,
        processus_smq.nomprocessus,
        CASE
            WHEN plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_2
            WHEN plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_1
            ELSE plan_amelioration_continu_smq.date_fin_prevue
        END AS derniere_date,
        DATEDIFF(CURDATE(),
            CASE
                WHEN plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_2
                WHEN plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_1
                ELSE plan_amelioration_continu_smq.date_fin_prevue
            END
        ) AS jours_retard
    FROM plan_amelioration_continu_smq
    LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source = plan_amelioration_continu_smq.idorigine_source
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable = plan_amelioration_continu_smq.idresponsable
    LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
    LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
    $whereSQL_retard
    ORDER BY jours_retard DESC
    LIMIT 1000";
    $stmt = $pdo->prepare($sql_retard_list);
    $stmt->execute($params);
    $retard_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Taux
    $taux_realisation = $total_planifiees > 0 ? round(($total_realisees / $total_planifiees) * 100) : 0;
    $taux_cloture = $total_realisees > 0 ? round(($total_cloturees / $total_realisees) * 100) : 0;
    $pourcentage_retard = $total_planifiees > 0 ? round(($total_retard / $total_planifiees) * 100) : 0;

    // 2. Tableau par source
    $sql_by_source = "SELECT
        COALESCE(origine_source_smq.source, 'Sans source') AS source_action,
        COUNT(*) AS actions_planifiees,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut IN ('Terminé','Clôturé') THEN 1 ELSE 0 END) AS actions_terminees,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut = 'Ouvert'
              AND " . exprEcheanceEffective('plan_amelioration_continu_smq') . " < CURDATE()
              THEN 1 ELSE 0 END) AS actions_retard,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut = 'Clôturé' THEN 1 ELSE 0 END) AS actions_cloturees,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut = 'Annulé' THEN 1 ELSE 0 END) AS actions_annulees,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut = 'Clôturé' AND plan_amelioration_continu_smq.date_fin_prevue >= plan_amelioration_continu_smq.date_mise_en_oeuvre THEN 1 ELSE 0 END) AS cloturees_dans_delais,
        ROUND((SUM(CASE WHEN plan_amelioration_continu_smq.statut IN ('Terminé','Clôturé') THEN 1 ELSE 0 END) / NULLIF(COUNT(*),0)) * 100) AS taux_realisation,
        ROUND((SUM(CASE WHEN plan_amelioration_continu_smq.statut = 'Clôturé' THEN 1 ELSE 0 END) / NULLIF(SUM(CASE WHEN plan_amelioration_continu_smq.statut IN ('Terminé','Clôturé') THEN 1 ELSE 0 END),0)) * 100) AS taux_cloture,
        ROUND((SUM(CASE WHEN plan_amelioration_continu_smq.statut = 'Clôturé' AND plan_amelioration_continu_smq.date_fin_prevue >= plan_amelioration_continu_smq.date_mise_en_oeuvre THEN 1 ELSE 0 END) / NULLIF(SUM(CASE WHEN plan_amelioration_continu_smq.statut = 'Clôturé' THEN 1 ELSE 0 END),0)) * 100) AS taux_respect_delais
    FROM plan_amelioration_continu_smq
    LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source = plan_amelioration_continu_smq.idorigine_source
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
    LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
    $whereSQL
    GROUP BY origine_source_smq.source
    ORDER BY actions_planifiees DESC";
    $stmt = $pdo->prepare($sql_by_source);
    $stmt->execute($params);
    $by_source = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Taux par processus
    $sql_by_process = "SELECT
        CONCAT(processus_smq.codeprocessus, ': ', processus_smq.nomprocessus) AS processus_label,
        processus_smq.codeprocessus,
        processus_smq.nomprocessus,
        COUNT(*) AS total_actions,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut IN ('Terminé','Clôturé') THEN 1 ELSE 0 END) AS realisees,
        ROUND((SUM(CASE WHEN plan_amelioration_continu_smq.statut IN ('Terminé','Clôturé') THEN 1 ELSE 0 END) / NULLIF(COUNT(*),0)) * 100) AS taux_realisation
    FROM plan_amelioration_continu_smq
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
    LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
    $whereSQL
    GROUP BY processus_smq.codeprocessus, processus_smq.nomprocessus
    ORDER BY taux_realisation DESC, total_actions DESC
    LIMIT 50";
    $stmt = $pdo->prepare($sql_by_process);
    $stmt->execute($params);
    $by_process = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 4. Évolution mensuelle
    $sql_evolution = "SELECT
        DATE_FORMAT(
            CASE
                WHEN plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_2
                WHEN plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_1
                ELSE plan_amelioration_continu_smq.date_fin_prevue
            END, '%Y-%m'
        ) AS mois,
        COUNT(*) as total_actions,
        SUM(CASE WHEN plan_amelioration_continu_smq.statut IN ('Terminé','Clôturé') THEN 1 ELSE 0 END) as actions_terminees
    FROM plan_amelioration_continu_smq
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
    LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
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
    ORDER BY mois
    LIMIT 12";
    $stmt = $pdo->prepare($sql_evolution);
    $stmt->execute($params);
    $evolution_data_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Convertir les mois en français
    $evolution_data = [];
    foreach ($evolution_data_raw as $row) {
        if (!empty($row['mois'])) {
            list($annee, $mois) = explode('-', $row['mois']);
            $mois_fr = moisFrancais($mois);
            $row['mois_fr'] = $mois_fr . ' ' . $annee;
            $evolution_data[] = $row;
        }
    }

    // 5. Répartition par statut
    $sql_statut = "SELECT
        plan_amelioration_continu_smq.statut,
        COUNT(*) as nombre,
        ROUND((COUNT(*) / (SELECT COUNT(*) FROM plan_amelioration_continu_smq
                           LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
                           LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
                           LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
                           $whereSQL) * 100), 1) as pourcentage
    FROM plan_amelioration_continu_smq
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
    LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
    $whereSQL
    GROUP BY plan_amelioration_continu_smq.statut
    ORDER BY nombre DESC";
    $stmt = $pdo->prepare($sql_statut);
    $stmt->execute($params);
    $statut_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 6. Répartition par nature
    $sql_nature = "SELECT
        plan_amelioration_continu_smq.nature_constat,
        COUNT(*) as nombre,
        ROUND((COUNT(*) / (SELECT COUNT(*) FROM plan_amelioration_continu_smq
                           LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
                           LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
                           LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
                           $whereSQL) * 100), 1) as pourcentage
    FROM plan_amelioration_continu_smq
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
    LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
    $whereSQL
    AND plan_amelioration_continu_smq.nature_constat IS NOT NULL
    AND plan_amelioration_continu_smq.nature_constat != ''
    GROUP BY plan_amelioration_continu_smq.nature_constat
    ORDER BY nombre DESC";
    $stmt = $pdo->prepare($sql_nature);
    $stmt->execute($params);
    $nature_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 7. Liste détaillée (paginée)
    $sql_list = "SELECT
        origine_source_smq.code_source,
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
        plan_amelioration_continu_smq.date_mise_en_oeuvre,
        plan_amelioration_continu_smq.acceptation_pac,
        plan_amelioration_continu_smq.ref_preuves_mise_en_oeuvre,
        plan_amelioration_continu_smq.date_verification_efficacite,
        plan_amelioration_continu_smq.action_efficace,
        plan_amelioration_continu_smq.nouveaux_risques_opportunites,
        plan_amelioration_continu_smq.statut,
        plan_amelioration_continu_smq.commentaire,
        personnel_anac.nomag,
        personnel_anac.prenag,
        personnel_anac.numat,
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
        direction_anac.libdirec,
        plan_amelioration_continu_smq.codeserv_direct,
        svc_direct.libserv   AS libserv_direct,
        svc_direct.abrevserv AS abrevserv_direct,
        CASE
            WHEN plan_amelioration_continu_smq.statut IN ('Terminé','Clôturé','Annulé') THEN NULL
            WHEN plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' THEN DATEDIFF(CURDATE(), plan_amelioration_continu_smq.date_report_2)
            WHEN plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' THEN DATEDIFF(CURDATE(), plan_amelioration_continu_smq.date_report_1)
            ELSE DATEDIFF(CURDATE(), plan_amelioration_continu_smq.date_fin_prevue)
        END AS delai_retard,
        CASE
            WHEN plan_amelioration_continu_smq.date_report_2 IS NOT NULL AND plan_amelioration_continu_smq.date_report_2 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_2
            WHEN plan_amelioration_continu_smq.date_report_1 IS NOT NULL AND plan_amelioration_continu_smq.date_report_1 != '0000-00-00' THEN plan_amelioration_continu_smq.date_report_1
            ELSE plan_amelioration_continu_smq.date_fin_prevue
        END AS derniere_date
    FROM plan_amelioration_continu_smq
    LEFT JOIN personnel_anac on personnel_anac.numat = plan_amelioration_continu_smq.numat
    LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source = plan_amelioration_continu_smq.idorigine_source
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable = plan_amelioration_continu_smq.idresponsable
    LEFT JOIN service_anac on service_anac.codeserv = processus_smq.codeserv
    LEFT JOIN service_anac svc_direct ON svc_direct.codeserv = plan_amelioration_continu_smq.codeserv_direct
    LEFT JOIN direction_anac ON direction_anac.codedirec = COALESCE(service_anac.codedirec, svc_direct.codedirec)
    $whereSQL
    ORDER BY plan_amelioration_continu_smq.date_fin_prevue ASC
    LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql_list);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
    $stmt->execute();
    $list_actions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Pagination
    $sql_count = "SELECT COUNT(*) FROM plan_amelioration_continu_smq
    LEFT JOIN processus_smq ON processus_smq.idprocessus = plan_amelioration_continu_smq.idprocessus
    LEFT JOIN personnel_anac ON personnel_anac.numat = plan_amelioration_continu_smq.numat
    LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source = plan_amelioration_continu_smq.idorigine_source
    LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
    LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
    $whereSQL";
    $stmt = $pdo->prepare($sql_count);
    $stmt->execute($params);
    $totalRecords = (int)$stmt->fetchColumn();
    $totalPages = (int)ceil($totalRecords / $limit);

    // Liste des processus pour le filtre : l'admin (Administrateur ou codeserv 8)
    // voit tout ; tout autre utilisateur ne voit que ses processus affectés.
    // Classement par code croissant.
    if (acc_acces_total()) {
        $procStmt = $pdo->query("SELECT idprocessus, codeprocessus, nomprocessus
                                 FROM processus_smq
                                 ORDER BY codeprocessus ASC");
        $processus_list = $procStmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $procsAutorises = acc_processus_autorises();
        if (empty($procsAutorises)) {
            $processus_list = [];
        } else {
            $phProc = implode(',', array_fill(0, count($procsAutorises), '?'));
            $procStmt = $pdo->prepare("SELECT idprocessus, codeprocessus, nomprocessus
                                       FROM processus_smq
                                       WHERE idprocessus IN ($phProc)
                                       ORDER BY codeprocessus ASC");
            $procStmt->execute(array_map('intval', $procsAutorises));
            $processus_list = $procStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
    $yearsStmt = $pdo->query("SELECT DISTINCT YEAR(date_fin_prevue) AS year
                              FROM plan_amelioration_continu_smq
                              WHERE date_fin_prevue IS NOT NULL
                                AND date_fin_prevue != '0000-00-00'
                                AND YEAR(date_fin_prevue) > 0
                              ORDER BY year DESC");
    $years_list = $yearsStmt->fetchAll(PDO::FETCH_ASSOC);

    // S'assurer que l'année en cours figure dans la liste (filtre par défaut),
    // même si aucun plan n'a encore d'échéance cette année.
    $anneeCourante = (int)date('Y');
    $anneesPresentes = array_map(static fn($r) => (int)$r['year'], $years_list);
    if (!in_array($anneeCourante, $anneesPresentes, true)) {
        $years_list[] = ['year' => $anneeCourante];
        usort($years_list, static fn($a, $b) => (int)$b['year'] <=> (int)$a['year']);
    }

    $statuts = ['Ouvert','Terminé','Clôturé','Annulé','Suspendue'];

} catch (PDOException $e) {
    echo "<div class='alert alert-danger'>Erreur base de données : " . htmlspecialchars($e->getMessage()) . "</div>";
    exit;
}
?>

<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
</div>
</aside>

<!-- Content Wrapper -->
<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-sm-8">
                    <h1 style="color:#03224c;font-weight:bold">TABLEAU DE BORD - PLAN D'AMELIORATION</h1>
                    <p style="margin-top:6px">Période et indicateurs (basés sur <code>La date de fin prévue</code>)</p>
                </div>
                <div class="col-sm-4 text-right">
                    <a href="dashboard_plan_amelioration_pdf.php?<?php echo http_build_query($_GET); ?>" target="_blank" class="btn btn-danger">
                        <i class="fas fa-file-pdf"></i> Imprimer PDF
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Filtres -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-default">
                <div class="card-header" style="background-color:#03224c;color:white">
                    <h3 class="card-title">Filtres</h3>
                </div>
                <div class="card-body">
                    <form id="filterForm" method="GET" action="dashboard.php">
                        <div class="row">
                            <div class="col-md-3">
                                <label>Date début</label>
                                <input type="date" class="form-control" name="date_from" value="<?php echo htmlspecialchars($filter_from ?? ''); ?>">
                            </div>
                            <div class="col-md-3">
                                <label>Date fin</label>
                                <input type="date" class="form-control" name="date_to" value="<?php echo htmlspecialchars($filter_to ?? ''); ?>">
                            </div>
                            <div class="col-md-2">
                                <label>Année</label>
                                <select name="year" class="form-control select2-filter">
                                    <option value="">Toutes les années</option>
                                    <?php foreach ($years_list as $y): ?>
                                        <option value="<?php echo $y['year']; ?>" <?php echo ($filter_year == $y['year']) ? 'selected' : ''; ?>>
                                            <?php echo $y['year']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label>Processus</label>
                                <select name="process" class="form-control select2-filter">
                                    <option value="">Tous</option>
                                    <?php foreach ($processus_list as $proc): ?>
                                        <option value="<?php echo $proc['idprocessus']; ?>" <?php echo ($filter_process == $proc['idprocessus']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($proc['codeprocessus'] ?? ''); ?>: <?php echo htmlspecialchars($proc['nomprocessus'] ?? ''); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label>Statut</label>
                                <select name="statut" class="form-control select2-filter">
                                    <option value="">Tous</option>
                                    <?php foreach ($statuts as $s): ?>
                                        <option value="<?php echo $s; ?>" <?php echo ($filter_statut === $s) ? 'selected' : ''; ?>>
                                            <?php echo $s; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row mt-2">
                            <div class="col-md-8">
                                <input type="hidden" name="q" value="<?php echo htmlspecialchars($search_text ?? ''); ?>">
                                <small class="text-muted"><i class="fas fa-bolt mr-1"></i>Les filtres s'appliquent automatiquement.</small>
                            </div>
                            <div class="col-md-4 text-right">
                                <a href="dashboard.php" class="btn btn-secondary"><i class="fas fa-undo"></i> Réinitialiser</a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Styles améliorés -->
            <style>
                /* Animation pour les emojis */
                @keyframes bounce {
                    0%, 20%, 60%, 100% { transform: translateY(0); }
                    40% { transform: translateY(-10px); }
                    80% { transform: translateY(-5px); }
                }

                @keyframes pulse {
                    0% { transform: scale(1); }
                    50% { transform: scale(1.1); }
                    100% { transform: scale(1); }
                }

                @keyframes spin {
                    from { transform: rotate(0deg); }
                    to { transform: rotate(360deg); }
                }

                .emoji-animated {
                    font-size: 24px;
                    margin-left: 5px;
                    display: inline-block;
                }

                .emoji-bounce {
                    animation: bounce 2s infinite;
                }

                .emoji-pulse {
                    animation: pulse 1.5s infinite;
                }

                .emoji-spin {
                    animation: spin 2s linear infinite;
                }

                /* Couleurs conditionnelles pour les indicateurs */
                .stat-card.taux-reussite-100 { background: linear-gradient(135deg, #4CAF50, #45a049) !important; color: white; }
                .stat-card.taux-reussite-90 { background: linear-gradient(135deg, #8BC34A, #7CB342) !important; color: white; }
                .stat-card.taux-reussite-80 { background: linear-gradient(135deg, #CDDC39, #C0CA33) !important; color: #333; }
                .stat-card.taux-reussite-70 { background: linear-gradient(135deg, #FFEB3B, #FDD835) !important; color: #333; }
                .stat-card.taux-reussite-60 { background: linear-gradient(135deg, #FFC107, #FFA000) !important; color: #333; }
                .stat-card.taux-reussite-50 { background: linear-gradient(135deg, #FF9800, #F57C00) !important; color: white; }
                .stat-card.taux-reussite-40 { background: linear-gradient(135deg, #FF5722, #E64A19) !important; color: white; }
                .stat-card.taux-reussite-0 { background: linear-gradient(135deg, #f44336, #d32f2f) !important; color: white; }

                /* Style amélioré pour les cartes */
                .stat-card {
                    border-radius: 12px;
                    padding: 15px;
                    color: #333;
                    transition: all 0.3s ease;
                    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
                    position: relative;
                    overflow: hidden;
                    height: 120px;
                    display: flex;
                    flex-direction: column;
                    justify-content: center;
                    align-items: center;
                    text-align: center;
                }

                .stat-card::before {
                    content: '';
                    position: absolute;
                    top: 0;
                    left: -100%;
                    width: 100%;
                    height: 100%;
                    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
                    transition: left 0.5s;
                }

                .stat-card:hover::before {
                    left: 100%;
                }

                .stat-card:hover {
                    transform: translateY(-5px);
                    box-shadow: 0 8px 25px rgba(0,0,0,0.15);
                }

                .stat-title {
                    font-size: 13px;
                    font-weight: 600;
                    text-transform: uppercase;
                    color: NAVY;
                    margin-bottom: 5px;
                }

                .stat-value {
                    font-size: 24px;
                    font-weight: 700;
                    margin-bottom: 5px;
                }

                /* Style pour l'en-tête du tableau par source */
                .table-source-header {
                    background: linear-gradient(135deg, #03224c, #1a3a6c) !important;
                    color: white;
                }

                /* Style des cartes et tableaux */
                .card {
                    border: none;
                    border-radius: 10px;
                }
                .table-hover tbody tr:hover {
                    background-color: rgba(0, 0, 0, 0.03);
                }
                .font-weight-medium {
                    font-weight: 500 !important;
                }

                /* Styles pour la colonne retard */
                .retard-faible { background-color: #fff3cd !important; color: #856404; }
                .retard-moyen { background-color: #ffeaa7 !important; color: #856404; }
                .retard-eleve { background-color: #ffd8a8 !important; color: #856404; }
                .retard-critique { background-color: #ffb8b8 !important; color: #721c24; font-weight: bold; }
                .retard-delai { background-color: #d4edda !important; color: #155724; }

                /* Responsive */
                @media (max-width: 768px) {
                    .table-responsive {
                        border-radius: 10px;
                        overflow: hidden;
                    }
                    .stat-card {
                        height: 100px;
                        padding: 10px;
                    }
                    .stat-value {
                        font-size: 20px;
                    }
                }
            </style>

            <!-- Indicateurs avec taille proportionnelle -->
            <div class="row">
                <!-- Total Actions Planifiées -->
                <div class="col-md-2 col-sm-6 mb-3">
                    <div class="stat-card bg-light text-center">
                        <div class="stat-title">Actions planifiées</div>
                        <div class="stat-value">
                            <i class="fas fa-calendar-check text-primary"></i>
                            <?php echo number_format($total_planifiees); ?>
                        </div>
                        <small>Total des actions</small>
                    </div>
                </div>

                <!-- Total Actions Réalisées (Terminé + Clôturé) -->
                <div class="col-md-2 col-sm-6 mb-3">
                    <div class="stat-card bg-light text-center">
                        <div class="stat-title">Actions réalisées</div>
                        <div class="stat-value">
                            <i class="fas fa-check-circle text-success"></i>
                            <?php echo number_format($total_realisees); ?>
                        </div>
                        <small>Terminé + Clôturé</small>
                    </div>
                </div>

                <!-- Taux de réalisation (Terminé + Clôturé) / Planifiées -->
                <div class="col-md-2 col-sm-6 mb-3">
                    <?php
                    $taux_realisation_class = 'stat-card text-center taux-reussite-' . floor($taux_realisation / 10) * 10;
                    $emoji_realisation = '';
                    $emoji_animation = '';

                    if ($taux_realisation == 100) {
                        $emoji_realisation = '🎯';
                        $emoji_animation = 'emoji-spin';
                    } elseif ($taux_realisation >= 90) {
                        $emoji_realisation = '🚀';
                        $emoji_animation = 'emoji-bounce';
                    } elseif ($taux_realisation >= 80) {
                        $emoji_realisation = '😊';
                        $emoji_animation = 'emoji-pulse';
                    } elseif ($taux_realisation >= 60) {
                        $emoji_realisation = '🙂';
                        $emoji_animation = 'emoji-pulse';
                    } elseif ($taux_realisation >= 40) {
                        $emoji_realisation = '😐';
                        $emoji_animation = '';
                    } else {
                        $emoji_realisation = '😠';
                        $emoji_animation = 'emoji-pulse';
                    }
                    ?>
                    <div class="<?php echo $taux_realisation_class; ?>">
                        <div class="stat-title">Taux de réalisation</div>
                        <div class="stat-value">
                            <i class="fas fa-chart-line"></i>
                            <?php echo $taux_realisation; ?>%
                        </div>
                        <div class="emoji-animated <?php echo $emoji_animation; ?>">
                            <?php echo $emoji_realisation; ?>
                        </div>
                    </div>
                </div>

                <!-- Actions Clôturées -->
                <div class="col-md-2 col-sm-6 mb-3">
                    <?php
                    $cloture_emoji = '';
                    $cloture_animation = '';
                    $cloture_count = $total_cloturees;

                    if ($cloture_count == 0) {
                        $cloture_emoji = '🔒';
                    } elseif ($cloture_count < 5) {
                        $cloture_emoji = '🔓';
                        $cloture_animation = 'emoji-pulse';
                    } elseif ($cloture_count < 15) {
                        $cloture_emoji = '🔑';
                        $cloture_animation = 'emoji-bounce';
                    } else {
                        $cloture_emoji = '🏆';
                        $cloture_animation = 'emoji-spin';
                    }
                    ?>
                    <div class="stat-card text-center" style="background:linear-gradient(135deg, #e9f7ef, #d4edda)">
                        <div class="stat-title">Actions clôturées</div>
                        <div class="stat-value">
                            <i class="fas fa-lock text-success"></i>
                            <?php echo number_format($cloture_count); ?>
                        </div>
                        <div class="emoji-animated <?php echo $cloture_animation; ?>">
                            <?php echo $cloture_emoji; ?>
                        </div>
                    </div>
                </div>

                <!-- Taux de clôture (Clôturé / Réalisées) -->
                <div class="col-md-2 col-sm-6 mb-3">
                    <?php
                    $taux_cloture_class = 'stat-card text-center taux-reussite-' . floor($taux_cloture / 10) * 10;
                    $emoji_cloture = '';
                    $emoji_cloture_animation = '';

                    if ($taux_cloture == 100) {
                        $emoji_cloture = '⭐';
                        $emoji_cloture_animation = 'emoji-spin';
                    } elseif ($taux_cloture >= 80) {
                        $emoji_cloture = '✅';
                        $emoji_cloture_animation = 'emoji-bounce';
                    } elseif ($taux_cloture >= 60) {
                        $emoji_cloture = '📊';
                        $emoji_cloture_animation = 'emoji-pulse';
                    } elseif ($taux_cloture >= 40) {
                        $emoji_cloture = '📈';
                        $emoji_cloture_animation = '';
                    } else {
                        $emoji_cloture = '⏳';
                        $emoji_cloture_animation = 'emoji-pulse';
                    }
                    ?>
                    <div class="<?php echo $taux_cloture_class; ?>">
                        <div class="stat-title">Taux de clôture</div>
                        <div class="stat-value">
                            <i class="fas fa-percent"></i>
                            <?php echo $taux_cloture; ?>%
                        </div>
                        <div class="emoji-animated <?php echo $emoji_cloture_animation; ?>">
                            <?php echo $emoji_cloture; ?>
                        </div>
                    </div>
                </div>

                <!-- % Retard -->
                <div class="col-md-2 col-sm-6 mb-3">
                    <?php
                    $retard_emoji = '';
                    $retard_animation = '';

                    if ($pourcentage_retard == 0) {
                        $retard_emoji = '⏰';
                        $retard_animation = '';
                    } elseif ($pourcentage_retard < 10) {
                        $retard_emoji = '⚠️';
                        $retard_animation = 'emoji-pulse';
                    } elseif ($pourcentage_retard < 20) {
                        $retard_emoji = '🚨';
                        $retard_animation = 'emoji-bounce';
                    } else {
                        $retard_emoji = '🔥';
                        $retard_animation = 'emoji-spin';
                    }
                    ?>
                    <div class="stat-card text-center" style="background:linear-gradient(135deg, #fdecea, #f8d7da)">
                        <div class="stat-title">% Actions en retard</div>
                        <div class="stat-value">
                            <i class="fas fa-exclamation-triangle text-danger"></i>
                            <?php echo $pourcentage_retard; ?>%
                        </div>
                        <div class="emoji-animated <?php echo $retard_animation; ?>">
                            <?php echo $retard_emoji; ?>
                        </div>
                        <small><?php echo number_format($total_retard); ?> actions</small>
                    </div>
                    <?php if ($total_retard > 0): ?>
                    <div class="text-center mt-2">
                        <button type="button" class="btn btn-sm btn-danger" data-toggle="modal" data-target="#modalRetard"
                                style="border-radius:20px;font-size:11px;font-weight:600;">
                            <i class="fas fa-list mr-1"></i> Voir la liste
                        </button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tableau par source -->
            <div class="row mt-3">
                <div class="col-md-12">
                    <div class="card shadow-sm">
                        <div class="card-header table-source-header d-flex justify-content-between align-items-center">
                            <h3 class="card-title mb-0">
                                <i class="fas fa-table mr-2"></i>
                                Mise en œuvre du plan d'amélioration par Source
                            </h3>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover table-striped mb-0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th class="align-middle text-dark" style="min-width: 150px;">Source</th>
                                            <th class="align-middle text-center text-dark" style="min-width: 100px;">
                                                <i class="fas fa-calendar-alt mr-1"></i> Planifiées
                                            </th>
                                            <th class="align-middle text-center text-dark" style="min-width: 100px;">
                                                <i class="fas fa-check-circle text-success mr-1"></i> Terminées
                                            </th>
                                            <th class="align-middle text-center text-dark" style="min-width: 100px;">
                                                <i class="fas fa-exclamation-triangle text-danger mr-1"></i> En retard
                                            </th>
                                            <th class="align-middle text-center text-dark" style="min-width: 100px;">
                                                <i class="fas fa-lock text-primary mr-1"></i> Clôturées
                                            </th>
                                            <th class="align-middle text-center text-dark" style="min-width: 130px;">
                                                <i class="fas fa-clock text-info mr-1"></i> Clôturées dans les délais
                                            </th>
                                            <th class="align-middle text-center text-dark" style="min-width: 100px;">
                                                <i class="fas fa-ban text-warning mr-1"></i> Annulées
                                            </th>
                                            <th class="align-middle text-center text-dark" style="min-width: 120px;">
                                                <i class="fas fa-chart-line text-purple mr-1"></i> Taux réalisation
                                            </th>
                                            <th class="align-middle text-center text-dark" style="min-width: 100px;">
                                                <i class="fas fa-percent text-secondary mr-1"></i> Taux clôture
                                            </th>
                                            <th class="align-middle text-center text-dark" style="min-width: 130px;">
                                                <i class="fas fa-balance-scale text-teal mr-1"></i> Taux respect délais
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($by_source)): ?>
                                            <?php
                                            $totals = [
                                                'actions_planifiees' => 0,
                                                'actions_terminees' => 0,
                                                'actions_retard' => 0,
                                                'actions_cloturees' => 0,
                                                'cloturees_dans_delais' => 0,
                                                'actions_annulees' => 0,
                                                'taux_realisation' => 0,
                                                'taux_cloture' => 0,
                                                'taux_respect_delais' => 0
                                            ];
                                            ?>
                                            <?php foreach ($by_source as $row): ?>
                                                <tr>
                                                    <td class="align-middle font-weight-medium">
                                                        <?php echo htmlspecialchars($row['source_action'] ?? ''); ?>
                                                    </td>
                                                    <td class="align-middle text-center font-weight-medium">
                                                        <?php echo (int)$row['actions_planifiees']; ?>
                                                    </td>
                                                    <td class="align-middle text-center font-weight-medium text-success">
                                                        <?php echo (int)$row['actions_terminees']; ?>
                                                    </td>
                                                    <td class="align-middle text-center font-weight-medium text-danger">
                                                        <?php echo (int)$row['actions_retard']; ?>
                                                    </td>
                                                    <td class="align-middle text-center font-weight-medium text-primary">
                                                        <?php echo (int)$row['actions_cloturees']; ?>
                                                    </td>
                                                    <td class="align-middle text-center font-weight-medium text-info">
                                                        <?php echo (int)$row['cloturees_dans_delais']; ?>
                                                    </td>
                                                    <td class="align-middle text-center font-weight-medium text-warning">
                                                        <?php echo (int)$row['actions_annulees']; ?>
                                                    </td>
                                                    <td class="align-middle text-center">
                                                        <div class="d-flex align-items-center justify-content-center">
                                                            <div class="progress flex-grow-1 mr-2" style="height: 10px;">
                                                                <div class="progress-bar bg-purple"
                                                                     role="progressbar"
                                                                     style="width: <?php echo (int)$row['taux_realisation']; ?>%"
                                                                     aria-valuenow="<?php echo (int)$row['taux_realisation']; ?>"
                                                                     aria-valuemin="0"
                                                                     aria-valuemax="100"></div>
                                                            </div>
                                                            <small class="font-weight-bold"><?php echo (int)$row['taux_realisation']; ?>%</small>
                                                        </div>
                                                    </td>
                                                    <td class="align-middle text-center font-weight-medium">
                                                        <?php echo (int)$row['taux_cloture']; ?>%
                                                    </td>
                                                    <td class="align-middle text-center">
                                                        <div class="d-flex align-items-center justify-content-center">
                                                            <div class="progress flex-grow-1 mr-2" style="height: 10px;">
                                                                <div class="progress-bar bg-teal"
                                                                     role="progressbar"
                                                                     style="width: <?php echo (int)$row['taux_respect_delais']; ?>%"
                                                                     aria-valuenow="<?php echo (int)$row['taux_respect_delais']; ?>"
                                                                     aria-valuemin="0"
                                                                     aria-valuemax="100"></div>
                                                            </div>
                                                            <small class="font-weight-bold"><?php echo (int)$row['taux_respect_delais']; ?>%</small>
                                                        </div>
                                                    </td>
                                                </tr>
                                                <?php
                                                $totals['actions_planifiees'] += $row['actions_planifiees'];
                                                $totals['actions_terminees'] += $row['actions_terminees'];
                                                $totals['actions_retard'] += $row['actions_retard'];
                                                $totals['actions_cloturees'] += $row['actions_cloturees'];
                                                $totals['cloturees_dans_delais'] += $row['cloturees_dans_delais'];
                                                $totals['actions_annulees'] += $row['actions_annulees'];
                                                ?>
                                            <?php endforeach; ?>
                                            <tr class="bg-light font-weight-bold">
                                                <td class="align-middle">TOTAL</td>
                                                <td class="align-middle text-center"><?php echo $totals['actions_planifiees']; ?></td>
                                                <td class="align-middle text-center text-success"><?php echo $totals['actions_terminees']; ?></td>
                                                <td class="align-middle text-center text-danger"><?php echo $totals['actions_retard']; ?></td>
                                                <td class="align-middle text-center text-primary"><?php echo $totals['actions_cloturees']; ?></td>
                                                <td class="align-middle text-center text-info"><?php echo $totals['cloturees_dans_delais']; ?></td>
                                                <td class="align-middle text-center text-warning"><?php echo $totals['actions_annulees']; ?></td>
                                                <td class="align-middle text-center">
                                                    <div class="d-flex align-items-center justify-content-center">
                                                        <div class="progress flex-grow-1 mr-2" style="height: 10px;">
                                                            <div class="progress-bar bg-purple"
                                                                 role="progressbar"
                                                                 style="width: <?php echo $totals['actions_planifiees'] > 0 ? round(($totals['actions_terminees'] / $totals['actions_planifiees']) * 100) : 0; ?>%"
                                                                 aria-valuenow="<?php echo $totals['actions_planifiees'] > 0 ? round(($totals['actions_terminees'] / $totals['actions_planifiees']) * 100) : 0; ?>"
                                                                 aria-valuemin="0"
                                                                 aria-valuemax="100"></div>
                                                        </div>
                                                        <small class="font-weight-bold">
                                                            <?php echo $totals['actions_planifiees'] > 0 ? round(($totals['actions_terminees'] / $totals['actions_planifiees']) * 100) : 0; ?>%
                                                        </small>
                                                    </div>
                                                </td>
                                                <td class="align-middle text-center font-weight-bold">
                                                    <?php echo $totals['actions_terminees'] > 0 ? round(($totals['actions_cloturees'] / $totals['actions_terminees']) * 100) : 0; ?>%
                                                </td>
                                                <td class="align-middle text-center">
                                                    <div class="d-flex align-items-center justify-content-center">
                                                        <div class="progress flex-grow-1 mr-2" style="height: 10px;">
                                                            <div class="progress-bar bg-teal"
                                                                 role="progressbar"
                                                                 style="width: <?php echo $totals['actions_cloturees'] > 0 ? round(($totals['cloturees_dans_delais'] / $totals['actions_cloturees']) * 100) : 0; ?>%"
                                                                 aria-valuenow="<?php echo $totals['actions_cloturees'] > 0 ? round(($totals['cloturees_dans_delais'] / $totals['actions_cloturees']) * 100) : 0; ?>"
                                                                 aria-valuemin="0"
                                                                 aria-valuemax="100"></div>
                                                        </div>
                                                        <small class="font-weight-bold">
                                                            <?php echo $totals['actions_cloturees'] > 0 ? round(($totals['cloturees_dans_delais'] / $totals['actions_cloturees']) * 100) : 0; ?>%
                                                        </small>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="10" class="text-center text-muted py-4">
                                                    <i class="fas fa-info-circle mr-2"></i>
                                                    Aucune donnée disponible
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Graphiques existants -->
            <div class="row mt-3">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header" style="background:#03224c;color:white">
                            <h3 class="card-title">Mise en œuvre par Source (Histogramme)</h3>
                        </div>
                        <div class="card-body">
                            <canvas id="chartBySource" style="height:300px;"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header" style="background:#03224c;color:white">
                            <h3 class="card-title">Taux de mise en œuvre par processus</h3>
                        </div>
                        <div class="card-body">
                            <canvas id="chartByProcess" style="height:300px;"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- NOUVEAUX GRAPHIQUES AVANT LA LISTE DES ACTIONS -->
            <div class="row mt-3">
                <!-- Évolution Mensuelle -->
                <div class="col-md-4">
                    <div class="card shadow-sm">
                        <div class="card-header table-source-header">
                            <h3 class="card-title mb-0">
                                <i class="fas fa-chart-line mr-2"></i>
                                Évolution Mensuelle du PAC
                            </h3>
                        </div>
                        <div class="card-body">
                            <canvas id="chartEvolutionMensuelle" style="height:250px;"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Répartition par Statut (AMÉLIORÉ) -->
                <div class="col-md-4">
                    <div class="card shadow-sm">
                        <div class="card-header table-source-header">
                            <h3 class="card-title mb-0">
                                <i class="fas fa-chart-pie mr-2"></i>
                                Répartition par Statut
                            </h3>
                        </div>
                        <div class="card-body position-relative">
                            <canvas id="chartRepartitionStatut" style="height:250px;"></canvas>
                            <!-- Affichage du total au centre -->
                            <div id="statutTotalCenter" class="position-absolute" style="top:50%;left:50%;transform:translate(-50%,-50%);text-align:center;pointer-events:none;font-family:'Candara',Arial,sans-serif;">
                                <div class="font-weight-bold" style="font-size:18px;color:#03224c;"><?php echo $total_planifiees; ?></div>
                                <div style="font-size:12px;color:#666;">Total Actions</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Répartition par Nature -->
                <div class="col-md-4">
                    <div class="card shadow-sm">
                        <div class="card-header table-source-header">
                            <h3 class="card-title mb-0">
                                <i class="fas fa-chart-bar mr-2"></i>
                                Répartition par Nature
                            </h3>
                        </div>
                        <div class="card-body">
                            <canvas id="chartRepartitionNature" style="height:250px;"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Liste détaillée -->
            <div class="card mt-3">
                <div class="card-header" style="background:#03224c;color:white">
                    <h3 class="card-title">Liste des actions</h3>
                    <div class="card-tools">
                        <small class="text-white">Total : <?php echo $totalRecords; ?> enregistrements</small>
                    </div>
                </div>
                <div class="card-body table-responsive p-0">
                    <table class="table table-sm table-striped table-hover">
                        <thead style="background:#f8f8f8">
                            <tr>
                                <th>Réf du constat</th>
                                <th>Source</th>
                                <th>Processus</th>
                                <th>Description</th>
                                <th>Date fin prévue</th>
                                <th>Statut</th>
                                <th>Jours délai</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($list_actions)): ?>
                                <tr><td colspan="8" class="text-center text-muted">Aucune action trouvée.</td></tr>
                            <?php else: ?>
                                <?php foreach ($list_actions as $r): ?>
                                    <?php
                                    // Déterminer si le bouton modifier doit être affiché
                                    $showModifyButton = false;
                                    if ($isAdminOrServ8 && ($r['statut'] ?? '') !== 'Clôturé') {
                                        $derniere_date = $r['derniere_date'] ?? $r['date_fin_prevue'] ?? null;
                                        if ($derniere_date && $derniere_date != '0000-00-00') {
                                            $today = date('Y-m-d');
                                            if ($derniere_date >= $today) {
                                                $showModifyButton = true;
                                            }
                                        } else {
                                            $showModifyButton = true;
                                        }
                                    }

                                    // Style pour la colonne retard
                                    $delai = isset($r['delai_retard']) ? (int)$r['delai_retard'] : 0;
                                    $retard_class = '';
                                    $retard_text = '';

                                    $statut = $r['statut'] ?? '';
                                    if ($statut == 'Clôturé' || $statut == 'Terminé' || $statut == 'Annulé') {
                                        $retard_class = 'retard-delai';
                                        $retard_text = 'Terminé';
                                    } elseif ($delai > 0) {
                                        if ($delai <= 7) {
                                            $retard_class = 'retard-faible';
                                            $retard_text = $delai . ' j';
                                        } elseif ($delai <= 30) {
                                            $retard_class = 'retard-moyen';
                                            $retard_text = $delai . ' j';
                                        } elseif ($delai <= 90) {
                                            $retard_class = 'retard-eleve';
                                            $retard_text = $delai . ' j';
                                        } else {
                                            $retard_class = 'retard-critique';
                                            $retard_text = $delai . ' j ⚠️';
                                        }
                                    } else {
                                        $retard_text = 'Dans les temps';
                                    }

                                    // Formatage de la date - ne pas afficher 0000-00-00
                                    $date_fin_prevue = $r['date_fin_prevue'] ?? '';
                                    $date_fin_prevue_display = ($date_fin_prevue == '0000-00-00' || empty($date_fin_prevue)) ? '' : $date_fin_prevue;
                                    ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars(($r['code_source'] ?? '') . ($r['idpac'] ?? '')); ?></td>
                                        <td><?php echo htmlspecialchars($r['source'] ?? ''); ?></td>
                                        <td>
                                            <?php if (!empty($r['idprocessus']) && !empty($r['nomprocessus'])): ?>
                                                <small class="text-muted d-block" style="font-size:11px;">
                                                    <i class="fas fa-project-diagram text-primary mr-1" style="font-size:10px;"></i>
                                                    <?php echo htmlspecialchars($r['codeprocessus'] ?? ''); ?>
                                                </small>
                                                <?php echo htmlspecialchars(mb_strimwidth($r['nomprocessus'], 0, 35, '…')); ?>
                                            <?php elseif (!empty($r['codeserv_direct'])): ?>
                                                <small class="text-muted d-block" style="font-size:11px;">
                                                    <i class="fas fa-building text-warning mr-1" style="font-size:10px;"></i>
                                                    Service direct
                                                </small>
                                                <?php
                                                echo htmlspecialchars(
                                                    !empty($r['abrevserv_direct'])
                                                    ? $r['abrevserv_direct'].' - '.mb_strimwidth($r['libserv_direct'], 0, 25, '…')
                                                    : 'Service #'.$r['codeserv_direct']
                                                );
                                                ?>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="max-width:300px"><?php echo htmlspecialchars(mb_strimwidth($r['description_constat'] ?? '', 0, 120, "...")); ?></td>
                                        <td><?php echo htmlspecialchars($date_fin_prevue_display); ?></td>
                                        <td>
                                            <?php
                                                $st = $statut;
                                                $labelClass = 'badge badge-secondary';
                                                if ($st == 'Terminé') $labelClass = 'badge badge-success';
                                                if ($st == 'Clôturé') $labelClass = 'badge badge-primary';
                                                if ($st == 'Annulé') $labelClass = 'badge badge-dark';
                                                if ($st == 'Suspendue') $labelClass = 'badge badge-warning';
                                                if ($st == 'Ouvert') $labelClass = 'badge badge-info';
                                            ?>
                                            <span class="<?php echo $labelClass; ?>"><?php echo htmlspecialchars($st); ?></span>
                                        </td>
                                        <td class="<?php echo $retard_class; ?> text-center font-weight-bold">
                                            <?php echo $retard_text; ?>
                                        </td>
                                        <td>
                                            <a href="print_plan_amelioration.php?idpac=<?php echo urlencode($r['idpac'] ?? ''); ?>" class="btn btn-sm btn-outline-primary">Voir</a>
                                            <?php if ($showModifyButton): ?>
                                                <a href="edit_plan_amelioration.php?idpac=<?php echo urlencode($r['idpac'] ?? ''); ?>" class="btn btn-sm btn-warning">Modifier</a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <!-- Pagination -->
                <div class="card-footer">
                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Page navigation">
                            <ul class="pagination justify-content-center m-0">
                                <?php if ($page > 1): ?>
                                    <li class="page-item"><a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">&laquo; Précédent</a></li>
                                <?php endif; ?>
                                <?php
                                    $startPage = max(1, $page - 2);
                                    $endPage = min($totalPages, $page + 2);
                                    for ($i = $startPage; $i <= $endPage; $i++): ?>
                                        <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>"><?php echo $i; ?></a>
                                        </li>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item"><a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">Suivant &raquo;</a></li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Modale : liste des actions en retard -->
<div class="modal fade" id="modalRetard" tabindex="-1" role="dialog" aria-labelledby="modalRetardLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background:#dc3545;color:#fff;">
                <h5 class="modal-title" id="modalRetardLabel">
                    <i class="fas fa-exclamation-triangle mr-2"></i>Actions en retard (<?php echo count($retard_list); ?>)
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fermer" style="color:#fff;opacity:1;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <?php if (empty($retard_list)): ?>
                    <div class="alert alert-success text-center mb-0">
                        <i class="fas fa-check-circle mr-2"></i>Aucune action en retard pour les filtres en cours.
                    </div>
                <?php else: ?>
                    <div class="table-responsive" style="max-height:60vh;overflow:auto;">
                        <table class="table table-sm table-bordered table-hover mb-0">
                            <thead>
                                <tr style="position:sticky;top:0;z-index:2;background:#03224c;color:#fff;">
                                    <th>Réf</th>
                                    <th>Processus</th>
                                    <th>Description</th>
                                    <th>Responsable</th>
                                    <th class="text-center">Échéance</th>
                                    <th class="text-center">Retard</th>
                                    <th>Statut</th>
                                    <th class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($retard_list as $r):
                                    $ref = strtoupper(($r['code_source'] ?? '') . str_pad((string)($r['idpac'] ?? ''), 4, '0', STR_PAD_LEFT));
                                    $jr  = (int)($r['jours_retard'] ?? 0);
                                    $ech = (!empty($r['derniere_date']) && $r['derniere_date'] != '0000-00-00')
                                        ? date('d/m/Y', strtotime($r['derniere_date'])) : '-';
                                ?>
                                <tr>
                                    <td><strong class="text-primary"><?php echo htmlspecialchars($ref); ?></strong></td>
                                    <td>
                                        <small class="text-muted d-block"><?php echo htmlspecialchars($r['codeprocessus'] ?? ''); ?></small>
                                        <?php echo htmlspecialchars(mb_strimwidth($r['nomprocessus'] ?? '', 0, 30, '…')); ?>
                                    </td>
                                    <td style="max-width:280px;"><?php echo htmlspecialchars(mb_strimwidth($r['description_constat'] ?? '', 0, 120, '…')); ?></td>
                                    <td><?php echo htmlspecialchars($r['responsable'] ?? '-'); ?></td>
                                    <td class="text-center"><?php echo $ech; ?></td>
                                    <td class="text-center"><span class="badge badge-danger">+<?php echo $jr; ?> j</span></td>
                                    <td><?php echo htmlspecialchars($r['statut'] ?? ''); ?></td>
                                    <td class="text-center">
                                        <a href="print_plan_amelioration.php?idpac=<?php echo urlencode((string)($r['idpac'] ?? '')); ?>"
                                           target="_blank" class="btn btn-sm btn-outline-primary">Voir</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <small class="text-muted d-block mt-2">
                        <i class="fas fa-info-circle mr-1"></i>Classées de la plus en retard à la moins en retard. Limitées aux 1000 premières.
                    </small>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
            </div>
        </div>
    </div>
</div>

<?php include("pied.php"); ?>

<!-- Scripts -->
<script src="plugins/jquery/jquery.min.js"></script>
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.0.0"></script>
<!-- Select2 pour les filtres -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<style>
    .select2-container { width: 100% !important; }
    .select2-container .select2-selection--single { height: 38px; border: 1px solid #ced4da; }
    .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 38px; }
    .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px; }
</style>
<script>
    $(function() {
        // Select2 sur les listes déroulantes des filtres
        $('.select2-filter').select2({ width: '100%' });
        // Recherche dynamique : soumission automatique à chaque changement, sans bouton
        $('#filterForm').on('change', '.select2-filter, input[name="date_from"], input[name="date_to"]', function() {
            document.getElementById('filterForm').submit();
        });
    });
</script>
<script>
    // Graphique par source (histogramme empilé)
    const sources = <?php echo json_encode(array_column($by_source, 'source_action')); ?>;
    const planifiees = <?php echo json_encode(array_column($by_source, 'actions_planifiees')); ?>;
    const terminees = <?php echo json_encode(array_column($by_source, 'actions_terminees')); ?>;
    const retards = <?php echo json_encode(array_column($by_source, 'actions_retard')); ?>;
    const ctxSource = document.getElementById('chartBySource').getContext('2d');
    new Chart(ctxSource, {
        type: 'bar',
        data: {
            labels: sources,
            datasets: [
                { label: 'Actions planifiées', data: planifiees, backgroundColor: '#36a2eb', stack: 'stack0' },
                { label: 'Actions terminées', data: terminees, backgroundColor: '#4bc0c0', stack: 'stack0' },
                { label: 'Actions en retard', data: retards, backgroundColor: '#ff6384', stack: 'stack0' }
            ]
        },
        options: {
            scales: { y: { beginAtZero: true } },
            plugins: { legend: { position: 'bottom' } },
            responsive: true
        }
    });

    // Graphique par processus (avec codeprocessus:nomprocessus)
    const processLabels = <?php echo json_encode(array_column($by_process, 'processus_label')); ?>;
    const processValues = <?php echo json_encode(array_column($by_process, 'taux_realisation')); ?>;
    const processTotalActions = <?php echo json_encode(array_column($by_process, 'total_actions')); ?>;
    const ctxProcess = document.getElementById('chartByProcess').getContext('2d');
    new Chart(ctxProcess, {
        type: 'bar',
        data: {
            labels: processLabels,
            datasets: [{
                label: 'Taux réalisation (%)',
                data: processValues,
                backgroundColor: '#36a2eb',
                borderWidth: 1
            }]
        },
        options: {
            indexAxis: 'y',
            scales: { x: { beginAtZero: true, max: 100 } },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        afterLabel: function(context) {
                            const idx = context.dataIndex;
                            return 'Total actions: ' + (processTotalActions[idx] ?? 0);
                        }
                    }
                },
                datalabels: {
                    anchor: 'end',
                    align: 'end',
                    formatter: function(value) {
                        return value + '%';
                    }
                }
            },
            responsive: true
        },
        plugins: [ChartDataLabels]
    });

    // Graphique Évolution Mensuelle avec mois en français
    const evolutionMois = <?php echo json_encode(array_column($evolution_data, 'mois_fr')); ?>;
    const evolutionTotal = <?php echo json_encode(array_column($evolution_data, 'total_actions')); ?>;
    const evolutionTerminees = <?php echo json_encode(array_column($evolution_data, 'actions_terminees')); ?>;
    const ctxEvolution = document.getElementById('chartEvolutionMensuelle').getContext('2d');
    new Chart(ctxEvolution, {
        type: 'line',
        data: {
            labels: evolutionMois,
            datasets: [
                {
                    label: 'Actions totales',
                    data: evolutionTotal,
                    borderColor: '#36a2eb',
                    backgroundColor: 'rgba(54, 162, 235, 0.2)',
                    tension: 0.4,
                    fill: true,
                    borderWidth: 2
                },
                {
                    label: 'Actions terminées',
                    data: evolutionTerminees,
                    borderColor: '#4bc0c0',
                    backgroundColor: 'rgba(75, 192, 192, 0.2)',
                    tension: 0.4,
                    fill: true,
                    borderWidth: 2
                }
            ]
        },
        options: {
            scales: {
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: 'Nombre d\'actions'
                    }
                },
                x: {
                    title: {
                        display: true,
                        text: 'Mois'
                    }
                }
            },
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        font: {
                            size: 11
                        }
                    }
                },
                tooltip: {
                    mode: 'index',
                    intersect: false
                }
            },
            responsive: true,
            maintainAspectRatio: false
        }
    });

    // Graphique Répartition par Statut (AMÉLIORÉ avec couleurs spécifiques)
    const statutLabels = <?php echo json_encode(array_column($statut_data, 'statut')); ?>;
    const statutValues = <?php echo json_encode(array_column($statut_data, 'nombre')); ?>;
    const statutPourcentages = <?php echo json_encode(array_column($statut_data, 'pourcentage')); ?>;

    // Définition des couleurs spécifiques selon les demandes
    const statutColors = statutLabels.map(label => {
        switch(label) {
            case 'Ouvert': return '#FF9800'; // Orange
            case 'Clôturé': return '#03224c'; // Bleu ANAC Gabon
            case 'Terminé': return '#4CAF50'; // Vert
            case 'Annulé': return '#F44336'; // Rouge
            case 'Suspendue': return '#FFC107'; // Jaune
            default: return '#9E9E9E'; // Gris par défaut
        }
    });

    const ctxStatut = document.getElementById('chartRepartitionStatut').getContext('2d');
    new Chart(ctxStatut, {
        type: 'doughnut',
        data: {
            labels: statutLabels,
            datasets: [{
                data: statutValues,
                backgroundColor: statutColors,
                borderColor: '#FFFFFF',
                borderWidth: 2,
                hoverOffset: 15
            }]
        },
        options: {
            cutout: '60%', // Taille du trou au centre pour afficher le total
            plugins: {
                legend: {
                    position: 'right',
                    labels: {
                        font: {
                            size: 10,
                            family: "'Candara', Arial, sans-serif"
                        },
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
                            const index = context.dataIndex;
                            const percentage = statutPourcentages[index] || 0;
                            return `${label}: ${value} actions (${percentage}%)`;
                        }
                    }
                },
                datalabels: {
                    formatter: (value, ctx) => {
                        const index = ctx.dataIndex;
                        const percentage = statutPourcentages[index] || 0;
                        return `${percentage}%\n${value}`;
                    },
                    color: '#fff',
                    font: {
                        weight: 'bold',
                        size: 10,
                        family: "'Candara', Arial, sans-serif"
                    },
                    textAlign: 'center',
                    display: function(context) {
                        return context.dataset.data[context.dataIndex] > 0;
                    }
                }
            },
            responsive: true,
            maintainAspectRatio: false
        },
        plugins: [ChartDataLabels]
    });

    // Graphique Répartition par Nature (3D)
    const natureLabels = <?php echo json_encode(array_column($nature_data, 'nature_constat')); ?>;
    const natureValues = <?php echo json_encode(array_column($nature_data, 'nombre')); ?>;
    const naturePourcentages = <?php echo json_encode(array_column($nature_data, 'pourcentage')); ?>;
    const ctxNature = document.getElementById('chartRepartitionNature').getContext('2d');
    new Chart(ctxNature, {
        type: 'bar',
        data: {
            labels: natureLabels,
            datasets: [{
                label: 'Nombre d\'actions',
                data: natureValues,
                backgroundColor: [
                    'rgba(255, 99, 132, 0.7)',
                    'rgba(54, 162, 235, 0.7)',
                    'rgba(255, 206, 86, 0.7)',
                    'rgba(75, 192, 192, 0.7)',
                    'rgba(153, 102, 255, 0.7)',
                    'rgba(255, 159, 64, 0.7)'
                ],
                borderColor: [
                    'rgba(255, 99, 132, 1)',
                    'rgba(54, 162, 235, 1)',
                    'rgba(255, 206, 86, 1)',
                    'rgba(75, 192, 192, 1)',
                    'rgba(153, 102, 255, 1)',
                    'rgba(255, 159, 64, 1)'
                ],
                borderWidth: 1
            }]
        },
        options: {
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            const label = context.dataset.label || '';
                            const value = context.raw || 0;
                            const index = context.dataIndex;
                            const percentage = naturePourcentages[index] || 0;
                            return `${label}: ${value} (${percentage}%)`;
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: 'Nombre d\'actions'
                    },
                    ticks: {
                        stepSize: 1
                    }
                },
                x: {
                    title: {
                        display: true,
                        text: 'Nature du constat'
                    }
                }
            },
            responsive: true,
            maintainAspectRatio: false
        }
    });

    // Animation au survol des cartes
    document.addEventListener('DOMContentLoaded', function() {
        const statCards = document.querySelectorAll('.stat-card');

        statCards.forEach(card => {
            card.addEventListener('mouseenter', function() {
                const emoji = this.querySelector('.emoji-animated');
                if (emoji) {
                    emoji.style.animationPlayState = 'running';
                }
            });

            card.addEventListener('mouseleave', function() {
                const emoji = this.querySelector('.emoji-animated');
                if (emoji) {
                    emoji.style.animationPlayState = 'paused';
                }
            });
        });

        // Animation aléatoire des emojis
        setInterval(() => {
            const animatedEmojis = document.querySelectorAll('.emoji-animated');
            animatedEmojis.forEach(emoji => {
                if (Math.random() > 0.7) { // 30% de chance de déclencher
                    emoji.style.animation = 'none';
                    setTimeout(() => {
                        emoji.style.animation = '';
                    }, 10);
                }
            });
        }, 3000);
    });
</script>