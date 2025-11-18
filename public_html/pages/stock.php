<?php
/**
 * Materials Stock page for the Auto Demolition Management System
 * 
 * Manages the inventory of materials from dismantled vehicles
 */

// Include header
require_once '../templates/header.php';

// Require login
require_login();

// Initialize variables
$success = false;
$error = '';
$action = isset($_GET['action']) ? $_GET['action'] : '';
$materialId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$categoryFilter = isset($_GET['category']) ? $_GET['category'] : '';
$searchQuery = isset($_GET['search']) ? sanitize($_GET['search']) : '';

// Create materials_stock table if it doesn't exist
$conn = db_connect();
if ($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS materials_stock (
        id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        category VARCHAR(50) NOT NULL,
        name VARCHAR(100) NOT NULL,
        description TEXT,
        quantity DECIMAL(10,2) NOT NULL DEFAULT 0,
        unit VARCHAR(20) NOT NULL,
        location VARCHAR(100),
        source_vehicle_id INT(11) UNSIGNED,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        created_by INT(11) UNSIGNED,
        FOREIGN KEY (source_vehicle_id) REFERENCES vehicles(id),
        FOREIGN KEY (created_by) REFERENCES users(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    mysqli_query($conn, $sql);
    mysqli_close($conn);
}

// Process form submission for adding/editing material
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_material'])) {
    // Verify CSRF token
    if (!verify_csrf_token($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Errore di sicurezza. Ricarica la pagina e riprova.';
    } else {
        // Get form data
        $materialId = isset($_POST['material_id']) ? (int)$_POST['material_id'] : 0;
        $category = sanitize($_POST['category'] ?? '');
        $name = sanitize($_POST['name'] ?? '');
        $description = sanitize($_POST['description'] ?? '');
        $quantity = (float)str_replace(',', '.', $_POST['quantity'] ?? 0);
        $unit = sanitize($_POST['unit'] ?? '');
        $location = sanitize($_POST['location'] ?? '');
        $sourceVehicleId = !empty($_POST['source_vehicle_id']) ? (int)$_POST['source_vehicle_id'] : null;
        
        // Validate form data
        if (empty($category) || empty($name) || $quantity <= 0 || empty($unit)) {
            $error = 'Tutti i campi contrassegnati con * sono obbligatori.';
        } else {
            // Prepare data
            $materialData = [
                'category' => $category,
                'name' => $name,
                'description' => $description,
                'quantity' => $quantity,
                'unit' => $unit,
                'location' => $location,
                'source_vehicle_id' => $sourceVehicleId,
                'created_by' => $_SESSION['user_id']
            ];
            
            if ($materialId > 0) {
                // Update existing material
                unset($materialData['created_by']); // Don't update the creator
                $result = db_update('materials_stock', $materialData, 'id = ?', [$materialId]);
                $actionType = 'aggiornato';
            } else {
                // Insert new material
                $result = db_insert('materials_stock', $materialData);
                $actionType = 'aggiunto';
            }
            
            if ($result) {
                // Set success message
                set_flash_message('success', 'Materiale ' . $actionType . ' con successo.');
                
                // Log action
                log_action('material_' . ($materialId > 0 ? 'updated' : 'added'), 'Materiale ' . $actionType . ': ' . $name);
                
                // Redirect to clear form
                redirect('stock.php' . (!empty($categoryFilter) ? '?category=' . urlencode($categoryFilter) : ''));
            } else {
                $error = 'Errore durante il salvataggio del materiale. Riprova.';
            }
        }
    }
}

// Process material deletion
if ($action === 'delete' && $materialId > 0) {
    // Get material data
    $material = db_get_row("SELECT * FROM materials_stock WHERE id = ?", [$materialId], 'i');
    
    if ($material) {
        // Delete material
        $result = db_delete('materials_stock', 'id = ?', [$materialId]);
        
        if ($result) {
            // Set success message
            set_flash_message('success', 'Materiale eliminato con successo.');
            
            // Log action
            log_action('material_deleted', 'Materiale eliminato: ' . $material['name']);
            
            // Redirect
            redirect('stock.php' . (!empty($categoryFilter) ? '?category=' . urlencode($categoryFilter) : ''));
        } else {
            $error = 'Errore durante l\'eliminazione del materiale. Riprova.';
        }
    } else {
        $error = 'Materiale non trovato.';
    }
}

// Get material data for editing
$editMaterial = null;
if ($action === 'edit' && $materialId > 0) {
    $editMaterial = db_get_row("SELECT * FROM materials_stock WHERE id = ?", [$materialId], 'i');
    
    if (!$editMaterial) {
        $error = 'Materiale non trovato.';
    }
}

// Get list of vehicles for dropdown
$vehicles = db_get_rows("SELECT id, targa, marca, modello FROM vehicles ORDER BY created_at DESC");

// Get material categories for filter
$categories = db_get_rows("SELECT DISTINCT category FROM materials_stock ORDER BY category");

// Build query for materials list
$params = [];
$types = '';
$whereClause = '';

if (!empty($categoryFilter)) {
    $whereClause .= "WHERE category = ?";
    $params[] = $categoryFilter;
    $types .= 's';
}

if (!empty($searchQuery)) {
    $whereClause = !empty($whereClause) ? $whereClause . " AND " : "WHERE ";
    $whereClause .= "(name LIKE ? OR description LIKE ?)";
    $params[] = "%$searchQuery%";
    $params[] = "%$searchQuery%";
    $types .= 'ss';
}

// Get materials list
$materials = db_get_rows("
    SELECT ms.*, v.targa, v.marca, v.modello 
    FROM materials_stock ms 
    LEFT JOIN vehicles v ON ms.source_vehicle_id = v.id 
    $whereClause 
    ORDER BY ms.category, ms.name
", $params, $types);
?>

<div class="row mb-4">
    <div class="col-md-12">
        <div class="card">
            <div class="card-body">
                <h2 class="card-title">
                    <i class="fas fa-boxes me-2"></i>Stock Materiali
                </h2>
                <p class="card-text">Gestisci l'inventario dei materiali provenienti dai veicoli smontati.</p>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-8">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-list me-2"></i>Lista Materiali
                </div>
                <div>
                    <a href="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-sync-alt me-1"></i>Reset Filtri
                    </a>
                </div>
            </div>
            <div class="card-body">
                <?php if (!empty($error)): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                </div>
                <?php endif; ?>
                
                <!-- Search and Filter -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <form method="get" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="d-flex">
                            <?php if (!empty($categoryFilter)): ?>
                            <input type="hidden" name="category" value="<?php echo htmlspecialchars($categoryFilter); ?>">
                            <?php endif; ?>
                            <input type="text" class="form-control me-2" name="search" placeholder="Cerca materiale..." value="<?php echo htmlspecialchars($searchQuery); ?>">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i>
                            </button>
                        </form>
                    </div>
                    <div class="col-md-6">
                        <div class="dropdown">
                            <button class="btn btn-outline-secondary dropdown-toggle" type="button" id="categoryFilterDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                <?php echo !empty($categoryFilter) ? 'Categoria: ' . htmlspecialchars($categoryFilter) : 'Filtra per Categoria'; ?>
                            </button>
                            <ul class="dropdown-menu" aria-labelledby="categoryFilterDropdown">
                                <li><a class="dropdown-item" href="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] . (!empty($searchQuery) ? '?search=' . urlencode($searchQuery) : '')); ?>">Tutte le Categorie</a></li>
                                <?php if ($categories): foreach ($categories as $cat): ?>
                                <li><a class="dropdown-item" href="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] . '?category=' . urlencode($cat['category']) . (!empty($searchQuery) ? '&search=' . urlencode($searchQuery) : '')); ?>"><?php echo htmlspecialchars($cat['category']); ?></a></li>
                                <?php endforeach; endif; ?>
                            </ul>
                        </div>
                    </div>
                </div>
                
                <!-- Materials List -->
                <?php if ($materials && count($materials) > 0): ?>
                <div class="table-container">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Categoria</th>
                                <th>Nome</th>
                                <th>Quantità</th>
                                <th>Ubicazione</th>
                                <th>Veicolo</th>
                                <th>Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($materials as $material): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($material['category']); ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($material['name']); ?></strong>
                                    <?php if (!empty($material['description'])): ?>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($material['description']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo number_format($material['quantity'], 2, ',', '.') . ' ' . htmlspecialchars($material['unit']); ?></td>
                                <td><?php echo htmlspecialchars($material['location'] ?? '-'); ?></td>
                                <td>
                                    <?php if ($material['source_vehicle_id']): ?>
                                    <?php echo htmlspecialchars($material['targa'] . ' - ' . $material['marca'] . ' ' . $material['modello']); ?>
                                    <?php else: ?>
                                    -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="btn-group btn-group-sm" role="group">
                                        <a href="?action=edit&id=<?php echo $material['id']; ?><?php echo !empty($categoryFilter) ? '&category=' . urlencode($categoryFilter) : ''; ?><?php echo !empty($searchQuery) ? '&search=' . urlencode($searchQuery) : ''; ?>" class="btn btn-outline-primary" title="Modifica">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="?action=delete&id=<?php echo $material['id']; ?><?php echo !empty($categoryFilter) ? '&category=' . urlencode($categoryFilter) : ''; ?><?php echo !empty($searchQuery) ? '&search=' . urlencode($searchQuery) : ''; ?>" class="btn btn-outline-danger confirm-delete" title="Elimina">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>Nessun materiale trovato.
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <i class="fas fa-<?php echo $action === 'edit' ? 'edit' : 'plus-circle'; ?> me-2"></i><?php echo $action === 'edit' ? 'Modifica' : 'Aggiungi'; ?> Materiale
            </div>
            <div class="card-body">
                <form method="post" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] . (!empty($categoryFilter) ? '?category=' . urlencode($categoryFilter) : '') . (!empty($searchQuery) ? (!empty($categoryFilter) ? '&' : '?') . 'search=' . urlencode($searchQuery) : '')); ?>">
                    <?php csrf_field(); ?>
                    
                    <?php if ($action === 'edit' && $editMaterial): ?>
                    <input type="hidden" name="material_id" value="<?php echo $editMaterial['id']; ?>">
                    <?php endif; ?>
                    
                    <div class="mb-3">
                        <label for="category" class="form-label required-field">Categoria</label>
                        <select class="form-select" id="category" name="category" required>
                            <option value="">Seleziona categoria...</option>
                            <option value="Motore" <?php echo ($editMaterial && $editMaterial['category'] === 'Motore') ? 'selected' : ''; ?>>Motore</option>
                            <option value="Cambio" <?php echo ($editMaterial && $editMaterial['category'] === 'Cambio') ? 'selected' : ''; ?>>Cambio</option>
                            <option value="Carrozzeria" <?php echo ($editMaterial && $editMaterial['category'] === 'Carrozzeria') ? 'selected' : ''; ?>>Carrozzeria</option>
                            <option value="Elettronica" <?php echo ($editMaterial && $editMaterial['category'] === 'Elettronica') ? 'selected' : ''; ?>>Elettronica</option>
                            <option value="Metalli" <?php echo ($editMaterial && $editMaterial['category'] === 'Metalli') ? 'selected' : ''; ?>>Metalli</option>
                            <option value="Plastiche" <?php echo ($editMaterial && $editMaterial['category'] === 'Plastiche') ? 'selected' : ''; ?>>Plastiche</option>
                            <option value="Vetri" <?php echo ($editMaterial && $editMaterial['category'] === 'Vetri') ? 'selected' : ''; ?>>Vetri</option>
                            <option value="Pneumatici" <?php echo ($editMaterial && $editMaterial['category'] === 'Pneumatici') ? 'selected' : ''; ?>>Pneumatici</option>
                            <option value="Altro" <?php echo ($editMaterial && $editMaterial['category'] === 'Altro') ? 'selected' : ''; ?>>Altro</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label for="name" class="form-label required-field">Nome Materiale</label>
                        <input type="text" class="form-control" id="name" name="name" value="<?php echo $editMaterial ? htmlspecialchars($editMaterial['name']) : ''; ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="description" class="form-label">Descrizione</label>
                        <textarea class="form-control" id="description" name="description" rows="2"><?php echo $editMaterial ? htmlspecialchars($editMaterial['description']) : ''; ?></textarea>
                    </div>
                    
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="quantity" class="form-label required-field">Quantità</label>
                            <input type="number" step="0.01" min="0.01" class="form-control" id="quantity" name="quantity" value="<?php echo $editMaterial ? number_format($editMaterial['quantity'], 2, '.', '') : ''; ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="unit" class="form-label required-field">Unità</label>
                            <select class="form-select" id="unit" name="unit" required>
                                <option value="">Seleziona unità...</option>
                                <option value="pz" <?php echo ($editMaterial && $editMaterial['unit'] === 'pz') ? 'selected' : ''; ?>>Pezzi</option>
                                <option value="kg" <?php echo ($editMaterial && $editMaterial['unit'] === 'kg') ? 'selected' : ''; ?>>Kilogrammi</option>
                                <option value="g" <?php echo ($editMaterial && $editMaterial['unit'] === 'g') ? 'selected' : ''; ?>>Grammi</option>
                                <option value="l" <?php echo ($editMaterial && $editMaterial['unit'] === 'l') ? 'selected' : ''; ?>>Litri</option>
                                <option value="m" <?php echo ($editMaterial && $editMaterial['unit'] === 'm') ? 'selected' : ''; ?>>Metri</option>
                                <option value="m²" <?php echo ($editMaterial && $editMaterial['unit'] === 'm²') ? 'selected' : ''; ?>>Metri Quadri</option>
                                <option value="m³" <?php echo ($editMaterial && $editMaterial['unit'] === 'm³') ? 'selected' : ''; ?>>Metri Cubi</option>
                                <option value="set" <?php echo ($editMaterial && $editMaterial['unit'] === 'set') ? 'selected' : ''; ?>>Set</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="location" class="form-label">Ubicazione</label>
                        <input type="text" class="form-control" id="location" name="location" value="<?php echo $editMaterial ? htmlspecialchars($editMaterial['location']) : ''; ?>">
                    </div>
                    
                    <div class="mb-3">
                        <label for="source_vehicle_id" class="form-label">Veicolo di Origine</label>
                        <select class="form-select" id="source_vehicle_id" name="source_vehicle_id">
                            <option value="">Nessun veicolo specifico</option>
                            <?php foreach ($vehicles as $vehicle): ?>
                            <option value="<?php echo $vehicle['id']; ?>" <?php echo ($editMaterial && $editMaterial['source_vehicle_id'] == $vehicle['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($vehicle['targa'] . ' - ' . $vehicle['marca'] . ' ' . $vehicle['modello']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                        <?php if ($action === 'edit'): ?>
                        <a href="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] . (!empty($categoryFilter) ? '?category=' . urlencode($categoryFilter) : '') . (!empty($searchQuery) ? (!empty($categoryFilter) ? '&' : '?') . 'search=' . urlencode($searchQuery) : '')); ?>" class="btn btn-secondary me-md-2">
                            <i class="fas fa-times me-1"></i>Annulla
                        </a>
                        <?php endif; ?>
                        <button type="submit" name="save_material" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i><?php echo $action === 'edit' ? 'Aggiorna' : 'Aggiungi'; ?> Materiale
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
// Include footer
require_once '../templates/footer.php';
?>
