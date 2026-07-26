<?php
// client/profil.php
require_once '../config/connexion.php';
checkRole('client');

$userId = $_SESSION['utilisateur_id'];
$message = '';
$error = '';

// Récupérer infos utilisateur
$stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE utilisateur_id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

// === MODIFICATION PROFIL ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profil'])) {
    $nom = trim($_POST['nom'] ?? '');
    $prenom = trim($_POST['prenom'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $telephone = trim($_POST['telephone'] ?? '');
    
    if (empty($nom) || empty($prenom) || empty($email)) {
        $error = "Les champs Nom, Prénom et Email sont obligatoires!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Email invalide!";
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE utilisateurs SET nom=?, prenom=?, email=?, telephone=? WHERE utilisateur_id=?");
            $stmt->execute([$nom, $prenom, $email, $telephone, $userId]);
            
            // Mettre à jour la session
            $_SESSION['nom'] = $nom;
            $_SESSION['prenom'] = $prenom;
            $_SESSION['email'] = $email;
            
            $message = "Profil mis à jour avec succès!";
            
            // Rafraîchir les données
            $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE utilisateur_id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch();
            
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $error = "Cet email est déjà utilisé!";
            } else {
                $error = "Erreur: " . $e->getMessage();
            }
        }
    }
}

// === CHANGEMENT MOT DE PASSE ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $ancien = $_POST['ancien_password'] ?? '';
    $nouveau = $_POST['nouveau_password'] ?? '';
    $confirmation = $_POST['confirm_password'] ?? '';
    
    if (empty($ancien) || empty($nouveau) || empty($confirmation)) {
        $error = "Tous les champs sont obligatoires!";
    } elseif ($nouveau !== $confirmation) {
        $error = "Les nouveaux mots de passe ne correspondent pas!";
    } elseif (strlen($nouveau) < 6) {
        $error = "Le mot de passe doit contenir au moins 6 caractères!";
    } else {
        // Vérifier ancien mot de passe
        $stmt = $pdo->prepare("SELECT mot_de_passe FROM utilisateurs WHERE utilisateur_id = ?");
        $stmt->execute([$userId]);
        $hash = $stmt->fetchColumn();
        
        if (!password_verify($ancien, $hash)) {
            $error = "Ancien mot de passe incorrect!";
        } else {
            $newHash = password_hash($nouveau, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare("UPDATE utilisateurs SET mot_de_passe = ? WHERE utilisateur_id = ?");
            $stmt->execute([$newHash, $userId]);
            $message = "Mot de passe changé avec succès!";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Mon Profil - Banque HBE</title>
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
        
        .container { max-width: 800px; margin: 30px auto; padding: 0 20px; }
        
        .alert { padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; }
        .alert-error { background: #f8d7da; color: #721c24; }
        
        .card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .card h2 { margin-bottom: 25px; color: #2c3e50; }
        
        .profil-header {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #f0f0f0;
        }
        .avatar {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 32px;
            font-weight: bold;
        }
        .profil-info h3 { color: #2c3e50; font-size: 22px; }
        .profil-info p { color: #7f8c8d; margin-top: 5px; }
        
        .form-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; color: #555; font-weight: 600; }
        .form-group input {
            width: 100%;
            padding: 14px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 15px;
        }
        .form-group input:focus { outline: none; border-color: #667eea; }
        .form-group input:disabled { background: #f5f5f5; color: #999; }
        
        .btn {
            padding: 14px 30px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            font-size: 15px;
            transition: all 0.3s;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .btn-secondary { background: #95a5a6; color: white; margin-left: 10px; }
        .btn:hover { transform: translateY(-2px); }
        
        .section-divider {
            margin: 30px 0;
            border-top: 2px solid #f0f0f0;
            padding-top: 30px;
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
            <a href="profil.php" style="background: #f0f0ff; color: #667eea;">👤 Profil</a>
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
        
        <!-- PROFIL INFO -->
        <div class="card">
            <div class="profil-header">
                <div class="avatar">
                    <?php echo strtoupper(substr($user['prenom'], 0, 1) . substr($user['nom'], 0, 1)); ?>
                </div>
                <div class="profil-info">
                    <h3><?php echo htmlspecialchars($user['prenom'] . ' ' . $user['nom']); ?></h3>
                    <p>Client depuis <?php echo date('d/m/Y', strtotime($user['created_at'])); ?></p>
                </div>
            </div>
            
            <h2>✏️ Modifier mes informations</h2>
            <form method="POST" action="">
                <input type="hidden" name="update_profil" value="1">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nom *</label>
                        <input type="text" name="nom" value="<?php echo htmlspecialchars($user['nom']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Prénom *</label>
                        <input type="text" name="prenom" value="<?php echo htmlspecialchars($user['prenom']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Email *</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Téléphone</label>
                        <input type="text" name="telephone" value="<?php echo htmlspecialchars($user['telephone'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-group" style="margin-top: 10px;">
                    <label>Rôle</label>
                    <input type="text" value="<?php echo ucfirst($user['role']); ?>" disabled>
                </div>
                
                <div class="form-group">
                    <label>Statut</label>
                    <input type="text" value="<?php echo ucfirst($user['statut']); ?>" disabled>
                </div>
                
                <button type="submit" class="btn btn-primary">💾 Enregistrer les modifications</button>
            </form>
        </div>
        
        <!-- CHANGER MOT DE PASSE -->
        <div class="card">
            <h2>🔐 Changer mon mot de passe</h2>
            <form method="POST" action="">
                <input type="hidden" name="change_password" value="1">
                
                <div class="form-group">
                    <label>Ancien mot de passe *</label>
                    <input type="password" name="ancien_password" required placeholder="••••••••">
                </div>
                <div class="form-group">
                    <label>Nouveau mot de passe *</label>
                    <input type="password" name="nouveau_password" required placeholder="Min. 6 caractères">
                </div>
                <div class="form-group">
                    <label>Confirmer le nouveau mot de passe *</label>
                    <input type="password" name="confirm_password" required placeholder="••••••••">
                </div>
                
                <button type="submit" class="btn btn-primary">🔐 Changer le mot de passe</button>
            </form>
        </div>
    </div>
</body>
</html>