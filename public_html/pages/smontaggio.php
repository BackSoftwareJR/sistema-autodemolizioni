<?php
/**
 * Vehicle Dismantling page for the Auto Demolition Management System
 * 
 * Manages the dismantling process for veicoli
 */

// Include header
require_once '../templates/header.php';

// Require login
require_login();

// Initialize variables
$success = false;
$error = '';
$vehicleId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$formData = [
    'vehicle_id' => $vehicleId,
    'motore' => false,
    'cambio' => false,
    'scocca' => false,
    'porte' => false,
    'sedili' => false,
    'paraurti' => false,
    'vetri' => false,
    'cerchi' => false,
    'catalizzatore' => false,
    'radiatore' => false,
    'alternatore' => false,
    'centralina' => false,
    'impianto_elettrico' => false,
    'metalli_ferrosi' => false,
    'metalli_non_ferrosi' => false,
    'rame' => false,
    'alluminio' => false,
    'plastica' => false,
    'note' => ''
];

// Create dismantling_components table if it doesn't exist
$conn = db_connect();
if ($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS dismantling_components (
        id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        vehicle_id INT(11) UNSIGNED NOT NULL,
        motore BOOLEAN DEFAULT 0,
        cambio BOOLEAN DEFAULT 0,
        scocca BOOLEAN DEFAULT 0,
        porte BOOLEAN DEFAULT 0,
        sedili BOOLEAN DEFAULT 0,
        paraurti BOOLEAN DEFAULT 0,
        vetri BOOLEAN DEFAULT 0,
        cerchi BOOLEAN DEFAULT 0,
        catalizzatore BOOLEAN DEFAULT 0,
        radiatore BOOLEAN DEFAULT 0,
        alternatore BOOLEAN DEFAULT 0,
        centralina BOOLEAN DEFAULT 0,
        impianto_elettrico BOOLEAN DEFAULT 0,
        metalli_ferrosi BOOLEAN DEFAULT 0,
        metalli_non_ferrosi BOOLEAN DEFAULT 0,
        rame BOOLEAN DEFAULT 0,
        alluminio BOOLEAN DEFAULT 0,
        plastica BOOLEAN DEFAULT 0,
        note TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        created_by INT(11) UNSIGNED,
        FOREIGN KEY (vehicle_id) REFERENCES veicoli(id),
        FOREIGN KEY (created_by) REFERENCES users(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    mysqli_query($conn, $sql);
    
    // No need to add dismantling_status column as we'll use the existing 'stato' column
    
    mysqli_close($conn);
}

// Get vehicle data if ID is provided
$vehicle = null;
if ($vehicleId > 0) {
    $vehicle = db_get_row("SELECT * FROM veicoli WHERE id = ?", [$vehicleId], 'i');
    
    // Check if vehicle exists and has completed cleanup
    if ($vehicle && $vehicle['stato'] !== 'bonificato') {
        $error = 'Attenzione: La bonifica di questo veicolo non è stata completata. Completare la bonifica prima di procedere con lo smontaggio.';
    }
    
    // Check if dismantling already exists for this vehicle
    $dismantling = db_get_row("SELECT * FROM dismantling_components WHERE vehicle_id = ?", [$vehicleId], 'i');
    
    if ($dismantling) {
        $formData = [
            'vehicle_id' => $vehicleId,
            'motore' => (bool)$dismantling['motore'],
            'cambio' => (bool)$dismantling['cambio'],
            'scocca' => (bool)$dismantling['scocca'],
            'porte' => (bool)$dismantling['porte'],
            'sedili' => (bool)$dismantling['sedili'],
            'paraurti' => (bool)$dismantling['paraurti'],
            'vetri' => (bool)$dismantling['vetri'],
            'cerchi' => (bool)$dismantling['cerchi'],
            'catalizzatore' => (bool)$dismantling['catalizzatore'],
            'radiatore' => (bool)$dismantling['radiatore'],
            'alternatore' => (bool)$dismantling['alternatore'],
            'centralina' => (bool)$dismantling['centralina'],
            'impianto_elettrico' => (bool)$dismantling['impianto_elettrico'],
            'metalli_ferrosi' => (bool)$dismantling['metalli_ferrosi'],
            'metalli_non_ferrosi' => (bool)$dismantling['metalli_non_ferrosi'],
            'rame' => (bool)$dismantling['rame'],
            'alluminio' => (bool)$dismantling['alluminio'],
            'plastica' => (bool)$dismantling['plastica'],
            'note' => $dismantling['note']
        ];
    }
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!verify_csrf_token($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Errore di sicurezza. Ricarica la pagina e riprova.';
    } else {
        // Get form data
        $vehicleId = isset($_POST['vehicle_id']) ? (int)$_POST['vehicle_id'] : 0;
        
        $formData = [
            'vehicle_id' => $vehicleId,
            'motore' => isset($_POST['motore']),
            'cambio' => isset($_POST['cambio']),
            'scocca' => isset($_POST['scocca']),
            'porte' => isset($_POST['porte']),
            'sedili' => isset($_POST['sedili']),
            'paraurti' => isset($_POST['paraurti']),
            'vetri' => isset($_POST['vetri']),
            'cerchi' => isset($_POST['cerchi']),
            'catalizzatore' => isset($_POST['catalizzatore']),
            'radiatore' => isset($_POST['radiatore']),
            'alternatore' => isset($_POST['alternatore']),
            'centralina' => isset($_POST['centralina']),
            'impianto_elettrico' => isset($_POST['impianto_elettrico']),
            'metalli_ferrosi' => isset($_POST['metalli_ferrosi']),
            'metalli_non_ferrosi' => isset($_POST['metalli_non_ferrosi']),
            'rame' => isset($_POST['rame']),
            'alluminio' => isset($_POST['alluminio']),
            'plastica' => isset($_POST['plastica']),
            'note' => sanitize($_POST['note'] ?? '')
        ];
        
        // Validate vehicle ID
        if ($vehicleId <= 0) {
            $error = 'Seleziona un veicolo valido.';
        } else {
            // Check if vehicle exists
            $vehicle = db_get_row("SELECT * FROM veicoli WHERE id = ?", [$vehicleId], 'i');
            
            if (!$vehicle) {
                $error = 'Veicolo non trovato.';
            } else {
                // Check if cleanup is completed
                if ($vehicle['stato'] !== 'bonificato') {
                    $error = 'La bonifica di questo veicolo non è stata completata. Completare la bonifica prima di procedere con lo smontaggio.';
                } else {
                    // Check if dismantling already exists for this vehicle
                    $dismantling = db_get_row("SELECT id FROM dismantling_components WHERE vehicle_id = ?", [$vehicleId], 'i');
                    
                    // Prepare data
                    $dismantlingData = [
                        'vehicle_id' => $vehicleId,
                        'motore' => $formData['motore'] ? 1 : 0,
                        'cambio' => $formData['cambio'] ? 1 : 0,
                        'scocca' => $formData['scocca'] ? 1 : 0,
                        'porte' => $formData['porte'] ? 1 : 0,
                        'sedili' => $formData['sedili'] ? 1 : 0,
                        'paraurti' => $formData['paraurti'] ? 1 : 0,
                        'vetri' => $formData['vetri'] ? 1 : 0,
                        'cerchi' => $formData['cerchi'] ? 1 : 0,
                        'catalizzatore' => $formData['catalizzatore'] ? 1 : 0,
                        'radiatore' => $formData['radiatore'] ? 1 : 0,
                        'alternatore' => $formData['alternatore'] ? 1 : 0,
                        'centralina' => $formData['centralina'] ? 1 : 0,
                        'impianto_elettrico' => $formData['impianto_elettrico'] ? 1 : 0,
                        'metalli_ferrosi' => $formData['metalli_ferrosi'] ? 1 : 0,
                        'metalli_non_ferrosi' => $formData['metalli_non_ferrosi'] ? 1 : 0,
                        'rame' => $formData['rame'] ? 1 : 0,
                        'alluminio' => $formData['alluminio'] ? 1 : 0,
                        'plastica' => $formData['plastica'] ? 1 : 0,
                        'note' => $formData['note'],
                        'created_by' => $_SESSION['user_id']
                    ];
                    
                    if ($dismantling) {
                        // Update existing dismantling
                        $result = db_update('dismantling_components', $dismantlingData, 'id = ?', [$dismantling['id']]);
                    } else {
                        // Insert new dismantling
                        $result = db_insert('dismantling_components', $dismantlingData);
                    }
                    
                    if ($result) {
                        // Determine dismantling status
                        $allChecked = true;
                        $anyChecked = false;
                        
                        foreach ($formData as $key => $value) {
                            if ($key !== 'vehicle_id' && $key !== 'note') {
                                if ($value) {
                                    $anyChecked = true;
                                } else {
                                    $allChecked = false;
                                }
                            }
                        }
                        
                        $dismantlingStatus = 'pending';
                        if ($allChecked) {
                            $dismantlingStatus = 'completed';
                        } elseif ($anyChecked) {
                            $dismantlingStatus = 'in_progress';
                        }
                        
                        // Update vehicle status to 'smontato' if all items are checked
                        if ($allChecked) {
                            db_update('veicoli', ['stato' => 'smontato'], 'id = ?', [$vehicleId]);
                        }
                        
                        // Set success message
                        set_flash_message('success', 'Dati di smontaggio salvati con successo.');
                        
                        // Log action
                        log_action('dismantling_updated', 'Smontaggio aggiornato per veicolo ID: ' . $vehicleId);
                        
                        $success = true;
                    } else {
                        $error = 'Errore durante il salvataggio dei dati di smontaggio. Riprova.';
                    }
                }
            }
        }
    }
}

// Get list of veicoli for dropdown (only those with completed cleanup)
$veicoli = db_get_rows("SELECT id, targa, marca, modello FROM veicoli WHERE stato = 'bonificato' ORDER BY data_creazione DESC");
?>

<div class="row mb-4">
    <div class="col-md-12">
        <div class="card">
            <div class="card-body">
                <h2 class="card-title">
                    <i class="fas fa-wrench me-2"></i>Smontaggio Veicolo
                </h2>
                <p class="card-text">Gestisci lo smontaggio dei veicoli e la catalogazione dei componenti.</p>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header">
                <i class="fas fa-cogs me-2"></i>Componenti da Smontare
            </div>
            <div class="card-body">
                <?php if ($success): ?>
                <div class="alert alert-success" role="alert">
                    <i class="fas fa-check-circle me-2"></i>Dati di smontaggio salvati con successo.
                </div>
                <?php endif; ?>
                
                <?php if (!empty($error)): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                </div>
                <?php endif; ?>
                
                <?php if (!$vehicleId || ($vehicle && $vehicle['stato'] !== 'bonificato')): ?>
                <div class="alert alert-info" role="alert">
                    <i class="fas fa-info-circle me-2"></i>Seleziona un veicolo con bonifica completata per iniziare lo smontaggio.
                </div>
                
                <form method="get" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="mb-4">
                    <div class="row">
                        <div class="col-md-8">
                            <select class="form-select" name="id" required>
                                <option value="">Seleziona un veicolo...</option>
                                <?php foreach ($veicoli as $v): ?>
                                <option value="<?php echo $v['id']; ?>">
                                    <?php echo htmlspecialchars($v['targa'] . ' - ' . $v['marca'] . ' ' . $v['modello']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-search me-1"></i>Seleziona
                            </button>
                        </div>
                    </div>
                </form>
                <?php elseif ($vehicle): ?>
                <div class="alert alert-info mb-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <strong>Veicolo:</strong> <?php echo htmlspecialchars($vehicle['targa'] . ' - ' . $vehicle['marca'] . ' ' . $vehicle['modello']); ?>
                        </div>
                        <a href="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-exchange-alt me-1"></i>Cambia
                        </a>
                    </div>
                </div>
                
                <form method="post" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="vehicle_id" value="<?php echo $vehicleId; ?>">
                    
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="card h-100">
                                <div class="card-header bg-light">
                                    <i class="fas fa-car-side me-2"></i>Componenti Principali
                                </div>
                                <div class="card-body">
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="motore" name="motore" <?php echo $formData['motore'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="motore">
                                            Motore
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="cambio" name="cambio" <?php echo $formData['cambio'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="cambio">
                                            Cambio
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="scocca" name="scocca" <?php echo $formData['scocca'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="scocca">
                                            Scocca
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="porte" name="porte" <?php echo $formData['porte'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="porte">
                                            Porte
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="sedili" name="sedili" <?php echo $formData['sedili'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="sedili">
                                            Sedili
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="paraurti" name="paraurti" <?php echo $formData['paraurti'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="paraurti">
                                            Paraurti
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="vetri" name="vetri" <?php echo $formData['vetri'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="vetri">
                                            Vetri
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="cerchi" name="cerchi" <?php echo $formData['cerchi'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="cerchi">
                                            Cerchi
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="catalizzatore" name="catalizzatore" <?php echo $formData['catalizzatore'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="catalizzatore">
                                            Catalizzatore
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="card h-100">
                                <div class="card-header bg-light">
                                    <i class="fas fa-bolt me-2"></i>Componenti Elettrici e Materiali
                                </div>
                                <div class="card-body">
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="radiatore" name="radiatore" <?php echo $formData['radiatore'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="radiatore">
                                            Radiatore
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="alternatore" name="alternatore" <?php echo $formData['alternatore'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="alternatore">
                                            Alternatore
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="centralina" name="centralina" <?php echo $formData['centralina'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="centralina">
                                            Centralina
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="impianto_elettrico" name="impianto_elettrico" <?php echo $formData['impianto_elettrico'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="impianto_elettrico">
                                            Impianto Elettrico
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="metalli_ferrosi" name="metalli_ferrosi" <?php echo $formData['metalli_ferrosi'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="metalli_ferrosi">
                                            Metalli Ferrosi
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="metalli_non_ferrosi" name="metalli_non_ferrosi" <?php echo $formData['metalli_non_ferrosi'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="metalli_non_ferrosi">
                                            Metalli Non Ferrosi
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="rame" name="rame" <?php echo $formData['rame'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="rame">
                                            Rame
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="alluminio" name="alluminio" <?php echo $formData['alluminio'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="alluminio">
                                            Alluminio
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="plastica" name="plastica" <?php echo $formData['plastica'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="plastica">
                                            Plastica
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="note" class="form-label">Note sullo Smontaggio</label>
                        <textarea class="form-control" id="note" name="note" rows="3"><?php echo htmlspecialchars($formData['note']); ?></textarea>
                    </div>
                    
                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>Salva Smontaggio
                        </button>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="col-md-4">
        <div class="card mb-4">
            <div class="card-header">
                <i class="fas fa-info-circle me-2"></i>Istruzioni
            </div>
            <div class="card-body">
                <p>Seleziona un veicolo con bonifica completata e indica quali componenti sono stati smontati.</p>
                <p>Spunta le caselle corrispondenti ai componenti smontati e aggiungi eventuali note.</p>
                <hr>
                <p><strong>Nota:</strong> I componenti smontati verranno automaticamente aggiunti allo stock dei materiali disponibili.</p>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <i class="fas fa-list me-2"></i>Veicoli in Smontaggio
            </div>
            <div class="card-body">
                <?php
                // Get veicoli in dismantling process
                $dismantlingVehicles = db_get_rows("
                    SELECT v.id, v.targa, v.marca, v.modello
                    FROM veicoli v
                    WHERE v.stato = 'bonificato'
                    ORDER BY v.data_creazione DESC
                    LIMIT 5
                ");
                
                if ($dismantlingVehicles && count($dismantlingVehicles) > 0):
                ?>
                <div class="list-group">
                    <?php foreach ($dismantlingVehicles as $dv): ?>
                    <a href="?id=<?php echo $dv['id']; ?>" class="list-group-item list-group-item-action">
                        <div class="d-flex w-100 justify-content-between">
                            <h6 class="mb-1"><?php echo htmlspecialchars($dv['targa']); ?></h6>
                            <span class="status-badge status-badge-info">
                                Bonificato
                            </span>
                        </div>
                        <p class="mb-1"><?php echo htmlspecialchars($dv['marca'] . ' ' . $dv['modello']); ?></p>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <p class="text-muted">Nessun veicolo in smontaggio.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
// Include footer
require_once '../templates/footer.php';
?>
