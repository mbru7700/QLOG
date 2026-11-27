<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

// Récupérer l'année depuis le paramètre GET
$annee = isset($_GET['annee']) ? (int)$_GET['annee'] : date('Y');

// Vérifier si l'année est programmée
$checkStmt = $pdo->prepare("SELECT COUNT(*) FROM programme_audit_smq WHERE annee = ?");
$checkStmt->execute([$annee]);
$anneeEstProgrammee = $checkStmt->fetchColumn() > 0;

if (!$anneeEstProgrammee) {
    die("<div class='alert alert-danger text-center'>L'année $annee n'est pas programmée dans le programme d'audit.</div>");
}

// Récupérer les données du planning pour l'année sélectionnée
$sql = "SELECT 
            pa.semaine,
            pa.mois,
            ps.codeprocessus
        FROM planning_audit_smq pa
        INNER JOIN processus_smq ps ON pa.idprocessus = ps.idprocessus
        WHERE pa.annee = ?
        ORDER BY pa.semaine, ps.codeprocessus";

$stmt = $pdo->prepare($sql);
$stmt->execute([$annee]);
$planningData = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Organiser les données par mois et par semaine
$planningParMois = [];
foreach ($planningData as $data) {
    $mois = (int)$data['mois'];
    $semaine = (int)$data['semaine'];
    $processus = $data['codeprocessus'];
    
    if (!isset($planningParMois[$mois])) {
        $planningParMois[$mois] = [];
    }
    if (!isset($planningParMois[$mois][$semaine])) {
        $planningParMois[$mois][$semaine] = [];
    }
    $planningParMois[$mois][$semaine][] = $processus;
}

// Définir les mois et les couleurs
$mois = [
    1  => ['nom' => 'JANVIER',   'couleur' => '#d4f1f4'],
    2  => ['nom' => 'FEVRIER',   'couleur' => '#d4f4e1'],
    3  => ['nom' => 'MARS',      'couleur' => '#f9f4d4'],
    4  => ['nom' => 'AVRIL',     'couleur' => '#f9e1d4'],
    5  => ['nom' => 'MAI',       'couleur' => '#e8d4f9'],
    6  => ['nom' => 'JUIN',      'couleur' => '#f9d4e7'],
    7  => ['nom' => 'JUILLET',   'couleur' => '#e1d4f9'],
    8  => ['nom' => 'AOUT',      'couleur' => '#d4f9f4'],
    9  => ['nom' => 'SEPTEMBRE', 'couleur' => '#f4f9d4'],
    10 => ['nom' => 'OCTOBRE',   'couleur' => '#f9d4d4'],
    11 => ['nom' => 'NOVEMBRE',  'couleur' => '#d4f9e7'],
    12 => ['nom' => 'DECEMBRE',  'couleur' => '#f4d4f9']
];

// Générer les semaines pour chaque mois (logique visuelle)
$semainesParMois = [
    1  => range(1, 5),    // Janvier: S01-S05
    2  => range(6, 9),    // Février: S06-S09
    3  => range(10, 14),  // Mars: S10-S14
    4  => range(15, 18),  // Avril: S15-S18
    5  => range(19, 22),  // Mai: S19-S22
    6  => range(23, 26),  // Juin: S23-S26
    7  => range(27, 31),  // Juillet: S27-S31
    8  => range(32, 35),  // Août: S32-S35
    9  => range(36, 39),  // Septembre: S36-S39
    10 => range(40, 44),  // Octobre: S40-S44
    11 => range(45, 48),  // Novembre: S45-S48
    12 => range(49, 53)   // Décembre: S49-S53
];

// Légende des processus (correspondant au modèle PDF)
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
    'R2-12' => 'Délivrer une autorisation de survol et/ou d\'atterrisage',
    'R3' => 'Surveiller l\'activité des opérateurs du secteur aérien',
    'R4' => 'Former le personnel des opérateurs du secteur aérien',
    'S1' => 'Gérer le capital humain',
    'S2' => 'Maîtriser le système d\'information',
    'S3' => 'Maîtriser les infrastructures et l\'environnement de travail',
    'S4' => 'Gérer les fournisseurs et les prestataires',
    'S5' => 'Gérer la facturation, le recouvrement, l\'exécution des dépenses et Comptabiliser les opérations'
];
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Planning Annuel d'Audits - ANAC</title>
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
                size: A3 landscape;
                margin: 5mm 5mm;
            }
            body {
                margin: 0;
                padding: 0;
                font-family: 'Candara', Arial, sans-serif;
                font-size: 9pt;
                line-height: 1.0;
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
                min-height: 280mm;
                max-height: 280mm;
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
                padding: 3px 4px;
                vertical-align: top;
                line-height: 0.9;
                text-align: center;
                height: 20px;
                min-width: 25px;
            }
            .table th {
                background-color: #d9e2f3 !important;
                font-weight: bold;
                text-align: center;
                color: #000;
                font-size: 7pt;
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
                margin: 3px 0 5px 0;
                color: #03224c;
                text-transform: uppercase;
            }
            .annee-info {
                text-align: center;
                font-size: 12pt;
                font-weight: bold;
                color: #03224c;
                margin-bottom: 8px;
            }
            .document-info {
                font-size: 8pt;
                color: #666;
                margin-bottom: 3px;
            }
            .document-code {
                position: absolute;
                top: 15px;
                left: 15px;
                font-size: 8pt;
                color: #666;
            }
            .document-version {
                position: absolute;
                top: 15px;
                right: 15px;
                font-size: 8pt;
                color: #666;
            }
            .document-date {
                position: absolute;
                top: 30px;
                right: 15px;
                font-size: 8pt;
                color: #666;
            }
            .semaine-header {
                font-weight: bold;
                background-color: #f8f9fa;
                width: 40px;
                font-size: 8pt;
            }
            .processus-header {
                font-weight: bold;
                background-color: #03224c;
                color: black;
                font-size: 8pt;
            }
            .processus-cell {
                font-size: 7pt;
                line-height: 1.0;
                text-align: center;
                word-wrap: break-word;
                min-height: 40px;
                vertical-align: middle;
            }
            .signature-section {
                margin-top: 15px;
                padding-top: 10px;
                border-top: 1px solid #03224c;
                page-break-inside: avoid;
                position: relative;
                font-size: 9pt;
            }
            .signature-line {
                border-bottom: 1px solid #000;
                width: 200px;
                margin: 15px auto 3px auto;
            }
            .signature-name {
                text-align: center;
                font-weight: bold;
                margin-top: 3px;
                font-size: 9pt;
            }
            .signature-text {
                text-align: center;
                font-style: italic;
                color: #666;
                font-size: 8pt;
                margin-bottom: 3px;
            }
            .footer-info {
                text-align: center;
                font-size: 7pt;
                color: #666;
                margin-top: 8px;
            }
            .legende-grid {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
                gap: 5px;
                font-size: 7pt;
                margin-top: 10px;
            }
            .legende-item {
                margin-bottom: 3px;
            }
            .legende-code {
                font-weight: bold;
                color: #03224c;
            }
            .mois-header {
                font-weight: bold;
                font-size: 9pt;
                text-align: center;
                vertical-align: middle;
            }
            .empty-cell {
                background-color: #f5f5f5;
            }
            .processus-row {
                min-height: 40px;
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
                max-width: 420mm;
                margin: 0 auto;
                box-shadow: 0 0 15px rgba(0,0,0,0.2);
                min-height: 297mm;
                position: relative;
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
                padding: 5px 6px;
                vertical-align: top;
                text-align: center;
                height: 25px;
                min-width: 30px;
            }
            .table th {
                background-color: #d9e2f3;
                font-weight: bold;
                text-align: center;
                color: #000;
            }
            .header-image {
                width: 100%;
                max-height: 100px;
                object-fit: contain;
                margin-bottom: 10px;
            }
            .document-title {
                font-size: 20pt;
                font-weight: bold;
                text-align: center;
                margin: 5px 0 10px 0;
                color: #03224c;
                text-transform: uppercase;
            }
            .annee-info {
                text-align: center;
                font-size: 16pt;
                font-weight: bold;
                color: #03224c;
                margin-bottom: 15px;
            }
            .document-info {
                font-size: 10pt;
                color: #666;
                margin-bottom: 5px;
            }
            .document-code {
                position: absolute;
                top: 20px;
                left: 20px;
                font-size: 10pt;
                color: #666;
            }
            .document-version {
                position: absolute;
                top: 20px;
                right: 20px;
                font-size: 10pt;
                color: #666;
            }
            .document-date {
                position: absolute;
                top: 40px;
                right: 20px;
                font-size: 10pt;
                color: #666;
            }
            .semaine-header {
                font-weight: bold;
                background-color: #f8f9fa;
                width: 50px;
                font-size: 10pt;
            }
            .processus-header {
                font-weight: bold;
                background-color: #03224c;
                color: black;
                font-size: 10pt;
            }
            .processus-cell {
                font-size: 9pt;
                line-height: 1.1;
                text-align: center;
                word-wrap: break-word;
                min-height: 50px;
                vertical-align: middle;
            }
            .signature-section {
                margin-top: 20px;
                padding-top: 15px;
                border-top: 1px solid #03224c;
                position: relative;
                font-size: 11pt;
            }
            .signature-line {
                border-bottom: 1px solid #000;
                width: 250px;
                margin: 20px auto 5px auto;
            }
            .signature-name {
                text-align: center;
                font-weight: bold;
                margin-top: 5px;
                font-size: 11pt;
            }
            .signature-text {
                text-align: center;
                font-style: italic;
                color: #666;
                font-size: 10pt;
                margin-bottom: 5px;
            }
            .footer-info {
                text-align: center;
                font-size: 9pt;
                color: #666;
                margin-top: 15px;
            }
            .legende-grid {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
                gap: 8px;
                font-size: 9pt;
                margin-top: 15px;
            }
            .legende-item {
                margin-bottom: 5px;
            }
            .legende-code {
                font-weight: bold;
                color: #03224c;
            }
            .mois-header {
                font-weight: bold;
                font-size: 11pt;
                text-align: center;
                vertical-align: middle;
            }
            .empty-cell {
                background-color: #f5f5f5;
            }
            .processus-row {
                min-height: 50px;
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
        .w-100 {
            width: 100%;
        }
        .position-relative {
            position: relative;
        }
        .position-absolute {
            position: absolute;
        }
        .table-container {
            overflow-x: auto;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="document-border position-relative">
        <!-- Informations du document -->
        <div class="document-code">Code : QM‐QUA‐M2‐I‐I‐041</div>
        <div class="document-version">Version : 01</div>
        <div class="document-date">Date : <?php echo date('d/m/Y'); ?></div>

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

        <!-- Image d'en-tête -->
        <img src="login-form/images/ENTETE_PLANNING_AUDIT.JPG" alt="En-tête Planning Audit ANAC" class="header-image">

        <!-- Titre principal -->
        <!-- <div class="document-title">PLANNING ANNUEL D'AUDITS</div> -->
        <div class="annee-info">Année : <?php echo $annee; ?></div>

        <!-- Tableau du planning -->
        <div class="table-container">
            <table class="table table-bordered">
                <thead>
                    <!-- Première ligne : En-tête des mois fusionnés -->
                    <tr>
                        <th rowspan="2" class="semaine-header">Semaine</th>
                        <?php
                        // Afficher les en-têtes de mois fusionnés
                        for ($m = 1; $m <= 12; $m++):
                            $nbSemaines = count($semainesParMois[$m]);
                        ?>
                            <th colspan="<?php echo $nbSemaines; ?>" class="mois-header" style="background-color: <?php echo $mois[$m]['couleur']; ?>;">
                                <?php echo $mois[$m]['nom']; ?>
                            </th>
                        <?php endfor; ?>
                    </tr>
                    <!-- Deuxième ligne : Numéros de semaine -->
                    <tr>
                        <?php
                        // Afficher les numéros de semaine sous chaque mois
                        for ($m = 1; $m <= 12; $m++):
                            foreach ($semainesParMois[$m] as $semaine):
                        ?>
                                <th style="background-color: <?php echo $mois[$m]['couleur']; ?>; font-size: 9pt;">
                                    S<?php echo str_pad($semaine, 2, '0', STR_PAD_LEFT); ?>
                                </th>
                        <?php
                            endforeach;
                        endfor;
                        ?>
                    </tr>
                </thead>
                <tbody>
                    <!-- Ligne des processus -->
                    <tr class="processus-row">
                        <td class="processus-header">Processus</td>
                        <?php
                        // Pour chaque mois et chaque semaine
                        for ($m = 1; $m <= 12; $m++):
                            foreach ($semainesParMois[$m] as $semaine):
                                $processusList = isset($planningParMois[$m][$semaine]) ? $planningParMois[$m][$semaine] : [];
                        ?>
                                <td class="processus-cell" style="background-color: <?php echo $mois[$m]['couleur']; ?>;">
                                    <?php
                                    if (!empty($processusList)) {
                                        echo implode('<br>', $processusList);
                                    } else {
                                        echo '&nbsp;';
                                    }
                                    ?>
                                </td>
                        <?php
                            endforeach;
                        endfor;
                        ?>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Légende -->
        <div class="mt-2 mb-1" style="font-weight: bold; font-size: 10pt; color: #03224c;">Légende:</div>
        <div class="legende-grid mb-2">
            <?php foreach ($legendeProcessus as $code => $description): ?>
                <div class="legende-item">
                    <span class="legende-code"><?php echo $code; ?></span>: <?php echo $description; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Section Signature -->
        <div class="signature-section">
            <div class="text-right" style="font-size: 10pt; margin-bottom: 10px;">
                Approuvé le <?php echo date('d/m/Y'); ?>
            </div>
            <div class="signature-line"></div>
            <div class="signature-text">Le Responsable de la Cellule qualité & Gestion sécurité</div>
            <div class="signature-name">Eric Thibaut MOUSSOUAMI MOUSSIROU</div>
        </div>

        <!-- Pied de page -->
        <div class="footer-info mt-2">
            Page 1 sur 1 - Document généré le <?php echo date('d/m/Y à H:i'); ?> depuis QLOG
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