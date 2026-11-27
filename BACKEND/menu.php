<?php
// Décommenter session_start() si nécessaire
//session_start();
$current_page = basename($_SERVER['PHP_SELF']);

// Connexion à la base de données pour vérifier les notifications
require_once("../param_connexion_bdd/connexiondb.php");

// Récupération des informations de session
$userProfile = isset($_SESSION['profil']) ? trim($_SESSION['profil']) : '';
$codeserv    = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat       = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$codedirec   = isset($_SESSION['codedirec']) ? $_SESSION['codedirec'] : '';

// Définition des niveaux d'accès
$isAdmin      = ($userProfile === 'Administrateur' || $codeserv == 8);
$isLcaAdmin   = ($isAdmin || $codedirec == 10); // Admin LCA = Admin + Direction Affaires Juridiques (codedirec 10)
$isConsultant = ($userProfile === 'Consultant');
$isPowerUser  = ($userProfile === 'Utilisateur_Power');

// Initialiser le compteur de notifications
$notification_count = 0;
$notification_badge = '';

try {
    // Date du jour au format jj-mm-aaaa
    $today = date('d-m-Y');
    
    // Construction de la requête selon le profil
    if ($isAdmin) {
        // Admin : voit toutes les notifications (aucune restriction)
        $sql = "SELECT COUNT(*) as count FROM `plan_amelioration_continu_smq` pac
                LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                WHERE pac.statut != 'Clôturé' 
                AND (
                    (UPPER(pac.acceptation_pac) = 'OUI' AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_today)
                    OR (UPPER(pac.ref_preuves_mise_en_oeuvre) = 'OUI' AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_today)
                )";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['date_today' => $today]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $notification_count = $result['count'];
        
    } elseif ($isConsultant) {
        // Consultant : voit les PAC des processus de sa direction (codedirec)
        $sql = "SELECT COUNT(*) as count FROM `plan_amelioration_continu_smq` pac
                LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
                LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
                WHERE pac.statut != 'Clôturé' 
                AND d.codedirec = :codedirec
                AND (
                    (UPPER(pac.acceptation_pac) = 'OUI' AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_today)
                    OR (UPPER(pac.ref_preuves_mise_en_oeuvre) = 'OUI' AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_today)
                )";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'codedirec' => $codedirec,
            'date_today' => $today
        ]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $notification_count = $result['count'];
        
    } elseif ($isPowerUser) {
        // Utilisateur_Power : voit les PAC de son service (codeserv)
        $sql = "SELECT COUNT(*) as count FROM `plan_amelioration_continu_smq` pac
                LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
                WHERE pac.statut != 'Clôturé' 
                AND ps.codeserv = :codeserv
                AND (
                    (UPPER(pac.acceptation_pac) = 'OUI' AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_today)
                    OR (UPPER(pac.ref_preuves_mise_en_oeuvre) = 'OUI' AND SUBSTRING_INDEX(pac.datesaizi, ' ', 1) = :date_today)
                )";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'codeserv' => $codeserv,
            'date_today' => $today
        ]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $notification_count = $result['count'];
        
    } else {
        // Profil non reconnu : aucun accès (pas de notification)
        $notification_count = 0;
    }
    
    // Créer le badge de notification si nécessaire
    if ($notification_count > 0) {
        $notification_badge = '<span class="notification-badge">' . $notification_count . '</span>';
    }
    
} catch (Exception $e) {
    // En cas d'erreur, on continue sans notification
    $notification_count = 0;
    $notification_badge = '';
    error_log("Erreur notifications menu: " . $e->getMessage());
}

// ══════════════════════════════════════════════════════════════════════
// COMPTEURS ADMIN : Actions Mises en Oeuvre + Evaluation Efficacite
// (affiches en badge dans le sous-menu PAC, admin uniquement)
// ══════════════════════════════════════════════════════════════════════
$meo_count      = 0;   // Actions mises en oeuvre en attente de suivi
$eval_count     = 0;   // PAC en attente d'evaluation d'efficacite
$meo_badge      = '';
$eval_badge     = '';
if ($isAdmin) {
    try {
        // 1) Actions mises en oeuvre : preuve saisie + preuve serveur, pas Terminee/Cloturee
        $meoSql = "SELECT COUNT(*) FROM `plan_amelioration_continu_smq` pac
                   WHERE pac.acceptation_pac = 'Oui'
                   AND pac.ref_preuves_mise_en_oeuvre IS NOT NULL AND pac.ref_preuves_mise_en_oeuvre != ''
                   AND pac.ref_preuve_dispo_server   IS NOT NULL AND pac.ref_preuve_dispo_server   != ''
                   AND (pac.statut IS NULL OR pac.statut NOT IN ('Terminé','Clôturé','Annulé','Suspendue'))";
        $meo_count = (int)$pdo->query($meoSql)->fetchColumn();
        if ($meo_count > 0) {
            $meo_badge = '<span class="notification-badge" style="background:#28a745;">' . $meo_count . '</span>';
        }

        // 2) Evaluation efficacite : action_efficace + nouveaux_risques renseignes,
        //    date_verification_efficacite vide/0000-00-00/NULL, statut = Terminé
        $evalSql = "SELECT COUNT(*) FROM `plan_amelioration_continu_smq` pac
                    WHERE pac.action_efficace IS NOT NULL AND pac.action_efficace != ''
                    AND pac.nouveaux_risques_opportunites IS NOT NULL AND pac.nouveaux_risques_opportunites != ''
                    AND (pac.date_verification_efficacite IS NULL
                         OR pac.date_verification_efficacite = '0000-00-00'
                         OR pac.date_verification_efficacite = '')
                    AND pac.statut = 'Terminé'";
        $eval_count = (int)$pdo->query($evalSql)->fetchColumn();
        if ($eval_count > 0) {
            $eval_badge = '<span class="notification-badge" style="background:#6f42c1;">' . $eval_count . '</span>';
        }
    } catch (Exception $e) {
        error_log("Erreur compteurs admin PAC: " . $e->getMessage());
    }
}
// Badge cumulé pour l'entête PAC (somme des alertes admin)
$pac_admin_total = $meo_count + $eval_count;
$pac_admin_badge = ($pac_admin_total > 0)
    ? '<span class="notification-badge" style="background:#dc3545;">' . $pac_admin_total . '</span>'
    : '';

// ══════════════════════════════════════════════════════════════════════
// COMPTEUR TOUS USERS : PAC acceptés en attente de mise en oeuvre
// Critères : acceptation_pac='Oui' ET date_mise_en_oeuvre vide/0000-00-00/NULL
// Filtré selon le profil.
// ══════════════════════════════════════════════════════════════════════
$sansmeo_count = 0;
$sansmeo_badge = '';
try {
    $smSql = "SELECT COUNT(*) FROM `plan_amelioration_continu_smq` pac
              LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
              LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
              LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
              WHERE pac.acceptation_pac = 'Oui'
              AND (pac.date_mise_en_oeuvre IS NULL
                   OR pac.date_mise_en_oeuvre = '0000-00-00'
                   OR pac.date_mise_en_oeuvre = '')
              AND (pac.statut IS NULL OR pac.statut NOT IN ('Annulé','Suspendue'))";
    $smParams = [];
    if ($isConsultant)   { $smSql .= " AND d.codedirec = ?"; $smParams[] = $codedirec; }
    elseif ($isPowerUser){ $smSql .= " AND ps.codeserv = ?"; $smParams[] = $codeserv; }
    elseif (!$isAdmin)   { $smSql .= " AND 1=0"; }
    $smStmt = $pdo->prepare($smSql);
    $smStmt->execute($smParams);
    $sansmeo_count = (int)$smStmt->fetchColumn();
    if ($sansmeo_count > 0) {
        $sansmeo_badge = '<span class="notification-badge" style="background:#fd7e14;">' . $sansmeo_count . '</span>';
    }
} catch (Exception $e) {
    error_log("Erreur compteur sans MEO: " . $e->getMessage());
}

// ══════════════════════════════════════════════════════════════════════
// COMPTEUR VALIDATION DJ : évaluations Conformes/Applicables en attente
// de validation (statut != 'Clôturée'). Visible par Admin/codeserv=8/DAJ(codedirec=10).
// ══════════════════════════════════════════════════════════════════════
$lca_valid_count = 0;
$lca_valid_badge = '';
$isDJ_menu = ($isAdmin || (isset($_SESSION['codedirec']) && $_SESSION['codedirec']==10));
if ($isDJ_menu) {
    try {
        $lvSql = "SELECT COUNT(*) FROM lca_evaluation
                  WHERE evaluation='Conforme' AND applicabilite='Applicable'
                  AND (statut IS NULL OR statut != 'Clôturée')";
        $lca_valid_count = (int)$pdo->query($lvSql)->fetchColumn();
        if ($lca_valid_count > 0) {
            $lca_valid_badge = '<span class="notification-badge" style="background:#9b59b6;">' . $lca_valid_count . '</span>';
        }
    } catch (Exception $e) {
        error_log("Erreur compteur validation DJ: " . $e->getMessage());
    }
}

// ══════════════════════════════════════════════════════════════════════
// COMPTEURS MODULE RISQUES ET OPPORTUNITES
//  - actions en attente de validation (cellule qualite : Admin / codeserv 8)
//  - notifications non lues de l'utilisateur connecte
// ══════════════════════════════════════════════════════════════════════
$ro_attente_count = 0; $ro_attente_badge = '';
$ro_notif_count   = 0; $ro_notif_badge   = '';
try {
    if ($isAdmin) {
        $ro_attente_count = (int)$pdo->query(
            "SELECT COUNT(*) FROM ro_action_smq WHERE statut_validation='En attente'")->fetchColumn();
        if ($ro_attente_count > 0) {
            $ro_attente_badge = '<span class="notification-badge" style="background:#ff9800;">' . $ro_attente_count . '</span>';
        }
    }
    if ($numat !== '') {
        $stmtNotif = $pdo->prepare("SELECT COUNT(*) FROM notification_ro_smq WHERE numat_destinataire = ? AND lu = 0");
        $stmtNotif->execute([(int)$numat]);
        $ro_notif_count = (int)$stmtNotif->fetchColumn();
        if ($ro_notif_count > 0) {
            $ro_notif_badge = '<span class="notification-badge" style="background:#dc3545;">' . $ro_notif_count . '</span>';
        }
    }
} catch (Exception $e) {
    error_log("Erreur compteur RO: " . $e->getMessage());
}

// ══════════════════════════════════════════════════════════════════════
// COMPTEURS MODULE TABLEAUX DE BORD (analyses de contre-performance)
//  - analyses en attente de validation (cellule qualite : Admin / codeserv 8)
//  - notifications non lues (rejet) de l'utilisateur connecte
// ══════════════════════════════════════════════════════════════════════
$tdb_attente_count = 0; $tdb_attente_badge = '';
$tdb_notif_count   = 0; $tdb_notif_badge   = '';
try {
    if ($isAdmin) {
        $tdb_attente_count = (int)$pdo->query(
            "SELECT COUNT(*) FROM tdb_analyse_smq WHERE statut_validation='En attente'")->fetchColumn();
        if ($tdb_attente_count > 0) {
            $tdb_attente_badge = '<span class="notification-badge" style="background:#ff9800;">' . $tdb_attente_count . '</span>';
        }
    }
    if ($numat !== '') {
        $stmtTn = $pdo->prepare("SELECT COUNT(*) FROM tdb_notification_smq WHERE numat_destinataire = ? AND lu = 0");
        $stmtTn->execute([(int)$numat]);
        $tdb_notif_count = (int)$stmtTn->fetchColumn();
        if ($tdb_notif_count > 0) {
            $tdb_notif_badge = '<span class="notification-badge" style="background:#dc3545;">' . $tdb_notif_count . '</span>';
        }
    }
} catch (Exception $e) {
    error_log("Erreur compteur TDB: " . $e->getMessage());
}
$tdb_menu_total = $tdb_attente_count + $tdb_notif_count;
$tdb_menu_badge = ($tdb_menu_total > 0)
    ? '<span class="notification-badge" style="background:#dc3545;">' . $tdb_menu_total . '</span>'
    : '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QLOG</title>
    <link rel="icon" href="images/faviconLOGOANAC.ico">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            font-family: 'Candara', sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f4f4f4;
        }
        .nav-list {
            list-style-type: none;
            padding: 0;
            margin: 0;
            background-color: #03224c;
        }
        .nav-list li {
            position: relative;
        }
        .nav-list li a {
            display: block;
            padding: 10px 15px;
            color: white;
            text-decoration: none;
            font-weight: bold;
            position: relative;
        }
        .nav-list li a:hover {
            background-color: #021a3d;
        }
        .nav-list li.active > a {
            background-color: #4CAF50;
            color: black;
        }
        .nav-list .submenu {
            display: none;
            list-style-type: none;
            padding-left: 20px;
            background-color: #021a3d;
        }
        .nav-list .submenu li a {
            color: white;
            padding: 8px 15px;
        }
        .nav-list .submenu li.active > a {
            color: black;
            background-color: #4CAF50;
        }
        .nav-list .arrow {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
        }
        .nav-list li.active > .submenu {
            display: block;
        }
        
        /* Styles pour les notifications */
        .notification-badge {
            position: absolute;
            top: 5px;
            right: 10px;
            background-color: #ff4757;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            animation: pulse 2s infinite;
            box-shadow: 0 0 5px rgba(255, 71, 87, 0.8);
        }
        
        /* Animation pour le badge */
        @keyframes pulse {
            0% {
                box-shadow: 0 0 0 0 rgba(255, 71, 87, 0.7);
            }
            70% {
                box-shadow: 0 0 0 10px rgba(255, 71, 87, 0);
            }
            100% {
                box-shadow: 0 0 0 0 rgba(255, 71, 87, 0);
            }
        }
        
        /* Icone avec notification */
        .has-notification .menu-icon {
            position: relative;
            color: #ffdd59; /* Couleur dorée pour indiquer une notification */
        }
        
        /* Style spécifique pour l'item avec notification */
        .notification-item {
            position: relative;
        }
        
        /* Ajustement pour le texte avec badge */
        .notification-item .menu-text {
            padding-right: 25px;
        }
    </style>
</head>
<body>
    <ul class="nav-list">
        <!-- Tableau de Bord -->
        <li class="<?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>">
            <a href="dashboard.php">
                <i class="menu-icon fas fa-tachometer-alt"></i>
                <span class="menu-text">Tableau de Bord</span>
            </a>
        </li>
        
        <?php if ($isAdmin): ?>
        
        <!-- Données Structures -->
        <li class="<?php echo (in_array($current_page, ['processus.php', 'domaines.php', 'direction.php','entites_services.php','fonction.php','Nature_document.php'])) ? 'active' : ''; ?>">
            <a href="#" class="dropdown-toggle">
                <i class="menu-icon fas fa-sitemap"></i>
                <span class="menu-text">Données Structures</span>
                <b class="arrow fas fa-angle-down"></b>
            </a>
            <ul class="submenu">
                <li class="<?php echo ($current_page == 'processus.php') ? 'active' : ''; ?>">
                    <a href="processus.php">
                        <i class="menu-icon fas fa-project-diagram"></i>
                        <b>Processus</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'domaines.php') ? 'active' : ''; ?>">
                    <a href="domaines.php">
                        <i class="menu-icon fas fa-layer-group"></i>
                        <b>Domaines</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'direction.php') ? 'active' : ''; ?>">
                    <a href="direction.php">
                        <i class="menu-icon fas fa-user-tie"></i>
                        <b>Direction</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'entites_services.php') ? 'active' : ''; ?>">
                    <a href="entites_services.php">
                        <i class="menu-icon fas fa-building"></i>
                        <b>Entités / Services</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'fonction.php') ? 'active' : ''; ?>">
                    <a href="fonction.php">
                        <i class="menu-icon fas fa-id-badge"></i>
                        <b>Fonctions Auditeurs</b>
                    </a>
                </li>
            </ul>
        </li>
        <?php endif; ?>
        
        <?php 
        // Vérifier si l'utilisateur a accès au menu Gestion Audits
        $has_audit_access = false;
        if (isset($_SESSION['profil'])) {
            if (strcasecmp(trim($_SESSION['profil']), 'Administrateur') === 0 || 
                $_SESSION['codeserv'] == 8 || 
                (isset($_SESSION['is_responsable_audit']) && $_SESSION['is_responsable_audit'] === true)) {
                $has_audit_access = true;
            }
        }
        ?>
        
        <?php if ($has_audit_access): ?>
        <!-- Suivi des audits -->
        <li class="<?php echo (in_array($current_page, ['exigence_norme_iso.php','planning_audits.php', 'plan_audits.php', 'auditeur.php', 'fiche_notification.php', 'dashboard_fiche_synthese_audit.php', 'programme_audits.php','fiche_synthese_audit.php','rapport_audit.php'])) ? 'active' : ''; ?>">
            <a href="#" class="dropdown-toggle">
                <i class="menu-icon fas fa-list"></i>
                <span title="Suivi des audits et des actions correctives" class="menu-text">
                    <b>Gestion Audits</b>
                </span>
                <b class="arrow fa fa-angle-down"></b>
            </a>
            <ul class="submenu">
                <?php if ($isAdmin): ?>
                <li class="<?php echo ($current_page == 'exigence_norme_iso.php') ? 'active' : ''; ?>">
                    <a href="exigence_norme_iso.php">
                        <i class="menu-icon fas fa-book"></i>
                        <b>Exigences ISO 9001</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'auditeur.php') ? 'active' : ''; ?>">
                    <a href="auditeur.php">
                        <i class="menu-icon fas fa-user-tie"></i>
                        <b>Auditeurs</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'programme_audits.php') ? 'active' : ''; ?>">
                    <a href="programme_audits.php">
                        <i class="menu-icon fas fa-calendar-alt"></i>
                        <b>Programme Audits</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'planning_audits.php') ? 'active' : ''; ?>">
                    <a href="planning_audits.php">
                        <i class="menu-icon fas fa-calendar-check"></i>
                        <b>Planning d'audits</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'fiche_notification.php') ? 'active' : ''; ?>">
                    <a href="fiche_notification.php">
                        <i class="menu-icon fas fa-file-alt"></i>
                        <b>Fiche Notification</b>
                    </a>
                </li>
                <?php endif; ?>
                <li class="<?php echo ($current_page == 'plan_audits.php') ? 'active' : ''; ?>">
                    <a href="plan_audits.php">
                        <i class="menu-icon fas fa-file-signature"></i>
                        <b>Plan d'audits</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'fiche_synthese_audit.php') ? 'active' : ''; ?>">
                    <a href="fiche_synthese_audit.php">
                        <i class="menu-icon fas fa-file-alt"></i>
                        <b>Fiche Synthèse Audit</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'rapport_audit.php') ? 'active' : ''; ?>">
                    <a href="rapport_audit.php">
                        <i class="menu-icon fas fa-file-alt"></i>
                        <b>Rapport Audit</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'dashboard_fiche_synthese_audit.php') ? 'active' : ''; ?>">
                    <a href="dashboard_fiche_synthese_audit.php">
                        <i class="menu-icon fas fa-chart-bar"></i>
                        <b>Analyse Business Intelligence</b>
                    </a>
                </li>
            </ul>
        </li>
        <?php endif; ?>

        <!-- ═══ PLANNING DES ACTIVITES DU SMQ (visible par tous) ═══ -->
        <li class="<?php echo (in_array($current_page, ['planning_activites_smq.php','activite_smq.php','cron_alerte_planning_smq.php'])) ? 'active' : ''; ?>">
            <a href="#" class="dropdown-toggle">
                <i class="menu-icon fas fa-calendar-alt"></i>
                <span title="Agenda générique et suivi des activités qualité" class="menu-text">Planning Activités SMQ</span>
                <b class="arrow fas fa-angle-down"></b>
            </a>
            <ul class="submenu">
                <?php if ($isAdmin): ?>
                <li class="<?php echo ($current_page == 'activite_smq.php') ? 'active' : ''; ?>">
                    <a href="activite_smq.php">
                        <i class="menu-icon fas fa-tags"></i>
                        <b>Activités (référentiel)</b>
                    </a>
                </li>
                <li class="<?php echo (($current_page=='planning_activites_smq.php' && (!isset($_GET['vue']) || $_GET['vue']=='planif')) ? 'active' : ''); ?>">
                    <a href="planning_activites_smq.php?vue=planif">
                        <i class="menu-icon fas fa-calendar-plus"></i>
                        <b>Planification</b>
                    </a>
                </li>
                <?php endif; ?>
                <li class="<?php echo (($current_page=='planning_activites_smq.php' && isset($_GET['vue']) && $_GET['vue']=='agenda') ? 'active' : ''); ?>">
                    <a href="planning_activites_smq.php?vue=agenda">
                        <i class="menu-icon fas fa-calendar-check"></i>
                        <b>Mon agenda / Suivi</b>
                    </a>
                </li>
                <li class="<?php echo (($current_page=='planning_activites_smq.php' && isset($_GET['vue']) && $_GET['vue']=='bi') ? 'active' : ''); ?>">
                    <a href="planning_activites_smq.php?vue=bi">
                        <i class="menu-icon fas fa-chart-bar"></i>
                        <b>Analyse BI</b>
                    </a>
                </li>
                <?php if ($isAdmin): ?>
                <li class="<?php echo ($current_page == 'cron_alerte_planning_smq.php') ? 'active' : ''; ?>"
                    style="border-left:3px solid #e67e22;">
                    <a href="cron_alerte_planning_smq.php?mode=gestion">
                        <i class="menu-icon fas fa-bell" style="color:#e67e22;"></i>
                        <b style="color:#e67e22;">Gestion CRON Alertes</b>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>

        <!-- Suivi documentaire -->
        <li class="<?php echo (in_array($current_page, ['organisme.php', 'Nature_document.php',   'maitrise_liste_document.php', 'dashboard_maitrise_liste_document.php', 'Responsable_Evenement.php'])) ? 'active' : ''; ?>">
            <a href="#" class="dropdown-toggle">
                <i class="menu-icon fas fa-certificate"></i>
                <span title="Suivi de la maîtrise documentaire" class="menu-text">Suivi documentaire</span>
                <b class="arrow fas fa-angle-down"></b>
            </a>
            <ul class="submenu">
                <?php if ($isAdmin): ?>
                    <li class="<?php echo ($current_page == 'Nature_document.php') ? 'active' : ''; ?>">
                        <a href="Nature_document.php">
                            <i class="menu-icon fas fa-file-word"></i>
                            <b>Nature Document</b>
                        </a>
                    </li>
                <?php endif; ?>
                <li class="<?php echo ($current_page == 'maitrise_liste_document.php') ? 'active' : ''; ?>">
                    <a href="maitrise_liste_document.php">
                        <i class="menu-icon fas fa-list-ul"></i>
                        <b>Liste Documents</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'dashboard_maitrise_liste_document.php') ? 'active' : ''; ?>">
                    <a href="dashboard_maitrise_liste_document.php">
                        <i class="menu-icon fas fa-chart-pie"></i>
                        <b>Analyse Business Intelligence</b>
                    </a>
                </li>
            </ul>
        </li>

        <!-- Suivi plan amelioration continue -->
        <li class="<?php echo (in_array($current_page, ['responsable_action.php', 'plan_amelioration_smq.php','origine_source.php', 'dashboard_amelioration.php','dashboard_plan_amelioration.php','suivi_journalier_pac_smq.php','suivi_evaluation_efficacite.php'])) ? 'active' : ''; ?>">
            <a href="#" class="dropdown-toggle">
                <i class="menu-icon fas fa-clipboard-check"></i>
                <span title="Suivi du plan d'amélioration continue" class="menu-text">PAC</span>
                <?php
                // Badge entête : cumul de toutes les alertes visibles par le profil
                $entete_total = $sansmeo_count;                       // tous users
                if ($isAdmin) { $entete_total += $meo_count + $eval_count; }  // + alertes admin
                if ($entete_total > 0) {
                    echo '<span class="notification-badge" style="background:#dc3545;">' . $entete_total . '</span>';
                } else {
                    echo $notification_badge;
                }
                ?>
                <b class="arrow fas fa-angle-down"></b>
            </a>
            <ul class="submenu">
                <?php if ($isAdmin): ?>
                    <li class="<?php echo ($current_page == 'origine_source.php') ? 'active' : ''; ?>">
                        <a href="origine_source.php">
                            <i class="menu-icon fas fa-stream"></i>
                            <b>Source Actions</b>
                        </a>
                    </li>
                    <li class="<?php echo ($current_page == 'responsable_action.php') ? 'active' : ''; ?>">
                        <a href="responsable_action.php">
                            <i class="menu-icon fas fa-user-check"></i>
                            <b>Responsable Actions</b>
                        </a>
                    </li>
                <?php endif; ?>

                <!-- Plan Amélioration SMQ avec notification -->
               <li class="<?php echo ($current_page == 'plan_amelioration_smq.php') ? 'active' : ''; ?> notification-item">
                    <a href="plan_amelioration_smq.php">
                        <i class="menu-icon fas fa-tools"></i>
                         <b>Plan Amélioration SMQ</b>
                        <?php
                        // Priorite aux alertes admin (mise en oeuvre + eval), sinon notif quotidienne
                        if ($isAdmin && $pac_admin_total > 0) {
                            echo $pac_admin_badge;
                        } else {
                            echo $notification_badge;
                        }
                        ?>
                    </a>
                </li>

                <?php if ($isAdmin && $meo_count > 0): ?>
                <!-- Actions Mises en Oeuvre (Admin - push) -->
                <li class="<?php echo ($current_page == 'plan_amelioration_smq.php') ? '' : ''; ?>">
                    <a href="plan_amelioration_smq.php?open=meo">
                        <i class="menu-icon fas fa-rocket" style="color:#28a745;"></i>
                        <b>Actions à suivre</b>
                        <?php echo $meo_badge; ?>
                    </a>
                </li>
                <?php endif; ?>

                <?php if ($isAdmin && $eval_count > 0): ?>
                <!-- Evaluation Efficacite (Admin - push) -->
                <li>
                    <a href="plan_amelioration_smq.php?open=eval">
                        <i class="menu-icon fas fa-clipboard-check" style="color:#6f42c1;"></i>
                        <b>Efficacité à évaluer</b>
                        <?php echo $eval_badge; ?>
                    </a>
                </li>
                <?php endif; ?>

                <?php if ($sansmeo_count > 0): ?>
                <!-- PAC acceptés à mettre en oeuvre (TOUS USERS - push) -->
                <li>
                    <a href="plan_amelioration_smq.php?open=sansmeo">
                        <i class="menu-icon fas fa-hourglass-start" style="color:#fd7e14;"></i>
                        <b>À mettre en oeuvre</b>
                        <?php echo $sansmeo_badge; ?>
                    </a>
                </li>
                <?php endif; ?>

                <!-- suivi_journalier_pac_smq.php -->
                 <li class="<?php echo ($current_page == 'suivi_journalier_pac_smq.php') ? 'active' : ''; ?> ">
                    <a href="suivi_journalier_pac_smq.php">
                     <i class="menu-icon fas fa-calendar-check"></i>
                         <b>Suivi Journalier du PAC</b>
                    </a>
                </li>

                <!-- suivi_evaluation_efficacite.php -->
                 <li class="<?php echo ($current_page == 'suivi_evaluation_efficacite.php') ? 'active' : ''; ?>">
                    <a href="suivi_evaluation_efficacite.php">
                        <i class="menu-icon fas fa-clipboard-check"></i>
                        <b>Verification d’efficacité</b>
                    </a>
                </li>

                <li class="<?php echo ($current_page == 'dashboard_plan_amelioration.php') ? 'active' : ''; ?>">
                    <a href="dashboard_plan_amelioration.php">
                        <i class="menu-icon fas fa-chart-bar"></i>
                        <b> Analyse Business Intelligence</b>
                    </a>
                </li>
            </ul>
        </li>

        <!-- LCA - Legal Conformity Assessment -->
        <li class="<?php echo (in_array($current_page, ['lca_types.php','lca_textes.php','lca_evaluation.php','lca_dashboard.php','lca_validation_dj.php'])) ? 'active' : ''; ?>">
            <a href="#" class="dropdown-toggle">
                <i class="menu-icon fas fa-balance-scale"></i>
                <span title="Evaluation de la Conformite Reglementaire" class="menu-text">LCA - Conformite</span>
                <b class="arrow fas fa-angle-down"></b>
            </a>
            <ul class="submenu">
                <?php if ($isLcaAdmin): ?>
                <li class="<?php echo ($current_page == 'lca_types.php') ? 'active' : ''; ?>">
                    <a href="lca_types.php">
                        <i class="menu-icon fas fa-tags"></i>
                        <b>Types de Textes</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'lca_textes.php') ? 'active' : ''; ?>">
                    <a href="lca_textes.php">
                        <i class="menu-icon fas fa-file-alt"></i>
                        <b>Liste des Textes</b>
                    </a>
                </li>
                <?php endif; ?>
                <li class="<?php echo ($current_page == 'lca_evaluation.php') ? 'active' : ''; ?>">
                    <a href="lca_evaluation.php">
                        <i class="menu-icon fas fa-clipboard-check"></i>
                        <b>Evaluation Conformite</b>
                    </a>
                </li>
                <li class="<?php echo ($current_page == 'lca_dashboard.php') ? 'active' : ''; ?>">
                    <a href="lca_dashboard.php">
                        <i class="menu-icon fas fa-chart-bar"></i>
                        <b>Analyse Business Intelligence</b>
                    </a>
                </li>
                <?php if ($isAdmin || (isset($_SESSION['codedirec']) && $_SESSION['codedirec']==10)): ?>
                <li class="<?php echo ($current_page == 'lca_validation_dj.php') ? 'active' : ''; ?>"
                    style="border-left:3px solid #9b59b6;">
                    <a href="lca_validation_dj.php">
                        <i class="menu-icon fas fa-gavel" style="color:#9b59b6;"></i>
                        <b style="color:#9b59b6;">Validation DJ</b>
                        <?php echo $lca_valid_badge; ?>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>

        <!-- Gestion des risques et opportunités -->
        <li class="<?php echo (in_array($current_page, ['risques_opportunites.php'])) ? 'active' : ''; ?>">
            <a href="#" class="dropdown-toggle">
                <i class="menu-icon fas fa-exclamation-triangle" style="color:#ff9800;"></i>
                <span title="Gestion des risques et opportunités" class="menu-text">Risques &amp; Opportunités</span>
                <?php echo $ro_attente_badge; ?><?php echo $ro_notif_badge; ?>
                <b class="arrow fas fa-angle-down"></b>
            </a>
            <ul class="submenu">
                <li class="<?php echo ($current_page == 'risques_opportunites.php') ? 'active' : ''; ?>">
                    <a href="risques_opportunites.php">
                        <i class="menu-icon fas fa-clipboard-check"></i>
                        <b>Registre des risques</b>
                        <?php echo $ro_attente_badge; ?><?php echo $ro_notif_badge; ?>
                    </a>
                </li>
            </ul>
        </li>

        <!-- Tableaux de bord de processus -->
        <li class="<?php echo (in_array($current_page, ['tableaux_bord_processus.php'])) ? 'active' : ''; ?>">
            <a href="#" class="dropdown-toggle">
                <i class="menu-icon fas fa-gauge-high" style="color:#1abc9c;"></i>
                <span title="Tableaux de bord de processus" class="menu-text">Tableaux de bord</span>
                <?php echo $tdb_menu_badge; ?>
                <b class="arrow fas fa-angle-down"></b>
            </a>
            <ul class="submenu">
                <li class="<?php echo ($current_page == 'tableaux_bord_processus.php') ? 'active' : ''; ?>">
                    <a href="tableaux_bord_processus.php">
                        <i class="menu-icon fas fa-chart-line"></i>
                        <b>Tableaux de bord de processus</b>
                        <?php echo $isAdmin ? $tdb_attente_badge : $tdb_notif_badge; ?>
                    </a>
                </li>
                <?php if ($isAdmin): ?>
                <li class="<?php echo ($current_page == 'tableau_bord_global.php') ? 'active' : ''; ?>">
                    <a href="tableau_bord_global.php">
                        <i class="menu-icon fas fa-ranking-star"></i>
                        <b>Performances globales</b>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>

        <!-- Suivi Réclamations -->
        <li class="<?php echo (in_array($current_page, ['gestion_reclamations.php', 'formulaire_reclamation_rempli_anac.php', 'dashboard_reclamation_client.php'])) ? 'active' : ''; ?>">
            <a href="#" class="dropdown-toggle">
                <i class="menu-icon fas fa-users"></i>
                <span title="Suivi des réclamations clients" class="menu-text">Suivi Réclamations</span>
                <b class="arrow fas fa-angle-down"></b>
            </a>
            <ul class="submenu">
                <?php if ($isAdmin): ?>
                    <li class="<?php echo ($current_page == 'formulaire_reclamation.php') ? 'active' : ''; ?>">
                        <a href="formulaire_reclamation.php">
                            <i class="menu-icon fas fa-file-alt"></i>
                            <b>Fiche Réclamations Externes</b>
                        </a>
                    </li>
                    <li class="<?php echo ($current_page == 'gestion_reclamations.php') ? 'active' : ''; ?>">
                        <a href="gestion_reclamations.php">
                            <i class="menu-icon fas fa-tasks"></i>
                            <b>Gestion Réclamations</b>
                        </a>
                    </li>
                <?php endif; ?>
                <li class="<?php echo ($current_page == 'formulaire_reclamation_rempli_anac.php') ? 'active' : ''; ?>">
                    <a href="formulaire_reclamation_rempli_anac.php">
                        <i class="menu-icon fas fa-file-signature"></i>
                        <b>Fiche Réclamations Internes</b>
                    </a>
                </li>
                  <?php if ($isAdmin): ?>
                <li class="<?php echo ($current_page == 'dashboard_reclamation_client.php') ? 'active' : ''; ?>">
                    <a href="dashboard_reclamation_client.php">
                        <i class="menu-icon fas fa-chart-line"></i>
                        <b>Analyse Business Intelligence</b>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>

        <?php if ($isAdmin): ?>
        <!-- Gestion des utilisateurs -->
        <li class="<?php echo ($current_page == 'utilisateur.php') ? 'active' : ''; ?>">
            <a href="utilisateur.php">
                <i class="menu-icon fas fa-users-cog"></i>
                <span class="menu-text">Gestion des utilisateurs</span>
            </a>
        </li>
        <?php endif; ?>

        <!-- Se Déconnecter -->
        <li>
            <a href="../index.php">
                <i class="menu-icon fas fa-sign-out-alt"></i>
                <span class="menu-text">Se Déconnecter</span>
            </a>
        </li>
    </ul>

    <script>
        // Gestion des sous-menus
        document.querySelectorAll('.dropdown-toggle').forEach(function(toggle) {
            toggle.addEventListener('click', function(e) {
                e.preventDefault();
                const parentLi = this.parentElement;
                const submenu = this.nextElementSibling;
                
                // Fermer tous les autres sous-menus
                document.querySelectorAll('.nav-list .submenu').forEach(function(sub) {
                    if (sub !== submenu) {
                        sub.style.display = 'none';
                        sub.parentElement.classList.remove('active');
                    }
                });
                
                // Toggle le sous-menu actuel
                if (submenu.style.display === 'block') {
                    submenu.style.display = 'none';
                    parentLi.classList.remove('active');
                } else {
                    submenu.style.display = 'block';
                    parentLi.classList.add('active');
                }
            });
        });

        // Mise à jour de l'état actif des menus et sous-menus
        document.querySelectorAll('.nav-list li').forEach(function(li) {
            if (!li.querySelector('.dropdown-toggle')) {
                li.addEventListener('click', function(e) {
                    // Désactiver tous les menus actifs
                    document.querySelectorAll('.nav-list li').forEach(function(item) {
                        item.classList.remove('active');
                    });
                    // Activer le menu cliqué
                    this.classList.add('active');
                    
                    // Fermer tous les sous-menus
                    document.querySelectorAll('.nav-list .submenu').forEach(function(sub) {
                        sub.style.display = 'none';
                    });
                    
                    // Si c'est un sous-menu, activer aussi le menu parent
                    const parentSubmenu = this.closest('.submenu');
                    if (parentSubmenu) {
                        parentSubmenu.style.display = 'block';
                        parentSubmenu.previousElementSibling.closest('li').classList.add('active');
                    }
                });
            }
        });
        
        // Animation pour les notifications
        function animateNotifications() {
            const badges = document.querySelectorAll('.notification-badge');
            badges.forEach(badge => {
                badge.style.animation = 'none';
                setTimeout(() => {
                    badge.style.animation = 'pulse 2s infinite';
                }, 10);
            });
        }
        
        // Animer les notifications toutes les 5 secondes
        setInterval(animateNotifications, 5000);
        
        // Fermer les sous-menus quand on clique ailleurs
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.nav-list')) {
                document.querySelectorAll('.nav-list .submenu').forEach(function(sub) {
                    sub.style.display = 'none';
                    sub.parentElement.classList.remove('active');
                });
            }
        });
    </script>
</body>
</html>