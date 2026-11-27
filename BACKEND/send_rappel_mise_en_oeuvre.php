<?php
// Rappel aux pilotes et co-pilotes : PAC acceptés en attente de mise en œuvre.
// Un email par processus, avec le tableau récapitulatif de ses PAC.
// Réponse strictement JSON.
ini_set('display_errors', '0');
error_reporting(E_ALL);
ob_start();
set_time_limit(0);
ignore_user_abort(true);

session_start();
require_once('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../mail/PHPMailer/src/Exception.php';
require __DIR__ . '/../mail/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../mail/PHPMailer/src/SMTP.php';

// Base URL du système (lien « Suivre » dans l'email).
const QLOG_BASE_URL = 'http://192.168.5.3:7700/QLOG/BACKEND/';

/** Réponse JSON propre : vide tout tampon de sortie parasite avant d'écrire. */
function repondreJson($data, $code = 200) {
    while (ob_get_level() > 0) { ob_end_clean(); }
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/** Envoi d'un email HTML via le compte SMTP QLOG. */
function envoyerEmailRappel($toEmail, $toName, $subject, $html) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'siganac.anacgabon@gmail.com';
        $mail->Password   = 'phffcbxvhxasnxkz';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = 465;
        $mail->setFrom('siganac.anacgabon@gmail.com', 'QLOG - SMQ');
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Rappel mise en oeuvre, echec email a $toEmail : " . $mail->ErrorInfo);
        return false;
    }
}

// Seule la Cellule Qualité (accès total : Administrateur ou codeserv 8) peut envoyer.
if (!acc_acces_total()) {
    repondreJson(['success' => false, 'message' => 'Action réservée à la Cellule Qualité.'], 403);
}

try {
    // PAC acceptés dont la mise en œuvre n'a pas démarré, non annulés/suspendus.
    $sql = "SELECT pac.idpac,
                   origine_source_smq.code_source,
                   pac.description_constat,
                   pac.actions_correctives,
                   pac.nature_constat,
                   pac.acceptation_pac,
                   pac.date_fin_prevue,
                   pac.statut,
                   responsable_action_smq.responsable,
                   ps.idprocessus,
                   ps.codeprocessus,
                   ps.nomprocessus,
                   ps.piloteprocessus,
                   ps.copiloteprocessus,
                   ps.email_pilote,
                   ps.email_copilote
            FROM plan_amelioration_continu_smq pac
            LEFT JOIN origine_source_smq ON origine_source_smq.idorigine_source = pac.idorigine_source
            LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
            LEFT JOIN responsable_action_smq ON responsable_action_smq.idresponsable = pac.idresponsable
            WHERE pac.acceptation_pac = 'Oui'
              AND (pac.date_mise_en_oeuvre IS NULL OR pac.date_mise_en_oeuvre = '0000-00-00' OR pac.date_mise_en_oeuvre = '')
              AND (pac.statut IS NULL OR pac.statut NOT IN ('Annulé','Suspendue'))
            ORDER BY ps.codeprocessus, pac.idpac DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($plans)) {
        repondreJson(['success' => false, 'message' => "Aucun PAC accepté en attente de mise en œuvre."]);
    }

    // Regrouper par processus.
    $parProcessus = [];
    foreach ($plans as $p) {
        $idproc = (int)($p['idprocessus'] ?? 0);
        if (!isset($parProcessus[$idproc])) {
            $parProcessus[$idproc] = [
                'codeprocessus'     => $p['codeprocessus'] ?? '',
                'nomprocessus'      => $p['nomprocessus'] ?? '',
                'piloteprocessus'   => $p['piloteprocessus'] ?? '',
                'copiloteprocessus' => $p['copiloteprocessus'] ?? '',
                'email_pilote'      => $p['email_pilote'] ?? '',
                'email_copilote'    => $p['email_copilote'] ?? '',
                'plans'             => [],
            ];
        }
        $parProcessus[$idproc]['plans'][] = $p;
    }

    $emails_envoyes  = 0;
    $emails_echoues  = 0;
    $processus_traites = 0;
    $sans_destinataire = 0;
    $details = [];

    foreach ($parProcessus as $idproc => $grp) {
        $destinataires = [];
        if (!empty($grp['email_pilote'])) {
            $destinataires[] = ['email' => $grp['email_pilote'], 'name' => $grp['piloteprocessus'], 'role' => 'Pilote'];
        }
        if (!empty($grp['email_copilote'])) {
            $destinataires[] = ['email' => $grp['email_copilote'], 'name' => $grp['copiloteprocessus'], 'role' => 'Co-pilote'];
        }
        if (empty($destinataires)) {
            $sans_destinataire++;
            continue;
        }

        $html = construireEmailRappel($grp);
        $procLabel = trim(($grp['codeprocessus'] ?? '') . ' - ' . ($grp['nomprocessus'] ?? ''));
        $subject = "QLOG - PAC acceptés à mettre en œuvre | Processus " . $grp['codeprocessus'];

        $processus_traites++;
        foreach ($destinataires as $d) {
            $ok = envoyerEmailRappel($d['email'], $d['name'], $subject, $html);
            if ($ok) { $emails_envoyes++; } else { $emails_echoues++; }
            $details[] = [
                'processus' => $procLabel,
                'role'      => $d['role'],
                'email'     => $d['email'],
                'nb_pac'    => count($grp['plans']),
                'success'   => $ok,
            ];
        }
        usleep(100000);
    }

    repondreJson([
        'success'           => true,
        'message'           => "Rappels envoyés pour $processus_traites processus.",
        'processus_traites' => $processus_traites,
        'emails_sent'       => $emails_envoyes,
        'emails_failed'     => $emails_echoues,
        'sans_destinataire' => $sans_destinataire,
        'details'           => $details,
    ]);

} catch (Throwable $e) {
    repondreJson(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()], 500);
}

/** Construit le corps HTML de l'email récapitulatif d'un processus. */
function construireEmailRappel(array $grp) {
    $url = QLOG_BASE_URL . 'login-form/index.php';

    $css = "body{margin:0;padding:0;background:#f1f4f8;font-family:Candara,Arial,sans-serif}
.container{max-width:860px;margin:20px auto;background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,.1)}
.title{background:#03224c;color:#fff;padding:20px;text-align:center}
.content{padding:24px;color:#333}
.intro{background:#fff3e6;border-left:5px solid #fd7e14;border-radius:8px;padding:14px 18px;margin-bottom:20px;color:#7a3d00;font-size:13.5px;line-height:1.6}
table.recap{width:100%;border-collapse:collapse;margin-top:12px;font-size:12px}
table.recap th{background:#03224c;color:#fff;padding:8px;border:1px solid #03224c;text-align:left}
table.recap td{border:1px solid #cdd6e4;padding:7px;vertical-align:top}
table.recap tr:nth-child(even){background:#f6f8fc}
.badge{display:inline-block;padding:2px 8px;border-radius:12px;color:#fff;font-weight:bold;font-size:11px}
.btn{display:inline-block;margin-top:18px;background:#03224c;color:#fff !important;padding:11px 22px;border-radius:26px;text-decoration:none;font-weight:bold}
.footer{background:#f1f4f8;padding:15px;text-align:center;font-size:12px;color:#555}";

    $natureBg = [
        'NC' => '#dc3545', 'PA' => '#ffc107', 'PS' => '#6f42c1', 'SA' => '#20c997', 'AA' => '#fd7e14',
    ];

    $lignes = '';
    foreach ($grp['plans'] as $p) {
        $ref = strtoupper((string)($p['code_source'] ?? '')) . str_pad((string)$p['idpac'], 4, '0', STR_PAD_LEFT);
        $action = trim((string)($p['actions_correctives'] ?? ''));
        if ($action === '') { $action = (string)($p['description_constat'] ?? ''); }
        if (mb_strlen($action) > 90) { $action = mb_substr($action, 0, 90) . '…'; }
        $nat = (string)($p['nature_constat'] ?? '');
        $bg = $natureBg[$nat] ?? '#6c757d';
        $txtNat = ($nat === 'PA') ? '#212529' : '#fff';
        $dfp = (!empty($p['date_fin_prevue']) && $p['date_fin_prevue'] != '0000-00-00')
            ? date('d/m/Y', strtotime($p['date_fin_prevue'])) : '-';
        $lienSuivre = QLOG_BASE_URL . 'edit_plan_amelioration.php?idpac=' . (int)$p['idpac'];

        $lignes .= '<tr>'
            . '<td><strong>' . htmlspecialchars($ref) . '</strong></td>'
            . '<td>' . htmlspecialchars((string)($p['responsable'] ?? '')) . '</td>'
            . '<td>' . htmlspecialchars($action) . '</td>'
            . '<td><span class="badge" style="background:' . $bg . ';color:' . $txtNat . ';">' . htmlspecialchars($nat) . '</span></td>'
            . '<td>' . htmlspecialchars(trim(($p['codeprocessus'] ?? '') . ' - ' . ($p['nomprocessus'] ?? ''))) . '</td>'
            . '<td>Accepté</td>'
            . '<td>' . htmlspecialchars($dfp) . '</td>'
            . '<td>' . htmlspecialchars((string)($p['statut'] ?? '')) . '</td>'
            . '<td><a href="' . htmlspecialchars($lienSuivre) . '">Suivre</a></td>'
            . '</tr>';
    }

    $procLabel = htmlspecialchars(trim(($grp['codeprocessus'] ?? '') . ' - ' . ($grp['nomprocessus'] ?? '')));
    $nbPac = count($grp['plans']);

    return "<!DOCTYPE html><html lang='fr'><head><meta charset='UTF-8'><style>{$css}</style></head>
<body><div class='container'>
<div class='title'><h2>Plans d'amélioration à mettre en œuvre</h2><h3>Processus : {$procLabel}</h3></div>
<div class='content'>
<div class='intro'>
Bonjour,<br>
En tant que <strong>pilote ou co-pilote</strong> du processus <strong>{$procLabel}</strong>, les plans d'amélioration ci-dessous ont été <strong>acceptés</strong> mais leur <strong>mise en œuvre n'a pas encore démarré</strong>.
Merci de les <strong>mettre en œuvre</strong> et de <strong>renseigner la preuve de l'action réalisée</strong> dans QLOG, afin que la <strong>Cellule Qualité</strong> puisse saisir la <strong>date de mise en œuvre</strong> et términer l'action.
</div>
<p style='font-weight:700;color:#03224c;'>{$nbPac} PAC en attente de mise en œuvre pour ce processus :</p>
<table class='recap'>
<thead>
<tr>
  <th>Réf PAC</th><th>Responsable</th><th>Action corrective / Constat</th><th>Nature</th>
  <th>Processus</th><th>Acceptation</th><th>Date fin prévue</th><th>Statut</th><th>Suivre</th>
</tr>
</thead>
<tbody>
{$lignes}
</tbody>
</table>
<a href='{$url}' class='btn'>Accéder à QLOG</a>
</div>
<div class='footer'>Message généré automatiquement par le système QLOG - ANAC Gabon.<br>
<strong>Cellule Qualité - Système de Management de la Qualité</strong><br>
Merci de ne pas répondre à cet email.</div>
</div></body></html>";
}