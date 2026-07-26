<?php
// admin/transactions.php
require_once '../config/connexion.php';
checkRole('admin');

$message = '';
$error = '';

// === AJOUT TRANSACTION (Dépôt/Retrait/Virement) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $compte_source_id = $_POST['compte_source_id'] ?? null;
    $compte_dest_id = $_POST['compte_dest_id'] ?? null;
    $type = $_POST['type'] ?? '';
    $montant = $_POST['montant'] ?? 0;
    $description = trim($_POST['description'] ?? '');
    
    if (empty($type) || $montant <= 0) {
        $error = "Le type et le montant sont obligatoires!";
    } else {
        try {
            $pdo->beginTransaction();
            
            if ($type == 'depot') {
                // Dépôt: compte_dest_id = compte cible
                if (empty($compte_dest_id)) {
                    throw new Exception("Compte destinataire obligatoire pour un dépôt!");
                }
                $stmt = $pdo->prepare("UPDATE comptes SET solde = solde + ? WHERE compte_id = ? AND statut = 'actif'");
                $stmt->execute([$montant, $compte_dest_id]);
                
                if ($stmt->rowCount() == 0) {
                    throw new Exception("Compte destinataire invalide ou bloqué!");
                }
                
                $stmt = $pdo->prepare("INSERT INTO transactions (compte_dest_id, type, montant, description, statut) VALUES (?, ?, ?, ?, 'valide')");
                $stmt->execute([$compte_dest_id, 'depot', $montant, $description]);
                
            } elseif ($type == 'retrait') {
                // Retrait: compte_source_id = compte source
                if (empty($compte_source_id)) {
                    throw new Exception("Compte source obligatoire pour un retrait!");
                }
                // Vérifier solde
                $stmt = $pdo->prepare("SELECT solde FROM comptes WHERE compte_id = ?");
                $stmt->execute([$compte_source_id]);
                $solde = $stmt->fetchColumn();
                
                if ($solde < $montant) {
                    throw new Exception("Solde insuffisant! Solde actuel: " . number_format($solde, 2) . " DH");
                }
                
                $stmt = $pdo->prepare("UPDATE comptes SET solde = solde - ? WHERE compte_id = ? AND statut = 'actif'");
                $stmt->execute([$montant, $compte_source_id]);
                
                $stmt = $pdo->prepare("INSERT INTO transactions (compte_source_id, type, montant, description, statut) VALUES (?, ?, ?, ?, 'valide')");
                $stmt->execute([$compte_source_id, 'retrait', $montant, $description]);
                
            } elseif ($type == 'virement') {
                // Virement: compte_source_id → compte_dest_id
                if (empty($compte_source_id) || empty($compte_dest_id)) {
                    throw new Exception("Deux comptes obligatoires pour un virement!");
                }
                if ($compte_source_id == $compte_dest_id) {
                    throw new Exception("Les comptes source et destination doivent être différents!");
                }
                
                // Vérifier solde source
                $stmt = $pdo->prepare("SELECT solde FROM comptes WHERE compte_id = ?");
                $stmt->execute([$compte_source_id]);
                $solde = $stmt->fetchColumn();
                
                if ($solde < $montant) {
                    throw new Exception("Solde insuffisant sur le compte source!");
                }
                
                // Retirer de source
                $stmt = $pdo->prepare("UPDATE comptes SET solde = solde - ? WHERE compte_id = ? AND statut = 'actif'");
                $stmt->execute([$montant, $compte_source_id]);
                
                // Ajouter à destination
                $stmt = $pdo->prepare("UPDATE comptes SET solde = solde + ? WHERE compte_id = ? AND statut = 'actif'");
                $stmt->execute([$montant, $compte_dest_id]);
                
                $stmt = $pdo->prepare("INSERT INTO transactions (compte_source_id, compte_dest_id, type, montant, description, statut) VALUES (?, ?, ?, ?, ?, 'valide')");
                $stmt->execute([$compte_source_id, $compte_dest_id, 'virement', $montant, $description]);
            }
            
            $pdo->commit();
            $message = "Transaction effectuée avec succès!";
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}

// Récupérer tous les comptes actifs pour les selects
$comptes = $pdo->query("
    SELECT c.compte_id, c.numero_compte, c.solde, c.type_compte, u.nom, u.prenom 
    FROM comptes c 
    JOIN utilisateurs u ON c.utilisateur_id = u.utilisateur_id 
    WHERE c.statut = 'actif' 
    ORDER BY u.nom
")->fetchAll();

// Récupérer les transactions avec filtres
$search = $_GET['search'] ?? '';
$typeFilter = $_GET['type_filter'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

$sql = "SELECT t.*, 
        cs.numero_compte as compte_source_num, cs_u.nom as cs_nom, cs_u.prenom as cs_prenom,
        cd.numero_compte as compte_dest_num, cd_u.nom as cd_nom, cd_u.prenom as cd_prenom
        FROM transactions t
        LEFT JOIN comptes cs ON t.compte_source_id = cs.compte_id
        LEFT JOIN utilisateurs cs_u ON cs.utilisateur_id = cs_u.utilisateur_id
        LEFT JOIN comptes cd ON t.compte_dest_id = cd.compte_id
        LEFT JOIN utilisateurs cd_u ON cd.utilisateur_id = cd_u.utilisateur_id
        WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (t.description LIKE ? OR cs.numero_compte LIKE ? OR cd.numero_compte LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($typeFilter)) {
    $sql .= " AND t.type = ?";
    $params[] = $typeFilter;
}

if (!empty($dateFrom)) {
    $sql .= " AND DATE(t.date_transaction) >= ?";
    $params[] = $dateFrom;
}

if (!empty($dateTo)) {
    $sql .= " AND DATE(t.date_transaction) <= ?";
    $params[] = $dateTo;
}

$sql .= " ORDER BY t.date_transaction DESC LIMIT 100";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$transactions = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Gestion Transactions - Banque HBE</title>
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
        .sidebar-header { padding: 30px 20px; text-align: center; border-bottom: 1px solid #34495e; }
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
        
        .main-content { margin-left: 250px; padding: 30px; }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        .btn-logout { background: #e74c3c; color: white; padding: 10px 20px; border-radius: 5px; text-decoration: none; }
        
        .alert { padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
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
            font-size: 14px;
        }
        .form-group input:focus, .form-group select:focus { outline: none; border-color: #667eea; }
        
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }
        .btn-primary { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; }
        .btn-secondary { background: #95a5a6; color: white; margin-left: 10px; }
        .btn:hover { transform: translateY(-2px); }
        
        .search-bar { display: flex; gap: 15px; margin-bottom: 20px; flex-wrap: wrap; }
        .search-bar input, .search-bar select { padding: 12px; border: 2px solid #e0e0e0; border-radius: 8px; }
        .search-bar input { flex: 1; min-width: 200px; }
        
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 15px 12px; text-align: left; border-bottom: 1px solid #ecf0f1; }
        th { background: #f8f9fa; color: #7f8c8d; font-weight: 600; }
        tr:hover { background: #f8f9fa; }
        
        .badge { padding: 5px 12px; border-radius: 15px; font-size: 12px; font-weight: 600; }
        .badge-depot { background: #d4edda; color: #155724; }
        .badge-retrait { background: #f8d7da; color: #721c24; }
        .badge-virement { background: #cce5ff; color: #004085; }
        .badge-valide { background: #d4edda; color: #155724; }
        .badge-echec { background: #f8d7da; color: #721c24; }
        .badge-en_attente { background: #fff3cd; color: #856404; }
        
        .montant { font-weight: bold; font-size: 15px; }
        .montant-plus { color: #2ecc71; }
        .montant-moins { color: #e74c3c; }
        
        .compte-info { display: flex; flex-direction: column; }
        .compte-info strong { color: #2c3e50; font-family: monospace; }
        .compte-info small { color: #7f8c8d; font-size: 12px; }
        
        .tx-icon { font-size: 20px; margin-right: 5px; }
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
            <li><a href="transactions.php" class="active">💰 Transactions</a></li>
            <li><a href="credits.php">📋 Crédits</a></li>
            <li><a href="logs.php">🔒 Logs</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <div class="header">
            <h1>Gestion des Transactions</h1>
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
        
        <!-- FORMULAIRE NOUVELLE TRANSACTION -->
        <div class="card">
            <h2>💸 Nouvelle Transaction</h2>
            <form method="POST" action="">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Type de Transaction *</label>
                        <select name="type" id="typeSelect" onchange="updateForm()" required>
                            <option value="">Choisir...</option>
                            <option value="depot">💰 Dépôt</option>
                            <option value="retrait">💸 Retrait</option>
                            <option value="virement">🔄 Virement</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Montant (DH) *</label>
                        <input type="number" name="montant" step="0.01" min="1" required placeholder="0.00">
                    </div>
                    <div class="form-group">
                        <label>Description</label>
                        <input type="text" name="description" placeholder="Description de la transaction...">
                    </div>
                    <div class="form-group" id="sourceGroup" style="display:none;">
                        <label>Compte Source *</label>
                        <select name="compte_source_id">
                            <option value="">Sélectionner...</option>
                            <?php foreach ($comptes as $c): ?>
                                <option value="<?php echo $c['compte_id']; ?>">
                                    <?php echo $c['numero_compte']; ?> - <?php echo $c['prenom'] . ' ' . $c['nom']; ?> (<?php echo number_format($c['solde'], 2); ?> DH)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" id="destGroup" style="display:none;">
                        <label>Compte Destinataire *</label>
                        <select name="compte_dest_id">
                            <option value="">Sélectionner...</option>
                            <?php foreach ($comptes as $c): ?>
                                <option value="<?php echo $c['compte_id']; ?>">
                                    <?php echo $c['numero_compte']; ?> - <?php echo $c['prenom'] . ' ' . $c['nom']; ?> (<?php echo number_format($c['solde'], 2); ?> DH)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div style="margin-top: 20px;">
                    <button type="submit" class="btn btn-primary">✅ Effectuer Transaction</button>
                </div>
            </form>
        </div>
        
        <!-- LISTE DES TRANSACTIONS -->
        <div class="card">
            <h2>📋 Historique des Transactions</h2>
            
            <div class="search-bar">
                <form method="GET" action="" style="display: flex; gap: 15px; width: 100%; flex-wrap: wrap;">
                    <input type="text" name="search" placeholder="🔍 Rechercher..." value="<?php echo htmlspecialchars($search); ?>">
                    <select name="type_filter">
                        <option value="">Tous les types</option>
                        <option value="depot" <?php echo $typeFilter == 'depot' ? 'selected' : ''; ?>>Dépôt</option>
                        <option value="retrait" <?php echo $typeFilter == 'retrait' ? 'selected' : ''; ?>>Retrait</option>
                        <option value="virement" <?php echo $typeFilter == 'virement' ? 'selected' : ''; ?>>Virement</option>
                    </select>
                    <input type="date" name="date_from" value="<?php echo $dateFrom; ?>" placeholder="Du">
                    <input type="date" name="date_to" value="<?php echo $dateTo; ?>" placeholder="Au">
                    <button type="submit" class="btn btn-primary">Filtrer</button>
                    <a href="transactions.php" class="btn btn-secondary">Réinitialiser</a>
                </form>
            </div>
           
            <div class="export-bar">
                <span class="export-label">📥 Export:</span>
                <a href="export.php?type=transactions&format=csv" class="btn-export btn-excel">Excel (.csv)</a>
                <a href="export.php?type=transactions&format=pdf" class="btn-export btn-pdf">PDF (.html)</a>
            </div>
            
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Type</th>
                        <th>Montant</th>
                        <th>Compte Source</th>
                        <th>Compte Dest</th>
                        <th>Description</th>
                        <th>Date</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $tx): ?>
                    <tr>
                        <td>#<?php echo $tx['id_transactions']; ?></td>
                        <td>
                            <span class="badge badge-<?php echo $tx['type']; ?>">
                                <?php 
                                $icons = ['depot' => '⬇️', 'retrait' => '⬆️', 'virement' => '🔄'];
                                echo $icons[$tx['type']] . ' ' . ucfirst($tx['type']); 
                                ?>
                            </span>
                        </td>
                        <td class="montant <?php echo $tx['type'] == 'depot' ? 'montant-plus' : 'montant-moins'; ?>">
                            <?php echo ($tx['type'] == 'depot' ? '+' : '-') . number_format($tx['montant'], 2); ?> DH
                        </td>
                        <td>
                            <?php if ($tx['compte_source_num']): ?>
                                <div class="compte-info">
                                    <strong><?php echo $tx['compte_source_num']; ?></strong>
                                    <small><?php echo $tx['cs_prenom'] . ' ' . $tx['cs_nom']; ?></small>
                                </div>
                            <?php else: ?>
                                <span style="color: #7f8c8d;">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($tx['compte_dest_num']): ?>
                                <div class="compte-info">
                                    <strong><?php echo $tx['compte_dest_num']; ?></strong>
                                    <small><?php echo $tx['cd_prenom'] . ' ' . $tx['cd_nom']; ?></small>
                                </div>
                            <?php else: ?>
                                <span style="color: #7f8c8d;">-</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($tx['description'] ?? '-'); ?></td>
                        <td><?php echo date('d/m/Y H:i', strtotime($tx['date_transaction'])); ?></td>
                        <td>
                            <span class="badge badge-<?php echo $tx['statut']; ?>">
                                <?php echo str_replace('_', ' ', $tx['statut']); ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <?php if (empty($transactions)): ?>
                <p style="text-align: center; padding: 40px; color: #7f8c8d;">Aucune transaction trouvée.</p>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        function updateForm() {
            const type = document.getElementById('typeSelect').value;
            const sourceGroup = document.getElementById('sourceGroup');
            const destGroup = document.getElementById('destGroup');
            
            sourceGroup.style.display = 'none';
            destGroup.style.display = 'none';
            
            if (type === 'depot') {
                destGroup.style.display = 'block';
            } else if (type === 'retrait') {
                sourceGroup.style.display = 'block';
            } else if (type === 'virement') {
                sourceGroup.style.display = 'block';
                destGroup.style.display = 'block';
            }
        }
    </script>
</body>
</html>