<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");

// Récupérer le profil et codeserv de l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

if (isset($_GET['idpac'])) {
    $idpac = $_GET['idpac'];

    // Récupérer les données du plan
    $sql = "SELECT pac.*,
            os.source, os.code_source,
            ps.nomprocessus, ps.codeprocessus, ps.piloteprocessus, ps.sponsorprocessus, ps.copiloteprocessus,
            s.libserv, s.abrevserv,
            d.libdirec,
            pa.nomag, pa.prenag,
            ra.responsable
            FROM plan_amelioration_continu_smq pac
            LEFT JOIN origine_source_smq os ON os.idorigine_source = pac.idorigine_source
            LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
            LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
            LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
            LEFT JOIN user_smq pa ON pa.numat = pac.numat
            LEFT JOIN responsable_action_smq ra ON ra.idresponsable = pac.idresponsable
            WHERE pac.idpac = ?";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idpac]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);

    // Récupérer la demande d'annulation/suspension la plus récente pour ce PAC
    $demande_pac = null;
    try {
        $dSql = "SELECT * FROM demande_annulation_suspension_pac WHERE idpac = ? ORDER BY id DESC LIMIT 1";
        $dStmt = $pdo->prepare($dSql);
        $dStmt->execute([$idpac]);
        $demande_pac = $dStmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $demande_pac = null; // table pas encore créée
    }

    if ($plan) {
        // Convertir les dates au format lisible
        $delai_correction = $plan['delai_correction'] && $plan['delai_correction'] != '0000-00-00' ? date('d/m/Y', strtotime($plan['delai_correction'])) : 'Non renseigné';
        $date_fin_prevue = $plan['date_fin_prevue'] && $plan['date_fin_prevue'] != '0000-00-00' ? date('d/m/Y', strtotime($plan['date_fin_prevue'])) : 'Non renseigné';
        $date_report_1 = $plan['date_report_1'] && $plan['date_report_1'] != '0000-00-00' ? date('d/m/Y', strtotime($plan['date_report_1'])) : 'Non renseigné';
        $date_report_2 = $plan['date_report_2'] && $plan['date_report_2'] != '0000-00-00' ? date('d/m/Y', strtotime($plan['date_report_2'])) : 'Non renseigné';
        $date_mise_en_oeuvre = $plan['date_mise_en_oeuvre'] && $plan['date_mise_en_oeuvre'] != '0000-00-00' ? date('d/m/Y', strtotime($plan['date_mise_en_oeuvre'])) : 'Non renseigné';
        $date_verification_efficacite = $plan['date_verification_efficacite'] && $plan['date_verification_efficacite'] != '0000-00-00' ? date('d/m/Y', strtotime($plan['date_verification_efficacite'])) : 'Non renseigné';

        // Formatage des champs de date pour les badges d'expiration
        $date_fin_prevue_expiree = !empty($plan['date_fin_prevue']) && $plan['date_fin_prevue'] != '0000-00-00' && strtotime($plan['date_fin_prevue']) < time();
        $date_report_1_expiree = !empty($plan['date_report_1']) && $plan['date_report_1'] != '0000-00-00' && strtotime($plan['date_report_1']) < time();
        $date_report_2_expiree = !empty($plan['date_report_2']) && $plan['date_report_2'] != '0000-00-00' && strtotime($plan['date_report_2']) < time();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Consultation du Plan d'Amélioration <?php echo $plan['idpac']; ?> | ANAC</title>
    
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary-blue: #03224c;
            --secondary-blue: #1e4a8e;
            --accent-blue: #0d6efd;
            --light-blue: #e3f2fd;
            --success-green: #28a745;
            --warning-orange: #ffc107;
            --danger-red: #dc3545;
            --gray-light: #f8f9fa;
            --gray-medium: #6c757d;
            --gray-dark: #343a40;
            --border-radius: 12px;
            --box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            --transition: all 0.3s ease;
        }

        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #e4edf5 100%);
            color: var(--gray-dark);
            min-height: 100vh;
        }

        .page-title {
            font-family: 'Montserrat', sans-serif;
            color: var(--primary-blue);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 2rem;
            padding-bottom: 15px;
            border-bottom: 3px solid var(--accent-blue);
            position: relative;
        }

        .page-title:after {
            content: '';
            position: absolute;
            bottom: -3px;
            left: 0;
            width: 100px;
            height: 3px;
            background: var(--warning-orange);
        }

        .main-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            border: none;
            overflow: hidden;
            margin-bottom: 2rem;
            transition: var(--transition);
        }

        .main-card:hover {
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.12);
        }

        .card-header-custom {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: white;
            border-bottom: none;
            padding: 25px 30px;
            border-radius: var(--border-radius) var(--border-radius) 0 0 !important;
        }

        .section-header {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--light-blue);
        }

        .section-icon {
            width: 50px;
            height: 50px;
            background: var(--light-blue);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            color: var(--primary-blue);
            font-size: 1.2rem;
        }

        .section-title {
            color: var(--primary-blue);
            font-weight: 600;
            font-size: 1.3rem;
            margin: 0;
            font-family: 'Montserrat', sans-serif;
        }

        .info-group {
            margin-bottom: 25px;
            padding: 20px;
            background: var(--gray-light);
            border-radius: 10px;
            border-left: 4px solid var(--accent-blue);
            transition: var(--transition);
        }

        .info-group:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }

        .info-label {
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: 8px;
            font-size: 0.95rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-value {
            background: white;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
            word-break: break-word;
            font-size: 1.05rem;
            min-height: 55px;
            display: flex;
            align-items: center;
            line-height: 1.5;
        }

        .text-content {
            white-space: pre-wrap;
            word-wrap: break-word;
            line-height: 1.6;
        }

        /* Badges personnalisés */
        .badge-status {
            font-size: 0.85rem;
            padding: 6px 15px;
            border-radius: 20px;
            font-weight: 600;
            letter-spacing: 0.5px;
        }

        .status-open { background: var(--warning-orange); color: #000; }
        .status-in-progress { background: var(--accent-blue); color: white; }
        .status-completed { background: var(--success-green); color: white; }
        .status-cancelled { background: var(--danger-red); color: white; }
        .status-suspended { background: var(--gray-medium); color: white; }

        .badge-date {
            font-size: 0.75rem;
            padding: 3px 10px;
            border-radius: 12px;
            font-weight: 600;
            margin-left: 10px;
        }

        .badge-expired { background: var(--danger-red); color: white; }
        .badge-active { background: var(--success-green); color: white; }
        .badge-pending { background: var(--warning-orange); color: #000; }

        /* Indicateur visuel pour les sections */
        .step-indicator {
            position: relative;
            padding-left: 40px;
            margin-bottom: 30px;
        }

        .step-number {
            position: absolute;
            left: 0;
            top: 0;
            width: 30px;
            height: 30px;
            background: var(--primary-blue);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 0.9rem;
        }

        /* Bouton personnalisé */
        .btn-custom {
            background: var(--primary-blue);
            color: white;
            border: none;
            padding: 10px 25px;
            border-radius: 8px;
            font-weight: 600;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .btn-custom:hover {
            background: var(--secondary-blue);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(3, 34, 76, 0.3);
        }

        .btn-custom i {
            margin-right: 8px;
        }

        /* Animation d'entrée */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .animate-section {
            animation: fadeInUp 0.6s ease-out;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .info-group {
                padding: 15px;
            }
            
            .section-header {
                flex-direction: column;
                text-align: center;
            }
            
            .section-icon {
                margin-right: 0;
                margin-bottom: 10px;
            }
            
            .card-header-custom {
                padding: 20px;
                text-align: center;
            }
        }

        /* Highlight pour les champs importants */
        .highlight-field {
            background: linear-gradient(135deg, #fff8e1, #fff);
            border-left-color: var(--warning-orange);
        }

        /* Style pour les champs vides */
        .empty-field {
            color: var(--gray-medium);
            font-style: italic;
            opacity: 0.8;
        }

        /* Timeline verticale */
        .timeline {
            position: relative;
            padding-left: 30px;
        }

        .timeline:before {
            content: '';
            position: absolute;
            left: 10px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: var(--accent-blue);
        }

        .timeline-item {
            position: relative;
            margin-bottom: 25px;
        }

        .timeline-item:before {
            content: '';
            position: absolute;
            left: -26px;
            top: 10px;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            background: var(--primary-blue);
            border: 3px solid white;
            box-shadow: 0 0 0 2px var(--accent-blue);
        }
    </style>
</head>
<body class="hold-transition sidebar-mini">
<div class="wrapper">
<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
<!-- /.sidebar-menu -->
</div>
<!-- /.sidebar -->
</aside>

<!-- Content Wrapper -->
<div class="content-wrapper">
    <!-- Content Header -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1 class="page-title">
                        <i class="fas fa-chart-line me-2"></i>
                        CONSULTATION DU PLAN D'AMÉLIORATION N° <?php echo $plan['code_source']; ?><?php echo $plan['idpac']; ?>
                    </h1>
                </div>
            </div>
        </div>
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <div class="main-card animate-section">
                <div class="card-header-custom">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h3 class="card-title mb-0">
                                <i class="fas fa-file-contract me-2"></i>
                                Fiche détaillée du Plan d'Amélioration Continue
                            </h3>
                            <p class="mb-0 mt-2" style="opacity: 0.9; font-size: 0.95rem;">
                                <i class="fas fa-calendar-alt me-1"></i>
                                Créé le <?php echo date('d/m/Y', strtotime($plan['datesaizi'] ?? '')); ?>
                                <?php if (!empty($plan['nomag']) || !empty($plan['prenag'])): ?>
                                    | <i class="fas fa-user me-1"></i>
                                    Par <?php echo trim(htmlspecialchars(($plan['nomag'] ?? '') . ' ' . ($plan['prenag'] ?? ''))); ?>
                                <?php endif; ?>
                            </p>
                        </div>
                        <a href="plan_amelioration_smq.php" class="btn-custom">
                            <i class="fas fa-arrow-left me-2"></i> Retour
                        </a>
                    </div>
                </div>

                <div class="card-body p-4">
                    <!-- En-tête avec statuts -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="info-group highlight-field">
                                <div class="info-label">REF.CONSTANT</div>
                                <div class="info-value d-flex justify-content-between align-items-center">
                                    <span style="font-weight: bold; color: var(--primary-blue);">
                                        <?php echo $plan['code_source']; ?><?php echo str_pad($plan['idpac'], 4, '0', STR_PAD_LEFT); ?>
                                    </span>
                                    <i class="fas fa-hashtag text-primary"></i>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="info-group">
                                <div class="info-label">STATUT</div>
                                <div class="info-value">
                                    <?php
                                    $status = $plan['statut'] ?? 'Ouvert';
                                    $statusClass = '';
                                    switch($status) {
                                        case 'Ouvert': $statusClass = 'status-open'; break;
                                        case 'En cours': $statusClass = 'status-in-progress'; break;
                                        case 'Terminé': $statusClass = 'status-completed'; break;
                                        case 'Annulé': $statusClass = 'status-cancelled'; break;
                                        case 'Suspendue': $statusClass = 'status-suspended'; break;
                                        default: $statusClass = 'status-open';
                                    }
                                    ?>
                                    <span class="badge-status <?php echo $statusClass; ?>">
                                        <i class="fas fa-circle me-1" style="font-size: 0.7rem;"></i>
                                        <?php echo htmlspecialchars($status); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="info-group">
                                <div class="info-label">ACCEPTATION PAC</div>
                                <div class="info-value">
                                    <?php if ($plan['acceptation_pac'] == 'Oui'): ?>
                                        <span class="badge-status" style="background: var(--success-green);">
                                            <i class="fas fa-check-circle me-1"></i>OUI,Accepté
                                        </span>
                                    <?php elseif ($plan['acceptation_pac'] == 'Non'): ?>
                                        <span class="badge-status" style="background: var(--danger-red);">
                                            <i class="fas fa-times-circle me-1"></i>NON,Refusé
                                        </span>
                                    <?php else: ?>
                                        <span class="badge-status" style="background: var(--warning-orange); color: #000;">
                                            <i class="fas fa-clock me-1"></i>NON,En attente
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="info-group">
                                <div class="info-label">EFFICACITÉ DE L'ACTION</div>
                                <div class="info-value">
                                    <?php if ($plan['action_efficace'] == 'Oui'): ?>
                                        <span class="badge-status" style="background: var(--success-green);">
                                            <i class="fas fa-check me-1"></i>Oui,Efficace
                                        </span>
                                    <?php elseif ($plan['action_efficace'] == 'Non'): ?>
                                        <span class="badge-status" style="background: var(--danger-red);">
                                            <i class="fas fa-times me-1"></i>Non, efficace
                                        </span>
                                    <?php else: ?>
                                        <span class="empty-field">Non évalué</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Étape 1: Déclaration -->
                    <div class="section-header animate-section">
                        <div class="section-icon">
                            <i class="fas fa-file-signature"></i>
                        </div>
                        <div>
                            <h3 class="section-title">Étape 1 : Déclaration du constat</h3>
                            <p class="text-muted mb-0">Identification et description de la non-conformité</p>
                        </div>
                    </div>

                    <div class="row animate-section">
                        <div class="col-md-6">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-search me-1"></i> Origine / Source
                                </div>
                                <div class="info-value">
                                    <?php if (!empty($plan['source'])): ?>
                                        <?php echo htmlspecialchars($plan['source']); ?>
                                        <?php if (!empty($plan['code_source'])): ?>
                                            <span class="badge-date" style="background: var(--gray-medium);">
                                                <?php echo htmlspecialchars($plan['code_source']); ?>
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="empty-field">Non renseigné</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-exclamation-triangle me-1"></i> Nature du constat
                                </div>
                                <div class="info-value">
                                    <?php echo !empty($plan['nature_constat']) ? htmlspecialchars($plan['nature_constat']) : '<span class="empty-field">Non renseigné</span>'; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row animate-section">
                        <div class="col-md-6">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-project-diagram me-1"></i> Processus concerné
                                </div>
                                <div class="info-value">
                                    <?php if (!empty($plan['nomprocessus'])): ?>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <strong><?php echo htmlspecialchars($plan['nomprocessus']); ?></strong>
                                                <?php if (!empty($plan['codeprocessus'])): ?>
                                                    <br><small class="text-muted">Code: <?php echo htmlspecialchars($plan['codeprocessus']); ?></small>
                                                <?php endif; ?>
                                            </div>
                                            <i class="fas fa-sitemap text-primary"></i>
                                        </div>
                                    <?php else: ?>
                                        <span class="empty-field">Non renseigné</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-user-tie me-1"></i> Pilote du processus
                                </div>
                                <div class="info-value">
                                    <?php echo !empty($plan['piloteprocessus']) ? htmlspecialchars($plan['piloteprocessus']) : '<span class="empty-field">Non renseigné</span>'; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="animate-section">
                        <div class="info-group">
                            <div class="info-label">
                                <i class="fas fa-align-left me-1"></i> Description détaillée du constat
                            </div>
                            <div class="info-value text-content">
                                <?php if (!empty($plan['description_constat'])): ?>
                                    <?php echo nl2br(htmlspecialchars($plan['description_constat'])); ?>
                                <?php else: ?>
                                    <span class="empty-field">Aucune description fournie</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Étape 2: Corrections -->
                    <div class="section-header animate-section mt-5">
                        <div class="section-icon">
                            <i class="fas fa-tools"></i>
                        </div>
                        <div>
                            <h3 class="section-title">Étape 2: Corrections en cas de NC</h3>
                            <p class="text-muted mb-0">Ces champs sont spécifiques aux Non-Conformités (NC)</p>
                        </div>
                    </div>

                    <div class="row animate-section">
                        <div class="col-md-6">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-wrench me-1"></i> Correction appliquée
                                </div>
                                <div class="info-value text-content" style="min-height: 120px;">
                                    <?php if (!empty($plan['correction'])): ?>
                                        <?php echo nl2br(htmlspecialchars($plan['correction'])); ?>
                                    <?php else: ?>
                                        <span class="empty-field">Aucune correction enregistrée</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-search me-1"></i> Délai de correction
                                </div>
                                 <div class="info-value">
                                    <?php if ($delai_correction != 'Non renseigné'): ?>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span><?php echo $delai_correction; ?></span>
                                            <?php if (strtotime($plan['delai_correction']) < time()): ?>
                                                <span class="badge-date badge-expired">
                                                    <i class="fas fa-exclamation-triangle me-1"></i>Expiré
                                                </span>
                                            <?php elseif (strtotime($plan['delai_correction']) > time()): ?>
                                                <span class="badge-date badge-active">
                                                    <i class="fas fa-check me-1"></i>En cours
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="empty-field">Non renseigné</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                   

                  <!-- Étape 3: Analyse -->
<div class="section-header animate-section mt-5">
    <div class="section-icon">
        <i class="fas fa-chart-bar"></i>
    </div>
    <div>
        <h3 class="section-title">Étape 3 : Analyse de l'impact</h3>
        <p class="text-muted mb-0">Évaluation des conséquences du constat</p>
    </div>
</div>

<div class="animate-section">
    <div class="row">
        
        <!-- Impact du constat -->
        <div class="col-md-6">
            <div class="info-group">
                <div class="info-label">
                    <i class="fas fa-balance-scale me-1"></i> Impact du constat
                </div>
                <div class="info-value text-content" style="min-height: 120px;">
                    <?php if (!empty($plan['impact_constat'])): ?>
                        <?php echo nl2br(htmlspecialchars($plan['impact_constat'])); ?>
                    <?php else: ?>
                        <span class="empty-field">Aucun impact renseigné</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Causes identifiées -->
        <div class="col-md-6">
            <div class="info-group">
                <div class="info-label">
                    <i class="fas fa-search me-1"></i> Causes identifiées
                </div>
                <div class="info-value text-content" style="min-height: 120px;">
                    <?php if (!empty($plan['causes_constat'])): ?>
                        <?php echo nl2br(htmlspecialchars($plan['causes_constat'])); ?>
                    <?php else: ?>
                        <span class="empty-field">Aucune cause identifiée</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>
</div>


                    <!-- Étape 4: Traitements -->
                    <div class="section-header animate-section mt-5">
                        <div class="section-icon">
                            <i class="fas fa-cogs"></i>
                        </div>
                        <div>
                            <h3 class="section-title">Étape 4 : Traitements et actions correctives</h3>
                            <p class="text-muted mb-0">Plan d'action et suivi de mise en œuvre</p>
                        </div>
                    </div>

                    <div class="timeline animate-section">
                        <!-- Responsable et collaborateurs -->
                        <div class="row timeline-item">
                            <div class="col-md-6">
                                <div class="info-group">
                                    <div class="info-label">
                                        <i class="fas fa-user-shield me-1"></i> Responsable de l'action
                                    </div>
                                    <div class="info-value">
                                        <?php if (!empty($plan['responsable'])): ?>
                                            <div class="d-flex align-items-center">
                                                <i class="fas fa-user-circle me-2 text-primary"></i>
                                                <?php echo htmlspecialchars($plan['responsable']); ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="empty-field">Non désigné</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="info-group">
                                    <div class="info-label">
                                        <i class="fas fa-users me-1"></i> Collaborateurs
                                    </div>
                                    <div class="info-value">
                                        <?php if (!empty($plan['collaborateurs'])): ?>
                                            <div class="d-flex align-items-center">
                                                <i class="fas fa-user-friends me-2 text-primary"></i>
                                                <?php echo htmlspecialchars($plan['collaborateurs']); ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="empty-field">Aucun collaborateur</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Actions correctives -->
                        <div class="timeline-item">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-tasks me-1"></i> Actions correctives/Corrections prévues
                                </div>
                                <div class="info-value text-content">
                                    <?php if (!empty($plan['actions_correctives'])): ?>
                                        <?php echo nl2br(htmlspecialchars($plan['actions_correctives'])); ?>
                                    <?php else: ?>
                                        <span class="empty-field">Aucune action corrective définie</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Planning -->
                        <div class="row timeline-item">
                            <div class="col-md-4">
                                <div class="info-group">
                                    <div class="info-label">
                                        <i class="fas fa-flag-checkered me-1"></i> Date de fin prévue
                                    </div>
                                    <div class="info-value">
                                        <?php if ($date_fin_prevue != 'Non renseigné'): ?>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <span><?php echo $date_fin_prevue; ?></span>
                                                <?php if ($date_fin_prevue_expiree): ?>
                                                    <span class="badge-date badge-expired">
                                                        <i class="fas fa-exclamation-circle me-1"></i>Expiré
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="empty-field">Non définie</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-4">
                                <div class="info-group">
                                    <div class="info-label">
                                        <i class="fas fa-calendar-plus me-1"></i> Date de report 1
                                    </div>
                                    <div class="info-value">
                                        <?php if ($date_report_1 != 'Non renseigné'): ?>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <span><?php echo $date_report_1; ?></span>
                                                <?php if ($date_report_1_expiree): ?>
                                                    <span class="badge-date badge-expired">
                                                        <i class="fas fa-clock me-1"></i>Expiré
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="empty-field">Aucun report</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-4">
                                <div class="info-group">
                                    <div class="info-label">
                                        <i class="fas fa-calendar-plus me-1"></i>Date de report 2
                                    </div>
                                    <div class="info-value">
                                        <?php if ($date_report_2 != 'Non renseigné'): ?>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <span><?php echo $date_report_2; ?></span>
                                                <?php if ($date_report_2_expiree): ?>
                                                    <span class="badge-date badge-expired">
                                                        <i class="fas fa-clock me-1"></i>Expiré
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="empty-field">Aucun report</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Mise en œuvre -->
                        <div class="timeline-item">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-check-circle me-1"></i> Date de mise en œuvre effective
                                </div>
                                <div class="info-value">
                                    <?php if ($date_mise_en_oeuvre != 'Non renseigné'): ?>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <span><?php echo $date_mise_en_oeuvre; ?></span>
                                                <?php if ($plan['acceptation_pac'] == 'Oui' && !empty($plan['ref_preuve_dispo_server'])): ?>
                                                    <br>
                                                    <small class="text-success">
                                                        <i class="fas fa-server me-1"></i>
                                                        Preuve disponible: <?php echo htmlspecialchars($plan['ref_preuve_dispo_server']); ?>
                                                    </small>
                                                <?php endif; ?>
                                            </div>
                                            <span class="badge-date badge-active">
                                                <i class="fas fa-check me-1"></i>Réalisé
                                            </span>
                                        </div>
                                    <?php else: ?>
                                        <span class="empty-field">Non mise en œuvre</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if ($plan['acceptation_pac'] == 'Non' && !empty($plan['comater_acceptation_pac'])): ?>
                    <div class="animate-section mt-3">
                        <div class="info-group" style="background: #f8d7da; border-left-color: var(--danger-red);">
                            <div class="info-label text-danger">
                                <i class="fas fa-comment-dots me-1"></i> Commentaire de refus
                            </div>
                            <div class="info-value text-content">
                                <?php echo nl2br(htmlspecialchars($plan['comater_acceptation_pac'])); ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Étape 5: Clôture -->
                    <div class="section-header animate-section mt-5">
                        <div class="section-icon">
                            <i class="fas fa-flag-checkered"></i>
                        </div>
                        <div>
                            <h3 class="section-title">Étape 5 : Clôture et vérification</h3>
                            <p class="text-muted mb-0">Évaluation de l'efficacité et feedback</p>
                        </div>
                    </div>

                    <div class="row animate-section">
                        <div class="col-md-6">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-clipboard-check me-1"></i> Vérification d'efficacité
                                </div>
                                <div class="info-value">
                                    <?php if ($date_verification_efficacite != 'Non renseigné'): ?>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <span><?php echo $date_verification_efficacite; ?></span>
                                                <?php if (!empty($plan['critere_verification'])): ?>
                                                    <br>
                                                    <small class="text-muted">
                                                        <i class="fas fa-list-check me-1"></i>
                                                        Critère: <?php echo htmlspecialchars($plan['critere_verification']); ?>
                                                    </small>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($plan['action_efficace'] == 'Oui'): ?>
                                                <span class="badge-date badge-active">
                                                    <i class="fas fa-thumbs-up me-1"></i>Efficace
                                                </span>
                                            <?php elseif ($plan['action_efficace'] == 'Non'): ?>
                                                <span class="badge-date badge-expired">
                                                    <i class="fas fa-thumbs-down me-1"></i>Non efficace
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="empty-field">Non vérifié</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-shield-alt me-1"></i> Nouveaux risques identifiés
                                </div>
                                <div class="info-value text-content">
                                    <?php if (!empty($plan['nouvo_risque'])): ?>
                                        <?php echo nl2br(htmlspecialchars($plan['nouvo_risque'])); ?>
                                    <?php elseif (!empty($plan['nouveaux_risques_opportunites'])): ?>
                                        <?php echo nl2br(htmlspecialchars($plan['nouveaux_risques_opportunites'])); ?>
                                    <?php else: ?>
                                        <span class="empty-field">Aucun nouveau risque identifié</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="animate-section">
                        <div class="info-group">
                            <div class="info-label">
                                <i class="fas fa-comment me-1"></i> Commentaire final
                            </div>
                            <div class="info-value text-content">
                                <?php if (!empty($plan['commentaire'])): ?>
                                    <?php echo nl2br(htmlspecialchars($plan['commentaire'])); ?>
                                <?php else: ?>
                                    <span class="empty-field">Aucun commentaire</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Informations organisationnelles -->
                    <div class="section-header animate-section mt-5">
                        <div class="section-icon">
                            <i class="fas fa-building"></i>
                        </div>
                        <div>
                            <h3 class="section-title">Informations organisationnelles</h3>
                            <p class="text-muted mb-0">Contexte et responsabilités</p>
                        </div>
                    </div>

                    <div class="row animate-section">
                        <div class="col-md-4">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-sitemap me-1"></i> Direction
                                </div>
                                <div class="info-value">
                                    <?php if (!empty($plan['libdirec'])): ?>
                                        <div class="d-flex align-items-center">
                                            <i class="fas fa-landmark me-2 text-primary"></i>
                                            <?php echo htmlspecialchars($plan['libdirec']); ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="empty-field">Non renseigné</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-4">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-users-cog me-1"></i> Service
                                </div>
                                <div class="info-value">
                                    <?php if (!empty($plan['libserv'])): ?>
                                        <div class="d-flex align-items-center">
                                            <i class="fas fa-building me-2 text-primary"></i>
                                            <?php echo htmlspecialchars($plan['libserv']); ?>
                                            <?php if (!empty($plan['abrevserv'])): ?>
                                                <span class="badge-date ms-2" style="background: var(--gray-medium);">
                                                    <?php echo htmlspecialchars($plan['abrevserv']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="empty-field">Non renseigné</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-4">
                            <div class="info-group">
                                <div class="info-label">
                                    <i class="fas fa-user-edit me-1"></i> Rédacteur/saisie par
                                </div>
                                <div class="info-value">
                                    <?php
                                    $createur = trim(($plan['nomag'] ?? '') . ' ' . ($plan['prenag'] ?? ''));
                                    if (!empty($createur)):
                                    ?>
                                        <div class="d-flex align-items-center">
                                            <i class="fas fa-user-edit me-2 text-primary"></i>
                                            <?php echo htmlspecialchars($createur); ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="empty-field">Non renseigné</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card-footer bg-light py-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="text-muted">
                            <small>
                                <i class="fas fa-info-circle me-1"></i>
                                Document consulté le <?php echo date('d/m/Y à H:i'); ?>
                            </small>
                        </div>
                        <div>
                            <a href="plan_amelioration_smq.php" class="btn-custom">
                                <i class="fas fa-times me-2"></i> Fermer
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($demande_pac): ?>
    <!-- ============================================================
         SECTION DEMANDE ANNULATION / SUSPENSION
         ============================================================ -->
    <section class="content mt-0">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-lg-10">
                    <?php
                    $dStatut = $demande_pac['statut_demande'];
                    $dType   = $demande_pac['type_demande'];
                    $bgColor = $dStatut === 'Validée' ? '#d4edda' : ($dStatut === 'Refusée' ? '#f8d7da' : '#fff3cd');
                    $bdColor = $dStatut === 'Validée' ? '#28a745' : ($dStatut === 'Refusée' ? '#dc3545' : '#ffc107');
                    $icoColor= $dStatut === 'Validée' ? '#155724' : ($dStatut === 'Refusée' ? '#721c24' : '#856404');
                    $icoName = $dStatut === 'Validée' ? 'check-circle' : ($dStatut === 'Refusée' ? 'times-circle' : 'hourglass-half');
                    $labelType = $dType === 'Annulé' ? 'Annulation' : 'Suspension';
                    ?>
                    <div class="card mb-4 animate-section" style="border-radius:16px;overflow:hidden;border:2px solid <?php echo $bdColor; ?>;">
                        <div class="card-header" style="background:<?php echo $bgColor; ?>;border-bottom:2px solid <?php echo $bdColor; ?>;padding:16px 24px;">
                            <h5 class="mb-0 font-weight-bold" style="color:<?php echo $icoColor; ?>;">
                                <i class="fas fa-<?php echo $icoName; ?> me-2 mr-2"></i>
                                Demande de <?php echo $labelType; ?> — Statut : <?php echo htmlspecialchars($dStatut); ?>
                            </h5>
                        </div>
                        <div class="card-body" style="background:<?php echo $bgColor; ?>;padding:24px;">
                            <div class="row">
                                <div class="col-md-4">
                                    <p class="mb-2">
                                        <strong><i class="fas fa-tag mr-2" style="color:<?php echo $icoColor; ?>"></i>Type de demande :</strong><br>
                                        <span class="badge mt-1" style="font-size:14px;padding:6px 14px;border-radius:20px;
                                            background:<?php echo $dType==='Annulé'?'#dc3545':'#17a2b8'; ?>;color:#fff;">
                                            <?php echo $dType==='Annulé' ? '<i class="fas fa-ban mr-1"></i> Annulation' : '<i class="fas fa-pause mr-1"></i> Suspension'; ?>
                                        </span>
                                    </p>
                                    <p class="mb-2"><strong><i class="fas fa-user mr-2" style="color:<?php echo $icoColor; ?>"></i>Demandeur :</strong><br>
                                        <?php echo htmlspecialchars($demande_pac['nom_demandeur'] ?? '—'); ?>
                                    </p>
                                    <p class="mb-0"><strong><i class="fas fa-calendar-alt mr-2" style="color:<?php echo $icoColor; ?>"></i>Date de la demande :</strong><br>
                                        <?php echo htmlspecialchars($demande_pac['date_demande'] ?? '—'); ?>
                                    </p>
                                </div>
                                <div class="col-md-4">
                                    <p class="mb-2"><strong><i class="fas fa-comment-alt mr-2" style="color:<?php echo $icoColor; ?>"></i>Motif de la demande :</strong></p>
                                    <div style="background:rgba(255,255,255,.6);border-radius:8px;padding:12px;font-style:italic;font-size:14px;line-height:1.6;border:1px solid <?php echo $bdColor; ?>;">
                                        <?php echo nl2br(htmlspecialchars($demande_pac['motif_demande'] ?? '—')); ?>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <?php if ($dStatut === 'En attente'): ?>
                                    <div class="text-center p-3">
                                        <i class="fas fa-hourglass-half fa-3x mb-3" style="color:#856404;animation:pulse 2s infinite;"></i>
                                        <p style="color:#856404;font-weight:600;font-size:14px;">
                                            En attente de la décision<br>de la <strong>Cellule Qualité</strong>
                                        </p>
                                    </div>
                                    <?php elseif ($dStatut === 'Validée'): ?>
                                    <p class="mb-2"><strong><i class="fas fa-user-check mr-2 text-success"></i>Validé par :</strong><br>
                                        <?php echo htmlspecialchars($demande_pac['nom_valideur'] ?? '—'); ?>
                                    </p>
                                    <p class="mb-0"><strong><i class="fas fa-calendar-check mr-2 text-success"></i>Date de validation :</strong><br>
                                        <?php echo htmlspecialchars($demande_pac['date_validation'] ?? '—'); ?>
                                    </p>
                                    <?php elseif ($dStatut === 'Refusée'): ?>
                                    <p class="mb-2"><strong><i class="fas fa-user-times mr-2 text-danger"></i>Refusé par :</strong><br>
                                        <?php echo htmlspecialchars($demande_pac['nom_valideur'] ?? '—'); ?>
                                    </p>
                                    <p class="mb-2"><strong><i class="fas fa-calendar-times mr-2 text-danger"></i>Date de refus :</strong><br>
                                        <?php echo htmlspecialchars($demande_pac['date_validation'] ?? '—'); ?>
                                    </p>
                                    <?php if (!empty($demande_pac['motif_refus'])): ?>
                                    <p class="mb-0"><strong><i class="fas fa-comment-dots mr-2 text-danger"></i>Motif de refus :</strong></p>
                                    <div style="background:rgba(255,255,255,.6);border-radius:8px;padding:10px;font-style:italic;font-size:13px;color:#721c24;border:1px solid #dc3545;margin-top:6px;">
                                        <?php echo nl2br(htmlspecialchars($demande_pac['motif_refus'])); ?>
                                    </div>
                                    <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>
</div>

<?php include("pied.php"); ?>

<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>

<script>
    // Animation au défilement
    document.addEventListener('DOMContentLoaded', function() {
        const animateElements = document.querySelectorAll('.animate-section');
        
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }
            });
        }, {
            threshold: 0.1
        });

        animateElements.forEach(element => {
            element.style.opacity = '0';
            element.style.transform = 'translateY(20px)';
            element.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
            observer.observe(element);
        });

        // Mise en évidence des champs avec contenu
        document.querySelectorAll('.info-value').forEach(element => {
            if (element.textContent.trim() !== '' && !element.querySelector('.empty-field')) {
                element.style.borderColor = 'var(--accent-blue)';
                element.style.boxShadow = '0 2px 5px rgba(13, 110, 253, 0.1)';
            }
        });
    });
</script>
</body>
</html>
<?php
    } else {
        echo '
        <div class="container mt-5">
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <h4 class="alert-heading"><i class="fas fa-exclamation-triangle me-2"></i>Plan d\'amélioration non trouvé</h4>
                <p>Le plan d\'amélioration demandé n\'existe pas ou a été supprimé.</p>
                <hr>
                <div class="mb-0">
                    <a href="plan_amelioration_smq.php" class="btn btn-outline-danger">
                        <i class="fas fa-arrow-left me-2"></i> Retour à la liste
                    </a>
                </div>
            </div>
        </div>';
    }
} else {
    echo '
    <div class="container mt-5">
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <h4 class="alert-heading"><i class="fas fa-exclamation-circle me-2"></i>Identifiant manquant</h4>
            <p>Aucun identifiant de plan d\'amélioration n\'a été fourni.</p>
            <hr>
            <div class="mb-0">
                <a href="plan_amelioration_smq.php" class="btn btn-outline-warning">
                    <i class="fas fa-arrow-left me-2"></i> Retour à la liste
                </a>
            </div>
        </div>
    </div>';
}
?>