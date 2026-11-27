<?php
session_start();
require("../param_connexion_bdd/connexiondb.php");
$isAdmin = (($_SESSION['profil']??'')==='Administrateur' || ($_SESSION['codeserv']??'')==8);
if (!$isAdmin) { header('Location: lca_types.php'); exit; }
if ($_SERVER['REQUEST_METHOD']!=='POST') { header('Location: lca_types.php'); exit; }
if (!hash_equals($_SESSION['csrf_token']??'', $_POST['csrf_token']??'')) {
  header('Location: lca_types.php?msg=Token+invalide&type=error'); exit;
}
$id  = !empty($_POST['id'])?(int)$_POST['id']:0;
$lib = trim($_POST['libelle']??'');
if (!$lib) { header('Location: lca_types.php?msg=Libelle+obligatoire&type=warning'); exit; }
try {
  if ($id>0) {
    $s=$pdo->prepare("UPDATE lca_type_texte SET libelle=? WHERE id=?");
    $s->execute([$lib,$id]);
    header('Location: lca_types.php?msg=Type+modifie&type=success');
  } else {
    // Vérifier doublon
    $ck=$pdo->prepare("SELECT id FROM lca_type_texte WHERE libelle=?");
    $ck->execute([$lib]);
    if ($ck->fetch()) { header('Location: lca_types.php?msg=Ce+type+existe+deja&type=warning'); exit; }
    $s=$pdo->prepare("INSERT INTO lca_type_texte(libelle,numat,datesaizi) VALUES(?,?,?)");
    $s->execute([$lib,(int)($_SESSION['numat']??0),date('d-m-Y H:i:s')]);
    header('Location: lca_types.php?msg=Type+ajoute&type=success');
  }
} catch (PDOException $e) {
  header('Location: lca_types.php?msg='.urlencode($e->getMessage()).'&type=error');
}