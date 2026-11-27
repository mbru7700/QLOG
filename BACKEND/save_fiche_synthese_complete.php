<?php
require("../param_connexion_bdd/connexiondb.php");

// Heure locale (UTC+1) pour que la Date Saisie corresponde à l'heure système
date_default_timezone_set('Africa/Lagos');

// En production : ne pas afficher les erreurs à l'écran (A05). Journaliser plutôt.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: fiche_synthese_audit.php");
    exit;
}

try {
    $pdo->beginTransaction();

    // ---------------------------------------------------------------------
    // Récupération + validation serveur (A03/A04)
    // ---------------------------------------------------------------------
    $numat                    = trim($_POST['numat'] ?? '');
    // Date de saisie générée côté serveur (heure réelle de l'enregistrement), non depuis le POST
    $datesaizi                = date('Y-m-d H:i:s');
    // ctype_digit accepte les zéros en tête (INT ZEROFILL : 0001, 0196...)
    $raw_idplan = (string)($_POST['idplan_audit_interne'] ?? '');
    $raw_idrep  = (string)($_POST['idrepartition_plan_audit'] ?? '');
    $idplan_audit_interne     = (ctype_digit($raw_idplan) && (int)$raw_idplan > 0) ? (int)$raw_idplan : false;
    $idrepartition_plan_audit = (ctype_digit($raw_idrep)  && (int)$raw_idrep  > 0) ? (int)$raw_idrep  : false;
    $date_realisation_audit   = $_POST['date_realisation_audit'] ?? '';
    $heure_debut_reali_audit  = $_POST['heure_debut_reali_audit'] ?? '';
    $heure_fin_reali_audit    = $_POST['heure_fin_reali_audit'] ?? '';

    $nbre_pf = max(0, (int)($_POST['nbre_pf'] ?? 0));
    $nbre_pa = max(0, (int)($_POST['nbre_pa'] ?? 0));
    $nbre_ps = max(0, (int)($_POST['nbre_ps'] ?? 0));
    $nbre_nc = max(0, (int)($_POST['nbre_nc'] ?? 0));

    $referentiel_audit = trim($_POST['referentiel_audit'] ?? '');
    $activite_audite   = trim($_POST['activite_audite'] ?? '');

    $personne_rencontre = isset($_POST['personne_rencontre']) && is_array($_POST['personne_rencontre'])
        ? implode(', ', array_map('trim', $_POST['personne_rencontre'])) : '';
    $fonction = isset($_POST['fonction']) && is_array($_POST['fonction'])
        ? implode(', ', array_map('trim', $_POST['fonction'])) : '';

    if ($idplan_audit_interne === false || $idplan_audit_interne <= 0
        || $idrepartition_plan_audit === false || $idrepartition_plan_audit <= 0) {
        throw new Exception("Identifiants de plan / répartition invalides.");
    }
    $d = DateTime::createFromFormat('Y-m-d', $date_realisation_audit);
    if (!$d || $d->format('Y-m-d') !== $date_realisation_audit) {
        throw new Exception("Date de réalisation invalide.");
    }
    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $heure_debut_reali_audit)
        || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $heure_fin_reali_audit)) {
        throw new Exception("Heures invalides.");
    }

    // Cohérence : la répartition doit exister et appartenir au plan (anti-IDOR)
    $stmt_check = $pdo->prepare(
        "SELECT idprocessus FROM plan_audit_interne_repartition_smq
         WHERE idreparation_plan_audit = ? AND idplan_audit_interne = ?"
    );
    $stmt_check->execute([$idrepartition_plan_audit, $idplan_audit_interne]);
    $repartition = $stmt_check->fetch(PDO::FETCH_ASSOC);
    if (!$repartition) {
        throw new Exception("Répartition introuvable pour ce plan.");
    }
    $idprocessus = $repartition['idprocessus'] ?? null;

    // Anti-doublon : une seule fiche par répartition
    $stmt_dup = $pdo->prepare(
        "SELECT COUNT(*) FROM fiche_synthese_audit_smq WHERE idreparation_plan_audit = ?"
    );
    $stmt_dup->execute([$idrepartition_plan_audit]);
    if ((int)$stmt_dup->fetchColumn() > 0) {
        throw new Exception("Une fiche de synthèse existe déjà pour cette répartition.");
    }

    // ---------------------------------------------------------------------
    // 1. Insérer la fiche AVEC la clé étrangère de répartition
    // ---------------------------------------------------------------------
    $sql_fiche = "INSERT INTO fiche_synthese_audit_smq (
        idplan_audit_interne, idreparation_plan_audit, numat, datesaizi, date_realisation_audit,
        heure_debut_reali_audit, heure_fin_reali_audit, nbre_pf, nbre_pa, nbre_ps, nbre_nc
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt_fiche = $pdo->prepare($sql_fiche);
    $stmt_fiche->execute([
        $idplan_audit_interne,
        $idrepartition_plan_audit,
        $numat,
        $datesaizi,
        $date_realisation_audit,
        $heure_debut_reali_audit,
        $heure_fin_reali_audit,
        $nbre_pf,
        $nbre_pa,
        $nbre_ps,
        $nbre_nc
    ]);

    $idfichesynthese = $pdo->lastInsertId();

    // ---------------------------------------------------------------------
    // 2. Insérer le bilan
    // ---------------------------------------------------------------------
    $sql_bilan = "INSERT INTO fiche_synthese_audit_bilan_smq (
        idfichesynthese, activite_audite, referentiel_audit, personne_rencontre, fonction
    ) VALUES (?, ?, ?, ?, ?)";

    $stmt_bilan = $pdo->prepare($sql_bilan);
    $stmt_bilan->execute([
        $idfichesynthese,
        $activite_audite,
        $referentiel_audit,
        $personne_rencontre,
        $fonction
    ]);

    $idsaisir_synthese = $pdo->lastInsertId();

    // ---------------------------------------------------------------------
    // 3. Détails des constats
    // ---------------------------------------------------------------------
    // Points Forts
    if (isset($_POST['typeconstant_pf'], $_POST['saisir_pf'])
        && is_array($_POST['typeconstant_pf']) && is_array($_POST['saisir_pf'])) {
        $typeconstant_pf = $_POST['typeconstant_pf'];
        $saisir_pf       = $_POST['saisir_pf'];

        for ($i = 0; $i < count($typeconstant_pf); $i++) {
            if (!empty($saisir_pf[$i])) {
                $stmt_saisir = $pdo->prepare(
                    "INSERT INTO fiche_synthese_audit_saisir_bilan_smq
                     (idsaisir_synthese, idfichesynthese, typeconstant, saisir_pf)
                     VALUES (?, ?, ?, ?)"
                );
                $stmt_saisir->execute([
                    $idsaisir_synthese, $idfichesynthese,
                    $typeconstant_pf[$i], $saisir_pf[$i]
                ]);
            }
        }
    }

    // Pistes d'Amélioration
    if (isset($_POST['typeconstant_pa'], $_POST['saisir_pa'])
        && is_array($_POST['typeconstant_pa']) && is_array($_POST['saisir_pa'])) {
        $typeconstant_pa = $_POST['typeconstant_pa'];
        $saisir_pa       = $_POST['saisir_pa'];

        for ($i = 0; $i < count($typeconstant_pa); $i++) {
            if (!empty($saisir_pa[$i])) {
                $stmt_saisir = $pdo->prepare(
                    "INSERT INTO fiche_synthese_audit_saisir_bilan_smq
                     (idsaisir_synthese, idfichesynthese, typeconstant, saisir_ps)
                     VALUES (?, ?, ?, ?)"
                );
                $stmt_saisir->execute([
                    $idsaisir_synthese, $idfichesynthese,
                    $typeconstant_pa[$i], $saisir_pa[$i]
                ]);

                // NOTE : l'alimentation du PAC ne se fait plus automatiquement ici.
                // Elle est déclenchée par le comité via valider_pac_fiche.php.
            }
        }
    }

    // Points Sensibles
    if (isset($_POST['typeconstant_ps'], $_POST['saisir_ps'], $_POST['exigence_ps'])
        && is_array($_POST['typeconstant_ps']) && is_array($_POST['saisir_ps']) && is_array($_POST['exigence_ps'])) {
        $typeconstant_ps = $_POST['typeconstant_ps'];
        $saisir_ps       = $_POST['saisir_ps'];
        $exigence_ps     = $_POST['exigence_ps'];

        for ($i = 0; $i < count($typeconstant_ps); $i++) {
            if (!empty($saisir_ps[$i])) {
                $stmt_saisir = $pdo->prepare(
                    "INSERT INTO fiche_synthese_audit_saisir_bilan_smq
                     (idsaisir_synthese, idfichesynthese, typeconstant, saisir_ps, exigence_ps)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $stmt_saisir->execute([
                    $idsaisir_synthese, $idfichesynthese,
                    $typeconstant_ps[$i], $saisir_ps[$i], $exigence_ps[$i]
                ]);

                // NOTE : alimentation du PAC déplacée vers valider_pac_fiche.php (comité).
            }
        }
    }

    // Non-Conformités
    if (isset($_POST['typeconstant_nc'], $_POST['saisir_nc'], $_POST['exigence_nc'])
        && is_array($_POST['typeconstant_nc']) && is_array($_POST['saisir_nc']) && is_array($_POST['exigence_nc'])) {
        $typeconstant_nc = $_POST['typeconstant_nc'];
        $saisir_nc       = $_POST['saisir_nc'];
        $exigence_nc     = $_POST['exigence_nc'];
        $nouvo_risque_nc = (isset($_POST['nouvo_risque_nc']) && is_array($_POST['nouvo_risque_nc']))
            ? $_POST['nouvo_risque_nc'] : array_fill(0, count($typeconstant_nc), '');
        $preuve_nc = (isset($_POST['preuve_nc']) && is_array($_POST['preuve_nc']))
            ? $_POST['preuve_nc'] : array_fill(0, count($typeconstant_nc), '');

        for ($i = 0; $i < count($typeconstant_nc); $i++) {
            if (!empty($saisir_nc[$i])) {
                $stmt_saisir = $pdo->prepare(
                    "INSERT INTO fiche_synthese_audit_saisir_bilan_smq
                     (idsaisir_synthese, idfichesynthese, typeconstant, saisir_nc, exigence_nc, nouvo_risque_nc, preuve_nc)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt_saisir->execute([
                    $idsaisir_synthese, $idfichesynthese,
                    $typeconstant_nc[$i], $saisir_nc[$i], $exigence_nc[$i],
                    $nouvo_risque_nc[$i] ?? '', $preuve_nc[$i] ?? ''
                ]);

                // NOTE : alimentation du PAC déplacée vers valider_pac_fiche.php (comité).
            }
        }
    }

    // ---------------------------------------------------------------------
    // 4. Drapeau de la répartition (miroir de l'existence de la fiche)
    // ---------------------------------------------------------------------
    $stmt_update = $pdo->prepare(
        "UPDATE plan_audit_interne_repartition_smq
         SET fiche_synthez_saisie = 'Oui'
         WHERE idreparation_plan_audit = ?"
    );
    $stmt_update->execute([$idrepartition_plan_audit]);

    $pdo->commit();

    header("Location: fiche_synthese_audit.php?message="
        . urlencode("Fiche de synthèse créée avec succès ! ID: " . $idfichesynthese) . "&type=success");
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('save_fiche_synthese_complete: ' . $e->getMessage());
    $msg = ($e instanceof PDOException) ? "Erreur serveur lors de l'enregistrement." : $e->getMessage();
    header("Location: fiche_synthese_audit.php?message=" . urlencode($msg) . "&type=error");
    exit;
}
?>