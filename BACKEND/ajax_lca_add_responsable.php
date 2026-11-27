<?php
session_start();
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');
if (empty($_SESSION['profil']) || !hash_equals($_SESSION['csrf_token']??'',$_POST['csrf_token']??'')) {
  echo json_encode(['success'=>false,'message'=>'Acces refuse']); exit;
}
$responsable = trim($_POST['responsable'] ?? '');
if (!$responsable) { echo json_encode(['success'=>false,'message'=>'Nom obligatoire']); exit; }
// Verifier doublon
$ck = $pdo->prepare("SELECT idresponsable FROM responsable_action_smq WHERE responsable = ?");
$ck->execute([$responsable]);
$exist = $ck->fetch(PDO::FETCH_ASSOC);
if ($exist) {
  echo json_encode(['success'=>false,'message'=>'Ce responsable existe deja']);
  exit;
}
try {
  $s = $pdo->prepare("INSERT INTO responsable_action_smq(numat,datesaizi,responsable) VALUES(?,?,?)");
  $s->execute([(int)($_SESSION['numat']??0), date('d-m-Y H:i:s'), $responsable]);
  $newId = $pdo->lastInsertId();
  echo json_encode(['success'=>true,'id'=>$newId,'libelle'=>$responsable]);
} catch (PDOException $e) {
  echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
}