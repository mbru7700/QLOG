<?php
session_start();
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');
$isAdmin = (($_SESSION['profil']??'')==='Administrateur' || ($_SESSION['codeserv']??'')==8);
if (!$isAdmin || !hash_equals($_SESSION['csrf_token']??'',$_POST['csrf_token']??'')) {
  echo json_encode(['success'=>false,'message'=>'Acces refuse']); exit;
}
$id=(int)($_POST['id']??0);
if (!$id) { echo json_encode(['success'=>false,'message'=>'ID invalide']); exit; }
// Verifier si utilise
$ck=$pdo->prepare("SELECT COUNT(*) FROM lca_textes WHERE type_id=?");
$ck->execute([$id]);
if ($ck->fetchColumn()>0) {
  echo json_encode(['success'=>false,'message'=>'Type utilise par des textes existants']); exit;
}
try {
  $pdo->prepare("DELETE FROM lca_type_texte WHERE id=?")->execute([$id]);
  echo json_encode(['success'=>true]);
} catch (PDOException $e) {
  echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
}