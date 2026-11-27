<?php
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if (isset($_GET['idplan_audit_interne'])) {
    $idplan_audit_interne = $_GET['idplan_audit_interne'];
    
    try {
        // Récupérer les informations complètes du plan
        $sql = "SELECT 
                    pa.*,
                    na.numero_notif,
                    DATE_FORMAT(na.date_notif, '%d/%m/%Y') AS date_notif,
                    DATE_FORMAT(na.date_periode_debut, '%d/%m/%Y') AS date_periode_debut,
                    DATE_FORMAT(na.date_periode_fin, '%d/%m/%Y') AS date_periode_fin,
                    na.objectif_audit,
                    na.type_audits,
                    na.annee_notif,
                    pr.annee,
                    pr.criteres_audit,
                    p.nomag,
                    p.prenag,
                    DATE_FORMAT(pa.datesaizi, '%d/%m/%Y %H:%i:%s') AS datesaizi
                FROM plan_audit_interne_smq pa
                LEFT JOIN notification_audit_smq na ON na.idnotification_audit = pa.idnotification_audit
                LEFT JOIN programme_audit_smq pr ON pr.idprogramme_audit = pa.idprogramme_audit
                LEFT JOIN personnel_anac p ON p.numat = pa.numat
                WHERE pa.idplan_audit_interne = ?";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$idplan_audit_interne]);
        $plan = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($plan) {
            // Récupérer la répartition complète
            $sql_repartition = "SELECT 
                                    DATE_FORMAT(date, '%d/%m/%Y') AS date,
                                    heure_debut,
                                    heure_fin,
                                    (SELECT CONCAT(codeprocessus, ' - ', nomprocessus) 
                                     FROM processus_smq 
                                     WHERE idprocessus = pr.idprocessus) AS processus,
                                    exigence_audit,
                                    auditeur
                                FROM plan_audit_interne_repartition_smq pr
                                WHERE pr.idplan_audit_interne = ?
                                ORDER BY date, heure_debut";
            
            $stmt_repartition = $pdo->prepare($sql_repartition);
            $stmt_repartition->execute([$idplan_audit_interne]);
            $repartition = $stmt_repartition->fetchAll(PDO::FETCH_ASSOC);
            
            $plan['repartition'] = $repartition;
            
            echo json_encode(['success' => true, ...$plan]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Plan non trouvé']);
        }
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'ID manquant']);
}
?>