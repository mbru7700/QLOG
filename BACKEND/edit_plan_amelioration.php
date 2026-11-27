<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once('login-form/identifier.php');
include("entete.php");
require("../param_connexion_bdd/connexiondb.php");
require_once('acces_processus.php');

// Récupérer le profil et codeserv de l'utilisateur connecté
// Récupérer les informations de session
$userProfile = isset($_SESSION['profil']) ? $_SESSION['profil'] : '';
$codeserv = isset($_SESSION['codeserv']) ? $_SESSION['codeserv'] : '';
$numat = isset($_SESSION['numat']) ? $_SESSION['numat'] : '';
$codedirec = isset($_SESSION['codedirec']) ? $_SESSION['codedirec'] : '';

// Définir les niveaux d'accès
$isAdmin = ($userProfile === 'Administrateur' || $codeserv == 8);
$isConsultant = ($userProfile === 'Consultant');
$isPowerUser = ($userProfile === 'Utilisateur_Power');

if (isset($_GET['idpac'])) {
    $idpac = $_GET['idpac'];

    // Validation de l'identifiant (A03) : chiffres uniquement.
    if (!ctype_digit((string)$idpac)) {
        echo '<div class="alert alert-danger text-center">Identifiant de plan invalide.</div>';
        include("pied.php");
        exit;
    }

    // Récupérer les données du plan
    $sql = "SELECT pac.*,
            os.source, os.code_source,
            ps.nomprocessus, ps.codeprocessus, ps.piloteprocessus, ps.sponsorprocessus, ps.copiloteprocessus,
            s.libserv, s.abrevserv,
            d.libdirec,
            pa.nomag, pa.prenag,
            ra.responsable
            FROM plan_amelioration_continu_smq pac
            LEFT JOIN origine_source_smq os ON os.idorigine_source = pac.idorigine_source
            LEFT JOIN processus_smq ps ON ps.idprocessus = pac.idprocessus
            LEFT JOIN service_anac s ON s.codeserv = ps.codeserv
            LEFT JOIN direction_anac d ON d.codedirec = s.codedirec
            LEFT JOIN personnel_anac pa ON pa.numat = pac.numat
            LEFT JOIN responsable_action_smq ra ON ra.idresponsable = pac.idresponsable
            WHERE pac.idpac = ?";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idpac]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($plan) {
        // Protection IDOR (A01) : hors accès total, le plan doit relever des
        // processus habilités de l'utilisateur, ou de son service direct.
        if (!acc_acces_total()) {
            $autorises  = array_map('intval', acc_processus_autorises());
            $idprocPlan = (int)($plan['idprocessus'] ?? 0);
            $servPlan   = (int)($plan['codeserv_direct'] ?? 0);
            $monServ    = ctype_digit((string)$codeserv) ? (int)$codeserv : 0;
            $okProc = ($idprocPlan > 0 && in_array($idprocPlan, $autorises, true));
            $okServ = ($servPlan > 0 && $monServ > 0 && $servPlan === $monServ);
            if (!$okProc && !$okServ) {
                echo '<div class="alert alert-danger text-center">Accès refusé : ce plan ne fait pas partie de vos processus habilités.</div>';
                include("pied.php");
                exit;
            }
        }

        // Vérifier si le PAC original contient les champs requis pour le mode multiple
        $hasRequiredFieldsForMultiple = false;
        $missingFields = [];
        
        if (!empty($plan['actions_correctives'])) {
            $hasRequiredFieldsForMultiple = true;
        } else {
            $missingFields[] = 'Actions correctives/Correction';
        }
        
        if (!empty($plan['idresponsable'])) {
            $hasRequiredFieldsForMultiple = $hasRequiredFieldsForMultiple && true;
        } else {
            $missingFields[] = 'Responsable de l\'action';
        }
        
        if (!empty($plan['date_fin_prevue']) && $plan['date_fin_prevue'] != '0000-00-00' && $plan['date_fin_prevue'] != '00/00/0000') {
            $hasRequiredFieldsForMultiple = $hasRequiredFieldsForMultiple && true;
        } else {
            $missingFields[] = 'Date de fin prévue';
        }
        
        // Récupérer les listes déroulantes selon les permissions
        $services = $pdo->query("SELECT service_anac.codeserv, service_anac.libserv, service_anac.abrevserv, direction_anac.codedirec, direction_anac.libdirec
                                FROM service_anac
                                LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
                                WHERE service_anac.codeserv!=1
                                ORDER BY libserv ASC")->fetchAll(PDO::FETCH_ASSOC);
        // Services pour le sélecteur "Par Service"
        if ($isAdmin) {
            $services_form = $services;
        } else {
            $stmt_svc = $pdo->prepare("SELECT service_anac.codeserv, service_anac.libserv, service_anac.abrevserv FROM service_anac WHERE service_anac.codeserv = ?");
            $stmt_svc->execute([$codeserv]);
            $services_form = $stmt_svc->fetchAll(PDO::FETCH_ASSOC);
        }
        // Champ codeserv_direct du plan en BDD
        $codeservDirect = !empty($plan['codeserv_direct']) ? (int)$plan['codeserv_direct'] : 0;
        // Mode actuel du plan : processus ou service
        $planMode = ($codeservDirect > 0 && empty($plan['idprocessus'])) ? 'service' : 'processus';
        // Libellé du service courant (si mode service)
        $nomSvcPlan = '';
        $abrevSvcPlan = '';
        foreach ($services as $sv) {
            if ($sv['codeserv'] == $codeservDirect) {
                $nomSvcPlan  = $sv['libserv'];
                $abrevSvcPlan = $sv['abrevserv'];
                break;
            }
        }
// Liste des processus limitée aux processus habilités (accès total = tous), triée par code.
$selectProcessusEdit = "SELECT p.idprocessus, p.nomprocessus, p.codeprocessus, p.sponsorprocessus, p.piloteprocessus, p.copiloteprocessus,
                            d.libdirec, s.libserv AS entite, s.abrevserv, s.codeserv, d.codedirec
                        FROM processus_smq p
                        LEFT JOIN service_anac s ON s.codeserv = p.codeserv
                        LEFT JOIN direction_anac d ON d.codedirec = s.codedirec";
if (acc_acces_total()) {
    $processus = $pdo->query($selectProcessusEdit . " ORDER BY p.codeprocessus")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $procsAutorises = acc_processus_autorises();
    if (empty($procsAutorises)) {
        $processus = [];
    } else {
        $ph = implode(',', array_fill(0, count($procsAutorises), '?'));
        $stmtProc = $pdo->prepare($selectProcessusEdit . " WHERE p.idprocessus IN ($ph) ORDER BY p.codeprocessus");
        $stmtProc->execute(array_map('intval', $procsAutorises));
        $processus = $stmtProc->fetchAll(PDO::FETCH_ASSOC);
    }
}


        if ($isAdmin) {
            $origines = $pdo->query("SELECT idorigine_source, source, code_source FROM origine_source_smq ORDER BY source")->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $origines = $pdo->query("SELECT idorigine_source, source, code_source FROM origine_source_smq
                                   WHERE idorigine_source NOT IN (4, 9, 13)
                                   ORDER BY source")->fetchAll(PDO::FETCH_ASSOC);
        }

        $responsables = $pdo->query("SELECT idresponsable, responsable FROM responsable_action_smq ORDER BY responsable")->fetchAll(PDO::FETCH_ASSOC);
        $collaborateurs = $pdo->query("SELECT responsable AS collaborateurs FROM responsable_action_smq ORDER BY responsable")->fetchAll(PDO::FETCH_ASSOC);

        // Convertir les dates au format YYYY-MM-DD
        $delai_correction = $plan['delai_correction'] ? date('Y-m-d', strtotime($plan['delai_correction'])) : '';
        $date_fin_prevue = $plan['date_fin_prevue'] ? date('Y-m-d', strtotime($plan['date_fin_prevue'])) : '';
        $date_report_1 = $plan['date_report_1'] ? date('Y-m-d', strtotime($plan['date_report_1'])) : '';
        $date_report_2 = $plan['date_report_2'] ? date('Y-m-d', strtotime($plan['date_report_2'])) : '';
        $date_mise_en_oeuvre = $plan['date_mise_en_oeuvre'] ? date('Y-m-d', strtotime($plan['date_mise_en_oeuvre'])) : '';
        $date_verification_efficacite = $plan['date_verification_efficacite'] ? date('Y-m-d', strtotime($plan['date_verification_efficacite'])) : '';

        // Vérifier si la date de mise en œuvre est renseignée
        $date_mise_en_oeuvre_renseignee = !empty($plan['date_mise_en_oeuvre']) &&
                                         $plan['date_mise_en_oeuvre'] != '0000-00-00' &&
                                         $plan['date_mise_en_oeuvre'] != '00/00/0000';

        // Vérifier les dates de report et leur expiration
        $date_fin_prevue_non_renseignee = empty($plan['date_fin_prevue']) || $plan['date_fin_prevue'] == '0000-00-00';
        $date_fin_prevue_expiree = !empty($plan['date_fin_prevue']) && $plan['date_fin_prevue'] != '0000-00-00' && strtotime($plan['date_fin_prevue']) < time();
        $date_report_1_expiree = !empty($plan['date_report_1']) && $plan['date_report_1'] != '0000-00-00' && strtotime($plan['date_report_1']) < time();
        $date_report_2_expiree = !empty($plan['date_report_2']) && $plan['date_report_2'] != '0000-00-00' && strtotime($plan['date_report_2']) < time();

        // Vérifier si le PAC est accepté
        $pacAccepted = ($plan['acceptation_pac'] == 'Oui');

        // Calculer date_mise_en_oeuvre + 3 mois
        $date_evaluation = null;
        if ($date_mise_en_oeuvre_renseignee) {
            $date_evaluation_obj = new DateTime($plan['date_mise_en_oeuvre']);
            $date_evaluation_obj->modify('+3 months');
            $date_evaluation = $date_evaluation_obj->format('Y-m-d');
            
            $now = new DateTime();
            $canEvaluate = ($now >= $date_evaluation_obj);
        } else {
            $canEvaluate = false;
        }

        // Déterminer l'étape de départ en fonction des conditions
        $startStep = 1;
        
        if ($pacAccepted) {
            $startStep = 4;
        }
        
        if ($date_mise_en_oeuvre_renseignee && $plan['statut'] == 'Terminé') {
            $startStep = 5;
        }
        
        if (!$isAdmin && $date_mise_en_oeuvre_renseignee) {
            $date_mise_en_oeuvre_obj = new DateTime($plan['date_mise_en_oeuvre']);
            $date_mise_en_oeuvre_obj->modify('+3 months');
            $now = new DateTime();
            
            if ($now < $date_mise_en_oeuvre_obj) {
                if ($startStep == 5) {
                    $startStep = 4;
                }
            }
        }

        // Déterminer si on doit afficher l'étape 2 (uniquement pour NC)
        $showStep2 = ($plan['nature_constat'] == 'NC');
        $showStep3 = ($plan['nature_constat'] == 'NC');
        
        if (in_array($plan['nature_constat'], ['SA', 'PA', 'PS', 'AA'])) {
            if ($startStep == 2 || $startStep == 3) {
                $startStep = 4;
            }
        }

        // Déterminer si on peut ajouter des lignes multiples
        $canAddMultiple = ($startStep <= 4 && !$date_mise_en_oeuvre_renseignee && $hasRequiredFieldsForMultiple);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier le Plan d'Amélioration</title>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/css/bootstrap.min.css">
    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #03224c;
            --secondary-color: #1e4a8e;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --info-color: #17a2b8;
        }
        .select2-container .select2-selection--single { height: 38px !important; }
        .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 36px !important; }
        .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px !important; }
        .input-group-edit { display: flex; }
        .input-group-edit select { flex: 1; border-right: none; border-top-right-radius: 0; border-bottom-right-radius: 0; }
        .input-group-edit .btn-add-edit { border-top-left-radius: 0; border-bottom-left-radius: 0; background-color: var(--success-color); color: white; border: 1px solid var(--success-color); }
        .input-group-edit .btn-add-edit:hover { background-color: #218838; border-color: #1e7e34; }
        .card-header-custom {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            border-bottom: none;
            padding: 20px 25px;
        }
        .form-section {
            margin-bottom: 30px;
            padding: 25px;
            border: 1px solid #e3e3e3;
            border-radius: 15px;
            background-color: #ffffff;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        .form-section h5 {
            color: var(--primary-color);
            border-bottom: 3px solid var(--primary-color);
            padding-bottom: 12px;
            margin-bottom: 25px;
            font-size: 1.3rem;
            font-weight: bold;
        }
        .step-indicator {
            display: flex;
            justify-content: space-between;
            margin-bottom: 40px;
            position: relative;
        }
        .step-indicator::before {
            content: '';
            position: absolute;
            top: 20px;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary-color) 0%, #dee2e6 100%);
            z-index: 1;
        }
        .step {
            position: relative;
            z-index: 2;
            text-align: center;
            flex: 1;
        }
        .step-circle {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background-color: #6c757d;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 12px;
            font-weight: bold;
            font-size: 1.1rem;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
            transition: all 0.3s ease;
        }
        .step.active .step-circle {
            background-color: var(--primary-color);
            transform: scale(1.1);
        }
        .step.completed .step-circle {
            background-color: var(--success-color);
        }
        .step-label {
            font-size: 0.95rem;
            color: #6c757d;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .step.active .step-label {
            color: var(--primary-color);
            font-weight: bold;
        }
        .navigation-buttons {
            display: flex;
            justify-content: space-between;
            margin-top: 35px;
            padding-top: 25px;
            border-top: 2px solid #e9ecef;
        }
        .form-columns-container {
            display: flex;
            flex-wrap: wrap;
            gap: 25px;
            margin-bottom: 25px;
        }
        .form-column {
            flex: 1;
            min-width: 320px;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 25px;
            border-radius: 12px;
            border: 1px solid #dee2e6;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        .form-column h6 {
            color: var(--primary-color);
            border-bottom: 2px solid var(--primary-color);
            padding-bottom: 10px;
            margin-bottom: 20px;
            font-size: 1.1rem;
            font-weight: bold;
        }
        .admin-only {
            background: linear-gradient(135deg, #fff3cd, #ffeaa7);
            border-left: 5px solid var(--warning-color);
            padding: 15px 20px;
            margin-bottom: 20px;
            border-radius: 8px;
        }
        .user-only {
            background: linear-gradient(135deg, #d1ecf1, #bee5eb);
            border-left: 5px solid var(--info-color);
            padding: 15px 20px;
            margin-bottom: 20px;
            border-radius: 8px;
        }
        .conditional-field {
            display: none;
            animation: fadeIn 0.5s ease-in;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .required-field::after {
            content: " *";
            color: var(--danger-color);
            font-weight: bold;
        }
        .alert-reminder {
            background: linear-gradient(135deg, #f8d7da, #f1aeb5);
            border: 2px solid var(--danger-color);
            color: #721c24;
            padding: 12px 15px;
            border-radius: 8px;
            margin-top: 10px;
            font-weight: bold;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(220, 53, 69, 0); }
            100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); }
        }
        .card-modern {
            border: none;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        .date-readonly {
            background-color: #e9ecef !important;
            color: #6c757d !important;
            cursor: not-allowed !important;
        }
        .date-expired {
            background-color: #f8d7da !important;
            color: #721c24 !important;
            border-color: #f5c6cb !important;
        }
        .commentaire-refus {
            border: 2px solid #dc3545 !important;
            background-color: #f8d7da !important;
        }
        .notification-alert {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            border: 2px solid #28a745;
            color: #155724;
            padding: 15px;
            border-radius: 8px;
            margin: 15px 0;
            font-weight: bold;
            animation: pulse-green 2s infinite;
        }
        @keyframes pulse-green {
            0% { box-shadow: 0 0 0 0 rgba(40, 167, 69, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(40, 167, 69, 0); }
            100% { box-shadow: 0 0 0 0 rgba(40, 167, 69, 0); }
        }
        .readonly-field {
            background-color: #e9ecef;
            color: #6c757d;
            cursor: not-allowed;
        }
        .disabled-field {
            opacity: 0.7;
            pointer-events: none;
            background-color: #f8f9fa !important;
        }
        .field-readonly {
            background-color: #f8f9fa;
            border: 1px solid #ced4da;
            padding: 8px 12px;
            border-radius: 4px;
            color: #495057;
        }
        .alert-danger-custom {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
            padding: 10px 15px;
            border-radius: 5px;
            margin-bottom: 15px;
        }
        .date-field-custom {
            border: 2px solid #ced4da;
            border-radius: 8px;
            padding: 10px;
            background-color: #f8f9fa;
            transition: all 0.3s ease;
        }
        .date-field-custom:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(3, 34, 76, 0.25);
            background-color: white;
        }
        .date-field-custom::-webkit-calendar-picker-indicator {
            filter: invert(0.5);
        }
        .form-section-step2 {
            background-color: #fff9e6;
            border: 2px solid #ffd700;
            border-radius: 10px;
            padding: 20px;
        }
        .info-message {
            color: #28a745;
            background-color: #d4edda;
            border-color: #c3e6cb;
            padding: 8px 12px;
            border-radius: 4px;
            margin-top: 5px;
            font-size: 0.9rem;
        }
        .date-info {
            font-size: 0.85rem;
            color: #6c757d;
            margin-top: 5px;
            display: block;
        }
        .admin-date-field {
            border: 2px solid var(--primary-color);
            border-radius: 8px;
            padding: 10px;
            background-color: #f0f8ff;
            transition: all 0.3s ease;
        }
        .admin-date-field:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 0.2rem rgba(30, 74, 142, 0.25);
            background-color: white;
        }
        .admin-date-field::-webkit-calendar-picker-indicator {
            filter: invert(0.3);
        }
        .admin-date-label {
            color: var(--primary-color);
            font-weight: 600;
            display: block;
            margin-bottom: 5px;
        }
        .save-button-container {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 2px solid #dee2e6;
            text-align: right;
        }
        .step-disabled {
            opacity: 0.5;
            pointer-events: none;
        }
        .next-button-disabled {
            opacity: 0.5;
            cursor: not-allowed !important;
        }
        .date-mise-oeuvre-info {
            background: linear-gradient(135deg, #d1ecf1, #bee5eb);
            border: 2px solid #17a2b8;
            color: #0c5460;
            padding: 10px 15px;
            border-radius: 8px;
            margin-top: 10px;
            font-weight: bold;
        }
        .date-mise-oeuvre-success {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            border: 2px solid #28a745;
            color: #155724;
            padding: 10px 15px;
            border-radius: 8px;
            margin-top: 10px;
            font-weight: bold;
        }
        .button-group {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 20px;
        }
        .step-skipped {
            background-color: #e9ecef !important;
            color: #6c757d !important;
        }
        .step-skipped .step-circle {
            background-color: #6c757d !important;
        }
        .step-skipped .step-label {
            color: #6c757d !important;
        }
        .access-denied-message {
            background: linear-gradient(135deg, #f8d7da, #f1aeb5);
            border: 2px solid #dc3545;
            color: #721c24;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            margin: 30px 0;
        }
        .access-denied-message i {
            font-size: 3rem;
            margin-bottom: 15px;
        }
        .evaluation-date-info {
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            border: 2px solid #2196f3;
            color: #0d47a1;
            padding: 10px 15px;
            border-radius: 8px;
            margin-top: 10px;
            font-size: 0.9rem;
        }
        .form-control:disabled, .form-control[readonly] {
            background-color: #f8f9fa;
            opacity: 1;
        }
        .non-nc-nature {
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            border: 2px solid #2196f3;
            color: #0d47a1;
            padding: 10px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
        }
        /* Styles pour les lignes d'actions multiples */
        .action-line {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            border: 1px solid #dee2e6;
            margin-bottom: 20px;
            position: relative;
            transition: all 0.3s ease;
        }
        .action-line:hover {
            background: #e9ecef;
            border-color: #03224c;
        }
        .action-line-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #dee2e6;
        }
        .action-line-number {
            font-weight: bold;
            color: var(--primary-color);
            font-size: 1.1rem;
            background: #e9ecef;
            padding: 5px 15px;
            border-radius: 20px;
        }
        .btn-remove-line {
            background: var(--danger-color);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .btn-remove-line:hover {
            background: #c82333;
            transform: scale(1.05);
        }
        .btn-add-line {
            background: var(--success-color);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            font-weight: bold;
            margin-top: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
        }
        .btn-add-line:hover {
            background: #218838;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .actions-container {
            margin-top: 20px;
        }
        .form-row {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            margin-bottom: 15px;
        }
        .form-group-half {
            flex: 1;
            min-width: 250px;
        }
        .form-group-full {
            flex: 100%;
        }
        .select2-container--default .select2-selection--multiple {
            min-height: 38px !important;
            padding: 3px 5px !important;
        }
        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background-color: var(--primary-color);
            color: white;
            border: 1px solid var(--primary-color);
        }
        .multiple-actions-notice {
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            border: 2px solid #2196f3;
            color: #0d47a1;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: bold;
        }
        .btn-switch-mode {
            background: linear-gradient(135deg, #fd7e14, #e55a00);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: bold;
            cursor: pointer;
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }
        .btn-switch-mode:hover {
            background: linear-gradient(135deg, #e55a00, #cc5200);
            transform: translateY(-2px);
        }
        .mode-indicator {
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: bold;
            margin-left: 10px;
        }
        .mode-single {
            background: linear-gradient(135deg, #28a745, #2ecc71);
            color: white;
        }
        .mode-multiple {
            background: linear-gradient(135deg, #6f42c1, #5a2d91);
            color: white;
        }
        .hidden {
            display: none !important;
        }
        /* Styles pour le bouton de changement de mode */
        .mode-switcher {
            margin: 15px 0;
            text-align: center;
        }
        .btn-add-line-container {
            text-align: center;
            margin: 20px 0;
        }
        .btn-switch-mode:disabled {
            background: linear-gradient(135deg, #6c757d, #5a6268);
            cursor: not-allowed;
            opacity: 0.6;
        }
        .empty-line {
            border: 2px dashed #6c757d;
            background: #f8f9fa;
        }
        .empty-line .action-line-number {
            color: #6c757d;
            background: #e9ecef;
        }
        .plan-original-info {
            background: linear-gradient(135deg, #e9ecef, #dee2e6);
            border: 2px solid #6c757d;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .plan-original-info h6 {
            color: #495057;
            border-bottom: 2px solid #6c757d;
        }
        .missing-fields-alert {
            background: linear-gradient(135deg, #f8d7da, #f1aeb5);
            border: 2px solid #dc3545;
            color: #721c24;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .missing-fields-alert ul {
            margin: 10px 0 0 20px;
        }
        .field-valid {
            color: #28a745;
        }
        .field-invalid {
            color: #dc3545;
        }
    </style>
</head>
<body class="hold-transition sidebar-mini">
<div class="wrapper">
<!-- Sidebar Menu -->
<?php include("menu.php"); ?>
<!-- /.sidebar-menu -->
</div>
<!-- /.sidebar -->
</aside>
<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-12">
                    <h1>
                        <font face="Candara" size="5" style="color:#03224c;font-weight:bold">
                            <center><strong><b>SUIVI DU PLAN D'AMÉLIORATION N° <?php echo $plan['idpac']; ?></b></strong></center>
                        </font>
                    </h1>
                </div>
            </div>
        </div>
    </section>
    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <div class="card card-modern">
                <div class="card-header-custom d-flex justify-content-between align-items-center">
                    <h3 class="card-title mb-0"><i class="fas fa-edit mr-2"></i>Formulaire de modification du plan d'amélioration</h3>
                    <a href="plan_amelioration_smq.php" class="btn btn-light">
                        <i class="fas fa-arrow-left mr-2"></i> Retour
                    </a>
                </div>
                <div class="card-body">
                    <!-- Indicateur d'étapes -->
                    <div class="step-indicator">
                        <div class="step <?php echo ($startStep > 1) ? 'completed' : 'active'; ?> <?php echo ($startStep > 1) ? 'step-skipped' : ''; ?>" id="step1">
                            <div class="step-circle">1</div>
                            <div class="step-label">Déclaration</div>
                        </div>
                        <div class="step <?php echo ($startStep > 2) ? 'completed' : (($startStep == 2) ? 'active' : ''); ?> <?php echo (!$showStep2 || $startStep > 2) ? 'step-skipped' : ''; ?>" id="step2">
                            <div class="step-circle">2</div>
                            <div class="step-label">Corrections</div>
                        </div>
                        <div class="step <?php echo ($startStep > 3) ? 'completed' : (($startStep == 3) ? 'active' : ''); ?> <?php echo (!$showStep3 || $startStep > 3) ? 'step-skipped' : ''; ?>" id="step3">
                            <div class="step-circle">3</div>
                            <div class="step-label">Analyse</div>
                        </div>
                        <div class="step <?php echo ($startStep > 4) ? 'completed' : (($startStep == 4) ? 'active' : ''); ?>" id="step4">
                            <div class="step-circle">4</div>
                            <div class="step-label">Traitements</div>
                        </div>
                        <div class="step <?php echo ($startStep == 5) ? 'active' : ''; ?>" id="step5">
                            <div class="step-circle">5</div>
                            <div class="step-label">Clôture</div>
                        </div>
                    </div>
                    
                    <?php if (!$isAdmin && $startStep == 5 && isset($canEvaluate) && !$canEvaluate): ?>
                    <!-- Message d'accès refusé pour les non-admins -->
                    <div class="access-denied-message">
                        <i class="fas fa-clock text-danger"></i>
                        <h4>Évaluation non disponible</h4>
                        <p>L'évaluation de l'efficacité ne se fait que 3 mois après la date de mise en œuvre de l'action.</p>
                        <p><strong>Date de mise en œuvre :</strong> <?php echo date('d/m/Y', strtotime($plan['date_mise_en_oeuvre'])); ?></p>
                        <p><strong>Date d'évaluation possible :</strong> <?php 
                            $date_eval = new DateTime($plan['date_mise_en_oeuvre']);
                            $date_eval->modify('+3 months');
                            echo $date_eval->format('d/m/Y');
                        ?></p>
                        <p>Il reste encore <strong><?php 
                            $now = new DateTime();
                            $date_eval = new DateTime($plan['date_mise_en_oeuvre']);
                            $date_eval->modify('+3 months');
                            $interval = $now->diff($date_eval);
                            echo $interval->days;
                        ?> jours</strong> avant de pouvoir évaluer l'efficacité.</p>
                        <a href="plan_amelioration_smq.php" class="btn btn-primary mt-3">
                            <i class="fas fa-arrow-left mr-2"></i> Retour à la liste
                        </a>
                    </div>
                    <?php else: ?>
                    
                    <form method="POST" action="update_plan_amelioration.php" id="editPlanForm">
                        <input type="hidden" name="idpac" value="<?php echo $plan['idpac']; ?>">
                        <input type="hidden" name="datesaizi" value="<?php echo date('d-m-Y H:i:s'); ?>">
                        <input type="hidden" name="numat" value="<?php echo isset($_SESSION['numat']) ? $_SESSION['numat'] : ''; ?>">
                        <input type="hidden" name="mode" id="modeInput" value="simple">
                        <input type="hidden" name="nombre_lignes_valides" id="nombreLignesValidesInput" value="0">
                        <!-- Champ codeserv_direct : rempli si mode Par Service, sinon 0 -->
                        <input type="hidden" name="codeserv_direct" id="hidCodesrvDirect"
                               value="<?php echo $codeservDirect > 0 ? $codeservDirect : ''; ?>">
                        
                        <!-- Étape 1: Déclaration (sauf si startStep > 1) -->
                        <?php if ($startStep <= 1): ?>
                        <div class="form-step" id="step1-content">
                            <div class="form-section">
                                <h5><i class="fas fa-file-signature mr-2"></i>Étape 1: Déclaration</h5>
                                <?php if (!in_array($plan['nature_constat'], ['SA', 'PA', 'PS', 'AA'])): ?>
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    Les champs marqués d'un <span style="color:red;font-weight:bold">*</span> sont obligatoires
                                </div>
                                <?php else: ?>
                                <div class="non-nc-nature">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    <strong>Nature : <?php echo $plan['nature_constat']; ?></strong> - Les étapes 2 et 3 seront automatiquement sautées pour cette nature.
                                </div>
                                <?php endif; ?>
                                <div class="form-columns-container">
                                    <div class="form-column">
                                        <div class="form-group">
                                            <label class="required-field">Origine/Source:</label>
                                            <?php if ($isAdmin): ?>
                                                <div class="input-group-edit">
                                                    <select name="idorigine_source" id="selectOrigine" class="form-control select2-edit" required onchange="updateNatureOptions()">
                                                        <option value="">Sélectionner une source</option>
                                                        <?php foreach ($origines as $origine): ?>
                                                            <option value="<?php echo htmlspecialchars($origine['idorigine_source'] ?? ''); ?>"
                                                                    data-code-source="<?php echo htmlspecialchars($origine['code_source'] ?? ''); ?>"
                                                                    <?php echo ($plan['idorigine_source'] == $origine['idorigine_source']) ? 'selected' : ''; ?>>
                                                                <?php echo htmlspecialchars($origine['source'] ?? ''); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="button" class="btn btn-add-edit" data-target="#modalOrigine" title="Ajouter une nouvelle source">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                </div>
                                            <?php else: ?>
                                                <input type="hidden" name="idorigine_source" value="<?php echo htmlspecialchars($plan['idorigine_source'] ?? ''); ?>">
                                                <div class="field-readonly">
                                                    <?php
                                                    $origine_source = '';
                                                    foreach ($origines as $origine) {
                                                        if ($plan['idorigine_source'] == $origine['idorigine_source']) {
                                                            $origine_source = $origine['source'] ?? '';
                                                            break;
                                                        }
                                                    }
                                                    if (empty($origine_source)) {
                                                        $origine_source = $plan['source'] ?? '';
                                                    }
                                                    echo htmlspecialchars($origine_source ?? '');
                                                    ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="form-group">
                                            <label>Code Source:</label>
                                            <input type="text" id="inputCodeSource" class="form-control readonly-field" readonly
                                                   value="<?php echo htmlspecialchars($plan['code_source'] ?? ''); ?>">
                                        </div>
                                    </div>
                                    <div class="form-column">
                                        <div class="form-group">
                                            <label class="required-field">Nature du constat:</label>
                                            <?php if ($isAdmin): ?>
                                                <select name="nature_constat" class="form-control select2-edit" id="nature_constat" required>
                                                    <option value="">Sélectionner la nature</option>
                                                    <?php
                                                        $auditOrigines = ['4', '9', '13'];
                                                        $isAudit = in_array($plan['idorigine_source'], $auditOrigines);
                                                        if ($isAdmin) {
                                                            echo '<option value="NC" ' . ($plan['nature_constat'] == 'NC' ? 'selected' : '') . '>NC</option>';
                                                            echo '<option value="PA" ' . ($plan['nature_constat'] == 'PA' ? 'selected' : '') . '>PA</option>';
                                                            echo '<option value="PS" ' . ($plan['nature_constat'] == 'PS' ? 'selected' : '') . '>PS</option>';
                                                        }
                                                        if ($isAdmin || !$isAudit) {
                                                            echo '<option value="SA" ' . ($plan['nature_constat'] == 'SA' ? 'selected' : '') . '>SA</option>';
                                                            echo '<option value="AA" ' . ($plan['nature_constat'] == 'AA' ? 'selected' : '') . '>AA</option>';
                                                        }
                                                        if ($isAudit && !$isAdmin) {
                                                            echo '<option value="NC" ' . ($plan['nature_constat'] == 'NC' ? 'selected' : '') . '>NC</option>';
                                                            echo '<option value="PA" ' . ($plan['nature_constat'] == 'PA' ? 'selected' : '') . '>PA</option>';
                                                            echo '<option value="PS" ' . ($plan['nature_constat'] == 'PS' ? 'selected' : '') . '>PS</option>';
                                                        }
                                                    ?>
                                                </select>
                                            <?php else: ?>
                                                <input type="hidden" name="nature_constat" value="<?php echo htmlspecialchars($plan['nature_constat'] ?? ''); ?>">
                                                <div class="field-readonly">
                                                    <?php echo htmlspecialchars($plan['nature_constat'] ?? ''); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="form-group">
                                            <label class="required-field">Description du constat:</label>
                                            <textarea name="description_constat" class="form-control" rows="6" required><?php echo htmlspecialchars($plan['description_constat'] ?? ''); ?></textarea>
                                        </div>
                                    </div>
                                    <?php if ($isAdmin): ?>
                                    <div class="form-column">
                                        <!-- Sélecteur de mode Processus / Service -->
                                        <div class="form-group mb-3">
                                            <label class="font-weight-bold" style="color:#03224c;font-size:13.5px;">
                                                <i class="fas fa-sliders-h mr-2"></i>Mode de sélection
                                            </label>
                                            <div class="d-flex mt-2" style="gap:10px;">
                                                <label class="mode-select-card <?php echo $planMode==='processus'?'active':''; ?>"
                                                       id="modeCardP" onclick="setEditMode('processus')">
                                                    <input type="radio" name="edit_mode" value="processus"
                                                           <?php echo $planMode==='processus'?'checked':''; ?> style="display:none;">
                                                    <i class="fas fa-project-diagram mr-1"></i> Par Processus
                                                </label>
                                                <label class="mode-select-card <?php echo $planMode==='service'?'active':''; ?>"
                                                       id="modeCardS" onclick="setEditMode('service')">
                                                    <input type="radio" name="edit_mode" value="service"
                                                           <?php echo $planMode==='service'?'checked':''; ?> style="display:none;">
                                                    <i class="fas fa-building mr-1"></i> Par Service
                                                </label>
                                            </div>
                                        </div>

                                        <!-- ── PAR PROCESSUS ── -->
                                        <div id="blocProcStep1" style="display:<?php echo $planMode==='processus'?'block':'none'; ?>;">
                                            <div class="form-group">
                                                <label class="required-field">Processus concerné :</label>
                                                <div class="input-group-edit">
                                                    <select name="idprocessus" id="selectProcessus"
                                                            class="form-control select2-edit"
                                                            <?php echo $planMode==='processus'?'required':''; ?>>
                                                        <option value="">Sélectionner un processus</option>
                                                        <?php foreach ($processus as $proc): ?>
                                                            <option value="<?php echo htmlspecialchars($proc['idprocessus'] ?? ''); ?>"
                                                                    data-codeprocessus="<?php echo htmlspecialchars($proc['codeprocessus'] ?? ''); ?>"
                                                                    data-piloteprocessus="<?php echo htmlspecialchars($proc['piloteprocessus'] ?? ''); ?>"
                                                                    data-nomprocessus="<?php echo htmlspecialchars($proc['nomprocessus'] ?? ''); ?>"
                                                                    <?php echo ($plan['idprocessus'] == $proc['idprocessus']) ? 'selected' : ''; ?>>
                                                                <?php echo htmlspecialchars($proc['codeprocessus'] ?? ''); ?>-
                                                                <?php echo htmlspecialchars($proc['nomprocessus'] ?? ''); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="button" class="btn btn-add-edit" data-target="#modalProcessus">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label>Code Processus :</label>
                                                <input type="text" id="inputCodeProcessus" class="form-control readonly-field" readonly
                                                       value="<?php echo htmlspecialchars($plan['codeprocessus'] ?? ''); ?>">
                                            </div>
                                            <div class="form-group">
                                                <label>Pilote Processus :</label>
                                                <input type="text" id="inputPiloteProcessus" class="form-control readonly-field" readonly
                                                       value="<?php echo htmlspecialchars($plan['piloteprocessus'] ?? ''); ?>">
                                            </div>
                                        </div>

                                        <!-- ── PAR SERVICE ── -->
                                        <div id="blocSvcStep1" style="display:<?php echo $planMode==='service'?'block':'none'; ?>;animation:fadeIn .3s ease;">
                                            <div class="form-group">
                                                <label class="required-field">
                                                    <i class="fas fa-building mr-1 text-primary"></i>Service concerné :
                                                </label>
                                                <select id="selectServiceStep1" class="form-control select2-edit"
                                                        <?php echo $planMode==='service'?'required':''; ?>
                                                        onchange="onServiceStep1Change(this)">
                                                    <option value="">Sélectionner un service</option>
                                                    <?php foreach ($services_form as $sv): ?>
                                                    <option value="<?php echo $sv['codeserv']; ?>"
                                                            data-abrev="<?php echo htmlspecialchars($sv['abrevserv']); ?>"
                                                            data-lib="<?php echo htmlspecialchars($sv['libserv']); ?>"
                                                            <?php echo ($codeservDirect == $sv['codeserv']) ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($sv['abrevserv'].' - '.$sv['libserv']); ?>
                                                    </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="alert alert-info mt-2" style="font-size:13px;padding:10px 14px;border-radius:8px;">
                                                <i class="fas fa-info-circle mr-2"></i>
                                                Le PAC sera rattaché directement à ce service, sans processus associé.
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="navigation-buttons">
                                <div></div>
                                <div class="button-group">
                                    <button type="button" class="btn btn-primary" onclick="validateStep(1)">
                                        Suivant <i class="fas fa-arrow-right ml-1"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Étape 2: Corrections (uniquement pour NC et si startStep <= 2 et showStep2) -->
                        <?php if ($showStep2 && $startStep <= 2): ?>
                        <div class="form-step" id="step2-content" style="display: <?php echo ($startStep == 2) ? 'block' : 'none'; ?>;">
                            <div class="form-section form-section-step2">
                                <h5><i class="fas fa-tools mr-2"></i>Étape 2: Corrections en cas de NC</h5>
                                <div class="form-columns-container">
                                    <div class="form-column">
                                        <div class="form-group">
                                            <label>Correction:</label>
                                            <textarea name="correction" class="form-control" rows="3"><?php echo htmlspecialchars($plan['correction'] ?? ''); ?></textarea>
                                        </div>
                                        <div class="form-group">
                                            <label>Délai de correction:</label>
                                            <input type="date" name="delai_correction" class="form-control" value="<?php echo htmlspecialchars($delai_correction ?? ''); ?>">
                                        </div>
                                    </div>
                                </div>
                                <div class="alert alert-info text-center">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    <strong>Ces champs sont spécifiques aux Non-Conformités (NC)</strong>
                                </div>
                            </div>
                            <div class="navigation-buttons">
                                <div class="button-group">
                                    <button type="button" class="btn btn-secondary" onclick="prevStep(1)">
                                        <i class="fas fa-arrow-left mr-1"></i> Précédent
                                    </button>
                                    <button type="button" class="btn btn-primary" onclick="validateStep(2)">
                                        Suivant <i class="fas fa-arrow-right ml-1"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Étape 3: Analyse (uniquement pour NC et si startStep <= 3 et showStep3) -->
                        <?php if ($showStep3 && $startStep <= 3): ?>
                        <div class="form-step" id="step3-content" style="display: <?php echo ($startStep == 3) ? 'block' : 'none'; ?>;">
                            <div class="form-section">
                                <h5><i class="fas fa-chart-bar mr-2"></i>Étape 3: Analyse</h5>
                                <div class="form-columns-container">
                                    <div class="form-column">
                                        <div class="form-group">
                                            <label class="required-field">Impact du constat:</label>
                                            <textarea name="impact_constat" class="form-control" rows="4" required><?php echo htmlspecialchars($plan['impact_constat'] ?? ''); ?></textarea>
                                        </div>
                                    </div>
                                    <div class="form-column">
                                        <div class="form-group">
                                            <label class="required-field">Causes du constat:</label>
                                            <textarea name="causes_constat" class="form-control" rows="4" required><?php echo htmlspecialchars($plan['causes_constat'] ?? ''); ?></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="navigation-buttons">
                                <div class="button-group">
                                    <?php if ($showStep2 && $startStep <= 2): ?>
                                    <button type="button" class="btn btn-secondary" onclick="prevStep(2)">
                                        <i class="fas fa-arrow-left mr-1"></i> Précédent
                                    <?php else: ?>
                                    <button type="button" class="btn btn-secondary" onclick="prevStep(1)">
                                        <i class="fas fa-arrow-left mr-1"></i> Précédent
                                    <?php endif; ?>
                                    </button>
                                    <button type="button" class="btn btn-primary" onclick="validateStep(3)">
                                        Suivant <i class="fas fa-arrow-right ml-1"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Étape 4: Traitements (sauf si startStep > 4) -->
                        <?php if ($startStep <= 4): ?>
                        <div class="form-step" id="step4-content" style="display: <?php echo ($startStep == 4) ? 'block' : 'none'; ?>;">
                            <div class="form-section">
                                <h5><i class="fas fa-cogs mr-2"></i>Étape 4: Traitements 
                                    <span id="modeIndicator" class="mode-indicator mode-single">Mode simple</span>
                                </h5>
                                
                                <?php if ($startStep <= 4): ?>
                                <div class="multiple-actions-notice">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    <?php if ($canAddMultiple): ?>
                                        <strong>Mode actions multiples disponible</strong> - Vous pouvez ajouter plusieurs lignes d'actions correctives en cliquant sur le bouton ci-dessous.
                                    <?php else: ?>
                                        <strong>Mode actions multiples non disponible</strong> - Le mode multiple nécessite que le plan original ait les champs obligatoires renseignés.
                                    <?php endif; ?>
                                    <div class="mode-switcher">
                                        <button type="button" class="btn-switch-mode" id="switchModeBtn" <?php echo !$canAddMultiple ? 'disabled' : ''; ?>>
                                            <i class="fas fa-plus-circle mr-2"></i>Passer en mode actions multiples
                                        </button>
                                    </div>
                                    
                                    <?php if (!$hasRequiredFieldsForMultiple): ?>
                                    <div class="missing-fields-alert mt-3">
                                        <i class="fas fa-exclamation-triangle mr-2"></i>
                                        <strong>Le mode actions multiples nécessite que le plan original ait les champs suivants renseignés :</strong>
                                        <ul>
                                            <?php if (empty($plan['actions_correctives'])): ?>
                                            <li class="field-invalid">Actions correctives/Correction</li>
                                            <?php else: ?>
                                            <li class="field-valid">✓ Actions correctives/Correction</li>
                                            <?php endif; ?>
                                            
                                            <?php if (empty($plan['idresponsable'])): ?>
                                            <li class="field-invalid">Responsable de l'action</li>
                                            <?php else: ?>
                                            <li class="field-valid">✓ Responsable de l'action</li>
                                            <?php endif; ?>
                                            
                                            <?php if (empty($plan['date_fin_prevue']) || $plan['date_fin_prevue'] == '0000-00-00' || $plan['date_fin_prevue'] == '00/00/0000'): ?>
                                            <li class="field-invalid">Date de fin prévue</li>
                                            <?php else: ?>
                                            <li class="field-valid">✓ Date de fin prévue</li>
                                            <?php endif; ?>
                                        </ul>
                                        <p class="mb-0">Veuillez remplir ces champs en mode simple avant de pouvoir utiliser le mode multiple.</p>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Informations du plan original -->
                                <div class="plan-original-info" id="originalPlanInfo">
                                    <h6><i class="fas fa-info-circle mr-2"></i>Plan original (ID: <?php echo $plan['idpac']; ?>)</h6>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p><strong>Statut:</strong> <span class="badge badge-info"><?php echo htmlspecialchars($plan['statut']); ?></span></p>
                                            <p><strong>Date mise en œuvre:</strong> <?php echo $date_mise_en_oeuvre_renseignee ? date('d/m/Y', strtotime($plan['date_mise_en_oeuvre'])) : 'Non renseignée'; ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <p><strong>Actions correctives:</strong> <?php echo strlen($plan['actions_correctives'] ?? '') > 100 ? substr(htmlspecialchars($plan['actions_correctives']), 0, 100) . '...' : htmlspecialchars($plan['actions_correctives'] ?? ''); ?></p>
                                            <p><strong>Responsable:</strong> <?php echo htmlspecialchars($plan['responsable'] ?? ''); ?></p>
                                        </div>
                                    </div>
                                </div>
                                
                                <?php if (!in_array($plan['nature_constat'], ['SA', 'PA', 'PS', 'AA'])): ?>
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    Les champs marqués d'un <span style="color:red;font-weight:bold">*</span> sont obligatoires
                                </div>
                                <?php endif; ?>
                                
                                <?php if ($date_mise_en_oeuvre_renseignee): ?>
                                <div class="date-mise-oeuvre-success">
                                    <i class="fas fa-check-circle mr-2"></i>
                                    <strong>La date de mise en œuvre est renseignée.</strong><br>
                                    Statut actuel: <strong><?php echo htmlspecialchars($plan['statut'] ?? ''); ?></strong>
                                </div>
                                <?php if ($date_evaluation): ?>
                                <div class="evaluation-date-info">
                                    <i class="fas fa-calendar-alt mr-2"></i>
                                    <strong>Date d'évaluation de l'efficacité:</strong> <?php echo date('d/m/Y', strtotime($date_evaluation)); ?>
                                    <?php if (!$isAdmin && isset($canEvaluate) && !$canEvaluate): ?>
                                    <br><small>L'évaluation sera possible à partir de cette date.</small>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                <?php else: ?>
                                <div class="date-mise-oeuvre-info">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    <strong>La date de mise en œuvre n'est pas encore renseignée.</strong><br>
                                    Le statut sera automatiquement mis à jour "Terminé" lorsque la date de mise en œuvre sera renseignée par la Qualité.
                                </div>
                                <?php endif; ?>
                                
                                <!-- Section Actions Correctives (Mode Simple) -->
                                <div id="simple-mode-section">
                                    <div class="form-columns-container">
                                        <div class="form-column">
                                            <?php if (!in_array($plan['nature_constat'], ['SA', 'PA', 'PS', 'AA'])): ?>
                                            <!-- Pour les NC, on n'a pas de champ caché impact_constat ici car il est à l'étape 3 -->
                                            <?php else: ?>
                                            <!-- Pour les non-NC, on met un champ caché pour impact_constat car l'étape 3 n'est pas affichée -->
                                            <input type="hidden" name="impact_constat" value="<?php echo htmlspecialchars($plan['impact_constat'] ?? ''); ?>">
                                            <?php endif; ?>
                                            
                                            <div class="form-group">
                                                <label class="required-field">Actions correctives/Correction:</label>
                                                <textarea name="actions_correctives" id="actions_correctives" class="form-control" rows="3" required><?php echo htmlspecialchars($plan['actions_correctives'] ?? ''); ?></textarea>
                                            </div>
                                            <?php if (!$isAdmin): ?>
                                            <!-- Sélecteur Par Processus / Par Service — PowerUser (Step 4) -->
                                            <div class="form-group mb-3">
                                                <label class="font-weight-bold" style="color:#03224c;font-size:13.5px;">
                                                    <i class="fas fa-sliders-h mr-2"></i>Mode de sélection
                                                </label>
                                                <div class="d-flex mt-2" style="gap:10px;">
                                                    <label class="mode-select-card <?php echo $planMode==='processus'?'active':''; ?>"
                                                           id="modeCardPU4" onclick="setEditModeUser('processus')">
                                                        <input type="radio" name="edit_mode_u" value="processus"
                                                               <?php echo $planMode==='processus'?'checked':''; ?> style="display:none;">
                                                        <i class="fas fa-project-diagram mr-1"></i> Par Processus
                                                    </label>
                                                    <label class="mode-select-card <?php echo $planMode==='service'?'active':''; ?>"
                                                           id="modeCardSU4" onclick="setEditModeUser('service')">
                                                        <input type="radio" name="edit_mode_u" value="service"
                                                               <?php echo $planMode==='service'?'checked':''; ?> style="display:none;">
                                                        <i class="fas fa-building mr-1"></i> Par Service
                                                    </label>
                                                </div>
                                            </div>

                                            <!-- ── PAR PROCESSUS (PowerUser) ── -->
                                            <div id="blocProcUserStep4" style="display:<?php echo $planMode==='processus'?'block':'none'; ?>;">
                                                <div class="form-group">
                                                    <label class="required-field">Processus concerné :</label>
                                                    <div class="input-group-edit">
                                                        <select name="idprocessus" id="selectProcessusUser"
                                                                class="form-control select2-edit"
                                                                <?php echo $planMode==='processus'?'required':''; ?>>
                                                            <option value="">Sélectionner un processus</option>
                                                            <?php foreach ($processus as $proc): ?>
                                                                <option value="<?php echo htmlspecialchars($proc['idprocessus'] ?? ''); ?>"
                                                                        data-codeprocessus="<?php echo htmlspecialchars($proc['codeprocessus'] ?? ''); ?>"
                                                                        data-piloteprocessus="<?php echo htmlspecialchars($proc['piloteprocessus'] ?? ''); ?>"
                                                                        <?php echo ($plan['idprocessus'] == $proc['idprocessus']) ? 'selected' : ''; ?>>
                                                                    <?php echo htmlspecialchars($proc['codeprocessus'] ?? ''); ?>-
                                                                    <?php echo htmlspecialchars($proc['nomprocessus'] ?? ''); ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button type="button" class="btn btn-add-edit" data-target="#modalProcessus">
                                                            <i class="fas fa-plus"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                                <div class="form-group">
                                                    <label>Code Processus :</label>
                                                    <input type="text" id="inputCodeProcessusUser" class="form-control readonly-field" readonly
                                                           value="<?php echo htmlspecialchars($plan['codeprocessus'] ?? ''); ?>">
                                                </div>
                                                <div class="form-group">
                                                    <label>Pilote Processus :</label>
                                                    <input type="text" id="inputPiloteProcessusUser" class="form-control readonly-field" readonly
                                                           value="<?php echo htmlspecialchars($plan['piloteprocessus'] ?? ''); ?>">
                                                </div>
                                            </div>

                                            <!-- ── PAR SERVICE (PowerUser) — service verrouillé sur le sien ── -->
                                            <div id="blocSvcUserStep4" style="display:<?php echo $planMode==='service'?'block':'none'; ?>;animation:fadeIn .3s ease;">
                                                <div class="form-group">
                                                    <label>
                                                        <i class="fas fa-building mr-1 text-primary"></i>Votre service :
                                                    </label>
                                                    <!-- Hidden codeserv_direct déjà déclaré plus haut dans le formulaire -->
                                                    <div class="form-control readonly-field"
                                                         style="background:#e9ecef;color:#495057;font-weight:600;height:auto;padding:10px 14px;">
                                                        <i class="fas fa-building mr-2 text-warning"></i>
                                                        <?php
                                                        // Afficher le service du plan (s'il est par service) ou le service de l'utilisateur
                                                        $nomSvcAffiche = '';
                                                        $codeservAffiche = $codeservDirect > 0 ? $codeservDirect : $codeserv;
                                                        foreach ($services as $sv) {
                                                            if ($sv['codeserv'] == $codeservAffiche) {
                                                                $nomSvcAffiche = $sv['abrevserv'].' - '.$sv['libserv'];
                                                                break;
                                                            }
                                                        }
                                                        echo htmlspecialchars($nomSvcAffiche ?: 'Service #'.$codeservAffiche);
                                                        ?>
                                                    </div>
                                                    <small class="text-muted mt-1 d-block">
                                                        <i class="fas fa-lock mr-1"></i>Limité à votre service
                                                    </small>
                                                </div>
                                                <div class="alert alert-info mt-1" style="font-size:13px;padding:9px 13px;border-radius:8px;">
                                                    <i class="fas fa-info-circle mr-2"></i>
                                                    Le PAC sera rattaché directement à votre service, sans processus associé.
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                            <?php if ($isAdmin): ?>
                                            <!-- Affichage grisé du Processus/Service choisi à l'Étape 1 -->
                                            <div class="form-group" id="step4RattachBox">
                                                <label class="font-weight-bold" style="color:#03224c;font-size:13px;">
                                                    <i class="fas fa-link mr-2 text-secondary"></i>Rattachement
                                                    <small class="text-muted font-weight-normal ml-1">(défini à l'Étape 1)</small>
                                                </label>
                                                <!-- Affichage Par Processus -->
                                                <div id="step4ShowProc" style="display:<?php echo $planMode==='processus'?'block':'none'; ?>;">
                                                    <div class="form-control readonly-field d-flex align-items-center"
                                                         style="background:#e9ecef;color:#495057;font-weight:600;height:auto;padding:10px 14px;">
                                                        <i class="fas fa-project-diagram mr-2 text-primary" style="font-size:15px;"></i>
                                                        <span id="step4ProcLabel">
                                                            <?php
                                                            if (!empty($plan['codeprocessus']) && !empty($plan['nomprocessus'])):
                                                                echo htmlspecialchars($plan['codeprocessus'].'-'.$plan['nomprocessus']);
                                                            else:
                                                                echo '—';
                                                            endif;
                                                            ?>
                                                        </span>
                                                    </div>
                                                    <?php if (!empty($plan['piloteprocessus'])): ?>
                                                    <small class="text-muted mt-1 d-block">
                                                        <i class="fas fa-user mr-1"></i>Pilote : <?php echo htmlspecialchars($plan['piloteprocessus']); ?>
                                                    </small>
                                                    <?php endif; ?>
                                                </div>
                                                <!-- Affichage Par Service -->
                                                <div id="step4ShowSvc" style="display:<?php echo $planMode==='service'?'block':'none'; ?>;">
                                                    <div class="form-control readonly-field d-flex align-items-center"
                                                         style="background:#e9ecef;color:#495057;font-weight:600;height:auto;padding:10px 14px;">
                                                        <i class="fas fa-building mr-2 text-warning" style="font-size:15px;"></i>
                                                        <span id="step4SvcLabel">
                                                            <?php
                                                            echo !empty($abrevSvcPlan)
                                                                ? htmlspecialchars($abrevSvcPlan.' - '.$nomSvcPlan)
                                                                : '—';
                                                            ?>
                                                        </span>
                                                    </div>
                                                </div>
                                                <small class="text-info mt-1 d-block" style="font-size:11.5px;">
                                                    <i class="fas fa-arrow-left mr-1"></i>
                                                    Pour modifier : retourner à l'Étape 1
                                                </small>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="form-column">
                                            <div class="form-group">
                                                <label class="required-field">Responsable de l'action:</label>
                                                <div class="input-group-edit">
                                                    <select name="idresponsable" id="selectResponsable" class="form-control select2-edit" required>
                                                        <option value="">Sélectionner un responsable</option>
                                                        <?php foreach ($responsables as $resp): ?>
                                                            <option value="<?php echo htmlspecialchars($resp['idresponsable'] ?? ''); ?>"
                                                                    <?php echo ($plan['idresponsable'] == $resp['idresponsable']) ? 'selected' : ''; ?>>
                                                                <?php echo htmlspecialchars($resp['responsable'] ?? ''); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="button" class="btn btn-add-edit" data-target="#modalResponsable" title="Ajouter un nouveau responsable">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label>Collaborateurs:</label>
                                                <div class="input-group-edit">
                                                    <select name="collaborateurs" id="selectCollaborateurs" class="form-control select2-edit">
                                                        <option value="">Sélectionner des collaborateurs</option>
                                                        <?php foreach ($collaborateurs as $collab): ?>
                                                            <option value="<?php echo htmlspecialchars($collab['collaborateurs'] ?? ''); ?>"
                                                                    <?php echo ($plan['collaborateurs'] == $collab['collaborateurs']) ? 'selected' : ''; ?>>
                                                                <?php echo htmlspecialchars($collab['collaborateurs'] ?? ''); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="button" class="btn btn-add-edit" data-target="#modalCollaborateur" title="Ajouter un nouveau collaborateur">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label class="required-field">Date de fin prévue:</label>
                                                <input type="date" name="date_fin_prevue" id="date_fin_prevue" class="form-control <?php echo $date_fin_prevue_expiree ? 'date-readonly' : ''; ?>"
                                                       value="<?php echo htmlspecialchars($date_fin_prevue ?? ''); ?>" <?php echo $date_fin_prevue_expiree ? 'readonly' : ''; ?> required>
                                                <?php if ($date_fin_prevue_expiree): ?>
                                                <small class="form-text text-danger">
                                                    <i class="fas fa-exclamation-triangle"></i> Date expirée
                                                </small>
                                                <?php endif; ?>
                                            </div>
                                            <div class="form-group">
                                                <label>Date de report 1:</label>
                                                <input type="date" name="date_report_1" class="form-control <?php echo (!$date_fin_prevue_expiree || $date_report_1_expiree) ? 'date-readonly' : ''; ?>"
                                                       value="<?php echo htmlspecialchars($date_report_1 ?? ''); ?>" <?php echo (!$date_fin_prevue_expiree || $date_report_1_expiree) ? 'readonly' : ''; ?>>
                                                <?php if ($date_report_1_expiree): ?>
                                                <small class="form-text text-danger">
                                                    <i class="fas fa-exclamation-triangle"></i> Date expirée
                                                </small>
                                                <?php endif; ?>
                                                <?php if (!$date_fin_prevue_expiree): ?>
                                                <small class="date-info">
                                                    <i class="fas fa-info-circle"></i> Ce champ sera disponible après expiration de la date de fin prévue
                                                </small>
                                                <?php else: ?>
                                                <small class="date-info">
                                                    <i class="fas fa-info-circle"></i> Ce champ est disponible car la date de fin prévue est expirée
                                                </small>
                                                <?php endif; ?>
                                            </div>
                                            <div class="form-group">
                                                <label>Date de report 2:</label>
                                                <input type="date" name="date_report_2" class="form-control <?php echo (!$date_report_1_expiree || $date_report_2_expiree) ? 'date-readonly' : ''; ?>"
                                                       value="<?php echo htmlspecialchars($date_report_2 ?? ''); ?>" <?php echo (!$date_report_1_expiree || $date_report_2_expiree) ? 'readonly' : ''; ?>>
                                                <?php if ($date_report_2_expiree): ?>
                                                <small class="form-text text-danger">
                                                    <i class="fas fa-exclamation-triangle"></i> Date expirée
                                                </small>
                                                <?php endif; ?>
                                                <?php if (!$date_report_1_expiree): ?>
                                                <small class="date-info">
                                                    <i class="fas fa-info-circle"></i> Ce champ sera disponible après expiration de la date de report 1
                                                </small>
                                                <?php else: ?>
                                                <small class="date-info">
                                                    <i class="fas fa-info-circle"></i> Ce champ est disponible car la date de report 1 est expirée
                                                </small>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($isAdmin): ?>
                                            <div class="form-group">
                                                <label class="admin-date-label">Date de mise en œuvre:</label>
                                                <input type="date" name="date_mise_en_oeuvre" class="form-control admin-date-field"
                                                       value="<?php echo htmlspecialchars($date_mise_en_oeuvre ?? ''); ?>">
                                                <small class="form-text text-info">
                                                    <i class="fas fa-info-circle"></i> Le statut passera automatiquement à "Terminé" lorsque cette date sera renseignée
                                                </small>
                                            </div>
                                            <?php else: ?>
                                            <input type="hidden" name="date_mise_en_oeuvre" value="<?php echo htmlspecialchars($date_mise_en_oeuvre ?? ''); ?>">
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Section Actions Correctives Multiples -->
                                <div id="multiple-mode-section" class="hidden">
                                    <div class="alert alert-warning">
                                        <i class="fas fa-exclamation-triangle mr-2"></i>
                                        <strong>Mode actions multiples</strong> - Seules les nouvelles lignes ajoutées ci-dessous seront créées comme nouveaux plans. Le plan original reste inchangé.
                                    </div>
                                    
                                    <div class="actions-container" id="actionsContainer">
                                        <!-- Les nouvelles lignes seront ajoutées dynamiquement ici -->
                                    </div>
                                    
                                    <div class="btn-add-line-container">
                                        <button type="button" class="btn-add-line" id="addLineBtn">
                                            <i class="fas fa-plus"></i> Ajouter une nouvelle ligne d'action corrective
                                        </button>
                                    </div>
                                    
                                    <div class="alert alert-info mt-3">
                                        <i class="fas fa-info-circle mr-2"></i>
                                        <strong>Mode actions multiples activé</strong> - Chaque nouvelle ligne d'action corrective sera enregistrée comme un nouveau plan avec les mêmes données des étapes 1, 2 et 3. Le plan original reste inchangé.
                                    </div>
                                </div>
                                
                                <!-- Acceptation PAC -->
                                <?php if ($isAdmin): ?>
                                <div class="admin-only mt-4">
                                    <h6><i class="fas fa-check-circle mr-2"></i>Acceptation du PAC</h6>
                                    <div class="form-group">
                                        <label>Acceptation du PAC:</label>
                                        <div class="mb-2">
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="acceptation_pac" id="acceptationOui" value="Oui" <?php echo ($plan['acceptation_pac'] == 'Oui') ? 'checked' : ''; ?> onchange="toggleAcceptationFields()">
                                                <label class="form-check-label" for="acceptationOui">Oui</label>
                                            </div>
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="acceptation_pac" id="acceptationNon" value="Non" <?php echo ($plan['acceptation_pac'] == 'Non') ? 'checked' : ''; ?> onchange="toggleAcceptationFields()">
                                                <label class="form-check-label" for="acceptationNon">Non</label>
                                            </div>
                                        </div>
                                        <?php if ($plan['acceptation_pac'] == 'Oui'): ?>
                                        <div id="acceptation-reminder" class="notification-alert" style="display: block;">
                                            <i class="fas fa-exclamation-triangle mr-2"></i>
                                            Rappel : Informer le pilote du processus que son PAC a été accepté
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <div id="commentaire-refus-section" class="conditional-field" style="display: <?php echo ($plan['acceptation_pac'] == 'Non') ? 'block' : 'none'; ?>;">
                                        <div class="form-group">
                                            <label>Commentaire de refus:</label>
                                            <textarea name="comater_acceptation_pac" class="form-control commentaire-refus" rows="2"><?php echo htmlspecialchars($plan['comater_acceptation_pac'] ?? ''); ?></textarea>
                                        </div>
                                    </div>
                                </div>
                                <?php else: ?>
                                <div class="form-group">
                                    <label>Acceptation du PAC:</label>
                                    <div class="mb-2">
                                        <?php if ($plan['acceptation_pac'] == 'Oui'): ?>
                                            <span class="badge badge-success">Accepté</span>
                                        <?php elseif ($plan['acceptation_pac'] == 'Non'): ?>
                                            <span class="badge badge-danger">Refusé</span>
                                            <?php if (!empty($plan['comater_acceptation_pac'])): ?>
                                            <div class="mt-2">
                                                <label>Commentaire de refus:</label>
                                                <textarea class="form-control commentaire-refus" rows="2" readonly><?php echo htmlspecialchars($plan['comater_acceptation_pac'] ?? ''); ?></textarea>
                                            </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge badge-warning">En attente</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <div id="preuves-section" class="conditional-field" style="display: <?php echo ($plan['acceptation_pac'] == 'Oui') ? 'block' : 'none'; ?>;">
                                    <div class="form-group">
                                        <label>La preuve est-elle disponible sur le serveur ?</label>
                                        <div>
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="ref_preuve_dispo_server" id="preuveOui" value="Oui"
                                                    <?php echo ($plan['ref_preuve_dispo_server'] == 'Oui') ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="preuveOui">Oui</label>
                                            </div>
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="ref_preuve_dispo_server" id="preuveNon" value="Non"
                                                    <?php echo ($plan['ref_preuve_dispo_server'] == 'Non') ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="preuveNon">Non</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label>Référence des preuves de mise en œuvre:</label>
                                        <textarea name="ref_preuves_mise_en_oeuvre" class="form-control" rows="2"><?php echo htmlspecialchars($plan['ref_preuves_mise_en_oeuvre'] ?? ''); ?></textarea>
                                    </div>
                                </div>
                            </div>

                            
                            <div class="navigation-buttons">
                                <div class="button-group">
                                    <?php if ($showStep3 && $startStep <= 3): ?>
                                    <button type="button" class="btn btn-secondary" onclick="prevStep(3)">
                                        <i class="fas fa-arrow-left mr-1"></i> Précédent
                                    </button>
                                    <?php elseif ($showStep2 && $startStep <= 2): ?>
                                    <button type="button" class="btn btn-secondary" onclick="prevStep(2)">
                                        <i class="fas fa-arrow-left mr-1"></i> Précédent
                                    </button>
                                    <?php else: ?>
                                    <button type="button" class="btn btn-secondary" onclick="prevStep(1)">
                                        <i class="fas fa-arrow-left mr-1"></i> Précédent
                                    </button>
                                    <?php endif; ?>
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-save"></i> Enregistrer
                                    </button>
                                    <?php if ($date_mise_en_oeuvre_renseignee): ?>
                                    <button type="button" class="btn btn-primary" onclick="validateStep4()">
                                        Suivant <i class="fas fa-arrow-right ml-1"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Étape 5: Clôture (si startStep == 5) -->
                        <?php if ($startStep == 5): ?>
                        <div class="form-step" id="step5-content">
                            <div class="form-section">
                                <h5><i class="fas fa-flag-checkered mr-2"></i>Étape 5: Clôture</h5>
                                
                                <?php if ($date_mise_en_oeuvre_renseignee && $date_evaluation): ?>
                                <div class="evaluation-date-info">
                                    <i class="fas fa-calendar-check mr-2"></i>
                                    <strong>Date d'évaluation de l'efficacité:</strong> <?php echo date('d/m/Y', strtotime($date_evaluation)); ?>
                                    <?php 
                                    $now = new DateTime();
                                    $eval_date = new DateTime($date_evaluation);
                                    if ($now >= $eval_date): ?>
                                        <span class="badge badge-success ml-2">Évaluation disponible</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning ml-2">Évaluation bientôt disponible</span>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                
                                <div class="form-columns-container">
                                    <div class="form-column">
                                        <div class="form-group">
                                            <label>Action efficace:</label>
                                            <div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="radio" name="action_efficace" id="actionEfficaceOui" value="Oui" <?php echo ($plan['action_efficace'] == 'Oui') ? 'checked' : ''; ?> onchange="toggleCritereVerification()">
                                                    <label class="form-check-label" for="actionEfficaceOui">Oui</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="radio" name="action_efficace" id="actionEfficaceNon" value="Non" <?php echo ($plan['action_efficace'] == 'Non') ? 'checked' : ''; ?> onchange="toggleCritereVerification()">
                                                    <label class="form-check-label" for="actionEfficaceNon">Non</label>
                                                </div>
                                            </div>
                                        </div>
                                        <div id="critere-verification-field" class="form-group conditional-field" style="display: <?php echo ($plan['action_efficace'] == 'Oui') ? 'block' : 'none'; ?>;">
                                            <label>Critère de vérification de l'efficacité:</label>
                                            <textarea name="critere_verification" class="form-control" rows="3"><?php echo htmlspecialchars($plan['critere_verification'] ?? ''); ?></textarea>
                                        </div>
                                        <div class="form-group">
                                            <label>Statut:</label>
                                            <select name="statut" class="form-control select2-edit" id="statutSelect">
                                                <option value="Ouvert" <?php echo ($plan['statut'] == 'Ouvert') ? 'selected' : ''; ?>>Ouvert</option>
                                                <option value="En cours" <?php echo ($plan['statut'] == 'En cours') ? 'selected' : ''; ?>>En cours</option>
                                                <option value="Terminé" <?php echo ($plan['statut'] == 'Terminé') ? 'selected' : ''; ?>>Terminé</option> 
                                                <option value="Annulé" <?php echo ($plan['statut'] == 'Annulé') ? 'selected' : ''; ?>>Annulé</option>
                                                <option value="Suspendue" <?php echo ($plan['statut'] == 'Suspendue') ? 'selected' : ''; ?>>Suspendue</option>
                                                <!-- <option value="Clôturé" <?php echo ($plan['statut'] == 'Clôturé') ? 'selected' : ''; ?>>Clôturé</option> -->
                                            </select>
                                        </div>
                                        <?php if ($isAdmin): ?>
                                        <div class="form-group">
                                            <label class="admin-date-label">Date de vérification de l'efficacité:</label>
                                            <input type="date" name="date_verification_efficacite" class="form-control admin-date-field"
                                                   value="<?php echo htmlspecialchars($date_verification_efficacite ?? ''); ?>">
                                            <small class="form-text text-info">
                                                <i class="fas fa-info-circle"></i> Le statut passera automatiquement à "Clôturé" lorsque cette date sera renseignée
                                            </small>
                                        </div>
                                        <?php else: ?>
                                        <input type="hidden" name="date_verification_efficacite" value="<?php echo htmlspecialchars($date_verification_efficacite ?? ''); ?>">
                                        <?php endif; ?>
                                    </div>
                                    <div class="form-column">
                                        <div class="form-group">
                                            <label>Nouveau risque ou opportunité a t-il(elle) été identifié ?</label>
                                            <div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="radio" name="nouveaux_risques_opportunites" id="nouveauxRisquesOui" value="Oui" <?php echo ($plan['nouveaux_risques_opportunites'] == 'Oui') ? 'checked' : ''; ?> onchange="toggleNouveauRisque()">
                                                    <label class="form-check-label" for="nouveauxRisquesOui">Oui</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="radio" name="nouveaux_risques_opportunites" id="nouveauxRisquesNon" value="Non" <?php echo ($plan['nouveaux_risques_opportunites'] == 'Non') ? 'checked' : ''; ?> onchange="toggleNouveauRisque()">
                                                    <label class="form-check-label" for="nouveauxRisquesNon">Non</label>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div id="nouveau-risque-field" class="form-group conditional-field" style="display: <?php echo ($plan['nouveaux_risques_opportunites'] == 'Oui') ? 'block' : 'none'; ?>;">
                                            <label>Nouveau risque identifié:</label>
                                            <textarea name="nouvo_risque" class="form-control" rows="3"><?php echo htmlspecialchars($plan['nouvo_risque'] ?? ''); ?></textarea>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Commentaire:</label>
                                            <textarea name="commentaire" class="form-control" rows="3"><?php echo htmlspecialchars($plan['commentaire'] ?? ''); ?></textarea>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="admin-only mt-4">
                                    <h6><i class="fas fa-info-circle mr-2"></i>Informations du PAC</h6>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p><strong>Acceptation PAC:</strong> 
                                                <?php if ($plan['acceptation_pac'] == 'Oui'): ?>
                                                    <span class="badge badge-success">Accepté</span>
                                                <?php elseif ($plan['acceptation_pac'] == 'Non'): ?>
                                                    <span class="badge badge-danger">Refusé</span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">En attente</span>
                                                <?php endif; ?>
                                            </p>
                                            <?php if (!empty($plan['comater_acceptation_pac'])): ?>
                                            <p><strong>Commentaire acceptation:</strong> <?php echo htmlspecialchars($plan['comater_acceptation_pac']); ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <div class="col-md-6">
                                            <p><strong>Date mise en œuvre:</strong> <?php echo $date_mise_en_oeuvre_renseignee ? date('d/m/Y', strtotime($plan['date_mise_en_oeuvre'])) : 'Non renseignée'; ?></p>
                                            <p><strong>Statut actuel:</strong> <span class="badge badge-info"><?php echo htmlspecialchars($plan['statut']); ?></span></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="navigation-buttons">
                                <div class="button-group">
                                    <?php if (!$date_mise_en_oeuvre_renseignee || $isAdmin): ?>
                                    <button type="button" class="btn btn-secondary" onclick="prevStep(4)">
                                        <i class="fas fa-arrow-left mr-1"></i> Précédent
                                    </button>
                                    <?php endif; ?>
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-save"></i> Enregistrer les modifications
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</div>
<?php include("pied.php"); ?>
<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- SweetAlert2 JS -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<!-- Select2 JS -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function() {
    // Déclarer les variables pour JavaScript
    const isAdmin = <?php echo $isAdmin ? 'true' : 'false'; ?>;
    const startStep = <?php echo $startStep; ?>;
    const natureIsNC = <?php echo ($plan['nature_constat'] == 'NC') ? 'true' : 'false'; ?>;
    const showStep2 = <?php echo $showStep2 ? 'true' : 'false'; ?>;
    const showStep3 = <?php echo $showStep3 ? 'true' : 'false'; ?>;
    const pacAccepted = <?php echo $pacAccepted ? 'true' : 'false'; ?>;
    const dateMiseEnOeuvreRenseignee = <?php echo $date_mise_en_oeuvre_renseignee ? 'true' : 'false'; ?>;
    const canEvaluate = <?php echo isset($canEvaluate) && $canEvaluate ? 'true' : 'false'; ?>;
    const canAddMultiple = <?php echo $canAddMultiple ? 'true' : 'false'; ?>;
    const hasRequiredFieldsForMultiple = <?php echo $hasRequiredFieldsForMultiple ? 'true' : 'false'; ?>;
    
    let actionLineCounter = 0;
    let isMultipleMode = false;

    // Initialiser Select2 pour les listes déroulantes
    $('.select2-edit').select2({
        width: '100%',
        placeholder: "Rechercher...",
        allowClear: true
    });

    // ═══ CSS pills mode-select-card ══════════════════════════
    if (!document.getElementById('modeCardCSS')) {
        var s = document.createElement('style');
        s.id = 'modeCardCSS';
        s.textContent =
            '.mode-select-card{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:20px;cursor:pointer;font-size:13px;font-weight:600;border:2px solid #dee2e6;background:#fff;color:#555;transition:all .2s;margin:0;}'
            +'.mode-select-card:hover{border-color:#03224c;color:#03224c;}'
            +'.mode-select-card.active{border-color:#03224c;background:#03224c;color:#fff;box-shadow:0 4px 12px rgba(3,34,76,.25);}';
        document.head.appendChild(s);
    }

    // ═══ Quand le select service de Step 1 change ══════════
    window.onServiceStep1Change = function(sel) {
        var hid = document.getElementById('hidCodesrvDirect');
        if (hid) hid.value = sel.value;
        // Mettre à jour l'affichage Step 4
        var opt = sel.options[sel.selectedIndex];
        var abrev = opt ? (opt.getAttribute('data-abrev') || '') : '';
        var lib   = opt ? (opt.getAttribute('data-lib')   || '') : '';
        var lbl   = document.getElementById('step4SvcLabel');
        if (lbl) lbl.textContent = abrev && lib ? (abrev + ' - ' + lib) : (opt ? opt.textContent.trim() : '—');
    };

    // ═══ setEditModeUser — PowerUser Step 4 ═══════════════
    window.setEditModeUser = function(mode) {
        var cP  = document.getElementById('modeCardPU4');
        var cS  = document.getElementById('modeCardSU4');
        var bP  = document.getElementById('blocProcUserStep4');
        var bS  = document.getElementById('blocSvcUserStep4');
        var selP = document.getElementById('selectProcessusUser');
        var hid  = document.getElementById('hidCodesrvDirect');

        if (cP) cP.classList.toggle('active', mode === 'processus');
        if (cS) cS.classList.toggle('active', mode === 'service');

        if (mode === 'service') {
            if (bP) bP.style.display = 'none';
            if (bS) bS.style.display = 'block';
            if (selP) { selP.removeAttribute('required'); selP.value = ''; }
            // Affecter le service de l'utilisateur courant
            if (hid) hid.value = '<?php echo (int)$codeserv; ?>';
            // Si le plan était déjà rattaché à un service direct, utiliser celui-là
            <?php if ($codeservDirect > 0): ?>
            if (hid) hid.value = '<?php echo $codeservDirect; ?>';
            <?php endif; ?>
        } else {
            if (bP) bP.style.display = 'block';
            if (bS) bS.style.display = 'none';
            if (selP) selP.setAttribute('required', 'required');
            if (hid) hid.value = '';
        }
    };

    // ═══ setEditMode — Admin Step 1 ════════════════════════
    window.setEditMode = function(mode) {
        var cP = document.getElementById('modeCardP');
        var cS = document.getElementById('modeCardS');
        var bP = document.getElementById('blocProcStep1');
        var bS = document.getElementById('blocSvcStep1');
        var selP   = document.getElementById('selectProcessus');
        var selSvc = document.getElementById('selectServiceStep1');
        var hid    = document.getElementById('hidCodesrvDirect');

        if (cP) cP.classList.toggle('active', mode === 'processus');
        if (cS) cS.classList.toggle('active', mode === 'service');

        if (mode === 'service') {
            if (bP) bP.style.display = 'none';
            if (bS) bS.style.display = 'block';
            if (selP) { selP.removeAttribute('required'); selP.value = ''; }
            if (selSvc) {
                selSvc.setAttribute('required', 'required');
                // Sync immediate
                if (hid) hid.value = selSvc.value;
            }
            if (typeof $.fn.select2 !== 'undefined' && selSvc) {
                setTimeout(function () { $(selSvc).select2(); }, 80);
            }
        } else {
            if (bP) bP.style.display = 'block';
            if (bS) bS.style.display = 'none';
            if (selP) selP.setAttribute('required', 'required');
            if (selSvc) selSvc.removeAttribute('required');
            if (hid) hid.value = '';
        }
        // Mettre à jour l'affichage grisé de Step 4
        updateStep4Display(mode);
    };

    // ═══ Mettre à jour l'affichage grisé Step 4 ═══════════
    function updateStep4Display(mode) {
        var showP  = document.getElementById('step4ShowProc');
        var showS  = document.getElementById('step4ShowSvc');
        if (!showP || !showS) return;

        if (mode === 'processus') {
            showP.style.display = 'block';
            showS.style.display = 'none';
            // Lire le processus sélectionné dans Step 1
            var selP = document.getElementById('selectProcessus');
            if (selP && selP.value) {
                var opt = selP.options[selP.selectedIndex];
                var code = opt.getAttribute('data-codeprocessus') || '';
                var nom  = opt.getAttribute('data-nomprocessus')  || opt.textContent.trim().replace(/\s+/g,' ').replace(/- /,'');
                var pilote = opt.getAttribute('data-piloteprocessus') || '';
                var lbl = document.getElementById('step4ProcLabel');
                if (lbl) lbl.textContent = code ? (code + '-' + nom) : nom;
            }
        } else {
            showP.style.display = 'none';
            showS.style.display = 'block';
            // Lire le service sélectionné dans Step 1
            var selSvc = document.getElementById('selectServiceStep1');
            if (selSvc && selSvc.value) {
                var optS = selSvc.options[selSvc.selectedIndex];
                var abrev = optS.getAttribute('data-abrev') || '';
                var lib   = optS.getAttribute('data-lib')   || '';
                var lbl = document.getElementById('step4SvcLabel');
                if (lbl) lbl.textContent = abrev && lib ? (abrev + ' - ' + lib) : optS.textContent.trim();
            }
        }
    }

    // ═══ Gestion automatique des champs liés
    function updateLinkedFields() {
        const selectedOrigine = $('#selectOrigine').find('option:selected');
        $('#inputCodeSource').val(selectedOrigine.data('code-source') || '');
        const selectedProcessus = $('#selectProcessus').find('option:selected');
        $('#inputCodeProcessus').val(selectedProcessus.data('codeprocessus') || '');
        $('#inputPiloteProcessus').val(selectedProcessus.data('piloteprocessus') || '');
        const selectedProcessusUser = $('#selectProcessusUser').find('option:selected');
        $('#inputCodeProcessusUser').val(selectedProcessusUser.data('codeprocessus') || '');
        $('#inputPiloteProcessusUser').val(selectedProcessusUser.data('piloteprocessus') || '');
    }

    // Mettre à jour les champs au chargement
    updateLinkedFields();

    // Mettre à jour les champs lors des changements
    $('#selectOrigine, #selectProcessus, #selectProcessusUser').on('change', updateLinkedFields);

    // Mettre à jour l'affichage Step 4 quand le processus Step 1 change
    $('#selectProcessus').on('change', function() {
        var currentMode = document.getElementById('modeCardP') &&
                          document.getElementById('modeCardP').classList.contains('active')
                          ? 'processus' : 'service';
        updateStep4Display(currentMode);
    });

    // Fonction pour créer une nouvelle ligne d'action (VIDE)
    function createActionLine(lineNumber) {
        const actionsContainer = $('#actionsContainer');
        
        const newLine = $(`
            <div class="action-line empty-line" id="action-line-${lineNumber}" data-line="${lineNumber}">
                <div class="action-line-header">
                    <div class="action-line-number">Nouveau plan #${lineNumber}</div>
                    <button type="button" class="btn-remove-line" onclick="removeActionLine(${lineNumber})">
                        <i class="fas fa-trash"></i> Supprimer
                    </button>
                </div>
                <div class="form-row">
                    <div class="form-group-full">
                        <label class="required-field">Actions correctives/Correction:</label>
                        <textarea name="actions_correctives_multi[]" class="form-control" rows="3" required placeholder="Saisir les actions correctives pour ce nouveau plan"></textarea>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group-half">
                        <label class="required-field">Responsable de l'action:</label>
                        <div class="input-group-edit">
                            <select name="idresponsable_multi[]" class="form-control select2-edit" required>
                                <option value="">Sélectionner un responsable</option>
                                <?php foreach ($responsables as $resp): ?>
                                    <option value="<?php echo htmlspecialchars($resp['idresponsable']); ?>">
                                        <?php echo htmlspecialchars($resp['responsable']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="btn btn-add-edit" data-target="#modalResponsable" title="Ajouter un nouveau responsable">
                                <i class="fas fa-plus"></i>
                            </button>
                        </div>
                    </div>
                    <div class="form-group-half">
                        <label>Collaborateurs pour cette action:</label>
                        <div class="input-group-edit">
                            <select name="collaborateurs_multi[]" class="form-control select2-edit">
                                <option value="">Sélectionner des collaborateurs</option>
                                <?php foreach ($collaborateurs as $collab): ?>
                                    <option value="<?php echo htmlspecialchars($collab['collaborateurs']); ?>">
                                        <?php echo htmlspecialchars($collab['collaborateurs']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="btn btn-add-edit" data-target="#modalCollaborateur" title="Ajouter un nouveau collaborateur">
                                <i class="fas fa-plus"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group-half">
                        <label class="required-field">Date de fin prévue:</label>
                        <input type="date" name="date_fin_prevue_multi[]" class="form-control" value="" required>
                    </div>
                </div>
            </div>
        `);
        
        actionsContainer.append(newLine);
        
        // Initialiser Select2 pour la nouvelle ligne
        newLine.find('.select2-edit').select2({
            width: '100%',
            placeholder: "Rechercher...",
            allowClear: true
        });
        
        return newLine;
    }
    
    // Fonction pour ajouter une nouvelle ligne d'action
    window.addActionLine = function() {
        actionLineCounter++;
        createActionLine(actionLineCounter);
        
        // Mettre à jour les champs cachés
        updateModeAndCount();
    };
    
    // Fonction pour supprimer une ligne d'action
    window.removeActionLine = function(lineNumber) {
        $(`#action-line-${lineNumber}`).remove();
        actionLineCounter--;
        
        // Renuméroter les lignes restantes
        $('.action-line').each(function(index) {
            const newLineNumber = index + 1;
            $(this).attr('data-line', newLineNumber);
            $(this).attr('id', 'action-line-' + newLineNumber);
            
            // Mettre à jour le numéro d'action
            $(this).find('.action-line-number').text('Nouveau plan #' + newLineNumber);
            
            // Mettre à jour la fonction onclick du bouton supprimer
            $(this).find('.btn-remove-line').attr('onclick', 'removeActionLine(' + newLineNumber + ')');
        });
        
        // Mettre à jour les champs cachés
        updateModeAndCount();
    };
    
    // Fonction pour mettre à jour le mode et le nombre de lignes
    function updateModeAndCount() {
        const modeInput = $('#modeInput');
        const countInput = $('#nombreLignesValidesInput');
        const modeIndicator = $('#modeIndicator');
        
        if (isMultipleMode) {
            modeInput.val('multiple');
            
            // Compter seulement les lignes valides (non vides)
            let validLinesCount = 0;
            $('.action-line').each(function() {
                const actionsField = $(this).find('textarea[name="actions_correctives_multi[]"]');
                const responsableField = $(this).find('select[name="idresponsable_multi[]"]');
                const dateField = $(this).find('input[name="date_fin_prevue_multi[]"]');
                
                if (actionsField.val().trim() && responsableField.val() && dateField.val()) {
                    validLinesCount++;
                }
            });
            
            countInput.val(validLinesCount);
            modeIndicator.text('Mode multiple (' + validLinesCount + ' nouvelles lignes)');
            modeIndicator.removeClass('mode-single').addClass('mode-multiple');
        } else {
            modeInput.val('simple');
            countInput.val(0);
            modeIndicator.text('Mode simple');
            modeIndicator.removeClass('mode-multiple').addClass('mode-single');
        }
    }
    
    // Fonction pour basculer entre les modes simple et multiple
    window.switchMode = function() {
        const simpleSection = $('#simple-mode-section');
        const multipleSection = $('#multiple-mode-section');
        const switchBtn = $('#switchModeBtn');
        const originalPlanInfo = $('#originalPlanInfo');
        
        if (!isMultipleMode) {
            // Vérifier si on peut passer en mode multiple
            if (!hasRequiredFieldsForMultiple) {
                Swal.fire({
                    icon: 'error',
                    title: 'Mode multiple non disponible',
                    html: 'Le mode actions multiples nécessite que le plan original ait les champs suivants renseignés :<br><br>' +
                          '• Actions correctives/Correction<br>' +
                          '• Responsable de l\'action<br>' +
                          '• Date de fin prévue<br><br>' +
                          'Veuillez remplir ces champs en mode simple avant de pouvoir utiliser le mode multiple.',
                    confirmButtonColor: '#03224c'
                });
                return;
            }
            
            // Passer en mode multiple
            isMultipleMode = true;
            
            // Réinitialiser le compteur et le conteneur
            actionLineCounter = 0;
            $('#actionsContainer').empty();
            
            // Basculer l'affichage
            simpleSection.hide();
            multipleSection.removeClass('hidden').show();
            originalPlanInfo.show();
            
            // Mettre à jour le bouton
            switchBtn.html('<i class="fas fa-minus-circle mr-2"></i>Revenir en mode simple');
            
            // Afficher notification
            Swal.fire({
                icon: 'info',
                title: 'Mode actions multiples activé',
                html: 'Vous êtes maintenant en mode actions multiples.<br><br>' +
                      '• Seules les nouvelles lignes ajoutées seront créées comme nouveaux plans<br>' +
                      '• Le plan original reste inchangé<br>' +
                      '• Vous pouvez ajouter plusieurs lignes d\'actions correctives',
                confirmButtonColor: '#03224c',
                timer: 3000,
                timerProgressBar: true
            });
        } else {
            // Revenir en mode simple
            isMultipleMode = false;
            
            // Basculer l'affichage
            simpleSection.show();
            multipleSection.hide();
            originalPlanInfo.hide();
            
            // Mettre à jour le bouton
            switchBtn.html('<i class="fas fa-plus-circle mr-2"></i>Passer en mode actions multiples');
            
            // Afficher notification
            Swal.fire({
                icon: 'info',
                title: 'Mode simple activé',
                text: 'Vous êtes revenu en mode simple. Les modifications seront appliquées au plan original.',
                confirmButtonColor: '#03224c',
                timer: 3000,
                timerProgressBar: true
            });
        }
        
        // Mettre à jour les indicateurs
        updateModeAndCount();
    };

    // Navigation entre les étapes avec gestion des natures non-NC
    window.nextStep = function(step) {
        // Pour les natures non-NC, sauter les étapes 2 et 3
        if (!natureIsNC) {
            if (step == 2 || step == 3) {
                step = 4;
            }
        }
        
        $('.form-step').hide();
        $('#step' + step + '-content').show();
        $('.step').removeClass('active completed');
        
        for (let i = 1; i < step; i++) {
            $('#step' + i).addClass('completed');
        }
        $('#step' + step).addClass('active');
    }

    window.prevStep = function(step) {
        // Pour les natures non-NC, revenir directement à l'étape 1 depuis l'étape 4
        if (!natureIsNC && step == 4) {
            step = 1;
        } else if (!natureIsNC && step == 5) {
            step = 4;
        } else if (step == 4) {
            step = natureIsNC ? 3 : 1;
        } else if (step == 3) {
            step = 2;
        } else if (step == 2) {
            step = 1;
        } else if (step == 5) {
            step = 4;
        }
        nextStep(step);
    }

    // Validation de l'étape 4
    window.validateStep4 = function() {
        let isValid = true;
        let errorMessage = '';
        const currentStep = $('#step4-content');

        if (isMultipleMode) {
            // Validation en mode multiple
            let hasValidLines = false;
            $('.action-line').each(function(index) {
                const lineNumber = index + 1;
                const actionsField = $(this).find('textarea[name="actions_correctives_multi[]"]');
                const responsableField = $(this).find('select[name="idresponsable_multi[]"]');
                const dateField = $(this).find('input[name="date_fin_prevue_multi[]"]');
                
                // Vérifier si la ligne est remplie
                if (actionsField.val().trim() || responsableField.val() || dateField.val()) {
                    // Si au moins un champ est rempli, tous doivent être remplis
                    if (!actionsField.val().trim()) {
                        isValid = false;
                        errorMessage += `• Ligne ${lineNumber}: Actions correctives est obligatoire\n`;
                        actionsField.css('border-color', '#dc3545');
                    } else {
                        actionsField.css('border-color', '');
                    }
                    
                    if (!responsableField.val()) {
                        isValid = false;
                        errorMessage += `• Ligne ${lineNumber}: Responsable de l'action est obligatoire\n`;
                        responsableField.css('border-color', '#dc3545');
                    } else {
                        responsableField.css('border-color', '');
                    }
                    
                    if (!dateField.val()) {
                        isValid = false;
                        errorMessage += `• Ligne ${lineNumber}: Date de fin prévue est obligatoire\n`;
                        dateField.css('border-color', '#dc3545');
                    } else {
                        dateField.css('border-color', '');
                    }
                    
                    hasValidLines = true;
                }
            });
            
            if (!hasValidLines) {
                isValid = false;
                errorMessage = 'Aucune nouvelle ligne d\'action n\'a été remplie. Veuillez remplir au moins une ligne ou revenir en mode simple.';
            }
        } else {
            // Validation en mode simple
            const requiredFields = currentStep.find('[required]');
            requiredFields.each(function() {
                const field = $(this);
                if (!field.val().trim() && !field.prop('disabled')) {
                    isValid = false;
                    const fieldName = field.prev('label').text().replace('*', '').trim() || 'Ce champ';
                    errorMessage += `• ${fieldName} est obligatoire\n`;
                    field.css('border-color', '#dc3545');
                } else {
                    field.css('border-color', '');
                }
            });
        }

        if (!isValid) {
            Swal.fire({
                icon: 'error',
                title: 'Validation des champs',
                html: errorMessage.replace(/\n/g, '<br>'),
                confirmButtonColor: '#03224c'
            });
            return;
        }

        // Vérifier la date de mise en œuvre pour passer à l'étape 5
        if (!dateMiseEnOeuvreRenseignee) {
            Swal.fire({
                icon: 'warning',
                title: 'Date de mise en œuvre manquante',
                text: 'La date de mise en œuvre n\'est pas encore renseignée. Veuillez enregistrer les modifications à cette étape.',
                confirmButtonColor: '#03224c'
            });
            return;
        }

        // Pour les non-admins, vérifier si 3 mois sont passés
        if (!isAdmin) {
            if (!canEvaluate) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Évaluation non disponible',
                    html: 'L\'évaluation de l\'efficacité ne se fait que 3 mois après la date de mise en œuvre de l\'action.<br><br>Veuillez revenir ultérieurement.',
                    confirmButtonColor: '#03224c'
                });
                return;
            }
        }

        // Si on arrive ici, on peut passer à l'étape 5
        nextStep(5);
    };

    // Validation générale (pour les étapes 1-3)
    window.validateStep = function(step) {
        let isValid = true;
        let errorMessage = '';
        const currentStep = $('#step' + step + '-content');

        // Récupérer tous les champs obligatoires
        const requiredFields = currentStep.find('[required]');
        requiredFields.each(function() {
            const field = $(this);
            if (!field.val().trim()) {
                isValid = false;
                const fieldName = field.prev('label').text().replace('*', '').trim() || 'Ce champ';
                errorMessage += `• ${fieldName} est obligatoire\n`;
                field.css('border-color', '#dc3545');
            } else {
                field.css('border-color', '');
            }
        });

        if (!isValid) {
            Swal.fire({
                icon: 'error',
                title: 'Champs obligatoires manquants',
                html: errorMessage.replace(/\n/g, '<br>'),
                confirmButtonColor: '#03224c'
            });
            return;
        }

        // Pour les natures non-NC, sauter directement à l'étape 4
        if (!natureIsNC && step == 1) {
            nextStep(4);
        } else if (step == 1 && natureIsNC) {
            nextStep(2);
        } else if (step == 2) {
            nextStep(3);
        } else if (step == 3) {
            nextStep(4);
        }
    };

    // Fonction pour afficher/masquer les champs d'acceptation
    window.toggleAcceptationFields = function() {
        const acceptationOui = $('#acceptationOui');
        const preuvesSection = $('#preuves-section');
        const commentaireRefusSection = $('#commentaire-refus-section');
        const acceptationReminder = $('#acceptation-reminder');

        if (acceptationOui.is(':checked')) {
            preuvesSection.show();
            if (commentaireRefusSection) commentaireRefusSection.hide();
            if (acceptationReminder) acceptationReminder.show();
        } else {
            preuvesSection.hide();
            if (commentaireRefusSection) commentaireRefusSection.show();
            if (acceptationReminder) acceptationReminder.hide();
        }
    }

    // Fonction pour afficher/masquer le critère de vérification
    window.toggleCritereVerification = function() {
        const actionEfficaceOui = $('#actionEfficaceOui');
        const critereVerificationField = $('#critere-verification-field');

        if (actionEfficaceOui.is(':checked')) {
            critereVerificationField.show();
        } else {
            critereVerificationField.hide();
        }
    }
    
    // Fonction pour afficher/masquer le champ Nouveau risque identifié
    window.toggleNouveauRisque = function() {
        const nouveauxRisquesOui = $('#nouveauxRisquesOui');
        const nouveauRisqueField = $('#nouveau-risque-field');

        if (nouveauxRisquesOui.is(':checked')) {
            nouveauRisqueField.show();
        } else {
            nouveauRisqueField.hide();
        }
    }

    // Gestion des boutons modaux
    $('.btn-add-edit').click(function() {
        const targetModal = $(this).data('target');
        $(targetModal).modal('show');
    });

    // Gestion de l'acceptation PAC (pour les admins)
    if (isAdmin) {
        $('input[name="acceptation_pac"]').on('change', function() {
            toggleAcceptationFields();
        });
    }

    // Gestion du champ "Action efficace"
    $('input[name="action_efficace"]').on('change', toggleCritereVerification);
    
    // Gestion du champ "Nouveaux risques/opportunités"
    $('input[name="nouveaux_risques_opportunites"]').on('change', toggleNouveauRisque);

    // Initialiser les champs conditionnels
    toggleCritereVerification();
    toggleNouveauRisque();

    // Ajuster le startStep pour les natures non-NC
    let adjustedStartStep = startStep;
    if (!natureIsNC && (startStep == 2 || startStep == 3)) {
        adjustedStartStep = 4;
    }

    // Initialiser l'affichage grisé Step 4 selon planMode
    (function(){
        var pm = '<?php echo $planMode; ?>';
        updateStep4Display(pm);
    })();

    // Afficher l'étape de départ
    if (adjustedStartStep == 5) {
        nextStep(5);
    } else if (adjustedStartStep == 4) {
        nextStep(4);
    } else if (adjustedStartStep == 3 && showStep3) {
        nextStep(3);
    } else if (adjustedStartStep == 2 && showStep2) {
        nextStep(2);
    } else {
        nextStep(1);
    }

    // Initialiser le bouton de changement de mode
    if (canAddMultiple) {
        $('#switchModeBtn').on('click', switchMode);
        updateModeAndCount();
    }

    // Initialiser le bouton d'ajout de ligne
    $('#addLineBtn').on('click', addActionLine);

    // Gestion de la soumission du formulaire
    $('#editPlanForm').on('submit', function(e) {
        e.preventDefault();
        
        let isValid = true;
        let errorMessage = '';
        let validLinesCount = 0;

        if (isMultipleMode) {
            // Validation en mode multiple
            $('.action-line').each(function(index) {
                const lineNumber = index + 1;
                const actionsField = $(this).find('textarea[name="actions_correctives_multi[]"]');
                const responsableField = $(this).find('select[name="idresponsable_multi[]"]');
                const dateField = $(this).find('input[name="date_fin_prevue_multi[]"]');
                
                // Vérifier si la ligne est remplie
                if (actionsField.val().trim() || responsableField.val() || dateField.val()) {
                    // Si au moins un champ est rempli, tous doivent être remplis
                    if (!actionsField.val().trim()) {
                        isValid = false;
                        errorMessage += `• Ligne ${lineNumber}: Actions correctives est obligatoire\n`;
                        actionsField.css('border-color', '#dc3545');
                    }
                    
                    if (!responsableField.val()) {
                        isValid = false;
                        errorMessage += `• Ligne ${lineNumber}: Responsable de l'action est obligatoire\n`;
                        responsableField.css('border-color', '#dc3545');
                    }
                    
                    if (!dateField.val()) {
                        isValid = false;
                        errorMessage += `• Ligne ${lineNumber}: Date de fin prévue est obligatoire\n`;
                        dateField.css('border-color', '#dc3545');
                    }
                    
                    if (actionsField.val().trim() && responsableField.val() && dateField.val()) {
                        validLinesCount++;
                    }
                }
                // Les lignes vides sont ignorées
            });
            
            if (!isValid) {
                Swal.fire({
                    icon: 'error',
                    title: 'Validation des champs',
                    html: errorMessage.replace(/\n/g, '<br>'),
                    confirmButtonColor: '#03224c'
                });

                // Faire défiler jusqu'au premier champ en erreur
                const firstErrorField = $('.form-step:visible').find('[required]:invalid, [required][style*="border-color: #dc3545"]').first();
                if (firstErrorField.length) {
                    $('html, body').animate({
                        scrollTop: firstErrorField.offset().top - 100
                    }, 500);
                }
                return;
            }
            
            if (validLinesCount === 0) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Aucune ligne valide',
                    text: 'Aucune nouvelle ligne d\'action n\'a été remplie. Veuillez remplir au moins une ligne ou revenir en mode simple.',
                    confirmButtonColor: '#03224c'
                });
                return;
            }
            
            // Mettre à jour le champ caché avec le nombre de lignes valides
            $('#nombreLignesValidesInput').val(validLinesCount);
            
            // Demander confirmation
            Swal.fire({
                title: 'Confirmation',
                html: `Vous êtes en mode actions multiples. <strong>${validLinesCount} nouveau(x) plan(s)</strong> d'amélioration seront créés avec les mêmes données des étapes 1, 2 et 3.<br><br>Le plan original (ID: <?php echo $plan['idpac']; ?>) reste inchangé avec son statut actuel. Voulez-vous continuer ?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#03224c',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Oui, créer les nouveaux plans',
                cancelButtonText: 'Annuler'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Soumettre le formulaire
                    $(this).off('submit').submit();
                }
            });
            
        } else {
            // Validation en mode simple
            const allRequiredFields = $('.form-step:visible').find('[required]');
            allRequiredFields.each(function() {
                const field = $(this);
                if (!field.val().trim() && !field.prop('disabled')) {
                    isValid = false;
                    const fieldName = field.prev('label').text().replace('*', '').trim() || 'Ce champ';
                    errorMessage += `• ${fieldName} est obligatoire\n`;
                    field.css('border-color', '#dc3545');
                }
            });

            if (!isValid) {
                Swal.fire({
                    icon: 'error',
                    title: 'Champs obligatoires manquants',
                    html: errorMessage.replace(/\n/g, '<br>'),
                    confirmButtonColor: '#03224c'
                });

                // Faire défiler jusqu'au premier champ en erreur
                const firstErrorField = $('.form-step:visible').find('[required]:invalid, [required][style*="border-color: #dc3545"]').first();
                if (firstErrorField.length) {
                    $('html, body').animate({
                        scrollTop: firstErrorField.offset().top - 100
                    }, 500);
                }
                return;
            }
            
            // Demander confirmation pour le mode simple
            Swal.fire({
                title: 'Confirmation',
                text: 'Voulez-vous enregistrer les modifications du plan original ?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#03224c',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Oui, enregistrer',
                cancelButtonText: 'Annuler'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Soumettre le formulaire
                    $(this).off('submit').submit();
                }
            });
        }
    });
});
</script>
<!-- Inclusion des modales -->
<?php include("modales_plan_amelioration.php"); ?>
</body>
</html>
<?php
    } else {
        echo '<div class="alert alert-danger">Plan d\'amélioration non trouvé.</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID de plan non fourni.</div>';
}
?>