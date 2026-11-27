<?php
/**
 * saveajax_ro.php
 * -----------------------------------------------------------------------------
 * Creation / mise a jour d'un risque (module RO).
 * Securite : session, habilitation processus/service, CSRF, PDO prepare,
 * validation serveur de tous les champs, calculs de cotation cote serveur.
 * Repond en JSON uniquement.
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('ro_commun.php');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ro_json(['success' => false, 'message' => 'Methode non autorisee.']);
    }
    if (!acc_csrf_check()) {
        ro_json(['success' => false, 'message' => 'Jeton de securite invalide. Rechargez la page.']);
    }

    $codeservUser = $_SESSION['codeserv'] ?? '';
    $numatUser    = $_SESSION['numat'] ?? null;

    // La colonne de suivi du dernier modificateur existe-t-elle ?
    $hasNumatMaj = false;
    try { $pdo->query("SELECT numat_maj FROM risque_opportunite_smq LIMIT 0"); $hasNumatMaj = true; }
    catch (Throwable $e) { $hasNumatMaj = false; }

    // ---- Rattachement : processus OU service -------------------------------
    $mode        = ($_POST['mode_rattachement'] ?? 'processus') === 'service' ? 'service' : 'processus';
    $idprocessus = null;
    $codeserv_direct = null;

    if ($mode === 'processus') {
        $idprocessus = acc_valid_id($_POST['idprocessus'] ?? '');
        if ($idprocessus === false) {
            ro_json(['success' => false, 'etape' => 1, 'message' => 'Processus : selection obligatoire.']);
        }
    } else {
        $cs = $_POST['codeserv_direct'] ?? '';
        if ($cs === '' || !ctype_digit((string)$cs)) {
            ro_json(['success' => false, 'etape' => 1, 'message' => 'Service : selection obligatoire.']);
        }
        $codeserv_direct = (int)$cs;
    }

    if (!ro_peut_gerer($idprocessus, $codeserv_direct, $codeservUser)) {
        ro_json(['success' => false, 'message' => "Vous n'etes pas habilite sur ce processus/service."]);
    }

    // ---- Champs texte (etapes 1 et 2) --------------------------------------
    $champsTexte = [
        'activite_tache'     => 'Activite / Tache',
        'resultats_attendus' => 'Resultats attendus / Objectif',
        'description_risque' => 'Description du risque',
        'cause_origine'      => "Cause / Evenement a l'origine",
        'effet_consequence'  => 'Effet / Consequences',
    ];
    $val = [];
    foreach ($champsTexte as $k => $label) {
        $v = trim((string)($_POST[$k] ?? ''));
        if ($v === '') {
            $etape = in_array($k, ['activite_tache', 'resultats_attendus'], true) ? 1 : 2;
            ro_json(['success' => false, 'etape' => $etape, 'message' => $label . ' : champ obligatoire.']);
        }
        if (mb_strlen($v) > 5000) $v = mb_substr($v, 0, 5000);
        $val[$k] = $v;
    }

    // ---- Evaluation (etape 3) : calculs serveur ----------------------------
    $proba    = ro_entier_1_4($_POST['probabilite'] ?? '');
    $gravite  = ro_entier_1_4($_POST['gravite'] ?? '');
    $maitrise = ro_entier_1_4($_POST['niveau_maitrise'] ?? '');
    $mesures  = trim((string)($_POST['mesures_existantes'] ?? ''));

    if ($proba === null)   ro_json(['success' => false, 'etape' => 3, 'message' => 'Probabilite : valeur de 1 a 4 obligatoire.']);
    if ($gravite === null) ro_json(['success' => false, 'etape' => 3, 'message' => 'Gravite : valeur de 1 a 4 obligatoire.']);
    if ($mesures === '')   ro_json(['success' => false, 'etape' => 3, 'message' => 'Mesures existantes : champ obligatoire.']);
    if ($maitrise === null) ro_json(['success' => false, 'etape' => 3, 'message' => 'Niveau de maitrise : valeur de 1 a 4 obligatoire.']);
    if (mb_strlen($mesures) > 5000) $mesures = mb_substr($mesures, 0, 5000);

    $critInit   = ro_criticite_initiale($proba, $gravite);
    $critResid  = ro_criticite_residuelle($critInit, $maitrise);
    $exposition = ro_niveau_exposition($critResid);

    // ---- Traitement (etape 4) ----------------------------------------------
    $mode_degrade = null;
    $ref_degrade  = null;
    if ($exposition === 'INACCEPTABLE') {
        $md = strtoupper(trim((string)($_POST['mode_degrade'] ?? '')));
        if ($md !== 'OUI' && $md !== 'NON') {
            ro_json(['success' => false, 'etape' => 4, 'message' => 'Mode degrade : choisir OUI ou NON (exposition INACCEPTABLE).']);
        }
        $mode_degrade = $md;
        if ($md === 'OUI') {
            $ref_degrade = trim((string)($_POST['reference_mode_degrade'] ?? ''));
            if ($ref_degrade === '') {
                ro_json(['success' => false, 'etape' => 4, 'message' => 'Reference / disposition du mode degrade : champ obligatoire.']);
            }
            if (mb_strlen($ref_degrade) > 5000) $ref_degrade = mb_substr($ref_degrade, 0, 5000);
        }
    }

    // ---- Actions multiples (action + responsable + echeance) ---------------
    $actionsRaw = $_POST['actions'] ?? [];
    if (!is_array($actionsRaw)) $actionsRaw = [];
    $actions = [];
    foreach ($actionsRaw as $a) {
        if (!is_array($a)) continue;
        $act = trim((string)($a['action_mettre_oeuvre'] ?? ''));
        $idr = $a['idresponsable'] ?? '';
        $ech = trim((string)($a['echeance'] ?? ''));
        $idActionExist = acc_valid_id($a['idro_action'] ?? '');
        // Ligne entierement vide : ignoree
        if ($act === '' && $idr === '' && $ech === '') continue;
        if ($act === '') ro_json(['success' => false, 'etape' => 4, 'message' => "Action a mettre en oeuvre : champ obligatoire sur chaque ligne."]);
        $idrOk = acc_valid_id($idr);
        if ($idrOk === false) ro_json(['success' => false, 'etape' => 4, 'message' => 'Responsable : selection obligatoire sur chaque ligne.']);
        if ($ech === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ech)) {
            ro_json(['success' => false, 'etape' => 4, 'message' => 'Echeance : date obligatoire (AAAA-MM-JJ) sur chaque ligne.']);
        }
        if (mb_strlen($act) > 5000) $act = mb_substr($act, 0, 5000);
        $actions[] = [
            'idro_action' => $idActionExist,
            'action'      => $act,
            'idresponsable' => $idrOk,
            'echeance'    => $ech,
        ];
    }

    // Methodologie : un risque non « acceptable » exige au moins une action.
    if ($exposition !== 'ACCEPTABLE' && count($actions) === 0) {
        ro_json(['success' => false, 'etape' => 4, 'message' => "Au moins une action est requise (exposition " . $exposition . ")."]);
    }

    $idro = acc_valid_id($_POST['idro'] ?? '');
    $now  = date('Y-m-d H:i:s');

    $pdo->beginTransaction();

    if ($idro === false) {
        // -------------------- CREATION --------------------
        $colMaj = $hasNumatMaj ? ', numat_maj' : '';
        $valMaj = $hasNumatMaj ? ', :numat_maj' : '';
        $sql = "INSERT INTO risque_opportunite_smq
                (type_ro, idprocessus, codeserv_direct, activite_tache, resultats_attendus,
                 description_risque, cause_origine, effet_consequence,
                 probabilite, gravite, criticite_initiale, mesures_existantes,
                 niveau_maitrise, criticite_residuelle, niveau_exposition,
                 mode_degrade, reference_mode_degrade, numat, datesaizi, date_maj{$colMaj})
                VALUES
                ('Risque', :idprocessus, :codeserv_direct, :activite_tache, :resultats_attendus,
                 :description_risque, :cause_origine, :effet_consequence,
                 :probabilite, :gravite, :criticite_initiale, :mesures_existantes,
                 :niveau_maitrise, :criticite_residuelle, :niveau_exposition,
                 :mode_degrade, :reference_mode_degrade, :numat, :datesaizi, :date_maj{$valMaj})";
        $st = $pdo->prepare($sql);
        $paramsC = [
            ':idprocessus' => $idprocessus ?: null,
            ':codeserv_direct' => $codeserv_direct,
            ':activite_tache' => $val['activite_tache'],
            ':resultats_attendus' => $val['resultats_attendus'],
            ':description_risque' => $val['description_risque'],
            ':cause_origine' => $val['cause_origine'],
            ':effet_consequence' => $val['effet_consequence'],
            ':probabilite' => $proba,
            ':gravite' => $gravite,
            ':criticite_initiale' => $critInit,
            ':mesures_existantes' => $mesures,
            ':niveau_maitrise' => $maitrise,
            ':criticite_residuelle' => $critResid,
            ':niveau_exposition' => $exposition,
            ':mode_degrade' => $mode_degrade,
            ':reference_mode_degrade' => $ref_degrade,
            ':numat' => $numatUser,
            ':datesaizi' => $now,
            ':date_maj' => $now,
        ];
        if ($hasNumatMaj) $paramsC[':numat_maj'] = $numatUser;
        $st->execute($paramsC);
        $idro = (int)$pdo->lastInsertId();

        $sa = $pdo->prepare("INSERT INTO ro_action_smq
                (idro, action_mettre_oeuvre, idresponsable, echeance, statut_validation)
                VALUES (:idro, :action, :idresponsable, :echeance, 'En attente')");
        foreach ($actions as $a) {
            $sa->execute([
                ':idro' => $idro,
                ':action' => $a['action'],
                ':idresponsable' => $a['idresponsable'],
                ':echeance' => $a['echeance'],
            ]);
        }

        $pdo->commit();
        ro_json(['success' => true, 'message' => 'Risque enregistre. Les actions sont en attente de validation par la cellule qualite.', 'idro' => $idro]);

    } else {
        // -------------------- MODIFICATION --------------------
        // Verifier que le RO existe et que l'utilisateur est habilite dessus.
        $chk = $pdo->prepare("SELECT idprocessus, codeserv_direct FROM risque_opportunite_smq WHERE idro = ?");
        $chk->execute([$idro]);
        $ro = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$ro) { $pdo->rollBack(); ro_json(['success' => false, 'message' => 'Risque introuvable.']); }
        if (!ro_peut_gerer($ro['idprocessus'], $ro['codeserv_direct'], $codeservUser)) {
            $pdo->rollBack();
            ro_json(['success' => false, 'message' => "Vous n'etes pas habilite sur ce risque."]);
        }

        $sql = "UPDATE risque_opportunite_smq SET
                    idprocessus = :idprocessus, codeserv_direct = :codeserv_direct,
                    activite_tache = :activite_tache, resultats_attendus = :resultats_attendus,
                    description_risque = :description_risque, cause_origine = :cause_origine,
                    effet_consequence = :effet_consequence, probabilite = :probabilite,
                    gravite = :gravite, criticite_initiale = :criticite_initiale,
                    mesures_existantes = :mesures_existantes, niveau_maitrise = :niveau_maitrise,
                    criticite_residuelle = :criticite_residuelle, niveau_exposition = :niveau_exposition,
                    mode_degrade = :mode_degrade, reference_mode_degrade = :reference_mode_degrade,
                    date_maj = :date_maj" . ($hasNumatMaj ? ", numat_maj = :numat_maj" : "") . "
                WHERE idro = :idro";
        $st = $pdo->prepare($sql);
        $paramsU = [
            ':idprocessus' => $idprocessus ?: null,
            ':codeserv_direct' => $codeserv_direct,
            ':activite_tache' => $val['activite_tache'],
            ':resultats_attendus' => $val['resultats_attendus'],
            ':description_risque' => $val['description_risque'],
            ':cause_origine' => $val['cause_origine'],
            ':effet_consequence' => $val['effet_consequence'],
            ':probabilite' => $proba,
            ':gravite' => $gravite,
            ':criticite_initiale' => $critInit,
            ':mesures_existantes' => $mesures,
            ':niveau_maitrise' => $maitrise,
            ':criticite_residuelle' => $critResid,
            ':niveau_exposition' => $exposition,
            ':mode_degrade' => $mode_degrade,
            ':reference_mode_degrade' => $ref_degrade,
            ':date_maj' => $now,
            ':idro' => $idro,
        ];
        if ($hasNumatMaj) $paramsU[':numat_maj'] = $numatUser;
        $st->execute($paramsU);

        // Actions deja presentes en base pour ce RO.
        $ex = $pdo->prepare("SELECT idro_action, statut_validation FROM ro_action_smq WHERE idro = ?");
        $ex->execute([$idro]);
        $existantes = [];
        foreach ($ex->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $existantes[(int)$r['idro_action']] = $r['statut_validation'];
        }

        $gardes = []; // idro_action conserves
        $upd = $pdo->prepare("UPDATE ro_action_smq
                    SET action_mettre_oeuvre = :action, idresponsable = :idresponsable, echeance = :echeance
                    WHERE idro_action = :ida AND idro = :idro AND statut_validation = 'En attente'");
        $ins = $pdo->prepare("INSERT INTO ro_action_smq
                    (idro, action_mettre_oeuvre, idresponsable, echeance, statut_validation)
                    VALUES (:idro, :action, :idresponsable, :echeance, 'En attente')");

        foreach ($actions as $a) {
            if ($a['idro_action'] !== false && isset($existantes[$a['idro_action']])) {
                $gardes[] = $a['idro_action'];
                // On ne modifie que les actions encore en attente (les validees sont figees).
                if ($existantes[$a['idro_action']] === 'En attente') {
                    $upd->execute([
                        ':action' => $a['action'],
                        ':idresponsable' => $a['idresponsable'],
                        ':echeance' => $a['echeance'],
                        ':ida' => $a['idro_action'],
                        ':idro' => $idro,
                    ]);
                }
            } else {
                $ins->execute([
                    ':idro' => $idro,
                    ':action' => $a['action'],
                    ':idresponsable' => $a['idresponsable'],
                    ':echeance' => $a['echeance'],
                ]);
            }
        }

        // Supprimer les actions retirees par l'utilisateur, seulement si encore en attente.
        $del = $pdo->prepare("DELETE FROM ro_action_smq WHERE idro_action = ? AND idro = ? AND statut_validation = 'En attente'");
        foreach ($existantes as $ida => $statut) {
            if ($statut === 'En attente' && !in_array($ida, $gardes, true)) {
                $del->execute([$ida, $idro]);
            }
        }

        $pdo->commit();
        ro_json(['success' => true, 'message' => 'Risque mis a jour.', 'idro' => $idro]);
    }

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('saveajax_ro: ' . $e->getMessage());
    ro_json(['success' => false, 'message' => "Erreur serveur lors de l'enregistrement."]);
}