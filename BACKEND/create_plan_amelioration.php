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

function renderAlert($title, $text, $icon, $btnColor = '#03224c') {
    $safeText = str_replace(['"', "'", "\n", "\r"], ['&quot;', '&#039;', ' ', ' '], $text);
    echo "<!DOCTYPE html><html><head><title>...</title>
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    </head><body>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            title: '" . addslashes($title) . "',
            text: '" . addslashes($safeText) . "',
            icon: '" . $icon . "',
            confirmButtonText: \"D'ACCORD\",
            confirmButtonColor: '" . $btnColor . "'
        }).then(() => { window.location.href = 'plan_amelioration_smq.php'; });
    });
    </script></body></html>";
    exit;
}

// Données communes
$description_constat = trim($_POST['description_constat'] ?? '');
$nature_constat      = trim($_POST['nature_constat']      ?? '');
$idorigine_source    = trim($_POST['idorigine_source']    ?? '');
$numat               = trim($_POST['numat']               ?? '');
$datesaizi           = trim($_POST['datesaizi']           ?? date('d-m-Y H:i:s'));

// Mode : Processus OU Service
$idprocessus_raw     = trim($_POST['idprocessus']     ?? '');
$codeserv_direct_raw = trim($_POST['codeserv_direct'] ?? '');

$idprocessus     = ($idprocessus_raw     !== '' && $idprocessus_raw     !== '0') ? (int)$idprocessus_raw     : 0;
$codeserv_direct = ($codeserv_direct_raw !== '' && $codeserv_direct_raw !== '0') ? (int)$codeserv_direct_raw : 0;

// Validations
if (empty($description_constat)) {
    renderAlert('Erreur !', 'La description du constat est obligatoire.', 'error', '#dc3545');
}
if (empty($nature_constat)) {
    renderAlert('Erreur !', 'La nature du constat est obligatoire.', 'error', '#dc3545');
}
if (empty($idorigine_source)) {
    renderAlert('Erreur !', "L'origine / source est obligatoire.", 'error', '#dc3545');
}
if ($idprocessus === 0 && $codeserv_direct === 0) {
    renderAlert('Erreur !', 'Veuillez sélectionner un Processus OU un Service.', 'error', '#dc3545');
}

// SQL identique pour Admin et PowerUser (même structure de table)
$sql = "INSERT INTO plan_amelioration_continu_smq (
            description_constat,
            nature_constat,
            idorigine_source,
            impact_constat,
            correction,
            delai_correction,
            causes_constat,
            actions_correctives,
            idprocessus,
            codeserv_direct,
            collaborateurs,
            date_fin_prevue,
            date_report_1,
            date_report_2,
            acceptation_pac,
            ref_preuves_mise_en_oeuvre,
            date_mise_en_oeuvre,
            date_verification_efficacite,
            action_efficace,
            nouveaux_risques_opportunites,
            statut,
            commentaire,
            numat,
            datesaizi,
            idresponsable,
            nouvo_risque,
            critere_verification,
            comater_acceptation_pac,
            ref_preuve_dispo_server,
            acceptation_datereport1,
            acceptation_datereport2
        ) VALUES (
            :description_constat,
            :nature_constat,
            :idorigine_source,
            :impact_constat,
            :correction,
            :delai_correction,
            :causes_constat,
            :actions_correctives,
            :idprocessus,
            :codeserv_direct,
            :collaborateurs,
            :date_fin_prevue,
            :date_report_1,
            :date_report_2,
            :acceptation_pac,
            :ref_preuves_mise_en_oeuvre,
            :date_mise_en_oeuvre,
            :date_verification_efficacite,
            :action_efficace,
            :nouveaux_risques_opportunites,
            :statut,
            :commentaire,
            :numat,
            :datesaizi,
            :idresponsable,
            :nouvo_risque,
            :critere_verification,
            :comater_acceptation_pac,
            :ref_preuve_dispo_server,
            :acceptation_datereport1,
            :acceptation_datereport2
        )";

// Fonction de binding communes (champs identiques dans les deux modes)
function bindCommuns($stmt, $description, $nature, $origine, $numat, $datesaizi, $idprocessus, $codeserv_direct) {
    $stmt->bindValue(':description_constat',           $description, PDO::PARAM_STR);
    $stmt->bindValue(':nature_constat',                $nature,      PDO::PARAM_STR);
    $stmt->bindValue(':idorigine_source',              $origine,     PDO::PARAM_STR);
    $stmt->bindValue(':impact_constat',                '',           PDO::PARAM_STR);
    $stmt->bindValue(':correction',                    '',           PDO::PARAM_STR);
    $stmt->bindValue(':delai_correction',              '',           PDO::PARAM_STR);
    $stmt->bindValue(':causes_constat',                '',           PDO::PARAM_STR);
    $stmt->bindValue(':date_report_1',                 '',           PDO::PARAM_STR);
    $stmt->bindValue(':date_report_2',                 '',           PDO::PARAM_STR);
    $stmt->bindValue(':acceptation_pac',               '',           PDO::PARAM_STR);
    $stmt->bindValue(':ref_preuves_mise_en_oeuvre',    '',           PDO::PARAM_STR);
    $stmt->bindValue(':date_mise_en_oeuvre',           '',           PDO::PARAM_STR);
    $stmt->bindValue(':date_verification_efficacite',  '',           PDO::PARAM_STR);
    $stmt->bindValue(':action_efficace',               '',           PDO::PARAM_STR);
    $stmt->bindValue(':nouveaux_risques_opportunites', '',           PDO::PARAM_STR);
    $stmt->bindValue(':statut',                        'Ouvert',     PDO::PARAM_STR);
    $stmt->bindValue(':commentaire',                   '',           PDO::PARAM_STR);
    $stmt->bindValue(':numat',                         $numat,       PDO::PARAM_STR);
    $stmt->bindValue(':datesaizi',                     $datesaizi,   PDO::PARAM_STR);
    $stmt->bindValue(':nouvo_risque',                  '',           PDO::PARAM_STR);
    $stmt->bindValue(':critere_verification',          '',           PDO::PARAM_STR);
    $stmt->bindValue(':comater_acceptation_pac',       '',           PDO::PARAM_STR);
    $stmt->bindValue(':ref_preuve_dispo_server',       '',           PDO::PARAM_STR);
    $stmt->bindValue(':acceptation_datereport1',       '',           PDO::PARAM_STR);
    $stmt->bindValue(':acceptation_datereport2',       '',           PDO::PARAM_STR);
    // Processus OU Service (int nullable)
    if ($idprocessus > 0) {
        $stmt->bindValue(':idprocessus',     $idprocessus,     PDO::PARAM_INT);
        $stmt->bindValue(':codeserv_direct', null,             PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':idprocessus',     null,             PDO::PARAM_NULL);
        $stmt->bindValue(':codeserv_direct', $codeserv_direct, PDO::PARAM_INT);
    }
}

try {

    $stmt = $pdo->prepare($sql);

    // ════════════════════════════════════════════════════
    // ADMIN / CONSULTANT — insertion unique, pas d'actions
    // ════════════════════════════════════════════════════
    if ($isAdmin) {

        bindCommuns($stmt, $description_constat, $nature_constat,
                    $idorigine_source, $numat, $datesaizi,
                    $idprocessus, $codeserv_direct);

        // Champs spécifiques admin (vides)
        $stmt->bindValue(':actions_correctives', '',   PDO::PARAM_STR);
        $stmt->bindValue(':collaborateurs',      '',   PDO::PARAM_STR);
        $stmt->bindValue(':date_fin_prevue',     '',   PDO::PARAM_STR);
        $stmt->bindValue(':idresponsable',       '',   PDO::PARAM_STR);

        $stmt->execute();

        renderAlert('Succès !', "Plan d'amélioration enregistré avec succès !", 'success');

    // ════════════════════════════════════════════════════
    // POWERUSER — insertions multiples (lignes d'actions)
    // ════════════════════════════════════════════════════
    } else {

        $actions_correctives   = $_POST['actions_correctives'] ?? [];
        $idresponsables        = $_POST['idresponsable']       ?? [];
        $collaborateurs_array  = $_POST['collaborateurs']      ?? [];
        $date_fin_prevue_array = $_POST['date_fin_prevue']     ?? [];

        if (empty($actions_correctives)) {
            renderAlert('Erreur !', 'Au moins une action corrective est requise.', 'error', '#dc3545');
        }

        $insertionCount = 0;

        for ($i = 0; $i < count($actions_correctives); $i++) {
            $action        = trim($actions_correctives[$i]   ?? '');
            $idresponsable = trim($idresponsables[$i]         ?? '');
            $collaborateurs = $collaborateurs_array[$i]       ?? '';
            $date_fin      = trim($date_fin_prevue_array[$i]  ?? '');

            if (empty($action) || empty($idresponsable) || empty($date_fin)) {
                continue;
            }

            if (is_array($collaborateurs)) {
                $collaborateurs = implode(', ', array_filter($collaborateurs));
            }

            bindCommuns($stmt, $description_constat, $nature_constat,
                        $idorigine_source, $numat, $datesaizi,
                        $idprocessus, $codeserv_direct);

            // Champs spécifiques à cette ligne d'action
            $stmt->bindValue(':actions_correctives', $action,        PDO::PARAM_STR);
            $stmt->bindValue(':collaborateurs',      (string)$collaborateurs, PDO::PARAM_STR);
            $stmt->bindValue(':date_fin_prevue',     $date_fin,      PDO::PARAM_STR);
            $stmt->bindValue(':idresponsable',       $idresponsable, PDO::PARAM_STR);

            $stmt->execute();
            $insertionCount++;
        }

        if ($insertionCount === 0) {
            renderAlert('Erreur !',
                'Aucune action corrective valide (action + responsable + date obligatoires).',
                'error', '#dc3545');
        }

        renderAlert('Succès !',
            $insertionCount . " plan(s) d'amélioration enregistré(s) avec succès !",
            'success');
    }

} catch (PDOException $e) {
    renderAlert('Erreur BDD !',
        'Erreur lors de l\'enregistrement : ' . $e->getMessage(),
        'error', '#dc3545');
} catch (Exception $e) {
    renderAlert('Erreur !', $e->getMessage(), 'error', '#dc3545');
}
?>