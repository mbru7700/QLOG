<?php
/**
 * tdb_notifications.php
 * -----------------------------------------------------------------------------
 * Notifications internes du module tableau de bord (rejet d'une analyse de
 * contre-performance) pour l'utilisateur connecte.
 *   action=list (GET)  : notifications non lues.
 *   action=read (POST) : marque une notification (ou toutes) comme lue(s).
 * CSRF requis pour « read ». PDO prepare.
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('tdb_commun.php');

try {
    $numat = $_SESSION['numat'] ?? null;
    if ($numat === null || $numat === '') tdb_json(['success' => false, 'message' => 'Session invalide.']);

    $action = $_GET['action'] ?? ($_POST['action'] ?? 'list');

    if ($action === 'read') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') tdb_json(['success' => false, 'message' => 'Methode non autorisee.']);
        if (!acc_csrf_check()) tdb_json(['success' => false, 'message' => 'Jeton de securite invalide.']);

        $idnotif = $_POST['idnotif'] ?? '';
        if ($idnotif === 'all') {
            $pdo->prepare("UPDATE tdb_notification_smq SET lu = 1 WHERE numat_destinataire = ?")->execute([(int)$numat]);
        } else {
            $id = acc_valid_id($idnotif);
            if ($id === false) tdb_json(['success' => false, 'message' => 'Identifiant invalide.']);
            $pdo->prepare("UPDATE tdb_notification_smq SET lu = 1 WHERE idnotif = ? AND numat_destinataire = ?")
                ->execute([$id, (int)$numat]);
        }
        tdb_json(['success' => true]);
    }

    $st = $pdo->prepare("SELECT idnotif, idanalyse, type_notif, titre, message, motif, lu, date_creation
                         FROM tdb_notification_smq
                         WHERE numat_destinataire = ? AND lu = 0
                         ORDER BY date_creation DESC LIMIT 50");
    $st->execute([(int)$numat]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $fixUtf8 = function ($v) use (&$fixUtf8) {
        if (is_array($v)) return array_map($fixUtf8, $v);
        if (is_string($v) && !mb_check_encoding($v, 'UTF-8')) return mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
        return $v;
    };
    $rows = $fixUtf8($rows);

    tdb_json(['success' => true, 'non_lues' => count($rows), 'notifications' => $rows]);

} catch (Throwable $e) {
    error_log('tdb_notifications: ' . $e->getMessage());
    tdb_json(['success' => false, 'message' => 'Erreur serveur.']);
}