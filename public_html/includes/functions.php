<?php
/**
 * Utility functions for the Auto Demolition Management System
 */

// Include configuration
require_once 'config.php';
require_once 'db.php';

/**
 * Initialize the application
 */
function init_app() {
    // Start session if not already started
    if (session_status() === PHP_SESSION_NONE) {
        // Configure session
        session_name(SESSION_NAME);
        
        // Set session cookie parameters
        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path' => SESSION_PATH,
            'secure' => SESSION_SECURE,
            'httponly' => SESSION_HTTPONLY,
            'samesite' => 'Strict'
        ]);
        
        session_start();
    }
    
    // Regenerate session ID periodically to prevent session fixation
    if (!isset($_SESSION['last_regeneration']) || 
        (time() - $_SESSION['last_regeneration']) > 1800) { // 30 minutes
        session_regenerate_id(true);
        $_SESSION['last_regeneration'] = time();
    }
    
    // Initialize CSRF token if not set
    if (!isset($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(CSRF_TOKEN_LENGTH / 2));
    }
}

/**
 * Check if user is logged in
 * 
 * @return bool True if logged in, false otherwise
 */
function is_logged_in() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Require user to be logged in, redirect to login page if not
 */
function require_login() {
    if (!is_logged_in()) {
        redirect('pages/login.php');
        exit;
    }
}

/**
 * Redirect user to appropriate dashboard based on role
 */
function redirect_by_role() {
    // DEBUG: Log del processo
    error_log("DEBUG redirect_by_role() chiamata");
    
    if (!is_logged_in()) {
        error_log("DEBUG: Utente non loggato, redirect a login.php");
        redirect('pages/login.php');
        exit;
    }
    
    $role = $_SESSION['ruolo'] ?? 'operatore';
    error_log("DEBUG: Ruolo utente: " . $role);
    
    switch ($role) {
        case 'segreteria':
            error_log("DEBUG: Redirect segreteria a pages/dashboard_segreteria.php");
            redirect('pages/dashboard_segreteria.php');
            break;
        case 'amministratore':
            error_log("DEBUG: Redirect amministratore a pages/dashboard.php");
            redirect('pages/dashboard.php');
            break;
        case 'operatore':
            error_log("DEBUG: Redirect operatore a pages/dashboard_operatore.php");
            redirect('pages/dashboard_operatore.php');
            break;
        default:
            error_log("DEBUG: Ruolo non riconosciuto: " . $role);
            // DEBUG: Mostra il valore di ruolo se non previsto
            echo '<pre>ERRORE: ruolo non riconosciuto: ' . htmlspecialchars($role) . '</pre>';
            echo '<pre>SESSION: ' . print_r($_SESSION, true) . '</pre>';
            exit;
    }
}

/**
 * Redirect to a URL
 * 
 * @param string $url URL to redirect to (relative to BASE_URL)
 */
function redirect($url) {
    // DEBUG: Log del redirect
    error_log("DEBUG redirect() chiamata con URL: " . $url);
    
    // Se è già un URL completo, usalo così com'è
    if (strpos($url, 'http') === 0) {
        $fullUrl = $url;
    } else {
        // Per Hostinger, usa percorsi relativi alla root del sito
        $fullUrl = '/' . ltrim($url, '/');
    }
    
    error_log("DEBUG redirect() URL finale: " . $fullUrl);
    header("Location: $fullUrl");
    exit;
}

/**
 * Get CSRF token
 * 
 * @return string CSRF token
 */
function get_csrf_token() {
    return $_SESSION[CSRF_TOKEN_NAME] ?? '';
}

/**
 * Verify CSRF token
 * 
 * @param string $token Token to verify
 * @return bool True if valid, false otherwise
 */
function verify_csrf_token($token) {
    if (!isset($_SESSION[CSRF_TOKEN_NAME]) || empty($token)) {
        return false;
    }
    
    return hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
}

/**
 * Display a CSRF token field
 */
function csrf_field() {
    echo '<input type="hidden" name="' . CSRF_TOKEN_NAME . '" value="' . get_csrf_token() . '">';
}

/**
 * Sanitize input data
 * 
 * @param string $data Data to sanitize
 * @return string Sanitized data
 */
function sanitize($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Format a date according to the application's date format
 * 
 * @param string|int $date Date string or timestamp
 * @param string $format Format to use (defaults to DATE_FORMAT)
 * @return string Formatted date
 */
function format_date($date, $format = DATE_FORMAT) {
    if (is_numeric($date)) {
        return date($format, $date);
    }
    
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return $date;
    }
    
    return date($format, $timestamp);
}

/**
 * Display a flash message
 * 
 * @param string $type Message type (success, error, warning, info)
 * @param string $message Message text
 */
function set_flash_message($type, $message) {
    $_SESSION['flash_message'] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Get and clear flash message
 * 
 * @return array|null Flash message or null if none
 */
function get_flash_message() {
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        return $message;
    }
    
    return null;
}

/**
 * Display flash message if exists
 */
function display_flash_message() {
    $flash = get_flash_message();
    
    if ($flash) {
        $type = $flash['type'];
        $message = $flash['message'];
        
        echo '<div class="alert alert-' . $type . '">' . $message . '</div>';
    }
}

/**
 * Log an action in the system
 * 
 * @param string $action Action performed
 * @param string $details Additional details
 * @param int $userId User ID (defaults to current user)
 */
function log_action($action, $details = '', $userId = null) {
    if ($userId === null && isset($_SESSION['user_id'])) {
        $userId = $_SESSION['user_id'];
    }
    
    $logData = [
        'user_id' => $userId,
        'action' => $action,
        'details' => $details,
        'ip_address' => $_SERVER['REMOTE_ADDR'],
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
    ];
    
    // Log to database if table exists
    if (table_exists('activity_logs')) {
        db_insert('activity_logs', $logData);
    }
    
    // Also log to file
    $logMessage = date(DATETIME_FORMAT) . ' | ' . 
                 'User: ' . $userId . ' | ' .
                 'IP: ' . $logData['ip_address'] . ' | ' .
                 'Action: ' . $action . ' | ' .
                 'Details: ' . $details;
    
    error_log($logMessage, 3, __DIR__ . '/../logs/activity.log');
}

/**
 * Check if a table exists in the database
 * 
 * @param string $tableName Table name to check
 * @return bool True if exists, false otherwise
 */
function table_exists($tableName) {
    $conn = db_connect();
    
    if (!$conn) {
        return false;
    }
    
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$tableName'");
    $exists = mysqli_num_rows($result) > 0;
    
    mysqli_free_result($result);
    mysqli_close($conn);
    
    return $exists;
}

/**
 * Generate a pagination system
 * 
 * @param int $total Total number of items
 * @param int $perPage Items per page
 * @param int $currentPage Current page number
 * @param string $url Base URL for pagination links
 * @return array Pagination data
 */
function paginate($total, $perPage, $currentPage, $url) {
    $totalPages = ceil($total / $perPage);
    
    // Ensure current page is valid
    $currentPage = max(1, min($currentPage, $totalPages));
    
    // Calculate offset for database query
    $offset = ($currentPage - 1) * $perPage;
    
    // Generate page links
    $links = [];
    
    // Previous page link
    if ($currentPage > 1) {
        $links['prev'] = $url . '?page=' . ($currentPage - 1);
    }
    
    // Page number links
    $links['pages'] = [];
    
    // Determine range of pages to show
    $range = 2; // Show 2 pages before and after current page
    $startPage = max(1, $currentPage - $range);
    $endPage = min($totalPages, $currentPage + $range);
    
    // Always show first page
    if ($startPage > 1) {
        $links['pages'][1] = $url . '?page=1';
        
        // Add ellipsis if there's a gap
        if ($startPage > 2) {
            $links['pages']['ellipsis1'] = '...';
        }
    }
    
    // Add page links within range
    for ($i = $startPage; $i <= $endPage; $i++) {
        $links['pages'][$i] = $url . '?page=' . $i;
    }
    
    // Always show last page
    if ($endPage < $totalPages) {
        // Add ellipsis if there's a gap
        if ($endPage < $totalPages - 1) {
            $links['pages']['ellipsis2'] = '...';
        }
        
        $links['pages'][$totalPages] = $url . '?page=' . $totalPages;
    }
    
    // Next page link
    if ($currentPage < $totalPages) {
        $links['next'] = $url . '?page=' . ($currentPage + 1);
    }
    
    return [
        'current_page' => $currentPage,
        'per_page' => $perPage,
        'total' => $total,
        'total_pages' => $totalPages,
        'offset' => $offset,
        'links' => $links
    ];
}

/**
 * Validate form data
 * 
 * @param array $data Form data to validate
 * @param array $rules Validation rules
 * @return array Validation errors or empty array if valid
 */
function validate_form($data, $rules) {
    $errors = [];
    
    foreach ($rules as $field => $fieldRules) {
        $value = $data[$field] ?? null;
        
        foreach ($fieldRules as $rule => $ruleValue) {
            switch ($rule) {
                case 'required':
                    if ($ruleValue && (is_null($value) || $value === '')) {
                        $errors[$field][] = 'Il campo è obbligatorio';
                    }
                    break;
                    
                case 'min_length':
                    if (!is_null($value) && strlen($value) < $ruleValue) {
                        $errors[$field][] = "Il campo deve contenere almeno $ruleValue caratteri";
                    }
                    break;
                    
                case 'max_length':
                    if (!is_null($value) && strlen($value) > $ruleValue) {
                        $errors[$field][] = "Il campo deve contenere al massimo $ruleValue caratteri";
                    }
                    break;
                    
                case 'email':
                    if ($ruleValue && !is_null($value) && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $errors[$field][] = "Inserire un indirizzo email valido";
                    }
                    break;
                    
                case 'numeric':
                    if ($ruleValue && !is_null($value) && !is_numeric($value)) {
                        $errors[$field][] = "Il campo deve contenere solo numeri";
                    }
                    break;
                    
                case 'matches':
                    if ($value !== $data[$ruleValue]) {
                        $errors[$field][] = "Il campo non corrisponde";
                    }
                    break;
                    
                case 'unique':
                    list($table, $column) = explode('.', $ruleValue);
                    $result = db_get_row("SELECT COUNT(*) as count FROM $table WHERE $column = ?", [$value], 's');
                    
                    if ($result && $result['count'] > 0) {
                        $errors[$field][] = "Il valore inserito è già in uso";
                    }
                    break;
            }
        }
    }
    
    return $errors;
}

/**
 * Authenticate a user
 * 
 * @param string $username Username
 * @param string $password Password
 * @return bool True if authentication is successful, false otherwise
 */
function authenticate_user($username, $password) {
    $conn = db_connect();
    if (!$conn) {
        return false;
    }
    $stmt = mysqli_prepare($conn, "SELECT id, password_hash, nome, cognome, ruolo FROM utenti WHERE nome_utente = ? LIMIT 1");
    if (!$stmt) {
        mysqli_close($conn);
        return false;
    }
    mysqli_stmt_bind_param($stmt, "s", $username);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if (mysqli_num_rows($result) === 1) {
        $user = mysqli_fetch_assoc($result);
        if (password_verify($password, $user['password_hash'])) {
            // Set session variables (solo queste, nessun altro nome)
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['nome_utente'] = $username;
            $_SESSION['nome'] = $user['nome'];
            $_SESSION['cognome'] = $user['cognome'];
            $_SESSION['ruolo'] = $user['ruolo'];
            $_SESSION['logged_in'] = true;
            $_SESSION['login_time'] = time();
            // Update last login time
            $updateStmt = mysqli_prepare($conn, "UPDATE utenti SET ultimo_accesso = NOW() WHERE id = ?");
            if ($updateStmt) {
                mysqli_stmt_bind_param($updateStmt, "i", $user['id']);
                mysqli_stmt_execute($updateStmt);
                mysqli_stmt_close($updateStmt);
            }
            // Log action
            log_action('login', 'Login effettuato con successo');
            mysqli_free_result($result);
            mysqli_stmt_close($stmt);
            mysqli_close($conn);
            return true;
        }
    }
    mysqli_free_result($result);
    mysqli_stmt_close($stmt);
    mysqli_close($conn);
    return false;
}

/**
 * Send an email using PHPMailer
 * @param string $to Recipient email
 * @param string $subject Email subject
 * @param string $body Email body (HTML)
 * @param array $attachments Array of file paths to attach
 * @return array ['success' => bool, 'message' => string]
 */
function send_email($to, $subject, $body, $attachments = []) {
    try {
        require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/Exception.php';
        require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/PHPMailer.php';
        require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/SMTP.php';

        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = SMTP_PORT;
        $mail->CharSet = 'UTF-8';

        // Sender
        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        
        // Recipient
        $mail->addAddress($to);

        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $body;

        // Attachments
        foreach ($attachments as $file) {
            if (file_exists($file)) {
                $mail->addAttachment($file);
            }
        }

        $mail->send();
        return ['success' => true, 'message' => 'Email inviata con successo'];
    } catch (Exception $e) {
        error_log('Errore invio email: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Errore durante l\'invio dell\'email: ' . $e->getMessage()];
    }
}
