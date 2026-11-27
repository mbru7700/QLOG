<?php
/**
 * ro_commun.php
 * -----------------------------------------------------------------------------
 * Fonctions communes au module « risques et opportunites » (QLOG SMQ).
 * A inclure APRES acces_processus.php et connexiondb.php.
 *
 * Calculs metier (cotation) effectues cote serveur uniquement : le JavaScript
 * n'est qu'une aide a la saisie, la base de verite est ici (OWASP A04/A08).
 */

if (!function_exists('ro_entier_1_4')) {
    /** Valide un entier de 1 a 4. Retourne (int) ou null. */
    function ro_entier_1_4($v)
    {
        if ($v === null || $v === '') return null;
        $s = (string)$v;
        if (!ctype_digit($s)) return null;
        $n = (int)$s;
        return ($n >= 1 && $n <= 4) ? $n : null;
    }
}

if (!function_exists('ro_criticite_initiale')) {
    /** Criticite initiale = Probabilite x Gravite (1 a 16). */
    function ro_criticite_initiale(?int $proba, ?int $gravite): ?int
    {
        if ($proba === null || $gravite === null) return null;
        return $proba * $gravite;
    }
}

if (!function_exists('ro_criticite_residuelle')) {
    /** Criticite residuelle = arrondi superieur (CI / niveau de maitrise). */
    function ro_criticite_residuelle(?int $critInit, ?int $maitrise): ?int
    {
        if ($critInit === null || $maitrise === null || $maitrise <= 0) return null;
        return (int)ceil($critInit / $maitrise);
    }
}

if (!function_exists('ro_niveau_exposition')) {
    /** Niveau d'exposition a partir de la criticite residuelle. */
    function ro_niveau_exposition(?int $residuelle): ?string
    {
        if ($residuelle === null) return null;
        if ($residuelle >= 10) return 'INACCEPTABLE';
        if ($residuelle >= 5)  return 'SURVEILLANCE';
        return 'ACCEPTABLE';
    }
}

if (!function_exists('ro_couleurs_exposition')) {
    /** Couleurs de mise en forme automatique du niveau d'exposition. */
    function ro_couleurs_exposition(?string $exposition): array
    {
        switch ($exposition) {
            case 'INACCEPTABLE': return ['bg' => '#f8d7da', 'fg' => '#721c24', 'bd' => '#dc3545'];
            case 'SURVEILLANCE': return ['bg' => '#fff3cd', 'fg' => '#856404', 'bd' => '#ffc107'];
            case 'ACCEPTABLE':   return ['bg' => '#d4edda', 'fg' => '#155724', 'bd' => '#28a745'];
            default:             return ['bg' => '#e9ecef', 'fg' => '#495057', 'bd' => '#ced4da'];
        }
    }
}

if (!function_exists('ro_peut_gerer')) {
    /**
     * L'utilisateur connecte peut-il creer/modifier un RO rattache a ce
     * processus (ou a son service) ? Admin et cellule qualite : toujours.
     * Autres : uniquement leurs processus affectes, ou leur propre service.
     * Empeche l'IDOR (affecter un RO a un processus non habilite).
     */
    function ro_peut_gerer($idprocessus, $codeserv_direct, $codeservUser): bool
    {
        if (acc_acces_total()) return true;
        if ($idprocessus !== null && $idprocessus !== '') {
            // Comparaison en entiers : les ids peuvent etre stockes en ZEROFILL
            // (ex. « 0005 » en session contre « 5 » recu du formulaire).
            $autorises = array_map('intval', acc_processus_autorises());
            return in_array((int)$idprocessus, $autorises, true);
        }
        if ($codeserv_direct !== null && $codeserv_direct !== '') {
            return (int)$codeserv_direct === (int)$codeservUser;
        }
        return false;
    }
}

if (!function_exists('ro_json')) {
    /** Reponse JSON propre (tampon vide) puis arret. */
    function ro_json(array $data): void
    {
        if (ob_get_length() !== false) { @ob_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        // JSON_INVALID_UTF8_SUBSTITUTE : un octet non-UTF-8 (donnee latin1, « ° »...)
        // est remplace au lieu de faire echouer json_encode et renvoyer un corps vide.
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($json === false) {
            $json = json_encode(['success' => false, 'message' => 'Erreur d\'encodage de la reponse.']);
        }
        echo $json;
        exit;
    }
}