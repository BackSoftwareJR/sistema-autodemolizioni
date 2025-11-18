<?php
/**
 * AJAX Handler per Gestione Pesature a Destino
 * Gestisce la conferma del peso effettivo e l'upload dei documenti FIR
 */

require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application
init_app();

// Se non c'è user_id, usa un ID di default per compatibilità
if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
    $_SESSION['ruolo'] = 'amministratore';
}

// Set content type to JSON
header('Content-Type: application/json');

try {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'conferma_peso_effettivo':
            confermaPesoEffettivo();
            break;
            
        default:
            throw new Exception('Azione non riconosciuta');
    }
    
} catch (Exception $e) {
    error_log("Errore in pesature_destino_ajax.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

/**
 * Conferma il peso effettivo per un movimento
 */
function confermaPesoEffettivo() {
    // Validazione input
    $movimentoId = (int)($_POST['movimento_id'] ?? 0);
    $pesoEffettivo = (float)($_POST['peso_effettivo_kg'] ?? 0);
    $dataPesatura = $_POST['data_pesatura_effettiva'] ?? '';
    $dataRicezioneFir = $_POST['data_ricezione_fir'] ?? null;
    $annotazioni = $_POST['annotazioni_peso'] ?? '';
    
    if (!$movimentoId) {
        throw new Exception('ID movimento non valido');
    }
    
    if ($pesoEffettivo <= 0) {
        throw new Exception('Peso effettivo deve essere maggiore di zero');
    }
    
    if (!$dataPesatura) {
        throw new Exception('Data pesatura è obbligatoria');
    }
    
    // Verifica che il movimento esista
    $movimento = db_get_row("SELECT * FROM movimenti_serbatoi WHERE id = ?", [$movimentoId]);
    if (!$movimento) {
        throw new Exception('Movimento non trovato');
    }
    
    // Gestione upload FIR finale se fornito
    $fileFirFinale = null;
    if (isset($_FILES['file_fir_finale']) && $_FILES['file_fir_finale']['error'] === UPLOAD_ERR_OK) {
        $uploadResult = handleFirUpload($_FILES['file_fir_finale'], 'finale', $movimentoId);
        if ($uploadResult['success']) {
            $fileFirFinale = $uploadResult['file_path'];
        } else {
            throw new Exception('Errore upload FIR finale: ' . $uploadResult['message']);
        }
    }
    
    // Inizia transazione
    db_query("START TRANSACTION");
    
    try {
        // Aggiorna il movimento con i dati del peso effettivo
        $updateData = [
            'peso_effettivo_kg' => $pesoEffettivo,
            'data_pesatura_effettiva' => $dataPesatura,
            'stato_pesatura' => 'verificato',
            'peso_da_verificare_destino' => 0,
            'utente_peso_effettivo' => $_SESSION['user_id'],
            'timestamp_peso_effettivo' => date('Y-m-d H:i:s')
        ];
        
        // Aggiungi campi opzionali se forniti
        if ($dataRicezioneFir) {
            $updateData['data_ricezione_fir'] = $dataRicezioneFir;
        }
        
        if ($fileFirFinale) {
            $updateData['file_fir_finale'] = $fileFirFinale;
        }
        
        if ($annotazioni) {
            $updateData['note_peso_destino'] = $annotazioni;
        }
        
        $result = db_update('movimenti_serbatoi', $updateData, 'id = ?', [$movimentoId]);
        
        if (!$result) {
            throw new Exception('Errore durante l\'aggiornamento del movimento');
        }
        
        // Inserisci il movimento in movimenti_rifiuti ora che il peso è verificato
        $codiceCerId = null;
        $serbatoio = db_get_row("SELECT codice_cer FROM serbatoi WHERE id = ?", [$movimento['serbatoio_id']]);
        if ($serbatoio && !empty($serbatoio['codice_cer'])) {
            $cerCode = db_get_row("SELECT id FROM codici_cer WHERE codice_cer = ?", [$serbatoio['codice_cer']]);
            if ($cerCode) {
                $codiceCerId = $cerCode['id'];
            }
        }
        
        if ($codiceCerId) {
            $rifiutiData = [
                'codice_cer_id' => $codiceCerId,
                'tipo_movimento' => 'scarico',
                'quantita' => $movimento['quantita'],
                'peso_kg' => $movimento['quantita'], // peso in unità del serbatoio
                'peso_effettivo_kg' => $pesoEffettivo,
                'data_movimento' => $movimento['data_movimento'],
                'veicolo_id' => $movimento['veicolo_id'],
                'destinazione' => $movimento['destinazione_finale'],
                'certificato_trasporto' => $movimento['certificato_trasportatore'],
                'trasportatore' => $movimento['ente_svuotamento'],
                'formulario_numero' => $movimento['numero_formulario'],
                'formulario_data' => $movimento['data_trasporto'],
                'operatore_id' => $movimento['operatore_id'],
                'note' => $movimento['note_svuotamento'] . ($annotazioni ? ' - Note peso: ' . $annotazioni : ''),
                'stato' => 'registrato',
                'ente_svuotamento' => $movimento['ente_svuotamento'],
                'stato_pesatura' => 'verificato',
                'peso_da_verificare' => 0
            ];
            
            $rifiutiId = db_insert('movimenti_rifiuti', $rifiutiData);
            
            if (!$rifiutiId) {
                throw new Exception('Errore durante l\'inserimento nel registro carico/scarico');
            }
        }
        
        // Commit transazione
        db_query("COMMIT");
        
        echo json_encode([
            'success' => true,
            'message' => 'Peso effettivo confermato con successo'
        ]);
        
    } catch (Exception $e) {
        db_query("ROLLBACK");
        throw $e;
    }
}

/**
 * Gestisce l'upload dei file FIR
 */
function handleFirUpload($file, $tipo, $movimentoId) {
    $uploadDir = '../uploads/documenti/fir/';
    
    // Crea directory se non esiste
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    // Validazione file
    $allowedTypes = ['application/pdf', 'image/jpeg', 'image/jpg', 'image/png'];
    $maxSize = 10 * 1024 * 1024; // 10MB
    
    if (!in_array($file['type'], $allowedTypes)) {
        return ['success' => false, 'message' => 'Tipo di file non supportato'];
    }
    
    if ($file['size'] > $maxSize) {
        return ['success' => false, 'message' => 'File troppo grande (max 10MB)'];
    }
    
    // Genera nome file unico
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'fir_' . $tipo . '_' . $movimentoId . '_' . date('Y-m-d_H-i-s') . '.' . $extension;
    $filepath = $uploadDir . $filename;
    
    // Sposta file
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        return [
            'success' => true,
            'file_path' => 'uploads/documenti/fir/' . $filename
        ];
    } else {
        return ['success' => false, 'message' => 'Errore durante il caricamento del file'];
    }
}
?> 