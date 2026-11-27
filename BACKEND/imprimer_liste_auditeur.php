<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

// Liste des provinces du Gabon
$provincesGabon = [
    "Estuaire (Libreville)",
    "Haut-Ogooué (Franceville)",
    "Moyen-Ogooué (Lambaréné)",
    "Ngounié (Mouila)",
    "Nyanga (Tchibanga)",
    "Ogooué-Ivindo (Makokou)",
    "Ogooué-Lolo (Koulamoutou)",
    "Ogooué-Maritime (Port-Gentil)",
    "Woleu-Ntem (Oyem)"
];

// Récupérer les filtres depuis les paramètres GET
$filterNumat = isset($_GET['filterNumat']) ? $_GET['filterNumat'] : '';
$filterStatut = isset($_GET['filterStatut']) ? $_GET['filterStatut'] : '';
$filterQualification = isset($_GET['filterQualification']) ? $_GET['filterQualification'] : '';
$filterNomPrenom = isset($_GET['filterNomPrenom']) ? $_GET['filterNomPrenom'] : '';
$filterAffectation = isset($_GET['filterAffectation']) ? $_GET['filterAffectation'] : '';

// Construire la requête SQL avec les filtres
$sql = "SELECT
        ai.idauditer, ai.numat, ai.nomauditer, ai.prenomauditer, ai.qualification,
        ai.statut, ai.champsaudit, ai.sexe, ai.date_creation, sa.libserv, sa.abrevserv,
        fa.libfct, da.libdirec, CONCAT(ai.nomauditer, ' ', ai.prenomauditer) AS nom_complet,
        ai.affectation
    FROM auditeur_interne_smq ai
    LEFT JOIN fonction_anac fa ON fa.codefct = ai.codefct
    LEFT JOIN service_anac sa ON sa.codeserv = ai.codeserv
    LEFT JOIN direction_anac da ON da.codedirec = sa.codedirec
    WHERE 1=1
";

// Application des filtres
$params = [];
if (!empty($filterNumat)) {
    $sql .= " AND ai.numat = :filterNumat";
    $params[':filterNumat'] = $filterNumat;
}
if (!empty($filterStatut)) {
    $sql .= " AND ai.statut = :filterStatut";
    $params[':filterStatut'] = $filterStatut;
}
if (!empty($filterQualification)) {
    $sql .= " AND ai.qualification = :filterQualification";
    $params[':filterQualification'] = $filterQualification;
}
if (!empty($filterNomPrenom)) {
    $sql .= " AND CONCAT(ai.nomauditer, ' ', ai.prenomauditer) LIKE :filterNomPrenom";
    $params[':filterNomPrenom'] = "%$filterNomPrenom%";
}
if (!empty($filterAffectation)) {
    $sql .= " AND ai.affectation = :filterAffectation";
    $params[':filterAffectation'] = $filterAffectation;
}

$sql .= " ORDER BY ai.idauditer DESC";

$stmt = $pdo->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value, PDO::PARAM_STR);
}
$stmt->execute();
$auditeurs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compter le nombre total d'enregistrements
$countSql = "SELECT COUNT(*) FROM auditeur_interne_smq ai WHERE 1=1";
$countParams = [];
if (!empty($filterNumat)) {
    $countSql .= " AND ai.numat = :filterNumat";
    $countParams[':filterNumat'] = $filterNumat;
}
if (!empty($filterStatut)) {
    $countSql .= " AND ai.statut = :filterStatut";
    $countParams[':filterStatut'] = $filterStatut;
}
if (!empty($filterQualification)) {
    $countSql .= " AND ai.qualification = :filterQualification";
    $countParams[':filterQualification'] = $filterQualification;
}
if (!empty($filterNomPrenom)) {
    $countSql .= " AND CONCAT(ai.nomauditer, ' ', ai.prenomauditer) LIKE :filterNomPrenom";
    $countParams[':filterNomPrenom'] = "%$filterNomPrenom%";
}
if (!empty($filterAffectation)) {
    $countSql .= " AND ai.affectation = :filterAffectation";
    $countParams[':filterAffectation'] = $filterAffectation;
}

$countStmt = $pdo->prepare($countSql);
foreach ($countParams as $key => $value) {
    $countStmt->bindValue($key, $value, PDO::PARAM_STR);
}
$countStmt->execute();
$totalRecords = $countStmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Liste des Auditeurs Internes</title>
    <link href="login-form/images/faviconLOGOANAC.ico" rel="icon">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        /* Police pour tout le document */
        @import url('https://fonts.googleapis.com/css2?family=Candara:wght@400;700&display=swap');
        
        * {
            font-family: 'Candara', Arial, sans-serif !important;
            box-sizing: border-box;
        }
        
        @media print {
            @page {
                size: A4 landscape;
                margin: 5mm 8mm;
            }
            body {
                margin: 0;
                padding: 0;
                font-family: 'Candara', Arial, sans-serif;
                font-size: 8pt;
                line-height: 1.1;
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
                border: 2px solid #03224c !important;
                padding: 8px;
                min-height: 180mm;
                overflow: hidden;
            }
            .table {
                border-collapse: collapse;
                width: 100%;
                margin-bottom: 5px;
                font-size: 7pt;
                page-break-inside: avoid;
            }
            .table-bordered {
                border: 1px solid #000;
            }
            .table-bordered th,
            .table-bordered td {
                border: 1px solid #000;
                padding: 2px 3px;
                vertical-align: middle;
                line-height: 1;
                height: 20px;
            }
            .table th {
                background-color: #d9e2f3 !important;
                font-weight: bold;
                text-align: center;
                color: #000;
                font-size: 7pt;
                padding: 3px;
            }
            .header-section {
                text-align: center;
                margin-bottom: 10px;
            }
            .title {
                font-size: 12pt;
                font-weight: bold;
                color: #03224c;
                text-transform: uppercase;
                margin: 5px 0;
            }
            .subtitle {
                font-size: 9pt;
                color: #666;
                margin-bottom: 5px;
            }
        }
        
        /* Styles pour l'écran */
        @media screen {
            body {
                font-family: 'Candara', Arial, sans-serif;
                font-size: 11px;
                line-height: 1.3;
                margin: 15px;
                background-color: #f5f5f5;
            }
            .document-border {
                border: 2px solid #03224c;
                padding: 15px;
                background: white;
                max-width: 297mm;
                margin: 0 auto;
                box-shadow: 0 0 15px rgba(0,0,0,0.2);
            }
            .table {
                border-collapse: collapse;
                width: 100%;
                margin-bottom: 10px;
                font-size: 9px;
            }
            .table-bordered {
                border: 1px solid #000;
            }
            .table-bordered th,
            .table-bordered td {
                border: 1px solid #000;
                padding: 4px;
                vertical-align: middle;
            }
            .table th {
                background-color: #d9e2f3;
                font-weight: bold;
                text-align: center;
                color: #000;
            }
            .header-section {
                text-align: center;
                margin-bottom: 20px;
            }
            .title {
                font-size: 16pt;
                font-weight: bold;
                color: #03224c;
                text-transform: uppercase;
                margin: 10px 0;
            }
            .subtitle {
                font-size: 11pt;
                color: #666;
                margin-bottom: 10px;
            }
        }
        
        /* Styles communs */
        .header-image {
            width: 100%;
            max-height: 80px;
            object-fit: contain;
            margin-bottom: 5px;
        }
        .filters-info {
            font-size: 8pt;
            color: #666;
            margin-bottom: 10px;
            padding: 5px;
            background-color: #f8f9fa;
            border-radius: 3px;
            border-left: 3px solid #03224c;
        }
        .filter-item {
            margin-right: 15px;
            display: inline-block;
        }
        .filter-label {
            font-weight: bold;
            color: #03224c;
        }
        .footer-info {
            text-align: center;
            font-size: 7pt;
            color: #666;
            margin-top: 10px;
        }
        .signature-section {
            margin-top: 30px;
            padding: 20px 0;
            border-top: 2px solid #03224c;
            text-align: center;
        }
        .signature-line {
            border-bottom: 1px solid #000;
            width: 250px;
            margin: 25px auto 3px auto;
        }
        .signature-name {
            text-align: center;
            font-weight: bold;
            font-size: 10pt;
        }
        .signature-title {
            text-align: center;
            font-style: italic;
            color: #666;
            font-size: 9pt;
            margin-bottom: 5px;
        }
        .statut-badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 10px;
            font-weight: bold;
            font-size: 7pt;
            text-align: center;
            min-width: 60px;
        }
        .statut-renouvellement {
            background-color: #28a745 !important;
            color: white;
        }
        .statut-initial {
            background-color: #007bff !important;
            color: white;
        }
        .statut-autres {
            background-color: #6c757d !important;
            color: white;
        }
        .qualification-badge {
            display: inline-block;
            padding: 1px 4px;
            border-radius: 8px;
            font-size: 6.5pt;
            text-align: center;
            background-color: #e9ecef;
            color: #495057;
            border: 1px solid #ced4da;
        }
        .text-center {
            text-align: center;
        }
        .compact-cell {
            padding: 1px 2px !important;
        }
        .total-count {
            font-weight: bold;
            color: #03224c;
            margin-bottom: 10px;
            font-size: 9pt;
        }
    </style>
</head>
<body>
    <div class="document-border">
        <!-- Boutons d'action (masqués à l'impression) -->
        <div class="no-print mb-3 text-center">
            <button onclick="window.print()" class="btn btn-success btn-sm">
                <i class="fas fa-print"></i> Imprimer
            </button>
            <button onclick="window.close()" class="btn btn-secondary btn-sm">
                <i class="fas fa-times"></i> Fermer
            </button>
            <button onclick="window.history.back()" class="btn btn-primary btn-sm">
                <i class="fas fa-arrow-left"></i> Retour
            </button>
        </div>

        <!-- En-tête du document -->
        <div class="header-section">
            <img src="login-form/images/ENTETE_liste_AUDITER.jpg" alt="En-tête Liste des Auditeurs" class="header-image">
            <div class="title">LISTE DES AUDITEURS INTERNES</div>
            <!-- <div class="subtitle">ANAC - Autorité Nationale de l'Aviation Civile</div> -->
        </div>

        <!-- Informations sur les filtres appliqués -->
        <div class="filters-info">
            <div class="filter-item">
                <span class="filter-label">Filtres appliqués :</span>
            </div>
            <?php if (!empty($filterNumat)): ?>
                <div class="filter-item">
                    <span class="filter-label">Matricule :</span> <?php echo htmlspecialchars($filterNumat ?? ''); ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($filterNomPrenom)): ?>
                <div class="filter-item">
                    <span class="filter-label">Nom/Prénom :</span> <?php echo htmlspecialchars($filterNomPrenom ?? ''); ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($filterStatut)): ?>
                <div class="filter-item">
                    <span class="filter-label">Statut :</span> <?php echo htmlspecialchars($filterStatut ?? ''); ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($filterQualification)): ?>
                <div class="filter-item">
                    <span class="filter-label">Qualification :</span> <?php echo htmlspecialchars($filterQualification ?? ''); ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($filterAffectation)): ?>
                <div class="filter-item">
                    <span class="filter-label">Affectation :</span> <?php echo htmlspecialchars($filterAffectation ?? ''); ?>
                </div>
            <?php endif; ?>
            <?php if (empty($filterNumat) && empty($filterNomPrenom) && empty($filterStatut) && empty($filterQualification) && empty($filterAffectation)): ?>
                <div class="filter-item">
                    <span class="filter-label">Aucun filtre appliqué</span>
                </div>
            <?php endif; ?>
        </div>

        <!-- Nombre total d'auditeurs -->
        <div class="total-count">
            Nombre total d'auditeurs : <?php echo $totalRecords; ?>
        </div>

        <!-- Tableau des auditeurs -->
        <?php if (empty($auditeurs)): ?>
            <div class="alert alert-warning text-center">
                Aucun auditeur interne trouvé avec les filtres sélectionnés.
            </div>
        <?php else: ?>
            <table class="table table-bordered">
                <thead>
                    <tr>
                        <th width="6%">Matricule</th>
                        <th width="12%">Nom & Prénom</th>
                        <th width="10%">Qualification</th>
                        <th width="8%">Statut</th>
                        <th width="12%">Affectation</th>
                        <th width="10%">Champ d'audit</th>
                        <th width="5%">Sexe</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($auditeurs as $auditeur): ?>
                        <tr>
                            <td class="text-center compact-cell"><?php echo htmlspecialchars($auditeur['numat'] ?? ''); ?></td>
                            <td class="compact-cell"><?php echo htmlspecialchars($auditeur['nom_complet'] ?? ''); ?></td>
                            <td class="text-center compact-cell">
                                <span class="qualification-badge"><?php echo htmlspecialchars($auditeur['qualification'] ?? ''); ?></span>
                            </td>
                            <td class="text-center compact-cell">
                                <?php
                                $statut = htmlspecialchars($auditeur['statut'] ?? '');
                                $statut_class = '';
                                
                                switch ($statut) {
                                    case 'Renouvellement':
                                        $statut_class = 'statut-renouvellement';
                                        break;
                                    case 'Initial':
                                        $statut_class = 'statut-initial';
                                        break;
                                    case 'Autres':
                                        $statut_class = 'statut-autres';
                                        break;
                                    default:
                                        $statut_class = '';
                                }
                                ?>
                                <span class="statut-badge <?php echo $statut_class; ?>">
                                    <?php echo $statut; ?>
                                </span>
                            </td>
                            <td class="compact-cell"><?php echo htmlspecialchars($auditeur['affectation'] ?? ''); ?></td>
                            <td class="compact-cell"><?php echo !empty($auditeur['champsaudit']) ? 'Exceptés ' . htmlspecialchars($auditeur['champsaudit'] ?? '') : '-'; ?></td>
                            <td class="text-center compact-cell"><?php echo htmlspecialchars($auditeur['sexe'] ?? ''); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <!-- Section Signature Centrée -->
        <div class="signature-section">
            <div class="text-center" style="margin: 30px 0;">
                <!-- Fonction -->
                <div class="signature-title">
                    Le Responsable de la Cellule Qualité & Gestion de la Sécurité
                </div>
                <!-- Espace pour la signature -->
                <div style="height: 80px; margin: 20px 0 40px 0; border-bottom: 1px solid #000; width: 60%; margin-left: auto; margin-right: auto;"></div>
                
                
                
                <!-- Nom -->
                <div class="signature-name">
                    Eric Thibaut MOUSSOUAMI MOUSSIROU
                </div>
                
                <!-- Date -->
                <div style="font-size: 8pt; color: #666; margin-top: 10px;">
                    Fait à Libreville, le <?php echo date('d/m/Y'); ?>
                </div>
            </div>
        </div>

        <!-- Pied de page -->
        <div class="footer-info">
            Document généré le <?php echo date('d/m/Y à H:i'); ?> depuis QLOG<br>
            Page 1 sur 1 - Total des auditeurs : <?php echo $totalRecords; ?>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Font Awesome -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
    
    <script>
        // Auto-impression si demandé
        <?php if (isset($_GET['autoprint']) && $_GET['autoprint'] == '1'): ?>
        window.onload = function() {
            setTimeout(function() {
                window.print();
            }, 500);
        }
        <?php endif; ?>
    </script>
</body>
</html>