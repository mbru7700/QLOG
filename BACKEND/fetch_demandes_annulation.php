<?php
/**
 * fetch_demandes_annulation.php
 * Retourne la liste des demandes (JSON) pour le tableau admin.
 * Accessible uniquement par Admin / codeserv==8.
 */
require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
header('Content-Type: application/json');

$userProfile = isset($_SESSION['profil'])   ? $_SESSION['profil']   : '';
$codeserv    = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$isAdmin     = ($userProfile === 'Administrateur' || $codeserv == 8);

if (!$isAdmin) {
    echo json_encode(['success' => false, 'message' => 'Accès refusé.']);
    exit;
}

$filtre = isset($_GET['filtre']) ? trim($_GET['filtre']) : 'En attente'; // En attente | Toutes

try {
    $sql = "SELECT
                d.id,
                d.idpac,
                d.type_demande,
                d.motif_demande,
                d.numat_demandeur,
                CONCAT(COALESCE(u.nomag,''), ' ', COALESCE(u.prenag,'')) AS nom_demandeur,
                d.date_demande,
                d.statut_demande,
                d.motif_refus,
                d.nom_valideur,
                d.date_validation,
                pac.description_constat,
                pac.nature_constat,
                pac.statut AS statut_pac,
                os.source AS origine,
                ps.nomprocessus,
                ps.codeprocessus,
                os.code_source
            FROM demande_annulation_suspension_pac d
            LEFT JOIN plan_amelioration_continu_smq pac ON pac.idpac = d.idpac
            LEFT JOIN origine_source_smq os ON os.idorigine_source = pac.idorigine_source
            LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
            LEFT JOIN user_smq u ON u.numat = d.numat_demandeur";

    if ($filtre === 'En attente') {
        $sql .= " WHERE d.statut_demande = 'En attente'";
    }
    $sql .= " ORDER BY d.id DESC";

    $stmt = $pdo->query($sql);
    $demandes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Comptes
    $cnt_att = $pdo->query("SELECT COUNT(*) FROM demande_annulation_suspension_pac WHERE statut_demande='En attente'")->fetchColumn();
    $cnt_val = $pdo->query("SELECT COUNT(*) FROM demande_annulation_suspension_pac WHERE statut_demande='Validée'")->fetchColumn();
    $cnt_ref = $pdo->query("SELECT COUNT(*) FROM demande_annulation_suspension_pac WHERE statut_demande='Refusée'")->fetchColumn();

    foreach ($demandes as &$d) {
        $d['ref_pac'] = strtoupper($d['code_source']) . str_pad($d['idpac'], 4, '0', STR_PAD_LEFT);
    }

    echo json_encode([
        'success'  => true,
        'data'     => $demandes,
        'counts'   => ['attente' => (int)$cnt_att, 'validees' => (int)$cnt_val, 'refusees' => (int)$cnt_ref]
    ]);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>