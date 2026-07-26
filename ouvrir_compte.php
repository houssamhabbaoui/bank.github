<?php
// client/ouvrir_compte.php - VERSION SIMPLE
require_once '../config/connexion.php';
checkRole('client');

$userId = $_SESSION['utilisateur_id'];
$message = '';
$error = '';

// === DEMANDE NOUVEAU COMPTE ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type_compte = $_POST['type_compte'] ?? 'courant';
    
    // Générer numéro de compte
    $numero_compte = 'HBE' . date('Y') . strtoupper(substr(uniqid(), -8));
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO comptes (utilisateur_id, numero_compte, type_compte, solde, date_ouverture) 
            VALUES (?, ?, ?, 0.00, CURDATE())
        ");
        $stmt->execute([$userId, $numero_compte, $type_compte]);
        
        $message = "✅ Compte créé avec succès! Numéro: " . $numero_compte;
        
    } catch (PDOException $e) {
        $error = "❌ Erreur: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Ouvrir un Compte - Banque HBE</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', sans-serif; background: #f5f6fa; }
        
        .navbar {
            background: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .navbar h1 { color: #667eea; font-size: 22px; }
        .nav-links { display: flex; gap: 20px; align-items: center; }
        .nav-links a { color: #666; text-decoration: none; padding: 8px 15px; border-radius: 5px; }
        .nav-links a:hover { background: #f0f0ff; color: #667eea; }
        .btn-logout { background: #e74c3c; color: white !important; }
        
        .container { max-width: 500px; margin: 50px auto; padding: 0 20px; }
        
        .alert { padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; }
        .alert-error { background: #f8d7da; color: #721c24; }
        
        .card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .card h2 { margin-bottom: 25px; color: #2c3e50; text-align: center; }
        
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; color: #555; font-weight: 600; }
        .form-group select {
            width: 100%;
            padding: 14px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 15px;
        }
        
        .btn {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn:hover { transform: translateY(-2px); }
        
        .retour {
            display: block;
            text-align: center;
            margin-top: 20px;
            color: #667eea;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <h1>🏦 Banque HBE</h1>
        <div class="nav-links">
            <a href="dashboard.php">💳 Mes Comptes</a>
            <a href="virement.php">💸 Virement</a>
            <a href="historique.php">📜 Historique</a>
            <a href="profil.php">👤 Profil</a>
            <span>👋 <?php echo htmlspecialchars($_SESSION['prenom']); ?></span>
            <a href="../auth/logout.php" class="btn-logout">Déconnexion</a>
        </div>
    </nav>
    
    <div class="container">
        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <h2>➕ Ouvrir un Compte</h2>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label>Type de Compte</label>
                    <select name="type_compte">
                        <option value="courant">Compte Courant</option>
                        <option value="epargne">Compte Épargne</option>
                    </select>
                </div>
                
                <button type="submit" class="btn">✅ Créer le Compte</button>
            </form>
            
            <a href="dashboard.php" class="retour">← Retour</a>
        </div>
    </div>
</body>
</html>