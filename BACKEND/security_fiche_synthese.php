<?php
/**
 * security_fiche_synthese.php
 * -----------------------------------------------------------------------------
 * Fonctions de sécurité mutualisées pour le module Fiche de Synthèse d'Audit.
 * Conforme aux bonnes pratiques OWASP Top 10 :
 *   A01 Broken Access Control  -> fs_require_auth(), fs_require_admin()
 *   A01 CSRF                    -> fs_csrf_token(), fs_csrf_field(), fs_csrf_validate()
 *   A03 Injection               -> échappement fs_e() (XSS), PDO préparé côté appelant
 *   A05 Security Misconfig      -> en-têtes HTTP + cookie de session durci
 *   A07 Auth Failures           -> contrôle systématique de $_SESSION['numat']
 *
 * À placer dans le dossier BACKEND (même niveau que fiche_synthese_audit.php).
 * À inclure en TOUTE PREMIÈRE instruction de chaque fichier du module :
 *   require_once(__DIR__ . '/security_fiche_synthese.php');
 * -----------------------------------------------------------------------------
 */

// 0. Fuseau horaire de l'application (heure locale ANAC Gabon, UTC+1)
date_default_timezone_set('Africa/Lagos');

// 1. Démarrage de session durci (uniquement si aucune session active)
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    // Cookie secure seulement si on est réellement en HTTPS (évite de casser en local)
    if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443)) {
        ini_set('session.cookie_secure', 1);
    }
    session_start();
}

// 2. En-têtes de sécurité HTTP (seulement si rien n'a encore été envoyé)
if (!headers_sent()) {
    header('X-Frame-Options: DENY');                       // anti-clickjacking
    header('X-Content-Type-Options: nosniff');             // anti MIME-sniffing
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    // CSP : autorise les CDN réellement utilisés par le module + inline (onclick, styles)
    header(
        "Content-Security-Policy: "
        . "default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' 'unsafe-eval' "
        .   "https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://code.jquery.com; "
        . "style-src 'self' 'unsafe-inline' "
        .   "https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; "
        . "font-src 'self' data: https://cdnjs.cloudflare.com; "
        . "img-src 'self' data:; "
        . "frame-ancestors 'none'; base-uri 'self'; form-action 'self'"
    );
}

/**
 * Exige un utilisateur authentifié. Sinon, coupe l'exécution.
 * @param bool $asJson true pour un endpoint AJAX (réponse JSON), false pour une page/handler de formulaire.
 */
function fs_require_auth($asJson = false) {
    // identifier.php protège la session via $_SESSION['user_id']
    if (empty($_SESSION['user_id'])) {
        if ($asJson) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Session expirée ou accès refusé.']);
        } else {
            header('Location: seConnecter.php');
        }
        exit;
    }
}

/**
 * Exige le profil Administrateur.
 */
function fs_require_admin($asJson = false) {
    fs_require_auth($asJson);
    if (($_SESSION['user_profile'] ?? '') !== 'Administrateur') {
        if ($asJson) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Action réservée aux administrateurs.']);
        } else {
            header('Location: fiche_synthese_audit.php?message='
                . urlencode('Action réservée aux administrateurs.') . '&type=error');
        }
        exit;
    }
}

/**
 * Retourne le jeton CSRF de la session (le génère si besoin).
 */
function fs_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Retourne un champ caché <input> prêt à insérer dans un formulaire.
 */
function fs_csrf_field() {
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(fs_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Valide le jeton CSRF reçu (POST ou en-tête X-CSRF-Token). Coupe l'exécution si invalide.
 */
function fs_csrf_validate($asJson = false) {
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf_token']) || !is_string($sent)
        || !hash_equals($_SESSION['csrf_token'], $sent)) {
        if ($asJson) {
            http_response_code(419);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Jeton de sécurité invalide. Rechargez la page.']);
        } else {
            header('Location: fiche_synthese_audit.php?message='
                . urlencode('Jeton de sécurité invalide. Veuillez réessayer.') . '&type=error');
        }
        exit;
    }
}

/**
 * Échappement HTML court pour l'affichage (anti-XSS, A03).
 */
function fs_e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Valide et convertit un identifiant entier strictement positif.
 * @return int|false
 */
function fs_valid_id($value) {
    // ctype_digit accepte les zéros en tête (colonnes INT ZEROFILL : 0001, 0196...),
    // contrairement à FILTER_VALIDATE_INT qui les rejette.
    $s = (string)$value;
    if ($s === '' || !ctype_digit($s)) { return false; }
    $id = (int)$s;
    return ($id > 0) ? $id : false;
}

/**
 * Normalise un compteur (>= 0), borné pour éviter les valeurs aberrantes.
 */
function fs_valid_count($value, $max = 1000) {
    $n = filter_var($value, FILTER_VALIDATE_INT);
    if ($n === false || $n < 0) { return 0; }
    return ($n > $max) ? $max : $n;
}