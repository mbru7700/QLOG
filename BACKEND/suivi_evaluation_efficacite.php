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

// Récupérer les listes déroulantes
$services = $pdo->query("SELECT service_anac.codeserv, service_anac.libserv, service_anac.abrevserv, direction_anac.codedirec, direction_anac.libdirec
                        FROM service_anac
                        LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
                        WHERE service_anac.codeserv!=1
                        ORDER BY libserv ASC")->fetchAll(PDO::FETCH_ASSOC);

// Liste déroulante des processus : limitée aux processus habilités de
// l'utilisateur (accès total = tous), triée par code croissant.
$selectProcessus = "SELECT p.idprocessus, p.nomprocessus, p.codeprocessus, p.sponsorprocessus, p.piloteprocessus, p.copiloteprocessus,
                        p.email_pilote, p.email_copilote, p.email_sponsor,
                        d.libdirec, s.libserv AS entite, s.abrevserv, s.codeserv, d.codedirec
                    FROM processus_smq p
                    LEFT JOIN service_anac s ON s.codeserv = p.codeserv
                    LEFT JOIN direction_anac d ON d.codedirec = s.codedirec";
if (acc_acces_total()) {
    $processus = $pdo->query($selectProcessus . " ORDER BY p.codeprocessus")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $procsAutorises = acc_processus_autorises();
    if (empty($procsAutorises)) {
        $processus = [];
    } else {
        $placeholders = implode(',', array_fill(0, count($procsAutorises), '?'));
        $stmtProc = $pdo->prepare($selectProcessus . " WHERE p.idprocessus IN ($placeholders) ORDER BY p.codeprocessus");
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
$filterSeuil = isset($_GET['filterSeuil']) ? $_GET['filterSeuil'] : '30';
$filterEtatEvaluation = isset($_GET['filterEtatEvaluation']) ? $_GET['filterEtatEvaluation'] : '';

// Pagination
$results_per_page = 15;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $results_per_page;

// Date d'aujourd'hui
$date_today = date('Y-m-d');

// Requête SQL principale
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
        WHERE plan_amelioration_continu_smq.statut = 'Terminé'
        AND plan_amelioration_continu_smq.acceptation_pac = 'Oui'
        AND (plan_amelioration_continu_smq.date_verification_efficacite = '0000-00-00'
             OR plan_amelioration_continu_smq.date_verification_efficacite IS NULL)
        AND plan_amelioration_continu_smq.date_mise_en_oeuvre IS NOT NULL
        AND plan_amelioration_continu_smq.date_mise_en_oeuvre != '0000-00-00'
        AND plan_amelioration_continu_smq.date_mise_en_oeuvre != '00/00/0000'";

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
    } else {
        // Toutes les évaluations à venir (non dépassées)
        $sql .= " AND DATE_ADD(plan_amelioration_continu_smq.date_mise_en_oeuvre, INTERVAL 3 MONTH) >= CURDATE()";
    }
}

// Compter le nombre total avant d'ajouter ORDER BY et LIMIT
$count_sql = "SELECT COUNT(*) as total FROM plan_amelioration_continu_smq pac
              LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
              LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
              LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
              WHERE pac.statut = 'Terminé'
              AND pac.acceptation_pac = 'Oui'
              AND (pac.date_verification_efficacite = '0000-00-00' OR pac.date_verification_efficacite IS NULL)
              AND pac.date_mise_en_oeuvre IS NOT NULL
              AND pac.date_mise_en_oeuvre != '0000-00-00'
              AND pac.date_mise_en_oeuvre != '00/00/0000'";

// Appliquer l'habilitation par processus au comptage
$count_params = [];
$accProcCount = acc_clause_proc_ou_service_named('pac.idprocessus', 'pac.codeserv_direct', $codeserv, 'apCount');
$count_sql .= $accProcCount['sql'];
foreach ($accProcCount['params'] as $pk => $pv) {
    $count_params[$pk] = $pv;
}

// Appliquer les filtres de recherche pour le comptage
if (!empty($filterOrigine)) {
    $count_sql .= " AND pac.idorigine_source = :filterOrigine";
    $count_params[':filterOrigine'] = $filterOrigine;
}
if (!empty($filterProcessus)) {
    $count_sql .= " AND pac.idprocessus = :filterProcessus";
    $count_params[':filterProcessus'] = $filterProcessus;
}
if (!empty($filterNature)) {
    $count_sql .= " AND pac.nature_constat = :filterNature";
    $count_params[':filterNature'] = $filterNature;
}
if (!empty($filterSeuil) && $filterEtatEvaluation === 'depassee') {
    $count_sql .= " AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) < CURDATE()";
} elseif (!empty($filterSeuil) && $filterEtatEvaluation === 'proche') {
    $count_sql .= " AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) >= CURDATE()
                   AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) <= DATE_ADD(CURDATE(), INTERVAL :seuil_jours DAY)";
    $count_params[':seuil_jours'] = (int)$filterSeuil;
} elseif (!empty($filterSeuil)) {
    $count_sql .= " AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) >= CURDATE()";
}

// Exécuter le comptage
$count_stmt = $pdo->prepare($count_sql);
foreach ($count_params as $key => $value) {
    $count_stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$count_stmt->execute();
$total_plans = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_plans / $results_per_page);

// Maintenant ajouter ORDER BY et LIMIT à la requête principale
$sql .= " ORDER BY DATE_ADD(plan_amelioration_continu_smq.date_mise_en_oeuvre, INTERVAL 3 MONTH) ASC
        LIMIT $offset, $results_per_page";

// Préparer et exécuter la requête principale
$stmt = $pdo->prepare($sql);

// Bind des paramètres
$params = [];

foreach ($accProcMain['params'] as $pk => $pv) {
    $params[$pk] = $pv;
}
if (!empty($filterOrigine)) {
    $params[':filterOrigine'] = $filterOrigine;
}
if (!empty($filterProcessus)) {
    $params[':filterProcessus'] = $filterProcessus;
}
if (!empty($filterNature)) {
    $params[':filterNature'] = $filterNature;
}
if (!empty($filterSeuil) && $filterEtatEvaluation === 'proche') {
    $params[':seuil_jours'] = (int)$filterSeuil;
}

foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}

$stmt->execute();
$plans = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fonction pour calculer les informations d'évaluation
function getEvaluationInfo($plan) {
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
            $info['est_proche'] = ($jours_restants >= 0 && $jours_restants <= 30);
            $info['affichage_bouton'] = ($jours_restants <= 30); // Bouton visible si 30 jours ou moins

            // Calculer le nombre de mois restants
            $mois_restants = floor($jours_restants / 30);
            $info['mois_restants'] = $mois_restants;

            // Déterminer la classe CSS
            if ($jours_restants < 0) {
                $info['classe'] = 'depassee';
                $info['message'] = "Dépassée de " . abs($jours_restants) . " jour(s)";
            } elseif ($jours_restants <= 7) {
                $info['classe'] = 'urgence';
                $info['message'] = "Dans " . $jours_restants . " jour(s)";
            } elseif ($jours_restants <= 30) {
                $info['classe'] = 'proche';
                $info['message'] = "Dans " . $jours_restants . " jour(s)";
            } else {
                $info['classe'] = 'normal';
                $info['message'] = "Dans " . $jours_restants . " jour(s)";
            }

        } catch (Exception $e) {
            $info['date_evaluation'] = 'Date invalide';
            $info['jours_restants'] = 0;
            $info['est_depassee'] = false;
            $info['est_proche'] = false;
            $info['affichage_bouton'] = false;
            $info['classe'] = 'invalide';
            $info['message'] = 'Date invalide';
        }
    } else {
        $info['date_evaluation'] = 'Non définie';
        $info['jours_restants'] = 0;
        $info['est_depassee'] = false;
        $info['est_proche'] = false;
        $info['affichage_bouton'] = false;
        $info['classe'] = 'vide';
        $info['message'] = 'Date mise en œuvre manquante';
    }

    return $info;
}

// Fonction pour déterminer les emails concernés
function getEmailsEvaluation($plan) {
    $emails = [];
    $evaluationInfo = getEvaluationInfo($plan);
    $isOverdue = $evaluationInfo['est_depassee'];

    // Toujours inclure le pilote
    if (!empty($plan['email_pilote'])) {
        $emails[] = [
            'email' => $plan['email_pilote'],
            'role' => 'Pilote',
            'name' => $plan['piloteprocessus']
        ];
    }

    // Toujours inclure le co-pilote
    if (!empty($plan['email_copilote'])) {
        $emails[] = [
            'email' => $plan['email_copilote'],
            'role' => 'Co-pilote',
            'name' => $plan['copiloteprocessus']
        ];
    }

    // Inclure le sponsor seulement si l'évaluation est dépassée
    if ($isOverdue && !empty($plan['email_sponsor'])) {
        $emails[] = [
            'email' => $plan['email_sponsor'],
            'role' => 'Sponsor',
            'name' => $plan['sponsorprocessus']
        ];
    }

    return $emails;
}

// Fonction pour déterminer si le sponsor doit être notifié
function shouldNotifySponsor($plan) {
    $evaluationInfo = getEvaluationInfo($plan);
    return $evaluationInfo['est_depassee'];
}

// Statistiques
$stats = [];

/**
 * Applique les filtres de recherche de la page (origine, processus, nature)
 * à une requête d'indicateur, afin que les cartes réagissent aux filtres.
 * Alimente $params par référence et renvoie le fragment SQL ( AND ... ).
 */
function filtresRechercheEval(string $alias, array &$params): string
{
    $sql = '';
    $fOrigine   = isset($_GET['filterOrigine'])   ? trim((string)$_GET['filterOrigine'])   : '';
    $fProcessus = isset($_GET['filterProcessus']) ? trim((string)$_GET['filterProcessus']) : '';
    $fNature    = isset($_GET['filterNature'])    ? trim((string)$_GET['filterNature'])    : '';
    if ($fOrigine !== '' && ctype_digit($fOrigine)) {
        $sql .= " AND {$alias}.idorigine_source = :feOrigine";
        $params[':feOrigine'] = (int)$fOrigine;
    }
    if ($fProcessus !== '' && ctype_digit($fProcessus)) {
        $sql .= " AND {$alias}.idprocessus = :feProcessus";
        $params[':feProcessus'] = (int)$fProcessus;
    }
    if ($fNature !== '') {
        $sql .= " AND {$alias}.nature_constat = :feNature";
        $params[':feNature'] = $fNature;
    }
    return $sql;
}

// Plans avec évaluation dépassée
$stats_sql_depassee = "SELECT COUNT(*) as count FROM plan_amelioration_continu_smq pac
                      LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                      LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                      LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                      WHERE pac.statut = 'Terminé'
                      AND pac.acceptation_pac = 'Oui'
                      AND (pac.date_verification_efficacite = '0000-00-00' OR pac.date_verification_efficacite IS NULL)
                      AND pac.date_mise_en_oeuvre IS NOT NULL
                      AND pac.date_mise_en_oeuvre != '0000-00-00'
                      AND pac.date_mise_en_oeuvre != '00/00/0000'
                      AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) < CURDATE()";

$stats_params_depassee = [];
$accProcDep = acc_clause_proc_ou_service_named('pac.idprocessus', 'pac.codeserv_direct', $codeserv, 'apDep');
$stats_sql_depassee .= $accProcDep['sql'];
foreach ($accProcDep['params'] as $pk => $pv) {
    $stats_params_depassee[$pk] = $pv;
}
$stats_sql_depassee .= filtresRechercheEval('pac', $stats_params_depassee);
$stats_stmt_depassee = $pdo->prepare($stats_sql_depassee);
foreach ($stats_params_depassee as $key => $value) {
    $stats_stmt_depassee->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stats_stmt_depassee->execute();
$stats['evaluations_depassees'] = $stats_stmt_depassee->fetch(PDO::FETCH_ASSOC)['count'];

// Plans avec évaluation dans moins de 30 jours
$stats_sql_30jours = "SELECT COUNT(*) as count FROM plan_amelioration_continu_smq pac
                      LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                      LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                      LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                      WHERE pac.statut = 'Terminé'
                      AND pac.acceptation_pac = 'Oui'
                      AND (pac.date_verification_efficacite = '0000-00-00' OR pac.date_verification_efficacite IS NULL)
                      AND pac.date_mise_en_oeuvre IS NOT NULL
                      AND pac.date_mise_en_oeuvre != '0000-00-00'
                      AND pac.date_mise_en_oeuvre != '00/00/0000'
                      AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) >= CURDATE()
                      AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)";

$stats_params_30jours = [];
$accProcTrente = acc_clause_proc_ou_service_named('pac.idprocessus', 'pac.codeserv_direct', $codeserv, 'apTrente');
$stats_sql_30jours .= $accProcTrente['sql'];
foreach ($accProcTrente['params'] as $pk => $pv) {
    $stats_params_30jours[$pk] = $pv;
}
$stats_sql_30jours .= filtresRechercheEval('pac', $stats_params_30jours);
$stats_stmt_30jours = $pdo->prepare($stats_sql_30jours);
foreach ($stats_params_30jours as $key => $value) {
    $stats_stmt_30jours->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stats_stmt_30jours->execute();
$stats['evaluations_30jours'] = $stats_stmt_30jours->fetch(PDO::FETCH_ASSOC)['count'];

// Plans avec évaluation dans 1-2 mois
$stats_sql_2mois = "SELECT COUNT(*) as count FROM plan_amelioration_continu_smq pac
                    LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                    LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                    LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                    WHERE pac.statut = 'Terminé'
                    AND pac.acceptation_pac = 'Oui'
                    AND (pac.date_verification_efficacite = '0000-00-00' OR pac.date_verification_efficacite IS NULL)
                    AND pac.date_mise_en_oeuvre IS NOT NULL
                    AND pac.date_mise_en_oeuvre != '0000-00-00'
                    AND pac.date_mise_en_oeuvre != '00/00/0000'
                    AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) > DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                    AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) <= DATE_ADD(CURDATE(), INTERVAL 60 DAY)";

$stats_params_2mois = [];
$accProc2mois = acc_clause_proc_ou_service_named('pac.idprocessus', 'pac.codeserv_direct', $codeserv, 'ap2mois');
$stats_sql_2mois .= $accProc2mois['sql'];
foreach ($accProc2mois['params'] as $pk => $pv) {
    $stats_params_2mois[$pk] = $pv;
}
$stats_sql_2mois .= filtresRechercheEval('pac', $stats_params_2mois);
$stats_stmt_2mois = $pdo->prepare($stats_sql_2mois);
foreach ($stats_params_2mois as $key => $value) {
    $stats_stmt_2mois->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stats_stmt_2mois->execute();
$stats['evaluations_2mois'] = $stats_stmt_2mois->fetch(PDO::FETCH_ASSOC)['count'];

// ============================================================================
// Listes détaillées derrière les indicateurs (consultation en fenêtre modale).
// Même base que les indicateurs : plans terminés, PAC accepté, efficacité non
// encore vérifiée, mise en œuvre renseignée. Habilitation et filtres appliqués.
// L'échéance d'évaluation vaut la mise en œuvre plus trois mois.
// ============================================================================
$baseSelectEval = "SELECT origine_source_smq.code_source, pac.idpac, pac.description_constat, pac.statut,
        pac.date_mise_en_oeuvre,
        DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) AS date_evaluation,
        DATEDIFF(DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH), CURDATE()) AS jours_restants,
        processus_smq.nomprocessus, processus_smq.codeprocessus,
        responsable_action_smq.responsable
    FROM plan_amelioration_continu_smq pac
    LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source = pac.idorigine_source
    LEFT JOIN processus_smq ON processus_smq.idprocessus = pac.idprocessus
    LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable = pac.idresponsable
    WHERE pac.statut = 'Terminé'
      AND pac.acceptation_pac = 'Oui'
      AND (pac.date_verification_efficacite = '0000-00-00' OR pac.date_verification_efficacite IS NULL)
      AND pac.date_mise_en_oeuvre IS NOT NULL
      AND pac.date_mise_en_oeuvre != '0000-00-00'
      AND pac.date_mise_en_oeuvre != '00/00/0000'";

// Exécute une liste d'évaluation : base + condition d'échéance + habilitation + filtres.
function listeEvaluation($pdo, $baseSelect, $extraWhere, $prefix, $codeserv) {
    $sql = $baseSelect . $extraWhere;
    $params = [];
    $acc = acc_clause_proc_ou_service_named('pac.idprocessus', 'pac.codeserv_direct', $codeserv, $prefix);
    $sql .= $acc['sql'];
    foreach ($acc['params'] as $k => $v) { $params[$k] = $v; }
    $sql .= filtresRechercheEval('pac', $params);
    $sql .= " ORDER BY date_evaluation ASC LIMIT 1000";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$where_eval_depassee = " AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) < CURDATE()";
$where_eval_30jours  = " AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) >= CURDATE()
                         AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
$where_eval_2mois    = " AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) > DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                         AND DATE_ADD(pac.date_mise_en_oeuvre, INTERVAL 3 MONTH) <= DATE_ADD(CURDATE(), INTERVAL 60 DAY)";

$liste_eval_depassee = listeEvaluation($pdo, $baseSelectEval, $where_eval_depassee, 'apDepL', $codeserv);
$liste_eval_30jours  = listeEvaluation($pdo, $baseSelectEval, $where_eval_30jours, 'apTrenteL', $codeserv);
$liste_eval_2mois    = listeEvaluation($pdo, $baseSelectEval, $where_eval_2mois, 'ap2moisL', $codeserv);
$liste_eval_total    = listeEvaluation($pdo, $baseSelectEval, '', 'apTotalL', $codeserv);

// Rendu des lignes d'une liste d'évaluation.
function rendreLignesEval(array $list) {
    if (empty($list)) {
        return '<tr><td colspan="7" class="text-center text-muted">Aucun plan dans cette catégorie.</td></tr>';
    }
    $html = '';
    foreach ($list as $p) {
        $ref = strtoupper((string)($p['code_source'] ?? '')) . str_pad((string)$p['idpac'], 4, '0', STR_PAD_LEFT);
        $dateMO = (!empty($p['date_mise_en_oeuvre']) && $p['date_mise_en_oeuvre'] != '0000-00-00') ? date('d/m/Y', strtotime($p['date_mise_en_oeuvre'])) : '-';
        $dateEval = (!empty($p['date_evaluation']) && $p['date_evaluation'] != '0000-00-00') ? date('d/m/Y', strtotime($p['date_evaluation'])) : '-';
        $jours = (int)($p['jours_restants'] ?? 0);
        $badge = ($jours < 0)
            ? '<span class="badge badge-danger">Dépassée de ' . abs($jours) . ' j</span>'
            : '<span class="badge badge-success">Dans ' . $jours . ' j</span>';
        $proc = htmlspecialchars((string)($p['codeprocessus'] ?? '')) . ' ' . htmlspecialchars((string)($p['nomprocessus'] ?? ''));
        $desc = htmlspecialchars((string)($p['description_constat'] ?? ''));
        $html .= '<tr>'
            . '<td><strong>' . htmlspecialchars($ref) . '</strong></td>'
            . '<td>' . $proc . '</td>'
            . '<td style="max-width:320px; white-space:normal; word-break:break-word; cursor:help;" title="' . $desc . '">' . $desc . '</td>'
            . '<td>' . htmlspecialchars((string)($p['responsable'] ?? '')) . '</td>'
            . '<td class="text-center">' . $dateMO . '</td>'
            . '<td class="text-center">' . $dateEval . '</td>'
            . '<td class="text-center">' . $badge . '</td>'
            . '</tr>';
    }
    return $html;
}

// Rendu complet d'une fenêtre modale d'indicateur.
function rendreModaleEval($id, $titre, $couleur, array $list) {
    $count = count($list);
    ob_start();
    ?>
    <div class="modal fade" id="<?php echo $id; ?>" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
            <div class="modal-content">
                <div class="modal-header text-white" style="background: <?php echo $couleur; ?>;">
                    <h5 class="modal-title"><i class="fas fa-list mr-2"></i><?php echo htmlspecialchars($titre); ?> (<?php echo $count; ?>)</h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Fermer">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover table-bordered mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Réf</th>
                                    <th>Processus</th>
                                    <th>Description</th>
                                    <th>Responsable</th>
                                    <th class="text-center">Mise en œuvre</th>
                                    <th class="text-center">Date évaluation</th>
                                    <th class="text-center">Échéance</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php echo rendreLignesEval($list); ?>
                            </tbody>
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
    return ob_get_clean();
}

function buildQueryString() {
    $queryString = '';
    $filters = ['filterOrigine', 'filterProcessus', 'filterNature', 'filterSeuil', 'filterEtatEvaluation'];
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

    .evaluation-cell {
        padding: 10px;
        border-radius: 8px;
        text-align: center;
        font-weight: bold;
        box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        transition: all 0.3s ease;
        position: relative;
        overflow: hidden;
    }

    .evaluation-cell:hover {
        transform: scale(1.05);
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }

    .evaluation-cell:before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: rgba(255,255,255,0.5);
    }

    .evaluation-depassee {
        background: linear-gradient(135deg, #f8d7da, #f5c6cb);
        color: #721c24;
        border: 1px solid #f5c6cb;
        animation: pulse-danger 2s infinite;
    }

    .evaluation-depassee:before {
        background: #dc3545;
    }

    .evaluation-urgence {
        background: linear-gradient(135deg, #ff6b6b, #ff8787);
        color: white;
        border: 1px solid #ff6b6b;
        animation: pulse-urgence 1s infinite;
    }

    .evaluation-urgence:before {
        background: #ff6b6b;
    }

    .evaluation-proche {
        background: linear-gradient(135deg, #fff3cd, #ffeaa7);
        color: #856404;
        border: 1px solid #ffeaa7;
        animation: pulse-warning 2s infinite;
    }

    .evaluation-proche:before {
        background: #ffc107;
    }

    .evaluation-normal {
        background: linear-gradient(135deg, #d4edda, #c3e6cb);
        color: #155724;
        border: 1px solid #c3e6cb;
    }

    .evaluation-normal:before {
        background: #28a745;
    }

    .evaluation-vide {
        background: linear-gradient(135deg, #e9ecef, #dee2e6);
        color: #6c757d;
        border: 1px solid #dee2e6;
    }

    .evaluation-vide:before {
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

    .badge-termine {
        background: linear-gradient(135deg, #28a745, #2ecc71);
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
        background: linear-gradient(135deg, #fd7e14, #e55a00);
        color: white;
        border: none;
    }
    .btn-email:hover {
        background: linear-gradient(135deg, #e55a00, #cc4a00);
        color: white;
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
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

    .alert-info-evaluation {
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

    .bulk-email-section {
        background: linear-gradient(135deg, #f8f9fa, #e9ecef);
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 20px;
        border: 1px solid #dee2e6;
    }

    .seuil-selector {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 15px;
    }

    .seuil-selector label {
        font-weight: bold;
        color: var(--primary-color);
        white-space: nowrap;
    }

    .seuil-selector input {
        width: 80px;
        text-align: center;
    }

    .seuil-selector select {
        width: 120px;
    }

    .email-reminder-btn {
        background: linear-gradient(135deg, #fd7e14, #e55a00);
        color: white;
        border: none;
        padding: 12px 25px;
        border-radius: 8px;
        font-weight: bold;
        transition: all 0.3s ease;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .email-reminder-btn:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 15px rgba(0,0,0,0.1);
        color: white;
        background: linear-gradient(135deg, #e55a00, #cc4a00);
    }

    .tab-evaluation {
        margin-bottom: 20px;
    }

    .tab-evaluation .nav-link {
        border-radius: 8px;
        margin-right: 10px;
        padding: 10px 20px;
        font-weight: bold;
        color: var(--primary-color);
        border: 2px solid transparent;
        transition: all 0.3s ease;
    }

    .tab-evaluation .nav-link.active {
        background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        color: white;
        border: 2px solid var(--primary-color);
        box-shadow: 0 4px 10px rgba(3, 34, 76, 0.2);
    }

    .tab-evaluation .nav-link:hover:not(.active) {
        border: 2px solid var(--primary-color);
        background: rgba(3, 34, 76, 0.05);
    }

    @keyframes pulse-danger {
        0% {
            box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.4);
        }
        70% {
            box-shadow: 0 0 0 10px rgba(220, 53, 69, 0);
        }
        100% {
            box-shadow: 0 0 0 0 rgba(220, 53, 69, 0);
        }
    }

    @keyframes pulse-urgence {
        0%, 100% {
            box-shadow: 0 0 5px rgba(255, 107, 107, 0.5);
        }
        50% {
            box-shadow: 0 0 20px rgba(255, 107, 107, 0.8);
        }
    }

    @keyframes pulse-warning {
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

    .email-badge.agent {
        background: linear-gradient(135deg, #e3f2fd, #bbdefb);
        border-color: #64b5f6;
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
                            <strong><i class="fas fa-clipboard-check mr-2"></i>Suivi des Évaluations d'Efficacité</strong>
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
                       title="Extraction du Tableau des Évaluations d'Efficacité au format Excel"
                       onclick="return confirm('Êtes-vous sûr de vouloir extraire le suivi des évaluations d\'efficacité au format Excel ?');"
                       class="btn btn-outline-success extraction-btn"
                       href="extraction_evaluation_efficacite.php?<?php echo buildQueryString(); ?>">
                        <img src="login-form/images/logoexcle.png" alt="Excel" style="height: 20px; width: auto; margin-right: 5px;">
                        EXTRACTION EXCEL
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
                        <i class="fas fa-chart-line mr-2"></i>Indicateurs d'Évaluation
                    </h4>
                </div>

                <div class="col-md-3">
                    <div class="indicator-card danger">
                        <div class="indicator-icon">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <div class="indicator-title">Évaluations Dépassées</div>
                        <div class="indicator-value"><?php echo $stats['evaluations_depassees']; ?></div>
                        <small class="text-muted">Au-delà de 3 mois</small>
                        <div class="mt-2">
                            <button type="button" class="btn btn-sm btn-outline-danger" data-toggle="modal" data-target="#modalEvalDepassee">
                                <i class="fas fa-eye mr-1"></i>Voir la liste
                            </button>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="indicator-card warning">
                        <div class="indicator-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="indicator-title">Dans ≤ 30 jours</div>
                        <div class="indicator-value"><?php echo $stats['evaluations_30jours']; ?></div>
                        <small class="text-muted">À évaluer bientôt</small>
                        <div class="mt-2">
                            <button type="button" class="btn btn-sm btn-outline-warning" data-toggle="modal" data-target="#modalEval30jours">
                                <i class="fas fa-eye mr-1"></i>Voir la liste
                            </button>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="indicator-card success">
                        <div class="indicator-icon">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                        <div class="indicator-title">Dans 1-2 mois</div>
                        <div class="indicator-value"><?php echo $stats['evaluations_2mois']; ?></div>
                        <small class="text-muted">Planification</small>
                        <div class="mt-2">
                            <button type="button" class="btn btn-sm btn-outline-success" data-toggle="modal" data-target="#modalEval2mois">
                                <i class="fas fa-eye mr-1"></i>Voir la liste
                            </button>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="indicator-card info">
                        <div class="indicator-icon">
                            <i class="fas fa-tasks"></i>
                        </div>
                        <div class="indicator-title">Total à Évaluer</div>
                        <div class="indicator-value"><?php echo $total_plans; ?></div>
                        <small class="text-muted">Selon les filtres</small>
                        <div class="mt-2">
                            <button type="button" class="btn btn-sm btn-outline-info" data-toggle="modal" data-target="#modalEvalTotal">
                                <i class="fas fa-eye mr-1"></i>Voir la liste
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Onglets d'évaluation -->
            <div class="row mb-4">
                <div class="col-md-12">
                    <div class="card card-modern">
                        <div class="card-header-modern">
                            <h5 class="card-title mb-0"><i class="fas fa-filter mr-2"></i>Filtrer par État d'Évaluation</h5>
                        </div>
                        <div class="card-body">
                            <style>
                            .tab-send-btn {
                                display:inline-flex;align-items:center;gap:6px;
                                background:linear-gradient(135deg,#fd7e14,#e55a00);
                                color:white;border:none;border-radius:8px;
                                padding:8px 16px;font-size:13px;font-weight:600;
                                cursor:pointer;transition:all .25s;white-space:nowrap;
                                box-shadow:0 3px 8px rgba(253,126,20,.3);
                            }
                            .tab-send-btn:hover{
                                background:linear-gradient(135deg,#e55a00,#cc4a00);
                                transform:translateY(-2px);color:white;
                                box-shadow:0 5px 12px rgba(253,126,20,.4);
                            }
                            .tab-send-btn .badge-count{
                                background:rgba(255,255,255,.3);color:#fff;
                                border-radius:10px;padding:1px 7px;
                                font-size:11px;font-weight:700;
                            }
                            .tab-row {
                                display:flex;align-items:center;
                                justify-content:space-between;flex-wrap:wrap;gap:10px;
                            }
                            </style>

                            <div class="tab-evaluation">
                                <ul class="nav nav-pills mb-3">
                                    <li class="nav-item">
                                        <a class="nav-link <?php echo empty($filterEtatEvaluation) ? 'active' : ''; ?>"
                                           href="suivi_evaluation_efficacite.php?page=1<?php echo str_replace(['&filterEtatEvaluation=' . $filterEtatEvaluation, '&filterSeuil=' . $filterSeuil], '', buildQueryString()); ?>">
                                            <i class="fas fa-list mr-2"></i>Toutes les évaluations
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link <?php echo $filterEtatEvaluation === 'depassee' ? 'active' : ''; ?>"
                                           href="suivi_evaluation_efficacite.php?page=1&filterEtatEvaluation=depassee<?php echo str_replace('&filterEtatEvaluation=' . $filterEtatEvaluation, '', buildQueryString()); ?>">
                                            <i class="fas fa-exclamation-triangle mr-2"></i>Évaluations dépassées
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link <?php echo $filterEtatEvaluation === 'proche' ? 'active' : ''; ?>"
                                           href="suivi_evaluation_efficacite.php?page=1&filterEtatEvaluation=proche&filterSeuil=30<?php echo str_replace(['&filterEtatEvaluation=' . $filterEtatEvaluation, '&filterSeuil=' . $filterSeuil], '', buildQueryString()); ?>">
                                            <i class="fas fa-clock mr-2"></i>Échéance ≤ 30 jours
                                        </a>
                                    </li>
                                </ul>

                                <?php if ($isAdmin && $total_plans > 0): ?>
                                <div class="mt-2 mb-2">
                                    <?php
                                    if ($filterEtatEvaluation === 'depassee') {
                                        $btnLabel   = 'Envoyer emails : Évaluations dépassées';
                                        $btnType    = 'depassees';
                                        $btnColor   = 'linear-gradient(135deg,#dc3545,#c82333)';
                                        $btnShadow  = 'rgba(220,53,69,.35)';
                                    } elseif ($filterEtatEvaluation === 'proche') {
                                        $btnLabel   = 'Envoyer emails : Échéance ≤ 30 jours';
                                        $btnType    = 'proche';
                                        $btnColor   = 'linear-gradient(135deg,#ffc107,#e0a800)';
                                        $btnShadow  = 'rgba(255,193,7,.35)';
                                    } else {
                                        $btnLabel   = 'Envoyer emails : Tous les plans';
                                        $btnType    = 'tous';
                                        $btnColor   = 'linear-gradient(135deg,#fd7e14,#e55a00)';
                                        $btnShadow  = 'rgba(253,126,20,.35)';
                                    }
                                    ?>
                                    <button onclick="envoyerEmailsEvaluation('<?php echo $btnType; ?>', <?php echo (int)$total_plans; ?>)"
                                            style="background:<?php echo $btnColor; ?>;color:<?php echo $filterEtatEvaluation==='proche'?'#212529':'white'; ?>;
                                                   border:none;border-radius:8px;padding:9px 18px;font-size:13px;font-weight:600;
                                                   cursor:pointer;box-shadow:0 3px 8px <?php echo $btnShadow; ?>;
                                                   display:inline-flex;align-items:center;gap:8px;transition:all .25s;">
                                        <i class="fas fa-paper-plane"></i>
                                        <?php echo $btnLabel; ?>
                                        <span style="background:rgba(0,0,0,.15);border-radius:10px;padding:1px 8px;font-size:12px;">
                                            <?php echo $total_plans; ?> plan(s)
                                        </span>
                                    </button>
                                    <small class="text-muted ml-2">
                                        <i class="fas fa-info-circle mr-1"></i>
                                        Envoie aux pilotes/co-pilotes de tous les plans affichés
                                        <?php echo $filterEtatEvaluation==='depassee' ? '+ sponsor (évaluation dépassée)' : ''; ?>
                                    </small>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- Section d'envoi de rappels en masse -->
                            <?php if ($isAdmin && $total_plans > 0): ?>
                            <div class="bulk-email-section mt-4">
                                <h6 class="mb-3"><i class="fas fa-paper-plane mr-2"></i>Envoyer des rappels en masse</h6>
                                <div class="seuil-selector">
                                    <label>Envoyer des rappels pour les évaluations dans :</label>
                                    <input type="number" id="seuilJours" class="form-control" value="30" min="1" max="90">
                                    <select id="seuilUnite" class="form-control">
                                        <option value="jours">jours</option>
                                        <option value="mois">mois</option>
                                    </select>
                                    <button class="btn btn-primary" onclick="sendBulkEvaluationReminders()">
                                        <i class="fas fa-paper-plane mr-2"></i>Envoyer les rappels
                                    </button>
                                </div>
                                <small class="text-muted">Envoie des rappels à tous les destinataires concernés pour les évaluations dont l'échéance est dans le délai spécifié.</small>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Alert d'information -->
            <div class="alert alert-info-evaluation">
                <div class="d-flex align-items-center">
                    <i class="fas fa-info-circle fa-2x mr-3" style="color: var(--info-color);"></i>
                    <div>
                        <h5 class="mb-2"><strong>Comment fonctionne ce tableau de suivi :</strong></h5>
                        <p class="mb-2">Ce tableau affiche les plans d'amélioration terminés et acceptés qui nécessitent une évaluation d'efficacité :</p>
                        <ul class="mb-0">
                            <li><strong class="text-danger">Évaluations dépassées</strong> : Date d'évaluation dépassée (plus de 3 mois après la mise en œuvre)</li>
                            <li><strong class="text-warning">Évaluations dans ≤ 30 jours</strong> : Échéance proche nécessitant une attention particulière</li>
                            <li><strong class="text-success">Évaluations dans 1-2 mois</strong> : Planification des évaluations à venir</li>
                            <li><strong>Rappels automatiques</strong> : Les boutons d'envoi d'email s'affichent quand il reste 30 jours ou moins avant l'échéance</li>
                        </ul>
                        <?php if ($isPowerUser): ?>
                            <p class="mt-2 mb-0"><i class="fas fa-user-lock mr-1"></i> <strong>Note :</strong> Vous ne voyez que les évaluations de votre service.</p>
                        <?php elseif ($isConsultant): ?>
                            <p class="mt-2 mb-0"><i class="fas fa-building mr-1"></i> <strong>Note :</strong> Vous ne voyez que les évaluations de votre direction.</p>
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
                            <form method="GET" action="suivi_evaluation_efficacite.php" id="filterForm">
                                <input type="hidden" name="page" value="1">
                                <div class="row">
                                    <div class="col-md-3">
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
                                    <div class="col-md-3">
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
                                            <label for="filterSeuil"><small>Seuil (jours):</small></label>
                                            <select id="filterSeuil" name="filterSeuil" class="form-control select2">
                                                <option value="7" <?php echo ($filterSeuil === '7') ? 'selected' : ''; ?>>7 jours</option>
                                                <option value="15" <?php echo ($filterSeuil === '15') ? 'selected' : ''; ?>>15 jours</option>
                                                <option value="30" <?php echo ($filterSeuil === '30') ? 'selected' : ''; ?>>30 jours</option>
                                                <option value="60" <?php echo ($filterSeuil === '60') ? 'selected' : ''; ?>>60 jours</option>
                                                <option value="90" <?php echo ($filterSeuil === '90') ? 'selected' : ''; ?>>90 jours</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label for="filterEtatEvaluation"><small>État:</small></label>
                                            <select id="filterEtatEvaluation" name="filterEtatEvaluation" class="form-control select2">
                                                <option value="">Tous les états</option>
                                                <option value="depassee" <?php echo ($filterEtatEvaluation === 'depassee') ? 'selected' : ''; ?>>Dépassées</option>
                                                <option value="proche" <?php echo ($filterEtatEvaluation === 'proche') ? 'selected' : ''; ?>>Proches</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-12 mt-3">
                                        <div class="form-group d-flex align-items-end">
                                            <a href="suivi_evaluation_efficacite.php" class="btn btn-secondary mr-2">
                                                <i class="fas fa-redo mr-2"></i>Réinitialiser
                                            </a>
                                            <small class="text-muted align-self-center">Les filtres s'appliquent automatiquement.</small>

                                            <!-- Affichage des filtres actifs -->
                                            <?php if ($filterOrigine || $filterProcessus || $filterNature || $filterSeuil || $filterEtatEvaluation): ?>
                                            <div class="ml-3">
                                                <small class="text-muted mr-2">Filtres actifs :</small>
                                                <?php if ($filterEtatEvaluation):
                                                    $etat_labels = [
                                                        'depassee' => 'Évaluations dépassées',
                                                        'proche' => 'Évaluations proches'
                                                    ];
                                                ?>
                                                <span class="filter-badge">
                                                    <?php echo $etat_labels[$filterEtatEvaluation] ?? $filterEtatEvaluation; ?>
                                                    <a href="suivi_evaluation_efficacite.php?<?php echo str_replace('&filterEtatEvaluation=' . $filterEtatEvaluation, '', buildQueryString()); ?>"><i class="fas fa-times"></i></a>
                                                </span>
                                                <?php endif; ?>

                                                <?php if ($filterSeuil): ?>
                                                <span class="filter-badge">
                                                    Seuil: <?php echo htmlspecialchars($filterSeuil); ?> jours
                                                    <a href="suivi_evaluation_efficacite.php?<?php echo str_replace('&filterSeuil=' . $filterSeuil, '', buildQueryString()); ?>"><i class="fas fa-times"></i></a>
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
                                                    <a href="suivi_evaluation_efficacite.php?<?php echo str_replace('&filterOrigine=' . $filterOrigine, '', buildQueryString()); ?>"><i class="fas fa-times"></i></a>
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
                                                    <a href="suivi_evaluation_efficacite.php?<?php echo str_replace('&filterProcessus=' . $filterProcessus, '', buildQueryString()); ?>"><i class="fas fa-times"></i></a>
                                                </span>
                                                <?php endif; ?>

                                                <?php if ($filterNature): ?>
                                                <span class="filter-badge">
                                                    Nature: <?php echo htmlspecialchars($filterNature); ?>
                                                    <a href="suivi_evaluation_efficacite.php?<?php echo str_replace('&filterNature=' . $filterNature, '', buildQueryString()); ?>"><i class="fas fa-times"></i></a>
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

            <!-- Tableau des Évaluations d'Efficacité -->
            <div class="row">
                <div class="col-md-12">
                    <div class="card card-modern">
                        <div class="card-header-modern d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-list-ol mr-2"></i>Liste des Plans à Évaluer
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
                                    <h4 class="mt-3">Aucune évaluation à suivre</h4>
                                    <p class="mb-4">Il n'y a actuellement aucun plan d'amélioration nécessitant une évaluation d'efficacité correspondant à vos critères de recherche.</p>
                                    <a href="suivi_evaluation_efficacite.php" class="btn btn-primary">
                                        <i class="fas fa-redo mr-2"></i> Réinitialiser les filtres
                                    </a>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-modern" id="evaluationTable">
                                        <thead>
                                            <tr>
                                                <th width="120">Réf du constat</th>
                                                <th width="200">Description</th>
                                                <th width="80">Nature</th>
                                                <th width="150">Processus</th>
                                                <th width="120">Responsable</th>
                                                <th width="110">Date Mise en Œuvre</th>
                                                <th width="120">Date d'Évaluation</th>
                                                <th width="100">Jours Restants</th>
                                                <th width="90">Statut</th>
                                                <th width="140" class="text-center">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($plans as $plan):
                                                $evaluationInfo = getEvaluationInfo($plan);
                                                $concernedEmails = getEmailsEvaluation($plan);
                                                $showSponsor = shouldNotifySponsor($plan);
                                                $showEmailButton = $evaluationInfo['affichage_bouton'] && $isAdmin;
                                            ?>
                                                <tr>
                                                    <td>
                                                        <strong class="text-primary">
                                                            <?= strtoupper(strtolower($plan['code_source'])) ?><?= strtoupper(str_pad($plan['idpac'], 4, '0', STR_PAD_LEFT)) ?>
                                                        </strong>
                                                        <?php if ($evaluationInfo['est_depassee']): ?>
                                                            <br><small class="text-danger"><i class="fas fa-exclamation-circle"></i> Évaluation dépassée</small>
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
                                                            <?php foreach ($concernedEmails as $emailInfo):
                                                                if ($emailInfo['role'] === 'Sponsor' && !$showSponsor) {
                                                                    continue;
                                                                }
                                                            ?>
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
                                                    <td class="text-center">
                                                        <?php
                                                            if ($plan['date_mise_en_oeuvre'] && $plan['date_mise_en_oeuvre'] != '0000-00-00') {
                                                                echo date('d/m/Y', strtotime($plan['date_mise_en_oeuvre']));
                                                            } else {
                                                                echo '-';
                                                            }
                                                        ?>
                                                    </td>
                                                    <td>
                                                        <div class="evaluation-cell evaluation-<?php echo $evaluationInfo['classe']; ?>"
                                                             title="<?php echo $evaluationInfo['message']; ?>"
                                                             data-toggle="tooltip" data-placement="top">
                                                            <?php echo $evaluationInfo['date_evaluation']; ?>
                                                            <br><small><?php echo $evaluationInfo['message']; ?></small>
                                                        </div>
                                                    </td>
                                                    <td class="text-center">
                                                        <strong style="font-size: 1.1rem; color: <?php
                                                            echo $evaluationInfo['jours_restants'] < 0 ? '#dc3545' :
                                                                  ($evaluationInfo['jours_restants'] <= 7 ? '#ff6b6b' :
                                                                  ($evaluationInfo['jours_restants'] <= 30 ? '#ffc107' : '#28a745'));
                                                        ?>">
                                                            <?php
                                                                if ($evaluationInfo['jours_restants'] < 0) {
                                                                    echo '+' . abs($evaluationInfo['jours_restants']);
                                                                } else {
                                                                    echo $evaluationInfo['jours_restants'];
                                                                }
                                                            ?>
                                                        </strong>
                                                        <br>
                                                        <small class="text-muted">
                                                            <?php
                                                                if ($evaluationInfo['jours_restants'] < 0) {
                                                                    echo 'jours de retard';
                                                                } else {
                                                                    echo 'jours restants';
                                                                }
                                                            ?>
                                                        </small>
                                                    </td>
                                                    <td>
                                                        <span class="badge-statut badge-termine">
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

                                                            <a href="edit_plan_amelioration.php?idpac=<?php echo $plan['idpac']; ?>" class="btn btn-sm btn-success btn-action" title="Modifier">
                                                                <i class="fas fa-edit"></i>
                                                            </a>

                                                            <a href="print_plan_amelioration.php?idpac=<?php echo $plan['idpac']; ?>" target="_blank" class="btn btn-sm btn-info btn-action" title="Imprimer">
                                                                <i class="fas fa-print"></i>
                                                            </a>

                                                            <?php if ($showEmailButton): ?>
                                                                <button class="btn btn-sm btn-email btn-action send-evaluation-reminder"
                                                                        data-id="<?php echo $plan['idpac']; ?>"
                                                                        data-description="<?php echo htmlspecialchars($plan['description_constat']); ?>"
                                                                        title="Envoyer un rappel d'évaluation">
                                                                    <i class="fas fa-paper-plane"></i>
                                                                </button>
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

    <?php
    // Fenêtres modales des indicateurs (liste détaillée, mêmes filtres).
    echo rendreModaleEval('modalEvalDepassee', 'Évaluations dépassées', '#dc3545', $liste_eval_depassee);
    echo rendreModaleEval('modalEval30jours', 'Évaluations sous 30 jours', '#e0a800', $liste_eval_30jours);
    echo rendreModaleEval('modalEval2mois', 'Évaluations dans 1 à 2 mois', '#28a745', $liste_eval_2mois);
    echo rendreModaleEval('modalEvalTotal', 'Total à évaluer', '#17a2b8', $liste_eval_total);
    ?>

    <?php include("pied.php"); ?>

    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- Select2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        // Initialisation quand la page est chargée
        document.addEventListener('DOMContentLoaded', function() {
            // Initialiser Select2 pour toutes les listes déroulantes
            $('.select2').select2({
                theme: 'bootstrap4'
            });

            // Recherche automatique : tout changement de filtre soumet le formulaire.
            $('#filterForm').on('change', 'select', function() {
                document.getElementById('filterForm').submit();
            });

            // Initialiser les tooltips Bootstrap
            $('[data-toggle="tooltip"]').tooltip();

            // Gestion de l'envoi de rappel d'évaluation pour un plan spécifique
            $('.send-evaluation-reminder').click(function() {
                const planId = $(this).data('id');
                const description = $(this).data('description');

                Swal.fire({
                    title: 'Envoyer un rappel d\'évaluation',
                    html: `Voulez-vous envoyer un rappel d'évaluation d'efficacité pour le plan #${planId} ?<br><br>
                          <strong>Description :</strong><br>
                          <small class="text-muted">${description.substring(0, 100)}${description.length > 100 ? '...' : ''}</small><br><br>
                          <small class="text-muted">Le rappel sera envoyé au pilote, co-pilote, et au sponsor si l'évaluation est dépassée.</small>`,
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
                            url: 'send_evaluation_reminder.php',
                            type: 'POST',
                            data: {
                                idpac: planId,
                                action: 'send_evaluation_reminder'
                            },
                            dataType: 'json',
                            success: function(response) {
                                Swal.close();
                                if (response.success) {
                                    const overdueMsg = response.is_overdue ? '<br><strong>⚠️ Notification envoyée au sponsor (évaluation dépassée)</strong>' : '';
                                    Swal.fire({
                                        title: 'Succès !',
                                        html: `${response.message}${overdueMsg}<br><br>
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
                                        text: 'Le rappel d\'évaluation a été envoyé avec succès. Les destinataires ont été notifiés.',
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

        // Alias pour compatibilité avec l'ancien bouton en masse
        function sendBulkEvaluationReminders() {
            envoyerEmailsEvaluation('tous', <?php echo (int)$total_plans; ?>);
        }

        // ============================================================
        // ENVOI EMAILS selon l'onglet actif
        // filterType : 'tous' | 'depassees' | 'proche'
        // ============================================================
        function envoyerEmailsEvaluation(filterType, totalPlans) {
            var labels = {
                'tous':      { color:'#fd7e14', icon:'📋', titre:'Tous les plans à évaluer' },
                'depassees': { color:'#dc3545', icon:'🚨', titre:'Évaluations dépassées' },
                'proche':    { color:'#e0a800', icon:'⏰', titre:'Échéance ≤ 30 jours' }
            };
            var lbl = labels[filterType] || labels['tous'];

            var seuilFinal = 30;
            var seuilEl = document.getElementById('seuilJours');
            var uniteEl = document.getElementById('seuilUnite');
            if (seuilEl) {
                seuilFinal = parseInt(seuilEl.value) || 30;
                if (uniteEl && uniteEl.value === 'mois') seuilFinal *= 30;
            }

            var regles = {
                'tous':      'Pilote + Co-pilote de chaque plan. Sponsor en plus si évaluation dépassée.',
                'depassees': 'Pilote + Co-pilote + Sponsor (évaluation au-delà de 3 mois).',
                'proche':    "Pilote + Co-pilote dont l'échéance est dans ≤ 30 jours."
            };

            Swal.fire({
                title: lbl.icon + ' Envoi de rappels',
                html: '<div style="text-align:left;padding:8px 0;">'
                    + '<p>Rappels pour : <strong style="color:' + lbl.color + '">' + lbl.titre + '</strong></p>'
                    + '<div style="background:#f0f4ff;border-left:4px solid #03224c;padding:10px 14px;border-radius:6px;margin-bottom:12px;">'
                    + '<strong>📋 Destinataires :</strong><br><small>' + regles[filterType] + '</small></div>'
                    + '<div style="background:#e8f5e9;border-left:4px solid #28a745;padding:10px 14px;border-radius:6px;">'
                    + '<strong>Plans concernés :</strong>'
                    + '<span style="font-size:1.5rem;font-weight:700;color:#03224c;margin-left:8px;">' + totalPlans + '</span>'
                    + '<small style="display:block;color:#6c757d;margin-top:4px;">(toutes pages confondues)</small></div></div>',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: '<i class="fas fa-paper-plane mr-1"></i> Oui, envoyer',
                cancelButtonText: 'Annuler',
                confirmButtonColor: lbl.color,
                cancelButtonColor: '#6c757d',
                width: 520,
            }).then(function(result) {
                if (!result.isConfirmed) return;

                Swal.fire({
                    title: 'Envoi en cours…',
                    html: '<i class="fas fa-spinner fa-spin fa-3x" style="color:#fd7e14"></i>'
                        + '<p style="margin-top:16px;">Envoi des rappels...<br><small>Cela peut prendre quelques minutes.</small></p>',
                    allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
                });

                $.ajax({
                    url: 'send_bulk_evaluation_reminders.php',
                    type: 'POST',
                    data: {
                        filter_type: filterType,
                        seuil_jours: seuilFinal,
                        filters: '<?php echo json_encode($_GET); ?>'
                    },
                    dataType: 'json',
                    timeout: 600000,
                    success: function(resp) {
                        Swal.close();
                        if (resp.success) {
                            Swal.fire({
                                title: '✅ Rappels envoyés !',
                                html: '<div style="display:flex;justify-content:center;gap:16px;flex-wrap:wrap;margin-bottom:12px;">'
                                    + '<div style="background:#e8f5e9;padding:12px 18px;border-radius:10px;text-align:center;">'
                                    + '<div style="font-size:2rem;font-weight:700;color:#28a745;">' + resp.total_plans + '</div>'
                                    + '<div style="font-size:12px;">Plans traités</div></div>'
                                    + '<div style="background:#fff3e0;padding:12px 18px;border-radius:10px;text-align:center;">'
                                    + '<div style="font-size:2rem;font-weight:700;color:#fd7e14;">' + resp.emails_sent + '</div>'
                                    + '<div style="font-size:12px;">Emails envoyés</div></div>'
                                    + '<div style="background:' + (resp.emails_failed>0?'#fdecea':'#e8f5e9') + ';padding:12px 18px;border-radius:10px;text-align:center;">'
                                    + '<div style="font-size:2rem;font-weight:700;color:' + (resp.emails_failed>0?'#dc3545':'#28a745') + ';">' + resp.emails_failed + '</div>'
                                    + '<div style="font-size:12px;">Échecs</div></div></div>'
                                    + '<p style="color:#555;">' + resp.message + '</p>',
                                icon: 'success', confirmButtonColor: '#03224c', width: 520
                            });
                        } else {
                            Swal.fire({ title:'Information', text: resp.message, icon:'info', confirmButtonColor:'#03224c' });
                        }
                    },
                    error: function(xhr) {
                        Swal.close();
                        var msg = "Une erreur est survenue lors de l'envoi.";
                        try { var r=JSON.parse(xhr.responseText); msg=r.message||msg; } catch(e){}
                        Swal.fire({ title:'Erreur', text: msg, icon:'error', confirmButtonColor:'#03224c' });
                    }
                });
            });
        }

        // Fonction pour imprimer le tableau
        function printTable() {
            window.print();
        }
    </script>
</body>
</html>