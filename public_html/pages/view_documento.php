<?php
/**
 * Visualizzazione documenti nel browser
 * Permette di visualizzare i documenti senza scaricarli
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
    http_response_code(404);
    die('File non trovato sul server');
}

// Verifica integrità file
$current_hash = hash_file('sha256', $file_path);
if ($current_hash !== $documento['hash_file']) {
    http_response_code(500);
    die('File corrotto o modificato');
}

// Log della visualizzazione
db_insert('documenti_log', [
    'documento_id' => $documento_id,
    'azione' => 'visualizzazione',
    'utente_id' => $_SESSION['user_id'],
    'ip_address' => $_SERVER['REMOTE_ADDR'],
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
]);

// Determina se il file può essere visualizzato nel browser
$viewable_types = ['pdf', 'jpg', 'jpeg', 'png', 'txt'];
$can_view = in_array(strtolower($documento['tipo_file']), $viewable_types);

if (!$can_view) {
    // Se non può essere visualizzato, forza il download
    header('Location: download_documento.php?id=' . $documento_id);
    exit;
}

// Per i file visualizzabili, imposta gli headers appropriati
$mime_type = get_mime_type($documento['tipo_file']);

header('Content-Type: ' . $mime_type);
header('Content-Length: ' . filesize($file_path));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

// Per PDF, aggiungi header per visualizzazione inline
if (strtolower($documento['tipo_file']) === 'pdf') {
    $safe_filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $documento['nome_file_originale']);
    header('Content-Disposition: inline; filename="' . $safe_filename . '"');
}

// Output del file
readfile($file_path);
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
        'txt' => 'text/plain'
    ];
    
    return $mime_types[strtolower($extension)] ?? 'application/octet-stream';
}
?> 