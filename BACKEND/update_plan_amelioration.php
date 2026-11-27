<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");

session_start();
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv    = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: plan_amelioration_smq.php");
    exit;
}

$idpac = $_POST['idpac'] ?? '';

if (empty($idpac)) {
    header("Location: plan_amelioration_smq.php?message=" . urlencode("❌ ID de plan manquant") . "&type=error");
    exit;
}

try {
    // Récupérer le plan existant
    $check_stmt = $pdo->prepare("SELECT * FROM plan_amelioration_continu_smq WHERE idpac = ?");
    $check_stmt->execute([$idpac]);
    $existingPlan = $check_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$existingPlan) {
        header("Location: plan_amelioration_smq.php?message=" . urlencode("❌ Plan non trouvé") . "&type=error");
        exit;
    }

    // ── Résoudre le rattachement Processus / Service ──────────────────────────
    // Règle : un seul des deux peut être renseigné, jamais les deux
    $idprocessus_raw     = trim($_POST['idprocessus']     ?? '');
    $codeserv_direct_raw = trim($_POST['codeserv_direct'] ?? '');

    $idprocessus     = ($idprocessus_raw     !== '' && $idprocessus_raw     !== '0') ? (int)$idprocessus_raw     : null;
    $codeserv_direct = ($codeserv_direct_raw !== '' && $codeserv_direct_raw !== '0') ? (int)$codeserv_direct_raw : null;

    // Exclusion mutuelle :
    // - Si service choisi   → idprocessus = NULL, codeserv_direct = valeur
    // - Si processus choisi → codeserv_direct = NULL, idprocessus = valeur
    // - Si aucun des deux   → on garde les valeurs existantes en BDD
    if ($codeserv_direct !== null) {
        $idprocessus = null;           // service prime → on vide le processus
    } elseif ($idprocessus !== null) {
        $codeserv_direct = null;       // processus prime → on vide le service
    } else {
        // Aucun envoyé : garder ce qui est en BDD (sécurité)
        $idprocessus     = !empty($existingPlan['idprocessus'])     ? (int)$existingPlan['idprocessus']     : null;
        $codeserv_direct = !empty($existingPlan['codeserv_direct']) ? (int)$existingPlan['codeserv_direct'] : null;
    }

    $mode = $_POST['mode'] ?? 'simple';

    // ══════════════════════════════════════════════════════════════════════════
    // MODE MULTIPLE — créer de nouvelles lignes uniquement
    // ══════════════════════════════════════════════════════════════════════════
    if ($mode === 'multiple') {

        $actions_array  = $_POST['actions_correctives_multi'] ?? [];
        $resps_array    = $_POST['idresponsable_multi']       ?? [];
        $collabs_array  = $_POST['collaborateurs_multi']      ?? [];
        $dates_array    = $_POST['date_fin_prevue_multi']     ?? [];

        $numat    = !empty($_POST['numat'])    ? $_POST['numat']    : $existingPlan['numat'];
        $datesaizi = !empty($_POST['datesaizi']) ? $_POST['datesaizi'] : date('d-m-Y H:i:s');

        $sql_ins = "INSERT INTO plan_amelioration_continu_smq (
            description_constat, nature_constat, idorigine_source, impact_constat,
            correction, delai_correction, causes_constat, actions_correctives,
            idprocessus, codeserv_direct,
            collaborateurs, date_fin_prevue, date_report_1, date_report_2,
            acceptation_pac, ref_preuves_mise_en_oeuvre,
            date_mise_en_oeuvre, date_verification_efficacite, action_efficace,
            nouveaux_risques_opportunites, statut, commentaire, numat, datesaizi,
            idresponsable, nouvo_risque, critere_verification, comater_acceptation_pac,
            ref_preuve_dispo_server, acceptation_datereport1, acceptation_datereport2
        ) VALUES (
            :description_constat, :nature_constat, :idorigine_source, :impact_constat,
            :correction, :delai_correction, :causes_constat, :actions_correctives,
            :idprocessus, :codeserv_direct,
            :collaborateurs, :date_fin_prevue, '', '',
            '', '', '', '', '', '', 'Ouvert', '', :numat, :datesaizi,
            :idresponsable, '', '', '', '', '', ''
        )";

        $stmt_ins = $pdo->prepare($sql_ins);
        $insertionCount = 0;

        $pdo->beginTransaction();
        try {
            for ($i = 0; $i < count($actions_array); $i++) {
                $action = trim($actions_array[$i]  ?? '');
                $resp   = trim($resps_array[$i]    ?? '');
                $collab = trim($collabs_array[$i]  ?? '');
                $date   = trim($dates_array[$i]    ?? '');

                if (empty($action) || empty($resp) || empty($date)) continue;

                $stmt_ins->bindValue(':description_constat',           $existingPlan['description_constat'], PDO::PARAM_STR);
                $stmt_ins->bindValue(':nature_constat',                $existingPlan['nature_constat'],       PDO::PARAM_STR);
                $stmt_ins->bindValue(':idorigine_source',              $existingPlan['idorigine_source'],     PDO::PARAM_STR);
                $stmt_ins->bindValue(':impact_constat',                $existingPlan['impact_constat'],       PDO::PARAM_STR);
                $stmt_ins->bindValue(':correction',                    $existingPlan['correction'],           PDO::PARAM_STR);
                $stmt_ins->bindValue(':delai_correction',              $existingPlan['delai_correction'],     PDO::PARAM_STR);
                $stmt_ins->bindValue(':causes_constat',                $existingPlan['causes_constat'],       PDO::PARAM_STR);
                $stmt_ins->bindValue(':actions_correctives',           $action,                               PDO::PARAM_STR);
                $stmt_ins->bindValue(':idprocessus',                   $idprocessus,     $idprocessus     ? PDO::PARAM_INT : PDO::PARAM_NULL);
                $stmt_ins->bindValue(':codeserv_direct',               $codeserv_direct, $codeserv_direct ? PDO::PARAM_INT : PDO::PARAM_NULL);
                $stmt_ins->bindValue(':collaborateurs',                $collab,                               PDO::PARAM_STR);
                $stmt_ins->bindValue(':date_fin_prevue',               $date,                                 PDO::PARAM_STR);
                $stmt_ins->bindValue(':numat',                         $numat,                                PDO::PARAM_STR);
                $stmt_ins->bindValue(':datesaizi',                     $datesaizi,                            PDO::PARAM_STR);
                $stmt_ins->bindValue(':idresponsable',                 $resp,                                 PDO::PARAM_STR);
                $stmt_ins->execute();
                $insertionCount++;
            }

            if ($insertionCount === 0) {
                throw new Exception("Aucune action corrective valide fournie.");
            }

            $pdo->commit();
            header("Location: plan_amelioration_smq.php?message=" . urlencode(
                "✅ $insertionCount nouveau(x) plan(s) créé(s) ! Le plan original (ID: $idpac) reste inchangé."
            ) . "&type=success");
            exit;

        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    // ══════════════════════════════════════════════════════════════════════════
    // MODE SIMPLE — mise à jour du plan original
    // ══════════════════════════════════════════════════════════════════════════

    $description_constat  = !empty($_POST['description_constat'])  ? $_POST['description_constat']  : $existingPlan['description_constat'];
    $nature_constat       = !empty($_POST['nature_constat'])        ? $_POST['nature_constat']        : $existingPlan['nature_constat'];
    $idorigine_source     = !empty($_POST['idorigine_source'])      ? $_POST['idorigine_source']      : $existingPlan['idorigine_source'];
    $impact_constat       = !empty($_POST['impact_constat'])        ? $_POST['impact_constat']        : $existingPlan['impact_constat'];
    $correction           = isset($_POST['correction'])             ? $_POST['correction']             : $existingPlan['correction'];
    $delai_correction     = isset($_POST['delai_correction'])       ? $_POST['delai_correction']       : $existingPlan['delai_correction'];
    $causes_constat       = isset($_POST['causes_constat'])         ? $_POST['causes_constat']         : $existingPlan['causes_constat'];
    $actions_correctives  = !empty($_POST['actions_correctives'])   ? $_POST['actions_correctives']   : $existingPlan['actions_correctives'];
    $collaborateurs       = isset($_POST['collaborateurs'])          ? $_POST['collaborateurs']          : $existingPlan['collaborateurs'];
    $date_fin_prevue      = isset($_POST['date_fin_prevue'])        ? $_POST['date_fin_prevue']        : $existingPlan['date_fin_prevue'];
    $date_report_1        = isset($_POST['date_report_1'])          ? $_POST['date_report_1']          : $existingPlan['date_report_1'];
    $date_report_2        = isset($_POST['date_report_2'])          ? $_POST['date_report_2']          : $existingPlan['date_report_2'];
    $ref_preuve_dispo_server      = isset($_POST['ref_preuve_dispo_server'])      ? $_POST['ref_preuve_dispo_server']      : $existingPlan['ref_preuve_dispo_server'];
    $ref_preuves_mise_en_oeuvre   = isset($_POST['ref_preuves_mise_en_oeuvre'])   ? $_POST['ref_preuves_mise_en_oeuvre']   : $existingPlan['ref_preuves_mise_en_oeuvre'];
    $numat                = !empty($_POST['numat'])  ? $_POST['numat']  : $existingPlan['numat'];
    $datesaizi            = !empty($_POST['datesaizi']) ? $_POST['datesaizi'] : date('d-m-Y H:i:s');
    $action_efficace      = isset($_POST['action_efficace'])         ? $_POST['action_efficace']         : $existingPlan['action_efficace'];
    $nouveaux_risques_opportunites = isset($_POST['nouveaux_risques_opportunites']) ? $_POST['nouveaux_risques_opportunites'] : $existingPlan['nouveaux_risques_opportunites'];
    $commentaire          = isset($_POST['commentaire'])             ? $_POST['commentaire']             : $existingPlan['commentaire'];
    $idresponsable        = !empty($_POST['idresponsable'])          ? $_POST['idresponsable']           : $existingPlan['idresponsable'];
    $nouvo_risque         = isset($_POST['nouvo_risque'])            ? $_POST['nouvo_risque']            : $existingPlan['nouvo_risque'];
    $critere_verification = isset($_POST['critere_verification'])    ? $_POST['critere_verification']    : $existingPlan['critere_verification'];

    // Date mise en œuvre : admin seulement peut modifier
    $date_mise_en_oeuvre = $isAdmin
        ? (isset($_POST['date_mise_en_oeuvre']) ? $_POST['date_mise_en_oeuvre'] : $existingPlan['date_mise_en_oeuvre'])
        : $existingPlan['date_mise_en_oeuvre'];

    // Date vérification efficacité : admin seulement
    $date_verification_efficacite = $isAdmin
        ? (isset($_POST['date_verification_efficacite']) ? $_POST['date_verification_efficacite'] : $existingPlan['date_verification_efficacite'])
        : $existingPlan['date_verification_efficacite'];

    // ── Statut automatique ─────────────────────────────────────────────────
    $statut = $existingPlan['statut'];

    $date_verification_changee = (
        !empty($date_verification_efficacite) &&
        $date_verification_efficacite !== '0000-00-00' &&
        $date_verification_efficacite !== $existingPlan['date_verification_efficacite']
    );
    $date_mise_en_oeuvre_changee = (
        !empty($date_mise_en_oeuvre) &&
        $date_mise_en_oeuvre !== '0000-00-00' &&
        $date_mise_en_oeuvre !== $existingPlan['date_mise_en_oeuvre']
    );

    if ($date_verification_changee) {
        $statut = 'Clôturé';
    } elseif ($date_mise_en_oeuvre_changee) {
        $statut = 'Terminé';
    } elseif (!empty($_POST['statut'])) {
        $statut = $_POST['statut'];
    }

    // ── Champs réservés Admin ──────────────────────────────────────────────
    if ($isAdmin) {
        $acceptation_pac          = isset($_POST['acceptation_pac'])          ? $_POST['acceptation_pac']          : $existingPlan['acceptation_pac'];
        $comater_acceptation_pac  = isset($_POST['comater_acceptation_pac'])  ? $_POST['comater_acceptation_pac']  : $existingPlan['comater_acceptation_pac'];
        $acceptation_datereport1  = isset($_POST['acceptation_datereport1'])  ? $_POST['acceptation_datereport1']  : $existingPlan['acceptation_datereport1'];
        $acceptation_datereport2  = isset($_POST['acceptation_datereport2'])  ? $_POST['acceptation_datereport2']  : $existingPlan['acceptation_datereport2'];
    } else {
        $acceptation_pac          = $existingPlan['acceptation_pac'];
        $comater_acceptation_pac  = $existingPlan['comater_acceptation_pac'];
        $acceptation_datereport1  = $existingPlan['acceptation_datereport1'];
        $acceptation_datereport2  = $existingPlan['acceptation_datereport2'];
    }

    // ── SQL UPDATE ─────────────────────────────────────────────────────────
    $sql = "UPDATE plan_amelioration_continu_smq SET
                description_constat           = :description_constat,
                nature_constat                = :nature_constat,
                idorigine_source              = :idorigine_source,
                impact_constat                = :impact_constat,
                correction                    = :correction,
                delai_correction              = :delai_correction,
                causes_constat                = :causes_constat,
                actions_correctives           = :actions_correctives,
                idprocessus                   = :idprocessus,
                codeserv_direct               = :codeserv_direct,
                collaborateurs                = :collaborateurs,
                date_fin_prevue               = :date_fin_prevue,
                date_report_1                 = :date_report_1,
                date_report_2                 = :date_report_2,
                ref_preuves_mise_en_oeuvre    = :ref_preuves_mise_en_oeuvre,
                ref_preuve_dispo_server       = :ref_preuve_dispo_server,
                date_mise_en_oeuvre           = :date_mise_en_oeuvre,
                date_verification_efficacite  = :date_verification_efficacite,
                action_efficace               = :action_efficace,
                nouveaux_risques_opportunites = :nouveaux_risques_opportunites,
                statut                        = :statut,
                commentaire                   = :commentaire,
                idresponsable                 = :idresponsable,
                nouvo_risque                  = :nouvo_risque,
                critere_verification          = :critere_verification,
                numat                         = :numat,
                datesaizi                     = :datesaizi";

    if ($isAdmin) {
        $sql .= ",
                acceptation_pac          = :acceptation_pac,
                comater_acceptation_pac  = :comater_acceptation_pac,
                acceptation_datereport1  = :acceptation_datereport1,
                acceptation_datereport2  = :acceptation_datereport2";
    }

    $sql .= " WHERE idpac = :idpac";

    $stmt_upd = $pdo->prepare($sql);

    // Bind explicite (évite HY093 sur les NULL)
    $stmt_upd->bindValue(':description_constat',           $description_constat,           PDO::PARAM_STR);
    $stmt_upd->bindValue(':nature_constat',                $nature_constat,                 PDO::PARAM_STR);
    $stmt_upd->bindValue(':idorigine_source',              $idorigine_source,               PDO::PARAM_STR);
    $stmt_upd->bindValue(':impact_constat',                $impact_constat,                 PDO::PARAM_STR);
    $stmt_upd->bindValue(':correction',                    $correction,                     PDO::PARAM_STR);
    $stmt_upd->bindValue(':delai_correction',              $delai_correction,               PDO::PARAM_STR);
    $stmt_upd->bindValue(':causes_constat',                $causes_constat,                 PDO::PARAM_STR);
    $stmt_upd->bindValue(':actions_correctives',           $actions_correctives,            PDO::PARAM_STR);
    // ── Exclusion mutuelle Processus / Service ──
    $stmt_upd->bindValue(':idprocessus',     $idprocessus,     $idprocessus     !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
    $stmt_upd->bindValue(':codeserv_direct', $codeserv_direct, $codeserv_direct !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
    // ───────────────────────────────────────────
    $stmt_upd->bindValue(':collaborateurs',                $collaborateurs,                 PDO::PARAM_STR);
    $stmt_upd->bindValue(':date_fin_prevue',               $date_fin_prevue,                PDO::PARAM_STR);
    $stmt_upd->bindValue(':date_report_1',                 $date_report_1,                  PDO::PARAM_STR);
    $stmt_upd->bindValue(':date_report_2',                 $date_report_2,                  PDO::PARAM_STR);
    $stmt_upd->bindValue(':ref_preuves_mise_en_oeuvre',    $ref_preuves_mise_en_oeuvre,     PDO::PARAM_STR);
    $stmt_upd->bindValue(':ref_preuve_dispo_server',       $ref_preuve_dispo_server,        PDO::PARAM_STR);
    $stmt_upd->bindValue(':date_mise_en_oeuvre',           $date_mise_en_oeuvre,            PDO::PARAM_STR);
    $stmt_upd->bindValue(':date_verification_efficacite',  $date_verification_efficacite,   PDO::PARAM_STR);
    $stmt_upd->bindValue(':action_efficace',               $action_efficace,                PDO::PARAM_STR);
    $stmt_upd->bindValue(':nouveaux_risques_opportunites', $nouveaux_risques_opportunites,  PDO::PARAM_STR);
    $stmt_upd->bindValue(':statut',                        $statut,                          PDO::PARAM_STR);
    $stmt_upd->bindValue(':commentaire',                   $commentaire,                    PDO::PARAM_STR);
    $stmt_upd->bindValue(':idresponsable',                 $idresponsable,                  PDO::PARAM_STR);
    $stmt_upd->bindValue(':nouvo_risque',                  $nouvo_risque,                   PDO::PARAM_STR);
    $stmt_upd->bindValue(':critere_verification',          $critere_verification,           PDO::PARAM_STR);
    $stmt_upd->bindValue(':numat',                         $numat,                          PDO::PARAM_STR);
    $stmt_upd->bindValue(':datesaizi',                     $datesaizi,                      PDO::PARAM_STR);
    $stmt_upd->bindValue(':idpac',                         $idpac,                          PDO::PARAM_INT);

    if ($isAdmin) {
        $stmt_upd->bindValue(':acceptation_pac',         $acceptation_pac,         PDO::PARAM_STR);
        $stmt_upd->bindValue(':comater_acceptation_pac', $comater_acceptation_pac, PDO::PARAM_STR);
        $stmt_upd->bindValue(':acceptation_datereport1', $acceptation_datereport1, PDO::PARAM_STR);
        $stmt_upd->bindValue(':acceptation_datereport2', $acceptation_datereport2, PDO::PARAM_STR);
    }

    $stmt_upd->execute();

    header("Location: plan_amelioration_smq.php?message=" . urlencode("✅ Plan d'amélioration modifié avec succès !") . "&type=success");
    exit;

} catch (PDOException $e) {
    header("Location: plan_amelioration_smq.php?message=" . urlencode("❌ Erreur BDD : " . $e->getMessage()) . "&type=error");
    exit;
} catch (Exception $e) {
    header("Location: plan_amelioration_smq.php?message=" . urlencode("❌ Erreur : " . $e->getMessage()) . "&type=error");
    exit;
}
?>