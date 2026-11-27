<?php
require("../param_connexion_bdd/connexiondb.php");
header('Content-Type: application/json; charset=utf-8');

// Même pattern que vos endpoints AJAX existants. Garde-fou minimal : POST + confirmation.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_POST['confirm'] ?? '') !== 'yes') {
    echo json_encode(['success' => false, 'message' => 'Confirmation requise']);
    exit;
}

// Validation : ctype_digit accepte les zéros en tête (INT ZEROFILL)
$raw_idfiche = (string)($_POST['idfichesynthese'] ?? '');
if ($raw_idfiche === '' || !ctype_digit($raw_idfiche) || (int)$raw_idfiche <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID de fiche manquant ou invalide']);
    exit;
}
$idfichesynthese = (int)$raw_idfiche;

try {
    $pdo->beginTransaction();

    // 1. Lire la fiche ET sa répartition DIRECTEMENT via la clé étrangère
    //    (plus de jointure ambiguë sur date/heure).
    $stmt_select = $pdo->prepare(
        "SELECT idplan_audit_interne, idreparation_plan_audit, pac_valide
         FROM fiche_synthese_audit_smq
         WHERE idfichesynthese = ?"
    );
    $stmt_select->execute([$idfichesynthese]);
    $fiche = $stmt_select->fetch(PDO::FETCH_ASSOC);

    if (!$fiche) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Fiche non trouvée']);
        exit;
    }

    // Verrou serveur : une fiche validée et transmise au PAC ne peut plus être supprimée (OWASP A01)
    if (($fiche['pac_valide'] ?? '') === 'Oui') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Fiche validée et transmise au PAC : suppression impossible.']);
        exit;
    }

    $idreparation_plan_audit = $fiche['idreparation_plan_audit'];

    // 2. Récupérer le bilan associé
    $stmt_get_bilan = $pdo->prepare(
        "SELECT idsaisir_synthese FROM fiche_synthese_audit_bilan_smq WHERE idfichesynthese = ?"
    );
    $stmt_get_bilan->execute([$idfichesynthese]);
    $bilan = $stmt_get_bilan->fetch(PDO::FETCH_ASSOC);

    // 3. Supprimer les détails puis le bilan
    if ($bilan) {
        $idsaisir_synthese = $bilan['idsaisir_synthese'];

        $stmt_delete_details = $pdo->prepare(
            "DELETE FROM fiche_synthese_audit_saisir_bilan_smq WHERE idsaisir_synthese = ?"
        );
        $stmt_delete_details->execute([$idsaisir_synthese]);

        $stmt_delete_bilan = $pdo->prepare(
            "DELETE FROM fiche_synthese_audit_bilan_smq WHERE idsaisir_synthese = ?"
        );
        $stmt_delete_bilan->execute([$idsaisir_synthese]);
    }

    // 3bis. Supprimer les entrées du PAC alimentées par cette fiche
    $pdo->prepare("DELETE FROM plan_amelioration_continu_smq WHERE idfichesynthese = ?")
        ->execute([$idfichesynthese]);

    // 4. Supprimer la fiche principale
    $stmt_delete_fiche = $pdo->prepare(
        "DELETE FROM fiche_synthese_audit_smq WHERE idfichesynthese = ?"
    );
    $stmt_delete_fiche->execute([$idfichesynthese]);

    // 5. Réinitialiser UNIQUEMENT le drapeau, sur la BONNE répartition.
    //    On NE touche PLUS à date / heure (c'était la cause de la corruption du planning).
    if (!empty($idreparation_plan_audit)) {
        $stmt_update = $pdo->prepare(
            "UPDATE plan_audit_interne_repartition_smq
             SET fiche_synthez_saisie = ''
             WHERE idreparation_plan_audit = ?"
        );
        $stmt_update->execute([$idreparation_plan_audit]);
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Fiche de synthèse supprimée avec succès. Les données associées ont été effacées.',
        'details' => [
            'fiche_supprimee'         => true,
            'bilan_supprime'          => (bool)$bilan,
            'details_supprimes'       => (bool)$bilan,
            'repartition_mise_a_jour' => !empty($idreparation_plan_audit)
        ]
    ]);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('delete_fiche_synthese_audit: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erreur serveur lors de la suppression.']);
}
?>