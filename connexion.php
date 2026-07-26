<?php
// config/connexion.php - VERSION AVEC getNotifications

$host = 'localhost';
$dbname = 'banque_hbe_test';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Erreur de connexion : " . $e->getMessage());
}

session_start();

function checkRole($requiredRole) {
    if (!isset($_SESSION['utilisateur_id'])) {
        header('Location: ../auth/login.php');
        exit();
    }
    if ($_SESSION['role'] !== $requiredRole) {
        header('Location: ../auth/login.php?error=unauthorized');
        exit();
    }
}

// RAJOUTER getNotifications() - VERSION SÉCURISÉE
function getNotifications($pdo, $userId, $role) {
    try {
        if ($role === 'admin') {
            $stmt = $pdo->prepare("
                SELECT * FROM notifications 
                WHERE (utilisateur_id = ? OR utilisateur_id IS NULL) 
                AND lu = 0 
                ORDER BY date_creation DESC 
                LIMIT 10
            ");
        } else {
            $stmt = $pdo->prepare("
                SELECT * FROM notifications 
                WHERE utilisateur_id = ? 
                AND lu = 0 
                ORDER BY date_creation DESC 
                LIMIT 10
            ");
        }
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        // Si la table n'existe pas, retourner un tableau vide
        return [];
    }
}
?>