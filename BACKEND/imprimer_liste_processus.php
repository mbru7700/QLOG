<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

// Récupérer tous les processus
$sql = "SELECT
        p.idprocessus, p.numat, p.datesaizi, p.nomprocessus, p.codeprocessus,
        p.sponsorprocessus, p.piloteprocessus, p.copiloteprocessus,
        p.email_sponsor, p.email_pilote, p.email_copilote,
        d.libdirec, pers.prenag, pers.nomag, s.codeserv, s.libserv AS entite, s.abrevserv
    FROM processus_smq p
    LEFT JOIN service_anac s ON s.codeserv = p.codeserv
    LEFT JOIN personnel_anac pers ON pers.numat = p.numat
    LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
    ORDER BY p.codeprocessus ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute();
$processus = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistiques détaillées
$statsSql = "SELECT 
    COUNT(*) as total,
    COUNT(DISTINCT p.codeserv) as services_count,
    COUNT(DISTINCT d.codedirec) as directions_count,
    COUNT(DISTINCT p.piloteprocessus) as pilotes_count,
    COUNT(DISTINCT p.sponsorprocessus) as sponsors_count,
    COUNT(DISTINCT p.copiloteprocessus) as copilotes_count
    FROM processus_smq p
    LEFT JOIN service_anac s ON s.codeserv = p.codeserv
    LEFT JOIN direction_anac d ON d.codedirec = s.codedirec";

$stats = $pdo->query($statsSql)->fetch(PDO::FETCH_ASSOC);

// Statistiques par direction
$statsDirSql = "SELECT 
    d.libdirec as direction,
    COUNT(p.idprocessus) as nb_processus
    FROM processus_smq p
    LEFT JOIN service_anac s ON s.codeserv = p.codeserv
    LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
    WHERE d.libdirec IS NOT NULL
    GROUP BY d.libdirec
    ORDER BY nb_processus DESC";

$statsDirections = $pdo->query($statsDirSql)->fetchAll(PDO::FETCH_ASSOC);

// Formater la date du jour
$mois = [
    '01' => 'janvier', '02' => 'février', '03' => 'mars',
    '04' => 'avril', '05' => 'mai', '06' => 'juin',
    '07' => 'juillet', '08' => 'août', '09' => 'septembre',
    '10' => 'octobre', '11' => 'novembre', '12' => 'décembre'
];
$dateFormatee = date('d') . ' ' . $mois[date('m')] . ' ' . date('Y');
$heureFormatee = date('H:i');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Liste des Processus SMQ - ANAC Gabon</title>
    <link href="login-form/images/faviconLOGOANAC.ico" rel="icon">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Candara:wght@300;400;500;600;700&display=swap');
        
        * {
            font-family: 'Candara', 'Segoe UI', Arial, sans-serif !important;
            box-sizing: border-box;
        }
        
        @media print {
            @page {
                size: A4 landscape;
                margin: 10mm;
            }
            body {
                margin: 0;
                padding: 0;
                font-family: 'Candara', 'Segoe UI', Arial, sans-serif;
                font-size: 9pt;
                line-height: 1.2;
                background: white;
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
            }
            .no-print {
                display: none !important;
            }
            .page-break {
                page-break-after: always;
            }
            .document-border {
                border: 3px solid #03224c;
                padding: 12px;
                position: relative;
                min-height: 180mm;
            }
            .table {
                border-collapse: collapse;
                width: 100%;
                margin-bottom: 8px;
                font-size: 8pt;
                page-break-inside: avoid;
            }
            .table-bordered {
                border: 1px solid #2c3e50;
            }
            .table-bordered th,
            .table-bordered td {
                border: 1px solid #95a5a6;
                padding: 3px 4px;
                vertical-align: middle;
                line-height: 1.1;
            }
            .table th {
                background-color: #03224c !important;
                color: white !important;
                font-weight: 600;
                text-align: center;
                font-size: 8.5pt;
                padding: 4px !important;
            }
            .section-title {
                background: linear-gradient(90deg, #03224c, #1a4b8c);
                color: white;
                padding: 6px 12px;
                margin: 12px 0 8px 0;
                font-weight: 600;
                font-size: 11pt;
                border-radius: 4px;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            .stats-grid {
                background-color: #f8fafc;
                border: 1px solid #e2e8f0;
                border-radius: 8px;
                padding: 10px;
                margin: 12px 0;
                box-shadow: 0 2px 6px rgba(0,0,0,0.05);
            }
            .stat-card {
                background: white;
                border-radius: 6px;
                padding: 10px;
                border: 1px solid #e2e8f0;
                box-shadow: 0 1px 3px rgba(0,0,0,0.08);
                transition: all 0.3s ease;
            }
            .stat-card:hover {
                transform: translateY(-2px);
                box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            }
            .signature-section {
                margin-top: 25px;
                padding-top: 20px;
                border-top: 2px solid #03224c;
                text-align: center;
                font-size: 9pt;
                position: relative;
            }
            .signature-name {
                font-weight: 700;
                margin-top: 50px;
                font-size: 10pt;
                color: #03224c;
                text-transform: uppercase;
                letter-spacing: 1px;
            }
            .watermark {
                position: absolute;
                opacity: 0.03;
                font-size: 80pt;
                transform: rotate(-45deg);
                z-index: -1;
                white-space: nowrap;
                color: #03224c;
            }
        }
        
        @media screen {
            body {
                font-family: 'Candara', 'Segoe UI', Arial, sans-serif;
                font-size: 11px;
                line-height: 1.4;
                margin: 20px;
                background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
                min-height: 100vh;
            }
            .document-border {
                border: 3px solid #03224c;
                padding: 25px;
                background: white;
                max-width: 297mm;
                margin: 20px auto;
                box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
                border-radius: 12px;
                position: relative;
                overflow: hidden;
            }
            .table {
                border-collapse: collapse;
                width: 100%;
                margin-bottom: 15px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            }
            .table-bordered {
                border: 1px solid #2c3e50;
            }
            .table-bordered th,
            .table-bordered td {
                border: 1px solid #95a5a6;
                padding: 6px 8px;
                vertical-align: middle;
            }
            .table th {
                background: linear-gradient(135deg, #03224c, #1a4b8c);
                color: white;
                font-weight: 600;
                text-align: center;
                position: sticky;
                top: 0;
            }
            .table tbody tr:hover {
                background-color: #f8f9fa;
                transition: background-color 0.2s;
            }
            .section-title {
                background: linear-gradient(90deg, #03224c, #1a4b8c);
                color: white;
                padding: 10px 20px;
                margin: 20px 0 15px 0;
                font-weight: 600;
                font-size: 14pt;
                border-radius: 8px;
                box-shadow: 0 4px 12px rgba(3, 34, 76, 0.2);
                text-transform: uppercase;
                letter-spacing: 1px;
                position: relative;
                overflow: hidden;
            }
            .section-title::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                height: 3px;
                background: linear-gradient(90deg, #ffd700, #ffed4e);
            }
            .stats-grid {
                background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
                border: 1px solid #cbd5e0;
                border-radius: 12px;
                padding: 20px;
                margin: 20px 0;
                box-shadow: 0 4px 12px rgba(0,0,0,0.08);
                position: relative;
            }
            .stat-card {
                background: white;
                border-radius: 10px;
                padding: 15px;
                border: 1px solid #e2e8f0;
                box-shadow: 0 3px 10px rgba(0,0,0,0.08);
                transition: all 0.3s ease;
                height: 100%;
                position: relative;
                overflow: hidden;
            }
            .stat-card::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                width: 5px;
                height: 100%;
                background: linear-gradient(180deg, #03224c, #1a4b8c);
            }
            .stat-card:hover {
                transform: translateY(-5px);
                box-shadow: 0 8px 20px rgba(0,0,0,0.15);
            }
            .signature-section {
                margin-top: 40px;
                padding-top: 30px;
                border-top: 3px solid #03224c;
                text-align: center;
                font-size: 11pt;
                position: relative;
                background: linear-gradient(to right, transparent, #f8fafc, transparent);
            }
            .signature-name {
                font-weight: 700;
                margin-top: 60px;
                font-size: 12pt;
                color: #03224c;
                text-transform: uppercase;
                letter-spacing: 1.5px;
                position: relative;
                padding-bottom: 10px;
            }
            .signature-name::after {
                content: '';
                position: absolute;
                bottom: 0;
                left: 25%;
                width: 50%;
                height: 2px;
                background: linear-gradient(90deg, transparent, #03224c, transparent);
            }
            .watermark {
                position: absolute;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%) rotate(-45deg);
                opacity: 0.03;
                font-size: 120pt;
                font-weight: bold;
                color: #03224c;
                z-index: -1;
                white-space: nowrap;
                pointer-events: none;
            }
        }
        
        /* Styles communs améliorés */
        .header-container {
            text-align: center;
            margin-bottom: 25px;
            position: relative;
            padding-bottom: 15px;
        }
        .header-container::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 15%;
            width: 70%;
            height: 2px;
            background: linear-gradient(90deg, transparent, #03224c, transparent);
        }
        .logo-container {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 20px;
            margin-bottom: 15px;
        }
        .logo {
            height: 85px;
            filter: drop-shadow(2px 2px 4px rgba(0,0,0,0.1));
        }
        .document-title {
            font-size: 22pt;
            font-weight: 700;
            color: #03224c;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin: 10px 0;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.1);
        }
        .document-subtitle {
            font-size: 12pt;
            color: #4a5568;
            font-weight: 500;
            margin-bottom: 5px;
        }
        .document-info {
            text-align: right;
            font-size: 9pt;
            color: #718096;
            margin-bottom: 8px;
            font-style: italic;
        }
        .stat-value {
            font-size: 22pt;
            font-weight: 700;
            color: #03224c;
            display: block;
            line-height: 1;
            margin-bottom: 5px;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.1);
        }
        .stat-label {
            font-size: 9.5pt;
            color: #4a5568;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .stat-icon {
            font-size: 18pt;
            color: #1a4b8c;
            margin-bottom: 10px;
            opacity: 0.8;
        }
        .email-link {
            color: #2b6cb0;
            text-decoration: none;
            font-size: 8pt;
            transition: color 0.2s;
        }
        .email-link:hover {
            color: #1a4b8c;
            text-decoration: underline;
        }
        .footer-info {
            text-align: center;
            font-size: 8pt;
            color: #718096;
            margin-top: 15px;
            padding-top: 10px;
            border-top: 1px solid #e2e8f0;
            font-style: italic;
        }
        .date-signature {
            margin-top: 20px;
            text-align: right;
            font-size: 9.5pt;
            color: #4a5568;
            font-weight: 500;
            padding-right: 20px;
        }
        .badge-stat {
            background: linear-gradient(135deg, #03224c, #1a4b8c);
            color: white;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 8.5pt;
            font-weight: 600;
            display: inline-block;
            margin: 2px;
        }
        .direction-chart {
            background: white;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 6px rgba(0,0,0,0.05);
        }
        .chart-item {
            margin-bottom: 8px;
            display: flex;
            align-items: center;
        }
        .chart-bar {
            height: 12px;
            background: linear-gradient(90deg, #03224c, #1a4b8c);
            border-radius: 6px;
            margin-left: 10px;
            flex-grow: 1;
            position: relative;
            overflow: hidden;
        }
        .chart-bar::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            animation: shimmer 2s infinite;
        }
        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }
        .chart-label {
            min-width: 120px;
            font-size: 9pt;
            font-weight: 500;
            color: #2d3748;
        }
        .chart-value {
            min-width: 40px;
            text-align: right;
            font-weight: 600;
            color: #03224c;
            font-size: 9pt;
        }
        .text-muted {
            color: #a0aec0 !important;
        }
        .bg-gradient-primary {
            background: linear-gradient(135deg, #03224c 0%, #1a4b8c 100%) !important;
        }
        .shadow-soft {
            box-shadow: 0 4px 12px rgba(0,0,0,0.08) !important;
        }
    </style>
</head>
<body>
    <div class="document-border">
        <!-- Watermark -->
        <div class="watermark no-print">ANAC Gabon</div>
        
        <!-- Boutons d'action (masqués à l'impression) -->
        <div class="no-print mb-4 text-center">
            <button onclick="window.print()" class="btn btn-success btn-sm shadow-sm">
                <i class="fas fa-print me-2"></i> Imprimer le rapport
            </button>
            <button onclick="window.close()" class="btn btn-secondary btn-sm shadow-sm ms-2">
                <i class="fas fa-times me-2"></i> Fermer
            </button>
            <a href="processus.php" class="btn btn-primary btn-sm shadow-sm ms-2">
                <i class="fas fa-arrow-left me-2"></i> Retour à la liste
            </a>
        </div>
<img src="login-form/images/ENTETE_LISTEPROCESSUSE.JPG" alt="En-tête notification" class="header-image">

        <!-- En-tête -->
        <div class="header-container">
                
        
            
            <!-- <div class="document-title">
                LISTE DES PROCESSUS SMQ
            </div> -->
            <div class="document-subtitle">
                Système de Management de la Qualité
            </div>
            <div class="document-info">
                Document généré le <?php echo date('d/m/Y'); ?> à <?php echo $heureFormatee; ?>
            </div>
        </div>

        <!-- Statistiques principales -->
        <div class="section-title">
            <i class="fas fa-chart-bar me-2"></i> Statistiques Globales
        </div>
        
        <div class="stats-grid">
            <div class="row g-3">
                <div class="col-md-2 col-6">
                    <div class="stat-card text-center">
                        <div class="stat-icon">
                            <i class="fas fa-cogs"></i>
                        </div>
                        <span class="stat-value"><?php echo $stats['total']; ?></span>
                        <span class="stat-label">Processus</span>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card text-center">
                        <div class="stat-icon">
                            <i class="fas fa-building"></i>
                        </div>
                        <span class="stat-value"><?php echo $stats['services_count']; ?></span>
                        <span class="stat-label">Services</span>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card text-center">
                        <div class="stat-icon">
                            <i class="fas fa-sitemap"></i>
                        </div>
                        <span class="stat-value"><?php echo $stats['directions_count']; ?></span>
                        <span class="stat-label">Directions</span>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card text-center">
                        <div class="stat-icon">
                            <i class="fas fa-user-tie"></i>
                        </div>
                        <span class="stat-value"><?php echo $stats['pilotes_count']; ?></span>
                        <span class="stat-label">Pilotes</span>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card text-center">
                        <div class="stat-icon">
                            <i class="fas fa-user-shield"></i>
                        </div>
                        <span class="stat-value"><?php echo $stats['sponsors_count']; ?></span>
                        <span class="stat-label">Sponsors</span>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card text-center">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <span class="stat-value"><?php echo $stats['copilotes_count']; ?></span>
                        <span class="stat-label">Co-pilotes</span>
                    </div>
                </div>
            </div>
            
            <!-- Répartition par direction -->
            <?php if (!empty($statsDirections)): ?>
            <div class="direction-chart mt-4">
                <div class="row">
                    <div class="col-12">
                        <h6 class="mb-3" style="color: #03224c; font-weight: 600;">
                            <i class="fas fa-chart-pie me-2"></i>Répartition par Direction
                        </h6>
                        <?php foreach ($statsDirections as $dir): ?>
                            <div class="chart-item">
                                <span class="chart-label"><?php echo htmlspecialchars($dir['direction']); ?></span>
                                <span class="chart-value"><?php echo $dir['nb_processus']; ?></span>
                                <div class="chart-bar" style="width: <?php echo min(100, ($dir['nb_processus'] / $stats['total'] * 100)); ?>%;"></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Tableau des processus -->
        <div class="section-title">
            <i class="fas fa-list-alt me-2"></i> Liste Détailée des Processus
        </div>
        
        <div class="table-responsive">
            <table class="table table-bordered table-hover">
                <thead>
                    <tr>
                        <th width="3%">N°</th>
                        <th width="9%">Processus</th>
                        <th width="5%">Code</th>
                        <th width="8%">Sponsor</th>
                        
                        <th width="8%">Pilote</th>
                        
                        <th width="8%">Co-pilote</th>
                        
                        <th width="10%">Direction</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($processus)): ?>
                        <tr>
                            <td colspan="12" class="text-center py-4">
                                <div class="text-muted">
                                    <i class="fas fa-inbox fa-2x mb-3"></i><br>
                                    Aucun processus trouvé dans le système.
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($processus as $index => $p): ?>
                            <tr>
                                <td class="text-center fw-bold"><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($p['nomprocessus']); ?></td>
                                <td class="text-center">
                                    <span class="badge-stat"><?php echo htmlspecialchars($p['codeprocessus']); ?></span>
                                </td>
                                <td><?php echo htmlspecialchars($p['sponsorprocessus']); ?></td>
                                
                                <td><?php echo htmlspecialchars($p['piloteprocessus']); ?></td>
                                
                                <td><?php echo htmlspecialchars($p['copiloteprocessus']); ?></td>
                               
                                
                                <td><?php echo htmlspecialchars($p['libdirec'] ?? ''); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Résumé -->
        <div class="alert alert-info mt-3 shadow-sm" style="background: linear-gradient(135deg, #ebf4ff, #c3dafe); border-color: #a3bffa;">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-info-circle me-2"></i>
                    <strong>Résumé :</strong> <?php echo count($processus); ?> processus répertoriés dans le système.
                </div>
                <div>
                    <span class="badge bg-gradient-primary">Dernière mise à jour : <?php echo $dateFormatee; ?></span>
                </div>
            </div>
        </div>

        <!-- Section Signature -->
        <div class="signature-section">
            <div class="date-signature">
                Mis à jour le <strong><?php echo $dateFormatee; ?></strong>
            </div>
            
            <div class="mt-5">
                <div style="font-size: 10.5pt; color: #4a5568; margin-bottom: 10px;">
                    <i class="fas fa-stamp me-2"></i>Le Responsable de la Cellule Qualité et Gestion de la Sécurité
                </div>
                <div class="signature-name">
                    Éric Thibaut MOUSSOUAMI MOUSSIROU
                </div>
                <div class="mt-2" style="font-size: 9pt; color: #718096;">
                    
                </div>
            </div>
        </div>

        <!-- Pied de page -->
        <div class="footer-info">
            <div class="row">
                <div class="col-12">
                    <i class="fas fa-file-contract me-1"></i> Page 1 sur 1 - Document officiel généré depuis le système QLOG 
                    <span class="mx-2">•</span>
                    <i class="fas fa-shield-alt me-1"></i> ANAC Gabon - Tous droits réservés
                    <span class="mx-2">•</span>
                    <i class="fas fa-clock me-1"></i> <?php echo date('d/m/Y H:i:s'); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Font Awesome -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
    
    <script>
        // Auto-impression si demandé
        window.onload = function() {
            // Optionnel : auto-impression
            // setTimeout(function() {
            //     window.print();
            // }, 1000);
        }

        // Gestion de la fermeture après impression
        window.onafterprint = function() {
            // Optionnel : retour à la page précédente
            // window.history.back();
        }

        // Animation pour les cartes de statistiques (écran seulement)
        if (!window.matchMedia('print').matches) {
            document.querySelectorAll('.stat-card').forEach((card, index) => {
                card.style.animationDelay = (index * 0.1) + 's';
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, 100 + (index * 100));
            });
        }
    </script>
</body>
</html>