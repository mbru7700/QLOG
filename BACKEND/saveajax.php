<?php
require_once('login-form/identifier.php');
require("../param_connexion_bdd/connexiondb.php");

header('Content-Type: application/json');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Méthode non autorisée');
    }

    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'add_type_incident':
            addTypeIncident();
            break;
        case 'add_phase_vol':
            addPhaseVol();
            break;
        case 'add_classe_evenement':
            addClasseEvenement();
            break;
        case 'add_exploitant':
            addExploitant();
            break;
        case 'add_qualite_notifiant':
            addQualiteNotifiant();
            break;
        case 'add_aerodrome':
            addAerodrome();
            break;
        case 'add_aeronef':
            addAeronef();
            break;
        case 'add_espace_aerien':
            addEspaceAerien();
            break;
        case 'add_origine_evenement':
            addOrigineEvenement();
            break;
        case 'add_trajet_arrive':
            addTrajetArrive();
            break;
        case 'add_trajet_depart':
            addTrajetDepart();
            break;
        case 'add_responsable':
            addResponsable();
            break;
        default:
            throw new Exception('Action non reconnue: ' . $action);
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
    exit;
}

function addTypeIncident() {
    global $pdo;
    
    $code_type_incident = trim($_POST['code_type_incident']);
    $libelle_type_incident = trim($_POST['libelle_type_incident']);
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si le type d'incident existe déjà
    $stmt = $pdo->prepare("SELECT idtype_incident FROM type_incident_asr WHERE code_type_incident = ? OR libelle_type_incident = ?");
    $stmt->execute([$code_type_incident, $libelle_type_incident]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        // Retourner l'élément existant au lieu de générer une erreur
        echo json_encode([
            'success' => true,
            'message' => 'Type d\'incident déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idtype_incident'],
                'text' => $code_type_incident . ' - ' . $libelle_type_incident
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO type_incident_asr (numat, datesaizi, code_type_incident, libelle_type_incident) VALUES (?, ?, ?, ?)");
    $stmt->execute([$numat, $datesaizi, $code_type_incident, $libelle_type_incident]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Type d\'incident ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $code_type_incident . ' - ' . $libelle_type_incident
        ]
    ]);
}

function addPhaseVol() {
    global $pdo;
    
    $phase_vol = trim($_POST['phase_vol']);
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si la phase de vol existe déjà
    $stmt = $pdo->prepare("SELECT idphase_vol FROM phase_vol_asr WHERE phase_vol = ?");
    $stmt->execute([$phase_vol]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Phase de vol déjà existante - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idphase_vol'],
                'text' => $phase_vol
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO phase_vol_asr (numat, datesaizi, phase_vol) VALUES (?, ?, ?)");
    $stmt->execute([$numat, $datesaizi, $phase_vol]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Phase de vol ajoutée avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $phase_vol
        ]
    ]);
}

function addClasseEvenement() {
    global $pdo;
    
    $classe_evenement = trim($_POST['classe_evenement']);
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si la classe d'événement existe déjà
    $stmt = $pdo->prepare("SELECT idclasse_evenema FROM classe_evenement_asr WHERE classe_evenement = ?");
    $stmt->execute([$classe_evenement]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Classe d\'événement déjà existante - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idclasse_evenema'],
                'text' => $classe_evenement
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO classe_evenement_asr (numat, datesaizi, classe_evenement) VALUES (?, ?, ?)");
    $stmt->execute([$numat, $datesaizi, $classe_evenement]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Classe d\'événement ajoutée avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $classe_evenement
        ]
    ]);
}

function addExploitant() {
    global $pdo;
    
    $nomorga = trim($_POST['nomorga']);
    $lieuorga = trim($_POST['lieuorga']);
    $adresorga = trim($_POST['adresorga']);
    $telorga = trim($_POST['telorga']);
    $emailorga = trim($_POST['emailorga']);
    $faxorga = trim($_POST['faxorga'] ?? '');
    $trigrorganisme = trim($_POST['trigrorganisme'] ?? '');

    // Vérifier si l'exploitant existe déjà
    $stmt = $pdo->prepare("SELECT idorga FROM organisme WHERE nomorga = ?");
    $stmt->execute([$nomorga]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Exploitant déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idorga'],
                'text' => $nomorga
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO organisme (nomorga, lieuorga, adresorga, telorga, emailorga, faxorga, trigrorganisme) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$nomorga, $lieuorga, $adresorga, $telorga, $emailorga, $faxorga, $trigrorganisme]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Exploitant ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $nomorga
        ]
    ]);
}

function addQualiteNotifiant() {
    global $pdo;
    
    $nomtypeorg = trim($_POST['nomtypeorg']);
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si la qualité existe déjà
    $stmt = $pdo->prepare("SELECT idtypeorga FROM type_organisme WHERE nomtypeorg = ?");
    $stmt->execute([$nomtypeorg]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Qualité de notifiant déjà existante - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idtypeorga'],
                'text' => $nomtypeorg
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO type_organisme (nomtypeorg, datesaizi, numat) VALUES (?, ?, ?)");
    $stmt->execute([$nomtypeorg, $datesaizi, $numat]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Qualité de notifiant ajoutée avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $nomtypeorg
        ]
    ]);
}

function addAerodrome() {
    global $pdo;
    
    $nomaerodrome = trim($_POST['nomaerodrome']);
    $designaerodrome = trim($_POST['designaerodrome'] ?? '');
    $typeaerodrome = $_POST['typeaerodrome'];
    $idpays = $_POST['idpays'];
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si l'aérodrome existe déjà
    $stmt = $pdo->prepare("SELECT idaerodrome FROM aerodrome_adna WHERE nomaerodrome = ?");
    $stmt->execute([$nomaerodrome]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Aérodrome déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idaerodrome'],
                'text' => $nomaerodrome
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO aerodrome_adna (nomaerodrome, designaerodrome, typeaerodrome, idpays, numat, datesaizi) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$nomaerodrome, $designaerodrome, $typeaerodrome, $idpays, $numat, $datesaizi]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Aérodrome ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $nomaerodrome
        ]
    ]);
}

function addAeronef() {
    global $pdo;
    
    $nomaeronef = trim($_POST['nomaeronef']);
    $immataeronef = trim($_POST['immataeronef']);
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];
    $tonnage = trim($_POST['tonnage'] ?? '');
    $numserie = trim($_POST['numserie'] ?? '');
    $nbremoteur = trim($_POST['nbremoteur'] ?? '');
    $enverugur = trim($_POST['enverugur'] ?? '');
    $drone = $_POST['drone'] ?? 'NON';

    // Vérifier si l'aéronef existe déjà
    $stmt = $pdo->prepare("SELECT idaeronef FROM aeronef_adna WHERE immataeronef = ?");
    $stmt->execute([$immataeronef]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Aéronef déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idaeronef'],
                'text' => $immataeronef
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO aeronef_adna (nomaeronef, immataeronef, numat, datesaizi, tonnage, numserie, nbremoteur, enverugur, drone) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$nomaeronef, $immataeronef, $numat, $datesaizi, $tonnage, $numserie, $nbremoteur, $enverugur, $drone]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Aéronef ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $immataeronef
        ]
    ]);
}

function addEspaceAerien() {
    global $pdo;
    
    $nomespace_aerien = trim($_POST['nomespace_aerien']);
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si l'espace aérien existe déjà
    $stmt = $pdo->prepare("SELECT idespace_aerien FROM espace_aerien_asr WHERE nomespace_aerien = ?");
    $stmt->execute([$nomespace_aerien]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Espace aérien déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idespace_aerien'],
                'text' => $nomespace_aerien
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO espace_aerien_asr (nomespace_aerien, datesaizi, numat) VALUES (?, ?, ?)");
    $stmt->execute([$nomespace_aerien, $datesaizi, $numat]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Espace aérien ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $nomespace_aerien
        ]
    ]);
}

function addOrigineEvenement() {
    global $pdo;
    
    $nomorga = trim($_POST['nomorga']);
    $lieuorga = trim($_POST['lieuorga']);
    $adresorga = trim($_POST['adresorga']);
    $telorga = trim($_POST['telorga']);
    $emailorga = trim($_POST['emailorga']);
    $faxorga = trim($_POST['faxorga'] ?? '');
    $trigrorganisme = trim($_POST['trigrorganisme'] ?? '');

    // Vérifier si l'origine existe déjà
    $stmt = $pdo->prepare("SELECT idorga FROM organisme WHERE nomorga = ?");
    $stmt->execute([$nomorga]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Origine d\'événement déjà existante - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idorga'],
                'text' => $nomorga
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO organisme (nomorga, lieuorga, adresorga, telorga, emailorga, faxorga, trigrorganisme) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$nomorga, $lieuorga, $adresorga, $telorga, $emailorga, $faxorga, $trigrorganisme]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Origine d\'événement ajoutée avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $nomorga
        ]
    ]);
}

function addTrajetArrive() {
    global $pdo;
    
    $nomaerodrome = trim($_POST['nomaerodrome']);
    $designaerodrome = trim($_POST['designaerodrome'] ?? '');
    $typeaerodrome = $_POST['typeaerodrome'];
    $idpays = $_POST['idpays'];
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si le trajet existe déjà
    $stmt = $pdo->prepare("SELECT idaerodrome FROM aerodrome_adna WHERE nomaerodrome = ?");
    $stmt->execute([$nomaerodrome]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Trajet d\'arrivée déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idaerodrome'],
                'text' => $nomaerodrome
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO aerodrome_adna (nomaerodrome, designaerodrome, typeaerodrome, idpays, numat, datesaizi) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$nomaerodrome, $designaerodrome, $typeaerodrome, $idpays, $numat, $datesaizi]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Trajet d\'arrivée ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $nomaerodrome
        ]
    ]);
}

function addTrajetDepart() {
    global $pdo;
    
    $nomaerodrome = trim($_POST['nomaerodrome']);
    $designaerodrome = trim($_POST['designaerodrome'] ?? '');
    $typeaerodrome = $_POST['typeaerodrome'];
    $idpays = $_POST['idpays'];
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si le trajet existe déjà
    $stmt = $pdo->prepare("SELECT idaerodrome FROM aerodrome_adna WHERE nomaerodrome = ?");
    $stmt->execute([$nomaerodrome]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Trajet de départ déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idaerodrome'],
                'text' => $nomaerodrome
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO aerodrome_adna (nomaerodrome, designaerodrome, typeaerodrome, idpays, numat, datesaizi) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$nomaerodrome, $designaerodrome, $typeaerodrome, $idpays, $numat, $datesaizi]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Trajet de départ ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $nomaerodrome
        ]
    ]);
}

function addResponsable() {
    global $pdo;
    
    $nompersoaero = trim($_POST['nompersoaero']);
    $prenompersoaero = trim($_POST['prenompersoaero'] ?? '');
    $datenaispersoaero = $_POST['datenaispersoaero'] ?? null;
    $lieunaispersoaero = trim($_POST['lieunaispersoaero'] ?? '');
    $adresspersoaero = trim($_POST['adresspersoaero'] ?? '');
    $telpersoaero = trim($_POST['telpersoaero'] ?? '');
    $mailpersoaero = trim($_POST['mailpersoaero'] ?? '');
    $sexe = $_POST['sexe'] ?? 'Masculin';
    $IDPAYS = $_POST['IDPAYS'] ?? null;
    $idorga = $_POST['idorga'];
    $iduser = $_POST['iduser'];
    $dateheuresaisi = $_POST['dateheuresaisi'];

    // Vérifier si le responsable existe déjà
    $stmt = $pdo->prepare("SELECT idpersoaero FROM personnel_aeronautique WHERE nompersoaero = ? AND prenompersoaero = ?");
    $stmt->execute([$nompersoaero, $prenompersoaero]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Responsable déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idpersoaero'],
                'text' => $nompersoaero . ' ' . $prenompersoaero
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO personnel_aeronautique (iduser, dateheuresaisi, nompersoaero, prenompersoaero, datenaispersoaero, lieunaispersoaero, idorga, sexe, IDPAYS, adresspersoaero, telpersoaero, mailpersoaero) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$iduser, $dateheuresaisi, $nompersoaero, $prenompersoaero, $datenaispersoaero, $lieunaispersoaero, $idorga, $sexe, $IDPAYS, $adresspersoaero, $telpersoaero, $mailpersoaero]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Responsable ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $nompersoaero . ' ' . $prenompersoaero
        ]
    ]);
}
?>