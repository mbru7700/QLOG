<?php
require_once('login-form/identifier.php');                 // session + auth
require_once(__DIR__ . '/security_fiche_synthese.php');    // CSRF + fuseau + helpers
require("../param_connexion_bdd/connexiondb.php");

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: fiche_synthese_audit.php");
    exit;
}

// A01 : protection CSRF (le formulaire d'édition transmet le jeton)
fs_csrf_validate(false);

try {
    $pdo->beginTransaction();

    // Données principales
    $idfichesynthese = $_POST['idfichesynthese'] ?? '';
    $numat = $_POST['numat'] ?? '';
    $idplan_audit_interne = $_POST['idplan_audit_interne'] ?? '';
    $idrepartition_plan_audit = $_POST['idrepartition_plan_audit'] ?? '';
    $datesaizi = $_POST['datesaizi'] ?? date('Y-m-d H:i:s');
    $date_realisation_audit = $_POST['date_realisation_audit'] ?? '';
    $heure_debut_reali_audit = $_POST['heure_debut_reali_audit'] ?? '';
    $heure_fin_reali_audit = $_POST['heure_fin_reali_audit'] ?? '';
    $nbre_pf = max(0, (int)($_POST['nbre_pf'] ?? 0));
    $nbre_pa = max(0, (int)($_POST['nbre_pa'] ?? 0));
    $nbre_ps = max(0, (int)($_POST['nbre_ps'] ?? 0));
    $nbre_nc = max(0, (int)($_POST['nbre_nc'] ?? 0));
    $referentiel_audit = $_POST['referentiel_audit'] ?? '';
    $activite_audite = $_POST['activite_audite'] ?? '';

    // Personnes rencontrées
    $personne_rencontre = isset($_POST['personne_rencontre']) && is_array($_POST['personne_rencontre']) ?
        implode(', ', $_POST['personne_rencontre']) : '';
    $fonction = isset($_POST['fonction']) && is_array($_POST['fonction']) ?
        implode(', ', $_POST['fonction']) : '';

    // IDs à supprimer
    $ids_to_delete_pf = !empty($_POST['ids_to_delete_pf']) ? explode(',', $_POST['ids_to_delete_pf']) : [];
    $ids_to_delete_pa = !empty($_POST['ids_to_delete_pa']) ? explode(',', $_POST['ids_to_delete_pa']) : [];
    $ids_to_delete_ps = !empty($_POST['ids_to_delete_ps']) ? explode(',', $_POST['ids_to_delete_ps']) : [];
    $ids_to_delete_nc = !empty($_POST['ids_to_delete_nc']) ? explode(',', $_POST['ids_to_delete_nc']) : [];

    // Validation des identifiants (ctype_digit : accepte les zéros en tête)
    if ($idfichesynthese === '' || !ctype_digit((string)$idfichesynthese)
        || $idplan_audit_interne === '' || !ctype_digit((string)$idplan_audit_interne)) {
        throw new Exception("Identifiants manquants ou invalides.");
    }

    // Verrou serveur : refuser toute modification d'une fiche déjà transmise au PAC (OWASP A01)
    $stmt_lock = $pdo->prepare("SELECT pac_valide FROM fiche_synthese_audit_smq WHERE idfichesynthese = ?");
    $stmt_lock->execute([$idfichesynthese]);
    if ($stmt_lock->fetchColumn() === 'Oui') {
        throw new Exception("Fiche déjà validée et transmise au PAC : modification impossible.");
    }

    // 1. Récupérer l'idsaisir_synthese existant
    $stmt_get_idsaisir = $pdo->prepare("SELECT idsaisir_synthese FROM fiche_synthese_audit_bilan_smq WHERE idfichesynthese = ?");
    $stmt_get_idsaisir->execute([$idfichesynthese]);
    $idsaisir_synthese_result = $stmt_get_idsaisir->fetch(PDO::FETCH_ASSOC);
    if (!$idsaisir_synthese_result) {
        throw new Exception("Bilan non trouvé pour cette fiche");
    }
    $idsaisir_synthese = $idsaisir_synthese_result['idsaisir_synthese'];

    // 2. Mettre à jour fiche_synthese_audit_smq
    $sql_update_fiche = "UPDATE fiche_synthese_audit_smq SET
        date_realisation_audit = ?, heure_debut_reali_audit = ?, heure_fin_reali_audit = ?,
        nbre_pf = ?, nbre_pa = ?, nbre_ps = ?, nbre_nc = ?, datesaizi = ?
        WHERE idfichesynthese = ?";
    $stmt_fiche = $pdo->prepare($sql_update_fiche);
    $stmt_fiche->execute([
        $date_realisation_audit, $heure_debut_reali_audit, $heure_fin_reali_audit,
        $nbre_pf, $nbre_pa, $nbre_ps, $nbre_nc, $datesaizi, $idfichesynthese
    ]);

    // 3. Mettre à jour le bilan existant
    $sql_update_bilan = "UPDATE fiche_synthese_audit_bilan_smq SET
        activite_audite = ?, referentiel_audit = ?, personne_rencontre = ?, fonction = ?
        WHERE idfichesynthese = ?";
    $stmt_bilan = $pdo->prepare($sql_update_bilan);
    $stmt_bilan->execute([$activite_audite, $referentiel_audit, $personne_rencontre, $fonction, $idfichesynthese]);

    // 4. Supprimer les lignes marquées pour suppression
    $suppr = [
        'PF' => $ids_to_delete_pf, 'PA' => $ids_to_delete_pa,
        'PS' => $ids_to_delete_ps, 'NC' => $ids_to_delete_nc
    ];
    foreach ($suppr as $type => $ids) {
        $ids = array_filter($ids, function($id) { return !empty($id) && $id !== 'null'; });
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $sql_del = "DELETE FROM fiche_synthese_audit_saisir_bilan_smq
                        WHERE idsaisir_bilan IN ($placeholders) AND typeconstant = ?";
            $params = array_values($ids);
            $params[] = $type;
            $pdo->prepare($sql_del)->execute($params);
        }
    }

    // 5. Mettre à jour ou insérer les constats
    // Points Forts
    if (isset($_POST['typeconstant_pf'], $_POST['saisir_pf'])) {
        $saisir_pf = $_POST['saisir_pf'];
        $ids_pf = $_POST['idsaisir_bilan_pf'] ?? [];
        for ($i = 0; $i < count($_POST['typeconstant_pf']); $i++) {
            if (!empty($saisir_pf[$i])) {
                if (!empty($ids_pf[$i])) {
                    $pdo->prepare("UPDATE fiche_synthese_audit_saisir_bilan_smq SET saisir_pf = ? WHERE idsaisir_bilan = ? AND typeconstant = 'PF'")
                        ->execute([$saisir_pf[$i], $ids_pf[$i]]);
                } else {
                    $pdo->prepare("INSERT INTO fiche_synthese_audit_saisir_bilan_smq (idsaisir_synthese, idfichesynthese, typeconstant, saisir_pf) VALUES (?, ?, 'PF', ?)")
                        ->execute([$idsaisir_synthese, $idfichesynthese, $saisir_pf[$i]]);
                }
            }
        }
    }

    // Pistes d'Amélioration (stockées dans saisir_ps)
    if (isset($_POST['typeconstant_pa'], $_POST['saisir_pa'])) {
        $saisir_pa = $_POST['saisir_pa'];
        $ids_pa = $_POST['idsaisir_bilan_pa'] ?? [];
        for ($i = 0; $i < count($_POST['typeconstant_pa']); $i++) {
            if (!empty($saisir_pa[$i])) {
                if (!empty($ids_pa[$i])) {
                    $pdo->prepare("UPDATE fiche_synthese_audit_saisir_bilan_smq SET saisir_ps = ? WHERE idsaisir_bilan = ? AND typeconstant = 'PA'")
                        ->execute([$saisir_pa[$i], $ids_pa[$i]]);
                } else {
                    $pdo->prepare("INSERT INTO fiche_synthese_audit_saisir_bilan_smq (idsaisir_synthese, idfichesynthese, typeconstant, saisir_ps) VALUES (?, ?, 'PA', ?)")
                        ->execute([$idsaisir_synthese, $idfichesynthese, $saisir_pa[$i]]);
                }
            }
        }
    }

    // Points Sensibles
    if (isset($_POST['typeconstant_ps'], $_POST['saisir_ps'], $_POST['exigence_ps'])) {
        $saisir_ps = $_POST['saisir_ps'];
        $exigence_ps = $_POST['exigence_ps'];
        $ids_ps = $_POST['idsaisir_bilan_ps'] ?? [];
        for ($i = 0; $i < count($_POST['typeconstant_ps']); $i++) {
            if (!empty($saisir_ps[$i])) {
                if (!empty($ids_ps[$i])) {
                    $pdo->prepare("UPDATE fiche_synthese_audit_saisir_bilan_smq SET saisir_ps = ?, exigence_ps = ? WHERE idsaisir_bilan = ? AND typeconstant = 'PS'")
                        ->execute([$saisir_ps[$i], $exigence_ps[$i], $ids_ps[$i]]);
                } else {
                    $pdo->prepare("INSERT INTO fiche_synthese_audit_saisir_bilan_smq (idsaisir_synthese, idfichesynthese, typeconstant, saisir_ps, exigence_ps) VALUES (?, ?, 'PS', ?, ?)")
                        ->execute([$idsaisir_synthese, $idfichesynthese, $saisir_ps[$i], $exigence_ps[$i]]);
                }
            }
        }
    }

    // Non-Conformités
    if (isset($_POST['typeconstant_nc'], $_POST['saisir_nc'], $_POST['exigence_nc'])) {
        $saisir_nc = $_POST['saisir_nc'];
        $exigence_nc = $_POST['exigence_nc'];
        $nouvo_risque_nc = $_POST['nouvo_risque_nc'] ?? array_fill(0, count($_POST['typeconstant_nc']), '');
        $preuve_nc = $_POST['preuve_nc'] ?? array_fill(0, count($_POST['typeconstant_nc']), '');
        $ids_nc = $_POST['idsaisir_bilan_nc'] ?? [];
        for ($i = 0; $i < count($_POST['typeconstant_nc']); $i++) {
            if (!empty($saisir_nc[$i])) {
                if (!empty($ids_nc[$i])) {
                    $pdo->prepare("UPDATE fiche_synthese_audit_saisir_bilan_smq SET saisir_nc = ?, exigence_nc = ?, nouvo_risque_nc = ?, preuve_nc = ? WHERE idsaisir_bilan = ? AND typeconstant = 'NC'")
                        ->execute([$saisir_nc[$i], $exigence_nc[$i], $nouvo_risque_nc[$i] ?? '', $preuve_nc[$i] ?? '', $ids_nc[$i]]);
                } else {
                    $pdo->prepare("INSERT INTO fiche_synthese_audit_saisir_bilan_smq (idsaisir_synthese, idfichesynthese, typeconstant, saisir_nc, exigence_nc, nouvo_risque_nc, preuve_nc) VALUES (?, ?, 'NC', ?, ?, ?, ?)")
                        ->execute([$idsaisir_synthese, $idfichesynthese, $saisir_nc[$i], $exigence_nc[$i], $nouvo_risque_nc[$i] ?? '', $preuve_nc[$i] ?? '']);
                }
            }
        }
    }

    // 6. Validation + alimentation du PAC si demandé (bouton comité)
    $valider_pac = (($_POST['valider_pac'] ?? '') === '1');
    $pac_alimente = 0;
    if ($valider_pac) {
        $estComite = (($_SESSION['user_profile'] ?? '') === 'Administrateur') || (($_SESSION['codeserv'] ?? null) == 8);
        if (!$estComite) {
            throw new Exception("Validation du PAC réservée au comité.");
        }

        // Relire l'état de la fiche (anti-doublon) + processus + auteur
        $stmt_f = $pdo->prepare("SELECT pac_valide, idreparation_plan_audit, numat FROM fiche_synthese_audit_smq WHERE idfichesynthese = ? FOR UPDATE");
        $stmt_f->execute([$idfichesynthese]);
        $f = $stmt_f->fetch(PDO::FETCH_ASSOC);

        if ($f && $f['pac_valide'] !== 'Oui') {
            $idprocessus = null;
            if (!empty($f['idreparation_plan_audit'])) {
                $sp = $pdo->prepare("SELECT idprocessus FROM plan_audit_interne_repartition_smq WHERE idreparation_plan_audit = ?");
                $sp->execute([$f['idreparation_plan_audit']]);
                $idprocessus = $sp->fetchColumn();
                if ($idprocessus === false) { $idprocessus = null; }
            }
            $datePac = date('Y-m-d H:i:s');

            $stmt_det = $pdo->prepare("SELECT typeconstant, saisir_ps, saisir_nc, nouvo_risque_nc
                                       FROM fiche_synthese_audit_saisir_bilan_smq
                                       WHERE idfichesynthese = ? AND typeconstant IN ('PA','PS','NC')");
            $stmt_det->execute([$idfichesynthese]);

            $pacStmt = $pdo->prepare("INSERT INTO plan_amelioration_continu_smq
                (idfichesynthese, description_constat, nature_constat, idorigine_source, idprocessus,
                 statut, numat, datesaizi, nouveaux_risques_opportunites, nouvo_risque)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            foreach ($stmt_det->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $desc = ($c['typeconstant'] === 'NC') ? trim($c['saisir_nc']) : trim($c['saisir_ps']);
                if ($desc === '') { continue; }
                $nouveaux = ($c['typeconstant'] === 'NC') ? ($c['nouvo_risque_nc'] ?? '') : '';
                $flag = ($c['typeconstant'] === 'NC' && trim((string)($c['nouvo_risque_nc'] ?? '')) !== '') ? 'Oui' : 'Non';
                $pacStmt->execute([$idfichesynthese, $desc, $c['typeconstant'], '0004', $idprocessus, 'Ouvert', $f['numat'], $datePac, $nouveaux, $flag]);
                $pac_alimente++;
            }

            $pdo->prepare("UPDATE fiche_synthese_audit_smq SET pac_valide = 'Oui' WHERE idfichesynthese = ?")->execute([$idfichesynthese]);
        }
    }

    $pdo->commit();

    $msg = $valider_pac
        ? "Fiche modifiée et transmise au PAC (" . $pac_alimente . " constat(s))."
        : "Fiche de synthèse modifiée avec succès !";
    header("Location: fiche_synthese_audit.php?message=" . urlencode($msg) . "&type=success");
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('update_fiche_synthese_dynamic: ' . $e->getMessage());
    $msg = ($e instanceof PDOException) ? "Erreur serveur lors de la modification." : $e->getMessage();
    header("Location: fiche_synthese_audit.php?message=" . urlencode($msg) . "&type=error");
    exit;
}
?>