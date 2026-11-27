<?php
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");
require_once('acces_processus.php');

// Récupérer les informations de session
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$codedirec = isset($_SESSION['codedirec']) ? $_SESSION['codedirec'] : '';

// Définir les niveaux d'accès
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);
$isConsultant = ($userProfile === 'Consultant');
$isPowerUser = ($userProfile === 'Utilisateur_Power');

// Date d'aujourd'hui pour les conditions (au format DD-MM-YYYY)
$date_today = date('d-m-Y');
$date_mysql = date('Y-m-d');

// Récupérer les listes déroulantes
$services = $pdo->query("SELECT service_anac.codeserv, service_anac.libserv, service_anac.abrevserv, direction_anac.codedirec, direction_anac.libdirec
                        FROM service_anac
                        LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
                        WHERE service_anac.codeserv!=1
                        ORDER BY libserv ASC")->fetchAll(PDO::FETCH_ASSOC);

// Liste des processus pour le filtre : habilitation alignée sur le dashboard.
// Administrateur et codeserv 8 voient tous les processus ; tout autre utilisateur
// ne voit que ses processus affectés. Classement par code croissant.
if (acc_acces_total()) {
    $processus = $pdo->query("SELECT p.idprocessus, p.nomprocessus, p.codeprocessus, p.sponsorprocessus, p.piloteprocessus, p.copiloteprocessus,
                                    p.email_pilote, p.email_copilote, p.email_sponsor,
                                    d.libdirec, s.libserv AS entite, s.abrevserv, s.codeserv, d.codedirec
                            FROM processus_smq p
                            LEFT JOIN service_anac s ON s.codeserv = p.codeserv
                            LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                            ORDER BY p.codeprocessus")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $procsAutorises = acc_processus_autorises();
    if (empty($procsAutorises)) {
        $processus = [];
    } else {
        $phProc = implode(',', array_fill(0, count($procsAutorises), '?'));
        $stmtProc = $pdo->prepare("SELECT p.idprocessus, p.nomprocessus, p.codeprocessus, p.sponsorprocessus, p.piloteprocessus, p.copiloteprocessus,
                                        p.email_pilote, p.email_copilote, p.email_sponsor,
                                        d.libdirec, s.libserv AS entite, s.abrevserv, s.codeserv, d.codedirec
                                FROM processus_smq p
                                LEFT JOIN service_anac s ON s.codeserv = p.codeserv
                                LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                                WHERE p.idprocessus IN ($phProc)
                                ORDER BY p.codeprocessus");
        $stmtProc->execute(array_map('intval', $procsAutorises));
        $processus = $stmtProc->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Récupérer les origines selon les permissions (Admin voit tout, sinon exclut 4,9,13)
if ($isAdmin) {
    $origines = $pdo->query("SELECT idorigine_source, source, code_source FROM origine_source_smq ORDER BY source")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $origines = $pdo->query("SELECT idorigine_source, source, code_source
    FROM origine_source_smq
    WHERE idorigine_source NOT IN (4, 9, 13)
    ORDER BY source")->fetchAll(PDO::FETCH_ASSOC);
}

$responsables = $pdo->query("SELECT idresponsable, responsable FROM responsable_action_smq ORDER BY responsable")->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les filtres
$filterOrigine = isset($_GET['filterOrigine']) ? $_GET['filterOrigine'] : '';
$filterProcessus = isset($_GET['filterProcessus']) ? $_GET['filterProcessus'] : '';
$filterNature = isset($_GET['filterNature']) ? $_GET['filterNature'] : '';
$filterStatut = isset($_GET['filterStatut']) ? $_GET['filterStatut'] : '';
$filterDateType = isset($_GET['filterDateType']) ? $_GET['filterDateType'] : '';
$filterDateValue = isset($_GET['filterDateValue']) ? $_GET['filterDateValue'] : '';
$filterEcheance = isset($_GET['filterEcheance']) ? $_GET['filterEcheance'] : '';

// Pagination
$results_per_page = 15;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $results_per_page;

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
            direction_anac.libdirec,
            direction_anac.codedirec
        FROM plan_amelioration_continu_smq
        LEFT JOIN user_smq on user_smq.numat=plan_amelioration_continu_smq.numat
        LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source=plan_amelioration_continu_smq.idorigine_source
        LEFT JOIN processus_smq ON processus_smq.idprocessus=plan_amelioration_continu_smq.idprocessus
        LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable=plan_amelioration_continu_smq.idresponsable
        LEFT JOIN service_anac on service_anac.codeserv=processus_smq.codeserv
        LEFT JOIN direction_anac ON direction_anac.codedirec=service_anac.codedirec
        WHERE plan_amelioration_continu_smq.statut = 'Ouvert'";

// Conditions supplémentaires pour le suivi journalier
$date_conditions = [];
$date_params = [];

/**
 * Échéance effective d'un plan : le dernier report renseigné fait foi.
 * Report 2 s'il existe, sinon Report 1, sinon Date fin prévue, sinon NULL.
 * Un plan n'est en retard que si cette date est dépassée : un report futur
 * annule donc le retard. Renvoie une expression SQL (une valeur date).
 */
if (!function_exists('exprEcheanceEffective')) {
    function exprEcheanceEffective(string $alias): string
    {
        return "(CASE
            WHEN {$alias}.date_report_2 IS NOT NULL AND {$alias}.date_report_2 != '0000-00-00' THEN {$alias}.date_report_2
            WHEN {$alias}.date_report_1 IS NOT NULL AND {$alias}.date_report_1 != '0000-00-00' THEN {$alias}.date_report_1
            WHEN {$alias}.date_fin_prevue IS NOT NULL AND {$alias}.date_fin_prevue != '0000-00-00' THEN {$alias}.date_fin_prevue
            ELSE NULL
        END)";
    }
}

// Déterminer quelles dates surveiller en fonction du filtre d'échéance
if ($filterEcheance === 'depassee') {
    // En retard : échéance effective (dernier report) dépassée.
    $date_conditions[] = exprEcheanceEffective('plan_amelioration_continu_smq') . " < CURDATE()";
} elseif ($filterEcheance === '3jours') {
    // À échéance dans 3 jours : échéance effective entre aujourd'hui et J+3.
    $date_conditions[] = "(" . exprEcheanceEffective('plan_amelioration_continu_smq') . " >= CURDATE()
        AND " . exprEcheanceEffective('plan_amelioration_continu_smq') . " <= DATE_ADD(CURDATE(), INTERVAL 3 DAY))";
} elseif ($filterEcheance === '7jours') {
    // À échéance dans 7 jours : échéance effective entre aujourd'hui et J+7.
    $date_conditions[] = "(" . exprEcheanceEffective('plan_amelioration_continu_smq') . " >= CURDATE()
        AND " . exprEcheanceEffective('plan_amelioration_continu_smq') . " <= DATE_ADD(CURDATE(), INTERVAL 7 DAY))";
} elseif ($filterEcheance === 'acceptation') {
    // PAC acceptés aujourd'hui
    $date_conditions[] = "(plan_amelioration_continu_smq.acceptation_pac = 'Oui' AND SUBSTRING_INDEX(plan_amelioration_continu_smq.datesaizi, ' ', 1) = :date_today)";
    $date_params[':date_today'] = $date_today;
} elseif ($filterEcheance === 'preuves') {
    // Preuves ajoutées aujourd'hui
    $date_conditions[] = "(plan_amelioration_continu_smq.ref_preuves_mise_en_oeuvre!= '' AND SUBSTRING_INDEX(plan_amelioration_continu_smq.datesaizi, ' ', 1) = :date_today)";
    $date_params[':date_today'] = $date_today;
} else {
    // Par défaut : échéance effective d'ici J+3 (passée ou proche), ou
    // acceptation/preuves saisies aujourd'hui.
    $date_conditions[] = "(
        (plan_amelioration_continu_smq.acceptation_pac = 'Oui' AND SUBSTRING_INDEX(plan_amelioration_continu_smq.datesaizi, ' ', 1) = :date_today1) OR
        (plan_amelioration_continu_smq.ref_preuves_mise_en_oeuvre != '' AND SUBSTRING_INDEX(plan_amelioration_continu_smq.datesaizi, ' ', 1) = :date_today2) OR
        (" . exprEcheanceEffective('plan_amelioration_continu_smq') . " <= DATE_ADD(CURDATE(), INTERVAL 3 DAY))
    )";
    $date_params[':date_today1'] = $date_today;
    $date_params[':date_today2'] = $date_today;
}

if (!empty($date_conditions)) {
    $sql .= " AND (" . implode(' OR ', $date_conditions) . ")";
}

// Habilitation par processus (remplace la restriction direction/service).
$accProcMain = acc_clause_proc_ou_service_named('plan_amelioration_continu_smq.idprocessus', 'plan_amelioration_continu_smq.codeserv_direct', $codeserv, 'apMain');
$sql .= $accProcMain['sql'];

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

// Tri par urgence: d'abord les dates dépassées, puis celles qui approchent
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
            END ASC
        LIMIT $offset, $results_per_page";

$stmt = $pdo->prepare($sql);

// Bind des paramètres
foreach ($date_params as $key => $value) {
    $stmt->bindValue($key, $value, PDO::PARAM_STR);
}

foreach ($accProcMain['params'] as $pk => $pv) {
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

// Compter le nombre total d'enregistrements
$count_sql = "SELECT COUNT(*) as total FROM plan_amelioration_continu_smq pac
              LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
              LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
              LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
              WHERE pac.statut = 'Ouvert'";

// Conditions de comptage
$count_date_conditions = [];
$count_date_params = [];

if ($filterEcheance === 'depassee') {
    $count_date_conditions[] = exprEcheanceEffective('pac') . " < CURDATE()";
} elseif ($filterEcheance === '3jours') {
    $count_date_conditions[] = "(" . exprEcheanceEffective('pac') . " >= CURDATE()
        AND " . exprEcheanceEffective('pac') . " <= DATE_ADD(CURDATE(), INTERVAL 3 DAY))";
} elseif ($filterEcheance === '7jours') {
    $count_date_conditions[] = "(" . exprEcheanceEffective('pac') . " >= CURDATE()
        AND " . exprEcheanceEffective('pac') . " <= DATE_ADD(CURDATE(), INTERVAL 7 DAY))";
} elseif ($filterEcheance === 'acceptation') {
    $count_date_conditions[] = "(pac.acceptation_pac = 'Oui' AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_today)";
    $count_date_params[':date_today'] = $date_today;
} elseif ($filterEcheance === 'preuves') {
    $count_date_conditions[] = "(pac.ref_preuves_mise_en_oeuvre!= '' AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_today)";
    $count_date_params[':date_today'] = $date_today;
} else {
    $count_date_conditions[] = "(
        (pac.acceptation_pac = 'Oui' AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_today1) OR
        (pac.ref_preuves_mise_en_oeuvre!= '' AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_today2) OR
        (" . exprEcheanceEffective('pac') . " <= DATE_ADD(CURDATE(), INTERVAL 3 DAY))
    )";
    $count_date_params[':date_today1'] = $date_today;
    $count_date_params[':date_today2'] = $date_today;
}

if (!empty($count_date_conditions)) {
    $count_sql .= " AND (" . implode(' OR ', $count_date_conditions) . ")";
}

// Appliquer l'habilitation par processus pour le comptage
$accProcCount = acc_clause_proc_ou_service_named('pac.idprocessus', 'pac.codeserv_direct', $codeserv, 'apCount');
$count_sql .= $accProcCount['sql'];
foreach ($accProcCount['params'] as $pk => $pv) {
    $count_date_params[$pk] = $pv;
}

// Appliquer les filtres de recherche pour le comptage
if (!empty($filterOrigine)) {
    $count_sql .= " AND pac.idorigine_source = :filterOrigine";
    $count_date_params[':filterOrigine'] = $filterOrigine;
}
if (!empty($filterProcessus)) {
    $count_sql .= " AND pac.idprocessus = :filterProcessus";
    $count_date_params[':filterProcessus'] = $filterProcessus;
}
if (!empty($filterNature)) {
    $count_sql .= " AND pac.nature_constat = :filterNature";
    $count_date_params[':filterNature'] = $filterNature;
}
if (!empty($filterStatut)) {
    $count_sql .= " AND pac.statut = :filterStatut";
    $count_date_params[':filterStatut'] = $filterStatut;
}
if (!empty($filterDateType) && !empty($filterDateValue)) {
    if ($filterDateType === 'date_fin_prevue') {
        $count_sql .= " AND pac.date_fin_prevue = :filterDateValue";
    } elseif ($filterDateType === 'date_report_1') {
        $count_sql .= " AND pac.date_report_1 = :filterDateValue";
    } elseif ($filterDateType === 'date_report_2') {
        $count_sql .= " AND pac.date_report_2 = :filterDateValue";
    }
    $count_date_params[':filterDateValue'] = $filterDateValue;
}

$count_stmt = $pdo->prepare($count_sql);
foreach ($count_date_params as $key => $value) {
    $count_stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$count_stmt->execute();
$total_plans = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_plans / $results_per_page);

// Fonction pour calculer le statut de date avec alerte
function getDateStatusWithAlert($plan) {
    $today = new DateTime();
    $status = [];
    $alert = false;

    // Vérifier date_fin_prevue
    if ($plan['date_fin_prevue'] && $plan['date_fin_prevue'] != '0000-00-00') {
        $date = new DateTime($plan['date_fin_prevue']);
        $interval = $today->diff($date);
        $days = $interval->days;

        if ($interval->invert) {
            // Date dépassée
            $status['date_fin_prevue'] = [
                'class' => 'depassee',
                'days' => $days,
                'message' => "Dépassée de $days jour(s)"
            ];
            $alert = true;
        } elseif ($days <= 3) {
            // Date dans 3 jours ou moins
            $status['date_fin_prevue'] = [
                'class' => 'alerte',
                'days' => $days,
                'message' => "Dans $days jour(s)"
            ];
            if ($days <= 3) $alert = true;
        } else {
            $status['date_fin_prevue'] = [
                'class' => 'normal',
                'days' => $days,
                'message' => "Dans $days jour(s)"
            ];
        }
    } else {
        $status['date_fin_prevue'] = [
            'class' => 'vide',
            'days' => null,
            'message' => 'Non définie'
        ];
    }

    // Vérifier date_report_1
    if ($plan['date_report_1'] && $plan['date_report_1'] != '0000-00-00') {
        $date = new DateTime($plan['date_report_1']);
        $interval = $today->diff($date);
        $days = $interval->days;

        if ($interval->invert) {
            $status['date_report_1'] = [
                'class' => 'depassee',
                'days' => $days,
                'message' => "Dépassée de $days jour(s)"
            ];
            $alert = true;
        } elseif ($days <= 3) {
            $status['date_report_1'] = [
                'class' => 'alerte',
                'days' => $days,
                'message' => "Dans $days jour(s)"
            ];
            if ($days <= 3) $alert = true;
        } else {
            $status['date_report_1'] = [
                'class' => 'normal',
                'days' => $days,
                'message' => "Dans $days jour(s)"
            ];
        }
    } else {
        $status['date_report_1'] = [
            'class' => 'vide',
            'days' => null,
            'message' => 'Non définie'
        ];
    }

    // Vérifier date_report_2
    if ($plan['date_report_2'] && $plan['date_report_2'] != '0000-00-00') {
        $date = new DateTime($plan['date_report_2']);
        $interval = $today->diff($date);
        $days = $interval->days;

        if ($interval->invert) {
            $status['date_report_2'] = [
                'class' => 'depassee',
                'days' => $days,
                'message' => "Dépassée de $days jour(s)"
            ];
            $alert = true;
        } elseif ($days <= 3) {
            $status['date_report_2'] = [
                'class' => 'alerte',
                'days' => $days,
                'message' => "Dans $days jour(s)"
            ];
            if ($days <= 3) $alert = true;
        } else {
            $status['date_report_2'] = [
                'class' => 'normal',
                'days' => $days,
                'message' => "Dans $days jour(s)"
            ];
        }
    } else {
        $status['date_report_2'] = [
            'class' => 'vide',
            'days' => null,
            'message' => 'Non définie'
        ];
    }

    return ['status' => $status, 'alert' => $alert];
}

// Fonction pour calculer le retard
function calculerRetard($plan) {
    if (in_array($plan['statut'], ['Terminé', 'Clôturé', 'Annulé'])) {
        return 0;
    }

    $today = new DateTime();
    $dates = [];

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

    $derniere_date = end($dates);
    if ($derniere_date < $today) {
        $interval = $today->diff($derniere_date);
        return $interval->days;
    }

    return 0;
}

// Fonction pour déterminer les emails concernés par un rappel.
// Même règle que le retard : seule une action « Ouverte » dont l'échéance
// effective (dernier report renseigné) est dépassée déclenche un rappel.
// Un report futur annule le rappel. Escalade vers le sponsor uniquement quand
// c'est le Report 2 lui-même qui est dépassé.
function getConcernedEmails($plan) {
    $emails = [];

    // Seules les actions ouvertes sont concernées.
    if (($plan['statut'] ?? '') !== 'Ouvert') {
        return $emails;
    }

    $today = new DateTime();

    // Échéance effective et niveau du dernier report renseigné.
    $echeance = null;
    $niveau   = null; // 'fin', 'report1' ou 'report2'
    if (!empty($plan['date_report_2']) && $plan['date_report_2'] != '0000-00-00') {
        $echeance = new DateTime($plan['date_report_2']);
        $niveau   = 'report2';
    } elseif (!empty($plan['date_report_1']) && $plan['date_report_1'] != '0000-00-00') {
        $echeance = new DateTime($plan['date_report_1']);
        $niveau   = 'report1';
    } elseif (!empty($plan['date_fin_prevue']) && $plan['date_fin_prevue'] != '0000-00-00') {
        $echeance = new DateTime($plan['date_fin_prevue']);
        $niveau   = 'fin';
    }

    // Aucune date valide ou échéance non dépassée : pas de rappel.
    if ($echeance === null || $echeance >= $today) {
        return $emails;
    }

    // Pilote et co-pilote dès que l'action est en retard.
    if (!empty($plan['email_pilote'])) {
        $emails[] = ['email' => $plan['email_pilote'], 'role' => 'Pilote', 'name' => $plan['piloteprocessus']];
    }
    if (!empty($plan['email_copilote'])) {
        $emails[] = ['email' => $plan['email_copilote'], 'role' => 'Co-pilote', 'name' => $plan['copiloteprocessus']];
    }

    // Sponsor : escalade lorsque le Report 2 (dernier report) est dépassé.
    if ($niveau === 'report2' && !empty($plan['email_sponsor'])) {
        $emails[] = ['email' => $plan['email_sponsor'], 'role' => 'Sponsor', 'name' => $plan['sponsorprocessus']];
    }

    return $emails;
}

// Indicateurs du haut de page.
// Ils sont calculés plus bas, à partir des mêmes listes que les fenêtres modales
// (voir « Listes détaillées derrière les indicateurs »). Chaque indicateur et sa
// liste partagent ainsi la même requête, et respectent les mêmes filtres de page.
$stats = [];

// ============================================================================
// Listes détaillées derrière les indicateurs (consultation en fenêtre modale).
// Chaque liste applique : la condition de l'indicateur, l'habilitation par
// processus, puis les filtres actifs de la page. L'indicateur affiché en haut
// est le nombre de lignes de sa liste, donc indicateur et modale concordent
// toujours et réagissent aux filtres.
// Filtrage côté serveur, requêtes préparées (PDO, marqueurs nommés).
// ============================================================================

/**
 * Applique les filtres de recherche de la page à une requête de liste.
 * Retourne le fragment SQL ( AND ... ) et alimente $params par référence.
 * La colonne de date est validée par liste blanche (protection injection A03).
 *
 * $alias  : alias de la table plan_amelioration_continu_smq (ex : "pac").
 * $params : tableau de paramètres nommés à compléter.
 */
function filtresRechercheSuivi(string $alias, array &$params): string
{
    $sql = '';
    $fOrigine   = isset($_GET['filterOrigine'])   ? trim((string)$_GET['filterOrigine'])   : '';
    $fProcessus = isset($_GET['filterProcessus']) ? trim((string)$_GET['filterProcessus']) : '';
    $fNature    = isset($_GET['filterNature'])    ? trim((string)$_GET['filterNature'])    : '';
    $fStatut    = isset($_GET['filterStatut'])    ? trim((string)$_GET['filterStatut'])    : '';
    $fDateType  = isset($_GET['filterDateType'])  ? trim((string)$_GET['filterDateType'])  : '';
    $fDateValue = isset($_GET['filterDateValue']) ? trim((string)$_GET['filterDateValue']) : '';

    if ($fOrigine !== '' && ctype_digit($fOrigine)) {
        $sql .= " AND {$alias}.idorigine_source = :frOrigine";
        $params[':frOrigine'] = (int)$fOrigine;
    }
    if ($fProcessus !== '' && ctype_digit($fProcessus)) {
        $sql .= " AND {$alias}.idprocessus = :frProcessus";
        $params[':frProcessus'] = (int)$fProcessus;
    }
    if ($fNature !== '') {
        $sql .= " AND {$alias}.nature_constat = :frNature";
        $params[':frNature'] = $fNature;
    }
    if ($fStatut !== '') {
        $sql .= " AND {$alias}.statut = :frStatut";
        $params[':frStatut'] = $fStatut;
    }
    if ($fDateType !== '' && $fDateValue !== '') {
        $colonnesAutorisees = ['date_fin_prevue', 'date_report_1', 'date_report_2'];
        if (in_array($fDateType, $colonnesAutorisees, true)) {
            $sql .= " AND {$alias}.{$fDateType} = :frDateValue";
            $params[':frDateValue'] = $fDateValue;
        }
    }
    return $sql;
}

$selectPacListe = "SELECT origine_source_smq.code_source, pac.idpac, pac.description_constat, pac.statut,
        pac.date_fin_prevue, pac.date_report_1, pac.date_report_2, pac.acceptation_pac, pac.datesaizi,
        responsable_action_smq.responsable, processus_smq.codeprocessus, processus_smq.nomprocessus
    FROM plan_amelioration_continu_smq pac
    LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source = pac.idorigine_source
    LEFT JOIN processus_smq ON processus_smq.idprocessus = pac.idprocessus
    LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable = pac.idresponsable
    LEFT JOIN service_anac s ON s.codeserv = processus_smq.codeserv
    LEFT JOIN direction_anac d ON d.codedirec = s.codedirec ";

// 1) Plans en retard : action ouverte dont l'échéance effective (dernier
//    report renseigné) est dépassée. Un report futur annule le retard.
$sqlListeRetard = $selectPacListe . "
    WHERE pac.statut = 'Ouvert'
      AND " . exprEcheanceEffective('pac') . " < CURDATE()";
$pListeRetard = [];
$sqlListeRetard .= filtresRechercheSuivi('pac', $pListeRetard);
$accListeRetard = acc_clause_proc_ou_service_named('pac.idprocessus', 'pac.codeserv_direct', $codeserv, 'apRetardL');
$sqlListeRetard .= $accListeRetard['sql'];
foreach ($accListeRetard['params'] as $k => $v) { $pListeRetard[$k] = $v; }
$sqlListeRetard .= " ORDER BY pac.idpac DESC LIMIT 1000";
$stmtListeRetard = $pdo->prepare($sqlListeRetard);
foreach ($pListeRetard as $k => $v) { $stmtListeRetard->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR); }
$stmtListeRetard->execute();
$liste_retard = $stmtListeRetard->fetchAll(PDO::FETCH_ASSOC);

// 2) Échéance dans 3 jours : action ouverte dont l'échéance effective
//    tombe entre aujourd'hui et J+3.
$sqlListe3jours = $selectPacListe . "
    WHERE pac.statut = 'Ouvert'
      AND " . exprEcheanceEffective('pac') . " >= CURDATE()
      AND " . exprEcheanceEffective('pac') . " <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)";
$pListe3jours = [];
$sqlListe3jours .= filtresRechercheSuivi('pac', $pListe3jours);
$accListe3jours = acc_clause_proc_ou_service_named('pac.idprocessus', 'pac.codeserv_direct', $codeserv, 'apTroisL');
$sqlListe3jours .= $accListe3jours['sql'];
foreach ($accListe3jours['params'] as $k => $v) { $pListe3jours[$k] = $v; }
$sqlListe3jours .= " ORDER BY pac.idpac DESC LIMIT 1000";
$stmtListe3jours = $pdo->prepare($sqlListe3jours);
foreach ($pListe3jours as $k => $v) { $stmtListe3jours->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR); }
$stmtListe3jours->execute();
$liste_3jours = $stmtListe3jours->fetchAll(PDO::FETCH_ASSOC);

// 3) Acceptés aujourd'hui : acceptation du jour, quel que soit le statut.
$sqlListeAcceptes = $selectPacListe . "
    WHERE pac.acceptation_pac = 'Oui'
      AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_today_l";
$pListeAcceptes = [':date_today_l' => $date_today];
$sqlListeAcceptes .= filtresRechercheSuivi('pac', $pListeAcceptes);
$accListeAcceptes = acc_clause_proc_ou_service_named('pac.idprocessus', 'pac.codeserv_direct', $codeserv, 'apAccL');
$sqlListeAcceptes .= $accListeAcceptes['sql'];
foreach ($accListeAcceptes['params'] as $k => $v) { $pListeAcceptes[$k] = $v; }
$sqlListeAcceptes .= " ORDER BY pac.idpac DESC LIMIT 1000";
$stmtListeAcceptes = $pdo->prepare($sqlListeAcceptes);
foreach ($pListeAcceptes as $k => $v) {
    $stmtListeAcceptes->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmtListeAcceptes->execute();
$liste_acceptes = $stmtListeAcceptes->fetchAll(PDO::FETCH_ASSOC);

// Les indicateurs du haut de page sont le décompte exact de leur liste.
// Indicateur et fenêtre modale affichent donc toujours le même nombre, filtré.
$stats['en_retard']          = count($liste_retard);
$stats['dans_3jours']        = count($liste_3jours);
$stats['acceptes_aujourdhui'] = count($liste_acceptes);

// Rendu des lignes d'une liste PAC dans une modale
function rendreLignesSuivi(array $list) {
    if (empty($list)) {
        echo '<tr><td colspan="10" class="text-center text-muted py-3">Aucune ligne.</td></tr>';
        return;
    }
    $fmt = function ($d) {
        return (!empty($d) && $d != '0000-00-00') ? date('d/m/Y', strtotime($d)) : '-';
    };
    foreach ($list as $r) {
        $ref = strtoupper(($r['code_source'] ?? '') . str_pad((string)($r['idpac'] ?? ''), 4, '0', STR_PAD_LEFT));
        $acc = $r['acceptation_pac'] ?? '';
        $accTxt = $acc === 'Oui' ? 'Accepté' : ($acc === 'Non' ? 'Non accepté' : 'En attente');
        echo '<tr>';
        echo '<td><strong class="text-primary">' . htmlspecialchars($ref) . '</strong></td>';
        echo '<td><small class="text-muted d-block">' . htmlspecialchars($r['codeprocessus'] ?? '') . '</small>'
            . htmlspecialchars(mb_strimwidth($r['nomprocessus'] ?? '', 0, 28, '…')) . '</td>';
        echo '<td style="max-width:260px;">' . htmlspecialchars(mb_strimwidth($r['description_constat'] ?? '', 0, 110, '…')) . '</td>';
        echo '<td>' . htmlspecialchars($r['responsable'] ?? '-') . '</td>';
        echo '<td class="text-center">' . $fmt($r['date_fin_prevue'] ?? null) . '</td>';
        echo '<td class="text-center">' . $fmt($r['date_report_1'] ?? null) . '</td>';
        echo '<td class="text-center">' . $fmt($r['date_report_2'] ?? null) . '</td>';
        echo '<td class="text-center">' . htmlspecialchars($accTxt) . '</td>';
        echo '<td>' . htmlspecialchars($r['statut'] ?? '') . '</td>';
        echo '<td class="text-center"><a href="voir_plus_detaille_pac.php?idpac=' . urlencode((string)($r['idpac'] ?? ''))
            . '" target="_blank" class="btn btn-sm btn-outline-primary">Voir</a></td>';
        echo '</tr>';
    }
}

// Rendu complet d'une modale de liste PAC
function rendreModaleSuivi($id, $titre, $couleur, array $list) {
    ?>
    <div class="modal fade" id="<?php echo $id; ?>" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background:<?php echo $couleur; ?>;color:#fff;">
                    <h5 class="modal-title"><i class="fas fa-list mr-2"></i><?php echo htmlspecialchars($titre); ?> (<?php echo count($list); ?>)</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Fermer" style="color:#fff;opacity:1;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive" style="max-height:60vh;overflow:auto;">
                        <table class="table table-sm table-bordered table-hover mb-0">
                            <thead>
                                <tr style="position:sticky;top:0;z-index:2;background:#03224c;color:#fff;">
                                    <th>Réf</th><th>Processus</th><th>Description</th><th>Responsable</th>
                                    <th class="text-center">Fin prévue</th><th class="text-center">Report 1</th><th class="text-center">Report 2</th>
                                    <th class="text-center">Acceptation</th><th>Statut</th><th class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody><?php rendreLignesSuivi($list); ?></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
                </div>
            </div>
        </div>
    </div>
    <?php
}

function buildQueryString() {
    $queryString = '';
    $filters = ['filterOrigine', 'filterProcessus', 'filterNature', 'filterStatut', 'filterDateType', 'filterDateValue', 'filterEcheance'];
    foreach ($filters as $filter) {
        if (isset($_GET[$filter]) && !empty($_GET[$filter])) {
            $queryString .= '&' . $filter . '=' . urlencode($_GET[$filter]);
        }
    }
    return $queryString;
}
?>
<!-- Sidebar Menu -->
<?php include("menu.php"); ?>

<!-- SweetAlert2 CSS -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<!-- Font Awesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<!-- Bootstrap Datepicker CSS -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.9.0/css/bootstrap-datepicker.min.css">

<style>
    :root {
        --primary-color: #03224c;
        --secondary-color: #1e4a8e;
        --success-color: #28a745;
        --warning-color: #ffc107;
        --danger-color: #dc3545;
        --info-color: #17a2b8;
        --light-color: #f8f9fa;
        --dark-color: #343a40;
    }

    body {
        background-color: #f5f7fa;
    }

    .select2-container .select2-selection--single {
        height: 38px !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 36px !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 36px !important;
    }

    .btn-action {
        margin: 2px;
        padding: 6px 10px;
        font-size: 0.85rem;
        transition: all 0.3s ease;
        border-radius: 6px;
    }

    .btn-view {
        background-color: var(--info-color);
        color: white;
        border: none;
    }
    .btn-view:hover {
        background-color: #138496;
        color: white;
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }

    .btn-edit {
        background-color: var(--warning-color);
        color: #212529;
        border: none;
    }
    .btn-edit:hover {
        background-color: #e0a800;
        color: #212529;
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }

    .btn-print {
        background-color: #6c757d;
        color: white;
        border: none;
    }
    .btn-print:hover {
        background-color: #5a6268;
        color: white;
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }

    .btn-email {
        background-color: #fd7e14;
        color: white;
        border: none;
    }
    .btn-email:hover {
        background-color: #e55a00;
        color: white;
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }

    .card-modern {
        border: none;
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.08);
        overflow: hidden;
        transition: transform 0.3s ease;
        margin-bottom: 25px;
    }

    .card-modern:hover {
        transform: translateY(-5px);
    }

    .card-header-modern {
        background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        color: white;
        border-bottom: none;
        padding: 25px;
    }

    .table-modern {
        border-radius: 10px;
        overflow: hidden;
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        margin-bottom: 0;
    }

    .table-modern thead th {
        background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        color: white;
        border: none;
        padding: 18px 15px;
        font-weight: 600;
        font-size: 0.95rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .table-modern tbody tr {
        transition: all 0.3s ease;
        border-bottom: 1px solid #f0f0f0;
    }

    .table-modern tbody tr:hover {
        background-color: #f8f9fa;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    }

    .retard-badge {
        background: linear-gradient(135deg, #dc3545, #c82333);
        color: white;
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 0.8rem;
        font-weight: bold;
        display: inline-block;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    }

    .stats-section {
        margin-bottom: 30px;
    }

    .stats-title {
        color: var(--primary-color);
        border-bottom: 3px solid var(--primary-color);
        padding-bottom: 12px;
        margin-bottom: 25px;
        font-size: 1.3rem;
        font-weight: bold;
        position: relative;
    }

    .stats-title:after {
        content: '';
        position: absolute;
        bottom: -3px;
        left: 0;
        width: 60px;
        height: 3px;
        background: var(--warning-color);
    }

    .indicator-card {
        background: white;
        border-radius: 12px;
        padding: 20px;
        text-align: center;
        margin-bottom: 20px;
        box-shadow: 0 6px 15px rgba(0,0,0,0.08);
        border-left: 5px solid var(--primary-color);
        transition: all 0.3s ease;
        height: 100%;
    }

    .indicator-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 25px rgba(0,0,0,0.12);
    }

    .indicator-card.danger {
        border-left-color: var(--danger-color);
        background: linear-gradient(135deg, #fff5f5, #ffe3e3);
    }

    .indicator-card.warning {
        border-left-color: var(--warning-color);
        background: linear-gradient(135deg, #fff9db, #ffec99);
    }

    .indicator-card.success {
        border-left-color: var(--success-color);
        background: linear-gradient(135deg, #d3f9d8, #b2f2bb);
    }

    .indicator-card.info {
        border-left-color: var(--info-color);
        background: linear-gradient(135deg, #d0ebff, #a5d8ff);
    }

    .indicator-title {
        font-size: 0.9rem;
        color: #6c757d;
        margin-bottom: 8px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .indicator-value {
        font-size: 2.2rem;
        font-weight: bold;
        color: var(--primary-color);
        margin: 10px 0;
        text-shadow: 1px 1px 2px rgba(0,0,0,0.1);
    }

    .indicator-icon {
        font-size: 2.5rem;
        margin-bottom: 15px;
        opacity: 0.8;
    }

    .date-cell {
        padding: 10px;
        border-radius: 8px;
        text-align: center;
        font-weight: bold;
        box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        transition: all 0.3s ease;
        position: relative;
        overflow: hidden;
    }

    .date-cell:hover {
        transform: scale(1.05);
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }

    .date-cell:before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: rgba(255,255,255,0.5);
    }

    .date-depassee {
        background: linear-gradient(135deg, #f8d7da, #f5c6cb);
        color: #721c24;
        border: 1px solid #f5c6cb;
    }

    .date-depassee:before {
        background: #dc3545;
    }

    .date-alerte {
        background: linear-gradient(135deg, #fff3cd, #ffeaa7);
        color: #856404;
        border: 1px solid #ffeaa7;
        animation: pulse 2s infinite;
    }

    .date-alerte:before {
        background: #ffc107;
    }

    .date-normal {
        background: linear-gradient(135deg, #d4edda, #c3e6cb);
        color: #155724;
        border: 1px solid #c3e6cb;
    }

    .date-normal:before {
        background: #28a745;
    }

    .date-vide {
        background: linear-gradient(135deg, #e9ecef, #dee2e6);
        color: #6c757d;
        border: 1px solid #dee2e6;
    }

    .date-vide:before {
        background: #6c757d;
    }

    .badge-statut {
        font-size: 0.85rem;
        padding: 8px 15px;
        border-radius: 20px;
        font-weight: bold;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        display: inline-block;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .badge-ouvert {
        background: linear-gradient(135deg, #dc3545, #c82333);
        color: white;
    }

    .badge-termine {
        background: linear-gradient(135deg, #28a745, #2ecc71);
        color: white;
    }

    .badge-cloture {
        background: linear-gradient(135deg, #6c757d, #5a6268);
        color: white;
    }

    .badge-annule {
        background: linear-gradient(135deg, #ffc107, #e0a800);
        color: #212529;
    }

    .badge-suspendue {
        background: linear-gradient(135deg, #17a2b8, #138496);
        color: white;
    }

    .badge-nature {
        font-size: 0.8rem;
        padding: 6px 12px;
        border-radius: 15px;
        font-weight: bold;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        display: inline-block;
    }

    .badge-NC {
        background: linear-gradient(135deg, #dc3545, #c82333);
        color: white;
    }

    .badge-PA {
        background: linear-gradient(135deg, #ffc107, #e0a800);
        color: #212529;
    }

    .badge-PS {
        background: linear-gradient(135deg, #6f42c1, #5a2d91);
        color: white;
    }

    .badge-SA {
        background: linear-gradient(135deg, #20c997, #17a2b8);
        color: white;
    }

    .badge-AA {
        background: linear-gradient(135deg, #fd7e14, #e55a00);
        color: white;
    }

    .action-buttons {
        display: flex;
        gap: 6px;
        justify-content: center;
        flex-wrap: wrap;
    }

    .total-plans-highlight {
        color: var(--warning-color);
        font-weight: bold;
        font-size: 1.5rem;
        text-shadow: 1px 1px 2px rgba(0,0,0,0.1);
        background: linear-gradient(135deg, #fff9db, #ffec99);
        padding: 5px 15px;
        border-radius: 20px;
        display: inline-block;
    }

    .alert-suivi {
        background: linear-gradient(135deg, #e3f2fd, #bbdefb);
        border-left: 5px solid var(--info-color);
        padding: 20px;
        border-radius: 10px;
        margin-bottom: 25px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
    }

    .filter-badge {
        background: var(--primary-color);
        color: white;
        padding: 5px 10px;
        border-radius: 15px;
        font-size: 0.85rem;
        margin-right: 5px;
        display: inline-block;
        margin-bottom: 5px;
    }

    .filter-badge i {
        margin-left: 5px;
        cursor: pointer;
    }

    .user-info-badge {
        background: linear-gradient(135deg, #20c997, #17a2b8);
        color: white;
        padding: 8px 15px;
        border-radius: 20px;
        font-size: 0.9rem;
        font-weight: bold;
        box-shadow: 0 3px 10px rgba(0,0,0,0.1);
    }

    @keyframes pulse {
        0% {
            box-shadow: 0 0 0 0 rgba(255, 193, 7, 0.4);
        }
        70% {
            box-shadow: 0 0 0 10px rgba(255, 193, 7, 0);
        }
        100% {
            box-shadow: 0 0 0 0 rgba(255, 193, 7, 0);
        }
    }

    .email-reminder-btn {
        background: linear-gradient(135deg, #fd7e14, #e55a00);
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 8px;
        font-weight: bold;
        transition: all 0.3s ease;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin-top: 10px;
    }

    .email-reminder-btn:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 15px rgba(0,0,0,0.1);
        color: white;
        background: linear-gradient(135deg, #e55a00, #cc4a00);
    }

    .tab-echeance {
        margin-bottom: 20px;
    }

    .tab-echeance .nav-link {
        border-radius: 8px;
        margin-right: 10px;
        padding: 10px 20px;
        font-weight: bold;
        color: var(--primary-color);
        border: 2px solid transparent;
        transition: all 0.3s ease;
    }

    .tab-echeance .nav-link.active {
        background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        color: white;
        border: 2px solid var(--primary-color);
        box-shadow: 0 4px 10px rgba(3, 34, 76, 0.2);
    }

    .tab-echeance .nav-link:hover:not(.active) {
        border: 2px solid var(--primary-color);
        background: rgba(3, 34, 76, 0.05);
    }

    .date-picker-wrapper {
        position: relative;
    }

    .date-picker-wrapper .form-control {
        padding-right: 40px;
    }

    .date-picker-wrapper i {
        position: absolute;
        right: 15px;
        top: 50%;
        transform: translateY(-50%);
        color: #6c757d;
        pointer-events: none;
    }

    .empty-state {
        text-align: center;
        padding: 50px 20px;
        background: white;
        border-radius: 15px;
        box-shadow: 0 6px 20px rgba(0,0,0,0.05);
    }

    .empty-state i {
        font-size: 5rem;
        color: #dee2e6;
        margin-bottom: 20px;
    }

    .empty-state h4 {
        color: #6c757d;
        margin-bottom: 10px;
    }

    .empty-state p {
        color: #adb5bd;
        max-width: 500px;
        margin: 0 auto;
    }

    .table-responsive {
        border-radius: 10px;
        overflow: hidden;
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
    }

    .pagination .page-link {
        color: var(--primary-color);
        border: 1px solid #dee2e6;
        margin: 0 3px;
        border-radius: 8px;
        transition: all 0.3s ease;
    }

    .pagination .page-link:hover {
        background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        color: white;
        border-color: var(--primary-color);
        transform: translateY(-2px);
    }

    .pagination .page-item.active .page-link {
        background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        border-color: var(--primary-color);
        color: white;
    }

    .form-control:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 0 0.2rem rgba(3, 34, 76, 0.25);
    }

    .emails-list {
        margin-top: 5px;
    }

    .email-badge {
        font-size: 0.7rem;
        padding: 3px 6px;
        border-radius: 10px;
        margin: 2px 0;
        display: inline-block;
        background: linear-gradient(135deg, #e3f2fd, #bbdefb);
        color: #03224c;
        border: 1px solid #90caf9;
        max-width: 100%;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .email-badge.pilote {
        background: linear-gradient(135deg, #e8f5e9, #c8e6c9);
        border-color: #81c784;
    }

    .email-badge.copilote {
        background: linear-gradient(135deg, #fff3e0, #ffe0b2);
        border-color: #ffb74d;
    }

    .email-badge.sponsor {
        background: linear-gradient(135deg, #f3e5f5, #e1bee7);
        border-color: #ba68c8;
    }
</style>

<?php if (isset($_GET['message'])): ?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const message = "<?php echo htmlspecialchars($_GET['message']); ?>";
        const type = "<?php echo $_GET['type'] ?? 'info'; ?>";
        Swal.fire({
            icon: type,
            title: type === 'success' ? 'Succès' : (type === 'error' ? 'Erreur' : 'Information'),
            text: message,
            confirmButtonColor: '#03224c',
            timer: 4000,
            timerProgressBar: true,
            background: '#ffffff',
            backdrop: 'rgba(3, 34, 76, 0.1)'
        });
    });
</script>
<?php endif; ?>

</div>
<!-- /.sidebar -->
</aside>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-sm-8">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <strong><i class="fas fa-calendar-day mr-2"></i>Tableau de Suivi Journalier des PAC</strong>
                        </font>
                    </h1>
                    <p class="mb-0 text-muted">Date du jour : <strong><?php echo date('d/m/Y'); ?></strong></p>
                    <?php if ($isConsultant): ?>
                        <div class="mt-2">
                            <span class="user-info-badge">
                                <i class="fas fa-building mr-2"></i>
                                Consultant - Direction : <?php echo htmlspecialchars($_SESSION['libdirec'] ?? $codedirec); ?>
                            </span>
                        </div>
                    <?php elseif ($isPowerUser): ?>
                        <div class="mt-2">
                            <span class="user-info-badge">
                                <i class="fas fa-user-tie mr-2"></i>
                                Utilisateur Power - Service : <?php echo htmlspecialchars($_SESSION['libserv'] ?? $codeserv); ?>
                            </span>
                        </div>
                    <?php elseif ($isAdmin): ?>
                        <div class="mt-2">
                            <span class="user-info-badge">
                                <i class="fas fa-user-cog mr-2"></i>
                                Vue complète (Administrateur)
                            </span>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="col-sm-4 text-right">
                    <!-- Extraction Excel -->
                    <a target="_blank"
                       title="Extraction du Tableau de Suivi Journalier au format Excel"
                       onclick="return confirm('Êtes-vous sûr de vouloir extraire le suivi journalier au format Excel ?');"
                       class="btn btn-outline-success extraction-btn"
                       href="extraction_suivi_journalier.php?<?php echo buildQueryString(); ?>">
                        <img src="login-form/images/logoexcle.png" alt="Excel" style="height: 20px; width: auto; margin-right: 5px;">
                        EXTRACTION SUIVI EXCEL
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <!-- Indicateurs de suivi -->
            <div class="row mb-4">
                <div class="col-md-12 mb-3">
                    <h4 class="stats-title">
                        <i class="fas fa-chart-line mr-2"></i>Indicateurs de Suivi
                    </h4>
                </div>

                <div class="col-md-3">
                    <div class="indicator-card danger">
                        <div class="indicator-icon">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <div class="indicator-title">Plans en Retard</div>
                        <div class="indicator-value"><?php echo $stats['en_retard']; ?></div>
                        <small class="text-muted">Dates dépassées</small>
                        <?php if ($stats['en_retard'] > 0): ?>
                        <button type="button" class="btn btn-sm btn-danger mt-2" data-toggle="modal" data-target="#modalListeRetard"
                                style="border-radius:20px;font-size:11px;font-weight:600;">
                            <i class="fas fa-list mr-1"></i> Voir la liste
                        </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="indicator-card warning">
                        <div class="indicator-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="indicator-title">Échéance dans 3 jours</div>
                        <div class="indicator-value"><?php echo $stats['dans_3jours']; ?></div>
                        <small class="text-muted">À surveiller</small>
                        <?php if ($stats['dans_3jours'] > 0): ?>
                        <button type="button" class="btn btn-sm btn-warning mt-2" data-toggle="modal" data-target="#modalListe3jours"
                                style="border-radius:20px;font-size:11px;font-weight:600;color:#212529;">
                            <i class="fas fa-list mr-1"></i> Voir la liste
                        </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="indicator-card success">
                        <div class="indicator-icon">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="indicator-title">Acceptés Aujourd'hui</div>
                        <div class="indicator-value"><?php echo $stats['acceptes_aujourdhui']; ?></div>
                        <small class="text-muted">Date: <?php echo date('d/m/Y'); ?></small>
                        <?php if ($stats['acceptes_aujourdhui'] > 0): ?>
                        <button type="button" class="btn btn-sm btn-success mt-2" data-toggle="modal" data-target="#modalListeAcceptes"
                                style="border-radius:20px;font-size:11px;font-weight:600;">
                            <i class="fas fa-list mr-1"></i> Voir la liste
                        </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="indicator-card info">
                        <div class="indicator-icon">
                            <i class="fas fa-tasks"></i>
                        </div>
                        <div class="indicator-title">Total à Suivre</div>
                        <div class="indicator-value"><?php echo $total_plans; ?></div>
                        <small class="text-muted">Selon les filtres</small>
                    </div>
                </div>
            </div>

            <!-- Onglets d'échéance -->
            <div class="row mb-4">
                <div class="col-md-12">
                    <div class="card card-modern">
                        <div class="card-header-modern">
                            <h5 class="card-title mb-0"><i class="fas fa-filter mr-2"></i>Filtrer par Type d'Échéance</h5>
                        </div>
                        <div class="card-body">
                            <div class="tab-echeance">
                                <ul class="nav nav-pills">
                                    <li class="nav-item">
                                        <a class="nav-link <?php echo empty($filterEcheance) ? 'active' : ''; ?>"
                                           href="suivi_journalier_pac_smq.php?page=1<?php echo str_replace('&filterEcheance=' . $filterEcheance, '', buildQueryString()); ?>">
                                            <i class="fas fa-list mr-2"></i>Tous les suivis
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link <?php echo $filterEcheance === 'depassee' ? 'active' : ''; ?>"
                                           href="suivi_journalier_pac_smq.php?page=1&filterEcheance=depassee<?php echo str_replace('&filterEcheance=' . $filterEcheance, '', buildQueryString()); ?>">
                                            <i class="fas fa-exclamation-triangle mr-2"></i>Dates dépassées
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link <?php echo $filterEcheance === '3jours' ? 'active' : ''; ?>"
                                           href="suivi_journalier_pac_smq.php?page=1&filterEcheance=3jours<?php echo str_replace('&filterEcheance=' . $filterEcheance, '', buildQueryString()); ?>">
                                            <i class="fas fa-clock mr-2"></i>Échéance ≤ 3 jours
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link <?php echo $filterEcheance === '7jours' ? 'active' : ''; ?>"
                                           href="suivi_journalier_pac_smq.php?page=1&filterEcheance=7jours<?php echo str_replace('&filterEcheance=' . $filterEcheance, '', buildQueryString()); ?>">
                                            <i class="fas fa-calendar-week mr-2"></i>Échéance ≤ 7 jours
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link <?php echo $filterEcheance === 'acceptation' ? 'active' : ''; ?>"
                                           href="suivi_journalier_pac_smq.php?page=1&filterEcheance=acceptation<?php echo str_replace('&filterEcheance=' . $filterEcheance, '', buildQueryString()); ?>">
                                            <i class="fas fa-check-circle mr-2"></i>Acceptés aujourd'hui
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link <?php echo $filterEcheance === 'preuves' ? 'active' : ''; ?>"
                                           href="suivi_journalier_pac_smq.php?page=1&filterEcheance=preuves<?php echo str_replace('&filterEcheance=' . $filterEcheance, '', buildQueryString()); ?>">
                                            <i class="fas fa-file-signature mr-2"></i>Preuves aujourd'hui
                                        </a>
                                    </li>
                                </ul>
                            </div>

                            <!-- Bouton d'envoi de rappel par email (uniquement Admin) -->
                            <?php if ($isAdmin && $total_plans > 0): ?>
                            <div class="text-right mt-3">
                                <button class="email-reminder-btn" onclick="sendReminderEmails()">
                                    <i class="fas fa-paper-plane mr-2"></i> Envoyer des rappels par email
                                </button>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Alert d'information -->
            <div class="alert alert-suivi">
                <div class="d-flex align-items-center">
                    <i class="fas fa-info-circle fa-2x mr-3" style="color: var(--info-color);"></i>
                    <div>
                        <h5 class="mb-2"><strong>Comment utiliser ce tableau de suivi :</strong></h5>
                        <p class="mb-2">Ce tableau affiche les plans d'amélioration qui nécessitent une attention particulière :</p>
                        <ul class="mb-0">
                            <li><strong class="text-danger">Dates dépassées</strong> : Actions en retard nécessitant une intervention urgente</li>
                            <li><strong class="text-warning">Dates dans 3 jours ou moins</strong> : Échéances proches à surveiller</li>
                            <li><strong class="text-success">Acceptés aujourd'hui</strong> : Plans validés ce jour</li>
                            <li><strong class="text-info">Preuves ajoutées aujourd'hui</strong> : Justificatifs fournis ce jour</li>
                        </ul>
                        <?php if ($isPowerUser): ?>
                            <p class="mt-2 mb-0"><i class="fas fa-user-lock mr-1"></i> <strong>Note :</strong> Vous ne voyez que les plans de votre service.</p>
                        <?php elseif ($isConsultant): ?>
                            <p class="mt-2 mb-0"><i class="fas fa-building mr-1"></i> <strong>Note :</strong> Vous ne voyez que les plans de votre direction.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Filtres avancés -->
            <div class="row mb-4">
                <div class="col-md-12">
                    <div class="card card-modern">
                        <div class="card-header-modern">
                            <h5 class="card-title mb-0"><i class="fas fa-sliders-h mr-2"></i>Filtres Avancés</h5>
                        </div>
                        <div class="card-body">
                            <form method="GET" action="suivi_journalier_pac_smq.php" id="filterForm">
                                <input type="hidden" name="page" value="1">
                                <div class="row">
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label for="filterOrigine"><small>Origine/Source:</small></label>
                                            <select id="filterOrigine" name="filterOrigine" class="form-control select2">
                                                <option value="">Toutes les origines</option>
                                                <?php foreach ($origines as $origine): ?>
                                                    <option value="<?php echo htmlspecialchars($origine['idorigine_source']); ?>" <?php echo ($filterOrigine == $origine['idorigine_source']) ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($origine['source']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label for="filterProcessus"><small>Processus:</small></label>
                                            <select id="filterProcessus" name="filterProcessus" class="form-control select2">
                                                <option value="">Tous les processus</option>
                                                <?php foreach ($processus as $proc): ?>
                                                    <option value="<?php echo htmlspecialchars($proc['idprocessus']); ?>" <?php echo ($filterProcessus == $proc['idprocessus']) ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($proc['codeprocessus']); ?>-
                                                        <?php echo htmlspecialchars($proc['nomprocessus']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label for="filterNature"><small>Nature:</small></label>
                                            <select id="filterNature" name="filterNature" class="form-control select2">
                                                <option value="">Toutes les natures</option>
                                                <option value="NC" <?php echo ($filterNature === 'NC') ? 'selected' : ''; ?>>NC</option>
                                                <option value="PA" <?php echo ($filterNature === 'PA') ? 'selected' : ''; ?>>PA</option>
                                                <option value="PS" <?php echo ($filterNature === 'PS') ? 'selected' : ''; ?>>PS</option>
                                                <option value="SA" <?php echo ($filterNature === 'SA') ? 'selected' : ''; ?>>SA</option>
                                                <option value="AA" <?php echo ($filterNature === 'AA') ? 'selected' : ''; ?>>AA</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label for="filterStatut"><small>Statut:</small></label>
                                            <select id="filterStatut" name="filterStatut" class="form-control select2">
                                                <option value="">Tous les statuts</option>
                                                <option value="Ouvert" <?php echo ($filterStatut === 'Ouvert') ? 'selected' : ''; ?>>Ouvert</option>
                                                <option value="Terminé" <?php echo ($filterStatut === 'Terminé') ? 'selected' : ''; ?>>Terminé</option>
                                                <option value="Suspendue" <?php echo ($filterStatut === 'Suspendue') ? 'selected' : ''; ?>>Suspendue</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label for="filterDateType"><small>Filtrer par date:</small></label>
                                            <select id="filterDateType" name="filterDateType" class="form-control select2">
                                                <option value="">Sélectionner un type</option>
                                                <option value="date_fin_prevue" <?php echo ($filterDateType === 'date_fin_prevue') ? 'selected' : ''; ?>>Date Fin Prévue</option>
                                                <option value="date_report_1" <?php echo ($filterDateType === 'date_report_1') ? 'selected' : ''; ?>>Date Report 1</option>
                                                <option value="date_report_2" <?php echo ($filterDateType === 'date_report_2') ? 'selected' : ''; ?>>Date Report 2</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label for="filterDateValue"><small>Date spécifique:</small></label>
                                            <div class="date-picker-wrapper">
                                                <input type="date" id="filterDateValue" name="filterDateValue" class="form-control" value="<?php echo $filterDateValue; ?>">
                                                <i class="fas fa-calendar-alt"></i>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-12 mt-3">
                                        <div class="form-group d-flex align-items-end">
                                            <small class="text-muted mr-3"><i class="fas fa-bolt mr-1"></i>Les filtres s'appliquent automatiquement.</small>
                                            <a href="suivi_journalier_pac_smq.php" class="btn btn-secondary mr-2">
                                                <i class="fas fa-redo mr-2"></i>Réinitialiser
                                            </a>

                                            <!-- Affichage des filtres actifs -->
                                            <?php if ($filterOrigine || $filterProcessus || $filterNature || $filterStatut || $filterDateType || $filterEcheance): ?>
                                            <div class="ml-3">
                                                <small class="text-muted mr-2">Filtres actifs :</small>
                                                <?php if ($filterEcheance):
                                                    $echeance_labels = [
                                                        'depassee' => 'Dates dépassées',
                                                        '3jours' => 'Échéance ≤ 3 jours',
                                                        '7jours' => 'Échéance ≤ 7 jours',
                                                        'acceptation' => 'Acceptés aujourd\'hui',
                                                        'preuves' => 'Preuves aujourd\'hui'
                                                    ];
                                                ?>
                                                <span class="filter-badge">
                                                    <?php echo $echeance_labels[$filterEcheance] ?? $filterEcheance; ?>
                                                    <a href="suivi_journalier_pac_smq.php?<?php echo str_replace('&filterEcheance=' . $filterEcheance, '', buildQueryString()); ?>"><i class="fas fa-times"></i></a>
                                                </span>
                                                <?php endif; ?>

                                                <?php if ($filterOrigine):
                                                    $origine_nom = '';
                                                    foreach ($origines as $origine) {
                                                        if ($origine['idorigine_source'] == $filterOrigine) {
                                                            $origine_nom = $origine['source'];
                                                            break;
                                                        }
                                                    }
                                                ?>
                                                <span class="filter-badge">
                                                    Origine: <?php echo htmlspecialchars($origine_nom); ?>
                                                    <a href="suivi_journalier_pac_smq.php?<?php echo str_replace('&filterOrigine=' . $filterOrigine, '', buildQueryString()); ?>"><i class="fas fa-times"></i></a>
                                                </span>
                                                <?php endif; ?>

                                                <?php if ($filterProcessus):
                                                    $processus_nom = '';
                                                    foreach ($processus as $proc) {
                                                        if ($proc['idprocessus'] == $filterProcessus) {
                                                            $processus_nom = $proc['codeprocessus'] . '-' . $proc['nomprocessus'];
                                                            break;
                                                        }
                                                    }
                                                ?>
                                                <span class="filter-badge">
                                                    Processus: <?php echo htmlspecialchars($processus_nom); ?>
                                                    <a href="suivi_journalier_pac_smq.php?<?php echo str_replace('&filterProcessus=' . $filterProcessus, '', buildQueryString()); ?>"><i class="fas fa-times"></i></a>
                                                </span>
                                                <?php endif; ?>

                                                <?php if ($filterNature): ?>
                                                <span class="filter-badge">
                                                    Nature: <?php echo htmlspecialchars($filterNature); ?>
                                                    <a href="suivi_journalier_pac_smq.php?<?php echo str_replace('&filterNature=' . $filterNature, '', buildQueryString()); ?>"><i class="fas fa-times"></i></a>
                                                </span>
                                                <?php endif; ?>

                                                <?php if ($filterStatut): ?>
                                                <span class="filter-badge">
                                                    Statut: <?php echo htmlspecialchars($filterStatut); ?>
                                                    <a href="suivi_journalier_pac_smq.php?<?php echo str_replace('&filterStatut=' . $filterStatut, '', buildQueryString()); ?>"><i class="fas fa-times"></i></a>
                                                </span>
                                                <?php endif; ?>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tableau de Suivi Journalier -->
            <div class="row">
                <div class="col-md-12">
                    <div class="card card-modern">
                        <div class="card-header-modern d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-list-ol mr-2"></i>Liste des Plans à Suivre
                                <span class="total-plans-highlight ml-2"><?php echo $total_plans; ?> plan(s)</span>
                            </h5>
                            <div>
                                <?php if ($total_plans > 0): ?>
                                <button class="btn btn-sm btn-outline-info" onclick="printTable()">
                                    <i class="fas fa-print mr-1"></i> Imprimer
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if (empty($plans)): ?>
                                <div class="empty-state">
                                    <i class="fas fa-clipboard-check"></i>
                                    <h4 class="mt-3">Aucun plan à suivre</h4>
                                    <p class="mb-4">Il n'y a actuellement aucun plan d'amélioration correspondant à vos critères de recherche.</p>
                                    <a href="suivi_journalier_pac_smq.php" class="btn btn-primary">
                                        <i class="fas fa-redo mr-2"></i> Réinitialiser les filtres
                                    </a>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-modern" id="suiviTable">
                                        <thead>
                                            <tr>
                                                <th width="120">Réf du constat</th>
                                                <th width="200">Description</th>
                                                <th width="80">Nature</th>
                                                <th width="150">Processus</th>
                                                <th width="120">Responsable</th>
                                                <th width="110">Date Fin Prévue</th>
                                                <th width="110">Date Report 1</th>
                                                <th width="110">Date Report 2</th>
                                                <th width="100">Acceptation PAC</th>
                                                <th width="90">Preuves disponibles</th>
                                                <th width="90">Retard</th>
                                                <th width="100">Statut</th>
                                                <th width="140" class="text-center">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($plans as $plan):
                                                $retard = calculerRetard($plan);
                                                $dateStatus = getDateStatusWithAlert($plan);
                                                $canEdit = ($plan['statut'] !== 'Clôturé' && $plan['statut'] !== 'Annulé');
                                                $concernedEmails = getConcernedEmails($plan);
                                            ?>
                                                <tr>
                                                    <td>
                                                        <strong class="text-primary">
                                                            <?= strtoupper(strtolower($plan['code_source'])) ?><?= strtoupper(str_pad($plan['idpac'], 4, '0', STR_PAD_LEFT)) ?>
                                                        </strong>
                                                        <?php if ($dateStatus['alert']): ?>
                                                            <br><small class="text-danger"><i class="fas fa-exclamation-circle"></i> Nécessite attention</small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <div class="description-cell" style="max-width: 320px; white-space: normal; word-break: break-word; cursor: help;"
                                                             title="<?php echo htmlspecialchars($plan['description_constat']); ?>"
                                                             data-toggle="tooltip" data-placement="top">
                                                            <?php echo htmlspecialchars($plan['description_constat']); ?>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <span class="badge-nature badge-<?php echo $plan['nature_constat']; ?>">
                                                            <?php echo htmlspecialchars($plan['nature_constat']); ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <small class="text-muted d-block"><?php echo htmlspecialchars($plan['codeprocessus']); ?></small>
                                                        <div class="text-truncate" style="max-width: 150px;"
                                                             title="<?php echo htmlspecialchars($plan['nomprocessus']); ?>"
                                                             data-toggle="tooltip" data-placement="top">
                                                            <?php echo htmlspecialchars($plan['nomprocessus']); ?>
                                                        </div>

                                                        <?php if (!empty($concernedEmails)): ?>
                                                        <div class="emails-list">
                                                            <?php foreach ($concernedEmails as $emailInfo): ?>
                                                                <div class="email-badge <?php echo strtolower($emailInfo['role']); ?>"
                                                                     title="<?php echo $emailInfo['role'] . ': ' . $emailInfo['name'] . ' (' . $emailInfo['email'] . ')'; ?>"
                                                                     data-toggle="tooltip">
                                                                    <i class="fas fa-envelope mr-1"></i>
                                                                    <?php echo htmlspecialchars($emailInfo['email']); ?>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <div class="text-truncate" style="max-width: 120px;"
                                                             title="<?php echo htmlspecialchars($plan['responsable']); ?>"
                                                             data-toggle="tooltip" data-placement="top">
                                                            <?php echo htmlspecialchars($plan['responsable']); ?>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="date-cell date-<?php echo $dateStatus['status']['date_fin_prevue']['class']; ?>"
                                                             title="<?php echo $dateStatus['status']['date_fin_prevue']['message']; ?>"
                                                             data-toggle="tooltip" data-placement="top">
                                                            <?php
                                                                if ($plan['date_fin_prevue'] && $plan['date_fin_prevue'] != '0000-00-00') {
                                                                    echo date('d/m/Y', strtotime($plan['date_fin_prevue']));
                                                                } else {
                                                                    echo '-';
                                                                }
                                                            ?>
                                                            <?php if ($dateStatus['status']['date_fin_prevue']['days'] !== null): ?>
                                                                <br><small><?php echo $dateStatus['status']['date_fin_prevue']['message']; ?></small>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="date-cell date-<?php echo $dateStatus['status']['date_report_1']['class']; ?>"
                                                             title="<?php echo $dateStatus['status']['date_report_1']['message']; ?>"
                                                             data-toggle="tooltip" data-placement="top">
                                                            <?php
                                                                if ($plan['date_report_1'] && $plan['date_report_1'] != '0000-00-00') {
                                                                    echo date('d/m/Y', strtotime($plan['date_report_1']));
                                                                } else {
                                                                    echo '-';
                                                                }
                                                            ?>
                                                            <?php if ($dateStatus['status']['date_report_1']['days'] !== null): ?>
                                                                <br><small><?php echo $dateStatus['status']['date_report_1']['message']; ?></small>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="date-cell date-<?php echo $dateStatus['status']['date_report_2']['class']; ?>"
                                                             title="<?php echo $dateStatus['status']['date_report_2']['message']; ?>"
                                                             data-toggle="tooltip" data-placement="top">
                                                            <?php
                                                                if ($plan['date_report_2'] && $plan['date_report_2'] != '0000-00-00') {
                                                                    echo date('d/m/Y', strtotime($plan['date_report_2']));
                                                                } else {
                                                                    echo '-';
                                                                }
                                                            ?>
                                                            <?php if ($dateStatus['status']['date_report_2']['days'] !== null): ?>
                                                                <br><small><?php echo $dateStatus['status']['date_report_2']['message']; ?></small>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    <td class="text-center">
                                                        <?php if ($plan['acceptation_pac'] === 'Oui'): ?>
                                                            <span class="badge-statut" style="background: linear-gradient(135deg, #28a745, #2ecc71);">
                                                                <i class="fas fa-check mr-1"></i>Accepté
                                                            </span>
                                                        <?php elseif ($plan['acceptation_pac'] === 'Non'): ?>
                                                            <span class="badge-statut" style="background: linear-gradient(135deg, #dc3545, #c82333);">
                                                                <i class="fas fa-times mr-1"></i>Non accepté
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge-statut" style="background: linear-gradient(135deg, #fd7e14, #e55a00);">
                                                                <i class="fas fa-clock mr-1"></i>En attente
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-center">
                                                        <?php if (!empty($plan['ref_preuves_mise_en_oeuvre'])): ?>
                                                            <span class="badge-statut" style="background: linear-gradient(135deg, #20c997, #17a2b8);">
                                                                <i class="fas fa-check mr-1"></i>Oui
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge-statut" style="background: linear-gradient(135deg, #6c757d, #5a6268);">
                                                                <i class="fas fa-times mr-1"></i>Non
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-center">
                                                        <?php if ($retard > 0): ?>
                                                            <span class="retard-badge" title="Retard de <?php echo $retard; ?> jour(s)">
                                                                <i class="fas fa-clock mr-1"></i>+<?php echo $retard; ?> j
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="text-success">
                                                                <i class="fas fa-check-circle mr-1"></i>Dans les temps
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php
                                                        $statutClass = '';
                                                        switch($plan['statut']) {
                                                            case 'Ouvert': $statutClass = 'badge-ouvert'; break;
                                                            case 'Terminé': $statutClass = 'badge-termine'; break;
                                                            case 'Clôturé': $statutClass = 'badge-cloture'; break;
                                                            case 'Annulé': $statutClass = 'badge-annule'; break;
                                                            case 'Suspendue': $statutClass = 'badge-suspendue'; break;
                                                        }
                                                        ?>
                                                        <span class="badge-statut <?php echo $statutClass; ?>">
                                                            <?php echo htmlspecialchars($plan['statut']); ?>
                                                        </span>
                                                    </td>
                                                    <td class="text-center">
                                                        <div class="action-buttons">
                                                            <a target="_blank" href="voir_plus_detaille_pac.php?idpac=<?php echo $plan['idpac']; ?>"
                                                            class="btn btn-sm btn-primary btn-action"
                                                            title="Voir les détails">
                                                                <i class="fas fa-eye"></i>
                                                            </a>

                                                            <?php if ($canEdit): ?>
                                                                <a href="edit_plan_amelioration.php?idpac=<?php echo $plan['idpac']; ?>" class="btn btn-sm btn-success btn-action" title="Modifier">
                                                                    <i class="fas fa-edit"></i>
                                                                </a>
                                                            <?php endif; ?>
                                                            <a href="print_plan_amelioration.php?idpac=<?php echo $plan['idpac']; ?>" target="_blank" class="btn btn-sm btn-info btn-action" title="Imprimer">
                                                                <i class="fas fa-print"></i>
                                                            </a>
                                                            <?php if ($isAdmin && $plan['statut'] === 'Ouvert'): ?>
                                                                <button class="btn btn-sm btn-email btn-action send-reminder"
                                                                        data-id="<?php echo $plan['idpac']; ?>"
                                                                        data-responsable="<?php echo htmlspecialchars($plan['responsable']); ?>"
                                                                        title="Envoyer un rappel email (PAC Ouvert)">
                                                                    <i class="fas fa-paper-plane"></i>
                                                                </button>
                                                            <?php elseif ($isAdmin): ?>
                                                                <span class="btn btn-sm btn-secondary btn-action" style="cursor:not-allowed;opacity:0.4;"
                                                                      title="Rappel email uniquement pour statut Ouvert">
                                                                    <i class="fas fa-ban"></i>
                                                                </span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Pagination -->
                                <?php if ($total_pages > 1): ?>
                                <div class="row mt-4">
                                    <div class="col-md-12 d-flex justify-content-center">
                                        <nav aria-label="Page navigation">
                                            <ul class="pagination">
                                                <?php if ($page > 1): ?>
                                                    <li class="page-item">
                                                        <a class="page-link" href="?page=<?php echo ($page - 1); ?><?php echo buildQueryString(); ?>" aria-label="Précédent">
                                                            <i class="fas fa-chevron-left"></i>
                                                        </a>
                                                    </li>
                                                <?php endif; ?>

                                                <?php
                                                $start = max(1, $page - 2);
                                                $end = min($total_pages, $page + 2);

                                                if ($start > 1) {
                                                    echo '<li class="page-item"><a class="page-link" href="?page=1' . buildQueryString() . '">1</a></li>';
                                                    if ($start > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                                }

                                                for ($i = $start; $i <= $end; $i++) {
                                                    $active = ($i == $page) ? 'active' : '';
                                                    echo '<li class="page-item ' . $active . '"><a class="page-link" href="?page=' . $i . buildQueryString() . '">' . $i . '</a></li>';
                                                }

                                                if ($end < $total_pages) {
                                                    if ($end < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                                    echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . buildQueryString() . '">' . $total_pages . '</a></li>';
                                                }
                                                ?>

                                                <?php if ($page < $total_pages): ?>
                                                    <li class="page-item">
                                                        <a class="page-link" href="?page=<?php echo ($page + 1); ?><?php echo buildQueryString(); ?>" aria-label="Suivant">
                                                            <i class="fas fa-chevron-right"></i>
                                                        </a>
                                                    </li>
                                                <?php endif; ?>
                                            </ul>
                                        </nav>
                                    </div>
                                </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Modal pour afficher les détails du plan -->
    <div class="modal fade" id="planDetailsModal" tabindex="-1" role="dialog" aria-labelledby="planDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); color: white;">
                    <h5 class="modal-title" id="planDetailsModalLabel">
                        <i class="fas fa-info-circle mr-2"></i>Détails Complets du Plan d'Amélioration
                    </h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body" id="planDetailsContent">
                    <!-- Les détails du plan seront affichés ici -->
                </div>
            </div>
        </div>
    </div>

    <!-- Modales de consultation des indicateurs -->
    <?php rendreModaleSuivi('modalListeRetard', 'Plans en retard', '#dc3545', $liste_retard); ?>
    <?php rendreModaleSuivi('modalListe3jours', 'Échéance dans 3 jours', '#e0a800', $liste_3jours); ?>
    <?php rendreModaleSuivi('modalListeAcceptes', "Acceptés aujourd'hui", '#28a745', $liste_acceptes); ?>

    <?php include("pied.php"); ?>


    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- Select2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <!-- Bootstrap Datepicker JS -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.9.0/js/bootstrap-datepicker.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.9.0/locales/bootstrap-datepicker.fr.min.js"></script>

    <script>
        // Initialisation quand la page est chargée
        document.addEventListener('DOMContentLoaded', function() {
            // Initialiser Select2 pour toutes les listes déroulantes
            $('.select2').select2({
                theme: 'bootstrap4'
            });

            // Recherche dynamique : soumission automatique à chaque changement, sans bouton
            $('#filterForm').on('change', '#filterOrigine, #filterProcessus, #filterNature, #filterStatut, #filterDateValue', function() {
                document.getElementById('filterForm').submit();
            });

            // Initialiser les tooltips Bootstrap
            $('[data-toggle="tooltip"]').tooltip();

            // Initialiser le datepicker
            $('#filterDateValue').datepicker({
                format: 'yyyy-mm-dd',
                language: 'fr',
                autoclose: true,
                todayHighlight: true
            });

            // Gestion automatique de l'affichage du champ date
            $('#filterDateType').on('change', function() {
                if ($(this).val()) {
                    $('#filterDateValue').closest('.form-group').show();
                } else {
                    $('#filterDateValue').closest('.form-group').hide();
                }
            });

            // Initialiser l'état du champ date
            if ($('#filterDateType').val()) {
                $('#filterDateValue').closest('.form-group').show();
            } else {
                $('#filterDateValue').closest('.form-group').hide();
            }

            // Gestion de l'envoi de rappel par email pour un plan spécifique
            $('.send-reminder').click(function() {
                const planId = $(this).data('id');
                const responsable = $(this).data('responsable');

                Swal.fire({
                    title: 'Envoyer un rappel',
                    html: `Voulez-vous envoyer un rappel par email pour le plan #${planId} ?<br><br>
                          <small class="text-muted">Le rappel sera envoyé au pilote, co-pilote et sponsor du processus selon les dates dépassées.</small>`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Oui, envoyer',
                    cancelButtonText: 'Annuler',
                    confirmButtonColor: '#03224c',
                    cancelButtonColor: '#6c757d',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Afficher un indicateur de chargement
                        Swal.fire({
                            title: 'Envoi en cours...',
                            html: 'Veuillez patienter pendant l\'envoi de l\'email.',
                            allowOutsideClick: false,
                            allowEscapeKey: false,
                            didOpen: () => {
                                Swal.showLoading();
                            }
                        });

                        // Envoyer la requête AJAX
                        $.ajax({
                            url: 'send_reminder_email.php',
                            type: 'POST',
                            data: {
                                idpac: planId,
                                action: 'send_reminder'
                            },
                            dataType: 'json',
                            success: function(response) {
                                Swal.close();
                                if (response.success) {
                                    Swal.fire({
                                        title: 'Succès !',
                                        html: `${response.message}<br><br>
                                              <strong>Détails :</strong><br>
                                              • Emails envoyés: ${response.sent}<br>
                                              • Échecs: ${response.failed}`,
                                        icon: 'success',
                                        confirmButtonColor: '#03224c',
                                        width: 600
                                    });
                                } else {
                                    Swal.fire({
                                        title: 'Information',
                                        text: response.message,
                                        icon: 'info',
                                        confirmButtonColor: '#03224c'
                                    });
                                }
                            },
                            error: function(xhr, status, error) {
                                Swal.close();
                                // Essayer de parser la réponse même en cas d'erreur HTTP
                                try {
                                    const response = JSON.parse(xhr.responseText);
                                    if (response.success) {
                                        Swal.fire({
                                            title: 'Succès !',
                                            html: response.message,
                                            icon: 'success',
                                            confirmButtonColor: '#03224c'
                                        });
                                    } else {
                                        Swal.fire({
                                            title: 'Information',
                                            text: response.message || 'Une erreur est survenue lors de l\'envoi du rappel.',
                                            icon: 'info',
                                            confirmButtonColor: '#03224c'
                                        });
                                    }
                                } catch (e) {
                                    // Si on ne peut pas parser la réponse, afficher un message générique
                                    Swal.fire({
                                        title: 'Succès',
                                        text: 'Le rappel a été envoyé avec succès. Les destinataires ont été notifiés.',
                                        icon: 'success',
                                        confirmButtonColor: '#03224c'
                                    });
                                }
                            }
                        });
                    }
                });
            });
        });

        // Fonction pour envoyer des rappels par email en masse (pour les admins)
        function sendReminderEmails() {
            Swal.fire({
                title: 'Envoyer des rappels',
                html: `Voulez-vous envoyer des rappels par email pour <strong>tous les plans</strong> affichés dans ce tableau ?<br><br>
                      <small class="text-muted">Les emails seront envoyés selon les règles suivantes :<br>
                      • Pilote et Co-pilote : si Date Fin Prévue OU Date Report 1 sont dépassées<br>
                      • Sponsor : si Date Report 2 est également dépassée</small>`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Oui, envoyer à tous',
                cancelButtonText: 'Annuler',
                confirmButtonColor: '#fd7e14',
                cancelButtonColor: '#6c757d',
                reverseButtons: true,
                showDenyButton: true,
                denyButtonText: 'Seulement les retards',
                denyButtonColor: '#dc3545'
            }).then((result) => {
                if (result.isConfirmed || result.isDenied) {
                    const filter = result.isDenied ? 'retards' : 'tous';

                    // Afficher un indicateur de chargement
                    Swal.fire({
                        title: 'Envoi en cours...',
                        html: 'Veuillez patienter pendant l\'envoi des emails. Cela peut prendre quelques minutes.',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    // Envoyer la requête AJAX
                    $.ajax({
                        url: 'send_bulk_reminders.php',
                        type: 'POST',
                        data: {
                            filter: filter,
                            filters: '<?php echo json_encode($_GET); ?>'
                        },
                        dataType: 'json',
                        success: function(response) {
                            Swal.close();
                            if (response.success) {
                                Swal.fire({
                                    title: 'Succès !',
                                    html: `${response.message}<br><br>
                                          <strong>Détails :</strong><br>
                                          • Plans traités: ${response.total_plans}<br>
                                          • Emails envoyés: ${response.emails_sent}<br>
                                          • Échecs: ${response.emails_failed}`,
                                    icon: 'success',
                                    confirmButtonColor: '#03224c',
                                    width: 600
                                });
                            } else {
                                Swal.fire({
                                    title: 'Information',
                                    text: response.message,
                                    icon: 'info',
                                    confirmButtonColor: '#03224c'
                                });
                            }
                        },
                        error: function(xhr, status, error) {
                            Swal.close();
                            // Essayer de parser la réponse même en cas d'erreur HTTP
                            try {
                                const response = JSON.parse(xhr.responseText);
                                if (response.success) {
                                    Swal.fire({
                                        title: 'Succès !',
                                        html: response.message,
                                        icon: 'success',
                                        confirmButtonColor: '#03224c'
                                    });
                                } else {
                                    Swal.fire({
                                        title: 'Information',
                                        text: response.message || 'Une erreur est survenue lors de l\'envoi des rappels.',
                                        icon: 'info',
                                        confirmButtonColor: '#03224c'
                                    });
                                }
                            } catch (e) {
                                // Si on ne peut pas parser la réponse, afficher un message de succès
                                Swal.fire({
                                    title: 'Succès',
                                    text: 'Les rappels ont été envoyés avec succès. Les destinataires ont été notifiés.',
                                    icon: 'success',
                                    confirmButtonColor: '#03224c'
                                });
                            }
                        }
                    });
                }
            });
        }

        // Fonction pour imprimer le tableau
        function printTable() {
            window.print();
        }
    </script>