<?php
// admin/logs.php - VERSION SIMPLE
require_once '../config/connexion.php';
checkRole('admin');

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Vérifier si table existe
try {
    $total = $pdo->query("SELECT COUNT(*) FROM logs_securite")->fetchColumn();
    $totalPages = ceil($total / $limit);
    
    $logs = $pdo->prepare("
        SELECT l.*, u.nom, u.prenom, u.email 
        FROM logs_securite l
        LEFT JOIN utilisateurs u ON l.utilisateur_id = u.utilisateur_id
        ORDER BY l.date_action DESC
        LIMIT ? OFFSET ?
    ");
    $logs->execute([$limit, $offset]);
    $logs = $logs->fetchAll();
    
} catch (PDOException $e) {
    
    $logs = [];
    $total = 0;
    $totalPages = 0;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Logs - Banque HBE</title>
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
        
        .card { background: white; border-radius: 10px; padding: 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .card h2 { margin-bottom: 20px; color: #2c3e50; }
        
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ecf0f1; }
        th { background: #f8f9fa; color: #7f8c8d; font-weight: 600; }
        
        .badge { padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; }
        .badge-connexion { background: #d4edda; color: #155724; }
        .badge-deconnexion { background: #cce5ff; color: #004085; }
        
        .empty { text-align: center; padding: 40px; color: #7f8c8d; }
        
        .pagination { display: flex; justify-content: center; gap: 10px; margin-top: 20px; }
        .pagination a { padding: 8px 15px; background: white; color: #667eea; text-decoration: none; border-radius: 5px; border: 1px solid #e0e0e0; }
        .pagination a.active { background: #667eea; color: white; }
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
            <li><a href="credits.php">📋 Crédits</a></li>
            <li><a href="logs.php" class="active">🔒 Logs</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <div class="header">
            <h1>🔒 Logs de Sécurité</h1>
            <div>
                <span>👤 <?php echo htmlspecialchars($_SESSION['prenom'] . ' ' . $_SESSION['nom']); ?></span>
                <a href="../auth/logout.php" class="btn-logout">Déconnexion</a>
            </div>
        </div>
        
        <div class="card">
            <h2>📋 Historique</h2>
            
            <?php if (empty($logs)): ?>
                <div class="empty">
                    <p>Aucun log trouvé.</p>
                    <p style="font-size: 14px; margin-top: 10px;">La table logs_securite est peut-être vide ou inexistante.</p>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Date</th>
                            <th>Utilisateur</th>
                            <th>Action</th>
                            <th>IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                        <tr>
                            <td>#<?php echo $log['log_id']; ?></td>
                            <td><?php echo date('d/m/Y H:i', strtotime($log['date_action'])); ?></td>
                            <td>
                                <?php if ($log['nom']): ?>
                                    <?php echo htmlspecialchars($log['prenom'] . ' ' . $log['nom']); ?>
                                <?php else: ?>
                                    <span style="color: #999;">Système</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo $log['action']; ?>">
                                    <?php echo ucfirst($log['action']); ?>
                                </span>
                            </td>
                            <td><?php echo $log['ip_adresse'] ?? '-'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <a href="?page=<?php echo $i; ?>" class="<?php echo $i == $page ? 'active' : ''; ?>"><?php echo $i; ?></a>
                    <?php endfor; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>