<?php
// Attiva visualizzazione errori completa
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Inizia output buffering per catturare eventuali output
ob_start();

echo "<!DOCTYPE html>
<html>
<head>
    <title>Debug PDF Generation Test</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .test-section { margin: 20px 0; padding: 15px; border: 1px solid #ccc; border-radius: 5px; }
        .success { background-color: #d4edda; border-color: #c3e6cb; }
        .error { background-color: #f8d7da; border-color: #f5c6cb; }
        .warning { background-color: #fff3cd; border-color: #ffeaa7; }
        .info { background-color: #d1ecf1; border-color: #bee5eb; }
        pre { background: #f8f9fa; padding: 10px; border-radius: 3px; overflow-x: auto; }
        .btn { padding: 10px 20px; margin: 5px; background: #007bff; color: white; border: none; border-radius: 3px; cursor: pointer; }
        .btn:hover { background: #0056b3; }
        .btn-danger { background: #dc3545; }
        .btn-danger:hover { background: #c82333; }
    </style>
</head>
<body>
    <h1>🔍 Debug PDF Generation Test</h1>
    <p>Questa pagina testa ogni componente della generazione PDF per identificare il problema.</p>";

// Test 1: Connessione Database
echo "<div class='test-section info'>
    <h3>1. Test Connessione Database</h3>";

try {
    require_once '../includes/config.php';
    require_once '../includes/db.php';
    
    $connection = db_connect();
    if ($connection) {
        echo "<p class='success'>✅ Connessione database OK</p>";
        echo "<p>Host: " . DB_HOST . "</p>";
        echo "<p>Database: " . DB_NAME . "</p>";
    } else {
        echo "<p class='error'>❌ Errore connessione database</p>";
    }
} catch (Exception $e) {
    echo "<p class='error'>❌ Exception connessione: " . $e->getMessage() . "</p>";
}

echo "</div>";

// Test 2: Funzioni PDF
echo "<div class='test-section info'>
    <h3>2. Test Caricamento Funzioni PDF</h3>";

try {
    require_once '../includes/registro_pdf_functions.php';
    echo "<p class='success'>✅ Funzioni PDF caricate correttamente</p>";
    
    // Test funzioni specifiche
    if (function_exists('calcolaPeriodoAutomatico')) {
        echo "<p class='success'>✅ Funzione calcolaPeriodoAutomatico() OK</p>";
    } else {
        echo "<p class='error'>❌ Funzione calcolaPeriodoAutomatico() mancante</p>";
    }
    
    if (function_exists('getMovimentiPeriodo')) {
        echo "<p class='success'>✅ Funzione getMovimentiPeriodo() OK</p>";
    } else {
        echo "<p class='error'>❌ Funzione getMovimentiPeriodo() mancante</p>";
    }
    
    if (function_exists('generateCaricoPDF')) {
        echo "<p class='success'>✅ Funzione generateCaricoPDF() OK</p>";
    } else {
        echo "<p class='error'>❌ Funzione generateCaricoPDF() mancante</p>";
    }
    
} catch (Exception $e) {
    echo "<p class='error'>❌ Exception caricamento funzioni: " . $e->getMessage() . "</p>";
}

echo "</div>";

// Test 3: DOMPDF
echo "<div class='test-section info'>
    <h3>3. Test DOMPDF</h3>";

try {
    require_once '../dompdf/autoload.inc.php';
    echo "<p class='success'>✅ DOMPDF autoload OK</p>";
    
    $dompdf = new \Dompdf\Dompdf();
    echo "<p class='success'>✅ Istanza DOMPDF creata</p>";
    
    // Test generazione PDF semplice
    $html = '<html><body><h1>Test PDF</h1><p>Questo è un test.</p></body></html>';
    $dompdf->loadHtml($html);
    $dompdf->render();
    $pdfContent = $dompdf->output();
    
    if (strlen($pdfContent) > 0) {
        echo "<p class='success'>✅ PDF di test generato (" . strlen($pdfContent) . " bytes)</p>";
        if (substr($pdfContent, 0, 4) === '%PDF') {
            echo "<p class='success'>✅ PDF header corretto</p>";
        } else {
            echo "<p class='warning'>⚠️ PDF header non corretto</p>";
        }
    } else {
        echo "<p class='error'>❌ PDF di test vuoto</p>";
    }
    
} catch (Exception $e) {
    echo "<p class='error'>❌ Exception DOMPDF: " . $e->getMessage() . "</p>";
}

echo "</div>";

// Test 4: Calcolo Periodo Automatico
echo "<div class='test-section info'>
    <h3>4. Test Calcolo Periodo Automatico</h3>";

try {
    $periodoCarico = calcolaPeriodoAutomatico('carico');
    echo "<p class='success'>✅ Periodo carico calcolato:</p>";
    echo "<pre>" . print_r($periodoCarico, true) . "</pre>";
    
    $periodoScarico = calcolaPeriodoAutomatico('scarico');
    echo "<p class='success'>✅ Periodo scarico calcolato:</p>";
    echo "<pre>" . print_r($periodoScarico, true) . "</pre>";
    
} catch (Exception $e) {
    echo "<p class='error'>❌ Exception calcolo periodo: " . $e->getMessage() . "</p>";
}

echo "</div>";

// Test 5: Query Movimenti
echo "<div class='test-section info'>
    <h3>5. Test Query Movimenti</h3>";

try {
    $startDate = date('Y-m-d', strtotime('-7 days'));
    $endDate = date('Y-m-d');
    
    echo "<p>Test periodo: $startDate - $endDate</p>";
    
    $movimentiCarico = getMovimentiPeriodo('carico', $startDate, $endDate);
    if ($movimentiCarico !== false) {
        echo "<p class='success'>✅ Query movimenti carico OK (" . count($movimentiCarico) . " movimenti)</p>";
        if (count($movimentiCarico) > 0) {
            echo "<p>Primo movimento:</p>";
            echo "<pre>" . print_r($movimentiCarico[0], true) . "</pre>";
        }
    } else {
        echo "<p class='error'>❌ Query movimenti carico fallita</p>";
    }
    
    $movimentiScarico = getMovimentiPeriodo('scarico', $startDate, $endDate);
    if ($movimentiScarico !== false) {
        echo "<p class='success'>✅ Query movimenti scarico OK (" . count($movimentiScarico) . " movimenti)</p>";
        if (count($movimentiScarico) > 0) {
            echo "<p>Primo movimento:</p>";
            echo "<pre>" . print_r($movimentiScarico[0], true) . "</pre>";
        }
    } else {
        echo "<p class='error'>❌ Query movimenti scarico fallita</p>";
    }
    
} catch (Exception $e) {
    echo "<p class='error'>❌ Exception query movimenti: " . $e->getMessage() . "</p>";
}

echo "</div>";

// Test 6: Generazione PDF Reale
echo "<div class='test-section info'>
    <h3>6. Test Generazione PDF Reale</h3>";

try {
    $startDate = date('Y-m-d', strtotime('-7 days'));
    $endDate = date('Y-m-d');
    $numeroProgressivo = 1;
    $anno = date('Y');
    
    echo "<p>Test generazione PDF carico per periodo: $startDate - $endDate</p>";
    
    $movements = getMovimentiPeriodo('carico', $startDate, $endDate);
    if ($movements === false) {
        echo "<p class='error'>❌ Impossibile ottenere movimenti per il test</p>";
    } else {
        echo "<p class='success'>✅ Movimenti ottenuti (" . count($movements) . " movimenti)</p>";
        
        // Test generazione PDF
        $pdfContent = generateCaricoPDF($movements, $startDate, $endDate, $numeroProgressivo, $anno);
        
        if ($pdfContent && strlen($pdfContent) > 0) {
            echo "<p class='success'>✅ PDF generato (" . strlen($pdfContent) . " bytes)</p>";
            
            if (substr($pdfContent, 0, 4) === '%PDF') {
                echo "<p class='success'>✅ PDF header corretto</p>";
                
                // Salva PDF di test
                $testFile = 'test_pdf_debug.pdf';
                file_put_contents($testFile, $pdfContent);
                echo "<p class='success'>✅ PDF salvato come: $testFile</p>";
                echo "<a href='$testFile' target='_blank' class='btn'>📄 Apri PDF di Test</a>";
                
            } else {
                echo "<p class='error'>❌ PDF header non corretto</p>";
                echo "<p>Primi 100 caratteri del contenuto:</p>";
                echo "<pre>" . htmlspecialchars(substr($pdfContent, 0, 100)) . "</pre>";
            }
        } else {
            echo "<p class='error'>❌ PDF vuoto o null</p>";
        }
    }
    
} catch (Exception $e) {
    echo "<p class='error'>❌ Exception generazione PDF: " . $e->getMessage() . "</p>";
    echo "<p>Stack trace:</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

echo "</div>";

// Test 7: Output Buffer Check
echo "<div class='test-section info'>
    <h3>7. Test Output Buffer</h3>";

$outputBuffer = ob_get_contents();
if (empty($outputBuffer)) {
    echo "<p class='success'>✅ Output buffer pulito</p>";
} else {
    echo "<p class='warning'>⚠️ Output buffer contiene dati:</p>";
    echo "<pre>" . htmlspecialchars($outputBuffer) . "</pre>";
}

echo "</div>";

// Test 8: Controllo Errori PHP
echo "<div class='test-section info'>
    <h3>8. Controllo Errori PHP</h3>";

$errors = error_get_last();
if ($errors) {
    echo "<p class='error'>❌ Ultimo errore PHP:</p>";
    echo "<pre>" . print_r($errors, true) . "</pre>";
} else {
    echo "<p class='success'>✅ Nessun errore PHP rilevato</p>";
}

echo "</div>";

// Pulsanti di test
echo "<div class='test-section'>
    <h3>🔧 Test Rapidi</h3>
    <button onclick='testCaricoPDF()' class='btn'>Test PDF Carico</button>
    <button onclick='testScaricoPDF()' class='btn'>Test PDF Scarico</button>
    <button onclick='location.reload()' class='btn btn-danger'>🔄 Ricarica Pagina</button>
</div>";

echo "<script>
function testCaricoPDF() {
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'generate_carico_pdf');
    
    fetch('../pages/bonifica_cer_ajax.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (response.ok) {
            return response.blob();
        } else {
            return response.text().then(text => {
                throw new Error('Errore server: ' + text);
            });
        }
    })
    .then(blob => {
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'test_carico_debug.pdf';
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
        alert('PDF generato con successo!');
    })
    .catch(error => {
        alert('Errore: ' + error.message);
        console.error(error);
    });
}

function testScaricoPDF() {
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'generate_scarico_pdf');
    
    fetch('../pages/bonifica_cer_ajax.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (response.ok) {
            return response.blob();
        } else {
            return response.text().then(text => {
                throw new Error('Errore server: ' + text);
            });
        }
    })
    .then(blob => {
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'test_scarico_debug.pdf';
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
        alert('PDF generato con successo!');
    })
    .catch(error => {
        alert('Errore: ' + error.message);
        console.error(error);
    });
}
</script>";

echo "</body></html>";

// Pulisci output buffer
ob_end_flush();
?> 