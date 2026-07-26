<?php
// auth/register.php - Inscription nouvel utilisateur avec validation admin
// Version sécurisée avec validation JS + PHP

require_once '../config/connexion.php';

// Si déjà connecté → redirection
if (isset($_SESSION['utilisateur_id'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: ../admin/dashboard.php');
    } else {
        header('Location: ../client/dashboard.php');         
    }
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ============ RÉCUPÉRATION ET NETTOYAGE SÉCURISÉ ============
    $nom = htmlspecialchars(trim($_POST['nom'] ?? ''), ENT_QUOTES, 'UTF-8');
    $prenom = htmlspecialchars(trim($_POST['prenom'] ?? ''), ENT_QUOTES, 'UTF-8');
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $telephone = htmlspecialchars(trim($_POST['telephone'] ?? ''), ENT_QUOTES, 'UTF-8');
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';

    $errors = [];

    // ============ VALIDATIONS CÔTÉ SERVEUR (Sécurité finale) ============

    // 1. Champs obligatoires
    if (empty($nom) || empty($prenom)) {
        $errors[] = "Le nom et prénom sont obligatoires";
    }

    // 2. Nom/Prénom - Uniquement lettres, espaces, tirets (Regex)
    $namePattern = '/^[a-zA-ZÀ-ÿ\s\'-]{2,50}$/';
    if (!preg_match($namePattern, $nom)) {
        $errors[] = "Le nom contient des caractères invalides";
    }
    if (!preg_match($namePattern, $prenom)) {
        $errors[] = "Le prénom contient des caractères invalides";
    }

    // 3. Email valide
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Email invalide";
    }

    // 4. Téléphone - Validation Regex (Format Maroc +212 ou 06)
    if (!empty($telephone)) {
        $phonePattern = '/^(\+212[5-7]\d{8}|0[5-7]\d{8})$/';
        if (!preg_match($phonePattern, $telephone)) {
            $errors[] = "Numéro de téléphone invalide (Format: +2126XXXXXXXX ou 06XXXXXXXX)";
        }
    }

    // 5. Mot de passe (minimum 6 caractères)
    if (strlen($password) < 6) {
        $errors[] = "Le mot de passe doit contenir au moins 6 caractères";
    }

    // // 6. Mot de passe fort (optionnel - décommenter si besoin)
    // $strongPasswordPattern = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,}$/';
    // if (!preg_match($strongPasswordPattern, $password)) {
    //     $errors[] = "Le mot de passe doit contenir majuscule, minuscule, chiffre et caractère spécial";
    // }

    // 7. Confirmation mot de passe
    if ($password !== $password_confirm) {
        $errors[] = "Les mots de passe ne correspondent pas";
    }

    // 8. Vérifier si email déjà existant (Prepared Statement - Anti SQL Injection)
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT utilisateur_id, statut FROM utilisateurs WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->rowCount() > 0) {
            $errors[] = "Cet email est déjà utilisé";
        }
    }

    // ============ SI PAS D'ERREURS → CRÉATION EN ATTENTE ============

    if (empty($errors)) {
        // Hash du mot de passe sécurisé (BCRYPT)
        $password_hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        // Générer numéro de compte unique (format: HBE2026XXXXXX)
        $numero_compte = 'HBE' . date('Y') . strtoupper(bin2hex(random_bytes(3)));

        // Vérifier unicité du numéro de compte
        $stmt_check = $pdo->prepare("SELECT compte_id FROM comptes WHERE numero_compte = ?");
        $stmt_check->execute([$numero_compte]);
        while ($stmt_check->rowCount() > 0) {
            $numero_compte = 'HBE' . date('Y') . strtoupper(bin2hex(random_bytes(3)));
            $stmt_check->execute([$numero_compte]);
        }

        try {
            // Transaction pour sécuriser les insertions multiples
            $pdo->beginTransaction();

            // 1. Créer l'utilisateur avec statut 'en_attente'
            $stmt = $pdo->prepare("
                INSERT INTO utilisateurs 
                (nom, prenom, email, mot_de_passe, telephone, role, statut, created_at) 
                VALUES (?, ?, ?, ?, ?, 'client', 'en_attente', NOW())
            ");
            $stmt->execute([$nom, $prenom, $email, $password_hash, $telephone]);

            $utilisateur_id = $pdo->lastInsertId();

            // 2. Créer le compte bancaire (aussi en attente)
            $stmt_compte = $pdo->prepare("
                INSERT INTO comptes 
                (utilisateur_id, numero_compte, type_compte, solde, statut, date_ouverture, date_creation) 
                VALUES (?, ?, 'courant', 0.00, 'en_attente', CURDATE(), NOW())
            ");
            $stmt_compte->execute([$utilisateur_id, $numero_compte]);

            // 3. Notification pour l'utilisateur
            $stmt_notif = $pdo->prepare("
                INSERT INTO notifications 
                (utilisateur_id, message, type, lu, created_at) 
                VALUES (?, 'Votre inscription est en cours de validation. Vous recevrez une notification une fois approuvée.', 'info', 0, NOW())
            ");
            $stmt_notif->execute([$utilisateur_id]);

            // 4. Notification pour l'admin (récupère le premier admin trouvé)
            $stmt_admin = $pdo->query("SELECT utilisateur_id FROM utilisateurs WHERE role = 'admin' LIMIT 1");
            $admin = $stmt_admin->fetch();
            $admin_id = $admin ? $admin['utilisateur_id'] : 1;

            $stmt_notif_admin = $pdo->prepare("
                INSERT INTO notifications 
                (utilisateur_id, message, type, lu, created_at) 
                VALUES (?, ?, 'warning', 0, NOW())
            ");
            $message_admin = "Nouvelle inscription en attente: $prenom $nom ($email). Numéro de compte: $numero_compte";
            $stmt_notif_admin->execute([$admin_id, $message_admin]);

            // 5. Log sécurité
            $stmt_log = $pdo->prepare("
                INSERT INTO logs_securite 
                (utilisateur_id, action, ip, user_agent, details, succes, date) 
                VALUES (?, 'inscription_attente', ?, ?, 'Inscription en attente de validation admin', 1, NOW())
            ");
            $stmt_log->execute([
                $utilisateur_id, 
                $_SERVER['REMOTE_ADDR'] ?? 'Unknown', 
                $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'
            ]);

            // Valider la transaction
            $pdo->commit();

            // Succès → redirection vers login avec message
            $_SESSION['success'] = "Inscription envoyée ! Votre compte est en attente de validation par un administrateur. Votre numéro de compte: $numero_compte";
            header('Location: login.php');
            exit();

        } catch (PDOException $e) {
            // Annuler la transaction en cas d'erreur
            $pdo->rollBack();
            // Log l'erreur sans l'afficher à l'utilisateur (sécurité)
            error_log("Erreur inscription: " . $e->getMessage());
            $errors[] = "Erreur lors de l'inscription. Veuillez réessayer plus tard.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription - Banque HBE</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .container {
            background: white;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            width: 100%;
            max-width: 450px;
        }
        .logo { text-align: center; margin-bottom: 30px; }
        .logo h1 { color: #667eea; font-size: 32px; }
        .logo p { color: #666; font-size: 14px; }
        h2 { color: #333; text-align: center; margin-bottom: 25px; font-size: 24px; }
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 8px; color: #333; font-weight: 600; font-size: 14px; }
        input {
            width: 100%; padding: 12px 15px; border: 2px solid #e0e0e0;
            border-radius: 10px; font-size: 16px; transition: all 0.3s;
        }
        input:focus { outline: none; border-color: #667eea; }
        input.error-border { border-color: #e74c3c; background-color: #fdf2f2; }
        input.success-border { border-color: #2ecc71; background-color: #f2fdf4; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        button {
            width: 100%; padding: 15px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white; border: none; border-radius: 10px;
            font-size: 18px; font-weight: 600; cursor: pointer;
            margin-top: 10px; transition: all 0.3s;
        }
        button:hover:not(:disabled) { transform: translateY(-2px); box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3); }
        button:disabled { opacity: 0.6; cursor: not-allowed; }
        .error { background: #ffebee; color: #c62828; padding: 15px; border-radius: 10px; margin-bottom: 20px; font-size: 14px; }
        .error p { margin: 5px 0; }
        .success { background: #e8f5e9; color: #2e7d32; padding: 15px; border-radius: 10px; margin-bottom: 20px; font-size: 14px; }
        .info-box {
            background: #fff3e0; color: #e65100; padding: 15px;
            border-radius: 10px; margin-bottom: 20px; font-size: 14px; text-align: center;
        }
        .login-link { text-align: center; margin-top: 25px; color: #666; font-size: 14px; }
        .login-link a { color: #667eea; text-decoration: none; font-weight: 600; }
        .login-link a:hover { text-decoration: underline; }
        .required { color: #e74c3c; }
        .field-error {
            color: #e74c3c;
            font-size: 12px;
            margin-top: 5px;
            display: none;
        }
        .field-error.show { display: block; }
        .password-strength {
            height: 4px;
            border-radius: 2px;
            margin-top: 8px;
            transition: all 0.3s;
            background: #e0e0e0;
        }
        .password-strength.weak { background: #e74c3c; width: 33%; }
        .password-strength.medium { background: #f39c12; width: 66%; }
        .password-strength.strong { background: #2ecc71; width: 100%; }
        .strength-text {
            font-size: 12px;
            margin-top: 5px;
            color: #666;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="logo">
            <h1>🏦 Banque HBE</h1>
            <p>Système de Gestion Bancaire</p>
        </div>

        <h2>📝 Créer un Compte</h2>

        <div class="info-box">
            ⏳ Après inscription, votre compte sera examiné par un administrateur avant activation.
        </div>

        <?php if (!empty($errors)): ?>
            <div class="error">
                <?php foreach ($errors as $error): ?>
                    <p>⚠️ <?= htmlspecialchars($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="success">
                ✅ <?= htmlspecialchars($_SESSION['success']) ?>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <form method="POST" action="" id="registerForm" novalidate>
            <div class="row">
                <div class="form-group">
                    <label>Prénom <span class="required">*</span></label>
                    <input type="text" name="prenom" id="prenom" required placeholder="Votre prénom" 
                           value="<?= isset($_POST['prenom']) ? htmlspecialchars($_POST['prenom']) : '' ?>">
                    <span class="field-error" id="prenom-error"></span>
                </div>
                <div class="form-group">
                    <label>Nom <span class="required">*</span></label>
                    <input type="text" name="nom" id="nom" required placeholder="Votre nom"
                           value="<?= isset($_POST['nom']) ? htmlspecialchars($_POST['nom']) : '' ?>">
                    <span class="field-error" id="nom-error"></span>
                </div>
            </div>

            <div class="form-group">
                <label>Email <span class="required">*</span></label>
                <input type="email" name="email" id="email" required placeholder="exemple@email.com"
                       value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>">
                <span class="field-error" id="email-error"></span>
            </div>

            <div class="form-group">
                <label>Téléphone</label>
                <input type="tel" name="telephone" id="telephone" placeholder="+212 6XX XXX XXX"
                       value="<?= isset($_POST['telephone']) ? htmlspecialchars($_POST['telephone']) : '' ?>">
                <span class="field-error" id="telephone-error"></span>
            </div>

            <div class="form-group">
                <label>Mot de Passe <span class="required">*</span></label>
                <input type="password" name="password" id="password" required placeholder="6+ caractères" minlength="6">
                <div class="password-strength" id="password-strength"></div>
                <div class="strength-text" id="strength-text"></div>
                <span class="field-error" id="password-error"></span>
            </div>

            <div class="form-group">
                <label>Confirmer le Mot de Passe <span class="required">*</span></label>
                <input type="password" name="password_confirm" id="password_confirm" required placeholder="Répétez le mot de passe">
                <span class="field-error" id="password_confirm-error"></span>
            </div>

            <button type="submit" id="submitBtn">✅ Envoyer la Demande</button>
        </form>

        <div class="login-link">
            Déjà un compte ? <a href="login.php">Se Connecter</a>
        </div>
    </div>

    <!-- ============ JAVASCRIPT SÉCURITÉ + VALIDATION ============ -->
    <script>
    (function() {
        'use strict';

        // ============ PATERNE REGEX SÉCURITÉ ============
        const SecurityPatterns = {
            // Anti-XSS: Détecte les balises HTML dangereuses
            xss: /<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>|<[^>]+>|javascript:|on\w+\s*=/gi,

            // Anti-SQL Injection: Détecte les mots-clés SQL dangereux
            sqlInjection: /(\b(SELECT|INSERT|UPDATE|DELETE|DROP|UNION|ALTER|CREATE|EXEC|EXECUTE|TRUNCATE|REPLACE)\b)|(--|#|\/\*|\*\/|;)/gi,

            // Validation Email
            email: /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/,

            // Validation Téléphone (Maroc +212 ou 06)
            phone: /^(\+212[5-7]\d{8}|0[5-7]\d{8})$/,

            // Validation Nom/Prénom (lettres, espaces, tirets, apostrophes)
            name: /^[a-zA-ZÀ-ÿ\s'\-]{2,50}$/,

            // Validation Mot de passe fort (optionnel)
            strongPassword: /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,}$/,

            // Validation Numéro de compte
            accountNumber: /^HBE\d{4}[A-Fa-f0-9]{6}$/
        };

        // ============ FONCTION DE NETTOYAGE ANTI-XSS ============
        function sanitizeInput(input) {
            if (typeof input !== 'string') return '';
            return input
                .replace(/[<>]/g, '')                    // Supprime < et >
                .replace(/javascript:/gi, '')             // Supprime javascript:
                .replace(/on\w+\s*=/gi, '')              // Supprime les event handlers
                .replace(/&/g, '&amp;')                   // Échappe les &
                .replace(/"/g, '&quot;')                 // Échappe les "
                .replace(/'/g, '&#x27;')                 // Échappe les '
                .trim();
        }

        // ============ FONCTION DE VALIDATION ============
        function validateField(field, pattern, errorMsg, customCheck = null) {
            const value = field.value.trim();
            const errorEl = document.getElementById(field.id + '-error');
            let isValid = true;
            let message = '';

            // Vider le message d'erreur précédent
            errorEl.textContent = '';
            errorEl.classList.remove('show');
            field.classList.remove('error-border', 'success-border');

            // Vérifier si vide et required
            if (field.required && !value) {
                isValid = false;
                message = 'Ce champ est obligatoire';
            }
            // Vérifier XSS/SQL Injection
            else if (value && (SecurityPatterns.xss.test(value) || SecurityPatterns.sqlInjection.test(value))) {
                isValid = false;
                message = 'Caractères interdits détectés';
                // Réinitialiser les regex (global flag)
                SecurityPatterns.xss.lastIndex = 0;
                SecurityPatterns.sqlInjection.lastIndex = 0;
            }
            // Vérifier le pattern
            else if (value && pattern && !pattern.test(value)) {
                isValid = false;
                message = errorMsg;
            }
            // Vérification personnalisée
            else if (customCheck && !customCheck(value)) {
                isValid = false;
                message = errorMsg;
            }

            // Afficher le résultat
            if (!isValid && message) {
                errorEl.textContent = '⚠️ ' + message;
                errorEl.classList.add('show');
                field.classList.add('error-border');
            } else if (value) {
                field.classList.add('success-border');
            }

            return isValid;
        }

        // ============ RÉFÉRENCES AUX ÉLÉMENTS ============
        const form = document.getElementById('registerForm');
        const prenom = document.getElementById('prenom');
        const nom = document.getElementById('nom');
        const email = document.getElementById('email');
        const telephone = document.getElementById('telephone');
        const password = document.getElementById('password');
        const passwordConfirm = document.getElementById('password_confirm');
        const submitBtn = document.getElementById('submitBtn');
        const strengthBar = document.getElementById('password-strength');
        const strengthText = document.getElementById('strength-text');

        // ============ VALIDATION EN TEMPS RÉEL ============

        // Prénom
        prenom.addEventListener('blur', function() {
            validateField(this, SecurityPatterns.name, 'Prénom invalide (2-50 caractères, lettres uniquement)');
        });
        prenom.addEventListener('input', function() {
            // Nettoyage en temps réel anti-XSS
            this.value = sanitizeInput(this.value);
        });

        // Nom
        nom.addEventListener('blur', function() {
            validateField(this, SecurityPatterns.name, 'Nom invalide (2-50 caractères, lettres uniquement)');
        });
        nom.addEventListener('input', function() {
            this.value = sanitizeInput(this.value);
        });

        // Email
        email.addEventListener('blur', function() {
            validateField(this, SecurityPatterns.email, 'Email invalide (ex: nom@domaine.com)');
        });

        // Téléphone
        telephone.addEventListener('blur', function() {
            if (this.value.trim()) {
                validateField(this, SecurityPatterns.phone, 'Format invalide (+2126XXXXXXXX ou 06XXXXXXXX)');
            }
        });

        // Force du mot de passe
        password.addEventListener('input', function() {
            const val = this.value;
            strengthBar.className = 'password-strength';

            if (val.length === 0) {
                strengthText.textContent = '';
                return;
            }

            let strength = 0;
            if (val.length >= 6) strength++;
            if (val.length >= 8) strength++;
            if (/[A-Z]/.test(val)) strength++;
            if (/[0-9]/.test(val)) strength++;
            if (/[^A-Za-z0-9]/.test(val)) strength++;

            if (strength <= 2) {
                strengthBar.classList.add('weak');
                strengthText.textContent = '🔴 Faible';
                strengthText.style.color = '#e74c3c';
            } else if (strength <= 4) {
                strengthBar.classList.add('medium');
                strengthText.textContent = '🟠 Moyen';
                strengthText.style.color = '#f39c12';
            } else {
                strengthBar.classList.add('strong');
                strengthText.textContent = '🟢 Fort';
                strengthText.style.color = '#2ecc71';
            }
        });

        // Mot de passe
        password.addEventListener('blur', function() {
            validateField(
                this, 
                null, 
                'Le mot de passe doit contenir au moins 6 caractères',
                (val) => val.length >= 6
            );
        });

        // Confirmation mot de passe
        passwordConfirm.addEventListener('blur', function() {
            validateField(
                this,
                null,
                'Les mots de passe ne correspondent pas',
                (val) => val === password.value
            );
        });

        // ============ VALIDATION GLOBALE À LA SOUMISSION ============
        form.addEventListener('submit', function(e) {
            let isFormValid = true;

            // Valider tous les champs
            isFormValid &= validateField(prenom, SecurityPatterns.name, 'Prénom invalide');
            isFormValid &= validateField(nom, SecurityPatterns.name, 'Nom invalide');
            isFormValid &= validateField(email, SecurityPatterns.email, 'Email invalide');

            if (telephone.value.trim()) {
                isFormValid &= validateField(telephone, SecurityPatterns.phone, 'Téléphone invalide');
            }

            isFormValid &= validateField(
                password, 
                null, 
                'Mot de passe trop court (min 6 caractères)',
                (val) => val.length >= 6
            );

            isFormValid &= validateField(
                passwordConfirm,
                null,
                'Les mots de passe ne correspondent pas',
                (val) => val === password.value
            );

            // Vérification finale Anti-XSS sur tous les champs
            const allInputs = form.querySelectorAll('input[type="text"], input[type="email"], input[type="tel"]');
            allInputs.forEach(input => {
                const clean = sanitizeInput(input.value);
                if (clean !== input.value) {
                    input.value = clean;
                    isFormValid = false;
                }
            });

            if (!isFormValid) {
                e.preventDefault();
                submitBtn.textContent = '❌ Corrigez les erreurs';
                setTimeout(() => {
                    submitBtn.textContent = '✅ Envoyer la Demande';
                }, 2000);
                return false;
            }

            // Désactiver le bouton pour éviter double soumission
            submitBtn.disabled = true;
            submitBtn.textContent = '⏳ Envoi en cours...';
        });

        // ============ PROTECTION CONTRE LES ATTAQUES ============

        // Empêcher le collage de code malveillant
        form.addEventListener('paste', function(e) {
            const target = e.target;
            if (target.tagName === 'INPUT') {
                setTimeout(() => {
                    target.value = sanitizeInput(target.value);
                }, 0);
            }
        });

        // Protection CSRF Token (si disponible)
        // Ajouter dynamiquement un token CSRF si présent dans la session
        <?php if (isset($_SESSION['csrf_token'])): ?>
        const csrfInput = document.createElement('input');
        csrfInput.type = 'hidden';
        csrfInput.name = 'csrf_token';
        csrfInput.value = '<?= htmlspecialchars($_SESSION['csrf_token']) ?>';
        form.appendChild(csrfInput);
        <?php endif; ?>

    })();
    </script>
</body>
</html>