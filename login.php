<?php
// 1. On démarre la session (indispensable pour garder l'utilisateur connecté)
session_start();

// 2. On inclut la connexion à la base de données
require_once 'config/database.php';
require_once 'includes/csrf.php';

$erreur = "";

// 3. Traitement du formulaire quand on clique sur "Se connecter"
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!csrf_verify()) {
        $erreur = "Session expirée ou requête invalide. Veuillez réessayer.";
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        try {
            // On cherche l'utilisateur par son email
            $query = "SELECT * FROM utilisateurs WHERE email = :email";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':email', $email);
            $stmt->execute();

            $utilisateur = $stmt->fetch(PDO::FETCH_ASSOC);

            // Si l'utilisateur existe ET que le mot de passe correspond au mot de passe crypté
            if ($utilisateur && password_verify($password, $utilisateur['mot_de_passe'])) {
                // On mémorise les infos dans la session
                $_SESSION['id_utilisateur'] = $utilisateur['id_utilisateur'];
                $_SESSION['nom'] = $utilisateur['nom'];
                $_SESSION['prenom'] = $utilisateur['prenom'];

                // On le redirige vers le tableau de bord
                header("Location: dossiers_medicaux.php");
                exit();
            } else {
                $erreur = "Identifiant ou mot de passe incorrect.";
            }
        } catch(PDOException $e) {
            $erreur = "Erreur de connexion à la base de données.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dossiers médicaux - Authentification</title>
    <link rel="stylesheet" href="Assets/css/authentification.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>

    <div class="main-wrapper" style="background-image: url('images/authentification_back.png'); background-size: cover; background-position: center;">
        
        <div class="login-card">
            
            <div class="header">
                <div class="logo-area">
                    <img src="images/logo.png" alt="Logo" class="logo-image" onerror="this.style.display='none'">
                    <span class="logo-text">DOSSIERS MÉDICAUX</span>
                </div>
                <h2>Authentification</h2>
            </div>

            <?php if(!empty($erreur)): ?>
                <div style="background-color: #ffebee; color: #c62828; padding: 10px; border-radius: 8px; margin-bottom: 20px; text-align: center; font-size: 14px; border: 1px solid #ffcdd2;">
                    <?php echo $erreur; ?>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST">
                <?= csrf_field() ?>
                <div class="input-group">
                    <label>Identifiant / E-mail</label>
                    <div class="input-wrapper">
                        <i class="fas fa-user icon-left"></i>
                        <input type="email" name="email" placeholder="Entrez votre email" required>
                    </div>
                </div>

                <div class="input-group">
                    <label>Mot de passe</label>
                    <div class="input-wrapper">
                        <i class="fas fa-key icon-left"></i>
                        <input type="password" name="password" placeholder="••••••••" required id="passwordInput">
                        <i class="fas fa-eye-slash icon-right" id="togglePassword" style="cursor: pointer;"></i>
                    </div>
                </div>

                <button type="submit" class="btn-login">SE CONNECTER</button>
            </form>

        </div>
    </div>
    
    <script>
        const togglePassword = document.querySelector('#togglePassword');
        const password = document.querySelector('#passwordInput');

        togglePassword.addEventListener('click', function () {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });
    </script>
</body>
</html>