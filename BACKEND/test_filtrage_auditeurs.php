<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require("../param_connexion_bdd/connexiondb.php");

echo "<h3>Test de filtrage des auditeurs</h3>";

// 1. Vérifier les données de la table auditeur_interne_smq
echo "<h4>1. Contenu de la table auditeur_interne_smq :</h4>";
$sql = "SELECT idauditer, nomauditer, prenomauditer, champsaudit FROM auditeur_interne_smq LIMIT 20";
$stmt = $pdo->query($sql);
$auditeurs = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<table border='1' cellpadding='5'>";
echo "<tr><th>ID</th><th>Nom</th><th>Prénom</th><th>Champ 'champsaudit'</th></tr>";
foreach ($auditeurs as $auditeur) {
    echo "<tr>";
    echo "<td>" . htmlspecialchars($auditeur['idauditer']) . "</td>";
    echo "<td>" . htmlspecialchars($auditeur['nomauditer']) . "</td>";
    echo "<td>" . htmlspecialchars($auditeur['prenomauditer']) . "</td>";
    echo "<td>" . htmlspecialchars($auditeur['champsaudit']) . "</td>";
    echo "</tr>";
}
echo "</table>";

// 2. Tester manuellement le filtrage avec un code spécifique
echo "<h4>2. Test de filtrage manuel :</h4>";

$codeProcessus = 'S2';
echo "<p>Code processus testé : <strong>" . htmlspecialchars($codeProcessus) . "</strong></p>";

// Simuler la logique de filtrage
$sql = "SELECT 
            ai.idauditer,
            CONCAT(ai.prenomauditer, ' ', ai.nomauditer) AS auditeur,
            ai.champsaudit
        FROM auditeur_interne_smq ai
        WHERE ai.champsaudit IS NOT NULL AND ai.champsaudit != ''
        LIMIT 10";
$stmt = $pdo->query($sql);
$test_auditeurs = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Auditeur</th><th>Champ 'champsaudit'</th><th>Inclus pour $codeProcessus?</th><th>Raison</th></tr>";

foreach ($test_auditeurs as $auditeur) {
    $champsaudit = trim($auditeur['champsaudit']);
    $inclus = 'OUI';
    $raison = '';
    
    if (!empty($champsaudit)) {
        // Normaliser
        $champsaudit = str_replace(' ', '', $champsaudit);
        $champsaudit = str_replace(';', ',', $champsaudit);
        $champsaudit = str_replace('|', ',', $champsaudit);
        
        $codes = explode(',', $champsaudit);
        $codes = array_map('trim', $codes);
        
        $codeProcessus_normalized = str_replace(' ', '', $codeProcessus);
        
        foreach ($codes as $code) {
            $code_normalized = str_replace(' ', '', $code);
            if (strcasecmp($code_normalized, $codeProcessus_normalized) === 0) {
                $inclus = 'NON';
                $raison = "Contient le code " . htmlspecialchars($code);
                break;
            }
        }
        
        if ($inclus === 'OUI') {
            $raison = "Ne contient pas le code " . htmlspecialchars($codeProcessus);
        }
    } else {
        $raison = "Champ 'champsaudit' vide";
    }
    
    echo "<tr>";
    echo "<td>" . htmlspecialchars($auditeur['auditeur']) . "</td>";
    echo "<td>" . htmlspecialchars($auditeur['champsaudit']) . "</td>";
    echo "<td><strong>" . $inclus . "</strong></td>";
    echo "<td>" . $raison . "</td>";
    echo "</tr>";
}
echo "</table>";

// 3. Vérifier une notification spécifique
echo "<h4>3. Notifications disponibles :</h4>";
$sql = "SELECT idnotification_audit, numero_notif, annee_notif FROM notification_audit_smq LIMIT 5";
$stmt = $pdo->query($sql);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<table border='1' cellpadding='5'>";
echo "<tr><th>ID</th><th>Numéro</th><th>Année</th><th>Test</th></tr>";
foreach ($notifications as $notif) {
    echo "<tr>";
    echo "<td>" . htmlspecialchars($notif['idnotification_audit']) . "</td>";
    echo "<td>" . htmlspecialchars($notif['numero_notif']) . "</td>";
    echo "<td>" . htmlspecialchars($notif['annee_notif']) . "</td>";
    echo "<td><a href='test_notification.php?id=" . $notif['idnotification_audit'] . "' target='_blank'>Tester</a></td>";
    echo "</tr>";
}
echo "</table>";

echo "<hr>";
echo "<h4>Instructions de débogage :</h4>";
echo "<ol>";
echo "<li>Ouvrez la console du navigateur (F12 → Console)</li>";
echo "<li>Créez un plan d'audit</li>";
echo "<li>Ajoutez une ligne de répartition</li>";
echo "<li>Sélectionnez un processus (ex: S2)</li>";
echo "<li>Vérifiez les logs dans la console</li>";
echo "<li>Vérifiez que les auditeurs s'affichent correctement</li>";
echo "</ol>";

// Test direct de l'API
if (isset($_GET['test_api'])) {
    $test_id = $_GET['test_api'];
    $code = isset($_GET['code']) ? $_GET['code'] : '';
    
    echo "<h4>4. Test direct de l'API :</h4>";
    
    $url = "fetch_auditeurs_for_repartition.php?idnotification_audit=" . $test_id;
    if ($code) {
        $url .= "&codeProcessus=" . urlencode($code);
    }
    
    $response = file_get_contents($url);
    $data = json_decode($response, true);
    
    echo "<pre>" . htmlspecialchars(print_r($data, true)) . "</pre>";
}
?>