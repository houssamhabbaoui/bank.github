<?php
// client/historique.php
require_once '../config/connexion.php';
checkRole('client');

$userId = $_SESSION['utilisateur_id'];

// Récupérer les transactions du client
$transactions = $pdo->prepare("
    SELECT t.*, 
           cs.numero_compte as compte_source_num,
           cd.numero_compte as compte_dest_num,
           cs_u.nom as cs_nom, cs_u.prenom as cs_prenom,
           cd_u.nom as cd_nom, cd_u.prenom as cd_prenom
    FROM transactions t
    LEFT JOIN comptes cs ON t.compte_source_id = cs.compte_id
    LEFT JOIN utilisateurs cs_u ON cs.utilisateur_id = cs_u.utilisateur_id
    LEFT JOIN comptes cd ON t.compte_dest_id = cd.compte_id
    LEFT JOIN utilisateurs cd_u ON cd.utilisateur_id = cd_u.utilisateur_id
    WHERE t.compte_source_id IN (SELECT compte_id FROM comptes WHERE utilisateur_id = ?)
       OR t.compte_dest_id IN (SELECT compte_id FROM comptes WHERE utilisateur_id = ?)
    ORDER BY t.date_transaction DESC
");
$transactions->execute([$userId, $userId]);
$transactions = $transactions->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Historique - Banque HBE</title>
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
        
        .container { max-width: 1200px; margin: 30px auto; padding: 0 20px; }
        
        .card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .card h2 { margin-bottom: 25px; color: #2c3e50; }
        
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 15px 12px; text-align: left; border-bottom: 1px solid #ecf0f1; }
        th { background: #f8f9fa; color: #7f8c8d; font-weight: 600; }
        tr:hover { background: #f8f9fa; }
        
        .badge { padding: 5px 12px; border-radius: 15px; font-size: 12px; font-weight: 600; }
        .badge-depot { background: #d4edda; color: #155724; }
        .badge-retrait { background: #f8d7da; color: #721c24; }
        .badge-virement { background: #cce5ff; color: #004085; }
        .badge-valide { background: #d4edda; color: #155724; }
        
        .montant { font-weight: bold; font-size: 15px; }
        .montant-entree { color: #2ecc71; }
        .montant-sortie { color: #e74c3c; }
        
        .compte-info { font-family: monospace; color: #667eea; }
    </style>
</head>
<body>
    <nav class="navbar">
        <h1>🏦 Banque HBE</h1>
        <div class="nav-links">
            <a href="dashboard.php">💳 Mes Comptes</a>
            <a href="virement.php">💸 Virement</a>
            <a href="historique.php" style="background: #f0f0ff; color: #667eea;">📜 Historique</a>
            <a href="profil.php">👤 Profil</a>
            <span>👋 <?php echo htmlspecialchars($_SESSION['prenom']); ?></span>
            <a href="../auth/logout.php" class="btn-logout">Déconnexion</a>
        </div>
    </nav>
    
    <div class="container">
        <div class="card">
            <h2>📜 Historique de mes Transactions</h2>
            
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Montant</th>
                        <th>De</th>
                        <th>Vers</th>
                        <th>Description</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $tx): 
                        // Déterminer si c'est une entrée ou sortie pour le client
                        $mesComptes = $pdo->prepare("SELECT compte_id FROM comptes WHERE utilisateur_id = ?");
                        $mesComptes->execute([$userId]);
                        $mesComptesIds = array_column($mesComptes->fetchAll(), 'compte_id');
                        
                        $isEntree = in_array($tx['compte_dest_id'], $mesComptesIds);
                        $isSortie = in_array($tx['compte_source_id'], $mesComptesIds);
                    ?>
                    <tr>
                        <td><?php echo date('d/m/Y H:i', strtotime($tx['date_transaction'])); ?></td>
                        <td>
                            <span class="badge badge-<?php echo $tx['type']; ?>">
                                <?php 
                                $icons = ['depot' => '⬇️', 'retrait' => '⬆️', 'virement' => '🔄'];
                                echo $icons[$tx['type']] . ' ' . ucfirst($tx['type']); 
                                ?>
                            </span>
                        </td>
                        <td class="montant <?php echo $isEntree ? 'montant-entree' : 'montant-sortie'; ?>">
                            <?php 
                            if ($tx['type'] == 'depot') echo '+';
                            elseif ($tx['type'] == 'retrait') echo '-';
                            else echo $isEntree ? '+' : '-';
                            echo number_format($tx['montant'], 2); 
                            ?> DH
                        </td>
                        <td>
                            <?php if ($tx['compte_source_num']): ?>
                                <span class="compte-info"><?php echo $tx['compte_source_num']; ?></span>
                                <br><small><?php echo $tx['cs_prenom'] . ' ' . $tx['cs_nom']; ?></small>
                            <?php else: ?>
                                <span style="color: #7f8c8d;">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($tx['compte_dest_num']): ?>
                                <span class="compte-info"><?php echo $tx['compte_dest_num']; ?></span>
                                <br><small><?php echo $tx['cd_prenom'] . ' ' . $tx['cd_nom']; ?></small>
                            <?php else: ?>
                                <span style="color: #7f8c8d;">-</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($tx['description'] ?? '-'); ?></td>
                        <td><span class="badge badge-valide"><?php echo $tx['statut']; ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <?php if (empty($transactions)): ?>
                <p style="text-align: center; padding: 40px; color: #7f8c8d;">
                    Aucune transaction pour le moment.
                </p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>