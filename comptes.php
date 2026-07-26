<?php
// admin/comptes.php
require_once '../config/connexion.php';
checkRole('admin');

$message = '';
$error = '';

// === SUPPRESSION ===
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = $_GET['delete'];
    try {
        // Vérifier si le compte a des transactions
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE compte_source_id = ? OR compte_dest_id = ?");
        $stmt->execute([$id, $id]);
        $nbTransactions = $stmt->fetchColumn();
        
        if ($nbTransactions > 0) {
            $error = "Impossible de supprimer: ce compte a des transactions associées!";
        } else {
            $stmt = $pdo->prepare("DELETE FROM comptes WHERE compte_id = ?");
            $stmt->execute([$id]);
            $message = "Compte supprimé avec succès!";
        }
    } catch (PDOException $e) {
        $error = "Erreur de suppression: " . $e->getMessage();
    }
}

// === BLOQUER/DÉBLOQUER ===
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $id = $_GET['toggle'];
    $stmt = $pdo->prepare("SELECT statut FROM comptes WHERE compte_id = ?");
    $stmt->execute([$id]);
    $compte = $stmt->fetch();
    
    if ($compte) {
        $newStatut = $compte['statut'] == 'actif' ? 'bloque' : 'actif';
        $stmt = $pdo->prepare("UPDATE comptes SET statut = ? WHERE compte_id = ?");
        $stmt->execute([$newStatut, $id]);
        $message = "Statut du compte mis à jour: " . $newStatut;
    }
}

// === AJOUT / MODIFICATION ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $compte_id = $_POST['compte_id'] ?? '';
    $utilisateur_id = $_POST['utilisateur_id'] ?? '';
    $numero_compte = trim($_POST['numero_compte'] ?? '');
    $type_compte = $_POST['type_compte'] ?? 'courant';
    $solde = $_POST['solde'] ?? 0;
    $statut = $_POST['statut'] ?? 'actif';
    $date_ouverture = $_POST['date_ouverture'] ?? date('Y-m-d');
    
    if (empty($utilisateur_id) || empty($numero_compte)) {
        $error = "Le client et le numéro de compte sont obligatoires!";
    } elseif (!is_numeric($solde) || $solde < 0) {
        $error = "Le solde doit être un nombre positif!";
    } else {
        try {
            if (!empty($compte_id)) {
                // MODIFICATION
                $stmt = $pdo->prepare("UPDATE comptes SET utilisateur_id=?, numero_compte=?, type_compte=?, solde=?, statut=?, date_ouverture=? WHERE compte_id=?");
                $stmt->execute([$utilisateur_id, $numero_compte, $type_compte, $solde, $statut, $date_ouverture, $compte_id]);
                $message = "Compte modifié avec succès!";
            } else {
                // AJOUT
                $stmt = $pdo->prepare("INSERT INTO comptes (utilisateur_id, numero_compte, type_compte, solde, statut, date_ouverture) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$utilisateur_id, $numero_compte, $type_compte, $solde, $statut, $date_ouverture]);
                $message = "Compte créé avec succès!";
            }
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $error = "Ce numéro de compte existe déjà!";
            } else {
                $error = "Erreur: " . $e->getMessage();
            }
        }
    }
}

// Récupérer le compte à modifier
$editCompte = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM comptes WHERE compte_id = ?");
    $stmt->execute([$_GET['edit']]);
    $editCompte = $stmt->fetch();
}

// Récupérer tous les clients pour le select
$clients = $pdo->query("SELECT utilisateur_id, nom, prenom, email FROM utilisateurs WHERE role = 'client' AND statut = 'actif' ORDER BY nom")->fetchAll();

// Récupérer tous les comptes avec info client
$search = $_GET['search'] ?? '';
$typeFilter = $_GET['type_filter'] ?? '';
$statutFilter = $_GET['statut_filter'] ?? '';

$sql = "SELECT c.*, u.nom, u.prenom, u.email,
        (SELECT COUNT(*) FROM transactions WHERE compte_source_id = c.compte_id OR compte_dest_id = c.compte_id) as nb_transactions
        FROM comptes c
        JOIN utilisateurs u ON c.utilisateur_id = u.utilisateur_id
        WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (c.numero_compte LIKE ? OR u.nom LIKE ? OR u.prenom LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($typeFilter)) {
    $sql .= " AND c.type_compte = ?";
    $params[] = $typeFilter;
}

if (!empty($statutFilter)) {
    $sql .= " AND c.statut = ?";
    $params[] = $statutFilter;
}

$sql .= " ORDER BY c.date_creation DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$comptes = $stmt->fetchAll();

// Générer numéro de compte auto
function generateNumeroCompte() {
    return 'HBE' . date('Y') . strtoupper(substr(uniqid(), -6));
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Gestion Comptes - Banque HBE</title>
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
            grid-template-columns: repeat(3, 1fr);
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
            flex-wrap: wrap;
        }
        .search-bar input,
        .search-bar select {
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
        }
        .search-bar input { flex: 1; min-width: 200px; }
        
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
        .badge-courant { background: #e3f2fd; color: #1565c0; }
        .badge-epargne { background: #fff3e0; color: #e65100; }
        
        .solde {
            font-weight: bold;
            font-size: 16px;
        }
        .solde-positif { color: #2ecc71; }
        .solde-zero { color: #7f8c8d; }
        
        .actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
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
        .btn-view { background: #9b59b6; color: white; }
        .btn-icon:hover { opacity: 0.8; }
        
        .compte-number {
            font-family: monospace;
            font-size: 15px;
            letter-spacing: 1px;
            font-weight: 600;
            color: #2c3e50;
        }
        
        .client-info {
            display: flex;
            flex-direction: column;
        }
        .client-info strong {
            color: #2c3e50;
        }
        .client-info small {
            color: #7f8c8d;
            font-size: 12px;
        }
   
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
            <li><a href="comptes.php" class="active">💳 Comptes</a></li>
            <li><a href="transactions.php">💰 Transactions</a></li>
            <li><a href="credits.php">📋 Crédits</a></li>
            <li><a href="logs.php">🔒 Logs</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <div class="header">
            <h1>Gestion des Comptes</h1>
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
            <h2><?php echo $editCompte ? '✏️ Modifier Compte' : '➕ Ajouter Compte'; ?></h2>
            <form method="POST" action="">
                <input type="hidden" name="compte_id" value="<?php echo $editCompte['compte_id'] ?? ''; ?>">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Client *</label>
                        <select name="utilisateur_id" required>
                            <option value="">Sélectionner un client...</option>
                            <?php foreach ($clients as $client): ?>
                                <option value="<?php echo $client['utilisateur_id']; ?>" 
                                    <?php echo ($editCompte['utilisateur_id'] ?? '') == $client['utilisateur_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($client['prenom'] . ' ' . $client['nom'] . ' (' . $client['email'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Numéro de Compte *</label>
                        <input type="text" name="numero_compte" 
                               value="<?php echo $editCompte['numero_compte'] ?? generateNumeroCompte(); ?>" 
                               required placeholder="HBE2024XXXXXX">
                    </div>
                    <div class="form-group">
                        <label>Type de Compte</label>
                        <select name="type_compte">
                            <option value="courant" <?php echo ($editCompte['type_compte'] ?? '') == 'courant' ? 'selected' : ''; ?>>Courant</option>
                            <option value="epargne" <?php echo ($editCompte['type_compte'] ?? '') == 'epargne' ? 'selected' : ''; ?>>Épargne</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Solde Initial (DH)</label>
                        <input type="number" name="solde" step="0.01" min="0" 
                               value="<?php echo $editCompte['solde'] ?? '0.00'; ?>">
                    </div>
                    <div class="form-group">
                        <label>Statut</label>
                        <select name="statut">
                            <option value="actif" <?php echo ($editCompte['statut'] ?? '') == 'actif' ? 'selected' : ''; ?>>Actif</option>
                            <option value="bloque" <?php echo ($editCompte['statut'] ?? '') == 'bloque' ? 'selected' : ''; ?>>Bloqué</option>
                            <option value="ferme" <?php echo ($editCompte['statut'] ?? '') == 'ferme' ? 'selected' : ''; ?>>Fermé</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Date d'ouverture</label>
                        <input type="date" name="date_ouverture" 
                               value="<?php echo $editCompte['date_ouverture'] ?? date('Y-m-d'); ?>">
                    </div>
                </div>
                
                <div style="margin-top: 20px;">
                    <button type="submit" class="btn btn-primary">
                        <?php echo $editCompte ? '💾 Enregistrer' : '➕ Créer Compte'; ?>
                    </button>
                    <?php if ($editCompte): ?>
                        <a href="comptes.php" class="btn btn-secondary">❌ Annuler</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        
        <!-- LISTE DES COMPTES -->
        <div class="card">
            <h2>📋 Liste des Comptes</h2>
            
            <div class="search-bar">
                <form method="GET" action="" style="display: flex; gap: 15px; width: 100%; flex-wrap: wrap;">
                    <input type="text" name="search" placeholder="🔍 Rechercher par N° compte, nom client..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                    <select name="type_filter">
                        <option value="">Tous les types</option>
                        <option value="courant" <?php echo $typeFilter == 'courant' ? 'selected' : ''; ?>>Courant</option>
                        <option value="epargne" <?php echo $typeFilter == 'epargne' ? 'selected' : ''; ?>>Épargne</option>
                    </select>
                    <select name="statut_filter">
                        <option value="">Tous les statuts</option>
                        <option value="actif" <?php echo $statutFilter == 'actif' ? 'selected' : ''; ?>>Actif</option>
                        <option value="bloque" <?php echo $statutFilter == 'bloque' ? 'selected' : ''; ?>>Bloqué</option>
                        <option value="ferme" <?php echo $statutFilter == 'ferme' ? 'selected' : ''; ?>>Fermé</option>
                    </select>
                    <button type="submit" class="btn btn-primary">Filtrer</button>
                    <a href="comptes.php" class="btn btn-secondary">Réinitialiser</a>
                </form>
            </div>
            
            <div class="export-bar">
                <span class="export-label">📥 Export:</span>
                <a href="export.php?type=comptes&format=csv" class="btn-export btn-excel">Excel (.csv)</a>
                <a href="export.php?type=comptes&format=pdf" class="btn-export btn-pdf">PDF (.html)</a>
            </div>
                        
            <table>
                <thead>
                    <tr>
                        <th>N° Compte</th>
                        <th>Client</th>
                        <th>Type</th>
                        <th>Solde</th>
                        <th>Transactions</th>
                        <th>Statut</th>
                        <th>Date Ouverture</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($comptes as $compte): ?>
                    <tr>
                        <td>
                            <span class="compte-number">
                                <?php echo chunk_split($compte['numero_compte'], 4, ' '); ?>
                            </span>
                        </td>
                        <td>
                            <div class="client-info">
                                <strong><?php echo htmlspecialchars($compte['prenom'] . ' ' . $compte['nom']); ?></strong>
                                <small><?php echo htmlspecialchars($compte['email']); ?></small>
                            </div>
                        </td>
                        <td>
                            <span class="badge badge-<?php echo $compte['type_compte']; ?>">
                                <?php echo ucfirst($compte['type_compte']); ?>
                            </span>
                        </td>
                        <td>
                            <span class="solde <?php echo $compte['solde'] > 0 ? 'solde-positif' : 'solde-zero'; ?>">
                                <?php echo number_format($compte['solde'], 2); ?> DH
                            </span>
                        </td>
                        <td><?php echo $compte['nb_transactions']; ?></td>
                        <td>
                            <span class="badge badge-<?php echo $compte['statut']; ?>">
                                <?php echo $compte['statut']; ?>
                            </span>
                        </td>
                        <td><?php echo date('d/m/Y', strtotime($compte['date_ouverture'])); ?></td>
                        <td>
                            <div class="actions">
                                <a href="?edit=<?php echo $compte['compte_id']; ?>" class="btn-icon btn-edit">✏️</a>
                                
                                <a href="transactions.php?id=<?php echo $compte['compte_id']; ?>" class="btn-icon btn-view">📋</a>
                                
                                <?php if ($compte['statut'] == 'actif'): ?>
                                    <a href="?toggle=<?php echo $compte['compte_id']; ?>" 
                                       class="btn-icon btn-block" 
                                       onclick="return confirm('Bloquer ce compte?')">🔒</a>
                                <?php else: ?>
                                    <a href="?toggle=<?php echo $compte['compte_id']; ?>" 
                                       class="btn-icon btn-unblock"
                                       onclick="return confirm('Débloquer ce compte?')">🔓</a>
                                <?php endif; ?>
                                
                                <?php if ($compte['nb_transactions'] == 0): ?>
                                    <a href="?delete=<?php echo $compte['compte_id']; ?>" 
                                       class="btn-icon btn-delete"
                                       onclick="return confirm('Supprimer ce compte?')">🗑️</a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <?php if (empty($comptes)): ?>
                <p style="text-align: center; padding: 40px; color: #7f8c8d;">
                    Aucun compte trouvé.
                </p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>