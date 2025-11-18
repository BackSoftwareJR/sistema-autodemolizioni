<?php
/**
 * Logout script for the Auto Demolition Management System
 */

// Include necessary files
require_once 'includes/config.php';
require_once 'includes/functions.php';

// Initialize application
init_app();

// Log the logout action if user is logged in
if (is_logged_in()) {
    log_action('logout', 'Logout effettuato con successo');
}

// Destroy session
$_SESSION = array();

// If a session cookie is used, destroy it
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy the session
session_destroy();

// Redirect to login page
redirect('pages/login.php');
