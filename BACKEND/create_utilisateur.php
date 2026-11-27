<?php
/**
 * create_utilisateur.php
 * Création d'un utilisateur QLOG + affectation de ses processus.
 * Sécurité OWASP : A01 (CSRF), A03 (PDO préparé), A04 (validation), transaction.
 * Note : le hachage md5 est conservé pour rester compatible avec seConnecter.php
 * (dette de sécurité à migrer ensuite vers password_hash).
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

// Récupération et validation des entrées
$numat      = preg_replace('/\s+/', '', (string)($_POST['numat'] ?? ''));
$nomag      = trim((string)($_POST['nomag'] ?? ''));
$prenag     = trim((string)($_POST['prenag'] ?? ''));
$sexe       = (string)($_POST['sexe'] ?? '');
$codeserv   = (string)($_POST['codeserv'] ?? '');
$profil     = (string)($_POST['profil'] ?? '');
$pconnexion = (string)($_POST['pconnexion'] ?? '');
$pwd_clair  = (string)($_POST['pwd'] ?? '');
$processus  = isset($_POST['processus']) && is_array($_POST['processus']) ? $_POST['processus'] : [];

$profilsAutorises = ['Utilisateur_Power', 'Consultant', 'Administrateur'];
$sexesAutorises   = ['Masculin', 'Féminin', 'Feminin'];

if ($numat === '' || !ctype_digit($numat) || strlen($numat) > 4) {
    header("Location: utilisateur.php?error=validation");
    exit();
}
if ($nomag === '' || !ctype_digit($codeserv) || !in_array($profil, $profilsAutorises, true)
    || !in_array($sexe, $sexesAutorises, true) || !in_array($pconnexion, ['0', '1'], true)
    || $pwd_clair === '') {
    header("Location: utilisateur.php?error=validation");
    exit();
}

// Nettoyer la liste des processus (identifiants valides uniquement)
$idsProcessus = [];
foreach ($processus as $p) {
    $id = acc_valid_id($p);
    if ($id !== false) {
        $idsProcessus[$id] = $id; // dédoublonnage
    }
}

$pwd = md5($pwd_clair);

try {
    $pdo->beginTransaction();

    // Anti-doublon sur le matricule
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_smq WHERE numat = ?");
    $stmt->execute([$numat]);
    if ((int)$stmt->fetchColumn() > 0) {
        $pdo->rollBack();
        header("Location: utilisateur.php?error=matricule_exists");
        exit();
    }

    // Insertion de l'utilisateur
    $stmt = $pdo->prepare(
        "INSERT INTO user_smq (`numat`, `codeserv`, `pwd`, `profil`, `pconnexion`, `nomag`, `prenag`, `sexe`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([$numat, $codeserv, $pwd, $profil, $pconnexion, $nomag, $prenag, $sexe]);

    // Affectation des processus (table de liaison)
    if (!empty($idsProcessus)) {
        $insProc = $pdo->prepare(
            "INSERT IGNORE INTO user_processus_smq (numat, idprocessus) VALUES (?, ?)"
        );
        foreach ($idsProcessus as $id) {
            $insProc->execute([$numat, $id]);
        }
    }

    $pdo->commit();
    header("Location: utilisateur.php?success=add");
    exit();

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('create_utilisateur: ' . $e->getMessage());
    header("Location: utilisateur.php?error=database_error");
    exit();
}
?>