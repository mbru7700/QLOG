<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

// Récupérer les paramètres de filtrage
$anneeDebut = isset($_GET['filterAnneeDebut']) ? $_GET['filterAnneeDebut'] : '';
$anneeFin = isset($_GET['filterAnneeFin']) ? $_GET['filterAnneeFin'] : '';
$filterTypeAudit = isset($_GET['filterTypeAudit']) ? $_GET['filterTypeAudit'] : '';
$filterStatut = isset($_GET['filterStatut']) ? $_GET['filterStatut'] : '';

// Construire la requête SQL
$sql = "SELECT 
            pa.idprogramme_audit, 
            pa.annee, 
            pa.type_audit, 
            pa.systeme_concerne,
            pa.criteres_audit, 
            pa.processus_concerne, 
            pa.auditeurs, 
            pa.frequence,
            pa.periode, 
            pa.statut, 
            pa.observations,
            pa.date_creation
        FROM programme_audit_smq pa
        WHERE 1=1";

$params = [];

// Appliquer les filtres
if (!empty($anneeDebut) && !empty($anneeFin)) {
    $sql .= " AND pa.annee BETWEEN :anneeDebut AND :anneeFin";
    $params[':anneeDebut'] = $anneeDebut;
    $params[':anneeFin'] = $anneeFin;
} elseif (!empty($anneeDebut)) {
    $sql .= " AND pa.annee = :anneeDebut";
    $params[':anneeDebut'] = $anneeDebut;
} elseif (!empty($anneeFin)) {
    $sql .= " AND pa.annee = :anneeFin";
    $params[':anneeFin'] = $anneeFin;
}

if (!empty($filterTypeAudit)) {
    $sql .= " AND pa.type_audit = :typeAudit";
    $params[':typeAudit'] = $filterTypeAudit;
}

if (!empty($filterStatut)) {
    $sql .= " AND pa.statut = :statut";
    $params[':statut'] = $filterStatut;
}

$sql .= " ORDER BY pa.annee DESC, 
          CASE 
            WHEN pa.periode = '1er trimestre' THEN 1
            WHEN pa.periode = '2nd Trimestre' THEN 2
            WHEN pa.periode = '3ème trimestre' THEN 3
            WHEN pa.periode = '4ème Trimestre' THEN 4
            ELSE 5
          END";

$stmt = $pdo->prepare($sql);

foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value, PDO::PARAM_STR);
}

$stmt->execute();
$programmes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Légende des processus
$legendeProcessus = [
    'M1' => 'Gouverner et piloter l\'ANAC',
    'M2' => 'Piloter l\'amélioration continue',
    'M3' => 'Gérer le budget et la finance',
    'R1' => 'Réglementer le secteur aérien',
    'R2' => 'Certifier les opérateurs du secteur aérien',
    'R2-1' => 'Délivrer le Certificat de Transporteur Aérien (LE & CTA)',
    'R2-2' => 'Certifier le personnel de sûreté de l\'aviation civile',
    'R2-3' => 'Certifier un Organisme de Maintenance des Aéronefs (OMA)',
    'R2-4' => 'Certifier un ATO, un LPO ou un CEMA',
    'R2-6' => 'Certifier ou homologuer un aérodrome',
    'R2-7' => 'Délivrer des licences au personnel aéronautique',
    'R2-9' => 'Délivrer un agrément pour l\'adaptation (AEL) et le contrôle en Ligne (CEL)',
    'R2-11' => 'Délivrer agrément à un instructeur marchandises dangereuses',
    'R2-12' => 'Délivrer une autorisation de survol et/ou d\'atterrissage',
    'R3' => 'Surveiller l\'activité des opérateurs du secteur aérien',
    'R4' => 'Former le personnel des opérateurs du secteur aérien',
    'S1' => 'Gérer le capital humain',
    'S2' => 'Maîtriser le système d\'information',
    'S3' => 'Maîtriser les infrastructures et l\'environnement de travail',
    'S4' => 'Gérer les fournisseurs et les prestataires',
    'S5' => 'Gérer la facturation, le recouvrement, l\'exécution des dépenses et Comptabiliser les opérations'
];

// Dictionnaire des abréviations
$abreviations = [
    // 'AB' => 'Audit à Blanc',
    // 'AC' => 'Audit de Certification'
];
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Programme d'Audits - ANAC</title>
    <link href="login-form/images/faviconLOGOANAC.ico" rel="icon">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        /* Police Candara pour tout le document */
        @import url('https://fonts.googleapis.com/css2?family=Candara:wght@400;700&display=swap');
        
        * {
            font-family: 'Candara', Arial, sans-serif !important;
            box-sizing: border-box;
        }
        
        @media print {
            @page {
                size: A4 landscape;
                margin: 5mm 5mm;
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
                padding: 6px;
                min-height: 190mm;
                max-height: 190mm;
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
                vertical-align: top;
                line-height: 1.0;
                text-align: center;
            }
            .table th {
                background-color: #d9e2f3 !important;
                font-weight: bold;
                text-align: center;
                color: #000;
                font-size: 7pt;
            }
            .section-title {
                background-color: #03224c !important;
                color: white;
                padding: 4px 8px;
                margin: 8px 0 5px 0;
                font-weight: bold;
                font-size: 9pt;
                border-radius: 2px;
            }
            .header-image {
                width: 100%;
                max-height: 60px;
                object-fit: contain;
                margin-bottom: 3px;
            }
            .document-title {
                font-size: 12pt;
                font-weight: bold;
                text-align: center;
                margin: 2px 0 5px 0;
                color: #03224c;
                text-transform: uppercase;
            }
            .periode-info {
                text-align: center;
                font-size: 10pt;
                font-weight: bold;
                color: #03224c;
                margin-bottom: 5px;
            }
            .document-reference {
                text-align: right;
                font-size: 7pt;
                color: #666;
                margin-bottom: 3px;
            }
            .legende-table {
                font-size: 6.5pt !important;
                margin-top: 5px;
            }
            .legende-table td {
                padding: 1px 2px !important;
                text-align: left !important;
            }
            .statut-realisé,
            .statut-planifié,
            .statut-non-réalisé,
            .statut-non-planifié {
                -webkit-print-color-adjust: exact !important;
                color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            
            .statut-realisé {
                background-color: #28a745 !important;
                color: white !important;
                padding: 1px 4px;
                border-radius: 10px;
                font-weight: bold;
                display: inline-block;
                min-width: 60px;
            }
            
            .statut-planifié {
                background-color: #17a2b8 !important;
                color: white !important;
                padding: 1px 4px;
                border-radius: 10px;
                font-weight: bold;
                display: inline-block;
                min-width: 60px;
            }
            
            .statut-non-réalisé {
                background-color: #dc3545 !important;
                color: white !important;
                padding: 1px 4px;
                border-radius: 10px;
                font-weight: bold;
                display: inline-block;
                min-width: 60px;
            }
            
            .statut-non-planifié {
                background-color: #6c757d !important;
                color: white !important;
                padding: 1px 4px;
                border-radius: 10px;
                font-weight: bold;
                display: inline-block;
                min-width: 60px;
            }
            
            .signature-section {
                margin-top: 15px;
                padding-top: 10px;
                border-top: 1px solid #03224c;
                page-break-inside: avoid;
            }
            .signature-line {
                border-bottom: 1px solid #000;
                width: 200px;
                margin: 20px auto 2px auto;
            }
            .signature-name {
                text-align: center;
                font-weight: bold;
                margin-top: 3px;
                font-size: 8pt;
            }
            .signature-text {
                text-align: center;
                font-style: italic;
                color: #666;
                font-size: 7pt;
                margin-bottom: 3px;
            }
            .footer-info {
                text-align: center;
                font-size: 6pt;
                color: #666;
                margin-top: 5px;
            }
            .processus-cell {
                font-size: 6.5pt;
                line-height: 1.0;
                text-align: left !important;
            }
            .observations-cell {
                font-size: 6.5pt;
                line-height: 1.0;
                text-align: left !important;
            }
        }
        
        /* Styles pour l'écran */
        @media screen {
            body {
                font-family: 'Candara', Arial, sans-serif;
                font-size: 11px;
                line-height: 1.2;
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
                min-height: 210mm;
            }
            .table {
                border-collapse: collapse;
                width: 100%;
                margin-bottom: 10px;
            }
            .table-bordered {
                border: 1px solid #000;
            }
            .table-bordered th,
            .table-bordered td {
                border: 1px solid #000;
                padding: 4px;
                vertical-align: top;
                text-align: center;
            }
            .table th {
                background-color: #d9e2f3;
                font-weight: bold;
                text-align: center;
                color: #000;
            }
            .section-title {
                background-color: #03224c;
                color: white;
                padding: 6px 12px;
                margin: 12px 0 8px 0;
                font-weight: bold;
                border-radius: 3px;
            }
            .header-image {
                width: 100%;
                max-height: 80px;
                object-fit: contain;
                margin-bottom: 5px;
            }
            .document-title {
                font-size: 16pt;
                font-weight: bold;
                text-align: center;
                margin: 5px 0 10px 0;
                color: #03224c;
                text-transform: uppercase;
            }
            .periode-info {
                text-align: center;
                font-size: 12pt;
                font-weight: bold;
                color: #03224c;
                margin-bottom: 10px;
            }
            .document-reference {
                text-align: right;
                font-size: 9pt;
                color: #666;
                margin-bottom: 5px;
            }
            .legende-table {
                font-size: 8pt !important;
                margin-top: 10px;
            }
            
            .statut-realisé {
                background-color: #28a745;
                color: white;
                padding: 3px 8px;
                border-radius: 15px;
                font-weight: bold;
                display: inline-block;
                min-width: 80px;
            }
            
            .statut-planifié {
                background-color: #17a2b8;
                color: white;
                padding: 3px 8px;
                border-radius: 15px;
                font-weight: bold;
                display: inline-block;
                min-width: 80px;
            }
            
            .statut-non-réalisé {
                background-color: #dc3545;
                color: white;
                padding: 3px 8px;
                border-radius: 15px;
                font-weight: bold;
                display: inline-block;
                min-width: 80px;
            }
            
            .statut-non-planifié {
                background-color: #6c757d;
                color: white;
                padding: 3px 8px;
                border-radius: 15px;
                font-weight: bold;
                display: inline-block;
                min-width: 80px;
            }
            
            .signature-section {
                margin-top: 20px;
                padding-top: 15px;
                border-top: 1px solid #03224c;
            }
            .signature-line {
                border-bottom: 1px solid #000;
                width: 250px;
                margin: 25px auto 5px auto;
            }
            .signature-name {
                text-align: center;
                font-weight: bold;
                margin-top: 5px;
                font-size: 10pt;
            }
            .signature-text {
                text-align: center;
                font-style: italic;
                color: #666;
                font-size: 9pt;
                margin-bottom: 5px;
            }
            .footer-info {
                text-align: center;
                font-size: 8pt;
                color: #666;
                margin-top: 10px;
            }
            .processus-cell {
                font-size: 8.5pt;
                line-height: 1.1;
                text-align: left !important;
            }
            .observations-cell {
                font-size: 8.5pt;
                line-height: 1.1;
                text-align: left !important;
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
        .col-annee {
            width: 5%;
        }
        .col-type {
            width: 10%;
        }
        .col-systeme {
            width: 8%;
        }
        .col-criteres {
            width: 12%;
        }
        .col-processus {
            width: 15%;
        }
        .col-auditeurs {
            width: 8%;
        }
        .col-frequence {
            width: 6%;
        }
        .col-periode {
            width: 6%;
        }
        .col-statut {
            width: 7%;
        }
        .col-observations {
            width: 23%;
        }
        .legende-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 5px;
            font-size: 8pt;
        }
        .legende-item {
            margin-bottom: 3px;
        }
        .legende-code {
            font-weight: bold;
            color: #03224c;
        }
        .abreviation-grid {
            display: inline-block;
            margin-left: 20px;
        }
        .abreviation-item {
            display: inline-block;
            margin-right: 15px;
        }
    </style>
</head>
<body>
    <div class="document-border">
        <!-- Boutons d'action (masqués à l'impression) -->
        <div class="no-print mb-2 text-center">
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
        <img src="login-form/images/ENTETE_programme_audit.jpg" alt="En-tête ANAC" class="header-image">

        <!-- <div class="document-title">PROGRAMME D'AUDITS</div>
         -->
        <?php if (!empty($anneeDebut) && !empty($anneeFin)): ?>
            <div class="periode-info">Période : <?php echo htmlspecialchars($anneeDebut); ?> - <?php echo htmlspecialchars($anneeFin); ?></div>
        <?php elseif (!empty($anneeDebut)): ?>
            <div class="periode-info">Année : <?php echo htmlspecialchars($anneeDebut); ?></div>
        <?php elseif (!empty($anneeFin)): ?>
            <div class="periode-info">Année : <?php echo htmlspecialchars($anneeFin); ?></div>
        <?php else: ?>
            <div class="periode-info">Toutes les années</div>
        <?php endif; ?>

        <!-- Tableau des programmes d'audit -->
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th class="col-annee">Année</th>
                    <th class="col-type">Type d'audit</th>
                    <th class="col-systeme">Système concerné</th>
                    <th class="col-criteres">Critères d'audit</th>
                    <th class="col-processus">Processus concerné</th>
                    <th class="col-auditeurs">Auditeurs</th>
                    <th class="col-frequence">Fréquence</th>
                    <th class="col-periode">Période</th>
                    <th class="col-statut">Statut</th>
                    <th class="col-observations">Observations</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($programmes)): ?>
                    <tr>
                        <td colspan="10" class="text-center">Aucun programme d'audit trouvé pour la période sélectionnée.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($programmes as $pa): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($pa['annee']); ?></td>
                            <td><?php echo htmlspecialchars($pa['type_audit']); ?></td>
                            <td><?php echo htmlspecialchars($pa['systeme_concerne']); ?></td>
                            <td class="text-left"><?php echo nl2br(htmlspecialchars($pa['criteres_audit'])); ?></td>
                            <td class="processus-cell"><?php echo nl2br(htmlspecialchars($pa['processus_concerne'])); ?></td>
                            <td><?php echo htmlspecialchars($pa['auditeurs']); ?></td>
                            <td><?php echo htmlspecialchars($pa['frequence']); ?></td>
                            <td><?php echo htmlspecialchars($pa['periode']); ?></td>
                            <td>
                                <?php 
                                $statut = $pa['statut'];
                                $statutClass = '';
                                $styleInline = '';
                                
                                if ($statut == 'Réalisé') {
                                    $statutClass = 'statut-realisé';
                                    $styleInline = 'background-color: #28a745; color: white; padding: 3px 8px; border-radius: 15px; font-weight: bold; display: inline-block; min-width: 80px;';
                                } elseif ($statut == 'Planifié') {
                                    $statutClass = 'statut-planifié';
                                    $styleInline = 'background-color: #17a2b8; color: white; padding: 3px 8px; border-radius: 15px; font-weight: bold; display: inline-block; min-width: 80px;';
                                } elseif ($statut == 'Non réalisé') {
                                    $statutClass = 'statut-non-réalisé';
                                    $styleInline = 'background-color: #dc3545; color: white; padding: 3px 8px; border-radius: 15px; font-weight: bold; display: inline-block; min-width: 80px;';
                                } elseif ($statut == 'Non Planifié') {
                                    $statutClass = 'statut-non-planifié';
                                    $styleInline = 'background-color: #6c757d; color: white; padding: 3px 8px; border-radius: 15px; font-weight: bold; display: inline-block; min-width: 80px;';
                                } else {
                                    $styleInline = 'background-color: #f8f9fa; color: #212529; padding: 3px 8px; border-radius: 15px; font-weight: bold; display: inline-block; min-width: 80px;';
                                }
                                
                                echo "<span class='$statutClass' style='$styleInline'>" . htmlspecialchars($statut) . "</span>";
                                ?>
                            </td>
                            <td class="observations-cell"><?php echo nl2br(htmlspecialchars($pa['observations'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Légende -->
        <div class="section-title mt-2">Légende:</div>
        <div class="legende-grid mb-2">
            <?php foreach ($legendeProcessus as $code => $description): ?>
                <div class="legende-item">
                    <span class="legende-code"><?php echo $code; ?></span>: <?php echo $description; ?>
                </div>
            <?php endforeach; ?>
        </div>
        
        <div class="mt-1 mb-2">
            <?php foreach ($abreviations as $abrev => $description): ?>
                <div class="abreviation-item">
                    <span class="legende-code"><?php echo $abrev; ?></span>: <?php echo $description; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Section Signature -->
        <div class="signature-section">
            <div class="signature-line"></div>
            <div class="signature-text">Directeur Général</div>
            <br><br>
            <div class="signature-name">Le Général de Division Eric Tristan Franck MOUSSAVOU</div>
        </div>

        <!-- Pied de page -->
        <div class="footer-info mt-2">
            Page 1 sur 1 - Document généré le <?php echo date('d/m/Y à H:i'); ?> depuis QLOG<br>
            Code : QM‐QUA‐M2‐I‐I‐040 - Version 01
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