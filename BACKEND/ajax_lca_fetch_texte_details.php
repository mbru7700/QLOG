<?php
session_start();
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');
if (empty($_SESSION['profil'])) { echo json_encode([]); exit; }
$id = (int)($_GET['id'] ?? 0);
if (!$id) { echo json_encode([]); exit; }
$s = $pdo->prepare(
  "SELECT t.reference, t.source, tt.libelle AS type_libelle
   FROM lca_textes t
   LEFT JOIN lca_type_texte tt ON tt.id = t.type_id
   WHERE t.id = ?"
);
$s->execute([$id]);
echo json_encode($s->fetch(PDO::FETCH_ASSOC) ?: []);