<?php
session_start();
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');
$userProfile = $_SESSION['profil'] ?? '';
$codeserv    = $_SESSION['codeserv'] ?? '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8);
if (!$isAdmin || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
  echo json_encode(['success'=>false,'message'=>'Accès refusé']); exit;
}
$id = (int)($_POST['id'] ?? 0);
if (!$id) { echo json_encode(['success'=>false,'message'=>'ID invalide']); exit; }
try {
  $s = $pdo->prepare("DELETE FROM lca_textes WHERE id=?");
  $s->execute([$id]);
  echo json_encode(['success'=>true]);
} catch (PDOException $e) {
  echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
}