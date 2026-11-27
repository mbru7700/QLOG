<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../mail/PHPMailer/src/Exception.php';
require __DIR__ . '/../mail/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../mail/PHPMailer/src/SMTP.php';

class EmailManagerEvaluation {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    public function getRecipientsForEvaluation($plan, $isOverdue = false) {
        $recipients = [];

        if (!empty($plan['email_pilote'])) {
            $recipients[] = ['email' => $plan['email_pilote'],   'name' => $plan['piloteprocessus'],   'role' => 'Pilote'];
        }
        if (!empty($plan['email_copilote'])) {
            $recipients[] = ['email' => $plan['email_copilote'], 'name' => $plan['copiloteprocessus'], 'role' => 'Co-pilote'];
        }
        if ($isOverdue && !empty($plan['email_sponsor'])) {
            $recipients[] = ['email' => $plan['email_sponsor'],  'name' => $plan['sponsorprocessus'],  'role' => 'Sponsor'];
        }
        return $recipients;
    }

    public function sendEvaluationReminderEmail($plan, $recipients, $jours_restants = null) {
        if (empty($recipients)) return [];

        $refPlan   = strtoupper($plan['code_source']) . str_pad($plan['idpac'], 4, '0', STR_PAD_LEFT);
        $isOverdue = ($jours_restants !== null && $jours_restants < 0);

        $date_evaluation = 'Non définie';
        $message_urgence = '';

        if (!empty($plan['date_mise_en_oeuvre']) && $plan['date_mise_en_oeuvre'] != '0000-00-00') {
            try {
                $d_meo   = new DateTime($plan['date_mise_en_oeuvre']);
                $d_eval  = clone $d_meo;
                $d_eval->modify('+3 months');
                $date_evaluation = $d_eval->format('d/m/Y');

                if ($isOverdue) {
                    $jd = abs($jours_restants);
                    $message_urgence = "<div style='background:#f8d7da;color:#721c24;padding:15px;border-radius:5px;margin-bottom:15px;'>
                        <strong>⚠️ ÉVALUATION EN RETARD :</strong> Cette évaluation est dépassée de {$jd} jour(s) !</div>";
                } elseif ($jours_restants <= 7) {
                    $message_urgence = "<div style='background:#fff3cd;color:#856404;padding:15px;border-radius:5px;margin-bottom:15px;'>
                        <strong>⚠️ URGENT :</strong> Cette évaluation est dans {$jours_restants} jour(s) !</div>";
                } elseif ($jours_restants <= 30) {
                    $message_urgence = "<div style='background:#e3f2fd;color:#0c5460;padding:15px;border-radius:5px;margin-bottom:15px;'>
                        <strong>📅 RAPPEL :</strong> Cette évaluation est dans {$jours_restants} jour(s).</div>";
                }
            } catch (Exception $e) {
                $date_evaluation = 'Date invalide';
            }
        }

        if ($isOverdue) {
            $subject = "QLOG – Évaluation d'efficacité EN RETARD | Plan $refPlan (Retard : " . abs($jours_restants) . " jours)";
        } else {
            $subject = "QLOG – Rappel d'évaluation d'efficacité | Plan $refPlan" .
                       ($jours_restants !== null ? " (J-$jours_restants)" : "");
        }

        // MODIFICATION : URL → page de connexion QLOG
        $url = "http://192.168.5.3:7700/QLOG/BACKEND/login-form/index.php";

        $results = [];
        foreach ($recipients as $recipient) {
            $message   = $this->generateEmailContent($plan, $refPlan, $date_evaluation, $url, $message_urgence, $jours_restants, $recipient['role']);
            $results[] = [
                'email'   => $recipient['email'],
                'name'    => $recipient['name'],
                'role'    => $recipient['role'],
                'success' => $this->sendEmail($recipient['email'], $recipient['name'], $subject, $message)
            ];
        }
        return $results;
    }

    private function generateEmailContent($plan, $refPlan, $date_evaluation, $url, $message_urgence, $jours_restants, $recipient_role) {
        $isOverdue = ($jours_restants !== null && $jours_restants < 0);
        if ($isOverdue && $recipient_role === 'Sponsor') {
            return $this->generateSponsorOverdueContent($plan, $refPlan, $date_evaluation, $url, $message_urgence, $jours_restants);
        }
        return $this->generateNormalReminderContent($plan, $refPlan, $date_evaluation, $url, $message_urgence, $jours_restants);
    }

    private function generateNormalReminderContent($plan, $refPlan, $date_evaluation, $url, $message_urgence, $jours_restants) {
        $css = "body{margin:0;padding:0;background:#f1f4f8;font-family:Candara,Arial,sans-serif}
.container{max-width:650px;margin:20px auto;background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,.1)}
.header img{width:100%;display:block}
.title{background:#003366;color:#fff;padding:20px;text-align:center}
.content{padding:25px;color:#333}
.box{background:#f8fafc;border:1px solid #e0e6ed;border-radius:6px;padding:15px;margin-bottom:20px}
.box h4{margin-top:0;color:#003366}
.dates-box{background:#eaf4fb;border:1px solid #b8daff;border-radius:6px;padding:15px;margin-bottom:20px}
.dates-box h4{margin-top:0;color:#004085}
.dates-box ul{margin:0;padding-left:20px}
.dates-box li{margin-bottom:7px}
.btn{display:inline-block;margin-top:20px;background:#003366;color:#fff!important;padding:12px 25px;border-radius:30px;text-decoration:none;font-weight:bold}
.info-grid{display:grid;grid-template-columns:1fr 1fr;gap:15px;margin-bottom:20px}
.info-item{background:#fff;padding:10px;border-radius:5px;border:1px solid #e0e6ed}
.footer{background:#f1f4f8;padding:15px;text-align:center;font-size:12px;color:#555}";

        $date_meo_str = (!empty($plan['date_mise_en_oeuvre']) && $plan['date_mise_en_oeuvre'] != '0000-00-00')
            ? date('d/m/Y', strtotime($plan['date_mise_en_oeuvre'])) : 'Non définie';

        return "<!DOCTYPE html><html lang='fr'><head><meta charset='UTF-8'><style>{$css}</style></head>
<body><div class='container'>
<div class='header'><img src='https://anacgabon.org/wp-content/uploads/2024/10/banierenteanac.png'></div>
<div class='title'><h2>Rappel d'Évaluation d'Efficacité</h2><h3>Plan d'Amélioration : $refPlan</h3></div>
<div class='content'>
{$message_urgence}
<div class='box'><h4>Informations du plan</h4>
<div class='info-grid'>
  <div class='info-item'><strong>Description :</strong><br>" . htmlspecialchars($plan['description_constat']) . "</div>
  <div class='info-item'><strong>Processus :</strong><br>" . htmlspecialchars($plan['codeprocessus']) . " – " . htmlspecialchars($plan['nomprocessus']) . "</div>
  <div class='info-item'><strong>Nature :</strong><br>" . htmlspecialchars($plan['nature_constat']) . "</div>
  <div class='info-item'><strong>Responsable :</strong><br>" . htmlspecialchars($plan['responsable']) . "</div>
</div></div>

<div class='dates-box'><h4>📅 Dates importantes</h4>
<ul>
  <li><strong>Date de mise en œuvre :</strong> {$date_meo_str}</li>
  <li><strong>Date d'évaluation prévue :</strong> {$date_evaluation}</li>
  <li><strong>Référence réglementaire :</strong> Évaluation à réaliser au plus tôt 3 mois après la mise en œuvre</li>
  <li><strong>Exigence interne :</strong> Évaluation à réaliser 3 mois après la mise en œuvre</li>
</ul></div>

<div class='box'><h4>Instructions pour l'évaluation</h4>
<p>En tant que pilote / co-pilote du processus, vous êtes responsable de l'évaluation de l'efficacité de ce plan d'amélioration :</p>
<ol>
  <li>Connectez-vous au système QLOG via le bouton ci-dessous</li>
  <li>Accédez à la page de détail du plan concerné</li>
  <li>Remplissez la section « Vérification de l'efficacité »</li>
  <li>Indiquez si l'action est efficace ou non</li>
  <li>Définissez les critères d'efficacité</li>
</ol>
<a href='$url' class='btn'>🔐 Accéder au plan d'amélioration</a>
</div>
</div>
<div class='footer'>Ce message est généré automatiquement par le système QLOG – ANAC Gabon.<br>
<strong>Cellule Qualité – Système de Management de la Qualité</strong><br>
Merci de ne pas répondre à cet email.</div>
</div></body></html>";
    }

    private function generateSponsorOverdueContent($plan, $refPlan, $date_evaluation, $url, $message_urgence, $jours_restants) {
        $jours_depasses = abs($jours_restants);

        $css = "body{margin:0;padding:0;background:#f1f4f8;font-family:Candara,Arial,sans-serif}
.container{max-width:650px;margin:20px auto;background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,.1)}
.header img{width:100%;display:block}
.title{background:#dc3545;color:#fff;padding:20px;text-align:center}
.content{padding:25px;color:#333}
.box{background:#f8fafc;border:1px solid #e0e6ed;border-radius:6px;padding:15px;margin-bottom:20px}
.box h4{margin-top:0;color:#003366}
.dates-box{background:#eaf4fb;border:1px solid #b8daff;border-radius:6px;padding:15px;margin-bottom:20px}
.dates-box h4{margin-top:0;color:#004085}
.dates-box ul{margin:0;padding-left:20px}
.dates-box li{margin-bottom:7px}
.btn{display:inline-block;margin-top:20px;background:#dc3545;color:#fff!important;padding:12px 25px;border-radius:30px;text-decoration:none;font-weight:bold}
.info-grid{display:grid;grid-template-columns:1fr 1fr;gap:15px;margin-bottom:20px}
.info-item{background:#fff;padding:10px;border-radius:5px;border:1px solid #e0e6ed}
.alert-urgent{background:#f8d7da;color:#721c24;padding:15px;border-radius:5px;margin-bottom:20px;border-left:5px solid #dc3545}
.footer{background:#f1f4f8;padding:15px;text-align:center;font-size:12px;color:#555}";

        $date_meo_str = (!empty($plan['date_mise_en_oeuvre']) && $plan['date_mise_en_oeuvre'] != '0000-00-00')
            ? date('d/m/Y', strtotime($plan['date_mise_en_oeuvre'])) : 'Non définie';

        return "<!DOCTYPE html><html lang='fr'><head><meta charset='UTF-8'><style>{$css}</style></head>
<body><div class='container'>
<div class='header'><img src='https://anacgabon.org/wp-content/uploads/2024/10/banierenteanac.png'></div>
<div class='title'><h2>ALERTE : Évaluation d'Efficacité EN RETARD</h2><h3>Plan d'Amélioration : $refPlan</h3></div>
<div class='content'>
<div class='alert-urgent'>
<strong>⚠️ NOTIFICATION AU SPONSOR :</strong><br>
L'évaluation d'efficacité du plan <strong>$refPlan</strong> est en retard de <strong>{$jours_depasses} jour(s)</strong>.<br>
Le pilote <strong>" . htmlspecialchars($plan['piloteprocessus']) . "</strong> n'a pas encore réalisé l'évaluation.
</div>

<div class='box'><h4>Informations du plan en retard</h4>
<div class='info-grid'>
  <div class='info-item'><strong>Description :</strong><br>" . htmlspecialchars($plan['description_constat']) . "</div>
  <div class='info-item'><strong>Processus :</strong><br>" . htmlspecialchars($plan['codeprocessus']) . " – " . htmlspecialchars($plan['nomprocessus']) . "</div>
  <div class='info-item'><strong>Pilote :</strong><br>" . htmlspecialchars($plan['piloteprocessus']) . "<br><small>" . htmlspecialchars($plan['email_pilote']) . "</small></div>
  <div class='info-item'><strong>Date d'évaluation prévue :</strong><br>{$date_evaluation}<br><small><strong>RETARD : {$jours_depasses} jour(s)</strong></small></div>
</div></div>

<div class='dates-box'><h4>📅 Dates importantes</h4>
<ul>
  <li><strong>Date de mise en œuvre :</strong> {$date_meo_str}</li>
  <li><strong>Date d'évaluation prévue :</strong> {$date_evaluation}</li>
  <li><strong>Référence réglementaire :</strong> Évaluation à réaliser au plus tôt 3 mois après la mise en œuvre</li>
  <li><strong>Exigence interne :</strong> Évaluation à réaliser 3 mois après la mise en œuvre</li>
</ul></div>

<div class='box'><h4>Action requise en tant que Sponsor</h4>
<p>En votre qualité de Sponsor du processus, vous êtes informé que l'évaluation d'efficacité n'a pas été réalisée dans les délais réglementaires.</p>
<ol>
  <li>Contacter le pilote <strong>" . htmlspecialchars($plan['piloteprocessus']) . "</strong> pour lui rappeler son obligation</li>
  <li>S'assurer que l'évaluation soit réalisée dans les plus brefs délais</li>
  <li>Suivre la progression via le système QLOG</li>
  <li>Prendre les mesures nécessaires en cas de récidive</li>
</ol>
<a href='$url' class='btn'>🔐 Accéder au plan d'amélioration</a>
</div>
</div>
<div class='footer'>Ce message est généré automatiquement par le système QLOG – ANAC Gabon.<br>
<strong>Cellule Qualité – Système de Management de la Qualité</strong><br>
Notification au Sponsor pour suivi des évaluations en retard.</div>
</div></body></html>";
    }

    public function sendBulkEvaluationReminders($plans, $seuil_jours = 30, $filter_type = 'seuil') {
        $total_sent   = 0;
        $total_failed = 0;
        $details      = [];
        $today        = new DateTime();

        foreach ($plans as $plan) {
            $jours_restants = 0;
            $isOverdue      = false;

            if (!empty($plan['date_mise_en_oeuvre']) && $plan['date_mise_en_oeuvre'] != '0000-00-00') {
                try {
                    $d_meo  = new DateTime($plan['date_mise_en_oeuvre']);
                    $d_eval = clone $d_meo;
                    $d_eval->modify('+3 months');
                    $interval       = $today->diff($d_eval);
                    $jours_restants = $interval->days;
                    if ($interval->invert) { $jours_restants = -$jours_restants; $isOverdue = true; }

                    $shouldSend = ($filter_type === 'depassees') ? $isOverdue : ($jours_restants <= $seuil_jours && $jours_restants >= 0);
                    if (!$shouldSend) continue;
                } catch (Exception $e) { continue; }
            }

            $recipients = $this->getRecipientsForEvaluation($plan, $isOverdue);
            if (empty($recipients)) continue;

            $results = $this->sendEvaluationReminderEmail($plan, $recipients, $jours_restants);
            foreach ($results as $result) {
                if ($result['success']) { $total_sent++; } else { $total_failed++; }
                $details[] = [
                    'plan_id'   => $plan['idpac'],
                    'plan_ref'  => strtoupper($plan['code_source']) . str_pad($plan['idpac'], 4, '0', STR_PAD_LEFT),
                    'recipient' => $result['name'],
                    'email'     => $result['email'],
                    'role'      => $result['role'],
                    'success'   => $result['success']
                ];
            }
            usleep(100000);
        }

        return ['total' => count($plans), 'sent' => $total_sent, 'failed' => $total_failed, 'details' => $details];
    }

    private function sendEmail($toEmail, $toName, $subject, $message) {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'siganac.anacgabon@gmail.com';
            $mail->Password   = 'phffcbxvhxasnxkz';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port       = 465;
            $mail->setFrom('siganac.anacgabon@gmail.com', 'QLOG – SMQ');
            $mail->addAddress($toEmail, $toName);
            $mail->isHTML(true);
            $mail->CharSet = 'UTF-8';
            $mail->Subject = $subject;
            $mail->Body    = $message;
            $mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Erreur d'envoi email à $toEmail: " . $e->getMessage());
            return false;
        }
    }
}
?>