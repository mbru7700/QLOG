<?php
session_start();
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');
if (empty($_SESSION['profil'])) { echo json_encode([]); exit; }
$id = (int)($_GET['id'] ?? 0);
if (!$id) { echo json_encode([]); exit; }
$s = $pdo->prepare("SELECT * FROM lca_textes WHERE id=?");
$s->execute([$id]);
$row = $s->fetch(PDO::FETCH_ASSOC) ?: [];
echo json_encode($row);