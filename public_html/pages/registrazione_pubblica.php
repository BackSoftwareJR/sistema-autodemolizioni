<?php
// Debug attivo
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ini_set('log_errors', 1);

// Log personalizzato
function debug_log($message) {
    error_log(date('Y-m-d H:i:s') . " - REGISTRAZIONE: " . $message);
}

/**
 * Registrazione pubblica per la richiesta di visura
 */

// Includi i file necessari
require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Inizializza l'applicazione (gestione sessione)
init_app();

debug_log("Inizio script registrazione_pubblica.php");

// Debug sessione
debug_log("Stato sessione - Gestionale Auth: " . (is_logged_in() ? 'SI' : 'NO'));

try {
    debug_log("Config incluso con successo");
    
    debug_log("DB incluso con successo");
    
    // Test connessione database usando la funzione del sistema
    $conn = db_connect();
    if (!$conn) {
        throw new Exception("Errore connessione database: impossibile connettersi");
    }
    debug_log("Connessione database OK");
    
    // Crea cartella uploads
    $uploadDir = __DIR__ . '/../uploads/';
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0755, true)) {
            throw new Exception("Impossibile creare cartella uploads");
        }
        debug_log("Cartella uploads creata");
    } else {
        debug_log("Cartella uploads esiste già");
    }
    
    // Controlla se è una richiesta AJAX
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
        debug_log("Richiesta AJAX ricevuta");
        header('Content-Type: application/json');
        
        $step = $_POST['step'] ?? '';
        $telaio = trim($_POST['telaio'] ?? '');
        $response = ['success' => false, 'message' => ''];
        
        debug_log("Step: $step, Telaio: $telaio");
        
        try {
            // Riconnetti per ogni richiesta AJAX
            $conn = db_connect();
            if (!$conn) {
                throw new Exception("Errore connessione database");
            }
            
            if ($step === 'save') {
                debug_log("Elaborazione step save");
                
                $targa = trim($_POST['targa'] ?? '');
                $tipo_veicolo = trim($_POST['tipo_veicolo'] ?? '');
                
                $data = [
                    'tipo_veicolo' => trim($_POST['tipo_veicolo'] ?? ''),
                    'nazione' => trim($_POST['nazione'] ?? 'Italia'),
                    'telaio' => $telaio,
                    'targa' => $targa,
                    'marca' => trim($_POST['marca'] ?? ''),
                    'modello' => trim($_POST['modello'] ?? ''),
                    'peso' => floatval($_POST['peso'] ?? 0),
                    'nome' => trim($_POST['nome'] ?? ''),
                    'cognome' => trim($_POST['cognome'] ?? ''),
                    'proprietario' => trim($_POST['proprietario'] ?? ''),
                    'codice_fiscale' => trim($_POST['codice_fiscale'] ?? ''),
                    'regione' => trim($_POST['regione'] ?? ''),
                    'indirizzo' => trim($_POST['indirizzo'] ?? ''),
                    'comune' => trim($_POST['comune'] ?? ''),
                    'provincia' => strtoupper(trim($_POST['provincia'] ?? '')),
                    'data_nascita' => trim($_POST['data_nascita'] ?? ''),
                    'luogo_nascita' => trim($_POST['luogo_nascita'] ?? '')
                ];
                
                debug_log("Dati preparati per salvataggio");
                
                $veicolo_id = null;
                
                // Strategia di identificazione:
                // 1. Se abbiamo un ID in sessione, lo usiamo
                // 2. Se abbiamo telaio, cerchiamo per telaio
                // 3. Se abbiamo targa, cerchiamo per targa
                // 4. Altrimenti creiamo nuovo record
                
                if (!empty($_SESSION['temp_veicolo_id'])) {
                    // Verifica che l'ID dalla sessione esista davvero nel database
                    $candidate_id = $_SESSION['temp_veicolo_id'];
                    $stmt = $conn->prepare("SELECT id FROM veicoli WHERE id = ?");
                    $stmt->bind_param("i", $candidate_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $veicolo_id = $row['id'];
                        debug_log("Save: ID sessione $candidate_id verificato e valido");
                    } else {
                        debug_log("Save: ID sessione $candidate_id NON VALIDO - rimuovo dalla sessione");
                        unset($_SESSION['temp_veicolo_id']);
                    }
                }
                
                if (!$veicolo_id && !empty($telaio)) {
                    // Cerca per telaio
                    $stmt = $conn->prepare("SELECT id FROM veicoli WHERE telaio = ?");
                    $stmt->bind_param("s", $telaio);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $veicolo_id = $row['id'];
                        $_SESSION['temp_veicolo_id'] = $veicolo_id; // Aggiorna sessione
                        debug_log("Trovato veicolo per telaio: $veicolo_id");
                    }
                } elseif (!empty($targa)) {
                    // Cerca per targa
                    $stmt = $conn->prepare("SELECT id FROM veicoli WHERE targa = ?");
                    $stmt->bind_param("s", $targa);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $veicolo_id = $row['id'];
                        $_SESSION['temp_veicolo_id'] = $veicolo_id; // Aggiorna sessione
                        debug_log("Trovato veicolo per targa: $veicolo_id");
                    }
                }
                
                if ($veicolo_id) {
                    debug_log("Veicolo esistente - UPDATE con ID: $veicolo_id");
                    
                    // Prepara query UPDATE dinamica in base ai campi disponibili
                    $updateFields = [];
                    $updateValues = [];
                    $updateTypes = '';
                    
                    if (!empty($data['tipo_veicolo'])) {
                        $updateFields[] = 'tipo_veicolo=?';
                        $updateValues[] = $data['tipo_veicolo'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['nazione'])) {
                        $updateFields[] = 'nazione=?';
                        $updateValues[] = $data['nazione'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['targa'])) {
                        $updateFields[] = 'targa=?';
                        $updateValues[] = $data['targa'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['telaio'])) {
                        $updateFields[] = 'telaio=?';
                        $updateValues[] = $data['telaio'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['marca'])) {
                        $updateFields[] = 'marca=?';
                        $updateValues[] = $data['marca'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['modello'])) {
                        $updateFields[] = 'modello=?';
                        $updateValues[] = $data['modello'];
                        $updateTypes .= 's';
                    }
                    if ($data['peso'] > 0) {
                        $updateFields[] = 'peso=?';
                        $updateValues[] = $data['peso'];
                        $updateTypes .= 'd';
                    }
                    if (!empty($data['nome'])) {
                        $updateFields[] = 'nome=?';
                        $updateValues[] = $data['nome'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['cognome'])) {
                        $updateFields[] = 'cognome=?';
                        $updateValues[] = $data['cognome'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['proprietario'])) {
                        $updateFields[] = 'proprietario=?';
                        $updateValues[] = $data['proprietario'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['codice_fiscale'])) {
                        $updateFields[] = 'codice_fiscale=?';
                        $updateValues[] = $data['codice_fiscale'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['regione'])) {
                        $updateFields[] = 'regione=?';
                        $updateValues[] = $data['regione'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['indirizzo'])) {
                        $updateFields[] = 'indirizzo=?';
                        $updateValues[] = $data['indirizzo'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['comune'])) {
                        $updateFields[] = 'comune=?';
                        $updateValues[] = $data['comune'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['provincia'])) {
                        $updateFields[] = 'provincia=?';
                        $updateValues[] = $data['provincia'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['data_nascita'])) {
                        $updateFields[] = 'data_nascita=?';
                        $updateValues[] = $data['data_nascita'];
                        $updateTypes .= 's';
                    }
                    if (!empty($data['luogo_nascita'])) {
                        $updateFields[] = 'luogo_nascita=?';
                        $updateValues[] = $data['luogo_nascita'];
                        $updateTypes .= 's';
                    }
                    
                    // Aggiungi stato 'bozza' per i salvataggi parziali
                    $updateFields[] = 'stato=?';
                    $updateValues[] = 'bozza';
                    $updateTypes .= 's';
                    
                    // Aggiungi flag certificato provvisorio se presente in sessione
                    if (!empty($_SESSION['pdf_filename'])) {
                        $updateFields[] = 'certificato_provvisorio_caricato=?';
                        $updateValues[] = 1;
                        $updateTypes .= 'i';
                    }
                    
                    if (!empty($updateFields)) {
                        $updateValues[] = $veicolo_id;
                        $updateTypes .= 'i';
                        
                        $sql = "UPDATE veicoli SET " . implode(', ', $updateFields) . " WHERE id=?";
                        $stmt = $conn->prepare($sql);
                        if (!$stmt) {
                            throw new Exception("Errore prepare UPDATE: " . $conn->error);
                        }
                        $stmt->bind_param($updateTypes, ...$updateValues);
                        
                        if (!$stmt->execute()) {
                            throw new Exception("Errore execute UPDATE: " . $stmt->error);
                        }
                        debug_log("UPDATE completato");
                    }
                    
                    // Memorizza l'ID in sessione per i prossimi step
                    $_SESSION['temp_veicolo_id'] = $veicolo_id;
                    
                } else {
                    debug_log("Nuovo veicolo - INSERT");
                    
                    $cert_caricato = !empty($_SESSION['pdf_filename']) ? 1 : 0;
                    
                    $stmt = $conn->prepare("INSERT INTO veicoli (tipo_veicolo, nazione, targa, telaio, marca, modello, peso, nome, cognome, proprietario, codice_fiscale, regione, indirizzo, comune, provincia, data_nascita, luogo_nascita, stato, certificato_provvisorio_caricato, data_consegna) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'bozza', ?, CURDATE())");
                    if (!$stmt) {
                        throw new Exception("Errore prepare INSERT: " . $conn->error);
                    }
                    $stmt->bind_param("ssssssdssssssssssi", $data['tipo_veicolo'],$data['nazione'],$data['targa'],$data['telaio'],$data['marca'],$data['modello'],$data['peso'],$data['nome'],$data['cognome'],$data['proprietario'],$data['codice_fiscale'],$data['regione'],$data['indirizzo'],$data['comune'],$data['provincia'],$data['data_nascita'],$data['luogo_nascita'],$cert_caricato);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Errore execute INSERT: " . $stmt->error);
                    }
                    
                    // Ottieni l'ID del nuovo record e memorizzalo in sessione
                    $new_veicolo_id = $conn->insert_id;
                    $_SESSION['temp_veicolo_id'] = $new_veicolo_id;
                    debug_log("INSERT completato con ID: $new_veicolo_id");
                }
                
                debug_log("Salvataggio completato con successo");
                $response['success'] = true;
                mysqli_close($conn);
            }
            
            elseif ($step === 'upload') {
                debug_log("Elaborazione step upload");
                
                $field = $_POST['field'] ?? '';
                debug_log("Field: $field");
                
                if (!isset($_FILES['file'])) {
                    throw new Exception('Nessun file ricevuto');
                }
                
                if (!$field) {
                    throw new Exception('Campo field mancante');
                }
                
                // Non validiamo più il telaio qui - la logica di identificazione veicolo 
                // gestisce sia telaio che targa più avanti
                
                $file = $_FILES['file'];
                debug_log("File ricevuto: " . $file['name'] . ", Size: " . $file['size'] . ", Error: " . $file['error']);
                
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    throw new Exception('Errore upload file: ' . $file['error']);
                }
                
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                debug_log("Estensione file: $ext");
                
                if (!in_array($ext, ['pdf','jpg','jpeg','png'])) {
                    throw new Exception('Formato non supportato: ' . $ext);
                }
                
                if ($file['size'] > 5*1024*1024) {
                    throw new Exception('File troppo grande: ' . $file['size'] . ' bytes');
                }
                
                $filename = date('Ymd_His') . '_' . uniqid() . '.' . $ext;
                $dest = $uploadDir . $filename;
                debug_log("Destinazione file: $dest");
                
                if (!move_uploaded_file($file['tmp_name'], $dest)) {
                    throw new Exception('Errore move_uploaded_file da ' . $file['tmp_name'] . ' a ' . $dest);
                }
                
                debug_log("File salvato con successo");
                
                // Trova veicolo usando la stessa strategia del salvataggio
                $veicolo_id = null;
                $targa = trim($_POST['targa'] ?? '');
                
                if (!empty($_SESSION['temp_veicolo_id'])) {
                    // Verifica che l'ID dalla sessione esista davvero nel database
                    $candidate_id = $_SESSION['temp_veicolo_id'];
                    $stmt = $conn->prepare("SELECT id FROM veicoli WHERE id = ?");
                    $stmt->bind_param("i", $candidate_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $veicolo_id = $row['id'];
                        debug_log("Upload: ID sessione $candidate_id verificato e valido");
                    } else {
                        debug_log("Upload: ID sessione $candidate_id NON VALIDO - rimuovo dalla sessione");
                        unset($_SESSION['temp_veicolo_id']);
                    }
                }
                
                if (!$veicolo_id && !empty($telaio)) {
                    // Cerca per telaio
                    $stmt = $conn->prepare("SELECT id FROM veicoli WHERE telaio = ?");
                    $stmt->bind_param("s", $telaio);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $veicolo_id = $row['id'];
                        $_SESSION['temp_veicolo_id'] = $veicolo_id; // Aggiorna sessione
                        debug_log("Upload: trovato veicolo per telaio: $veicolo_id");
                    }
                } 
                
                if (!$veicolo_id && !empty($targa)) {
                    // Cerca per targa
                    $stmt = $conn->prepare("SELECT id FROM veicoli WHERE targa = ?");
                    $stmt->bind_param("s", $targa);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $veicolo_id = $row['id'];
                        $_SESSION['temp_veicolo_id'] = $veicolo_id; // Aggiorna sessione
                        debug_log("Upload: trovato veicolo per targa: $veicolo_id");
                    }
                }
                
                if (!$veicolo_id) {
                    // Se non troviamo nessun veicolo, creiamo un record minimale
                    debug_log("Upload: nessun veicolo trovato - creo record minimale");
                    $stmt = $conn->prepare("INSERT INTO veicoli (tipo_veicolo, nazione, targa, telaio, stato, data_consegna) VALUES (?, ?, ?, ?, 'bozza', CURDATE())");
                    if (!$stmt) {
                        throw new Exception("Errore prepare INSERT minimo: " . $conn->error);
                    }
                    
                    $tipo_default = 'Autovettura';
                    $nazione_default = 'Italia';
                    $stmt->bind_param("ssss", $tipo_default, $nazione_default, $targa, $telaio);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Errore execute INSERT minimo: " . $stmt->error);
                    }
                    
                    $veicolo_id = $conn->insert_id;
                    $_SESSION['temp_veicolo_id'] = $veicolo_id;
                    debug_log("Upload: creato record minimale con ID: $veicolo_id");
                }
                
                // Doppia verifica finale che il veicolo esista
                $stmt = $conn->prepare("SELECT id FROM veicoli WHERE id = ?");
                $stmt->bind_param("i", $veicolo_id);
                $stmt->execute();
                $result = $stmt->get_result();
                if (!$result->fetch_assoc()) {
                    debug_log("Upload: ERRORE CRITICO - veicolo_id $veicolo_id non esiste nella tabella dopo verifica!");
                    unset($_SESSION['temp_veicolo_id']);
                    throw new Exception("Errore interno: impossibile creare o trovare il veicolo nel database.");
                }
                
                debug_log("Upload: Veicolo ID: $veicolo_id");
                
                // Rimuovi documento precedente
                $stmt = $conn->prepare("DELETE FROM documenti WHERE veicolo_id = ? AND tipo_documento = ?");
                if (!$stmt) {
                    throw new Exception("Errore prepare DELETE: " . $conn->error);
                }
                $stmt->bind_param("is", $veicolo_id, $field);
                $stmt->execute(); // Non bloccare se fallisce
                
                // Inserisci nuovo documento
                $stmt = $conn->prepare("INSERT INTO documenti (veicolo_id, tipo_documento, file_path) VALUES (?, ?, ?)");
                if (!$stmt) {
                    throw new Exception("Errore prepare INSERT documenti: " . $conn->error);
                }
                $stmt->bind_param("iss", $veicolo_id, $field, $filename);
                if (!$stmt->execute()) {
                    throw new Exception("Errore execute INSERT documenti: " . $stmt->error);
                }
                
                debug_log("Documento salvato nel database");
                $response['success'] = true;
                $response['filename'] = $filename;
                mysqli_close($conn);
            }
            
            elseif ($step === 'get') {
                debug_log("Elaborazione step get");
                
                $veicolo_id = null;
                $targa = trim($_POST['targa'] ?? '');
                
                if (!empty($_SESSION['temp_veicolo_id'])) {
                    // Verifica che l'ID dalla sessione esista davvero nel database
                    $candidate_id = $_SESSION['temp_veicolo_id'];
                    $stmt = $conn->prepare("SELECT id FROM veicoli WHERE id = ?");
                    $stmt->bind_param("i", $candidate_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $veicolo_id = $row['id'];
                        debug_log("Get: ID sessione $candidate_id verificato e valido");
                    } else {
                        debug_log("Get: ID sessione $candidate_id NON VALIDO - rimuovo dalla sessione");
                        unset($_SESSION['temp_veicolo_id']);
                    }
                }
                
                if (!$veicolo_id && !empty($telaio)) {
                    $stmt = $conn->prepare("SELECT id FROM veicoli WHERE telaio = ?");
                    $stmt->bind_param("s", $telaio);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $veicolo_id = $row['id'];
                        $_SESSION['temp_veicolo_id'] = $veicolo_id; // Aggiorna sessione
                        debug_log("Get: trovato veicolo per telaio: $veicolo_id");
                    }
                } 
                
                if (!$veicolo_id && !empty($targa)) {
                    $stmt = $conn->prepare("SELECT id FROM veicoli WHERE targa = ?");
                    $stmt->bind_param("s", $targa);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $veicolo_id = $row['id'];
                        $_SESSION['temp_veicolo_id'] = $veicolo_id; // Aggiorna sessione
                        debug_log("Get: trovato veicolo per targa: $veicolo_id");
                    }
                }
                
                if ($veicolo_id) {
                    $stmt = $conn->prepare("SELECT * FROM veicoli WHERE id = ?");
                    $stmt->bind_param("i", $veicolo_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $response['success'] = true;
                        $response['data'] = $row;
                        debug_log("Dati recuperati con successo per ID: $veicolo_id");
                    }
                } else {
                    debug_log("Nessun veicolo trovato");
                }
                mysqli_close($conn);
            }
            
            elseif ($step === 'visura') {
                debug_log("Elaborazione step visura");
                
                $veicolo_id = null;
                $targa = trim($_POST['targa'] ?? '');
                
                if (!empty($_SESSION['temp_veicolo_id'])) {
                    // Verifica che l'ID dalla sessione esista davvero nel database
                    $candidate_id = $_SESSION['temp_veicolo_id'];
                    $stmt = $conn->prepare("SELECT id FROM veicoli WHERE id = ?");
                    $stmt->bind_param("i", $candidate_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $veicolo_id = $row['id'];
                        debug_log("Visura: ID sessione $candidate_id verificato e valido");
                    } else {
                        debug_log("Visura: ID sessione $candidate_id NON VALIDO - rimuovo dalla sessione");
                        unset($_SESSION['temp_veicolo_id']);
                    }
                }
                
                if (!$veicolo_id && !empty($telaio)) {
                    $stmt = $conn->prepare("SELECT id FROM veicoli WHERE telaio = ?");
                    $stmt->bind_param("s", $telaio);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $veicolo_id = $row['id'];
                        $_SESSION['temp_veicolo_id'] = $veicolo_id; // Aggiorna sessione
                        debug_log("Visura: trovato veicolo per telaio: $veicolo_id");
                    }
                } 
                
                if (!$veicolo_id && !empty($targa)) {
                    $stmt = $conn->prepare("SELECT id FROM veicoli WHERE targa = ?");
                    $stmt->bind_param("s", $targa);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $veicolo_id = $row['id'];
                        $_SESSION['temp_veicolo_id'] = $veicolo_id; // Aggiorna sessione
                        debug_log("Visura: trovato veicolo per targa: $veicolo_id");
                    }
                }
                
                if (!$veicolo_id) {
                    throw new Exception('Veicolo non trovato per completamento visura');
                }
                
                $stmt = $conn->prepare("UPDATE veicoli SET stato='attesa' WHERE id = ?");
                if (!$stmt) {
                    throw new Exception("Errore prepare VISURA: " . $conn->error);
                }
                $stmt->bind_param("i", $veicolo_id);
                if (!$stmt->execute()) {
                    throw new Exception("Errore execute VISURA: " . $stmt->error);
                }
                
                // Pulisci la sessione ora che il processo è completato
                unset($_SESSION['temp_veicolo_id']);
                
                $response['success'] = true;
                debug_log("Visura completata per ID: $veicolo_id");
                mysqli_close($conn);
            }
            
            else {
                throw new Exception('Step non riconosciuto: ' . $step);
            }
            
        } catch (Exception $e) {
            debug_log("ERRORE: " . $e->getMessage());
            $response['message'] = $e->getMessage();
            if (isset($conn) && $conn) {
                mysqli_close($conn);
            }
        }
        
        debug_log("Risposta: " . json_encode($response));
        echo json_encode($response);
        exit;
    }
    
    // Chiudi connessione se non è AJAX
    if (isset($conn) && $conn) {
        mysqli_close($conn);
    }
    
} catch (Exception $e) {
    debug_log("ERRORE FATALE: " . $e->getMessage());
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Errore interno del server: ' . $e->getMessage()]);
        exit;
    }
}

debug_log("Rendering HTML");
?><!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrazione Veicolo</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        .step { display: none; }
        .step.active { display: block; }
        .upload-box {
            border: 2px dashed #ccc;
            padding: 20px;
            text-align: center;
            border-radius: 8px;
            margin: 10px 0;
            transition: all 0.3s ease;
        }
        .file-uploaded { 
            border-color: #28a745; 
            background-color: #d4edda; 
        }
        .document-preview {
            max-width: 100%;
            max-height: 400px;
            border: 1px solid #ddd;
            border-radius: 8px;
            cursor: zoom-in;
            transition: transform 0.3s ease;
        }
        .document-preview:hover {
            opacity: 0.8;
        }
        .zoom-modal .modal-body {
            padding: 0;
            overflow: hidden;
            position: relative;
        }
        .zoom-modal img {
            max-width: 100%;
            height: auto;
            cursor: zoom-in;
            transition: transform 0.3s ease;
            transform-origin: 0 0;
        }
        .zoom-modal img.zoomed {
            cursor: move;
            transform: scale(2);
        }
        .regione-suggestion {
            padding: 8px 12px;
            cursor: pointer;
            border-bottom: 1px solid #eee;
        }
        .regione-suggestion:hover {
            background-color: #f8f9fa;
        }
        .regione-suggestion:last-child {
            border-bottom: none;
        }
        #regioneDropdown.show {
            display: block;
        }
        .upload-box i {
            display: block;
        }
        .upload-box.drag-over {
            border-color: #198754;
            background-color: #d1e7dd;
        }
        .progress {
            height: 8px;
            border-radius: 4px;
            background-color: #e9ecef;
            overflow: hidden;
        }
        .progress-bar {
            background-color: #28a745;
            transition: width .6s ease;
        }
    </style>
</head>
<body>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-10">
            <div class="card shadow">
                <div class="card-body p-4">
                    <!-- Alert Container -->
                    <div id="alertContainer"></div>
                    
                    <!-- Progress Bar -->
                    <div class="progress mb-4" style="height: 6px;">
                        <div class="progress-bar bg-success" id="progressBar" style="width: 11.11%"></div>
                    </div>
                    
                    <!-- Step 1: Tipo Veicolo e Nazione -->
                    <div class="step active" id="step1">
                        <h6 class="text-muted mb-4">Informazioni Preliminari</h6>
                        <form id="form1">
                            <div class="row">
                                <div class="col-md-6 mb-4">
                                    <label class="form-label">Tipo di Veicolo *</label>
                                    <select class="form-select" name="tipo_veicolo" id="tipo_veicolo" required>
                                        <option value="">Seleziona il tipo di veicolo...</option>
                                        <option value="Autovettura">Autovettura</option>
                                        <option value="Motoveicolo">Motoveicolo/Scooter</option>
                                        <option value="Ciclomotore">Ciclomotore</option>
                                        <option value="Autocaravan">Autocaravan</option>
                                        <option value="Autocarro">Autocarro/Furgone</option>
                                        <option value="Autobus">Autobus</option>
                                        <option value="Rimorchio">Rimorchio</option>
                                        <option value="Trattore">Trattore stradale</option>
                                        <option value="Macchina operatrice">Macchina operatrice</option>
                                        <option value="Altro">Altro</option>
                                    </select>
                                    <div class="form-text">Seleziona la categoria del veicolo da demolire</div>
                                </div>
                                <div class="col-md-6 mb-4">
                                    <label class="form-label">Nazione di Immatricolazione *</label>
                                    <select class="form-select" name="nazione" id="nazione" required>
                                        <option value="Italia" selected>Italia</option>
                                        <option value="Germania">Germania</option>
                                        <option value="Francia">Francia</option>
                                        <option value="Spagna">Spagna</option>
                                        <option value="Svizzera">Svizzera</option>
                                        <option value="Austria">Austria</option>
                                        <option value="Slovenia">Slovenia</option>
                                        <option value="Croazia">Croazia</option>
                                        <option value="Altro UE">Altro UE</option>
                                        <option value="Extra UE">Extra UE</option>
                                    </select>
                                    <div class="form-text">Paese in cui è immatricolato il veicolo</div>
                                </div>
                            </div>
                            <div class="text-center">
                                <button type="button" class="btn btn-success btn-lg nextBtn">Avanti</button>
                            </div>
                        </form>
                    </div>
                    
                    <!-- Step 2: Upload Certificato Rottamazione -->
                    <div class="step" id="step2">
                        <h5>Certificato di Rottamazione Provvisorio</h5>
                        <form id="form2">
                            <!-- Campo targa nascosto - verrà popolato dal PDF -->
                            <input type="hidden" name="targa" id="targa">
                            
                            <!-- Sezione Upload PDF Certificato -->
                            <div class="card bg-light mb-4">
                                <div class="card-header bg-success text-white">
                                    <h6 class="mb-0"><i class="fas fa-file-pdf me-2"></i>Carica il Certificato di Rottamazione Provvisorio</h6>
                                </div>
                                <div class="card-body">
                                    <p class="mb-3">Carica il Certificato di Rottamazione Provvisorio ricevuto dal Portale dei Trasporti. Il sistema estrarrà automaticamente tutti i dati del veicolo e del proprietario.</p>
                                    
                                    <div class="upload-box" id="uploadCertificato">
                                        <i class="fas fa-cloud-upload-alt fa-3x text-success mb-3"></i>
                                        <p><strong>Carica il PDF del Certificato</strong></p>
                                        <p class="small text-muted">Formati: PDF - Max 10MB</p>
                                        <input type="file" class="form-control" id="certificatoFile" accept=".pdf">
                                        <div class="result mt-3" id="resultCertificato"></div>
                                    </div>
                                    
                                    <!-- Preview dati estratti -->
                                    <div id="previewDatiEstratti" class="mt-4" style="display:none;">
                                        <div class="alert alert-info">
                                            <h6><i class="fas fa-info-circle me-2"></i>Dati estratti dal certificato</h6>
                                            <p class="small mb-2">Controlla attentamente che i dati siano corretti. Potrai modificarli nei prossimi step.</p>
                                        </div>
                                        <div class="row g-2" id="datiEstrattiContainer">
                                            <!-- I dati estratti appariranno qui -->
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="text-center">
                                <button type="button" class="btn btn-secondary me-2 prevBtn">Indietro</button>
                                <button type="button" class="btn btn-success btn-lg nextBtn" id="nextStep2" disabled>Avanti</button>
                                <p class="small text-muted mt-2">
                                    <i class="fas fa-info-circle"></i> Carica il certificato per procedere
                                </p>
                            </div>
                        </form>
                    </div>
                    
                    <!-- Step 3: Documento Identità -->
                    <div class="step" id="step3">
                        <h5>Documento d'Identità</h5>
                        <div class="upload-box" id="upload1">
                            <i class="fas fa-id-card fa-3x text-success mb-3"></i>
                            <p>Carica il tuo documento d'identità</p>
                            <p class="small text-muted">Formati accettati: PDF, JPG, PNG - max 5MB</p>
                            <input type="file" class="form-control" id="file1" accept=".pdf,.jpg,.jpeg,.png" data-field="documento_identita">
                            <div class="result mt-2" id="result1"></div>
                        </div>
                        <div class="text-center">
                            <button type="button" class="btn btn-secondary me-2 prevBtn">Indietro</button>
                            <button type="button" class="btn btn-success nextBtn" id="next3" disabled>Avanti</button>
                        </div>
                    </div>
                    
                    <!-- Step 4: Carta Circolazione -->
                    <div class="step" id="step4">
                        <h5>Carta di Circolazione</h5>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="upload-box d-flex flex-column justify-content-between" id="upload2" style="min-height: 250px;">
                                    <div>
                                        <i class="fas fa-file-alt fa-3x text-success mb-3"></i>
                                        <p class="mb-2">Carica la carta di circolazione</p>
                                        <p class="small text-muted">Formati accettati: PDF, JPG, PNG - max 5MB</p>
                                    </div>
                                    <div>
                                        <input type="file" class="form-control" id="file2" accept=".pdf,.jpg,.jpeg,.png" data-field="carta_circolazione">
                                        <div class="result mt-2" id="result2"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="upload-box d-flex flex-column justify-content-between" id="upload3" style="min-height: 250px;">
                                    <div>
                                        <div class="bg-warning text-dark rounded p-2 mb-3">
                                            <h6 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Hai smarrito la carta di circolazione?</h6>
                                        </div>
                                        <p class="small text-muted mb-2">Se non possiedi la carta di circolazione, carica qui la denuncia di smarrimento</p>
                                    </div>
                                    <div>
                                        <input type="file" class="form-control" id="fileDenuncia" accept=".pdf,.jpg,.jpeg,.png" data-field="denuncia_smarrimento">
                                        <div class="result mt-2" id="resultDenuncia"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="text-center mt-3">
                            <button type="button" class="btn btn-secondary me-2 prevBtn">Indietro</button>
                            <button type="button" class="btn btn-success nextBtn" id="next4" disabled>Avanti</button>
                        </div>
                    </div>
                    
                    <!-- Step 5: Documenti Opzionali -->
                    <div class="step" id="step5">
                        <h5>Documenti Aggiuntivi</h5>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="card">
                                    <div class="card-header">
                                        <h6 class="mb-0"><i class="fas fa-certificate me-2"></i>Certificato di Proprietà</h6>
                                    </div>
                                    <div class="card-body">
                                        <p class="small text-muted">Se presente, carica il certificato di proprietà</p>
                                        <input type="file" class="form-control" id="file3" accept=".pdf,.jpg,.jpeg,.png" data-field="certificato_proprieta">
                                        <div class="result mt-2" id="result3"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="card">
                                    <div class="card-header">
                                        <h6 class="mb-0"><i class="fas fa-user-check me-2"></i>Delega</h6>
                                    </div>
                                    <div class="card-body">
                                        <p class="small text-muted">Se non sei il proprietario del veicolo, carica la delega</p>
                                        <input type="file" class="form-control" id="file4" accept=".pdf,.jpg,.jpeg,.png" data-field="delega">
                                        <div class="result mt-2" id="result4"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="text-center">
                            <button type="button" class="btn btn-secondary me-2 prevBtn">Indietro</button>
                            <button type="button" class="btn btn-success nextBtn">Avanti</button>
                        </div>
                    </div>
                    
                    <!-- Step 6: Dati Veicolo -->
                    <div class="step" id="step6">
                        <h5>Dati del Veicolo</h5>
                        
                        <!-- Messaggio informativo se dati estratti da PDF -->
                        <div class="alert alert-info d-none" id="pdfInfoStep6">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Dati precompilati dal Certificato di Rottamazione</strong><br>
                            <small>I campi evidenziati in verde sono stati compilati automaticamente dal PDF. <strong>Puoi modificarli liberamente</strong> - verificali attentamente prima di proseguire.</small>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <form id="form6">
                                    <div class="mb-3">
                                        <label class="form-label">
                                            Numero di Telaio *
                                            <span class="badge bg-success ms-2 d-none" id="badge-telaio">
                                                <i class="fas fa-file-pdf me-1"></i>Da PDF
                                            </span>
                                        </label>
                                        <input type="text" class="form-control" name="telaio" id="telaio" placeholder="Inserisci numero di telaio" required>
                                        <small class="form-text text-muted">17 caratteri alfanumerici</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">
                                            Targa *
                                            <span class="badge bg-success ms-2 d-none" id="badge-targa">
                                                <i class="fas fa-file-pdf me-1"></i>Da PDF
                                            </span>
                                        </label>
                                        <input type="text" class="form-control" name="targa_confirm" id="targa_confirm" placeholder="Targa del veicolo" required>
                                        <small class="form-text text-muted">Verifica e modifica se necessario</small>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">
                                                Marca *
                                                <span class="badge bg-success ms-2 d-none" id="badge-marca">
                                                    <i class="fas fa-file-pdf me-1"></i>Da PDF
                                                </span>
                                            </label>
                                            <input type="text" class="form-control" name="marca" id="marca" placeholder="Es. FIAT" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">
                                                Modello *
                                                <span class="badge bg-success ms-2 d-none" id="badge-modello">
                                                    <i class="fas fa-file-pdf me-1"></i>Da PDF
                                                </span>
                                            </label>
                                            <input type="text" class="form-control" name="modello" id="modello" placeholder="Es. PANDA" required>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Peso del Veicolo (kg) *</label>
                                        <input type="number" class="form-control" name="peso" id="peso" step="0.01" min="0" placeholder="Es. 1250" required>
                                        <small class="form-text text-muted">Peso a vuoto del veicolo</small>
                                    </div>
                                </form>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Carta di Circolazione</label>
                                    <div class="card">
                                        <div class="card-body" id="documentViewer">
                                            <p class="text-muted text-center mb-0">
                                                <i class="fas fa-file-pdf text-success fa-2x mb-2"></i><br>
                                                Carica prima la carta di circolazione per visualizzarla qui
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="text-center">
                            <button type="button" class="btn btn-secondary me-2 prevBtn">Indietro</button>
                            <button type="button" class="btn btn-success nextBtn">Avanti</button>
                        </div>
                    </div>
                    
                    <!-- Step 7: Dati Intestatario -->
                    <div class="step" id="step7">
                        <h5>Dati Intestatario</h5>
                        
                        <!-- Messaggio informativo se dati estratti da PDF -->
                        <div class="alert alert-info d-none" id="pdfInfoStep7">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Dati precompilati dal Certificato di Rottamazione</strong><br>
                            <small>I campi evidenziati in verde sono stati compilati automaticamente dal PDF. <strong>Puoi modificarli liberamente</strong> - verificali attentamente prima di proseguire.</small>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <form id="form7">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">
                                                Nome *
                                                <span class="badge bg-success ms-2 d-none" id="badge-nome">
                                                    <i class="fas fa-file-pdf me-1"></i>Da PDF
                                                </span>
                                            </label>
                                            <input type="text" class="form-control" name="nome" id="nome" placeholder="Nome" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">
                                                Cognome *
                                                <span class="badge bg-success ms-2 d-none" id="badge-cognome">
                                                    <i class="fas fa-file-pdf me-1"></i>Da PDF
                                                </span>
                                            </label>
                                            <input type="text" class="form-control" name="cognome" id="cognome" placeholder="Cognome" required>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">
                                            Codice Fiscale o P.IVA *
                                            <span class="badge bg-success ms-2 d-none" id="badge-codice_fiscale">
                                                <i class="fas fa-file-pdf me-1"></i>Da PDF
                                            </span>
                                        </label>
                                        <input type="text" class="form-control" name="codice_fiscale" id="codice_fiscale" placeholder="RSSMRA80A01H501X" maxlength="16" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">
                                            Nome e Cognome Proprietario *
                                            <span class="badge bg-success ms-2 d-none" id="badge-proprietario">
                                                <i class="fas fa-file-pdf me-1"></i>Da PDF
                                            </span>
                                        </label>
                                        <input type="text" class="form-control" name="proprietario" id="proprietario" placeholder="Nome e Cognome completo" required>
                                        <div class="form-text">Se diverso dai dati sopra, assicurati di aver caricato la delega</div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Provincia *</label>
                                        <input type="text" class="form-control" name="provincia" id="provincia" placeholder="Es. TO" maxlength="2" style="text-transform: uppercase;" required>
                                        <div class="form-text">Inserisci la sigla della provincia (es. TO per Torino, MI per Milano)</div>
                                    </div>
                                </form>
                            </div>
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header">
                                        <h6 class="mb-0"><i class="fas fa-search me-2"></i>Documenti di Riferimento</h6>
                                    </div>
                                    <div class="card-body" id="documentViewer2">
                                        <p class="text-muted text-center">I documenti caricati appariranno qui per facilitare la compilazione</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="text-center">
                            <button type="button" class="btn btn-secondary me-2 prevBtn">Indietro</button>
                            <button type="button" class="btn btn-success nextBtn" id="next7">Avanti</button>
                        </div>
                    </div>
                    
                    <!-- Step 8: Regione con Ricerca -->
                    <div class="step" id="step8">
                        <h5>Regione di Provenienza</h5>
                        <div class="mb-3">
                            <label class="form-label">Cerca e seleziona la regione *</label>
                            <input type="text" class="form-control form-control-lg" id="regioneSearch" placeholder="Inizia a digitare il nome della regione..." autocomplete="off">
                            <input type="hidden" name="regione" id="regione">
                            <div id="regioneDropdown" class="dropdown-menu w-100" style="max-height: 200px; overflow-y: auto;"></div>
                            <div class="form-text">Seleziona la regione di provenienza del veicolo</div>
                        </div>
                        <div class="text-center">
                            <button type="button" class="btn btn-secondary me-2 prevBtn">Indietro</button>
                            <button type="button" class="btn btn-success" id="submitBtn" disabled>Completa Registrazione</button>
                        </div>
                    </div>
                    
                    <!-- Step 9: Success -->
                    <div class="step" id="step9">
                        <div class="text-center">
                            <i class="fas fa-check-circle fa-4x text-success mb-3"></i>
                            <h4 class="text-success">Veicolo Registrato con Successo!</h4>
                            <p class="lead">Il tuo veicolo è stato registrato correttamente nel nostro sistema.</p>
                            <p>Verrai contattato a breve per le prossime fasi della demolizione.</p>
                            <a href="registrazione_pubblica.php" class="btn btn-success btn-lg me-2">Registra Altro Veicolo</a>
                            <?php
                            // Debug completo della sessione
                            debug_log("Stato sessione - " . print_r($_SESSION, true));
                            
                            if (is_logged_in()): ?>
                                <a href="<?php echo BASE_URL; ?>/pages/dashboard.php" class="btn btn-secondary btn-lg">Torna alla Dashboard</a>
                            <?php else: ?>
                                <a href="<?php echo BASE_URL; ?>/" class="btn btn-secondary btn-lg">Torna al Login</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<script>
let currentStep = 1;
const totalSteps = 9;
let uploadedFiles = {};
let regioni = [
    'Abruzzo', 'Basilicata', 'Calabria', 'Campania', 'Emilia-Romagna',
    'Friuli-Venezia Giulia', 'Lazio', 'Liguria', 'Lombardia', 'Marche',
    'Molise', 'Piemonte', 'Puglia', 'Sardegna', 'Sicilia', 'Toscana',
    'Trentino-Alto Adige', 'Umbria', "Valle d'Aosta", 'Veneto'
];

function showStep(step) {
    $('.step').removeClass('active');
    $('#step' + step).addClass('active');
    $('#progressBar').css('width', (step / totalSteps) * 100 + '%');
    currentStep = step;
    
    // Populate targa field in step 6 (now moved to step 6)
    if (step === 6) {
        // Solo se targa_confirm è vuoto, pre-compila da targa
        if (!$('#targa_confirm').val()) {
            $('#targa_confirm').val($('#targa').val().toUpperCase());
        }
        updateDocumentViewer();
    }
    
    // Populate document viewer in step 7 (now moved to step 7)
    if (step === 7) {
        updateDocumentViewer2();
    }
}

// Funzione per sincronizzare i campi modificati dall'utente con i campi hidden/originali
function sincronizzaCampiModificati() {
    // Sincronizza targa (da targa_confirm -> targa hidden)
    if ($('#targa_confirm').val()) {
        $('#targa').val($('#targa_confirm').val().toUpperCase());
    }
}

function showAlert(msg, type = 'danger') {
    $('#alertContainer').html(`<div class="alert alert-${type} alert-dismissible fade show"><i class="fas fa-${type === 'success' ? 'check' : 'exclamation-triangle'}"></i> ${msg}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`);
    setTimeout(() => $('#alertContainer').html(''), 6000);
}

function saveData() {
    const data = {
        ajax: 1,
        step: 'save',
        tipo_veicolo: $('#tipo_veicolo').val(),
        nazione: $('#nazione').val(),
        telaio: $('#telaio').val(),
        targa: $('#targa').val(),
        marca: $('#marca').val(),
        modello: $('#modello').val(),
        peso: $('#peso').val(),
        nome: $('#nome').val(),
        cognome: $('#cognome').val(),
        proprietario: $('#proprietario').val(),
        codice_fiscale: $('#codice_fiscale').val(),
        regione: $('#regione').val(),
        indirizzo: $('#indirizzo').val(),
        comune: $('#comune').val(),
        provincia: $('#provincia').val(),
        data_nascita: $('#data_nascita').val(),
        luogo_nascita: $('#luogo_nascita').val()
    };
    
    $.post('', data, function(resp) {
        if (!resp.success && resp.message) {
            showAlert('Errore salvataggio: ' + resp.message);
        }
    }, 'json').fail(function(xhr) {
        console.error('Errore AJAX save:', xhr.responseText);
        showAlert('Errore di connessione durante il salvataggio');
    });
}

function checkDelega() {
    const nome = $('#nome').val().trim();
    const cognome = $('#cognome').val().trim();
    const proprietario = $('#proprietario').val().trim();
    
    const richiedente = (nome + ' ' + cognome).toLowerCase();
    const proprietarioNorm = proprietario.toLowerCase();
    
    // Se richiedente e proprietario sono diversi, verifica delega
    if (richiedente !== proprietarioNorm && !uploadedFiles['delega']) {
        showAlert('È obbligatorio caricare la delega quando il richiedente non è il proprietario del veicolo', 'warning');
        return false;
    }
    return true;
}

function updateDocumentViewer() {
    const viewer = $('#documentViewer');
    if (uploadedFiles['carta_circolazione']) {
        const filename = uploadedFiles['carta_circolazione'];
        const ext = filename.split('.').pop().toLowerCase();
        
        if (['jpg', 'jpeg', 'png'].includes(ext)) {
            viewer.html(`
                <img src="../uploads/${filename}" class="document-preview" onclick="openZoom('../uploads/${filename}')" alt="Carta Circolazione">
                <p class="small text-muted mt-2">Clicca per ingrandire</p>
            `);
        } else {
            viewer.html(`
                <div class="text-center p-3">
                    <i class="fas fa-file-pdf fa-3x text-danger mb-2"></i>
                    <p><strong>Carta di Circolazione (PDF)</strong></p>
                    <a href="../uploads/${filename}" target="_blank" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-eye"></i> Visualizza PDF
                    </a>
                </div>
            `);
        }
    } else {
        viewer.html('<p class="text-muted text-center">Carica prima la carta di circolazione per visualizzarla qui</p>');
    }
}

function updateDocumentViewer2() {
    const viewer = $('#documentViewer2');
    let content = '';
    
    const docs = [
        {key: 'documento_identita', label: 'Documento Identità', icon: 'fa-id-card'},
        {key: 'carta_circolazione', label: 'Carta Circolazione', icon: 'fa-file-alt'},
        {key: 'delega', label: 'Delega', icon: 'fa-user-check'}
    ];
    
    let hasDocuments = false;
    docs.forEach(doc => {
        if (uploadedFiles[doc.key]) {
            hasDocuments = true;
            const filename = uploadedFiles[doc.key];
            const ext = filename.split('.').pop().toLowerCase();
            
            content += `<div class="mb-2 p-2 border rounded">
                <h6 class="mb-1"><i class="fas ${doc.icon} me-1"></i>${doc.label}</h6>`;
            
            if (['jpg', 'jpeg', 'png'].includes(ext)) {
                content += `<img src="../uploads/${filename}" class="img-thumbnail" style="max-height: 100px; cursor: zoom-in;" onclick="openZoom('../uploads/${filename}')">`;
            } else {
                content += `<a href="../uploads/${filename}" target="_blank" class="btn btn-outline-primary btn-sm"><i class="fas fa-eye"></i> PDF</a>`;
            }
            content += '</div>';
        }
    });
    
    if (!hasDocuments) {
        content = '<p class="text-muted text-center">I documenti caricati appariranno qui per facilitare la compilazione</p>';
    }
    
    viewer.html(content);
}

function openZoom(imageSrc) {
    const modal = $(`
        <div class="modal fade zoom-modal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Visualizzazione Documento</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body text-center">
                        <img src="${imageSrc}" class="img-fluid">
                    </div>
                </div>
            </div>
        </div>
    `);

    $('body').append(modal);
    const bsModal = new bootstrap.Modal(modal[0]);
    bsModal.show();

    const img = modal.find('img');
    let isDragging = false;
    let startX, startY, initialX, initialY;
    let lastZoomPoint = { x: 0, y: 0 };
    
    function handleZoom(e) {
        const $this = $(this);
        if (!$this.hasClass('zoomed')) {
            // Zoom in al punto cliccato
            const rect = this.getBoundingClientRect();
            lastZoomPoint.x = e.clientX - rect.left;
            lastZoomPoint.y = e.clientY - rect.top;
            $this.css({
                'transform-origin': `${lastZoomPoint.x}px ${lastZoomPoint.y}px`,
                'transform': 'scale(2)',
                'cursor': 'move'
            });
            $this.addClass('zoomed');
        } else {
            // Zoom out
            $this.css({
                'transform': 'scale(1)',
                'transform-origin': 'center center',
                'cursor': 'zoom-in',
                'left': '0',
                'top': '0'
            });
            $this.removeClass('zoomed');
        }
    }

    function handleDragStart(e) {
        if (!$(this).hasClass('zoomed')) return;
        isDragging = true;
        startX = e.clientX;
        startY = e.clientY;
        initialX = this.offsetLeft || 0;
        initialY = this.offsetTop || 0;
        $(this).css('cursor', 'grabbing');
        e.preventDefault();
    }

    function handleDragMove(e) {
        if (!isDragging) return;
        const img = modal.find('img.zoomed');
        if (!img.length) return;
        
        const dx = e.clientX - startX;
        const dy = e.clientY - startY;
        img.css({
            'left': (initialX + dx) + 'px',
            'top': (initialY + dy) + 'px'
        });
    }

    function handleDragEnd() {
        if (!isDragging) return;
        isDragging = false;
        modal.find('img.zoomed').css('cursor', 'move');
    }

    // Aggiungi gli event listener
    img.on('click', handleZoom);
    img.on('mousedown', handleDragStart);
    $(document).on('mousemove.zoom', handleDragMove);
    $(document).on('mouseup.zoom', handleDragEnd);

    modal.on('hidden.bs.modal', function() {
        // Rimuovi gli event handler
        img.off('click', handleZoom);
        img.off('mousedown', handleDragStart);
        $(document).off('mousemove.zoom', handleDragMove);
        $(document).off('mouseup.zoom', handleDragEnd);
        modal.remove();
    });
}

// Navigation
$('.nextBtn').click(function() {
    const form = $(this).closest('.step').find('form')[0];
    if (form && !form.checkValidity()) {
        form.reportValidity();
        return;
    }
    
    // Special validation for step 7 (data intestatario)
    if (currentStep === 7 && !checkDelega()) {
        return;
    }
    
    // Sincronizza i campi modificati dall'utente prima di salvare
    sincronizzaCampiModificati();
    
    saveData();
    showStep(currentStep + 1);
});

$('.prevBtn').click(function() {
    showStep(currentStep - 1);
});

// File uploads with drag & drop
$('input[type="file"]').each(function() {
    const $input = $(this);
    const $uploadBox = $input.closest('.upload-box');
    
    // Drag & drop events
    $uploadBox.on('dragover dragenter', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $uploadBox.addClass('drag-over');
    });
    
    $uploadBox.on('dragleave', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $uploadBox.removeClass('drag-over');
    });
    
    $uploadBox.on('drop', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $uploadBox.removeClass('drag-over');
        
        const files = e.originalEvent.dataTransfer.files;
        if (files.length > 0) {
            $input[0].files = files;
            $input.trigger('change');
        }
    });
});

$('input[type="file"]').change(function() {
    const file = this.files[0];
    const field = $(this).data('field');
    let targa = $('#targa').val();
    let telaio = $('#telaio').val();
    
    if (!file) return;
    
    // Skip validazione targa per il certificato (Step 2) perché la targa viene estratta dal PDF
    const isCertificato = $(this).attr('id') === 'certificatoFile';
    
    // Nei primi 5 step usiamo la targa (tranne per certificato)
    if (currentStep <= 5 && !targa && !isCertificato) {
        showAlert('Inserisci prima la targa del veicolo');
        $(this).val('');
        return;
    } else if (currentStep >= 6 && !telaio && !targa) {
        showAlert('Inserisci prima i dati del veicolo');
        $(this).val('');
        return;
    }
    
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('step', 'upload');
    formData.append('field', field);
    
    // Invia sempre la targa se disponibile
    if (targa) {
        formData.append('targa', targa);
    }
    
    // Invia il telaio solo se disponibile (dallo step 5 in poi)
    if (telaio) {
        formData.append('telaio', telaio);
    }
    
    formData.append('file', file);
    
    const resultDiv = $(this).siblings('.result');
    const uploadBox = $(this).closest('.upload-box');
    
    resultDiv.html('<div class="text-info"><i class="fas fa-spinner fa-spin"></i> Caricamento...</div>');
    
    $.ajax({
        url: '',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        success: function(resp) {
            if (resp.success) {
                resultDiv.html('<div class="text-success"><i class="fas fa-check"></i> File caricato con successo</div>');
                uploadBox.addClass('file-uploaded');
                uploadedFiles[field] = resp.filename;
                
                // Enable next button for required files
                if (field === 'documento_identita') $('#next3').prop('disabled', false);
                if (field === 'carta_circolazione' || field === 'denuncia_smarrimento') {
                    $('#next4').prop('disabled', false);
                }
            } else {
                resultDiv.html('<div class="text-danger"><i class="fas fa-times"></i> Errore: ' + resp.message + '</div>');
            }
        }.bind(this),
        error: function() {
            resultDiv.html('<div class="text-danger"><i class="fas fa-times"></i> Errore di connessione</div>');
        }
    });
});

// Regione search functionality
$('#regioneSearch').on('input', function() {
    const query = $(this).val().toLowerCase();
    const dropdown = $('#regioneDropdown');
    
    if (query.length === 0) {
        dropdown.removeClass('show').empty();
        $('#regione').val('');
        $('#submitBtn').prop('disabled', true);
        return;
    }
    
    const filtered = regioni.filter(r => r.toLowerCase().includes(query));
    
    if (filtered.length > 0) {
        let html = '';
        filtered.forEach(regione => {
            html += `<div class="regione-suggestion" data-regione="${regione}">${regione}</div>`;
        });
        dropdown.html(html).addClass('show');
    } else {
        dropdown.removeClass('show').empty();
    }
});

$(document).on('click', '.regione-suggestion', function() {
    const regione = $(this).data('regione');
    $('#regioneSearch').val(regione);
    $('#regione').val(regione);
    $('#regioneDropdown').removeClass('show').empty();
    $('#submitBtn').prop('disabled', false);
});

// Close dropdown when clicking outside
$(document).on('click', function(e) {
    if (!$(e.target).closest('#regioneSearch, #regioneDropdown').length) {
        $('#regioneDropdown').removeClass('show');
    }
});

// Submit
$('#submitBtn').click(function() {
    const telaio = $('#telaio').val();
    const regione = $('#regione').val();
    
    if (!telaio || !regione) {
        showAlert('Completa tutti i campi richiesti');
        return;
    }
    
    $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Invio in corso...');
    
    $.post('', {
        ajax: 1,
        step: 'visura',
        telaio: telaio
    }, function(resp) {
        if (resp.success) {
            showStep(totalSteps);
        } else {
            showAlert('Errore: ' + resp.message);
            $('#submitBtn').prop('disabled', false).html('Completa Registrazione');
        }
    }, 'json');
});

// Auto-uppercase targa input
$('#targa').on('input', function() {
    $(this).val($(this).val().toUpperCase());
});

// Funzione per caricare i dati del veicolo quando viene inserita la targa
$('#targa').on('change', function() {
    const targa = $(this).val().trim();
    if (targa) {
        $.ajax({
            url: 'registrazione_pubblica.php',
            method: 'POST',
            data: {
                ajax: true,
                step: 'get',
                targa: targa
            },
            success: function(response) {
                if (response.success && response.data) {
                    // Precompila tutti i campi con i dati ricevuti
                    $('#tipo_veicolo').val(response.data.tipo_veicolo);
                    $('#nazione').val(response.data.nazione);
                    $('#telaio').val(response.data.telaio);
                    $('#marca').val(response.data.marca);
                    $('#modello').val(response.data.modello);
                    $('#peso').val(response.data.peso);
                    $('#nome').val(response.data.nome);
                    $('#cognome').val(response.data.cognome);
                    $('#proprietario').val(response.data.proprietario);
                    $('#codice_fiscale').val(response.data.codice_fiscale);
                    $('#regione').val(response.data.regione);
                    
                    // Aggiorna anche il campo di ricerca regione
                    $('#regioneSearch').val(response.data.regione);
                    
                    // Mostra un messaggio di successo
                    showAlert('Dati veicolo caricati con successo', 'success');
                }
            },
            error: function() {
                showAlert('Errore nel caricamento dei dati del veicolo', 'danger');
            }
        });
    }
});

// ==========================================
// GESTIONE UPLOAD PDF CERTIFICATO ROTTAMAZIONE
// ==========================================

let pdfDataExtracted = null;

// Upload certificato con drag & drop
$('#certificatoFile').on('change', function() {
    const file = this.files[0];
    if (!file) return;
    
    // Verifica estensione
    const ext = file.name.split('.').pop().toLowerCase();
    if (ext !== 'pdf') {
        showAlert('Solo file PDF sono accettati', 'danger');
        $(this).val('');
        return;
    }
    
    // Verifica dimensione (10MB)
    if (file.size > 10 * 1024 * 1024) {
        showAlert('File troppo grande. Massimo 10MB', 'danger');
        $(this).val('');
        return;
    }
    
    // Mostra spinner
    $('#resultCertificato').html('<div class="text-center"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i><p class="mt-2">Analisi del PDF in corso...</p></div>');
    $('#uploadCertificato').addClass('file-uploaded');
    
    // Prepara FormData
    const formData = new FormData();
    formData.append('pdf_file', file);
    
    // Invia al server per l'analisi
    $.ajax({
        url: 'visura/process_pdf.php',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        success: function(response) {
            console.log('Risposta server:', response);
            
            if (response.success) {
                pdfDataExtracted = response.data;
                
                // Mostra messaggio di successo
                $('#resultCertificato').html('<div class="alert alert-success mb-0"><i class="fas fa-check-circle me-2"></i>PDF analizzato con successo! Dati estratti e pronti per la compilazione.</div>');
                
                // Mostra preview dati estratti
                showPreviewDatiEstratti(response.data);
                
                // Precompila i campi
                precompilaCampiDaPDF(response.data);
                
                // Abilita pulsante Avanti dello Step 2
                $('#nextStep2').prop('disabled', false).removeClass('btn-secondary').addClass('btn-success');
                $('.small.text-muted i.fa-info-circle').parent().html('<i class="fas fa-check-circle text-success"></i> Dati estratti - Puoi procedere');
                
                showAlert('Dati estratti dal certificato con successo!', 'success');
            } else {
                $('#resultCertificato').html('<div class="alert alert-danger mb-0"><i class="fas fa-times-circle me-2"></i>Errore: ' + response.error + '</div>');
                $('#uploadCertificato').removeClass('file-uploaded');
                showAlert('Errore nell\'analisi del PDF: ' + response.error, 'danger');
            }
        },
        error: function(xhr, status, error) {
            console.error('Errore AJAX completo:', {
                status: status,
                error: error,
                responseText: xhr.responseText,
                statusCode: xhr.status
            });
            
            let errorMsg = 'Errore di connessione al server';
            
            // Prova a parsare la risposta come JSON
            try {
                const response = JSON.parse(xhr.responseText);
                if (response.error) {
                    errorMsg = response.error;
                }
            } catch(e) {
                // Se non è JSON, mostra i primi 200 caratteri della risposta
                if (xhr.responseText) {
                    errorMsg = 'Errore server: ' + xhr.responseText.substring(0, 200);
                }
            }
            
            $('#resultCertificato').html('<div class="alert alert-danger mb-0"><i class="fas fa-times-circle me-2"></i>' + errorMsg + '</div>');
            $('#uploadCertificato').removeClass('file-uploaded');
            showAlert('Errore: ' + errorMsg, 'danger');
        }
    });
});

// Drag & drop per certificato
$('#uploadCertificato').on('dragover dragenter', function(e) {
    e.preventDefault();
    e.stopPropagation();
    $(this).addClass('drag-over');
});

$('#uploadCertificato').on('dragleave', function(e) {
    e.preventDefault();
    e.stopPropagation();
    $(this).removeClass('drag-over');
});

$('#uploadCertificato').on('drop', function(e) {
    e.preventDefault();
    e.stopPropagation();
    $(this).removeClass('drag-over');
    
    const files = e.originalEvent.dataTransfer.files;
    if (files.length > 0) {
        $('#certificatoFile')[0].files = files;
        $('#certificatoFile').trigger('change');
    }
});

// Mostra preview dati estratti
function showPreviewDatiEstratti(data) {
    let html = '';
    
    const campi = [
        { key: 'targa', label: 'Targa', icon: 'fa-car' },
        { key: 'telaio', label: 'Telaio', icon: 'fa-barcode' },
        { key: 'marca', label: 'Marca', icon: 'fa-industry' },
        { key: 'modello', label: 'Modello', icon: 'fa-car-side' },
        { key: 'proprietario', label: 'Proprietario', icon: 'fa-user' },
        { key: 'codice_fiscale', label: 'Codice Fiscale', icon: 'fa-id-card' },
        { key: 'comune', label: 'Comune', icon: 'fa-map-marker-alt' }
        // Provincia NON inclusa - inserimento manuale
    ];
    
    campi.forEach(function(campo) {
        if (data[campo.key] && data[campo.key].trim() !== '') {
            html += `
                <div class="col-md-6 mb-2">
                    <div class="card border-success">
                        <div class="card-body py-2 px-3">
                            <small class="text-muted"><i class="fas ${campo.icon} me-1"></i>${campo.label}</small>
                            <div class="fw-bold">${data[campo.key]}</div>
                        </div>
                    </div>
                </div>
            `;
        }
    });
    
    if (html !== '') {
        $('#datiEstrattiContainer').html(html);
        $('#previewDatiEstratti').slideDown();
    }
}

// Precompila campi da PDF
function precompilaCampiDaPDF(data) {
    let hasPdfData = false;
    
    // Step 2 - Targa (campo hidden)
    if (data.targa) {
        $('#targa').val(data.targa);
        console.log('Targa impostata:', data.targa);
    }
    
    // Step 6 - Dati veicolo
    if (data.targa) {
        $('#targa_confirm').val(data.targa);
        $('#targa_confirm').addClass('border-success bg-success bg-opacity-10');
        $('#badge-targa').removeClass('d-none');
        hasPdfData = true;
    }
    if (data.telaio) {
        $('#telaio').val(data.telaio);
        $('#telaio').addClass('border-success bg-success bg-opacity-10');
        $('#badge-telaio').removeClass('d-none');
        hasPdfData = true;
    }
    if (data.marca) {
        $('#marca').val(data.marca);
        $('#marca').addClass('border-success bg-success bg-opacity-10');
        $('#badge-marca').removeClass('d-none');
        hasPdfData = true;
    }
    if (data.modello) {
        $('#modello').val(data.modello);
        $('#modello').addClass('border-success bg-success bg-opacity-10');
        $('#badge-modello').removeClass('d-none');
        hasPdfData = true;
    }
    
    // Mostra alert info nello step 6 se ci sono dati
    if (hasPdfData) {
        $('#pdfInfoStep6').removeClass('d-none');
    }
    
    // Step 7 - Dati intestatario
    let hasPdfDataStep7 = false;
    if (data.nome) {
        $('#nome').val(data.nome);
        $('#nome').addClass('border-success bg-success bg-opacity-10');
        $('#badge-nome').removeClass('d-none');
        hasPdfDataStep7 = true;
    }
    if (data.cognome) {
        $('#cognome').val(data.cognome);
        $('#cognome').addClass('border-success bg-success bg-opacity-10');
        $('#badge-cognome').removeClass('d-none');
        hasPdfDataStep7 = true;
    }
    if (data.codice_fiscale) {
        $('#codice_fiscale').val(data.codice_fiscale);
        $('#codice_fiscale').addClass('border-success bg-success bg-opacity-10');
        $('#badge-codice_fiscale').removeClass('d-none');
        hasPdfDataStep7 = true;
    }
    if (data.proprietario) {
        $('#proprietario').val(data.proprietario);
        $('#proprietario').addClass('border-success bg-success bg-opacity-10');
        $('#badge-proprietario').removeClass('d-none');
        hasPdfDataStep7 = true;
    }
    
    // Mostra alert info nello step 7 se ci sono dati
    if (hasPdfDataStep7) {
        $('#pdfInfoStep7').removeClass('d-none');
    }
    
    console.log('Campi precompilati con successo', data);
}

// Initialize
showStep(1);
</script>
</body>
</html> 