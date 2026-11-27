<?php
/**
 * reouverture_pac.php
 * Remet le statut d'un PAC Annulé ou Suspendue à "Ouvert".
 * Accessible à tous les profils (Admin, Consultant, PowerUser).
 * Crée aussi une trace dans demande_annulation_suspension_pac.
 */
require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
header('Content-Type: application/json');

if (!isset($_SESSION['numat'])) {
    echo json_encode(['success' => false, 'message' => 'Session expirée.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée.']);
    exit;
}

$idpac  = isset($_POST['idpac'])  ? (int)$_POST['idpac']       : 0;
$motif  = isset($_POST['motif'])  ? trim($_POST['motif'])       : '';
$numat  = $_SESSION['numat'];

// Récupérer nom depuis user_smq
$nomag = $prenag = '';
try {
    $u = $pdo->prepare("SELECT nomag, prenag FROM user_smq WHERE numat=? LIMIT 1");
    $u->execute([$numat]);
    $row = $u->fetch(PDO::FETCH_ASSOC);
    if ($row) { $nomag = trim($row['nomag']); $prenag = trim($row['prenag']); }
} catch (PDOException $e) {}
if (!$nomag) $nomag  = trim($_SESSION['nomag']  ?? '');
if (!$prenag) $prenag = trim($_SESSION['prenag'] ?? '');
$nom_complet = trim($nomag . ' ' . $prenag);

if (!$idpac) {
    echo json_encode(['success' => false, 'message' => 'Identifiant de plan manquant.']);
    exit;
}
if (strlen($motif) < 5) {
    echo json_encode(['success' => false, 'message' => 'Veuillez saisir un motif de réouverture (minimum 5 caractères).']);
    exit;
}

try {
    // Vérifier le plan
    $chk = $pdo->prepare("SELECT idpac, statut FROM plan_amelioration_continu_smq WHERE idpac = ?");
    $chk->execute([$idpac]);
    $pac = $chk->fetch(PDO::FETCH_ASSOC);

    if (!$pac) {
        echo json_encode(['success' => false, 'message' => 'Plan introuvable.']);
        exit;
    }
    if (!in_array($pac['statut'], ['Annulé', 'Suspendue'])) {
        echo json_encode(['success' => false, 'message' => 'Ce plan ne peut pas être réouvert (statut actuel : ' . $pac['statut'] . ').']);
        exit;
    }

    // Mettre à jour le statut du PAC → Ouvert
    $upd = $pdo->prepare("UPDATE plan_amelioration_continu_smq SET statut = 'Ouvert' WHERE idpac = ?");
    $upd->execute([$idpac]);

    // Tracer la réouverture dans la table des demandes (comme info historique)
    $date_now = date('d/m/Y H:i');
    try {
        $ins = $pdo->prepare("INSERT INTO demande_annulation_suspension_pac
            (idpac, type_demande, motif_demande, numat_demandeur, nom_demandeur, date_demande, statut_demande, motif_refus, nom_valideur, date_validation)
            VALUES (?, 'Réouverture', ?, ?, ?, ?, 'Validée', ?, ?, ?)");
        $ins->execute([$idpac, $motif, $numat, $nom_complet, $date_now, 'Réouverture effectuée par l\'agent.', $nom_complet, $date_now]);
    } catch (PDOException $e) { /* on ignore si la table n'a pas encore le type Réouverture */ }

    echo json_encode([
        'success' => true,
        'message' => 'Le plan a été réouvert avec succès. Statut remis à « Ouvert ».'
    ]);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur base de données : ' . $e->getMessage()]);
}
?>