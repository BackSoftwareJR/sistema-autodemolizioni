<?php
/**
 * AJAX handler for the new Bonifica workflow
 * Handles search, step navigation, and automatic material registration
 */

// Start session first
session_start();

// Include necessary files
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Initialize application
init_app();

// Initialize response
$response = [
    'success' => false,
    'message' => 'Errore sconosciuto'
];

// Check if this is an AJAX request
if (isset($_POST['ajax']) && $_POST['ajax'] == '1') {
    
    // Vehicle search action
    if ($_POST['action'] == 'search_vehicles') {
        $searchTerm = trim($_POST['search'] ?? '');
        $vehicles = [];
        
        if (strlen($searchTerm) >= 2) {
            // Search vehicles by targa, telaio, marca, modello, or proprietario
            $query = "SELECT v.id, v.targa, v.telaio, v.marca, v.modello, v.proprietario, v.stato, v.data_creazione
                     FROM veicoli v 
                     WHERE (v.targa LIKE ? OR v.telaio LIKE ? OR v.marca LIKE ? OR v.modello LIKE ? OR v.proprietario LIKE ?)
                     AND v.stato IN ('verificato', 'registrato', 'bonificato')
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
    }
    
    // Get all vehicles action
    elseif ($_POST['action'] == 'get_all_vehicles') {
        try {
            // Get all vehicles available for bonifica, ordered by most recent first
            $query = "SELECT v.id, v.targa, v.telaio, v.marca, v.modello, v.proprietario, v.stato, v.data_creazione
                     FROM veicoli v 
                     WHERE v.stato IN ('verificato', 'registrato', 'bonificato')
                     ORDER BY v.data_creazione DESC";
            
            $vehicles = db_get_rows($query);
            
            // Debug log
            error_log("Query eseguita: " . $query);
            error_log("Veicoli trovati: " . count($vehicles));
            
            // If no vehicles found with those states, get ALL vehicles for debug
            if (empty($vehicles)) {
                $debugQuery = "SELECT v.id, v.targa, v.telaio, v.marca, v.modello, v.proprietario, v.stato, v.data_creazione
                              FROM veicoli v 
                              ORDER BY v.data_creazione DESC 
                              LIMIT 20";
                $allVehicles = db_get_rows($debugQuery);
                error_log("Debug - Tutti i veicoli nel DB: " . count($allVehicles));
                
                // Return all vehicles for now, we'll filter later
                $vehicles = $allVehicles;
            }
            
            // Add bonifica status for each vehicle
            foreach ($vehicles as &$v) {
                $bonificaStatus = db_get_row("SELECT stato_bonifica FROM bonifiche WHERE veicolo_id = ?", [$v['id']], 'i');
                $v['stato_bonifica'] = $bonificaStatus['stato_bonifica'] ?? 'Da Iniziare';
            }
            
            $response = [
                'success' => true, 
                'vehicles' => $vehicles,
                'count' => count($vehicles),
                'debug' => 'Query executed successfully'
            ];
            
        } catch (Exception $e) {
            error_log("Errore get_all_vehicles: " . $e->getMessage());
            $response = [
                'success' => false, 
                'message' => 'Errore database: ' . $e->getMessage(),
                'vehicles' => []
            ];
        }
    }
    
    // Save step data
    elseif ($_POST['action'] == 'save_step') {
        $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
        $step = $_POST['step'] ?? '';
        $data = $_POST['data'] ?? [];
        
    if ($vehicleId <= 0) {
        $response['message'] = 'ID veicolo non valido';
    } else {
            // Get vehicle
        $vehicle = db_get_row("SELECT * FROM veicoli WHERE id = ?", [$vehicleId], 'i');
        
        if (!$vehicle) {
            $response['message'] = 'Veicolo non trovato';
        } else {
                // Get or create bonifica record
                $bonifica = db_get_row("SELECT * FROM bonifiche WHERE veicolo_id = ?", [$vehicleId], 'i');
                
                if (!$bonifica) {
                    // Create new bonifica record
                    $bonificaData = [
                        'veicolo_id' => $vehicleId,
                        'data_bonifica' => date('Y-m-d'),
                        'operatore_id' => $_SESSION['user_id'] ?? 1,
                        'stato_bonifica' => 'In Corso'
                    ];
                    $bonificaId = db_insert('bonifiche', $bonificaData);
                    $bonifica = db_get_row("SELECT * FROM bonifiche WHERE id = ?", [$bonificaId], 'i');
                }
                
                // Update bonifica with step data and quantities
                $quantities = $_POST['quantities'] ?? [];
                $updateData = [];
                foreach ($data as $field => $value) {
                    $updateData["stato_$field"] = $value ? 1 : 0;
                    
                    // Add quantity and calculated weight
                    if (isset($quantities[$field])) {
                        $quantity = floatval($quantities[$field]);
                        $updateData["quantita_$field"] = $quantity;
                        
                        // Calculate weight
                        $weight = calculateWeight($field, $quantity);
                        $updateData["peso_$field"] = $weight;
                    }
                }
                
                // Update total quantities and weight
                if (!empty($quantities)) {
                    $totalQuantity = array_sum($quantities);
                    $totalWeight = calculateTotalWeight($quantities);
                    $updateData['totale_quantita_inserita'] = $totalQuantity;
                    $updateData['totale_peso_registrato'] = $totalWeight;
                    $updateData['data_ultima_quantita'] = date('Y-m-d H:i:s');
                }
                
                if (!empty($updateData)) {
                    $result = db_update('bonifiche', $updateData, 'id = ?', [$bonifica['id']]);
                    
                    if ($result) {
                        // Auto-register materials in cargo register with actual quantities
                        registerMaterialsFromBonifica($vehicleId, $data, $quantities);
                        $response = ['success' => true, 'message' => 'Dati salvati con successo'];
                    } else {
                        $response['message'] = 'Errore durante il salvataggio';
                    }
                } else {
                    $response = ['success' => true, 'message' => 'Nessun dato da salvare'];
                }
            }
        }
    }
    
    // Complete bonifica
    elseif ($_POST['action'] == 'complete_bonifica') {
        $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        
        if ($vehicleId <= 0) {
            $response['message'] = 'ID veicolo non valido';
        } else {
            $bonifica = db_get_row("SELECT * FROM bonifiche WHERE veicolo_id = ?", [$vehicleId], 'i');
            
            if (!$bonifica) {
                $response['message'] = 'Record bonifica non trovato';
            } else {
                $finalData = [
                    'stato_bonifica' => 'Completata',
                    'note_aggiuntive' => $notes,
                    'completata' => 1
                ];
                
                $updateBonifica = db_update('bonifiche', $finalData, 'id = ?', [$bonifica['id']]);
                $updateVeicolo = db_update('veicoli', ['stato' => 'bonificato'], 'id = ?', [$vehicleId]);
                
                if ($updateBonifica && $updateVeicolo) {
                    // Log action
                    log_action('bonifica_completed', "Bonifica completata per veicolo ID: $vehicleId", $_SESSION['user_id']);
                    
                    $response = [
                        'success' => true, 
                        'message' => 'Bonifica completata con successo! Il veicolo è ora disponibile per il registro di carico e scarico.'
                    ];
                } else {
                    $response['message'] = 'Errore durante il completamento della bonifica';
                }
            }
        }
    }
    
    // Get bonifica summary
    elseif ($_POST['action'] == 'get_summary') {
        $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
        
        if ($vehicleId > 0) {
            $bonifica = db_get_row("SELECT * FROM bonifiche WHERE veicolo_id = ?", [$vehicleId], 'i');
            
            if ($bonifica) {
                $summary = [];
                $materialFields = [
                    'stato_olio_motore' => 'Olio Motore',
                    'stato_olio_cambio' => 'Olio Cambio', 
                    'stato_liquido_raffreddamento' => 'Liquido Raffreddamento',
                    'stato_liquido_freni' => 'Liquido Freni',
                    'stato_filtro_olio' => 'Filtro Olio',
                    'stato_filtro_aria' => 'Filtro Aria',
                    'stato_filtro_carburante' => 'Filtro Carburante',
                    'stato_liquido_lavavetri' => 'Liquido Lavavetri',
                    'stato_batteria' => 'Batteria',
                    'stato_pneumatici' => 'Pneumatici',
                    'stato_climatizzatore' => 'Gas Climatizzatore',
                    'stato_carburante_residuo' => 'Carburante Residuo'
                ];
                
                foreach ($materialFields as $field => $name) {
                    if ($bonifica[$field] == 1) {
                        $summary[] = $name;
                    }
                }
                
                $response = ['success' => true, 'summary' => $summary];
            }
        }
    }
    
    else {
        $response['message'] = 'Azione non riconosciuta';
    }
}

/**
 * Calculate weight for a component based on quantity
 */
function calculateWeight($component, $quantity) {
    $weightMappings = [
        'olio_motore' => 0.9,        // kg per litro
        'olio_cambio' => 0.9,        // kg per litro
        'liquido_raffreddamento' => 1.1, // kg per litro
        'liquido_freni' => 1.0,      // kg per litro
        'liquido_lavavetri' => 1.0,  // kg per litro
        'carburante_residuo' => 0.75, // kg per litro
        'filtro_olio' => 0.3,        // kg per pezzo
        'filtro_aria' => 0.2,        // kg per pezzo
        'filtro_carburante' => 0.15, // kg per pezzo
        'batteria' => 20,            // kg per pezzo
        'pneumatici' => 8,           // kg per pezzo
        'climatizzatore' => 1.0      // kg = kg (già in kg)
    ];
    
    $weightPerUnit = $weightMappings[$component] ?? 0;
    return $quantity * $weightPerUnit;
}

/**
 * Calculate total weight from quantities array
 */
function calculateTotalWeight($quantities) {
    $totalWeight = 0;
    foreach ($quantities as $component => $quantity) {
        $totalWeight += calculateWeight($component, $quantity);
    }
    return $totalWeight;
}

/**
 * Register materials from bonifica in cargo register
 */
function registerMaterialsFromBonifica($vehicleId, $bonificeData, $quantities = []) {
    // Material mappings with quantities and tank associations
    $materialMappings = [
        'olio_motore' => [
            'codice' => 'MAT_OLI_001', 
            'quantita' => 4.5, 
            'serbatoio' => 'olio_motore',
            'categoria' => 'altro'
        ],
        'olio_cambio' => [
            'codice' => 'MAT_OLI_002', 
            'quantita' => 2.0, 
            'serbatoio' => 'olio_cambio',
            'categoria' => 'altro'
        ],
        'liquido_raffreddamento' => [
            'codice' => 'MAT_LIQ_001', 
            'quantita' => 3.0, 
            'serbatoio' => 'liquido_raffreddamento',
            'categoria' => 'altro'
        ],
        'liquido_freni' => [
            'codice' => 'MAT_LIQ_002', 
            'quantita' => 0.5, 
            'serbatoio' => 'liquido_freni',
            'categoria' => 'altro'
        ],
        'filtro_olio' => [
            'codice' => 'MAT_FIL_001', 
            'quantita' => 1, 
            'serbatoio' => null,
            'categoria' => 'altro'
        ],
        'filtro_aria' => [
            'codice' => 'MAT_FIL_002', 
            'quantita' => 1, 
            'serbatoio' => null,
            'categoria' => 'altro'
        ],
        'filtro_carburante' => [
            'codice' => 'MAT_FIL_003', 
            'quantita' => 1, 
            'serbatoio' => null,
            'categoria' => 'altro'
        ],
        'batteria' => [
            'codice' => 'MAT_ELE_001', 
            'quantita' => 1, 
            'serbatoio' => null,
            'categoria' => 'elettronica'
        ],
        'pneumatici' => [
            'codice' => 'MAT_GON_001', 
            'quantita' => 4, 
            'serbatoio' => null,
            'categoria' => 'gomma'
        ],
        'carburante_residuo' => [
            'codice' => 'MAT_CAR_001', 
            'quantita' => 2.0, 
            'serbatoio' => 'carburante',
            'categoria' => 'altro'
        ],
        'liquido_lavavetri' => [
            'codice' => 'MAT_LIQ_003', 
            'quantita' => 1.0, 
            'serbatoio' => null,
            'categoria' => 'altro'
        ],
        'climatizzatore' => [
            'codice' => 'MAT_GAS_001', 
            'quantita' => 0.8, 
            'serbatoio' => null,
            'categoria' => 'altro'
        ]
    ];
    
    foreach ($bonificeData as $component => $isRemoved) {
        if ($isRemoved && isset($materialMappings[$component])) {
            $mapping = $materialMappings[$component];
            
            // Find or create material
            $material = db_get_row("SELECT id FROM materiali WHERE codice = ?", [$mapping['codice']], 's');
            
            if (!$material) {
                // Create material if it doesn't exist
                $materialData = [
                    'codice' => $mapping['codice'],
                    'nome' => ucfirst(str_replace('_', ' ', $component)),
                    'categoria' => $mapping['categoria'],
                    'unita_misura' => in_array($component, ['batteria', 'pneumatici', 'filtro_olio', 'filtro_aria', 'filtro_carburante']) ? 'pz' : 'lt'
                ];
                
                $materialId = db_insert('materiali', $materialData);
            } else {
                $materialId = $material['id'];
            }
            
            if ($materialId) {
                // Register movement in cargo register
                $movementData = [
                    'materiale_id' => $materialId,
                    'tipo_movimento' => 'entrata',
                    'quantita' => $mapping['quantita'],
                    'veicolo_id' => $vehicleId,
                    'data_movimento' => date('Y-m-d'),
                    'operatore_id' => $_SESSION['user_id'] ?? 1,
                    'note' => "Bonifica automatica - " . ucfirst(str_replace('_', ' ', $component))
                ];
                
                db_insert('movimenti_materiali', $movementData);
                
                // Update material stock
                db_query("UPDATE materiali SET quantita_disponibile = quantita_disponibile + ? WHERE id = ?", 
                        [$mapping['quantita'], $materialId]);
                
                // If it's a fluid, update tank level
                if ($mapping['serbatoio']) {
                    $tank = db_get_row("SELECT id, livello_attuale, capacita_totale FROM serbatoi WHERE tipo_fluido = ?", 
                                     [$mapping['serbatoio']], 's');
                    
                    if ($tank) {
                        $newLevel = min($tank['livello_attuale'] + $mapping['quantita'], $tank['capacita_totale']);
                        db_update('serbatoi', [
                            'livello_attuale' => $newLevel,
                            'data_ultima_misurazione' => date('Y-m-d')
                        ], 'id = ?', [$tank['id']]);
                        
                        // Register tank movement
                        $tankMovement = [
                            'serbatoio_id' => $tank['id'],
                            'tipo_movimento' => 'riempimento',
                            'quantita' => $mapping['quantita'],
                            'veicolo_id' => $vehicleId,
                            'data_movimento' => date('Y-m-d'),
                            'operatore_id' => $_SESSION['user_id'] ?? 1,
                            'note' => "Bonifica automatica - " . ucfirst(str_replace('_', ' ', $component))
                        ];
                        
                        db_insert('movimenti_serbatoi', $tankMovement);
                    }
                }
            }
        }
    }
}

// Send JSON response
header('Content-Type: application/json');
echo json_encode($response);
exit;
?>
