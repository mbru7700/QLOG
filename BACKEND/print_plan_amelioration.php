<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");
require_once('acces_processus.php');

// Validation de l'identifiant (INT ZEROFILL) : protection A03.
$idpac = isset($_GET['idpac']) ? (string)$_GET['idpac'] : '';
if ($idpac === '' || !ctype_digit($idpac)) {
    echo "<div class='alert alert-danger text-center'>ID de plan non fourni ou invalide.</div>";
    exit;
}

// Récupération du plan. pac.* garantit la présence de tous les champs saisis,
// les jointures apportent les libellés (processus, pilotes, service, direction).
$sql = "SELECT pac.*,
            origine_source_smq.code_source,
            origine_source_smq.source,
            processus_smq.idprocessus,
            processus_smq.nomprocessus,
            processus_smq.codeprocessus,
            processus_smq.piloteprocessus,
            processus_smq.copiloteprocessus,
            processus_smq.sponsorprocessus,
            service_anac.libserv,
            service_anac.abrevserv,
            direction_anac.libdirec,
            responsable_action_smq.responsable,
            personnel_anac.nomag,
            personnel_anac.prenag,
            DATE_FORMAT(pac.datesaizi, '%d/%m/%Y à %H:%i') AS date_saisie_formatee
        FROM plan_amelioration_continu_smq pac
        LEFT JOIN personnel_anac ON personnel_anac.numat = pac.numat
        LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source = pac.idorigine_source
        LEFT JOIN processus_smq ON processus_smq.idprocessus = pac.idprocessus
        LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable = pac.idresponsable
        LEFT JOIN service_anac ON service_anac.codeserv = processus_smq.codeserv
        LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
        WHERE pac.idpac = ?";

$stmt = $pdo->prepare($sql);
$stmt->execute([$idpac]);
$plan = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$plan) {
    echo "<div class='alert alert-danger text-center'>Plan d'amélioration non trouvé.</div>";
    exit;
}

// Protection IDOR (A01) : hors accès total, le plan doit appartenir aux
// processus habilités de l'utilisateur connecté.
if (!acc_acces_total()) {
    $autorises = array_map('intval', acc_processus_autorises());
    $idproc = (int)($plan['idprocessus'] ?? 0);
    if ($idproc <= 0 || !in_array($idproc, $autorises, true)) {
        echo "<div class='alert alert-danger text-center'>Accès refusé : ce plan ne fait pas partie de vos processus habilités.</div>";
        exit;
    }
}

// Formatage d'une date en jj/mm/aaaa, ou tiret si vide.
$fmt = function ($d) {
    return (!empty($d) && $d != '0000-00-00') ? date('d/m/Y', strtotime($d)) : '-';
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fiche Plan d'Amélioration - <?php echo htmlspecialchars($plan['idpac']); ?></title>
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
                size: A4;
                margin: 5mm 8mm;
            }
            body {
                margin: 0;
                padding: 0;
                font-family: 'Candara', Arial, sans-serif;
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
                border: 2px solid #03224c !important;
                padding: 8px;
            }
            .table {
                border-collapse: collapse;
                width: 100%;
                margin-bottom: 5px;
                font-size: 8pt;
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
                line-height: 1.1;
            }
            .table th {
                background-color: #d9e2f3 !important;
                font-weight: bold;
                text-align: center;
                color: #000;
                font-size: 8pt;
            }
            .section-title {
                background-color: #03224c !important;
                color: white;
                padding: 4px 8px;
                margin: 8px 0 5px 0;
                font-weight: bold;
                font-size: 9pt;
                border-radius: 2px;
                page-break-after: avoid;
            }
            .compact-table th,
            .compact-table td {
                padding: 1px 2px;
                font-size: 7.5pt;
            }
            .info-group,
            .description-box,
            .actions-box {
                page-break-inside: avoid;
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
                max-width: 210mm;
                margin: 0 auto;
                box-shadow: 0 0 15px rgba(0,0,0,0.2);
                min-height: 297mm;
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
            .compact-table th,
            .compact-table td {
                padding: 3px;
                font-size: 10px;
            }
        }

        /* Styles communs */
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
        .document-reference {
            text-align: right;
            font-size: 8pt;
            color: #666;
            margin-bottom: 3px;
        }
        .plan-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            margin-bottom: 10px;
            padding: 8px;
            background-color: #f8f9fa;
            border-radius: 3px;
            font-size: 9pt;
        }
        .plan-info-item {
            margin-bottom: 3px;
        }
        .plan-info-label {
            font-weight: bold;
            color: #03224c;
            display: block;
            font-size: 9pt;
        }
        .plan-info-value {
            font-weight: bold;
            color: #000;
            font-size: 9pt;
        }
        .description-box {
            background-color: #f8f9fa;
            padding: 8px;
            border-radius: 3px;
            margin-bottom: 10px;
            border-left: 3px solid #03224c;
            font-size: 9pt;
            white-space: pre-wrap;
            word-wrap: break-word;
        }
        .actions-box {
            background-color: #e8f4fd;
            padding: 6px 12px;
            border-radius: 3px;
            margin-bottom: 10px;
            font-weight: bold;
            border-left: 3px solid #03224c;
            font-size: 9pt;
        }
        .observation-box {
            border: 1px solid #ccc;
            padding: 8px;
            min-height: 40px;
            margin-top: 3px;
            border-radius: 2px;
            background-color: #fafafa;
            font-size: 9pt;
            line-height: 1.2;
        }
        .refus-box {
            background-color: #f8d7da;
            padding: 8px;
            border-radius: 3px;
            margin-bottom: 10px;
            border-left: 3px solid #dc3545;
            font-size: 9pt;
            white-space: pre-wrap;
            word-wrap: break-word;
        }
        .signature-section {
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #03224c;
            page-break-inside: avoid;
        }
        .signature-line {
            border-bottom: 1px solid #000;
            width: 250px;
            margin: 25px auto 3px auto;
        }
        .signature-name {
            text-align: center;
            font-weight: bold;
            margin-top: 5px;
            font-size: 9pt;
        }
        .signature-text {
            text-align: center;
            font-style: italic;
            color: #666;
            font-size: 8pt;
            margin-bottom: 5px;
        }
        .footer-info {
            text-align: center;
            font-size: 7pt;
            color: #666;
            margin-top: 8px;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .mb-1 { margin-bottom: 5px; }
        .mb-2 { margin-bottom: 8px; }
        .mt-2 { margin-top: 8px; }
        .compact-row { margin-bottom: 3px !important; }
        .badge-statut {
            font-size: 0.85rem;
            padding: 6px 12px;
            border-radius: 20px;
            font-weight: bold;
        }
        .badge-ouvert { background-color: #17a2b8; color: white; }
        .badge-termine { background-color: #28a745; color: white; }
        .badge-terminé { background-color: #28a745; color: white; }
        .badge-cloture { background-color: #6c757d; color: white; }
        .badge-clôturé { background-color: #6c757d; color: white; }
        .badge-annule { background-color: #dc3545; color: white; }
        .badge-annulé { background-color: #dc3545; color: white; }
        .badge-suspendue { background-color: #ffc107; color: #212529; }
        .badge-nature {
            font-size: 0.8rem;
            padding: 4px 8px;
            border-radius: 15px;
            font-weight: bold;
        }
        .badge-AU { background-color: #007bff; color: white; }
        .badge-NC { background-color: #dc3545; color: white; }
        .badge-PA { background-color: #ffc107; color: #212529; }
        .badge-PS { background-color: #6f42c1; color: white; }
        .badge-oui { background-color: #28a745; color: white; }
        .badge-non { background-color: #dc3545; color: white; }
        .badge-attente { background-color: #ffc107; color: #212529; }
        .badge-pac {
            font-size: 0.8rem;
            padding: 4px 10px;
            border-radius: 15px;
            font-weight: bold;
        }
        .badge-retard {
            font-size: 0.75rem;
            padding: 2px 8px;
            border-radius: 12px;
            font-weight: bold;
            background-color: #dc3545;
            color: white;
            margin-left: 6px;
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
        <img src="login-form/images/MAJENTETEPLAN_AMELIORATION.JPG" alt="En-tête ANAC" class="header-image">

        <div class="document-reference">
            Réf : <?php echo strtolower(htmlspecialchars($plan['code_source'] ?? '')); ?><?php echo str_pad($plan['idpac'], 4, '0', STR_PAD_LEFT); ?>
        </div>

        <!-- Informations du plan -->
        <div class="plan-info-grid">
            <div class="plan-info-item">
                <span class="plan-info-label">Réf du constat :</span>
                <span class="plan-info-value"><?php echo strtolower(htmlspecialchars($plan['code_source'] ?? '')); ?><?php echo str_pad($plan['idpac'], 4, '0', STR_PAD_LEFT); ?></span>
            </div>
            <div class="plan-info-item">
                <span class="plan-info-label">Statut :</span>
                <span class="plan-info-value">
                    <span class="badge-statut badge-<?php echo strtolower(htmlspecialchars($plan['statut'] ?? '')); ?>">
                        <?php echo htmlspecialchars($plan['statut'] ?? ''); ?>
                    </span>
                </span>
            </div>
            <div class="plan-info-item">
                <span class="plan-info-label">Nature :</span>
                <span class="plan-info-value">
                    <span class="badge-nature badge-<?php echo htmlspecialchars($plan['nature_constat'] ?? ''); ?>">
                        <?php echo htmlspecialchars($plan['nature_constat'] ?? ''); ?>
                    </span>
                </span>
            </div>
            <div class="plan-info-item">
                <span class="plan-info-label">Origine :</span>
                <span class="plan-info-value"><?php echo htmlspecialchars($plan['source'] ?? ''); ?></span>
            </div>
            <div class="plan-info-item">
                <span class="plan-info-label">Processus :</span>
                <span class="plan-info-value"><?php echo htmlspecialchars($plan['nomprocessus'] ?? ''); ?> (<?php echo htmlspecialchars($plan['codeprocessus'] ?? ''); ?>)</span>
            </div>
            <div class="plan-info-item">
                <span class="plan-info-label">Pilote du processus :</span>
                <span class="plan-info-value"><?php echo !empty($plan['piloteprocessus']) ? htmlspecialchars($plan['piloteprocessus']) : '-'; ?></span>
            </div>
            <div class="plan-info-item">
                <span class="plan-info-label">Co-pilote :</span>
                <span class="plan-info-value"><?php echo !empty($plan['copiloteprocessus']) ? htmlspecialchars($plan['copiloteprocessus']) : '-'; ?></span>
            </div>
            <div class="plan-info-item">
                <span class="plan-info-label">Sponsor :</span>
                <span class="plan-info-value"><?php echo !empty($plan['sponsorprocessus']) ? htmlspecialchars($plan['sponsorprocessus']) : '-'; ?></span>
            </div>
            <div class="plan-info-item">
                <span class="plan-info-label">Responsable de l'action :</span>
                <span class="plan-info-value"><?php echo htmlspecialchars($plan['responsable'] ?? ''); ?></span>
            </div>
            <div class="plan-info-item">
                <span class="plan-info-label">Entité :</span>
                <span class="plan-info-value">
                    <?php echo htmlspecialchars($plan['libserv'] ?? ''); ?><?php echo !empty($plan['abrevserv']) ? ' (' . htmlspecialchars($plan['abrevserv']) . ')' : ''; ?>
                </span>
            </div>
            <div class="plan-info-item">
                <span class="plan-info-label">Direction :</span>
                <span class="plan-info-value"><?php echo htmlspecialchars($plan['libdirec'] ?? ''); ?></span>
            </div>
            <div class="plan-info-item">
                <span class="plan-info-label">Acceptation du PAC :</span>
                <span class="plan-info-value">
                    <?php if (($plan['acceptation_pac'] ?? '') === 'Oui'): ?>
                        <span class="badge-pac badge-oui">Oui, accepté</span>
                    <?php elseif (($plan['acceptation_pac'] ?? '') === 'Non'): ?>
                        <span class="badge-pac badge-non">Non, refusé</span>
                    <?php else: ?>
                        <span class="badge-pac badge-attente">En attente</span>
                    <?php endif; ?>
                </span>
            </div>
            <div class="plan-info-item">
                <span class="plan-info-label">Efficacité de l'action :</span>
                <span class="plan-info-value">
                    <?php if (($plan['action_efficace'] ?? '') === 'Oui'): ?>
                        <span class="badge-pac badge-oui">Oui, efficace</span>
                    <?php elseif (($plan['action_efficace'] ?? '') === 'Non'): ?>
                        <span class="badge-pac badge-non">Non efficace</span>
                    <?php else: ?>
                        <span class="plan-info-value">Non évalué</span>
                    <?php endif; ?>
                </span>
            </div>
        </div>

        <!-- Section Description du constat -->
        <div class="section-title">Description du constat</div>
        <div class="description-box"><?php echo nl2br(htmlspecialchars($plan['description_constat'] ?? '')); ?></div>

        <!-- Section Impact -->
        <div class="section-title">Impact du constat</div>
        <div class="description-box"><?php echo nl2br(htmlspecialchars($plan['impact_constat'] ?? '')); ?></div>

        <!-- Section Corrections et causes (si NC) -->
        <?php if (($plan['nature_constat'] ?? '') === 'NC' && (!empty($plan['correction']) || !empty($plan['causes_constat']) || (!empty($plan['delai_correction']) && $plan['delai_correction'] != '0000-00-00'))): ?>
        <div class="section-title">Corrections et causes (NC)</div>
        <div class="plan-info-grid">
            <?php if (!empty($plan['correction'])): ?>
            <div class="plan-info-item">
                <span class="plan-info-label">Correction appliquée :</span>
                <span class="plan-info-value"><?php echo nl2br(htmlspecialchars($plan['correction'])); ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($plan['delai_correction']) && $plan['delai_correction'] != '0000-00-00'): ?>
            <div class="plan-info-item">
                <span class="plan-info-label">Délai de correction :</span>
                <span class="plan-info-value"><?php echo $fmt($plan['delai_correction']); ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($plan['causes_constat'])): ?>
            <div class="plan-info-item">
                <span class="plan-info-label">Causes identifiées :</span>
                <span class="plan-info-value"><?php echo nl2br(htmlspecialchars($plan['causes_constat'])); ?></span>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Section Actions correctives -->
        <div class="section-title">Actions correctives / corrections prévues</div>
        <div class="description-box"><?php echo nl2br(htmlspecialchars($plan['actions_correctives'] ?? '')); ?></div>

        <!-- Section Collaborateurs -->
        <?php if (!empty($plan['collaborateurs'])): ?>
        <div class="section-title">Collaborateurs</div>
        <div class="actions-box"><?php echo htmlspecialchars($plan['collaborateurs']); ?></div>
        <?php endif; ?>

        <!-- Section Planning -->
        <div class="section-title">Planning</div>
        <table class="table table-bordered compact-table">
            <thead>
                <tr>
                    <th width="20%">Date fin prévue</th>
                    <th width="20%">Date report 1</th>
                    <th width="20%">Date report 2</th>
                    <th width="20%">Mise en œuvre</th>
                    <th width="20%">Vérification efficacité</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="text-center"><?php echo $fmt($plan['date_fin_prevue'] ?? null); ?></td>
                    <td class="text-center"><?php echo $fmt($plan['date_report_1'] ?? null); ?></td>
                    <td class="text-center"><?php echo $fmt($plan['date_report_2'] ?? null); ?></td>
                    <td class="text-center"><?php echo $fmt($plan['date_mise_en_oeuvre'] ?? null); ?></td>
                    <td class="text-center"><?php echo $fmt($plan['date_verification_efficacite'] ?? null); ?></td>
                </tr>
            </tbody>
        </table>

        <!-- Section Preuves de mise en œuvre -->
        <?php if (!empty($plan['ref_preuves_mise_en_oeuvre']) || !empty($plan['ref_preuve_dispo_server'])): ?>
        <div class="section-title">Références des preuves</div>
        <div class="plan-info-grid">
            <?php if (!empty($plan['ref_preuves_mise_en_oeuvre'])): ?>
            <div class="plan-info-item">
                <span class="plan-info-label">Références des preuves :</span>
                <span class="plan-info-value"><?php echo nl2br(htmlspecialchars($plan['ref_preuves_mise_en_oeuvre'])); ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($plan['ref_preuve_dispo_server'])): ?>
            <div class="plan-info-item">
                <span class="plan-info-label">Preuve disponible (serveur) :</span>
                <span class="plan-info-value"><?php echo htmlspecialchars($plan['ref_preuve_dispo_server']); ?></span>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Section Vérification de l'efficacité -->
        <?php if (!empty($plan['critere_verification']) || (!empty($plan['date_verification_efficacite']) && $plan['date_verification_efficacite'] != '0000-00-00')): ?>
        <div class="section-title">Vérification de l'efficacité</div>
        <div class="plan-info-grid">
            <?php if (!empty($plan['date_verification_efficacite']) && $plan['date_verification_efficacite'] != '0000-00-00'): ?>
            <div class="plan-info-item">
                <span class="plan-info-label">Date de vérification :</span>
                <span class="plan-info-value"><?php echo $fmt($plan['date_verification_efficacite']); ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($plan['critere_verification'])): ?>
            <div class="plan-info-item">
                <span class="plan-info-label">Critère de vérification :</span>
                <span class="plan-info-value"><?php echo nl2br(htmlspecialchars($plan['critere_verification'])); ?></span>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Section Nouveaux risques / opportunités -->
        <?php if (!empty($plan['nouveaux_risques_opportunites']) || !empty($plan['nouvo_risque'])): ?>
        <div class="section-title">Nouveaux risques / opportunités</div>
        <div class="description-box"><?php
            if (!empty($plan['nouvo_risque'])) {
                echo nl2br(htmlspecialchars($plan['nouvo_risque']));
            } else {
                echo nl2br(htmlspecialchars($plan['nouveaux_risques_opportunites']));
            }
        ?></div>
        <?php endif; ?>

        <!-- Section Commentaire de refus (si PAC refusé) -->
        <?php if (($plan['acceptation_pac'] ?? '') === 'Non' && !empty($plan['comater_acceptation_pac'])): ?>
        <div class="section-title">Commentaire de refus du PAC</div>
        <div class="refus-box"><?php echo nl2br(htmlspecialchars($plan['comater_acceptation_pac'])); ?></div>
        <?php endif; ?>

        <!-- Section Commentaire final -->
        <?php if (!empty($plan['commentaire'])): ?>
        <div class="section-title">Commentaire final</div>
        <div class="description-box"><?php echo nl2br(htmlspecialchars($plan['commentaire'])); ?></div>
        <?php endif; ?>

        <!-- Section Signature -->
        <div class="signature-section">
            <div class="signature-line"></div>
            <div class="signature-text">Le Responsable de la Cellule Qualité &amp; Gestion de la Sécurité</div>
            <br><br><br>
            <div class="signature-name">Éric Thibault MOUSSOUAMI MOUSSIROU</div>
        </div>

        <!-- Pied de page -->
        <div class="footer-info mt-2">
            Document généré le <?php echo date('d/m/Y à H:i'); ?> depuis QLOG<br>
            Saisi par : <?php echo htmlspecialchars(trim(($plan['nomag'] ?? '') . ' ' . ($plan['prenag'] ?? ''))); ?> le <?php echo htmlspecialchars($plan['date_saisie_formatee'] ?? ''); ?>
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