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
        case 'add_service':
            addService();
            break;
        case 'add_domaine':
            addDomaine();
            break;
        case 'add_processus':
            addProcessus();
            break;
        case 'add_nature':
            addNature();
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

function addService() {
    global $pdo;
    
    $libserv = trim($_POST['libserv']);
    $abrevserv = trim($_POST['abrevserv']);
    $codedirec = $_POST['codedirec'];

    // Vérifier si le service existe déjà
    $stmt = $pdo->prepare("SELECT codeserv FROM service_anac WHERE libserv = ? OR abrevserv = ?");
    $stmt->execute([$libserv, $abrevserv]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Service déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['codeserv'],
                'text' => $libserv
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO service_anac (codedirec, libserv, abrevserv) VALUES (?, ?, ?)");
    $stmt->execute([$codedirec, $libserv, $abrevserv]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Service ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $libserv
        ]
    ]);
}

function addDomaine() {
    global $pdo;
    
    $nomdomaine = trim($_POST['nomdomaine']);
    $libel_domaine = trim($_POST['libel_domaine']);

    // Vérifier si le domaine existe déjà
    $stmt = $pdo->prepare("SELECT iddomaine FROM domaine WHERE nomdomaine = ?");
    $stmt->execute([$nomdomaine]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Domaine déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['iddomaine'],
                'text' => $nomdomaine
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO domaine (nomdomaine, libel_domaine) VALUES (?, ?)");
    $stmt->execute([$nomdomaine, $libel_domaine]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Domaine ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $nomdomaine
        ]
    ]);
}

function addProcessus() {
    global $pdo;
    
    $nomprocessus = trim($_POST['nomprocessus']);
    $codeprocessus = trim($_POST['codeprocessus']);
    $piloteprocessus = trim($_POST['piloteprocessus']);
    $sponsorprocessus = trim($_POST['sponsorprocessus'] ?? '');
    $copiloteprocessus = trim($_POST['copiloteprocessus'] ?? '');
    $codeserv = $_POST['codeserv'];
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si le processus existe déjà
    $stmt = $pdo->prepare("SELECT idprocessus FROM processus_smq WHERE nomprocessus = ? OR codeprocessus = ?");
    $stmt->execute([$nomprocessus, $codeprocessus]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Processus déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idprocessus'],
                'text' => $nomprocessus
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO processus_smq (numat, datesaizi, nomprocessus, codeprocessus, sponsorprocessus, piloteprocessus, copiloteprocessus, codeserv) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$numat, $datesaizi, $nomprocessus, $codeprocessus, $sponsorprocessus, $piloteprocessus, $copiloteprocessus, $codeserv]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Processus ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $nomprocessus
        ]
    ]);
}

function addNature() {
    global $pdo;
    
    $naturedoc = trim($_POST['naturedoc']);
    $docnature = trim($_POST['docnature']);
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si la nature existe déjà
    $stmt = $pdo->prepare("SELECT idnaturedoc FROM nature_document_smq WHERE naturedoc = ? OR docnature = ?");
    $stmt->execute([$naturedoc, $docnature]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Nature déjà existante - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idnaturedoc'],
                'text' => $naturedoc
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO nature_document_smq (naturedoc, docnature, numat, datesaizi) VALUES (?, ?, ?, ?)");
    $stmt->execute([$naturedoc, $docnature, $numat, $datesaizi]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Nature de document ajoutée avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $naturedoc
        ]
    ]);
}
?>