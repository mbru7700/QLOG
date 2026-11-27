<?php
session_start();
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');
if (empty($_SESSION['profil'])) { echo json_encode([]); exit; }
$id = (int)($_GET['id'] ?? 0);
if (!$id) { echo json_encode([]); exit; }

$s = $pdo->prepare(
    "SELECT e.*,
            t.titre AS texte_titre, t.reference AS texte_ref,
            t.date_texte, t.source AS texte_source,
            tt.libelle AS texte_type,
            d.nomdomaine,
            ra.responsable AS resp_nom,
            pr.nomprocessus, pr.codeprocessus,
            svc_p.libserv  AS svc_proc_lib,  svc_p.abrevserv AS svc_proc_abrev,
            svc_d.libserv  AS svc_dir_lib,   svc_d.abrevserv AS svc_dir_abrev
     FROM lca_evaluation e
     LEFT JOIN lca_textes t      ON t.id            = e.texte_id
     LEFT JOIN lca_type_texte tt ON tt.id            = t.type_id
     LEFT JOIN domaine d         ON d.iddomaine       = e.iddomaine
     LEFT JOIN responsable_action_smq ra ON ra.idresponsable = e.idresponsable
     LEFT JOIN processus_smq pr  ON pr.idprocessus   = e.idprocessus
     LEFT JOIN service_anac svc_p ON svc_p.codeserv  = pr.codeserv
     LEFT JOIN service_anac svc_d ON svc_d.codeserv  = e.codeserv_direct
     WHERE e.id = ?"
);
$s->execute([$id]);
$row = $s->fetch(PDO::FETCH_ASSOC) ?: [];
echo json_encode($row);