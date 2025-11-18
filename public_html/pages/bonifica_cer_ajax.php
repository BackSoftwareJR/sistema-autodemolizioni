<?php
/**
 * BONIFICA CER AJAX Handler
 * Gestisce richieste AJAX per codici CER e registro rifiuti
 * Integrazione con sistema bonifica esistente
 */

// Include necessary files
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Initialize application (includes session handling)
init_app();

// Check login
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Non autorizzato']);
    exit;
}

// Initialize response
$response = [
    'success' => false,
    'message' => 'Errore sconosciuto'
];

// Check if this is an AJAX request
if (!isset($_POST['ajax']) || $_POST['ajax'] != '1') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Richiesta non valida']);
    exit;
}

// Set JSON header
header('Content-Type: application/json');

$action = $_POST['action'] ?? '';

try {
    switch ($action) {
        
        case 'test_connection':
            $response = [
                'success' => true,
                'message' => 'Connessione AJAX funzionante!',
                'user_info' => [
                    'user_id' => $_SESSION['user_id'] ?? null,
                    'username' => $_SESSION['nome_utente'] ?? null,
                    'ruolo' => $_SESSION['ruolo'] ?? null,
                    'session_id' => session_id()
                ],
                'timestamp' => date('Y-m-d H:i:s')
            ];
            break;
        
        case 'get_cer_codes':
            $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
            
            // Get all active CER codes with current stock
            $query = "
                SELECT 
                    cer.id,
                    cer.codice_cer,
                    cer.descrizione,
                    cer.categoria,
                    cer.unita_misura,
                    cer.attivo,
                    COALESCE(m.quantita_attuale, 0) as quantita_attuale,
                    COALESCE(m.peso_attuale_kg, 0) as peso_attuale_kg,
                    COALESCE(mcm.fattore_conversione, 1.0) as fattore_conversione,
                    mcm.materiale_sistema
                FROM codici_cer cer
                LEFT JOIN magazzino m ON cer.id = m.codice_cer_id
                LEFT JOIN materiali_cer_mapping mcm ON cer.id = mcm.codice_cer_id
                WHERE cer.attivo = TRUE
                ORDER BY 
                    cer.categoria DESC, 
                    cer.codice_cer ASC
            ";
            
            $codes = db_get_rows($query);
            
            if ($codes === false) {
                throw new Exception('Errore nel caricamento codici CER');
            }
            
            $response = [
                'success' => true,
                'codes' => $codes,
                'message' => count($codes) . ' codici CER caricati'
            ];
            break;
            
        case 'search_cer_codes':
            $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
            $query = trim($_POST['query'] ?? '');
            
            if (empty($query)) {
                throw new Exception('Query di ricerca vuota');
            }
            
            // Search CER codes by code or description
            $searchQuery = "
                SELECT 
                    cer.id,
                    cer.codice_cer,
                    cer.descrizione,
                    cer.categoria,
                    cer.unita_misura,
                    cer.attivo,
                    COALESCE(m.quantita_attuale, 0) as quantita_attuale,
                    COALESCE(m.peso_attuale_kg, 0) as peso_attuale_kg,
                    COALESCE(mcm.fattore_conversione, 1.0) as fattore_conversione,
                    mcm.materiale_sistema
                FROM codici_cer cer
                LEFT JOIN magazzino m ON cer.id = m.codice_cer_id
                LEFT JOIN materiali_cer_mapping mcm ON cer.id = mcm.codice_cer_id
                WHERE cer.attivo = TRUE
                AND (
                    cer.codice_cer LIKE ? 
                    OR cer.descrizione LIKE ? 
                    OR cer.descrizione LIKE ?
                )
                ORDER BY 
                    CASE 
                        WHEN cer.codice_cer LIKE ? THEN 1
                        WHEN cer.descrizione LIKE ? THEN 2
                        ELSE 3
                    END,
                    cer.categoria DESC, 
                    cer.codice_cer ASC
                LIMIT 20
            ";
            
            $searchTerm = "%{$query}%";
            $exactCode = "{$query}%";
            $exactDesc = "{$query}%";
            
            $codes = db_get_rows($searchQuery, [
                $searchTerm, $searchTerm, $searchTerm,
                $exactCode, $exactDesc
            ], 'sssss');
            
            if ($codes === false) {
                throw new Exception('Errore nella ricerca codici CER');
            }
            
            $response = [
                'success' => true,
                'codes' => $codes,
                'message' => count($codes) . ' codici CER trovati per "' . htmlspecialchars($query) . '"'
            ];
            break;
            
        case 'save_cer_quantity':
            $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
            $cerId = (int)($_POST['cer_id'] ?? 0);
            $quantity = floatval($_POST['quantity'] ?? 0);
            $weight = floatval($_POST['weight'] ?? 0);
            
            if ($vehicleId <= 0 || $cerId <= 0 || $quantity <= 0) {
                throw new Exception('Parametri non validi');
            }
            
            // Verify CER code exists
            $cerCode = db_get_row("SELECT * FROM codici_cer WHERE id = ? AND attivo = TRUE", [$cerId], 'i');
            if (!$cerCode) {
                throw new Exception('Codice CER non trovato');
            }
            
            // Get or create bonifica record
            $bonifica = db_get_row("SELECT * FROM bonifiche WHERE veicolo_id = ?", [$vehicleId], 'i');
            if (!$bonifica) {
                // Create new bonifica
                $bonificaData = [
                    'veicolo_id' => $vehicleId,
                    'data_bonifica' => date('Y-m-d'),
                    'operatore_id' => $_SESSION['user_id'] ?? 1,
                    'stato_bonifica' => 'In Corso'
                ];
                $bonificaId = db_insert('bonifiche', $bonificaData);
                $bonifica = db_get_row("SELECT * FROM bonifiche WHERE id = ?", [$bonificaId], 'i');
            }
            
            // Register movement in movimenti_rifiuti
            $movimentoData = [
                'codice_cer_id' => $cerId,
                'tipo_movimento' => 'carico',
                'quantita' => $quantity,
                'peso_kg' => $weight,
                'data_movimento' => date('Y-m-d'),
                'veicolo_id' => $vehicleId,
                'bonifica_id' => $bonifica['id'],
                'operatore_id' => $_SESSION['user_id'] ?? 1,
                'note' => "Bonifica automatica - {$cerCode['codice_cer']} - {$quantity} {$cerCode['unita_misura']}",
                'stato' => 'registrato',
                // Nuovi campi ministeriali
                'stato_fisico' => 'S', // Default: solido per autodemolizioni
                'caratteristiche_hp' => $cerCode['categoria'] === 'pericoloso' ? 'HP' : null,
                'tipo_carico' => 'DT', // Default: in sede
                'tipo_scarico' => null, // Non applicabile per carico
                'destinato_a' => null, // Non applicabile per carico
                'peso_verificato' => $weight,
                'respingimento_tipo' => null,
                'respingimento_quantita' => null,
                'respingimento_causale' => null,
                'esito_conferimento' => 'Conferito',
                'data_conferimento' => date('Y-m-d'),
                'ente_id' => null // Da implementare se necessario
            ];
            
            $movimentoId = db_insert('movimenti_rifiuti', $movimentoData);
            
            if (!$movimentoId) {
                throw new Exception('Errore nel salvataggio movimento rifiuti');
            }
            
            // Auto-aggiornamento serbatoi collegati al codice CER
            $serbatoio = db_get_row("SELECT * FROM serbatoi WHERE codice_cer = ?", [$cerCode['codice_cer']], 's');
            
            if ($serbatoio) {
                // Calcola nuovo livello
                $quantityToAdd = $quantity;
                
                // Converti unità se necessario (mantieni coerenza tra CER e serbatoio)
                if ($cerCode['unita_misura'] === 'kg' && $serbatoio['unita_misura'] === 'lt') {
                    // Conversione approssimativa per liquidi (1 kg ≈ 1 lt per la maggior parte dei fluidi automotive)
                    $quantityToAdd = $quantity; 
                }
                
                $newLevel = $serbatoio['livello_attuale'] + $quantityToAdd;
                
                // Verifica se supera la capacità massima
                if ($newLevel <= $serbatoio['capacita_totale']) {
                    // Aggiorna livello serbatoio
                    $updateResult = db_update('serbatoi', [
                        'livello_attuale' => $newLevel,
                        'data_ultima_misurazione' => date('Y-m-d'),
                        'operatore_id' => $_SESSION['user_id'] ?? 1
                    ], 'id = ?', [$serbatoio['id']]);
                    
                    if ($updateResult) {
                        // Registra movimento serbatoio
                        $movimentoSerbatoio = [
                            'serbatoio_id' => $serbatoio['id'],
                            'tipo_movimento' => 'riempimento',
                            'quantita' => $quantityToAdd,
                            'veicolo_id' => $vehicleId,
                            'data_movimento' => date('Y-m-d'),
                            'operatore_id' => $_SESSION['user_id'] ?? 1,
                            'note' => "Auto-riempimento da bonifica CER {$cerCode['codice_cer']} - Veicolo: {$vehicleId}"
                        ];
                        
                        db_insert('movimenti_serbatoi', $movimentoSerbatoio);
                        
                        // Log aggiornamento serbatoio
                        log_action('tank_auto_filled', 
                            "Serbatoio '{$serbatoio['nome']}' auto-riempito: +{$quantityToAdd} {$serbatoio['unita_misura']} (Livello: {$newLevel}/{$serbatoio['capacita_totale']})", 
                            $_SESSION['user_id']);
                    }
                } else {
                    // Log warning se serbatoio pieno
                    log_action('tank_overflow_warning', 
                        "ATTENZIONE: Serbatoio '{$serbatoio['nome']}' raggiungerebbe capacità massima. Riempimento non automatico.", 
                        $_SESSION['user_id']);
                }
            }
            
            // Aggiorna giacenza nel database (magazzino)
            $currentStock = db_get_value("SELECT quantita_attuale FROM magazzino WHERE codice_cer_id = ?", [$cerId], 'i');
            $currentStock = $currentStock ? floatval($currentStock) : 0;
            $newStock = $currentStock + $quantity;
            
            // Aggiorna o inserisci record magazzino
            $existingStock = db_get_row("SELECT id FROM magazzino WHERE codice_cer_id = ?", [$cerId], 'i');
            
            if ($existingStock) {
                // Aggiorna record esistente
                db_update('magazzino', [
                    'quantita_attuale' => $newStock,
                    'peso_attuale_kg' => $newStock * ($cerCode['fattore_conversione'] ?? 1.0),
                    'data_ultimo_aggiornamento' => date('Y-m-d H:i:s'),
                    'operatore_id' => $_SESSION['user_id'] ?? 1
                ], 'codice_cer_id = ?', [$cerId]);
            } else {
                // Inserisci nuovo record
                db_insert('magazzino', [
                    'codice_cer_id' => $cerId,
                    'quantita_attuale' => $newStock,
                    'peso_attuale_kg' => $newStock * ($cerCode['fattore_conversione'] ?? 1.0),
                    'data_ultimo_aggiornamento' => date('Y-m-d H:i:s'),
                    'operatore_id' => $_SESSION['user_id'] ?? 1
                ]);
            }
            
            // Log action
            log_action('cer_quantity_saved', 
                "Registrata quantità {$quantity} {$cerCode['unita_misura']} per CER {$cerCode['codice_cer']} - Veicolo ID: {$vehicleId} - Nuova giacenza: {$newStock}", 
                $_SESSION['user_id']);
            
            $response = [
                'success' => true,
                'message' => "Quantità registrata: {$quantity} {$cerCode['unita_misura']}",
                'movimento_id' => $movimentoId,
                'bonifica_id' => $bonifica['id'],
                'new_stock' => $newStock
            ];
            break;
            
        case 'get_tanks_for_discharge':
            // Get tanks with CER codes that have content to discharge
            $query = "
                SELECT 
                    s.id,
                    s.nome,
                    s.codice_cer,
                    s.livello_attuale,
                    s.capacita_totale,
                    s.unita_misura,
                    s.stato,
                    cer.descrizione as descrizione_cer,
                    cer.categoria as categoria_cer
                FROM serbatoi s
                LEFT JOIN codici_cer cer ON s.codice_cer = cer.codice_cer
                WHERE s.livello_attuale > 0 
                AND s.codice_cer IS NOT NULL 
                AND s.codice_cer != ''
                AND s.stato = 'attivo'
                ORDER BY s.livello_attuale DESC, s.nome ASC
            ";
            
            $tanks = db_get_rows($query);
            
            if ($tanks === false) {
                throw new Exception('Errore nel caricamento serbatoi');
            }
            
            $response = [
                'success' => true,
                'tanks' => $tanks,
                'message' => count($tanks) . ' serbatoi disponibili per scarico'
            ];
            break;
            
        case 'process_discharge':
            $tankId = (int)($_POST['tank_id'] ?? 0);
            $quantity = floatval($_POST['quantity'] ?? 0);
            $dischargeDate = $_POST['discharge_date'] ?? date('Y-m-d');
            $transporter = trim($_POST['transporter'] ?? '');
            $vehiclePlate = trim($_POST['vehicle_plate'] ?? '');
            $docNumber = trim($_POST['doc_number'] ?? '');
            $destination = trim($_POST['destination'] ?? '');
            $notes = trim($_POST['notes'] ?? '');
            
            if ($tankId <= 0 || $quantity <= 0 || empty($transporter) || empty($vehiclePlate) || empty($docNumber) || empty($destination)) {
                throw new Exception('Parametri non validi');
            }
            
            // Get tank info
            $tank = db_get_row("SELECT * FROM serbatoi WHERE id = ?", [$tankId], 'i');
            if (!$tank) {
                throw new Exception('Serbatoio non trovato');
            }
            
            if ($tank['livello_attuale'] < $quantity) {
                throw new Exception('Quantità di scarico supera il livello disponibile');
            }
            
            // Get CER code info
            $cerCode = db_get_row("SELECT * FROM codici_cer WHERE codice_cer = ?", [$tank['codice_cer']], 's');
            if (!$cerCode) {
                throw new Exception('Codice CER non trovato');
            }
            
            // Start transaction
            db_query("START TRANSACTION");
            
            try {
                // Update tank level
                $newLevel = $tank['livello_attuale'] - $quantity;
                $updateResult = db_update('serbatoi', [
                    'livello_attuale' => $newLevel,
                    'data_ultima_misurazione' => date('Y-m-d'),
                    'operatore_id' => $_SESSION['user_id'] ?? 1
                ], 'id = ?', [$tankId]);
                
                if (!$updateResult) {
                    throw new Exception('Errore nell\'aggiornamento livello serbatoio');
                }
                
                // Register tank movement
                $tankMovement = [
                    'serbatoio_id' => $tankId,
                    'tipo_movimento' => 'scarico',
                    'quantita' => $quantity,
                    'data_movimento' => $dischargeDate,
                    'operatore_id' => $_SESSION['user_id'] ?? 1,
                    'note' => "Scarico serbatoio - Trasportatore: {$transporter}, Targa: {$vehiclePlate}, Destinazione: {$destination}"
                ];
                
                $tankMovementId = db_insert('movimenti_serbatoi', $tankMovement);
                if (!$tankMovementId) {
                    throw new Exception('Errore nella registrazione movimento serbatoio');
                }
                
                // Register CER waste movement
                $wasteMovement = [
                    'codice_cer_id' => $cerCode['id'],
                    'tipo_movimento' => 'scarico',
                    'quantita' => $quantity,
                    'peso_kg' => $quantity, // Assume 1:1 conversion for simplicity
                    'data_movimento' => $dischargeDate,
                    'operatore_id' => $_SESSION['user_id'] ?? 1,
                    'note' => "Scarico serbatoio {$tank['nome']} - Trasportatore: {$transporter}, Targa: {$vehiclePlate}, Doc: {$docNumber}, Destinazione: {$destination}",
                    'stato' => 'registrato',
                    'trasportatore' => $transporter,
                    'targa_automezzo' => $vehiclePlate,
                    'numero_documento' => $docNumber,
                    'destinazione' => $destination,
                    // Nuovi campi ministeriali
                    'stato_fisico' => 'S', // Default: solido per autodemolizioni
                    'caratteristiche_hp' => $cerCode['categoria'] === 'pericoloso' ? 'HP' : null,
                    'tipo_carico' => null, // Non applicabile per scarico
                    'tipo_scarico' => 'aT', // Default: a terzi
                    'destinato_a' => 'R1', // Default: recupero
                    'peso_verificato' => $quantity,
                    'respingimento_tipo' => null,
                    'respingimento_quantita' => null,
                    'respingimento_causale' => null,
                    'esito_conferimento' => 'Conferito',
                    'data_conferimento' => $dischargeDate,
                    'ente_id' => null // Da implementare se necessario
                ];
                
                $wasteMovementId = db_insert('movimenti_rifiuti', $wasteMovement);
                if (!$wasteMovementId) {
                    throw new Exception('Errore nella registrazione movimento rifiuti');
                }
                
                // Commit transaction
                db_query("COMMIT");
                
                // Log action
                log_action('tank_discharge_processed', 
                    "Scarico serbatoio '{$tank['nome']}': -{$quantity} {$tank['unita_misura']} (Livello: {$newLevel}/{$tank['capacita_totale']}) - Trasportatore: {$transporter}", 
                    $_SESSION['user_id']);
                
                $response = [
                    'success' => true,
                    'message' => "Scarico registrato con successo: {$quantity} {$tank['unita_misura']}",
                    'tank_movement_id' => $tankMovementId,
                    'waste_movement_id' => $wasteMovementId,
                    'new_level' => $newLevel
                ];
                
            } catch (Exception $e) {
                // Rollback transaction
                db_query("ROLLBACK");
                throw $e;
            }
            break;
            
            $response = [
                'success' => true,
                'message' => 'Quantità registrata con successo',
                'movimento_id' => $movimentoId,
                'cer_code' => $cerCode['codice_cer'],
                'quantity' => $quantity,
                'weight' => $weight
            ];
            break;
            
        case 'complete_bonifica':
            $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
            $completedCodes = json_decode($_POST['completed_codes'] ?? '[]', true);
            $quantities = json_decode($_POST['quantities'] ?? '{}', true);
            
            if ($vehicleId <= 0 || empty($completedCodes)) {
                throw new Exception('Parametri non validi per completamento bonifica');
            }
            
            // Update bonifica status
            $bonifica = db_get_row("SELECT * FROM bonifiche WHERE veicolo_id = ?", [$vehicleId], 'i');
            if (!$bonifica) {
                throw new Exception('Record bonifica non trovato');
            }
            
            // Calculate totals
            $totalQuantity = 0;
            $totalWeight = 0;
            $pericolosiCount = 0;
            
            foreach ($quantities as $cerId => $data) {
                $totalQuantity += $data['quantity'];
                $totalWeight += $data['weight'];
                
                // Check if dangerous
                $cerCode = db_get_row("SELECT categoria FROM codici_cer WHERE id = ?", [$cerId], 'i');
                if ($cerCode && $cerCode['categoria'] === 'pericoloso') {
                    $pericolosiCount++;
                }
            }
            
            // Update bonifica with completion data (only existing columns)
            $updateData = [
                'stato_bonifica' => 'Completata',
                'completata' => 1,
                'note_aggiuntive' => "Bonifica CER completata con " . count($completedCodes) . " codici. Totale peso: {$totalWeight} kg. Rifiuti pericolosi: {$pericolosiCount}. Quantità totale: {$totalQuantity}"
            ];
            
            $updateResult = db_update('bonifiche', $updateData, 'id = ?', [$bonifica['id']]);
            
            if (!$updateResult) {
                throw new Exception('Errore nell\'aggiornamento bonifica');
            }
            
            // Update vehicle status
            db_update('veicoli', ['stato' => 'bonificato'], 'id = ?', [$vehicleId]);
            
            // Log completion
            log_action('bonifica_completed_cer', 
                "Bonifica CER completata per veicolo ID: {$vehicleId}. Codici: " . implode(', ', $completedCodes) . ". Peso totale: {$totalWeight} kg", 
                $_SESSION['user_id']);
            
            $response = [
                'success' => true,
                'message' => 'Bonifica completata con successo!',
                'total_codes' => count($completedCodes),
                'total_weight' => $totalWeight,
                'pericolosi_count' => $pericolosiCount,
                'redirect' => '../pages/dashboard.php?success=bonifica_completed'
            ];
            break;
            
        case 'get_cer_summary':
            $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
            
            if ($vehicleId <= 0) {
                throw new Exception('Vehicle ID non valido');
            }
            
            // Get bonifica summary
            $bonifica = db_get_row("SELECT * FROM bonifiche WHERE veicolo_id = ?", [$vehicleId], 'i');
            
            // Get movements for this vehicle
            $movements = db_get_rows("
                SELECT 
                    mr.*,
                    cer.codice_cer,
                    cer.descrizione,
                    cer.categoria,
                    cer.unita_misura
                FROM movimenti_rifiuti mr
                JOIN codici_cer cer ON mr.codice_cer_id = cer.id
                WHERE mr.veicolo_id = ? AND mr.tipo_movimento = 'carico'
                ORDER BY mr.data_creazione DESC
            ", [$vehicleId], 'i');
            
            // Calculate totals from movements
            $totalWeight = 0;
            $totalQuantity = 0;
            foreach ($movements as $movement) {
                $totalWeight += floatval($movement['peso_kg'] ?? 0);
                $totalQuantity += floatval($movement['quantita'] ?? 0);
            }
            
            $response = [
                'success' => true,
                'bonifica' => $bonifica,
                'movements' => $movements ?: [],
                'summary' => [
                    'total_movements' => count($movements ?: []),
                    'total_weight' => $totalWeight,
                    'total_quantity' => $totalQuantity,
                    'completion_date' => $bonifica['data_modifica'] ?? null
                ]
            ];
            break;
            
        case 'search_vehicles':
            $searchTerm = trim($_POST['search'] ?? '');
            $vehicles = [];
            
            if (strlen($searchTerm) >= 2) {
                // Search vehicles by targa, telaio, marca, modello, or proprietario
                $query = "SELECT v.id, v.targa, v.telaio, v.marca, v.modello, v.proprietario, v.stato, v.data_creazione
                         FROM veicoli v 
                         WHERE (v.targa LIKE ? OR v.telaio LIKE ? OR v.marca LIKE ? OR v.modello LIKE ? OR v.proprietario LIKE ?)
                         ORDER BY 
                           CASE WHEN v.targa LIKE ? THEN 1 
                                WHEN v.telaio LIKE ? THEN 2 
                                ELSE 3 END,
                           v.data_creazione DESC 
                         LIMIT 10";
                
                $searchPattern = "%$searchTerm%";
                $exactPattern = "$searchTerm%";
                
                $vehicles = db_get_rows($query, [
                    $searchPattern, $searchPattern, $searchPattern, $searchPattern, $searchPattern,
                    $exactPattern, $exactPattern
                ], 'sssssss');
                
                // Add bonifica status for each vehicle
                foreach ($vehicles as &$v) {
                    $bonificaStatus = db_get_row("SELECT stato_bonifica FROM bonifiche WHERE veicolo_id = ?", [$v['id']], 'i');
                    $v['stato_bonifica'] = $bonificaStatus['stato_bonifica'] ?? 'Da Iniziare';
                }
            }
            
            $response = ['success' => true, 'vehicles' => $vehicles];
            break;
            
        case 'get_all_vehicles':
            try {
                // Get ALL vehicles regardless of status for bonifica CER
                $query = "SELECT v.id, v.targa, v.telaio, v.marca, v.modello, v.proprietario, v.stato, v.data_creazione
                         FROM veicoli v 
                         ORDER BY v.data_creazione DESC";
                
                $vehicles = db_get_rows($query);
                
                // Add bonifica status for each vehicle
                foreach ($vehicles as &$v) {
                    $bonificaStatus = db_get_row("SELECT stato_bonifica FROM bonifiche WHERE veicolo_id = ?", [$v['id']], 'i');
                    $v['stato_bonifica'] = $bonificaStatus['stato_bonifica'] ?? 'Da Iniziare';
                }
                
                $response = [
                    'success' => true, 
                    'vehicles' => $vehicles,
                    'count' => count($vehicles)
                ];
                
            } catch (Exception $e) {
                error_log("Errore get_all_vehicles CER: " . $e->getMessage());
                $response = [
                    'success' => false, 
                    'message' => 'Errore database: ' . $e->getMessage(),
                    'vehicles' => []
                ];
            }
            break;
            
        case 'admin_add_cer':
            // Admin has full access - no restrictions for now
            // Future: add role-based restrictions for segreteria
            
            $codice = trim($_POST['codice'] ?? '');
            $descrizione = trim($_POST['descrizione'] ?? '');
            $categoria = $_POST['categoria'] ?? 'non_pericoloso';
            $unitaMisura = $_POST['unita_misura'] ?? 'kg';
            
            if (empty($codice) || empty($descrizione)) {
                throw new Exception('Codice e descrizione sono obbligatori');
            }
            
            // Check if code already exists
            $existing = db_get_row("SELECT id FROM codici_cer WHERE codice_cer = ?", [$codice], 's');
            if ($existing) {
                throw new Exception('Codice CER già esistente');
            }
            
            // Insert new CER code
            $cerData = [
                'codice_cer' => $codice,
                'descrizione' => $descrizione,
                'categoria' => $categoria,
                'unita_misura' => $unitaMisura,
                'attivo' => true,
                'creato_da' => $_SESSION['user_id']
            ];
            
            $cerId = db_insert('codici_cer', $cerData);
            
            if (!$cerId) {
                throw new Exception('Errore nell\'inserimento codice CER');
            }
            
            // Initialize magazzino entry
            db_insert('magazzino', [
                'codice_cer_id' => $cerId,
                'quantita_attuale' => 0,
                'peso_attuale_kg' => 0
            ]);
            
            // Log action
            log_action('cer_code_added', "Aggiunto codice CER: {$codice} - {$descrizione}", $_SESSION['user_id']);
            
            $response = [
                'success' => true,
                'message' => 'Codice CER aggiunto con successo',
                'cer_id' => $cerId,
                'codice' => $codice
            ];
            break;
            
        case 'admin_update_cer':
            // Admin has full access - no restrictions for now
            // Future: add role-based restrictions for segretaria
            
            $cerId = (int)($_POST['cer_id'] ?? 0);
            $descrizione = trim($_POST['descrizione'] ?? '');
            $categoria = $_POST['categoria'] ?? '';
            $unitaMisura = $_POST['unita_misura'] ?? '';
            $attivo = ($_POST['attivo'] === '1' || $_POST['attivo'] === 'true' || $_POST['attivo'] === true);
            
            if ($cerId <= 0 || empty($descrizione)) {
                throw new Exception('Parametri non validi');
            }
            
            $updateData = [
                'descrizione' => $descrizione,
                'categoria' => $categoria,
                'unita_misura' => $unitaMisura,
                'attivo' => $attivo
            ];
            
            $result = db_update('codici_cer', $updateData, 'id = ?', [$cerId]);
            
            if (!$result) {
                throw new Exception('Errore nell\'aggiornamento codice CER');
            }
            
            // Log action
            log_action('cer_code_updated', "Aggiornato codice CER ID: {$cerId}", $_SESSION['user_id']);
            
            $response = [
                'success' => true,
                'message' => 'Codice CER aggiornato con successo'
            ];
            break;
            
        case 'admin_delete_cer':
            // Admin has full access - no restrictions for now
            // Future: add role-based restrictions for segretaria
            
            $cerId = (int)($_POST['cer_id'] ?? 0);
            
            if ($cerId <= 0) {
                throw new Exception('ID codice CER non valido');
            }
            
            // Check if CER is used in movements
            $movements = db_get_row("SELECT COUNT(*) as count FROM movimenti_rifiuti WHERE codice_cer_id = ?", [$cerId], 'i');
            
            if ($movements && $movements['count'] > 0) {
                // Don't delete, just deactivate
                db_update('codici_cer', ['attivo' => false], 'id = ?', [$cerId]);
                $message = 'Codice CER disattivato (aveva movimenti registrati)';
            } else {
                // Safe to delete
                db_query("DELETE FROM magazzino WHERE codice_cer_id = ?", [$cerId], 'i');
                db_query("DELETE FROM materiali_cer_mapping WHERE codice_cer_id = ?", [$cerId], 'i');
                db_query("DELETE FROM codici_cer WHERE id = ?", [$cerId], 'i');
                $message = 'Codice CER eliminato definitivamente';
            }
            
            // Log action
            log_action('cer_code_deleted', "Eliminato/disattivato codice CER ID: {$cerId}", $_SESSION['user_id']);
            
            $response = [
                'success' => true,
                'message' => $message
            ];
            break;
            
        case 'get_cer_codes_admin':
            // Admin has full access - no restrictions for now
            // Future: add role-based restrictions for segretaria
            
            // Get all CER codes with extended info for admin
            $query = "
                SELECT 
                    cer.id,
                    cer.codice_cer,
                    cer.descrizione,
                    cer.categoria,
                    cer.unita_misura,
                    cer.attivo,
                    cer.note,
                    cer.data_creazione,
                    COALESCE(m.quantita_attuale, 0) as quantita_attuale,
                    COALESCE(m.peso_attuale_kg, 0) as peso_attuale_kg,
                    (SELECT COUNT(*) FROM movimenti_rifiuti mr WHERE mr.codice_cer_id = cer.id) as totale_movimenti,
                    u.nome as creato_da_nome,
                    u.cognome as creato_da_cognome
                FROM codici_cer cer
                LEFT JOIN magazzino m ON cer.id = m.codice_cer_id
                LEFT JOIN utenti u ON cer.creato_da = u.id
                ORDER BY cer.categoria DESC, cer.codice_cer ASC
            ";
            
            $codes = db_get_rows($query);
            
            if ($codes === false) {
                throw new Exception('Errore nel caricamento codici CER per admin');
            }
            
            $response = [
                'success' => true,
                'codes' => $codes,
                'message' => count($codes) . ' codici CER caricati per amministrazione'
            ];
            break;

        // ===== ENTI MANAGEMENT =====
        
        case 'get_enti_admin':
            // Admin has full access to enti management
            
            // Get all enti with statistics
            $query = "
                SELECT 
                    e.*,
                    (SELECT COUNT(*) FROM movimenti_serbatoi ms WHERE ms.ente_svuotamento = e.nome) as totale_movimenti
                FROM enti e
                ORDER BY e.nome ASC
            ";
            
            $enti = db_get_rows($query);
            
            if ($enti === false) {
                throw new Exception('Errore nel caricamento enti');
            }
            
            // Calculate statistics
            $stats = [
                'total' => count($enti),
                'trasportatori' => count(array_filter($enti, function($e) { return $e['tipo'] === 'trasportatore'; })),
                'destinazioni' => count(array_filter($enti, function($e) { return $e['tipo'] === 'destinazione'; })),
                'attivi' => count(array_filter($enti, function($e) { return $e['attivo']; }))
            ];
            
            $response = [
                'success' => true,
                'enti' => $enti,
                'stats' => $stats,
                'message' => count($enti) . ' enti caricati'
            ];
            break;
            
        case 'admin_add_ente':
            // Admin has full access to enti management
            
            $nome = trim($_POST['nome'] ?? '');
            $tipo = $_POST['tipo'] ?? '';
            $partitaIva = trim($_POST['partita_iva'] ?? '');
            $codiceFiscale = trim($_POST['codice_fiscale'] ?? '');
            $telefono = trim($_POST['telefono'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $indirizzo = trim($_POST['indirizzo'] ?? '');
            $cap = trim($_POST['cap'] ?? '');
            $citta = trim($_POST['citta'] ?? '');
            $numeroAutorizzazione = trim($_POST['numero_autorizzazione'] ?? '');
            $certificatoTrasportatore = trim($_POST['certificato_trasportatore'] ?? '');
            $note = trim($_POST['note'] ?? '');
            $attivo = ($_POST['attivo'] === '1' || $_POST['attivo'] === 'true' || $_POST['attivo'] === true);
            
            if (empty($nome) || empty($tipo)) {
                throw new Exception('Nome e tipo sono obbligatori');
            }
            
            // Check if ente already exists
            $existing = db_get_row("SELECT id FROM enti WHERE nome = ?", [$nome], 's');
            if ($existing) {
                throw new Exception('Ente già esistente con questo nome');
            }
            
            // Insert new ente
            $enteData = [
                'nome' => $nome,
                'tipo' => $tipo,
                'partita_iva' => $partitaIva ?: null,
                'codice_fiscale' => $codiceFiscale ?: null,
                'telefono' => $telefono ?: null,
                'email' => $email ?: null,
                'indirizzo' => $indirizzo ?: null,
                'cap' => $cap ?: null,
                'citta' => $citta ?: null,
                'numero_autorizzazione' => $numeroAutorizzazione ?: null,
                'certificato_trasportatore' => $certificatoTrasportatore ?: null,
                'note' => $note ?: null,
                'attivo' => $attivo,
                'creato_da' => $_SESSION['user_id']
            ];
            
            $enteId = db_insert('enti', $enteData);
            
            if (!$enteId) {
                throw new Exception('Errore nell\'inserimento ente');
            }
            
            // Log action
            log_action('ente_added', "Aggiunto ente: {$nome} ({$tipo})", $_SESSION['user_id']);
            
            $response = [
                'success' => true,
                'message' => 'Ente aggiunto con successo',
                'ente_id' => $enteId,
                'nome' => $nome
            ];
            break;
            
        case 'admin_update_ente':
            // Admin has full access to enti management
            
            $enteId = (int)($_POST['ente_id'] ?? 0);
            $nome = trim($_POST['nome'] ?? '');
            $tipo = $_POST['tipo'] ?? '';
            $partitaIva = trim($_POST['partita_iva'] ?? '');
            $codiceFiscale = trim($_POST['codice_fiscale'] ?? '');
            $telefono = trim($_POST['telefono'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $indirizzo = trim($_POST['indirizzo'] ?? '');
            $cap = trim($_POST['cap'] ?? '');
            $citta = trim($_POST['citta'] ?? '');
            $numeroAutorizzazione = trim($_POST['numero_autorizzazione'] ?? '');
            $certificatoTrasportatore = trim($_POST['certificato_trasportatore'] ?? '');
            $note = trim($_POST['note'] ?? '');
            $attivo = ($_POST['attivo'] === '1' || $_POST['attivo'] === 'true' || $_POST['attivo'] === true);
            
            if ($enteId <= 0 || empty($nome) || empty($tipo)) {
                throw new Exception('Parametri non validi');
            }
            
            // Check if name already exists for different ente
            $existing = db_get_row("SELECT id FROM enti WHERE nome = ? AND id != ?", [$nome, $enteId], 'si');
            if ($existing) {
                throw new Exception('Nome già utilizzato da un altro ente');
            }
            
            $updateData = [
                'nome' => $nome,
                'tipo' => $tipo,
                'partita_iva' => $partitaIva ?: null,
                'codice_fiscale' => $codiceFiscale ?: null,
                'telefono' => $telefono ?: null,
                'email' => $email ?: null,
                'indirizzo' => $indirizzo ?: null,
                'cap' => $cap ?: null,
                'citta' => $citta ?: null,
                'numero_autorizzazione' => $numeroAutorizzazione ?: null,
                'certificato_trasportatore' => $certificatoTrasportatore ?: null,
                'note' => $note ?: null,
                'attivo' => $attivo
            ];
            
            $result = db_update('enti', $updateData, 'id = ?', [$enteId]);
            
            if (!$result) {
                throw new Exception('Errore nell\'aggiornamento ente');
            }
            
            // Log action
            log_action('ente_updated', "Aggiornato ente ID: {$enteId}", $_SESSION['user_id']);
            
            $response = [
                'success' => true,
                'message' => 'Ente aggiornato con successo'
            ];
            break;
            
        case 'admin_delete_ente':
            // Admin has full access to enti management
            
            $enteId = (int)($_POST['ente_id'] ?? 0);
            
            if ($enteId <= 0) {
                throw new Exception('ID ente non valido');
            }
            
            // Get ente info for logging
            $ente = db_get_row("SELECT nome, tipo FROM enti WHERE id = ?", [$enteId], 'i');
            if (!$ente) {
                throw new Exception('Ente non trovato');
            }
            
            // Check if ente is used in movements
            $movements = db_get_row("SELECT COUNT(*) as count FROM movimenti_serbatoi WHERE ente_svuotamento = ?", [$ente['nome']], 's');
            
            if ($movements && $movements['count'] > 0) {
                // Don't delete, just deactivate
                db_update('enti', ['attivo' => false], 'id = ?', [$enteId]);
                $message = 'Ente disattivato (aveva movimenti registrati)';
            } else {
                // Safe to delete
                db_query("DELETE FROM enti WHERE id = ?", [$enteId], 'i');
                $message = 'Ente eliminato definitivamente';
            }
            
            // Log action
            log_action('ente_deleted', "Eliminato/disattivato ente: {$ente['nome']} ({$ente['tipo']})", $_SESSION['user_id']);
            
            $response = [
                'success' => true,
                'message' => $message
            ];
            break;

        case 'get_enti_for_svuotamento':
            // Get active enti for svuotamento modal
            $query = "
                SELECT id, nome, tipo, numero_autorizzazione, certificato_trasportatore
                FROM enti 
                WHERE attivo = TRUE 
                AND tipo IN ('trasportatore', 'destinazione')
                ORDER BY tipo, nome
            ";
            
            $enti = db_get_rows($query);
            
            if ($enti === false) {
                throw new Exception('Errore nel caricamento enti');
            }
            
            $response = [
                'success' => true,
                'enti' => $enti,
                'message' => count($enti) . ' enti caricati per svuotamento'
            ];
            break;
            
        case 'get_weekly_summary':
            // Admin has full access - segreteria will be restricted later
            // Future: add role-based restrictions for segretaria
            
            $startDate = $_POST['start_date'] ?? date('Y-m-d', strtotime('monday this week'));
            $endDate = $_POST['end_date'] ?? date('Y-m-d', strtotime('sunday this week'));
            
            // Get weekly movements summary
            $movements = db_get_rows("
                SELECT 
                    mr.*,
                    cer.codice_cer,
                    cer.descrizione as descrizione_cer,
                    cer.categoria as categoria_cer,
                    cer.unita_misura,
                    v.targa,
                    v.marca,
                    v.modello,
                    u.nome as operatore_nome,
                    u.cognome as operatore_cognome
                FROM movimenti_rifiuti mr
                JOIN codici_cer cer ON mr.codice_cer_id = cer.id
                LEFT JOIN veicoli v ON mr.veicolo_id = v.id
                LEFT JOIN utenti u ON mr.operatore_id = u.id
                WHERE mr.data_movimento BETWEEN ? AND ?
                ORDER BY mr.data_movimento DESC, mr.numero_registro DESC
            ", [$startDate, $endDate], 'ss');
            
            // Calculate totals
            $totals = [
                'carico_count' => 0,
                'carico_peso' => 0,
                'scarico_count' => 0,
                'scarico_peso' => 0
            ];
            
            foreach ($movements as $movement) {
                if ($movement['tipo_movimento'] === 'carico') {
                    $totals['carico_count']++;
                    $totals['carico_peso'] += floatval($movement['peso_kg']);
                } else {
                    $totals['scarico_count']++;
                    $totals['scarico_peso'] += floatval($movement['peso_kg']);
                }
            }
            
            $response = [
                'success' => true,
                'summary' => [
                    'movements' => $movements ?: [],
                    'totals' => $totals,
                    'period' => [
                        'start' => $startDate,
                        'end' => $endDate
                    ]
                ]
            ];
            break;
            
        case 'get_recent_movements':
            // Admin has full access - segreteria will be restricted later  
            // Future: add role-based restrictions for segretaria
            
            $typeFilter = $_POST['type_filter'] ?? '';
            $limit = (int)($_POST['limit'] ?? 50);
            
            // Build query with optional filter
            $whereClause = '';
            $params = [];
            $types = '';
            
            if (!empty($typeFilter)) {
                $whereClause = 'WHERE mr.tipo_movimento = ?';
                $params[] = $typeFilter;
                $types = 's';
            }
            
            $query = "
                SELECT 
                    mr.*,
                    cer.codice_cer,
                    cer.descrizione as descrizione_cer,
                    cer.categoria as categoria_cer,
                    cer.unita_misura,
                    v.targa,
                    v.marca,
                    v.modello,
                    u.nome as operatore_nome,
                    u.cognome as operatore_cognome
                FROM movimenti_rifiuti mr
                JOIN codici_cer cer ON mr.codice_cer_id = cer.id
                LEFT JOIN veicoli v ON mr.veicolo_id = v.id
                LEFT JOIN utenti u ON mr.operatore_id = u.id
                {$whereClause}
                ORDER BY mr.data_movimento DESC, mr.data_creazione DESC
                LIMIT {$limit}
            ";
            
            if (!empty($params)) {
                $movements = db_get_rows($query, $params, $types);
            } else {
                $movements = db_get_rows($query);
            }
            
            if ($movements === false) {
                throw new Exception('Errore nel caricamento movimenti recenti');
            }
            
            $response = [
                'success' => true,
                'movements' => $movements ?: [],
                'message' => count($movements ?: []) . ' movimenti caricati'
            ];
            break;
            
        case 'get_radiated_vehicles':
            // Get vehicles with status 'radiato' for bonifica
            $query = "
                SELECT 
                    v.id,
                    v.targa,
                    v.telaio,
                    v.marca,
                    v.modello,
                    v.proprietario,
                    v.stato,
                    v.data_registrazione,
                    v.data_radiazione
                FROM veicoli v
                WHERE v.stato = 'radiato'
                ORDER BY v.data_radiazione DESC, v.data_registrazione DESC
                LIMIT 50
            ";
            
            $vehicles = db_get_rows($query);
            
            if ($vehicles === false) {
                throw new Exception('Errore nel caricamento veicoli radiati');
            }
            
            $response = [
                'success' => true,
                'vehicles' => $vehicles ?: [],
                'message' => count($vehicles ?: []) . ' veicoli radiati trovati'
            ];
            break;
            
        case 'search_vehicles':
            $query = trim($_POST['query'] ?? '');
            
            if (strlen($query) < 2) {
                throw new Exception('Query di ricerca troppo corta');
            }
            
            // Search across all vehicles regardless of status
            $searchQuery = "
                SELECT 
                    v.id,
                    v.targa,
                    v.telaio,
                    v.marca,
                    v.modello,
                    v.proprietario,
                    v.stato,
                    v.data_registrazione,
                    v.data_radiazione
                FROM veicoli v
                WHERE 
                    v.targa LIKE ? OR
                    v.telaio LIKE ? OR
                    v.marca LIKE ? OR
                    v.modello LIKE ? OR
                    v.proprietario LIKE ?
                ORDER BY 
                    CASE 
                        WHEN v.stato = 'radiato' THEN 1
                        ELSE 2
                    END,
                    v.data_registrazione DESC
                LIMIT 20
            ";
            
            $searchTerm = "%{$query}%";
            $vehicles = db_get_rows($searchQuery, [
                $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm
            ], 'sssss');
            
            if ($vehicles === false) {
                throw new Exception('Errore nella ricerca veicoli');
            }
            
            $response = [
                'success' => true,
                'vehicles' => $vehicles ?: [],
                'message' => count($vehicles ?: []) . ' veicoli trovati per "' . htmlspecialchars($query) . '"'
            ];
            break;
            
        case 'generate_carico_pdf':
            require_once '../includes/registro_pdf_functions.php';
            
            // Debug: verifica dati di input
            error_log("DEBUG generate_carico_pdf: POST data = " . json_encode($_POST));
            
            // Gestione settimana specifica o periodo automatico
            if (!empty($_POST['data_inizio']) && !empty($_POST['data_fine'])) {
                // Settimana specifica selezionata dall'utente
                $startDate = $_POST['data_inizio'];
                $endDate = $_POST['data_fine'];
                $periodo = calcolaPeriodoSettimana('carico', $startDate, $endDate);
                $numeroProgressivo = $periodo['numero_progressivo'];
                $anno = $periodo['anno'];
            } else {
                // Periodo automatico (per compatibilità)
                $periodo = calcolaPeriodoAutomatico('carico');
                $startDate = $periodo['data_inizio'];
                $endDate = $periodo['data_fine'];
                $numeroProgressivo = $periodo['numero_progressivo'];
                $anno = $periodo['anno'];
            }
            
            // Debug: verifica periodo calcolato
            error_log("DEBUG generate_carico_pdf: periodo = " . json_encode($periodo));
            
            // Get carico movements for the period
            $movements = getMovimentiPeriodo('carico', $startDate, $endDate);
            
            // Debug: verifica movimenti trovati
            error_log("DEBUG generate_carico_pdf: movimenti trovati = " . count($movements ?: []));
            if ($movements && count($movements) > 0) {
                error_log("DEBUG generate_carico_pdf: primo movimento = " . json_encode($movements[0]));
            }
            
            if ($movements === false) {
                throw new Exception('Errore nel caricamento movimenti di carico');
            }
            
            // Generate PDF conforme DM 59/2023
            $pdfContent = generateCaricoPDF($movements, $startDate, $endDate, $numeroProgressivo, $anno);
            
            // Registra la generazione nel database solo se non esiste già
            if (!isset($periodo['esistente']) || !$periodo['esistente']) {
                $operatoreId = $_SESSION['user_id'] ?? null;
                registraGenerazionePDF('carico', $startDate, $endDate, $numeroProgressivo, $anno, null, $operatoreId, 'Generazione settimana specifica');
            }
            
            // Set headers for PDF download
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="Registro_Carico_' . $startDate . '_' . $endDate . '.pdf"');
            header('Content-Length: ' . strlen($pdfContent));
            
            echo $pdfContent;
            exit;
            
        case 'generate_scarico_pdf':
            require_once '../includes/registro_pdf_functions.php';
            
            // Gestione settimana specifica o periodo automatico
            if (!empty($_POST['data_inizio']) && !empty($_POST['data_fine'])) {
                // Settimana specifica selezionata dall'utente
                $startDate = $_POST['data_inizio'];
                $endDate = $_POST['data_fine'];
                $periodo = calcolaPeriodoSettimana('scarico', $startDate, $endDate);
                $numeroProgressivo = $periodo['numero_progressivo'];
                $anno = $periodo['anno'];
            } else {
                // Periodo automatico (per compatibilità)
                $periodo = calcolaPeriodoAutomatico('scarico');
                $startDate = $periodo['data_inizio'];
                $endDate = $periodo['data_fine'];
                $numeroProgressivo = $periodo['numero_progressivo'];
                $anno = $periodo['anno'];
            }
            
            // Get scarico movements for the period
            $movements = getMovimentiPeriodo('scarico', $startDate, $endDate);
            
            if ($movements === false) {
                throw new Exception('Errore nel caricamento movimenti di scarico');
            }
            
            // Generate PDF conforme DM 59/2023
            $pdfContent = generateScaricoPDF($movements, $startDate, $endDate, $numeroProgressivo, $anno);
            
            // Registra la generazione nel database solo se non esiste già
            if (!isset($periodo['esistente']) || !$periodo['esistente']) {
                $operatoreId = $_SESSION['user_id'] ?? null;
                registraGenerazionePDF('scarico', $startDate, $endDate, $numeroProgressivo, $anno, null, $operatoreId, 'Generazione settimana specifica');
            }
            
            // Set headers for PDF download
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="Registro_Scarico_' . $startDate . '_' . $endDate . '.pdf"');
            header('Content-Length: ' . strlen($pdfContent));
            
            echo $pdfContent;
            exit;
            
        case 'generate_dettaglio_carico_pdf':
            require_once '../includes/registro_pdf_functions.php';
            
            // Gestione settimana specifica
            if (!empty($_POST['data_inizio']) && !empty($_POST['data_fine'])) {
                $startDate = $_POST['data_inizio'];
                $endDate = $_POST['data_fine'];
            } else {
                throw new Exception('Date non specificate per il dettaglio');
            }
            
            // Get carico movements for the period
            $movements = getMovimentiPeriodo('carico', $startDate, $endDate);
            
            if ($movements === false) {
                throw new Exception('Errore nel caricamento movimenti di carico');
            }
            
            // Generate PDF di dettaglio con tutti i movimenti
            $pdfContent = generateDettaglioCaricoPDF($movements, $startDate, $endDate);
            
            // Set headers for PDF download
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="Dettaglio_Movimenti_Carico_' . $startDate . '_' . $endDate . '.pdf"');
            header('Content-Length: ' . strlen($pdfContent));
            
            echo $pdfContent;
            exit;
            
        case 'generate_dettaglio_scarico_pdf':
            require_once '../includes/registro_pdf_functions.php';
            
            // Gestione settimana specifica
            if (!empty($_POST['data_inizio']) && !empty($_POST['data_fine'])) {
                $startDate = $_POST['data_inizio'];
                $endDate = $_POST['data_fine'];
            } else {
                throw new Exception('Date non specificate per il dettaglio');
            }
            
            // Get scarico movements for the period
            $movements = getMovimentiPeriodo('scarico', $startDate, $endDate);
            
            if ($movements === false) {
                throw new Exception('Errore nel caricamento movimenti di scarico');
            }
            
            // Generate PDF di dettaglio con tutti i movimenti
            $pdfContent = generateDettaglioScaricoPDF($movements, $startDate, $endDate);
            
            // Set headers for PDF download
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="Dettaglio_Movimenti_Scarico_' . $startDate . '_' . $endDate . '.pdf"');
            header('Content-Length: ' . strlen($pdfContent));
            
            echo $pdfContent;
            exit;
            
        case 'get_periodo_automatico':
            require_once '../includes/registro_pdf_functions.php';
            
            $tipo_registro = $_POST['tipo_registro'] ?? 'carico';
            $periodo = calcolaPeriodoAutomatico($tipo_registro);
            
            $response = [
                'success' => true,
                'periodo' => $periodo
            ];
            break;
            
        case 'get_statistiche_periodo':
            require_once '../includes/registro_pdf_functions.php';
            
            $startDate = $_POST['start_date'] ?? date('Y-m-d', strtotime('monday this week'));
            $endDate = $_POST['end_date'] ?? date('Y-m-d', strtotime('sunday this week'));
            
            $stats = getStatistichePeriodo($startDate, $endDate);
            
            $response = [
                'success' => true,
                'statistiche' => $stats
            ];
            break;
            
        case 'generate_ministerial_carico_pdf':
            require_once '../includes/registro_pdf_functions.php';
            
            // Gestione settimana specifica
            if (!empty($_POST['data_inizio']) && !empty($_POST['data_fine'])) {
                $startDate = $_POST['data_inizio'];
                $endDate = $_POST['data_fine'];
                $periodo = calcolaPeriodoSettimana('carico', $startDate, $endDate);
                $numeroProgressivo = $periodo['numero_progressivo'];
                $anno = $periodo['anno'];
            } else {
                throw new Exception('Date non specificate per il PDF ministeriale');
            }
            
            // Get carico movements for the period with enhanced data
            $movements = getMovimentiPeriodoMinisterial('carico', $startDate, $endDate);
            
            if ($movements === false) {
                throw new Exception('Errore nel caricamento movimenti di carico per PDF ministeriale');
            }
            
            // Generate PDF Ministeriale conforme DM 59/2023 con template PNG
            $pdfContent = generateMinisterialCaricoPDFWithTemplate($movements, $startDate, $endDate, $numeroProgressivo, $anno);
            
            // Set headers for PDF download
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="Registro_Ministeriale_Carico_' . $startDate . '_' . $endDate . '.pdf"');
            header('Content-Length: ' . strlen($pdfContent));
            
            echo $pdfContent;
            exit;
            
        case 'generate_ministerial_scarico_pdf':
            require_once '../includes/registro_pdf_functions.php';
            
            // Gestione settimana specifica
            if (!empty($_POST['data_inizio']) && !empty($_POST['data_fine'])) {
                $startDate = $_POST['data_inizio'];
                $endDate = $_POST['data_fine'];
                $periodo = calcolaPeriodoSettimana('scarico', $startDate, $endDate);
                $numeroProgressivo = $periodo['numero_progressivo'];
                $anno = $periodo['anno'];
            } else {
                throw new Exception('Date non specificate per il PDF ministeriale');
            }
            
            // Get scarico movements for the period with enhanced data
            $movements = getMovimentiPeriodoMinisterial('scarico', $startDate, $endDate);
            
            if ($movements === false) {
                throw new Exception('Errore nel caricamento movimenti di scarico per PDF ministeriale');
            }
            
            // Generate PDF Ministeriale conforme DM 59/2023 con template PNG
            $pdfContent = generateMinisterialScaricoPDFWithTemplate($movements, $startDate, $endDate, $numeroProgressivo, $anno);
            
            // Set headers for PDF download
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="Registro_Ministeriale_Scarico_' . $startDate . '_' . $endDate . '.pdf"');
            header('Content-Length: ' . strlen($pdfContent));
            
            echo $pdfContent;
            exit;
            
        default:
            throw new Exception('Azione non riconosciuta: ' . $action);
    }
    
} catch (Exception $e) {
    $response = [
        'success' => false,
        'message' => $e->getMessage()
    ];
    
    // Enhanced error logging
    $errorDetails = [
        'message' => $e->getMessage(),
        'action' => $action,
        'user_id' => $_SESSION['user_id'] ?? 'unknown',
        'post_data' => $_POST,
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ];
    
    error_log("BONIFICA CER AJAX ERROR: " . json_encode($errorDetails));
}

// Output JSON response
echo json_encode($response);
exit; 