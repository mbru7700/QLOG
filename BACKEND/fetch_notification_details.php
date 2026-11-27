<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json');

if (isset($_GET['idnotification_audit'])) {
    $idnotification_audit = $_GET['idnotification_audit'];

    if (!is_numeric($idnotification_audit)) {
        echo json_encode(['error' => 'ID de notification invalide']);
        exit;
    }

    try {
        // Récupérer les informations de base de la notification
        $sql_notification = "
            SELECT 
                na.idnotification_audit,
                na.numero_notif,
                DATE_FORMAT(na.date_notif, '%d/%m/%Y') AS date_notif,
                na.observation_notif,
                DATE_FORMAT(na.date_periode_debut, '%d/%m/%Y') AS date_periode_debut,
                DATE_FORMAT(na.date_periode_fin, '%d/%m/%Y') AS date_periode_fin,
                CONCAT(ai.nomauditer, ' ', ai.prenomauditer) AS responsable_auditeurs,
                na.objectif_audit,
                na.type_audits,
                na.annee_notif,
                p.nomag,
                p.prenag,
                na.datesaizi
            FROM notification_audit_smq na
            LEFT JOIN auditeur_interne_smq ai ON ai.idauditer = na.responsable_auditeurs
            LEFT JOIN personnel_anac p ON p.numat = na.numat
            WHERE na.idnotification_audit = :idnotification_audit
        ";

        $stmt_notification = $pdo->prepare($sql_notification);
        $stmt_notification->bindValue(':idnotification_audit', $idnotification_audit, PDO::PARAM_INT);
        $stmt_notification->execute();
        $notification = $stmt_notification->fetch(PDO::FETCH_ASSOC);

        if ($notification) {
            // Récupérer les processus associés
            $sql_processus = "
                SELECT p.nomprocessus, p.codeprocessus
                FROM processus_notifier_audit_smq pna
                INNER JOIN processus_smq p ON p.idprocessus = pna.idprocessus
                WHERE pna.idnotification_audit = :idnotification_audit
            ";

            $stmt_processus = $pdo->prepare($sql_processus);
            $stmt_processus->bindValue(':idnotification_audit', $idnotification_audit, PDO::PARAM_INT);
            $stmt_processus->execute();
            $processus = $stmt_processus->fetchAll(PDO::FETCH_ASSOC);

            // Récupérer les auditeurs associés
            $sql_auditeurs = "
                SELECT CONCAT(ai.nomauditer, ' ', ai.prenomauditer) AS auditeurs
                FROM auditeur_notifier_audit_smq ana
                INNER JOIN auditeur_interne_smq ai ON ai.idauditer = ana.idauditer
                WHERE ana.idnotification_audit = :idnotification_audit
            ";

            $stmt_auditeurs = $pdo->prepare($sql_auditeurs);
            $stmt_auditeurs->bindValue(':idnotification_audit', $idnotification_audit, PDO::PARAM_INT);
            $stmt_auditeurs->execute();
            $auditeurs = $stmt_auditeurs->fetchAll(PDO::FETCH_ASSOC);

            // Combiner toutes les données
            $notification['processus'] = $processus;
            $notification['auditeurs'] = $auditeurs;

            echo json_encode($notification);
        } else {
            echo json_encode(['error' => 'Notification non trouvée']);
        }
    } catch (PDOException $e) {
        echo json_encode(['error' => 'Erreur base de données: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['error' => 'ID de notification non fourni']);
}
?>