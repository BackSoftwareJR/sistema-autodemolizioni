<?php
/**
 * Login page for the Auto Demolition Management System
 */

// Include necessary files
require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application
init_app();

        // Check if already logged in
        if (is_logged_in()) {
            redirect_by_role();
        }

// Initialize variables
$username = '';
$error = '';

// Process login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!verify_csrf_token($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Errore di sicurezza. Ricarica la pagina e riprova.';
    } else {
        // Get form data
        $username = sanitize($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        
        // Validate form data
        if (empty($username) || empty($password)) {
            $error = 'Inserisci nome utente e password.';
        } else {
            // Attempt to authenticate user
            if (authenticate_user($username, $password)) {
                // Redirect based on user role
                redirect_by_role();
            } else {
                $error = 'Username o password non validi.';
                
                // Log failed login attempt
                log_action('login_failed', 'Tentativo di login fallito per username: ' . $username);
            }
        }
    }
}

// Page title
$page_title = 'Login';
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>
<body class="bg-light">
    <div class="container">
        <div class="login-container">
            <div class="login-logo">
                <i class="fas fa-car-crash"></i>
                <h2><?php echo APP_NAME; ?></h2>
                <p class="text-muted">Accedi al sistema</p>
            </div>
            
            <?php if (!empty($error)): ?>
            <div class="alert alert-danger" role="alert">
                <?php echo $error; ?>
            </div>
            <?php endif; ?>
            
            <form method="post" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="needs-validation" novalidate>
                <?php csrf_field(); ?>
                
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-user"></i></span>
                        <input type="text" class="form-control" id="username" name="username" value="<?php echo htmlspecialchars($username); ?>" required autofocus>
                    </div>
                    <div class="invalid-feedback">
                        Inserisci il tuo username.
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password" required>
                        <button class="btn btn-outline-secondary toggle-password" type="button" data-target="#password">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <div class="invalid-feedback">
                        Inserisci la tua password.
                    </div>
                </div>
                
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-sign-in-alt me-2"></i>Accedi
                    </button>
                </div>
            </form>
            

            <!-- Divisore e Registrazione Veicolo Pubblico -->
            <div class="my-4">
                <hr class="text-muted">
                <div class="text-center">
                    <p class="text-muted small mb-3">Non hai un account? Accedi al servizio pubblico</p>
                </div>
                
                <div class="card border-success bg-light">
                    <div class="card-body text-center py-3">
                        <h6 class="card-title text-success mb-2">
                            <i class="fas fa-car-side me-2"></i>Registra Veicolo in Entrata
                        </h6>
                        <p class="card-text small text-muted mb-3">
                            Registra il tuo veicolo per la demolizione con compilazione automatica dal Certificato di Rottamazione
                        </p>
                        <a href="<?php echo BASE_URL; ?>/pages/registrazione_pubblica.php" 
                           class="btn btn-success btn-sm w-100">
                            <i class="fas fa-plus-circle me-2"></i>Registra Veicolo
                        </a>
                    </div>
                </div>
            </div>
            
            <div class="mt-3 text-center">
                <p class="text-muted small">
                    &copy; <?php echo date('Y'); ?> <?php echo APP_NAME; ?> - Versione <?php echo APP_VERSION; ?>
                </p>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- jQuery (required for some components) -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
    <!-- Custom JS -->
    <script src="<?php echo BASE_URL; ?>/assets/js/script.js"></script>
</body>
</html>
