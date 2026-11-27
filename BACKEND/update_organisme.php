<?php
require_once('../param_connexion_bdd/connexiondb.php');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $idorga = $_POST['idorga'];
    $nomorga = $_POST['nomorga'];
    $lieuorga = $_POST['lieuorga'];
    $adresorga = $_POST['adresorga'];
    $telorga = $_POST['telorga'];
    $emailorga = $_POST['emailorga'];
    $faxorga = $_POST['faxorga'];
    $trigrorganisme = $_POST['trigrorganisme'];

    // Mettre à jour l'enregistrement
    $stmt = $pdo->prepare("UPDATE organisme SET nomorga = ?, lieuorga = ?, adresorga = ?, telorga = ?, emailorga = ?, faxorga = ?, trigrorganisme = ? WHERE idorga = ?");
    $stmt->execute([$nomorga, $lieuorga, $adresorga, $telorga, $emailorga, $faxorga, $trigrorganisme, $idorga]);
    echo "<script>alert('✅ Enregistrement mis à jour avec succès.'); window.location.href='organisme.php';</script>";
}
?>
