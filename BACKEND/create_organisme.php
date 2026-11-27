<?php
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $nomorga = $_POST['nomorga'];
    $lieuorga = $_POST['lieuorga'];
    $adresorga = $_POST['adresorga'];
    $telorga = $_POST['telorga'];
    $emailorga = $_POST['emailorga'];
    $faxorga = $_POST['faxorga'];
    $trigrorganisme = $_POST['trigrorganisme'];
    //$createur=$_POST['createur']; //POUR MIEUX IDENTIFIER L NOM de celui ki insere dans la BDD
    $trigrorganisme = $_POST['trigrorganisme']; // Utiliser l'ID de l'utilisateur connecté
   
    // Vérifier si l'exploitant existe déjà
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM organisme WHERE nomorga = ?");
    $stmt->execute([$nomorga]);
    $count = $stmt->fetchColumn();

    if ($count > 0) {
        echo "<script>alert('❌ Cet exploitant existe déjà.'); window.location.href='organisme.php';</script>";
    } else {
        // Insérer le nouvel enregistrement
        $stmt = $pdo->prepare("INSERT INTO organisme (nomorga, lieuorga, adresorga, telorga, emailorga, faxorga, trigrorganisme) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$nomorga, $lieuorga, $adresorga, $telorga, $emailorga, $faxorga, $trigrorganisme]);
        echo "<script>alert('✅ Enregistrement ajouté avec succès.'); window.location.href='organisme.php';</script>";
    }
}
?>
