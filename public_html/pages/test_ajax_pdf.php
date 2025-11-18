<?php
// Attiva visualizzazione errori completa
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Simula una richiesta AJAX
$_POST['ajax'] = '1';
$_POST['action'] = 'generate_carico_pdf';

echo "<h1>Test AJAX PDF Generation</h1>";
echo "<p>Simulazione richiesta AJAX per generazione PDF carico</p>";

// Cattura tutto l'output
ob_start();

try {
    // Include il file AJAX
    include 'bonifica_cer_ajax.php';
    
    // Ottieni l'output
    $output = ob_get_contents();
    
    echo "<h2>Output Raw:</h2>";
    echo "<pre>" . htmlspecialchars($output) . "</pre>";
    
    echo "<h2>Analisi Output:</h2>";
    
    if (empty($output)) {
        echo "<p style='color: red;'>❌ Output vuoto - nessun contenuto generato</p>";
    } else {
        echo "<p style='color: green;'>✅ Output generato (" . strlen($output) . " bytes)</p>";
        
        // Controlla se è un PDF valido
        if (substr($output, 0, 4) === '%PDF') {
            echo "<p style='color: green;'>✅ PDF header corretto</p>";
            
            // Salva il PDF
            file_put_contents('test_ajax_output.pdf', $output);
            echo "<p style='color: green;'>✅ PDF salvato come 'test_ajax_output.pdf'</p>";
            echo "<a href='test_ajax_output.pdf' target='_blank'>📄 Apri PDF</a>";
            
        } else {
            echo "<p style='color: red;'>❌ Non è un PDF valido</p>";
            echo "<p>Primi 200 caratteri:</p>";
            echo "<pre>" . htmlspecialchars(substr($output, 0, 200)) . "</pre>";
        }
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Exception: " . $e->getMessage() . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

ob_end_clean();
?> 