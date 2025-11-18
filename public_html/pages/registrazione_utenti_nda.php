<?php
/**
 * User Registration Page for NDA - Auto Demolition Management System
 * 
 * This page allows users to register for the system with a beautiful Apple-style design
 */

// Include necessary files
require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application
init_app();

// Initialize variables
$nome = '';
$email = '';
$tipo_account = '';
$success_message = '';
$error = '';

// Process registration form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!verify_csrf_token($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Errore di sicurezza. Ricarica la pagina e riprova.';
    } else {
        // Get form data
        $nome = sanitize($_POST['nome'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $tipo_account = sanitize($_POST['tipo_account'] ?? '');
        
        // Validate form data
        if (empty($nome) || empty($email) || empty($tipo_account)) {
            $error = 'Tutti i campi sono obbligatori.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Inserisci un indirizzo email valido.';
        } elseif (!in_array($tipo_account, ['autodemolitore', 'utente'])) {
            $error = 'Seleziona un tipo di account valido.';
        } else {
            // Check if email already exists
            $existingUser = db_get_row("SELECT id FROM user_registrations WHERE email = ?", [$email]);
            
            if ($existingUser) {
                $error = 'Questo indirizzo email è già registrato.';
            } else {
                // Insert new registration
                $insertData = [
                    'nome' => $nome,
                    'email' => $email,
                    'tipo_account' => $tipo_account
                ];
                
                $insertId = db_insert('user_registrations', $insertData);
                
                if ($insertId) {
                    $success_message = 'Registrazione completata con successo! Ti contatteremo presto.';
                    
                    // Clear form data
                    $nome = '';
                    $email = '';
                    $tipo_account = '';
                    
                    // Log successful registration
                    log_action('user_registration', "Nuova registrazione: $nome ($email) - Tipo: $tipo_account");
                } else {
                    $error = 'Errore durante la registrazione. Riprova più tardi.';
                }
            }
        }
    }
}

// Page title
$page_title = 'Registrazione Utenti';
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrazione - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #007AFF;
            --secondary-color: #5856D6;
            --success-color: #34C759;
            --danger-color: #FF3B30;
            --warning-color: #FF9500;
            --info-color: #5AC8FA;
            --light-color: #F2F2F7;
            --dark-color: #1C1C1E;
            --border-radius: 12px;
            --box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            font-size: 16px;
            line-height: 1.6;
            color: var(--dark-color);
        }

        .registration-container {
            width: 100%;
            max-width: 480px;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            overflow: hidden;
            position: relative;
        }

        .registration-header {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 40px 30px 30px;
            text-align: center;
            position: relative;
        }

        .registration-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><pattern id="grain" width="100" height="100" patternUnits="userSpaceOnUse"><circle cx="25" cy="25" r="1" fill="white" opacity="0.1"/><circle cx="75" cy="75" r="1" fill="white" opacity="0.1"/><circle cx="50" cy="10" r="0.5" fill="white" opacity="0.1"/><circle cx="10" cy="60" r="0.5" fill="white" opacity="0.1"/><circle cx="90" cy="40" r="0.5" fill="white" opacity="0.1"/></pattern></defs><rect width="100" height="100" fill="url(%23grain)"/></svg>');
            opacity: 0.3;
        }

        .registration-logo {
            position: relative;
            z-index: 1;
        }

        .registration-logo i {
            font-size: 48px;
            margin-bottom: 16px;
            display: block;
            opacity: 0.9;
        }

        .registration-logo h1 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 8px;
            letter-spacing: -0.5px;
        }

        .registration-logo p {
            font-size: 16px;
            font-weight: 400;
            opacity: 0.9;
            margin: 0;
        }

        .registration-body {
            padding: 40px 30px;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 8px;
            letter-spacing: 0.3px;
        }

        .form-control {
            width: 100%;
            padding: 16px 20px;
            font-size: 16px;
            font-family: inherit;
            border: 2px solid #E5E5EA;
            border-radius: var(--border-radius);
            background: white;
            transition: var(--transition);
            outline: none;
        }

        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(0, 122, 255, 0.1);
        }

        .form-control::placeholder {
            color: #8E8E93;
        }

        .form-select {
            appearance: none;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
            background-position: right 12px center;
            background-repeat: no-repeat;
            background-size: 16px 12px;
            padding-right: 40px;
        }

        .btn-primary {
            width: 100%;
            padding: 16px 24px;
            font-size: 16px;
            font-weight: 600;
            color: white;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            border: none;
            border-radius: var(--border-radius);
            cursor: pointer;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .btn-primary::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s;
        }

        .btn-primary:hover::before {
            left: 100%;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 122, 255, 0.3);
        }

        .btn-primary:active {
            transform: translateY(0);
        }

        .btn-primary:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .alert {
            padding: 16px 20px;
            border-radius: var(--border-radius);
            margin-bottom: 24px;
            font-size: 14px;
            font-weight: 500;
            border: none;
        }

        .alert-success {
            background: rgba(52, 199, 89, 0.1);
            color: var(--success-color);
            border-left: 4px solid var(--success-color);
        }

        .alert-danger {
            background: rgba(255, 59, 48, 0.1);
            color: var(--danger-color);
            border-left: 4px solid var(--danger-color);
        }

        .registration-footer {
            padding: 24px 30px;
            text-align: center;
            background: var(--light-color);
            border-top: 1px solid #E5E5EA;
        }

        .registration-footer p {
            font-size: 14px;
            color: #8E8E93;
            margin: 0;
        }

        .registration-footer a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 500;
        }

        .registration-footer a:hover {
            text-decoration: underline;
        }

        .required-field::after {
            content: ' *';
            color: var(--danger-color);
        }

        /* Loading state */
        .btn-loading {
            position: relative;
            color: transparent !important;
        }

        .btn-loading::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 20px;
            height: 20px;
            margin: -10px 0 0 -10px;
            border: 2px solid transparent;
            border-top: 2px solid white;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Responsive design */
        @media (max-width: 576px) {
            body {
                padding: 10px;
            }
            
            .registration-container {
                max-width: 100%;
            }
            
            .registration-header {
                padding: 30px 20px 20px;
            }
            
            .registration-body {
                padding: 30px 20px;
            }
            
            .registration-footer {
                padding: 20px;
            }
            
            .registration-logo h1 {
                font-size: 24px;
            }
            
            .registration-logo i {
                font-size: 40px;
            }
        }

        /* Animation for form appearance */
        .registration-container {
            animation: slideUp 0.6s cubic-bezier(0.4, 0, 0.2, 1);
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body>
    <div class="registration-container">
        <div class="registration-header">
            <div class="registration-logo">
                <i class="fas fa-user-plus"></i>
                <h1>Registrazione</h1>
                <p>Accedi al sistema di gestione autodemolizioni</p>
            </div>
        </div>
        
        <div class="registration-body">
            <?php if (!empty($success_message)): ?>
            <div class="alert alert-success" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $success_message; ?>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($error)): ?>
            <div class="alert alert-danger" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo $error; ?>
            </div>
            <?php endif; ?>
            
            <form method="post" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" id="registrationForm">
                <?php csrf_field(); ?>
                
                <div class="form-group">
                    <label for="nome" class="form-label required-field">Nome Completo</label>
                    <input type="text" 
                           class="form-control" 
                           id="nome" 
                           name="nome" 
                           value="<?php echo htmlspecialchars($nome); ?>" 
                           placeholder="Inserisci il tuo nome completo"
                           required 
                           autofocus>
                </div>
                
                <div class="form-group">
                    <label for="email" class="form-label required-field">Indirizzo Email</label>
                    <input type="email" 
                           class="form-control" 
                           id="email" 
                           name="email" 
                           value="<?php echo htmlspecialchars($email); ?>" 
                           placeholder="esempio@email.com"
                           required>
                </div>
                
                <div class="form-group">
                    <label for="tipo_account" class="form-label required-field">Tipo di Account</label>
                    <select class="form-control form-select" id="tipo_account" name="tipo_account" required>
                        <option value="">Seleziona il tipo di account</option>
                        <option value="autodemolitore" <?php echo $tipo_account === 'autodemolitore' ? 'selected' : ''; ?>>
                            Autodemolitore
                        </option>
                        <option value="utente" <?php echo $tipo_account === 'utente' ? 'selected' : ''; ?>>
                            Utente
                        </option>
                    </select>
                </div>
                
                <button type="submit" class="btn-primary" id="submitBtn">
                    <span class="btn-text">Completa Registrazione</span>
                </button>
            </form>
        </div>
        
        <div class="registration-footer">
            <p>Hai già un account? <a href="login.php">Accedi qui</a></p>
            <p>&copy; <?php echo date('Y'); ?> <?php echo APP_NAME; ?>. Tutti i diritti riservati.</p>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Custom JavaScript -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('registrationForm');
            const submitBtn = document.getElementById('submitBtn');
            const btnText = submitBtn.querySelector('.btn-text');
            
            // Form validation
            form.addEventListener('submit', function(e) {
                const nome = document.getElementById('nome').value.trim();
                const email = document.getElementById('email').value.trim();
                const tipoAccount = document.getElementById('tipo_account').value;
                
                if (!nome || !email || !tipoAccount) {
                    e.preventDefault();
                    alert('Tutti i campi sono obbligatori.');
                    return false;
                }
                
                // Email validation
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(email)) {
                    e.preventDefault();
                    alert('Inserisci un indirizzo email valido.');
                    return false;
                }
                
                // Show loading state
                submitBtn.classList.add('btn-loading');
                btnText.textContent = 'Registrazione in corso...';
                submitBtn.disabled = true;
            });
            
            // Real-time validation
            const inputs = form.querySelectorAll('input, select');
            inputs.forEach(input => {
                input.addEventListener('blur', function() {
                    validateField(this);
                });
                
                input.addEventListener('input', function() {
                    if (this.classList.contains('is-invalid')) {
                        validateField(this);
                    }
                });
            });
            
            function validateField(field) {
                const value = field.value.trim();
                let isValid = true;
                
                // Remove existing validation classes
                field.classList.remove('is-valid', 'is-invalid');
                
                // Validate based on field type
                switch(field.type) {
                    case 'email':
                        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                        isValid = emailRegex.test(value);
                        break;
                    case 'text':
                        isValid = value.length >= 2;
                        break;
                    default:
                        isValid = value.length > 0;
                }
                
                // Add validation class
                if (isValid) {
                    field.classList.add('is-valid');
                } else {
                    field.classList.add('is-invalid');
                }
            }
            
            // Auto-resize textarea if needed
            const textarea = document.querySelector('textarea');
            if (textarea) {
                textarea.addEventListener('input', function() {
                    this.style.height = 'auto';
                    this.style.height = this.scrollHeight + 'px';
                });
            }
        });
    </script>
</body>
</html> 