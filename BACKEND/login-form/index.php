<?php 
session_start();
if (isset($_SESSION['erreurLogin'])) {
    $erreurLogin = $_SESSION['erreurLogin'];
    unset($_SESSION['erreurLogin']);
} else {
    $erreurLogin = "";
}

if (isset($_SESSION['successLogin'])) {
    $successLogin = $_SESSION['successLogin'];
    unset($_SESSION['successLogin']);
} else {
    $successLogin = "";
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QLOG - SMQ | Authentification</title>
    <link rel="shortcut icon" href="images/faviconLOGOANAC.ico" type="image/vnd.microsoft.icon" />
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- SweetAlert2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --gabon-green: #009E49;
            --gabon-yellow: #FCD116;
            --gabon-blue: #002060;
           
            --cloud-white: #F8F9FA;
            --gold-accent: #FFD700;
            --dark-blue: #001640;
            --gradient-primary: linear-gradient(135deg, var(--gabon-green) 0%, var(--gabon-blue) 100%);
            --gradient-sky: linear-gradient(135deg, #87CEEB 0%, var(--gabon-blue) 50%, var(--gabon-blue) 100%);
        }
        
        * {
            font-family: 'Candara', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background: var(--gradient-sky);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
        }
        
        /* Ciel animé avec avions */
        .sky-background {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -2;
            overflow: hidden;
        }
        
        .cloud {
            position: absolute;
            background: rgba(255, 255, 255, 0.8);
            border-radius: 50%;
            animation: floatCloud 80s infinite linear;
        }
        
        .cloud::before, .cloud::after {
            content: '';
            position: absolute;
            background: rgba(255, 255, 255, 0.8);
            border-radius: 50%;
        }
        
        .cloud-1 {
            width: 120px;
            height: 40px;
            top: 20%;
            animation-delay: 0s;
        }
        
        .cloud-1::before {
            width: 60px;
            height: 60px;
            top: -30px;
            left: 10px;
        }
        
        .cloud-1::after {
            width: 80px;
            height: 80px;
            top: -40px;
            right: 10px;
        }
        
        .airplane {
            position: absolute;
            font-size: 2rem;
            color: white;
            z-index: -1;
            animation: fly 30s infinite linear;
            filter: drop-shadow(2px 2px 8px rgba(0, 0, 0, 0.3));
        }
        
        .airplane-1 {
            top: 25%;
            animation-delay: 0s;
        }
        
        .airplane-2 {
            top: 65%;
            animation-delay: -15s;
        }
        
        @keyframes floatCloud {
            0% { transform: translateX(-200px); }
            100% { transform: translateX(calc(100vw + 200px)); }
        }
        
        @keyframes fly {
            0% { transform: translateX(-100px) rotate(0deg); }
            100% { transform: translateX(calc(100vw + 100px)) rotate(5deg); }
        }
        
        /* Conteneur principal style cockpit */
        .auth-container {
            display: flex;
            max-width: 1400px;
            width: 100%;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 25px;
            box-shadow: 
                0 25px 60px rgba(0, 0, 0, 0.3),
                0 0 0 1px rgba(255, 255, 255, 0.4);
            overflow: hidden;
            position: relative;
            border: 1px solid rgba(255, 255, 255, 0.6);
        }
        
        /* Section informations style tableau de bord */
        .info-section {
            flex: 1.3;
            background: var(--gradient-primary);
            color: white;
            padding: 50px 45px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }
        
        .info-section::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 6px;
            background: linear-gradient(to right, 
                var(--gabon-green) 0%, 
                var(--gabon-green) 33%, 
                var(--gabon-yellow) 33%, 
                var(--gabon-yellow) 66%, 
                var(--gabon-blue) 66%, 
                var(--gabon-blue) 100%);
        }
        
        .info-section::after {
            content: "";
            position: absolute;
            bottom: -80px;
            right: -80px;
            width: 250px;
            height: 250px;
            background: radial-gradient(circle, rgba(252, 209, 22, 0.15) 0%, transparent 70%);
            border-radius: 50%;
        }
        
        .logo-container {
            display: flex;
            align-items: center;
            margin-bottom: 35px;
            gap: 25px;
        }
        
        .logo-container img {
            height: 80px;
            filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.3));
        }
        
        .system-title {
            font-size: 2.8rem;
            font-weight: 800;
            margin-bottom: 8px;
            text-shadow: 0 2px 8px rgba(0, 0, 0, 0.3);
            letter-spacing: 0.5px;
        }
        
        .system-subtitle {
            font-size: 1.4rem;
            opacity: 0.95;
            font-weight: 600;
            letter-spacing: 0.3px;
        }
        
        .system-description {
            font-size: 1.1rem;
            line-height: 1.7;
            margin-bottom: 45px;
            opacity: 0.9;
            font-weight: 500;
        }
        
        /* Grille des fonctionnalités style instruments */
        .features-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 45px;
        }
        
        .feature-card {
            background: rgba(255, 255, 255, 0.12);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 16px;
            padding: 22px;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
        }
        
        .feature-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.1), transparent);
            transition: left 0.6s;
        }
        
        .feature-card:hover {
            transform: translateY(-8px);
            background: rgba(255, 255, 255, 0.18);
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.2);
        }
        
        .feature-card:hover::before {
            left: 100%;
        }
        
        .feature-icon {
            width: 55px;
            height: 55px;
            border-radius: 14px;
            background: var(--gabon-yellow);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            color: var(--gabon-blue);
            font-size: 1.4rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        }
        
        .feature-title {
            font-weight: 700;
            font-size: 1.05rem;
            margin-bottom: 8px;
            color: white;
        }
        
        .feature-desc {
            font-size: 0.9rem;
            opacity: 0.85;
            line-height: 1.5;
        }
        
        .security-badge {
            display: inline-flex;
            align-items: center;
            background: var(--gabon-yellow);
            color: var(--gabon-blue);
            padding: 14px 28px;
            border-radius: 30px;
            font-weight: 700;
            font-size: 1.05rem;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.2);
            gap: 12px;
        }
        
        /* Section formulaire style cockpit moderne */
        .form-section {
            flex: 1;
            padding: 55px 50px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="100" height="100" opacity="0.03"><path d="M50,10 L60,40 L90,50 L60,60 L50,90 L40,60 L10,50 L40,40 Z" fill="%23002060"/></svg>');
        }
        
        .form-section::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 6px;
            background: linear-gradient(to right, var(--gabon-green), var(--gabon-yellow), var(--gabon-blue));
        }
        
        .form-container {
            max-width: 420px;
            width: 100%;
            margin: 0 auto;
        }
        
        .form-header {
            text-align: center;
            margin-bottom: 45px;
        }
        
        .login-avatar {
            width: 130px;
            height: 130px;
            margin: 0 auto 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, var(--light-blue) 0%, #E6F4EA 100%);
            border-radius: 50%;
            border: 5px solid var(--gabon-blue);
            box-shadow: 
                0 12px 30px rgba(0, 32, 96, 0.25),
                inset 0 4px 15px rgba(255, 255, 255, 0.8);
            transition: all 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
        }
        
        .login-avatar::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: var(--gradient-primary);
            opacity: 0;
            transition: opacity 0.4s;
        }
        
        .login-avatar:hover {
            transform: scale(1.12) rotate(8deg);
            box-shadow: 
                0 18px 40px rgba(0, 32, 96, 0.35),
                inset 0 4px 20px rgba(255, 255, 255, 0.9);
        }
        
        .login-avatar:hover::before {
            opacity: 0.08;
        }
        
        .login-avatar i {
            font-size: 3.8rem;
            color: var(--gabon-blue);
            position: relative;
            z-index: 1;
            text-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }
        
        .form-title {
            color: var(--gabon-blue);
            font-weight: 800;
            font-size: 2.3rem;
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 1.2px;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        
        .form-subtitle {
            color: var(--gabon-green);
            font-weight: 600;
            font-size: 1.15rem;
            letter-spacing: 0.5px;
        }
        
        .form-group {
            margin-bottom: 32px;
            position: relative;
        }
        
        .form-label {
            color: var(--gabon-blue);
            font-weight: 700;
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            font-size: 1.12rem;
            letter-spacing: 0.3px;
        }
        
        .form-label i {
            margin-right: 14px;
            color: var(--gabon-blue);
            width: 22px;
            text-align: center;
            font-size: 1.2rem;
        }
        
        .input-container {
            position: relative;
        }
        
        .form-control {
            border: 2px solid #E8E8E8;
            border-radius: 16px;
            padding: 19px 55px 19px 22px;
            font-size: 1.08rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            color: var(--gabon-blue);
            font-weight: 500;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.08);
            background: white;
            letter-spacing: 0.3px;
        }
        
        .form-control:focus {
            border-color: var(--gabon-blue);
            box-shadow: 
                0 0 0 0.25rem rgba(0, 32, 96, 0.15), 
                0 10px 25px rgba(0, 0, 0, 0.12);
            transform: translateY(-2px);
        }
        
        .input-icon {
            position: absolute;
            right: 22px;
            top: 50%;
            transform: translateY(-50%);
            color: #B0B0B0;
            transition: all 0.3s;
            font-size: 1.25rem;
        }
        
        .form-control:focus + .input-icon {
            color: var(--gabon-blue);
            transform: translateY(-50%) scale(1.1);
        }
        
        .password-toggle {
            position: absolute;
            right: 55px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #B0B0B0;
            cursor: pointer;
            transition: all 0.3s;
            z-index: 2;
            font-size: 1.15rem;
            padding: 5px;
        }
        
        .password-toggle:hover {
            color: var(--gabon-blue);
            transform: translateY(-50%) scale(1.1);
        }
        
        .btn-login {
            background: var(--gradient-primary);
            border: none;
            border-radius: 16px;
            padding: 20px;
            font-weight: 700;
            font-size: 1.25rem;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            margin-top: 25px;
            color: white;
            width: 100%;
            box-shadow: 0 10px 25px rgba(0, 32, 96, 0.35);
            position: relative;
            overflow: hidden;
            letter-spacing: 0.5px;
        }
        
        .btn-login::before {
            content: "";
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.25), transparent);
            transition: left 0.6s;
        }
        
        .btn-login:hover {
            transform: translateY(-6px);
            box-shadow: 0 16px 35px rgba(0, 32, 96, 0.45);
        }
        
        .btn-login:hover::before {
            left: 100%;
        }
        
        .copyright {
            margin-top: 45px;
            text-align: center;
            color: var(--gabon-blue);
            font-weight: 600;
            font-size: 1rem;
            padding-top: 25px;
            border-top: 1px solid #F0F0F0;
            letter-spacing: 0.3px;
        }
        
        .copyright a {
            color: var(--gabon-blue);
            text-decoration: none;
            transition: color 0.3s;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .copyright a:hover {
            color: var(--gabon-green);
        }
        
        /* Responsive Design */
        @media (max-width: 1200px) {
            .auth-container {
                max-width: 95%;
            }
            
            .features-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 992px) {
            .auth-container {
                flex-direction: column;
                max-width: 600px;
            }
            
            .info-section, .form-section {
                padding: 40px 35px;
            }
            
            .system-title {
                font-size: 2.3rem;
            }
        }
        
        @media (max-width: 576px) {
            .info-section, .form-section {
                padding: 35px 25px;
            }
            
            .system-title {
                font-size: 2rem;
            }
            
            .form-title {
                font-size: 1.9rem;
            }
            
            .logo-container {
                flex-direction: column;
                text-align: center;
                gap: 20px;
            }
            
            .features-grid {
                gap: 15px;
            }
            
            .feature-card {
                padding: 18px;
            }
        }
    </style>
</head>
<body>
    <div class="sky-background">
        <div class="cloud cloud-1"></div>
        <div class="airplane airplane-1">
            <i class="fas fa-plane"></i>
        </div>
        <div class="airplane airplane-2">
            <i class="fas fa-plane"></i>
        </div>
    </div>
    
    <div class="auth-container">
        <div class="info-section">
            <div class="logo-container">
                <img src="images/Logo-ANAC-CERTIFICATION.png" alt="ANAC Gabon" class="header-logo">
                <div>
                    <h1 class="system-title">QLOG SMQ</h1>
                    <h2 class="system-subtitle">Système de Management de la Qualité</h2>
                </div>
            </div>
            
            <p class="system-description">
                Plateforme d'excellence dédiée à l'amélioration continue et au management 
                de la qualité au sein de l'ANAC Gabon. Accédez à votre espace sécurisé 
                pour optimiser les processus et contribuer à l'excellence opérationnelle 
                de l'aviation civile gabonaise.
            </p>
            
            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-file-contract"></i>
                    </div>
                    <h3 class="feature-title">Maîtrise Documentaire</h3>
                    <p class="feature-desc">Gestion centralisée des documents du SMQ avec contrôle des versions et approbations</p>
                </div>
                
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-comment-dots"></i>
                    </div>
                    <h3 class="feature-title">Réclamations Clients</h3>
                    <p class="feature-desc">Enregistrement, suivi et traitement des réclamations avec analyse des causes</p>
                </div>
                
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-tasks"></i>
                    </div>
                    <h3 class="feature-title">Non-Conformités</h3>
                    <p class="feature-desc">Identification, analyse et traitement des non-conformités avec actions correctives</p>
                </div>
                
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-clipboard-check"></i>
                    </div>
                    <h3 class="feature-title">Audits Qualité</h3>
                    <p class="feature-desc">Planification, réalisation et suivi des audits internes et externes du SMQ</p>
                </div>
                
                <div class="feature-card">
    <div class="feature-icon">
        <i class="fas fa-exclamation-triangle"></i>
    </div>
    <h3 class="feature-title">Risques & Opportunités</h3>
    <p class="feature-desc">
        Identification, évaluation et suivi des risques ainsi que des opportunités
        afin d’améliorer la performance et la maîtrise des processus.
    </p>
</div>

                
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-rocket"></i>
                    </div>
                    <h3 class="feature-title">Amélioration Continue</h3>
                    <p class="feature-desc">Proposition, planification et suivi des actions d'amélioration continue</p>
                </div>
            </div>
            
            <div class="security-badge">
                <i class="fas fa-shield-alt"></i>
                <span>Système Certifié ANAC Gabon</span>
            </div>
        </div>
        
        <div class="form-section">
            <div class="form-container">
                <div class="form-header">
                    <div class="login-avatar">
                        <i class="fas fa-user-lock"></i>
                    </div>
                    <h2 class="form-title">Authentification</h2>
                    <p class="form-subtitle">Accédez à votre espace QLOG SMQ</p>
                </div>

                <form method="post" action="seConnecter.php" onsubmit="return validateForm()">
                    <div class="form-group">
                        <label for="username" class="form-label">
                            <i class="fas fa-user-tie"></i>Identifiant Utilisateur
                        </label>
                        <div class="input-container">
                            <input type="text"  maxlength="4" class="form-control" id="username" name="numat"
                                   placeholder="Saisissez votre N° Matricule ANAC 4 Chiffres "
                                   required oninput="this.value = this.value.toUpperCase();">
                            <i class="fas fa-id-card input-icon"></i>
                        </div>
                        <small class="form-text text-muted" style="color: #666; font-weight: 500;">Format: 4 chiffres (exemple: 0112)</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="password" class="form-label">
                            <i class="fas fa-key"></i>Mot de Passe
                        </label>
                        <div class="input-container">
                            <input type="password" class="form-control" id="password" name="pwd"
                                   placeholder="Saisissez votre mot de passe" required>
                            <i class="fas fa-lock input-icon"></i>
                            <button type="button" class="password-toggle" id="togglePassword">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-login">
                        <i class="fas fa-sign-in-alt"></i> Connexion Sécurisée
                    </button>
                </form>

                <div class="copyright">
                    <a href="https://anacgabon.org/" target="_blank">
                        <i class="fas fa-external-link-alt"></i> 
                        © <?php echo date("Y"); ?> ANAC GABON | QLOG-SMQ
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        function validateForm() {
            const username = document.getElementById('username').value.toUpperCase();
            const password = document.getElementById('password').value;

            // Validation du format : uniquement 4 chiffres
            const usernamePattern = /^\d{4}$/;
            if (!usernamePattern.test(username)) {
                Swal.fire({
                    icon: 'error',
                    title: 'Format Identifiant Incorrect',
                    text: "Veuillez utiliser votre matricule ANAC de 4 chiffres (exemple: 0111)",
                    confirmButtonColor: '#002060',
                    confirmButtonText: 'Compris',
                    customClass: { 
                        title: 'candara-font', 
                        content: 'candara-font',
                        confirmButton: 'candara-font'
                    }
                });
                return false;
            }

            if (password.trim() === "") {
                Swal.fire({
                    icon: 'error',
                    title: 'Champ Mot de Passe Manquant',
                    text: "Veuillez saisir votre mot de passe sécurisé",
                    confirmButtonColor: '#002060',
                    confirmButtonText: 'Compris',
                    customClass: { 
                        title: 'candara-font', 
                        content: 'candara-font',
                        confirmButton: 'candara-font'
                    }
                });
                return false;
            }

            return true;
        }

        // Toggle pour afficher/masquer le mot de passe
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const icon = this.querySelector('i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });

        // Messages d'erreur ou succès depuis PHP
        <?php if (!empty($erreurLogin)) { ?>
            Swal.fire({
                icon: 'error',
                title: 'Échec de Connexion',
                text: "<?php echo $erreurLogin; ?>",
                confirmButtonColor: '#002060',
                confirmButtonText: 'Compris',
                customClass: { 
                    title: 'candara-font', 
                    content: 'candara-font',
                    confirmButton: 'candara-font'
                }
            });
        <?php } ?>

        <?php if (!empty($successLogin)) { ?>
            Swal.fire({
                icon: 'success',
                title: 'Connexion Réussie',
                text: "<?php echo $successLogin; ?>",
                confirmButtonColor: '#002060',
                timer: 3000,
                showConfirmButton: false,
                customClass: { 
                    title: 'candara-font', 
                    content: 'candara-font'
                }
            }).then(() => {
                window.location.href = "../dashboard.php";
            });
        <?php } ?>
    </script>
</body>
</html>