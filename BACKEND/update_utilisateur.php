<?php
/**
 * update_utilisateur.php
 * Modification d'un utilisateur QLOG + réaffectation de ses processus.
 * Sécurité OWASP : A01 (CSRF), A03 (PDO préparé), A04 (validation), transaction.
 * Le mot de passe n'est mis à jour que s'il est fourni (md5 conservé pour
 * compatibilité avec seConnecter.php).
 */
session_start();
require_once('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: utilisateur.php");
    exit();
}

// A01 : contrôle CSRF
if (!acc_csrf_check()) {
    header("Location: utilisateur.php?error=csrf");
    exit();
}

$idpersonnel = acc_valid_id($_POST['idpersonnel'] ?? '');
$numat       = preg_replace('/\s+/', '', (string)($_POST['numat'] ?? ''));
$nomag       = trim((string)($_POST['nomag'] ?? ''));
$prenag      = trim((string)($_POST['prenag'] ?? ''));
$sexe        = (string)($_POST['sexe'] ?? '');
$codeserv    = (string)($_POST['codeserv'] ?? '');
$profil      = (string)($_POST['profil'] ?? '');
$pconnexion  = (string)($_POST['pconnexion'] ?? '');
$pwd_clair   = (string)($_POST['pwd'] ?? '');
$processus   = isset($_POST['processus']) && is_array($_POST['processus']) ? $_POST['processus'] : [];

$profilsAutorises = ['Utilisateur_Power', 'Consultant', 'Administrateur'];

if ($idpersonnel === false || $numat === '' || !ctype_digit($numat) || strlen($numat) > 4) {
    header("Location: utilisateur.php?error=validation");
    exit();
}
if ($nomag === '' || !ctype_digit($codeserv) || !in_array($profil, $profilsAutorises, true)
    || !in_array($pconnexion, ['0', '1'], true)) {
    header("Location: utilisateur.php?error=validation");
    exit();
}

// Normalisation tolérante du sexe (repli sur la valeur existante si absent ou incohérent)
$s = function_exists('mb_strtolower') ? mb_strtolower(trim($sexe)) : strtolower(trim($sexe));
if ($s !== '' && strncmp($s, 'm', 1) === 0) {
    $sexe = 'Masculin';
} elseif ($s !== '' && strncmp($s, 'f', 1) === 0) {
    $sexe = 'Féminin';
} else {
    $cur = $pdo->prepare("SELECT sexe FROM user_smq WHERE idpersonnel = ?");
    $cur->execute([$idpersonnel]);
    $ancien = (string)$cur->fetchColumn();
    $sexe = ($ancien !== '') ? $ancien : 'Masculin';
}

$idsProcessus = [];
foreach ($processus as $p) {
    $id = acc_valid_id($p);
    if ($id !== false) {
        $idsProcessus[$id] = $id;
    }
}

try {
    $pdo->beginTransaction();

    if ($pwd_clair !== '') {
        $stmt = $pdo->prepare(
            "UPDATE user_smq
             SET numat = ?, nomag = ?, prenag = ?, sexe = ?, codeserv = ?, profil = ?, pconnexion = ?, pwd = ?
             WHERE idpersonnel = ?"
        );
        $stmt->execute([$numat, $nomag, $prenag, $sexe, $codeserv, $profil, $pconnexion, md5($pwd_clair), $idpersonnel]);
    } else {
        $stmt = $pdo->prepare(
            "UPDATE user_smq
             SET numat = ?, nomag = ?, prenag = ?, sexe = ?, codeserv = ?, profil = ?, pconnexion = ?
             WHERE idpersonnel = ?"
        );
        $stmt->execute([$numat, $nomag, $prenag, $sexe, $codeserv, $profil, $pconnexion, $idpersonnel]);
    }

    // Réaffectation des processus : on remplace l'ensemble existant.
    $pdo->prepare("DELETE FROM user_processus_smq WHERE numat = ?")->execute([$numat]);
    if (!empty($idsProcessus)) {
        $insProc = $pdo->prepare(
            "INSERT IGNORE INTO user_processus_smq (numat, idprocessus) VALUES (?, ?)"
        );
        foreach ($idsProcessus as $id) {
            $insProc->execute([$numat, $id]);
        }
    }

    $pdo->commit();
    header("Location: utilisateur.php?success=update");
    exit();

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('update_utilisateur: ' . $e->getMessage());
    header("Location: utilisateur.php?error=database_error");
    exit();
}
?>