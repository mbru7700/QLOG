<?php
/**
 * valider_demande_annulation.php
 * Permet à l'Admin / codeserv==8 (Cellule Qualité) de valider ou refuser
 * une demande d'annulation ou de suspension d'un PAC.
 */
require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
header('Content-Type: application/json');

$userProfile = isset($_SESSION['profil'])   ? $_SESSION['profil']   : '';
$codeserv    = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat       = isset($_SESSION['numat'])    ? $_SESSION['numat']    : '';
$nomag       = isset($_SESSION['nomag'])    ? trim($_SESSION['nomag'])  : '';
$prenag      = isset($_SESSION['prenag'])   ? trim($_SESSION['prenag']) : '';
$nom_valideur = trim($nomag . ' ' . $prenag);

$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);

if (!$isAdmin) {
    echo json_encode(['success' => false, 'message' => 'Accès refusé. Seule la Cellule Qualité peut valider les demandes.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée.']);
    exit;
}

$id_demande  = isset($_POST['id_demande'])  ? (int)$_POST['id_demande']   : 0;
$decision    = isset($_POST['decision'])    ? trim($_POST['decision'])     : '';   // 'Oui' ou 'Non'
$motif_refus = isset($_POST['motif_refus']) ? trim($_POST['motif_refus'])  : '';

if (!$id_demande || !in_array($decision, ['Oui', 'Non'])) {
    echo json_encode(['success' => false, 'message' => 'Données manquantes ou invalides.']);
    exit;
}
if ($decision === 'Non' && strlen($motif_refus) < 5) {
    echo json_encode(['success' => false, 'message' => 'Veuillez saisir un motif de refus (minimum 5 caractères).']);
    exit;
}

try {
    // Récupérer la demande
    $dem = $pdo->prepare("SELECT * FROM demande_annulation_suspension_pac WHERE id = ? AND statut_demande = 'En attente'");
    $dem->execute([$id_demande]);
    $demande = $dem->fetch(PDO::FETCH_ASSOC);

    if (!$demande) {
        echo json_encode(['success' => false, 'message' => 'Demande introuvable ou déjà traitée.']);
        exit;
    }

    $date_validation = date('d/m/Y H:i');

    if ($decision === 'Oui') {
        // Valider : on met à jour le statut de la demande ET le statut du PAC
        $upd_dem = $pdo->prepare("UPDATE demande_annulation_suspension_pac
            SET statut_demande = 'Validée', numat_valideur = ?, nom_valideur = ?, date_validation = ?
            WHERE id = ?");
        $upd_dem->execute([$numat, $nom_valideur, $date_validation, $id_demande]);

        $upd_pac = $pdo->prepare("UPDATE plan_amelioration_continu_smq SET statut = ? WHERE idpac = ?");
        $upd_pac->execute([$demande['type_demande'], $demande['idpac']]);

        $label = ($demande['type_demande'] === 'Annulé') ? 'annulation' : 'suspension';
        echo json_encode([
            'success'  => true,
            'decision' => 'Validée',
            'message'  => 'La demande de ' . $label . ' a été validée. Le statut du PAC a été mis à jour vers « ' . $demande['type_demande'] . ' ».'
        ]);

    } else {
        // Refuser : on met à jour uniquement la demande
        $upd_dem = $pdo->prepare("UPDATE demande_annulation_suspension_pac
            SET statut_demande = 'Refusée', motif_refus = ?, numat_valideur = ?, nom_valideur = ?, date_validation = ?
            WHERE id = ?");
        $upd_dem->execute([$motif_refus, $numat, $nom_valideur, $date_validation, $id_demande]);

        echo json_encode([
            'success'  => true,
            'decision' => 'Refusée',
            'message'  => 'La demande a été refusée. Le motif de refus a été enregistré.'
        ]);
    }

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur base de données : ' . $e->getMessage()]);
}
?>