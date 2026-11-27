<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

/* Fuseau horaire du Gabon (Africa/Libreville = UTC+1) */
date_default_timezone_set('Africa/Libreville');

require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

if (isset($_GET['idnotification_audit'])) {
    $idnotification_audit = $_GET['idnotification_audit'];

    $sql_notification = "SELECT
        na.idnotification_audit,
        na.numero_notif,
        DATE_FORMAT(na.date_notif, '%d/%m/%Y') AS date_notif,
        na.observation_notif,
        DATE_FORMAT(na.date_periode_debut, '%d/%m/%Y') AS date_periode_debut,
        DATE_FORMAT(na.date_periode_fin, '%d/%m/%Y') AS date_periode_fin,
        na.responsable_auditeurs AS responsable_auditeurs,
        na.objectif_audit,
        na.type_audits,
        na.annee_notif,
        p.nomag,
        p.prenag
    FROM notification_audit_smq na
    LEFT JOIN user_smq p
        ON p.numat = na.numat
    WHERE na.idnotification_audit = ?;";

    $stmt_notification = $pdo->prepare($sql_notification);
    $stmt_notification->execute([$idnotification_audit]);
    $notification = $stmt_notification->fetch(PDO::FETCH_ASSOC);

    if ($notification) {
        $sql_processus = "SELECT
            p.codeprocessus,
            p.nomprocessus,
            p.piloteprocessus,
            p.copiloteprocessus,
            p.sponsorprocessus
        FROM processus_notifier_audit_smq pna
        INNER JOIN processus_smq p ON p.idprocessus = pna.idprocessus
        WHERE pna.idnotification_audit = ?
        ORDER BY p.codeprocessus";
        $stmt_processus = $pdo->prepare($sql_processus);
        $stmt_processus->execute([$idnotification_audit]);
        $processus = $stmt_processus->fetchAll(PDO::FETCH_ASSOC);

        $sql_auditeurs = "SELECT
            ai.idauditer,
            ai.nomauditer,
            ai.prenomauditer,
            ai.qualification,
            ai.champsaudit AS champ_audit
        FROM auditeur_notifier_audit_smq ana
        INNER JOIN auditeur_interne_smq ai ON ai.idauditer = ana.idauditer
        WHERE ana.idnotification_audit = ?
        ORDER BY ai.nomauditer, ai.prenomauditer";
        $stmt_auditeurs = $pdo->prepare($sql_auditeurs);
        $stmt_auditeurs->execute([$idnotification_audit]);
        $auditeurs = $stmt_auditeurs->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fiche de Notification d'Audit - <?php echo htmlspecialchars($notification['numero_notif']); ?></title>
    <link href="login-form/images/faviconLOGOANAC.ico" rel="icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        /* Police Candara partout */
        @font-face {
            font-family: 'CandaraFallback';
            src: local('Candara'), local('Candara Regular');
            font-display: swap;
        }
        * {
            font-family: 'Candara', 'CandaraFallback', Arial, sans-serif !important;
            box-sizing: border-box;
        }

        /* ============================================================
           STYLES COMMUNS (ecran + impression)
           ============================================================ */
        .header-image {
            width: 100%;
            max-height: 80px;
            object-fit: contain;
            margin-bottom: 5px;
        }
        .document-title {
            font-size: 14pt;
            font-weight: bold;
            text-align: center;
            margin: 3px 0 8px 0;
            color: #03224c;
            text-transform: uppercase;
        }
        .audit-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 8px;
            margin-bottom: 10px;
            padding: 8px;
            background-color: #f8f9fa;
            border-radius: 3px;
            font-size: 9pt;
        }
        .audit-info-item { margin-bottom: 3px; }
        .audit-info-label {
            font-weight: bold;
            color: #03224c;
            display: block;
            font-size: 9pt;
        }
        .audit-info-value {
            font-weight: bold;
            color: #000;
            font-size: 9pt;
        }
        .objectifs-list {
            background-color: #f8f9fa;
            padding: 8px;
            border-radius: 3px;
            margin-bottom: 10px;
            border-left: 3px solid #03224c;
            font-size: 9pt;
        }
        .objectifs-list ul { margin: 0; padding-left: 15px; }
        .objectifs-list li { margin-bottom: 3px; line-height: 1.2; }
        .responsable-audit {
            background-color: #e8f4fd;
            padding: 6px 12px;
            border-radius: 3px;
            margin-bottom: 10px;
            font-weight: bold;
            border-left: 3px solid #03224c;
            font-size: 9pt;
        }
        .period-section {
            background-color: #f8f9fa;
            padding: 8px;
            border-radius: 3px;
            margin: 10px 0;
            text-align: center;
            font-weight: bold;
            font-size: 9pt;
        }
        .observation-box {
            border: 1px solid #ccc;
            padding: 5px 8px;
            min-height: 18px;
            margin-top: 2px;
            border-radius: 2px;
            background-color: #fafafa;
            font-size: 9pt;
            line-height: 1.3;
        }
        .footer-info {
            text-align: center;
            font-size: 7pt;
            color: #666;
            margin-top: 2px;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .mb-1 { margin-bottom: 5px; }
        .mb-2 { margin-bottom: 8px; }
        .mt-2 { margin-top: 8px; }
        .space-saver { margin-bottom: 5px !important; }
        .tight-section { margin-top: 5px; margin-bottom: 5px; }
        .section-title {
            background-color: #03224c;
            color: white;
            padding: 6px 12px;
            margin: 12px 0 8px 0;
            font-weight: bold;
            border-radius: 3px;
        }
        .table {
            border-collapse: collapse;
            width: 100%;
            margin-bottom: 10px;
        }
        .table-bordered { border: 1px solid #000; }
        .table-bordered th,
        .table-bordered td {
            border: 1px solid #000;
            padding: 4px;
            vertical-align: top;
        }
        .table th {
            background-color: #d2dff5;
            font-weight: bold;
            text-align: center;
            color: #000;
        }
        .compact-table th,
        .compact-table td {
            padding: 3px;
            font-size: 10px;
        }

        /* ============================================================
           SIGNATURE
           ============================================================ */
        .signature-section {
            margin-top: 4px;
            padding-top: 2px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .signature-name {
            text-align: center;
            font-weight: bold;
            margin-top: 2px;
            font-size: 9pt;
        }
        .signature-text {
            text-align: center;
            font-style: italic;
            color: #666;
            font-size: 8pt;
            margin-bottom: 2px;
        }
        .signature-space {
            height: 60px;
        }

        /* ============================================================
           ECRAN
           ============================================================ */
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
                max-width: 210mm;
                margin: 0 auto;
                box-shadow: 0 0 15px rgba(0,0,0,0.2);
                min-height: 297mm;
            }
            .signature-space { height: 60px; }
        }

        /* ============================================================
           IMPRESSION
           ============================================================ */
        @media print {
            @page {
                size: A4 portrait;
                margin: 5mm 8mm;
            }
            html, body {
                margin: 0;
                padding: 0;
                font-family: 'Candara', 'CandaraFallback', Arial, sans-serif;
                font-size: 9pt;
                line-height: 1.2;
                background: white;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .no-print { display: none !important; }

            .document-border {
                border: 2px solid #03224c !important;
                padding: 6px;
                background: #fff;
            }

            .table {
                border-collapse: collapse;
                width: 100%;
                margin-bottom: 4px;
                font-size: 8pt;
                page-break-inside: avoid;
            }
            .table-bordered { border: 1px solid #000; }
            .table-bordered th,
            .table-bordered td {
                border: 1px solid #000;
                padding: 2px 3px;
                vertical-align: top;
                line-height: 1.1;
            }
            .table th {
                background-color: #d2dff5 !important;
                font-weight: bold;
                text-align: center;
                color: #000;
                font-size: 8pt;
            }
            .compact-table th,
            .compact-table td {
                padding: 1px 3px;
                font-size: 7.5pt;
            }

            .section-title {
                background-color: #03224c !important;
                color: white;
                padding: 3px 8px;
                margin: 5px 0 3px 0;
                font-weight: bold;
                font-size: 9pt;
                border-radius: 2px;
            }

            .header-image {
                width: 100%;
                max-height: 55px;
                object-fit: contain;
                margin-bottom: 2px;
            }
            .audit-info-grid {
                display: grid;
                grid-template-columns: 1fr 1fr 1fr;
                gap: 6px;
                margin-bottom: 4px;
                padding: 5px 8px;
                background-color: #f8f9fa !important;
                border-radius: 3px;
                font-size: 9pt;
            }
            .audit-info-item { margin-bottom: 2px; }
            .audit-info-label,
            .audit-info-value { font-size: 9pt; }

            .objectifs-list {
                background-color: #f8f9fa !important;
                padding: 4px 8px;
                border-radius: 3px;
                margin-bottom: 4px;
                border-left: 3px solid #03224c;
                font-size: 9pt;
            }
            .objectifs-list ul { padding-left: 15px; margin: 0; }
            .objectifs-list li { margin-bottom: 1px; line-height: 1.15; }

            .responsable-audit {
                background-color: #e8f4fd !important;
                padding: 4px 10px;
                border-radius: 3px;
                margin-bottom: 4px;
                font-weight: bold;
                border-left: 3px solid #03224c;
                font-size: 9pt;
            }

            .period-section {
                background-color: #f8f9fa !important;
                padding: 4px;
                border-radius: 3px;
                margin: 4px 0;
                text-align: center;
                font-weight: bold;
                font-size: 9pt;
            }

            .observation-box {
                border: 1px solid #ccc;
                padding: 3px 6px;
                min-height: 14px;
                margin-top: 1px;
                margin-bottom: 2px;
                border-radius: 2px;
                background-color: #fafafa !important;
                font-size: 9pt;
                line-height: 1.2;
            }

            .signature-section {
                margin-top: 3px;
                padding-top: 2px;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            .signature-space { height: 30px; }
            .signature-text {
                text-align: center;
                font-style: italic;
                color: #666;
                font-size: 8pt;
                margin-bottom: 1px;
            }
            .signature-name {
                text-align: center;
                font-weight: bold;
                margin-top: 1px;
                font-size: 9pt;
            }

            .footer-info {
                text-align: center;
                font-size: 7pt;
                color: #666;
                margin-top: 2px;
                page-break-inside: avoid;
                break-inside: avoid;
                page-break-before: avoid;
                break-before: avoid;
            }

            .space-saver { margin-bottom: 4px !important; }
            .tight-section { margin-top: 3px; margin-bottom: 3px; }
            .mb-1 { margin-bottom: 3px; }
            .mb-2 { margin-bottom: 5px; }
            .mt-2 { margin-top: 4px; }
        }
    </style>
</head>
<body>
    <div class="document-border">

        <!-- Boutons d'action (masques a l'impression) -->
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

        <!-- En-tete du document -->
        <img src="login-form/images/ENTETEFICHENOTIFICATION.JPG" alt="En-tete notification" class="header-image">
        <div class="document-title"></div>

        <!-- Informations de l'audit -->
        <div class="audit-info-grid space-saver">
            <div class="audit-info-item">
                <span class="audit-info-label">N° d'audit :</span>
                <span class="audit-info-value"><?php echo htmlspecialchars($notification['numero_notif'] . ' ' . $notification['annee_notif']); ?></span>
            </div>
            <div class="audit-info-item">
                <span class="audit-info-label">Type d'audit :</span>
                <span class="audit-info-value"><?php echo htmlspecialchars($notification['type_audits']); ?></span>
            </div>
            <div class="audit-info-item">
                <span class="audit-info-label">Date notification :</span>
                <span class="audit-info-value"><?php echo htmlspecialchars($notification['date_notif']); ?></span>
            </div>
        </div>

        <!-- Objectifs de l'audit -->
        <div class="objectifs-list space-saver">
            <strong>Objectifs :</strong>
            <ul class="mb-1">
                <?php
                $objectifs = explode("\n", $notification['objectif_audit']);
                foreach ($objectifs as $objectif) {
                    if (trim($objectif)) {
                        echo "<li>" . htmlspecialchars(trim($objectif)) . "</li>";
                    }
                }
                ?>
            </ul>
        </div>

        <!-- Responsable d'audit -->
        <div class="responsable-audit space-saver">
            Responsable d'audit : <?php echo htmlspecialchars($notification['responsable_auditeurs']); ?>
        </div>

        <!-- Liste des auditeurs -->
        <div class="section-title tight-section">Liste des auditeurs</div>
        <table class="table table-bordered compact-table">
            <thead>
                <tr>
                    <th width="4%">N°</th>
                    <th width="8%">Nid</th>
                    <th width="28%">Nom et prenom</th>
                    <th width="20%">Qualification</th>
                    <th width="40%">Champ d'audit</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($auditeurs)): ?>
                    <?php foreach ($auditeurs as $index => $auditeur): ?>
                        <tr>
                            <td class="text-center"><?php echo $index + 1; ?></td>
                            <td class="text-center"><?php echo str_pad($auditeur['idauditer'], 4, '0', STR_PAD_LEFT); ?></td>
                            <td><?php echo htmlspecialchars($auditeur['nomauditer'] . ' ' . $auditeur['prenomauditer']); ?></td>
                            <td><?php echo htmlspecialchars($auditeur['qualification']); ?></td>
                            <td>Excepte(s) : <?php echo htmlspecialchars($auditeur['champ_audit']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="text-center">Aucun auditeur assigne</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Processus concernes -->
        <div class="section-title tight-section">Processus concernes</div>
        <table class="table table-bordered compact-table">
            <thead>
                <tr>
                    <th width="8%">Code</th>
                    <th width="27%">Processus</th>
                    <th width="22%">Sponsor</th>
                    <th width="22%">Pilote</th>
                    <th width="21%">Copilote</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($processus)): ?>
                    <?php foreach ($processus as $proc): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($proc['codeprocessus']); ?></strong></td>
                            <td><?php echo htmlspecialchars($proc['nomprocessus']); ?></td>
                            <td><?php echo htmlspecialchars($proc['sponsorprocessus']); ?></td>
                            <td><?php echo htmlspecialchars($proc['piloteprocessus']); ?></td>
                            <td><?php echo htmlspecialchars($proc['copiloteprocessus']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="text-center">Aucun processus assigne</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Periode de l'audit -->
        <div class="section-title tight-section">Periode de l'audit</div>
        <div class="period-section space-saver">
            Du <?php echo htmlspecialchars($notification['date_periode_debut']); ?>
            Au <?php echo htmlspecialchars($notification['date_periode_fin']); ?>
        </div>

        <!-- Observations : toujours affiche (div, pas de textarea) -->
        <div class="section-title tight-section">Observations</div>
        <div class="observation-box space-saver">
            <?php
            if (!empty(trim((string)$notification['observation_notif']))) {
                echo nl2br(htmlspecialchars($notification['observation_notif']));
            } else {
                echo "&nbsp;";
            }
            ?>
        </div>

        <!-- Signature : espace agrandi pour signer a la main -->
        <div class="signature-section">
            <div class="signature-text">
                Le Responsable de la Cellule qualite &amp; Gestion securite
            </div>
            <div class="signature-space"></div>
            <div class="signature-name">Eric Thibaut MOUSSOUAMI MOUSSIROU</div>
        </div>

        <!-- Pied de page : heure en francais (24h) -->
        <div class="footer-info">
            Page 1 sur 1 - Document genere le <?php echo date('d/m/Y \a H\hi'); ?> depuis QLOG
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>

    <script>
        <?php if (isset($_GET['autoprint']) && $_GET['autoprint'] == '1'): ?>
        window.onload = function() {
            setTimeout(function() { window.print(); }, 500);
        }
        <?php endif; ?>
    </script>
</body>
</html>
<?php
    } else {
        echo "<div class='alert alert-danger text-center'>Notification non trouvee.</div>";
    }
} else {
    echo "<div class='alert alert-danger text-center'>ID de notification non fourni.</div>";
}
?>