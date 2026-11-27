<?php
require_once('../param_connexion_bdd/connexiondb.php');

header('Content-Type: application/json');

if (isset($_GET['idreclamation'])) {
    $idreclamation = (int)$_GET['idreclamation'];
    $stmt = $pdo->prepare("SELECT * FROM `formulaire_reclamation_client_smq` WHERE `idreclamation` = ?");
    $stmt->execute([$idreclamation]);
    $reclamation = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($reclamation) {
        echo json_encode($reclamation);
    } else {
        echo json_encode(['error' => 'Réclamation non trouvée.']);
    }
} else {
    echo json_encode(['error' => 'ID de réclamation manquant.']);
}
?>
