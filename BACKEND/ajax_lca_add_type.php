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
$lib = trim($_POST['libelle'] ?? '');
if (!$lib) { echo json_encode(['success'=>false,'message'=>'Libellé vide']); exit; }
try {
  $s = $pdo->prepare("INSERT INTO lca_type_texte (libelle,numat,datesaizi) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)");
  $s->execute([$lib, (int)($_SESSION['numat'] ?? 0), date('d-m-Y H:i:s')]);
  $newId = $pdo->lastInsertId();
  // Re-fetch libelle
  $row = $pdo->prepare("SELECT id,libelle FROM lca_type_texte WHERE id=?");
  $row->execute([$newId]);
  $r = $row->fetch(PDO::FETCH_ASSOC);
  echo json_encode(['success'=>true,'id'=>$r['id'],'libelle'=>$r['libelle']]);
} catch (PDOException $e) {
  echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
}