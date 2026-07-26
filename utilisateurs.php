<?php
// admin/utilisateurs.php
require_once '../config/connexion.php';
checkRole('admin');

$message = '';
$error = '';

// === SUPPRESSION ===
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = $_GET['delete'];
    // Empêcher la suppression de soi-même
    if ($id == $_SESSION['utilisateur_id']) {
        $error = "Vous ne pouvez pas supprimer votre propre compte!";
    } else {
        try {
            $stmt = $pdo->prepare("DELETE FROM utilisateurs WHERE utilisateur_id = ? AND role != 'admin'");
            $stmt->execute([$id]);
            if ($stmt->rowCount() > 0) {
                $message = "Utilisateur supprimé avec succès!";
            } else {
                $error = "Impossible de supprimer cet utilisateur (admin ou inexistant).";
            }
        } catch (PDOException $e) {
            $error = "Erreur de suppression: " . $e->getMessage();
        }
    }
}

// === BLOQUER/DÉBLOQUER ===
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $id = $_GET['toggle'];
    $stmt = $pdo->prepare("SELECT statut FROM utilisateurs WHERE utilisateur_id = ?");
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    
    if ($user) {
        $newStatut = $user['statut'] == 'actif' ? 'bloque' : 'actif';
        $stmt = $pdo->prepare("UPDATE utilisateurs SET statut = ? WHERE utilisateur_id = ?");
        $stmt->execute([$newStatut, $id]);
        $message = "Statut mis à jour: " . $newStatut;
    }
}

// === AJOUT / MODIFICATION ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['utilisateur_id'] ?? '';
    $nom = trim($_POST['nom'] ?? '');
    $prenom = trim($_POST['prenom'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $telephone = trim($_POST['telephone'] ?? '');
    $role = $_POST['role'] ?? 'client';
    $statut = $_POST['statut'] ?? 'actif';
    $password = $_POST['mot_de_passe'] ?? '';
    
    if (empty($nom) || empty($prenom) || empty($email)) {
        $error = "Les champs Nom, Prénom et Email sont obligatoires!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Email invalide!";
    } else {
        try {
            if (!empty($id)) {
                // MODIFICATION
                if (!empty($password)) {
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare("UPDATE utilisateurs SET nom=?, prenom=?, email=?, telephone=?, role=?, statut=?, mot_de_passe=? WHERE utilisateur_id=?");
                    $stmt->execute([$nom, $prenom, $email, $telephone, $role, $statut, $hash, $id]);
                } else {
                    $stmt = $pdo->prepare("UPDATE utilisateurs SET nom=?, prenom=?, email=?, telephone=?, role=?, statut=? WHERE utilisateur_id=?");
                    $stmt->execute([$nom, $prenom, $email, $telephone, $role, $statut, $id]);
                }
                $message = "Utilisateur modifié avec succès!";
            } else {
                // AJOUT
                if (empty($password)) {
                    $error = "Le mot de passe est obligatoire pour un nouvel utilisateur!";
                } else {
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare("INSERT INTO utilisateurs (nom, prenom, email, mot_de_passe, telephone, role, statut) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$nom, $prenom, $email, $hash, $telephone, $role, $statut]);
                    $message = "Utilisateur ajouté avec succès!";
                }
            }
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $error = "Cet email existe déjà!";
            } else {
                $error = "Erreur: " . $e->getMessage();
            }
        }
    }
}

// Récupérer l'utilisateur à modifier
$editUser = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE utilisateur_id = ?");
    $stmt->execute([$_GET['edit']]);
    $editUser = $stmt->fetch();
}

// Récupérer tous les utilisateurs
$search = $_GET['search'] ?? '';
$roleFilter = $_GET['role_filter'] ?? '';

$sql = "SELECT u.*, COUNT(c.compte_id) as nb_comptes 
        FROM utilisateurs u 
        LEFT JOIN comptes c ON u.utilisateur_id = c.utilisateur_id 
        WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (u.nom LIKE ? OR u.prenom LIKE ? OR u.email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($roleFilter)) {
    $sql .= " AND u.role = ?";
    $params[] = $roleFilter;
}

$sql .= " GROUP BY u.utilisateur_id ORDER BY u.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$utilisateurs = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Gestion Utilisateurs - Banque HBE</title>
        <style>
        /* Export Buttons */
        .export-bar {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
            border-left: 4px solid #667eea;
        }
        .export-label {
            font-weight: 600;
            color: #2c3e50;
            margin-right: 10px;
        }
        .btn-export {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s;
        }
        .btn-export:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .btn-excel {
            background: #217346;
            color: white;
        }
        .btn-excel:hover {
            background: #1a5c38;
        }
        .btn-pdf {
            background: #e74c3c;
            color: white;
        }
        .btn-pdf:hover {
            background: #c0392b;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', sans-serif; background: #f5f6fa; }
        
        .sidebar {
            width: 250px;
            height: 100vh;
            background: #2c3e50;
            position: fixed;
            color: white;
        }
        .sidebar-header {
            padding: 30px 20px;
            text-align: center;
            border-bottom: 1px solid #34495e;
        }
        .sidebar-menu { list-style: none; padding: 20px 0; }
        .sidebar-menu a {
            display: block;
            padding: 15px 25px;
            color: #bdc3c7;
            text-decoration: none;
            transition: all 0.3s;
        }
        .sidebar-menu a:hover, .sidebar-menu a.active {
            background: #34495e;
            color: white;
            border-left: 4px solid #667eea;
        }
        
        .main-content {
            margin-left: 250px;
            padding: 30px;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        .btn-logout {
            background: #e74c3c;
            color: white;
            padding: 10px 20px;
            border-radius: 5px;
            text-decoration: none;
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        .card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .card h2 {
            margin-bottom: 20px;
            color: #2c3e50;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #555;
            font-weight: 600;
        }
        .form-group input,
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
        }
        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
        }
        .form-full { grid-column: 1 / -1; }
        
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .btn-secondary {
            background: #95a5a6;
            color: white;
            margin-left: 10px;
        }
        .btn:hover { transform: translateY(-2px); }
        
        .search-bar {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
        }
        .search-bar input,
        .search-bar select {
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
        }
        .search-bar input { flex: 1; }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 15px 12px;
            text-align: left;
            border-bottom: 1px solid #ecf0f1;
        }
        th {
            background: #f8f9fa;
            color: #7f8c8d;
            font-weight: 600;
        }
        tr:hover { background: #f8f9fa; }
        
        .badge {
            padding: 5px 12px;
            border-radius: 15px;
            font-size: 12px;
            font-weight: 600;
        }
        .badge-actif { background: #d4edda; color: #155724; }
        .badge-bloque { background: #f8d7da; color: #721c24; }
        .badge-ferme { background: #e2e3e5; color: #383d41; }
        .badge-admin { background: #e3f2fd; color: #1565c0; }
        .badge-client { background: #fff3e0; color: #e65100; }
        
        .actions {
            display: flex;
            gap: 8px;
        }
        .btn-icon {
            padding: 8px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 13px;
            text-decoration: none;
            display: inline-block;
        }
        .btn-edit { background: #3498db; color: white; }
        .btn-block { background: #f39c12; color: white; }
        .btn-unblock { background: #2ecc71; color: white; }
        .btn-delete { background: #e74c3c; color: white; }
        .btn-icon:hover { opacity: 0.8; }
        
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        .modal-overlay.active { display: flex; }
        .modal {
            background: white;
            padding: 30px;
            border-radius: 15px;
            max-width: 500px;
            width: 90%;
        }
        .modal h3 { margin-bottom: 20px; color: #2c3e50; }
        .modal-buttons { display: flex; gap: 10px; margin-top: 20px; }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="sidebar-header">
            <h2>🏦 Banque HBE</h2>
            <p>Panel Admin</p>
        </div>
        <ul class="sidebar-menu">
            <li><a href="dashboard.php">📊 Dashboard</a></li>
            <li><a href="utilisateurs.php" class="active">👥 Utilisateurs</a></li>
            <li><a href="comptes.php">💳 Comptes</a></li>
            <li><a href="transactions.php">💰 Transactions</a></li>
            <li><a href="credits.php">📋 Crédits</a></li>
            <li><a href="logs.php">🔒 Logs</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <div class="header">
            <h1>Gestion des Utilisateurs</h1>
            <div class="user-info">
                <span>👤 <?php echo htmlspecialchars($_SESSION['prenom'] . ' ' . $_SESSION['nom']); ?></span>
                <a href="../auth/logout.php" class="btn-logout">Déconnexion</a>
            </div>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <!-- FORMULAIRE AJOUT/MODIFICATION -->
        <div class="card">
            <h2><?php echo $editUser ? '✏️ Modifier Utilisateur' : '➕ Ajouter Utilisateur'; ?></h2>
            <form method="POST" action="">
                <input type="hidden" name="utilisateur_id" value="<?php echo $editUser['utilisateur_id'] ?? ''; ?>">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nom *</label>
                        <input type="text" name="nom" value="<?php echo htmlspecialchars($editUser['nom'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Prénom *</label>
                        <input type="text" name="prenom" value="<?php echo htmlspecialchars($editUser['prenom'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Email *</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($editUser['email'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Téléphone</label>
                        <input type="text" name="telephone" value="<?php echo htmlspecialchars($editUser['telephone'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label>Rôle</label>
                        <select name="role">
                            <option value="client" <?php echo ($editUser['role'] ?? '') == 'client' ? 'selected' : ''; ?>>Client</option>
                            <option value="admin" <?php echo ($editUser['role'] ?? '') == 'admin' ? 'selected' : ''; ?>>Admin</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Statut</label>
                        <select name="statut">
                            <option value="actif" <?php echo ($editUser['statut'] ?? '') == 'actif' ? 'selected' : ''; ?>>Actif</option>
                            <option value="bloque" <?php echo ($editUser['statut'] ?? '') == 'bloque' ? 'selected' : ''; ?>>Bloqué</option>
                            <option value="ferme" <?php echo ($editUser['statut'] ?? '') == 'ferme' ? 'selected' : ''; ?>>Fermé</option>
                        </select>
                    </div>
                    <div class="form-group <?php echo $editUser ? '' : 'form-full'; ?>">
                        <label>Mot de passe <?php echo $editUser ? '(laisser vide pour ne pas changer)' : '*'; ?></label>
                        <input type="password" name="mot_de_passe" <?php echo $editUser ? '' : 'required'; ?>>
                    </div>
                </div>
                
                <div style="margin-top: 20px;">
                    <button type="submit" class="btn btn-primary">
                        <?php echo $editUser ? '💾 Enregistrer' : '➕ Ajouter'; ?>
                    </button>
                    <?php if ($editUser): ?>
                        <a href="utilisateurs.php" class="btn btn-secondary">❌ Annuler</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        
        <!-- LISTE DES UTILISATEURS -->
        <div class="card">
            <h2>📋 Liste des Utilisateurs</h2>
            
            <div class="search-bar">
                <form method="GET" action="" style="display: flex; gap: 15px; width: 100%;">
                    <input type="text" name="search" placeholder="🔍 Rechercher par nom, prénom ou email..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                    <select name="role_filter">
                        <option value="">Tous les rôles</option>
                        <option value="admin" <?php echo $roleFilter == 'admin' ? 'selected' : ''; ?>>Admin</option>
                        <option value="client" <?php echo $roleFilter == 'client' ? 'selected' : ''; ?>>Client</option>
                    </select>
                    <button type="submit" class="btn btn-primary">Filtrer</button>
                    <a href="utilisateurs.php" class="btn btn-secondary">Réinitialiser</a>
                </form>
            </div>
          
            <div class="export-bar">
                <span class="export-label">📥 Export:</span>
                <a href="export.php?type=clients&format=csv" class="btn-export btn-excel">Excel (.csv)</a>
                <a href="export.php?type=clients&format=pdf" class="btn-export btn-pdf">PDF (.html)</a>
            </div>
            
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nom Complet</th>
                        <th>Email</th>
                        <th>Téléphone</th>
                        <th>Rôle</th>
                        <th>Comptes</th>
                        <th>Statut</th>
                        <th>Créé le</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($utilisateurs as $user): ?>
                    <tr>
                        <td>#<?php echo $user['utilisateur_id']; ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars($user['prenom'] . ' ' . $user['nom']); ?></strong>
                        </td>
                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                        <td><?php echo htmlspecialchars($user['telephone'] ?? '-'); ?></td>
                        <td>
                            <span class="badge badge-<?php echo $user['role']; ?>">
                                <?php echo ucfirst($user['role']); ?>
                            </span>
                        </td>
                        <td><?php echo $user['nb_comptes']; ?></td>
                        <td>
                            <span class="badge badge-<?php echo $user['statut']; ?>">
                                <?php echo $user['statut']; ?>
                            </span>
                        </td>
                        <td><?php echo date('d/m/Y', strtotime($user['created_at'])); ?></td>
                        <td>
                            <div class="actions">
                                <a href="?edit=<?php echo $user['utilisateur_id']; ?>" class="btn-icon btn-edit">✏️</a>
                                
                                <?php if ($user['statut'] == 'actif'): ?>
                                    <a href="?toggle=<?php echo $user['utilisateur_id']; ?>" 
                                       class="btn-icon btn-block" 
                                       onclick="return confirm('Bloquer cet utilisateur?')">🔒</a>
                                <?php else: ?>
                                    <a href="?toggle=<?php echo $user['utilisateur_id']; ?>" 
                                       class="btn-icon btn-unblock"
                                       onclick="return confirm('Débloquer cet utilisateur?')">🔓</a>
                                <?php endif; ?>
                                
                                <?php if ($user['utilisateur_id'] != $_SESSION['utilisateur_id'] && $user['role'] != 'admin'): ?>
                                    <a href="?delete=<?php echo $user['utilisateur_id']; ?>" 
                                       class="btn-icon btn-delete"
                                       onclick="return confirm('Supprimer définitivement cet utilisateur?')">🗑️</a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <?php if (empty($utilisateurs)): ?>
                <p style="text-align: center; padding: 40px; color: #7f8c8d;">
                    Aucun utilisateur trouvé.
                </p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>