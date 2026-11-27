<?php
/**
 * liste_attente_ro.php
 * -----------------------------------------------------------------------------
 * Liste des actions de risque en attente de validation par la cellule qualite.
 * Alimente l'info-bulle « actions a valider » du module RO.
 * Reserve a la cellule qualite / administrateur (acc_acces_total()).
 */

ini_set('display_errors', '0');
ob_start();

require_once('login-form/identifier.php');
require('../param_connexion_bdd/connexiondb.php');
require_once('acces_processus.php');
require_once('ro_commun.php');

try {
    if (!acc_acces_total()) ro_json(['success' => false, 'message' => 'Acces reserve a la cellule qualite.']);

    // Filtre optionnel : n'afficher que les actions d'un risque precis
    // (bouton valider d'une ligne du tableau).
    $idroFiltre = acc_valid_id($_GET['idro'] ?? '');
    $whereIdro = ($idroFiltre !== false) ? ' AND ro.idro = :idro ' : '';

    $sql =
        "SELECT a.idro_action, a.action_mettre_oeuvre, a.echeance,
                ro.idro, ro.description_risque, ro.niveau_exposition,
                ro.activite_tache, ro.resultats_attendus, ro.cause_origine,
                ro.effet_consequence, ro.mesures_existantes,
                ro.probabilite, ro.gravite, ro.criticite_initiale,
                ro.niveau_maitrise, ro.criticite_residuelle,
                ro.mode_degrade, ro.reference_mode_degrade,
                p.codeprocessus, p.nomprocessus,
                s.abrevserv, s.libserv,
                r.responsable
         FROM ro_action_smq a
         JOIN risque_opportunite_smq ro ON ro.idro = a.idro
         LEFT JOIN processus_smq p ON p.idprocessus = ro.idprocessus
         LEFT JOIN service_anac s  ON s.codeserv = ro.codeserv_direct
         LEFT JOIN responsable_action_smq r ON r.idresponsable = a.idresponsable
         WHERE a.statut_validation = 'En attente' " . $whereIdro .
        " ORDER BY a.echeance ASC, ro.idro ASC";
    $st = $pdo->prepare($sql);
    if ($idroFiltre !== false) { $st->bindValue(':idro', $idroFiltre, PDO::PARAM_INT); }
    $st->execute();
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    // Assainir l'UTF-8 (donnees latin1 eventuelles) pour un JSON toujours valide.
    $fixUtf8 = function ($v) use (&$fixUtf8) {
        if (is_array($v)) return array_map($fixUtf8, $v);
        if (is_string($v) && !mb_check_encoding($v, 'UTF-8')) {
            return mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
        }
        return $v;
    };
    $rows = $fixUtf8($rows);

    ro_json(['success' => true, 'total' => count($rows), 'actions' => $rows]);

} catch (Throwable $e) {
    error_log('liste_attente_ro: ' . $e->getMessage());
    ro_json(['success' => false, 'message' => 'Erreur serveur.']);
}