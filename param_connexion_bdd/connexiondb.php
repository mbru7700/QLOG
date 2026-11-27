<?php
/**
 * connexiondb.php  (dossier param_connexion_bdd)
 * -----------------------------------------------------------------------------
 * Connexion PDO a la base de donnees. Tous les parametres proviennent du fichier
 * .env (via env_smq). Aucune valeur n'est ecrite dans ce fichier.
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../env_smq.php';

$dbHost = env_smq('DB_HOST');
$dbPort = env_smq('DB_PORT', '3306');
$dbName = env_smq('DB_NAME');
$dbUser = env_smq('DB_USER');
$dbPass = env_smq('DB_PASSWORD', '');   

if ($dbHost === null || $dbName === null || $dbUser === null) {
    error_log('connexiondb: variables de base de donnees manquantes dans .env');
    die('Erreur : configuration de la base de donnees absente. Verifiez le fichier .env.');
}

try {
    $pdo = new PDO(
        "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (Exception $e) {
    // On ne divulgue pas le detail de l'erreur a l'ecran (OWASP).
    error_log('connexiondb: ' . $e->getMessage());
    die('Erreur : impossible de se connecter a la base de donnees.');
}

// Force l'encodage UTF-8.
$pdo->exec("SET CHARACTER SET utf8");