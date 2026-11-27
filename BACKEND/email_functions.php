<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../mail/PHPMailer/src/Exception.php';
require __DIR__ . '/../mail/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../mail/PHPMailer/src/SMTP.php';

class EmailManager {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    public function getRecipientsForPlan($plan) {
        $recipients = [];
        $today = new DateTime();

        // ===========================================================
        // MODIFICATION : envoi UNIQUEMENT si statut = 'Ouvert'
        // ===========================================================
        if (!isset($plan['statut']) || $plan['statut'] !== 'Ouvert') {
            return $recipients; // Retourner liste vide → pas d'envoi
        }

        $sql = "SELECT piloteprocessus, copiloteprocessus, sponsorprocessus,
                       email_pilote, email_copilote, email_sponsor
                FROM processus_smq WHERE idprocessus = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$plan['idprocessus']]);
        $processus = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$processus) return $recipients;

        $date1Depassee = false;
        $date2Depassee = false;

        foreach (['date_fin_prevue','date_report_1'] as $d) {
            if (!empty($plan[$d]) && $plan[$d] != '0000-00-00' && new DateTime($plan[$d]) < $today) {
                $date1Depassee = true;
            }
        }

        if (!empty($plan['date_report_2']) && $plan['date_report_2'] != '0000-00-00' && new DateTime($plan['date_report_2']) < $today) {
            $date2Depassee = true;
        }

        if ($date1Depassee) {
            if ($processus['email_pilote']) {
                $recipients[] = [
                    'email' => $processus['email_pilote'],
                    'name'  => $processus['piloteprocessus'],
                    'role'  => 'Pilote du processus'
                ];
            }
            if ($processus['email_copilote']) {
                $recipients[] = [
                    'email' => $processus['email_copilote'],
                    'name'  => $processus['copiloteprocessus'],
                    'role'  => 'Co-pilote du processus'
                ];
            }
        }

        if ($date2Depassee && $processus['email_sponsor']) {
            $recipients[] = [
                'email' => $processus['email_sponsor'],
                'name'  => $processus['sponsorprocessus'],
                'role'  => 'Sponsor du processus'
            ];
        }

        return $recipients;
    }

    public function sendReminderEmail($plan, $recipients) {
        if (empty($recipients)) {
            return [];
        }

        $refPlan = strtoupper($plan['code_source']) . str_pad($plan['idpac'], 4, '0', STR_PAD_LEFT);
        $subject = "QLOG – Rappel d'échéance | Plan d'Amélioration $refPlan";

        // ===========================================================
        // MODIFICATION : URL bouton → page de connexion QLOG
        // ===========================================================
        $url = "http://192.168.5.3:7700/QLOG/BACKEND/login-form/index.php";

        $message = "
<!DOCTYPE html>
<html lang='fr'>
<head>
<meta charset='UTF-8'>
<style>
body { margin:0; padding:0; background:#f1f4f8; font-family: Candara, Arial, sans-serif; }
.container { max-width:650px; margin:20px auto; background:#ffffff; border-radius:8px; overflow:hidden; box-shadow:0 4px 12px rgba(0,0,0,0.1); }
.header img { width:100%; display:block; }
.title { background:#003366; color:#fff; padding:20px; text-align:center; }
.content { padding:25px; color:#333; }
.alert { background:#fff4e5; border-left:5px solid #ff9800; padding:15px; margin-bottom:20px; font-weight:bold; }
.box { background:#f8fafc; border:1px solid #e0e6ed; border-radius:6px; padding:15px; margin-bottom:20px; }
.box h4 { margin-top:0; color:#003366; }
ul { padding-left:18px; }
.date-expired { color:#d32f2f; font-weight:bold; }
.date-warning { color:#f9a825; font-weight:bold; }
.btn { display:inline-block; margin-top:20px; background:#003366; color:#ffffff !important; padding:12px 25px; border-radius:30px; text-decoration:none; font-weight:bold; }
.footer { background:#f1f4f8; padding:15px; text-align:center; font-size:12px; color:#555; }
</style>
</head>
<body>
<div class='container'>
<div class='header'>
<img src='https://anacgabon.org/wp-content/uploads/2024/10/banierenteanac.png'>
</div>
<div class='title'>
<h2>Rappel d'échéance – Plan d'Amélioration</h2>
<h3>Référence du Constat : $refPlan</h3>
</div>
<div class='content'>
<div class='alert'>
⚠️ Ce plan d'amélioration a dépassé une ou plusieurs échéances et nécessite votre attention immédiate.
</div>
<div class='box'>
<h4>Informations générales</h4>
<p><strong>Description du constat :</strong> ".htmlspecialchars($plan['description_constat'])."</p>
<p><strong>Processus :</strong> ".htmlspecialchars($plan['codeprocessus'])." – ".htmlspecialchars($plan['nomprocessus'])."</p>
<p><strong>Nature du constat :</strong> ".htmlspecialchars($plan['nature_constat'])."</p>
<p><strong>Statut :</strong> ".htmlspecialchars($plan['statut'])."</p>
<p><strong>Responsable de l'action :</strong> ".htmlspecialchars($plan['responsable'])."</p>
</div>
<div class='box'>
<h4>Échéances</h4>
<ul>";

        foreach ([
            'Date fin prévue' => $plan['date_fin_prevue'],
            'Date report 1'   => $plan['date_report_1'],
            'Date report 2'   => $plan['date_report_2']
        ] as $label => $date) {
            if ($date && $date != '0000-00-00') {
                $d    = new DateTime($date);
                $today2 = new DateTime();
                $diff = $today2->diff($d)->days;
                if ($d < $today2) {
                    $message .= "<li class='date-expired'>$label : ".date('d/m/Y', strtotime($date))." (retard $diff j)</li>";
                } else {
                    $message .= "<li>$label : ".date('d/m/Y', strtotime($date))."</li>";
                }
            }
        }

        $message .= "
</ul>
<p><strong>Retard actuel :</strong> ".$this->calculateDelay($plan)." jour(s)</p>
<a href='$url' class='btn'>📋 Consulter le plan d'amélioration</a>
</div>
</div>
<div class='footer'>
Ce message est généré automatiquement par le système QLOG – ANAC Gabon.<br>
Merci de ne pas répondre à cet email.
</div>
</div>
</body>
</html>";

        $results = [];
        foreach ($recipients as $r) {
            $results[] = [
                'email' => $r['email'],
                'name'  => $r['name'],
                'role'  => $r['role'],
                'success' => $this->sendEmail($r['email'], $r['name'], $subject, $message)
            ];
        }
        return $results;
    }

    public function sendBulkReminders($plans) {
        $total_sent   = 0;
        $total_failed = 0;
        $details      = [];

        foreach ($plans as $plan) {
            $recipients = $this->getRecipientsForPlan($plan);

            if (empty($recipients)) {
                continue;
            }

            $results = $this->sendReminderEmail($plan, $recipients);

            foreach ($results as $result) {
                if ($result['success']) {
                    $total_sent++;
                } else {
                    $total_failed++;
                }
                $details[] = [
                    'plan_id'   => $plan['idpac'],
                    'plan_ref'  => strtoupper($plan['code_source']) . str_pad($plan['idpac'], 4, '0', STR_PAD_LEFT),
                    'recipient' => $result['name'],
                    'email'     => $result['email'],
                    'role'      => $result['role'],
                    'success'   => $result['success']
                ];
            }

            usleep(100000); // 0.1 seconde
        }

        return [
            'total'   => count($plans),
            'sent'    => $total_sent,
            'failed'  => $total_failed,
            'details' => $details
        ];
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

    private function calculateDelay($plan) {
        $today = new DateTime();
        $dates = [];
        foreach (['date_fin_prevue','date_report_1','date_report_2'] as $d) {
            if (!empty($plan[$d]) && $plan[$d] != '0000-00-00') {
                $dates[] = new DateTime($plan[$d]);
            }
        }
        if (!$dates) return 0;
        $last = end($dates);
        return ($last < $today) ? $today->diff($last)->days : 0;
    }
}
?>