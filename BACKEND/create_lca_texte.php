<?php
session_start();
require("../param_connexion_bdd/connexiondb.php");

function sendAlert($title,$text,$icon,$color='#03224c'){
  $t=addslashes($text);
  echo "<!DOCTYPE html><html><head><script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script></head><body>
  <script>document.addEventListener('DOMContentLoaded',()=>Swal.fire({title:'$title',text:'$t',icon:'$icon',
    confirmButtonColor:'$color',confirmButtonText:\"D'ACCORD\"}).then(()=>window.location.href='lca_textes.php'));</script></body></html>";
  exit;
}

$userProfile = $_SESSION['profil'] ?? '';
$codeserv    = $_SESSION['codeserv'] ?? '';
$numat       = $_SESSION['numat']    ?? '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8);

if (!$isAdmin) { sendAlert('Accès refusé','Vous n\'avez pas les droits nécessaires.','error','#dc3545'); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: lca_textes.php'); exit; }

// CSRF
if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
  sendAlert('Erreur','Token de sécurité invalide.','error','#dc3545');
}

$id             = !empty($_POST['id']) ? (int)$_POST['id'] : 0;
$reference      = trim($_POST['reference'] ?? '');
$date_texte     = trim($_POST['date_texte'] ?? '');
$titre          = trim($_POST['titre'] ?? '');
$type_id        = !empty($_POST['type_id']) ? (int)$_POST['type_id'] : null;
$source         = trim($_POST['source'] ?? '');
$nombre_articles= max(0,(int)($_POST['nombre_articles'] ?? 0));

if (!$reference || !$date_texte || !$titre) {
  sendAlert('Erreur','Les champs Référence, Date et Titre sont obligatoires.','warning');
}

try {
  if ($id > 0) {
    // UPDATE
    $s = $pdo->prepare("UPDATE lca_textes SET reference=:r,date_texte=:d,titre=:t,type_id=:ty,source=:so,
                        nombre_articles=:na WHERE id=:id");
    $s->bindValue(':r',$reference,PDO::PARAM_STR);
    $s->bindValue(':d',$date_texte,PDO::PARAM_STR);
    $s->bindValue(':t',$titre,PDO::PARAM_STR);
    $s->bindValue(':ty',$type_id,$type_id?PDO::PARAM_INT:PDO::PARAM_NULL);
    $s->bindValue(':so',$source,PDO::PARAM_STR);
    $s->bindValue(':na',$nombre_articles,PDO::PARAM_INT);
    $s->bindValue(':id',$id,PDO::PARAM_INT);
    $s->execute();
    sendAlert('Succès','Texte modifié avec succès.','success');
  } else {
    // INSERT
    $s = $pdo->prepare("INSERT INTO lca_textes (reference,date_texte,titre,type_id,source,nombre_articles,numat,datesaizi)
                        VALUES (:r,:d,:t,:ty,:so,:na,:nu,:ds)");
    $s->bindValue(':r',$reference,PDO::PARAM_STR);
    $s->bindValue(':d',$date_texte,PDO::PARAM_STR);
    $s->bindValue(':t',$titre,PDO::PARAM_STR);
    $s->bindValue(':ty',$type_id,$type_id?PDO::PARAM_INT:PDO::PARAM_NULL);
    $s->bindValue(':so',$source,PDO::PARAM_STR);
    $s->bindValue(':na',$nombre_articles,PDO::PARAM_INT);
    $s->bindValue(':nu',$numat?:(int)$numat,PDO::PARAM_INT);
    $s->bindValue(':ds',date('d-m-Y H:i:s'),PDO::PARAM_STR);
    $s->execute();
    sendAlert('Succès','Texte enregistré avec succès.','success');
  }
} catch (PDOException $e) {
  sendAlert('Erreur BDD',$e->getMessage(),'error','#dc3545');
}