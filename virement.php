<?php
// client/virement.php
require_once '../config/connexion.php';
checkRole('client');

$userId = $_SESSION['utilisateur_id'];
$message = '';
$error = '';

// Récupérer les comptes du client
$mesComptes = $pdo->prepare("
    SELECT compte_id, numero_compte, solde, type_compte 
    FROM comptes 
    WHERE utilisateur_id = ? AND statut = 'actif'
");
$mesComptes->execute([$userId]);
$mesComptes = $mesComptes->fetchAll();

// Récupérer tous les comptes pour virement (sauf les siens)
$tousComptes = $pdo->query("
    SELECT c.compte_id, c.numero_compte, u.nom, u.prenom 
    FROM comptes c 
    JOIN utilisateurs u ON c.utilisateur_id = u.utilisateur_id 
    WHERE c.statut = 'actif' AND c.utilisateur_id != $userId
    ORDER BY u.nom
")->fetchAll();

// === EFFECTUER VIREMENT ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $compte_source = $_POST['compte_source'] ?? '';
    $compte_dest = $_POST['compte_dest'] ?? '';
    $montant = $_POST['montant'] ?? 0;
    $description = trim($_POST['description'] ?? '');
    
    if (empty($compte_source) || empty($compte_dest) || $montant <= 0) {
        $error = "Tous les champs sont obligatoires!";
    } elseif ($compte_source == $compte_dest) {
        $error = "Les comptes doivent être différents!";
    } else {
        try {
            $pdo->beginTransaction();
            
            // Vérifier que le compte source appartient au client
            $stmt = $pdo->prepare("SELECT solde FROM comptes WHERE compte_id = ? AND utilisateur_id = ? AND statut = 'actif'");
            $stmt->execute([$compte_source, $userId]);
            $solde = $stmt->fetchColumn();
            
            if ($solde === false) {
                throw new Exception("Compte source invalide!");
            }
            if ($solde < $montant) {
                throw new Exception("Solde insuffisant! Vous avez " . number_format($solde, 2) . " DH");
            }
            
            // Vérifier compte destinataire
            $stmt = $pdo->prepare("SELECT 1 FROM comptes WHERE compte_id = ? AND statut = 'actif'");
            $stmt->execute([$compte_dest]);
            if (!$stmt->fetch()) {
                throw new Exception("Compte destinataire invalide!");
            }
            
            // Effectuer le virement
            $stmt = $pdo->prepare("UPDATE comptes SET solde = solde - ? WHERE compte_id = ?");
            $stmt->execute([$montant, $compte_source]);
            
            $stmt = $pdo->prepare("UPDATE comptes SET solde = solde + ? WHERE compte_id = ?");
            $stmt->execute([$montant, $compte_dest]);
            
            // Enregistrer transaction
            $stmt = $pdo->prepare("
                INSERT INTO transactions (compte_source_id, compte_dest_id, type, montant, description, statut) 
                VALUES (?, ?, 'virement', ?, ?, 'valide')
            ");
            $stmt->execute([$compte_source, $compte_dest, $montant, $description]);
            
            $pdo->commit();
            $message = "Virement de " . number_format($montant, 2) . " DH effectué avec succès!";
            
            // Rafraîchir les soldes
            $mesComptes = $pdo->prepare("SELECT compte_id, numero_compte, solde, type_compte FROM comptes WHERE utilisateur_id = ? AND statut = 'actif'");
            $mesComptes->execute([$userId]);
            $mesComptes = $mesComptes->fetchAll();
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Virement - Banque HBE</title>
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
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .card h2 { margin-bottom: 25px; color: #2c3e50; }
        
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; color: #555; font-weight: 600; }
        .form-group select, .form-group input {
            width: 100%;
            padding: 14px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 15px;
        }
        .form-group select:focus, .form-group input:focus { outline: none; border-color: #667eea; }
        
        .solde-info {
            background: #f8f9fa;
            padding: 10px 15px;
            border-radius: 8px;
            margin-top: 8px;
            font-size: 14px;
            color: #667eea;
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
            transition: all 0.3s;
        }
        .btn:hover { transform: translateY(-2px); }
        
        .mes-comptes {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }
        .compte-mini {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .compte-mini h4 { color: #667eea; margin-bottom: 5px; }
        .compte-mini .solde { font-size: 24px; font-weight: bold; color: #2c3e50; }
    </style>
</head>
<body>
    <nav class="navbar">
        <h1>🏦 Banque HBE</h1>
        <div class="nav-links">
            <a href="dashboard.php">💳 Mes Comptes</a>
            <a href="virement.php" style="background: #f0f0ff; color: #667eea;">💸 Virement</a>
            <a href="historique.php">📜 Historique</a>
            <a href="profil.php">👤 Profil</a>
            <span>👋 <?php echo htmlspecialchars($_SESSION['prenom']); ?></span>
            <a href="../auth/logout.php" class="btn-logout">Déconnexion</a>
        </div>
    </nav>
    
    <div class="container">
        <h2 style="margin-bottom: 20px; color: #2c3e50;">💸 Effectuer un Virement</h2>
        
        <!-- Mes comptes -->
        <div class="mes-comptes">
            <?php foreach ($mesComptes as $c): ?>
            <div class="compte-mini">
                <h4><?php echo ucfirst($c['type_compte']); ?></h4>
                <div class="solde"><?php echo number_format($c['solde'], 2); ?> DH</div>
                <small style="color: #7f8c8d;"><?php echo $c['numero_compte']; ?></small>
            </div>
            <?php endforeach; ?>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <form method="POST" action="">
                <div class="form-group">
                    <label>Depuis mon compte *</label>
                    <select name="compte_source" id="compteSource" onchange="updateSolde()" required>
                        <option value="">Choisir un compte...</option>
                        <?php foreach ($mesComptes as $c): ?>
                            <option value="<?php echo $c['compte_id']; ?>" data-solde="<?php echo $c['solde']; ?>">
                                <?php echo $c['numero_compte']; ?> - <?php echo ucfirst($c['type_compte']); ?> (<?php echo number_format($c['solde'], 2); ?> DH)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="solde-info" id="soldeInfo" style="display:none;">
                        Solde disponible: <strong id="soldeDispo">0.00 DH</strong>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Vers le compte *</label>
                    <select name="compte_dest" required>
                        <option value="">Choisir un compte destinataire...</option>
                        <?php foreach ($tousComptes as $c): ?>
                            <option value="<?php echo $c['compte_id']; ?>">
                                <?php echo $c['numero_compte']; ?> - <?php echo $c['prenom'] . ' ' . $c['nom']; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Montant (DH) *</label>
                    <input type="number" name="montant" step="0.01" min="1" required placeholder="0.00">
                </div>
                
                <div class="form-group">
                    <label>Motif / Description</label>
                    <input type="text" name="description" placeholder="Ex: Paiement facture, Cadeau...">
                </div>
                
                <button type="submit" class="btn">🔄 Effectuer le Virement</button>
            </form>
        </div>
    </div>
    
    <script>
        function updateSolde() {
            const select = document.getElementById('compteSource');
            const option = select.options[select.selectedIndex];
            const solde = option.getAttribute('data-solde');
            const info = document.getElementById('soldeInfo');
            const dispo = document.getElementById('soldeDispo');
            
            if (solde) {
                info.style.display = 'block';
                dispo.textContent = parseFloat(solde).toFixed(2) + ' DH';
            } else {
                info.style.display = 'none';
            }
        }
    </script>
</body>
</html>