<?php
/**
 * config_mail_smq.php  (dossier BACKEND)
 * -----------------------------------------------------------------------------
 * Configuration SMTP des envois du module SMQ. Les valeurs proviennent des
 * variables d'environnement (.env) ; aucun secret n'est ecrit ici.
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../env_smq.php';

return [
    'host'       => env_smq('SMTP_HOST', 'smtp.gmail.com'),
    'port'       => (int) env_smq('SMTP_PORT', 465),
    'encryption' => env_smq('SMTP_ENCRYPTION', 'ssl'),               // 'ssl' (465) ou 'tls' (587)
    'username'   => env_smq('SMTP_USERNAME', ''),
    'password'   => env_smq('SMTP_PASSWORD', ''),
    'from_email' => env_smq('SMTP_FROM_EMAIL', env_smq('SMTP_USERNAME', '')),
    'from_name'  => env_smq('SMTP_FROM_NAME', 'QLOG SMQ - ANAC Gabon'),
    'cron_token' => env_smq('CRON_TOKEN', ''),
];