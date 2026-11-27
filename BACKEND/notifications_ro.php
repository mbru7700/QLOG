<?php
/**
 * notifications_ro.php
 * -----------------------------------------------------------------------------
 * Notifications internes du module RO pour l'utilisateur connecte.
 *   action=list  (GET)  : liste des notifications (non lues en premier)
 *   action=read  (POST) : marque une notification (ou toutes) comme lue(s)
 * CSRF requis pour l'action « read ». PDO prepare.
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('ro_commun.php');

try {
    $numat = $_SESSION['numat'] ?? null;
    if ($numat === null || $numat === '') ro_json(['success' => false, 'message' => 'Session invalide.']);

    $action = $_GET['action'] ?? ($_POST['action'] ?? 'list');

    if ($action === 'read') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') ro_json(['success' => false, 'message' => 'Methode non autorisee.']);
        if (!acc_csrf_check()) ro_json(['success' => false, 'message' => 'Jeton de securite invalide.']);

        $idnotif = $_POST['idnotif'] ?? '';
        if ($idnotif === 'all') {
            $pdo->prepare("UPDATE notification_ro_smq SET lu = 1 WHERE numat_destinataire = ?")
                ->execute([(int)$numat]);
        } else {
            $id = acc_valid_id($idnotif);
            if ($id === false) ro_json(['success' => false, 'message' => 'Identifiant invalide.']);
            $pdo->prepare("UPDATE notification_ro_smq SET lu = 1 WHERE idnotif = ? AND numat_destinataire = ?")
                ->execute([$id, (int)$numat]);
        }
        ro_json(['success' => true]);
    }

    // action=list : uniquement les notifications non lues (elles disparaissent
    // au fur et a mesure qu'elles sont marquees comme lues).
    $st = $pdo->prepare(
        "SELECT idnotif, idro, idro_action, type_notif, titre, message, motif, lu, date_creation
         FROM notification_ro_smq
         WHERE numat_destinataire = ? AND lu = 0
         ORDER BY date_creation DESC
         LIMIT 50");
    $st->execute([(int)$numat]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    // Assainir l'UTF-8 (donnees latin1 eventuelles) pour que json_encode reussisse
    // meme sur une ancienne version de la fonction JSON : evite un corps vide.
    $fixUtf8 = function ($v) use (&$fixUtf8) {
        if (is_array($v)) return array_map($fixUtf8, $v);
        if (is_string($v) && !mb_check_encoding($v, 'UTF-8')) {
            return mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
        }
        return $v;
    };
    $rows = $fixUtf8($rows);

    $nonLues = 0;
    foreach ($rows as $r) { if ((int)$r['lu'] === 0) $nonLues++; }

    ro_json(['success' => true, 'non_lues' => $nonLues, 'notifications' => $rows]);

} catch (Throwable $e) {
    error_log('notifications_ro: ' . $e->getMessage());
    ro_json(['success' => false, 'message' => 'Erreur serveur.']);
}