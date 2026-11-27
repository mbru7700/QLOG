<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

if (isset($_GET['idfichesynthese']) && ctype_digit((string)$_GET['idfichesynthese'])) {
    $idfichesynthese = (int)$_GET['idfichesynthese'];

    // Récupérer les données principales (liaison par clé étrangère vers la répartition)
    $sql_main = "SELECT
                    f.*,
                    CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit,
                    p.nomag,
                    p.prenag,
                    DATE_FORMAT(f.date_realisation_audit, '%d/%m/%Y') AS date_formattee,
                    CONCAT(f.heure_debut_reali_audit, ' - ', f.heure_fin_reali_audit) AS periode_heure,
                    DATE_FORMAT(f.datesaizi, '%d/%m/%Y %H:%i') AS date_saisie_format,
                    ps.nomprocessus,
                    ps.codeprocessus,
                    pr.auditeur,
                    pr.exigence_audit
                FROM fiche_synthese_audit_smq f
                LEFT JOIN plan_audit_interne_smq pa ON pa.idplan_audit_interne = f.idplan_audit_interne
                LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
                LEFT JOIN user_smq p ON p.numat = f.numat
                LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idreparation_plan_audit = f.idreparation_plan_audit
                LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
                WHERE f.idfichesynthese = ?";

    $stmt_main = $pdo->prepare($sql_main);
    $stmt_main->execute([$idfichesynthese]);
    $fiche = $stmt_main->fetch(PDO::FETCH_ASSOC);

    if (!$fiche) {
        echo "<div class='alert alert-danger text-center'>Fiche de synthèse non trouvée.</div>";
        exit;
    }

    // Récupérer les données du bilan
    $sql_bilan = "SELECT * FROM fiche_synthese_audit_bilan_smq
                  WHERE idfichesynthese = ?";

    $stmt_bilan = $pdo->prepare($sql_bilan);
    $stmt_bilan->execute([$idfichesynthese]);
    $bilan = $stmt_bilan->fetch(PDO::FETCH_ASSOC);

    // Récupérer les données détaillées
    $sql_details = "SELECT
                        fs.typeconstant,
                        fs.saisir_pf,
                        fs.saisir_ps,
                        fs.exigence_ps,
                        fs.saisir_nc,
                        fs.exigence_nc,
                        fs.nouvo_risque_nc,
                        fs.preuve_nc
                    FROM fiche_synthese_audit_saisir_bilan_smq fs
                    LEFT JOIN fiche_synthese_audit_bilan_smq fb ON fb.idsaisir_synthese = fs.idsaisir_synthese
                    WHERE fb.idfichesynthese = ?
                    ORDER BY
                        CASE fs.typeconstant
                            WHEN 'PF' THEN 1
                            WHEN 'PA' THEN 2
                            WHEN 'PS' THEN 3
                            WHEN 'NC' THEN 4
                            ELSE 5
                        END,
                        fs.idsaisir_bilan";

    $stmt_details = $pdo->prepare($sql_details);
    $stmt_details->execute([$idfichesynthese]);
    $details = $stmt_details->fetchAll(PDO::FETCH_ASSOC);

    // Organiser les données par type
    $points_forts = array_filter($details, function($item) {
        return $item['typeconstant'] === 'PF' && !empty($item['saisir_pf']);
    });

    $points_amelioration = array_filter($details, function($item) {
        return $item['typeconstant'] === 'PA' && !empty($item['saisir_ps']);
    });

    $points_sensibles = array_filter($details, function($item) {
        return $item['typeconstant'] === 'PS' && !empty($item['saisir_ps']);
    });

    $non_conformites = array_filter($details, function($item) {
        return $item['typeconstant'] === 'NC' && !empty($item['saisir_nc']);
    });

    // Calcul des totaux pour le camembert
    $total_pf = count($points_forts);
    $total_pa = count($points_amelioration);
    $total_ps = count($points_sensibles);
    $total_nc = count($non_conformites);
    $total_constatations = $total_pf + $total_pa + $total_ps + $total_nc;

    // Calcul des pourcentages pour le camembert
    $pourcentage_pf = $total_constatations > 0 ? round(($total_pf / $total_constatations) * 100, 1) : 0;
    $pourcentage_pa = $total_constatations > 0 ? round(($total_pa / $total_constatations) * 100, 1) : 0;
    $pourcentage_ps = $total_constatations > 0 ? round(($total_ps / $total_constatations) * 100, 1) : 0;
    $pourcentage_nc = $total_constatations > 0 ? round(($total_nc / $total_constatations) * 100, 1) : 0;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fiche de Synthèse d'Audit - <?php echo htmlspecialchars($fiche['numero_audit']); ?></title>
    <link href="login-form/images/faviconLOGOANAC.ico" rel="icon">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Chart.js pour les graphiques -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Police Candara pour tout le document */
        @import url('https://fonts.googleapis.com/css2?family=Candara:wght@400;700&display=swap');

        * {
            font-family: 'Candara', Arial, sans-serif !important;
            box-sizing: border-box;
        }

        @media print {
            @page {
                size: A4;
                margin: 10mm 15mm;
            }
            body {
                margin: 0;
                padding: 0;
                font-family: 'Candara', Arial, sans-serif;
                font-size: 10pt;
                line-height: 1.3;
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
                padding: 10px;
                min-height: 275mm;
                overflow: hidden;
            }
            .table {
                border-collapse: collapse;
                width: 100%;
                margin-bottom: 8px;
                font-size: 9pt;
                page-break-inside: avoid;
            }
            .table-bordered {
                border: 1px solid #000;
            }
            .table-bordered th,
            .table-bordered td {
                border: 1px solid #000;
                padding: 4px 5px;
                vertical-align: top;
                line-height: 1.2;
            }
            .table th {
                background-color: #d9e2f3 !important;
                font-weight: bold;
                text-align: center;
                color: #000;
                font-size: 9pt;
            }
            .section-title {
                background-color: #03224c !important;
                color: white;
                padding: 6px 10px;
                margin: 10px 0 6px 0;
                font-weight: bold;
                font-size: 11pt;
                border-radius: 3px;
            }
            .sub-section-title {
                background-color: #e9ecef;
                padding: 4px 8px;
                margin: 8px 0 4px 0;
                font-weight: bold;
                font-size: 10pt;
                border-left: 4px solid #03224c;
            }
            .header-info {
                background-color: #f0f0f0;
                padding: 6px;
                border-radius: 4px;
                margin-bottom: 10px;
                border: 1px solid #ddd;
            }
            .footer-info {
                position: fixed;
                bottom: 0;
                width: 100%;
                text-align: center;
                font-size: 8pt;
                color: #666;
                border-top: 1px solid #ddd;
                padding-top: 5px;
            }
            .logo-header {
                width: 100%;
                max-height: 60px;
                object-fit: contain;
                margin-bottom: 5px;
            }
            .processus-entete {
                text-align: center;
                background-color: #03224c !important;
                color: #fff !important;
                padding: 6px 10px;
                border-radius: 3px;
                margin: 0 0 8px 0;
                font-weight: bold;
                font-size: 11pt;
                text-transform: uppercase;
            }
            /* Styles pour les graphiques en impression */
            .pie-chart-container {
                width: 200px;
                height: 200px;
                position: relative;
                margin: 0 auto;
            }
            .donut-center {
                position: absolute;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                text-align: center;
                z-index: 10;
            }
            .donut-total {
                font-size: 24pt;
                font-weight: bold;
                color: #03224c;
                line-height: 1;
            }
            .donut-label {
                font-size: 10pt;
                color: #666;
                margin-top: 5px;
            }
        }

        /* Styles pour l'écran */
        @media screen {
            body {
                font-family: 'Candara', Arial, sans-serif;
                font-size: 12px;
                line-height: 1.4;
                margin: 20px;
                background-color: #f5f5f5;
            }
            .document-border {
                border: 2px solid #03224c;
                padding: 20px;
                background: white;
                max-width: 210mm;
                margin: 0 auto;
                box-shadow: 0 0 20px rgba(0,0,0,0.2);
                min-height: 297mm;
                position: relative;
            }
            .table {
                border-collapse: collapse;
                width: 100%;
                margin-bottom: 12px;
            }
            .table-bordered {
                border: 1px solid #000;
            }
            .table-bordered th,
            .table-bordered td {
                border: 1px solid #000;
                padding: 6px;
                vertical-align: top;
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
                padding: 8px 12px;
                margin: 15px 0 10px 0;
                font-weight: bold;
                border-radius: 4px;
            }
            .sub-section-title {
                background-color: #f8f9fa;
                padding: 6px 10px;
                margin: 12px 0 6px 0;
                font-weight: bold;
                border-left: 4px solid #03224c;
            }
            .header-info {
                background-color: #f8f9fa;
                padding: 10px;
                border-radius: 6px;
                margin-bottom: 15px;
                border-left: 4px solid #03224c;
            }
            .footer-info {
                text-align: center;
                font-size: 9pt;
                color: #666;
                margin-top: 20px;
                padding-top: 10px;
                border-top: 1px solid #ddd;
            }
            .logo-header {
                width: 100%;
                max-height: 70px;
                object-fit: contain;
                margin-bottom: 10px;
            }
            .processus-entete {
                text-align: center;
                background-color: #03224c;
                color: #fff;
                padding: 8px 12px;
                border-radius: 4px;
                margin: 0 0 12px 0;
                font-weight: bold;
                font-size: 13pt;
                text-transform: uppercase;
            }
            /* Styles pour les graphiques à l'écran */
            .pie-chart-container {
                width: 280px;
                height: 280px;
                position: relative;
                margin: 0 auto;
            }
            .donut-center {
                position: absolute;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                text-align: center;
                z-index: 10;
                background: white;
                border-radius: 50%;
                width: 120px;
                height: 120px;
                display: flex;
                flex-direction: column;
                justify-content: center;
                align-items: center;
                box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            }
            .donut-total {
                font-size: 36pt;
                font-weight: bold;
                color: #03224c;
                line-height: 1;
            }
            .donut-label {
                font-size: 12pt;
                color: #666;
                margin-top: 5px;
                font-weight: bold;
            }
        }

        /* Styles communs */
        .document-title {
            font-size: 18pt;
            font-weight: bold;
            text-align: center;
            margin: 5px 0 10px 0;
            color: #03224c;
            text-transform: uppercase;
            border-bottom: 2px solid #03224c;
            padding-bottom: 8px;
        }
        .document-reference {
            text-align: right;
            font-size: 9pt;
            color: #666;
            margin-bottom: 5px;
        }
        .audit-info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-bottom: 15px;
            padding: 10px;
            background-color: #f8f9fa;
            border-radius: 4px;
            font-size: 10pt;
            border: 1px solid #dee2e6;
        }
        .audit-info-item {
            margin-bottom: 4px;
        }
        .audit-info-label {
            font-weight: bold;
            color: #03224c;
            display: block;
            font-size: 10pt;
        }
        .audit-info-value {
            font-weight: bold;
            color: #000;
            font-size: 10pt;
        }
        .personnes-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 15px;
        }
        .personnes-column {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        .personnes-column h6 {
            background-color: #03224c;
            color: white;
            padding: 6px;
            margin: -10px -10px 10px -10px;
            border-radius: 4px 4px 0 0;
            text-align: center;
        }
        .personnes-list {
            list-style-type: none;
            padding-left: 0;
            margin: 0;
        }
        .personnes-list li {
            padding: 3px 0;
            border-bottom: 1px dashed #eee;
            font-size: 10pt;
        }
        .personnes-list li:last-child {
            border-bottom: none;
        }
        .bilan-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-bottom: 15px;
        }
        .bilan-item {
            text-align: center;
            padding: 10px;
            border-radius: 5px;
            font-weight: bold;
        }
        .bilan-pf {
            background-color: #d4edda;
            color: #155724;
            border: 2px solid #c3e6cb;
        }
        .bilan-pa {
            background-color: #e2e3e5;
            color: #383d41;
            border: 2px solid #d6d8db;
        }
        .bilan-ps {
            background-color: #fff3cd;
            color: #856404;
            border: 2px solid #ffeaa7;
        }
        .bilan-nc {
            background-color: #f8d7da;
            color: #721c24;
            border: 2px solid #f5c6cb;
        }
        .bilan-number {
            font-size: 24pt;
            font-weight: bold;
            display: block;
            margin-bottom: 5px;
        }
        .bilan-label {
            font-size: 10pt;
            text-transform: uppercase;
        }

        /* Styles pour la section de répartition */
        .repartition-section {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            border: 2px solid #03224c;
        }
        .repartition-title {
            font-size: 14pt;
            font-weight: bold;
            color: #03224c;
            text-align: center;
            margin-bottom: 15px;
            padding-bottom: 8px;
            border-bottom: 2px dashed #03224c;
        }
        .repartition-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            align-items: center;
        }
        .legend-container {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
        }
        .legend-item {
            display: flex;
            align-items: center;
            padding: 8px 12px;
            border-radius: 6px;
            margin-bottom: 5px;
            transition: transform 0.2s;
        }
        .legend-item:hover {
            transform: translateX(5px);
        }
        .legend-color {
            width: 20px;
            height: 20px;
            border-radius: 4px;
            margin-right: 10px;
            border: 2px solid white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .legend-text {
            flex-grow: 1;
            font-weight: bold;
        }
        .legend-count {
            font-size: 16pt;
            font-weight: bold;
            margin-left: 10px;
        }
        .legend-percentage {
            font-size: 11pt;
            color: #666;
            margin-left: 5px;
        }
        .points-list {
            list-style-type: none;
            padding-left: 0;
            margin: 0;
        }
        .points-list li {
            padding: 5px 0 5px 20px;
            border-bottom: 1px solid #eee;
            position: relative;
            font-size: 10pt;
        }
        .points-list li:before {
            content: counter(item) ") ";
            counter-increment: item;
            position: absolute;
            left: 0;
            font-weight: bold;
            color: #03224c;
        }
        .ps-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        .ps-table th,
        .ps-table td {
            border: 1px solid #000;
            padding: 6px;
            vertical-align: top;
            font-size: 9.5pt;
        }
        .ps-table th {
            background-color: #e9ecef;
            font-weight: bold;
            text-align: center;
        }
        .nc-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
            font-size: 9pt;
        }
        .nc-table th,
        .nc-table td {
            border: 1px solid #000;
            padding: 5px;
            vertical-align: top;
        }
        .nc-table th {
            background-color: #e9ecef;
            font-weight: bold;
            text-align: center;
        }
        .page-number {
            text-align: center;
            font-size: 9pt;
            color: #666;
            margin-top: 10px;
        }
        .signature-section {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #03224c;
            page-break-inside: avoid;
        }
        .signature-line {
            border-bottom: 1px solid #000;
            width: 200px;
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
        .text-center {
            text-align: center;
        }
        .text-right {
            text-align: right;
        }
        .mb-2 {
            margin-bottom: 15px;
        }
        .mt-2 {
            margin-top: 15px;
        }
        .checkmark {
            color: #28a745;
            font-size: 16pt;
        }
        .auditeur-box {
            background-color: #f8f9fa;
            padding: 8px;
            border-radius: 4px;
            margin-bottom: 10px;
            border-left: 3px solid #03224c;
        }
        /* Graphique horizontal pour répartition */
        .bar-chart-container {
            margin-top: 15px;
        }
        .bar-chart {
            height: 30px;
            border-radius: 15px;
            overflow: hidden;
            background: #f0f0f0;
            margin-bottom: 10px;
            box-shadow: inset 0 2px 5px rgba(0,0,0,0.1);
        }
        .bar-segment {
            height: 100%;
            display: inline-block;
            transition: width 0.5s ease;
        }
        .bar-labels {
            display: flex;
            justify-content: space-between;
            font-size: 9pt;
            font-weight: bold;
            margin-top: 5px;
        }
        .bar-label-item {
            text-align: center;
            flex: 1;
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

        <!-- Page 1 -->
        <div id="page1">
            <!-- En-tête avec logo -->
            <div class="text-center mb-2">
                <img src="login-form/images/ENTETE_FICHE_SYNTHESE_AUDIT.JPG" alt="En-tête ANAC" class="logo-header">
            </div>

            <!-- Section: Enregistrement et Processus -->
            <div class="section-title">
                <i class="fas fa-file-alt"></i> ENREGISTREMENT
            </div>

            <div class="audit-info-grid">
                <div class="audit-info-item">
                    <span class="audit-info-label">N° Audit:</span>
                    <span class="audit-info-value"><?php echo htmlspecialchars($fiche['numero_audit']); ?></span>
                </div>
                <div class="audit-info-item">
                    <span class="audit-info-label">Date réalisation:</span>
                    <span class="audit-info-value"><?php echo htmlspecialchars($fiche['date_formattee']); ?></span>
                </div>
                <div class="audit-info-item">
                    <span class="audit-info-label">Processus/Activité:</span>
                    <span class="audit-info-value">
                        <?php
                        if (!empty($fiche['nomprocessus'])) {
                            echo htmlspecialchars($fiche['codeprocessus'] . ' - ' . $fiche['nomprocessus']);
                        } else {
                            echo 'Activité spécifique';
                        }
                        ?>
                    </span>
                </div>
                <div class="audit-info-item">
                    <span class="audit-info-label">Durée audit:</span>
                    <span class="audit-info-value"><?php echo htmlspecialchars($fiche['periode_heure']); ?></span>
                </div>
            </div>

            <!-- Section: Personnes rencontrées -->
            <div class="section-title">
                <i class="fas fa-users"></i> PERSONNES RENCONTRÉES
            </div>

            <?php if ($bilan): ?>
            <div class="personnes-grid">
                <div class="personnes-column">
                    <h6>Nom et prénom</h6>
                    <ul class="personnes-list">
                        <?php
                        $personnes = isset($bilan['personne_rencontre']) ? explode(', ', $bilan['personne_rencontre']) : [];
                        foreach ($personnes as $personne):
                            if (!empty(trim($personne))):
                        ?>
                            <li><?php echo htmlspecialchars(trim($personne)); ?></li>
                        <?php
                            endif;
                        endforeach;
                        ?>
                    </ul>
                </div>
                <div class="personnes-column">
                    <h6>Fonction</h6>
                    <ul class="personnes-list">
                        <?php
                        $fonctions = isset($bilan['fonction']) ? explode(', ', $bilan['fonction']) : [];
                        foreach ($fonctions as $fonction):
                            if (!empty(trim($fonction))):
                        ?>
                            <li><?php echo htmlspecialchars(trim($fonction)); ?></li>
                        <?php
                            endif;
                        endforeach;
                        ?>
                    </ul>
                </div>
            </div>
            <?php endif; ?>

            <!-- Section: Équipe d'audit -->
            <div class="section-title">
                <i class="fas fa-user-check"></i> ÉQUIPE D'AUDIT
            </div>

            <div class="auditeur-box mb-3">
                <strong>Auditeur(s) Responsable(s):</strong><br>
                <?php
                if (!empty($fiche['auditeur'])) {
                    echo htmlspecialchars($fiche['auditeur']);
                } else {
                    echo 'Non spécifié';
                }
                ?>
            </div>

            <div class="auditeur-box mb-3">
                <strong>Référentiel(s) d'audit:</strong><br>
                <?php if ($bilan && !empty($bilan['referentiel_audit'])): ?>
                    <div style="margin-left: 20px;">
                        <i class="fas fa-check checkmark"></i> <strong>ISO 9001 : 2015</strong><br>
                        <?php echo nl2br(htmlspecialchars($bilan['referentiel_audit'])); ?>
                    </div>
                <?php else: ?>
                    <div style="margin-left: 20px;">
                        <i class="fas fa-check checkmark"></i> <strong>ISO 9001 : 2015</strong><br>
                        Autre(s) norme(s) / Référentiel(s): <?php echo !empty($fiche['exigence_audit']) ? htmlspecialchars($fiche['exigence_audit']) : 'À définir'; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Section: Bilan Audit -->
            <div class="section-title">
                <i class="fas fa-chart-bar"></i> BILAN AUDIT
            </div>

            <div class="bilan-grid mb-4">
                <div class="bilan-item bilan-pf">
                    <span class="bilan-number"><?php echo (int)$fiche['nbre_pf']; ?></span>
                    <span class="bilan-label">Point(s) fort(s)</span>
                </div>
                <div class="bilan-item bilan-pa">
                    <span class="bilan-number"><?php echo (int)$fiche['nbre_pa']; ?></span>
                    <span class="bilan-label">Piste(s) d'amélioration</span>
                </div>
                <div class="bilan-item bilan-ps">
                    <span class="bilan-number"><?php echo (int)$fiche['nbre_ps']; ?></span>
                    <span class="bilan-label">Point(s) sensible(s)</span>
                </div>
                <div class="bilan-item bilan-nc">
                    <span class="bilan-number"><?php echo (int)$fiche['nbre_nc']; ?></span>
                    <span class="bilan-label">Non-conformité(s)</span>
                </div>
            </div>

            <!-- Section: Répartition des Constatations -->
            <div class="section-title">
                <i class="fas fa-chart-pie"></i> RÉPARTITION DES CONSTATATIONS
            </div>

            <div class="repartition-section">
                <div class="repartition-title">
                    <i class="fas fa-chart-pie"></i> ANALYSE DES CONSTATATIONS
                </div>

                <div class="repartition-container">
                    <!-- Camembert -->
                    <div>
                        <div class="pie-chart-container">
                            <canvas id="constatationsChart"></canvas>
                            <div class="donut-center">
                                <div class="donut-total"><?php echo $total_constatations; ?></div>
                                <div class="donut-label">Total</div>
                            </div>
                        </div>
                    </div>

                    <!-- Légende -->
                    <div class="legend-container">
                        <div class="legend-item" style="background-color: rgba(40, 167, 69, 0.1); border-left: 4px solid #28a745;">
                            <div class="legend-color" style="background-color: #28a745;"></div>
                            <div class="legend-text">Points Forts (PF)</div>
                            <div class="legend-count"><?php echo $total_pf; ?></div>
                            <div class="legend-percentage">(<?php echo $pourcentage_pf; ?>%)</div>
                        </div>

                        <div class="legend-item" style="background-color: rgba(108, 117, 125, 0.1); border-left: 4px solid #6c757d;">
                            <div class="legend-color" style="background-color: #6c757d;"></div>
                            <div class="legend-text">Pistes d'Amélioration (PA)</div>
                            <div class="legend-count"><?php echo $total_pa; ?></div>
                            <div class="legend-percentage">(<?php echo $pourcentage_pa; ?>%)</div>
                        </div>

                        <div class="legend-item" style="background-color: rgba(255, 193, 7, 0.1); border-left: 4px solid #ffc107;">
                            <div class="legend-color" style="background-color: #ffc107;"></div>
                            <div class="legend-text">Points Sensibles (PS)</div>
                            <div class="legend-count"><?php echo $total_ps; ?></div>
                            <div class="legend-percentage">(<?php echo $pourcentage_ps; ?>%)</div>
                        </div>

                        <div class="legend-item" style="background-color: rgba(220, 53, 69, 0.1); border-left: 4px solid #dc3545;">
                            <div class="legend-color" style="background-color: #dc3545;"></div>
                            <div class="legend-text">Non-Conformités (NC)</div>
                            <div class="legend-count"><?php echo $total_nc; ?></div>
                            <div class="legend-percentage">(<?php echo $pourcentage_nc; ?>%)</div>
                        </div>
                    </div>
                </div>

                <!-- Graphique horizontal -->
                <div class="bar-chart-container">
                    <div class="bar-chart">
                        <div class="bar-segment" style="width: <?php echo $pourcentage_pf; ?>%; background-color: #28a745;" title="Points Forts: <?php echo $pourcentage_pf; ?>%"></div>
                        <div class="bar-segment" style="width: <?php echo $pourcentage_pa; ?>%; background-color: #6c757d;" title="Pistes d'Amélioration: <?php echo $pourcentage_pa; ?>%"></div>
                        <div class="bar-segment" style="width: <?php echo $pourcentage_ps; ?>%; background-color: #ffc107;" title="Points Sensibles: <?php echo $pourcentage_ps; ?>%"></div>
                        <div class="bar-segment" style="width: <?php echo $pourcentage_nc; ?>%; background-color: #dc3545;" title="Non-Conformités: <?php echo $pourcentage_nc; ?>%"></div>
                    </div>
                    <div class="bar-labels">
                        <div class="bar-label-item" style="color: #28a745;">PF<br><?php echo $pourcentage_pf; ?>%</div>
                        <div class="bar-label-item" style="color: #6c757d;">PA<br><?php echo $pourcentage_pa; ?>%</div>
                        <div class="bar-label-item" style="color: #ffc107;">PS<br><?php echo $pourcentage_ps; ?>%</div>
                        <div class="bar-label-item" style="color: #dc3545;">NC<br><?php echo $pourcentage_nc; ?>%</div>
                    </div>
                </div>

                <!-- Résumé statistique -->
                <div class="mt-3" style="text-align: center; font-size: 10pt; color: #666; padding: 10px; background: white; border-radius: 5px; border: 1px dashed #ddd;">
                    <i class="fas fa-chart-line"></i> <strong>RÉSUMÉ STATISTIQUE :</strong>
                    L'audit a identifié un total de <strong><?php echo $total_constatations; ?> constatations</strong>
                    réparties en <strong><?php echo $total_pf; ?> points forts</strong> (<?php echo $pourcentage_pf; ?>%),
                    <strong><?php echo $total_pa; ?> pistes d'amélioration</strong> (<?php echo $pourcentage_pa; ?>%),
                    <strong><?php echo $total_ps; ?> points sensibles</strong> (<?php echo $pourcentage_ps; ?>%)
                    et <strong><?php echo $total_nc; ?> non-conformités</strong> (<?php echo $pourcentage_nc; ?>%).
                </div>
            </div>

            <!-- Section: Les Points Forts -->
            <?php if (!empty($points_forts)): ?>
            <div class="section-title">
                <i class="fas fa-thumbs-up text-success"></i> LES POINTS FORTS
            </div>

            <ol class="points-list" style="counter-reset: item;">
                <?php
                foreach ($points_forts as $pf):
                    if (!empty(trim($pf['saisir_pf']))):
                ?>
                    <li><?php echo htmlspecialchars(trim($pf['saisir_pf'])); ?></li>
                <?php
                    endif;
                endforeach;
                ?>
            </ol>
            <?php endif; ?>

        </div><!-- Fin Page 1 -->

        <!-- Saut de page pour impression -->
        <div class="page-break"></div>

        <!-- Page 2 -->
        <div id="page2">

            <!-- Suite des Points Forts (si plus de 7) -->
            <?php
            $total_pf = count($points_forts);
            if ($total_pf > 7):
                $points_forts_page2 = array_slice($points_forts, 7);
            ?>
            <div class="section-title">
                <i class="fas fa-thumbs-up text-success"></i> LES POINTS FORTS (suite)
            </div>

            <ol class="points-list" style="counter-reset: item 7;">
                <?php
                foreach ($points_forts_page2 as $pf):
                    if (!empty(trim($pf['saisir_pf']))):
                ?>
                    <li><?php echo htmlspecialchars(trim($pf['saisir_pf'])); ?></li>
                <?php
                    endif;
                endforeach;
                ?>
            </ol>
            <?php endif; ?>

            <!-- Section: Les Pistes d'Amélioration -->
            <?php if (!empty($points_amelioration)): ?>
            <div class="section-title">
                <i class="fas fa-chart-line text-secondary"></i> LES PISTES D'AMÉLIORATION
            </div>

            <div class="alert alert-info mb-3">
                <i class="fas fa-info-circle"></i> <strong>Note:</strong> Pas d'obligation d'action corrective par l'audité
            </div>

            <ol class="points-list" style="counter-reset: item;">
                <?php
                foreach ($points_amelioration as $pa):
                    if (!empty(trim($pa['saisir_ps']))):
                ?>
                    <li><?php echo htmlspecialchars(trim($pa['saisir_ps'])); ?></li>
                <?php
                    endif;
                endforeach;
                ?>
            </ol>
            <?php endif; ?>

            <!-- Section: Les Points Sensibles -->
            <?php if (!empty($points_sensibles)): ?>
            <div class="section-title">
                <i class="fas fa-exclamation-triangle text-warning"></i> LES POINTS SENSIBLES
            </div>

            <div class="alert alert-warning mb-3">
                <i class="fas fa-exclamation-circle"></i> <strong>Note:</strong> Obligation d'action corrective par l'audité
            </div>

            <table class="ps-table">
                <thead>
                    <tr>
                        <th width="5%">N°</th>
                        <th width="55%">Le point sensible</th>
                        <th width="40%">Exigence</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $counter = 1;
                    foreach ($points_sensibles as $ps):
                        if (!empty(trim($ps['saisir_ps']))):
                    ?>
                    <tr>
                        <td class="text-center"><?php echo $counter; ?></td>
                        <td><?php echo htmlspecialchars(trim($ps['saisir_ps'])); ?></td>
                        <td><?php echo !empty($ps['exigence_ps']) ? htmlspecialchars(trim($ps['exigence_ps'])) : '-'; ?></td>
                    </tr>
                    <?php
                            $counter++;
                        endif;
                    endforeach;
                    ?>
                </tbody>
            </table>
            <?php endif; ?>

            <div class="page-number text-center mt-4">
                Page 2/3
            </div>

        </div><!-- Fin Page 2 -->

        <!-- Saut de page pour impression -->
        <div class="page-break"></div>

        <!-- Page 3 -->
        <div id="page3">

            <!-- Section: Les Non-Conformités -->
            <?php if (!empty($non_conformites)): ?>
            <div class="document-title text-center mb-3">
                <i class="fas fa-file-alt"></i> FICHE DE SYNTHÈSE D'AUDIT INTERNE
            </div>

            <div class="section-title">
                <i class="fas fa-times-circle text-danger"></i> LES NON-CONFORMITÉS
            </div>

            <div class="alert alert-danger mb-3">
                <i class="fas fa-exclamation-circle"></i> <strong>Note:</strong> Avec obligation d'action corrective par l'audité
            </div>

            <table class="nc-table">
                <thead>
                    <tr>
                        <th width="5%">N°</th>
                        <th width="25%">Description de la Non-conformité</th>
                        <th width="15%">Exigence concernée</th>
                        <th width="15%">Activité ou procédure concernée</th>
                        <th width="20%">Nouveau risque ou opportunités</th>
                        <th width="20%">Preuve (spécimen)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $counter = 1;
                    foreach ($non_conformites as $nc):
                        if (!empty(trim($nc['saisir_nc']))):
                    ?>
                    <tr>
                        <td class="text-center"><?php echo $counter; ?></td>
                        <td><?php echo htmlspecialchars(trim($nc['saisir_nc'])); ?></td>
                        <td><?php echo !empty($nc['exigence_nc']) ? htmlspecialchars(trim($nc['exigence_nc'])) : '-'; ?></td>
                        <td>
                            <?php
                            if ($bilan && !empty($bilan['activite_audite'])) {
                                echo htmlspecialchars($bilan['activite_audite']);
                            } else {
                                echo '-';
                            }
                            ?>
                        </td>
                        <td><?php echo !empty($nc['nouvo_risque_nc']) ? htmlspecialchars(trim($nc['nouvo_risque_nc'])) : '-'; ?></td>
                        <td><?php echo !empty($nc['preuve_nc']) ? htmlspecialchars(trim($nc['preuve_nc'])) : '-'; ?></td>
                    </tr>
                    <?php
                            $counter++;
                        endif;
                    endforeach;
                    ?>
                </tbody>
            </table>

            <div class="alert alert-info mt-3">
                <i class="fas fa-info-circle"></i> <strong>Note:</strong> Les actions correctives sont reportées dans le plan d'amélioration.
            </div>
            <?php endif; ?>

            <!-- Section: Informations de saisie -->
            <div class="signature-section">
                <div class="audit-info-grid" style="grid-template-columns: 1fr;">
                    <div class="audit-info-item">
                        <span class="audit-info-label">Saisi par:</span>
                        <span class="audit-info-value"><?php echo htmlspecialchars($fiche['nomag'] . ' ' . $fiche['prenag']); ?></span>
                    </div>
                    <div class="audit-info-item">
                        <span class="audit-info-label">Date de saisie:</span>
                        <span class="audit-info-value"><?php echo htmlspecialchars($fiche['date_saisie_format']); ?></span>
                    </div>
                </div>

                <div class="signature-line"></div>
                <div class="signature-text">
                    Le chef d'equipe
                </div>
            </div>

            <div class="page-number text-center mt-4">
                Page 3/3
            </div>

            <!-- Pied de page -->
            <div class="footer-info">
                Document généré le <?php echo date('d/m/Y à H:i'); ?> depuis QLOG<br>
                Référence : QM-QUA-M2-F-I-033 Fiche de synthèse | Fiche ID: <?php echo str_pad($idfichesynthese, 6, '0', STR_PAD_LEFT); ?>
            </div>

        </div><!-- Fin Page 3 -->
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Font Awesome -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>

    <script>
        // Données pour le camembert
        const chartData = {
            labels: ['Points Forts', 'Pistes Amélioration', 'Points Sensibles', 'Non-Conformités'],
            datasets: [{
                data: [<?php echo $total_pf; ?>, <?php echo $total_pa; ?>, <?php echo $total_ps; ?>, <?php echo $total_nc; ?>],
                backgroundColor: [
                    'rgba(40, 167, 69, 0.8)',
                    'rgba(108, 117, 125, 0.8)',
                    'rgba(255, 193, 7, 0.8)',
                    'rgba(220, 53, 69, 0.8)'
                ],
                borderColor: [
                    '#28a745',
                    '#6c757d',
                    '#ffc107',
                    '#dc3545'
                ],
                borderWidth: 2,
                hoverOffset: 15
            }]
        };

        const chartConfig = {
            type: 'doughnut',
            data: chartData,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                const value = context.raw || 0;
                                const total = <?php echo $total_constatations; ?>;
                                const percentage = total > 0 ? Math.round((value / total) * 100) : 0;
                                return `${label}: ${value} (${percentage}%)`;
                            }
                        }
                    }
                },
                cutout: '65%',
                animation: {
                    animateScale: true,
                    animateRotate: true,
                    duration: 2000,
                    easing: 'easeOutQuart'
                }
            }
        };

        window.onload = function() {
            const ctx = document.getElementById('constatationsChart').getContext('2d');
            new Chart(ctx, chartConfig);

            <?php if (isset($_GET['autoprint']) && $_GET['autoprint'] == '1'): ?>
            setTimeout(function() { window.print(); }, 1000);
            <?php endif; ?>
        };

        document.addEventListener('DOMContentLoaded', function() {
            const barSegments = document.querySelectorAll('.bar-segment');
            barSegments.forEach(segment => {
                const originalWidth = segment.style.width;
                segment.style.width = '0%';
                setTimeout(() => { segment.style.width = originalWidth; }, 500);
            });
        });
    </script>
</body>
</html>
<?php
} else {
    echo "<div class='alert alert-danger text-center'>ID de fiche de synthèse non fourni ou invalide.</div>";
}
?>