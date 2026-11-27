<?php
session_start();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = strtoupper(trim($_POST['numat']));
    $username = preg_replace('/\s+/', '', $username);
    $password = $_POST['pwd'];

    // Validation : uniquement 4 chiffres
    if (!preg_match('/^\d{4}$/', $username)) {
        $_SESSION['erreurLogin'] = "Le N° Matricule doit être composé de 4 chiffres (exemple: 0111).";
        header("Location: index.php");
        exit();
    }

    try {
        $pdo = new PDO('mysql:host=127.0.0.1;dbname=siganac', 'root', 'eth@n@2018');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Requête SQL adaptée pour QLOG avec les jointures nécessaires
        $sql = "SELECT
                    user_smq.idpersonnel,
                    user_smq.numat,
                    user_smq.codeserv,
                    user_smq.pwd,
                    user_smq.profil,
                    user_smq.pconnexion,
                    user_smq.nomag,
                    user_smq.prenag,
                    user_smq.sexe,
                    user_smq.matricule AS code_identifiant,
                    service_anac.libserv,
                    service_anac.abrevserv,
                    direction_anac.codedirec,
                    direction_anac.libdirec,
                    processus_smq.idprocessus,
                    processus_smq.nomprocessus,
                    auditeur_interne_smq.qualification,
                    auditeur_interne_smq.statut
                FROM user_smq
                LEFT JOIN service_anac ON service_anac.codeserv = user_smq.codeserv
                LEFT JOIN direction_anac ON direction_anac.codedirec = service_anac.codedirec
                LEFT JOIN processus_smq ON processus_smq.codeserv = service_anac.codeserv
                LEFT JOIN auditeur_interne_smq ON auditeur_interne_smq.numat = user_smq.numat
                WHERE user_smq.numat = ? AND user_smq.pwd = ?
                GROUP BY user_smq.numat";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$username, md5($password)]);
        $user = $stmt->fetch();

        if ($user && $user['pconnexion'] == 0) {
            $_SESSION['erreurLogin'] = "Votre compte est temporairement désactivé. Veuillez contacter l'administrateur système.";
            header("Location: index.php");
            exit();
        } elseif ($user) {
            // Stocker toutes les informations de session nécessaires
            $_SESSION['user_id'] = $user['idpersonnel'];
            $_SESSION['numat'] = $user['numat'];
            $_SESSION['user_profile'] = $user['profil'];
            $_SESSION['user_name'] = $user['nomag'];
            $_SESSION['user_prenom'] = $user['prenag'];
            $_SESSION['profil'] = $user['profil'];
            $_SESSION['codeserv'] = $user['codeserv'];
            $_SESSION['libserv'] = $user['libserv'];
            $_SESSION['codedirec'] = $user['codedirec'];
            $_SESSION['libdirec'] = $user['libdirec'];
            $_SESSION['idprocessus'] = $user['idprocessus'];
            $_SESSION['nomprocessus'] = $user['nomprocessus'];

            // Ajouter les informations d'auditeur
            $_SESSION['qualification_auditeur'] = $user['qualification'];
            $_SESSION['statut_auditeur'] = $user['statut'];

            // Vérifier si l'utilisateur est responsable d'audit
            $is_responsable_audit = (!empty($user['qualification']) && strcasecmp(trim($user['qualification']), "Responsable d'Audit") === 0);
            $_SESSION['is_responsable_audit'] = $is_responsable_audit;

            // Niveau d'accès
            if ($user['profil'] === 'Administrateur' || $user['codeserv'] == 8 || $is_responsable_audit) {
                $_SESSION['has_full_access'] = true;
            } else {
                $_SESSION['has_full_access'] = false;
            }

            // --------------------------------------------------------------
            // Habilitation par processus : charger les processus affectés
            // à cet utilisateur (table de liaison user_processus_smq).
            // Un utilisateur sans affectation obtient un tableau vide.
            // --------------------------------------------------------------
            $_SESSION['processus_autorises'] = [];
            try {
                $stmtProc = $pdo->prepare("SELECT idprocessus FROM user_processus_smq WHERE numat = ?");
                $stmtProc->execute([$user['numat']]);
                $_SESSION['processus_autorises'] = array_map('strval', $stmtProc->fetchAll(PDO::FETCH_COLUMN));
            } catch (PDOException $e) {
                // Table absente ou non encore migrée : on laisse le tableau vide.
                error_log('seConnecter processus_autorises: ' . $e->getMessage());
            }

            // Message de bienvenue
            $welcomeMessage = "Bienvenue dans le système QLOG SMQ " . $user['prenag'] . " " . $user['nomag'] . ".";
            if (!empty($_SESSION['has_full_access'])) {
                $welcomeMessage .= " Accès à la gestion globale du système.";
            } elseif ($user['profil'] === 'Consultant') {
                $welcomeMessage .= " Accès consultant, direction " . $user['libdirec'] . ".";
            } else {
                $welcomeMessage .= " Accès limité à vos processus affectés.";
            }
            $_SESSION['successLogin'] = $welcomeMessage;

            header("Location: index.php");
            exit();
        } else {
            $_SESSION['erreurLogin'] = "Identifiant ou mot de passe incorrect. Veuillez vérifier vos informations de connexion.";
            header("Location: index.php");
            exit();
        }
    } catch (PDOException $e) {
        $_SESSION['erreurLogin'] = "Erreur serveur : impossible de se connecter au système. Veuillez réessayer ultérieurement.";
        header("Location: index.php");
        exit();
    }
} else {
    header("Location: index.php");
    exit();
}
?>