<?php
/**
 * Serbatoi AJAX Handler
 * Backend per tutte le operazioni sui serbatoi
 */

// Start session first
session_start();

// Get the project root directory
$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/includes/config.php';
require_once $projectRoot . '/includes/db.php';
require_once $projectRoot . '/includes/functions.php';

header('Content-Type: application/json');

// Rimuovi tutti i controlli di autorizzazione - accesso libero per tutti
// Check if user is logged in (opzionale per compatibilità)
if (!isset($_SESSION['user_id'])) {
    // Se non c'è user_id, usa un ID di default per compatibilità
    $_SESSION['user_id'] = 1;
    $_SESSION['ruolo'] = 'amministratore';
}

$action = $_POST['action'] ?? '';
$response = ['success' => false, 'message' => ''];

try {
    switch ($action) {
        case 'get_all_tanks':
            $response = getAllTanks();
            break;
            
        case 'get_tank':
            $response = getTank();
            break;
            
        case 'add_tank':
            $response = addTank();
            break;
            
        case 'update_tank':
            $response = updateTank();
            break;
            
        case 'delete_tank':
            $response = deleteTank();
            break;
            
        case 'add_movement':
            $response = addMovement();
            break;
            
        case 'add_movement_normativo':
            $response = addMovementNormativo();
            break;
            
        case 'get_history':
            $response = getTankHistory();
            break;
            

            
        default:
            $response = ['success' => false, 'message' => 'Azione non valida'];
    }
} catch (Exception $e) {
    error_log("Serbatoi AJAX Error: " . $e->getMessage());
    $response = ['success' => false, 'message' => 'Errore interno del server'];
}

echo json_encode($response);

function getAllTanks() {
    $tanks = db_get_rows("
        SELECT s.*,
               COUNT(ms.id) as totale_movimenti,
               COALESCE(MAX(ms.data_movimento), s.data_ultima_misurazione) as ultimo_aggiornamento
        FROM serbatoi s
        LEFT JOIN movimenti_serbatoi ms ON s.id = ms.serbatoio_id
        GROUP BY s.id
        ORDER BY s.nome ASC
    ");
    
    $summary = [
        'tanks_ok' => 0,
        'tanks_warning' => 0,
        'total_capacity' => 0,
        'total_current' => 0
    ];
    
    foreach ($tanks as $tank) {
        $summary['total_capacity'] += $tank['capacita_totale'];
        $summary['total_current'] += $tank['livello_attuale'];
        
        $isWarning = isset($tank['soglia_allarme']) && $tank['livello_attuale'] > $tank['soglia_allarme'];
        if ($isWarning) {
            $summary['tanks_warning']++;
        } else {
            $summary['tanks_ok']++;
        }
    }
    
    return [
        'success' => true,
        'tanks' => $tanks,
        'summary' => $summary
    ];
}

function getTank() {
    $tankId = (int)($_POST['tank_id'] ?? 0);
    
    if (!$tankId) {
        return ['success' => false, 'message' => 'ID serbatoio non valido'];
    }
    
    $tank = db_get_row("SELECT * FROM serbatoi WHERE id = ?", [$tankId]);
    
    if (!$tank) {
        return ['success' => false, 'message' => 'Serbatoio non trovato'];
    }
    
    return [
        'success' => true,
        'tank' => $tank
    ];
}

function addTank() {
    $data = [
        'nome' => trim($_POST['nome'] ?? ''),
        'tipo_fluido' => $_POST['tipo_fluido'] ?? '',
        'capacita_totale' => (float)($_POST['capacita_totale'] ?? 0),
        'livello_attuale' => (float)($_POST['livello_attuale'] ?? 0),
        'unita_misura' => $_POST['unita_misura'] ?? 'lt',
        'soglia_allarme' => $_POST['soglia_allarme'] ? (float)$_POST['soglia_allarme'] : null,
        'codice_cer' => trim($_POST['codice_cer'] ?? ''),
        'note' => trim($_POST['note'] ?? ''),
        'operatore_id' => $_SESSION['user_id'],
        'data_ultima_misurazione' => date('Y-m-d')
    ];
    
    // Validation
    if (empty($data['nome'])) {
        return ['success' => false, 'message' => 'Nome serbatoio richiesto'];
    }
    
    if (empty($data['tipo_fluido'])) {
        return ['success' => false, 'message' => 'Tipo fluido richiesto'];
    }
    
    if ($data['capacita_totale'] <= 0) {
        return ['success' => false, 'message' => 'Capacità totale deve essere maggiore di 0'];
    }
    
    if ($data['livello_attuale'] < 0 || $data['livello_attuale'] > $data['capacita_totale']) {
        return ['success' => false, 'message' => 'Livello attuale non valido'];
    }
    
    // Check if name already exists
    $existing = db_get_row("SELECT id FROM serbatoi WHERE nome = ?", [$data['nome']]);
    if ($existing) {
        return ['success' => false, 'message' => 'Nome serbatoio già esistente'];
    }
    
    $tankId = db_insert('serbatoi', $data);
    
    if (!$tankId) {
        return ['success' => false, 'message' => 'Errore durante la creazione del serbatoio'];
    }
    
    // Log initial level if > 0
    if ($data['livello_attuale'] > 0) {
        $movement = [
            'serbatoio_id' => $tankId,
            'tipo_movimento' => 'riempimento',
            'quantita' => $data['livello_attuale'],
            'data_movimento' => date('Y-m-d'),
            'operatore_id' => $_SESSION['user_id'],
            'note' => 'Livello iniziale alla creazione'
        ];
        
        db_insert('movimenti_serbatoi', $movement);
    }
    
    return [
        'success' => true,
        'message' => 'Serbatoio creato con successo',
        'tank_id' => $tankId
    ];
}

function updateTank() {
    $tankId = (int)($_POST['tank_id'] ?? 0);
    
    if (!$tankId) {
        return ['success' => false, 'message' => 'ID serbatoio non valido'];
    }
    
    // Get current tank data
    $currentTank = db_get_row("SELECT * FROM serbatoi WHERE id = ?", [$tankId]);
    if (!$currentTank) {
        return ['success' => false, 'message' => 'Serbatoio non trovato'];
    }
    
    $data = [
        'nome' => trim($_POST['nome'] ?? ''),
        'capacita_totale' => (float)($_POST['capacita_totale'] ?? 0),
        'livello_attuale' => (float)($_POST['livello_attuale'] ?? 0),
        'soglia_allarme' => $_POST['soglia_allarme'] ? (float)$_POST['soglia_allarme'] : null,
        'codice_cer' => trim($_POST['codice_cer'] ?? ''),
        'note' => trim($_POST['note'] ?? ''),
        'operatore_id' => $_SESSION['user_id']
    ];
    
    // Validation
    if (empty($data['nome'])) {
        return ['success' => false, 'message' => 'Nome serbatoio richiesto'];
    }
    
    if ($data['capacita_totale'] <= 0) {
        return ['success' => false, 'message' => 'Capacità totale deve essere maggiore di 0'];
    }
    
    if ($data['livello_attuale'] < 0 || $data['livello_attuale'] > $data['capacita_totale']) {
        return ['success' => false, 'message' => 'Livello attuale non valido'];
    }
    
    // Check if name already exists (excluding current tank)
    $existing = db_get_row("SELECT id FROM serbatoi WHERE nome = ? AND id != ?", [$data['nome'], $tankId]);
    if ($existing) {
        return ['success' => false, 'message' => 'Nome serbatoio già esistente'];
    }
    
    // Calculate level difference for movement log
    $levelDifference = $data['livello_attuale'] - $currentTank['livello_attuale'];
    
    $result = db_update('serbatoi', $data, 'id = ?', [$tankId]);
    
    if (!$result) {
        return ['success' => false, 'message' => 'Errore durante l\'aggiornamento'];
    }
    
    // Log level change if significant
    if (abs($levelDifference) > 0.01) {
        $movement = [
            'serbatoio_id' => $tankId,
            'tipo_movimento' => $levelDifference > 0 ? 'riempimento' : 'svuotamento',
            'quantita' => abs($levelDifference),
            'data_movimento' => date('Y-m-d'),
            'operatore_id' => $_SESSION['user_id'],
            'note' => 'Aggiornamento manuale livello'
        ];
        
        db_insert('movimenti_serbatoi', $movement);
    }
    
    return [
        'success' => true,
        'message' => 'Impostazioni aggiornate con successo'
    ];
}

function deleteTank() {
    $tankId = (int)($_POST['tank_id'] ?? 0);
    
    if (!$tankId) {
        return ['success' => false, 'message' => 'ID serbatoio non valido'];
    }
    
    // Check if tank has movements
    $movements = db_get_row("SELECT COUNT(*) as count FROM movimenti_serbatoi WHERE serbatoio_id = ?", [$tankId]);
    
    if ($movements && $movements['count'] > 0) {
        return ['success' => false, 'message' => 'Impossibile eliminare serbatoio con movimenti registrati'];
    }
    
    $result = db_query("DELETE FROM serbatoi WHERE id = ?", [$tankId], 'i');
    
    if (!$result) {
        return ['success' => false, 'message' => 'Errore durante l\'eliminazione'];
    }
    
    return [
        'success' => true,
        'message' => 'Serbatoio eliminato con successo'
    ];
}

function addMovement() {
    $serbatoioId = (int)($_POST['serbatoio_id'] ?? 0);
    $tipoMovimento = $_POST['tipo_movimento'] ?? '';
    $quantita = (float)($_POST['quantita'] ?? 0);
    $veicoloTarga = trim($_POST['veicolo_targa'] ?? '');
    $dataMovimento = $_POST['data_movimento'] ?? date('Y-m-d');
    $note = trim($_POST['note'] ?? '');
    
    // Validation
    if (!$serbatoioId) {
        return ['success' => false, 'message' => 'Serbatoio non valido'];
    }
    
    if (!in_array($tipoMovimento, ['riempimento', 'svuotamento'])) {
        return ['success' => false, 'message' => 'Tipo movimento non valido'];
    }
    
    if ($quantita <= 0) {
        return ['success' => false, 'message' => 'Quantità deve essere maggiore di 0'];
    }
    
    // Get tank data
    $tank = db_get_row("SELECT * FROM serbatoi WHERE id = ?", [$serbatoioId]);
    if (!$tank) {
        return ['success' => false, 'message' => 'Serbatoio non trovato'];
    }
    
    // Calculate new level
    $newLevel = $tank['livello_attuale'];
    if ($tipoMovimento === 'riempimento') {
        $newLevel += $quantita;
    } else {
        $newLevel -= $quantita;
    }
    
    // Check capacity limits
    if ($newLevel < 0) {
        return ['success' => false, 'message' => 'Quantità di svuotamento supera il livello attuale'];
    }
    
    if ($newLevel > $tank['capacita_totale']) {
        return ['success' => false, 'message' => 'Quantità di riempimento supera la capacità del serbatoio'];
    }
    
    // Get vehicle ID if targa provided
    $veicoloId = null;
    if (!empty($veicoloTarga)) {
        $veicolo = db_get_row("SELECT id FROM veicoli WHERE targa = ?", [$veicoloTarga]);
        if ($veicolo) {
            $veicoloId = $veicolo['id'];
        }
    }
    
    // Start transaction
    db_query("START TRANSACTION");
    
    try {
        // Insert movement
        $movementData = [
            'serbatoio_id' => $serbatoioId,
            'tipo_movimento' => $tipoMovimento,
            'quantita' => $quantita,
            'veicolo_id' => $veicoloId,
            'data_movimento' => $dataMovimento,
            'operatore_id' => $_SESSION['user_id'],
            'note' => $note
        ];
        
        $movementId = db_insert('movimenti_serbatoi', $movementData);
        
        if (!$movementId) {
            throw new Exception('Errore durante l\'inserimento del movimento');
        }
        
        // Update tank level
        $updateData = [
            'livello_attuale' => $newLevel,
            'data_ultima_misurazione' => date('Y-m-d'),
            'operatore_id' => $_SESSION['user_id']
        ];
        
        $result = db_update('serbatoi', $updateData, 'id = ?', [$serbatoioId]);
        
        if (!$result) {
            throw new Exception('Errore durante l\'aggiornamento del livello');
        }
        
        // Commit transaction
        db_query("COMMIT");
        
        return [
            'success' => true,
            'message' => 'Movimento registrato con successo',
            'new_level' => $newLevel,
            'movement_id' => $movementId
        ];
        
    } catch (Exception $e) {
        // Rollback transaction
        db_query("ROLLBACK");
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

function addMovementNormativo() {
    // Debug logging
    error_log("DEBUG: addMovementNormativo chiamata");
    error_log("DEBUG: POST data: " . print_r($_POST, true));
    error_log("DEBUG: Raw quantita value: " . ($_POST['quantita'] ?? 'NULL'));
    error_log("DEBUG: Quantita type: " . gettype($_POST['quantita'] ?? null));
    
    // Prevenzione doppi invii - controlla se esiste già un movimento identico negli ultimi 5 secondi
    $serbatoioId = (int)($_POST['serbatoio_id'] ?? 0);
    
    // Gestione sicura della quantità
    $rawQuantita = $_POST['quantita'] ?? '';
    $quantita = 0;
    
    if (is_numeric($rawQuantita)) {
        $quantita = (float)$rawQuantita;
    } else {
        error_log("DEBUG: Quantità non numerica ricevuta: " . $rawQuantita);
        return ['success' => false, 'message' => 'Quantità non valida'];
    }
    
    error_log("DEBUG: Quantità convertita: " . $quantita);
    
    $enteSvuotamento = trim($_POST['ente_svuotamento'] ?? '');
    
    if ($serbatoioId && $quantita > 0) {
        $recentMovement = db_get_row("
            SELECT id FROM movimenti_serbatoi 
            WHERE serbatoio_id = ? 
            AND tipo_movimento = 'svuotamento' 
            AND quantita = ? 
            AND ente_svuotamento = ? 
            AND data_movimento >= DATE_SUB(NOW(), INTERVAL 5 SECOND)
            ORDER BY id DESC 
            LIMIT 1
        ", [$serbatoioId, $quantita, $enteSvuotamento]);
        
        if ($recentMovement) {
            error_log("DEBUG: Movimento duplicato rilevato, ignoro");
            return ['success' => false, 'message' => 'Movimento già registrato. Evita di cliccare più volte.'];
        }
    }
    
    $tipoMovimento = $_POST['tipo_movimento'] ?? '';
    $veicoloTarga = trim($_POST['veicolo_targa'] ?? '');
    $dataMovimento = $_POST['data_movimento'] ?? date('Y-m-d');
    $note = trim($_POST['note'] ?? '');
    
    // Campi normativi per svuotamento
    $numeroTrasportatore = trim($_POST['numero_trasportatore'] ?? '');
    $targaMezzo = trim($_POST['targa_mezzo'] ?? '');
    $destinazioneFinale = trim($_POST['destinazione_finale'] ?? '');
    $numeroFormulario = trim($_POST['numero_formulario'] ?? '');
    $dataTrasporto = $_POST['data_trasporto'] ?? null;
    $certificatoTrasportatore = trim($_POST['certificato_trasportatore'] ?? '');
    $noteSvuotamento = trim($_POST['note_svuotamento'] ?? '');
    
    // NUOVI CAMPI: Gestione peso presunto/effettivo
    $pesoDaVerificare = isset($_POST['peso_da_verificare']) ? 1 : 0;
    $pesoPresunto = (float)($_POST['peso_presunto_kg'] ?? 0);
    $statoPesatura = $pesoDaVerificare ? 'presunto' : 'verificato';
    
    error_log("DEBUG: Quantità da svuotare: $quantita");
    
    // Validation
    if (!$serbatoioId) {
        return ['success' => false, 'message' => 'Serbatoio non valido'];
    }
    
    if ($tipoMovimento !== 'svuotamento') {
        return ['success' => false, 'message' => 'Tipo movimento deve essere svuotamento'];
    }
    
    if ($quantita <= 0) {
        error_log("DEBUG: Quantità non valida dopo conversione: " . $quantita);
        return ['success' => false, 'message' => 'Quantità deve essere maggiore di 0'];
    }
    
    error_log("DEBUG: Quantità validata: " . $quantita);
    
    if (empty($enteSvuotamento)) {
        return ['success' => false, 'message' => 'Ente svuotamento è obbligatorio'];
    }
    
    // Get tank data with lock to prevent race conditions
    $tank = db_get_row("SELECT * FROM serbatoi WHERE id = ? FOR UPDATE", [$serbatoioId]);
    if (!$tank) {
        return ['success' => false, 'message' => 'Serbatoio non trovato'];
    }
    
    error_log("DEBUG: Livello attuale serbatoio: " . $tank['livello_attuale']);
    error_log("DEBUG: Quantità da sottrarre: " . $quantita);
    
    // Calculate new level
    $newLevel = $tank['livello_attuale'] - $quantita;
    
    error_log("DEBUG: Nuovo livello calcolato: $newLevel");
    error_log("DEBUG: Calcolo: " . $tank['livello_attuale'] . " - " . $quantita . " = " . $newLevel);
    
    // Check capacity limits
    if ($newLevel < 0) {
        return ['success' => false, 'message' => 'Quantità di svuotamento supera il livello attuale'];
    }
    
    // Get vehicle ID if targa provided
    $veicoloId = null;
    if (!empty($veicoloTarga)) {
        $veicolo = db_get_row("SELECT id FROM veicoli WHERE targa = ?", [$veicoloTarga]);
        if ($veicolo) {
            $veicoloId = $veicolo['id'];
        }
    }
    
    // Get CER code ID for movimenti_rifiuti
    $codiceCerId = null;
    if (!empty($tank['codice_cer'])) {
        $cerCode = db_get_row("SELECT id FROM codici_cer WHERE codice_cer = ?", [$tank['codice_cer']]);
        if ($cerCode) {
            $codiceCerId = $cerCode['id'];
        }
    }
    
    // Calculate weight for movimenti_rifiuti (if unit is not kg, convert or estimate)
    $pesoKg = $quantita;
    if ($tank['unita_misura'] !== 'kg') {
        // Conversion factors (approximate)
        $conversionFactors = [
            'lt' => 1.0, // Assume 1 liter ≈ 1 kg for most liquids
            'pz' => 0.5  // Assume average piece weight of 0.5 kg
        ];
        $pesoKg = $quantita * ($conversionFactors[$tank['unita_misura']] ?? 1.0);
    }
    
    // Start transaction
    db_query("START TRANSACTION");
    
    try {
        error_log("DEBUG: Inizio transazione");
        
        // 1. Insert movement in movimenti_serbatoi
        $movementData = [
            'serbatoio_id' => $serbatoioId,
            'tipo_movimento' => $tipoMovimento,
            'quantita' => $quantita,
            'veicolo_id' => $veicoloId,
            'data_movimento' => $dataMovimento,
            'operatore_id' => $_SESSION['user_id'],
            'note' => $note,
            'ente_svuotamento' => $enteSvuotamento,
            'numero_trasportatore' => $numeroTrasportatore,
            'targa_mezzo' => $targaMezzo,
            'destinazione_finale' => $destinazioneFinale,
            'numero_formulario' => $numeroFormulario,
            'data_trasporto' => $dataTrasporto,
            'certificato_trasportatore' => $certificatoTrasportatore,
            'note_svuotamento' => $noteSvuotamento,
            // NUOVI CAMPI: Gestione peso presunto/effettivo
            'peso_presunto' => $pesoPresunto > 0 ? $pesoPresunto : null,
            'peso_da_verificare_destino' => $pesoDaVerificare,
            'stato_pesatura' => $statoPesatura
        ];
        
        error_log("DEBUG: Inserimento movimento serbatoi con dati: " . print_r($movementData, true));
        
        $movementId = db_insert('movimenti_serbatoi', $movementData);
        
        if (!$movementId) {
            throw new Exception('Errore durante l\'inserimento del movimento serbatoi');
        }
        
        error_log("DEBUG: Movimento serbatoi inserito con ID: $movementId");
        
        // 2. Insert movement in movimenti_rifiuti (for registro carico/scarico) - SOLO se peso NON da verificare
        $rifiutiId = null;
        if ($codiceCerId && !$pesoDaVerificare) {
            $rifiutiData = [
                'codice_cer_id' => $codiceCerId,
                'tipo_movimento' => 'scarico',
                'quantita' => $quantita,
                'peso_kg' => $pesoKg,
                'data_movimento' => $dataMovimento,
                'veicolo_id' => $veicoloId,
                'destinazione' => $destinazioneFinale,
                'certificato_trasporto' => $certificatoTrasportatore,
                'trasportatore' => $enteSvuotamento,
                'formulario_numero' => $numeroFormulario,
                'formulario_data' => $dataTrasporto,
                'operatore_id' => $_SESSION['user_id'],
                'note' => $noteSvuotamento,
                'stato' => 'registrato',
                'ente_svuotamento' => $enteSvuotamento,
                // Peso effettivo già verificato
                'peso_effettivo_kg' => $pesoKg,
                'stato_pesatura' => 'verificato',
                'peso_da_verificare' => 0
            ];
            
            error_log("DEBUG: Inserimento movimento rifiuti con dati: " . print_r($rifiutiData, true));
            
            $rifiutiId = db_insert('movimenti_rifiuti', $rifiutiData);
            
            if (!$rifiutiId) {
                throw new Exception('Errore durante l\'inserimento del movimento rifiuti');
            }
            
            error_log("DEBUG: Movimento rifiuti inserito con ID: $rifiutiId");
        } else {
            if ($pesoDaVerificare) {
                error_log("DEBUG: Peso da verificare - movimento rifiuti NON registrato nel registro carico/scarico");
            } else {
                error_log("DEBUG: Nessun codice CER trovato, movimento rifiuti non registrato");
            }
        }
        
        // 3. Update tank level
        $updateData = [
            'livello_attuale' => $newLevel,
            'data_ultima_misurazione' => date('Y-m-d'),
            'operatore_id' => $_SESSION['user_id']
        ];
        
        error_log("DEBUG: Aggiornamento serbatoio con dati: " . print_r($updateData, true));
        
        $result = db_update('serbatoi', $updateData, 'id = ?', [$serbatoioId]);
        
        if (!$result) {
            throw new Exception('Errore durante l\'aggiornamento del livello');
        }
        
        error_log("DEBUG: Serbatoio aggiornato con successo");
        
        // 4. Handle FIR iniziale upload if provided
        if ($pesoDaVerificare && isset($_FILES['file_fir_iniziale']) && $_FILES['file_fir_iniziale']['error'] === UPLOAD_ERR_OK) {
            $uploadResult = handleFirUpload($_FILES['file_fir_iniziale'], 'iniziale', $movementId);
            if ($uploadResult['success']) {
                // Update movimento with FIR file path
                db_update('movimenti_serbatoi', 
                    ['file_fir_iniziale' => $uploadResult['file_path']], 
                    'id = ?', 
                    [$movementId]
                );
                error_log("DEBUG: FIR iniziale caricato: " . $uploadResult['file_path']);
            } else {
                error_log("DEBUG: Errore caricamento FIR iniziale: " . $uploadResult['message']);
            }
        }
        
        // Commit transaction
        db_query("COMMIT");
        error_log("DEBUG: Transazione completata");
        
        return [
            'success' => true,
            'message' => 'Svuotamento normativo registrato con successo',
            'new_level' => $newLevel,
            'movement_id' => $movementId,
            'rifiuti_id' => $rifiutiId ?? null
        ];
        
    } catch (Exception $e) {
        // Rollback transaction
        db_query("ROLLBACK");
        error_log("DEBUG: Errore - Rollback transazione: " . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

function getTankHistory() {
    $tankId = (int)($_POST['tank_id'] ?? 0);
    
    if (!$tankId) {
        return ['success' => false, 'message' => 'ID serbatoio non valido'];
    }
    
    $history = db_get_rows("
        SELECT 
            ms.*,
            s.unita_misura,
            v.targa as veicolo_targa,
            u.nome as operatore_nome,
            u.cognome as operatore_cognome
        FROM movimenti_serbatoi ms
        JOIN serbatoi s ON ms.serbatoio_id = s.id
        LEFT JOIN veicoli v ON ms.veicolo_id = v.id
        LEFT JOIN utenti u ON ms.operatore_id = u.id
        WHERE ms.serbatoio_id = ?
        ORDER BY ms.data_movimento DESC, ms.data_creazione DESC
        LIMIT 50
    ", [$tankId], 'i');
    
    return [
        'success' => true,
        'history' => $history ?: []
    ];
}

/**
 * Handle FIR file upload
 */
function handleFirUpload($file, $tipo, $movimentoId) {
    $allowedTypes = ['application/pdf', 'image/jpeg', 'image/jpg', 'image/png'];
    $maxSize = 10 * 1024 * 1024; // 10MB
    
    // Validation
    if (!in_array($file['type'], $allowedTypes)) {
        return ['success' => false, 'message' => 'Tipo di file non supportato. Usa PDF, JPG o PNG.'];
    }
    
    if ($file['size'] > $maxSize) {
        return ['success' => false, 'message' => 'File troppo grande. Massimo 10MB.'];
    }
    
    // Create upload directory
    $uploadDir = '../uploads/documenti/fir/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    // Generate unique filename
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'fir_' . $tipo . '_' . $movimentoId . '_' . date('Y-m-d_H-i-s') . '.' . $extension;
    $filepath = $uploadDir . $filename;
    
    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        return ['success' => false, 'message' => 'Errore durante il caricamento del file'];
    }
    
    // Insert into documenti_fir table
    $firData = [
        'movimento_serbatoi_id' => $movimentoId,
        'tipo_fir' => $tipo,
        'numero_fir' => 'FIR_' . $movimentoId . '_' . strtoupper($tipo),
        'data_fir' => date('Y-m-d'),
        'file_path' => $filepath,
        'file_name' => $filename,
        'file_size' => $file['size'],
        'file_type' => $file['type'],
        'operatore_id' => $_SESSION['user_id'],
        'note' => 'FIR ' . $tipo . ' caricato automaticamente'
    ];
    
    $firId = db_insert('documenti_fir', $firData);
    
    if (!$firId) {
        // Remove file if database insert failed
        unlink($filepath);
        return ['success' => false, 'message' => 'Errore durante la registrazione del file'];
    }
    
    return [
        'success' => true,
        'file_path' => $filepath,
        'file_name' => $filename,
        'fir_id' => $firId
    ];
}


?> 