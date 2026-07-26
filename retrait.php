<?php
// client/retrait.php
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

// === EFFECTUER RETRAIT ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $compte_id = $_POST['compte_id'] ?? '';
    $montant = $_POST['montant'] ?? 0;
    $description = trim($_POST['description'] ?? 'Retrait');
    
    if (empty($compte_id) || $montant <= 0) {
        $error = "Veuillez sélectionner un compte et entrer un montant valide!";
    } else {
        try {
            $pdo->beginTransaction();
            
            // Vérifier compte + solde
            $stmt = $pdo->prepare("SELECT solde FROM comptes WHERE compte_id = ? AND utilisateur_id = ? AND statut = 'actif'");
            $stmt->execute([$compte_id, $userId]);
            $solde = $stmt->fetchColumn();
            
            if ($solde === false) {
                throw new Exception("Compte invalide!");
            }
            if ($solde < $montant) {
                throw new Exception("Solde insuffisant! Vous avez " . number_format($solde, 2) . " DH");
            }
            
            // Retirer le montant
            $stmt = $pdo->prepare("UPDATE comptes SET solde = solde - ? WHERE compte_id = ?");
            $stmt->execute([$montant, $compte_id]);
            
            // Enregistrer transaction
            $stmt = $pdo->prepare("
                INSERT INTO transactions (compte_source_id, type, montant, description, statut) 
                VALUES (?, 'retrait', ?, ?, 'valide')
            ");
            $stmt->execute([$compte_id, $montant, $description]);
            
            $pdo->commit();
            $message = "Retrait de " . number_format($montant, 2) . " DH effectué avec succès!";
            
            // Rafraîchir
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
    <title>Retrait - Banque HBE</title>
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
        
        .container { max-width: 600px; margin: 30px auto; padding: 0 20px; }
        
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
        
        .solde-warning {
            background: #fff3cd;
            color: #856404;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        
        .btn {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn:hover { transform: translateY(-2px); }
        .btn:disabled { background: #95a5a6; cursor: not-allowed; }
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
        <h2 style="margin-bottom: 20px; color: #2c3e50;">💸 Effectuer un Retrait</h2>
        
        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <div class="solde-warning">
                ⚠️ Vous ne pouvez retirer que le montant disponible sur votre solde.
            </div>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label>Compte source *</label>
                    <select name="compte_id" id="compteSelect" onchange="updateSolde()" required>
                        <option value="">Choisir un compte...</option>
                        <?php foreach ($mesComptes as $c): ?>
                            <option value="<?php echo $c['compte_id']; ?>" data-solde="<?php echo $c['solde']; ?>">
                                <?php echo $c['numero_compte']; ?> - <?php echo ucfirst($c['type_compte']); ?> (Solde: <?php echo number_format($c['solde'], 2); ?> DH)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Montant (DH) *</label>
                    <input type="number" name="montant" id="montantInput" step="0.01" min="1" required placeholder="0.00">
                </div>
                
                <div class="form-group">
                    <label>Description / Motif</label>
                    <input type="text" name="description" value="Retrait" placeholder="Ex: Retrait espèces...">
                </div>
                
                <button type="submit" class="btn" id="submitBtn">⬆️ Effectuer le Retrait</button>
            </form>
        </div>
    </div>
    
    <script>
        function updateSolde() {
            const select = document.getElementById('compteSelect');
            const option = select.options[select.selectedIndex];
            const solde = parseFloat(option.getAttribute('data-solde')) || 0;
            const montantInput = document.getElementById('montantInput');
            const btn = document.getElementById('submitBtn');
            
            montantInput.setAttribute('max', solde);
            
            montantInput.onchange = function() {
                if (parseFloat(this.value) > solde) {
                    alert('Montant supérieur au solde disponible: ' + solde.toFixed(2) + ' DH');
                    this.value = '';
                    btn.disabled = true;
                } else {
                    btn.disabled = false;
                }
            };
        }
    </script>
</body>
</html>