<?php
/**
 * env_smq.php
 * -----------------------------------------------------------------------------
 * Chargement des variables d'environnement du projet QLOG SMQ depuis un fichier
 * .env place a la racine du projet. Aucune dependance externe (pas de Composer).
 *
 * A placer a la racine du projet (dossier QLOG, celui qui contient BACKEND,
 * mail, param_connexion_bdd). Le fichier .env, lui, n'est jamais versionne.
 *
 * Utilisation :
 *   require_once __DIR__ . '/../env_smq.php';   // adapter le chemin relatif
 *   $pass = env_smq('DB_PASSWORD');
 * -----------------------------------------------------------------------------
 */

if (!function_exists('env_smq')) {

    /** Localise et charge le fichier .env une seule fois par requete. */
    function env_smq_charger(): void
    {
        static $charge = false;
        if ($charge) return;
        $charge = true;

        // Recherche du .env en remontant depuis ce fichier (racine du projet
        // puis, par securite, quelques niveaux au-dessus).
        $dir = __DIR__;
        $chemin = null;
        for ($i = 0; $i < 4; $i++) {
            $essai = $dir . DIRECTORY_SEPARATOR . '.env';
            if (is_file($essai) && is_readable($essai)) { $chemin = $essai; break; }
            $parent = dirname($dir);
            if ($parent === $dir) break;
            $dir = $parent;
        }
        if ($chemin === null) return;

        $lignes = file($chemin, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lignes === false) return;

        foreach ($lignes as $ligne) {
            $ligne = trim($ligne);
            if ($ligne === '' || $ligne[0] === '#') continue;
            $pos = strpos($ligne, '=');
            if ($pos === false) continue;

            $cle = trim(substr($ligne, 0, $pos));
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $cle)) continue;

            $val = trim(substr($ligne, $pos + 1));
            // Retire d'eventuels guillemets englobants.
            $len = strlen($val);
            if ($len >= 2) {
                $q = $val[0];
                if (($q === '"' || $q === "'") && substr($val, -1) === $q) {
                    $val = substr($val, 1, -1);
                }
            }

            if (getenv($cle) === false) putenv($cle . '=' . $val);
            $_ENV[$cle] = $val;
            $_SERVER[$cle] = $val;
        }
    }

    /** Retourne la valeur d'une variable d'environnement, ou $defaut si absente. */
    function env_smq(string $cle, $defaut = null)
    {
        env_smq_charger();
        $v = getenv($cle);
        if ($v === false || $v === '') {
            $v = $_ENV[$cle] ?? ($_SERVER[$cle] ?? null);
        }
        return ($v === null || $v === '') ? $defaut : $v;
    }
}