<?php
// client/dashboard.php
require_once '../config/connexion.php';
checkRole('client');

$userId = $_SESSION['utilisateur_id'];

// Récupérer les comptes du client
$comptes = $pdo->prepare("
    SELECT c.*, 
           (SELECT COUNT(*) FROM transactions WHERE compte_source_id = c.compte_id OR compte_dest_id = c.compte_id) as nb_transactions
    FROM comptes c 
    WHERE c.utilisateur_id = ? 
    ORDER BY c.date_creation DESC
");
$comptes->execute([$userId]);
$comptes = $comptes->fetchAll();

// Récupérer les dernières transactions
$transactions = $pdo->prepare("
    SELECT t.*, 
           cs.numero_compte as compte_source_num,
           cd.numero_compte as compte_dest_num
    FROM transactions t
    LEFT JOIN comptes cs ON t.compte_source_id = cs.compte_id
    LEFT JOIN comptes cd ON t.compte_dest_id = cd.compte_id
    WHERE t.compte_source_id IN (SELECT compte_id FROM comptes WHERE utilisateur_id = ?)
       OR t.compte_dest_id IN (SELECT compte_id FROM comptes WHERE utilisateur_id = ?)
    ORDER BY t.date_transaction DESC
    LIMIT 10
");
$transactions->execute([$userId, $userId]);
$transactions = $transactions->fetchAll();

// Solde total
$soldeTotal = array_sum(array_column($comptes, 'solde'));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Mon Compte - Banque HBE</title>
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
        .nav-links a {
            color: #666;
            text-decoration: none;
            padding: 8px 15px;
            border-radius: 5px;
            transition: all 0.3s;
        }
        .nav-links a:hover { background: #f0f0ff; color: #667eea; }
        .btn-logout {
            background: #e74c3c;
            color: white !important;
        }
        
        .container {
            max-width: 1200px;
            margin: 30px auto;
            padding: 0 20px;
        }
        
        .welcome {
            margin-bottom: 30px;
        }
        .welcome h2 {
            color: #2c3e50;
            margin-bottom: 5px;
        }
        .welcome p { color: #7f8c8d; }
        
        .cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .account-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            position: relative;
            overflow: hidden;
        }
        .account-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, #667eea, #764ba2);
        }
        .card-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
        }
        .card-type {
            color: #7f8c8d;
            font-size: 14px;
        }
        .card-status {
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-actif { background: #d4edda; color: #155724; }
        .card-number {
            font-size: 20px;
            letter-spacing: 2px;
            color: #2c3e50;
            margin-bottom: 20px;
            font-family: monospace;
        }
        .card-balance {
            font-size: 32px;
            font-weight: bold;
            color: #667eea;
        }
        .card-balance span {
            font-size: 16px;
            color: #7f8c8d;
        }
        .card-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        .btn-action {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }
        .btn-deposit { background: #d4edda; color: #155724; }
        .btn-withdraw { background: #fff3cd; color: #856404; }
        .btn-transfer { background: #cce5ff; color: #004085; }
        .btn-action:hover { transform: translateY(-2px); }
        
        .section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .section h3 {
            margin-bottom: 20px;
            color: #2c3e50;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ecf0f1;
        }
        th { color: #7f8c8d; font-weight: 600; }
        .tx-type {
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .tx-depot { color: #2ecc71; }
        .tx-retrait { color: #e74c3c; }
        .tx-virement { color: #3498db; }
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
        <div class="welcome">
            <h2>Bonjour, <?php echo htmlspecialchars($_SESSION['prenom'] . ' ' . $_SESSION['nom']); ?>! 👋</h2>
            <p>Voici un aperçu de vos comptes</p>
        </div>
        
        <div class="cards-grid">
            <?php foreach ($comptes as $compte): ?>
            <div class="account-card">
                <div class="card-header">
                    <span class="card-type">Compte <?php echo ucfirst($compte['type_compte']); ?></span>
                    <span class="card-status status-<?php echo $compte['statut']; ?>"><?php echo $compte['statut']; ?></span>
                </div>
                <div class="card-number"><?php echo chunk_split($compte['numero_compte'], 4, ' '); ?></div>
                <div class="card-balance">
                    <?php echo number_format($compte['solde'], 2); ?> <span>DH</span>
                </div>
                <div class="card-actions">
                    <button class="btn-action btn-deposit" onclick="location.href='depot.php?compte=<?php echo $compte['compte_id']; ?>'">💰 Dépôt</button>
                    <button class="btn-action btn-withdraw" onclick="location.href='retrait.php?compte=<?php echo $compte['compte_id']; ?>'">💸 Retrait</button>
                    <button class="btn-action btn-transfer" onclick="location.href='virement.php?compte=<?php echo $compte['compte_id']; ?>'">🔄 Virement</button>
                </div>
            </div>
            <?php endforeach; ?>
            
            <?php if (empty($comptes)): ?>
    <div class="account-card" style="text-align: center; padding: 40px;">
        <p style="color: #7f8c8d; font-size: 18px;">Vous n'avez pas encore de compte.</p>
        <!-- هادا هو الزر المعدل -->
        <button class="btn-action btn-deposit" 
                style="margin-top: 20px; width: auto; padding: 15px 30px;"
                onclick="window.location.href='ouvrir_compte.php'">
            ➕ Ouvrir un compte
        </button>
    </div>
<?php endif; ?>
        </div>
        
        <div class="section">
            <h3>📜 Dernières Transactions</h3>
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Description</th>
                        <th>Montant</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $tx): ?>
                    <tr>
                        <td><?php echo date('d/m/Y H:i', strtotime($tx['date_transaction'])); ?></td>
                        <td>
                            <span class="tx-type tx-<?php echo $tx['type']; ?>">
                                <?php 
                                $icons = ['depot' => '⬇️', 'retrait' => '⬆️', 'virement' => '🔄'];
                                echo $icons[$tx['type']] . ' ' . ucfirst($tx['type']); 
                                ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($tx['description'] ?? '-'); ?></td>
                        <td style="font-weight: 600; color: <?php echo $tx['type'] == 'depot' ? '#2ecc71' : '#e74c3c'; ?>">
                            <?php echo ($tx['type'] == 'depot' ? '+' : '-') . number_format($tx['montant'], 2); ?> DH
                        </td>
                        <td><span class="card-status status-<?php echo $tx['statut']; ?>"><?php echo $tx['statut']; ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>