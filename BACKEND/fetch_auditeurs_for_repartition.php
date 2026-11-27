<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if (isset($_GET['idnotification_audit'])) {
    $idnotification_audit = $_GET['idnotification_audit'];
    $codeProcessus = isset($_GET['codeProcessus']) ? trim($_GET['codeProcessus']) : '';
    
    error_log("Fetch auditeurs - Notification: $idnotification_audit, CodeProcessus: $codeProcessus");
    
    try {
        // Récupérer d'abord tous les auditeurs pour cette notification
        $sql = "SELECT DISTINCT 
                    ai.idauditer,
                    ai.nomauditer,
                    ai.prenomauditer,
                    CONCAT(ai.prenomauditer, ' ', ai.nomauditer) AS auditeur,
                    ai.champsaudit,
                    ai.champsaudit as audit_original
                FROM auditeur_notifier_audit_smq ana
                INNER JOIN auditeur_interne_smq ai ON ai.idauditer = ana.idauditer
                WHERE ana.idnotification_audit = ?
                ORDER BY ai.nomauditer, ai.prenomauditer";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$idnotification_audit]);
        $auditeurs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        error_log("Total auditeurs trouvés pour notification $idnotification_audit: " . count($auditeurs));
        
        // Afficher les données de débogage
        foreach ($auditeurs as $auditeur) {
            error_log("Auditeur: " . $auditeur['auditeur'] . ", champsaudit: " . $auditeur['champsaudit']);
        }
        
        // Filtrer les auditeurs en fonction du codeProcessus
        $auditeurs_filtres = [];
        
        foreach ($auditeurs as $auditeur) {
            $should_include = true;
            
            // Vérifier si un codeProcessus est spécifié pour le filtrage
            if (!empty($codeProcessus)) {
                // Vérifier si l'auditeur a des codes d'audit spécifiés dans champsaudit
                $champsaudit = trim($auditeur['champsaudit']);
                
                if (!empty($champsaudit)) {
                    // Normaliser la chaîne champsaudit
                    $champsaudit = str_replace(' ', '', $champsaudit); // Retirer tous les espaces
                    $champsaudit = str_replace(';', ',', $champsaudit); // Remplacer ; par ,
                    $champsaudit = str_replace('|', ',', $champsaudit); // Remplacer | par ,
                    
                    // Convertir en tableau
                    $codes_audit = explode(',', $champsaudit);
                    $codes_audit = array_map('trim', $codes_audit);
                    $codes_audit = array_filter($codes_audit); // Retirer les éléments vides
                    
                    // Normaliser le codeProcessus recherché
                    $codeProcessus_normalized = str_replace(' ', '', $codeProcessus);
                    
                    // Vérifier si le codeProcessus est dans la liste des codes d'audit
                    foreach ($codes_audit as $code) {
                        $code_normalized = str_replace(' ', '', $code);
                        if (strcasecmp($code_normalized, $codeProcessus_normalized) === 0) {
                            $should_include = false;
                            error_log("EXCLU: " . $auditeur['auditeur'] . " - champsaudit contient: " . $codeProcessus);
                            break;
                        }
                    }
                    
                    if ($should_include) {
                        error_log("INCLU: " . $auditeur['auditeur'] . " - champsaudit: " . $auditeur['champsaudit']);
                    }
                } else {
                    // Si le champ champsaudit est vide, l'auditeur est toujours inclus
                    error_log("INCLU (champsaudit vide): " . $auditeur['auditeur']);
                }
            } else {
                // Pas de filtrage, inclure tous les auditeurs
                error_log("INCLU (pas de filtrage): " . $auditeur['auditeur']);
            }
            
            if ($should_include) {
                $auditeurs_filtres[] = [
                    'idauditer' => $auditeur['idauditer'],
                    'auditeur' => $auditeur['auditeur']
                ];
            }
        }
        
        error_log("Total auditeurs filtrés: " . count($auditeurs_filtres) . " sur " . count($auditeurs));
        
        echo json_encode([
            'success' => true, 
            'auditeurs' => $auditeurs_filtres,
            'total_initial' => count($auditeurs),
            'total_filtre' => count($auditeurs_filtres),
            'debug' => [
                'codeProcessus' => $codeProcessus,
                'message' => $codeProcessus ? "Filtré par code: $codeProcessus" : "Pas de filtrage",
                'notification_id' => $idnotification_audit
            ]
        ]);
        
    } catch (PDOException $e) {
        error_log("Erreur PDO: " . $e->getMessage());
        echo json_encode([
            'success' => false, 
            'message' => 'Erreur de base de données: ' . $e->getMessage(),
            'auditeurs' => []
        ]);
    }
} else {
    error_log("ID de notification manquant");
    echo json_encode([
        'success' => false, 
        'message' => 'ID de notification manquant',
        'auditeurs' => []
    ]);
}
?>