<?php
/**
 * soumettre_demande_annulation.php
 * Enregistre une demande d'annulation ou de suspension d'un PAC.
 * Tous les profils autorisés peuvent soumettre (Admin, Consultant, PowerUser).
 */
require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
header('Content-Type: application/json');

// Vérification session
if (!isset($_SESSION['numat'])) {
    echo json_encode(['success' => false, 'message' => 'Session expirée. Veuillez vous reconnecter.']);
    exit;
}

$numat    = $_SESSION['numat'];
// Récupérer le nom depuis user_smq (plus fiable que la session)
$nomag  = '';
$prenag = '';
try {
    $uStmt = $pdo->prepare("SELECT nomag, prenag FROM user_smq WHERE numat = ? LIMIT 1");
    $uStmt->execute([$numat]);
    $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);
    if ($uRow) { $nomag = trim($uRow['nomag']); $prenag = trim($uRow['prenag']); }
} catch (PDOException $e) {}
if (!$nomag) { $nomag = isset($_SESSION['nomag']) ? trim($_SESSION['nomag']) : ''; }
if (!$prenag){ $prenag= isset($_SESSION['prenag'])? trim($_SESSION['prenag']): ''; }
$nom_complet = trim($nomag . ' ' . $prenag);

// Vérification méthode POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée.']);
    exit;
}

$idpac        = isset($_POST['idpac'])        ? (int)$_POST['idpac']             : 0;
$type_demande = isset($_POST['type_demande']) ? trim($_POST['type_demande'])      : '';
$motif        = isset($_POST['motif'])        ? trim($_POST['motif'])             : '';

// Validation
if (!$idpac || !$type_demande || !$motif) {
    echo json_encode(['success' => false, 'message' => 'Données manquantes. Veuillez remplir tous les champs.']);
    exit;
}
if (!in_array($type_demande, ['Annulé', 'Suspendue'])) {
    echo json_encode(['success' => false, 'message' => 'Type de demande invalide.']);
    exit;
}
if (strlen($motif) < 10) {
    echo json_encode(['success' => false, 'message' => 'Le motif est trop court (minimum 10 caractères).']);
    exit;
}

try {
    // Vérifier que le PAC existe et que son statut le permet
    $chk = $pdo->prepare("SELECT idpac, statut FROM plan_amelioration_continu_smq WHERE idpac = ?");
    $chk->execute([$idpac]);
    $pac = $chk->fetch(PDO::FETCH_ASSOC);

    if (!$pac) {
        echo json_encode(['success' => false, 'message' => 'Plan d\'amélioration introuvable.']);
        exit;
    }
    if (in_array($pac['statut'], ['Terminé', 'Clôturé', 'Annulé', 'Suspendue'])) {
        echo json_encode(['success' => false, 'message' => 'Ce plan ne peut pas faire l\'objet d\'une demande (statut : ' . $pac['statut'] . ').']);
        exit;
    }

    // Vérifier qu'il n'y a pas déjà une demande en attente pour ce PAC
    $exist = $pdo->prepare("SELECT id FROM demande_annulation_suspension_pac WHERE idpac = ? AND statut_demande = 'En attente'");
    $exist->execute([$idpac]);
    if ($exist->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Une demande est déjà en attente de validation pour ce plan.']);
        exit;
    }

    $date_demande = date('d/m/Y H:i');

    $ins = $pdo->prepare("INSERT INTO demande_annulation_suspension_pac
        (idpac, type_demande, motif_demande, numat_demandeur, nom_demandeur, date_demande, statut_demande)
        VALUES (?, ?, ?, ?, ?, ?, 'En attente')");
    $ins->execute([$idpac, $type_demande, $motif, $numat, $nom_complet, $date_demande]);

    echo json_encode([
        'success'      => true,
        'message'      => 'Votre demande de ' . strtolower($type_demande === 'Annulé' ? 'annulation' : 'suspension') . ' a bien été soumise. Elle est en attente de validation par la Cellule Qualité.',
        'type_demande' => $type_demande,
        'idpac'        => $idpac
    ]);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur base de données : ' . $e->getMessage()]);
}
?>