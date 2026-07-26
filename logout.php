
<?php
session_start();
session_destroy();
session_unset();
echo "Session supprimée! <a href='index.php'>Retour</a>";
?>


<?php
// auth/logout.php
session_start();

// Enregistrer la déconnexion si l'utilisateur était connecté
if (isset($_SESSION['utilisateur_id'])) {
    require_once '../config/connexion.php';
    $ip = $_SERVER['REMOTE_ADDR'];
    $stmt = $pdo->prepare("INSERT INTO logs_securite (utilisateur_id, action, ip_adresse) VALUES (?, 'deconnexion', ?)");
    $stmt->execute([$_SESSION['utilisateur_id'], $ip]);
}

// Détruire la session
session_destroy();
session_unset();

header('Location: login.php?logout=success');
exit();
?>