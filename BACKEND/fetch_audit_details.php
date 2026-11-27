<?php
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if (isset($_GET['idplan_audit_interne'])) {
    $idplan_audit_interne = $_GET['idplan_audit_interne'];
    
    try {
        $sql = "SELECT 
                    pa.idplan_audit_interne,
                    CONCAT(na.numero_notif, ' ', na.annee_notif) AS numero_audit,
                    DATE_FORMAT(na.date_notif, '%d/%m/%Y') AS date_notif,
                    DATE_FORMAT(na.date_periode_debut, '%d/%m/%Y') AS date_periode_debut,
                    DATE_FORMAT(na.date_periode_fin, '%d/%m/%Y') AS date_periode_fin,
                    na.objectif_audit,
                    na.type_audits,
                    pr.criteres_audit

                FROM plan_audit_interne_smq pa
                
                LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
                LEFT JOIN programme_audit_smq pr ON pr.idprogramme_audit = pa.idprogramme_audit
                WHERE pa.idplan_audit_interne = ?";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$idplan_audit_interne]);
        $audit = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($audit) {
            echo json_encode([
                'success' => true,
                ...$audit
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Audit non trouvé']);
        }
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'ID manquant']);
}
?>