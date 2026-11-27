<?php
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if (isset($_GET['idfichesynthese'])) {
    $idfichesynthese = $_GET['idfichesynthese'];
    
    try {
        $sql = "SELECT 
                    f.*,
                    CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit,
                    p.nomag,
                    p.prenag,
                    DATE_FORMAT(f.datesaizi, '%d/%m/%Y %H:%i:%s') AS datesaizi,
                    pr.auditeur,
                    pr.exigence_audit,
                    ps.codeprocessus,
                    ps.nomprocessus
                FROM fiche_synthese_audit_smq f
                LEFT JOIN plan_audit_interne_smq pa ON pa.idplan_audit_interne = f.idplan_audit_interne
                LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
                LEFT JOIN personnel_anac p ON p.numat = f.numat
                LEFT JOIN plan_audit_interne_repartition_smq pr ON pr.idplan_audit_interne = f.idplan_audit_interne
                    AND pr.date = f.date_realisation_audit
                    AND pr.heure_debut = f.heure_debut_reali_audit
                LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
                WHERE f.idfichesynthese = ?";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$idfichesynthese]);
        $fiche = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($fiche) {
            echo json_encode([
                'success' => true,
                ...$fiche
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Fiche non trouvée']);
        }
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'ID manquant']);
}
?>