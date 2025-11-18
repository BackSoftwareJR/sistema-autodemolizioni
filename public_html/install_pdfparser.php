<?php
/**
 * Script di installazione smalot/pdfparser - VERSIONE CORRETTA
 * Gestione migliorata della struttura dell'archivio
 */

set_time_limit(300);
ini_set('display_errors', 1);
ini_set('memory_limit', '256M');
error_reporting(E_ALL);

echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><title>Installazione PDF Parser</title>";
echo "<style>body{font-family:Arial;max-width:900px;margin:50px auto;padding:20px;}pre{background:#f4f4f4;padding:15px;border-radius:5px;overflow-x:auto;line-height:1.6;}.success{color:green;font-weight:bold;}.error{color:red;font-weight:bold;}.warning{color:orange;}.info{color:blue;}</style></head><body>";
echo "<h1>📦 Installazione smalot/pdfparser</h1>";
echo "<pre>";

$baseDir = __DIR__;
$vendorDir = $baseDir . '/vendor';
$smalotDir = $vendorDir . '/smalot/pdfparser';

// STEP 1: Scarica la libreria
echo "1️⃣  Scaricamento libreria da GitHub...\n";

$zipUrl = 'https://github.com/smalot/pdfparser/archive/refs/tags/v2.7.0.zip';
$zipFile = $baseDir . '/pdfparser_temp.zip';

$zipContent = @file_get_contents($zipUrl);
if ($zipContent === false) {
    echo "<span class='error'>   ✗ Errore download</span>\n";
    die("</pre></body></html>");
}

file_put_contents($zipFile, $zipContent);
echo "<span class='success'>   ✓ Scaricato: " . number_format(filesize($zipFile) / 1024, 2) . " KB</span>\n\n";

// STEP 2: Estrai ZIP
echo "2️⃣  Estrazione archivio...\n";

$zip = new ZipArchive;
if ($zip->open($zipFile) !== TRUE) {
    echo "<span class='error'>   ✗ Errore apertura ZIP</span>\n";
    die("</pre></body></html>");
}

$tempExtractDir = $baseDir . '/pdfparser_temp_extract';
if (is_dir($tempExtractDir)) {
    deleteDirectory($tempExtractDir);
}
mkdir($tempExtractDir, 0755, true);

$zip->extractTo($tempExtractDir);
$filesExtracted = $zip->numFiles;
$zip->close();

echo "<span class='success'>   ✓ Estratti $filesExtracted file</span>\n\n";

// STEP 3: Trova la directory principale estratta
echo "3️⃣  Analisi struttura estratta...\n";

$extractedDirs = glob($tempExtractDir . '/*', GLOB_ONLYDIR);
$mainDir = $extractedDirs[0] ?? null;

if (!$mainDir) {
    echo "<span class='error'>   ✗ Directory principale non trovata</span>\n";
    die("</pre></body></html>");
}

echo "<span class='info'>   → Directory trovata: " . basename($mainDir) . "</span>\n";

// Verifica presenza src/
$srcDir = $mainDir . '/src';
if (!is_dir($srcDir)) {
    echo "<span class='error'>   ✗ Directory src/ non trovata in " . basename($mainDir) . "</span>\n";
    echo "<span class='info'>   Contenuto directory:</span>\n";
    $contents = scandir($mainDir);
    foreach ($contents as $item) {
        if ($item != '.' && $item != '..') {
            echo "      - $item\n";
        }
    }
    die("</pre></body></html>");
}

echo "<span class='success'>   ✓ Struttura valida trovata</span>\n\n";

// STEP 4: Crea struttura vendor
echo "4️⃣  Preparazione directory vendor...\n";

if (!is_dir($vendorDir)) {
    mkdir($vendorDir, 0755, true);
}

// Pulisci installazione precedente se esiste
if (is_dir($smalotDir)) {
    echo "<span class='warning'>   ⚠ Rimozione installazione precedente...</span>\n";
    deleteDirectory($smalotDir);
}

mkdir($smalotDir, 0755, true);
echo "<span class='success'>   ✓ Directory preparate</span>\n\n";

// STEP 5: Copia TUTTA la directory src/
echo "5️⃣  Copia file libreria...\n";

$filesCopied = 0;
$errors = 0;

function copyDirectoryVerbose($src, $dst, &$filesCopied, &$errors, $indent = '   ') {
    if (!is_dir($dst)) {
        if (!mkdir($dst, 0755, true)) {
            $errors++;
            return false;
        }
    }
    
    $dir = opendir($src);
    if (!$dir) {
        $errors++;
        return false;
    }
    
    while (($file = readdir($dir)) !== false) {
        if ($file == '.' || $file == '..') {
            continue;
        }
        
        $srcPath = $src . '/' . $file;
        $dstPath = $dst . '/' . $file;
        
        if (is_dir($srcPath)) {
            copyDirectoryVerbose($srcPath, $dstPath, $filesCopied, $errors, $indent . '   ');
        } else {
            if (copy($srcPath, $dstPath)) {
                $filesCopied++;
            } else {
                $errors++;
            }
        }
    }
    closedir($dir);
    return true;
}

// Copia directory src/
copyDirectoryVerbose($srcDir, $smalotDir . '/src', $filesCopied, $errors);

if ($errors > 0) {
    echo "<span class='error'>   ✗ Errori durante la copia: $errors</span>\n";
} else {
    echo "<span class='success'>   ✓ Copiati $filesCopied file</span>\n";
}

// Copia composer.json e altri file
$otherFiles = ['composer.json', 'LICENSE', 'README.md'];
foreach ($otherFiles as $file) {
    if (file_exists($mainDir . '/' . $file)) {
        copy($mainDir . '/' . $file, $smalotDir . '/' . $file);
    }
}

echo "\n";

// STEP 6: Verifica file copiati
echo "6️⃣  Verifica file critici...\n";

$criticalFiles = [
    'src/Smalot/PdfParser/Parser.php',
    'src/Smalot/PdfParser/Document.php',
    'src/Smalot/PdfParser/Page.php',
];

$allCriticalOk = true;
foreach ($criticalFiles as $file) {
    $fullPath = $smalotDir . '/' . $file;
    if (file_exists($fullPath)) {
        echo "<span class='success'>   ✓ $file</span>\n";
    } else {
        echo "<span class='error'>   ✗ $file MANCANTE</span>\n";
        $allCriticalOk = false;
    }
}

if (!$allCriticalOk) {
    echo "\n<span class='error'>File critici mancanti. Debug struttura:</span>\n";
    echo "Directory smalot:\n";
    listDirectoryTree($smalotDir, '   ', 4);
    die("</pre></body></html>");
}

echo "\n";

// STEP 7: Crea autoloader
echo "7️⃣  Creazione autoloader...\n";

$autoloaderContent = <<<'PHP'
<?php
/**
 * Autoloader per smalot/pdfparser
 */

spl_autoload_register(function ($class) {
    // Smalot PDF Parser - la src/ contiene già Smalot/PdfParser/
    if (strpos($class, 'Smalot\\PdfParser\\') === 0) {
        $base_dir = __DIR__ . '/smalot/pdfparser/src/';
        $file = $base_dir . str_replace('\\', '/', $class) . '.php';
        
        if (file_exists($file)) {
            require $file;
            return;
        }
    }
});

// Carica composer autoload esistente se presente
$composerAutoload = __DIR__ . '/composer/autoload_real.php';
if (file_exists($composerAutoload)) {
    require $composerAutoload;
}

PHP;

// Backup autoload esistente
if (file_exists($vendorDir . '/autoload.php')) {
    $backup = $vendorDir . '/autoload.php.backup_' . date('YmdHis');
    copy($vendorDir . '/autoload.php', $backup);
    echo "<span class='info'>   → Backup creato: " . basename($backup) . "</span>\n";
}

file_put_contents($vendorDir . '/autoload.php', $autoloaderContent);
echo "<span class='success'>   ✓ Autoloader creato</span>\n\n";

// STEP 8: Pulizia
echo "8️⃣  Pulizia file temporanei...\n";
unlink($zipFile);
deleteDirectory($tempExtractDir);
echo "<span class='success'>   ✓ Pulizia completata</span>\n\n";

// STEP 9: Test funzionale
echo "9️⃣  Test funzionale...\n";

try {
    require_once $vendorDir . '/autoload.php';
    
    if (class_exists('Smalot\PdfParser\Parser')) {
        echo "<span class='success'>   ✓ Classe Parser caricata</span>\n";
        
        $parser = new \Smalot\PdfParser\Parser();
        echo "<span class='success'>   ✓ Parser istanziato</span>\n";
        
        // Test metodi base
        if (method_exists($parser, 'parseFile')) {
            echo "<span class='success'>   ✓ Metodo parseFile() disponibile</span>\n\n";
        }
        
        echo "<h2 style='color:green;'>✅ INSTALLAZIONE COMPLETATA CON SUCCESSO!</h2>\n\n";
        echo "<strong>Prossimi passi:</strong>\n";
        echo "1. <a href='?delete_installer=1'>Elimina questo installer</a>\n";
        echo "2. Test connessione: <a href='pages/visura/test_connection.php' target='_blank'>Test</a>\n";
        echo "3. Prova upload: <a href='pages/registrazione_pubblica.php' target='_blank'>Registrazione</a>\n\n";
        
        echo "<strong>File installati:</strong>\n";
        echo "• vendor/autoload.php\n";
        echo "• vendor/smalot/pdfparser/src/ ($filesCopied file)\n\n";
        
    } else {
        echo "<span class='error'>   ✗ Classe Parser non trovata</span>\n";
        echo "\n<strong>Debug autoload:</strong>\n";
        echo "Include path: " . get_include_path() . "\n";
    }
    
} catch (Exception $e) {
    echo "<span class='error'>   ✗ Errore: " . htmlspecialchars($e->getMessage()) . "</span>\n";
    echo "<span class='info'>   Stack trace:</span>\n";
    echo htmlspecialchars($e->getTraceAsString()) . "\n";
}

echo "</pre>";

// Auto-delete se richiesto
if (isset($_GET['delete_installer']) && $_GET['delete_installer'] == '1') {
    unlink(__FILE__);
    echo "<p style='color:green;font-weight:bold;'>✓ Installer eliminato!</p>";
    echo "<p><a href='pages/registrazione_pubblica.php'>Vai alla registrazione</a></p>";
}

echo "</body></html>";

// ===== FUNZIONI =====

function deleteDirectory($dir) {
    if (!is_dir($dir)) return;
    
    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item == '.' || $item == '..') continue;
        
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            deleteDirectory($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

function listDirectoryTree($dir, $indent = '', $maxDepth = 3, $currentDepth = 0) {
    if ($currentDepth >= $maxDepth || !is_dir($dir)) return;
    
    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item == '.' || $item == '..') continue;
        
        $path = $dir . '/' . $item;
        echo $indent . "• $item" . (is_dir($path) ? '/' : '') . "\n";
        
        if (is_dir($path)) {
            listDirectoryTree($path, $indent . '  ', $maxDepth, $currentDepth + 1);
        }
    }
}
?>

