<?php
/**
 * acces_processus.php
 * -----------------------------------------------------------------------------
 * Fonctions communes pour l'habilitation par processus (QLOG SMQ).
 * À inclure APRÈS identifier.php (session déjà démarrée) et connexiondb.php.
 *
 * Fournit :
 *   - acc_csrf_token() / acc_csrf_field() / acc_csrf_check()   : protection CSRF
 *   - acc_acces_total()                                        : accès global ?
 *   - acc_processus_autorises()                                : ids autorisés
 *   - acc_clause_processus($colonne)                           : clause SQL + params
 *   - acc_valid_id($v)                                         : id INT ZEROFILL
 *
 * Sécurité : A01 (contrôle d'accès serveur, CSRF), A03 (requêtes préparées),
 * filtrage côté base uniquement.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** Jeton CSRF de session (généré une fois). */
function acc_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Champ caché prêt à insérer dans un formulaire. */
function acc_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(acc_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Vérifie le jeton CSRF (POST csrf_token ou en-tête X-CSRF-Token).
 * Retourne true si valide, false sinon.
 */
function acc_csrf_check(): bool
{
    $recu = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return !empty($_SESSION['csrf_token']) && is_string($recu) && hash_equals($_SESSION['csrf_token'], $recu);
}

/**
 * Accès à tous les processus.
 * Règle métier : seuls le profil Administrateur et le service codeserv 8 voient
 * l'ensemble des processus. Tout autre profil (Consultant, Utilisateur_Power, etc.)
 * est restreint à ses processus affectés, même s'il est responsable d'audit.
 * Le drapeau has_full_access n'est volontairement PAS pris en compte ici, car il
 * est activé à la connexion pour les responsables d'audit et élargissait l'accès
 * au-delà de la règle voulue.
 */
function acc_acces_total(): bool
{
    $profil   = $_SESSION['profil'] ?? ($_SESSION['user_profile'] ?? '');
    $codeserv = $_SESSION['codeserv'] ?? null;
    return ($profil === 'Administrateur') || ((string)$codeserv === '8');
}

/** Liste des idprocessus autorisés pour l'utilisateur connecté. */
function acc_processus_autorises(): array
{
    $procs = $_SESSION['processus_autorises'] ?? [];
    if (!is_array($procs)) {
        return [];
    }
    // Normaliser en chaînes et ne garder que des entiers positifs
    $out = [];
    foreach ($procs as $p) {
        $p = (string)$p;
        if (ctype_digit($p) && (int)$p > 0) {
            $out[] = $p;
        }
    }
    return array_values(array_unique($out));
}

/**
 * Construit la clause de filtrage par processus pour une requête.
 * $colonne : la colonne idprocessus à filtrer (ex : "pac.idprocessus").
 * Retourne ['sql' => ' AND ...', 'params' => [...]].
 *
 *  - accès total      -> aucune restriction
 *  - processus définis -> colonne IN (?, ?, ...)
 *  - aucun processus   -> 1=0 (aucune ligne), sauf accès total
 */
function acc_clause_processus(string $colonne): array
{
    if (acc_acces_total()) {
        return ['sql' => '', 'cond' => '', 'params' => []];
    }
    $procs = acc_processus_autorises();
    if (empty($procs)) {
        return ['sql' => ' AND 1=0 ', 'params' => []];
    }
    $placeholders = implode(',', array_fill(0, count($procs), '?'));
    return [
        'sql'    => ' AND ' . $colonne . ' IN (' . $placeholders . ') ',
        'params' => array_map('intval', $procs),
    ];
}

/**
 * Variante à marqueurs nommés de acc_clause_processus().
 * À utiliser dans les requêtes qui lient déjà leurs paramètres par nom
 * (PDO interdit de mélanger marqueurs nommés et positionnels dans un prepare).
 *
 * $colonne : colonne idprocessus à filtrer (ex : "pac.idprocessus").
 * $prefix  : préfixe unique des marqueurs dans la requête (ex : "apMain").
 *
 * Retourne :
 *   'sql'    => ' AND colonne IN (:p0, :p1, ...) '  (ou '' / ' AND 1=0 ')
 *   'cond'   => 'colonne IN (:p0, ...)'             (sans AND, pour un tableau de conditions)
 *   'params' => [':p0' => (int), ...]
 */
function acc_clause_processus_named(string $colonne, string $prefix = 'accproc'): array
{
    if (acc_acces_total()) {
        return ['sql' => '', 'cond' => '', 'params' => []];
    }
    $procs = acc_processus_autorises();
    if (empty($procs)) {
        return ['sql' => ' AND 1=0 ', 'cond' => '1=0', 'params' => []];
    }
    $noms   = [];
    $params = [];
    foreach (array_values($procs) as $i => $p) {
        $cle          = ':' . $prefix . $i;
        $noms[]       = $cle;
        $params[$cle] = (int)$p;
    }
    $cond = $colonne . ' IN (' . implode(',', $noms) . ')';
    return ['sql' => ' AND ' . $cond . ' ', 'cond' => $cond, 'params' => $params];
}

/** Validation d'un identifiant INT(4) ZEROFILL : retourne (int) ou false. */
function acc_valid_id($v)
{
    $v = (string)$v;
    if ($v === '' || !ctype_digit($v) || (int)$v <= 0) {
        return false;
    }
    return (int)$v;
}

/**
 * Échéance effective d'un plan d'amélioration : le dernier report renseigné
 * fait foi. Report 2 s'il existe, sinon Report 1, sinon Date fin prévue, sinon
 * NULL. Règle métier : un plan n'est en retard que si son statut est « Ouvert »
 * et que cette date est dépassée. Un report futur annule donc le retard.
 *
 * Renvoie une expression SQL (une valeur date) à insérer dans une requête,
 * par exemple : exprEcheanceEffective('pac') . " < CURDATE()".
 *
 * $alias : alias de la table plan_amelioration_continu_smq (ex : "pac").
 */
if (!function_exists('exprEcheanceEffective')) {
    function exprEcheanceEffective(string $alias): string
    {
        return "(CASE
            WHEN {$alias}.date_report_2 IS NOT NULL AND {$alias}.date_report_2 != '0000-00-00' THEN {$alias}.date_report_2
            WHEN {$alias}.date_report_1 IS NOT NULL AND {$alias}.date_report_1 != '0000-00-00' THEN {$alias}.date_report_1
            WHEN {$alias}.date_fin_prevue IS NOT NULL AND {$alias}.date_fin_prevue != '0000-00-00' THEN {$alias}.date_fin_prevue
            ELSE NULL
        END)";
    }
}

/**
 * Clause d'accès combinée (marqueurs positionnels) : processus habilités OU
 * service direct de l'utilisateur. Pour les écrans où un plan peut être
 * rattaché soit à un processus, soit directement à un service (codeserv_direct).
 *
 *  - accès total               -> aucune restriction
 *  - processus définis         -> colProc IN (?, ?, ...)   OU  colServ = ?
 *  - sinon (au moins le service)-> colServ = ?
 *  - rien d'exploitable        -> 1=0
 *
 * $colProc    : colonne idprocessus (ex : "pac.idprocessus").
 * $colServ    : colonne codeserv_direct (ex : "pac.codeserv_direct").
 * $codeserv   : codeserv de l'utilisateur connecté (session).
 */
function acc_clause_proc_ou_service(string $colProc, string $colServ, $codeserv): array
{
    if (acc_acces_total()) {
        return ['sql' => '', 'cond' => '', 'params' => []];
    }
    $parts  = [];
    $params = [];
    $procs  = acc_processus_autorises();
    if (!empty($procs)) {
        $ph = implode(',', array_fill(0, count($procs), '?'));
        $parts[] = $colProc . ' IN (' . $ph . ')';
        foreach ($procs as $p) { $params[] = (int)$p; }
    }
    $cs = (string)$codeserv;
    if ($cs !== '' && ctype_digit($cs) && (int)$cs > 0) {
        $parts[] = $colServ . ' = ?';
        $params[] = (int)$cs;
    }
    if (empty($parts)) {
        return ['sql' => ' AND 1=0 ', 'cond' => '1=0', 'params' => []];
    }
    return ['sql' => ' AND (' . implode(' OR ', $parts) . ') ', 'cond' => '(' . implode(' OR ', $parts) . ')', 'params' => $params];
}

/**
 * Variante à marqueurs nommés de acc_clause_proc_ou_service().
 * $prefix : préfixe unique des marqueurs dans la requête (ex : "apMain").
 */
function acc_clause_proc_ou_service_named(string $colProc, string $colServ, $codeserv, string $prefix = 'accps'): array
{
    if (acc_acces_total()) {
        return ['sql' => '', 'cond' => '', 'params' => []];
    }
    $parts  = [];
    $params = [];
    $procs  = acc_processus_autorises();
    if (!empty($procs)) {
        $noms = [];
        foreach (array_values($procs) as $i => $p) {
            $cle          = ':' . $prefix . $i;
            $noms[]       = $cle;
            $params[$cle] = (int)$p;
        }
        $parts[] = $colProc . ' IN (' . implode(',', $noms) . ')';
    }
    $cs = (string)$codeserv;
    if ($cs !== '' && ctype_digit($cs) && (int)$cs > 0) {
        $cle          = ':' . $prefix . 'sv';
        $parts[]      = $colServ . ' = ' . $cle;
        $params[$cle] = (int)$cs;
    }
    if (empty($parts)) {
        return ['sql' => ' AND 1=0 ', 'cond' => '1=0', 'params' => []];
    }
    return ['sql' => ' AND (' . implode(' OR ', $parts) . ') ', 'cond' => '(' . implode(' OR ', $parts) . ')', 'params' => $params];
}