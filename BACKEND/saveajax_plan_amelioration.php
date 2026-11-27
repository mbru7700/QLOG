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
        case 'add_origine':
            addOrigine();
            break;
        case 'add_processus':
            addProcessus();
            break;
        case 'add_responsable':
            addResponsable();
            break;
        case 'add_collaborateur':
            addCollaborateur();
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

function addOrigine() {
    global $pdo;
    
    $source = trim($_POST['source']);
    $code_source = trim($_POST['code_source']);
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si l'origine existe déjà
    $stmt = $pdo->prepare("SELECT idorigine_source FROM origine_source_smq WHERE source = ? OR code_source = ?");
    $stmt->execute([$source, $code_source]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Origine déjà existante - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idorigine_source'],
                'text' => $source
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO origine_source_smq (source, code_source, numat, datesaizi) VALUES (?, ?, ?, ?)");
    $stmt->execute([$source, $code_source, $numat, $datesaizi]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Origine ajoutée avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $source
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

function addResponsable() {
    global $pdo;
    
    $responsable = trim($_POST['responsable']);
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si le responsable existe déjà
    $stmt = $pdo->prepare("SELECT idresponsable FROM responsable_action_smq WHERE responsable = ?");
    $stmt->execute([$responsable]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Responsable déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idresponsable'],
                'text' => $responsable
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO responsable_action_smq (responsable, numat, datesaizi) VALUES (?, ?, ?)");
    $stmt->execute([$responsable, $numat, $datesaizi]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Responsable ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $responsable
        ]
    ]);
}

function addCollaborateur() {
    global $pdo;
    
    $collaborateur = trim($_POST['collaborateur']);
    $numat = $_POST['numat'];
    $datesaizi = $_POST['datesaizi'];

    // Vérifier si le collaborateur existe déjà
    $stmt = $pdo->prepare("SELECT idresponsable FROM responsable_action_smq WHERE responsable = ?");
    $stmt->execute([$collaborateur]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Collaborateur déjà existant - utilisation de l\'élément existant',
            'data' => [
                'value' => $existing['idresponsable'],
                'text' => $collaborateur
            ]
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO responsable_action_smq (responsable, numat, datesaizi) VALUES (?, ?, ?)");
    $stmt->execute([$collaborateur, $numat, $datesaizi]);
    
    $lastId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'Collaborateur ajouté avec succès',
        'data' => [
            'value' => $lastId,
            'text' => $collaborateur
        ]
    ]);
}