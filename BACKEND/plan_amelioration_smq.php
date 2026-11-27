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

// Récupérer les listes déroulantes en fonction du profil
// Services (utilisé uniquement pour l'affichage éventuel)
$services = $pdo->query("SELECT service_anac.codeserv, service_anac.libserv, service_anac.abrevserv, direction_anac.codedirec, direction_anac.libdirec
                        FROM service_anac
                        LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
                        WHERE service_anac.codeserv != 1
                        ORDER BY libserv ASC")->fetchAll(PDO::FETCH_ASSOC);

// Services visibles dans le sélecteur "Par Service" et dans le filtre
if ($isAdmin) {
    $services_form = $services;
} else {
    $stmt_svc = $pdo->prepare("SELECT service_anac.codeserv, service_anac.libserv, service_anac.abrevserv,
                                      direction_anac.codedirec, direction_anac.libdirec
                               FROM service_anac
                               LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
                               WHERE service_anac.codeserv = ?");
    $stmt_svc->execute([$codeserv]);
    $services_form = $stmt_svc->fetchAll(PDO::FETCH_ASSOC);
}

// Liste des processus limitée aux processus habilités (accès total = tous), triée par code.
$selectProcessus = "SELECT p.idprocessus, p.nomprocessus, p.codeprocessus, p.sponsorprocessus, p.piloteprocessus, p.copiloteprocessus,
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
        $ph = implode(',', array_fill(0, count($procsAutorises), '?'));
        $stmtProc = $pdo->prepare($selectProcessus . " WHERE p.idprocessus IN ($ph) ORDER BY p.codeprocessus");
        $stmtProc->execute(array_map('intval', $procsAutorises));
        $processus = $stmtProc->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Récupérer les origines selon les permissions (Admin voit tout, sinon exclut 4,9,13)
if ($isAdmin) {
    $origines = $pdo->query("SELECT idorigine_source, source, code_source FROM origine_source_smq ORDER BY source")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $origines = $pdo->query("SELECT idorigine_source, source, code_source FROM origine_source_smq
                           WHERE idorigine_source NOT IN (4, 9, 13)
                           ORDER BY source")->fetchAll(PDO::FETCH_ASSOC);
}

$responsables = $pdo->query("SELECT idresponsable, responsable FROM responsable_action_smq ORDER BY responsable")->fetchAll(PDO::FETCH_ASSOC);
$collaborateurs = $pdo->query("SELECT responsable AS collaborateurs FROM responsable_action_smq ORDER BY responsable")->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les filtres - support multi-valeurs (tableaux GET)
function getFilterArray($key) {
    if (!isset($_GET[$key])) return [];
    $val = $_GET[$key];
    if (is_array($val)) {
        return array_values(array_filter(array_map('trim', $val), fn($v) => $v !== ''));
    }
    if (trim($val) === '') return [];
    return array_values(array_filter(array_map('trim', explode(',', $val)), fn($v) => $v !== ''));
}
function getFilterSingle($key) {
    $arr = getFilterArray($key);
    return count($arr) === 1 ? $arr[0] : (count($arr) > 1 ? implode(',', $arr) : '');
}

$filterOrigineArr     = getFilterArray('filterOrigine');
$filterProcessusArr   = getFilterArray('filterProcessus');
$filterNatureArr      = getFilterArray('filterNature');
$filterStatutArr      = getFilterArray('filterStatut');
$filterAnneeArr       = getFilterArray('filterAnnee');
$filterAcceptationArr = getFilterArray('filterAcceptation');
$filterServiceArr     = getFilterArray('filterService');
$filterIdpacArr       = getFilterArray('filterIdpac');
$filterResponsableArr = getFilterArray('filterResponsable');

// Valeurs simples pour compatibilité
$filterOrigine     = implode(',', $filterOrigineArr);
$filterProcessus   = implode(',', $filterProcessusArr);
$filterNature      = implode(',', $filterNatureArr);
$filterStatut      = implode(',', $filterStatutArr);
$filterAnnee       = implode(',', $filterAnneeArr);
$filterAcceptation = implode(',', $filterAcceptationArr);
$filterService     = implode(',', $filterServiceArr);
$filterIdpac       = implode(',', $filterIdpacArr);
$filterResponsable = implode(',', $filterResponsableArr);

// Helper pour construire IN() avec placeholders PDO
function buildInClause($arr, $prefix) {
    $placeholders = [];
    foreach (array_values($arr) as $i => $v) {
        $placeholders[] = ':' . $prefix . $i;
    }
    return '(' . implode(', ', $placeholders) . ')';
}
function bindInClause(&$stmt, $arr, $prefix, $type = PDO::PARAM_STR) {
    foreach (array_values($arr) as $i => $v) {
        $stmt->bindValue(':' . $prefix . $i, $v, $type);
    }
}

// Pagination
$results_per_page = 5;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $results_per_page;

// Requête SQL avec filtrage et permissions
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
            direction_anac.libdirec,
            direction_anac.codedirec,
            plan_amelioration_continu_smq.codeserv_direct,
            svc_direct.libserv   AS libserv_direct,
            svc_direct.abrevserv AS abrevserv_direct
        FROM plan_amelioration_continu_smq
        LEFT JOIN user_smq on user_smq.numat=plan_amelioration_continu_smq.numat
        LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source=plan_amelioration_continu_smq.idorigine_source
        LEFT JOIN processus_smq ON processus_smq.idprocessus=plan_amelioration_continu_smq.idprocessus
        LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable=plan_amelioration_continu_smq.idresponsable
        LEFT JOIN service_anac on service_anac.codeserv=processus_smq.codeserv
        LEFT JOIN service_anac svc_direct ON svc_direct.codeserv=plan_amelioration_continu_smq.codeserv_direct
        LEFT JOIN direction_anac ON direction_anac.codedirec=COALESCE(service_anac.codedirec, svc_direct.codedirec)
        WHERE 1=1";

// Habilitation : processus affectés OU service direct de l'utilisateur.
$accMain = acc_clause_proc_ou_service_named('plan_amelioration_continu_smq.idprocessus', 'plan_amelioration_continu_smq.codeserv_direct', $codeserv, 'apMain');
$sql .= $accMain['sql'];

// Appliquer les filtres de recherche (multi-valeurs via IN)
if (!empty($filterOrigineArr)) {
    $sql .= " AND plan_amelioration_continu_smq.idorigine_source IN " . buildInClause($filterOrigineArr, 'fOr');
}
if (!empty($filterProcessusArr)) {
    $sql .= " AND plan_amelioration_continu_smq.idprocessus IN " . buildInClause($filterProcessusArr, 'fPr');
}
if (!empty($filterNatureArr)) {
    $sql .= " AND plan_amelioration_continu_smq.nature_constat IN " . buildInClause($filterNatureArr, 'fNa');
}
if (!empty($filterStatutArr)) {
    $sql .= " AND plan_amelioration_continu_smq.statut IN " . buildInClause($filterStatutArr, 'fSt');
}
if (!empty($filterAnneeArr)) {
    $sql .= " AND YEAR(plan_amelioration_continu_smq.date_fin_prevue) IN " . buildInClause($filterAnneeArr, 'fAn');
}
if (!empty($filterAcceptationArr)) {
    $hasAttente = in_array('attente', $filterAcceptationArr);
    $autresAcc  = array_filter($filterAcceptationArr, fn($v) => $v !== 'attente');
    $accParts   = [];
    if ($hasAttente) {
        $accParts[] = "(plan_amelioration_continu_smq.acceptation_pac IS NULL OR plan_amelioration_continu_smq.acceptation_pac = '' OR plan_amelioration_continu_smq.acceptation_pac = 'Non')";
    }
    if (!empty($autresAcc)) {
        $autresAcc = array_values($autresAcc);
        $accParts[] = "plan_amelioration_continu_smq.acceptation_pac IN " . buildInClause($autresAcc, 'fAc');
    }
    if (!empty($accParts)) {
        $sql .= " AND (" . implode(' OR ', $accParts) . ")";
    }
}
// Filtre Service : service_anac.codeserv (via processus) OU codeserv_direct
if (!empty($filterIdpacArr)) {
    $sql .= " AND plan_amelioration_continu_smq.idpac IN " . buildInClause($filterIdpacArr, 'fIp');
}
if (!empty($filterServiceArr)) {
    $sql .= " AND (service_anac.codeserv IN " . buildInClause($filterServiceArr, 'fSv')
          . " OR plan_amelioration_continu_smq.codeserv_direct IN " . buildInClause($filterServiceArr, 'fSv2') . ")";
}
if (!empty($filterResponsableArr)) {
    $sql .= " AND plan_amelioration_continu_smq.idresponsable IN " . buildInClause($filterResponsableArr, 'fRe');
}

$sql .= " ORDER BY plan_amelioration_continu_smq.idpac DESC LIMIT $offset, $results_per_page";
$stmt = $pdo->prepare($sql);

// Bind des paramètres d'habilitation par processus
foreach ($accMain['params'] as $pk => $pv) {
    $stmt->bindValue($pk, $pv, PDO::PARAM_INT);
}
if (!empty($filterOrigineArr))     { bindInClause($stmt, $filterOrigineArr,     'fOr', PDO::PARAM_INT); }
if (!empty($filterProcessusArr))   { bindInClause($stmt, $filterProcessusArr,   'fPr', PDO::PARAM_INT); }
if (!empty($filterNatureArr))      { bindInClause($stmt, $filterNatureArr,       'fNa', PDO::PARAM_STR); }
if (!empty($filterStatutArr))      { bindInClause($stmt, $filterStatutArr,       'fSt', PDO::PARAM_STR); }
if (!empty($filterAnneeArr))       { bindInClause($stmt, $filterAnneeArr,        'fAn', PDO::PARAM_INT); }
if (!empty($filterAcceptationArr)) {
    $autresAcc = array_values(array_filter($filterAcceptationArr, fn($v) => $v !== 'attente'));
    if (!empty($autresAcc)) { bindInClause($stmt, $autresAcc, 'fAc', PDO::PARAM_STR); }
}
if (!empty($filterIdpacArr)) {
    bindInClause($stmt, $filterIdpacArr, 'fIp', PDO::PARAM_INT);
}
if (!empty($filterServiceArr)) {
    bindInClause($stmt, $filterServiceArr, 'fSv',  PDO::PARAM_INT);
    bindInClause($stmt, $filterServiceArr, 'fSv2', PDO::PARAM_INT);
}
if (!empty($filterResponsableArr)) {
    bindInClause($stmt, $filterResponsableArr, 'fRe', PDO::PARAM_INT);
}

$stmt->execute();
$plans = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements (avec les mêmes filtres)
$count_sql = "SELECT COUNT(*) as total FROM plan_amelioration_continu_smq pac
              LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
              LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
              LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
              WHERE 1=1";
$count_params = [];

$accCount = acc_clause_proc_ou_service('pac.idprocessus', 'pac.codeserv_direct', $codeserv);
$count_sql .= $accCount['sql'];
foreach ($accCount['params'] as $v) { $count_params[] = $v; }

// Count SQL pour les filtres
if (!empty($filterOrigineArr)) {
    $pls = implode(',', array_fill(0, count($filterOrigineArr), '?'));
    $count_sql .= " AND pac.idorigine_source IN ($pls)";
    foreach ($filterOrigineArr as $v) $count_params[] = $v;
}
if (!empty($filterProcessusArr)) {
    $pls = implode(',', array_fill(0, count($filterProcessusArr), '?'));
    $count_sql .= " AND pac.idprocessus IN ($pls)";
    foreach ($filterProcessusArr as $v) $count_params[] = $v;
}
if (!empty($filterNatureArr)) {
    $pls = implode(',', array_fill(0, count($filterNatureArr), '?'));
    $count_sql .= " AND pac.nature_constat IN ($pls)";
    foreach ($filterNatureArr as $v) $count_params[] = $v;
}
if (!empty($filterStatutArr)) {
    $pls = implode(',', array_fill(0, count($filterStatutArr), '?'));
    $count_sql .= " AND pac.statut IN ($pls)";
    foreach ($filterStatutArr as $v) $count_params[] = $v;
}
if (!empty($filterAnneeArr)) {
    $pls = implode(',', array_fill(0, count($filterAnneeArr), '?'));
    $count_sql .= " AND YEAR(pac.date_fin_prevue) IN ($pls)";
    foreach ($filterAnneeArr as $v) $count_params[] = $v;
}
if (!empty($filterAcceptationArr)) {
    $hasAttente = in_array('attente', $filterAcceptationArr);
    $autresAcc  = array_values(array_filter($filterAcceptationArr, fn($v) => $v !== 'attente'));
    $accParts   = [];
    if ($hasAttente) {
        $accParts[] = "(pac.acceptation_pac IS NULL OR pac.acceptation_pac = '' OR pac.acceptation_pac = 'Non')";
    }
    if (!empty($autresAcc)) {
        $pls = implode(',', array_fill(0, count($autresAcc), '?'));
        $accParts[] = "pac.acceptation_pac IN ($pls)";
        foreach ($autresAcc as $v) $count_params[] = $v;
    }
    if (!empty($accParts)) {
        $count_sql .= " AND (" . implode(' OR ', $accParts) . ")";
    }
}

// Filtre service dans le count
if (!empty($filterServiceArr)) {
    $pls = implode(',', array_fill(0, count($filterServiceArr), '?'));
    $count_sql .= " AND (s.codeserv IN ($pls) OR pac.codeserv_direct IN ($pls))";
    foreach ($filterServiceArr as $v) $count_params[] = (int)$v;
    foreach ($filterServiceArr as $v) $count_params[] = (int)$v;
}

// Filtre Ref du constat (idpac) dans le count
if (!empty($filterIdpacArr)) {
    $pls = implode(',', array_fill(0, count($filterIdpacArr), '?'));
    $count_sql .= " AND pac.idpac IN ($pls)";
    foreach ($filterIdpacArr as $v) $count_params[] = (int)$v;
}

// Filtre Responsable dans le count
if (!empty($filterResponsableArr)) {
    $pls = implode(',', array_fill(0, count($filterResponsableArr), '?'));
    $count_sql .= " AND pac.idresponsable IN ($pls)";
    foreach ($filterResponsableArr as $v) $count_params[] = (int)$v;
}

$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($count_params);
$total_plans = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_plans / $results_per_page);

// Récupérer les années disponibles pour le filtre (avec les mêmes permissions)
$annees_sql = "SELECT DISTINCT YEAR(pac.date_fin_prevue) as annee
               FROM plan_amelioration_continu_smq pac
               LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
               LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
               LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
               WHERE pac.date_fin_prevue IS NOT NULL
               AND pac.date_fin_prevue != '0000-00-00'";
$annees_params = [];
$accAnnees = acc_clause_proc_ou_service('pac.idprocessus', 'pac.codeserv_direct', $codeserv);
$annees_sql .= $accAnnees['sql'];
foreach ($accAnnees['params'] as $v) { $annees_params[] = $v; }
$annees_sql .= " ORDER BY annee DESC";
$annees_stmt = $pdo->prepare($annees_sql);
$annees_stmt->execute($annees_params);
$annees = $annees_stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistiques par statut avec filtres (adapté aux permissions)
function getStatsData($pdo, $isAdmin, $isConsultant, $isPowerUser, $codeserv, $codedirec, $filters = []) {
    $statuts = ['Ouvert', 'Terminé', 'Clôturé', 'Annulé', 'Suspendue'];
    $natures = ['NC', 'PA', 'PS', 'SA', 'AA'];
    $stats_data = [];
    
    // Fonction interne pour construire la clause WHERE de permission
    function addPermissionWhere(&$sql, &$params, $isAdmin, $isConsultant, $isPowerUser, $codeserv, $codedirec) {
        // Habilitation : processus affectés OU service direct de l'utilisateur.
        $acc = acc_clause_proc_ou_service('pac.idprocessus', 'pac.codeserv_direct', $codeserv);
        $sql .= $acc['sql'];
        foreach ($acc['params'] as $v) { $params[] = $v; }
    }
    
    // Statistiques par statut
    foreach ($statuts as $statut) {
        $count_sql = "SELECT COUNT(*) as count FROM plan_amelioration_continu_smq pac
                      LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                      LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                      LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                      WHERE pac.statut = ?";
        $count_params = [$statut];
        addPermissionWhere($count_sql, $count_params, $isAdmin, $isConsultant, $isPowerUser, $codeserv, $codedirec);
        
        // Appliquer les filtres
        if (!empty($filters['filterOrigine'])) {
            $count_sql .= " AND pac.idorigine_source = ?";
            $count_params[] = $filters['filterOrigine'];
        }
        if (!empty($filters['filterProcessus'])) {
            $count_sql .= " AND pac.idprocessus = ?";
            $count_params[] = $filters['filterProcessus'];
        }
        if (!empty($filters['filterNature'])) {
            $count_sql .= " AND pac.nature_constat = ?";
            $count_params[] = $filters['filterNature'];
        }
        if (!empty($filters['filterAcceptation'])) {
            if ($filters['filterAcceptation'] === 'attente') {
                $count_sql .= " AND (pac.acceptation_pac IS NULL OR pac.acceptation_pac = '' OR pac.acceptation_pac = 'Non')";
            } else {
                $count_sql .= " AND pac.acceptation_pac = ?";
                $count_params[] = $filters['filterAcceptation'];
            }
        }
        if (!empty($filters['filterAnnee'])) {
            $count_sql .= " AND YEAR(pac.date_fin_prevue) = ?";
            $count_params[] = $filters['filterAnnee'];
        }
        $stmt = $pdo->prepare($count_sql);
        $stmt->execute($count_params);
        $stats_data['statuts'][$statut] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    }

    // Compter les PAC sans statut : NULL, vide, ou statut hors des 5 connus
    // (garantit que la somme de toutes les cartes = Total PAC)
    $null_sql = "SELECT COUNT(*) as count FROM plan_amelioration_continu_smq pac
                 LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                 LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                 LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                 WHERE (pac.statut IS NULL
                        OR pac.statut = ''
                        OR pac.statut NOT IN ('Ouvert','Terminé','Clôturé','Annulé','Suspendue'))";
    $null_params = [];
    addPermissionWhere($null_sql, $null_params, $isAdmin, $isConsultant, $isPowerUser, $codeserv, $codedirec);
    if (!empty($filters['filterOrigine']))   { $null_sql .= " AND pac.idorigine_source = ?"; $null_params[] = $filters['filterOrigine']; }
    if (!empty($filters['filterProcessus'])) { $null_sql .= " AND pac.idprocessus = ?";      $null_params[] = $filters['filterProcessus']; }
    if (!empty($filters['filterNature']))    { $null_sql .= " AND pac.nature_constat = ?";    $null_params[] = $filters['filterNature']; }
    if (!empty($filters['filterAnnee']))     { $null_sql .= " AND YEAR(pac.date_fin_prevue) = ?"; $null_params[] = $filters['filterAnnee']; }
    $stmt = $pdo->prepare($null_sql);
    $stmt->execute($null_params);
    $stats_data['statuts']['Sans statut'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Statistiques par nature
    foreach ($natures as $nature) {
        $count_sql = "SELECT COUNT(*) as count FROM plan_amelioration_continu_smq pac
                      LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                      LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                      LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                      WHERE pac.nature_constat = ?";
        $count_params = [$nature];
        addPermissionWhere($count_sql, $count_params, $isAdmin, $isConsultant, $isPowerUser, $codeserv, $codedirec);
        
        // Appliquer les filtres
        if (!empty($filters['filterOrigine'])) {
            $count_sql .= " AND pac.idorigine_source = ?";
            $count_params[] = $filters['filterOrigine'];
        }
        if (!empty($filters['filterProcessus'])) {
            $count_sql .= " AND pac.idprocessus = ?";
            $count_params[] = $filters['filterProcessus'];
        }
        if (!empty($filters['filterStatut'])) {
            $count_sql .= " AND pac.statut = ?";
            $count_params[] = $filters['filterStatut'];
        }
        if (!empty($filters['filterAcceptation'])) {
            if ($filters['filterAcceptation'] === 'attente') {
                $count_sql .= " AND (pac.acceptation_pac IS NULL OR pac.acceptation_pac = '' OR pac.acceptation_pac = 'Non')";
            } else {
                $count_sql .= " AND pac.acceptation_pac = ?";
                $count_params[] = $filters['filterAcceptation'];
            }
        }
        if (!empty($filters['filterAnnee'])) {
            $count_sql .= " AND YEAR(pac.date_fin_prevue) = ?";
            $count_params[] = $filters['filterAnnee'];
        }
        $stmt = $pdo->prepare($count_sql);
        $stmt->execute($count_params);
        $stats_data['natures'][$nature] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    }
    
    // Statistiques des retards : action ouverte dont l'échéance effective
    // (dernier report renseigné) est dépassée. Un report futur annule le retard.
    $retard_sql = "SELECT COUNT(*) as count FROM plan_amelioration_continu_smq pac
                   LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                   LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                   LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                   WHERE pac.statut = 'Ouvert'
                   AND " . exprEcheanceEffective('pac') . " < CURDATE()";
    $retard_params = [];
    addPermissionWhere($retard_sql, $retard_params, $isAdmin, $isConsultant, $isPowerUser, $codeserv, $codedirec);
    
    // Appliquer les filtres
    if (!empty($filters['filterOrigine'])) {
        $retard_sql .= " AND pac.idorigine_source = ?";
        $retard_params[] = $filters['filterOrigine'];
    }
    if (!empty($filters['filterProcessus'])) {
        $retard_sql .= " AND pac.idprocessus = ?";
        $retard_params[] = $filters['filterProcessus'];
    }
    if (!empty($filters['filterNature'])) {
        $retard_sql .= " AND pac.nature_constat = ?";
        $retard_params[] = $filters['filterNature'];
    }
    if (!empty($filters['filterAcceptation'])) {
        if ($filters['filterAcceptation'] === 'attente') {
            $retard_sql .= " AND (pac.acceptation_pac IS NULL OR pac.acceptation_pac = '' OR pac.acceptation_pac = 'Non')";
        } else {
            $retard_sql .= " AND pac.acceptation_pac = ?";
            $retard_params[] = $filters['filterAcceptation'];
        }
    }
    if (!empty($filters['filterAnnee'])) {
        $retard_sql .= " AND YEAR(pac.date_fin_prevue) = ?";
        $retard_params[] = $filters['filterAnnee'];
    }
    $stmt = $pdo->prepare($retard_sql);
    $stmt->execute($retard_params);
    $stats_data['retards'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Plans efficaces
    $efficace_sql = "SELECT COUNT(*) as count FROM plan_amelioration_continu_smq pac
                     LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                     LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                     LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                     WHERE pac.action_efficace = 'Oui'";
    $efficace_params = [];
    addPermissionWhere($efficace_sql, $efficace_params, $isAdmin, $isConsultant, $isPowerUser, $codeserv, $codedirec);
    
    // Appliquer les filtres
    if (!empty($filters['filterOrigine'])) {
        $efficace_sql .= " AND pac.idorigine_source = ?";
        $efficace_params[] = $filters['filterOrigine'];
    }
    if (!empty($filters['filterProcessus'])) {
        $efficace_sql .= " AND pac.idprocessus = ?";
        $efficace_params[] = $filters['filterProcessus'];
    }
    if (!empty($filters['filterNature'])) {
        $efficace_sql .= " AND pac.nature_constat = ?";
        $efficace_params[] = $filters['filterNature'];
    }
    if (!empty($filters['filterStatut'])) {
        $efficace_sql .= " AND pac.statut = ?";
        $efficace_params[] = $filters['filterStatut'];
    }
    if (!empty($filters['filterAcceptation'])) {
        if ($filters['filterAcceptation'] === 'attente') {
            $efficace_sql .= " AND (pac.acceptation_pac IS NULL OR pac.acceptation_pac = '' OR pac.acceptation_pac = 'Non')";
        } else {
            $efficace_sql .= " AND pac.acceptation_pac = ?";
            $efficace_params[] = $filters['filterAcceptation'];
        }
    }
    if (!empty($filters['filterAnnee'])) {
        $efficace_sql .= " AND YEAR(pac.date_fin_prevue) = ?";
        $efficace_params[] = $filters['filterAnnee'];
    }
    $stmt = $pdo->prepare($efficace_sql);
    $stmt->execute($efficace_params);
    $stats_data['efficaces'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Statistiques d'acceptation PAC
    $acceptation_oui_sql = "SELECT COUNT(*) as count FROM plan_amelioration_continu_smq pac
                           LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                           LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                           LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                           WHERE pac.acceptation_pac = 'Oui'";
    $acceptation_oui_params = [];
    addPermissionWhere($acceptation_oui_sql, $acceptation_oui_params, $isAdmin, $isConsultant, $isPowerUser, $codeserv, $codedirec);
    
    // Appliquer les filtres
    if (!empty($filters['filterOrigine'])) {
        $acceptation_oui_sql .= " AND pac.idorigine_source = ?";
        $acceptation_oui_params[] = $filters['filterOrigine'];
    }
    if (!empty($filters['filterProcessus'])) {
        $acceptation_oui_sql .= " AND pac.idprocessus = ?";
        $acceptation_oui_params[] = $filters['filterProcessus'];
    }
    if (!empty($filters['filterNature'])) {
        $acceptation_oui_sql .= " AND pac.nature_constat = ?";
        $acceptation_oui_params[] = $filters['filterNature'];
    }
    if (!empty($filters['filterStatut'])) {
        $acceptation_oui_sql .= " AND pac.statut = ?";
        $acceptation_oui_params[] = $filters['filterStatut'];
    }
    if (!empty($filters['filterAnnee'])) {
        $acceptation_oui_sql .= " AND YEAR(pac.date_fin_prevue) = ?";
        $acceptation_oui_params[] = $filters['filterAnnee'];
    }
    $stmt = $pdo->prepare($acceptation_oui_sql);
    $stmt->execute($acceptation_oui_params);
    $stats_data['acceptation_oui'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // PAC en attente d'acceptation
    $acceptation_attente_sql = "SELECT COUNT(*) as count FROM plan_amelioration_continu_smq pac
                               LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                               LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                               LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                               WHERE (pac.acceptation_pac IS NULL OR pac.acceptation_pac = '' OR pac.acceptation_pac = 'Non')";
    $acceptation_attente_params = [];
    addPermissionWhere($acceptation_attente_sql, $acceptation_attente_params, $isAdmin, $isConsultant, $isPowerUser, $codeserv, $codedirec);
    
    // Appliquer les filtres
    if (!empty($filters['filterOrigine'])) {
        $acceptation_attente_sql .= " AND pac.idorigine_source = ?";
        $acceptation_attente_params[] = $filters['filterOrigine'];
    }
    if (!empty($filters['filterProcessus'])) {
        $acceptation_attente_sql .= " AND pac.idprocessus = ?";
        $acceptation_attente_params[] = $filters['filterProcessus'];
    }
    if (!empty($filters['filterNature'])) {
        $acceptation_attente_sql .= " AND pac.nature_constat = ?";
        $acceptation_attente_params[] = $filters['filterNature'];
    }
    if (!empty($filters['filterStatut'])) {
        $acceptation_attente_sql .= " AND pac.statut = ?";
        $acceptation_attente_params[] = $filters['filterStatut'];
    }
    if (!empty($filters['filterAnnee'])) {
        $acceptation_attente_sql .= " AND YEAR(pac.date_fin_prevue) = ?";
        $acceptation_attente_params[] = $filters['filterAnnee'];
    }
    $stmt = $pdo->prepare($acceptation_attente_sql);
    $stmt->execute($acceptation_attente_params);
    $stats_data['acceptation_attente'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // PAC acceptés sans preuve
    $acceptation_sans_preuve_sql = "SELECT COUNT(*) as count FROM plan_amelioration_continu_smq pac
                                   LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                                   LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                                   LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                                   WHERE pac.acceptation_pac = 'Oui'
                                   AND (pac.ref_preuves_mise_en_oeuvre IS NULL OR pac.ref_preuves_mise_en_oeuvre = '')";
    $acceptation_sans_preuve_params = [];
    addPermissionWhere($acceptation_sans_preuve_sql, $acceptation_sans_preuve_params, $isAdmin, $isConsultant, $isPowerUser, $codeserv, $codedirec);
    
    // Appliquer les filtres
    if (!empty($filters['filterOrigine'])) {
        $acceptation_sans_preuve_sql .= " AND pac.idorigine_source = ?";
        $acceptation_sans_preuve_params[] = $filters['filterOrigine'];
    }
    if (!empty($filters['filterProcessus'])) {
        $acceptation_sans_preuve_sql .= " AND pac.idprocessus = ?";
        $acceptation_sans_preuve_params[] = $filters['filterProcessus'];
    }
    if (!empty($filters['filterNature'])) {
        $acceptation_sans_preuve_sql .= " AND pac.nature_constat = ?";
        $acceptation_sans_preuve_params[] = $filters['filterNature'];
    }
    if (!empty($filters['filterStatut'])) {
        $acceptation_sans_preuve_sql .= " AND pac.statut = ?";
        $acceptation_sans_preuve_params[] = $filters['filterStatut'];
    }
    if (!empty($filters['filterAnnee'])) {
        $acceptation_sans_preuve_sql .= " AND YEAR(pac.date_fin_prevue) = ?";
        $acceptation_sans_preuve_params[] = $filters['filterAnnee'];
    }
    $stmt = $pdo->prepare($acceptation_sans_preuve_sql);
    $stmt->execute($acceptation_sans_preuve_params);
    $stats_data['acceptation_sans_preuve'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Calculs pour la réalisation et clôture
    $total_plans_sql = "SELECT COUNT(*) as total FROM plan_amelioration_continu_smq pac
                       LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                       LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                       LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                       WHERE 1=1";
    $total_params = [];
    addPermissionWhere($total_plans_sql, $total_params, $isAdmin, $isConsultant, $isPowerUser, $codeserv, $codedirec);
    
    // Appliquer les filtres pour le total
    if (!empty($filters['filterOrigine'])) {
        $total_plans_sql .= " AND pac.idorigine_source = ?";
        $total_params[] = $filters['filterOrigine'];
    }
    if (!empty($filters['filterProcessus'])) {
        $total_plans_sql .= " AND pac.idprocessus = ?";
        $total_params[] = $filters['filterProcessus'];
    }
    if (!empty($filters['filterNature'])) {
        $total_plans_sql .= " AND pac.nature_constat = ?";
        $total_params[] = $filters['filterNature'];
    }
    if (!empty($filters['filterStatut'])) {
        $total_plans_sql .= " AND pac.statut = ?";
        $total_params[] = $filters['filterStatut'];
    }
    if (!empty($filters['filterAcceptation'])) {
        if ($filters['filterAcceptation'] === 'attente') {
            $total_plans_sql .= " AND (pac.acceptation_pac IS NULL OR pac.acceptation_pac = '' OR pac.acceptation_pac = 'Non')";
        } else {
            $total_plans_sql .= " AND pac.acceptation_pac = ?";
            $total_params[] = $filters['filterAcceptation'];
        }
    }
    if (!empty($filters['filterAnnee'])) {
        $total_plans_sql .= " AND YEAR(pac.date_fin_prevue) = ?";
        $total_params[] = $filters['filterAnnee'];
    }
    $stmt = $pdo->prepare($total_plans_sql);
    $stmt->execute($total_params);
    $total_plans_filtered = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Actions réalisées = Terminé + Clôturé
    $realisees = $stats_data['statuts']['Terminé'] + $stats_data['statuts']['Clôturé'];
    // Actions clôturées = Clôturé uniquement
    $cloturees = $stats_data['statuts']['Clôturé'];
    
    // Taux réalisation = (Réalisées / Total) × 100
    $taux_realisation = ($total_plans_filtered > 0) ? round(($realisees / $total_plans_filtered) * 100, 1) : 0;
    // Taux clôture = (Clôturées / Réalisées) × 100
    $taux_cloture = ($realisees > 0) ? round(($cloturees / $realisees) * 100, 1) : 0;
    
    $stats_data['realisation'] = [
        'realisees' => $realisees,
        'cloturees' => $cloturees,
        'taux_realisation' => $taux_realisation,
        'taux_cloture' => $taux_cloture,
        'total_plans' => $total_plans_filtered
    ];
    
    return $stats_data;
}

// Appliquer les filtres aux statistiques
$filters = [
    'filterOrigine'     => count($filterOrigineArr)     === 1 ? $filterOrigineArr[0]     : '',
    'filterProcessus'   => count($filterProcessusArr)   === 1 ? $filterProcessusArr[0]   : '',
    'filterNature'      => count($filterNatureArr)       === 1 ? $filterNatureArr[0]      : '',
    'filterStatut'      => count($filterStatutArr)       === 1 ? $filterStatutArr[0]      : '',
    'filterAcceptation' => count($filterAcceptationArr)  === 1 ? $filterAcceptationArr[0] : '',
    'filterAnnee'       => count($filterAnneeArr)        === 1 ? $filterAnneeArr[0]        : '',
];
$stats_data = getStatsData($pdo, $isAdmin, $isConsultant, $isPowerUser, $codeserv, $codedirec, $filters);

function buildQueryString() {
    $queryString = '';
    $filters = ['filterOrigine', 'filterProcessus', 'filterNature', 'filterStatut', 'filterAnnee', 'filterAcceptation', 'filterService', 'filterIdpac', 'filterResponsable'];
    foreach ($filters as $filter) {
        if (isset($_GET[$filter]) && !empty($_GET[$filter])) {
            $queryString .= '&' . $filter . '=' . urlencode($_GET[$filter]);
        }
    }
    return $queryString;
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

function toutesDatesDepassees($plan) {
    $today = new DateTime();
    $dates_depassees = 0;
    $total_dates = 0;
    
    if ($plan['date_fin_prevue'] && $plan['date_fin_prevue'] != '0000-00-00') {
        $total_dates++;
        $date = new DateTime($plan['date_fin_prevue']);
        if ($date < $today) $dates_depassees++;
    }
    if ($plan['date_report_1'] && $plan['date_report_1'] != '0000-00-00') {
        $total_dates++;
        $date = new DateTime($plan['date_report_1']);
        if ($date < $today) $dates_depassees++;
    }
    if ($plan['date_report_2'] && $plan['date_report_2'] != '0000-00-00') {
        $total_dates++;
        $date = new DateTime($plan['date_report_2']);
        if ($date < $today) $dates_depassees++;
    }
    
    return ($total_dates >= 3 && $dates_depassees == $total_dates);
}

// ============================================================
// DEMANDES ANNULATION / SUSPENSION  - Chargement des données
// ============================================================
$demandesEnAttente = [];
$demandesParPac    = [];
try {
    // Admin/codeserv8 voit tout, les autres voient uniquement leurs propres demandes
    if ($isAdmin) {
        $dSql = "SELECT d.*, os.code_source
                 FROM demande_annulation_suspension_pac d
                 LEFT JOIN plan_amelioration_continu_smq pac ON pac.idpac = d.idpac
                 LEFT JOIN origine_source_smq os ON os.idorigine_source = pac.idorigine_source
                 ORDER BY d.id DESC";
        $dStmt = $pdo->query($dSql);
    } else {
        $dSql = "SELECT d.*, os.code_source
                 FROM demande_annulation_suspension_pac d
                 LEFT JOIN plan_amelioration_continu_smq pac ON pac.idpac = d.idpac
                 LEFT JOIN origine_source_smq os ON os.idorigine_source = pac.idorigine_source
                 WHERE d.numat_demandeur = :numat
                 ORDER BY d.id DESC";
        $dStmt = $pdo->prepare($dSql);
        $dStmt->execute([':numat' => $numat]);
    }
    while ($row = $dStmt->fetch(PDO::FETCH_ASSOC)) {
        $pid = (int)$row['idpac'];
        if (!isset($demandesParPac[$pid])) {
            $demandesParPac[$pid] = $row;
        }
        if ($row['statut_demande'] === 'En attente') {
            $demandesEnAttente[$pid] = $row;
        }
    }
} catch (PDOException $e) {
    $demandesEnAttente = [];
    $demandesParPac    = [];
}

// Compteurs mini-stats
$nb_demandes_attente  = 0;
$nb_demandes_total    = 0;
$nb_demandes_validees = 0;
$nb_demandes_refusees = 0;
try {
    if ($isAdmin) {
        $nb_demandes_attente  = (int)$pdo->query("SELECT COUNT(*) FROM demande_annulation_suspension_pac WHERE statut_demande='En attente'")->fetchColumn();
        $nb_demandes_total    = (int)$pdo->query("SELECT COUNT(*) FROM demande_annulation_suspension_pac")->fetchColumn();
        $nb_demandes_validees = (int)$pdo->query("SELECT COUNT(*) FROM demande_annulation_suspension_pac WHERE statut_demande='Validée'")->fetchColumn();
        $nb_demandes_refusees = (int)$pdo->query("SELECT COUNT(*) FROM demande_annulation_suspension_pac WHERE statut_demande='Refusée'")->fetchColumn();
    } else {
        $stUser = $pdo->prepare("SELECT
            SUM(statut_demande='En attente') as att,
            SUM(statut_demande='Validée')   as val,
            SUM(statut_demande='Refusée')   as ref,
            COUNT(*)                        as tot
            FROM demande_annulation_suspension_pac WHERE numat_demandeur=?");
        $stUser->execute([$numat]);
        $row = $stUser->fetch(PDO::FETCH_ASSOC);
        $nb_demandes_attente  = (int)($row['att'] ?? 0);
        $nb_demandes_validees = (int)($row['val'] ?? 0);
        $nb_demandes_refusees = (int)($row['ref'] ?? 0);
        $nb_demandes_total    = (int)($row['tot'] ?? 0);
    }
} catch (PDOException $e) {}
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
    .select2-container .select2-selection--single {
        height: 38px !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 36px !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 36px !important;
    }
    .btn-add {
        background-color: var(--success-color);
        color: white;
        border: none;
        padding: 8px 12px;
        border-radius: 0 4px 4px 0;
    }
    .btn-add:hover {
        background-color: #218838;
        color: white;
    }
    .select2-container {
        width: 100% !important;
    }
    .btn-action {
        margin: 2px;
        padding: 6px 10px;
        font-size: 0.85rem;
        transition: all 0.3s ease;
    }
    .btn-view {
        background-color: var(--info-color);
        color: white;
    }
    .btn-view:hover {
        background-color: #138496;
        color: white;
        transform: translateY(-2px);
    }
    .btn-edit {
        background-color: var(--warning-color);
        color: #212529;
    }
    .btn-edit:hover {
        background-color: #e0a800;
        color: #212529;
        transform: translateY(-2px);
    }
    .btn-delete {
        background-color: var(--danger-color);
        color: white;
    }
    .btn-delete:hover {
        background-color: #c82333;
        color: white;
        transform: translateY(-2px);
    }
    .btn-print {
        background-color: #6c757d;
        color: white;
    }
    .btn-print:hover {
        background-color: #5a6268;
        color: white;
        transform: translateY(-2px);
    }
    .input-group-edit {
        display: flex;
    }
    .input-group-edit select {
        flex: 1;
        border-right: none;
        border-top-right-radius: 0;
        border-bottom-right-radius: 0;
    }
    .input-group-edit .btn-add-edit {
        border-top-left-radius: 0;
        border-bottom-left-radius: 0;
        background-color: var(--success-color);
        color: white;
        border: 1px solid var(--success-color);
    }
    .input-group-edit .btn-add-edit:hover {
        background-color: #218838;
        border-color: #1e7e34;
    }
    .statistics-card {
        background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        color: white;
        border-radius: 15px;
        padding: 20px;
        text-align: center;
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        transition: transform 0.3s ease, box-shadow 0.3s ease;
        border: none;
        cursor: pointer;
    }
    .statistics-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 12px 35px rgba(0,0,0,0.15);
    }
    .statistics-number {
        font-size: 2.5rem;
        font-weight: bold;
        margin: 10px 0;
        text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
    }
    .statistics-label {
        font-size: 1rem;
        opacity: 0.9;
        font-weight: 500;
    }
    .form-section {
        margin-bottom: 30px;
        padding: 25px;
        border: 1px solid #e3e3e3;
        border-radius: 15px;
        background-color: #ffffff;
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
    }
    .form-section h5 {
        color: var(--primary-color);
        border-bottom: 3px solid var(--primary-color);
        padding-bottom: 12px;
        margin-bottom: 25px;
        font-size: 1.3rem;
        font-weight: bold;
    }
    .step-indicator {
        display: flex;
        justify-content: space-between;
        margin-bottom: 40px;
        position: relative;
    }
    .step-indicator::before {
        content: '';
        position: absolute;
        top: 20px;
        left: 0;
        right: 0;
        height: 3px;
        background: linear-gradient(90deg, var(--primary-color) 0%, #dee2e6 100%);
        z-index: 1;
    }
    .step {
        position: relative;
        z-index: 2;
        text-align: center;
        flex: 1;
    }
    .step-circle {
        width: 45px;
        height: 45px;
        border-radius: 50%;
        background-color: #6c757d;
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 12px;
        font-weight: bold;
        font-size: 1.1rem;
        box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        transition: all 0.3s ease;
    }
    .step.active .step-circle {
        background-color: var(--primary-color);
        transform: scale(1.1);
    }
    .step.completed .step-circle {
        background-color: var(--success-color);
    }
    .step-label {
        font-size: 0.95rem;
        color: #6c757d;
        font-weight: 600;
        transition: all 0.3s ease;
    }
    .step.active .step-label {
        color: var(--primary-color);
        font-weight: bold;
    }
    .navigation-buttons {
        display: flex;
        justify-content: space-between;
        margin-top: 35px;
        padding-top: 25px;
        border-top: 2px solid #e9ecef;
    }
    .form-columns-container {
        display: flex;
        flex-wrap: wrap;
        gap: 25px;
        margin-bottom: 25px;
    }
    .form-column {
        flex: 1;
        min-width: 320px;
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        padding: 25px;
        border-radius: 12px;
        border: 1px solid #dee2e6;
        box-shadow: 0 4px 12px rgba(0,0,0,0.05);
    }
    .form-column h6 {
        color: var(--primary-color);
        border-bottom: 2px solid var(--primary-color);
        padding-bottom: 10px;
        margin-bottom: 20px;
        font-size: 1.1rem;
        font-weight: bold;
    }
    .badge-statut {
        font-size: 0.85rem;
        padding: 8px 15px;
        border-radius: 25px;
        font-weight: bold;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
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
        border-radius: 20px;
        font-weight: bold;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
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
    .date-depassee {
        background: linear-gradient(135deg, #f8d7da, #f1aeb5);
        color: #721c24;
        font-weight: bold;
        padding: 8px 12px;
        border-radius: 8px;
        text-align: center;
        border: 1px solid #f5c6cb;
    }
    .date-normal {
        padding: 8px 12px;
        border-radius: 8px;
        text-align: center;
        background: #e9ecef;
        border: 1px solid #dee2e6;
    }
    .total-plans-highlight {
        color: var(--warning-color);
        font-weight: bold;
        font-size: 1.3rem;
        text-shadow: 1px 1px 2px rgba(0,0,0,0.1);
    }
    .action-buttons {
        display: flex;
        gap: 6px;
        justify-content: center;
        flex-wrap: wrap;
    }
    .admin-only {
        background: linear-gradient(135deg, #fff3cd, #ffeaa7);
        border-left: 5px solid var(--warning-color);
        padding: 15px 20px;
        margin-bottom: 20px;
        border-radius: 8px;
    }
    .user-only {
        background: linear-gradient(135deg, #d1ecf1, #bee5eb);
        border-left: 5px solid var(--info-color);
        padding: 15px 20px;
        margin-bottom: 20px;
        border-radius: 8px;
    }
    .conditional-field {
        display: none;
        animation: fadeIn 0.5s ease-in;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .required-field::after {
        content: " *";
        color: var(--danger-color);
        font-weight: bold;
    }
    .alert-reminder {
        background: linear-gradient(135deg, #f8d7da, #f1aeb5);
        border: 2px solid var(--danger-color);
        color: #721c24;
        padding: 12px 15px;
        border-radius: 8px;
        margin-top: 10px;
        font-weight: bold;
        animation: pulse 2s infinite;
    }
    @keyframes pulse {
        0% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.4); }
        70% { box-shadow: 0 0 0 10px rgba(220, 53, 69, 0); }
        100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); }
    }
    .card-modern {
        border: none;
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        overflow: hidden;
    }
    .card-header-modern {
        background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        color: white;
        border-bottom: none;
        padding: 20px 25px;
    }
    .table-modern {
        border-radius: 10px;
        overflow: hidden;
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
    }
    .table-modern thead th {
        background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        color: white;
        border: none;
        padding: 15px 12px;
        font-weight: 600;
    }
    .table-modern tbody tr {
        transition: all 0.3s ease;
    }
    .table-modern tbody tr:hover {
        background-color: #f8f9fa;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }
    .retard-badge {
        background: linear-gradient(135deg, #dc3545, #c82333);
        color: white;
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 0.75rem;
        font-weight: bold;
    }
    .stats-section {
        margin-bottom: 12px;
    }
    .stats-title {
        color: var(--primary-color);
        border-bottom: 2px solid var(--primary-color);
        padding-bottom: 5px;
        margin-bottom: 10px;
        font-size: 1rem;
        font-weight: bold;
    }
    .active-filter {
        border: 3px solid var(--warning-color) !important;
        box-shadow: 0 0 15px rgba(255, 193, 7, 0.5) !important;
    }
    .btn-action {
        cursor: pointer;
    }
    .realisation-stats {
        background: linear-gradient(135deg, #20c997, #17a2b8) !important;
    }
    .cloture-stats {
        background: linear-gradient(135deg, #6f42c1, #5a2d91) !important;
    }
    .date-readonly {
        background-color: #e9ecef;
        color: #6c757d;
        cursor: not-allowed;
    }
    .readonly-field {
        background-color: #e9ecef;
        color: #6c757d;
        cursor: not-allowed;
    }
    .action-line {
        background: #f8f9fa;
        padding: 20px;
        border-radius: 10px;
        border: 1px solid #dee2e6;
        margin-bottom: 20px;
        position: relative;
        transition: all 0.3s ease;
    }
    .action-line:hover {
        background: #e9ecef;
        border-color: #03224c;
    }
    .action-line-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
        padding-bottom: 10px;
        border-bottom: 2px solid #dee2e6;
    }
    .action-line-number {
        font-weight: bold;
        color: var(--primary-color);
        font-size: 1.1rem;
        background: #e9ecef;
        padding: 5px 15px;
        border-radius: 20px;
    }
    .btn-remove-line {
        background: var(--danger-color);
        color: white;
        border: none;
        padding: 8px 15px;
        border-radius: 5px;
        cursor: pointer;
        transition: all 0.3s ease;
    }
    .btn-remove-line:hover {
        background: #c82333;
        transform: scale(1.05);
    }
    .btn-add-line {
        background: var(--success-color);
        color: white;
        border: none;
        padding: 12px 25px;
        border-radius: 8px;
        font-weight: bold;
        margin-top: 10px;
        cursor: pointer;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }
    .btn-add-line:hover {
        background: #218838;
        transform: translateY(-2px);
    }
    .actions-container {
        margin-top: 20px;
    }
    .form-row {
        display: flex;
        flex-wrap: wrap;
        gap: 20px;
        margin-bottom: 15px;
    }
    .form-group-half {
        flex: 1;
        min-width: 250px;
    }
    .form-group-full {
        flex: 100%;
    }
    .select2-container--default .select2-selection--multiple {
        min-height: 38px !important;
        padding: 3px 5px !important;
    }
    .select2-container--default .select2-selection--multiple .select2-selection__choice {
        background-color: var(--primary-color);
        color: white;
        border: 1px solid var(--primary-color);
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
<!-- ═══════════════════════════════════════════════════════════════
     DOCK PUSH RETRACTABLE (bas-gauche) - regroupe les 4 boutons push
     L'utilisateur clique sur l'onglet pour masquer/afficher le dock.
     ═══════════════════════════════════════════════════════════════ -->
<div id="pushDock" class="push-dock">
    <div id="pushDockTab" class="push-dock-tab" onclick="togglePushDock()" title="Afficher / masquer les notifications">
        <i class="fas fa-bell" id="pushDockIcon"></i>
        <span class="push-dock-tab-count" id="pushDockTotal">0</span>
    </div>
    <div id="pushDockItems" class="push-dock-items"></div>
</div>
<style>
.push-dock {
    position: fixed;
    bottom: 24px;
    left: 0;
    z-index: 9998;
    display: flex;
    align-items: flex-end;
    transition: transform .35s cubic-bezier(.4,0,.2,1);
}
.push-dock.collapsed {
    transform: translateX(calc(-100% + 42px));
}
.push-dock-items {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 12px 12px 12px 16px;
    align-items: flex-start;
}
.push-dock-tab {
    align-self: center;
    background: linear-gradient(135deg,#03224c,#1e4a8e);
    color: #fff;
    width: 42px;
    min-height: 90px;
    border-radius: 0 12px 12px 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    cursor: pointer;
    box-shadow: 3px 3px 12px rgba(0,0,0,.2);
    order: 2;
    transition: background .2s;
}
.push-dock-tab:hover { background: linear-gradient(135deg,#1e4a8e,#2e5cae); }
.push-dock-tab i { font-size: 18px; }
.push-dock-tab-count {
    background: #dc3545;
    color: #fff;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 800;
    padding: 2px 8px;
    min-width: 22px;
    text-align: center;
}
.push-dock-tab-count.zero { display: none; }
.push-dock .push-dock-items { order: 1; }
/* Les boutons deplaces dans le dock */
.push-dock .push-dock-btn { position: static !important; }
.push-dock .push-dock-btn button { animation: none !important; }
</style>

<div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-sm-8">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <strong>Gestion des Plans d'Amélioration Continue</strong>
                        </font>
                    </h1>
                </div>
                <div class="col-sm-4 text-right">
                    <!-- Extraction Excel -->
                    <a target="_blank"
                       title="Extraction du Tableau des Plans d'Amélioration au format Excel"
                       onclick="return confirm('Êtes-vous sûr de vouloir extraire tous les plans d\\'amélioration au format Excel ?');"
                       class="btn btn-outline-success extraction-btn"
                       href="extraction_plan_amelioration.php?<?php echo buildQueryString(); ?>">
                        <img src="login-form/images/logoexcle.png" alt="Excel" style="height: 20px; width: auto; margin-right: 5px;">
                        EXTRACTION PAC EXCEL
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-12">
                    <div class="card card-modern">
                        <div class="card-header-modern text-center">
                            <h3 class="card-title mb-0"><i class="fas fa-chart-line mr-2"></i>Gérer la liste des plans d'amélioration</h3>
                            <?php if ($isAdmin || $isConsultant || $isPowerUser): ?>
                            <button onclick="togglePlanForm()" class="btn btn-success mt-3" id="toggleForm">
                                <i class="fas fa-plus"></i> Ajouter un plan d'amélioration
                            </button>
                            <?php endif; ?>

                            <?php if ($isAdmin && $nb_demandes_attente > 0): ?>
                            <!-- Bouton admin : Gérer les demandes d'annulation/suspension -->
                            <button class="btn btn-warning mt-3 ml-2 btn-demandes-admin"
                                    onclick="ouvrirModalGestionDemandes()"
                                    title="<?php echo $nb_demandes_attente; ?> demande(s) en attente de validation">
                                <i class="fas fa-exclamation-triangle mr-1"></i>
                                Gérer les demandes Annul./Susp.
                                <span class="badge badge-danger ml-1" style="font-size:.85rem;animation:pulse 1.5s infinite;">
                                    <?php echo $nb_demandes_attente; ?>
                                </span>
                            </button>
                            <?php elseif ($isAdmin): ?>
                            <button class="btn btn-outline-secondary mt-3 ml-2"
                                    onclick="ouvrirModalGestionDemandes()"
                                    title="Voir l'historique des demandes">
                                <i class="fas fa-history mr-1"></i> Historique demandes
                            </button>
                            <?php endif; ?>

                            <?php if ($nb_demandes_total > 0): ?>
                            <!-- Notification demandes : uniquement "En attente" affiché comme badge -->
                            <?php if ($isAdmin): ?>
                            <!-- Admin : les 3 blocs stats cliquables -->
                            <div class="row justify-content-center mt-3" style="gap:0;">
                                <?php if ($nb_demandes_attente > 0): ?>
                                <div class="col-auto">
                                    <div class="mini-stat-demande mini-stat-att" onclick="ouvrirModalGestionDemandes('En attente')" style="cursor:pointer;">
                                        <div class="mini-stat-icon"><i class="fas fa-hourglass-half"></i></div>
                                        <div class="mini-stat-val"><?php echo $nb_demandes_attente; ?></div>
                                        <div class="mini-stat-label">En attente</div>
                                    </div>
                                </div>
                                <?php endif; ?>
                                <?php if ($nb_demandes_validees > 0): ?>
                                <!-- <div class="col-auto">
                                    <div class="mini-stat-demande mini-stat-val-ok" onclick="ouvrirModalGestionDemandes('Toutes')" style="cursor:pointer;">
                                        <div class="mini-stat-icon"><i class="fas fa-check-circle"></i></div>
                                        <div class="mini-stat-val"><?php echo $nb_demandes_validees; ?></div>
                                        <div class="mini-stat-label">Validées</div>
                                    </div>
                                </div> -->
                                <?php endif; ?>
                                <?php if ($nb_demandes_refusees > 0): ?>
                                <!-- <div class="col-auto">
                                    <div class="mini-stat-demande mini-stat-ref" onclick="ouvrirModalGestionDemandes('Toutes')" style="cursor:pointer;">
                                        <div class="mini-stat-icon"><i class="fas fa-times-circle"></i></div>
                                        <div class="mini-stat-val"><?php echo $nb_demandes_refusees; ?></div>
                                        <div class="mini-stat-label">Refusées</div>
                                    </div>
                                </div> -->
                                <?php endif; ?>
                            </div>
                            <?php else: ?>
                            <!-- Autres profils : uniquement la notif "En attente" si applicable -->
                            <?php if ($nb_demandes_attente > 0): ?>
                            <div class="mt-3 d-inline-flex align-items-center px-3 py-2"
                                 style="background:linear-gradient(135deg,#fff8e1,#fff3cd);border:1.5px solid #ffc107;border-radius:30px;gap:8px;">
                                <span style="width:10px;height:10px;border-radius:50%;background:#ffc107;display:inline-block;animation:pulse 1.5s infinite;flex-shrink:0;"></span>
                                <i class="fas fa-hourglass-half text-warning" style="font-size:13px;"></i>
                                <span style="font-size:13px;font-weight:700;color:#856404;">
                                    <?php echo $nb_demandes_attente; ?> demande<?php echo $nb_demandes_attente > 1 ? 's' : ''; ?> en attente de validation
                                </span>
                                <i class="fas fa-arrow-right text-warning" style="font-size:11px;"></i>
                                <small style="color:#856404;font-size:11.5px;">Cellule Qualité</small>
                            </div>
                            <?php endif; ?>
                            <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Formulaire d'ajout de plan d'amélioration (visible pour tous les profils ayant accès en écriture) -->
    <section class="content form-section" id="planFormSection" style="display: none;">
        <div class="container-fluid">
            <div class="card card-modern">
                <div class="card-header-modern">
                    <h3 class="card-title mb-0"><i class="fas fa-chart-line mr-2"></i>Formulaire de Plan d'Amélioration Continue</h3>
                </div>
                <div class="card-body">
                    <!-- Indicateur d'étapes -->
                    <div class="step-indicator">
                        <div class="step active" id="step1">
                            <div class="step-circle">1</div>
                            <div class="step-label">Déclaration</div>
                        </div>
                        <?php if (!$isAdmin): ?>
                        <div class="step" id="step2">
                            <div class="step-circle">2</div>
                            <div class="step-label">Traitements</div>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <form method="POST" action="create_plan_amelioration.php" id="planForm">
                        <input type="hidden" name="numat" value="<?php echo $numat; ?>">
                        <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s'); ?>">
                        <input type="hidden" name="statut" value="Ouvert">
                        
                        <!-- Étape 1: Déclaration - Pour tous les utilisateurs -->
                        <div class="form-step" id="step1-content">
                            <div class="form-section">
                                <h5><i class="fas fa-file-signature mr-2"></i>Étape 1: Déclaration</h5>
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    Les champs marqués d'un <span style="color:red;font-weight:bold">*</span> sont obligatoires
                                </div>
                                <div class="form-columns-container">
                                    <div class="form-column">
                                        <div class="form-group">
                                            <label class="required-field">Origine/Source:</label>
                                            <div class="input-group-edit">
                                                <select name="idorigine_source" id="selectOrigine" class="form-control select2" required>
                                                    <option value="">Sélectionner une source</option>
                                                    <?php foreach ($origines as $origine): ?>
                                                        <option value="<?php echo htmlspecialchars($origine['idorigine_source']); ?>"
                                                                data-code-source="<?php echo htmlspecialchars($origine['code_source']); ?>">
                                                            <?php echo htmlspecialchars($origine['source']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="button" class="btn btn-add-edit" data-target="#modalOrigine" title="Ajouter une nouvelle source">
                                                    <i class="fas fa-plus"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label>Code Source:</label>
                                            <input type="text" id="inputCodeSource" class="form-control readonly-field" readonly>
                                        </div>
                                    </div>
                                    
                                    <div class="form-column">
                                        <div class="form-group">
                                            <label class="required-field">Nature du constat:</label>
                                            <select name="nature_constat" class="form-control select2" id="nature_constat" required>
                                                <option value="">Sélectionner la nature</option>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label class="required-field">Description du constat:</label>
                                            <textarea name="description_constat" class="form-control" rows="4" required placeholder="Décrire le constat identifié..."></textarea>
                                        </div>
                                    </div>
                                    
                                    <!-- Admin/Consultant : sélecteur Par Processus ou Par Service -->
                                    <?php if ($isAdmin || $isConsultant): ?>
                                    <div class="form-column" id="colProcessusAdmin">
                                        <!-- Boutons de sélection de mode -->
                                        <div class="form-group mb-3">
                                            <label class="font-weight-bold" style="color:#03224c;font-size:13.5px;">
                                                <i class="fas fa-sliders-h mr-2"></i>Mode de sélection <span class="text-danger">*</span>
                                            </label>
                                            <div class="d-flex mt-2" style="gap:10px;">
                                                <label class="mode-select-card active" id="modeCardProcessus" onclick="setModeSelection('processus')">
                                                    <input type="radio" name="mode_selection" value="processus" checked style="display:none;">
                                                    <i class="fas fa-project-diagram mr-1"></i> Par Processus
                                                </label>
                                                <label class="mode-select-card" id="modeCardService" onclick="setModeSelection('service')">
                                                    <input type="radio" name="mode_selection" value="service" style="display:none;">
                                                    <i class="fas fa-building mr-1"></i> Par Service
                                                </label>
                                            </div>
                                        </div>

                                        <!-- Bloc PAR PROCESSUS (visible par défaut) -->
                                        <div id="blocProcessus">
                                            <div class="form-group">
                                                <label class="required-field">Processus concerné :</label>
                                                <div class="input-group-edit">
                                                    <select name="idprocessus" id="selectProcessus" class="form-control select2" required>
                                                        <option value="">Sélectionner un processus</option>
                                                        <?php foreach ($processus as $proc): ?>
                                                            <option value="<?php echo htmlspecialchars($proc['idprocessus']); ?>"
                                                                    data-codeprocessus="<?php echo htmlspecialchars($proc['codeprocessus']); ?>"
                                                                    data-piloteprocessus="<?php echo htmlspecialchars($proc['piloteprocessus']); ?>">
                                                                <?php echo htmlspecialchars($proc['codeprocessus']); ?>-
                                                                <?php echo htmlspecialchars($proc['nomprocessus']); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="button" class="btn btn-add-edit" data-target="#modalProcessus" title="Ajouter un nouveau processus">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label>Code Processus :</label>
                                                <input type="text" id="inputCodeProcessus" class="form-control readonly-field" readonly>
                                            </div>
                                            <div class="form-group">
                                                <label>Pilote Processus :</label>
                                                <input type="text" id="inputPiloteProcessus" class="form-control readonly-field" readonly>
                                            </div>
                                        </div>

                                        <!-- Bloc PAR SERVICE (masqué par défaut) -->
                                        <div id="blocService" style="display:none;animation:fadeIn .3s ease;">
                                            <div class="form-group">
                                                <label class="required-field">
                                                    <i class="fas fa-building mr-1 text-primary"></i>Service concerné :
                                                </label>
                                                <?php if ($isAdmin): ?>
                                                <select name="codeserv_direct" id="selectService" class="form-control select2">
                                                    <option value="">Sélectionner un service</option>
                                                    <?php foreach ($services_form as $svc): ?>
                                                    <option value="<?php echo $svc['codeserv']; ?>">
                                                        <?php echo htmlspecialchars($svc['abrevserv'].' - '.$svc['libserv']); ?>
                                                    </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <?php else: ?>
                                                <input type="hidden" name="codeserv_direct" value="<?php echo htmlspecialchars($codeserv); ?>">
                                                <div class="form-control readonly-field" style="background:#e9ecef;color:#495057;font-weight:600;">
                                                    <i class="fas fa-building mr-2 text-primary"></i>
                                                    <?php
                                                    $nomSvcC = '';
                                                    foreach ($services_form as $s) {
                                                        if ($s['codeserv'] == $codeserv) { $nomSvcC = $s['abrevserv'].' - '.$s['libserv']; break; }
                                                    }
                                                    echo htmlspecialchars($nomSvcC ?: 'Service non défini');
                                                    ?>
                                                </div>
                                                <small class="text-muted mt-1 d-block"><i class="fas fa-lock mr-1"></i>Limité à votre service</small>
                                                <?php endif; ?>
                                            </div>
                                            <div class="alert alert-info mt-2" style="font-size:13px;padding:10px 14px;border-radius:8px;">
                                                <i class="fas fa-info-circle mr-2"></i>
                                                Le PAC sera rattaché directement à ce service, sans processus associé.
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="navigation-buttons">
                                <div></div>
                                <?php if ($isAdmin || $isConsultant): ?>
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-save"></i> Enregistrer le Plan
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-primary" onclick="validateStep(1)">
                                        Suivant <i class="fas fa-arrow-right ml-1"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <?php if (!$isAdmin && !$isConsultant): ?>
                        <!-- Étape 2: Traitements (pour les non-admins et non-consultants, donc PowerUser) -->
                        <div class="form-step" id="step2-content" style="display: none;">
                            <div class="form-section user-only">
                                <h5><i class="fas fa-cogs mr-2"></i>Étape 2: Traitements - Actions Correctives</h5>
                                <div class="form-columns-container">
                                    <div class="form-column">
                                        <!-- Sélecteur mode Processus / Service PowerUser -->
                                        <div class="form-group mb-3">
                                            <label class="font-weight-bold" style="color:#03224c;font-size:13.5px;">
                                                <i class="fas fa-sliders-h mr-2"></i>Mode de sélection <span class="text-danger">*</span>
                                            </label>
                                            <div class="d-flex mt-2" style="gap:10px;">
                                                <label class="mode-select-card active" id="modeCardProcessusU" onclick="setModeSelectionU('processus')">
                                                    <input type="radio" name="mode_selection_u" value="processus" checked style="display:none;">
                                                    <i class="fas fa-project-diagram mr-1"></i> Par Processus
                                                </label>
                                                <label class="mode-select-card" id="modeCardServiceU" onclick="setModeSelectionU('service')">
                                                    <input type="radio" name="mode_selection_u" value="service" style="display:none;">
                                                    <i class="fas fa-building mr-1"></i> Par Service
                                                </label>
                                            </div>
                                        </div>

                                        <!-- Bloc PAR PROCESSUS PowerUser (visible par défaut) -->
                                        <div id="blocProcessusU">
                                            <div class="form-group">
                                                <label class="required-field">Processus concerné :</label>
                                                <div class="input-group-edit">
                                                    <select name="idprocessus" id="selectProcessusUser" class="form-control select2" required>
                                                        <option value="">Sélectionner un processus</option>
                                                        <?php foreach ($processus as $proc): ?>
                                                            <option value="<?php echo htmlspecialchars($proc['idprocessus']); ?>"
                                                                    data-codeprocessus="<?php echo htmlspecialchars($proc['codeprocessus']); ?>"
                                                                    data-piloteprocessus="<?php echo htmlspecialchars($proc['piloteprocessus']); ?>"
                                                                    data-sponsorprocessus="<?php echo htmlspecialchars($proc['sponsorprocessus']); ?>"
                                                                    data-copiloteprocessus="<?php echo htmlspecialchars($proc['copiloteprocessus']); ?>"
                                                                    data-entite="<?php echo htmlspecialchars($proc['entite']); ?>"
                                                                    data-libdirec="<?php echo htmlspecialchars($proc['libdirec']); ?>">
                                                                <?php echo htmlspecialchars($proc['codeprocessus']); ?>-
                                                                <?php echo htmlspecialchars($proc['nomprocessus']); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label>Code Processus :</label>
                                                <input type="text" id="inputCodeProcessusUser" class="form-control readonly-field" readonly>
                                            </div>
                                            <div class="form-group">
                                                <label>Pilote Processus :</label>
                                                <input type="text" id="inputPiloteProcessusUser" class="form-control readonly-field" readonly>
                                            </div>
                                        </div>

                                        <!-- Bloc PAR SERVICE PowerUser (masqué par défaut) -->
                                        <div id="blocServiceU" style="display:none;animation:fadeIn .3s ease;">
                                            <div class="form-group">
                                                <label><i class="fas fa-building mr-1 text-primary"></i>Votre service :</label>
                                                <input type="hidden" name="codeserv_direct" value="<?php echo htmlspecialchars($codeserv); ?>">
                                                <div class="form-control readonly-field" style="background:#e9ecef;color:#495057;font-weight:600;">
                                                    <i class="fas fa-building mr-2 text-primary"></i>
                                                    <?php
                                                    $nomServiceUser = '';
                                                    foreach ($services_form as $s) {
                                                        if ($s['codeserv'] == $codeserv) { $nomServiceUser = $s['abrevserv'].' - '.$s['libserv']; break; }
                                                    }
                                                    echo htmlspecialchars($nomServiceUser ?: 'Service non défini');
                                                    ?>
                                                </div>
                                                <small class="text-muted mt-1 d-block"><i class="fas fa-lock mr-1"></i>Limité à votre service</small>
                                            </div>
                                            <div class="alert alert-info" style="font-size:13px;padding:10px 14px;border-radius:8px;">
                                                <i class="fas fa-info-circle mr-2"></i>
                                                Le PAC sera rattaché directement à votre service, sans processus associé.
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-column">
                                        <div class="alert alert-info">
                                            <i class="fas fa-info-circle mr-2"></i>
                                            Vous pouvez ajouter plusieurs lignes d'actions correctives avec des responsables, collaborateurs et dates de fin prévues.
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Conteneur pour les lignes d'actions -->
                                <div class="actions-container">
                                    <div class="action-line" id="action-line-1" data-line="1">
                                        <div class="action-line-header">
                                            <div class="action-line-number">Action corrective #1</div>
                                            <button type="button" class="btn-remove-line" onclick="removeActionLine(1)" style="display: none;">
                                                <i class="fas fa-trash"></i> Supprimer
                                            </button>
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group-full">
                                                <label class="required-field">Actions correctives/Corrections:</label>
                                                <textarea name="actions_correctives[]" class="form-control" rows="3" required placeholder="Décrire les actions correctives à mettre en œuvre..."></textarea>
                                            </div>
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group-half">
                                                <label class="required-field">Responsable de l'action:</label>
                                                <div class="input-group-edit">
                                                    <select name="idresponsable[]" class="form-control select2" required>
                                                        <option value="">Sélectionner un responsable</option>
                                                        <?php foreach ($responsables as $resp): ?>
                                                            <option value="<?php echo htmlspecialchars($resp['idresponsable']); ?>">
                                                                <?php echo htmlspecialchars($resp['responsable']); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="button" class="btn btn-add-edit" data-target="#modalResponsable" title="Ajouter un nouveau responsable">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="form-group-half">
                                                <label>Collaborateurs pour cette action:</label>
                                                <div class="input-group-edit">
                                                    <select name="collaborateurs[]" class="form-control select2">
                                                        <option value="">Sélectionner des collaborateurs</option>
                                                        <?php foreach ($collaborateurs as $collab): ?>
                                                            <option value="<?php echo htmlspecialchars($collab['collaborateurs']); ?>">
                                                                <?php echo htmlspecialchars($collab['collaborateurs']); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="button" class="btn btn-add-edit" data-target="#modalCollaborateur" title="Ajouter un nouveau collaborateur">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group-half">
                                                <label class="required-field">Date de fin prévue:</label>
                                                <input type="date" name="date_fin_prevue[]" class="form-control" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <button type="button" class="btn-add-line" onclick="addActionLine()">
                                    <i class="fas fa-plus"></i> Ajouter une autre ligne d'action corrective
                                </button>
                            </div>
                            <div class="navigation-buttons">
                                <button type="button" class="btn btn-secondary" onclick="prevStep(1)">
                                    <i class="fas fa-arrow-left mr-1"></i> Précédent
                                </button>
                                <div class="form-group text-right">
                                    <button type="button" onclick="togglePlanForm()" class="btn btn-secondary mr-2">
                                        <i class="fas fa-times"></i> Annuler
                                    </button>
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-save"></i> Enregistrer le Plan
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <script>
    // Déclarer les variables globales pour JavaScript
    const isAdmin = <?php echo $isAdmin ? 'true' : 'false'; ?>;
    const isConsultant = <?php echo $isConsultant ? 'true' : 'false'; ?>;
    let actionLineCounter = 1;
    
    // ═══ CSS mode-select-card ═══════════════════════════════
    $('head').append('<style>' +
    '.mode-select-card{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:20px;cursor:pointer;font-size:13px;font-weight:600;border:2px solid #dee2e6;background:#fff;color:#555;transition:all .2s;margin:0;}' +
    '.mode-select-card:hover{border-color:#03224c;color:#03224c;}' +
    '.mode-select-card.active{border-color:#03224c;background:#03224c;color:#fff;box-shadow:0 4px 12px rgba(3,34,76,.25);}' +
    '</style>');

    // ═══ setModeSelection - Admin/Consultant ═════════════
    function setModeSelection(mode) {
        var cP = document.getElementById('modeCardProcessus');
        var cS = document.getElementById('modeCardService');
        var bP = document.getElementById('blocProcessus');
        var bS = document.getElementById('blocService');
        var selP   = document.getElementById('selectProcessus');
        var selSvc = document.getElementById('selectService');
        if (cP) cP.classList.toggle('active', mode==='processus');
        if (cS) cS.classList.toggle('active', mode==='service');
        if (mode === 'service') {
            if (bP) bP.style.display = 'none';
            if (bS) bS.style.display = 'block';
            if (selP) { selP.removeAttribute('required'); selP.value = ''; }
            if (selSvc) selSvc.setAttribute('required','required');
            if (typeof $.fn.select2 !== 'undefined' && selSvc) setTimeout(function(){ $(selSvc).select2(); },80);
        } else {
            if (bP) bP.style.display = 'block';
            if (bS) bS.style.display = 'none';
            if (selP) selP.setAttribute('required','required');
            if (selSvc) { selSvc.removeAttribute('required'); selSvc.value = ''; }
        }
    }

    // ═══ setModeSelectionU - PowerUser ═══════════════════
    function setModeSelectionU(mode) {
        var cP = document.getElementById('modeCardProcessusU');
        var cS = document.getElementById('modeCardServiceU');
        var bP = document.getElementById('blocProcessusU');
        var bS = document.getElementById('blocServiceU');
        var selP = document.getElementById('selectProcessusUser');
        if (cP) cP.classList.toggle('active', mode==='processus');
        if (cS) cS.classList.toggle('active', mode==='service');
        if (mode === 'service') {
            if (bP) bP.style.display = 'none';
            if (bS) bS.style.display = 'block';
            if (selP) { selP.removeAttribute('required'); selP.value = ''; }
        } else {
            if (bP) bP.style.display = 'block';
            if (bS) bS.style.display = 'none';
            if (selP) selP.setAttribute('required','required');
        }
    }

    // ═══ Gestion champs liés au processus ════════════════
    // Gestion automatique des champs liés au processus (pour admins et consultants)
    $('#selectProcessus').on('change', function() {
        const selectedOption = $(this).find('option:selected');
        const codeProcessus = selectedOption.data('codeprocessus');
        const piloteProcessus = selectedOption.data('piloteprocessus');
        $('#inputCodeProcessus').val(codeProcessus || '');
        $('#inputPiloteProcessus').val(piloteProcessus || '');
    });
    
    // Gestion automatique des champs liés au processus (pour PowerUser)
    $('#selectProcessusUser').on('change', function() {
        const selectedOption = $(this).find('option:selected');
        const codeProcessus = selectedOption.data('codeprocessus');
        const piloteProcessus = selectedOption.data('piloteprocessus');
        $('#inputCodeProcessusUser').val(codeProcessus || '');
        $('#inputPiloteProcessusUser').val(piloteProcessus || '');
    });
    
    // Mettre à jour les options de nature
    function updateNatureOptions() {
        const natureSelect = document.getElementById('nature_constat');
        
        natureSelect.innerHTML = '<option value="">Sélectionner la nature</option>';
        
        if (isAdmin) {
            const options = [
                {value: 'NC', text: 'NC'},
                {value: 'PA', text: 'PA'},
                {value: 'PS', text: 'PS'},
                {value: 'SA', text: 'SA'},
                {value: 'AA', text: 'AA'}
            ];
            options.forEach(option => {
                const opt = document.createElement('option');
                opt.value = option.value;
                opt.textContent = option.text;
                natureSelect.appendChild(opt);
            });
        } else if (isConsultant) {
            // Consultant voit toutes les natures également (lecture étendue)
            const options = [
                {value: 'NC', text: 'NC'},
                {value: 'PA', text: 'PA'},
                {value: 'PS', text: 'PS'},
                {value: 'SA', text: 'SA'},
                {value: 'AA', text: 'AA'}
            ];
            options.forEach(option => {
                const opt = document.createElement('option');
                opt.value = option.value;
                opt.textContent = option.text;
                natureSelect.appendChild(opt);
            });
        } else {
            // PowerUser voit seulement SA et AA
            const options = [
                {value: 'SA', text: 'SA'},
                {value: 'AA', text: 'AA'}
            ];
            options.forEach(option => {
                const opt = document.createElement('option');
                opt.value = option.value;
                opt.textContent = option.text;
                natureSelect.appendChild(opt);
            });
        }
    }
    
    function addActionLine() {
        actionLineCounter++;
        const newLineId = 'action-line-' + actionLineCounter;
        
        const newLine = document.createElement('div');
        newLine.className = 'action-line';
        newLine.id = newLineId;
        newLine.setAttribute('data-line', actionLineCounter);
        
        newLine.innerHTML = `
            <div class="action-line-header">
                <div class="action-line-number">Action corrective #${actionLineCounter}</div>
                <button type="button" class="btn-remove-line" onclick="removeActionLine(${actionLineCounter})">
                    <i class="fas fa-trash"></i> Supprimer
                </button>
            </div>
            <div class="form-row">
                <div class="form-group-full">
                    <label class="required-field">Actions correctives/Corrections:</label>
                    <textarea name="actions_correctives[]" class="form-control" rows="3" required placeholder="Décrire les actions correctives à mettre en œuvre..."></textarea>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group-half">
                    <label class="required-field">Responsable de l'action:</label>
                    <div class="input-group-edit">
                        <select name="idresponsable[]" class="form-control select2-single" required>
                            <option value="">Sélectionner un responsable</option>
                            <?php foreach ($responsables as $resp): ?>
                                <option value="<?php echo htmlspecialchars($resp['idresponsable']); ?>">
                                    <?php echo htmlspecialchars($resp['responsable']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-add-edit" data-target="#modalResponsable" title="Ajouter un nouveau responsable">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                </div>
                <div class="form-group-half"> 
                    <label>Collaborateurs pour cette action:</label>
                    <div class="input-group-edit">
                        <select name="collaborateurs[]" class="form-control select2-single">
                            <option value="">Sélectionner des collaborateurs</option>
                            <?php foreach ($collaborateurs as $collab): ?>
                                <option value="<?php echo htmlspecialchars($collab['collaborateurs']); ?>">
                                    <?php echo htmlspecialchars($collab['collaborateurs']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-add-edit" data-target="#modalCollaborateur" title="Ajouter un nouveau collaborateur">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group-half">
                    <label class="required-field">Date de fin prévue:</label>
                    <input type="date" name="date_fin_prevue[]" class="form-control" required>
                </div>
            </div>
        `;
        
        document.querySelector('.actions-container').appendChild(newLine);
        
        setTimeout(() => {
            $('#' + newLineId + ' .select2-single').select2();
            $('#' + newLineId + ' .select2-multiple').select2({
                placeholder: "Sélectionner des collaborateurs",
                allowClear: true
            });
        }, 100);
        
        if (actionLineCounter > 1) {
            const firstLine = document.getElementById('action-line-1');
            const firstRemoveBtn = firstLine.querySelector('.btn-remove-line');
            firstRemoveBtn.style.display = 'block';
        }
    }
    
    function removeActionLine(lineNumber) {
        if (actionLineCounter <= 1) {
            return;
        }
        
        const lineToRemove = document.getElementById('action-line-' + lineNumber);
        if (lineToRemove) {
            lineToRemove.remove();
            actionLineCounter--;
            
            const actionLines = document.querySelectorAll('.action-line');
            actionLines.forEach((line, index) => {
                const newLineNumber = index + 1;
                line.setAttribute('data-line', newLineNumber);
                line.id = 'action-line-' + newLineNumber;
                
                const numberElement = line.querySelector('.action-line-number');
                if (numberElement) {
                    numberElement.textContent = 'Action corrective #' + newLineNumber;
                }
                
                const removeBtn = line.querySelector('.btn-remove-line');
                if (removeBtn) {
                    removeBtn.setAttribute('onclick', 'removeActionLine(' + newLineNumber + ')');
                }
            });
            
            if (actionLineCounter === 1) {
                const firstRemoveBtn = document.querySelector('#action-line-1 .btn-remove-line');
                if (firstRemoveBtn) {
                    firstRemoveBtn.style.display = 'none';
                }
            }
        }
    }
    
    document.addEventListener('DOMContentLoaded', function() {
        $('.select2').select2();
        $('.select2-multiple').select2({
            placeholder: "Sélectionner des collaborateurs",
            allowClear: true
        });
        
        $('.btn-add-edit').click(function() {
            const targetModal = $(this).data('target');
            $(targetModal).modal('show');
        });
        
        $('#selectOrigine').on('change', function() {
            const selectedOption = $(this).find('option:selected');
            const codeSource = selectedOption.data('code-source');
            $('#inputCodeSource').val(codeSource || '');
        });
        
        updateNatureOptions();
    });
    </script>

    <!-- ================================================
         STATISTIQUES MASQUABLES
         ================================================ -->
    <section class="content stats-section" id="statsSection">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-md-12 d-flex align-items-center justify-content-between">
                    <h4 class="stats-title mb-0">
                        <i class="fas fa-chart-bar mr-2"></i>Statistiques des Plans d'Amélioration
                        <?php if ($filterOrigine || $filterProcessus || $filterNature || $filterStatut || $filterAnnee || $filterAcceptation || $filterService || $filterResponsable): ?>
                            <small class="text-muted">(Filtres appliqués)</small>
                        <?php endif; ?>
                    </h4>
                    <button class="btn btn-outline-secondary btn-sm" id="btnToggleStats" onclick="toggleStats()" title="Afficher / Masquer les statistiques">
                        <i class="fas fa-eye-slash" id="statsToggleIcon"></i>
                        <span id="statsToggleText">Masquer</span>
                    </button>
                </div>
            </div>

            <div id="statsContent">

            <style>
            .kc{border:none;border-radius:8px;padding:7px 10px;text-align:center;color:#fff;
                transition:.2s;cursor:pointer;box-shadow:0 3px 8px rgba(0,0,0,.10);}
            .kc:hover{transform:translateY(-2px);box-shadow:0 6px 14px rgba(0,0,0,.15);}
            .kc .kn{font-size:1.3rem;font-weight:900;line-height:1;}
            .kc .kl{font-size:.68rem;font-weight:600;opacity:.95;line-height:1.15;margin-top:1px;}
            .kc .ks{font-size:.62rem;opacity:.82;}
            .kc.active-filter{border:2px solid #ffc107 !important;box-shadow:0 0 10px rgba(255,193,7,.5) !important;}
            .sec-hdr{display:flex;align-items:center;justify-content:space-between;
                     border-bottom:2px solid #03224c;padding-bottom:4px;margin-bottom:7px;}
            .sec-hdr h6{margin:0;color:#03224c;font-weight:700;font-size:12.5px;}
            .btn-calc{background:rgba(3,34,76,.1);border:1px solid #03224c;color:#03224c;
                      border-radius:50%;width:20px;height:20px;font-size:10px;cursor:pointer;
                      line-height:18px;text-align:center;padding:0;transition:.2s;}
            .btn-calc:hover{background:#03224c;color:#fff;}
            #statsContent .row{margin-bottom:2px !important;}
            #statsContent .mb-2{margin-bottom:5px !important;}
            #statsContent .mb-3{margin-bottom:9px !important;}
            </style>

            <!-- ① Acceptation des PAC -->
            <div class="row mb-3">
              <div class="col-12"><div class="sec-hdr">
                <h6><i class="fas fa-check-circle mr-2" style="color:#28a745;"></i>Acceptation des PAC</h6>
                <button class="btn-calc" onclick="showPacInfo('acceptation')" title="Mode de calcul">&#9432;</button>
              </div></div>
              <div class="col-md-3 col-6 mb-2">
                <div class="kc <?php echo ($filterAcceptation === '') ? 'active-filter' : ''; ?>"
                     style="background:linear-gradient(135deg,#03224c,#1e4a8e);" onclick="applyFilter('acceptation', '')">
                  <div class="kn"><?php echo $total_plans; ?></div><div class="kl">Total des PAC</div><div class="ks">Selon les filtres</div>
                </div>
              </div>
              <div class="col-md-3 col-6 mb-2">
                <div class="kc <?php echo ($filterAcceptation === 'Oui') ? 'active-filter' : ''; ?>"
                     style="background:linear-gradient(135deg,#28a745,#2ecc71);" onclick="applyFilter('acceptation', 'Oui')">
                  <div class="kn"><?php echo $stats_data['acceptation_oui']; ?></div><div class="kl">PAC Acceptés</div>
                  <div class="ks"><?php echo round(($stats_data['acceptation_oui'] / max($total_plans, 1)) * 100, 1); ?>%</div>
                </div>
              </div>
              <div class="col-md-3 col-6 mb-2">
                <div class="kc <?php echo ($filterAcceptation === 'attente') ? 'active-filter' : ''; ?>"
                     style="background:linear-gradient(135deg,#fd7e14,#e55a00);" onclick="applyFilter('acceptation', 'attente')">
                  <div class="kn"><?php echo $stats_data['acceptation_attente']; ?></div><div class="kl">PAC en Attente</div>
                  <div class="ks"><?php echo round(($stats_data['acceptation_attente'] / max($total_plans, 1)) * 100, 1); ?>%</div>
                </div>
              </div>
              <div class="col-md-3 col-6 mb-2">
                <div class="kc" style="background:linear-gradient(135deg,#dc3545,#c82333);">
                  <div class="kn"><?php echo $stats_data['acceptation_sans_preuve']; ?></div><div class="kl">Acceptés sans Preuve</div>
                  <div class="ks"><?php echo $stats_data['acceptation_oui'] > 0 ? round(($stats_data['acceptation_sans_preuve'] / max($stats_data['acceptation_oui'], 1)) * 100, 1) : 0; ?>%</div>
                </div>
              </div>
            </div>

            <!-- ② Répartition par Statut -->
            <div class="row mb-3">
              <div class="col-12"><div class="sec-hdr">
                <h6><i class="fas fa-tasks mr-2" style="color:#6c757d;"></i>Répartition par Statut</h6>
                <button class="btn-calc" onclick="showPacInfo('statut')" title="Mode de calcul">&#9432;</button>
              </div></div>
              <div class="col-md-2 col-4 mb-2">
                <div class="kc <?php echo ($filterStatut === '') ? 'active-filter' : ''; ?>"
                     style="background:linear-gradient(135deg,#03224c,#1e4a8e);" onclick="applyFilter('statut', '')">
                  <div class="kn"><?php echo $total_plans; ?></div><div class="kl">Total PAC</div><div class="ks">100%</div>
                </div>
              </div>
              <div class="col-md-2 col-4 mb-2">
                <div class="kc <?php echo ($filterStatut === 'Ouvert') ? 'active-filter' : ''; ?>"
                     style="background:linear-gradient(135deg,#dc3545,#c82333);" onclick="applyFilter('statut', 'Ouvert')">
                  <div class="kn"><?php echo $stats_data['statuts']['Ouvert']; ?></div><div class="kl">PAC Ouverts</div>
                  <div class="ks"><?php echo round(($stats_data['statuts']['Ouvert'] / max($total_plans, 1)) * 100, 1); ?>%</div>
                </div>
              </div>
              <div class="col-md-2 col-4 mb-2">
                <div class="kc <?php echo ($filterStatut === 'Terminé') ? 'active-filter' : ''; ?>"
                     style="background:linear-gradient(135deg,#28a745,#2ecc71);" onclick="applyFilter('statut', 'Terminé')">
                  <div class="kn"><?php echo $stats_data['statuts']['Terminé']; ?></div><div class="kl">Plans Terminés</div>
                  <div class="ks"><?php echo round(($stats_data['statuts']['Terminé'] / max($total_plans, 1)) * 100, 1); ?>%</div>
                </div>
              </div>
              <div class="col-md-2 col-4 mb-2">
                <div class="kc <?php echo ($filterStatut === 'Clôturé') ? 'active-filter' : ''; ?>"
                     style="background:linear-gradient(135deg,#6c757d,#5a6268);" onclick="applyFilter('statut', 'Clôturé')">
                  <div class="kn"><?php echo $stats_data['statuts']['Clôturé']; ?></div><div class="kl">Plans Clôturés</div>
                  <div class="ks"><?php echo round(($stats_data['statuts']['Clôturé'] / max($total_plans, 1)) * 100, 1); ?>%</div>
                </div>
              </div>
              <div class="col-md-2 col-4 mb-2">
                <div class="kc <?php echo ($filterStatut === 'Annulé') ? 'active-filter' : ''; ?>"
                     style="background:linear-gradient(135deg,#ffc107,#d39e00);" onclick="applyFilter('statut', 'Annulé')">
                  <div class="kn"><?php echo $stats_data['statuts']['Annulé']; ?></div><div class="kl">Plans Annulés</div>
                  <div class="ks"><?php echo round(($stats_data['statuts']['Annulé'] / max($total_plans, 1)) * 100, 1); ?>%</div>
                </div>
              </div>
              <div class="col-md-1 col-4 mb-2">
                <div class="kc <?php echo ($filterStatut === 'Suspendue') ? 'active-filter' : ''; ?>"
                     style="background:linear-gradient(135deg,#17a2b8,#138496);" onclick="applyFilter('statut', 'Suspendue')">
                  <div class="kn"><?php echo $stats_data['statuts']['Suspendue']; ?></div><div class="kl">Suspendus</div>
                  <div class="ks"><?php echo round(($stats_data['statuts']['Suspendue'] / max($total_plans, 1)) * 100, 1); ?>%</div>
                </div>
              </div>
              <div class="col-md-1 col-4 mb-2">
                <div class="kc" style="background:linear-gradient(135deg,#6f42c1,#5a2d91);">
                  <div class="kn"><?php echo $stats_data['statuts']['Sans statut']; ?></div><div class="kl">Sans statut</div>
                  <div class="ks"><?php echo round(($stats_data['statuts']['Sans statut'] / max($total_plans, 1)) * 100, 1); ?>%</div>
                </div>
              </div>
            </div>

            <!-- ③ Indicateurs de Performance -->
            <div class="row mb-3">
              <div class="col-12"><div class="sec-hdr">
                <h6><i class="fas fa-chart-line mr-2" style="color:#28a745;"></i>Indicateurs de Performance</h6>
                <button class="btn-calc" onclick="showPacInfo('perf')" title="Mode de calcul">&#9432;</button>
              </div></div>
              <div class="col-md-3 col-6 mb-2">
                <div class="kc realisation-stats">
                  <div class="kn"><?php echo $stats_data['realisation']['realisees']; ?></div><div class="kl">Actions Réalisées</div><div class="ks">Terminé + Clôturé</div>
                </div>
              </div>
              <div class="col-md-3 col-6 mb-2">
                <div class="kc" style="background:linear-gradient(135deg,#28a745,#20c997);">
                  <div class="kn"><?php echo $stats_data['realisation']['taux_realisation']; ?>%</div><div class="kl">Taux de Réalisation</div><div class="ks">Réalisées / Total</div>
                </div>
              </div>
              <div class="col-md-3 col-6 mb-2">
                <div class="kc cloture-stats">
                  <div class="kn"><?php echo $stats_data['realisation']['cloturees']; ?></div><div class="kl">Actions Clôturées</div><div class="ks">Clôturé uniquement</div>
                </div>
              </div>
              <div class="col-md-3 col-6 mb-2">
                <div class="kc" style="background:linear-gradient(135deg,#17a2b8,#138496);">
                  <div class="kn"><?php echo $stats_data['realisation']['taux_cloture']; ?>%</div><div class="kl">Taux de Clôture</div><div class="ks">Clôturées / Réalisées</div>
                </div>
              </div>
            </div>

            <!-- ④ Autres Métriques par Nature -->
            <div class="row">
              <div class="col-12"><div class="sec-hdr">
                <h6><i class="fas fa-chart-pie mr-2" style="color:#fd7e14;"></i>Autres Métriques (par Nature)</h6>
                <button class="btn-calc" onclick="showPacInfo('nature')" title="Mode de calcul">&#9432;</button>
              </div></div>
              <?php
              $nkpis=[
                ['key'=>'NC','lbl'=>'Non-Conformités',       'g1'=>'#dc3545','g2'=>'#c82333'],
                ['key'=>'PA','lbl'=>'Actions Préventives',   'g1'=>'#ffc107','g2'=>'#d39e00'],
                ['key'=>'PS','lbl'=>'Actions Correctives',   'g1'=>'#6f42c1','g2'=>'#5a2d91'],
                ['key'=>'SA','lbl'=>'Suggestions Amélio.',   'g1'=>'#20c997','g2'=>'#17a2b8'],
                ['key'=>'AA','lbl'=>"Actions d'Amélioration",'g1'=>'#fd7e14','g2'=>'#e55a00'],
              ];
              foreach ($nkpis as $nk): ?>
              <div class="col-md-2 col-4 mb-2">
                <div class="kc <?php echo ($filterNature === $nk['key']) ? 'active-filter' : ''; ?>"
                     style="background:linear-gradient(135deg,<?php echo $nk['g1'];?>,<?php echo $nk['g2'];?>);"
                     onclick="applyFilter('nature', '<?php echo $nk['key']; ?>')">
                  <div class="kn"><?php echo $stats_data['natures'][$nk['key']]; ?></div>
                  <div class="kl"><?php echo $nk['lbl']; ?></div>
                  <div class="ks"><?php echo round(($stats_data['natures'][$nk['key']] / max($total_plans, 1)) * 100, 1); ?>% | <?php echo $nk['key']; ?></div>
                </div>
              </div>
              <?php endforeach; ?>
            </div>

            </div><!-- /statsContent -->
        </div>
    </section>

    <!-- ========================================================
         MODALE NOTIFICATIONS PAC - PAC acceptés avec calendrier
         ======================================================== -->
    <?php
    // Compter les notifications du jour (format dd-mm-yyyy) avec les permissions
    $today_notif = date('d-m-Y');
    $notif_sql = "SELECT COUNT(*) as cnt FROM plan_amelioration_continu_smq pac
                  LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                  LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                  LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                  WHERE pac.statut != 'Clôturé'
                  AND ((pac.acceptation_pac = 'OUI' AND SUBSTRING_INDEX(pac.datesaizi,' ',1) = :dt)
                    OR (pac.ref_preuves_mise_en_oeuvre = 'Oui' AND SUBSTRING_INDEX(pac.datesaizi,' ',1) = :dt2))";
    $notif_params = [':dt' => $today_notif, ':dt2' => $today_notif];
    $accNotif = acc_clause_proc_ou_service_named('pac.idprocessus', 'pac.codeserv_direct', $codeserv, 'apNotif');
    $notif_sql .= $accNotif['sql'];
    foreach ($accNotif['params'] as $pk => $pv) { $notif_params[$pk] = $pv; }
    $notif_stmt = $pdo->prepare($notif_sql);
    $notif_stmt->execute($notif_params);
    $notif_count_today = $notif_stmt->fetchColumn();

    // ══════════════════════════════════════════════════════════════════
    // PUSH ADMIN : Actions mises en oeuvre par les pilotes (en attente de suivi)
    // Critères : acceptation_pac=Oui, ref_preuves_mise_en_oeuvre non vide,
    //            ref_preuve_dispo_server non vide/null, statut NOT IN (Terminé, Clôturé)
    // Tant que l'action n'est pas Terminée/Clôturée, elle reste comptée.
    // ══════════════════════════════════════════════════════════════════
    $mo_count = 0;
    if ($isAdmin) {
        $mo_sql = "SELECT COUNT(*) FROM plan_amelioration_continu_smq pac
                   WHERE pac.acceptation_pac = 'Oui'
                   AND pac.ref_preuves_mise_en_oeuvre IS NOT NULL AND pac.ref_preuves_mise_en_oeuvre != ''
                   AND pac.ref_preuve_dispo_server IS NOT NULL AND pac.ref_preuve_dispo_server != ''
                   AND (pac.statut IS NULL OR pac.statut NOT IN ('Terminé','Clôturé','Annulé','Suspendue'))";
        $mo_count = (int)$pdo->query($mo_sql)->fetchColumn();
    }

    // ══════════════════════════════════════════════════════════════════
    // PUSH ADMIN 2 : Evaluations de l'efficacite a realiser
    // Critères : action_efficace non vide, nouveaux_risques_opportunites non vide,
    //            date_verification_efficacite vide/0000-00-00/NULL, statut = Terminé
    // Dès que date_verification_efficacite est renseignée, le PAC disparait (Clôturé).
    // ══════════════════════════════════════════════════════════════════
    $eval_count = 0;
    if ($isAdmin) {
        $eval_sql = "SELECT COUNT(*) FROM plan_amelioration_continu_smq pac
                     WHERE pac.action_efficace IS NOT NULL AND pac.action_efficace != ''
                     AND pac.nouveaux_risques_opportunites IS NOT NULL AND pac.nouveaux_risques_opportunites != ''
                     AND (pac.date_verification_efficacite IS NULL
                          OR pac.date_verification_efficacite = '0000-00-00'
                          OR pac.date_verification_efficacite = '')
                     AND pac.statut = 'Terminé'";
        $eval_count = (int)$pdo->query($eval_sql)->fetchColumn();
    }

    // ══════════════════════════════════════════════════════════════════
    // PUSH 4 (TOUS LES USERS) : PAC acceptés mais SANS mise en oeuvre
    // Critères : acceptation_pac = 'Oui' ET date_mise_en_oeuvre vide/0000-00-00/NULL
    // Le PAC a été accepté mais le pilote n'a pas encore démarré la mise en oeuvre.
    // Filtré selon le profil (Admin=tout, Consultant=direction, PowerUser=service).
    // ══════════════════════════════════════════════════════════════════
    $sansmeo_count = 0;
    $sansmeo_sql = "SELECT COUNT(*) FROM plan_amelioration_continu_smq pac
                    LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                    LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                    LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                    WHERE pac.acceptation_pac = 'Oui'
                    AND (pac.date_mise_en_oeuvre IS NULL
                         OR pac.date_mise_en_oeuvre = '0000-00-00'
                         OR pac.date_mise_en_oeuvre = '')
                    AND (pac.statut IS NULL OR pac.statut NOT IN ('Annulé','Suspendue'))";
    $sansmeo_params = [];
    $accSansMeo = acc_clause_proc_ou_service('pac.idprocessus', 'pac.codeserv_direct', $codeserv);
    $sansmeo_sql .= $accSansMeo['sql'];
    foreach ($accSansMeo['params'] as $v) { $sansmeo_params[] = $v; }
    $sansmeo_stmt = $pdo->prepare($sansmeo_sql);
    $sansmeo_stmt->execute($sansmeo_params);
    $sansmeo_count = (int)$sansmeo_stmt->fetchColumn();
    ?>

    <?php if ($isAdmin && $mo_count > 0): ?>
    <!-- ═══ BOUTON PUSH FLOTTANT : Actions Mises en Oeuvre (Admin) ═══ -->
    <div class="push-dock-btn">
        <button class="btn btn-lg shadow"
                style="border-radius:50px;font-weight:bold;background:linear-gradient(135deg,#28a745,#20c997);color:#fff;animation:pulseGreen 2s infinite;border:none;"
                data-toggle="modal" data-target="#modalMiseEnOeuvre"
                title="Actions mises en oeuvre par les pilotes - en attente de suivi">
            <i class="fas fa-rocket mr-2"></i>
            <span class="badge badge-light" id="moBadge" style="font-size:1rem;color:#28a745;"><?php echo $mo_count; ?></span>
            Actions à suivre
        </button>
    </div>
    <style>
    @keyframes pulseGreen {
        0%   { box-shadow: 0 0 0 0 rgba(40,167,69,.5); }
        70%  { box-shadow: 0 0 0 14px rgba(40,167,69,0); }
        100% { box-shadow: 0 0 0 0 rgba(40,167,69,0); }
    }
    @keyframes slideInRight {
        from { transform: translateX(120%); opacity: 0; }
        to   { transform: translateX(0); opacity: 1; }
    }
    @keyframes slideOutRight {
        from { transform: translateX(0); opacity: 1; }
        to   { transform: translateX(120%); opacity: 0; }
    }
    </style>
    <?php endif; ?>

    <!-- ═══ MODALE : Actions Mises en Oeuvre ═══ -->
    <div class="modal fade" id="modalMiseEnOeuvre" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-xl" role="document" style="max-width:92vw;">
            <div class="modal-content" style="border-radius:14px;overflow:hidden;">
                <div class="modal-header" style="background:linear-gradient(135deg,#1e8449,#28a745);color:#fff;padding:18px 24px;">
                    <div>
                        <h5 class="modal-title mb-1" style="font-weight:700;">
                            <i class="fas fa-rocket mr-2"></i>Actions Mises en Oeuvre par les Pilotes
                        </h5>
                        <small style="opacity:.8;font-size:12px;">
                            <i class="fas fa-info-circle mr-1"></i>Preuve saisie + preuve serveur, action pas encore Terminée ni Clôturée
                        </small>
                    </div>
                    <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
                </div>
                <div class="modal-body" style="background:#f8f9fc;padding:20px;">
                    <!-- Bandeau explicatif conditions -->
                    <div style="background:#e8f6ee;border-left:5px solid #28a745;border-radius:10px;padding:14px 18px;margin-bottom:18px;">
                        <div style="font-weight:700;color:#1e8449;font-size:13.5px;margin-bottom:6px;">
                            <i class="fas fa-question-circle mr-1"></i>Comment fonctionne ce tableau ?
                        </div>
                        <div style="font-size:12.5px;color:#2d5f43;line-height:1.6;">
                            Ce tableau liste les actions que <strong>les pilotes ont mises en oeuvre</strong> et qui attendent votre suivi/clôture.
                            Une action y apparait uniquement lorsque <strong>les 4 conditions</strong> suivantes sont réunies :
                            <ul style="margin:6px 0 0 0;padding-left:20px;">
                                <li>Le PAC est <strong>accepté</strong> (acceptation_pac = Oui)</li>
                                <li>Une <strong>référence de preuve</strong> de mise en oeuvre a été saisie</li>
                                <li>La <strong>preuve est disponible sur le serveur</strong> (référence serveur renseignée)</li>
                                <li>Le statut n'est <strong>ni Terminé ni Clôturé</strong></li>
                            </ul>
                            <div style="margin-top:6px;"><i class="fas fa-arrow-right mr-1 text-success"></i>Dès que vous passez l'action en <strong>Terminé</strong> ou <strong>Clôturé</strong>, elle disparait automatiquement de cette liste.</div>
                        </div>
                    </div>
                    <div class="d-flex align-items-center justify-content-between flex-wrap mb-3" style="gap:10px;">
                        <span style="font-size:14px;font-weight:600;color:#1e8449;">
                            <i class="fas fa-list-check mr-1"></i><span id="moCountLabel"><?php echo $mo_count; ?></span> action(s) en attente de suivi
                        </span>
                        <div class="d-flex align-items-center" style="gap:8px;flex-wrap:wrap;">
                            <select id="moProcessusFilter" onchange="moFilterProcessus()"
                                    style="border:1.5px solid #dee2e6;border-radius:20px;padding:6px 14px;font-size:13px;outline:none;max-width:240px;">
                                <option value="">Tous les processus</option>
                            </select>
                            <div style="position:relative;">
                                <i class="fas fa-search" style="position:absolute;left:12px;top:9px;color:#aaa;font-size:13px;"></i>
                                <input type="text" id="moSearch" placeholder="Filtrer..."
                                       oninput="moFilter(this.value)"
                                       style="padding:7px 14px 7px 34px;border:1.5px solid #dee2e6;border-radius:20px;font-size:13px;width:220px;outline:none;">
                            </div>
                        </div>
                    </div>
                    <div id="moTableContainer">
                        <div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x text-success"></i><p class="mt-2 text-muted">Chargement...</p></div>
                    </div>
                </div>
                <div class="modal-footer" style="background:#f8f9fa;">
                    <small class="text-muted mr-auto"><i class="fas fa-sync-alt mr-1"></i>Actualisation automatique toutes les 60 secondes</small>
                    <button type="button" class="btn btn-outline-success" onclick="chargerMiseEnOeuvre()"><i class="fas fa-sync-alt mr-1"></i>Actualiser</button>
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
                </div>
            </div>
        </div>
    </div>

    <?php if ($isAdmin && $eval_count > 0): ?>
    <!-- ═══ BOUTON PUSH FLOTTANT 2 : Evaluation de l'efficacite (Admin) ═══ -->
    <div class="push-dock-btn">
        <button class="btn btn-lg shadow"
                style="border-radius:50px;font-weight:bold;background:linear-gradient(135deg,#6f42c1,#8e44ad);color:#fff;animation:pulsePurple 2s infinite;border:none;"
                data-toggle="modal" data-target="#modalEvalEfficacite"
                title="Evaluations de l'efficacite a realiser">
            <i class="fas fa-clipboard-check mr-2"></i>
            <span class="badge badge-light" id="evalBadge" style="font-size:1rem;color:#6f42c1;"><?php echo $eval_count; ?></span>
            Efficacité à évaluer
        </button>
    </div>
    <style>
    @keyframes pulsePurple {
        0%   { box-shadow: 0 0 0 0 rgba(111,66,193,.5); }
        70%  { box-shadow: 0 0 0 14px rgba(111,66,193,0); }
        100% { box-shadow: 0 0 0 0 rgba(111,66,193,0); }
    }
    </style>
    <?php endif; ?>

    <!-- ═══ MODALE : Evaluation de l'efficacite ═══ -->
    <div class="modal fade" id="modalEvalEfficacite" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-xl" role="document" style="max-width:92vw;">
            <div class="modal-content" style="border-radius:14px;overflow:hidden;">
                <div class="modal-header" style="background:linear-gradient(135deg,#5a2d91,#8e44ad);color:#fff;padding:18px 24px;">
                    <div>
                        <h5 class="modal-title mb-1" style="font-weight:700;">
                            <i class="fas fa-clipboard-check mr-2"></i>Évaluation de l'Efficacité des Actions
                        </h5>
                        <small style="opacity:.8;font-size:12px;">
                            <i class="fas fa-info-circle mr-1"></i>Actions Terminées, efficacité renseignée, en attente de vérification finale (clôture)
                        </small>
                    </div>
                    <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
                </div>
                <div class="modal-body" style="background:#f8f9fc;padding:20px;">
                    <!-- Bandeau explicatif conditions -->
                    <div style="background:#f3ecfb;border-left:5px solid #6f42c1;border-radius:10px;padding:14px 18px;margin-bottom:18px;">
                        <div style="font-weight:700;color:#5a2d91;font-size:13.5px;margin-bottom:6px;">
                            <i class="fas fa-question-circle mr-1"></i>Comment fonctionne ce tableau ?
                        </div>
                        <div style="font-size:12.5px;color:#4a2c6b;line-height:1.6;">
                            Ce tableau liste les actions <strong>terminées</strong> dont l'efficacité a été renseignée et qui attendent la
                            <strong>vérification finale avant clôture</strong>. Une action y apparait uniquement lorsque <strong>les 4 conditions</strong> suivantes sont réunies :
                            <ul style="margin:6px 0 0 0;padding-left:20px;">
                                <li>L'<strong>efficacité de l'action</strong> est renseignée (action_efficace)</li>
                                <li>Les <strong>nouveaux risques / opportunités</strong> sont renseignés</li>
                                <li>La <strong>date de vérification d'efficacité</strong> n'est pas encore saisie</li>
                                <li>Le statut est <strong>Terminé</strong></li>
                            </ul>
                            <div style="margin-top:6px;"><i class="fas fa-arrow-right mr-1" style="color:#6f42c1;"></i>Dès que vous saisissez la <strong>date de vérification d'efficacité</strong>, le PAC passe en <strong>Clôturé</strong> et disparait de cette liste.</div>
                        </div>
                    </div>
                    <div class="d-flex align-items-center justify-content-between flex-wrap mb-3" style="gap:10px;">
                        <span style="font-size:14px;font-weight:600;color:#5a2d91;">
                            <i class="fas fa-list-check mr-1"></i><span id="evalCountLabel"><?php echo $eval_count; ?></span> action(s) à évaluer
                        </span>
                        <div class="d-flex align-items-center" style="gap:8px;flex-wrap:wrap;">
                            <select id="evalProcessusFilter" onchange="evalFilterProcessus()"
                                    style="border:1.5px solid #dee2e6;border-radius:20px;padding:6px 14px;font-size:13px;outline:none;max-width:240px;">
                                <option value="">Tous les processus</option>
                            </select>
                            <div style="position:relative;">
                                <i class="fas fa-search" style="position:absolute;left:12px;top:9px;color:#aaa;font-size:13px;"></i>
                                <input type="text" id="evalSearch" placeholder="Filtrer..."
                                       oninput="evalFilter(this.value)"
                                       style="padding:7px 14px 7px 34px;border:1.5px solid #dee2e6;border-radius:20px;font-size:13px;width:220px;outline:none;">
                            </div>
                        </div>
                    </div>
                    <div id="evalTableContainer">
                        <div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x" style="color:#6f42c1;"></i><p class="mt-2 text-muted">Chargement...</p></div>
                    </div>
                </div>
                <div class="modal-footer" style="background:#f8f9fa;">
                    <small class="text-muted mr-auto"><i class="fas fa-sync-alt mr-1"></i>Actualisation automatique toutes les 60 secondes</small>
                    <button type="button" class="btn btn-outline-primary" style="color:#6f42c1;border-color:#6f42c1;" onclick="chargerEvalEfficacite()"><i class="fas fa-sync-alt mr-1"></i>Actualiser</button>
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
                </div>
            </div>
        </div>
    </div>

    <?php if ($notif_count_today > 0): ?>
    <!-- Bouton flottant notification -->
    <div class="push-dock-btn">
        <button class="btn btn-danger btn-lg shadow" style="border-radius:50px;font-weight:bold;animation:pulse 2s infinite;" data-toggle="modal" data-target="#modalNotifPAC" title="Voir les PAC du jour">
            <i class="fas fa-bell mr-2"></i>
            <span class="badge badge-light" style="font-size:1rem;"><?php echo $notif_count_today; ?></span>
            PAC acceptés aujourd'hui
        </button>
    </div>
    <?php endif; ?>

    <?php if ($sansmeo_count > 0): ?>
    <!-- ═══ BOUTON PUSH FLOTTANT 4 (TOUS USERS) : PAC accepté sans mise en oeuvre ═══ -->
    <div class="push-dock-btn">
        <button class="btn btn-lg shadow"
                style="border-radius:50px;font-weight:bold;background:linear-gradient(135deg,#fd7e14,#e8590c);color:#fff;animation:pulseOrange 2s infinite;border:none;"
                data-toggle="modal" data-target="#modalSansMeo"
                title="PAC acceptés mais dont la mise en oeuvre n'a pas encore démarré">
            <i class="fas fa-hourglass-start mr-2"></i>
            <span class="badge badge-light" id="sansmeoBadge" style="font-size:1rem;color:#e8590c;"><?php echo $sansmeo_count; ?></span>
            À mettre en oeuvre
        </button>
    </div>
    <style>
    @keyframes pulseOrange {
        0%   { box-shadow: 0 0 0 0 rgba(253,126,20,.5); }
        70%  { box-shadow: 0 0 0 14px rgba(253,126,20,0); }
        100% { box-shadow: 0 0 0 0 rgba(253,126,20,0); }
    }
    </style>
    <?php endif; ?>

    <!-- ═══ MODALE 4 : PAC acceptés sans mise en oeuvre (tous users) ═══ -->
    <div class="modal fade" id="modalSansMeo" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-xl" role="document" style="max-width:92vw;">
            <div class="modal-content" style="border-radius:14px;overflow:hidden;">
                <div class="modal-header" style="background:linear-gradient(135deg,#e8590c,#fd7e14);color:#fff;padding:18px 24px;">
                    <div>
                        <h5 class="modal-title mb-1" style="font-weight:700;">
                            <i class="fas fa-hourglass-start mr-2"></i>PAC Acceptés en Attente de Mise en Oeuvre
                        </h5>
                        <small style="opacity:.85;font-size:12px;">
                            <i class="fas fa-info-circle mr-1"></i>PAC acceptés dont la mise en oeuvre n'a pas encore démarré
                        </small>
                    </div>
                    <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
                </div>
                <div class="modal-body" style="background:#f8f9fc;padding:20px;">
                    <!-- Bandeau explicatif -->
                    <div style="background:#fff3e6;border-left:5px solid #fd7e14;border-radius:10px;padding:14px 18px;margin-bottom:18px;">
                        <div style="font-weight:700;color:#c05600;font-size:13.5px;margin-bottom:6px;">
                            <i class="fas fa-question-circle mr-1"></i>Comment fonctionne ce tableau ?
                        </div>
                        <div style="font-size:12.5px;color:#7a3d00;line-height:1.6;">
                            Ce tableau liste les PAC qui ont été <strong>acceptés</strong> mais dont le pilote <strong>n'a pas encore commencé la mise en oeuvre</strong>.
                            Un PAC y apparait lorsque <strong>les 2 conditions</strong> suivantes sont réunies :
                            <ul style="margin:6px 0 0 0;padding-left:20px;">
                                <li>Le PAC est <strong>accepté</strong> (acceptation_pac = Oui)</li>
                                <li>La <strong>date de mise en oeuvre n'est pas encore renseignée</strong> (vide / non démarrée)</li>
                            </ul>
                            <div style="margin-top:6px;"><i class="fas fa-arrow-right mr-1" style="color:#fd7e14;"></i>Dès que la <strong>Cellule Qualité</strong> saisit la <strong>date de mise en oeuvre</strong>, le PAC quitte cette liste et passe dans le suivi.</div>
                        </div>
                    </div>
                    <?php if ($isAdmin): ?>
                    <div class="mb-3 text-right">
                        <button type="button" class="btn" style="background:#e8590c;border-color:#e8590c;color:#fff;font-weight:600;" onclick="envoyerRappelMiseEnOeuvre()">
                            <i class="fas fa-paper-plane mr-1"></i>Envoyer un rappel aux pilotes
                        </button>
                    </div>
                    <?php endif; ?>
                    <div class="d-flex align-items-center justify-content-between flex-wrap mb-3" style="gap:10px;">
                        <span style="font-size:14px;font-weight:600;color:#c05600;">
                            <i class="fas fa-list-check mr-1"></i><span id="sansmeoCountLabel"><?php echo $sansmeo_count; ?></span> PAC en attente de mise en oeuvre
                        </span>
                        <div class="d-flex align-items-center" style="gap:8px;flex-wrap:wrap;">
                            <select id="sansmeoProcessusFilter" onchange="sansmeoFilterProcessus()"
                                    style="border:1.5px solid #dee2e6;border-radius:20px;padding:6px 14px;font-size:13px;outline:none;max-width:240px;">
                                <option value="">Tous les processus</option>
                            </select>
                            <div style="position:relative;">
                                <i class="fas fa-search" style="position:absolute;left:12px;top:9px;color:#aaa;font-size:13px;"></i>
                                <input type="text" id="sansmeoSearch" placeholder="Filtrer..."
                                       oninput="sansmeoFilter(this.value)"
                                       style="padding:7px 14px 7px 34px;border:1.5px solid #dee2e6;border-radius:20px;font-size:13px;width:220px;outline:none;">
                            </div>
                        </div>
                    </div>
                    <div id="sansmeoTableContainer">
                        <div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x" style="color:#fd7e14;"></i><p class="mt-2 text-muted">Chargement...</p></div>
                    </div>
                </div>
                <div class="modal-footer" style="background:#f8f9fa;">
                    <small class="text-muted mr-auto"><i class="fas fa-sync-alt mr-1"></i>Actualisation automatique toutes les 60 secondes</small>
                    <button type="button" class="btn btn-outline-warning" style="color:#e8590c;border-color:#fd7e14;" onclick="chargerSansMeo()"><i class="fas fa-sync-alt mr-1"></i>Actualiser</button>
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modale notifications PAC -->
    <div class="modal fade" id="modalNotifPAC" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background:#03224c;color:white;">
                    <h5 class="modal-title"><i class="fas fa-bell mr-2"></i>PAC acceptés - Suivi par date</h5>
                    <button type="button" class="close" data-dismiss="modal" style="color:white;"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label><strong><i class="fas fa-calendar-alt mr-1"></i>Choisir une date de traitement (Opération/saisie) :</strong></label>
                            <div class="input-group">
                                <input type="date" id="notifDatePicker" class="form-control"
                                       value="<?php echo date('Y-m-d'); ?>"
                                       max="<?php echo date('Y-m-d'); ?>"
                                       onchange="onNotifDateChange(this.value)">
                                <div class="input-group-append">
                                    <button class="btn btn-primary" type="button" onclick="chargerNotifsPAC()">
                                        <i class="fas fa-search"></i> Charger
                                    </button>
                                </div>
                            </div>
                            <input type="hidden" id="notifDateInput" value="<?php echo date('d-m-Y'); ?>">
                            <small class="text-muted"><i class="fas fa-info-circle mr-1"></i>Recherche sans rechargement de page</small>
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <button class="btn btn-outline-secondary btn-sm mr-2" onclick="notifGoToDate('today')">
                                <i class="fas fa-calendar-day"></i> Aujourd'hui
                            </button>
                            <button class="btn btn-outline-secondary btn-sm mr-2" onclick="notifGoToDate('yesterday')">
                                <i class="fas fa-arrow-left"></i> Hier
                            </button>
                            <button class="btn btn-outline-secondary btn-sm" onclick="notifGoToDate('before')">
                                <i class="fas fa-angle-double-left"></i> Avant-hier
                            </button>
                        </div>
                        <div class="col-md-4 d-flex align-items-end justify-content-end">
                            <span id="notifDateLabel" class="badge badge-primary" style="font-size:1rem;padding:8px 15px;">
                                <?php echo date('d/m/Y'); ?>
                            </span>
                            &nbsp;
                            <span id="notifCountBadge" class="badge badge-danger" style="font-size:1rem;padding:8px 15px;">
                                <?php echo $notif_count_today; ?> résultat(s)
                            </span>
                        </div>
                    </div>
                    <div id="notifTableContainer">
                        <div class="text-center py-3">
                            <i class="fas fa-spinner fa-spin fa-2x text-primary"></i>
                            <p class="mt-2">Chargement en cours...</p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">
                        <i class="fas fa-times mr-1"></i>Fermer
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================
         FILTRES DE RECHERCHE - Dropdowns avec cases à cocher
         ============================================================ -->
    <section class="content" id="filtresSection">
        <div class="container-fluid">
            <div class="card" style="border:none;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.08);">
                <div class="card-header d-flex align-items-center justify-content-between"
                     style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:white;border-radius:12px 12px 0 0;padding:14px 20px;">
                    <span style="font-size:15px;font-weight:600;">
                        <i class="fas fa-filter mr-2"></i>Filtres de Recherche
                        <?php if ($filterOrigine || $filterProcessus || $filterNature || $filterStatut || $filterAcceptation || $filterAnnee || $filterService || $filterResponsable): ?>
                            <span class="badge badge-warning ml-2" style="font-size:12px;">Filtres actifs</span>
                        <?php endif; ?>
                    </span>
                    <a href="plan_amelioration_smq.php" class="btn btn-sm btn-outline-light"
                       onclick="localStorage.removeItem('pac_filters_v1')">
                        <i class="fas fa-undo mr-1"></i>Tout réinitialiser
                    </a>
                </div>

                <div class="card-body" style="padding:18px 20px;">

                    <style>
                    .ck-wrap { position:relative; display:inline-block; width:100%; }
                    .ck-btn {
                        display:flex; align-items:center; justify-content:space-between;
                        width:100%; padding:7px 12px; cursor:pointer;
                        background:#fff; border:1.5px solid #dee2e6; border-radius:6px;
                        font-size:13.5px; color:#333; user-select:none;
                        transition:border-color .2s, box-shadow .2s;
                        white-space:nowrap; overflow:hidden;
                    }
                    .ck-btn:hover { border-color:#03224c; }
                    .ck-btn.active { border-color:#ffc107; background:#fffbec;
                                     font-weight:600; color:#856404;
                                     box-shadow:0 0 0 3px rgba(255,193,7,.2); }
                    .ck-btn .ck-caret { font-size:11px; color:#888; margin-left:6px; flex-shrink:0; }
                    .ck-menu {
                        display:none; position:absolute; top:calc(100% + 2px); left:0;
                        min-width:220px; width:max-content; max-width:340px;
                        background:#fff; border:1.5px solid #03224c;
                        border-radius:8px; z-index:99999;
                        box-shadow:0 8px 24px rgba(0,0,0,.18);
                        overflow:hidden;
                    }
                    .ck-menu.open { display:block; }
                    .ck-search {
                        padding:8px 10px; border-bottom:1px solid #eee; background:#f8f9fa;
                        position:sticky; top:0; z-index:1;
                    }
                    .ck-search input {
                        width:100%; border:1px solid #ced4da; border-radius:4px;
                        padding:4px 8px; font-size:12.5px; outline:none;
                    }
                    .ck-items { max-height:260px; overflow-y:auto; }
                    .ck-item {
                        display:flex; align-items:center; gap:9px;
                        padding:9px 13px; cursor:pointer; font-size:13px;
                        border-bottom:1px solid #f2f2f2; transition:background .12s;
                        color:#333;
                    }
                    .ck-item:last-child { border-bottom:none; }
                    .ck-item:hover { background:#f0f4fb; }
                    .ck-item.checked { background:#e8f0fe; font-weight:600; color:#03224c; }
                    .ck-box {
                        width:16px; height:16px; border:2px solid #adb5bd;
                        border-radius:3px; display:inline-flex; align-items:center;
                        justify-content:center; flex-shrink:0; background:#fff;
                        transition:all .15s;
                    }
                    .ck-item.checked .ck-box {
                        background:#03224c; border-color:#03224c; color:#fff;
                    }
                    .ck-item.checked .ck-box::after { content:'✓'; font-size:10px; font-weight:700; }
                    .ck-reset {
                        padding:8px 13px; font-size:12px; color:#6c757d;
                        border-top:1px solid #eee; cursor:pointer; text-align:center;
                        background:#f8f9fa;
                    }
                    .ck-reset:hover { background:#e9ecef; color:#03224c; }
                    .ck-badge {
                        display:inline-block; padding:2px 8px; border-radius:12px;
                        font-size:11px; font-weight:700; color:#fff; flex-shrink:0;
                    }
                    .ck-dot {
                        width:10px; height:10px; border-radius:50%;
                        display:inline-block; flex-shrink:0;
                    }
                    .ck-count {
                        display:inline-block; background:#03224c; color:#fff;
                        border-radius:10px; font-size:11px; padding:1px 7px;
                        font-weight:600; margin-left:4px;
                    }
                    </style>

                    <form method="GET" action="plan_amelioration_smq.php" id="filterForm">
                        <input type="hidden" id="hOrigine"     name="filterOrigine"     value="<?php echo htmlspecialchars($filterOrigine); ?>">
                        <input type="hidden" id="hProcessus"   name="filterProcessus"   value="<?php echo htmlspecialchars($filterProcessus); ?>">
                        <input type="hidden" id="hNature"      name="filterNature"      value="<?php echo htmlspecialchars($filterNature); ?>">
                        <input type="hidden" id="hStatut"      name="filterStatut"      value="<?php echo htmlspecialchars($filterStatut); ?>">
                        <input type="hidden" id="hAcceptation" name="filterAcceptation" value="<?php echo htmlspecialchars($filterAcceptation); ?>">
                        <input type="hidden" id="hAnnee"       name="filterAnnee"       value="<?php echo htmlspecialchars($filterAnnee); ?>">
                        <input type="hidden" id="hService"     name="filterService"     value="<?php echo htmlspecialchars($filterService); ?>">
                        <input type="hidden" id="hIdpac"       name="filterIdpac"       value="<?php echo htmlspecialchars($filterIdpac); ?>">
                        <input type="hidden" id="hResponsable" name="filterResponsable" value="<?php echo htmlspecialchars($filterResponsable); ?>">

                        <div class="row" style="row-gap:14px;">

                            <!-- FILTRE ORIGINE/SOURCE -->
                            <div class="col-md-2">
                                <label style="font-size:12px;font-weight:700;color:#03224c;margin-bottom:4px;display:block;">
                                    <i class="fas fa-stream mr-1"></i>Origine/Source
                                </label>
                                <div class="ck-wrap" id="ckwrap-origine">
                                    <div class="ck-btn <?php echo $filterOrigine ? 'active' : ''; ?>"
                                         id="ckbtn-origine" onclick="ckToggle('origine')">
                                        <span id="cklab-origine">
                                            <?php
                                            if ($filterOrigine) {
                                                foreach ($origines as $o) {
                                                    if ($o['idorigine_source'] == $filterOrigine) {
                                                        echo '<span class="ck-count">1</span> ' . htmlspecialchars(substr($o['source'],0,18));
                                                        break;
                                                    }
                                                }
                                            } else { echo 'Toutes'; }
                                            ?>
                                        </span>
                                        <i class="fas fa-chevron-down ck-caret" id="ckcar-origine"></i>
                                    </div>
                                    <div class="ck-menu" id="ckmenu-origine">
                                        <div class="ck-search">
                                            <input type="text" placeholder="🔍 Rechercher..." oninput="ckSearch('origine',this.value)" id="cksearch-origine">
                                        </div>
                                        <div class="ck-items" id="ckitems-origine">
                                            <div class="ck-item <?php echo !$filterOrigine ? 'checked' : ''; ?>"
                                                 onclick="ckReset('origine')"
                                                 data-search="toutes">
                                                <span class="ck-box"></span>
                                                <span>Toutes les origines</span>
                                            </div>
                                            <?php foreach ($origines as $o): ?>
                                            <div class="ck-item <?php echo ($filterOrigine == $o['idorigine_source']) ? 'checked' : ''; ?>"
                                                 onclick="ckSelect('origine','<?php echo $o['idorigine_source']; ?>','<?php echo addslashes(substr($o['source'],0,25)); ?>')"
                                                 data-search="<?php echo strtolower(htmlspecialchars($o['source'])); ?>"
                                                 data-val="<?php echo $o['idorigine_source']; ?>"
                                                 data-display="<?php echo htmlspecialchars(substr($o['source'],0,20)); ?>">
                                                <span class="ck-box"></span>
                                                <span><?php echo htmlspecialchars($o['source']); ?></span>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div style="display:flex;gap:6px;padding:8px 10px;border-top:1px solid #eee;background:#f8f9fa;">
                                            <button type="button" id="ckapply-origine"
                                                    onclick=\"ckApply('origine')\"
                                                    style="flex:1;background:#03224c;color:#fff;border:none;border-radius:5px;padding:6px 10px;font-size:12.5px;font-weight:600;cursor:pointer;">
                                                ✓ Appliquer
                                            </button>
                                            <button type="button" onclick="ckReset('origine')"
                                                    style="background:#e9ecef;color:#555;border:none;border-radius:5px;padding:6px 10px;font-size:12px;cursor:pointer;"
                                                    title="Réinitialiser ce filtre">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- FILTRE PROCESSUS -->
                            <div class="col-md-2">
                                <label style="font-size:12px;font-weight:700;color:#03224c;margin-bottom:4px;display:block;">
                                    <i class="fas fa-project-diagram mr-1"></i>Processus
                                </label>
                                <div class="ck-wrap" id="ckwrap-processus">
                                    <div class="ck-btn <?php echo $filterProcessus ? 'active' : ''; ?>"
                                         id="ckbtn-processus" onclick="ckToggle('processus')">
                                        <span id="cklab-processus">
                                            <?php
                                            if ($filterProcessus) {
                                                foreach ($processus as $pr) {
                                                    if ($pr['idprocessus'] == $filterProcessus) {
                                                        echo '<span class="ck-count">1</span> ' . htmlspecialchars($pr['codeprocessus']);
                                                        break;
                                                    }
                                                }
                                            } else { echo 'Tous'; }
                                            ?>
                                        </span>
                                        <i class="fas fa-chevron-down ck-caret" id="ckcar-processus"></i>
                                    </div>
                                    <div class="ck-menu" id="ckmenu-processus">
                                        <div class="ck-search">
                                            <input type="text" placeholder="🔍 Rechercher..." oninput="ckSearch('processus',this.value)" id="cksearch-processus">
                                        </div>
                                        <div class="ck-items" id="ckitems-processus">
                                            <div class="ck-item <?php echo !$filterProcessus ? 'checked' : ''; ?>"
                                                 onclick="ckReset('processus')" data-search="tous">
                                                <span class="ck-box"></span>
                                                <span>Tous les processus</span>
                                            </div>
                                            <?php foreach ($processus as $pr): ?>
                                            <div class="ck-item <?php echo ($filterProcessus == $pr['idprocessus']) ? 'checked' : ''; ?>"
                                                 onclick="ckSelect('processus','<?php echo $pr['idprocessus']; ?>','<?php echo addslashes($pr['codeprocessus']); ?>')"
                                                 data-search="<?php echo strtolower(htmlspecialchars($pr['codeprocessus'].' '.$pr['nomprocessus'])); ?>"
                                                 data-val="<?php echo $pr['idprocessus']; ?>"
                                                 data-display="<?php echo htmlspecialchars($pr['codeprocessus']); ?>">
                                                <span class="ck-box"></span>
                                                <span><strong><?php echo htmlspecialchars($pr['codeprocessus']); ?></strong>
                                                      <small class="text-muted"> - <?php echo htmlspecialchars(substr($pr['nomprocessus'],0,22)); ?></small></span>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div style="display:flex;gap:6px;padding:8px 10px;border-top:1px solid #eee;background:#f8f9fa;">
                                            <button type="button" id="ckapply-processus"
                                                    onclick=\"ckApply('processus')\"
                                                    style="flex:1;background:#03224c;color:#fff;border:none;border-radius:5px;padding:6px 10px;font-size:12.5px;font-weight:600;cursor:pointer;">
                                                ✓ Appliquer
                                            </button>
                                            <button type="button" onclick="ckReset('processus')"
                                                    style="background:#e9ecef;color:#555;border:none;border-radius:5px;padding:6px 10px;font-size:12px;cursor:pointer;"
                                                    title="Réinitialiser ce filtre">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- FILTRE REF DU CONSTAT (saisie libre) -->
                            <div class="col-md-2">
                                <label style="font-size:12px;font-weight:700;color:#03224c;margin-bottom:4px;display:block;">
                                    <i class="fas fa-hashtag mr-1"></i>Ref du constat
                                </label>
                                <div style="display:flex;gap:4px;">
                                    <input type="text" id="inputRefConstat" placeholder="ex: AI1712, 1710..."
                                           value="<?php echo htmlspecialchars($filterIdpac); ?>"
                                           style="flex:1;border:1.5px solid #dee2e6;border-radius:6px 0 0 6px;padding:6px 10px;font-size:12px;"
                                           onkeydown="if(event.key==='Enter'){event.preventDefault();applyRefFilter();}"
                                           title="Saisir une ou plusieurs refs: AI1712 ou 1712, SA1710">
                                    <button type="button" onclick="applyRefFilter()"
                                            style="background:#03224c;color:#fff;border:none;border-radius:0 6px 6px 0;padding:6px 10px;cursor:pointer;"
                                            title="Appliquer">
                                        <i class="fas fa-search"></i>
                                    </button>
                                    <?php if (!empty($filterIdpacArr)): ?>
                                    <button type="button" onclick="clearRefFilter()"
                                            style="background:#dc3545;color:#fff;border:none;border-radius:6px;padding:6px 8px;cursor:pointer;margin-left:2px;"
                                            title="Effacer">
                                        <i class="fas fa-times"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                                <small style="color:#6c757d;font-size:10px;">Ex: AI1712, SA1710 ou juste 1712</small>
                            </div>

                            <!-- FILTRE NATURE -->
                            <div class="col-md-2">
                                <label style="font-size:12px;font-weight:700;color:#03224c;margin-bottom:4px;display:block;">
                                    <i class="fas fa-tags mr-1"></i>Nature
                                </label>
                                <div class="ck-wrap" id="ckwrap-nature">
                                    <div class="ck-btn <?php echo $filterNature ? 'active' : ''; ?>"
                                         id="ckbtn-nature" onclick="ckToggle('nature')">
                                        <span id="cklab-nature">
                                            <?php echo $filterNature
                                                ? '<span class="ck-count">1</span> ' . htmlspecialchars($filterNature)
                                                : 'Toutes'; ?>
                                        </span>
                                        <i class="fas fa-chevron-down ck-caret" id="ckcar-nature"></i>
                                    </div>
                                    <div class="ck-menu" id="ckmenu-nature">
                                        <div class="ck-items" id="ckitems-nature">
                                            <div class="ck-item <?php echo !$filterNature ? 'checked' : ''; ?>"
                                                 onclick="ckReset('nature')" data-search="toutes">
                                                <span class="ck-box"></span>
                                                <span>Toutes les natures</span>
                                            </div>
                                            <?php
                                            $naturesMap = [
                                                'NC' => ['bg'=>'#dc3545','label'=>'Non-Conformité'],
                                                'PA' => ['bg'=>'#ffc107','label'=>'Action Préventive'],
                                                'PS' => ['bg'=>'#6f42c1','label'=>'Action Corrective'],
                                                'SA' => ['bg'=>'#20c997','label'=>"Suggestion d'Amélioration"],
                                                'AA' => ['bg'=>'#fd7e14','label'=>"Action d'Amélioration"],
                                            ];
                                            foreach ($naturesMap as $code => $info): ?>
                                            <div class="ck-item <?php echo ($filterNature === $code) ? 'checked' : ''; ?>"
                                                 onclick="ckSelect('nature','<?php echo $code; ?>','<?php echo $code; ?>')"
                                                 data-search="<?php echo strtolower($code.' '.$info['label']); ?>"
                                                 data-val="<?php echo $code; ?>"
                                                 data-display="<?php echo $code; ?>">
                                                <span class="ck-box"></span>
                                                <span class="ck-badge" style="background:<?php echo $info['bg']; ?>"><?php echo $code; ?></span>
                                                <span style="font-size:12px;"><?php echo $info['label']; ?></span>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div style="display:flex;gap:6px;padding:8px 10px;border-top:1px solid #eee;background:#f8f9fa;">
                                            <button type="button" id="ckapply-nature"
                                                    onclick=\"ckApply('nature')\"
                                                    style="flex:1;background:#03224c;color:#fff;border:none;border-radius:5px;padding:6px 10px;font-size:12.5px;font-weight:600;cursor:pointer;">
                                                ✓ Appliquer
                                            </button>
                                            <button type="button" onclick="ckReset('nature')"
                                                    style="background:#e9ecef;color:#555;border:none;border-radius:5px;padding:6px 10px;font-size:12px;cursor:pointer;"
                                                    title="Réinitialiser ce filtre">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- FILTRE STATUT -->
                            <div class="col-md-2">
                                <label style="font-size:12px;font-weight:700;color:#03224c;margin-bottom:4px;display:block;">
                                    <i class="fas fa-tasks mr-1"></i>Statut
                                </label>
                                <div class="ck-wrap" id="ckwrap-statut">
                                    <div class="ck-btn <?php echo $filterStatut ? 'active' : ''; ?>"
                                         id="ckbtn-statut" onclick="ckToggle('statut')">
                                        <span id="cklab-statut">
                                            <?php echo $filterStatut
                                                ? '<span class="ck-count">1</span> ' . htmlspecialchars($filterStatut)
                                                : 'Tous'; ?>
                                        </span>
                                        <i class="fas fa-chevron-down ck-caret" id="ckcar-statut"></i>
                                    </div>
                                    <div class="ck-menu" id="ckmenu-statut">
                                        <div class="ck-items" id="ckitems-statut">
                                            <?php
                                            $statutsMap = [
                                                '' =>          ['dot'=>'#6c757d','label'=>'Tous les statuts', 'count'=>null],
                                                'Ouvert' =>    ['dot'=>'#dc3545','label'=>'Ouvert',           'count'=>$stats_data['statuts']['Ouvert']],
                                                'Terminé' =>   ['dot'=>'#28a745','label'=>'Terminé',          'count'=>$stats_data['statuts']['Terminé']],
                                                'Clôturé' =>   ['dot'=>'#6c757d','label'=>'Clôturé',          'count'=>$stats_data['statuts']['Clôturé']],
                                                'Annulé' =>    ['dot'=>'#ffc107','label'=>'Annulé',           'count'=>$stats_data['statuts']['Annulé']],
                                                'Suspendue' => ['dot'=>'#17a2b8','label'=>'Suspendue',        'count'=>$stats_data['statuts']['Suspendue']],
                                            ];
                                            foreach ($statutsMap as $val => $info): ?>
                                            <div class="ck-item <?php echo ($filterStatut === $val || ($val==='' && !$filterStatut)) ? 'checked' : ''; ?>"
                                                 onclick="ckSelect('statut','<?php echo $val; ?>','<?php echo addslashes($info['label']); ?>')"
                                                 data-val="<?php echo $val; ?>"
                                                 data-display="<?php echo htmlspecialchars($info['label']); ?>">
                                                <span class="ck-box"></span>
                                                <span class="ck-dot" style="background:<?php echo $info['dot']; ?>"></span>
                                                <span style="flex:1;"><?php echo $info['label']; ?></span>
                                                <?php if ($info['count'] !== null): ?>
                                                <span style="font-size:11px;color:#888;background:#f0f0f0;padding:1px 6px;border-radius:8px;">
                                                    <?php echo $info['count']; ?>
                                                </span>
                                                <?php endif; ?>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div style="display:flex;gap:6px;padding:8px 10px;border-top:1px solid #eee;background:#f8f9fa;">
                                            <button type="button" id="ckapply-statut"
                                                    onclick=\"ckApply('statut')\"
                                                    style="flex:1;background:#03224c;color:#fff;border:none;border-radius:5px;padding:6px 10px;font-size:12.5px;font-weight:600;cursor:pointer;">
                                                ✓ Appliquer
                                            </button>
                                            <button type="button" onclick="ckReset('statut')"
                                                    style="background:#e9ecef;color:#555;border:none;border-radius:5px;padding:6px 10px;font-size:12px;cursor:pointer;"
                                                    title="Réinitialiser ce filtre">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- FILTRE ACCEPTATION -->
                            <div class="col-md-2">
                                <label style="font-size:12px;font-weight:700;color:#03224c;margin-bottom:4px;display:block;">
                                    <i class="fas fa-check-circle mr-1"></i>Acceptation
                                </label>
                                <div class="ck-wrap" id="ckwrap-acceptation">
                                    <div class="ck-btn <?php echo $filterAcceptation ? 'active' : ''; ?>"
                                         id="ckbtn-acceptation" onclick="ckToggle('acceptation')">
                                        <span id="cklab-acceptation">
                                            <?php
                                            $accLabels = [''=> 'Tous','Oui'=>'Acceptés','Non'=>'Non acceptés','attente'=>'En attente'];
                                            $curLbl = $accLabels[$filterAcceptation] ?? 'Tous';
                                            echo $filterAcceptation ? '<span class="ck-count">1</span> ' . $curLbl : $curLbl;
                                            ?>
                                        </span>
                                        <i class="fas fa-chevron-down ck-caret" id="ckcar-acceptation"></i>
                                    </div>
                                    <div class="ck-menu" id="ckmenu-acceptation">
                                        <div class="ck-items" id="ckitems-acceptation">
                                            <?php
                                            $accOptions = [
                                                ''       => ['icon'=>'fa-circle-notch','color'=>'#6c757d','label'=>'Tous'],
                                                'Oui'    => ['icon'=>'fa-check-circle','color'=>'#28a745','label'=>'Acceptés ✓'],
                                                'Non'    => ['icon'=>'fa-times-circle', 'color'=>'#dc3545','label'=>'Non acceptés ✗'],
                                                'attente'=> ['icon'=>'fa-clock',        'color'=>'#fd7e14','label'=>'En attente ⏳'],
                                            ];
                                            foreach ($accOptions as $val => $info): ?>
                                            <div class="ck-item <?php echo ($filterAcceptation === $val || ($val==='' && !$filterAcceptation)) ? 'checked' : ''; ?>"
                                                 onclick="ckSelect('acceptation','<?php echo $val; ?>','<?php echo addslashes($info['label']); ?>')"
                                                 data-val="<?php echo $val; ?>">
                                                <span class="ck-box"></span>
                                                <i class="fas <?php echo $info['icon']; ?>" style="color:<?php echo $info['color']; ?>;font-size:13px;"></i>
                                                <span><?php echo $info['label']; ?></span>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div style="display:flex;gap:6px;padding:8px 10px;border-top:1px solid #eee;background:#f8f9fa;">
                                            <button type="button" id="ckapply-acceptation"
                                                    onclick=\"ckApply('acceptation')\"
                                                    style="flex:1;background:#03224c;color:#fff;border:none;border-radius:5px;padding:6px 10px;font-size:12.5px;font-weight:600;cursor:pointer;">
                                                ✓ Appliquer
                                            </button>
                                            <button type="button" onclick="ckReset('acceptation')"
                                                    style="background:#e9ecef;color:#555;border:none;border-radius:5px;padding:6px 10px;font-size:12px;cursor:pointer;"
                                                    title="Réinitialiser ce filtre">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- FILTRE ANNÉE -->
                            <div class="col-md-2">
                                <label style="font-size:12px;font-weight:700;color:#03224c;margin-bottom:4px;display:block;">
                                    <i class="fas fa-calendar-alt mr-1"></i>Année
                                </label>
                                <div class="ck-wrap" id="ckwrap-annee">
                                    <div class="ck-btn <?php echo $filterAnnee ? 'active' : ''; ?>"
                                         id="ckbtn-annee" onclick="ckToggle('annee')">
                                        <span id="cklab-annee">
                                            <?php echo $filterAnnee
                                                ? '<span class="ck-count">1</span> ' . htmlspecialchars($filterAnnee)
                                                : 'Toutes'; ?>
                                        </span>
                                        <i class="fas fa-chevron-down ck-caret" id="ckcar-annee"></i>
                                    </div>
                                    <div class="ck-menu" id="ckmenu-annee">
                                        <div class="ck-items" id="ckitems-annee">
                                            <div class="ck-item <?php echo !$filterAnnee ? 'checked' : ''; ?>"
                                                 onclick="ckReset('annee')" data-search="toutes">
                                                <span class="ck-box"></span>
                                                <span>Toutes les années</span>
                                            </div>
                                            <?php foreach ($annees as $ann): ?>
                                            <div class="ck-item <?php echo ($filterAnnee == $ann['annee']) ? 'checked' : ''; ?>"
                                                 onclick="ckSelect('annee','<?php echo $ann['annee']; ?>','<?php echo $ann['annee']; ?>')"
                                                 data-val="<?php echo $ann['annee']; ?>"
                                                 data-display="<?php echo $ann['annee']; ?>">
                                                <span class="ck-box"></span>
                                                <span><?php echo htmlspecialchars($ann['annee']); ?></span>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div style="display:flex;gap:6px;padding:8px 10px;border-top:1px solid #eee;background:#f8f9fa;">
                                            <button type="button" id="ckapply-annee"
                                                    onclick=\"ckApply('annee')\"
                                                    style="flex:1;background:#03224c;color:#fff;border:none;border-radius:5px;padding:6px 10px;font-size:12.5px;font-weight:600;cursor:pointer;">
                                                ✓ Appliquer
                                            </button>
                                            <button type="button" onclick="ckReset('annee')"
                                                    style="background:#e9ecef;color:#555;border:none;border-radius:5px;padding:6px 10px;font-size:12px;cursor:pointer;"
                                                    title="Réinitialiser ce filtre">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- FILTRE SERVICE -->
                            <div class="col-md-2">
                                <label style="font-size:12px;font-weight:700;color:#03224c;margin-bottom:4px;display:block;">
                                    <i class="fas fa-building mr-1"></i>Service
                                </label>
                                <div class="ck-wrap" id="ckwrap-service">
                                    <div class="ck-btn <?php echo $filterService ? 'active' : ''; ?>"
                                         id="ckbtn-service" onclick="ckToggle('service')">
                                        <span id="cklab-service">
                                            <?php
                                            if ($filterService) {
                                                $svcFiltres = $isAdmin ? $services : $services_form;
                                                foreach ($svcFiltres as $sv) {
                                                    if ($sv['codeserv'] == $filterService) {
                                                        echo '<span class="ck-count">1</span> '.htmlspecialchars($sv['abrevserv']);
                                                        break;
                                                    }
                                                }
                                            } else { echo 'Tous'; }
                                            ?>
                                        </span>
                                        <i class="fas fa-chevron-down ck-caret" id="ckcar-service"></i>
                                    </div>
                                    <div class="ck-menu" id="ckmenu-service">
                                        <div class="ck-search">
                                            <input type="text" placeholder="🔍 Rechercher..." oninput="ckSearch('service',this.value)" id="cksearch-service">
                                        </div>
                                        <div class="ck-items" id="ckitems-service">
                                            <div class="ck-item <?php echo !$filterService ? 'checked' : ''; ?>"
                                                 onclick="ckReset('service')" data-val="" data-display="Tous">
                                                <span class="ck-box"></span>
                                                <span>Tous les services</span>
                                            </div>
                                            <?php $svcFiltres = $isAdmin ? $services : $services_form;
                                            foreach ($svcFiltres as $sv): ?>
                                            <div class="ck-item <?php echo ($filterService==$sv['codeserv'])?'checked':''; ?>"
                                                 onclick="ckSelect('service','<?php echo $sv['codeserv']; ?>','<?php echo addslashes($sv['abrevserv']); ?>')"
                                                 data-search="<?php echo strtolower(htmlspecialchars($sv['abrevserv'].' '.$sv['libserv'])); ?>"
                                                 data-val="<?php echo $sv['codeserv']; ?>"
                                                 data-display="<?php echo htmlspecialchars($sv['abrevserv']); ?>">
                                                <span class="ck-box"></span>
                                                <strong><?php echo htmlspecialchars($sv['abrevserv']); ?></strong>
                                                <small class="text-muted"> - <?php echo htmlspecialchars(substr($sv['libserv'],0,20)); ?></small>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div style="display:flex;gap:6px;padding:8px 10px;border-top:1px solid #eee;background:#f8f9fa;">
                                            <button type="button" id="ckapply-service"
                                                    onclick="ckApply('service')"
                                                    style="flex:1;background:#03224c;color:#fff;border:none;border-radius:5px;padding:6px 10px;font-size:12.5px;font-weight:600;cursor:pointer;">
                                                ✓ Appliquer
                                            </button>
                                            <button type="button" onclick="ckReset('service')"
                                                    style="background:#e9ecef;color:#555;border:none;border-radius:5px;padding:6px 10px;font-size:12px;cursor:pointer;"
                                                    title="Réinitialiser ce filtre">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- FILTRE RESPONSABLE -->
                            <div class="col-md-2">
                                <label style="font-size:12px;font-weight:700;color:#03224c;margin-bottom:4px;display:block;">
                                    <i class="fas fa-user-tie mr-1"></i>Responsable
                                </label>
                                <div class="ck-wrap" id="ckwrap-responsable">
                                    <div class="ck-btn <?php echo $filterResponsable ? 'active' : ''; ?>"
                                         id="ckbtn-responsable" onclick="ckToggle('responsable')">
                                        <span id="cklab-responsable">
                                            <?php
                                            if ($filterResponsable) {
                                                $cntR = count($filterResponsableArr);
                                                if ($cntR === 1) {
                                                    foreach ($responsables as $r) {
                                                        if ($r['idresponsable'] == $filterResponsableArr[0]) {
                                                            echo '<span class="ck-count">1</span> '.htmlspecialchars($r['responsable']);
                                                            break;
                                                        }
                                                    }
                                                } else {
                                                    echo '<span class="ck-count">'.$cntR.'</span> sélectionnés';
                                                }
                                            } else { echo 'Tous'; }
                                            ?>
                                        </span>
                                        <i class="fas fa-chevron-down ck-caret" id="ckcar-responsable"></i>
                                    </div>
                                    <div class="ck-menu" id="ckmenu-responsable">
                                        <div class="ck-search">
                                            <input type="text" placeholder="🔍 Rechercher un responsable..." oninput="ckSearch('responsable',this.value)" id="cksearch-responsable">
                                        </div>
                                        <div class="ck-items" id="ckitems-responsable">
                                            <div class="ck-item <?php echo !$filterResponsable ? 'checked' : ''; ?>"
                                                 onclick="ckReset('responsable')" data-val="" data-display="Tous">
                                                <span class="ck-box"></span>
                                                <span>Tous les responsables</span>
                                            </div>
                                            <?php foreach ($responsables as $r): ?>
                                            <div class="ck-item <?php echo in_array((string)$r['idresponsable'], $filterResponsableArr) ? 'checked' : ''; ?>"
                                                 onclick="ckSelect('responsable','<?php echo $r['idresponsable']; ?>','<?php echo addslashes($r['responsable']); ?>')"
                                                 data-search="<?php echo strtolower(htmlspecialchars($r['responsable'])); ?>"
                                                 data-val="<?php echo $r['idresponsable']; ?>"
                                                 data-display="<?php echo htmlspecialchars($r['responsable']); ?>">
                                                <span class="ck-box"></span>
                                                <span><?php echo htmlspecialchars($r['responsable']); ?></span>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div style="display:flex;gap:6px;padding:8px 10px;border-top:1px solid #eee;background:#f8f9fa;">
                                            <button type="button" id="ckapply-responsable"
                                                    onclick="ckApply('responsable')"
                                                    style="flex:1;background:#03224c;color:#fff;border:none;border-radius:5px;padding:6px 10px;font-size:12.5px;font-weight:600;cursor:pointer;">
                                                ✓ Appliquer
                                            </button>
                                            <button type="button" onclick="ckReset('responsable')"
                                                    style="background:#e9ecef;color:#555;border:none;border-radius:5px;padding:6px 10px;font-size:12px;cursor:pointer;"
                                                    title="Réinitialiser ce filtre">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div><!-- /row -->

                        <div class="row mt-3">
                            <div class="col-md-12 d-flex align-items-center flex-wrap" style="gap:10px;">
                                <button type="submit" class="btn btn-primary" id="btnApplyFilters" style="min-width:160px;">
                                    <i class="fas fa-filter mr-2"></i>Appliquer les filtres
                                </button>
                                <?php if ($filterOrigine || $filterProcessus || $filterNature || $filterStatut || $filterAcceptation || $filterAnnee || $filterService || $filterResponsable): ?>
                                <small class="text-muted">
                                    <i class="fas fa-info-circle mr-1 text-warning"></i>
                                    <?php
                                    $actifs = [];
                                    if ($filterOrigine)    $actifs[] = 'Origine';
                                    if ($filterProcessus)  $actifs[] = 'Processus';
                                    if ($filterNature)     $actifs[] = 'Nature: <strong>'.$filterNature.'</strong>';
                                    if ($filterStatut)     $actifs[] = 'Statut: <strong>'.$filterStatut.'</strong>';
                                    if ($filterAcceptation)$actifs[] = 'Acceptation';
                                    if ($filterAnnee)      $actifs[] = 'Année: <strong>'.$filterAnnee.'</strong>';
                                    if ($filterService) {
                                        $svcFiltres = $isAdmin ? $services : $services_form;
                                        foreach ($svcFiltres as $sv) {
                                            if ($sv['codeserv']==$filterService) { $actifs[]='Service: <strong>'.htmlspecialchars($sv['abrevserv']).'</strong>'; break; }
                                        }
                                    }
                                    if ($filterResponsable) {
                                        $nbR = count($filterResponsableArr);
                                        $actifs[] = 'Responsable'.($nbR>1 ? 's: <strong>'.$nbR.'</strong>' : '');
                                    }
                                    echo implode(' · ', $actifs);
                                    ?>
                                </small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <script>
    // ============================================================
    // CHECKBOXES-DROPDOWNS
    // ============================================================
    var ckSel = {
        origine:     <?php echo json_encode($filterOrigineArr); ?>,
        processus:   <?php echo json_encode($filterProcessusArr); ?>,
        nature:      <?php echo json_encode($filterNatureArr); ?>,
        statut:      <?php echo json_encode($filterStatutArr); ?>,
        acceptation: <?php echo json_encode($filterAcceptationArr); ?>,
        annee:       <?php echo json_encode($filterAnneeArr); ?>,
        service:     <?php echo json_encode($filterServiceArr); ?>,
        responsable: <?php echo json_encode($filterResponsableArr); ?>
    };

    var hidMap = {
        origine:'hOrigine', processus:'hProcessus', nature:'hNature',
        statut:'hStatut', acceptation:'hAcceptation', annee:'hAnnee',
        service:'hService', responsable:'hResponsable'
    };

    function ckToggle(id) {
        var menu = document.getElementById('ckmenu-' + id);
        var car  = document.getElementById('ckcar-' + id);
        var isOpen = menu.classList.contains('open');
        document.querySelectorAll('.ck-menu').forEach(function(m) { m.classList.remove('open'); });
        document.querySelectorAll('.ck-caret').forEach(function(c) { c.style.transform = ''; });
        if (!isOpen) {
            menu.classList.add('open');
            if (car) car.style.transform = 'rotate(180deg)';
            var srch = document.getElementById('cksearch-' + id);
            if (srch) setTimeout(function() { srch.focus(); }, 80);
        }
    }

    function ckSelect(id, value, label) {
        if (value === '' || value === null) {
            ckSel[id] = [];
        } else {
            var idx = ckSel[id].indexOf(value);
            if (idx >= 0) {
                ckSel[id].splice(idx, 1);
            } else {
                ckSel[id].push(value);
            }
        }
        ckRefreshUI(id);
    }

    function ckReset(id) {
        ckSel[id] = [];
        ckRefreshUI(id);
        var menu = document.getElementById('ckmenu-' + id);
        var car  = document.getElementById('ckcar-' + id);
        if (menu) menu.classList.remove('open');
        if (car)  car.style.transform = '';
        saveFiltersToStorage();
        setTimeout(function() {
            document.getElementById('filterForm').dispatchEvent(new Event('submit', {bubbles:true, cancelable:true}));
        }, 100);
    }

    function ckRefreshUI(id) {
        var sel = ckSel[id] || [];
        var hid = document.getElementById(hidMap[id]);
        if (hid) hid.value = sel.join(',');
        var lab = document.getElementById('cklab-' + id);
        var btn = document.getElementById('ckbtn-' + id);
        var defaultLabels = {origine:'Toutes', processus:'Tous', nature:'Toutes',
                             statut:'Tous', acceptation:'Tous', annee:'Toutes',
                             service:'Tous', responsable:'Tous'};
        if (lab) {
            if (sel.length === 0) {
                lab.innerHTML = defaultLabels[id] || 'Tous';
            } else if (sel.length === 1) {
                var item = document.querySelector('#ckitems-' + id + ' .ck-item[data-val="' + sel[0] + '"]');
                var display = item ? (item.getAttribute('data-display') || sel[0]) : sel[0];
                lab.innerHTML = '<span class="ck-count">1</span> ' + display;
            } else {
                lab.innerHTML = '<span class="ck-count">' + sel.length + '</span> sélectionnés';
            }
        }
        if (btn) btn.classList.toggle('active', sel.length > 0);
        var items = document.querySelectorAll('#ckitems-' + id + ' .ck-item');
        items.forEach(function(item) {
            var v = item.getAttribute('data-val');
            var checked = (v === '' || v === null)
                ? sel.length === 0
                : sel.indexOf(v) >= 0;
            item.classList.toggle('checked', checked);
        });
        var applyBtn = document.getElementById('ckapply-' + id);
        if (applyBtn) {
            applyBtn.textContent = sel.length > 0
                ? '✓ Appliquer (' + sel.length + ')'
                : '✓ Appliquer';
        }
    }

    function ckApply(id) {
        var menu = document.getElementById('ckmenu-' + id);
        var car  = document.getElementById('ckcar-' + id);
        if (menu) menu.classList.remove('open');
        if (car)  car.style.transform = '';
        saveFiltersToStorage();
        setTimeout(function() {
            document.getElementById('filterForm').dispatchEvent(new Event('submit', {bubbles:true, cancelable:true}));
        }, 100);
    }

    function ckSearch(id, q) {
        var items = document.querySelectorAll('#ckitems-' + id + ' .ck-item[data-search]');
        var term = q.toLowerCase().trim();
        items.forEach(function(item) {
            var txt = item.getAttribute('data-search') || '';
            item.style.display = (!term || txt.includes(term)) ? '' : 'none';
        });
    }

    document.addEventListener('click', function(e) {
        if (!e.target.closest('.ck-wrap')) {
            document.querySelectorAll('.ck-menu').forEach(function(m) { m.classList.remove('open'); });
            document.querySelectorAll('.ck-caret').forEach(function(c) { c.style.transform = ''; });
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        Object.keys(ckSel).forEach(function(id) {
            ckRefreshUI(id);
        });
    });
    </script>

    <!-- Tableau des Plans d'Amélioration -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-modern">
                <div class="card-header-modern">
                    <h3 class="card-title">Liste des Plans d'Amélioration (<span class="total-plans-highlight"><?php echo $total_plans; ?></span> plan(s))</h3>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover table-modern">
                            <thead>
                                <tr>
                                    <th>Réf du constat</th>
                                    <th>Agent Opération</th>
                                    <th>Description du Constat</th>
                                    <th>Nature</th>
                                    <th>Origine</th>
                                    <th>Processus / Service</th>
                                    <th>Responsable</th>
                                    <th>Date Fin Prévue</th>
                                    <th>Date Report 1</th>
                                    <th>Date Report 2</th>
                                    <th>Acceptation</th>
                                    <th>Retard</th>
                                    <th>Statut</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($plans)): ?>
                                    <tr>
                                        <td colspan="14" class="text-center">Aucune donnée trouvée.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($plans as $plan):
                                        $retard = calculerRetard($plan);
                                        $toutes_dates_depassees = toutesDatesDepassees($plan);
                                        // "Suivre le PAC" disparait quand le PAC est Clôturé, Annulé ou Suspendue.
                                        // Un PAC Annulé n'affiche QUE Voir + Imprimer.
                                        // Un PAC Suspendue affiche Voir + Imprimer + Réouvrir (pas Suivre).
                                        $isAnnule    = ($plan['statut'] === 'Annulé');
                                        $isSuspendue = ($plan['statut'] === 'Suspendue');
                                        $canEdit     = !in_array($plan['statut'], ['Clôturé', 'Annulé', 'Suspendue']);
                                        // Suppression : réservée Admin, hors Clôturé/Annulé, et si toutes les dates ne sont pas dépassées
                                        $canDelete   = ($plan['statut'] !== 'Clôturé') && !$isAnnule && !$toutes_dates_depassees && $isAdmin;
                                        
                                        $date_evaluation_info = '';
                                        if (!empty($plan['date_mise_en_oeuvre']) && 
                                            $plan['date_mise_en_oeuvre'] != '0000-00-00' &&
                                            $plan['date_mise_en_oeuvre'] != '00/00/0000') {
                                            $date_mise_en_oeuvre_obj = new DateTime($plan['date_mise_en_oeuvre']);
                                            $date_mise_en_oeuvre_obj->modify('+3 months');
                                            $date_evaluation = $date_mise_en_oeuvre_obj->format('d/m/Y');
                                            
                                            $now = new DateTime();
                                            if ($now >= $date_mise_en_oeuvre_obj) {
                                                $date_evaluation_info = '<br><small class="text-success"><i class="fas fa-check-circle"></i> Évaluation disponible depuis le ' . $date_evaluation . '</small>';
                                            } else {
                                                $date_evaluation_info = '<br><small class="text-danger"><i class="fas fa-clock"></i> Évaluation prévue le ' . $date_evaluation . '</small>';
                                            }
                                        }
                                    ?>
                                        <tr>
                                            <td>
                                                <?= strtoupper(strtolower($plan['code_source'])) ?><?= strtoupper(str_pad($plan['idpac'], 4, '0', STR_PAD_LEFT)) ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($plan['nomag']); ?> <?php echo htmlspecialchars($plan['prenag']); ?> à <?php echo htmlspecialchars($plan['datesaizi']); ?></td>
                                            <td>
                                                <div style="max-width: 320px; white-space: normal; word-break: break-word; cursor: help;"
                                                     title="<?php echo htmlspecialchars($plan['description_constat']); ?>" data-toggle="tooltip">
                                                    <?php echo htmlspecialchars($plan['description_constat']); ?>
                                                </div>
                                             </td>
                                            <td>
                                                <span class="badge-nature badge-<?php echo $plan['nature_constat']; ?>">
                                                    <?php echo htmlspecialchars($plan['nature_constat']); ?>
                                                </span>
                                             </td>
                                            <td><?php echo htmlspecialchars($plan['source']); ?></td>
                                            <td>
                                                <?php if (!empty($plan['idprocessus']) && !empty($plan['codeprocessus'])): ?>
                                                    <span title="Lié par Processus">
                                                        <i class="fas fa-project-diagram mr-1 text-primary" style="font-size:11px;"></i>
                                                        <?php echo htmlspecialchars($plan['codeprocessus'].'-'.$plan['nomprocessus']); ?>
                                                    </span>
                                                <?php elseif (!empty($plan['codeserv_direct'])): ?>
                                                    <span title="Lié par Service direct">
                                                        <i class="fas fa-building mr-1 text-warning" style="font-size:11px;"></i>
                                                        <?php
                                                        $svcLbl = !empty($plan['abrevserv_direct'])
                                                            ? $plan['abrevserv_direct'].' - '.$plan['libserv_direct']
                                                            : 'Service #'.$plan['codeserv_direct'];
                                                        echo htmlspecialchars($svcLbl);
                                                        ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($plan['responsable']); ?></td>
                                            <td class="<?php echo ($plan['date_fin_prevue'] && $plan['date_fin_prevue'] != '0000-00-00' && strtotime($plan['date_fin_prevue']) < time() && !in_array($plan['statut'], ['Terminé', 'Clôturé', 'Annulé'])) ? 'date-depassee' : 'date-normal'; ?>">
                                                <?php
                                                    if ($plan['date_fin_prevue'] && $plan['date_fin_prevue'] != '0000-00-00') {
                                                        echo date('d/m/Y', strtotime($plan['date_fin_prevue']));
                                                    } else {
                                                        echo '-';
                                                    }
                                                ?>
                                             </td>
                                            <td class="<?php echo ($plan['date_report_1'] && $plan['date_report_1'] != '0000-00-00' && strtotime($plan['date_report_1']) < time() && !in_array($plan['statut'], ['Terminé', 'Clôturé', 'Annulé'])) ? 'date-depassee' : 'date-normal'; ?>">
                                                <?php
                                                    if ($plan['date_report_1'] && $plan['date_report_1'] != '0000-00-00') {
                                                        echo date('d/m/Y', strtotime($plan['date_report_1']));
                                                    } else {
                                                        echo '-';
                                                    }
                                                ?>
                                             </td>
                                            <td class="<?php echo ($plan['date_report_2'] && $plan['date_report_2'] != '0000-00-00' && strtotime($plan['date_report_2']) < time() && !in_array($plan['statut'], ['Terminé', 'Clôturé', 'Annulé'])) ? 'date-depassee' : 'date-normal'; ?>">
                                                <?php
                                                    if ($plan['date_report_2'] && $plan['date_report_2'] != '0000-00-00') {
                                                        echo date('d/m/Y', strtotime($plan['date_report_2']));
                                                    } else {
                                                        echo '-';
                                                    }
                                                ?>
                                             </td>
                                            <td class="text-center">
                                                <?php if ($plan['acceptation_pac'] === 'Oui'): ?>
                                                    <span class="badge-statut" style="background: linear-gradient(135deg, #28a745, #2ecc71);">Accepté</span>
                                                <?php elseif ($plan['acceptation_pac'] === 'Non'): ?>
                                                    <span class="badge-statut" style="background: linear-gradient(135deg, #dc3545, #c82333);">Non accepté</span>
                                                <?php else: ?>
                                                    <span class="badge-statut" style="background: linear-gradient(135deg, #fd7e14, #e55a00);">En attente</span>
                                                <?php endif; ?>
                                             </td>
                                            <td class="text-center">
                                                <?php if ($retard > 0): ?>
                                                    <span class="retard-badge" title="Retard de <?php echo $retard; ?> jour(s)">
                                                        <i class="fas fa-clock mr-1"></i>+<?php echo $retard; ?> j
                                                    </span>
                                                <?php elseif ($toutes_dates_depassees): ?>
                                                    <span class="retard-badge" style="background: linear-gradient(135deg, #dc3545, #c82333);" title="Tous les délais sont dépassés">
                                                        <i class="fas fa-exclamation-triangle mr-1"></i>Délais dépassés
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
                                                <?php if ($plan['statut'] == 'Terminé' && !empty($date_evaluation_info)): ?>
                                                    <?php echo $date_evaluation_info; ?>
                                                <?php endif; ?>
                                                <?php
                                                // Afficher info demande annulation/suspension sous le badge
                                                $dem = $demandesParPac[(int)$plan['idpac']] ?? null;
                                                if ($dem):
                                                    $demStatut = $dem['statut_demande'];
                                                    $demType   = $dem['type_demande'];
                                                    if ($demStatut === 'En attente'):
                                                ?>
                                                <div class="badge-demande-attente mt-1" title="Demande de <?php echo strtolower($demType==='Annulé'?'annulation':'suspension'); ?> en attente de validation">
                                                    <i class="fas fa-hourglass-half mr-1"></i>
                                                    Dem. <?php echo $demType==='Annulé'?'annul.':'suspen.'; ?> en attente
                                                </div>
                                                <?php elseif ($demStatut === 'Refusée'): ?>
                                                <div class="badge-demande-refus mt-1" title="Motif refus : <?php echo htmlspecialchars($dem['motif_refus']??''); ?>">
                                                    <i class="fas fa-times-circle mr-1"></i>
                                                    <?php echo $demType==='Annulé'?'Annul.':'Suspen.'; ?> refusée
                                                    <?php if (!empty($dem['motif_refus'])): ?>
                                                    <br><small class="text-muted" style="font-size:10px;font-style:italic;">
                                                        <?php echo htmlspecialchars(mb_substr($dem['motif_refus'],0,50).(mb_strlen($dem['motif_refus'])>50?'…':'')); ?>
                                                    </small>
                                                    <?php endif; ?>
                                                </div>
                                                <?php elseif ($demStatut === 'Validée'): ?>
                                                <div class="badge-demande-valide mt-1" title="Demande validée par la Cellule Qualité">
                                                    <i class="fas fa-check-circle mr-1"></i>
                                                    <?php echo $demType==='Annulé'?'Annulé':'Suspendue'; ?> validé(e)
                                                </div>
                                                <?php endif; ?>
                                                <?php endif; ?>
                                             </td>

                                            <td>
                                                <div class="action-buttons">
                                                    <button class="btn btn-sm btn-primary btn-action view-details"
                                                            data-id="<?php echo $plan['idpac']; ?>"
                                                            title="Voir les détails">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    
                                                    <?php if ($canEdit): ?>
                                                        <a href="edit_plan_amelioration.php?idpac=<?php echo $plan['idpac']; ?>" class="btn btn-sm btn-success btn-action" title="Suivre le PAC">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                    <a href="print_plan_amelioration.php?idpac=<?php echo $plan['idpac']; ?>" target="_blank" class="btn btn-sm btn-info btn-action" title="Imprimer">
                                                        <i class="fas fa-print"></i>
                                                    </a>
                                                    <?php if ($canDelete): ?>
                                                        <button class="btn btn-sm btn-danger btn-action delete-plan"
                                                                data-id="<?php echo $plan['idpac']; ?>"
                                                                title="Supprimer">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    <?php endif; ?>

                                                    <?php
                                                    // Bouton Demande Annulation/Suspension
                                                    // Visible à tous sauf si statut Terminé ou Clôturé
                                                    $demPac = $demandesParPac[(int)$plan['idpac']] ?? null;
                                                    $hasPendingDem = ($demPac && $demPac['statut_demande'] === 'En attente');
                                                    $canRequestAnnul = !in_array($plan['statut'], ['Terminé', 'Clôturé', 'Annulé', 'Suspendue']);
                                                    if ($canRequestAnnul && !$hasPendingDem):
                                                    ?>
                                                    <button class="btn btn-sm btn-annulation btn-action"
                                                            onclick="ouvrirModalDemande(<?php echo $plan['idpac']; ?>, '<?php echo htmlspecialchars(addslashes(strtoupper($plan['code_source'].str_pad($plan['idpac'],4,'0',STR_PAD_LEFT))), ENT_QUOTES); ?>', '<?php echo htmlspecialchars(addslashes(mb_substr($plan['description_constat']??'',0,60)), ENT_QUOTES); ?>')"
                                                            title="Demander l'annulation ou la suspension de ce plan">
                                                        <i class="fas fa-ban"></i>
                                                    </button>
                                                    <?php elseif ($hasPendingDem): ?>
                                                    <button class="btn btn-sm btn-outline-warning btn-action" disabled title="Demande en attente de validation">
                                                        <i class="fas fa-hourglass-half"></i>
                                                    </button>
                                                    <?php endif; ?>

                                                    <?php
                                                    // Bouton Réouvrir - uniquement pour les plans Suspendue
                                                    // (un PAC Annulé n'affiche que Voir + Imprimer)
                                                    if ($plan['statut'] === 'Suspendue'):
                                                    ?>
                                                    <button class="btn btn-sm btn-reouverture btn-action"
                                                            onclick="ouvrirModalReouverture(<?php echo $plan['idpac']; ?>, '<?php echo htmlspecialchars(addslashes(strtoupper($plan['code_source'].str_pad($plan['idpac'],4,'0',STR_PAD_LEFT))), ENT_QUOTES); ?>', '<?php echo htmlspecialchars($plan['statut']); ?>')"
                                                            title="Réouvrir ce plan (remettre à Ouvert)">
                                                        <i class="fas fa-undo-alt"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                </div>
                                             </td>


                                             
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination numérotée -->
                    <?php if ($total_pages > 1): ?>
                    <div class="row mt-3">
                        <div class="col-md-12">
                            <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap:10px;">
                                <!-- Info résultats -->
                                <small class="text-muted">
                                    <i class="fas fa-list mr-1"></i>
                                    Affichage de <strong><?php echo ($offset + 1); ?></strong> à
                                    <strong><?php echo min($offset + $results_per_page, $total_plans); ?></strong>
                                    sur <strong><?php echo $total_plans; ?></strong> résultat(s)
                                </small>
                                <!-- Pagination -->
                                <nav aria-label="Navigation pages">
                                    <ul class="pagination pagination-sm mb-0 flex-wrap" style="gap:3px;">
                                        <!-- Première page -->
                                        <?php if ($page > 1): ?>
                                        <li class="page-item">
                                            <a class="page-link page-link-modern" href="?page=1<?php echo buildQueryString(); ?>" title="Première page">
                                                <i class="fas fa-angle-double-left"></i>
                                            </a>
                                        </li>
                                        <li class="page-item">
                                            <a class="page-link page-link-modern" href="?page=<?php echo ($page - 1); ?><?php echo buildQueryString(); ?>" title="Précédent">
                                                <i class="fas fa-angle-left"></i>
                                            </a>
                                        </li>
                                        <?php endif; ?>

                                        <?php
                                        // Afficher max 7 numéros de page autour de la page courante
                                        $window = 3;
                                        $pStart = max(1, $page - $window);
                                        $pEnd   = min($total_pages, $page + $window);
                                        // Toujours afficher au moins 7 boutons si possible
                                        if ($pEnd - $pStart < 6) {
                                            if ($pStart === 1) $pEnd = min($total_pages, $pStart + 6);
                                            else $pStart = max(1, $pEnd - 6);
                                        }
                                        // Ellipsis début
                                        if ($pStart > 1): ?>
                                        <li class="page-item">
                                            <a class="page-link page-link-modern" href="?page=1<?php echo buildQueryString(); ?>">1</a>
                                        </li>
                                        <?php if ($pStart > 2): ?>
                                        <li class="page-item disabled">
                                            <span class="page-link page-link-modern" style="border:none;background:transparent;color:#aaa;">…</span>
                                        </li>
                                        <?php endif; ?>
                                        <?php endif; ?>

                                        <?php for ($p = $pStart; $p <= $pEnd; $p++): ?>
                                        <li class="page-item <?php echo ($p === $page) ? 'active' : ''; ?>">
                                            <a class="page-link page-link-modern <?php echo ($p === $page) ? 'page-link-active' : ''; ?>"
                                               href="?page=<?php echo $p; ?><?php echo buildQueryString(); ?>">
                                                <?php echo $p; ?>
                                            </a>
                                        </li>
                                        <?php endfor; ?>

                                        <?php
                                        // Ellipsis fin
                                        if ($pEnd < $total_pages): ?>
                                        <?php if ($pEnd < $total_pages - 1): ?>
                                        <li class="page-item disabled">
                                            <span class="page-link page-link-modern" style="border:none;background:transparent;color:#aaa;">…</span>
                                        </li>
                                        <?php endif; ?>
                                        <li class="page-item">
                                            <a class="page-link page-link-modern" href="?page=<?php echo $total_pages; ?><?php echo buildQueryString(); ?>"><?php echo $total_pages; ?></a>
                                        </li>
                                        <?php endif; ?>

                                        <!-- Suivant / Dernière -->
                                        <?php if ($page < $total_pages): ?>
                                        <li class="page-item">
                                            <a class="page-link page-link-modern" href="?page=<?php echo ($page + 1); ?><?php echo buildQueryString(); ?>" title="Suivant">
                                                <i class="fas fa-angle-right"></i>
                                            </a>
                                        </li>
                                        <li class="page-item">
                                            <a class="page-link page-link-modern" href="?page=<?php echo $total_pages; ?><?php echo buildQueryString(); ?>" title="Dernière page">
                                                <i class="fas fa-angle-double-right"></i>
                                            </a>
                                        </li>
                                        <?php endif; ?>
                                    </ul>
                                </nav>
                                <!-- Aller à la page -->
                                <div class="d-flex align-items-center" style="gap:6px;">
                                    <small class="text-muted">Aller à :</small>
                                    <input type="number" id="gotoPageInput" min="1" max="<?php echo $total_pages; ?>"
                                           value="<?php echo $page; ?>"
                                           class="form-control form-control-sm"
                                           style="width:70px;border-radius:8px;text-align:center;font-weight:600;"
                                           onkeydown="if(event.key==='Enter'){goToPage(this.value)}">
                                    <button class="btn btn-sm btn-primary" style="border-radius:8px;"
                                            onclick="goToPage(document.getElementById('gotoPageInput').value)">
                                        <i class="fas fa-arrow-right"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
    
    <!-- Modal pour afficher les détails du plan -->
    <div class="modal fade" id="planDetailsModal" tabindex="-1" role="dialog" aria-labelledby="planDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color:#03224c;color:white">
                    <h5 class="modal-title" id="planDetailsModalLabel">Détails Complets du Plan d'Amélioration</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body" id="planDetailsContent">
                    <!-- Les détails du plan seront affichés ici -->
                </div>
            </div>
        </div>
    </div>

    <!-- =====================================================
         MODALE : Soumettre une demande Annulation/Suspension
         ===================================================== -->
    <div class="modal fade" id="modalDemandeAnnulation" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content" style="border-radius:16px;overflow:hidden;border:none;box-shadow:0 20px 60px rgba(0,0,0,.25);">
                <div class="modal-header" style="background:linear-gradient(135deg,#1e3a5f,#03224c);color:white;padding:22px 28px;border:none;">
                    <div>
                        <h5 class="modal-title mb-1" style="font-size:17px;font-weight:700;">
                            <i class="fas fa-ban mr-2"></i>Demande d'Annulation / Suspension
                        </h5>
                        <small style="opacity:.75;font-size:12.5px;">
                            <i class="fas fa-shield-alt mr-1"></i>Votre demande sera soumise à la Cellule Qualité pour validation
                        </small>
                    </div>
                    <button type="button" class="close" data-dismiss="modal" style="color:white;font-size:1.5rem;opacity:.8;"><span>&times;</span></button>
                </div>
                <div class="modal-body" style="padding:28px;background:#f8f9fc;">

                    <!-- ═══ EXPLICATION DU PROCESSUS ═══ -->
                    <div class="mb-4" style="background:#fff;border-radius:14px;overflow:hidden;border:1.5px solid #e3e8f0;box-shadow:0 2px 10px rgba(0,0,0,.06);">
                        <!-- En-tête explication -->
                        <div style="background:linear-gradient(135deg,#f0f4ff,#e8edf8);padding:12px 18px;border-bottom:1px solid #dde4f0;display:flex;align-items:center;gap:10px;">
                            <i class="fas fa-info-circle" style="color:#03224c;font-size:1.1rem;"></i>
                            <span style="font-weight:700;font-size:13.5px;color:#03224c;">Comment fonctionne ce processus ?</span>
                            <button type="button" onclick="toggleExplication()" id="btnToggleExpl"
                                    style="margin-left:auto;background:none;border:none;color:#03224c;font-size:12px;cursor:pointer;font-weight:600;padding:2px 8px;border-radius:6px;background:#dde4f0;">
                                <i class="fas fa-chevron-down" id="iconToggleExpl"></i> Voir
                            </button>
                        </div>
                        <!-- Corps explication (masqué par défaut) -->
                        <div id="explicationProcessus" style="display:none;padding:18px 20px;">
                            <!-- Étapes du processus -->
                            <div style="display:flex;flex-direction:column;gap:12px;">
                                <!-- Étape 1 -->
                                <div style="display:flex;align-items:flex-start;gap:14px;">
                                    <div style="width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,#03224c,#1e4a8e);color:white;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;flex-shrink:0;">1</div>
                                    <div>
                                        <p class="mb-0 font-weight-bold" style="font-size:13.5px;color:#03224c;">Vous soumettez votre demande</p>
                                        <small class="text-muted" style="font-size:12px;line-height:1.5;display:block;">
                                            Choisissez le type (Annulation définitive ou Suspension temporaire) et expliquez votre motif.
                                            Votre demande est enregistrée <strong>immédiatement</strong> mais le statut du plan reste inchangé.
                                        </small>
                                    </div>
                                </div>
                                <!-- Flèche -->
                                <div style="display:flex;align-items:center;gap:14px;padding-left:4px;">
                                    <div style="width:36px;display:flex;justify-content:center;"><i class="fas fa-arrow-down" style="color:#adb5bd;font-size:1rem;"></i></div>
                                    <div style="flex:1;height:1px;background:#dee2e6;"></div>
                                </div>
                                <!-- Étape 2 -->
                                <div style="display:flex;align-items:flex-start;gap:14px;">
                                    <div style="width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,#ffc107,#e0a800);color:white;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;flex-shrink:0;">2</div>
                                    <div>
                                        <p class="mb-0 font-weight-bold" style="font-size:13.5px;color:#856404;">La Cellule Qualité examine votre demande</p>
                                        <small class="text-muted" style="font-size:12px;line-height:1.5;display:block;">
                                            Le responsable Qualité reçoit une notification. Il analyse le motif et décide de
                                            <strong>valider</strong> ou <strong>refuser</strong> votre demande.
                                            Cette étape peut prendre un certain délai.
                                        </small>
                                    </div>
                                </div>
                                <!-- Flèche -->
                                <div style="display:flex;align-items:center;gap:14px;padding-left:4px;">
                                    <div style="width:36px;display:flex;justify-content:center;"><i class="fas fa-arrow-down" style="color:#adb5bd;font-size:1rem;"></i></div>
                                    <div style="flex:1;height:1px;background:#dee2e6;"></div>
                                </div>
                                <!-- Étape 3 : Résultats -->
                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                                    <div style="background:linear-gradient(135deg,#d4edda,#c3e6cb);border-radius:10px;padding:12px 14px;border:1px solid #b8dacc;">
                                        <p class="mb-1 font-weight-bold" style="font-size:13px;color:#155724;">
                                            <i class="fas fa-check-circle mr-1"></i>Si validée
                                        </p>
                                        <small style="color:#155724;font-size:11.5px;line-height:1.5;display:block;">
                                            Le statut du plan bascule automatiquement vers
                                            <strong>« Annulé »</strong> ou <strong>« Suspendue »</strong>
                                            selon votre choix. Vous en serez informé sur l'interface.
                                        </small>
                                    </div>
                                    <div style="background:linear-gradient(135deg,#f8d7da,#f5c6cb);border-radius:10px;padding:12px 14px;border:1px solid #f1b0b7;">
                                        <p class="mb-1 font-weight-bold" style="font-size:13px;color:#721c24;">
                                            <i class="fas fa-times-circle mr-1"></i>Si refusée
                                        </p>
                                        <small style="color:#721c24;font-size:11.5px;line-height:1.5;display:block;">
                                            Le statut du plan <strong>reste inchangé</strong>. Le motif de refus
                                            sera affiché sous le statut du plan dans le tableau.
                                        </small>
                                    </div>
                                </div>
                            </div>
                            <!-- Note importante -->
                            <div class="mt-3 p-2" style="background:#fff9e6;border-radius:8px;border-left:3px solid #ffc107;font-size:12px;color:#856404;">
                                <i class="fas fa-exclamation-triangle mr-1"></i>
                                <strong>Important :</strong> Une seule demande en attente est autorisée par plan. Tant qu'elle n'est pas traitée, le bouton de demande sera désactivé.
                            </div>
                        </div>
                    </div>
                    <!-- ═══ FIN EXPLICATION ═══ -->

                    <!-- Plan concerné -->
                    <div class="mb-4 p-3" style="background:#fff;border-radius:12px;border:1.5px solid #e3e8f0;box-shadow:0 2px 8px rgba(0,0,0,.05);">
                        <div class="d-flex align-items-center">
                            <i class="fas fa-file-alt text-primary mr-3" style="font-size:1.4rem;"></i>
                            <div>
                                <p class="mb-0 font-weight-bold" style="font-size:13px;color:#6c757d;text-transform:uppercase;letter-spacing:.5px;">Plan concerné</p>
                                <div class="d-flex align-items-center mt-1" style="gap:10px;">
                                    <span id="demPacRef" class="badge" style="background:#03224c;color:white;font-size:14px;padding:5px 14px;border-radius:20px;"></span>
                                    <span id="demPacDesc" class="text-muted" style="font-size:13px;font-style:italic;"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" id="demIdPac" value="">

                    <!-- Étape 1 : Choix du type -->
                    <div class="mb-4">
                        <p class="font-weight-bold mb-3" style="font-size:14px;color:#03224c;">
                            <span class="dem-step-badge">1</span>
                            Sélectionnez le type de demande <span class="text-danger">*</span>
                        </p>
                        <div class="row" style="gap:0;">
                            <div class="col-6 pr-2">
                                <label class="dem-type-card" id="cardAnnuler" onclick="selectTypeDemande('Annulé')">
                                    <input type="radio" name="type_demande_radio" value="Annulé" style="display:none;">
                                    <div class="d-flex align-items-center p-3" style="gap:12px;">
                                        <div class="dem-type-icon" style="background:linear-gradient(135deg,#ff6b6b,#dc3545);color:white;width:44px;height:44px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                            <i class="fas fa-ban" style="font-size:1.1rem;"></i>
                                        </div>
                                        <div>
                                            <div class="font-weight-bold" style="font-size:14px;color:#343a40;">Annuler</div>
                                            <small class="text-muted" style="font-size:11px;line-height:1.3;display:block;">Annulation définitive du plan</small>
                                        </div>
                                        <div class="dem-radio-dot ml-auto" id="dotAnnuler"></div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-6 pl-2">
                                <label class="dem-type-card" id="cardSuspendre" onclick="selectTypeDemande('Suspendue')">
                                    <input type="radio" name="type_demande_radio" value="Suspendue" style="display:none;">
                                    <div class="d-flex align-items-center p-3" style="gap:12px;">
                                        <div class="dem-type-icon" style="background:linear-gradient(135deg,#48cae4,#0096c7);color:white;width:44px;height:44px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                            <i class="fas fa-pause-circle" style="font-size:1.1rem;"></i>
                                        </div>
                                        <div>
                                            <div class="font-weight-bold" style="font-size:14px;color:#343a40;">Suspendre</div>
                                            <small class="text-muted" style="font-size:11px;line-height:1.3;display:block;">Suspension temporaire du plan</small>
                                        </div>
                                        <div class="dem-radio-dot ml-auto" id="dotSuspendre"></div>
                                    </div>
                                </label>
                            </div>
                        </div>
                        <div id="errTypeDemande" class="mt-2" style="display:none;">
                            <small class="text-danger"><i class="fas fa-exclamation-circle mr-1"></i>Veuillez sélectionner un type de demande.</small>
                        </div>
                    </div>

                    <!-- Étape 2 : Motif (masqué jusqu'à sélection) -->
                    <div id="champMotifWrapper" style="display:none;animation:fadeInDown .3s ease;">
                        <div style="background:#fff;border-radius:12px;padding:20px;border:1.5px solid #e3e8f0;box-shadow:0 2px 8px rgba(0,0,0,.05);">
                            <p class="font-weight-bold mb-2" style="font-size:14px;color:#03224c;">
                                <span class="dem-step-badge">2</span>
                                Motif de la demande <span class="text-danger">*</span>
                            </p>
                            <div id="demTypeLabel" class="mb-3 p-2" style="border-radius:8px;font-size:13px;font-weight:600;"></div>
                            <textarea id="motifDemande" class="form-control" rows="4"
                                      placeholder="Expliquez clairement la raison de votre demande (minimum 10 caractères)…"
                                      style="border-radius:8px;border:1.5px solid #dee2e6;font-size:14px;resize:vertical;transition:border-color .2s;"
                                      onfocus="this.style.borderColor='#03224c'" onblur="this.style.borderColor='#dee2e6'"
                                      oninput="updateMotifCounter()"></textarea>
                            <div class="d-flex justify-content-between mt-1">
                                <small id="errMotif" class="text-danger" style="display:none;">
                                    <i class="fas fa-exclamation-circle mr-1"></i>Motif trop court (min. 10 caractères).
                                </small>
                                <small class="text-muted ml-auto" id="motifCounter" style="font-size:11.5px;">0 / 500 caractères</small>
                            </div>
                        </div>
                    </div>

                </div>
                <div class="modal-footer" style="background:#f0f2f5;border-top:1px solid #e0e4ea;padding:16px 28px;">
                    <button type="button" class="btn btn-light" data-dismiss="modal" style="border-radius:8px;font-weight:600;padding:9px 20px;">
                        <i class="fas fa-times mr-1"></i>Fermer
                    </button>
                    <button type="button" class="btn font-weight-bold" onclick="soumettreDemandeAnnulation()" id="btnSoumettreDemande"
                            style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:white;border:none;padding:10px 28px;border-radius:8px;font-size:14px;">
                        <i class="fas fa-paper-plane mr-2"></i>Soumettre la demande
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- =====================================================
         MODALE : Gestion Admin des demandes
         ===================================================== -->
    <div class="modal fade" id="modalGestionDemandes" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-xl" role="document" style="max-width:95vw;">
            <div class="modal-content" style="border-radius:16px;overflow:hidden;border:none;box-shadow:0 20px 60px rgba(0,0,0,.3);">
                <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:white;padding:22px 28px;border:none;">
                    <div>
                        <h5 class="modal-title mb-1" style="font-weight:700;font-size:17px;">
                            <i class="fas fa-tasks mr-2"></i>Gestion des Demandes d'Annulation / Suspension
                        </h5>
                        <small style="opacity:.75;font-size:12.5px;">
                            <i class="fas fa-shield-alt mr-1"></i>Cellule Qualité - Validation &amp; Refus
                        </small>
                    </div>
                    <button type="button" class="close" data-dismiss="modal" style="color:white;font-size:1.5rem;opacity:.8;"><span>&times;</span></button>
                </div>
                <div class="modal-body" style="padding:24px;background:#f8f9fc;">
                    <!-- Barre de filtres + stats -->
                    <div class="d-flex align-items-center justify-content-between flex-wrap mb-4" style="gap:12px;">
                        <div class="d-flex" style="gap:8px;flex-wrap:wrap;">
                            <button class="btn filtre-dem-btn active-dem" id="btnFiltreAtt"
                                    onclick="chargerDemandes('En attente')" style="border-radius:20px;padding:8px 18px;font-size:13px;">
                                <i class="fas fa-hourglass-half mr-1"></i>En attente
                                <span id="cntAtt" class="badge badge-danger ml-1">0</span>
                            </button>
                            <button class="btn filtre-dem-btn" id="btnFiltreAll"
                                    onclick="chargerDemandes('Toutes')" style="border-radius:20px;padding:8px 18px;font-size:13px;">
                                <i class="fas fa-list mr-1"></i>Historique complet
                                <span id="cntAll" class="badge badge-secondary ml-1">0</span>
                            </button>
                        </div>
                        <div class="d-flex align-items-center" style="gap:8px;">
                            <!-- Recherche DataTable -->
                            <div class="input-group input-group-sm" style="width:250px;">
                                <div class="input-group-prepend">
                                    <span class="input-group-text" style="background:#03224c;color:white;border:none;border-radius:8px 0 0 8px;">
                                        <i class="fas fa-search"></i>
                                    </span>
                                </div>
                                <input type="text" id="searchDemandes" class="form-control"
                                       placeholder="Filtrer les résultats…"
                                       style="border:1.5px solid #dee2e6;border-radius:0 8px 8px 0;"
                                       oninput="filtrerTableDemandes(this.value)">
                            </div>
                            <button class="btn btn-sm btn-outline-primary" style="border-radius:8px;"
                                    onclick="chargerDemandes(currentFiltreDem)">
                                <i class="fas fa-sync-alt mr-1"></i>Actualiser
                            </button>
                        </div>
                    </div>
                    <!-- Tableau -->
                    <div id="conteneurTableDemandes">
                        <div class="text-center py-5">
                            <i class="fas fa-spinner fa-spin fa-2x text-primary"></i>
                            <p class="mt-2 text-muted">Chargement des demandes…</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Sous-modale : Detail complet de la demande (Voir+) -->
    <div class="modal fade" id="modalDetailDemande" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content" style="border-radius:14px;overflow:hidden;">
                <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:white;">
                    <h5 class="modal-title"><i class="fas fa-file-alt mr-2"></i>Détails Complets du Plan d'Amélioration</h5>
                    <button type="button" class="close" data-dismiss="modal" style="color:white;"><span>&times;</span></button>
                </div>
                <div class="modal-body" id="detailDemandeContent" style="max-height:78vh;overflow-y:auto;background:#f8f9fc;">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times mr-1"></i>Fermer</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Sous-modale : Refus (saisie motif) -->
    <div class="modal fade" id="modalMotifRefus" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-md" role="document">
            <div class="modal-content" style="border-radius:12px;overflow:hidden;">
                <div class="modal-header" style="background:#dc3545;color:white;">
                    <h6 class="modal-title"><i class="fas fa-times-circle mr-2"></i>Motif de refus</h6>
                    <button type="button" class="close" data-dismiss="modal" style="color:white;"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="refusIdDemande" value="">
                    <label class="font-weight-bold">Expliquez pourquoi vous refusez cette demande <span class="text-danger">*</span></label>
                    <textarea id="texteMotifRefus" class="form-control mt-2" rows="4"
                              placeholder="Motif de refus (minimum 5 caractères)…"
                              style="border-radius:8px;"></textarea>
                    <small class="text-danger" id="errMotifRefus" style="display:none;">Veuillez saisir un motif de refus.</small>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" data-dismiss="modal">Retour</button>
                    <button class="btn btn-danger" onclick="confirmerRefus()">
                        <i class="fas fa-times mr-1"></i>Confirmer le refus
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modale Réouverture PAC -->
    <div class="modal fade" id="modalReouverture" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-md" role="document">
            <div class="modal-content" style="border-radius:16px;overflow:hidden;border:none;box-shadow:0 20px 60px rgba(0,0,0,.25);">
                <div class="modal-header" style="background:linear-gradient(135deg,#20bf6b,#0fb56a);color:white;padding:20px 24px;border:none;">
                    <div>
                        <h6 class="modal-title mb-1" style="font-weight:700;font-size:16px;">
                            <i class="fas fa-undo-alt mr-2"></i>Réouverture du Plan d'Amélioration
                        </h6>
                        <small style="opacity:.8;font-size:12px;">Le statut du plan sera remis à <strong>Ouvert</strong></small>
                    </div>
                    <button type="button" class="close" data-dismiss="modal" style="color:white;font-size:1.4rem;opacity:.8;"><span>&times;</span></button>
                </div>
                <div class="modal-body" style="padding:24px;background:#f8fff9;">
                    <div class="mb-3 p-3" style="background:#fff;border-radius:10px;border:1.5px solid #d4edda;">
                        <p class="mb-0 text-muted" style="font-size:12px;text-transform:uppercase;letter-spacing:.5px;font-weight:600;">Plan concerné</p>
                        <div class="d-flex align-items-center mt-1 gap-2" style="gap:10px;">
                            <span id="reouvrirPacRef" class="badge" style="background:#20bf6b;color:white;font-size:13px;padding:5px 12px;border-radius:20px;"></span>
                            <span id="reouvrirPacStatut" class="badge" style="font-size:12px;padding:4px 10px;border-radius:20px;"></span>
                        </div>
                    </div>
                    <input type="hidden" id="reouvrirIdPac" value="">

                    <div class="alert" style="background:#fff9e6;border:1.5px solid #ffc107;border-radius:10px;padding:12px 16px;margin-bottom:16px;">
                        <i class="fas fa-exclamation-triangle text-warning mr-2"></i>
                        <strong style="color:#856404;font-size:13px;">Information :</strong>
                        <span style="color:#856404;font-size:13px;"> La réouverture remet le statut à <strong>Ouvert</strong>. L'historique des demandes précédentes est conservé.</span>
                    </div>

                    <label class="font-weight-bold mb-2" style="font-size:14px;color:#155724;">
                        <i class="fas fa-comment-alt mr-2"></i>Motif de la réouverture <span class="text-danger">*</span>
                    </label>
                    <textarea id="motifReouverture" class="form-control" rows="3"
                              placeholder="Expliquez pourquoi ce plan doit être réouvert (minimum 5 caractères)…"
                              style="border-radius:8px;border:1.5px solid #c3e6cb;font-size:14px;"
                              onfocus="this.style.borderColor='#20bf6b'" onblur="this.style.borderColor='#c3e6cb'"></textarea>
                    <small class="text-danger" id="errMotifReouverture" style="display:none;margin-top:4px;display:none;">
                        <i class="fas fa-exclamation-circle mr-1"></i>Motif trop court (min. 5 caractères).
                    </small>
                </div>
                <div class="modal-footer" style="background:#f0fff4;border-top:1px solid #c3e6cb;padding:14px 24px;">
                    <button class="btn btn-light" data-dismiss="modal" style="border-radius:8px;font-weight:600;">
                        <i class="fas fa-times mr-1"></i>Annuler
                    </button>
                    <button class="btn font-weight-bold" id="btnConfirmerReouverture" onclick="confirmerReouverture()"
                            style="background:linear-gradient(135deg,#20bf6b,#0fb56a);color:white;border:none;border-radius:8px;padding:9px 22px;font-size:14px;">
                        <i class="fas fa-undo-alt mr-2"></i>Confirmer la réouverture
                    </button>
                </div>
            </div>
        </div>
    </div>

    <style>
    /* ---- Demande badges sous statut ---- */
    .badge-demande-attente {
        display:inline-block;font-size:11px;padding:3px 8px;
        background:linear-gradient(135deg,#fff3cd,#ffeeba);
        color:#856404;border:1px solid #ffc107;
        border-radius:20px;font-weight:600;cursor:default;
    }
    .badge-demande-refus {
        display:inline-block;font-size:11px;padding:3px 8px;
        background:linear-gradient(135deg,#f8d7da,#f5c6cb);
        color:#721c24;border:1px solid #f5c6cb;
        border-radius:20px;font-weight:600;cursor:default;
    }
    .badge-demande-valide {
        display:inline-block;font-size:11px;padding:3px 8px;
        background:linear-gradient(135deg,#d4edda,#c3e6cb);
        color:#155724;border:1px solid #c3e6cb;
        border-radius:20px;font-weight:600;cursor:default;
    }
    /* ---- Bouton annulation ---- */
    .btn-annulation {
        background:linear-gradient(135deg,#e63946,#c1121f);
        color:white;border:none;transition:all .2s;
    }
    .btn-annulation:hover { opacity:.85;color:white;transform:scale(1.05); }
    /* ---- Admin manage button ---- */
    .btn-demandes-admin { animation:pulse 2s infinite; }
    /* ---- Mini-stats demandes ---- */
    .mini-stat-demande {
        display:inline-flex;flex-direction:column;align-items:center;
        padding:10px 18px;border-radius:12px;
        transition:all .2s;margin:4px;min-width:90px;
    }
    .mini-stat-demande:hover { transform:translateY(-3px);box-shadow:0 6px 20px rgba(0,0,0,.15); }
    .mini-stat-att  { background:linear-gradient(135deg,#fff3cd,#ffd700);color:#856404; }
    .mini-stat-val-ok{ background:linear-gradient(135deg,#d4edda,#28a745);color:#155724; }
    .mini-stat-ref  { background:linear-gradient(135deg,#f8d7da,#dc3545);color:#721c24; }
    .mini-stat-demande .mini-stat-icon { font-size:1.3rem;margin-bottom:3px; }
    .mini-stat-demande .mini-stat-val  { font-size:1.5rem;font-weight:700; }
    .mini-stat-demande .mini-stat-label{ font-size:11px;font-weight:600; }
    /* ---- Dem type cards ---- */
    .dem-type-card {
        display:block;border:2px solid #e0e4ea;border-radius:12px;
        cursor:pointer;transition:all .25s;margin-bottom:0;
        background:#fff;box-shadow:0 2px 8px rgba(0,0,0,.05);
    }
    .dem-type-card:hover { border-color:#03224c;box-shadow:0 4px 16px rgba(3,34,76,.12);transform:translateY(-2px); }
    .dem-type-card.selected-annul { border-color:#dc3545;background:#fff5f5;box-shadow:0 4px 16px rgba(220,53,69,.2); }
    .dem-type-card.selected-susp  { border-color:#0096c7;background:#f0f9ff;box-shadow:0 4px 16px rgba(0,150,199,.2); }
    /* Radio dot */
    .dem-radio-dot {
        width:20px;height:20px;border-radius:50%;border:2px solid #ced4da;
        background:#fff;flex-shrink:0;transition:all .2s;position:relative;
    }
    .dem-radio-dot.dot-annul { border-color:#dc3545;background:#dc3545; }
    .dem-radio-dot.dot-annul::after {
        content:'';position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);
        width:8px;height:8px;border-radius:50%;background:white;
    }
    .dem-radio-dot.dot-susp { border-color:#0096c7;background:#0096c7; }
    .dem-radio-dot.dot-susp::after {
        content:'';position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);
        width:8px;height:8px;border-radius:50%;background:white;
    }
    /* Step badge */
    .dem-step-badge {
        display:inline-flex;align-items:center;justify-content:center;
        width:22px;height:22px;border-radius:50%;
        background:#03224c;color:white;font-size:12px;font-weight:700;
        margin-right:8px;
    }
    /* ---- Filtre boutons modal admin ---- */
    .filtre-dem-btn { background:#e9ecef;color:#555;border:none;font-weight:600; }
    .filtre-dem-btn.active-dem { background:#03224c;color:#fff; }
    /* ---- Tableau demandes ---- */
    .table-demandes thead th {
        background:linear-gradient(135deg,#03224c,#1e4a8e);
        color:white;font-size:12px;vertical-align:middle;
        white-space:nowrap;padding:12px 14px;border:none;
    }
    .table-demandes tbody td { vertical-align:middle;font-size:13px;padding:10px 14px; }
    .table-demandes tbody tr:hover { background:#f0f4fb; }
    .badge-statut-dem {
        padding:5px 12px;border-radius:20px;font-size:11px;font-weight:700;
        display:inline-block;
    }
    .dem-attente { background:#fff3cd;color:#856404;border:1px solid #ffc107; }
    .dem-validee { background:#d4edda;color:#155724;border:1px solid #28a745; }
    .dem-refusee { background:#f8d7da;color:#721c24;border:1px solid #dc3545; }
    /* ---- Pagination moderne ---- */
    .page-link-modern {
        border-radius:8px !important;margin:0 1px;min-width:36px;text-align:center;
        font-weight:600;font-size:13px;color:#03224c;border:1.5px solid #dee2e6;
        transition:all .15s;padding:6px 10px;
    }
    .page-link-modern:hover { background:#03224c;color:#fff;border-color:#03224c; }
    .page-link-active,.page-item.active .page-link-modern {
        background:linear-gradient(135deg,#03224c,#1e4a8e)!important;
        color:#fff!important;border-color:#03224c!important;
        box-shadow:0 4px 12px rgba(3,34,76,.3);
    }
    /* ---- Animation fadeInDown ---- */
    @keyframes fadeInDown {
        from { opacity:0;transform:translateY(-10px); }
        to   { opacity:1;transform:translateY(0); }
    }
    /* ---- Bouton réouverture ---- */
    .btn-reouverture {
        background:linear-gradient(135deg,#20bf6b,#0fb56a);
        color:white;border:none;transition:all .2s;
    }
    .btn-reouverture:hover { opacity:.85;color:white;transform:scale(1.05); }
    </style>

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
        function togglePlanForm() {
            const formSection = document.getElementById('planFormSection');
            const toggleBtn = document.getElementById('toggleForm');
            if (formSection.style.display === 'none' || formSection.style.display === '') {
                formSection.style.display = 'block';
                toggleBtn.innerHTML = '<i class="fas fa-minus"></i> Masquer le formulaire';
                resetForm();
            } else {
                formSection.style.display = 'none';
                toggleBtn.innerHTML = '<i class="fas fa-plus"></i> Ajouter un plan d\'amélioration';
            }
        }
        
        function nextStep(step) {
            document.querySelectorAll('.form-step').forEach(el => {
                el.style.display = 'none';
            });
            document.getElementById('step' + step + '-content').style.display = 'block';
            
            document.querySelectorAll('.step').forEach((el, index) => {
                el.classList.remove('active', 'completed');
                if (index + 1 < step) {
                    el.classList.add('completed');
                } else if (index + 1 === step) {
                    el.classList.add('active');
                }
            });
        }
        
        function prevStep(step) {
            nextStep(step);
        }
        
        function validateStep(step) {
            let isValid = true;
            let errorMessage = '';
            const currentStep = document.getElementById('step' + step + '-content');
            const requiredFields = currentStep.querySelectorAll('[required]');
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    isValid = false;
                    const fieldName = field.previousElementSibling ? field.previousElementSibling.textContent.replace('*', '').trim() : 'Ce champ';
                    errorMessage += `• ${fieldName} est obligatoire\n`;
                    field.style.borderColor = '#dc3545';
                } else {
                    field.style.borderColor = '';
                }
            });
            
            if (!isValid) {
                Swal.fire({
                    icon: 'error',
                    title: 'Champs obligatoires manquants',
                    html: errorMessage.replace(/\n/g, '<br>'),
                    confirmButtonColor: '#03224c'
                });
                return;
            }
            
            nextStep(step + 1);
        }
        
        function resetForm() {
            document.getElementById('planForm').reset();
            actionLineCounter = 1;
            
            const actionLines = document.querySelectorAll('.action-line');
            actionLines.forEach((line, index) => {
                if (index > 0) {
                    line.remove();
                }
            });
            
            const firstRemoveBtn = document.querySelector('#action-line-1 .btn-remove-line');
            if (firstRemoveBtn) {
                firstRemoveBtn.style.display = 'none';
            }
            
            nextStep(1);
            updateNatureOptions();
            
            $('.select2').select2();
            $('.select2-multiple').select2({
                placeholder: "Sélectionner des collaborateurs",
                allowClear: true
            });
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            $('.select2').select2();
            
            $('.btn-add-edit').click(function() {
                const targetModal = $(this).data('target');
                $(targetModal).modal('show');
            });
            
            $('#selectOrigine').on('change', function() {
                const selectedOption = $(this).find('option:selected');
                const codeSource = selectedOption.data('code-source');
                $('#inputCodeSource').val(codeSource || '');
            });
            
            $('#selectProcessusUser').on('change', function() {
                const selectedOption = $(this).find('option:selected');
                const codeProcessus = selectedOption.data('codeprocessus');
                const piloteProcessus = selectedOption.data('piloteprocessus');
                $('#inputCodeProcessusUser').val(codeProcessus || '');
                $('#inputPiloteProcessusUser').val(piloteProcessus || '');
            });
            
            $('#selectProcessus').on('change', function() {
                const selectedOption = $(this).find('option:selected');
                const codeProcessus = selectedOption.data('codeprocessus');
                const piloteProcessus = selectedOption.data('piloteprocessus');
                $('#inputCodeProcessus').val(codeProcessus || '');
                $('#inputPiloteProcessus').val(piloteProcessus || '');
            });
            
            updateNatureOptions();
            
            $('.view-details').click(function() {
                const planId = $(this).data('id');
                $('#planDetailsContent').html('<div class="text-center"><i class="fas fa-spinner fa-spin fa-2x"></i><br>Chargement des détails...</div>');
                $('#planDetailsModal').modal('show');

                $.ajax({
                    url: 'fetch_plan_details.php',
                    type: 'GET',
                    data: { idpac: planId },
                    dataType: 'json',
                    success: function(data) {
                        if (data && data.idpac) {
                            $('#planDetailsContent').html(`
                                <div class="form-section">
                                    <h5>Informations Générales</h5>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p><strong>Réf du constat:</strong> ${data.code_source || ''}${String(data.idpac).padStart(4, '0')}</p>
                                            <p><strong>Description:</strong> ${data.description_constat || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Nature:</strong> <span class="badge-nature badge-${data.nature_constat}">${data.nature_constat || '<em style="color:#6c757d">Non renseigné</em>'}</span></p>
                                            <p><strong>Source:</strong> ${data.source || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Impact:</strong> ${data.impact_constat || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                        </div>
                                        <div class="col-md-6">
                                            <p><strong>Processus:</strong> ${data.nomprocessus || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Responsable:</strong> ${data.responsable || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Statut:</strong> <span class="badge-statut badge-${getStatutClass(data.statut)}">${data.statut || '<em style="color:#6c757d">Non renseigné</em>'}</span></p>
                                            <p><strong>Saisi par:</strong> ${data.nomag || ''} ${data.prenag || ''}</p>
                                            <p><strong>Date saisie:</strong> ${data.datesaizi || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-section">
                                    <h5>Analyse et Corrections</h5>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p><strong>Correction:</strong> ${data.correction || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Délai correction:</strong> ${data.delai_correction && data.delai_correction != '0000-00-00' ? formatDate(data.delai_correction) : '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Causes:</strong> ${data.causes_constat || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                        </div>
                                        <div class="col-md-6">
                                            <p><strong>Actions correctives:</strong> ${data.actions_correctives || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Collaborateurs:</strong> ${data.collaborateurs || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-section">
                                    <h5>Traitements</h5>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p><strong>Date fin prévue:</strong> ${formatDate(data.date_fin_prevue) || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Date report 1:</strong> ${data.date_report_1 && data.date_report_1 != '0000-00-00' ? formatDate(data.date_report_1) : '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Date report 2:</strong> ${data.date_report_2 && data.date_report_2 != '0000-00-00' ? formatDate(data.date_report_2) : '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Acceptation PAC:</strong> ${data.acceptation_pac || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                        </div>
                                        <div class="col-md-6">
                                            <p><strong>Commentaire acceptation:</strong> ${data.comater_acceptation_pac || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Référence preuves:</strong> ${data.ref_preuves_mise_en_oeuvre || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Preuve sur serveur:</strong> ${data.ref_preuve_dispo_server || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Date mise en œuvre:</strong> ${data.date_mise_en_oeuvre && data.date_mise_en_oeuvre != '0000-00-00' ? formatDate(data.date_mise_en_oeuvre) : '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-section">
                                    <h5>Vérification et Clôture</h5>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p><strong>Date vérification efficacité:</strong> ${data.date_verification_efficacite && data.date_verification_efficacite != '0000-00-00' ? formatDate(data.date_verification_efficacite) : '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Action efficace:</strong> ${data.action_efficace || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Critère vérification:</strong> ${data.critere_verification || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                        </div>
                                        <div class="col-md-6">
                                            <p><strong>Nouveaux risques/opportunités:</strong> ${data.nouveaux_risques_opportunites || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Nouveau risque:</strong> ${data.nouvo_risque || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                            <p><strong>Commentaire:</strong> ${data.commentaire || '<em style="color:#6c757d">Non renseigné</em>'}</p>
                                        </div>
                                    </div>
                                </div>
                                ${buildDemandeSectionHtml(data.idpac)}
                                <div class="text-center mt-4">
                                    <a href="voir_plus_detaille_pac.php?idpac=${data.idpac}"
                                       class="btn btn-info">
                                        <i class="fas fa-external-link-alt mr-2"></i> Voir plus de détails
                                    </a>
                                </div>
                            `);
                        } else {
                            $('#planDetailsContent').html('<div class="alert alert-warning text-center">Aucune donnée trouvée pour ce plan.</div>');
                        }
                    },
                    error: function(xhr, status, error) {
                        $('#planDetailsContent').html('<div class="alert alert-danger text-center">Erreur lors du chargement des détails: ' + error + '</div>');
                    }
                });

                function getStatutClass(statut) {
                    switch(statut) {
                        case 'Ouvert': return 'ouvert';
                        case 'Terminé': return 'termine';
                        case 'Clôturé': return 'cloture';
                        case 'Annulé': return 'annule';
                        case 'Suspendue': return 'suspendue';
                        default: return '';
                    }
                }

                // Injecter la section annulation dans le détail si une demande existe
                var _demandesParPac = <?php echo json_encode($demandesParPac); ?>;
                function buildDemandeSectionHtml(idpac) {
                    var d = _demandesParPac[idpac];
                    if (!d) return '';
                    var couleur, ico, titre;
                    if (d.statut_demande === 'En attente') {
                        couleur='#fff3cd'; ico='hourglass-half text-warning'; titre='Demande en attente de validation';
                    } else if (d.statut_demande === 'Validée') {
                        couleur='#d4edda'; ico='check-circle text-success'; titre='Demande validée';
                    } else {
                        couleur='#f8d7da'; ico='times-circle text-danger'; titre='Demande refusée';
                    }
                    var typeLabel = d.type_demande === 'Annulé' ? 'Annulation' : 'Suspension';
                    var html = '<div class="mt-4 p-3" style="background:' + couleur + ';border-radius:10px;border:1.5px solid #dee2e6;">'
                        + '<h6 class="font-weight-bold mb-3"><i class="fas fa-' + ico + ' mr-2"></i>' + titre + ' - Demande de ' + typeLabel + '</h6>'
                        + '<div class="row">'
                        + '<div class="col-md-4"><p class="mb-1"><strong>Type :</strong> ' + d.type_demande + '</p>'
                        + '<p class="mb-1"><strong>Demandeur :</strong> ' + (d.nom_demandeur||'-') + '</p>'
                        + '<p class="mb-0"><strong>Date demande :</strong> ' + (d.date_demande||'-') + '</p></div>'
                        + '<div class="col-md-4"><p class="mb-1"><strong>Motif demande :</strong></p><p style="font-style:italic;font-size:13px;">' + (d.motif_demande||'-') + '</p></div>'
                        + '<div class="col-md-4">';
                    if (d.statut_demande === 'Refusée') {
                        html += '<p class="mb-1"><strong>Refusé par :</strong> ' + (d.nom_valideur||'-') + '</p>'
                            + '<p class="mb-1"><strong>Date refus :</strong> ' + (d.date_validation||'-') + '</p>'
                            + '<p class="mb-0"><strong>Motif refus :</strong></p><p style="font-style:italic;font-size:13px;color:#721c24;">' + (d.motif_refus||'-') + '</p>';
                    } else if (d.statut_demande === 'Validée') {
                        html += '<p class="mb-1"><strong>Validé par :</strong> ' + (d.nom_valideur||'-') + '</p>'
                            + '<p class="mb-0"><strong>Date validation :</strong> ' + (d.date_validation||'-') + '</p>';
                    } else {
                        html += '<p class="mb-0 text-warning"><i class="fas fa-clock mr-1"></i>En attente de la décision de la Cellule Qualité.</p>';
                    }
                    html += '</div></div></div>';
                    return html;
                }

                function formatDate(dateString) {
                    if (!dateString || dateString === '0000-00-00') return '<em style="color:#6c757d">Non renseigné</em>';
                    const date = new Date(dateString);
                    return date.toLocaleDateString('fr-FR');
                }
            });
            
            $('.edit-plan').click(function() {
                const planId = $(this).data('id');
                Swal.fire({
                    title: 'Suivre le plan',
                    text: 'Voulez-vous suivre ce plan d\'amélioration ? Vous serez redirigé vers la page de suivi.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#03224c',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Oui, suivre',
                    cancelButtonText: 'Annuler'
                }).then((result) => {
                    if (result.isConfirmed) {
                        window.location.href = 'edit_plan_amelioration.php?idpac=' + planId;
                    }
                });
            });
            
            $('.delete-plan').click(function() {
                const planId = $(this).data('id');
                Swal.fire({
                    title: 'Êtes-vous sûr?',
                    text: "Cette action est irréversible! Le plan d'amélioration sera définitivement supprimé.",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Oui, supprimer!',
                    cancelButtonText: 'Annuler',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            url: 'delete_plan_amelioration.php',
                            type: 'POST',
                            data: {
                                idpac: planId,
                                confirm: 'yes'
                            },
                            dataType: 'json',
                            success: function(response) {
                                if (response.success) {
                                    Swal.fire({
                                        title: 'Supprimé!',
                                        text: response.message,
                                        icon: 'success',
                                        confirmButtonColor: '#03224c'
                                    }).then(() => {
                                        location.reload();
                                    });
                                } else {
                                    Swal.fire({
                                        title: 'Erreur!',
                                        text: response.message,
                                        icon: 'error',
                                        confirmButtonColor: '#03224c'
                                    });
                                }
                            },
                            error: function(xhr, status, error) {
                                Swal.fire({
                                    title: 'Erreur!',
                                    text: 'Une erreur est survenue lors de la suppression: ' + error,
                                    icon: 'error',
                                    confirmButtonColor: '#03224c'
                                });
                            }
                        });
                    }
                });
            });
        });

        function toggleStats() {
            var content = document.getElementById('statsContent');
            var icon    = document.getElementById('statsToggleIcon');
            var text    = document.getElementById('statsToggleText');
            if (content.style.display === 'none') {
                content.style.display = '';
                icon.className = 'fas fa-eye-slash';
                text.textContent = 'Masquer';
                localStorage.setItem('pac_stats_visible', '1');
            } else {
                content.style.display = 'none';
                icon.className = 'fas fa-eye';
                text.textContent = 'Afficher';
                localStorage.setItem('pac_stats_visible', '0');
            }
        }

        (function() {
            var v = localStorage.getItem('pac_stats_visible');
            if (v === '0') {
                var c = document.getElementById('statsContent');
                if (c) c.style.display = 'none';
                var ic = document.getElementById('statsToggleIcon');
                if (ic) ic.className = 'fas fa-eye';
                var tx = document.getElementById('statsToggleText');
                if (tx) tx.textContent = 'Afficher';
            }
        })();

        var PAC_FILTER_KEY = 'pac_filters_v1';

        function saveFiltersToStorage() {
            if (typeof ckSel !== 'undefined') {
                localStorage.setItem(PAC_FILTER_KEY, JSON.stringify(ckSel));
            }
        }

        function restoreFiltersFromStorage() {
            var urlParams = new URLSearchParams(window.location.search);
            var hasUrlFilter = ['filterOrigine','filterProcessus','filterNature','filterStatut','filterAcceptation','filterAnnee','filterService','filterResponsable'].some(function(k) {
                return (urlParams.has(k) && urlParams.get(k) !== '') || urlParams.has(k + '[]');
            });
            if (hasUrlFilter) {
                saveFiltersToStorage();
                return;
            }
            var saved = localStorage.getItem(PAC_FILTER_KEY);
            if (!saved) return;
            try {
                var filters = JSON.parse(saved);
                var hasFilter = Object.values(filters).some(function(v) { return Array.isArray(v) ? v.length > 0 : v !== ''; });
                if (!hasFilter) return;
                var params = [];
                var paramMap = {origine:'filterOrigine', processus:'filterProcessus',
                                nature:'filterNature', statut:'filterStatut',
                                acceptation:'filterAcceptation', annee:'filterAnnee',
                                service:'filterService', responsable:'filterResponsable'};
                Object.keys(paramMap).forEach(function(id) {
                    var arr = Array.isArray(filters[id]) ? filters[id] : (filters[id] ? [filters[id]] : []);
                    arr = arr.filter(Boolean);
                    if (arr.length > 0) {
                        params.push(encodeURIComponent(paramMap[id]) + '=' + encodeURIComponent(arr.join(',')));
                    }
                });
                if (params.length > 0) {
                    window.location.href = 'plan_amelioration_smq.php?' + params.join('&');
                }
            } catch(e) {}
        }

        function applyFilter(type, value) {
            var keyMap = { statut:'filterStatut', nature:'filterNature', acceptation:'filterAcceptation' };
            var paramName = keyMap[type];
            if (!paramName) return;

            if (typeof ckSel !== 'undefined') {
                var ckId = type;
                ckSel[ckId] = value ? [value] : [];
                ckRefreshUI(ckId);
            }

            var params = [];
            var paramMap = {
                hOrigine:'filterOrigine', hProcessus:'filterProcessus',
                hNature:'filterNature',   hStatut:'filterStatut',
                hAcceptation:'filterAcceptation', hAnnee:'filterAnnee',
                hService:'filterService', hIdpac:'filterIdpac',
                hResponsable:'filterResponsable'
            };
            Object.keys(paramMap).forEach(function(hid) {
                var el = document.getElementById(hid);
                if (!el) return;
                var v = (hid === 'h' + type.charAt(0).toUpperCase() + type.slice(1)) ? value : el.value;
                if (v && v.trim()) {
                    params.push(encodeURIComponent(paramMap[hid]) + '=' + encodeURIComponent(v.trim()));
                }
            });
            saveFiltersToStorage();
            window.location.href = 'plan_amelioration_smq.php' + (params.length ? '?' + params.join('&') : '');
        }

        function chargerNotifsPAC() {
            var date = document.getElementById('notifDateInput').value.trim();
            if (!date || !/^\d{2}-\d{2}-\d{4}$/.test(date)) {
                alert('Format de date invalide. Utilisez JJ-MM-AAAA.');
                return;
            }
            document.getElementById('notifTableContainer').innerHTML =
                '<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i><p class="mt-2">Chargement...</p></div>';

            var parts = date.split('-');
            document.getElementById('notifDateLabel').textContent = parts[0] + '/' + parts[1] + '/' + parts[2];

            $.ajax({
                url: 'fetch_pac_notifications.php',
                type: 'POST',
                data: { date: date },
                dataType: 'json',
                success: function(resp) {
                    document.getElementById('notifCountBadge').textContent = (resp.count || 0) + ' résultat(s)';
                    if (!resp.success || !resp.data || resp.data.length === 0) {
                        document.getElementById('notifTableContainer').innerHTML =
                            '<div class="alert alert-info text-center"><i class="fas fa-info-circle mr-2"></i>Aucun PAC accepté pour le ' + date + '</div>';
                        return;
                    }
                    var html = '<div class="table-responsive"><table class="table table-bordered table-striped table-hover table-modern">';
                    html += '<thead><tr style="background:#03224c;color:white">';
                    html += '<th>Réf PAC</th><th>Description</th><th>Nature</th><th>Processus</th><th>Responsable</th><th>Statut</th><th>Acceptation</th><th>Date saisie</th><th>Action</th>';
                    html += '</tr></thead><tbody>';
                    resp.data.forEach(function(pac) {
                        var refPac = (pac.ref_pac || pac.code_source + String(pac.idpac).padStart(4,'0')).toUpperCase();
                        var natureBadge = '<span class="badge-nature badge-' + (pac.nature_constat||'') + '">' + (pac.nature_constat||'-') + '</span>';
                        var statutBadge = '<span class="badge-statut badge-' + (pac.statut||'').toLowerCase().replace('é','e').replace('û','u') + '">' + (pac.statut||'-') + '</span>';
                        var acceptVal = (pac.acceptation_pac || '').toUpperCase();
                        var acceptBadge = acceptVal === 'OUI'
                            ? '<span class="badge" style="background:#28a745;color:white;padding:5px 10px;border-radius:20px;"><i class="fas fa-check mr-1"></i>Accepté</span>'
                            : (acceptVal === 'NON'
                                ? '<span class="badge" style="background:#dc3545;color:white;padding:5px 10px;border-radius:20px;"><i class="fas fa-times mr-1"></i>Refusé</span>'
                                : '<span class="badge" style="background:#fd7e14;color:white;padding:5px 10px;border-radius:20px;"><i class="fas fa-clock mr-1"></i>En attente</span>');
                        var descr = (pac.description_constat || '').substring(0, 60) + ((pac.description_constat || '').length > 60 ? '…' : '');
                        html += '<tr>';
                        html += '<td><strong style="color:#03224c">' + refPac + '</strong></td>';
                        html += '<td title="' + (pac.description_constat||'').replace(/"/g,'') + '">' + descr + '</td>';
                        html += '<td>' + natureBadge + '</td>';
                        html += '<td>' + (pac.codeprocessus||'') + '-' + (pac.nomprocessus||'') + '</td>';
                        html += '<td>' + (pac.responsable||'-') + '</td>';
                        html += '<td>' + statutBadge + '</td>';
                        html += '<td>' + acceptBadge + '</td>';
                        html += '<td><small>' + (pac.datesaizi||'').substring(0,16) + '</small></td>';
                        html += '<td><a href="edit_plan_amelioration.php?idpac=' + pac.idpac + '" class="btn btn-sm btn-warning" title="Suivre PAC"><i class="fas fa-edit mr-1"></i>SUIVRE PAC</a></td>';
                        html += '</tr>';
                    });
                    html += '</tbody></table></div>';
                    document.getElementById('notifTableContainer').innerHTML = html;
                },
                error: function() {
                    document.getElementById('notifTableContainer').innerHTML =
                        '<div class="alert alert-danger text-center"><i class="fas fa-exclamation-triangle mr-2"></i>Erreur lors du chargement. Vérifiez votre connexion.</div>';
                }
            });
        }

        function onNotifDateChange(isoVal) {
            if (!isoVal) return;
            var parts = isoVal.split('-');
            document.getElementById('notifDateInput').value = parts[2] + '-' + parts[1] + '-' + parts[0];
        }

        function notifGoToDate(which) {
            var d = new Date();
            if (which === 'yesterday') { d.setDate(d.getDate() - 1); }
            else if (which === 'before') { d.setDate(d.getDate() - 2); }
            var dd   = String(d.getDate()).padStart(2,'0');
            var mm   = String(d.getMonth()+1).padStart(2,'0');
            var yyyy = d.getFullYear();
            document.getElementById('notifDateInput').value = dd + '-' + mm + '-' + yyyy;
            var picker = document.getElementById('notifDatePicker');
            if (picker) picker.value = yyyy + '-' + mm + '-' + dd;
            chargerNotifsPAC();
        }

        $(document).ready(function() {
            restoreFiltersFromStorage();

            if (typeof ckSel !== 'undefined') {
                Object.keys(ckSel).forEach(function(id) { ckRefreshUI(id); });
            }

            $('#filterForm').on('submit', function(e) {
                e.preventDefault();
                saveFiltersToStorage();
                var paramMap = {
                    hOrigine:'filterOrigine', hProcessus:'filterProcessus',
                    hNature:'filterNature',   hStatut:'filterStatut',
                    hAcceptation:'filterAcceptation', hAnnee:'filterAnnee',
                    hService:'filterService', hIdpac:'filterIdpac',
                    hResponsable:'filterResponsable'
                };
                var params = [];
                Object.keys(paramMap).forEach(function(hid) {
                    var el = document.getElementById(hid);
                    if (!el || !el.value || !el.value.trim()) return;
                    params.push(encodeURIComponent(paramMap[hid]) + '=' + encodeURIComponent(el.value.trim()));
                });
                window.location.href = 'plan_amelioration_smq.php' + (params.length ? '?' + params.join('&') : '');
            });

            $('#modalNotifPAC').on('show.bs.modal', function() {
                setTimeout(function() { chargerNotifsPAC(); }, 200);
            });

            // ═══ PUSH Actions Mises en Oeuvre (Admin) ═══
            var moModalEl = document.getElementById('modalMiseEnOeuvre');
            if (moModalEl) {
                $('#modalMiseEnOeuvre').on('show.bs.modal', function() {
                    setTimeout(function() { chargerMiseEnOeuvre(); }, 200);
                });
                setInterval(pollMiseEnOeuvre, 60000);
                setTimeout(pollMiseEnOeuvre, 10000);
            }

            // ═══ PUSH Evaluation de l'Efficacite (Admin) ═══
            var evalModalEl = document.getElementById('modalEvalEfficacite');
            if (evalModalEl) {
                $('#modalEvalEfficacite').on('show.bs.modal', function() {
                    setTimeout(function() { chargerEvalEfficacite(); }, 200);
                });
                setInterval(pollEvalEfficacite, 60000);
                setTimeout(pollEvalEfficacite, 12000);
            }

            // ═══ PUSH 4 (Tous users) : PAC acceptés sans mise en oeuvre ═══
            var sansmeoModalEl = document.getElementById('modalSansMeo');
            if (sansmeoModalEl) {
                $('#modalSansMeo').on('show.bs.modal', function() {
                    setTimeout(function() { chargerSansMeo(); }, 200);
                });
                setInterval(pollSansMeo, 60000);
                setTimeout(pollSansMeo, 14000);
            }

            // ═══ Ouverture auto depuis le menu (?open=meo / ?open=eval) ═══
            var _openParam = new URLSearchParams(window.location.search).get('open');
            if (_openParam === 'meo' && moModalEl) {
                setTimeout(function(){ $('#modalMiseEnOeuvre').modal('show'); }, 500);
            } else if (_openParam === 'eval' && evalModalEl) {
                setTimeout(function(){ $('#modalEvalEfficacite').modal('show'); }, 500);
            } else if (_openParam === 'sansmeo' && sansmeoModalEl) {
                setTimeout(function(){ $('#modalSansMeo').modal('show'); }, 500);
            }

            // ═══ Assemblage du dock push retractable ═══
            assemblePushDock();
        });

        // Deplace tous les boutons .push-dock-btn dans le dock + gere le total + etat sauvegarde
        function assemblePushDock() {
            var dock  = document.getElementById('pushDock');
            var items = document.getElementById('pushDockItems');
            if (!dock || !items) return;
            // Recuperer tous les boutons push disperses dans la page
            var btns = document.querySelectorAll('.push-dock-btn');
            var total = 0;
            btns.forEach(function(b) {
                // Lire le compteur du badge interne s'il existe
                var badge = b.querySelector('.badge');
                if (badge) { var n = parseInt(badge.textContent.trim(),10); if(!isNaN(n)) total += n; }
                items.appendChild(b); // deplacer dans le dock
            });
            // Si aucun bouton, masquer completement le dock
            if (btns.length === 0) { dock.style.display = 'none'; return; }
            // Mettre a jour le total sur l'onglet
            var totalEl = document.getElementById('pushDockTotal');
            if (totalEl) {
                totalEl.textContent = total;
                totalEl.classList.toggle('zero', total === 0);
            }
            // Restaurer l'etat (ouvert/ferme) depuis localStorage
            var collapsed = localStorage.getItem('pac_push_dock_collapsed') === '1';
            if (collapsed) {
                dock.classList.add('collapsed');
                document.getElementById('pushDockIcon').className = 'fas fa-bell';
            } else {
                document.getElementById('pushDockIcon').className = 'fas fa-chevron-left';
            }
        }

        function togglePushDock() {
            var dock = document.getElementById('pushDock');
            var icon = document.getElementById('pushDockIcon');
            var isCollapsed = dock.classList.toggle('collapsed');
            localStorage.setItem('pac_push_dock_collapsed', isCollapsed ? '1' : '0');
            icon.className = isCollapsed ? 'fas fa-bell' : 'fas fa-chevron-left';
        }

        // ══════════════════════════════════════════════════════════════
        // SYSTEME PUSH : Actions Mises en Oeuvre
        // ══════════════════════════════════════════════════════════════
        var _moData = [];
        var _moLastCount = <?php echo isset($mo_count) ? (int)$mo_count : 0; ?>;

        function pollMiseEnOeuvre() {
            $.ajax({
                url: 'fetch_actions_mise_en_oeuvre.php',
                type: 'GET', data: { count_only: 1 }, dataType: 'json',
                success: function(res) {
                    if (!res || typeof res.count === 'undefined') return;
                    var badge = document.getElementById('moBadge');
                    if (badge) badge.textContent = res.count;
                    // Nouvelle action detectee -> toast push
                    if (res.count > _moLastCount) {
                        var diff = res.count - _moLastCount;
                        pushToast(diff + ' nouvelle(s) action(s) mise(s) en oeuvre par un pilote', res.count);
                    }
                    _moLastCount = res.count;
                }
            });
        }

        function pushToast(msg, total) {
            var t = document.createElement('div');
            t.style.cssText = 'position:fixed;top:80px;right:20px;z-index:99999;min-width:320px;max-width:380px;' +
                'background:#fff;border-left:5px solid #28a745;border-radius:10px;box-shadow:0 8px 30px rgba(0,0,0,.2);' +
                'padding:14px 18px;animation:slideInRight .4s ease;';
            t.innerHTML =
                '<div style="display:flex;align-items:flex-start;gap:12px;">' +
                  '<div style="background:#28a745;color:#fff;border-radius:50%;width:38px;height:38px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">' +
                    '<i class="fas fa-rocket"></i></div>' +
                  '<div style="flex:1;">' +
                    '<div style="font-weight:700;color:#03224c;font-size:13.5px;">Action mise en oeuvre</div>' +
                    '<div style="font-size:12.5px;color:#555;margin-top:2px;">' + msg + '</div>' +
                    '<button onclick="$(\'#modalMiseEnOeuvre\').modal(\'show\');this.closest(\'div[style*=fixed]\').remove();" ' +
                      'style="margin-top:8px;background:#28a745;color:#fff;border:none;border-radius:6px;padding:5px 12px;font-size:12px;cursor:pointer;font-weight:600;">' +
                      '<i class="fas fa-eye mr-1"></i>Voir les actions</button>' +
                  '</div>' +
                  '<button onclick="this.closest(\'div[style*=fixed]\').remove();" style="background:none;border:none;color:#aaa;font-size:18px;cursor:pointer;line-height:1;">&times;</button>' +
                '</div>';
            document.body.appendChild(t);
            // Son de notification léger (optionnel, silencieux si bloqué)
            try { var beep = new Audio('data:audio/wav;base64,UklGRnoAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YQoAAAAAAAAAAAAAAAAA'); beep.volume=0.3; beep.play().catch(function(){}); } catch(e){}
            setTimeout(function(){ if(t.parentNode){ t.style.animation='slideOutRight .4s ease'; setTimeout(function(){t.remove();},400); } }, 8000);
        }

        function chargerMiseEnOeuvre() {
            document.getElementById('moTableContainer').innerHTML =
                '<div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x text-success"></i><p class="mt-2 text-muted">Chargement...</p></div>';
            $.ajax({
                url: 'fetch_actions_mise_en_oeuvre.php',
                type: 'GET', dataType: 'json',
                success: function(res) {
                    if (!res || !res.success) {
                        document.getElementById('moTableContainer').innerHTML =
                            '<div class="alert alert-danger"><i class="fas fa-exclamation-triangle mr-2"></i>' + ((res&&res.message)||'Erreur de chargement') + '</div>';
                        return;
                    }
                    _moData = res.data || [];
                    document.getElementById('moBadge') && (document.getElementById('moBadge').textContent = _moData.length);
                    document.getElementById('moCountLabel').textContent = _moData.length;
                    _moLastCount = _moData.length;
                    remplirProcessusSelect('moProcessusFilter', _moData);
                    afficherMiseEnOeuvre(_moData);
                },
                error: function() {
                    document.getElementById('moTableContainer').innerHTML =
                        '<div class="alert alert-danger text-center"><i class="fas fa-exclamation-triangle mr-2"></i>Erreur reseau.</div>';
                }
            });
        }

        // Remplit un <select> de processus a partir des donnees
        function remplirProcessusSelect(selectId, data) {
            var sel = document.getElementById(selectId);
            if (!sel) return;
            var current = sel.value;
            var procs = {};
            data.forEach(function(a) {
                var code = a.codeprocessus || '';
                var nom  = a.nomprocessus || '';
                if (code || nom) {
                    var label = (code ? code + '-' : '') + nom;
                    procs[label] = label;
                }
            });
            var keys = Object.keys(procs).sort();
            sel.innerHTML = '<option value="">Tous les processus (' + keys.length + ')</option>';
            keys.forEach(function(k) {
                sel.innerHTML += '<option value="' + k.toLowerCase().replace(/"/g,'') + '">' + k + '</option>';
            });
            if (current) sel.value = current;
        }

        function afficherMiseEnOeuvre(data) {
            if (!data.length) {
                document.getElementById('moTableContainer').innerHTML =
                    '<div class="text-center py-5"><i class="fas fa-check-circle fa-3x mb-3 text-success d-block"></i>' +
                    '<strong>Aucune action en attente de suivi</strong><br>' +
                    '<small class="text-muted">Toutes les actions mises en oeuvre ont ete Terminees ou Cloturees.</small></div>';
                return;
            }
            var html = '<div class="table-responsive" style="border-radius:10px;overflow:hidden;box-shadow:0 3px 12px rgba(0,0,0,.08);">' +
                '<table class="table table-hover mb-0" id="moTable" style="font-size:13px;">' +
                '<thead style="background:#1e8449;color:#fff;"><tr>' +
                '<th style="width:85px;">Réf PAC</th><th>Pilote / Responsable</th><th style="min-width:200px;">Action corrective</th>' +
                '<th style="width:75px;">Nature</th><th>Processus</th><th style="width:130px;">Preuve mise en oeuvre</th>' +
                '<th style="width:120px;">Preuve serveur</th><th style="width:110px;">Date fin prévue</th>' +
                '<th style="width:100px;">Statut</th><th style="width:90px;" class="text-center">Action</th>' +
                '</tr></thead><tbody id="moTbody">';
            data.forEach(function(a) {
                var ref = (a.ref_pac || (a.code_source||'') + String(a.idpac).padStart(4,'0')).toUpperCase();
                var statBadge = '<span style="background:#fff3cd;color:#856404;border-radius:20px;padding:3px 10px;font-size:11.5px;font-weight:700;">' +
                    '<i class="fas fa-spinner mr-1"></i>' + (a.statut || 'Ouvert') + '</span>';
                var procLabel = ((a.codeprocessus||'') + (a.codeprocessus?'-':'') + (a.nomprocessus||'')).toLowerCase();
                var srch = (ref+' '+(a.responsable||'')+' '+(a.actions_correctives||'')+' '+(a.nomprocessus||'')).toLowerCase();
                html += '<tr data-search="' + srch + '" data-proc="' + procLabel.replace(/"/g,'') + '">' +
                    '<td><strong style="color:#03224c;">' + ref + '</strong></td>' +
                    '<td style="font-weight:600;">' + (a.responsable||'-') + '</td>' +
                    '<td style="font-size:12px;line-height:1.4;">' + (a.actions_correctives || a.description_constat || '-') + '</td>' +
                    '<td><span class="badge-nature badge-' + (a.nature_constat||'') + '">' + (a.nature_constat||'-') + '</span></td>' +
                    '<td style="font-size:12px;">' + (a.codeprocessus||'') + '-' + (a.nomprocessus||'') + '</td>' +
                    '<td style="font-size:11.5px;"><i class="fas fa-file-alt text-success mr-1"></i>' + (a.ref_preuves_mise_en_oeuvre||'-') + '</td>' +
                    '<td style="font-size:11.5px;"><i class="fas fa-server text-primary mr-1"></i>' + (a.ref_preuve_dispo_server||'-') + '</td>' +
                    '<td style="font-size:12px;">' + (a.date_fin_prevue_fmt || a.date_fin_prevue || '-') + '</td>' +
                    '<td>' + statBadge + '</td>' +
                    '<td class="text-center"><a href="edit_plan_amelioration.php?idpac=' + a.idpac + '" ' +
                        'class="btn btn-sm btn-success" title="Suivre / Cloturer"><i class="fas fa-tasks"></i></a></td>' +
                    '</tr>';
            });
            html += '</tbody></table></div>';
            html += '<div class="mt-2"><small class="text-muted"><i class="fas fa-info-circle mr-1"></i>' +
                'Ces actions restent affichees tant qu\'elles ne sont pas passees au statut <strong>Terminé</strong> ou <strong>Clôturé</strong>.</small></div>';
            document.getElementById('moTableContainer').innerHTML = html;
        }

        function moApplyFilters() {
            var q = (document.getElementById('moSearch').value||'').toLowerCase().trim();
            var proc = (document.getElementById('moProcessusFilter').value||'').toLowerCase().trim();
            var tb = document.getElementById('moTbody');
            if (!tb) return;
            var cnt = 0;
            tb.querySelectorAll('tr').forEach(function(tr) {
                var okS = !q || (tr.getAttribute('data-search')||'').indexOf(q) !== -1;
                var okP = !proc || (tr.getAttribute('data-proc')||'').indexOf(proc) !== -1;
                var show = okS && okP;
                tr.style.display = show ? '' : 'none';
                if (show) cnt++;
            });
            document.getElementById('moCountLabel').textContent = cnt;
        }
        function moFilter(q) { moApplyFilters(); }
        function moFilterProcessus() { moApplyFilters(); }

        // ══════════════════════════════════════════════════════════════
        // SYSTEME PUSH 2 : Evaluation de l'Efficacite
        // ══════════════════════════════════════════════════════════════
        var _evalData = [];
        var _evalLastCount = <?php echo isset($eval_count) ? (int)$eval_count : 0; ?>;

        function pollEvalEfficacite() {
            $.ajax({
                url: 'fetch_actions_evaluation_efficacite.php',
                type: 'GET', data: { count_only: 1 }, dataType: 'json',
                success: function(res) {
                    if (!res || typeof res.count === 'undefined') return;
                    var badge = document.getElementById('evalBadge');
                    if (badge) badge.textContent = res.count;
                    if (res.count > _evalLastCount) {
                        var diff = res.count - _evalLastCount;
                        pushToastEval(diff + ' action(s) Terminée(s) à évaluer (efficacité)', res.count);
                    }
                    _evalLastCount = res.count;
                }
            });
        }

        function pushToastEval(msg, total) {
            var t = document.createElement('div');
            t.style.cssText = 'position:fixed;top:80px;right:20px;z-index:99999;min-width:320px;max-width:380px;' +
                'background:#fff;border-left:5px solid #6f42c1;border-radius:10px;box-shadow:0 8px 30px rgba(0,0,0,.2);' +
                'padding:14px 18px;animation:slideInRight .4s ease;';
            t.innerHTML =
                '<div style="display:flex;align-items:flex-start;gap:12px;">' +
                  '<div style="background:#6f42c1;color:#fff;border-radius:50%;width:38px;height:38px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">' +
                    '<i class="fas fa-clipboard-check"></i></div>' +
                  '<div style="flex:1;">' +
                    '<div style="font-weight:700;color:#03224c;font-size:13.5px;">Efficacité à évaluer</div>' +
                    '<div style="font-size:12.5px;color:#555;margin-top:2px;">' + msg + '</div>' +
                    '<button onclick="$(\'#modalEvalEfficacite\').modal(\'show\');this.closest(\'div[style*=fixed]\').remove();" ' +
                      'style="margin-top:8px;background:#6f42c1;color:#fff;border:none;border-radius:6px;padding:5px 12px;font-size:12px;cursor:pointer;font-weight:600;">' +
                      '<i class="fas fa-eye mr-1"></i>Voir les évaluations</button>' +
                  '</div>' +
                  '<button onclick="this.closest(\'div[style*=fixed]\').remove();" style="background:none;border:none;color:#aaa;font-size:18px;cursor:pointer;line-height:1;">&times;</button>' +
                '</div>';
            document.body.appendChild(t);
            setTimeout(function(){ if(t.parentNode){ t.style.animation='slideOutRight .4s ease'; setTimeout(function(){t.remove();},400); } }, 8000);
        }

        function chargerEvalEfficacite() {
            document.getElementById('evalTableContainer').innerHTML =
                '<div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x" style="color:#6f42c1;"></i><p class="mt-2 text-muted">Chargement...</p></div>';
            $.ajax({
                url: 'fetch_actions_evaluation_efficacite.php',
                type: 'GET', dataType: 'json',
                success: function(res) {
                    if (!res || !res.success) {
                        document.getElementById('evalTableContainer').innerHTML =
                            '<div class="alert alert-danger"><i class="fas fa-exclamation-triangle mr-2"></i>' + ((res&&res.message)||'Erreur de chargement') + '</div>';
                        return;
                    }
                    _evalData = res.data || [];
                    document.getElementById('evalBadge') && (document.getElementById('evalBadge').textContent = _evalData.length);
                    document.getElementById('evalCountLabel').textContent = _evalData.length;
                    _evalLastCount = _evalData.length;
                    remplirProcessusSelect('evalProcessusFilter', _evalData);
                    afficherEvalEfficacite(_evalData);
                },
                error: function() {
                    document.getElementById('evalTableContainer').innerHTML =
                        '<div class="alert alert-danger text-center"><i class="fas fa-exclamation-triangle mr-2"></i>Erreur reseau.</div>';
                }
            });
        }

        function afficherEvalEfficacite(data) {
            if (!data.length) {
                document.getElementById('evalTableContainer').innerHTML =
                    '<div class="text-center py-5"><i class="fas fa-check-circle fa-3x mb-3 d-block" style="color:#6f42c1;"></i>' +
                    '<strong>Aucune évaluation d\'efficacité en attente</strong><br>' +
                    '<small class="text-muted">Toutes les actions ont été vérifiées et clôturées.</small></div>';
                return;
            }
            var html = '<div class="table-responsive" style="border-radius:10px;overflow:hidden;box-shadow:0 3px 12px rgba(0,0,0,.08);">' +
                '<table class="table table-hover mb-0" id="evalTable" style="font-size:13px;">' +
                '<thead style="background:#5a2d91;color:#fff;"><tr>' +
                '<th style="width:85px;">Réf PAC</th><th>Responsable</th><th style="min-width:180px;">Action corrective</th>' +
                '<th style="width:75px;">Nature</th><th>Processus</th><th style="width:115px;">Date mise en œuvre</th>' +
                '<th style="width:110px;">Action efficace ?</th>' +
                '<th style="min-width:160px;">Nouveaux risques / opportunités</th><th style="width:100px;">Statut</th>' +
                '<th style="width:90px;" class="text-center">Évaluer</th>' +
                '</tr></thead><tbody id="evalTbody">';
            data.forEach(function(a) {
                var ref = (a.ref_pac || (a.code_source||'') + String(a.idpac).padStart(4,'0')).toUpperCase();
                var eff = (a.action_efficace||'').toLowerCase();
                var effBadge = eff === 'oui'
                    ? '<span style="background:#d4edda;color:#155724;border-radius:20px;padding:3px 10px;font-size:11.5px;font-weight:700;"><i class="fas fa-check mr-1"></i>Oui</span>'
                    : (eff === 'non'
                        ? '<span style="background:#f8d7da;color:#721c24;border-radius:20px;padding:3px 10px;font-size:11.5px;font-weight:700;"><i class="fas fa-times mr-1"></i>Non</span>'
                        : '<span style="background:#e2e3e5;color:#383d41;border-radius:20px;padding:3px 10px;font-size:11.5px;">' + (a.action_efficace||'-') + '</span>');
                var procLabel = ((a.codeprocessus||'') + (a.codeprocessus?'-':'') + (a.nomprocessus||'')).toLowerCase();
                var srch = (ref+' '+(a.responsable||'')+' '+(a.actions_correctives||'')+' '+(a.nomprocessus||'')+' '+(a.nouveaux_risques_opportunites||'')).toLowerCase();
                var dateMEO = a.date_mise_en_oeuvre_fmt || (a.date_mise_en_oeuvre && a.date_mise_en_oeuvre !== '0000-00-00' ? a.date_mise_en_oeuvre : '-');
                html += '<tr data-search="' + srch + '" data-proc="' + procLabel.replace(/"/g,'') + '">' +
                    '<td><strong style="color:#03224c;">' + ref + '</strong></td>' +
                    '<td style="font-weight:600;">' + (a.responsable||'-') + '</td>' +
                    '<td style="font-size:12px;line-height:1.4;">' + (a.actions_correctives || a.description_constat || '-') + '</td>' +
                    '<td><span class="badge-nature badge-' + (a.nature_constat||'') + '">' + (a.nature_constat||'-') + '</span></td>' +
                    '<td style="font-size:12px;">' + (a.codeprocessus||'') + '-' + (a.nomprocessus||'') + '</td>' +
                    '<td style="font-size:12px;"><i class="far fa-calendar-check mr-1" style="color:#6f42c1;"></i>' + dateMEO + '</td>' +
                    '<td>' + effBadge + '</td>' +
                    '<td style="font-size:12px;line-height:1.4;">' + (a.nouveaux_risques_opportunites||'-') + '</td>' +
                    '<td><span style="background:#d1ecf1;color:#0c5460;border-radius:20px;padding:3px 10px;font-size:11.5px;font-weight:700;">' + (a.statut||'Terminé') + '</span></td>' +
                    '<td class="text-center"><a href="edit_plan_amelioration.php?idpac=' + a.idpac + '" ' +
                        'class="btn btn-sm" style="background:#6f42c1;color:#fff;" title="Évaluer / Clôturer"><i class="fas fa-clipboard-check"></i></a></td>' +
                    '</tr>';
            });
            html += '</tbody></table></div>';
            html += '<div class="mt-2"><small class="text-muted"><i class="fas fa-info-circle mr-1"></i>' +
                'Dès que la <strong>date de vérification d\'efficacité</strong> est renseignée, le PAC est <strong>Clôturé</strong> et disparaît de cette liste.</small></div>';
            document.getElementById('evalTableContainer').innerHTML = html;
        }

        function evalApplyFilters() {
            var q = (document.getElementById('evalSearch').value||'').toLowerCase().trim();
            var proc = (document.getElementById('evalProcessusFilter').value||'').toLowerCase().trim();
            var tb = document.getElementById('evalTbody');
            if (!tb) return;
            var cnt = 0;
            tb.querySelectorAll('tr').forEach(function(tr) {
                var okS = !q || (tr.getAttribute('data-search')||'').indexOf(q) !== -1;
                var okP = !proc || (tr.getAttribute('data-proc')||'').indexOf(proc) !== -1;
                var show = okS && okP;
                tr.style.display = show ? '' : 'none';
                if (show) cnt++;
            });
            document.getElementById('evalCountLabel').textContent = cnt;
        }
        function evalFilter(q) { evalApplyFilters(); }
        function evalFilterProcessus() { evalApplyFilters(); }

        // ══════════════════════════════════════════════════════════════
        // SYSTEME PUSH 4 : PAC acceptés sans mise en oeuvre (TOUS USERS)
        // ══════════════════════════════════════════════════════════════
        var _sansmeoData = [];
        var _sansmeoLastCount = <?php echo isset($sansmeo_count) ? (int)$sansmeo_count : 0; ?>;

        function pollSansMeo() {
            $.ajax({
                url: 'fetch_actions_sans_mise_en_oeuvre.php',
                type: 'GET', data: { count_only: 1 }, dataType: 'json',
                success: function(res) {
                    if (!res || typeof res.count === 'undefined') return;
                    var badge = document.getElementById('sansmeoBadge');
                    if (badge) badge.textContent = res.count;
                    if (res.count > _sansmeoLastCount) {
                        var diff = res.count - _sansmeoLastCount;
                        pushToastGeneric(diff + ' PAC accepté(s) en attente de mise en oeuvre', '#fd7e14', 'fa-hourglass-start', 'modalSansMeo');
                    }
                    _sansmeoLastCount = res.count;
                }
            });
        }

        // Envoi d'un rappel aux pilotes et co-pilotes : un tableau récapitulatif
        // par processus des PAC acceptés en attente de mise en œuvre.
        function envoyerRappelMiseEnOeuvre() {
            Swal.fire({
                title: 'Envoyer un rappel aux pilotes',
                html: "Un email récapitulatif sera envoyé au <strong>pilote</strong> et au <strong>co-pilote</strong> de chaque processus concerné, listant ses PAC acceptés en attente de mise en œuvre.<br><br>Voulez-vous continuer ?",
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: '<i class="fas fa-paper-plane mr-1"></i> Oui, envoyer',
                cancelButtonText: 'Annuler',
                confirmButtonColor: '#e8590c',
                cancelButtonColor: '#6c757d'
            }).then(function(result) {
                if (!result.isConfirmed) return;
                Swal.fire({
                    title: 'Envoi en cours…',
                    html: '<i class="fas fa-spinner fa-spin fa-3x" style="color:#e8590c"></i><p style="margin-top:14px;">Envoi des rappels aux pilotes...</p>',
                    allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false
                });
                $.ajax({
                    url: 'send_rappel_mise_en_oeuvre.php',
                    type: 'POST',
                    dataType: 'json',
                    timeout: 600000,
                    success: function(resp) {
                        Swal.close();
                        if (resp && resp.success) {
                            Swal.fire({
                                title: 'Rappels envoyés',
                                html: '<div style="display:flex;justify-content:center;gap:14px;flex-wrap:wrap;margin-bottom:10px;">'
                                    + '<div style="background:#fff3e0;padding:12px 16px;border-radius:10px;text-align:center;"><div style="font-size:1.8rem;font-weight:700;color:#e8590c;">' + resp.processus_traites + '</div><div style="font-size:12px;">Processus</div></div>'
                                    + '<div style="background:#e8f5e9;padding:12px 16px;border-radius:10px;text-align:center;"><div style="font-size:1.8rem;font-weight:700;color:#28a745;">' + resp.emails_sent + '</div><div style="font-size:12px;">Emails envoyés</div></div>'
                                    + '<div style="background:' + (resp.emails_failed>0?'#fdecea':'#e8f5e9') + ';padding:12px 16px;border-radius:10px;text-align:center;"><div style="font-size:1.8rem;font-weight:700;color:' + (resp.emails_failed>0?'#dc3545':'#28a745') + ';">' + resp.emails_failed + '</div><div style="font-size:12px;">Échecs</div></div>'
                                    + '</div><p style="color:#555;">' + resp.message + '</p>',
                                icon: 'success', confirmButtonColor: '#03224c', width: 560
                            });
                        } else {
                            Swal.fire({ title: 'Information', text: (resp ? resp.message : 'Réponse inattendue.'), icon: 'info', confirmButtonColor: '#03224c' });
                        }
                    },
                    error: function(xhr) {
                        Swal.close();
                        var msg = "Une erreur est survenue lors de l'envoi.";
                        try { var r = JSON.parse(xhr.responseText); if (r && r.message) msg = r.message; } catch (e) {}
                        Swal.fire({ title: 'Erreur', text: msg, icon: 'error', confirmButtonColor: '#03224c' });
                    }
                });
            });
        }

        function chargerSansMeo() {
            document.getElementById('sansmeoTableContainer').innerHTML =
                '<div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x" style="color:#fd7e14;"></i><p class="mt-2 text-muted">Chargement...</p></div>';
            $.ajax({
                url: 'fetch_actions_sans_mise_en_oeuvre.php',
                type: 'GET', dataType: 'json',
                success: function(res) {
                    if (!res || !res.success) {
                        document.getElementById('sansmeoTableContainer').innerHTML =
                            '<div class="alert alert-danger"><i class="fas fa-exclamation-triangle mr-2"></i>' + ((res&&res.message)||'Erreur de chargement') + '</div>';
                        return;
                    }
                    _sansmeoData = res.data || [];
                    var b = document.getElementById('sansmeoBadge'); if (b) b.textContent = _sansmeoData.length;
                    document.getElementById('sansmeoCountLabel').textContent = _sansmeoData.length;
                    _sansmeoLastCount = _sansmeoData.length;
                    remplirProcessusSelect('sansmeoProcessusFilter', _sansmeoData);
                    afficherSansMeo(_sansmeoData);
                },
                error: function() {
                    document.getElementById('sansmeoTableContainer').innerHTML =
                        '<div class="alert alert-danger text-center"><i class="fas fa-exclamation-triangle mr-2"></i>Erreur reseau.</div>';
                }
            });
        }

        function afficherSansMeo(data) {
            if (!data.length) {
                document.getElementById('sansmeoTableContainer').innerHTML =
                    '<div class="text-center py-5"><i class="fas fa-check-circle fa-3x mb-3 d-block" style="color:#fd7e14;"></i>' +
                    '<strong>Aucun PAC en attente de mise en oeuvre</strong><br>' +
                    '<small class="text-muted">Toutes les actions acceptées ont démarré leur mise en oeuvre.</small></div>';
                return;
            }
            var html = '<div class="table-responsive" style="border-radius:10px;overflow:hidden;box-shadow:0 3px 12px rgba(0,0,0,.08);">' +
                '<table class="table table-hover mb-0" id="sansmeoTable" style="font-size:13px;">' +
                '<thead style="background:#c05600;color:#fff;"><tr>' +
                '<th style="width:85px;">Réf PAC</th><th>Responsable</th><th style="min-width:200px;">Action corrective / Constat</th>' +
                '<th style="width:75px;">Nature</th><th>Processus</th><th style="width:110px;">Acceptation</th>' +
                '<th style="width:110px;">Date fin prévue</th><th style="width:100px;">Statut</th>' +
                '<th style="width:90px;" class="text-center">Suivre</th>' +
                '</tr></thead><tbody id="sansmeoTbody">';
            data.forEach(function(a) {
                var ref = (a.ref_pac || (a.code_source||'') + String(a.idpac).padStart(4,'0')).toUpperCase();
                var procLabel = ((a.codeprocessus||'') + (a.codeprocessus?'-':'') + (a.nomprocessus||'')).toLowerCase();
                var srch = (ref+' '+(a.responsable||'')+' '+(a.actions_correctives||'')+' '+(a.description_constat||'')+' '+(a.nomprocessus||'')).toLowerCase();
                html += '<tr data-search="' + srch + '" data-proc="' + procLabel.replace(/"/g,'') + '">' +
                    '<td><strong style="color:#03224c;">' + ref + '</strong></td>' +
                    '<td style="font-weight:600;">' + (a.responsable||'-') + '</td>' +
                    '<td style="font-size:12px;line-height:1.4;">' + (a.actions_correctives || a.description_constat || '-') + '</td>' +
                    '<td><span class="badge-nature badge-' + (a.nature_constat||'') + '">' + (a.nature_constat||'-') + '</span></td>' +
                    '<td style="font-size:12px;">' + (a.codeprocessus||'') + '-' + (a.nomprocessus||'') + '</td>' +
                    '<td><span style="background:#d4edda;color:#155724;border-radius:20px;padding:3px 10px;font-size:11.5px;font-weight:700;"><i class="fas fa-check mr-1"></i>Accepté</span></td>' +
                    '<td style="font-size:12px;">' + (a.date_fin_prevue_fmt || a.date_fin_prevue || '-') + '</td>' +
                    '<td><span style="background:#fff3cd;color:#856404;border-radius:20px;padding:3px 10px;font-size:11.5px;font-weight:700;">' + (a.statut||'Ouvert') + '</span></td>' +
                    '<td class="text-center"><a href="edit_plan_amelioration.php?idpac=' + a.idpac + '" ' +
                        'class="btn btn-sm" style="background:#fd7e14;color:#fff;" title="Démarrer la mise en oeuvre"><i class="fas fa-play"></i></a></td>' +
                    '</tr>';
            });
            html += '</tbody></table></div>';
            html += '<div class="mt-2"><small class="text-muted"><i class="fas fa-info-circle mr-1"></i>' +
                'Dès que la <strong>Cellule Qualité</strong> saisit la <strong>date de mise en oeuvre</strong>, le PAC quitte automatiquement cette liste.</small></div>';
            document.getElementById('sansmeoTableContainer').innerHTML = html;
        }

        function sansmeoApplyFilters() {
            var q = (document.getElementById('sansmeoSearch').value||'').toLowerCase().trim();
            var proc = (document.getElementById('sansmeoProcessusFilter').value||'').toLowerCase().trim();
            var tb = document.getElementById('sansmeoTbody');
            if (!tb) return;
            var cnt = 0;
            tb.querySelectorAll('tr').forEach(function(tr) {
                var okS = !q || (tr.getAttribute('data-search')||'').indexOf(q) !== -1;
                var okP = !proc || (tr.getAttribute('data-proc')||'').indexOf(proc) !== -1;
                var show = okS && okP;
                tr.style.display = show ? '' : 'none';
                if (show) cnt++;
            });
            document.getElementById('sansmeoCountLabel').textContent = cnt;
        }
        function sansmeoFilter(q) { sansmeoApplyFilters(); }
        function sansmeoFilterProcessus() { sansmeoApplyFilters(); }

        // Toast générique réutilisable (couleur + icône + modale cible)
        function pushToastGeneric(msg, color, icon, modalId) {
            var t = document.createElement('div');
            t.style.cssText = 'position:fixed;top:80px;right:20px;z-index:99999;min-width:320px;max-width:380px;' +
                'background:#fff;border-left:5px solid ' + color + ';border-radius:10px;box-shadow:0 8px 30px rgba(0,0,0,.2);' +
                'padding:14px 18px;animation:slideInRight .4s ease;';
            t.innerHTML =
                '<div style="display:flex;align-items:flex-start;gap:12px;">' +
                  '<div style="background:' + color + ';color:#fff;border-radius:50%;width:38px;height:38px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">' +
                    '<i class="fas ' + icon + '"></i></div>' +
                  '<div style="flex:1;">' +
                    '<div style="font-weight:700;color:#03224c;font-size:13.5px;">Notification PAC</div>' +
                    '<div style="font-size:12.5px;color:#555;margin-top:2px;">' + msg + '</div>' +
                    '<button onclick="$(\'#' + modalId + '\').modal(\'show\');this.closest(\'div[style*=fixed]\').remove();" ' +
                      'style="margin-top:8px;background:' + color + ';color:#fff;border:none;border-radius:6px;padding:5px 12px;font-size:12px;cursor:pointer;font-weight:600;">' +
                      '<i class="fas fa-eye mr-1"></i>Voir</button>' +
                  '</div>' +
                  '<button onclick="this.closest(\'div[style*=fixed]\').remove();" style="background:none;border:none;color:#aaa;font-size:18px;cursor:pointer;line-height:1;">&times;</button>' +
                '</div>';
            document.body.appendChild(t);
            setTimeout(function(){ if(t.parentNode){ t.style.animation='slideOutRight .4s ease'; setTimeout(function(){t.remove();},400); } }, 8000);
        }

        // ============================================================
        // DEMANDES ANNULATION / SUSPENSION - JavaScript
        // ============================================================
        var selectedTypeDemande = '';
        var currentFiltreDem    = 'En attente';
        var _allDemandesData    = []; // cache pour filtre DataTable

        // ── Navigation page ──────────────────────────────────
        function goToPage(val) {
            var p = parseInt(val);
            var max = <?php echo $total_pages; ?>;
            if (isNaN(p) || p < 1) p = 1;
            if (p > max) p = max;
            window.location.href = '?page=' + p + '<?php echo buildQueryString(); ?>';
        }

        // ── Toggle explication processus ─────────────────────
        function toggleExplication() {
            var panel = document.getElementById('explicationProcessus');
            var icon  = document.getElementById('iconToggleExpl');
            var btn   = document.getElementById('btnToggleExpl');
            if (panel.style.display === 'none' || panel.style.display === '') {
                panel.style.display = 'block';
                panel.style.animation = 'fadeInDown .25s ease';
                icon.className  = 'fas fa-chevron-up';
                btn.innerHTML   = '<i class="fas fa-chevron-up" id="iconToggleExpl"></i> Masquer';
            } else {
                panel.style.display = 'none';
                btn.innerHTML = '<i class="fas fa-chevron-down" id="iconToggleExpl"></i> Voir';
            }
        }

        // ── Modale demande ────────────────────────────────────
        function ouvrirModalDemande(idpac, refPac, descCourt) {
            selectedTypeDemande = '';
            document.getElementById('demIdPac').value            = idpac;
            document.getElementById('demPacRef').textContent     = refPac.toUpperCase();
            document.getElementById('demPacDesc').textContent    = descCourt || 'Description non disponible';
            document.getElementById('motifDemande').value        = '';
            document.getElementById('motifCounter').textContent  = '0 / 500 caractères';
            document.getElementById('errMotif').style.display    = 'none';
            document.getElementById('errTypeDemande').style.display = 'none';
            // Masquer le champ motif
            document.getElementById('champMotifWrapper').style.display = 'none';
            // Refermer le panel explication à chaque ouverture
            var expl = document.getElementById('explicationProcessus');
            var btnE = document.getElementById('btnToggleExpl');
            if (expl) expl.style.display = 'none';
            if (btnE) btnE.innerHTML = '<i class="fas fa-chevron-down"></i> Voir';
            // Reset radio
            var cA = document.getElementById('cardAnnuler');
            var cS = document.getElementById('cardSuspendre');
            cA.classList.remove('selected-annul','selected-susp');
            cS.classList.remove('selected-annul','selected-susp');
            document.getElementById('dotAnnuler').className  = 'dem-radio-dot ml-auto';
            document.getElementById('dotSuspendre').className = 'dem-radio-dot ml-auto';
            document.querySelectorAll('[name="type_demande_radio"]').forEach(function(r){ r.checked=false; });
            $('#modalDemandeAnnulation').modal('show');
        }

        function selectTypeDemande(type) {
            selectedTypeDemande = type;
            var cA = document.getElementById('cardAnnuler');
            var cS = document.getElementById('cardSuspendre');
            cA.classList.remove('selected-annul','selected-susp');
            cS.classList.remove('selected-annul','selected-susp');
            document.getElementById('dotAnnuler').className  = 'dem-radio-dot ml-auto';
            document.getElementById('dotSuspendre').className = 'dem-radio-dot ml-auto';
            document.getElementById('errTypeDemande').style.display = 'none';

            var lbl = document.getElementById('demTypeLabel');
            if (type === 'Annulé') {
                cA.classList.add('selected-annul');
                document.getElementById('dotAnnuler').className = 'dem-radio-dot ml-auto dot-annul';
                document.querySelector('[value="Annulé"]').checked = true;
                lbl.style.cssText = 'background:linear-gradient(135deg,#fff5f5,#ffe0e0);border:1.5px solid #dc3545;border-radius:8px;padding:10px 14px;color:#c0392b;font-size:13px;font-weight:600;';
                lbl.innerHTML = '<i class="fas fa-ban mr-2"></i>Vous demandez l\'<strong>annulation définitive</strong> de ce plan. Cette action est irréversible une fois validée par la Cellule Qualité.';
            } else {
                cS.classList.add('selected-susp');
                document.getElementById('dotSuspendre').className = 'dem-radio-dot ml-auto dot-susp';
                document.querySelector('[value="Suspendue"]').checked = true;
                lbl.style.cssText = 'background:linear-gradient(135deg,#f0f9ff,#d0edf8);border:1.5px solid #0096c7;border-radius:8px;padding:10px 14px;color:#0096c7;font-size:13px;font-weight:600;';
                lbl.innerHTML = '<i class="fas fa-pause-circle mr-2"></i>Vous demandez la <strong>suspension temporaire</strong> de ce plan. Il pourra être réactivé ultérieurement.';
            }
            // Afficher champ motif avec animation
            var wrapper = document.getElementById('champMotifWrapper');
            wrapper.style.display = 'block';
            wrapper.style.animation = 'fadeInDown .3s ease';
        }

        function updateMotifCounter() {
            var v = document.getElementById('motifDemande').value;
            document.getElementById('motifCounter').textContent = v.length + ' / 500 caractères';
            if (v.length >= 10) document.getElementById('errMotif').style.display = 'none';
        }

        function soumettreDemandeAnnulation() {
            var idpac  = document.getElementById('demIdPac').value;
            var motif  = document.getElementById('motifDemande').value.trim();
            var valide = true;
            if (!selectedTypeDemande) {
                document.getElementById('errTypeDemande').style.display = 'block';
                valide = false;
            }
            if (!motif || motif.length < 10) {
                document.getElementById('errMotif').style.display = 'block';
                if (document.getElementById('champMotifWrapper').style.display === 'none') {
                    document.getElementById('errTypeDemande').style.display = 'block';
                }
                valide = false;
            }
            if (!valide) return;

            var btn = document.getElementById('btnSoumettreDemande');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Envoi en cours…';

            $.ajax({
                url: 'soumettre_demande_annulation.php',
                type: 'POST',
                data: { idpac: idpac, type_demande: selectedTypeDemande, motif: motif },
                dataType: 'json',
                success: function(res) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-paper-plane mr-2"></i>Soumettre la demande';
                    $('#modalDemandeAnnulation').modal('hide');
                    if (res.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Demande soumise avec succès !',
                            html: '<div style="text-align:left;">' +
                                  '<p style="font-size:14px;margin-bottom:12px;">' + res.message + '</p>' +
                                  '<div style="background:#e8f4fd;border-radius:8px;padding:12px;border-left:4px solid #0096c7;font-size:13px;">' +
                                  '<i class="fas fa-info-circle text-info mr-2"></i>' +
                                  'La <strong>Cellule Qualité</strong> examinera votre demande.<br>' +
                                  'Le statut sera visible sur votre tableau de bord.' +
                                  '</div></div>',
                            confirmButtonColor: '#03224c',
                            confirmButtonText: '<i class="fas fa-check mr-1"></i>Compris',
                            timer: 10000, timerProgressBar: true
                        }).then(function() { location.reload(); });
                    } else {
                        Swal.fire({ icon:'error', title:'Erreur', text: res.message, confirmButtonColor:'#dc3545' });
                    }
                },
                error: function() {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-paper-plane mr-2"></i>Soumettre la demande';
                    Swal.fire({ icon:'error', title:'Erreur réseau', text:'Impossible de contacter le serveur.', confirmButtonColor:'#dc3545' });
                }
            });
        }

        // ── Gestion admin demandes ────────────────────────────
        function ouvrirModalGestionDemandes(filtre) {
            currentFiltreDem = filtre || 'En attente';
            $('#modalGestionDemandes').modal('show');
            chargerDemandes(currentFiltreDem);
        }

        function chargerDemandes(filtre) {
            currentFiltreDem = filtre || 'En attente';
            document.getElementById('btnFiltreAtt').classList.toggle('active-dem', filtre === 'En attente');
            document.getElementById('btnFiltreAll').classList.toggle('active-dem', filtre !== 'En attente');

            document.getElementById('conteneurTableDemandes').innerHTML =
                '<div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i>' +
                '<p class="mt-2 text-muted">Chargement en cours…</p></div>';
            if (document.getElementById('searchDemandes')) {
                document.getElementById('searchDemandes').value = '';
            }

            $.ajax({
                url: 'fetch_demandes_annulation.php',
                type: 'GET',
                data: { filtre: filtre },
                dataType: 'json',
                success: function(res) {
                    if (!res.success) {
                        document.getElementById('conteneurTableDemandes').innerHTML =
                            '<div class="alert alert-danger"><i class="fas fa-exclamation-triangle mr-2"></i>' + (res.message||'Erreur') + '</div>';
                        return;
                    }
                    var cnt = res.counts || {};
                    document.getElementById('cntAtt').textContent = cnt.attente || 0;
                    document.getElementById('cntAll').textContent = ((cnt.attente||0) + (cnt.validees||0) + (cnt.refusees||0));

                    if (!res.data || res.data.length === 0) {
                        var msgVide = filtre === 'En attente'
                            ? '<i class="fas fa-check-circle fa-3x mb-3 text-success d-block"></i><strong>Aucune demande en attente</strong><br><small class="text-muted">Toutes les demandes ont été traitées.</small>'
                            : '<i class="fas fa-inbox fa-3x mb-3 text-muted d-block"></i><strong>Aucune demande enregistrée</strong>';
                        document.getElementById('conteneurTableDemandes').innerHTML =
                            '<div class="text-center py-5">' + msgVide + '</div>';
                        return;
                    }

                    _allDemandesData = res.data;
                    afficherTableDemandes(res.data);
                },
                error: function() {
                    document.getElementById('conteneurTableDemandes').innerHTML =
                        '<div class="alert alert-danger text-center"><i class="fas fa-exclamation-triangle mr-2"></i>Erreur réseau. Vérifiez votre connexion.</div>';
                }
            });
        }

        function afficherTableDemandes(data) {
            var html = '<div class="table-responsive" style="border-radius:12px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.08);">' +
                       '<table class="table table-hover table-demandes mb-0" id="tableDemandes">' +
                       '<thead><tr>' +
                       '<th style="width:90px;">Réf PAC</th>' +
                       '<th>Agent</th>' +
                       '<th style="min-width:220px;">Description</th>' +
                       '<th style="width:70px;">Nature</th>' +
                       '<th>Processus</th>' +
                       '<th style="width:110px;">Type</th>' +
                       '<th style="min-width:220px;">Motif</th>' +
                       '<th style="width:110px;">Statut</th>' +
                       '<th>Décision</th>' +
                       '<th style="width:130px;">Actions</th>' +
                       '</tr></thead><tbody id="tbodyDemandes">';

            data.forEach(function(d) {
                html += buildDemRow(d);
            });

            html += '</tbody></table></div>';
            html += '<div class="d-flex justify-content-between align-items-center mt-3 px-1">';
            html += '<small class="text-muted"><i class="fas fa-table mr-1"></i>' + data.length + ' demande(s) affichée(s)</small>';
            html += '<small class="text-muted">Utilisez le champ de recherche pour filtrer</small>';
            html += '</div>';
            document.getElementById('conteneurTableDemandes').innerHTML = html;
        }

        function buildDemRow(d) {
            var refPac = (d.ref_pac || '').toUpperCase();
            var statLabel, statClass, statIcon;
            if (d.statut_demande === 'En attente') {
                statLabel='En attente'; statClass='dem-attente'; statIcon='hourglass-half';
            } else if (d.statut_demande === 'Validée') {
                statLabel='Validée'; statClass='dem-validee'; statIcon='check-circle';
            } else {
                statLabel='Refusée'; statClass='dem-refusee'; statIcon='times-circle';
            }
            var motifCourt = (d.motif_demande||'').substring(0,70) + ((d.motif_demande||'').length>70?'…':'');
            var descCourt  = (d.description_constat||'').substring(0,55) + ((d.description_constat||'').length>55?'…':'');
            var typeBadge = d.type_demande === 'Annulé'
                ? '<span style="display:inline-flex;align-items:center;gap:5px;background:#fff0f0;color:#dc3545;border:1.5px solid #dc3545;border-radius:20px;padding:3px 10px;font-size:11.5px;font-weight:700;">' +
                  '<i class="fas fa-ban"></i>Annulation</span>'
                : '<span style="display:inline-flex;align-items:center;gap:5px;background:#f0f9ff;color:#0096c7;border:1.5px solid #0096c7;border-radius:20px;padding:3px 10px;font-size:11.5px;font-weight:700;">' +
                  '<i class="fas fa-pause-circle"></i>Suspension</span>';

            var agentHtml = '<div style="line-height:1.4;">' +
                '<strong style="font-size:13px;color:#03224c;">' + (d.nom_demandeur||'-') + '</strong><br>' +
                '<small class="text-muted" style="font-size:11px;"><i class="fas fa-calendar-alt mr-1"></i>' + (d.date_demande||'-') + '</small>' +
                '</div>';

            var decisionHtml = '<small class="text-muted">-</small>';
            if (d.statut_demande === 'Validée') {
                decisionHtml = '<div style="line-height:1.4;">' +
                    '<span style="color:#28a745;font-size:12px;font-weight:600;"><i class="fas fa-user-check mr-1"></i>' + (d.nom_valideur||'-') + '</span><br>' +
                    '<small class="text-muted" style="font-size:11px;">' + (d.date_validation||'') + '</small>' +
                    '</div>';
            } else if (d.statut_demande === 'Refusée') {
                decisionHtml = '<div style="line-height:1.4;">' +
                    '<span style="color:#dc3545;font-size:12px;font-weight:600;"><i class="fas fa-user-times mr-1"></i>' + (d.nom_valideur||'-') + '</span><br>' +
                    '<small class="text-muted" style="font-size:11px;">' + (d.date_validation||'') + '</small>';
                if (d.motif_refus) {
                    decisionHtml += '<br><span style="font-size:11px;font-style:italic;color:#6c757d;" title="' + (d.motif_refus||'').replace(/"/g,'') + '">' +
                        d.motif_refus.substring(0,50) + (d.motif_refus.length>50?'…':'') + '</span>';
                }
                decisionHtml += '</div>';
            }

            // Boutons actions : Voir+ toujours, Valider/Refuser si En attente
            var voirBtn = '<button class="btn btn-sm btn-primary" onclick=\'voirDetailDemande(' + JSON.stringify(d) + ')\' ' +
                'style="border-radius:6px;font-size:12px;padding:5px 10px;white-space:nowrap;margin-bottom:5px;">' +
                '<i class="fas fa-eye mr-1"></i>Voir+</button>';
            var actionsHtml = '<div style="display:flex;flex-direction:column;gap:5px;">' + voirBtn;
            if (d.statut_demande === 'En attente') {
                actionsHtml +=
                    '<button class="btn btn-sm btn-success" onclick="validerDemande(' + d.id + ', \'Oui\')" ' +
                    'style="border-radius:6px;font-size:12px;padding:5px 10px;white-space:nowrap;">' +
                    '<i class="fas fa-check mr-1"></i>Valider</button>' +
                    '<button class="btn btn-sm btn-danger" onclick="validerDemande(' + d.id + ', \'Non\')" ' +
                    'style="border-radius:6px;font-size:12px;padding:5px 10px;white-space:nowrap;">' +
                    '<i class="fas fa-times mr-1"></i>Refuser</button>';
            } else if (d.statut_demande === 'Validée') {
                actionsHtml += '<span style="display:inline-flex;align-items:center;gap:4px;color:#28a745;font-size:12px;font-weight:600;">' +
                    '<i class="fas fa-check-circle"></i>Validée</span>';
            } else {
                actionsHtml += '<span style="display:inline-flex;align-items:center;gap:4px;color:#dc3545;font-size:12px;font-weight:600;">' +
                    '<i class="fas fa-times-circle"></i>Refusée</span>';
            }
            actionsHtml += '</div>';

            return '<tr data-search="' + (refPac+' '+(d.nom_demandeur||'')+' '+(d.description_constat||'')+' '+(d.motif_demande||'')+' '+(d.nomprocessus||'')).toLowerCase() + '">' +
                '<td><strong style="color:#03224c;font-size:13.5px;">' + refPac + '</strong></td>' +
                '<td>' + agentHtml + '</td>' +
                '<td style="font-size:12px;line-height:1.4;">' + (d.description_constat||'-') + '</td>' +
                '<td><span class="badge-nature badge-' + (d.nature_constat||'') + '" style="font-size:11px;">' + (d.nature_constat||'-') + '</span></td>' +
                '<td style="font-size:12px;">' + (d.codeprocessus||'') + '-' + (d.nomprocessus||'') + '</td>' +
                '<td>' + typeBadge + '</td>' +
                '<td style="font-size:12px;font-style:italic;line-height:1.4;">' + (d.motif_demande||'-') + '</td>' +
                '<td><span class="badge-statut-dem ' + statClass + '"><i class="fas fa-' + statIcon + ' mr-1"></i>' + statLabel + '</span></td>' +
                '<td>' + decisionHtml + '</td>' +
                '<td>' + actionsHtml + '</td>' +
                '</tr>';
        }

        function filtrerTableDemandes(query) {
            var q = query.toLowerCase().trim();
            if (!_allDemandesData.length) return;
            var tableau = document.getElementById('tbodyDemandes');
            if (!tableau) return;
            var rows = tableau.querySelectorAll('tr');
            var visible = 0;
            rows.forEach(function(tr) {
                var txt = (tr.getAttribute('data-search') || '').toLowerCase();
                var show = !q || txt.indexOf(q) !== -1;
                tr.style.display = show ? '' : 'none';
                if (show) visible++;
            });
        }

        // Voir tous les details d'une demande (charge le PAC complet)
        function voirDetailDemande(d) {
            var idpac = d.idpac || d.id_pac || null;
            $('#detailDemandeContent').html('<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i><br><span class="mt-2 d-block text-muted">Chargement des details...</span></div>');
            $('#modalDetailDemande').modal('show');

            if (!idpac) {
                $('#detailDemandeContent').html('<div class="alert alert-warning">Identifiant du plan introuvable pour cette demande.</div>');
                return;
            }

            $.ajax({
                url: 'fetch_plan_details.php',
                type: 'GET',
                data: { idpac: idpac },
                dataType: 'json',
                success: function(data) {
                    if (!data || !data.idpac) {
                        $('#detailDemandeContent').html('<div class="alert alert-warning text-center">Aucune donnee trouvee pour ce plan.</div>');
                        return;
                    }
                    var NR = '<em style="color:#6c757d">Non renseigné</em>';
                    function v(x){ return (x && x !== '0000-00-00') ? x : NR; }
                    function fdate(x){ if(!x||x==='0000-00-00') return NR; var dt=new Date(x); return isNaN(dt)?x:dt.toLocaleDateString('fr-FR'); }
                    var refConstat = (data.code_source||'') + String(data.idpac).padStart(4,'0');

                    // Bandeau motif de la demande en haut
                    var typeLabel = d.type_demande === 'Annulé' ? 'Annulation' : 'Suspension';
                    var bandeau = '<div style="background:#fff8e1;border:1.5px solid #ffd54f;border-radius:10px;padding:12px 16px;margin-bottom:18px;">' +
                        '<div style="font-weight:700;color:#f57f17;margin-bottom:4px;"><i class="fas fa-flag mr-1"></i>Demande de ' + typeLabel + ' - Motif</div>' +
                        '<div style="font-size:13.5px;color:#5d4037;">' + (d.motif_demande || NR) + '</div>' +
                        '<div style="font-size:11.5px;color:#888;margin-top:6px;"><i class="far fa-user mr-1"></i>' + (d.nom_demandeur||'') + ' &nbsp;|&nbsp; <i class="far fa-clock mr-1"></i>' + (d.date_demande||'') + '</div>' +
                        '</div>';

                    var html = bandeau +
                    '<div class="form-section"><h5>Informations Générales</h5><div class="row">' +
                      '<div class="col-md-6">' +
                        '<p><strong>Réf du constat:</strong> ' + refConstat + '</p>' +
                        '<p><strong>Description:</strong> ' + v(data.description_constat) + '</p>' +
                        '<p><strong>Nature:</strong> <span class="badge-nature badge-' + (data.nature_constat||'') + '">' + (data.nature_constat||NR) + '</span></p>' +
                        '<p><strong>Source:</strong> ' + v(data.source) + '</p>' +
                        '<p><strong>Impact:</strong> ' + v(data.impact_constat) + '</p>' +
                      '</div><div class="col-md-6">' +
                        '<p><strong>Processus:</strong> ' + v(data.nomprocessus) + '</p>' +
                        '<p><strong>Responsable:</strong> ' + v(data.responsable) + '</p>' +
                        '<p><strong>Statut:</strong> ' + v(data.statut) + '</p>' +
                        '<p><strong>Saisi par:</strong> ' + (data.nomag||'') + ' ' + (data.prenag||'') + '</p>' +
                        '<p><strong>Date saisie:</strong> ' + v(data.datesaizi) + '</p>' +
                      '</div></div></div>' +
                    '<div class="form-section"><h5>Analyse et Corrections</h5><div class="row">' +
                      '<div class="col-md-6">' +
                        '<p><strong>Correction:</strong> ' + v(data.correction) + '</p>' +
                        '<p><strong>Délai correction:</strong> ' + fdate(data.delai_correction) + '</p>' +
                        '<p><strong>Causes:</strong> ' + v(data.causes_constat) + '</p>' +
                      '</div><div class="col-md-6">' +
                        '<p><strong>Actions correctives:</strong> ' + v(data.actions_correctives) + '</p>' +
                        '<p><strong>Collaborateurs:</strong> ' + v(data.collaborateurs) + '</p>' +
                      '</div></div></div>' +
                    '<div class="form-section"><h5>Traitements</h5><div class="row">' +
                      '<div class="col-md-6">' +
                        '<p><strong>Date fin prévue:</strong> ' + fdate(data.date_fin_prevue) + '</p>' +
                        '<p><strong>Date report 1:</strong> ' + fdate(data.date_report_1) + '</p>' +
                        '<p><strong>Date report 2:</strong> ' + fdate(data.date_report_2) + '</p>' +
                        '<p><strong>Acceptation PAC:</strong> ' + v(data.acceptation_pac) + '</p>' +
                      '</div><div class="col-md-6">' +
                        '<p><strong>Commentaire acceptation:</strong> ' + v(data.comater_acceptation_pac) + '</p>' +
                        '<p><strong>Référence preuves:</strong> ' + v(data.ref_preuves_mise_en_oeuvre) + '</p>' +
                        '<p><strong>Preuve sur serveur:</strong> ' + v(data.ref_preuve_dispo_server) + '</p>' +
                        '<p><strong>Date mise en œuvre:</strong> ' + fdate(data.date_mise_en_oeuvre) + '</p>' +
                      '</div></div></div>' +
                    '<div class="form-section"><h5>Vérification et Clôture</h5><div class="row">' +
                      '<div class="col-md-6">' +
                        '<p><strong>Date vérification efficacité:</strong> ' + fdate(data.date_verification_efficacite) + '</p>' +
                        '<p><strong>Action efficace:</strong> ' + v(data.action_efficace) + '</p>' +
                        '<p><strong>Critère vérification:</strong> ' + v(data.critere_verification) + '</p>' +
                      '</div><div class="col-md-6">' +
                        '<p><strong>Nouveaux risques/opportunités:</strong> ' + v(data.nouveaux_risques_opportunites) + '</p>' +
                        '<p><strong>Nouveau risque:</strong> ' + v(data.nouvo_risque) + '</p>' +
                        '<p><strong>Commentaire:</strong> ' + v(data.commentaire) + '</p>' +
                      '</div></div></div>';

                    // Boutons Valider/Refuser dans la modale detail si En attente
                    if (d.statut_demande === 'En attente') {
                      html += '<div class="text-center mt-3" style="border-top:2px solid #eee;padding-top:16px;">' +
                        '<button class="btn btn-success mr-2" onclick="$(\'#modalDetailDemande\').modal(\'hide\');setTimeout(function(){validerDemande(' + d.id + ',\'Oui\');},400);">' +
                        '<i class="fas fa-check mr-1"></i>Valider la demande</button>' +
                        '<button class="btn btn-danger" onclick="$(\'#modalDetailDemande\').modal(\'hide\');setTimeout(function(){validerDemande(' + d.id + ',\'Non\');},400);">' +
                        '<i class="fas fa-times mr-1"></i>Refuser la demande</button></div>';
                    }

                    $('#detailDemandeContent').html(html);
                },
                error: function(xhr, status, error) {
                    $('#detailDemandeContent').html('<div class="alert alert-danger text-center">Erreur lors du chargement: ' + error + '</div>');
                }
            });
        }

        function validerDemande(idDemande, decision) {
            if (decision === 'Non') {
                document.getElementById('refusIdDemande').value = idDemande;
                document.getElementById('texteMotifRefus').value = '';
                document.getElementById('errMotifRefus').style.display = 'none';
                $('#modalGestionDemandes').modal('hide');
                setTimeout(function() { $('#modalMotifRefus').modal('show'); }, 400);
                return;
            }
            Swal.fire({
                icon: 'question',
                title: 'Confirmer la validation',
                html: '<div style="text-align:left;font-size:14px;">' +
                      '<p>Vous allez <strong>valider</strong> cette demande.</p>' +
                      '<div style="background:#d4edda;border-radius:8px;padding:12px;border-left:4px solid #28a745;margin-top:10px;">' +
                      '<i class="fas fa-info-circle text-success mr-2"></i>' +
                      'Le statut du plan d\'amélioration sera automatiquement mis à jour.' +
                      '</div></div>',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                cancelButtonColor:  '#6c757d',
                confirmButtonText:  '<i class="fas fa-check mr-1"></i>Oui, valider',
                cancelButtonText:   'Annuler'
            }).then(function(result) {
                if (!result.isConfirmed) return;
                Swal.showLoading();
                $.ajax({
                    url:  'valider_demande_annulation.php',
                    type: 'POST',
                    data: { id_demande: idDemande, decision: 'Oui' },
                    dataType: 'json',
                    success: function(res) {
                        if (res.success) {
                            Swal.fire({
                                icon:'success', title:'Demande validée !',
                                text: res.message,
                                confirmButtonColor:'#03224c',
                                timer:5000, timerProgressBar:true
                            }).then(function() { location.reload(); });
                        } else {
                            Swal.fire({ icon:'error', title:'Erreur', text: res.message, confirmButtonColor:'#dc3545' });
                        }
                    },
                    error: function() {
                        Swal.fire({ icon:'error', title:'Erreur réseau', text:'Impossible de contacter le serveur.' });
                    }
                });
            });
        }

        function confirmerRefus() {
            var idDemande  = document.getElementById('refusIdDemande').value;
            var motifRefus = document.getElementById('texteMotifRefus').value.trim();
            if (motifRefus.length < 5) {
                document.getElementById('errMotifRefus').style.display = 'block';
                return;
            }
            document.querySelector('#modalMotifRefus .btn-danger').disabled = true;
            document.querySelector('#modalMotifRefus .btn-danger').innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i>Enregistrement…';
            $.ajax({
                url:  'valider_demande_annulation.php',
                type: 'POST',
                data: { id_demande: idDemande, decision: 'Non', motif_refus: motifRefus },
                dataType: 'json',
                success: function(res) {
                    $('#modalMotifRefus').modal('hide');
                    if (res.success) {
                        Swal.fire({
                            icon:'success', title:'Refus enregistré',
                            text: res.message,
                            confirmButtonColor:'#03224c',
                            timer:5000, timerProgressBar:true
                        }).then(function() { location.reload(); });
                    } else {
                        Swal.fire({ icon:'error', title:'Erreur', text: res.message });
                    }
                },
                error: function() {
                    Swal.fire({ icon:'error', title:'Erreur réseau', text:'Impossible de contacter le serveur.' });
                }
            });
        }

        // ── Réouverture PAC ───────────────────────────────────
        function ouvrirModalReouverture(idpac, refPac, statutActuel) {
            document.getElementById('reouvrirIdPac').value = idpac;
            document.getElementById('reouvrirPacRef').textContent = refPac;
            document.getElementById('motifReouverture').value = '';
            document.getElementById('errMotifReouverture').style.display = 'none';

            var statBadge = document.getElementById('reouvrirPacStatut');
            if (statutActuel === 'Annulé') {
                statBadge.style.cssText = 'background:#fff3cd;color:#856404;border:1px solid #ffc107;font-size:12px;padding:4px 10px;border-radius:20px;';
                statBadge.innerHTML = '<i class="fas fa-ban mr-1"></i>Annulé';
            } else {
                statBadge.style.cssText = 'background:#d0edf8;color:#0096c7;border:1px solid #0096c7;font-size:12px;padding:4px 10px;border-radius:20px;';
                statBadge.innerHTML = '<i class="fas fa-pause-circle mr-1"></i>Suspendue';
            }
            $('#modalReouverture').modal('show');
        }

        function confirmerReouverture() {
            var idpac  = document.getElementById('reouvrirIdPac').value;
            var motif  = document.getElementById('motifReouverture').value.trim();
            if (motif.length < 5) {
                document.getElementById('errMotifReouverture').style.display = 'block';
                return;
            }
            var btn = document.getElementById('btnConfirmerReouverture');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>En cours…';

            $.ajax({
                url:  'reouverture_pac.php',
                type: 'POST',
                data: { idpac: idpac, motif: motif },
                dataType: 'json',
                success: function(res) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-undo-alt mr-2"></i>Confirmer la réouverture';
                    $('#modalReouverture').modal('hide');
                    if (res.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Plan réouvert !',
                            html: '<p style="font-size:14px;">' + res.message + '</p>' +
                                  '<div style="background:#d4edda;border-radius:8px;padding:10px;border-left:4px solid #28a745;font-size:13px;margin-top:10px;">' +
                                  '<i class="fas fa-info-circle text-success mr-2"></i>Le statut du plan est maintenant <strong>Ouvert</strong>.' +
                                  '</div>',
                            confirmButtonColor: '#20bf6b',
                            confirmButtonText: '<i class="fas fa-check mr-1"></i>Compris',
                            timer: 7000, timerProgressBar: true
                        }).then(function() { location.reload(); });
                    } else {
                        Swal.fire({ icon:'error', title:'Erreur', text: res.message, confirmButtonColor:'#dc3545' });
                    }
                },
                error: function() {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-undo-alt mr-2"></i>Confirmer la réouverture';
                    Swal.fire({ icon:'error', title:'Erreur réseau', text:'Impossible de contacter le serveur.' });
                }
            });
        }
    </script>
    
    <!-- Inclusion des modales -->
    <?php include("modales_plan_amelioration.php"); ?>

<!-- ════ MODALE EXPLICATION CALCULS PAC ════ -->
<div class="modal fade" id="modalPacInfo" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="border-radius:12px;overflow:hidden;">
      <div class="modal-header" style="background:linear-gradient(135deg,#03224c,#1e4a8e);color:#fff;">
        <h5 class="modal-title"><i class="fas fa-calculator mr-2"></i><span id="pacInfoTitle"></span></h5>
        <button type="button" class="close" data-dismiss="modal" style="color:#fff;"><span>&times;</span></button>
      </div>
      <div class="modal-body" id="pacInfoBody" style="max-height:70vh;overflow-y:auto;font-size:13px;"></div>
      <div class="modal-footer">
        <small class="text-muted mr-auto"><i class="fas fa-database mr-1"></i>Requetes testables dans phpMyAdmin &rarr; siganac &rarr; SQL</small>
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Fermer</button>
      </div>
    </div>
  </div>
</div>
<style>
.fbox{background:#0d1117;color:#58a6ff;padding:12px 16px;border-radius:8px;font-family:'Courier New',monospace;font-size:11.5px;margin:8px 0;overflow-x:auto;border-left:4px solid #1e4a8e;}
.fbox .kw{color:#ff7b72;}.fbox .fn{color:#d2a8ff;}.fbox .cm{color:#8b949e;font-style:italic;}.fbox .vl{color:#a8ff78;}
.ex-t{width:100%;border-collapse:collapse;margin-top:8px;font-size:12px;}
.ex-t th{background:#03224c;color:#fff;padding:6px 10px;}.ex-t td{padding:6px 10px;border:1px solid #dee2e6;}
.ex-t tr:nth-child(even){background:#f8f9fa;}
.rb{background:#d4edda;border:1.5px solid #28a745;border-radius:8px;padding:10px 14px;margin-top:8px;font-size:13px;}
.wb{background:#fff3cd;border:1.5px solid #ffc107;border-radius:8px;padding:8px 12px;margin-top:6px;font-size:12px;}
</style>
<script>
var pacInfos = {
  acceptation: {
    titre: "Acceptation des PAC - Mode de calcul",
    html: "<p><strong>Un PAC est Accepte lorsque le responsable a valide le plan</strong> (champ <code>acceptation_pac = 'Oui'</code>).</p>"
      + "<div class='fbox'>"
      + "<span class='cm'>-- Total PAC</span><br>"
      + "<span class='kw'>SELECT</span> <span class='fn'>COUNT</span>(*) <span class='kw'>AS</span> total <span class='kw'>FROM</span> plan_amelioration_continu_smq;<br><br>"
      + "<span class='cm'>-- PAC Acceptes</span><br>"
      + "<span class='kw'>SELECT</span> <span class='fn'>COUNT</span>(*) <span class='kw'>FROM</span> plan_amelioration_continu_smq <span class='kw'>WHERE</span> acceptation_pac = <span class='vl'>'Oui'</span>;<br><br>"
      + "<span class='cm'>-- En Attente (NULL, vide ou 'Non')</span><br>"
      + "<span class='kw'>SELECT</span> <span class='fn'>COUNT</span>(*) <span class='kw'>FROM</span> plan_amelioration_continu_smq <span class='kw'>WHERE</span> (acceptation_pac <span class='kw'>IS NULL</span> <span class='kw'>OR</span> acceptation_pac = <span class='vl'>''</span> <span class='kw'>OR</span> acceptation_pac = <span class='vl'>'Non'</span>);<br><br>"
      + "<span class='cm'>-- Acceptes sans Preuve</span><br>"
      + "<span class='kw'>SELECT</span> <span class='fn'>COUNT</span>(*) <span class='kw'>FROM</span> plan_amelioration_continu_smq <span class='kw'>WHERE</span> acceptation_pac = <span class='vl'>'Oui'</span> <span class='kw'>AND</span> (ref_preuves_mise_en_oeuvre <span class='kw'>IS NULL</span> <span class='kw'>OR</span> ref_preuves_mise_en_oeuvre = <span class='vl'>''</span>);"
      + "</div>"
      + "<table class='ex-t'><thead><tr><th>Indicateur</th><th>Formule</th><th>Exemple</th></tr></thead>"
      + "<tr><td>PAC Acceptes</td><td>acceptation_pac = 'Oui'</td><td>675 / 682 = 99%</td></tr>"
      + "<tr><td>En Attente</td><td>NULL, vide ou 'Non'</td><td>7 / 682 = 1%</td></tr>"
      + "<tr><td>Sans Preuve</td><td>Accepte ET ref_preuves vide</td><td>281 / 675 = 41.6%</td></tr></table>"
  },
  statut: {
    titre: "Repartition par Statut - Mode de calcul",
    html: "<p>Chaque PAC a un statut. La somme de tous les statuts (y compris Suspendue et Sans statut) egale toujours le Total.</p>"
      + "<div class='fbox'><span class='cm'>-- Verification : la somme doit egaler COUNT(*)</span><br>"
      + "<span class='kw'>SELECT</span> statut, <span class='fn'>COUNT</span>(*) <span class='kw'>AS</span> nbre<br>"
      + "<span class='kw'>FROM</span> plan_amelioration_continu_smq <span class='kw'>GROUP BY</span> statut;<br><br>"
      + "<span class='cm'>-- Sans statut = NULL, vide, ou hors des 5 statuts connus</span><br>"
      + "<span class='kw'>SELECT</span> <span class='fn'>COUNT</span>(*) <span class='kw'>FROM</span> plan_amelioration_continu_smq<br>"
      + "<span class='kw'>WHERE</span> (statut <span class='kw'>IS NULL</span> <span class='kw'>OR</span> statut = <span class='vl'>''</span><br>"
      + "&nbsp;&nbsp;<span class='kw'>OR</span> statut <span class='kw'>NOT IN</span> (<span class='vl'>'Ouvert','Terminé','Clôturé','Annulé','Suspendue'</span>));</div>"
      + "<table class='ex-t'><thead><tr><th>Statut</th><th>Nbr</th><th>%</th></tr></thead>"
      + "<tr><td>Ouvert</td><td>203</td><td>29.8%</td></tr>"
      + "<tr><td>Termine</td><td>296</td><td>43.4%</td></tr>"
      + "<tr><td>Cloture</td><td>84</td><td>12.3%</td></tr>"
      + "<tr><td>Annule</td><td>67</td><td>9.8%</td></tr>"
      + "<tr><td>Suspendue</td><td>18</td><td>2.6%</td></tr>"
      + "<tr><td>Sans statut</td><td>14</td><td>2.1%</td></tr>"
      + "<tr style='background:#d4edda;font-weight:700'><td>TOTAL</td><td>682</td><td>100%</td></tr></table>"
      + "<div class='rb'><i class='fas fa-check-circle mr-1'></i>203+296+84+67+18+14 = 682 = Total PAC.</div>"
  },
  perf: {
    titre: "Indicateurs de Performance - Mode de calcul",
    html: "<div class='fbox'><span class='cm'>-- Actions Realisees = Termine + Cloture</span><br>"
      + "<span class='kw'>SELECT</span> <span class='fn'>SUM</span>(statut <span class='kw'>IN</span> (<span class='vl'>'Terminé','Clôturé'</span>)) <span class='kw'>AS</span> realisees,<br>"
      + "&nbsp;&nbsp;<span class='fn'>SUM</span>(statut = <span class='vl'>'Clôturé'</span>) <span class='kw'>AS</span> cloturees,<br>"
      + "&nbsp;&nbsp;<span class='fn'>COUNT</span>(*) <span class='kw'>AS</span> total<br>"
      + "<span class='kw'>FROM</span> plan_amelioration_continu_smq;</div>"
      + "<table class='ex-t'><thead><tr><th>Indicateur</th><th>Formule</th><th>Exemple</th></tr></thead>"
      + "<tr><td>Actions Realisees</td><td>Termine + Cloture</td><td>296+84 = <strong>380</strong></td></tr>"
      + "<tr><td>Taux de Realisation</td><td>380 / 682 x 100</td><td><strong>55.7%</strong></td></tr>"
      + "<tr><td>Actions Cloturees</td><td>Cloture uniquement</td><td><strong>84</strong></td></tr>"
      + "<tr><td>Taux de Cloture</td><td>84 / 380 x 100</td><td><strong>22.1%</strong></td></tr></table>"
      + "<div class='wb'><i class='fas fa-lightbulb mr-1'></i>Termine = action faite mais pas validee. Cloture = validee et archivee.</div>"
  },
  nature: {
    titre: "Autres Metriques par Nature - Mode de calcul",
    html: "<div class='fbox'><span class='kw'>SELECT</span> nature_constat, <span class='fn'>COUNT</span>(*) <span class='kw'>AS</span> nbre<br>"
      + "<span class='kw'>FROM</span> plan_amelioration_continu_smq <span class='kw'>GROUP BY</span> nature_constat <span class='kw'>ORDER BY</span> nbre <span class='kw'>DESC</span>;</div>"
      + "<table class='ex-t'><thead><tr><th>Code</th><th>Libelle</th><th>Nbr</th><th>%</th></tr></thead>"
      + "<tr><td>NC</td><td>Non-Conformite</td><td>81</td><td>11.9%</td></tr>"
      + "<tr><td>PA</td><td>Action Preventive</td><td>116</td><td>17%</td></tr>"
      + "<tr><td>PS</td><td>Action Corrective</td><td>95</td><td>13.9%</td></tr>"
      + "<tr><td>SA</td><td>Suggestion Amelioration</td><td>1</td><td>0.1%</td></tr>"
      + "<tr><td>AA</td><td>Action Amelioration</td><td>389</td><td>57%</td></tr></table>"
  }
};

function showPacInfo(key){
  var info = pacInfos[key];
  if(!info) return;
  document.getElementById('pacInfoTitle').textContent = info.titre;
  document.getElementById('pacInfoBody').innerHTML = info.html;
  $('#modalPacInfo').modal('show');
}

// Filtre Ref du constat : extrait les nombres ex "AI1712, SA1710" -> [1712,1710]
function applyRefFilter() {
  var val = document.getElementById('inputRefConstat').value.trim();
  if (!val) { clearRefFilter(); return; }
  var nums = val.match(/\d+/g) || [];
  if (nums.length === 0) {
    Swal.fire({icon:'warning',title:'Ref invalide',text:'Saisir une reference ex: AI1712 ou 1712',timer:2000,showConfirmButton:false});
    return;
  }
  document.getElementById('hIdpac').value = nums.join(',');
  document.getElementById('filterForm').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));
}

function clearRefFilter() {
  document.getElementById('inputRefConstat').value = '';
  document.getElementById('hIdpac').value = '';
  document.getElementById('filterForm').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));
}
</script>