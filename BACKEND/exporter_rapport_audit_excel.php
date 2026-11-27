<?php
/**
 * Export Excel (format .xls HTML) du rapport global d'audit interne
 * -----------------------------------------------------------------
 * Sécurité OWASP Top 10 :
 *  - A01 (Contrôle d'accès)   : authentification obligatoire via identifier.php
 *  - A03 (Injection SQL)      : PDO + requêtes préparées uniquement, zéro concaténation
 *  - A03 (XSS / injection CSV): toutes les sorties échappées via htmlspecialchars()
 *  - A05 (Mauvaise config)    : display_errors OFF, log_errors ON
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
require_once('../param_connexion_bdd/connexiondb.php');

// Validation stricte de l'identifiant d'audit AVANT tout en-tête de téléchargement
$raw_idaudit = (string)($_GET['idaudit'] ?? '');
if ($raw_idaudit === '' || !ctype_digit($raw_idaudit) || (int)$raw_idaudit <= 0) {
    http_response_code(400);
    header('Content-Type: text/html; charset=utf-8');
    echo "<div style='padding:20px;font-family:Arial;color:#b00;'>Identifiant d'audit manquant ou invalide.</div>";
    exit;
}
$idplan_audit_interne = (int)$raw_idaudit;

try {
    // Informations générales de l'audit
    $sql_audit = "SELECT
                    pa.*,
                    CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit,
                    na.date_notif,
                    na.objectif_audit,
                    na.type_audits
                  FROM plan_audit_interne_smq pa
                  LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
                  WHERE pa.idplan_audit_interne = ?";
    $stmt_audit = $pdo->prepare($sql_audit);
    $stmt_audit->execute([$idplan_audit_interne]);
    $audit = $stmt_audit->fetch(PDO::FETCH_ASSOC);

    if (!$audit) {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo "<div style='padding:20px;font-family:Arial;color:#b00;'>Audit non trouvé.</div>";
        exit;
    }

    // Toutes les fiches de synthèse de cet audit (jointure par clé étrangère)
    $sql_fiches = "SELECT
                    f.*,
                    p.nomag,
                    p.prenag,
                    ps.nomprocessus,
                    ps.codeprocessus,
                    pr.auditeur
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

    // Totaux globaux
    $total_global_pf = 0;
    $total_global_pa = 0;
    $total_global_ps = 0;
    $total_global_nc = 0;

    $toutes_constatations = [];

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

    foreach ($fiches as $fiche) {
        $stmt_details->execute([$fiche['idfichesynthese']]);
        $details = $stmt_details->fetchAll(PDO::FETCH_ASSOC);

        foreach ($details as $detail) {
            $detail['fiche_id'] = $fiche['idfichesynthese'];
            $detail['processus'] = $fiche['codeprocessus'] . ' - ' . $fiche['nomprocessus'];
            $detail['date_realisation'] = $fiche['date_realisation_audit'];
            $detail['auditeur'] = $fiche['auditeur'];
            $toutes_constatations[] = $detail;

            switch ($detail['typeconstant']) {
                case 'PF': $total_global_pf++; break;
                case 'PA': $total_global_pa++; break;
                case 'PS': $total_global_ps++; break;
                case 'NC': $total_global_nc++; break;
            }
        }
    }

    $total_constatations = $total_global_pf + $total_global_pa + $total_global_ps + $total_global_nc;

} catch (PDOException $e) {
    error_log('exporter_rapport_audit_excel: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo "<div style='padding:20px;font-family:Arial;color:#b00;'>Erreur serveur lors de la génération de l'export.</div>";
    exit;
}

// En-têtes de téléchargement Excel (après validation et récupération réussie des données)
header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename="Rapport_Audit_Global_' . date('Ymd_His') . '.xls"');
header('Cache-Control: no-cache, must-revalidate');
header('Pragma: no-cache');
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Rapport Global d'Audit - <?php echo htmlspecialchars($audit['numero_audit'] ?? ''); ?></title>
    <style type="text/css">
        body { font-family: "Candara", sans-serif; margin: 0; padding: 20px; }
        h1 { text-align: center; font-size: 20px; margin-bottom: 15px; color: #03224c; }
        h2 { font-size: 16px; margin-bottom: 10px; color: #03224c; }
        h3 { font-size: 14px; margin-bottom: 8px; color: #03224c; }
        .header-info { background-color: #f8f9fa; padding: 10px; border-radius: 5px; margin-bottom: 15px; border: 1px solid #ddd; font-size: 12px; }
        .header-info strong { color: #03224c; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 11px; }
        th, td { border: 1px solid #03224c; padding: 5px; text-align: left; }
        th { background-color: #03224c; color: white; font-weight: bold; }
        .total-row { background-color: #f0f0f0; font-weight: bold; }
        .pf-row { background-color: #d4edda; }
        .pa-row { background-color: #e2e3e5; }
        .ps-row { background-color: #fff3cd; }
        .nc-row { background-color: #f8d7da; }
        .summary-table { margin-bottom: 20px; }
        .summary-table td { text-align: center; font-weight: bold; padding: 10px; }
        .summary-pf { background-color: #d4edda; color: #155724; }
        .summary-pa { background-color: #e2e3e5; color: #383d41; }
        .summary-ps { background-color: #fff3cd; color: #856404; }
        .summary-nc { background-color: #f8d7da; color: #721c24; }
        .footer { margin-top: 20px; text-align: center; font-style: italic; font-size: 10px; color: #666; }
        .text-center { text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <h1>RAPPORT GLOBAL D'AUDIT INTERNE</h1>
        <h2>N° Audit: <?php echo htmlspecialchars($audit['numero_audit'] ?? ''); ?></h2>

        <div class="header-info">
            <strong>Informations générales :</strong><br>
            Date notification: <?php echo htmlspecialchars($audit['date_notif'] ?? ''); ?><br>
            Objectif audit: <?php echo htmlspecialchars($audit['objectif_audit'] ?? ''); ?><br>
            Type audit: <?php echo htmlspecialchars($audit['type_audits'] ?? ''); ?><br>
            Nombre de fiches: <?php echo count($fiches); ?><br>
            Total constatations: <?php echo (int)$total_constatations; ?>
        </div>
    </div>

    <!-- Tableau récapitulatif -->
    <h3>BILAN GLOBAL DES CONSTATATIONS</h3>
    <table class="summary-table">
        <tr>
            <td class="summary-pf" width="25%">Points Forts<br><strong><?php echo (int)$total_global_pf; ?></strong></td>
            <td class="summary-pa" width="25%">Pistes d'Amélioration<br><strong><?php echo (int)$total_global_pa; ?></strong></td>
            <td class="summary-ps" width="25%">Points Sensibles<br><strong><?php echo (int)$total_global_ps; ?></strong></td>
            <td class="summary-nc" width="25%">Non-Conformités<br><strong><?php echo (int)$total_global_nc; ?></strong></td>
        </tr>
    </table>

    <!-- Tableau des fiches -->
    <h3>LISTE DES FICHES DE SYNTHÈSE</h3>
    <table>
        <thead>
            <tr>
                <th>ID Fiche</th>
                <th>Processus</th>
                <th>Date réalisation</th>
                <th>Auditeur(s)</th>
                <th>PF</th>
                <th>PA</th>
                <th>PS</th>
                <th>NC</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($fiches as $fiche):
                $counts = ['PF' => 0, 'PA' => 0, 'PS' => 0, 'NC' => 0];
                foreach ($toutes_constatations as $constat) {
                    if ($constat['fiche_id'] == $fiche['idfichesynthese'] && isset($counts[$constat['typeconstant']])) {
                        $counts[$constat['typeconstant']]++;
                    }
                }
                $total_fiche = array_sum($counts);
            ?>
            <tr>
                <td><?php echo str_pad((string)$fiche['idfichesynthese'], 4, '0', STR_PAD_LEFT); ?></td>
                <td><?php echo htmlspecialchars($fiche['codeprocessus'] . ' - ' . $fiche['nomprocessus']); ?></td>
                <td><?php echo htmlspecialchars($fiche['date_realisation_audit']); ?></td>
                <td><?php echo htmlspecialchars($fiche['auditeur'] ?? ''); ?></td>
                <td class="text-center"><?php echo $counts['PF']; ?></td>
                <td class="text-center"><?php echo $counts['PA']; ?></td>
                <td class="text-center"><?php echo $counts['PS']; ?></td>
                <td class="text-center"><?php echo $counts['NC']; ?></td>
                <td class="text-center"><strong><?php echo $total_fiche; ?></strong></td>
            </tr>
            <?php endforeach; ?>
            <tr class="total-row">
                <td colspan="4"><strong>TOTAL GÉNÉRAL</strong></td>
                <td class="text-center"><strong><?php echo (int)$total_global_pf; ?></strong></td>
                <td class="text-center"><strong><?php echo (int)$total_global_pa; ?></strong></td>
                <td class="text-center"><strong><?php echo (int)$total_global_ps; ?></strong></td>
                <td class="text-center"><strong><?php echo (int)$total_global_nc; ?></strong></td>
                <td class="text-center"><strong><?php echo (int)$total_constatations; ?></strong></td>
            </tr>
        </tbody>
    </table>

    <!-- Tableau détaillé des constatations -->
    <h3>DÉTAIL DES CONSTATATIONS</h3>
    <table>
        <thead>
            <tr>
                <th>Type</th>
                <th>Processus</th>
                <th>Description</th>
                <th>Exigence concernée</th>
                <th>Nouveau risque</th>
                <th>Preuve</th>
                <th>Fiche</th>
                <th>Date</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($toutes_constatations as $constat):
                $row_class = '';
                switch ($constat['typeconstant']) {
                    case 'PF': $row_class = 'pf-row'; break;
                    case 'PA': $row_class = 'pa-row'; break;
                    case 'PS': $row_class = 'ps-row'; break;
                    case 'NC': $row_class = 'nc-row'; break;
                }

                $description = '';
                $exigence = '';
                $risque = '';
                $preuve = '';

                switch ($constat['typeconstant']) {
                    case 'PF':
                        $description = $constat['saisir_pf'];
                        break;
                    case 'PA':
                        $description = $constat['saisir_ps'];
                        break;
                    case 'PS':
                        $description = $constat['saisir_ps'];
                        $exigence = $constat['exigence_ps'];
                        break;
                    case 'NC':
                        $description = $constat['saisir_nc'];
                        $exigence = $constat['exigence_nc'];
                        $risque = $constat['nouvo_risque_nc'];
                        $preuve = $constat['preuve_nc'];
                        break;
                }
            ?>
            <tr class="<?php echo $row_class; ?>">
                <td><?php echo htmlspecialchars($constat['typeconstant']); ?></td>
                <td><?php echo htmlspecialchars($constat['processus']); ?></td>
                <td><?php echo htmlspecialchars((string)$description); ?></td>
                <td><?php echo htmlspecialchars((string)$exigence); ?></td>
                <td><?php echo htmlspecialchars((string)$risque); ?></td>
                <td><?php echo htmlspecialchars((string)$preuve); ?></td>
                <td><?php echo str_pad((string)$constat['fiche_id'], 4, '0', STR_PAD_LEFT); ?></td>
                <td><?php echo htmlspecialchars((string)$constat['date_realisation']); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- Tableau récapitulatif par type -->
    <h3>RÉCAPITULATIF PAR TYPE DE CONSTATATION</h3>
    <table>
        <thead>
            <tr>
                <th>Type</th>
                <th>Nombre</th>
                <th>Pourcentage</th>
                <th>Observations</th>
            </tr>
        </thead>
        <tbody>
            <tr class="pf-row">
                <td><strong>Points Forts (PF)</strong></td>
                <td class="text-center"><?php echo (int)$total_global_pf; ?></td>
                <td class="text-center"><?php echo $total_constatations > 0 ? round(($total_global_pf / $total_constatations) * 100, 1) : 0; ?>%</td>
                <td>Éléments démontrant une bonne maîtrise des processus</td>
            </tr>
            <tr class="pa-row">
                <td><strong>Pistes d'Amélioration (PA)</strong></td>
                <td class="text-center"><?php echo (int)$total_global_pa; ?></td>
                <td class="text-center"><?php echo $total_constatations > 0 ? round(($total_global_pa / $total_constatations) * 100, 1) : 0; ?>%</td>
                <td>Suggestions pour améliorer l'efficacité et l'efficience</td>
            </tr>
            <tr class="ps-row">
                <td><strong>Points Sensibles (PS)</strong></td>
                <td class="text-center"><?php echo (int)$total_global_ps; ?></td>
                <td class="text-center"><?php echo $total_constatations > 0 ? round(($total_global_ps / $total_constatations) * 100, 1) : 0; ?>%</td>
                <td>Points nécessitant une attention particulière</td>
            </tr>
            <tr class="nc-row">
                <td><strong>Non-Conformités (NC)</strong></td>
                <td class="text-center"><?php echo (int)$total_global_nc; ?></td>
                <td class="text-center"><?php echo $total_constatations > 0 ? round(($total_global_nc / $total_constatations) * 100, 1) : 0; ?>%</td>
                <td>Écarts nécessitant des actions correctives immédiates</td>
            </tr>
            <tr class="total-row">
                <td><strong>TOTAL</strong></td>
                <td class="text-center"><strong><?php echo (int)$total_constatations; ?></strong></td>
                <td class="text-center"><strong>100%</strong></td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <div class="footer">
        <p>
            <strong>Rapport généré depuis le système de gestion des audits QLOG</strong><br>
            <em>CELLULE QUALITÉ ANAC - GABON</em><br>
            Le <strong><?php echo date('d/m/Y'); ?></strong> à <strong><?php echo date('H:i'); ?></strong><br>
            Audit ID: <?php echo str_pad((string)$idplan_audit_interne, 4, '0', STR_PAD_LEFT); ?>
        </p>
    </div>
</body>
</html>