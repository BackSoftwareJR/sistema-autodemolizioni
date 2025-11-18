<?php
/**
 * Process PDF - Estrazione dati dal Certificato di Rottamazione Provvisorio
 * Utilizza smalot/pdfparser per estrarre testo dal PDF
 */

// Debug attivo
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Log personalizzato
function debug_log($message) {
    error_log(date('Y-m-d H:i:s') . " - PROCESS_PDF: " . $message);
}

debug_log("Inizio elaborazione PDF");

// Imposta header JSON subito
header('Content-Type: application/json');

try {
    // Includi i file necessari
    if (!file_exists('../../includes/config.php')) {
        throw new Exception('File config.php non trovato');
    }
    require_once '../../includes/config.php';
    
    if (!file_exists('../../includes/functions.php')) {
        throw new Exception('File functions.php non trovato');
    }
    require_once '../../includes/functions.php';
    
    if (!file_exists('../../includes/db.php')) {
        throw new Exception('File db.php non trovato');
    }
    require_once '../../includes/db.php';
    
    if (!file_exists('../../vendor/autoload.php')) {
        throw new Exception('Composer autoload non trovato. Esegui: composer install');
    }
    require_once '../../vendor/autoload.php';

    // Inizializza l'applicazione
    init_app();
    
    debug_log("Tutti i file inclusi con successo");
    
    // Verifica che sia una richiesta POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Metodo non consentito');
    }
    
    // Verifica che ci sia un file caricato
    if (!isset($_FILES['pdf_file'])) {
        throw new Exception('Nessun file ricevuto');
    }
    
    $file = $_FILES['pdf_file'];
    debug_log("File ricevuto: " . $file['name'] . ", Size: " . $file['size']);
    
    // Validazione file
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('Errore durante il caricamento del file');
    }
    
    // Verifica dimensione (max 10MB)
    if ($file['size'] > 10 * 1024 * 1024) {
        throw new Exception('File troppo grande. Massimo 10MB consentiti');
    }
    
    // Verifica estensione
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext !== 'pdf') {
        throw new Exception('Formato file non valido. Solo PDF accettati');
    }
    
    debug_log("Validazione file completata");
    
    // Inizializza il parser PDF
    $parser = new \Smalot\PdfParser\Parser();
    $pdf = $parser->parseFile($file['tmp_name']);
    
    // Estrai il testo completo
    $text = $pdf->getText();
    debug_log("Testo estratto, lunghezza: " . strlen($text));
    
    // Pulisci il testo
    $text = preg_replace('/\s+/', ' ', $text);
    $text = trim($text);
    
    // Inizializza array dei dati estratti
    $extractedData = [
        'success' => true,
        'data' => [
            'targa' => '',
            'telaio' => '',
            'marca' => '',
            'modello' => '',
            'nome' => '',
            'cognome' => '',
            'codice_fiscale' => '',
            'proprietario' => '',
            'indirizzo' => '',
            'comune' => '',
            'provincia' => '',
            'data_nascita' => '',
            'luogo_nascita' => ''
        ],
        'raw_text' => substr($text, 0, 500) // Primi 500 caratteri per debug
    ];
    
    // ==========================================
    // ESTRAZIONE DATI - Pattern matching specifici per Certificato Rottamazione
    // ==========================================
    
    // 1. TARGA - Cerca "Targa: XX123YY" nella sezione DATI VEICOLO
    if (preg_match('/Targa[:\s]+([A-Z]{2}[0-9]{3}[A-Z]{2})/i', $text, $matches)) {
        $extractedData['data']['targa'] = strtoupper($matches[1]);
        debug_log("Targa trovata: " . $extractedData['data']['targa']);
    }
    
    // 2. TELAIO - Cerca "Telaio: " seguito da 17 caratteri
    if (preg_match('/Telaio[:\s]+([A-Z0-9]{17})/i', $text, $matches)) {
        $extractedData['data']['telaio'] = strtoupper($matches[1]);
        debug_log("Telaio trovato: " . $extractedData['data']['telaio']);
    }
    
    // 3. MARCA/MODELLO - Cerca "Marca/Modello: MARCA ... MODELLO"
    if (preg_match('/Marca\/Modello[:\s]+([A-Z\s]+?)([A-Z0-9\s]+?)(?:\s+DATI|$)/i', $text, $matches)) {
        $marcaModello = trim($matches[0]);
        // Estrai dopo "Marca/Modello:"
        if (preg_match('/Marca\/Modello[:\s]+(.+?)(?:\s+DATI|$)/i', $marcaModello, $m)) {
            $fullString = trim($m[1]);
            // Primo token = Marca
            $parts = preg_split('/\s+/', $fullString);
            if (count($parts) >= 2) {
                $extractedData['data']['marca'] = ucwords(strtolower($parts[0]));
                // Resto = Modello (prendi le ultime 2-3 parole significative)
                $modelParts = array_slice($parts, -3);
                $extractedData['data']['modello'] = strtoupper(implode(' ', $modelParts));
            }
        }
        debug_log("Marca/Modello estratti: " . $extractedData['data']['marca'] . " " . $extractedData['data']['modello']);
    }
    
    // 4. NOME - Cerca "Nome: NOME" nella sezione DATI INTESTATARIO
    if (preg_match('/(?:DATI INTESTATARIO.*?)?Nome[:\s]+([A-Z]+)/is', $text, $matches)) {
        $extractedData['data']['nome'] = ucwords(strtolower(trim($matches[1])));
        debug_log("Nome trovato: " . $extractedData['data']['nome']);
    }
    
    // 5. COGNOME - Cerca "Cognome: COGNOME"
    if (preg_match('/Cognome[:\s]+([A-Z]+)/i', $text, $matches)) {
        $extractedData['data']['cognome'] = ucwords(strtolower(trim($matches[1])));
        debug_log("Cognome trovato: " . $extractedData['data']['cognome']);
    }
    
    // 6. Proprietario completo
    if ($extractedData['data']['nome'] && $extractedData['data']['cognome']) {
        $extractedData['data']['proprietario'] = $extractedData['data']['nome'] . ' ' . $extractedData['data']['cognome'];
    }
    
    // 7. CODICE FISCALE - Cerca "CF: " seguito da 16 caratteri nella sezione DATI INTESTATARIO
    // Ignora CF che appare prima di "DATI INTESTATARIO"
    if (preg_match('/DATI INTESTATARIO.*?CF[:\s]+([A-Z]{6}[0-9]{2}[A-Z][0-9]{2}[A-Z][0-9]{3}[A-Z])/is', $text, $matches)) {
        $extractedData['data']['codice_fiscale'] = strtoupper($matches[1]);
        debug_log("Codice Fiscale trovato: " . $extractedData['data']['codice_fiscale']);
    }
    
    // 8. INDIRIZZO - Cerca "Indirizzo: VIA/VIALE/PIAZZA ..."
    if (preg_match('/Indirizzo[:\s]+([A-Z][A-Za-z0-9\s,\.]+?)(?:\s+Comune|$)/i', $text, $matches)) {
        $extractedData['data']['indirizzo'] = ucwords(strtolower(trim($matches[1])));
        debug_log("Indirizzo trovato: " . $extractedData['data']['indirizzo']);
    }
    
    // 9. COMUNE - Cerca "Comune: NOME_COMUNE"
    if (preg_match('/Comune[:\s]+([A-Z]+)/i', $text, $matches)) {
        $extractedData['data']['comune'] = ucwords(strtolower(trim($matches[1])));
        debug_log("Comune trovato: " . $extractedData['data']['comune']);
    }
    
    // 10. PROVINCIA - NON ESTRATTA (inserimento manuale utente)
    // La provincia viene lasciata vuota per permettere all'utente di inserirla manualmente
    debug_log("Provincia non estratta - richiede inserimento manuale");
    
    // 11. DATA DI NASCITA - Cerca "Data di nascita: DD/MM/YYYY"
    if (preg_match('/Data di nascita[:\s]+(\d{2}\/\d{2}\/\d{4})/i', $text, $matches)) {
        $extractedData['data']['data_nascita'] = $matches[1];
        debug_log("Data nascita trovata: " . $matches[1]);
    }
    
    // 12. COMUNE DI NASCITA - Cerca "Comune di nascita: NOME"
    if (preg_match('/Comune di nascita[:\s]+([A-Z]+)/i', $text, $matches)) {
        $extractedData['data']['luogo_nascita'] = ucwords(strtolower(trim($matches[1])));
        debug_log("Luogo nascita trovato: " . $extractedData['data']['luogo_nascita']);
    }
    
    // ==========================================
    // SALVA IL FILE PDF
    // ==========================================
    
    $uploadDir = __DIR__ . '/../../uploads/certificati_provvisori/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    $filename = 'cert_' . date('Ymd_His') . '_' . uniqid() . '.pdf';
    $dest = $uploadDir . $filename;
    
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new Exception('Errore nel salvataggio del file');
    }
    
    $extractedData['pdf_filename'] = $filename;
    $extractedData['pdf_path'] = 'uploads/certificati_provvisori/' . $filename;
    debug_log("PDF salvato: " . $filename);
    
    // ==========================================
    // SALVA DATI IN SESSIONE
    // ==========================================
    
    $_SESSION['pdf_data'] = $extractedData['data'];
    $_SESSION['pdf_filename'] = $filename;
    
    debug_log("Dati estratti salvati in sessione");
    
    // Ritorna i dati estratti
    echo json_encode($extractedData);
    
} catch (Exception $e) {
    debug_log("ERRORE: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
