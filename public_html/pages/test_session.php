<?php
require_once '../includes/config.php';
require_once '../includes/functions.php';
init_app();
header('Content-Type: text/html; charset=utf-8');
echo '<h2>DEBUG SESSIONE</h2>';
echo '<pre>';
print_r($_SESSION);
echo '</pre>';
echo '<hr>';
echo '<strong>Valore ruolo:</strong> ' . (isset($_SESSION['ruolo']) ? htmlspecialchars($_SESSION['ruolo']) : '<em>NON IMPOSTATO</em>');
echo '<br><a href="login.php">Torna al login</a>'; 