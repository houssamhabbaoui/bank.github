<?php
// admin/credits.php - VERSION SANS JOIN
require_once '../config/connexion.php';
checkRole('admin');

$message = '';
$error = '';

// === SUPPRESSION ===
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM credits WHERE credit_id = ?");
        $stmt->execute([$_GET['delete']]);
        $message = "Crédit supprimé!";
    } catch (PDOException $e) {
        $error = "Erreur: " . $e->getMessage();
    }
}

// === AJOUT / MODIFICATION ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $credit_id = $_POST['credit_id'] ?? '';
    $utilisateur_id = $_POST['utilisateur_id'] ?? '';
    $montant = $_POST['montant'] ?? 0;
    $taux_interet = $_POST['taux_interet'] ?? 5;
    $duree_mois = $_POST['duree_mois'] ?? 12;
    $statut = $_POST['statut'] ?? 'en_attente';
    
    if (empty($utilisateur_id) || $montant <= 0) {
        $error = "Client et montant obligatoires!";
    } else {
        try {
            $mensualite = $montant / $duree_mois;
            
            if (!empty($credit_id)) {
                $stmt = $pdo->prepare("UPDATE credits SET utilisateur_id=?, montant=?, taux_interet=?, duree_mois=?, mensualite=?, statut=? WHERE credit_id=?");
                $stmt->execute([$utilisateur_id, $montant, $taux_interet, $duree_mois, $mensualite, $statut, $credit_id]);
                $message = "Crédit modifié!";
            } else {
                $stmt = $pdo->prepare("INSERT INTO credits (utilisateur_id, montant, taux_interet, duree_mois, mensualite, statut, date_debut) VALUES (?, ?, ?, ?, ?, ?, CURDATE())");
                $stmt->execute([$utilisateur_id, $montant, $taux_interet, $duree_mois, $mensualite, $statut]);
                $message = "Crédit créé!";
            }
        } catch (PDOException $e) {
            $error = "Erreur: " . $e->getMessage();
        }
    }
}

// Récupérer crédit à modifier
$editCredit = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM credits WHERE credit_id = ?");
    $stmt->execute([$_GET['edit']]);
    $editCredit = $stmt->fetch();
}

// Clients pour select
$clients = $pdo->query("SELECT utilisateur_id, nom, prenom FROM utilisateurs WHERE role = 'client' ORDER BY nom")->fetchAll();

// Récupérer tous les crédits (SANS JOIN
try {
    $credits = $pdo->query("SELECT * FROM credits ORDER BY date_demande DESC")->fetchAll();
    
    // Récuperer noms clients 
    foreach ($credits as &$credit) {
        $stmt = $pdo->prepare("SELECT nom, prenom FROM utilisateurs WHERE utilisateur_id = ?");
        $stmt->execute([$credit['utilisateur_id']]);
        $client = $stmt->fetch();
        $credit['nom'] = $client['nom'] ?? 'Inconnu';
        $credit['prenom'] = $client['prenom'] ?? '';
    }
    
} catch (PDOException $e) {
    $credits = [];
    $error = "Erreur: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Crédits - Banque HBE</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', sans-serif; background: #f5f6fa; }
        
        .sidebar {
            width: 250px;
            height: 100vh;
            background: #2c3e50;
            position: fixed;
            color: white;
        }
        .sidebar-header { padding: 30px 20px; text-align: center; border-bottom: 1px solid #34495e; }
        .sidebar-menu { list-style: none; padding: 20px 0; }
        .sidebar-menu a {
            display: block;
            padding: 15px 25px;
            color: #bdc3c7;
            text-decoration: none;
        }
        .sidebar-menu a:hover, .sidebar-menu a.active {
            background: #34495e;
            color: white;
            border-left: 4px solid #667eea;
        }
        
        .main-content { margin-left: 250px; padding: 30px; }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        .btn-logout { background: #e74c3c; color: white; padding: 10px 20px; border-radius: 5px; text-decoration: none; }
        
        .alert { padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; }
        .alert-error { background: #f8d7da; color: #721c24; }
        
        .card { background: white; border-radius: 10px; padding: 25px; margin-bottom: 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .card h2 { margin-bottom: 20px; color: #2c3e50; }
        
        .form-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 8px; color: #555; font-weight: 600; }
        .form-group input, .form-group select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
        }
        
        .btn { padding: 12px 25px; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; }
        .btn-primary { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; }
        .btn-secondary { background: #95a5a6; color: white; margin-left: 10px; }
        
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ecf0f1; }
        th { background: #f8f9fa; color: #7f8c8d; font-weight: 600; }
        
        .badge { padding: 5px 12px; border-radius: 15px; font-size: 12px; font-weight: 600; }
        .badge-en_attente { background: #fff3cd; color: #856404; }
        .badge-approuve { background: #d4edda; color: #155724; }
        .badge-refuse { background: #f8d7da; color: #721c24; }
        .badge-rembourse { background: #cce5ff; color: #004085; }
        
        .montant { font-weight: bold; color: #2c3e50; }
        
        .actions { display: flex; gap: 8px; }
        .btn-icon { padding: 8px 12px; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; color: white; text-decoration: none; }
        .btn-edit { background: #3498db; }
        .btn-delete { background: #e74c3c; }
        
        .empty { text-align: center; padding: 40px; color: #7f8c8d; }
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
            <li><a href="utilisateurs.php">👥 Utilisateurs</a></li>
            <li><a href="comptes.php">💳 Comptes</a></li>
            <li><a href="transactions.php">💰 Transactions</a></li>
            <li><a href="credits.php" class="active">📋 Crédits</a></li>
            <li><a href="logs.php">🔒 Logs</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <div class="header">
            <h1>📋 Gestion des Crédits</h1>
            <div>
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
        
        <!-- FORMULAIRE -->
        <div class="card">
            <h2><?php echo $editCredit ? '✏️ Modifier' : '➕ Nouveau Crédit'; ?></h2>
            <form method="POST" action="">
                <input type="hidden" name="credit_id" value="<?php echo $editCredit['credit_id'] ?? ''; ?>">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Client *</label>
                        <select name="utilisateur_id" required>
                            <option value="">Choisir...</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?php echo $c['utilisateur_id']; ?>" <?php echo ($editCredit['utilisateur_id'] ?? '') == $c['utilisateur_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['prenom'] . ' ' . $c['nom']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Montant (DH) *</label>
                        <input type="number" name="montant" step="0.01" min="1" value="<?php echo $editCredit['montant'] ?? ''; ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Taux (%)</label>
                        <input type="number" name="taux_interet" step="0.01" value="<?php echo $editCredit['taux_interet'] ?? '5'; ?>">
                    </div>
                    <div class="form-group">
                        <label>Durée (mois) *</label>
                        <input type="number" name="duree_mois" min="1" value="<?php echo $editCredit['duree_mois'] ?? '12'; ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Statut</label>
                        <select name="statut">
                            <option value="en_attente" <?php echo ($editCredit['statut'] ?? '') == 'en_attente' ? 'selected' : ''; ?>>En attente</option>
                            <option value="approuve" <?php echo ($editCredit['statut'] ?? '') == 'approuve' ? 'selected' : ''; ?>>Approuvé</option>
                            <option value="refuse" <?php echo ($editCredit['statut'] ?? '') == 'refuse' ? 'selected' : ''; ?>>Refusé</option>
                            <option value="rembourse" <?php echo ($editCredit['statut'] ?? '') == 'rembourse' ? 'selected' : ''; ?>>Remboursé</option>
                        </select>
                    </div>
                </div>
                
                <div style="margin-top: 20px;">
                    <button type="submit" class="btn btn-primary"><?php echo $editCredit ? '💾 Enregistrer' : '➕ Créer'; ?></button>
                    <?php if ($editCredit): ?>
                        <a href="credits.php" class="btn btn-secondary">❌ Annuler</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        
        <!-- LISTE -->
        <div class="card">
            <h2>📋 Liste des Crédits</h2>
            
            <?php if (empty($credits)): ?>
                <div class="empty">
                    <p>Aucun crédit trouvé.</p>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Client</th>
                            <th>Montant</th>
                            <th>Taux</th>
                            <th>Durée</th>
                            <th>Mensualité</th>
                            <th>Statut</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($credits as $c): ?>
                        <tr>
                            <td>#<?php echo $c['credit_id']; ?></td>
                            <td><?php echo htmlspecialchars(($c['prenom'] ?? '') . ' ' . ($c['nom'] ?? 'Inconnu')); ?></td>
                            <td class="montant"><?php echo number_format($c['montant'], 2); ?> DH</td>
                            <td><?php echo $c['taux_interet']; ?>%</td>
                            <td><?php echo $c['duree_mois']; ?> mois</td>
                            <td class="montant"><?php echo number_format($c['mensualite'], 2); ?> DH</td>
                            <td>
                                <span class="badge badge-<?php echo $c['statut']; ?>">
                                    <?php echo str_replace('_', ' ', $c['statut']); ?>
                                </span>
                            </td>
                            <td><?php echo date('d/m/Y', strtotime($c['date_demande'])); ?></td>
                            <td>
                                <div class="actions">
                                    <a href="?edit=<?php echo $c['credit_id']; ?>" class="btn-icon btn-edit">✏️</a>
                                    <a href="?delete=<?php echo $c['credit_id']; ?>" class="btn-icon btn-delete" onclick="return confirm('Supprimer?')">🗑️</a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>