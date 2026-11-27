<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();
        
        // Données principales
        $idfichesynthese = $_POST['idfichesynthese'] ?? '';
        $numat = $_POST['numat'] ?? '';
        $idplan_audit_interne = $_POST['idplan_audit_interne'] ?? '';
        $datesaizi = $_POST['datesaizi'] ?? '';
        $date_realisation_audit = $_POST['date_realisation_audit'] ?? '';
        $heure_debut_reali_audit = $_POST['heure_debut_reali_audit'] ?? '';
        $heure_fin_reali_audit = $_POST['heure_fin_reali_audit'] ?? '';
        $nbre_pf = $_POST['nbre_pf'] ?? 0;
        $nbre_pa = $_POST['nbre_pa'] ?? 0;
        $nbre_ps = $_POST['nbre_ps'] ?? 0;
        $nbre_nc = $_POST['nbre_nc'] ?? 0;
        $referentiel_audit = $_POST['referentiel_audit'] ?? '';
        $activite_audite = $_POST['activite_audite'] ?? '';
        
        // Personnes rencontrées
        $personne_rencontre = isset($_POST['personne_rencontre']) ? 
            implode(', ', $_POST['personne_rencontre']) : '';
        $fonction = isset($_POST['fonction']) ? 
            implode(', ', $_POST['fonction']) : '';
        
        // Validation
        if (empty($idfichesynthese) || empty($idplan_audit_interne)) {
            throw new Exception("IDs manquants");
        }
        
        // 1. Mettre à jour fiche_synthese_audit_smq
        $sql_update_fiche = "UPDATE fiche_synthese_audit_smq SET
            date_realisation_audit = ?,
            heure_debut_reali_audit = ?,
            heure_fin_reali_audit = ?,
            nbre_pf = ?,
            nbre_pa = ?,
            nbre_ps = ?,
            nbre_nc = ?,
            datesaizi = ?
            WHERE idfichesynthese = ?";
        
        $stmt_fiche = $pdo->prepare($sql_update_fiche);
        $stmt_fiche->execute([
            $date_realisation_audit,
            $heure_debut_reali_audit,
            $heure_fin_reali_audit,
            $nbre_pf,
            $nbre_pa,
            $nbre_ps,
            $nbre_nc,
            $datesaizi,
            $idfichesynthese
        ]);
        
        // 2. Récupérer l'ID du bilan existant
        $sql_get_bilan = "SELECT idsaisir_synthese FROM fiche_synthese_audit_bilan_smq 
                         WHERE idfichesynthese = ?";
        $stmt_get_bilan = $pdo->prepare($sql_get_bilan);
        $stmt_get_bilan->execute([$idfichesynthese]);
        $bilan = $stmt_get_bilan->fetch(PDO::FETCH_ASSOC);
        
        if ($bilan) {
            $idsaisir_synthese = $bilan['idsaisir_synthese'];
            
            // 3. Mettre à jour fiche_synthese_audit_bilan_smq
            $sql_update_bilan = "UPDATE fiche_synthese_audit_bilan_smq SET
                activite_audite = ?,
                referentiel_audit = ?,
                personne_rencontre = ?,
                fonction = ?
                WHERE idsaisir_synthese = ?";
            
            $stmt_bilan = $pdo->prepare($sql_update_bilan);
            $stmt_bilan->execute([
                $activite_audite,
                $referentiel_audit,
                $personne_rencontre,
                $fonction,
                $idsaisir_synthese
            ]);
            
            // 4. Supprimer les anciennes données détaillées
            $sql_delete_details = "DELETE FROM fiche_synthese_audit_saisir_bilan_smq 
                                  WHERE idsaisir_synthese = ?";
            $stmt_delete = $pdo->prepare($sql_delete_details);
            $stmt_delete->execute([$idsaisir_synthese]);
            
            // 5. Insérer les nouvelles données détaillées
            // Points Forts
            if (isset($_POST['typeconstant_pf']) && isset($_POST['saisir_pf'])) {
                $typeconstant_pf = $_POST['typeconstant_pf'];
                $saisir_pf = $_POST['saisir_pf'];
                
                for ($i = 0; $i < count($typeconstant_pf); $i++) {
                    $sql_insert = "INSERT INTO fiche_synthese_audit_saisir_bilan_smq (
                        idsaisir_synthese, typeconstant, saisir_pf
                    ) VALUES (?, ?, ?)";
                    
                    $stmt_insert = $pdo->prepare($sql_insert);
                    $stmt_insert->execute([
                        $idsaisir_synthese,
                        $typeconstant_pf[$i],
                        $saisir_pf[$i]
                    ]);
                }
            }
            
            // Pistes d'Amélioration
            if (isset($_POST['typeconstant_pa']) && isset($_POST['saisir_pa'])) {
                $typeconstant_pa = $_POST['typeconstant_pa'];
                $saisir_pa = $_POST['saisir_pa'];
                
                for ($i = 0; $i < count($typeconstant_pa); $i++) {
                    $sql_insert = "INSERT INTO fiche_synthese_audit_saisir_bilan_smq (
                        idsaisir_synthese, typeconstant, saisir_ps
                    ) VALUES (?, ?, ?)";
                    
                    $stmt_insert = $pdo->prepare($sql_insert);
                    $stmt_insert->execute([
                        $idsaisir_synthese,
                        $typeconstant_pa[$i],
                        $saisir_pa[$i]
                    ]);
                }
            }
            
            // Points Sensibles
            if (isset($_POST['typeconstant_ps']) && isset($_POST['saisir_ps']) && isset($_POST['exigence_ps'])) {
                $typeconstant_ps = $_POST['typeconstant_ps'];
                $saisir_ps = $_POST['saisir_ps'];
                $exigence_ps = $_POST['exigence_ps'];
                
                for ($i = 0; $i < count($typeconstant_ps); $i++) {
                    $sql_insert = "INSERT INTO fiche_synthese_audit_saisir_bilan_smq (
                        idsaisir_synthese, typeconstant, saisir_ps, exigence_ps
                    ) VALUES (?, ?, ?, ?)";
                    
                    $stmt_insert = $pdo->prepare($sql_insert);
                    $stmt_insert->execute([
                        $idsaisir_synthese,
                        $typeconstant_ps[$i],
                        $saisir_ps[$i],
                        $exigence_ps[$i]
                    ]);
                }
            }
            
            // Non-Conformités
            if (isset($_POST['typeconstant_nc']) && isset($_POST['saisir_nc']) && isset($_POST['exigence_nc'])) {
                $typeconstant_nc = $_POST['typeconstant_nc'];
                $saisir_nc = $_POST['saisir_nc'];
                $exigence_nc = $_POST['exigence_nc'];
                $nouvo_risque_nc = $_POST['nouvo_risque_nc'] ?? array_fill(0, count($typeconstant_nc), '');
                $preuve_nc = $_POST['preuve_nc'] ?? array_fill(0, count($typeconstant_nc), '');
                
                for ($i = 0; $i < count($typeconstant_nc); $i++) {
                    $sql_insert = "INSERT INTO fiche_synthese_audit_saisir_bilan_smq (
                        idsaisir_synthese, typeconstant, saisir_nc, exigence_nc, nouvo_risque_nc, preuve_nc
                    ) VALUES (?, ?, ?, ?, ?, ?)";
                    
                    $stmt_insert = $pdo->prepare($sql_insert);
                    $stmt_insert->execute([
                        $idsaisir_synthese,
                        $typeconstant_nc[$i],
                        $saisir_nc[$i],
                        $exigence_nc[$i],
                        $nouvo_risque_nc[$i],
                        $preuve_nc[$i]
                    ]);
                }
            }
        } else {
            // Si pas de bilan existant, en créer un nouveau
            $sql_insert_bilan = "INSERT INTO fiche_synthese_audit_bilan_smq (
                idfichesynthese, activite_audite, referentiel_audit, 
                personne_rencontre, fonction
            ) VALUES (?, ?, ?, ?, ?)";
            
            $stmt_bilan = $pdo->prepare($sql_insert_bilan);
            $stmt_bilan->execute([
                $idfichesynthese,
                $activite_audite,
                $referentiel_audit,
                $personne_rencontre,
                $fonction
            ]);
        }
        
        // 6. Mettre à jour la table de répartition
        $sql_update_repartition = "UPDATE plan_audit_interne_repartition_smq AS r
                                  LEFT JOIN plan_audit_interne_smq AS p 
                                         ON p.idplan_audit_interne = r.idplan_audit_interne
                                  SET 
                                      r.date = ?,
                                      r.heure_debut = ?,
                                      r.heure_fin = ?
                                  WHERE 
                                      r.idplan_audit_interne = ?
                                      AND r.date = (SELECT date_realisation_audit FROM fiche_synthese_audit_smq WHERE idfichesynthese = ? LIMIT 1)";
        
        $stmt_update = $pdo->prepare($sql_update_repartition);
        $stmt_update->execute([
            $date_realisation_audit,
            $heure_debut_reali_audit,
            $heure_fin_reali_audit,
            $idplan_audit_interne,
            $idfichesynthese
        ]);
        
        $pdo->commit();
        
        // Redirection avec succès
        header("Location: fiche_synthese_audit.php?message=" . urlencode("✅ Fiche de synthèse modifiée avec succès !") . "&type=success");
        exit;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        header("Location: fiche_synthese_audit.php?message=" . urlencode("❌ Erreur : " . $e->getMessage()) . "&type=error");
        exit;
    }
} else {
    header("Location: fiche_synthese_audit.php");
    exit;
}
?>