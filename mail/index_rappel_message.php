<?php
/**
 * index_rappel_message.php  (dossier mail)
 * -----------------------------------------------------------------------------
 * Fonction d'envoi d'email (rappel de tache). Les identifiants SMTP proviennent
 * des variables d'environnement (.env), jamais ecrits en clair ici.
 * -----------------------------------------------------------------------------
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/PHPMailer/src/Exception.php';
require __DIR__ . '/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/src/SMTP.php';
require_once __DIR__ . '/../env_smq.php';

function envoie_mail($desti_name, $desti_email, $subject, $message, $uploaded_file_path)
{
    $mail = new PHPMailer();
    $mail->isSMTP();
    $mail->SMTPDebug = 0;
    $mail->Host      = env_smq('SMTP_HOST', 'smtp.gmail.com');
    $mail->SMTPAuth  = true;

    if (!empty($uploaded_file_path) && is_file($uploaded_file_path)) {
        $mail->addAttachment($uploaded_file_path);
    }

    $mail->Username   = env_smq('SMTP_USERNAME', '');
    $mail->Password   = env_smq('SMTP_PASSWORD', '');
    $mail->SMTPSecure = (env_smq('SMTP_ENCRYPTION', 'ssl') === 'tls')
        ? PHPMailer::ENCRYPTION_STARTTLS
        : PHPMailer::ENCRYPTION_SMTPS;
    $mail->Port       = (int) env_smq('SMTP_PORT', 465);
    $mail->setFrom(
        env_smq('SMTP_FROM_EMAIL', env_smq('SMTP_USERNAME', '')),
        'QLOG: MESSAGE DE RAPPEL'
    );
    $mail->CharSet  = 'UTF-8';
    $mail->Encoding = 'base64';

    $mail->addAddress($desti_email, $desti_name);
    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body    = $message;
    $mail->setLanguage('fr');

    return $mail->Send() ? true : false;
}