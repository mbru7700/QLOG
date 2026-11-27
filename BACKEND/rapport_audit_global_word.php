<?php
/**
 * Export Word (format .doc HTML) du rapport global d'audit interne
 * -----------------------------------------------------------------
 * Sécurité OWASP Top 10 :
 *  - A01 (Contrôle d'accès)   : authentification obligatoire via identifier.php
 *  - A03 (Injection SQL)      : PDO + requêtes préparées uniquement, zéro concaténation
 *  - A03 (XSS)                : toutes les sorties échappées via htmlspecialchars()
 *  - A05 (Mauvaise config)    : display_errors OFF, log_errors ON
 *  - En-tête HTTP             : nom de fichier assaini (anti CRLF / header injection)
 *  - Validation d'entrée      : idaudit = INT(4) ZEROFILL => ctype_digit (accepte 0001)
 *
 * Correctif structurel : jointure fiche -> répartition par clé étrangère
 * idreparation_plan_audit (fin des jointures ambiguës date/heure).
 */

// A05 : aucune erreur PHP ne doit fuiter dans le fichier exporté
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// A01 : la session authentifiée est obligatoire (identifier.php redirige/exit sinon)
require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

// Validation stricte de l'identifiant d'audit (INT ZEROFILL : ctype_digit, pas filter_var)
$raw_idaudit = (string)($_GET['idaudit'] ?? '');
if ($raw_idaudit === '' || !ctype_digit($raw_idaudit) || (int)$raw_idaudit <= 0) {
    http_response_code(400);
    header('Content-Type: text/html; charset=utf-8');
    echo "<div class='alert alert-danger text-center'>Identifiant d'audit manquant ou invalide.</div>";
    exit;
}
$idplan_audit_interne = (int)$raw_idaudit;

try {
    // Vérifier si l'audit est complet (toutes les fiches saisies)
    $sql_statut = "SELECT
                        pa.idplan_audit_interne,
                        CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit,
                        COUNT(DISTINCT pr.idreparation_plan_audit) AS total_repartitions,
                        COUNT(DISTINCT CASE WHEN pr.fiche_synthez_saisie = 'Oui' THEN pr.idreparation_plan_audit END) AS fiches_saisies
                    FROM plan_audit_interne_smq pa
                    LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
                    LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idplan_audit_interne = pa.idplan_audit_interne
                    WHERE pa.idplan_audit_interne = ?
                    GROUP BY pa.idplan_audit_interne";
    $stmt_statut = $pdo->prepare($sql_statut);
    $stmt_statut->execute([$idplan_audit_interne]);
    $statut = $stmt_statut->fetch(PDO::FETCH_ASSOC);

    if (!$statut) {
        header('Content-Type: text/html; charset=utf-8');
        echo "<div class='alert alert-danger text-center'>Audit non trouvé.</div>";
        exit;
    }

    $fiches_saisies     = (int)$statut['fiches_saisies'];
    $total_repartitions = (int)$statut['total_repartitions'];
    if ($total_repartitions === 0 || $fiches_saisies !== $total_repartitions) {
        header('Content-Type: text/html; charset=utf-8');
        echo "<div class='alert alert-warning text-center'>
                <h4><i class='fas fa-exclamation-triangle'></i> Rapport non disponible</h4>
                <p>Le rapport global ne peut être généré que lorsque toutes les fiches de synthèse ont été saisies.</p>
                <p><strong>Statut :</strong> " . $fiches_saisies . "/" . $total_repartitions . " fiches saisies</p>
                <a href='javascript:history.back()' class='btn btn-primary mt-2'>Retour</a>
              </div>";
        exit;
    }

    // Informations générales de l'audit
    $sql_audit = "SELECT  pa.*,
                    CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit,
                    na.date_notif,
                    na.objectif_audit,
                    na.type_audits,
                    DATE_FORMAT(na.date_periode_debut, '%d/%m/%Y') AS date_periode_debut,
                    DATE_FORMAT(na.date_periode_fin, '%d/%m/%Y') AS date_periode_fin,
                    na.responsable_auditeurs,
                    pr.criteres_audit
                FROM plan_audit_interne_smq pa
                LEFT JOIN notification_audit_smq na
                    ON na.idnotification_audit = pa.idnotification_audit
                LEFT JOIN programme_audit_smq pr
                    ON pr.idprogramme_audit = pa.idprogramme_audit
                WHERE pa.idplan_audit_interne = ?";
    $stmt_audit = $pdo->prepare($sql_audit);
    $stmt_audit->execute([$idplan_audit_interne]);
    $audit = $stmt_audit->fetch(PDO::FETCH_ASSOC);

    if (!$audit) {
        header('Content-Type: text/html; charset=utf-8');
        echo "<div class='alert alert-danger text-center'>Données d'audit introuvables.</div>";
        exit;
    }

    // Toutes les fiches de synthèse de cet audit (jointure par clé étrangère)
    $sql_fiches = "SELECT
                    f.*,
                    p.nomag,
                    p.prenag,
                    ps.nomprocessus,
                    ps.codeprocessus,
                    pr.auditeur,
                    pr.exigence_audit,
                    DATE_FORMAT(f.date_realisation_audit, '%d/%m/%Y') AS date_formattee,
                    CONCAT(f.heure_debut_reali_audit, ' - ', f.heure_fin_reali_audit) AS periode_heure
                  FROM fiche_synthese_audit_smq f
                  LEFT JOIN personnel_anac p ON p.numat = f.numat
                  LEFT JOIN plan_audit_interne_repartition_smq pr
                    ON pr.idreparation_plan_audit = f.idreparation_plan_audit
                  LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
                  WHERE f.idplan_audit_interne = ?
                  ORDER BY f.date_realisation_audit, f.heure_debut_reali_audit";
    $stmt_fiches = $pdo->prepare($sql_fiches);
    $stmt_fiches->execute([$idplan_audit_interne]);
    $fiches = $stmt_fiches->fetchAll(PDO::FETCH_ASSOC);

    // Totaux et regroupements
    $total_global_pf = 0;
    $total_global_pa = 0;
    $total_global_ps = 0;
    $total_global_nc = 0;

    $tous_points_forts = [];
    $tous_points_amelioration = [];
    $tous_points_sensibles = [];
    $tous_non_conformites = [];
    $constats_par_processus = [];

    // Requête de détails préparée une fois, réexécutée par fiche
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

    foreach ($fiches as &$fiche) {
        $stmt_details->execute([$fiche['idfichesynthese']]);
        $details = $stmt_details->fetchAll(PDO::FETCH_ASSOC);

        $points_forts = array_filter($details, function ($item) {
            return $item['typeconstant'] === 'PF' && !empty($item['saisir_pf']);
        });
        $points_amelioration = array_filter($details, function ($item) {
            return $item['typeconstant'] === 'PA' && !empty($item['saisir_ps']);
        });
        $points_sensibles = array_filter($details, function ($item) {
            return $item['typeconstant'] === 'PS' && !empty($item['saisir_ps']);
        });
        $non_conformites = array_filter($details, function ($item) {
            return $item['typeconstant'] === 'NC' && !empty($item['saisir_nc']);
        });

        $total_global_pf += count($points_forts);
        $total_global_pa += count($points_amelioration);
        $total_global_ps += count($points_sensibles);
        $total_global_nc += count($non_conformites);

        $processus_key = $fiche['codeprocessus'] . ' - ' . $fiche['nomprocessus'];
        if (!isset($constats_par_processus[$processus_key])) {
            $constats_par_processus[$processus_key] = ['pf' => [], 'pa' => [], 'ps' => [], 'nc' => []];
        }
        $constats_par_processus[$processus_key]['pf'] = array_merge($constats_par_processus[$processus_key]['pf'], array_values($points_forts));
        $constats_par_processus[$processus_key]['pa'] = array_merge($constats_par_processus[$processus_key]['pa'], array_values($points_amelioration));
        $constats_par_processus[$processus_key]['ps'] = array_merge($constats_par_processus[$processus_key]['ps'], array_values($points_sensibles));
        $constats_par_processus[$processus_key]['nc'] = array_merge($constats_par_processus[$processus_key]['nc'], array_values($non_conformites));

        foreach ($points_forts as $pf) {
            if (!empty(trim($pf['saisir_pf']))) {
                $tous_points_forts[] = ['description' => trim($pf['saisir_pf']), 'processus' => $processus_key];
            }
        }
        foreach ($points_amelioration as $pa) {
            if (!empty(trim($pa['saisir_ps']))) {
                $tous_points_amelioration[] = ['description' => trim($pa['saisir_ps']), 'processus' => $processus_key];
            }
        }
        foreach ($points_sensibles as $ps) {
            if (!empty(trim($ps['saisir_ps']))) {
                $tous_points_sensibles[] = [
                    'description' => trim($ps['saisir_ps']),
                    'exigence' => !empty($ps['exigence_ps']) ? trim($ps['exigence_ps']) : '',
                    'processus' => $processus_key
                ];
            }
        }
        foreach ($non_conformites as $nc) {
            if (!empty(trim($nc['saisir_nc']))) {
                $tous_non_conformites[] = [
                    'description' => trim($nc['saisir_nc']),
                    'exigence' => !empty($nc['exigence_nc']) ? trim($nc['exigence_nc']) : '',
                    'preuve' => !empty($nc['preuve_nc']) ? trim($nc['preuve_nc']) : '',
                    'risque' => !empty($nc['nouvo_risque_nc']) ? trim($nc['nouvo_risque_nc']) : '',
                    'processus' => $processus_key
                ];
            }
        }
    }
    unset($fiche);

    $total_constatations = $total_global_pf + $total_global_pa + $total_global_ps + $total_global_nc;

    $pourcentage_pf = $total_constatations > 0 ? round(($total_global_pf / $total_constatations) * 100, 1) : 0;
    $pourcentage_pa = $total_constatations > 0 ? round(($total_global_pa / $total_constatations) * 100, 1) : 0;
    $pourcentage_ps = $total_constatations > 0 ? round(($total_global_ps / $total_constatations) * 100, 1) : 0;
    $pourcentage_nc = $total_constatations > 0 ? round(($total_global_nc / $total_constatations) * 100, 1) : 0;

    $processus_audites = array_keys($constats_par_processus);

    $auditeurs = [];
    foreach ($fiches as $fiche) {
        if (!empty($fiche['auditeur'])) {
            $auditeurs = array_merge($auditeurs, explode(',', $fiche['auditeur']));
        }
    }
    $auditeurs = array_unique(array_map('trim', $auditeurs));

    $date_generation = date('d/m/Y à H:i');

    // Nom de fichier assaini : on ne garde que des caractères sûrs (anti injection d'en-tête CRLF)
    $numero_fichier = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)($audit['numero_audit'] ?? 'audit'));
    $filename = "Rapport_Audit_" . $numero_fichier . "_" . date('Y-m-d') . ".doc";

} catch (PDOException $e) {
    error_log('rapport_audit_global_word: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo "<div class='alert alert-danger text-center'>Erreur serveur lors de la génération du rapport.</div>";
    exit;
}

// En-têtes de téléchargement Word (après validation et récupération réussie des données)
header("Content-Type: application/vnd.ms-word; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Cache-Control: no-cache, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapport d'Audit Interne - <?php echo htmlspecialchars($audit['numero_audit'] ?? ''); ?></title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Candara:wght@400;700&display=swap');
        * { font-family: 'Candara', Arial, sans-serif !important; }

        @media print {
            @page { size: A4 portrait; margin: 15mm 15mm; }
            body {
                margin: 0; padding: 0;
                font-family: 'Candara', Arial, sans-serif;
                font-size: 10pt; line-height: 1.3; background: white;
                -webkit-print-color-adjust: exact; color-adjust: exact;
            }
            .no-print { display: none !important; }
            .print-only { display: block !important; }
            .page-break { page-break-after: always; }
            .document-border { border: 2px solid #03224c !important; padding: 10px; min-height: 275mm; overflow: hidden; }
            .table-audit { border-collapse: collapse; width: 100%; margin-bottom: 8px; font-size: 9pt; page-break-inside: avoid; }
            .table-audit-bordered { border: 1px solid #000; }
            .table-audit-bordered th, .table-audit-bordered td { border: 1px solid #000; padding: 4px 5px; vertical-align: top; line-height: 1.2; }
            .table-audit th { background-color: #d9e2f3 !important; font-weight: bold; text-align: center; color: #000; font-size: 9pt; }
            .section-title { background-color: #03224c !important; color: white; padding: 5px 10px; margin: 10px 0 5px 0; font-weight: bold; font-size: 11pt; border-radius: 3px; page-break-after: avoid; }
            .section-title-red { background-color: #dc3545 !important; color: white; padding: 5px 10px; margin: 10px 0 5px 0; font-weight: bold; font-size: 11pt; border-radius: 3px; page-break-after: avoid; }
            .sub-section-title { background-color: #e9ecef; padding: 4px 8px; margin: 8px 0 4px 0; font-weight: bold; font-size: 10pt; border-left: 4px solid #03224c; page-break-after: avoid; }
            .header-info { background-color: #f0f0f0; padding: 5px; border-radius: 4px; margin-bottom: 10px; border: 1px solid #ddd; }
            .footer-info { position: fixed; bottom: 0; width: 100%; text-align: center; font-size: 8pt; color: #666; border-top: 1px solid #ddd; padding-top: 4px; }
            .logo-header { width: 100%; max-height: 60px; object-fit: contain; margin-bottom: 5px; }
            .toc-item { display: flex; justify-content: space-between; align-items: center; padding: 2px 0; border-bottom: 1px dotted #ddd; }
            .toc-dots { flex-grow: 1; border-bottom: 1px dotted #999; margin: 0 5px; }
            .print-content { min-height: 150px; margin-bottom: 10px; line-height: 1.4; }
            .table-header-blue { background-color: #03224c !important; color: white !important; font-weight: bold; text-align: left; padding: 6px 8px; border: 1px solid #000; }
        }

        body { font-family: 'Candara', Arial, sans-serif; font-size: 11pt; line-height: 1.4; margin: 20px; background-color: white; }
        .document-border { border: 2px solid #03224c; padding: 20px; background: white; max-width: 210mm; margin: 0 auto; min-height: 297mm; position: relative; }
        .table-audit { border-collapse: collapse; width: 100%; margin-bottom: 12px; }
        .table-audit-bordered { border: 1px solid #000; }
        .table-audit-bordered th, .table-audit-bordered td { border: 1px solid #000; padding: 6px 8px; vertical-align: top; }
        .table-audit th { background-color: #d9e2f3; font-weight: bold; text-align: center; color: #000; }
        .section-title { background-color: #03224c; color: white; padding: 8px 12px; margin: 15px 0 10px 0; font-weight: bold; border-radius: 4px; page-break-after: avoid; }
        .section-title-red { background-color: #dc3545; color: white; padding: 8px 12px; margin: 15px 0 10px 0; font-weight: bold; border-radius: 4px; page-break-after: avoid; }
        .sub-section-title { background-color: #f8f9fa; padding: 6px 10px; margin: 12px 0 6px 0; font-weight: bold; border-left: 4px solid #03224c; page-break-after: avoid; }
        .header-info { background-color: #f8f9fa; padding: 10px; border-radius: 6px; margin-bottom: 15px; border-left: 4px solid #03224c; }
        .footer-info { text-align: center; font-size: 9pt; color: #666; margin-top: 20px; padding-top: 10px; border-top: 1px solid #ddd; }
        .logo-header { width: 100%; max-height: 70px; object-fit: contain; margin-bottom: 10px; }
        .print-only { display: none; }
        .toc-item { display: flex; justify-content: space-between; align-items: center; padding: 4px 0; border-bottom: 1px dotted #ddd; }
        .toc-dots { flex-grow: 1; border-bottom: 1px dotted #999; margin: 0 10px; }
        .print-content { display: block; min-height: 150px; margin-bottom: 15px; line-height: 1.4; }
        .table-header-blue { background-color: #03224c !important; color: white !important; font-weight: bold; text-align: left; padding: 8px 10px; border: 1px solid #000; }

        .document-title { font-size: 16pt; font-weight: bold; text-align: center; margin: 5px 0 10px 0; color: #03224c; text-transform: uppercase; border-bottom: 2px solid #03224c; padding-bottom: 8px; }
        .text-center { text-align: center; }
        .signature-section { margin-top: 40px; padding-top: 15px; border-top: 1px solid #03224c; page-break-inside: avoid; }
        .signature-line { border-bottom: 1px solid #000; width: 250px; margin: 20px auto 3px auto; }
        .signature-name { text-align: center; font-weight: bold; margin-top: 3px; font-size: 10pt; }
        .signature-text { text-align: center; font-style: italic; color: #666; font-size: 9pt; margin-bottom: 3px; }
        .points-list { list-style-type: none; padding-left: 0; margin: 0; }
        .points-list li { padding: 3px 0 3px 20px; border-bottom: 1px solid #eee; position: relative; font-size: 9pt; margin-bottom: 2px; }
        .points-list li:before { content: counter(item) ". "; counter-increment: item; position: absolute; left: 0; font-weight: bold; color: #03224c; }
        .conclusion-box { background-color: #f8f9fa; padding: 10px; border-radius: 5px; border-left: 4px solid #03224c; margin: 15px 0; font-size: 10pt; line-height: 1.4; }
        .repartition-table { width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 9pt; }
        .repartition-table th, .repartition-table td { border: 1px solid #000; padding: 4px; text-align: center; }
        .repartition-table th { background-color: #e9ecef; font-weight: bold; }
        .repartition-table .processus-name { text-align: left; font-weight: bold; background-color: #f0f8ff; }
        .nc-table-pdf, .ps-table-pdf, .pa-table-pdf { width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 8.5pt; }
        .nc-table-pdf th, .nc-table-pdf td, .ps-table-pdf th, .ps-table-pdf td, .pa-table-pdf th, .pa-table-pdf td { border: 1px solid #000; padding: 4px; vertical-align: top; }
        .nc-table-pdf th, .ps-table-pdf th, .pa-table-pdf th { background-color: #e9ecef; font-weight: bold; text-align: center; }
        .toc-container { margin: 15px 0; padding: 10px; background-color: #f9f9f9; border-radius: 5px; border: 1px solid #ddd; }
        .toc-section { margin-bottom: 5px; }
        .graph-container { text-align: center; margin: 15px 0; page-break-inside: avoid; }
        .graph-circle {
            display: inline-block; width: 200px; height: 200px; border-radius: 50%; position: relative; margin: 0 auto;
            background: conic-gradient(
                #28a745 <?php echo $pourcentage_pf * 3.6; ?>deg,
                #dc3545 <?php echo $pourcentage_pf * 3.6; ?>deg <?php echo ($pourcentage_pf + $pourcentage_nc) * 3.6; ?>deg,
                #ffc107 <?php echo ($pourcentage_pf + $pourcentage_nc) * 3.6; ?>deg <?php echo ($pourcentage_pf + $pourcentage_nc + $pourcentage_ps) * 3.6; ?>deg,
                #03224c <?php echo ($pourcentage_pf + $pourcentage_nc + $pourcentage_ps) * 3.6; ?>deg 360deg
            );
        }
        .graph-center { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; width: 100px; height: 100px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; color: #03224c; font-size: 14pt; }
        .legend-container { display: flex; justify-content: space-around; margin: 15px 0; font-size: 9pt; page-break-inside: avoid; }
        .legend-item { text-align: center; }
        .legend-color { width: 15px; height: 15px; display: inline-block; margin-right: 5px; }
        .legend-pf { background-color: #28a745; }
        .legend-nc { background-color: #dc3545; }
        .legend-ps { background-color: #ffc107; }
        .legend-pa { background-color: #03224c; }
    </style>
</head>
<body>
    <div class="document-border">
        <!-- PAGE 1 - PAGE DE GARDE -->
        <div id="page1">
            <div class="text-center mb-2">
                <img src="login-form/images/ENTETERAPPORT_AUDIT.JPG" alt="En-tête ANAC" class="logo-header">
            </div>

            <table class="table-audit table-audit-bordered mb-3">
                <tr>
                    <th class="table-header-blue">PROCESSUS AUDITES</th>
                    <td width="70%"><?php echo htmlspecialchars(implode(" ; ", $processus_audites)); ?></td>
                </tr>
                <tr>
                    <th class="table-header-blue">Référentiel(s) / Norme(s) :</th>
                    <td>ISO 9001:2015</td>
                </tr>
                <tr>
                    <th class="table-header-blue">Responsable d'audit :</th>
                    <td><?php echo htmlspecialchars($audit['responsable_auditeurs'] ?? ''); ?></td>
                </tr>
                <tr>
                    <th class="table-header-blue">Autre(s) membre(s) de l'équipe d'audit (rôle)</th>
                    <td><?php echo htmlspecialchars(implode(" ; ", $auditeurs)); ?></td>
                </tr>
                <tr>
                    <th class="table-header-blue">Date(s) de l'audit :</th>
                    <td>
                        <?php
                        if (!empty($audit['date_periode_debut']) && !empty($audit['date_periode_fin'])) {
                            echo htmlspecialchars($audit['date_periode_debut']) . ' au ' . htmlspecialchars($audit['date_periode_fin']);
                        } else {
                            echo 'Non spécifiée';
                        }
                        ?>
                    </td>
                </tr>
                <tr>
                    <th class="table-header-blue">Objectifs de l'audit :</th>
                    <td><?php echo htmlspecialchars($audit['objectif_audit'] ?? ''); ?></td>
                </tr>
                <tr>
                    <th class="table-header-blue">Critères d'audit :</th>
                    <td><?php echo htmlspecialchars($audit['criteres_audit'] ?? ''); ?></td>
                </tr>
            </table>
        </div><!-- Fin Page 1 -->

        <div style="page-break-before: always;"></div>

        <!-- PAGE 2 - TABLE DES MATIÈRES -->
        <div id="page2">
            <div class="text-center mb-2">
                <img src="login-form/images/ENTETERAPPORT_AUDIT.JPG" alt="En-tête ANAC" class="logo-header">
            </div>

            <div class="section-title">Table des matières</div>

            <div class="toc-container">
                <div class="toc-section"><div class="toc-item"><span>Approche méthodologique</span><span class="toc-dots"></span><span>3</span></div></div>
                <div class="toc-section"><div class="toc-item"><span>Classification des écarts</span><span class="toc-dots"></span><span>3</span></div></div>
                <div class="toc-section"><div class="toc-item"><span>Conclusions générales</span><span class="toc-dots"></span><span>4</span></div></div>
                <div class="toc-section"><div class="toc-item"><span>Points forts</span><span class="toc-dots"></span><span>5</span></div></div>
                <div class="toc-section"><div class="toc-item"><span>Non-conformités</span><span class="toc-dots"></span><span>6</span></div></div>
                <div class="toc-section"><div class="toc-item"><span>Points sensibles</span><span class="toc-dots"></span><span>7</span></div></div>
                <div class="toc-section"><div class="toc-item"><span>Pistes d'amélioration</span><span class="toc-dots"></span><span>8</span></div></div>
                <div class="toc-section"><div class="toc-item"><span>Annexes</span><span class="toc-dots"></span><span>9</span></div></div>
            </div>
        </div><!-- Fin Page 2 -->

        <div style="page-break-before: always;"></div>

        <!-- PAGE 3 - APPROCHE MÉTHODOLOGIQUE ET CLASSIFICATION DES ÉCARTS -->
        <div id="page3">
            <div class="text-center mb-2">
                <img src="login-form/images/ENTETERAPPORT_AUDIT.JPG" alt="En-tête ANAC" class="logo-header">
            </div>

            <div class="section-title">Approche méthodologique</div>
            <div class="print-content">A complèter</div>

            <div class="section-title">Classification des écarts</div>

            <table class="table-audit table-audit-bordered">
                <thead>
                    <tr>
                        <th width="30%">TYPE DE CONSTATATIONS</th>
                        <th width="70%">COMMENTAIRES</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Points forts</td>
                        <td>Point sur lequel l'organisme dépasse les exigences du référentiel de façon prouvée.</td>
                    </tr>
                    <tr>
                        <td>Pistes d'Amélioration</td>
                        <td>Voie identifiée sur laquelle l'organisme pourra progresser et dépasser les exigences du référentiel.</td>
                    </tr>
                    <tr>
                        <td>Points sensibles</td>
                        <td>Point sur lequel des observations factuelles montrent que l'organisme risque de ne plus atteindre les exigences du référentiel à court ou moyen terme.</td>
                    </tr>
                    <tr>
                        <td>Non-conformités</td>
                        <td>Non-satisfaction d'une exigence du référentiel touchant l'organisation, l'application, ou la formalisation du SM et entraînant un risque avéré de non-respect récurrent, ou unique en cas de risque très important, d'une exigence spécifiée. Non-satisfaction d'une exigence du référentiel mettant en cause l'efficacité ou l'amélioration du SM.</td>
                    </tr>
                </tbody>
            </table>
        </div><!-- Fin Page 3 -->

        <div style="page-break-before: always;"></div>

        <!-- PAGE 4 - CONCLUSION GÉNÉRALE ET RÉPARTITIONS -->
        <div id="page4">
            <div class="text-center mb-2">
                <img src="login-form/images/ENTETERAPPORT_AUDIT.JPG" alt="En-tête ANAC" class="logo-header">
            </div>

            <div class="section-title">Conclusion générale</div>
            <div class="conclusion-box">A complèter</div>

            <div class="section-title">REPARTITION DES CONSTATATIONS</div>

            <div class="graph-container">
                <div class="graph-circle">
                    <div class="graph-center"><?php echo (int)$total_constatations; ?></div>
                </div>
            </div>

            <div class="legend-container">
                <div class="legend-item"><div class="legend-color legend-pf"></div>Points forts<br><strong><?php echo (int)$total_global_pf; ?></strong></div>
                <div class="legend-item"><div class="legend-color legend-nc"></div>Non-conformités<br><strong><?php echo (int)$total_global_nc; ?></strong></div>
                <div class="legend-item"><div class="legend-color legend-ps"></div>Points sensibles<br><strong><?php echo (int)$total_global_ps; ?></strong></div>
                <div class="legend-item"><div class="legend-color legend-pa"></div><strong>Pistes d'amélioration</strong><br><strong><?php echo (int)$total_global_pa; ?></strong></div>
            </div>

            <div class="section-title">REPARTITION DES CONSTATATIONS PAR PROCESSUS</div>

            <table class="repartition-table">
                <thead>
                    <tr>
                        <th>Processus</th>
                        <th>Points Forts</th>
                        <th>Pistes d'Amélioration</th>
                        <th>Points Sensibles</th>
                        <th>Non-Conformités</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($constats_par_processus as $processus_nom => $constats):
                        $total_pf_processus = count($constats['pf']);
                        $total_pa_processus = count($constats['pa']);
                        $total_ps_processus = count($constats['ps']);
                        $total_nc_processus = count($constats['nc']);
                        $total_processus_ligne = $total_pf_processus + $total_pa_processus + $total_ps_processus + $total_nc_processus;
                    ?>
                    <tr>
                        <td class="processus-name"><?php echo htmlspecialchars($processus_nom); ?></td>
                        <td><?php echo $total_pf_processus; ?></td>
                        <td><?php echo $total_pa_processus; ?></td>
                        <td><?php echo $total_ps_processus; ?></td>
                        <td><?php echo $total_nc_processus; ?></td>
                        <td><strong><?php echo $total_processus_ligne; ?></strong></td>
                    </tr>
                    <?php endforeach; ?>
                    <tr style="background-color: #f0f0f0; font-weight: bold;">
                        <td>TOTAL GÉNÉRAL</td>
                        <td><?php echo (int)$total_global_pf; ?></td>
                        <td><?php echo (int)$total_global_pa; ?></td>
                        <td><?php echo (int)$total_global_ps; ?></td>
                        <td><?php echo (int)$total_global_nc; ?></td>
                        <td><?php echo (int)$total_constatations; ?></td>
                    </tr>
                </tbody>
            </table>
        </div><!-- Fin Page 4 -->

        <div style="page-break-before: always;"></div>

        <!-- PAGE 5 - POINTS FORTS -->
        <div id="page5">
            <div class="text-center mb-2">
                <img src="login-form/images/ENTETERAPPORT_AUDIT.JPG" alt="En-tête ANAC" class="logo-header">
            </div>

            <div class="section-title">Points forts</div>

            <?php if (count($tous_points_forts) > 0): ?>
            <ol class="points-list" style="counter-reset: item;">
                <?php foreach ($tous_points_forts as $pf): ?>
                <li><?php echo htmlspecialchars($pf['description']); ?></li>
                <?php endforeach; ?>
            </ol>
            <?php else: ?>
            <p style="font-style: italic; text-align: center; padding: 20px;">Aucun point fort identifié</p>
            <?php endif; ?>
        </div><!-- Fin Page 5 -->

        <div style="page-break-before: always;"></div>

        <!-- PAGE 6 - NON-CONFORMITÉS -->
        <div id="page6">
            <div class="text-center mb-2">
                <img src="login-form/images/ENTETERAPPORT_AUDIT.JPG" alt="En-tête ANAC" class="logo-header">
            </div>

            <div class="section-title-red">Non-conformités</div>

            <div class="sub-section-title">
                LES NON-CONFORMITES
                (Non satisfaction d'une exigence en rapport avec les critères d'audits)
            </div>

            <?php if (count($tous_non_conformites) > 0): ?>
            <table class="nc-table-pdf">
                <thead>
                    <tr>
                        <th width="5%">N°</th>
                        <th width="20%">Processus concerné</th>
                        <th width="25%">Description de la Non-conformité</th>
                        <th width="20%">Exigence(s) concernée(s)</th>
                        <th width="15%">Preuve</th>
                        <th width="15%">Nouveau risque ou opportunités</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tous_non_conformites as $index => $nc): ?>
                    <tr>
                        <td class="text-center"><?php echo $index + 1; ?></td>
                        <td><?php echo htmlspecialchars($nc['processus']); ?></td>
                        <td><?php echo htmlspecialchars($nc['description']); ?></td>
                        <td><?php echo htmlspecialchars($nc['exigence']); ?></td>
                        <td><?php echo htmlspecialchars($nc['preuve']); ?></td>
                        <td><?php echo htmlspecialchars($nc['risque']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p style="font-style: italic; text-align: center; padding: 20px;">Aucune non-conformité identifiée</p>
            <?php endif; ?>
        </div><!-- Fin Page 6 -->

        <div style="page-break-before: always;"></div>

        <!-- PAGE 7 - POINTS SENSIBLES -->
        <div id="page7">
            <div class="text-center mb-2">
                <img src="login-form/images/ENTETERAPPORT_AUDIT.JPG" alt="En-tête ANAC" class="logo-header">
            </div>

            <div class="section-title">Points sensibles</div>

            <?php if (count($tous_points_sensibles) > 0): ?>
            <table class="ps-table-pdf">
                <thead>
                    <tr>
                        <th width="5%">N°</th>
                        <th width="25%">Processus</th>
                        <th width="50%">Description</th>
                        <th width="20%">Exigences</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tous_points_sensibles as $index => $ps): ?>
                    <tr>
                        <td class="text-center"><?php echo $index + 1; ?></td>
                        <td><?php echo htmlspecialchars($ps['processus']); ?></td>
                        <td><?php echo htmlspecialchars($ps['description']); ?></td>
                        <td><?php echo htmlspecialchars($ps['exigence']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p style="font-style: italic; text-align: center; padding: 20px;">Aucun point sensible identifié</p>
            <?php endif; ?>
        </div><!-- Fin Page 7 -->

        <div style="page-break-before: always;"></div>

        <!-- PAGE 8 - PISTES D'AMÉLIORATION -->
        <div id="page8">
            <div class="text-center mb-2">
                <img src="login-form/images/ENTETERAPPORT_AUDIT.JPG" alt="En-tête ANAC" class="logo-header">
            </div>

            <div class="section-title">Pistes d'amélioration</div>

            <?php if (count($tous_points_amelioration) > 0): ?>
            <table class="pa-table-pdf">
                <thead>
                    <tr>
                        <th width="5%">N°</th>
                        <th width="30%">Processus</th>
                        <th width="65%">Description</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tous_points_amelioration as $index => $pa): ?>
                    <tr>
                        <td class="text-center"><?php echo $index + 1; ?></td>
                        <td><?php echo htmlspecialchars($pa['processus']); ?></td>
                        <td><?php echo htmlspecialchars($pa['description']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p style="font-style: italic; text-align: center; padding: 20px;">Aucune piste d'amélioration identifiée</p>
            <?php endif; ?>
        </div><!-- Fin Page 8 -->

        <div style="page-break-before: always;"></div>

        <!-- PAGE 9 - ANNEXES -->
        <div id="page9">
            <div class="text-center mb-2">
                <img src="login-form/images/ENTETERAPPORT_AUDIT.JPG" alt="En-tête ANAC" class="logo-header">
            </div>

            <div class="section-title">Annexes</div>

            <div style="font-size: 10pt; line-height: 1.4;">
                <p>• Plan d'audit actualisé</p>
                <p>• Fiches de synthèse d'audit</p>
                <p>• Preuves d'audit</p>
                <p>• Enregistrements d'audit</p>
            </div>

            <div class="signature-section">
                <div style="text-align: center;">
                    <div class="signature-line"></div>
                    <div class="signature-text">Le Responsable Audit</div>
                    <div class="signature-name"><?php echo htmlspecialchars($audit['responsable_auditeurs'] ?? ''); ?></div>
                </div>
            </div>

            <div class="footer-info">
                Document généré le <?php echo htmlspecialchars($date_generation); ?> depuis QLOG<br>
                Référence : QM-QUA-M2-F-I-036 Rapport d'audit interne | Audit ID: <?php echo str_pad((string)$idplan_audit_interne, 4, '0', STR_PAD_LEFT); ?>
            </div>
        </div><!-- Fin Page 9 -->
    </div>
</body>
</html>