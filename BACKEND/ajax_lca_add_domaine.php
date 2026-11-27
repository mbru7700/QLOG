<?php
session_start();
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');
if (empty($_SESSION['profil']) || !hash_equals($_SESSION['csrf_token']??'',$_POST['csrf_token']??'')) {
  echo json_encode(['success'=>false,'message'=>'Acces refuse']); exit;
}
$nom = trim($_POST['nomdomaine'] ?? '');
$lib = trim($_POST['libel_domaine'] ?? $nom);
if (!$nom) { echo json_encode(['success'=>false,'message'=>'Nom du domaine obligatoire']); exit; }
// Verifier doublon sur nomdomaine
$ck = $pdo->prepare("SELECT iddomaine FROM domaine WHERE nomdomaine = ?");
$ck->execute([$nom]);
$exist = $ck->fetch(PDO::FETCH_ASSOC);
if ($exist) {
  echo json_encode(['success'=>false,'message'=>'Ce domaine existe deja (ID '.$exist['iddomaine'].')']);
  exit;
}
try {
  // iddomaine est INT NOT NULL sans AUTO_INCREMENT -> calcul max+1
  $maxId = (int)$pdo->query("SELECT COALESCE(MAX(iddomaine),0)+1 FROM domaine")->fetchColumn();
  $s = $pdo->prepare("INSERT INTO domaine(iddomaine,nomdomaine,libel_domaine,gere_agai) VALUES(?,?,?,NULL)");
  $s->execute([$maxId, $nom, $lib]);
  echo json_encode(['success'=>true,'id'=>$maxId,'libelle'=>$nom]);
} catch (PDOException $e) {
  echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
}