<?php
// index.php - Page d'accueil Banque HBE
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'config/connexion.php'; // session_start() déjà inclus ici

// Si déjà connecté → redirection
if (isset($_SESSION['utilisateur_id'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: client/dashboard.php');
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Banque HBE</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: white;
            text-align: center;
            padding: 20px;
        }
        .logo {
            font-size: 64px;
            margin-bottom: 10px;
        }
        h1 { 
            font-size: 48px; 
            margin-bottom: 10px;
            font-weight: 700;
        }
        .subtitle { 
            font-size: 20px; 
            margin-bottom: 50px;
            opacity: 0.9;
        }
        .buttons {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            justify-content: center;
        }
        .btn {
            display: inline-block;
            padding: 16px 40px;
            background: white;
            color: #667eea;
            text-decoration: none;
            border-radius: 30px;
            font-size: 18px;
            font-weight: 600;
            transition: all 0.3s;
            border: 2px solid white;
            min-width: 200px;
        }
        .btn:hover { 
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .btn-outline {
            background: transparent;
            color: white;
        }
        .btn-outline:hover {
            background: white;
            color: #667eea;
        }
        .footer {
            position: absolute;
            bottom: 20px;
            font-size: 12px;
            opacity: 0.7;
        }
    </style>
</head>
<body>
    <div class="logo">🏦</div>
    <h1>Banque HBE</h1>
    <p class="subtitle">Système de Gestion Bancaire</p>
    
    <div class="buttons">
        <a href="auth/login.php" class="btn">🔐 Se Connecter</a>
        <a href="auth/register.php" class="btn btn-outline">📝 S'inscrire</a>
    </div>
    
    <div class="footer">© 2026 Banque HBE - Tous droits réservés</div>
</body>
</html>