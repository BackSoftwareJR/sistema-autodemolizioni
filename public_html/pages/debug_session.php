<?php
/**
 * Pagina di Debug Password - Test diretto dell'aggiornamento password
 * Da rimuovere dopo la risoluzione del problema
 */

require_once '../includes/config.php';
require_once '../includes/db.php';

// Abilita error reporting per debug
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<!DOCTYPE html>
<html>
<head>
    <title>Debug Password Update</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .test-section { margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 5px; }
        .success { background-color: #d4edda; border-color: #c3e6cb; }
        .error { background-color: #f8d7da; border-color: #f5c6cb; }
        .info { background-color: #d1ecf1; border-color: #bee5eb; }
        pre { background: #f8f9fa; padding: 10px; border-radius: 3px; overflow-x: auto; }
        .form-group { margin: 10px 0; }
        label { display: inline-block; width: 150px; }
        input, select { padding: 5px; width: 200px; }
        button { padding: 10px 20px; background: #007bff; color: white; border: none; border-radius: 3px; cursor: pointer; }
        button:hover { background: #0056b3; }
    </style>
</head>
<body>";

echo "<h1>🔧 Debug Aggiornamento Password</h1>";

// Test 1: Connessione Database
echo "<div class='test-section info'>";
echo "<h3>Test 1: Connessione Database</h3>";
$conn = db_connect();
if ($conn) {
    echo "<p class='success'>✅ Connessione database OK</p>";
    echo "<p>Host: " . DB_HOST . "</p>";
    echo "<p>Database: " . DB_NAME . "</p>";
} else {
    echo "<p class='error'>❌ Connessione database FALLITA</p>";
    exit;
}
echo "</div>";

// Test 2: Verifica Tabella Utenti
echo "<div class='test-section info'>";
echo "<h3>Test 2: Verifica Tabella Utenti</h3>";
$utenti = db_get_rows("SELECT id, nome_utente, password_hash FROM utenti LIMIT 5");
if ($utenti) {
    echo "<p class='success'>✅ Tabella utenti trovata. Primi 5 utenti:</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Nome Utente</th><th>Hash Password (primi 30 char)</th></tr>";
    foreach ($utenti as $utente) {
        echo "<tr>";
        echo "<td>{$utente['id']}</td>";
        echo "<td>{$utente['nome_utente']}</td>";
        echo "<td>" . substr($utente['password_hash'], 0, 30) . "...</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p class='error'>❌ Errore nel recupero utenti</p>";
    exit;
}
echo "</div>";

// Test 3: Test Aggiornamento Password
echo "<div class='test-section info'>";
echo "<h3>Test 3: Test Aggiornamento Password</h3>";

if (isset($_POST['test_update'])) {
    $userId = (int)$_POST['user_id'];
    $testPassword = $_POST['test_password'];
    
    echo "<h4>Risultato Test per Utente ID: $userId</h4>";
    
    // Password originale
    $originalUser = db_get_row("SELECT password_hash FROM utenti WHERE id = ?", [$userId]);
    if ($originalUser) {
        echo "<p><strong>Password originale:</strong> " . substr($originalUser['password_hash'], 0, 30) . "...</p>";
        
        // Nuovo hash
        $newHash = password_hash($testPassword, PASSWORD_DEFAULT);
        echo "<p><strong>Nuovo hash:</strong> " . substr($newHash, 0, 30) . "...</p>";
        
        // Verifica se sono diversi
        if ($originalUser['password_hash'] === $newHash) {
            echo "<p class='error'>⚠️ ATTENZIONE: Hash identici! La password potrebbe essere la stessa.</p>";
        }
        
        // Aggiorna
        echo "<p><strong>Esecuzione UPDATE...</strong></p>";
        $result = db_update('utenti', 
            ['password_hash' => $newHash], 
            'id = ?', 
            [$userId]
        );
        
        if ($result) {
            echo "<p class='success'>✅ Aggiornamento riuscito</p>";
            
            // Verifica
            $updatedUser = db_get_row("SELECT password_hash FROM utenti WHERE id = ?", [$userId]);
            if ($updatedUser && password_verify($testPassword, $updatedUser['password_hash'])) {
                echo "<p class='success'>✅ Verifica password OK</p>";
                echo "<p><strong>Hash aggiornato:</strong> " . substr($updatedUser['password_hash'], 0, 30) . "...</p>";
            } else {
                echo "<p class='error'>❌ Verifica password FALLITA</p>";
            }
        } else {
            echo "<p class='error'>❌ Aggiornamento fallito</p>";
        }
    } else {
        echo "<p class='error'>❌ Utente non trovato</p>";
    }
}

// Form di test
echo "<form method='post'>";
echo "<div class='form-group'>";
echo "<label>ID Utente:</label>";
echo "<input type='number' name='user_id' value='1' required>";
echo "</div>";
echo "<div class='form-group'>";
echo "<label>Password Test:</label>";
echo "<input type='text' name='test_password' value='test123' required>";
echo "</div>";
echo "<button type='submit' name='test_update'>🔧 Testa Aggiornamento</button>";
echo "</form>";
echo "</div>";

// Test 4: Verifica Funzione db_update
echo "<div class='test-section info'>";
echo "<h3>Test 4: Verifica Funzione db_update</h3>";
echo "<p><strong>Codice funzione db_update:</strong></p>";
$functionCode = file_get_contents('../includes/db.php');
preg_match('/function db_update\([^}]+\)/', $functionCode, $matches);
if (isset($matches[0])) {
    echo "<pre>" . htmlspecialchars($matches[0]) . "</pre>";
} else {
    echo "<p class='error'>Funzione non trovata</p>";
}
echo "</div>";

// Test 5: Log di Debug
echo "<div class='test-section info'>";
echo "<h3>Test 5: Log di Debug</h3>";
echo "<p>Controlla i log del server per vedere i messaggi di debug:</p>";
echo "<ul>";
echo "<li>Cerca 'db_update' nei log</li>";
echo "<li>Cerca 'Modifica password' nei log</li>";
echo "<li>Cerca 'affected rows' nei log</li>";
echo "</ul>";
echo "</div>";

// Test 6: Query SQL Diretta
echo "<div class='test-section info'>";
echo "<h3>Test 6: Query SQL Diretta</h3>";
if (isset($_POST['test_sql'])) {
    $userId = (int)$_POST['user_id_sql'];
    $testPassword = $_POST['test_password_sql'];
    
    echo "<h4>Test Query SQL Diretta</h4>";
    
    // Query diretta
    $newHash = password_hash($testPassword, PASSWORD_DEFAULT);
    $sql = "UPDATE utenti SET password_hash = ? WHERE id = ?";
    
    echo "<p><strong>SQL:</strong> $sql</p>";
    echo "<p><strong>Parametri:</strong> [hash, $userId]</p>";
    
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'si', $newHash, $userId);
        $result = mysqli_stmt_execute($stmt);
        $affectedRows = mysqli_stmt_affected_rows($stmt);
        
        echo "<p><strong>Risultato:</strong> " . ($result ? 'SUCCESSO' : 'FALLITO') . "</p>";
        echo "<p><strong>Righe aggiornate:</strong> $affectedRows</p>";
        
        if ($affectedRows > 0) {
            echo "<p class='success'>✅ Query SQL diretta riuscita</p>";
        } else {
            echo "<p class='error'>❌ Query SQL diretta fallita - nessuna riga aggiornata</p>";
        }
        
        mysqli_stmt_close($stmt);
    } else {
        echo "<p class='error'>❌ Errore preparazione statement</p>";
    }
}

echo "<form method='post'>";
echo "<div class='form-group'>";
echo "<label>ID Utente:</label>";
echo "<input type='number' name='user_id_sql' value='1' required>";
echo "</div>";
echo "<div class='form-group'>";
echo "<label>Password Test:</label>";
echo "<input type='text' name='test_password_sql' value='test456' required>";
echo "</div>";
echo "<button type='submit' name='test_sql'>🔧 Testa Query SQL Diretta</button>";
echo "</form>";
echo "</div>";

echo "</body></html>";
?> 