<?php
/**
 * update_weak_password.php
 * Change le mot de passe de l'utilisateur connecté (table user_smq.pwd MD5).
 * Déclenché quand un user a encore le mot de passe faible "1234".
 *
 * Sécurité OWASP :
 *  A01 : session obligatoire (le user change SON propre mot de passe uniquement).
 *  A02 : politique de mot de passe forte imposée côté serveur.
 *  A03 : PDO préparé (ou mysqli échappé selon la connexion du projet).
 *  CSRF : token vérifié.
 *  Sortie JSON stricte.
 *
 * NB : la base stocke le pwd en MD5 (héritage). On conserve MD5 pour rester
 *      compatible avec le login existant, mais on impose une politique forte
 *      pour que le secret lui-même soit robuste.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require("../param_connexion_bdd/connexiondb.php"); // adapte selon l'emplacement d'appel

function out($a){ echo json_encode($a); exit; }

if (!isset($_SESSION['numat']) || $_SESSION['numat']==='') {
    out(['success'=>false,'message'=>'Session expirée. Veuillez vous reconnecter.']);
}
// CSRF
if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf'] ?? '')) {
    out(['success'=>false,'message'=>'Jeton de sécurité invalide.']);
}

$numat   = $_SESSION['numat'];
$actuel  = $_POST['actuel'] ?? '';
$nouveau = $_POST['nouveau'] ?? '';
$confirm = $_POST['confirm'] ?? '';

// 1) Vérifier le mot de passe actuel
$stmt = $pdo->prepare("SELECT pwd FROM user_smq WHERE numat = ?");
$stmt->execute([$numat]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$row) out(['success'=>false,'message'=>'Utilisateur introuvable.']);
if ($row['pwd'] !== md5($actuel)) {
    out(['success'=>false,'message'=>'Le mot de passe actuel est incorrect.']);
}

// 2) Politique de mot de passe forte (OWASP)
$erreurs = [];
if (mb_strlen($nouveau) < 8)                 $erreurs[] = 'au moins 8 caractères';
if (!preg_match('/[A-Z]/', $nouveau))        $erreurs[] = 'une lettre majuscule';
if (!preg_match('/[a-z]/', $nouveau))        $erreurs[] = 'une lettre minuscule';
if (!preg_match('/[0-9]/', $nouveau))        $erreurs[] = 'un chiffre';
if (!preg_match('/[^A-Za-z0-9]/', $nouveau)) $erreurs[] = 'un caractère spécial (!@#$...)';
if (!empty($erreurs)) {
    out(['success'=>false,'message'=>'Le mot de passe doit contenir : '.implode(', ', $erreurs).'.']);
}
// Interdire les mots de passe triviaux
$faibles = ['1234','12345','123456','12345678','password','azerty','qwerty','0000','1111','admin','anac','anac2024','anac2025'];
if (in_array(mb_strtolower($nouveau), $faibles, true)) {
    out(['success'=>false,'message'=>'Ce mot de passe est trop courant. Choisissez-en un plus robuste.']);
}
// Ne pas réutiliser "1234" ni l'ancien
if (md5($nouveau) === md5('1234')) {
    out(['success'=>false,'message'=>'Vous ne pouvez pas conserver le mot de passe par défaut.']);
}
if (md5($nouveau) === $row['pwd']) {
    out(['success'=>false,'message'=>'Le nouveau mot de passe doit être différent de l\'ancien.']);
}
// Confirmation
if ($nouveau !== $confirm) {
    out(['success'=>false,'message'=>'La confirmation ne correspond pas au nouveau mot de passe.']);
}

// 3) Mise à jour (MD5 conservé pour compat login existant)
try {
    $up = $pdo->prepare("UPDATE user_smq SET pwd = ? WHERE numat = ?");
    $up->execute([md5($nouveau), $numat]);
    out(['success'=>true,'message'=>'Votre mot de passe a été modifié avec succès.']);
} catch (Exception $e) {
    out(['success'=>false,'message'=>'Erreur lors de la mise à jour.']);
}