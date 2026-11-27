<?php
/**
 * fetch_repartition_audit.php
 * -----------------------------------------------------------------------------
 * Retourne (JSON) la répartition d'un plan d'audit pour le module de saisie.
 * Expose aussi le statut de la fiche rattachée (REALISE / NON_REALISE) et son
 * motif, afin d'afficher un badge "Non audité" avec sa raison.
 *
 * Sécurité OWASP Top 10 :
 *   A03 Injection SQL : PDO + requête préparée
 *   A04 Validation    : identifiant validé par ctype_digit (INT ZEROFILL)
 *   A05 Config        : display_errors OFF, log_errors ON, message d'erreur générique
 */

require("../param_connexion_bdd/connexiondb.php");

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Validation de l'identifiant (ctype_digit accepte les zéros en tête : 0001)
$raw = (string)($_GET['idplan_audit_interne'] ?? '');
if ($raw === '' || !ctype_digit($raw) || (int)$raw <= 0) {
    echo json_encode(['success' => false, 'message' => 'Identifiant de plan manquant ou invalide.']);
    exit;
}
$idplan_audit_interne = (int)$raw;

try {
    $sql = "SELECT
                pr.idreparation_plan_audit,
                pr.idplan_audit_interne,
                DATE_FORMAT(pr.date, '%d/%m/%Y') AS date_audit,
                pr.date AS date_original,
                pr.heure_debut,
                pr.heure_fin,
                ps.nomprocessus,
                ps.codeprocessus,
                ps.piloteprocessus,
                ps.copiloteprocessus,
                pr.exigence_audit,
                pr.auditeur,
                pr.idprocessus,
                pr.fiche_synthez_saisie,
                f.statut_audit,
                f.motif_non_audit
            FROM plan_audit_interne_repartition_smq pr
            LEFT JOIN processus_smq ps ON ps.idprocessus = pr.idprocessus
            LEFT JOIN fiche_synthese_audit_smq f ON f.idreparation_plan_audit = pr.idreparation_plan_audit
            WHERE pr.idplan_audit_interne = ?
            ORDER BY pr.date, pr.heure_debut";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idplan_audit_interne]);
    $repartitions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($repartitions) {
        echo json_encode(['success' => true, 'repartitions' => $repartitions]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Aucune répartition trouvée']);
    }
} catch (PDOException $e) {
    error_log('fetch_repartition_audit: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erreur serveur lors du chargement de la répartition.']);
}
?>