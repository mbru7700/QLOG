<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json');

if (!isset($_POST['ids']) || !isset($_POST['idplan_audit_interne'])) {
    echo json_encode(['success' => false, 'message' => 'Paramètres manquants']);
    exit;
}

$ids = $_POST['ids'];
$idplan_audit_interne = $_POST['idplan_audit_interne'];

try {
    $pdo->beginTransaction();
    
    // Supprimer les constatations
    $placeholders = str_repeat('?,', count($ids) - 1) . '?';
    $sql = "DELETE FROM fiche_synthese_audit_saisir_bilan_smq WHERE idsaisir_bilan IN ($placeholders)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($ids);
    
    // Mettre à jour les compteurs dans les fiches de synthèse
    $sql_fiches = "SELECT f.idfichesynthese 
                   FROM fiche_synthese_audit_smq f
                   WHERE f.idplan_audit_interne = ?";
    $stmt_fiches = $pdo->prepare($sql_fiches);
    $stmt_fiches->execute([$idplan_audit_interne]);
    $fiches = $stmt_fiches->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($fiches as $fiche) {
        $fiche_id = $fiche['idfichesynthese'];
        
        // Compter les constatations par type
        $sql_count = "SELECT 
                        SUM(CASE WHEN typeconstant = 'PF' THEN 1 ELSE 0 END) as nbre_pf,
                        SUM(CASE WHEN typeconstant = 'PA' THEN 1 ELSE 0 END) as nbre_pa,
                        SUM(CASE WHEN typeconstant = 'PS' THEN 1 ELSE 0 END) as nbre_ps,
                        SUM(CASE WHEN typeconstant = 'NC' THEN 1 ELSE 0 END) as nbre_nc
                      FROM fiche_synthese_audit_saisir_bilan_smq fs
                      LEFT JOIN fiche_synthese_audit_bilan_smq fb ON fb.idsaisir_synthese = fs.idsaisir_synthese
                      WHERE fb.idfichesynthese = ?";
        
        $stmt_count = $pdo->prepare($sql_count);
        $stmt_count->execute([$fiche_id]);
        $counts = $stmt_count->fetch(PDO::FETCH_ASSOC);
        
        // Mettre à jour la fiche
        $sql_update = "UPDATE fiche_synthese_audit_smq 
                       SET nbre_pf = ?, nbre_pa = ?, nbre_ps = ?, nbre_nc = ?
                       WHERE idfichesynthese = ?";
        $stmt_update = $pdo->prepare($sql_update);
        $stmt_update->execute([
            $counts['nbre_pf'] ?? 0,
            $counts['nbre_pa'] ?? 0,
            $counts['nbre_ps'] ?? 0,
            $counts['nbre_nc'] ?? 0,
            $fiche_id
        ]);
    }
    
    $pdo->commit();
    
    echo json_encode(['success' => true, 'message' => 'Constatations supprimées avec succès']);
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
}
?>