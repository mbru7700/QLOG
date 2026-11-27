<?php
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $codeserv = $_POST['codeserv'] ?? '';
    $idnaturedoc = $_POST['idnaturedoc'] ?? '';
    $utilisation = $_POST['utilisation'] ?? '';

    if (empty($codeserv) || empty($idnaturedoc) || empty($utilisation)) {
        echo json_encode(['success' => false, 'message' => 'Paramètres manquants']);
        exit;
    }

    try {
        // Récupérer le dernier numéro pour cette combinaison
        $sql = "SELECT numero_doc FROM maitrise_doc_smq 
                WHERE codeserv = :codeserv 
                AND idnaturedoc = :idnaturedoc 
                AND utilisation = :utilisation 
                ORDER BY idmaitrisedoc DESC 
                LIMIT 1";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':codeserv' => $codeserv,
            ':idnaturedoc' => $idnaturedoc,
            ':utilisation' => $utilisation
        ]);
        
        $last_doc = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($last_doc && !empty($last_doc['numero_doc'])) {
            // Incrémenter le dernier numéro
            $last_number = intval($last_doc['numero_doc']);
            $new_number = str_pad($last_number + 1, 3, '0', STR_PAD_LEFT);
        } else {
            // Premier document pour cette combinaison
            $new_number = '001';
        }
        
        echo json_encode(['success' => true, 'numero_doc' => $new_number]);
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur base de données: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
}
?>