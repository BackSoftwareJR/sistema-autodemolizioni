<?php
/**
 * Test Fix - Auto Demolition Management System
 * 
 * Test rapido per verificare le correzioni
 */

require_once 'includes/config.php';
require_once 'includes/functions.php';
require_once 'includes/db.php';
require_once 'includes/presenze_functions.php';
require_once 'vendor/autoload.php';

// Initialize application
init_app();

echo "<h1>🔧 Test Correzioni - Autodemolizioni Europa</h1>";
echo "<style>
    body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
    .test-section { background: white; margin: 10px 0; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    .result { padding: 10px; margin: 10px 0; border-radius: 4px; }
    .success { background: #d4edda; color: #155724; }
    .error { background: #f8d7da; color: #721c24; }
    .info { background: #d1ecf1; color: #0c5460; }
    .warning { background: #fff3cd; color: #856404; }
</style>";

// Test 1: Verifica tabella email_recipients
echo "<div class='test-section'>";
echo "<h2>📋 Test 1: Verifica Tabella email_recipients</h2>";

try {
    // Verifica se la tabella esiste
    $result = db_query("SHOW TABLES LIKE 'email_recipients'");
    if ($result && mysqli_num_rows($result) > 0) {
        echo "<div class='result success'>✅ Tabella email_recipients esiste</div>";
        
        // Conta destinatari attivi
        $countResult = db_get_value("SELECT COUNT(*) as count FROM email_recipients WHERE attivo = 1");
        echo "<div class='result info'>📧 Destinatari attivi: $countResult</div>";
        
        // Ottieni destinatari
        $recipients = db_get_rows("SELECT * FROM email_recipients WHERE attivo = 1");
        foreach ($recipients as $recipient) {
            echo "<div class='result info'>• {$recipient['email']} ({$recipient['tipo']})</div>";
        }
    } else {
        echo "<div class='result error'>❌ Tabella email_recipients non esiste</div>";
        echo "<div class='result warning'>⚠️ Esegui setup_email_tables.php per crearla</div>";
    }
} catch (Exception $e) {
    echo "<div class='result error'>❌ Errore: " . $e->getMessage() . "</div>";
}

echo "</div>";

// Test 2: Verifica funzione get_email_recipients
echo "<div class='test-section'>";
echo "<h2>📧 Test 2: Verifica Funzione get_email_recipients</h2>";

try {
    $recipients = get_email_recipients('daily');
    if (!empty($recipients)) {
        echo "<div class='result success'>✅ Funzione get_email_recipients funziona</div>";
        echo "<div class='result info'>📧 Destinatari trovati: " . count($recipients) . "</div>";
    } else {
        echo "<div class='result warning'>⚠️ Nessun destinatario configurato</div>";
    }
} catch (Exception $e) {
    echo "<div class='result error'>❌ Errore: " . $e->getMessage() . "</div>";
}

echo "</div>";

// Test 3: Verifica funzione get_daily_attendance_report
echo "<div class='test-section'>";
echo "<h2>📊 Test 3: Verifica Report Giornaliero</h2>";

try {
    $report = get_daily_attendance_report(date('Y-m-d'));
    echo "<div class='result success'>✅ Funzione get_daily_attendance_report funziona</div>";
    echo "<div class='result info'>📅 Data: " . $report['date'] . "</div>";
    echo "<div class='result info'>👥 Utenti presenti: " . $report['total_employees'] . "</div>";
    echo "<div class='result info'>⏰ Ore totali: " . $report['total_hours_formatted'] . "</div>";
    
    if (!empty($report['users'])) {
        echo "<div class='result info'>📋 Utenti con turni:</div>";
        foreach ($report['users'] as $user) {
            echo "<div class='result info'>• {$user['nome']} {$user['cognome']} - Turni: " . count($user['shifts']) . "</div>";
        }
    } else {
        echo "<div class='result warning'>⚠️ Nessun dato di presenza per oggi</div>";
    }
} catch (Exception $e) {
    echo "<div class='result error'>❌ Errore: " . $e->getMessage() . "</div>";
}

echo "</div>";

// Test 4: Verifica funzione send_attendance_email
echo "<div class='test-section'>";
echo "<h2>📧 Test 4: Verifica Funzione send_attendance_email</h2>";

if (function_exists('send_attendance_email')) {
    echo "<div class='result success'>✅ Funzione send_attendance_email esiste</div>";
} else {
    echo "<div class='result error'>❌ Funzione send_attendance_email non esiste</div>";
}

echo "</div>";

// Test 5: Test invio email di test
echo "<div class='test-section'>";
echo "<h2>📧 Test 5: Test Invio Email</h2>";

$testEmail = 'test@example.com'; // Cambia questa email per testare

echo "<div class='result info'>📧 Email di test: $testEmail</div>";

try {
    $subject = 'Test Correzioni - ' . date('d/m/Y H:i:s');
    $body = '
    <h2>Test Correzioni Sistema Presenze</h2>
    <p>Questo è un test per verificare che le correzioni funzionino.</p>
    <p><strong>Data e ora:</strong> ' . date('d/m/Y H:i:s') . '</p>
    <hr>
    <p style="color: #666; font-size: 12px;">Test inviato dal sistema Autodemolizioni Europa</p>
    ';
    
    $result = send_attendance_email($testEmail, $subject, $body);
    if ($result) {
        echo "<div class='result success'>✅ Email di test inviata con successo</div>";
    } else {
        echo "<div class='result error'>❌ Errore nell'invio email di test</div>";
    }
} catch (Exception $e) {
    echo "<div class='result error'>❌ Errore: " . $e->getMessage() . "</div>";
}

echo "</div>";

// Test 6: Test invio report automatico
echo "<div class='test-section'>";
echo "<h2>🤖 Test 6: Test Invio Report Automatico</h2>";

try {
    $result = send_daily_report(date('Y-m-d'));
    if ($result) {
        echo "<div class='result success'>✅ Report automatico inviato con successo</div>";
    } else {
        echo "<div class='result warning'>⚠️ Report automatico non inviato (probabilmente nessun destinatario)</div>";
    }
} catch (Exception $e) {
    echo "<div class='result error'>❌ Errore: " . $e->getMessage() . "</div>";
}

echo "</div>";

// Test 7: Verifica log email
echo "<div class='test-section'>";
echo "<h2>📝 Test 7: Verifica Log Email</h2>";

try {
    $logs = db_get_rows("SELECT * FROM email_logs ORDER BY created_at DESC LIMIT 3");
    
    if (!empty($logs)) {
        echo "<div class='result success'>✅ Log email trovati: " . count($logs) . "</div>";
        foreach ($logs as $log) {
            $status = $log['success'] ? '✅' : '❌';
            echo "<div class='result info'>$status {$log['report_type']} - {$log['report_date']} - {$log['recipients']}</div>";
        }
    } else {
        echo "<div class='result warning'>⚠️ Nessun log email trovato</div>";
    }
} catch (Exception $e) {
    echo "<div class='result error'>❌ Errore: " . $e->getMessage() . "</div>";
}

echo "</div>";

// Summary
echo "<div class='test-section'>";
echo "<h2>📋 Riepilogo Test</h2>";

echo "<div class='result info'>";
echo "<strong>Correzioni implementate:</strong><br>";
echo "✅ Aggiunta include presenze_functions.php<br>";
echo "✅ Creazione tabella email_recipients<br>";
echo "✅ Correzione funzione get_daily_attendance_report<br>";
echo "✅ Aggiornamento funzione send_daily_report<br>";
echo "✅ Aggiunta funzione get_email_recipients<br>";
echo "</div>";

echo "<div class='result warning'>";
echo "<strong>Prossimi passi:</strong><br>";
echo "1. Esegui setup_email_tables.php se la tabella non esiste<br>";
echo "2. Cambia l'email di test per verificare l'invio<br>";
echo "3. Testa il sistema di presenze completo<br>";
echo "</div>";

echo "</div>";

echo "<p style='text-align: center; margin-top: 30px; color: #666;'>Test completato il " . date('d/m/Y H:i:s') . "</p>";
?> 