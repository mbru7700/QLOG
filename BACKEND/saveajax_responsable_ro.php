<?php
/**
 * saveajax_responsable_ro.php
 * -----------------------------------------------------------------------------
 * Ajout rapide d'un responsable (fenetre modale « + ») depuis le module RO.
 * Insere dans responsable_action_smq en verifiant les doublons (insensible a la
 * casse et aux espaces). CSRF + PDO prepare.
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('ro_commun.php');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') ro_json(['success' => false, 'message' => 'Methode non autorisee.']);
    if (!acc_csrf_check()) ro_json(['success' => false, 'message' => 'Jeton de securite invalide.']);

    $responsable = trim((string)($_POST['responsable'] ?? ''));
    if ($responsable === '')            ro_json(['success' => false, 'message' => 'Le nom du responsable est obligatoire.']);
    if (mb_strlen($responsable) > 150)  ro_json(['success' => false, 'message' => 'Nom trop long (150 caracteres maximum).']);

    // Controle de doublon (TRIM + casse ignoree)
    $dup = $pdo->prepare("SELECT idresponsable, responsable FROM responsable_action_smq
                          WHERE LOWER(TRIM(responsable)) = LOWER(TRIM(?)) LIMIT 1");
    $dup->execute([$responsable]);
    $exist = $dup->fetch(PDO::FETCH_ASSOC);
    if ($exist) {
        ro_json([
            'success' => true, 'deja' => true,
            'idresponsable' => (int)$exist['idresponsable'],
            'responsable' => $exist['responsable'],
            'message' => 'Ce responsable existe deja ; il a ete selectionne.',
        ]);
    }

    $numatUser = $_SESSION['numat'] ?? null;
    $ins = $pdo->prepare("INSERT INTO responsable_action_smq (numat, datesaizi, responsable)
                          VALUES (:numat, :datesaizi, :responsable)");
    $ins->execute([
        ':numat' => $numatUser,
        ':datesaizi' => date('Y-m-d H:i:s'),
        ':responsable' => $responsable,
    ]);
    $id = (int)$pdo->lastInsertId();

    ro_json(['success' => true, 'idresponsable' => $id, 'responsable' => $responsable, 'message' => 'Responsable ajoute.']);

} catch (Throwable $e) {
    error_log('saveajax_responsable_ro: ' . $e->getMessage());
    ro_json(['success' => false, 'message' => 'Erreur serveur.']);
}