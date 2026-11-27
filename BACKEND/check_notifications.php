<?php
session_start();
require_once('login-form/identifier.php');
require_once("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json');

// Vérifier les plans en retard pour l'utilisateur connecté
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

$sql = "SELECT COUNT(*) as count 
        FROM plan_amelioration_continu_smq pac
        LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
        WHERE pac.statut NOT IN ('Clôturé', 'Annulé')
        AND (
            (pac.date_fin_prevue < CURDATE()) OR
            (pac.date_report_1 < CURDATE()) OR
            (pac.date_report_2 < CURDATE())
        )";

if (!$isAdmin) {
    $sql .= " AND ps.codeserv = :codeserv";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':codeserv' => $codeserv]);
} else {
    $stmt = $pdo->query($sql);
}

$result = $stmt->fetch(PDO::FETCH_ASSOC);
$count = $result['count'];

echo json_encode([
    'hasNotifications' => $count > 0,
    'count' => $count,
    'message' => 'Vous avez ' . $count . ' plan(s) en retard nécessitant votre attention.'
]);
?>