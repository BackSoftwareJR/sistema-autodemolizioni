<?php
/**
 * Download sicuro documenti
 * Gestisce il download dei documenti con controlli di sicurezza e logging
 */

require_once '../includes/functions.php';
require_once '../includes/db.php';

init_app();
require_login();

$documento_id = intval($_GET['id'] ?? 0);

if (!$documento_id) {
    http_response_code(400);
    die('ID documento non valido');
}

// Recupera informazioni documento
$documento = db_get_row("
    SELECT * FROM documenti_archivio 
    WHERE id = ? AND stato = 'attivo'
", [$documento_id]);

if (!$documento) {
    http_response_code(404);
    die('Documento non trovato');
}

// Costruisci percorso file completo
$file_path = '../' . $documento['path_file'];

// Verifica che il file esista
if (!file_exists($file_path)) {
    error_log("File non trovato: $file_path per documento ID: $documento_id");
    http_response_code(404);
    die('File non trovato sul server');
}

// Verifica integrità file (hash)
$current_hash = hash_file('sha256', $file_path);
if ($current_hash !== $documento['hash_file']) {
    error_log("Hash mismatch per documento ID: $documento_id");
    http_response_code(500);
    die('File corrotto o modificato');
}

// Log del download
db_insert('documenti_log', [
    'documento_id' => $documento_id,
    'azione' => 'download',
    'utente_id' => $_SESSION['user_id'],
    'ip_address' => $_SERVER['REMOTE_ADDR'],
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
]);

log_action('download_documento', "Download documento: {$documento['codice_documento']} - {$documento['titolo']}");

// Prepara headers per download
$file_size = filesize($file_path);
$mime_type = get_mime_type($documento['tipo_file']);

// Pulisci nome file per download
$download_name = sanitize_filename($documento['nome_file_originale']);

// Headers per download sicuro
header('Content-Type: ' . $mime_type);
header('Content-Disposition: attachment; filename="' . $download_name . '"');
header('Content-Length: ' . $file_size);
header('Cache-Control: no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Previeni timeout per file grandi
set_time_limit(0);

// Streaming del file per gestire file grandi
$handle = fopen($file_path, 'rb');
if ($handle) {
    while (!feof($handle)) {
        echo fread($handle, 8192);
        flush();
    }
    fclose($handle);
} else {
    http_response_code(500);
    die('Errore durante la lettura del file');
}

exit;

/**
 * Determina il MIME type in base all'estensione
 */
function get_mime_type($extension) {
    $mime_types = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'txt' => 'text/plain'
    ];
    
    return $mime_types[strtolower($extension)] ?? 'application/octet-stream';
}

/**
 * Sanifica il nome file per il download
 */
function sanitize_filename($filename) {
    // Rimuovi caratteri pericolosi
    $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
    
    // Limita lunghezza
    if (strlen($filename) > 255) {
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $name = pathinfo($filename, PATHINFO_FILENAME);
        $name = substr($name, 0, 250 - strlen($extension));
        $filename = $name . '.' . $extension;
    }
    
    return $filename;
}
?> 