<?php
/**
 * Entry point for the Auto Demolition Management System
 * 
 * Redirects to the login page or dashboard based on login status
 */

// Include necessary files
require_once 'includes/config.php';
require_once 'includes/functions.php';

// Initialize application
init_app();

// Redirect based on login status and user role
if (is_logged_in()) {
    redirect_by_role();
} else {
    redirect('pages/login.php');
}
