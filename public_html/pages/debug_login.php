<?php
/**
 * Login diretto per test - bypassa il sistema di redirect
 */

// Include necessary files
require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application
init_app();

// Process login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (!empty($username) && !empty($password)) {
        // Attempt to authenticate user
        if (authenticate_user($username, $password)) {
            // Se è segreteria, vai direttamente alla dashboard segreteria
            if ($_SESSION['ruolo'] === 'segreteria') {
                echo "<script>window.location.href = 'dashboard_segreteria.php';</script>";
                exit;
            } else {
                echo "<script>window.location.href = 'dashboard.php';</script>";
                exit;
            }
        } else {
            $error = 'Username o password non validi.';
        }
    } else {
        $error = 'Inserisci nome utente e password.';
    }
}

// Check if already logged in
if (is_logged_in()) {
    if ($_SESSION['ruolo'] === 'segreteria') {
        echo "<script>window.location.href = 'dashboard_segreteria.php';</script>";
        exit;
    } else {
        echo "<script>window.location.href = 'dashboard.php';</script>";
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Diretto - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h3>Login Diretto (Test)</h3>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($error)): ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php endif; ?>
                        
                        <form method="post">
                            <div class="mb-3">
                                <label for="username" class="form-label">Username</label>
                                <input type="text" class="form-control" id="username" name="username" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input type="password" class="form-control" id="password" name="password" required>
                            </div>
                            
                            <button type="submit" class="btn btn-primary">Login Diretto</button>
                        </form>
                        
                        <hr>
                        <h5>Credenziali di Test:</h5>
                        <ul>
                            <li><strong>Segreteria:</strong> segreteria / password</li>
                            <li><strong>Admin:</strong> admin / password</li>
                        </ul>
                        
                        <hr>
                        <a href="login.php" class="btn btn-secondary">Torna al Login Normale</a>
                        <a href="debug_login.php" class="btn btn-info">Debug Login</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html> 