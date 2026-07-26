<?php
// admin/validation_comptes.php - Interface admin pour valider/rejeter les inscriptions

require_once '../config/connexion.php';

// Vérifier que c'est un admin connecté
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit();
}

$admin_id = $_SESSION['utilisateur_id'];

// ============ ACTIONS ============

// ✅ APPROUVER UN COMPTE
if (isset($_GET['action']) && $_GET['action'] === 'approuver' && isset($_GET['id'])) {
    $user_id = intval($_GET['id']);
    
    try {
        // 1. Récupérer les infos du client AVANT d'approuver (pour l'email)
        $stmt_user = $pdo->prepare("SELECT nom, prenom, email FROM utilisateurs WHERE utilisateur_id = ?");
        $stmt_user->execute([$user_id]);
        $user_info = $stmt_user->fetch();
        
        // 2. Récupérer le numéro de compte
        $stmt_compte = $pdo->prepare("SELECT numero_compte FROM comptes WHERE utilisateur_id = ?");
        $stmt_compte->execute([$user_id]);
        $compte_info = $stmt_compte->fetch();
        $numero_compte = $compte_info ? $compte_info['numero_compte'] : 'N/A';
        
        // 3. Activer l'utilisateur
        $pdo->prepare("UPDATE utilisateurs SET statut = 'actif' WHERE utilisateur_id = ?")
            ->execute([$user_id]);
        
        // 4. Activer le compte bancaire
        $pdo->prepare("UPDATE comptes SET statut = 'actif' WHERE utilisateur_id = ?")
            ->execute([$user_id]);
        
        // 5. Notification de succès à l'utilisateur (DB)
        $pdo->prepare("
            INSERT INTO notifications (utilisateur_id, message, type, lu, created_at) 
            VALUES (?, '✅ Félicitations ! Votre compte a été approuvé. Vous pouvez maintenant vous connecter.', 'success', 0, NOW())
        ")->execute([$user_id]);
        
        // ============================================
        // 🔴 AJOUTE HAD L-EMAIL ICI
        // ============================================
     // ============================================
// 🔴 REMPLACE L-ANCIEN EMAIL PAR HADI
// ============================================
if ($user_info && !empty($user_info['email'])) {
    
    require_once __DIR__ . '/../config/email.php';
    
    $to = $user_info['email'];
    $nom_complet = $user_info['prenom'] . ' ' . $user_info['nom'];
    $numero_compte = $compte_info['numero_compte'] ?? 'N/A';
    
    $subject = "✅ Votre compte Banque HBE a été approuvé !";
    
    $body = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; background: #f5f7fa; padding: 20px; }
            .container { max-width: 600px; margin: 0 auto; background: white; border-radius: 15px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.1); }
            .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; }
            .content { padding: 30px; }
            .btn { display: inline-block; background: #667eea; color: white; padding: 15px 30px; text-decoration: none; border-radius: 8px; margin: 20px 0; font-weight: bold; }
            .info-box { background: #e8f5e9; border-left: 4px solid #10b981; padding: 15px; margin: 20px 0; }
            .footer { background: #f8f9fa; padding: 20px; text-align: center; color: #999; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h1>🏦 Banque HBE</h1>
            </div>
            <div class='content'>
                <h2>🎉 Félicitations " . htmlspecialchars($nom_complet) . " !</h2>
                <p>Votre compte a été <strong>approuvé</strong>.</p>
                <div class='info-box'>
                    Numéro de compte : <strong>" . $numero_compte . "</strong>
                </div>
                <center><a href='http://" . $_SERVER['HTTP_HOST'] . "/auth/login.php' class='btn'>🔐 Se Connecter</a></center>
            </div>
            <div class='footer'>© Banque HBE</div>
        </div>
    </body>
    </html>";
    
    $envoye = envoyerEmail($to, $nom_complet, $subject, $body);
    
    if ($envoye) {
        $_SESSION['success'] = "✅ Compte approuvé ! Email envoyé au client.";
    } else {
        $_SESSION['success'] = "✅ Compte approuvé ! (Email non envoyé - vérifiez la config)";
    }
    
} else {
    $_SESSION['success'] = "✅ Compte approuvé ! (Email du client non trouvé)";
}
// ============================================
        // ============================================
        
        // 6. Log admin
        $pdo->prepare("
            INSERT INTO logs_securite (utilisateur_id, action, ip, user_agent, details, succes, date) 
            VALUES (?, 'validation_compte', ?, ?, 'Compte ID: $user_id approuvé', 1, NOW())
        ")->execute([$admin_id, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown']);
        
        $_SESSION['success'] = "✅ Compte approuvé avec succès ! Email envoyé au client.";
        
    } catch (PDOException $e) {
        $_SESSION['error'] = "Erreur lors de l'approbation: " . $e->getMessage();
    }
    
    header('Location: validation_comptes.php');
    exit();
}
// ============ RÉCUPÉRATION DES DONNÉES ============

// Comptes en attente
$stmt_attente = $pdo->query("
    SELECT u.utilisateur_id, u.nom, u.prenom, u.email, u.telephone, u.created_at,
           c.numero_compte, c.type_compte
    FROM utilisateurs u
    LEFT JOIN comptes c ON u.utilisateur_id = c.utilisateur_id
    WHERE u.statut = 'en_attente'
    ORDER BY u.created_at DESC
");
$comptes_attente = $stmt_attente->fetchAll();

// Comptes approuvés récemment
$stmt_approuves = $pdo->query("
    SELECT u.utilisateur_id, u.nom, u.prenom, u.email, u.telephone, u.created_at,
           c.numero_compte, c.type_compte
    FROM utilisateurs u
    LEFT JOIN comptes c ON u.utilisateur_id = c.utilisateur_id
    WHERE u.statut = 'actif' AND u.role = 'client'
    ORDER BY u.created_at DESC
    LIMIT 10
");
$comptes_approuves = $stmt_approuves->fetchAll();

// Comptes rejetés
$stmt_rejetes = $pdo->query("
    SELECT u.utilisateur_id, u.nom, u.prenom, u.email, u.telephone, u.created_at,
           c.numero_compte
    FROM utilisateurs u
    LEFT JOIN comptes c ON u.utilisateur_id = c.utilisateur_id
    WHERE u.statut = 'rejete'
    ORDER BY u.created_at DESC
");
$comptes_rejetes = $stmt_rejetes->fetchAll();

// Statistiques
$stats = [
    'attente' => $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE statut = 'en_attente'")->fetchColumn(),
    'approuves' => $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE statut = 'actif' AND role = 'client'")->fetchColumn(),
    'rejetes' => $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE statut = 'rejete'")->fetchColumn(),
];
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Validation des Comptes - Admin</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f7fa;
            min-height: 100vh;
        }
        .navbar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .navbar h1 { font-size: 22px; }
        .navbar a { color: white; text-decoration: none; margin-left: 20px; }
        .navbar a:hover { text-decoration: underline; }
        .container { max-width: 1200px; margin: 0 auto; padding: 30px; }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            text-align: center;
        }
        .stat-card .number { font-size: 36px; font-weight: bold; margin-bottom: 5px; }
        .stat-card .label { color: #666; font-size: 14px; }
        .stat-card.attente .number { color: #f59e0b; }
        .stat-card.approuves .number { color: #10b981; }
        .stat-card.rejetes .number { color: #ef4444; }

        .section { background: white; border-radius: 15px; padding: 25px; margin-bottom: 30px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); }
        .section h2 { color: #333; margin-bottom: 20px; font-size: 20px; display: flex; align-items: center; gap: 10px; }

        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #eee; }
        th { background: #f8f9fa; color: #555; font-weight: 600; font-size: 13px; text-transform: uppercase; }
        td { font-size: 14px; color: #333; }
        tr:hover { background: #f8f9fa; }

        .badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .badge-attente { background: #fef3c7; color: #92400e; }
        .badge-actif { background: #d1fae5; color: #065f46; }
        .badge-rejete { background: #fee2e2; color: #991b1b; }

        .btn {
            padding: 8px 16px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            margin-right: 5px;
            display: inline-block;
            border: none;
            cursor: pointer;
        }
        .btn-approuver { background: #10b981; color: white; }
        .btn-approuver:hover { background: #059669; }
        .btn-rejeter { background: #ef4444; color: white; }
        .btn-rejeter:hover { background: #dc2626; }

        .success-msg { background: #d1fae5; color: #065f46; padding: 15px; border-radius: 10px; margin-bottom: 20px; }
        .error-msg { background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 10px; margin-bottom: 20px; }

        .empty-state { text-align: center; padding: 40px; color: #999; }
        .empty-state p { font-size: 16px; }
    </style>
</head>
<body>
    <div class="navbar">
        <h1>🏦 Banque HBE - Administration</h1>
        <div>
            <a href="dashboard.php">📊 Dashboard</a>
            <a href="validation_comptes.php">✅ Validation</a>
            <a href="../auth/logout.php">🚪 Déconnexion</a>
        </div>
    </div>

    <div class="container">

        <div class="stats-grid">
            <div class="stat-card attente">
                <div class="number"><?= $stats['attente'] ?></div>
                <div class="label">⏳ En Attente</div>
            </div>
            <div class="stat-card approuves">
                <div class="number"><?= $stats['approuves'] ?></div>
                <div class="label">✅ Approuvés</div>
            </div>
            <div class="stat-card rejetes">
                <div class="number"><?= $stats['rejetes'] ?></div>
                <div class="label">❌ Rejetés</div>
            </div>
        </div>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="success-msg"><?= $_SESSION['success'] ?></div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="error-msg"><?= $_SESSION['error'] ?></div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <!-- COMPTES EN ATTENTE -->
        <div class="section">
            <h2>⏳ Comptes en Attente de Validation</h2>
            <?php if (empty($comptes_attente)): ?>
                <div class="empty-state">
                    <p>🎉 Aucun compte en attente de validation.</p>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Nom Complet</th>
                            <th>Email</th>
                            <th>Téléphone</th>
                            <th>Numéro Compte</th>
                            <th>Type</th>
                            <th>Date Demande</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($comptes_attente as $c): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($c['prenom'] . ' ' . $c['nom']) ?></strong></td>
                            <td><?= htmlspecialchars($c['email']) ?></td>
                            <td><?= htmlspecialchars($c['telephone'] ?? 'N/A') ?></td>
                            <td><code><?= $c['numero_compte'] ?></code></td>
                            <td><span class="badge badge-attente"><?= ucfirst($c['type_compte']) ?></span></td>
                            <td><?= date('d/m/Y H:i', strtotime($c['created_at'])) ?></td>
                            <td>
                                <a href="?action=approuver&id=<?= $c['utilisateur_id'] ?>" 
                                   class="btn btn-approuver"
                                   onclick="return confirm('✅ Approuver le compte de <?= htmlspecialchars($c['prenom'] . ' ' . $c['nom']) ?> ?')">Approuver</a>
                                <a href="?action=rejeter&id=<?= $c['utilisateur_id'] ?>" 
                                   class="btn btn-rejeter"
                                   onclick="return confirm('❌ Rejeter le compte de <?= htmlspecialchars($c['prenom'] . ' ' . $c['nom']) ?> ?')">Rejeter</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- COMPTES APPROUVÉS -->
        <div class="section">
            <h2>✅ Derniers Comptes Approuvés</h2>
            <?php if (empty($comptes_approuves)): ?>
                <div class="empty-state"><p>Aucun compte approuvé pour le moment.</p></div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Nom Complet</th>
                            <th>Email</th>
                            <th>Téléphone</th>
                            <th>Numéro Compte</th>
                            <th>Type</th>
                            <th>Date Inscription</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($comptes_approuves as $c): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($c['prenom'] . ' ' . $c['nom']) ?></strong></td>
                            <td><?= htmlspecialchars($c['email']) ?></td>
                            <td><?= htmlspecialchars($c['telephone'] ?? 'N/A') ?></td>
                            <td><code><?= $c['numero_compte'] ?></code></td>
                            <td><span class="badge badge-actif"><?= ucfirst($c['type_compte']) ?></span></td>
                            <td><?= date('d/m/Y H:i', strtotime($c['created_at'])) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- COMPTES REJETÉS -->
        <div class="section">
            <h2>❌ Comptes Rejetés</h2>
            <?php if (empty($comptes_rejetes)): ?>
                <div class="empty-state"><p>Aucun compte rejeté.</p></div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Nom Complet</th>
                            <th>Email</th>
                            <th>Téléphone</th>
                            <th>Numéro Compte</th>
                            <th>Date Demande</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($comptes_rejetes as $c): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($c['prenom'] . ' ' . $c['nom']) ?></strong></td>
                            <td><?= htmlspecialchars($c['email']) ?></td>
                            <td><?= htmlspecialchars($c['telephone'] ?? 'N/A') ?></td>
                            <td><code><?= $c['numero_compte'] ?></code></td>
                            <td><?= date('d/m/Y H:i', strtotime($c['created_at'])) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

    </div>
</body>
</html>