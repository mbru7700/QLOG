<?php
/**
 * Impression du plan d'audit interne
 * ----------------------------------
 * Sécurité OWASP Top 10 :
 *  - A01 (Contrôle d'accès)   : authentification obligatoire via identifier.php
 *  - A03 (Injection SQL)      : PDO + requêtes préparées uniquement
 *  - A03 (XSS)                : sorties échappées via htmlspecialchars
 *  - A05 (Mauvaise config)    : display_errors OFF, log_errors ON
 *  - Validation d'entrée      : identifiant INT ZEROFILL validé par ctype_digit
 *
 * NOTE : ce document lit la répartition directement dans
 * plan_audit_interne_repartition_smq ; toute modification enregistrée via
 * update_plan_audit.php y est donc immédiatement reflétée.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

// Validation stricte de l'identifiant (INT ZEROFILL => ctype_digit)
$raw_idplan = (string)($_GET['idplan_audit_interne'] ?? '');
if ($raw_idplan === '' || !ctype_digit($raw_idplan) || (int)$raw_idplan <= 0) {
    echo "<div class='alert alert-danger text-center'>Identifiant de plan d'audit manquant ou invalide.</div>";
    exit;
}
$idplan_audit_interne = (int)$raw_idplan;

try {
    // Données du plan d'audit
    $sql_plan = "SELECT
        pa.idplan_audit_interne,
        na.numero_notif,
        DATE_FORMAT(na.date_notif, '%d/%m/%Y') AS date_notif,
        na.objectif_audit,
        na.type_audits,
        na.annee_notif,
        DATE_FORMAT(na.date_periode_debut, '%d/%m/%Y') AS date_periode_debut,
        DATE_FORMAT(na.date_periode_fin, '%d/%m/%Y') AS date_periode_fin,
        pa.perimetre_audit_serv,
        pa.perimetre_audit_proces,
        pa.perimetre_audit_activ,
        pa.perimetre_audit_site,
        pa.precise_processus,
        pa.precise_activite,
        pa.precise_site,
        pa.preciser_service,
        pr.criteres_audit,
        pr.annee,
        p.nomag,
        p.prenag,
        pa.datesaizi,
        na.idnotification_audit,
        na.responsable_auditeurs AS responsable_auditeurs
    FROM plan_audit_interne_smq pa
    LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
    LEFT JOIN programme_audit_smq pr ON pr.idprogramme_audit = pa.idprogramme_audit
    LEFT JOIN user_smq p ON p.numat = pa.numat
    WHERE pa.idplan_audit_interne = ?";

    $stmt_plan = $pdo->prepare($sql_plan);
    $stmt_plan->execute([$idplan_audit_interne]);
    $plan = $stmt_plan->fetch(PDO::FETCH_ASSOC);

    if (!$plan) {
        echo "<div class='alert alert-danger text-center'>Plan d'audit non trouvé.</div>";
        exit;
    }

    // Répartitions du plan
    $sql_repartitions = "SELECT
            DATE_FORMAT(pr.date, '%d/%m/%Y') AS date_audit,
            pr.heure_debut,
            pr.heure_fin,
            ps.nomprocessus,
            ps.codeprocessus,
            ps.piloteprocessus,
            ps.copiloteprocessus,
            pr.exigence_audit,
            pr.auditeur,
            pr.idprocessus
        FROM plan_audit_interne_repartition_smq pr
        LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
        WHERE pr.idplan_audit_interne = ?
        ORDER BY pr.date, pr.heure_debut";
    $stmt_repartitions = $pdo->prepare($sql_repartitions);
    $stmt_repartitions->execute([$idplan_audit_interne]);
    $repartitions = $stmt_repartitions->fetchAll(PDO::FETCH_ASSOC);

    // Auditeurs associés à la notification
    $notification_id = $plan['idnotification_audit'] ?? null;
    $auditeurs = [];
    if ($notification_id) {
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
        $stmt_auditeurs->execute([$notification_id]);
        $auditeurs = $stmt_auditeurs->fetchAll(PDO::FETCH_ASSOC);
    }

    // Processus audités pour cette notification
    $processus_audites = [];
    if ($notification_id) {
        $sql_processus_audites = "SELECT
                p.codeprocessus,
                p.nomprocessus,
                p.piloteprocessus,
                p.copiloteprocessus,
                p.idprocessus
            FROM processus_notifier_audit_smq pna
            INNER JOIN processus_smq p ON p.idprocessus = pna.idprocessus
            WHERE pna.idnotification_audit = ?
            ORDER BY p.codeprocessus";
        $stmt_processus_audites = $pdo->prepare($sql_processus_audites);
        $stmt_processus_audites->execute([$notification_id]);
        $processus_audites = $stmt_processus_audites->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    error_log('imprimer_plan_audit: ' . $e->getMessage());
    echo "<div class='alert alert-danger text-center'>Erreur serveur lors de la génération du plan.</div>";
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Plan d'Audit Interne - <?php echo htmlspecialchars($plan['numero_notif'] ?? ''); ?></title>
    <link href="login-form/images/faviconLOGOANAC.ico" rel="icon">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Candara:wght@400;700&display=swap');
        * { font-family: 'Candara', Arial, sans-serif !important; box-sizing: border-box; }

        @media print {
            @page { size: A4; margin: 5mm 8mm; }
            body { margin: 0; padding: 0; font-family: 'Candara', Arial, sans-serif; font-size: 9pt; line-height: 1.2; background: white; -webkit-print-color-adjust: exact; color-adjust: exact; }
            .no-print { display: none !important; }
            .page-break { page-break-after: always; }
            .document-border { border: 2px solid #03224c !important; padding: 8px; min-height: 275mm; overflow: hidden; }
            .table { border-collapse: collapse; width: 100%; margin-bottom: 5px; font-size: 8pt; page-break-inside: avoid; }
            .table-bordered { border: 1px solid #000; }
            .table-bordered th, .table-bordered td { border: 1px solid #000; padding: 2px 3px; vertical-align: top; line-height: 1.1; }
            .table th { background-color: #d9e2f3 !important; font-weight: bold; text-align: center; color: #000; font-size: 8pt; }
            .section-title { background-color: #03224c !important; color: white; padding: 4px 8px; margin: 8px 0 5px 0; font-weight: bold; font-size: 9pt; border-radius: 2px; }
            .compact-table th, .compact-table td { padding: 1px 2px; font-size: 7.5pt; }
            .header-info { background-color: #f0f0f0; padding: 4px; border-radius: 3px; margin-bottom: 8px; }
            .signature-space { height: 80px !important; margin-bottom: 20px !important; border: 1px dotted #ccc !important; }
        }

        @media screen {
            body { font-family: 'Candara', Arial, sans-serif; font-size: 11px; line-height: 1.3; margin: 15px; background-color: #f5f5f5; }
            .document-border { border: 2px solid #03224c; padding: 15px; background: white; max-width: 210mm; margin: 0 auto; box-shadow: 0 0 15px rgba(0,0,0,0.2); min-height: 297mm; }
            .table { border-collapse: collapse; width: 100%; margin-bottom: 10px; }
            .table-bordered { border: 1px solid #000; }
            .table-bordered th, .table-bordered td { border: 1px solid #000; padding: 4px; vertical-align: top; }
            .table th { background-color: #d9e2f3; font-weight: bold; text-align: center; color: #000; }
            .section-title { background-color: #03224c; color: white; padding: 6px 12px; margin: 12px 0 8px 0; font-weight: bold; border-radius: 3px; }
            .compact-table th, .compact-table td { padding: 3px; font-size: 10px; }
            .header-info { background-color: #f8f9fa; padding: 8px; border-radius: 5px; margin-bottom: 12px; border-left: 4px solid #03224c; }
            .signature-space { height: 100px; margin-bottom: 30px; border: 1px dashed #ccc; background-color: #f9f9f9; }
        }

        .header-image { width: 100%; max-height: 80px; object-fit: contain; margin-bottom: 5px; }
        .document-title { font-size: 16pt; font-weight: bold; text-align: center; margin: 3px 0 8px 0; color: #03224c; text-transform: uppercase; border-bottom: 2px solid #03224c; padding-bottom: 5px; }
        .audit-info-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-bottom: 10px; padding: 8px; background-color: #f8f9fa; border-radius: 3px; font-size: 9pt; border: 1px solid #dee2e6; }
        .audit-info-item { margin-bottom: 3px; }
        .audit-info-label { font-weight: bold; color: #03224c; display: block; font-size: 9pt; }
        .audit-info-value { font-weight: bold; color: #000; font-size: 9pt; }
        .objectifs-box { background-color: #f8f9fa; padding: 8px; border-radius: 3px; margin-bottom: 10px; border-left: 3px solid #03224c; font-size: 9pt; }
        .objectifs-box strong { color: #03224c; }
        .perimetre-section { background-color: #e9ecef; padding: 8px; border-radius: 3px; margin-bottom: 10px; border: 1px solid #ced4da; }
        .perimetre-item { display: inline-block; background-color: #03224c; color: white; padding: 3px 8px; border-radius: 3px; margin-right: 5px; margin-bottom: 5px; font-size: 9pt; font-weight: bold; }
        .critere-box { background-color: #f8f9fa; padding: 8px; border-radius: 3px; margin-bottom: 10px; border: 1px dashed #03224c; font-size: 9pt; }
        .signature-section { margin-top: 20px; padding-top: 15px; border-top: 1px solid #03224c; page-break-inside: avoid; }
        .signature-line { border-bottom: 1px solid #000; width: 250px; margin: 25px auto 3px auto; }
        .signature-name { text-align: center; font-weight: bold; margin-top: 15px; font-size: 9pt; }
        .signature-text { text-align: center; font-style: italic; color: #666; font-size: 8pt; margin-top: 25px; }
        .footer-info { text-align: center; font-size: 7pt; color: #666; margin-top: 8px; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .mb-1 { margin-bottom: 5px; }
        .mb-2 { margin-bottom: 8px; }
        .mt-2 { margin-top: 8px; }
        .space-saver { margin-bottom: 5px !important; }
        .tight-section { margin-top: 5px; margin-bottom: 5px; }
        .processus-code { font-weight: bold; color: #03224c; }
        .exigence-list, .auditeur-list, .audite-list { list-style-type: none; padding-left: 0; margin: 0; }
        .exigence-list li { margin-bottom: 1px; padding: 1px 0; border-bottom: 1px dotted #eee; font-size: 7.5pt; }
        .auditeur-list li, .audite-list li { margin-bottom: 1px; padding: 1px 0; font-size: 7.5pt; }
        .list-title { font-weight: bold; color: #03224c; font-size: 7.5pt; margin-bottom: 2px; }
        .table-repartition th { font-size: 8pt; padding: 2px 3px; }
        .table-repartition td { font-size: 7.5pt; padding: 2px 3px; }
    </style>
</head>
<body>
    <div class="document-border">
        <div class="no-print mb-2 text-center">
            <button onclick="window.print()" class="btn btn-success btn-sm"><i class="fas fa-print"></i> Imprimer</button>
            <button onclick="window.close()" class="btn btn-secondary btn-sm"><i class="fas fa-times"></i> Fermer</button>
            <button onclick="window.history.back()" class="btn btn-primary btn-sm"><i class="fas fa-arrow-left"></i> Retour</button>
        </div>

        <div class="text-center mb-2">
            <img src="login-form/images/ENTETE_PLAN_AUDIT_INTERNE.JPG" alt="En-tête ANAC" class="header-image">
        </div>

        <div class="document-title"></div>

        <div class="audit-info-grid space-saver">
            <div class="audit-info-item">
                <span class="audit-info-label">N° audit :</span>
                <span class="audit-info-value"><?php echo htmlspecialchars(($plan['numero_notif'] ?? '') . ' ' . ($plan['annee_notif'] ?? '')); ?></span>
            </div>
            <div class="audit-info-item">
                <span class="audit-info-label">Type d'audit :</span>
                <span class="audit-info-value"><?php echo htmlspecialchars($plan['type_audits'] ?? ''); ?></span>
            </div>
            <div class="audit-info-item">
                <span class="audit-info-label">Date(s) d'audit :</span>
                <span class="audit-info-value"><?php echo htmlspecialchars(($plan['date_periode_debut'] ?? '') . ' au ' . ($plan['date_periode_fin'] ?? '')); ?></span>
            </div>
        </div>

        <div class="section-title tight-section">LISTE DES AUDITEURS</div>
        <table class="table table-bordered compact-table">
            <thead>
                <tr>
                    <th width="5%">N°</th>
                    <th width="10%">Matricule</th>
                    <th width="35%">Nom et prénom</th>
                    <th width="25%">Qualification</th>
                    <th width="25%">Champ d'audit</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($auditeurs)): ?>
                    <?php foreach ($auditeurs as $index => $auditeur): ?>
                        <tr>
                            <td class="text-center"><?php echo $index + 1; ?></td>
                            <td class="text-center"><?php echo str_pad((string)$auditeur['idauditer'], 4, '0', STR_PAD_LEFT); ?></td>
                            <td><?php echo htmlspecialchars($auditeur['nomauditer'] . ' ' . $auditeur['prenomauditer']); ?></td>
                            <td><?php echo htmlspecialchars($auditeur['qualification']); ?></td>
                            <td><?php echo htmlspecialchars($auditeur['champ_audit']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="5" class="text-center">Aucun auditeur assigné</td></tr>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="objectifs-box space-saver">
            <strong>Objectifs de l'audit :</strong><br>
            <?php if (!empty($plan['objectif_audit'])) { echo nl2br(htmlspecialchars($plan['objectif_audit'])); } ?>
        </div>

        <div class="critere-box space-saver">
            <strong>Critères d'audit :</strong><br>
            <?php if (!empty($plan['criteres_audit'])) { echo htmlspecialchars($plan['criteres_audit']); } ?>
        </div>

        <div class="perimetre-section space-saver">
            <strong>Périmètre d'audit :</strong><br>
            <div class="mt-1">
                <?php
                $perimetres = [];
                if ($plan['perimetre_audit_serv'])   { $perimetres[] = '<span class="perimetre-item">Service</span>'; }
                if ($plan['perimetre_audit_proces']) { $perimetres[] = '<span class="perimetre-item">Processus</span>'; }
                if ($plan['perimetre_audit_activ'])  { $perimetres[] = '<span class="perimetre-item">Activité</span>'; }
                if ($plan['perimetre_audit_site'])   { $perimetres[] = '<span class="perimetre-item">Site</span>'; }
                echo implode(' ', $perimetres);
                ?>
            </div>

            <?php if ($plan['perimetre_audit_proces'] && !empty($plan['precise_processus'])): ?>
            <div class="mt-1"><strong>Précision :</strong> <?php echo htmlspecialchars($plan['precise_processus']); ?></div>
            <?php endif; ?>

            <?php if ($plan['perimetre_audit_site'] && !empty($plan['precise_site'])): ?>
            <div class="mt-1"><strong>Site :</strong> <?php echo htmlspecialchars($plan['precise_site']); ?></div>
            <?php endif; ?>
        </div>

        <div class="section-title tight-section">RÉPARTITION DES AUDITS</div>
        <table class="table table-bordered compact-table table-repartition">
            <thead>
                <tr>
                    <th width="10%">Date</th>
                    <th width="8%">Heure</th>
                    <th width="15%">Processus/Activité</th>
                    <th width="22%">Exigences à auditer</th>
                    <th width="20%">Audités</th>
                    <th width="15%">Auditeurs</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($repartitions)): ?>
                    <?php foreach ($repartitions as $rep): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($rep['date_audit']); ?></td>
                            <td><?php echo htmlspecialchars($rep['heure_debut'] . '-' . $rep['heure_fin']); ?></td>
                            <td>
                                <?php if (!empty($rep['codeprocessus'])): ?>
                                    <span class="processus-code"><?php echo htmlspecialchars($rep['codeprocessus']); ?></span><br>
                                    <?php echo htmlspecialchars($rep['nomprocessus']); ?>
                                <?php else: ?>
                                    <span class="processus-code">ACT</span><br>
                                    Activité spécifique
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                if (!empty($rep['exigence_audit'])) {
                                    $exigences = explode(',', $rep['exigence_audit']);
                                    echo '<div class="list-title">Exigences :</div>';
                                    echo '<ul class="exigence-list">';
                                    foreach ($exigences as $exigence) {
                                        $trimmed = trim($exigence);
                                        if (!empty($trimmed)) {
                                            echo '<li>' . htmlspecialchars($trimmed) . '</li>';
                                        }
                                    }
                                    echo '</ul>';
                                } else {
                                    echo '<div class="list-title">Exigences :</div>';
                                    echo '<ul class="exigence-list">';
                                    echo '<li>4.4 SM et ses processus</li>';
                                    echo '<li>6.1 Actions face aux risques et opportunités</li>';
                                    echo '<li>8.1 Planification et maîtrise opérationnelles</li>';
                                    echo '</ul>';
                                }
                                ?>
                            </td>
                            <td>
                                <?php
                                $audites_du_processus = [];
                                foreach ($processus_audites as $processus) {
                                    if ($processus['idprocessus'] == $rep['idprocessus']) {
                                        if (!empty($processus['piloteprocessus']))   { $audites_du_processus[] = $processus['piloteprocessus']; }
                                        if (!empty($processus['copiloteprocessus'])) { $audites_du_processus[] = $processus['copiloteprocessus']; }
                                    }
                                }

                                if (!empty($audites_du_processus)) {
                                    echo '<div class="list-title">Audités :</div>';
                                    echo '<ul class="audite-list">';
                                    foreach ($audites_du_processus as $audite) {
                                        $trimmed = trim($audite);
                                        if (!empty($trimmed)) {
                                            echo '<li>' . htmlspecialchars($trimmed) . '</li>';
                                        }
                                    }
                                    echo '</ul>';
                                } else if (!empty($rep['piloteprocessus']) || !empty($rep['copiloteprocessus'])) {
                                    echo '<div class="list-title">Audités :</div>';
                                    echo '<ul class="audite-list">';
                                    if (!empty($rep['piloteprocessus']))   { echo '<li>' . htmlspecialchars($rep['piloteprocessus']) . '</li>'; }
                                    if (!empty($rep['copiloteprocessus'])) { echo '<li>' . htmlspecialchars($rep['copiloteprocessus']) . '</li>'; }
                                    echo '</ul>';
                                } else {
                                    echo '<div class="list-title">Audités :</div>';
                                    echo '<ul class="audite-list"><li>À définir</li></ul>';
                                }
                                ?>
                            </td>
                            <td>
                                <?php
                                if (!empty($rep['auditeur'])) {
                                    $auditeurs_rep = explode(',', $rep['auditeur']);
                                    echo '<div class="list-title">Auditeurs :</div>';
                                    echo '<ul class="auditeur-list">';
                                    foreach ($auditeurs_rep as $auditeur) {
                                        $trimmed = trim($auditeur);
                                        if (!empty($trimmed)) {
                                            echo '<li>' . htmlspecialchars($trimmed) . '</li>';
                                        }
                                    }
                                    echo '</ul>';
                                } else {
                                    echo '<div class="list-title">Auditeurs :</div>';
                                    echo '<ul class="auditeur-list"><li>À définir</li></ul>';
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="6" class="text-center">Aucune répartition définie</td></tr>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="signature-section">
            <div class="signature-space"></div>
            <div class="signature-line"></div>
            <div class="signature-text">Le Responsable d'Audit</div>
            <div class="signature-name">
                <?php echo !empty($plan['responsable_auditeurs']) ? htmlspecialchars($plan['responsable_auditeurs']) : 'Nom non défini'; ?>
            </div>
        </div>

        <div class="footer-info mt-2">
            Document généré le <?php echo date('d/m/Y à H:i'); ?> depuis QLOG<br>
            Page 1 sur 1 - Référence : <?php echo htmlspecialchars(($plan['numero_notif'] ?? '') . ' ' . ($plan['annee_notif'] ?? '')); ?>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Font Awesome -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>

    <script>
        <?php if (isset($_GET['autoprint']) && $_GET['autoprint'] === '1'): ?>
        window.onload = function() {
            setTimeout(function() { window.print(); }, 500);
        };
        <?php endif; ?>
        window.onafterprint = function() {};
    </script>
</body>
</html>