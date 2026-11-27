<?php
require_once('../param_connexion_bdd/connexiondb.php');
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $idprocessus = $_POST['idprocessus'];
    $nomprocessus = $_POST['nomprocessus'];
    $codeprocessus = $_POST['codeprocessus'];
    $sponsorprocessus = $_POST['sponsorprocessus'];
    $piloteprocessus = $_POST['piloteprocessus'];
    $copiloteprocessus = $_POST['copiloteprocessus'];
    $email_sponsor = $_POST['email_sponsor'];
    $email_pilote = $_POST['email_pilote'];
    $email_copilote = $_POST['email_copilote'];
    $codeserv = $_POST['codeserv'];

    $stmt = $pdo->prepare("
        UPDATE processus_smq
        SET nomprocessus = ?, codeprocessus = ?, sponsorprocessus = ?, 
            piloteprocessus = ?, copiloteprocessus = ?, 
            email_sponsor = ?, email_pilote = ?, email_copilote = ?,
            codeserv = ?
        WHERE idprocessus = ?
    ");
    if ($stmt->execute([$nomprocessus, $codeprocessus, $sponsorprocessus, $piloteprocessus, $copiloteprocessus, $email_sponsor, $email_pilote, $email_copilote, $codeserv, $idprocessus])) {
        header("Location: processus.php?success=update");
        exit();
    } else {
        header("Location: processus.php?error=database_error");
        exit();
    }
}
?>