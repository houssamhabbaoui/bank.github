<?php
// config/email.php - Configuration PHPMailer pour Gmail SMTP

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// Inclure PHPMailer (si deja installé avec Composer)
// require_once '../vendor/autoload.php';

// Ila ma 3andekch Composer, telecharge PHPMailer manuellement:
// 1. Va sur: https://github.com/PHPMailer/PHPMailer
// 2. Download ZIP
// 3. Extraire f dossier: includes/PHPMailer/
require_once __DIR__ . '/../includes/PHPMailer/src/Exception.php';
require_once __DIR__ . '/../includes/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../includes/PHPMailer/src/SMTP.php';

function envoyerEmail($to, $toName, $subject, $body, $altBody = '') {
    $mail = new PHPMailer(true);
    
    try {
        // Configuration SMTP
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';       // Serveur SMTP Gmail
        $mail->SMTPAuth   = true;
        $mail->Username   = 'houssamhabbaoui2006@gmail.com';    // 🔴 BEDEL: Email Gmail dyalk
        $mail->Password   = 'wlun xsey jdbi dyls';   // 🔴 BEDEL: App Password (machi password normal!)
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        
        // Encoding
        $mail->CharSet = 'UTF-8';
        
        // Expéditeur
        $mail->setFrom('tonemail@gmail.com', 'Banque HBE');
        $mail->addReplyTo('tonemail@gmail.com', 'Banque HBE');
        
        // Destinataire
        $mail->addAddress($to, $toName);
        
        // Contenu
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = $altBody ?: strip_tags($body);
        
        $mail->send();
        return true;
        
    } catch (Exception $e) {
        error_log("Erreur email: " . $mail->ErrorInfo);
        return false;
    }
}
?>


