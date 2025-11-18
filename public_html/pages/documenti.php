<?php
/**
 * Sistema di Archiviazione Documenti
 * Dashboard completa per gestione documenti autodemolitore
 */

// Handle AJAX requests FIRST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    require_once '../includes/functions.php';
    require_once '../includes/db.php';
    
    init_app();
    header('Content-Type: application/json');
    
    if (!is_logged_in()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Non autorizzato']);
        exit;
    }
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'upload_documento':
            echo json_encode(handle_upload_documento());
            break;
            
        case 'elimina_documento':
            echo json_encode(handle_elimina_documento());
            break;
            
        case 'aggiorna_documento':
            echo json_encode(handle_aggiorna_documento());
            break;
            
        case 'get_statistiche':
            echo json_encode(get_statistiche_documenti());
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Azione non riconosciuta']);
    }
    exit;
}

require_once '../templates/header.php';
require_login();

// Parametri di paginazione e filtri
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 20;
$categoria_filtro = $_GET['categoria'] ?? '';
$search = $_GET['search'] ?? '';
$data_da = $_GET['data_da'] ?? '';
$data_a = $_GET['data_a'] ?? '';

// Costruisci query documenti
$where_conditions = ["stato != 'eliminato'"];
$params = [];
$param_types = '';

if ($categoria_filtro) {
    $where_conditions[] = "categoria = ?";
    $params[] = $categoria_filtro;
    $param_types .= 's';
}

if ($search) {
    $where_conditions[] = "(titolo LIKE ? OR numero_documento LIKE ? OR cliente_nome LIKE ? OR tags LIKE ? OR note LIKE ? OR sottocategoria LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term, $search_term, $search_term]);
    $param_types .= 'ssssss';
}

if ($data_da) {
    $where_conditions[] = "data_documento >= ?";
    $params[] = $data_da;
    $param_types .= 's';
}

if ($data_a) {
    $where_conditions[] = "data_documento <= ?";
    $params[] = $data_a;
    $param_types .= 's';
}

$where_clause = count($where_conditions) > 0 ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Conta totale documenti
$count_query = "SELECT COUNT(*) as total FROM documenti_archivio $where_clause";
$total_docs = 0;

if (!empty($params)) {
    $total_docs = db_get_row($count_query, $params)['total'] ?? 0;
} else {
    $total_docs = db_get_row($count_query)['total'] ?? 0;
}

// Query documenti con paginazione
$offset = ($page - 1) * $per_page;
$docs_query = "SELECT d.*, u.nome as nome_utente, u.cognome as cognome_utente 
               FROM documenti_archivio d 
               LEFT JOIN utenti u ON d.creato_da = u.id 
               $where_clause 
               ORDER BY d.data_creazione DESC 
               LIMIT $per_page OFFSET $offset";

$documenti = [];
if (!empty($params)) {
    $documenti = db_get_rows($docs_query, $params) ?: [];
} else {
    $documenti = db_get_rows($docs_query) ?: [];
}

// Statistiche
$stats = get_statistiche_documenti();

// Categorie per filtri
$categorie = [
    'visure' => 'Visure',
    'certificati_rottamazione' => 'Certificati Rottamazione',
    'certificati_proprieta' => 'Certificati Proprietà',
    'libretti_circolazione' => 'Libretti Circolazione',
    'certificati_carico_scarico' => 'Certificati C/S',
    'fatture' => 'Fatture',
    'contratti' => 'Contratti',
    'autorizzazioni' => 'Autorizzazioni',
    'documenti_legali' => 'Documenti Legali',
    'corrispondenza' => 'Corrispondenza',
    'dichiarazioni' => 'Dichiarazioni',
    'altro' => 'Altro'
];

/**
 * Funzioni di gestione documenti
 */
function handle_upload_documento() {
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Errore durante l\'upload del file'];
    }
    
    $file = $_FILES['file'];
    $titolo = trim($_POST['titolo'] ?? '');
    $categoria = trim($_POST['categoria'] ?? '');
    $sottocategoria = trim($_POST['sottocategoria'] ?? '');
    $note = trim($_POST['note'] ?? '');
    
    // DEBUG: Log per capire cosa arriva
    error_log("=== DEBUG UPLOAD ===");
    error_log("Categoria ricevuta: '" . $categoria . "'");
    error_log("POST data: " . print_r($_POST, true));
    
    // Validazioni obbligatorie - SOLO titolo e categoria
    if (empty($titolo)) {
        return ['success' => false, 'message' => 'Il titolo è obbligatorio'];
    }
    
    if (empty($categoria)) {
        return ['success' => false, 'message' => 'Seleziona il tipo di documento'];
    }
    
    // Validazioni file
    $max_size = 52428800; // 50MB
    $allowed_extensions = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'txt'];
    
    if ($file['size'] > $max_size) {
        return ['success' => false, 'message' => 'File troppo grande (max 50MB)'];
    }
    
    $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($file_extension, $allowed_extensions)) {
        return ['success' => false, 'message' => 'Tipo di file non supportato'];
    }
    
    // Validazione categoria contro enum del database
    $categorie_valide = [
        'visure', 'certificati_rottamazione', 'certificati_proprieta', 
        'libretti_circolazione', 'certificati_carico_scarico', 'fatture', 
        'contratti', 'autorizzazioni', 'documenti_legali', 
        'corrispondenza', 'dichiarazioni', 'altro'
    ];
    
    if (!in_array($categoria, $categorie_valide)) {
        return ['success' => false, 'message' => 'Categoria documento non valida'];
    }
    
    // Genera codice documento unico
    $codice_documento = generate_codice_documento($categoria);
    
    // Genera nome file sistema
    $nome_file_sistema = date('Y-m-d_H-i-s') . '_' . uniqid() . '.' . $file_extension;
    
    // Determina path di destinazione
    $category_folder = get_category_folder($categoria);
    $upload_path_relative = "uploads/documenti/$category_folder/";
    $upload_path_full = "../" . $upload_path_relative;
    
    // DEBUG: Log per tracciare la mappatura cartelle
    error_log("Categoria: '$categoria' -> Cartella: '$category_folder'");
    error_log("Path relativo: '$upload_path_relative'");
    error_log("Path assoluto: '$upload_path_full'");
    
    // Crea directory se non esiste (usando path assoluto)
    if (!file_exists($upload_path_full)) {
        mkdir($upload_path_full, 0755, true);
        error_log("Creata directory: $upload_path_full");
    } else {
        error_log("Directory già esistente: $upload_path_full");
    }
    
    $file_path_relative = $upload_path_relative . $nome_file_sistema;
    $file_path_full = $upload_path_full . $nome_file_sistema;
    
    // Sposta file (usando path assoluto)
    error_log("Tentativo di spostare file da: {$file['tmp_name']} a: $file_path_full");
    
    if (move_uploaded_file($file['tmp_name'], $file_path_full)) {
        error_log("File spostato con successo in: $file_path_full");
        
        // Calcola hash per controllo duplicati
        $hash_file = hash_file('sha256', $file_path_full);
        
        // Controlla duplicati
        $existing = db_get_row("SELECT id FROM documenti_archivio WHERE hash_file = ?", [$hash_file]);
        if ($existing) {
            unlink($file_path_full);
            return ['success' => false, 'message' => 'Documento già presente nell\'archivio'];
        }
        
        // Inserisci nel database (usando path relativo per il database)
        $data = [
            'codice_documento' => $codice_documento,
            'titolo' => $titolo,
            'categoria' => $categoria,
            'sottocategoria' => $categoria === 'altro' ? $sottocategoria : null,
            'tipo_file' => $file_extension,
            'nome_file_originale' => $file['name'],
            'nome_file_sistema' => $nome_file_sistema,
            'path_file' => $file_path_relative,
            'dimensione_file' => $file['size'],
            'note' => $note,
            'hash_file' => $hash_file,
            'creato_da' => $_SESSION['user_id'],
            'data_documento' => date('Y-m-d')
        ];
        
        if (db_insert('documenti_archivio', $data)) {
            // Determina il nome della categoria per display
            if ($categoria === 'altro') {
                $categoria_nome = !empty($sottocategoria) ? $sottocategoria : 'Altro';
            } else {
                $categoria_nome = $categorie[$categoria] ?? $categoria;
            }
            
            log_action('upload_documento', "Caricato documento: $titolo ($codice_documento) - Categoria: $categoria_nome");
            return [
                'success' => true, 
                'message' => 'Documento caricato con successo', 
                'codice' => $codice_documento,
                'titolo' => $titolo,
                'categoria' => $categoria_nome,
                'file_size' => format_file_size($file['size'])
            ];
        } else {
            unlink($file_path_full);
            return ['success' => false, 'message' => 'Errore durante il salvataggio nel database'];
        }
    } else {
        error_log("Errore nello spostamento del file: " . error_get_last()['message']);
        return ['success' => false, 'message' => 'Errore durante il salvataggio del file'];
    }
}

function handle_elimina_documento() {
    $documento_id = intval($_POST['documento_id'] ?? 0);
    
    if (!$documento_id) {
        return ['success' => false, 'message' => 'ID documento non valido'];
    }
    
    // Soft delete
    if (db_update('documenti_archivio', ['stato' => 'eliminato'], 'id = ?', [$documento_id])) {
        log_action('elimina_documento', "Eliminato documento ID: $documento_id");
        return ['success' => true, 'message' => 'Documento eliminato con successo'];
    } else {
        return ['success' => false, 'message' => 'Errore durante l\'eliminazione'];
    }
}

function get_statistiche_documenti() {
    $stats = db_get_row("
        SELECT 
            COUNT(*) as totale_documenti,
            COUNT(CASE WHEN categoria = 'visure' THEN 1 END) as visure,
            COUNT(CASE WHEN categoria = 'certificati_rottamazione' THEN 1 END) as certificati,
            COUNT(CASE WHEN categoria = 'fatture' THEN 1 END) as fatture,
            COUNT(CASE WHEN data_creazione >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as ultimi_30_giorni,
            ROUND(SUM(dimensione_file) / 1024 / 1024, 2) as spazio_usato_mb
        FROM documenti_archivio 
        WHERE stato = 'attivo'
    ") ?: [];
    
    return $stats;
}

function generate_codice_documento($categoria) {
    $prefix = strtoupper(substr($categoria, 0, 3));
    $year = date('Y');
    $month = date('m');
    
    // Trova prossimo numero progressivo
    $last = db_get_row("
        SELECT codice_documento 
        FROM documenti_archivio 
        WHERE codice_documento LIKE '$prefix-$year-$month-%' 
        ORDER BY codice_documento DESC 
        LIMIT 1
    ");
    
    $next_num = 1;
    if ($last) {
        $parts = explode('-', $last['codice_documento']);
        $next_num = intval(end($parts)) + 1;
    }
    
    return sprintf('%s-%s-%s-%04d', $prefix, $year, $month, $next_num);
}

function get_category_folder($categoria) {
    $folders = [
        'visure' => 'visure',
        'certificati_rottamazione' => 'certificati',
        'certificati_proprieta' => 'certificati',
        'libretti_circolazione' => 'certificati',
        'certificati_carico_scarico' => 'certificati',
        'fatture' => 'fatture',
        'contratti' => 'contratti',
        'autorizzazioni' => 'autorizzazioni',
        'documenti_legali' => 'legali',
        'corrispondenza' => 'altro',
        'dichiarazioni' => 'altro',
        'altro' => 'altro'
    ];
    
    $result = $folders[$categoria] ?? 'altro';
    
    // DEBUG: Log della funzione
    error_log("get_category_folder() - Input: '$categoria', Output: '$result'");
    error_log("Categorie disponibili: " . implode(', ', array_keys($folders)));
    
    return $result;
}

function format_file_size($bytes) {
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return round($bytes / 1024, 2) . ' KB';
    } else {
        return $bytes . ' B';
    }
}
?>

<div class="container-fluid px-2 px-md-4">
    <!-- Header -->
    <div class="row mb-3">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-3">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center">
                        <div>
                            <h2 class="h4 mb-1">
                                <i class="fas fa-archive me-2 text-primary"></i>Archivio Documenti
                            </h2>
                            <p class="text-muted mb-0 small">Gestione completa documenti autodemolitore</p>
                        </div>
                        <div class="mt-2 mt-md-0 text-center text-md-end">
                            <button type="button" class="btn btn-primary btn-lg shadow-sm" data-bs-toggle="modal" data-bs-target="#uploadModal">
                                <i class="fas fa-plus-circle me-2"></i>Carica Documento
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistiche -->
    <div class="row mb-3">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-3">
                    <div class="row text-center">
                        <div class="col-6 col-md-3 mb-2 mb-md-0">
                            <div class="d-flex flex-column align-items-center">
                                <div class="text-primary h5 mb-1"><?php echo $stats['totale_documenti'] ?? 0; ?></div>
                                <small class="text-muted">Documenti</small>
                            </div>
                        </div>
                        <div class="col-6 col-md-3 mb-2 mb-md-0">
                            <div class="d-flex flex-column align-items-center">
                                <div class="text-success h5 mb-1"><?php echo $stats['visure'] ?? 0; ?></div>
                                <small class="text-muted">Visure</small>
                            </div>
                        </div>
                        <div class="col-6 col-md-3 mb-2 mb-md-0">
                            <div class="d-flex flex-column align-items-center">
                                <div class="text-warning h5 mb-1"><?php echo $stats['certificati'] ?? 0; ?></div>
                                <small class="text-muted">Certificati</small>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="d-flex flex-column align-items-center">
                                <div class="text-info h5 mb-1"><?php echo $stats['spazio_usato_mb'] ?? 0; ?> MB</div>
                                <small class="text-muted">Spazio Usato</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filtri e Ricerca -->
    <div class="row mb-3">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <form method="GET" class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label small">Ricerca</label>
                            <input type="text" class="form-control form-control-sm" name="search" 
                                   value="<?php echo htmlspecialchars($search); ?>" 
                                   placeholder="Cerca per titolo, numero, cliente...">
                        </div>
                        
                        <div class="col-md-2">
                            <label class="form-label small">Categoria</label>
                            <select class="form-select form-select-sm" name="categoria">
                                <option value="">Tutte</option>
                                <?php foreach ($categorie as $key => $label): ?>
                                    <option value="<?php echo $key; ?>" <?php echo $categoria_filtro === $key ? 'selected' : ''; ?>>
                                        <?php echo $label; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-2">
                            <label class="form-label small">Dal</label>
                            <input type="date" class="form-control form-control-sm" name="data_da" 
                                   value="<?php echo $data_da; ?>">
                        </div>
                        
                        <div class="col-md-2">
                            <label class="form-label small">Al</label>
                            <input type="date" class="form-control form-control-sm" name="data_a" 
                                   value="<?php echo $data_a; ?>">
                        </div>
                        
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-outline-primary btn-sm me-1">
                                <i class="fas fa-search"></i>
                            </button>
                            <a href="documenti.php" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-times"></i>
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Lista Documenti -->
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-light border-0 py-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <h6 class="mb-0">
                            <i class="fas fa-list me-1"></i>Documenti 
                            <span class="badge bg-primary"><?php echo $total_docs; ?></span>
                        </h6>
                        <small class="text-muted">Pagina <?php echo $page; ?> di <?php echo ceil($total_docs / $per_page); ?></small>
                    </div>
                </div>
                <div class="card-body p-0">
                    <?php if (count($documenti) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="border-0 small">Documento</th>
                                        <th class="border-0 small d-none d-md-table-cell">Categoria</th>
                                        <th class="border-0 small d-none d-lg-table-cell">Cliente</th>
                                        <th class="border-0 small d-none d-lg-table-cell">Data</th>
                                        <th class="border-0 small text-center">Azioni</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($documenti as $doc): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="me-2">
                                                        <i class="fas fa-file-<?php echo get_file_icon($doc['tipo_file']); ?> text-muted"></i>
                                                    </div>
                                                    <div>
                                                        <div class="fw-bold small"><?php echo htmlspecialchars($doc['titolo']); ?></div>
                                                        <div class="text-muted small">
                                                            <?php echo $doc['codice_documento']; ?>
                                                            <?php if ($doc['numero_documento']): ?>
                                                                • <?php echo htmlspecialchars($doc['numero_documento']); ?>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="d-md-none small text-muted">
                                                            <?php 
                                                            if ($doc['categoria'] === 'altro') {
                                                                echo !empty($doc['sottocategoria']) ? htmlspecialchars($doc['sottocategoria']) : 'Altro';
                                                            } else {
                                                                echo $categorie[$doc['categoria']] ?? $doc['categoria'];
                                                            }
                                                            ?>
                                                            <?php if ($doc['data_documento']): ?>
                                                                • <?php echo date('d/m/Y', strtotime($doc['data_documento'])); ?>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="d-none d-md-table-cell">
                                                <span class="badge bg-secondary small">
                                                    <?php 
                                                    if ($doc['categoria'] === 'altro') {
                                                        echo !empty($doc['sottocategoria']) ? htmlspecialchars($doc['sottocategoria']) : 'Altro';
                                                    } else {
                                                        echo $categorie[$doc['categoria']] ?? $doc['categoria'];
                                                    }
                                                    ?>
                                                </span>
                                            </td>
                                            <td class="d-none d-lg-table-cell small">
                                                <?php if ($doc['cliente_nome']): ?>
                                                    <div><?php echo htmlspecialchars($doc['cliente_nome']); ?></div>
                                                    <?php if ($doc['targa']): ?>
                                                        <small class="text-muted"><?php echo htmlspecialchars($doc['targa']); ?></small>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="d-none d-lg-table-cell small">
                                                <?php if ($doc['data_documento']): ?>
                                                    <?php echo date('d/m/Y', strtotime($doc['data_documento'])); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <div class="btn-group btn-group-sm" role="group">
                                                    <a href="download_documento.php?id=<?php echo $doc['id']; ?>" 
                                                       class="btn btn-outline-primary btn-sm" title="Scarica">
                                                        <i class="fas fa-download"></i>
                                                    </a>
                                                    <button type="button" class="btn btn-outline-info btn-sm" 
                                                            onclick="viewDocument(<?php echo $doc['id']; ?>)" title="Visualizza">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-outline-danger btn-sm" 
                                                            onclick="deleteDocument(<?php echo $doc['id']; ?>)" title="Elimina">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Paginazione -->
                        <?php if (ceil($total_docs / $per_page) > 1): ?>
                            <div class="card-footer bg-light border-0">
                                <nav aria-label="Paginazione documenti">
                                    <ul class="pagination pagination-sm justify-content-center mb-0">
                                        <?php if ($page > 1): ?>
                                            <li class="page-item">
                                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">
                                                    <i class="fas fa-chevron-left"></i>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                        
                                        <?php 
                                        $total_pages = ceil($total_docs / $per_page);
                                        $start_page = max(1, $page - 2);
                                        $end_page = min($total_pages, $page + 2);
                                        
                                        for ($i = $start_page; $i <= $end_page; $i++): 
                                        ?>
                                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                                                    <?php echo $i; ?>
                                                </a>
                                            </li>
                                        <?php endfor; ?>
                                        
                                        <?php if ($page < $total_pages): ?>
                                            <li class="page-item">
                                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">
                                                    <i class="fas fa-chevron-right"></i>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    </ul>
                                </nav>
                            </div>
                        <?php endif; ?>
                        
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                            <h5 class="text-muted">Nessun documento trovato</h5>
                            <p class="text-muted">Carica il primo documento o modifica i filtri di ricerca</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Upload - Mobile Optimized -->
<div class="modal fade" id="uploadModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title">
                    <i class="fas fa-plus-circle me-2"></i>Carica Documento
                </h4>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="uploadForm" enctype="multipart/form-data">
                <div class="modal-body">
                    <!-- Drag & Drop Area - Mobile Optimized -->
                    <div class="mb-4">
                        <label class="form-label fw-bold">📎 Documento *</label>
                        <div id="dropArea" class="border-2 border-dashed border-primary rounded p-4 text-center bg-light">
                            <div id="dropText">
                                <i class="fas fa-camera fa-3x text-primary mb-3"></i>
                                <h5 class="text-primary">Tocca per selezionare file</h5>
                                <p class="mb-1">Foto, PDF, documenti</p>
                                <small class="text-muted">Max 50MB</small>
                            </div>
                            <input type="file" id="fileInput" name="file" class="d-none" 
                                   accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.txt" 
                                   capture="environment" required>
                        </div>
                        <div id="filePreview" class="mt-3 d-none">
                            <div class="alert alert-success d-flex align-items-center">
                                <i class="fas fa-check-circle fa-2x me-3 text-success"></i>
                                <div class="flex-grow-1">
                                    <div id="fileName" class="fw-bold"></div>
                                    <small id="fileSize" class="text-muted"></small>
                                </div>
                                <button type="button" class="btn btn-outline-danger btn-sm" onclick="clearFile()">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Tipo Documento - Obbligatorio -->
                    <div class="mb-3">
                        <label class="form-label fw-bold">📋 Tipo di Documento *</label>
                        <select name="categoria" id="categoriaSelect" class="form-select form-select-lg" required>
                            <option value="">-- Seleziona tipo documento --</option>
                            <option value="visure">🔍 Visure</option>
                            <option value="certificati_rottamazione">🗂️ Certificati di Rottamazione</option>
                            <option value="certificati_proprieta">📄 Certificati di Proprietà</option>
                            <option value="libretti_circolazione">📓 Libretti di Circolazione</option>
                            <option value="certificati_carico_scarico">⚖️ Certificati Carico/Scarico</option>
                            <option value="fatture">💰 Fatture</option>
                            <option value="contratti">📋 Contratti</option>
                            <option value="autorizzazioni">✅ Autorizzazioni</option>
                            <option value="documenti_legali">⚖️ Documenti Legali</option>
                            <option value="corrispondenza">📧 Corrispondenza</option>
                            <option value="dichiarazioni">📝 Dichiarazioni</option>
                            <option value="altro">🔧 Altro (specificare)</option>
                        </select>
                    </div>
                    
                    <!-- Campo Tipo Personalizzato per "Altro" -->
                    <div class="mb-3 d-none" id="tipoPersonalizzatoDiv">
                        <label class="form-label fw-bold">✏️ Specifica Tipo Documento <small class="text-muted">(opzionale)</small></label>
                        <input type="text" name="sottocategoria" id="tipoPersonalizzato" class="form-control form-control-lg" 
                               placeholder="Es: Perizie, Relazioni tecniche, Verbali...">
                        <small class="text-muted">Campo opzionale - inserisci il tipo specifico se desideri</small>
                    </div>
                    
                    <!-- Titolo - Obbligatorio -->
                    <div class="mb-3">
                        <label class="form-label fw-bold">📝 Titolo Documento *</label>
                        <input type="text" name="titolo" class="form-control form-control-lg" 
                               placeholder="Es: Visura Mario Rossi" required>
                        <small class="text-muted">Inserisci un titolo descrittivo per identificare il documento</small>
                    </div>
                    
                    <!-- Descrizione - Opzionale -->
                    <div class="mb-3">
                        <label class="form-label">📄 Note aggiuntive</label>
                        <textarea name="note" class="form-control" rows="3" 
                                  placeholder="Note opzionali sul documento..."></textarea>
                        <small class="text-muted">Campo opzionale per note aggiuntive</small>
                    </div>
                    
                    <!-- Campi nascosti con valori default -->
                    <input type="hidden" name="categoria" value="altro">
                    <input type="hidden" name="numero_documento" value="">
                    <input type="hidden" name="data_documento" value="">
                    <input type="hidden" name="cliente_nome" value="">
                    <input type="hidden" name="cliente_cf_piva" value="">
                    <input type="hidden" name="targa" value="">
                    <input type="hidden" name="telaio" value="">
                    <input type="hidden" name="tags" value="">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1"></i>Annulla
                    </button>
                    <button type="submit" class="btn btn-primary btn-lg" id="uploadBtn">
                        <i class="fas fa-cloud-upload-alt me-2"></i>Carica Documento
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* Mobile First Design */
@media (max-width: 768px) {
    /* Bottoni più grandi per touch */
    .btn {
        min-height: 44px;
        font-size: 1rem;
    }
    
    .btn-lg {
        min-height: 56px;
        font-size: 1.1rem;
        padding: 12px 24px;
    }
    
    /* Form controls più grandi */
    .form-control, .form-select {
        min-height: 48px;
        font-size: 16px; /* Evita zoom su iOS */
    }
    
    .form-control-lg {
        min-height: 56px;
        font-size: 18px;
    }
    
    /* Modal più user-friendly */
    .modal-dialog {
        margin: 0.5rem;
        max-width: none;
    }
    
    .modal-body {
        padding: 1.5rem;
    }
    
    .modal-footer {
        padding: 1rem;
        gap: 10px;
    }
    
    .modal-footer .btn {
        flex: 1;
    }
    
    /* Tabelle responsive */
    .table td {
        padding: 0.75rem 0.5rem;
        vertical-align: middle;
    }
    
    .btn-group-sm .btn {
        min-height: 38px;
        padding: 0.4rem 0.6rem;
    }
    
    /* Cards più compatti */
    .card-body {
        padding: 1rem;
    }
    
    /* Drop area più evidente */
    #dropArea {
        padding: 2rem 1rem !important;
        min-height: 160px;
    }
    
    #dropArea i {
        font-size: 3rem !important;
    }
    
    #dropArea h5 {
        font-size: 1.4rem;
    }
}

/* Drag & Drop Styling - Enhanced */
#dropArea {
    transition: all 0.3s ease;
    cursor: pointer;
    border-width: 3px !important;
}

#dropArea:hover,
#dropArea.drag-over {
    border-color: #0d6efd !important;
    background-color: rgba(13, 110, 253, 0.1) !important;
    transform: scale(1.02);
}

#dropArea:active {
    transform: scale(0.98);
}

/* File preview migliorato */
#filePreview {
    transition: all 0.3s ease;
}

#filePreview .alert {
    border: none;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    background: linear-gradient(135deg, #d1edff 0%, #e8f5e8 100%);
    border-left: 4px solid #28a745;
}

#filePreview .alert-success {
    background: linear-gradient(135deg, #d1edff 0%, #e8f5e8 100%) !important;
}

#filePreview .fas {
    filter: drop-shadow(0 1px 2px rgba(0,0,0,0.1));
}

#fileName {
    font-size: 0.95rem;
    color: #2c3e50;
    word-break: break-all;
}

/* Messaggio temporaneo */
#tempMessage {
    animation: slideInDown 0.3s ease-out;
    border-radius: 10px;
    font-size: 0.9rem;
}

/* Migliora visibilità area drop */
#dropArea {
    position: relative;
    overflow: hidden;
}

#dropArea::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(13, 110, 253, 0.05);
    opacity: 0;
    transition: opacity 0.3s ease;
    pointer-events: none;
}

#dropArea:hover::before {
    opacity: 1;
}

/* Mobile: area di drop più evidente */
@media (max-width: 768px) {
    #dropArea {
        border-width: 4px !important;
        background: rgba(13, 110, 253, 0.03) !important;
    }
    
    #tempMessage {
        font-size: 0.85rem;
        padding: 0.5rem;
    }
}

/* Bottoni touch-friendly */
@media (hover: none) and (pointer: coarse) {
    .btn:hover {
        transform: none;
    }
    
    .btn:active {
        transform: scale(0.95);
    }
    
    .table tr:hover {
        background-color: transparent;
    }
}

/* Icone più grandi per readability */
.text-primary i,
.text-success i,
.text-warning i,
.text-info i {
    font-size: 1.1em;
}

/* Notifiche personalizzate */
@keyframes slideInDown {
    from {
        transform: translate(-50%, -100%);
        opacity: 0;
    }
    to {
        transform: translate(-50%, 0);
        opacity: 1;
    }
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.05); }
    100% { transform: scale(1); }
}

.alert {
    animation: slideInDown 0.5s ease-out;
    border-radius: 15px !important;
    max-width: 90vw;
    min-width: 300px;
}

.alert-success {
    background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
    border: 2px solid #28a745;
}

.alert-danger {
    background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
    border: 2px solid #dc3545;
}

.alert .fas {
    animation: pulse 2s infinite;
}

/* Spinner personalizzato */
.spinner-border-sm {
    width: 1rem;
    height: 1rem;
}

/* Loading button state */
.btn:disabled {
    opacity: 0.8;
    cursor: not-allowed;
}

/* Mobile notifications */
@media (max-width: 768px) {
    .alert {
        margin: 10px;
        max-width: calc(100vw - 20px);
        min-width: unset;
        font-size: 0.9rem;
    }
    
    .alert .fa-3x {
        font-size: 2rem !important;
    }
    
    .alert h5 {
        font-size: 1.1rem;
    }
}

/* Form enhancements */
.form-select:focus {
    border-color: #0d6efd;
    box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
}

.form-select option {
    padding: 10px;
}

/* Animazioni per il campo personalizzato */
#tipoPersonalizzatoDiv {
    transition: all 0.3s ease;
}

#tipoPersonalizzatoDiv:not(.d-none) {
    animation: slideInDown 0.3s ease-out;
}

@keyframes slideInDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Badge per categorie */
.badge {
    font-weight: normal;
    letter-spacing: 0.5px;
}

/* Tooltip personalizzati */
.form-label {
    font-weight: 600;
    margin-bottom: 0.75rem;
}

.form-control:focus,
.form-select:focus {
    border-width: 2px;
}
</style>

<script>
// Drag & Drop Upload
const dropArea = document.getElementById('dropArea');
const fileInput = document.getElementById('fileInput');
const filePreview = document.getElementById('filePreview');
const fileName = document.getElementById('fileName');
const fileSize = document.getElementById('fileSize');

// Prevent default drag behaviors
['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
    dropArea.addEventListener(eventName, preventDefaults, false);
    document.body.addEventListener(eventName, preventDefaults, false);
});

// Highlight drop area when item is dragged over it
['dragenter', 'dragover'].forEach(eventName => {
    dropArea.addEventListener(eventName, highlight, false);
});

['dragleave', 'drop'].forEach(eventName => {
    dropArea.addEventListener(eventName, unhighlight, false);
});

// Handle dropped files
dropArea.addEventListener('drop', handleDrop, false);
dropArea.addEventListener('click', () => {
    fileInput.click();
});

// Handle file selection
fileInput.addEventListener('change', handleFiles);

// Debug: log when file input changes
fileInput.addEventListener('change', function(e) {
    console.log('File input changed:', e.target.files);
});

// Gestione categoria "Altro"
document.getElementById('categoriaSelect').addEventListener('change', function() {
    const tipoPersonalizzatoDiv = document.getElementById('tipoPersonalizzatoDiv');
    const tipoPersonalizzatoInput = document.getElementById('tipoPersonalizzato');
    
    if (this.value === 'altro') {
        // Mostra il campo personalizzato
        tipoPersonalizzatoDiv.classList.remove('d-none');
        // RIMOSSO: tipoPersonalizzatoInput.required = true; (non più obbligatorio)
        
        // Animazione di entrata
        setTimeout(() => {
            tipoPersonalizzatoDiv.style.transform = 'scale(1.02)';
            setTimeout(() => {
                tipoPersonalizzatoDiv.style.transform = 'scale(1)';
            }, 150);
        }, 100);
        
        // Focus automatico su desktop
        if (window.innerWidth > 768) {
            setTimeout(() => {
                tipoPersonalizzatoInput.focus();
            }, 300);
        }
    } else {
        // Nascondi il campo personalizzato
        tipoPersonalizzatoDiv.classList.add('d-none');
        tipoPersonalizzatoInput.value = '';
    }
});

function preventDefaults(e) {
    e.preventDefault();
    e.stopPropagation();
}

function highlight(e) {
    dropArea.classList.add('drag-over');
}

function unhighlight(e) {
    dropArea.classList.remove('drag-over');
}

function handleDrop(e) {
    const dt = e.dataTransfer;
    const files = dt.files;
    handleFiles({target: {files: files}});
}

function handleFiles(e) {
    const files = e.target.files;
    if (files.length > 0) {
        const file = files[0];
        
        // Validazione immediata
        if (file.size > 52428800) { // 50MB
            showErrorMessage('File troppo grande (max 50MB)');
            clearFile();
            return;
        }
        
        const allowedTypes = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'txt'];
        const extension = file.name.split('.').pop().toLowerCase();
        
        if (!allowedTypes.includes(extension)) {
            showErrorMessage('Tipo di file non supportato');
            clearFile();
            return;
        }
        
        showFilePreview(file);
    }
}

function showFilePreview(file) {
    // Determina icona in base al tipo file
    const extension = file.name.split('.').pop().toLowerCase();
    let fileIcon = 'fas fa-file';
    let iconColor = 'text-secondary';
    
    if (['pdf'].includes(extension)) {
        fileIcon = 'fas fa-file-pdf';
        iconColor = 'text-danger';
    } else if (['jpg', 'jpeg', 'png'].includes(extension)) {
        fileIcon = 'fas fa-file-image';
        iconColor = 'text-primary';
    } else if (['doc', 'docx'].includes(extension)) {
        fileIcon = 'fas fa-file-word';
        iconColor = 'text-info';
    } else if (['xls', 'xlsx'].includes(extension)) {
        fileIcon = 'fas fa-file-excel';
        iconColor = 'text-success';
    }
    
    // Aggiorna il contenuto dell'anteprima
    fileName.innerHTML = `<i class="${fileIcon} ${iconColor} me-2"></i>${file.name}`;
    fileSize.innerHTML = formatFileSize(file.size);
    
    // Mostra l'anteprima con animazione
    filePreview.classList.remove('d-none');
    setTimeout(() => {
        filePreview.style.transform = 'scale(1.02)';
        setTimeout(() => {
            filePreview.style.transform = 'scale(1)';
        }, 150);
    }, 100);
    
    // Nascondi il testo di drop
    document.getElementById('dropText').style.display = 'none';
    
    // Feedback vibrazione su mobile
    if (navigator.vibrate) {
        navigator.vibrate(50);
    }
    
    // Se il titolo è vuoto, suggerisci un titolo basato sul nome file
    const titoloInput = document.querySelector('input[name="titolo"]');
    if (titoloInput && !titoloInput.value.trim()) {
        const suggestedTitle = file.name.replace(/\.[^/.]+$/, "").replace(/[_-]/g, ' ');
        titoloInput.placeholder = `Es: ${suggestedTitle}`;
    }
    
    // Mostra messaggio di conferma temporaneo
    showTemporaryMessage(`✅ File "${file.name}" selezionato correttamente`, 'success');
}

function showTemporaryMessage(message, type = 'info') {
    // Rimuovi messaggi esistenti
    const existingMsg = document.getElementById('tempMessage');
    if (existingMsg) {
        existingMsg.remove();
    }
    
    const alertClass = type === 'success' ? 'alert-success' : 'alert-info';
    const icon = type === 'success' ? 'fa-check-circle' : 'fa-info-circle';
    
    const messageHtml = `
        <div class="alert ${alertClass} alert-dismissible fade show mt-2" role="alert" id="tempMessage">
            <i class="fas ${icon} me-2"></i>${message}
            <button type="button" class="btn-close btn-close-sm" data-bs-dismiss="alert"></button>
        </div>
    `;
    
    // Inserisci dopo il dropArea
    document.getElementById('dropArea').insertAdjacentHTML('afterend', messageHtml);
    
    // Rimuovi automaticamente dopo 3 secondi
    setTimeout(() => {
        const msg = document.getElementById('tempMessage');
        if (msg) {
            msg.classList.remove('show');
            setTimeout(() => msg.remove(), 300);
        }
    }, 3000);
}

function clearFile() {
    fileInput.value = '';
    filePreview.classList.add('d-none');
    filePreview.style.transform = 'scale(1)';
    document.getElementById('dropText').style.display = 'block';
    
    // Ripristina placeholder titolo
    const titoloInput = document.querySelector('input[name="titolo"]');
    if (titoloInput) {
        titoloInput.placeholder = 'Es: Visura Mario Rossi';
    }
}

function formatFileSize(bytes) {
    if (bytes === 0) return '0 Bytes';
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    const formattedSize = parseFloat((bytes / Math.pow(k, i)).toFixed(2));
    
    // Aggiungi colore in base alla dimensione
    let colorClass = '';
    if (i >= 2 && formattedSize > 10) { // Più di 10MB
        colorClass = 'text-warning';
    } else if (i >= 2 && formattedSize > 25) { // Più di 25MB
        colorClass = 'text-danger';
    } else {
        colorClass = 'text-success';
    }
    
    return `<span class="${colorClass}">${formattedSize} ${sizes[i]}</span>`;
}

// Upload Form Handling
document.getElementById('uploadForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    formData.append('ajax', '1');
    formData.append('action', 'upload_documento');
    
    const uploadBtn = document.getElementById('uploadBtn');
    const originalText = uploadBtn.innerHTML;
    showLoadingState(uploadBtn);
    
    fetch('documenti.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showSuccessMessage(data);
        } else {
            showErrorMessage(data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showErrorMessage('Errore durante l\'upload del documento');
    })
    .finally(() => {
        uploadBtn.innerHTML = originalText;
        uploadBtn.disabled = false;
    });
});

// Document Actions
function viewDocument(id) {
    window.open('view_documento.php?id=' + id, '_blank');
}

function deleteDocument(id) {
    if (confirm('Sei sicuro di voler eliminare questo documento?')) {
        fetch('documenti.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'ajax=1&action=elimina_documento&documento_id=' + id
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('Errore: ' + data.message);
            }
        });
    }
}

// Success/Error Messages
function showSuccessMessage(responseData) {
    // Chiudi il modal
    const modal = bootstrap.Modal.getInstance(document.getElementById('uploadModal'));
    if (modal) {
        modal.hide();
    }
    
    const codice = responseData.codice || 'N/A';
    const titolo = responseData.titolo || 'Documento';
    const categoria = responseData.categoria || '';
    const fileSize = responseData.file_size || '';
    
    // Crea notifica di successo più dettagliata
    const successHtml = `
        <div class="position-fixed top-0 start-50 translate-middle-x" style="z-index: 9999; margin-top: 20px;">
            <div class="alert alert-success alert-dismissible fade show shadow-lg border-0" role="alert" id="successAlert">
                <div class="d-flex align-items-center">
                    <div class="text-center me-3">
                        <i class="fas fa-check-circle fa-3x text-success"></i>
                    </div>
                    <div class="flex-grow-1">
                        <h5 class="alert-heading mb-2">🎉 Documento Caricato!</h5>
                        <p class="mb-1"><strong>Titolo:</strong> ${titolo}</p>
                        <p class="mb-1"><strong>Codice:</strong> <code>${codice}</code></p>
                        ${categoria ? `<p class="mb-1"><strong>Tipo:</strong> <span class="badge bg-primary">${categoria}</span></p>` : ''}
                        ${fileSize ? `<small class="text-muted">Dimensione: ${fileSize}</small>` : ''}
                        <div class="mt-2">
                            <small class="text-success"><i class="fas fa-check me-1"></i>Salvato correttamente nell'archivio</small>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
    `;
    
    // Aggiungi al body
    document.body.insertAdjacentHTML('beforeend', successHtml);
    
    // Rimuovi automaticamente dopo 5 secondi e ricarica
    setTimeout(() => {
        const alert = document.getElementById('successAlert');
        if (alert) {
            alert.remove();
        }
        location.reload();
    }, 4000);
    
    // Feedback vibrazione su mobile
    if (navigator.vibrate) {
        navigator.vibrate([100, 50, 100]);
    }
    
    // Reset form
    document.getElementById('uploadForm').reset();
    clearFile();
}

function showErrorMessage(message) {
    // Crea notifica di errore
    const errorHtml = `
        <div class="position-fixed top-0 start-50 translate-middle-x" style="z-index: 9999; margin-top: 20px;">
            <div class="alert alert-danger alert-dismissible fade show shadow-lg border-0" role="alert" id="errorAlert">
                <div class="d-flex align-items-center">
                    <div class="text-center me-3">
                        <i class="fas fa-exclamation-triangle fa-2x text-danger"></i>
                    </div>
                    <div class="flex-grow-1">
                        <h6 class="alert-heading mb-1">❌ Errore Upload</h6>
                        <small>${message}</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
    `;
    
    // Aggiungi al body
    document.body.insertAdjacentHTML('beforeend', errorHtml);
    
    // Rimuovi automaticamente dopo 5 secondi
    setTimeout(() => {
        const alert = document.getElementById('errorAlert');
        if (alert) {
            alert.remove();
        }
    }, 5000);
    
    // Feedback vibrazione di errore su mobile
    if (navigator.vibrate) {
        navigator.vibrate([200, 100, 200, 100, 200]);
    }
}

// Animazione di caricamento migliorata
function showLoadingState(button) {
    button.innerHTML = `
        <div class="d-flex align-items-center justify-content-center">
            <div class="spinner-border spinner-border-sm me-2" role="status">
                <span class="visually-hidden">Caricamento...</span>
            </div>
            Caricamento documento...
        </div>
    `;
    button.disabled = true;
}

// Mobile-friendly table interactions
document.addEventListener('DOMContentLoaded', function() {
    // Add touch-friendly hover effects on mobile
    if (window.innerWidth <= 768) {
        document.querySelectorAll('.table tr').forEach(row => {
            row.addEventListener('touchstart', function() {
                this.style.backgroundColor = '#f8f9fa';
            });
            row.addEventListener('touchend', function() {
                setTimeout(() => {
                    this.style.backgroundColor = '';
                }, 150);
            });
        });
    }
    
    // Auto-focus su titolo quando si apre il modal
    document.getElementById('uploadModal').addEventListener('shown.bs.modal', function() {
        const titoloInput = document.querySelector('input[name="titolo"]');
        if (titoloInput && window.innerWidth > 768) { // Solo su desktop per evitare keyboard su mobile
            setTimeout(() => {
                titoloInput.focus();
            }, 300);
        }
    });
    
    // Reset form quando si chiude il modal
    document.getElementById('uploadModal').addEventListener('hidden.bs.modal', function() {
        // Reset form
        document.getElementById('uploadForm').reset();
        clearFile();
        
        // Nascondi campo personalizzato
        const tipoPersonalizzatoDiv = document.getElementById('tipoPersonalizzatoDiv');
        const tipoPersonalizzatoInput = document.getElementById('tipoPersonalizzato');
        tipoPersonalizzatoDiv.classList.add('d-none');
        tipoPersonalizzatoInput.value = '';
    });
});
</script>

<?php
function get_file_icon($extension) {
    $icons = [
        'pdf' => 'pdf',
        'jpg' => 'image',
        'jpeg' => 'image',
        'png' => 'image',
        'doc' => 'word',
        'docx' => 'word',
        'xls' => 'excel',
        'xlsx' => 'excel',
        'txt' => 'alt'
    ];
    
    return $icons[$extension] ?? 'alt';
}

require_once '../templates/footer.php';
?> 