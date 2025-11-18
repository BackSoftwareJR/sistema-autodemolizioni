<?php
/**
 * Sezione Bonifica - Workflow Guidato
 * Design Apple-style con ricerca AJAX e flusso step-by-step
 */

// Include header
require_once '../templates/header.php';

// Require login
require_login();

// Get step from URL (default: search)
$currentStep = $_GET['step'] ?? 'search';
$vehicleId = $_GET['vehicle_id'] ?? null;
$vehicle = null;
$bonifica = null;

// If vehicle ID is provided, get vehicle data
if ($vehicleId) {
    $vehicle = db_get_row("SELECT * FROM veicoli WHERE id = ?", [$vehicleId], 'i');
    if ($vehicle) {
        $bonifica = db_get_row("SELECT * FROM bonifiche WHERE veicolo_id = ?", [$vehicleId], 'i');
    }
}

// Handle AJAX requests
if (isset($_POST['ajax']) && $_POST['ajax'] == '1') {
    header('Content-Type: application/json');
    
    if ($_POST['action'] == 'search_vehicles') {
        $searchTerm = trim($_POST['search'] ?? '');
        $vehicles = [];
        
        if (strlen($searchTerm) >= 2) {
            $query = "SELECT id, targa, telaio, marca, modello, proprietario, stato 
                     FROM veicoli 
                     WHERE (targa LIKE ? OR telaio LIKE ? OR marca LIKE ? OR modello LIKE ? OR proprietario LIKE ?)
                     AND stato IN ('verificato', 'registrato', 'bonificato')
                     ORDER BY 
                       CASE WHEN targa LIKE ? THEN 1 
                            WHEN telaio LIKE ? THEN 2 
                            ELSE 3 END,
                       data_creazione DESC 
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
        
        echo json_encode(['success' => true, 'vehicles' => $vehicles]);
        exit;
    }
    
    if ($_POST['action'] == 'get_all_vehicles') {
        // Get all vehicles available for bonifica, ordered by most recent first
        $query = "SELECT id, targa, telaio, marca, modello, proprietario, stato, data_creazione
                 FROM veicoli 
                 WHERE stato IN ('verificato', 'registrato', 'bonificato')
                 ORDER BY data_creazione DESC";
        
        $vehicles = db_get_rows($query);
        
        // Add bonifica status for each vehicle
        foreach ($vehicles as &$v) {
            $bonificaStatus = db_get_row("SELECT stato_bonifica FROM bonifiche WHERE veicolo_id = ?", [$v['id']], 'i');
            $v['stato_bonifica'] = $bonificaStatus['stato_bonifica'] ?? 'Da Iniziare';
        }
        
        echo json_encode(['success' => true, 'vehicles' => $vehicles]);
        exit;
    }
    
    if ($_POST['action'] == 'save_step' && $vehicle) {
        $step = $_POST['step'] ?? '';
        $data = $_POST['data'] ?? [];
        $quantities = $_POST['quantities'] ?? [];
        
        // Initialize bonifica record if not exists
        if (!$bonifica) {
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
        $totalQuantity = array_sum($quantities);
        $totalWeight = calculateTotalWeight($quantities);
        $updateData['totale_quantita_inserita'] = $totalQuantity;
        $updateData['totale_peso_registrato'] = $totalWeight;
        $updateData['data_ultima_quantita'] = date('Y-m-d H:i:s');
        
        if (!empty($updateData)) {
            db_update('bonifiche', $updateData, 'id = ?', [$bonifica['id']]);
            
            // Auto-register materials in cargo register with actual quantities
            registerMaterialsFromBonifica($vehicleId, $data, $quantities);
        }
        
        echo json_encode(['success' => true, 'message' => 'Dati salvati con successo']);
        exit;
    }
    
    if ($_POST['action'] == 'complete_bonifica' && $bonifica) {
        $finalData = [
            'stato_bonifica' => 'Completata',
            'note_aggiuntive' => $_POST['notes'] ?? ''
        ];
        
        db_update('bonifiche', $finalData, 'id = ?', [$bonifica['id']]);
        db_update('veicoli', ['stato' => 'bonificato'], 'id = ?', [$vehicleId]);
        
        echo json_encode(['success' => true, 'message' => 'Bonifica completata con successo!']);
        exit;
    }
    
    echo json_encode(['success' => false, 'message' => 'Azione non riconosciuta']);
    exit;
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
    $materialMappings = [
        'olio_motore' => ['codice' => 'MAT_OLI_001', 'serbatoio' => 'olio_motore'],
        'olio_cambio' => ['codice' => 'MAT_OLI_002', 'serbatoio' => 'olio_cambio'],
        'liquido_raffreddamento' => ['codice' => 'MAT_LIQ_001', 'serbatoio' => 'liquido_raffreddamento'],
        'liquido_freni' => ['codice' => 'MAT_LIQ_002', 'serbatoio' => 'liquido_freni'],
        'liquido_lavavetri' => ['codice' => 'MAT_LIQ_003', 'serbatoio' => 'liquido_lavavetri'],
        'carburante_residuo' => ['codice' => 'MAT_CAR_001', 'serbatoio' => 'carburante'],
        'batteria' => ['codice' => 'MAT_ELE_001', 'serbatoio' => null],
        'pneumatici' => ['codice' => 'MAT_GON_001', 'serbatoio' => null],
        'filtro_olio' => ['codice' => 'MAT_FIL_001', 'serbatoio' => null],
        'filtro_aria' => ['codice' => 'MAT_FIL_002', 'serbatoio' => null],
        'filtro_carburante' => ['codice' => 'MAT_FIL_003', 'serbatoio' => null],
        'climatizzatore' => ['codice' => 'MAT_GAS_001', 'serbatoio' => null]
    ];
    
    foreach ($bonificeData as $component => $isRemoved) {
        if ($isRemoved && isset($materialMappings[$component])) {
            $mapping = $materialMappings[$component];
            $actualQuantity = $quantities[$component] ?? 0;
            
            // Skip if no quantity specified
            if ($actualQuantity <= 0) continue;
            
            // Find material ID
            $material = db_get_row("SELECT id FROM materiali WHERE codice = ?", [$mapping['codice']], 's');
            
            if ($material) {
                // Register movement in cargo register with actual quantity
                $movementData = [
                    'materiale_id' => $material['id'],
                    'tipo_movimento' => 'entrata',
                    'quantita' => $actualQuantity,
                    'peso' => calculateWeight($component, $actualQuantity),
                    'veicolo_id' => $vehicleId,
                    'data_movimento' => date('Y-m-d'),
                    'operatore_id' => $_SESSION['user_id'] ?? 1,
                    'note' => "Bonifica automatica - $component - {$actualQuantity} unità"
                ];
                
                db_insert('movimenti_materiali', $movementData);
                
                // Update material stock with actual quantity
                db_query("UPDATE materiali SET quantita_disponibile = quantita_disponibile + ? WHERE id = ?", 
                        [$actualQuantity, $material['id']]);
                
                // If it's a fluid, update tank level with actual quantity
                if ($mapping['serbatoio']) {
                    $tank = db_get_row("SELECT id, livello_attuale FROM serbatoi WHERE tipo_fluido = ?", 
                                     [$mapping['serbatoio']], 's');
                    
                    if ($tank) {
                        $newLevel = $tank['livello_attuale'] + $actualQuantity;
                        db_update('serbatoi', ['livello_attuale' => $newLevel], 'id = ?', [$tank['id']]);
                        
                        // Register tank movement with actual quantity
                        $tankMovement = [
                            'serbatoio_id' => $tank['id'],
                            'tipo_movimento' => 'riempimento',
                            'quantita' => $actualQuantity,
                            'veicolo_id' => $vehicleId,
                            'data_movimento' => date('Y-m-d'),
                            'operatore_id' => $_SESSION['user_id'] ?? 1,
                            'note' => "Bonifica automatica - $component - {$actualQuantity} litri"
                        ];
                        
                        db_insert('movimenti_serbatoi', $tankMovement);
                    }
                }
            }
        }
    }
}
?>

<!-- CSS esterno caricato automaticamente dal template -->

<!-- CSS esterno caricato automaticamente dal template -->

<div class="bonifica-container">
    <?php if ($currentStep === 'search'): ?>
        <!-- Search Step -->
        <div class="search-card card">
            <div class="card-body p-4">
                <div class="text-center mb-4">
                    <h1 class="h3 mb-2">🔧 Bonifica Veicolo</h1>
                    <p class="text-muted">Cerca il veicolo da bonificare digitando la targa</p>
                    </div>
                
                <div class="search-container">
                    <input 
                        type="text" 
                        id="vehicle-search" 
                        class="search-input" 
                        placeholder="Digita la targa del veicolo per filtrare..."
                        autocomplete="off"
                    >
                    <div id="search-results" class="mt-3"></div>
                    
                    <!-- Tabella permanente con tutti i veicoli -->
                    <div class="vehicles-table-container mt-4">
                        <h6 class="text-muted mb-3">📋 Tutti i Veicoli Disponibili per Bonifica</h6>
                        <div class="table-responsive">
                            <table class="table table-hover" id="all-vehicles-table">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 15%">Targa</th>
                                        <th style="width: 20%">Veicolo</th>
                                        <th style="width: 25%">Proprietario</th>
                                        <th style="width: 15%">Stato Bonifica</th>
                                        <th style="width: 15%">Data Aggiunta</th>
                                        <th style="width: 10%">Azioni</th>
                                    </tr>
                                </thead>
                                <tbody id="vehicles-tbody">
                                    <!-- Populated by JavaScript or PHP fallback -->
                                            <?php
                                    // PHP Fallback - mostra alcuni veicoli statici per test
                                    $testVehicles = [
                                        ['id' => 1, 'targa' => 'AA123BB', 'marca' => 'Fiat', 'modello' => 'Punto', 'proprietario' => 'Mario Rossi', 'stato_bonifica' => 'Da Iniziare', 'data_creazione' => '2024-01-15'],
                                        ['id' => 2, 'targa' => 'CC456DD', 'marca' => 'Volkswagen', 'modello' => 'Golf', 'proprietario' => 'Luigi Verdi', 'stato_bonifica' => 'In Corso', 'data_creazione' => '2024-01-14']
                                    ];
                                    
                                    // Prova a prendere veicoli reali dal database
                                    try {
                                        $realVehicles = db_get_rows("
                                            SELECT v.id, v.targa, v.telaio, v.marca, v.modello, v.proprietario, v.stato, v.data_creazione
                                            FROM veicoli v 
                                            ORDER BY v.data_creazione DESC 
                                            LIMIT 10
                                        ");
                                        
                                        if (!empty($realVehicles)) {
                                            foreach ($realVehicles as &$v) {
                                                $bonificaStatus = db_get_row("SELECT stato_bonifica FROM bonifiche WHERE veicolo_id = ?", [$v['id']], 'i');
                                                $v['stato_bonifica'] = $bonificaStatus['stato_bonifica'] ?? 'Da Iniziare';
                                            }
                                            $testVehicles = $realVehicles; // Use real vehicles if available
                                        }
                                    } catch (Exception $e) {
                                        // Use test vehicles if database fails
                                        error_log("Errore caricamento veicoli PHP: " . $e->getMessage());
                                    }
                                    
                                    // Mostra veicoli come fallback
                                    foreach ($testVehicles as $v):
                                        $statusClass = strtolower(str_replace(' ', '-', $v['stato_bonifica']));
                                        $statusColors = [
                                            'da-iniziare' => 'secondary',
                                            'in-corso' => 'primary', 
                                            'completata' => 'success',
                                            'sospesa' => 'warning',
                                            'annullata' => 'danger'
                                        ];
                                        $badgeColor = $statusColors[$statusClass] ?? 'secondary';
                                        $dataAggiunta = isset($v['data_creazione']) ? date('d/m/Y', strtotime($v['data_creazione'])) : 'N/A';
                                    ?>
                                        <tr data-vehicle-id="<?= $v['id'] ?>" class="vehicle-row">
                                            <td class="fw-bold"><?= htmlspecialchars($v['targa']) ?></td>
                                            <td>
                                                <div class="small"><?= htmlspecialchars($v['marca'] . ' ' . $v['modello']) ?></div>
                                                <div class="text-muted smaller"><?= htmlspecialchars($v['telaio'] ?? 'N/A') ?></div>
                                        </td>
                                            <td class="small"><?= htmlspecialchars($v['proprietario']) ?></td>
                                            <td>
                                                <span class="badge bg-<?= $badgeColor ?> px-2 py-1"><?= htmlspecialchars($v['stato_bonifica']) ?></span>
                                        </td>
                                            <td class="text-muted small"><?= $dataAggiunta ?></td>
                                            <td>
                                                <button class="btn btn-primary btn-sm select-vehicle-btn" 
                                                        data-vehicle-id="<?= $v['id'] ?>"
                                                        onclick="window.location.href='?step=overview&vehicle_id=<?= $v['id'] ?>'">
                                                    <i class="fas fa-tools"></i>
                                                </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
    <?php elseif ($currentStep === 'overview' && $vehicle): ?>
        <!-- Vehicle Overview Step -->
        <div class="step-card card">
            <div class="step-header">
                <h2 class="h4 mb-1">📋 Riepilogo Veicolo</h2>
                <p class="mb-0 opacity-90">Verifica i dati e inizia la bonifica</p>
            </div>
            
            <div class="step-content">
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="small text-uppercase fw-bold text-muted">Targa</label>
                            <div class="h5"><?= htmlspecialchars($vehicle['targa']) ?></div>
                        </div>
                        <div class="mb-3">
                            <label class="small text-uppercase fw-bold text-muted">Telaio</label>
                            <div><?= htmlspecialchars($vehicle['telaio']) ?></div>
    </div>
                    </div>
                            <div class="col-md-6">
                        <div class="mb-3">
                            <label class="small text-uppercase fw-bold text-muted">Veicolo</label>
                            <div class="h5"><?= htmlspecialchars($vehicle['marca'] . ' ' . $vehicle['modello']) ?></div>
                            </div>
                        <div class="mb-3">
                            <label class="small text-uppercase fw-bold text-muted">Proprietario</label>
                            <div><?= htmlspecialchars($vehicle['proprietario']) ?></div>
                        </div>
                    </div>
                </div>
                
                <?php if ($bonifica): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Bonifica esistente:</strong> Stato attuale "<?= $bonifica['stato_bonifica'] ?>"
                </div>
                <?php endif; ?>
                
                <div class="d-flex justify-content-between">
                    <a href="?step=search" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Torna alla Ricerca
                    </a>
                    <a href="?step=fluids&vehicle_id=<?= $vehicleId ?>" class="btn-apple">
                        Inizia Bonifica <i class="fas fa-arrow-right ms-2"></i>
                    </a>
                </div>
            </div>
        </div>
        
    <?php elseif (in_array($currentStep, ['fluids', 'filters', 'components', 'summary']) && $vehicle): ?>
        <!-- Bonifica Steps -->
        <div class="step-card card">
            <?php
            $steps = [
                'fluids' => ['title' => '🛢️ Fluidi', 'desc' => 'Rimozione di oli e liquidi'],
                'filters' => ['title' => '🔧 Filtri', 'desc' => 'Rimozione dei filtri'],
                'components' => ['title' => '⚡ Componenti', 'desc' => 'Batteria e pneumatici'],
                'summary' => ['title' => '✅ Riepilogo', 'desc' => 'Conferma e completa']
            ];
            
            $stepIndex = array_search($currentStep, array_keys($steps)) + 1;
            $totalSteps = count($steps);
            $progress = ($stepIndex / $totalSteps) * 100;
            ?>
            
            <div class="step-header">
                <div class="progress-bar">
                    <div class="progress-fill" style="width: <?= $progress ?>%"></div>
                </div>
                <h2 class="h4 mb-1"><?= $steps[$currentStep]['title'] ?></h2>
                <p class="mb-0 opacity-90"><?= $steps[$currentStep]['desc'] ?> (<?= $stepIndex ?>/<?= $totalSteps ?>)</p>
                        </div>

            <div class="step-content">
                <?php if ($currentStep === 'fluids'): ?>
                    <div id="fluids-step">
                        <p class="mb-4 text-muted">Seleziona i fluidi che sono stati rimossi dal veicolo:</p>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="component-card" data-component="olio_motore">
                                    <div class="component-icon bg-danger text-white">🛢️</div>
                                    <h5>Olio Motore</h5>
                                    <p class="text-muted mb-2">Rimozione olio esausto dal motore</p>
                                    <div class="quantity-section d-none">
                                        <label class="form-label small">Quantità (litri)</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control quantity-input" data-component="olio_motore" 
                                                   step="0.1" min="0" max="20" placeholder="es. 4.5">
                                            <button type="button" class="btn btn-success btn-sm complete-btn" data-component="olio_motore">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 small text-muted">Peso stimato: <span class="weight-display">0 kg</span></div>
                                    </div>
                                </div>
                                        </div>
                            <div class="col-md-6 mb-3">
                                <div class="component-card" data-component="olio_cambio">
                                    <div class="component-icon bg-warning text-white">⚙️</div>
                                    <h5>Olio Cambio</h5>
                                    <p class="text-muted mb-2">Rimozione olio dalla trasmissione</p>
                                    <div class="quantity-section d-none">
                                        <label class="form-label small">Quantità (litri)</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control quantity-input" data-component="olio_cambio" 
                                                   step="0.1" min="0" max="10" placeholder="es. 2.0">
                                            <button type="button" class="btn btn-success btn-sm complete-btn" data-component="olio_cambio">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 small text-muted">Peso stimato: <span class="weight-display">0 kg</span></div>
                                    </div>
                                        </div>
                                    </div>
                            <div class="col-md-6 mb-3">
                                <div class="component-card" data-component="liquido_raffreddamento">
                                    <div class="component-icon bg-info text-white">❄️</div>
                                    <h5>Liquido Raffreddamento</h5>
                                    <p class="text-muted mb-2">Svuotamento circuito raffreddamento</p>
                                    <div class="quantity-section d-none">
                                        <label class="form-label small">Quantità (litri)</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control quantity-input" data-component="liquido_raffreddamento" 
                                                   step="0.1" min="0" max="8" placeholder="es. 3.0">
                                            <button type="button" class="btn btn-success btn-sm complete-btn" data-component="liquido_raffreddamento">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 small text-muted">Peso stimato: <span class="weight-display">0 kg</span></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="component-card" data-component="liquido_freni">
                                    <div class="component-icon bg-primary text-white">🚗</div>
                                    <h5>Liquido Freni</h5>
                                    <p class="text-muted mb-2">Svuotamento circuito frenante</p>
                                    <div class="quantity-section d-none">
                                        <label class="form-label small">Quantità (litri)</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control quantity-input" data-component="liquido_freni" 
                                                   step="0.1" min="0" max="2" placeholder="es. 0.5">
                                            <button type="button" class="btn btn-success btn-sm complete-btn" data-component="liquido_freni">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 small text-muted">Peso stimato: <span class="weight-display">0 kg</span></div>
                                    </div>
                                            </div>
                                            </div>
                                        </div>
                                    </div>
                    
                <?php elseif ($currentStep === 'filters'): ?>
                    <div id="filters-step">
                        <p class="mb-4 text-muted">Seleziona i filtri che sono stati rimossi:</p>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="component-card" data-component="filtro_olio">
                                    <div class="component-icon bg-warning text-white">🔧</div>
                                    <h5>Filtro Olio</h5>
                                    <p class="text-muted mb-2">Rimozione filtro dell'olio motore</p>
                                    <div class="quantity-section d-none">
                                        <label class="form-label small">Quantità (pezzi)</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control quantity-input" data-component="filtro_olio" 
                                                   step="1" min="0" max="5" placeholder="es. 1">
                                            <button type="button" class="btn btn-success btn-sm complete-btn" data-component="filtro_olio">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 small text-muted">Peso stimato: <span class="weight-display">0 kg</span></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="component-card" data-component="filtro_aria">
                                    <div class="component-icon bg-info text-white">💨</div>
                                    <h5>Filtro Aria</h5>
                                    <p class="text-muted mb-2">Rimozione filtro dell'aria</p>
                                    <div class="quantity-section d-none">
                                        <label class="form-label small">Quantità (pezzi)</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control quantity-input" data-component="filtro_aria" 
                                                   step="1" min="0" max="5" placeholder="es. 1">
                                            <button type="button" class="btn btn-success btn-sm complete-btn" data-component="filtro_aria">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 small text-muted">Peso stimato: <span class="weight-display">0 kg</span></div>
                                    </div>
                                    </div>
                                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="component-card" data-component="filtro_carburante">
                                    <div class="component-icon bg-success text-white">⛽</div>
                                    <h5>Filtro Carburante</h5>
                                    <p class="text-muted mb-2">Rimozione filtro carburante</p>
                                    <div class="quantity-section d-none">
                                        <label class="form-label small">Quantità (pezzi)</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control quantity-input" data-component="filtro_carburante" 
                                                   step="1" min="0" max="3" placeholder="es. 1">
                                            <button type="button" class="btn btn-success btn-sm complete-btn" data-component="filtro_carburante">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 small text-muted">Peso stimato: <span class="weight-display">0 kg</span></div>
                                    </div>
                                            </div>
                                        </div>
                            <div class="col-md-6 mb-3">
                                <div class="component-card" data-component="liquido_lavavetri">
                                    <div class="component-icon bg-primary text-white">🧽</div>
                                    <h5>Liquido Lavavetri</h5>
                                    <p class="text-muted mb-2">Svuotamento serbatoio lavavetri</p>
                                    <div class="quantity-section d-none">
                                        <label class="form-label small">Quantità (litri)</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control quantity-input" data-component="liquido_lavavetri" 
                                                   step="0.1" min="0" max="5" placeholder="es. 1.0">
                                            <button type="button" class="btn btn-success btn-sm complete-btn" data-component="liquido_lavavetri">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 small text-muted">Peso stimato: <span class="weight-display">0 kg</span></div>
                                    </div>
                                </div>
                                </div>
                            </div>
                        </div>
                    
                <?php elseif ($currentStep === 'components'): ?>
                    <div id="components-step">
                        <p class="mb-4 text-muted">Seleziona i componenti che sono stati rimossi:</p>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="component-card" data-component="batteria">
                                    <div class="component-icon bg-danger text-white">🔋</div>
                                    <h5>Batteria</h5>
                                    <p class="text-muted mb-2">Rimozione batteria del veicolo</p>
                                    <div class="quantity-section d-none">
                                        <label class="form-label small">Quantità (pezzi)</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control quantity-input" data-component="batteria" 
                                                   step="1" min="0" max="3" placeholder="es. 1">
                                            <button type="button" class="btn btn-success btn-sm complete-btn" data-component="batteria">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 small text-muted">Peso stimato: <span class="weight-display">0 kg</span></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="component-card" data-component="pneumatici">
                                    <div class="component-icon bg-dark text-white">🛞</div>
                                    <h5>Pneumatici</h5>
                                    <p class="text-muted mb-2">Rimozione pneumatici</p>
                                    <div class="quantity-section d-none">
                                        <label class="form-label small">Quantità (pezzi)</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control quantity-input" data-component="pneumatici" 
                                                   step="1" min="0" max="6" placeholder="es. 4">
                                            <button type="button" class="btn btn-success btn-sm complete-btn" data-component="pneumatici">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 small text-muted">Peso stimato: <span class="weight-display">0 kg</span></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="component-card" data-component="climatizzatore">
                                    <div class="component-icon bg-info text-white">❄️</div>
                                    <h5>Gas Climatizzatore</h5>
                                    <p class="text-muted mb-2">Recupero gas refrigerante</p>
                                    <div class="quantity-section d-none">
                                        <label class="form-label small">Quantità (kg)</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control quantity-input" data-component="climatizzatore" 
                                                   step="0.1" min="0" max="3" placeholder="es. 0.8">
                                            <button type="button" class="btn btn-success btn-sm complete-btn" data-component="climatizzatore">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 small text-muted">Peso stimato: <span class="weight-display">0 kg</span></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="component-card" data-component="carburante_residuo">
                                    <div class="component-icon bg-warning text-white">⛽</div>
                                    <h5>Carburante Residuo</h5>
                                    <p class="text-muted mb-2">Svuotamento serbatoio carburante</p>
                                    <div class="quantity-section d-none">
                                        <label class="form-label small">Quantità (litri)</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control quantity-input" data-component="carburante_residuo" 
                                                   step="0.5" min="0" max="100" placeholder="es. 5.0">
                                            <button type="button" class="btn btn-success btn-sm complete-btn" data-component="carburante_residuo">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 small text-muted">Peso stimato: <span class="weight-display">0 kg</span></div>
                                    </div>
                                </div>
                                </div>
                            </div>
                        </div>
                    
                <?php elseif ($currentStep === 'summary'): ?>
                    <div id="summary-step">
                        <h5 class="mb-4">📋 Riepilogo Bonifica</h5>
                        
                        <div id="summary-content" class="mb-4">
                            <!-- Summary will be populated by JavaScript -->
                        </div>
                        
                        <div class="mb-4">
                            <label for="final-notes" class="form-label">Note aggiuntive (opzionale)</label>
                            <textarea id="final-notes" class="form-control" rows="3" placeholder="Aggiungi eventuali note o osservazioni..."></textarea>
                        </div>
                        
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle me-2"></i>
                            <strong>Integrazione automatica:</strong> I materiali bonificati saranno automaticamente registrati nel sistema di carico e scarico.
                        </div>
                    </div>
                <?php endif; ?>
                
                <div class="d-flex justify-content-between mt-4">
                    <?php if ($currentStep !== 'fluids'): ?>
                        <button id="prev-btn" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left me-2"></i>Precedente
                        </button>
                    <?php else: ?>
                        <a href="?step=overview&vehicle_id=<?= $vehicleId ?>" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left me-2"></i>Indietro
                        </a>
                    <?php endif; ?>
                    
                    <?php if ($currentStep !== 'summary'): ?>
                        <button id="next-btn" class="btn-apple">
                            Avanti <i class="fas fa-arrow-right ms-2"></i>
                        </button>
                    <?php else: ?>
                        <button id="complete-btn" class="btn-apple secondary">
                            <i class="fas fa-check me-2"></i>Completa Bonifica
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
$(document).ready(function() {
    let searchTimeout;
    let selectedComponents = JSON.parse(localStorage.getItem('bonifica_<?= $vehicleId ?>') || '{}');
    let allVehicles = [];
    
    console.log('JavaScript caricato, inizializzazione...');
    
    // Check if jQuery and AJAX are working
    console.log('jQuery version:', $.fn.jquery);
    console.log('Component cards found:', $('.component-card').length);
    console.log('Quantity inputs found:', $('.quantity-input').length);
    
    // Add complete buttons to all quantity inputs that don't have them yet
    $('.quantity-input').each(function() {
        const $input = $(this);
        const component = $input.data('component');
        
        // If not already inside an input-group, wrap it
        if (!$input.parent().hasClass('input-group')) {
            const inputHtml = $input.prop('outerHTML');
            const completeButtonHtml = `
                <button type="button" class="btn btn-success btn-sm complete-btn" data-component="${component}">
                    <i class="fas fa-check"></i>
                </button>
            `;
            
            const wrappedHtml = `
                <div class="input-group">
                    ${inputHtml}
                    ${completeButtonHtml}
                </div>
            `;
            
            $input.replaceWith(wrappedHtml);
        }
    });
    
    // Show current vehicles count from PHP
    const phpVehiclesCount = $('#vehicles-tbody tr').length;
    console.log('Veicoli caricati da PHP:', phpVehiclesCount);
    
    // Load all vehicles on page load
    loadAllVehicles();
    
    // Vehicle search with AJAX
    $('#vehicle-search').on('input', function() {
        const searchTerm = $(this).val().trim();
        
        clearTimeout(searchTimeout);
        
        // Filter the main table in real-time
        filterVehiclesTable(searchTerm);
        
        if (searchTerm.length < 2) {
            $('#search-results').empty();
            return;
        }
        
        // Also show highlighted search results
        searchTimeout = setTimeout(() => {
            $.post('bonifica_ajax.php', {
                ajax: 1,
                action: 'search_vehicles',
                search: searchTerm
            }, function(response) {
                console.log('Search response:', response);
                if (response.success) {
                    displaySearchResults(response.vehicles);
                }
            }, 'json').fail(function(xhr, status, error) {
                console.error('Errore ricerca:', error, xhr.responseText);
            });
        }, 300);
    });
    
    function loadAllVehicles() {
        console.log('Caricamento veicoli...');
        
        // Show loading message
        $('#vehicles-tbody').html('<tr><td colspan="6" class="text-center py-4"><i class="fas fa-spinner fa-spin"></i> Caricamento veicoli...</td></tr>');
        
        // Load all vehicles for the permanent table
        $.post('bonifica_ajax.php', {
            ajax: 1,
            action: 'get_all_vehicles'
        }, function(response) {
            console.log('Risposta server:', response);
            
            if (response.success && response.vehicles && response.vehicles.length > 0) {
                allVehicles = response.vehicles;
                displayAllVehicles(allVehicles);
                console.log('Veicoli caricati:', response.vehicles.length);
            } else {
                // Show message if no vehicles
                $('#vehicles-tbody').html('<tr><td colspan="6" class="text-center text-muted py-4">Nessun veicolo trovato nel database.<br><small>Assicurati che ci siano veicoli con stato "verificato", "registrato" o "bonificato".</small></td></tr>');
                console.log('Nessun veicolo trovato');
            }
        }, 'json').fail(function(xhr, status, error) {
            console.error('Errore caricamento veicoli:', error);
            console.error('Response text:', xhr.responseText);
            console.error('Status:', status);
            
            // Show error message with more details
            $('#vehicles-tbody').html(`
                <tr><td colspan="6" class="text-center text-danger py-4">
                    <i class="fas fa-exclamation-triangle"></i> Errore nel caricamento dei veicoli<br>
                    <small>Errore: ${error}</small><br>
                    <button class="btn btn-sm btn-primary mt-2" onclick="loadAllVehicles()">Riprova</button>
                </td></tr>
            `);
        });
    }
    
    function displayAllVehicles(vehicles) {
        const $tbody = $('#vehicles-tbody');
        
        // Don't empty if we want to preserve PHP fallback, just update
        console.log('displayAllVehicles chiamata con:', vehicles.length, 'veicoli');
        
        // Clear only if we have vehicles to show
        if (vehicles.length > 0) {
            $tbody.empty();
        }
        
        if (vehicles.length === 0) {
            $tbody.html('<tr><td colspan="6" class="text-center text-muted py-4">Nessun veicolo disponibile per la bonifica</td></tr>');
            return;
        }
        
        vehicles.forEach(vehicle => {
            const statusClass = vehicle.stato_bonifica.toLowerCase().replace(' ', '-');
            const statusColors = {
                'da-iniziare': 'secondary',
                'in-corso': 'primary', 
                'completata': 'success',
                'sospesa': 'warning',
                'annullata': 'danger'
            };
            const badgeColor = statusColors[statusClass] || 'secondary';
            const dataAggiunta = vehicle.data_creazione ? new Date(vehicle.data_creazione).toLocaleDateString('it-IT') : 'N/A';
            
            const $row = $(`
                <tr data-vehicle-id="${vehicle.id}" class="vehicle-row">
                    <td class="fw-bold">${vehicle.targa}</td>
                    <td>
                        <div class="small">${vehicle.marca} ${vehicle.modello}</div>
                        <div class="text-muted smaller">${vehicle.telaio}</div>
                    </td>
                    <td class="small">${vehicle.proprietario}</td>
                    <td>
                        <span class="badge bg-${badgeColor} px-2 py-1">${vehicle.stato_bonifica}</span>
                    </td>
                    <td class="text-muted small">${dataAggiunta}</td>
                    <td>
                        <button class="btn btn-primary btn-sm select-vehicle-btn" data-vehicle-id="${vehicle.id}">
                            <i class="fas fa-tools"></i>
                        </button>
                    </td>
                </tr>
            `);
            
            $tbody.append($row);
        });
        
        // Add click handlers
        $('.select-vehicle-btn').on('click', function() {
            const vehicleId = $(this).data('vehicle-id');
            window.location.href = `?step=overview&vehicle_id=${vehicleId}`;
        });
        
        $('.vehicle-row').on('click', function() {
            const vehicleId = $(this).data('vehicle-id');
            window.location.href = `?step=overview&vehicle_id=${vehicleId}`;
        });
    }
    
    function filterVehiclesTable(searchTerm) {
        if (!searchTerm) {
            $('.vehicle-row').show();
            return;
        }
        
        const term = searchTerm.toLowerCase();
        $('.vehicle-row').each(function() {
            const $row = $(this);
            const text = $row.text().toLowerCase();
            
            if (text.includes(term)) {
                $row.show();
            } else {
                $row.hide();
            }
        });
    }
    
    function displaySearchResults(vehicles) {
        const $results = $('#search-results');
        $results.empty();
        
        if (vehicles.length === 0) {
            $results.html('<div class="text-center text-muted py-3">Nessun veicolo trovato</div>');
            return;
        }
        
        vehicles.forEach(vehicle => {
            const statusClass = vehicle.stato_bonifica.toLowerCase().replace(' ', '-');
            const $result = $(`
                <div class="vehicle-result" data-vehicle-id="${vehicle.id}">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="fw-bold">${vehicle.targa}</div>
                            <div class="text-muted small">${vehicle.marca} ${vehicle.modello}</div>
                            <div class="text-muted small">Proprietario: ${vehicle.proprietario}</div>
                        </div>
                        <span class="status-badge ${statusClass}">${vehicle.stato_bonifica}</span>
                    </div>
                </div>
            `);
            
            $result.on('click', () => {
                window.location.href = `?step=overview&vehicle_id=${vehicle.id}`;
            });
            
            $results.append($result);
        });
    }
    
    // Il JavaScript è ora gestito dal file bonifica.js separato

    // Il JavaScript è ora gestito dal file bonifica.js separato
</script>

<?php
// Include footer
require_once '../templates/footer.php';
?>
