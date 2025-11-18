<?php
/**
 * Vehicle State Verification page - Step 1 of the demolition workflow
 * 
 * Displays a table of all registered vehicles with search functionality
 * and allows verification/rejection for the demolition process
 */

// Handle AJAX requests FIRST (before any output)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    // Suppress any error output
    error_reporting(0);
    
    // Include necessary files for AJAX
    require_once '../includes/functions.php';
    require_once '../includes/db.php';
    
    // Initialize app (sessions, etc.)
    if (!function_exists('init_app')) {
        // Start session if not already started
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    } else {
        init_app();
    }
    
    // Clear any output and set JSON header
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    // Check login for AJAX requests
    if (!is_logged_in()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Non autorizzato']);
        exit;
    }
    
    if ($_POST['action'] === 'test_ajax') {
        echo json_encode([
            'success' => true,
            'message' => 'Test AJAX funzionante!',
            'timestamp' => date('Y-m-d H:i:s'),
            'server_ok' => true
        ]);
        exit;
    }
    
    if ($_POST['action'] === 'update_vehicle_status') {
        $vehicle_id = intval($_POST['vehicle_id']);
        $status = $_POST['status']; // 'verificato' or 'rifiutato'
        $notes = trim($_POST['notes'] ?? '');
        $motivo_rifiuto = trim($_POST['motivo_rifiuto'] ?? '');
        
        if (in_array($status, ['verificato', 'rifiutato'])) {
            // Prepare the update data
            $updateData = ['stato' => $status];
            
            if ($status === 'rifiutato' && !empty($motivo_rifiuto)) {
                $updateData['note'] = $motivo_rifiuto;
            } elseif (!empty($notes)) {
                $updateData['note'] = $notes;
            }
            
            // Use db_update function
            $success = db_update('veicoli', $updateData, 'id = ?', [$vehicle_id]);
            
            if ($success || $success === 0) {
                echo json_encode(['success' => true, 'message' => 'Stato aggiornato con successo']);
            } else {
                // Log errore SQL
                global $conn;
                $errorMsg = '';
                if (isset($conn) && $conn) {
                    $errorMsg = mysqli_error($conn);
                }
                echo json_encode(['success' => false, 'message' => "Errore durante l'aggiornamento", 'sql_error' => $errorMsg]);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Stato non valido']);
        }
    }
    
    elseif ($_POST['action'] === 'upload_visura') {
        $vehicle_id = intval($_POST['vehicle_id']);
        
        // Debug info
        $debug_info = [
            'vehicle_id' => $vehicle_id,
            'files_received' => isset($_FILES['visura_file']),
            'post_data' => array_keys($_POST),
            'server_info' => [
                'php_version' => PHP_VERSION,
                'upload_max_filesize' => ini_get('upload_max_filesize'),
                'post_max_size' => ini_get('post_max_size'),
                'max_execution_time' => ini_get('max_execution_time'),
                'memory_limit' => ini_get('memory_limit')
            ]
        ];
        
        // Test database connection
        try {
            // Test if we can query the database
            $test_query = "SELECT COUNT(*) as count FROM veicoli LIMIT 1";
            $test_result = db_get_row($test_query);
            $debug_info['db_test'] = 'OK - Count: ' . ($test_result ? $test_result['count'] : 'null');
        } catch (Exception $e) {
            $debug_info['db_test'] = 'ERROR: ' . $e->getMessage();
        }
        
        if (!isset($_FILES['visura_file'])) {
            echo json_encode([
                'success' => false, 
                'message' => 'Nessun file ricevuto',
                'debug' => $debug_info
            ]);
            exit;
        }
        
        $file = $_FILES['visura_file'];
        $debug_info['file_info'] = [
            'name' => $file['name'],
            'size' => $file['size'],
            'error' => $file['error'],
            'tmp_name' => $file['tmp_name']
        ];
        
        // Check for upload errors
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error_messages = [
                UPLOAD_ERR_INI_SIZE => 'File troppo grande (php.ini)',
                UPLOAD_ERR_FORM_SIZE => 'File troppo grande (form)',
                UPLOAD_ERR_PARTIAL => 'Upload parziale',
                UPLOAD_ERR_NO_FILE => 'Nessun file',
                UPLOAD_ERR_NO_TMP_DIR => 'Cartella temporanea mancante',
                UPLOAD_ERR_CANT_WRITE => 'Errore scrittura',
                UPLOAD_ERR_EXTENSION => 'Upload bloccato da estensione'
            ];
            
            $error_msg = $error_messages[$file['error']] ?? 'Errore sconosciuto: ' . $file['error'];
            echo json_encode([
                'success' => false, 
                'message' => 'Errore upload: ' . $error_msg,
                'debug' => $debug_info
            ]);
            exit;
        }
        
        // Check file type
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'])) {
            echo json_encode([
                'success' => false, 
                'message' => 'Formato file non supportato. Usa PDF, JPG o PNG. Ricevuto: ' . $ext,
                'debug' => $debug_info
            ]);
            exit;
        }
        
        // Check file size (max 5MB)
        if ($file['size'] > 5 * 1024 * 1024) {
            echo json_encode([
                'success' => false, 
                'message' => 'File troppo grande. Massimo 5MB. Dimensione: ' . round($file['size'] / 1024 / 1024, 2) . 'MB',
                'debug' => $debug_info
            ]);
            exit;
        }
        
        // Create upload directory if not exists
        $uploadDir = __DIR__ . '/../uploads/visure/';
        $debug_info['upload_dir'] = $uploadDir;
        $debug_info['dir_exists'] = is_dir($uploadDir);
        
        if (!is_dir($uploadDir)) {
            $created = mkdir($uploadDir, 0755, true);
            $debug_info['dir_created'] = $created;
            if (!$created) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Impossibile creare la cartella di upload',
                    'debug' => $debug_info
                ]);
                exit;
            }
        }
        
        $debug_info['dir_writable'] = is_writable($uploadDir);
        
        // Generate unique filename
        $filename = 'visura_' . $vehicle_id . '_' . date('Ymd_His') . '.' . $ext;
        $destination = $uploadDir . $filename;
        $debug_info['destination'] = $destination;
        
        if (move_uploaded_file($file['tmp_name'], $destination)) {
            $debug_info['file_moved'] = true;
            $debug_info['file_exists'] = file_exists($destination);
            
            // Save to database
            try {
            $success = db_insert('documenti', [
                'veicolo_id' => $vehicle_id,
                'tipo_documento' => 'visura',
                'file_path' => 'visure/' . $filename
            ]);
                
                $debug_info['db_insert_result'] = $success;
            
            if ($success) {
                    echo json_encode([
                        'success' => true, 
                        'message' => 'Visura caricata con successo', 
                        'filename' => $filename,
                        'debug' => $debug_info
                    ]);
            } else {
                    echo json_encode([
                        'success' => false, 
                        'message' => 'Errore salvataggio nel database - Inserimento fallito',
                        'debug' => $debug_info
                    ]);
                }
            } catch (Exception $e) {
                $debug_info['db_error'] = $e->getMessage();
                echo json_encode([
                    'success' => false, 
                    'message' => 'Errore database: ' . $e->getMessage(),
                    'debug' => $debug_info
                ]);
            }
        } else {
            $debug_info['file_moved'] = false;
            echo json_encode([
                'success' => false, 
                'message' => 'Errore durante il caricamento del file. Verifica i permessi della cartella.',
                'debug' => $debug_info
            ]);
        }
    }
    
    exit;
}

// Include solo le funzioni necessarie, non l'header completo
require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application
init_app();

// Verifica login e ruolo segreteria
if (!is_logged_in()) {
    redirect('pages/login.php');
    exit;
}

// Verifica ruolo segreteria
if ($_SESSION['ruolo'] !== 'segreteria' && $_SESSION['ruolo'] !== 'amministratore') {
    redirect('pages/dashboard.php');
    exit;
}

// Get vehicle statistics using db_get_row function
$stats_query = "SELECT 
    COUNT(*) as totale,
    SUM(CASE WHEN stato = 'attesa' THEN 1 ELSE 0 END) as in_attesa,
    SUM(CASE WHEN stato = 'verificato' THEN 1 ELSE 0 END) as verificati,
    SUM(CASE WHEN stato = 'rifiutato' THEN 1 ELSE 0 END) as rifiutati
    FROM veicoli";
$stats = db_get_row($stats_query);

// If no stats found, initialize with zeros
if (!$stats) {
    $stats = ['totale' => 0, 'in_attesa' => 0, 'verificati' => 0, 'rifiutati' => 0];
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Controlla Stato Visure - <?= APP_NAME ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/workflow-nav.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #6366f1;
            --primary-dark: #4f46e5;
            --secondary-color: #8b5cf6;
            --success-color: #10b981;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --info-color: #3b82f6;
            --light-bg: #f8fafc;
            --white: #ffffff;
            --gray-100: #f1f5f9;
            --gray-200: #e2e8f0;
            --gray-300: #cbd5e1;
            --gray-600: #475569;
            --gray-700: #334155;
            --gray-800: #1e293b;
            --shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: var(--light-bg);
            color: var(--gray-800);
            line-height: 1.6;
        }

        /* Header personalizzato per segreteria */
        .segreteria-header {
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
            padding: 1rem 2rem;
            box-shadow: var(--shadow);
            position: relative;
        }

        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            max-width: 1400px;
            margin: 0 auto;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 700;
            font-size: 1.5rem;
            color: var(--primary-color);
        }

        .logo i {
            background: var(--primary-color);
            color: var(--white);
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
        }

        .page-title {
            color: var(--gray-700);
            font-size: 1.1rem;
            font-weight: 500;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        /* Menu a tendina utente */
        .user-dropdown {
            position: relative;
        }

        .user-trigger {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            cursor: pointer;
            padding: 0.75rem 1rem;
            border-radius: 10px;
            transition: all 0.2s;
            background: var(--gray-100);
            border: 1px solid var(--gray-200);
        }

        .user-trigger:hover {
            background: var(--gray-200);
            transform: translateY(-1px);
        }

        .user-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: var(--primary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-weight: 600;
            font-size: 0.9rem;
        }

        .user-info {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .user-name {
            font-weight: 600;
            color: var(--gray-800);
            font-size: 0.9rem;
        }

        .user-role {
            color: var(--gray-600);
            font-size: 0.8rem;
            text-transform: capitalize;
        }

        .dropdown-arrow {
            color: var(--gray-600);
            transition: transform 0.2s;
        }

        .user-dropdown.active .dropdown-arrow {
            transform: rotate(180deg);
        }

        .dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            background: var(--white);
            border: 1px solid var(--gray-200);
            border-radius: 10px;
            box-shadow: var(--shadow-lg);
            min-width: 200px;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.2s;
            z-index: 1000;
            margin-top: 0.5rem;
        }

        .user-dropdown.active .dropdown-menu {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            color: var(--gray-700);
            text-decoration: none;
            transition: background 0.2s;
            border-bottom: 1px solid var(--gray-100);
        }

        .dropdown-item:last-child {
            border-bottom: none;
        }

        .dropdown-item:hover {
            background: var(--gray-100);
            color: var(--primary-color);
        }

        .dropdown-item.logout {
            color: var(--danger-color);
        }

        .dropdown-item.logout:hover {
            background: #fef2f2;
            color: var(--danger-color);
        }

        /* Main Content */
        .main-content {
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
        }

        .dashboard-header {
            margin-bottom: 2rem;
        }

        .dashboard-title {
            font-size: 2rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .gradient-name {
            background: linear-gradient(135deg, #8b5cf6, #3b82f6);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-weight: 800;
        }

        .dashboard-title i {
            color: #f59e0b;
            font-size: 1.5rem;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.1); opacity: 0.8; }
            100% { transform: scale(1); opacity: 1; }
        }

        .dashboard-subtitle {
            color: var(--gray-600);
            font-size: 1.125rem;
        }



        /* Cards personalizzate */
        .card {
            border: none;
            border-radius: 16px;
            box-shadow: var(--shadow-lg);
            background: var(--white);
        }

        .card-header {
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
            border-radius: 16px 16px 0 0 !important;
        }

        /* Bottoni personalizzati */
        .btn-primary {
            background: var(--primary-color);
            border-color: var(--primary-color);
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            border-color: var(--primary-dark);
        }

        /* Badge personalizzati */
        .badge {
            border-radius: 8px;
            font-weight: 600;
        }

        /* Table personalizzata */
        .table {
            border-radius: 12px;
            overflow: hidden;
        }

        .table-dark {
            background: var(--gray-800);
        }

        /* Barra di ricerca migliorata */
        .search-container {
            position: relative;
        }

        .bg-gradient-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
        }

        .input-group .form-control:focus {
            box-shadow: none;
            border-color: var(--primary-color);
        }

        .input-group .btn {
            border-left: 1px solid var(--gray-200);
        }

        /* Box veicoli eleganti */
        .vehicle-card {
            background: var(--white);
            border-radius: 16px;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            transition: all 0.3s ease;
            height: 100%;
            overflow: hidden;
        }

        .vehicle-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            border-color: var(--primary-color);
        }

        .vehicle-header {
            background: linear-gradient(135deg, var(--gray-100), var(--gray-200));
            padding: 1.5rem;
            border-bottom: 1px solid var(--gray-200);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .vehicle-targa {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--gray-800);
        }

        .vehicle-targa i {
            color: var(--primary-color);
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
        }

        .status-warning {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            color: #92400e;
            border: 1px solid #f59e0b;
        }

        .vehicle-body {
            padding: 1.5rem;
        }

        .vehicle-info {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding: 0.5rem 0;
            border-bottom: 1px solid var(--gray-100);
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            font-weight: 600;
            color: var(--gray-600);
            font-size: 0.875rem;
            min-width: 100px;
        }

        .info-value {
            color: var(--gray-800);
            font-weight: 500;
            text-align: right;
            flex: 1;
        }

        .telaio-code {
            font-family: 'Courier New', monospace;
            background: var(--gray-100);
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.8rem;
        }

        .vehicle-footer {
            padding: 1.5rem;
            background: var(--gray-50);
            border-top: 1px solid var(--gray-200);
        }

        .vehicle-footer .btn {
            border-radius: 12px;
            font-weight: 600;
            padding: 0.75rem 1.5rem;
        }

        /* Stato vuoto */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: var(--gray-600);
        }

        .empty-icon {
            font-size: 4rem;
            color: var(--gray-300);
            margin-bottom: 1rem;
        }

        .empty-state h4 {
            color: var(--gray-700);
            margin-bottom: 0.5rem;
        }

        /* Responsive migliorato */
        @media (max-width: 1200px) {
            .vehicle-box {
                margin-bottom: 1.5rem;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            

            
            .vehicle-header {
                padding: 1rem;
                flex-direction: column;
                gap: 0.5rem;
                text-align: center;
            }
            
            .vehicle-targa {
                font-size: 1.1rem;
            }
            
            .vehicle-body {
                padding: 1rem;
            }
            
            .vehicle-footer {
                padding: 1rem;
            }
            
            .info-row {
                flex-direction: column;
                gap: 0.25rem;
                text-align: left;
            }
            
            .info-label {
                min-width: auto;
            }
            
            .info-value {
                text-align: left;
            }
        }

        @media (max-width: 576px) {
            .search-container .input-group {
                flex-direction: column;
            }
            
            .search-container .input-group > * {
                border-radius: 8px !important;
                margin-bottom: 0.5rem;
            }
            
            .vehicle-card {
                margin-bottom: 1rem;
            }
        }
    </style>
</head>
<body>
    <!-- Header personalizzato per segreteria -->
    <header class="segreteria-header">
        <div class="header-content">
            <div class="header-left">
                <div class="logo">
                    <i class="fas fa-car-crash"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">Controlla Stato Visure</div>
            </div>
            
            <div class="header-right">
                <!-- Menu a tendina utente -->
                <div class="user-dropdown" id="userDropdown">
                    <div class="user-trigger" onclick="toggleUserDropdown()">
                        <div class="user-avatar">
                            <?= strtoupper(substr($_SESSION['nome'] ?? 'U', 0, 1)) ?>
                        </div>
                        <div class="user-info">
                            <div class="user-name"><?= $_SESSION['nome'] ?? 'Utente' ?></div>
                            <div class="user-role"><?= ucfirst($_SESSION['ruolo'] ?? 'operatore') ?></div>
                        </div>
                        <i class="fas fa-chevron-down dropdown-arrow"></i>
                    </div>
                    
                    <div class="dropdown-menu">
                        <a href="profilo.php" class="dropdown-item">
                            <i class="fas fa-user"></i>
                            <span>Profilo</span>
                        </a>
                        <a href="impostazioni.php" class="dropdown-item">
                            <i class="fas fa-cog"></i>
                            <span>Impostazioni</span>
                        </a>
                        <div style="border-top: 1px solid var(--gray-200); margin: 0.5rem 0;"></div>
                        <a href="../logout.php" class="dropdown-item logout">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>Logout</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <div class="main-content">
        <?php
        // Include il template del menu workflow
        require_once '../templates/workflow_nav.php';
        renderWorkflowNav('verifica');
        ?>

        <div class="dashboard-header">
        </div>

<!-- Statistics Pills - Compact -->
<div class="row mb-3">
    <div class="col-12">
        <div class="card">
            <div class="card-body py-2">
                <div class="row text-center">
                    <div class="col-md-3 col-6 mb-2">
                        <div class="d-flex align-items-center justify-content-center">
                            <i class="fas fa-car text-primary me-2"></i>
                            <div>
                                <strong class="h6 mb-0"><?php echo $stats['totale']; ?></strong>
                                <small class="text-muted d-block">Totale</small>
            </div>
        </div>
    </div>
                    <div class="col-md-3 col-6 mb-2">
                        <div class="d-flex align-items-center justify-content-center">
                            <i class="fas fa-clock text-warning me-2"></i>
                            <div>
                                <strong class="h6 mb-0 text-warning"><?php echo $stats['in_attesa']; ?></strong>
                                <small class="text-muted d-block">In Attesa</small>
            </div>
        </div>
    </div>
                    <div class="col-md-3 col-6 mb-2">
                        <div class="d-flex align-items-center justify-content-center">
                            <i class="fas fa-check-circle text-success me-2"></i>
                            <div>
                                <strong class="h6 mb-0 text-success"><?php echo $stats['verificati']; ?></strong>
                                <small class="text-muted d-block">Verificati</small>
            </div>
        </div>
    </div>
                    <div class="col-md-3 col-6 mb-2">
                        <div class="d-flex align-items-center justify-content-center">
                            <i class="fas fa-times-circle text-danger me-2"></i>
                            <div>
                                <strong class="h6 mb-0 text-danger"><?php echo $stats['rifiutati']; ?></strong>
                                <small class="text-muted d-block">Rifiutati</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Barra di ricerca migliorata -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-body p-4">
                <div class="row align-items-end">
                    <div class="col-lg-8 col-md-7 mb-3">
                        <label for="globalSearch" class="form-label fw-semibold mb-2">
                            <i class="fas fa-search me-2"></i>Ricerca Veloce
                        </label>
                        <div class="search-container">
                            <div class="input-group input-group-lg shadow-sm">
                                <span class="input-group-text bg-gradient-primary text-white border-0">
                                    <i class="fas fa-search"></i>
                                </span>
                                <input type="text" class="form-control border-0 ps-0" id="globalSearch" 
                                       placeholder="Digita targa, telaio, marca, modello o nome proprietario...">
                                <button type="button" class="btn btn-outline-secondary border-0" id="clearSearch">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                            <div class="search-info mt-2">
                                <small class="text-muted">
                                    <i class="fas fa-info-circle me-1"></i>Ricerca istantanea - inizia a digitare per filtrare
                                </small>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4 col-md-5 mb-3">
                        <div class="d-flex gap-2 justify-content-md-end">
                            <button type="button" class="btn btn-outline-primary" id="testAjax">
                                <i class="fas fa-cog me-1"></i>Test AJAX
                            </button>
                            <button type="button" class="btn btn-outline-secondary" id="toggleView">
                                <i class="fas fa-th-large me-1"></i>Vista Box
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Veicoli in Box Eleganti -->
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="fas fa-car me-2"></i>Veicoli Registrati
                </h5>
                <div class="text-muted small" id="tableInfo">
                    Caricamento...
                </div>
            </div>
            <div class="card-body">
                <!-- Vista Tabella (nascosta di default) -->
                <div class="table-view d-none">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover table-bordered align-middle shadow-sm rounded" id="veicoliTable" style="background: #fff;">
                            <thead class="table-dark">
                                <tr>
                                    <th class="text-center">Targa</th>
                                    <th class="text-center">Telaio</th>
                                    <th>Marca/Modello</th>
                                    <th>Proprietario</th>
                                    <th class="text-center">Registrato il</th>
                                    <th class="text-center">Stato</th>
                                    <th class="text-center">Azioni</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                // Query for vehicles with all needed data using db_get_rows
                                $query = "SELECT v.*, 
                                         DATE_FORMAT(v.data_creazione, '%d/%m/%Y %H:%i') as data_formatted,
                                         CASE 
                                             WHEN v.stato = 'attesa' THEN 'In Attesa'
                                             WHEN v.stato = 'verificato' THEN 'Verificato'
                                             WHEN v.stato = 'rifiutato' THEN 'Rifiutato'
                                             ELSE UPPER(v.stato)
                                         END as stato_display
                                         FROM veicoli v 
                                         WHERE v.stato = 'attesa'
                                         AND v.tipo_veicolo IS NOT NULL 
                                         AND v.nazione IS NOT NULL
                                         AND v.targa IS NOT NULL 
                                         AND v.telaio IS NOT NULL
                                         AND v.marca IS NOT NULL
                                         AND v.modello IS NOT NULL
                                         AND v.peso > 0
                                         AND v.nome IS NOT NULL
                                         AND v.cognome IS NOT NULL
                                         AND v.proprietario IS NOT NULL
                                         AND v.codice_fiscale IS NOT NULL
                                         AND v.regione IS NOT NULL
                                         ORDER BY v.data_creazione DESC";
                                $vehicles = db_get_rows($query);

                                if ($vehicles && count($vehicles) > 0):
                                    foreach ($vehicles as $row):
                                ?>
                                <tr class="align-middle vehicle-row">
                                    <td class="fw-bold text-center fs-5"><?php echo htmlspecialchars($row['targa']); ?></td>
                                    <td class="text-muted small text-center"><code><?php echo htmlspecialchars($row['telaio']); ?></code></td>
                                    <td><?php echo htmlspecialchars($row['marca'] . ' ' . $row['modello']); ?></td>
                                    <td>
                                        <?php echo htmlspecialchars($row['proprietario']); ?>
                                        <?php if (!empty($row['nome']) && !empty($row['cognome'])): ?>
                                            <br><small class="text-muted"><?php echo htmlspecialchars($row['nome'] . ' ' . $row['cognome']); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center"><?php echo $row['data_formatted']; ?></td>
                                    <td class="text-center">
                                        <span class="badge bg-warning text-dark px-3 py-2 fs-6 shadow-sm" style="font-size:1rem;">In Attesa</span>
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-primary btn-sm process-btn px-3 py-2 rounded-pill shadow-sm" 
                                                data-id="<?php echo $row['id']; ?>"
                                                data-targa="<?php echo htmlspecialchars($row['targa']); ?>"
                                                data-proprietario="<?php echo htmlspecialchars($row['proprietario']); ?>">
                                            <i class="fas fa-eye"></i> Verifica
                                        </button>
                                    </td>
                                </tr>
                                <?php 
                                    endforeach;
                                else:
                                ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-2x mb-2"></i><br>
                                        Nessun veicolo registrato
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Vista Box (default) -->
                <div class="box-view">
                    <div class="row" id="vehiclesGrid">
                        <?php
                        if ($vehicles && count($vehicles) > 0):
                            foreach ($vehicles as $row):
                        ?>
                        <div class="col-xl-4 col-lg-6 col-md-6 col-sm-12 mb-4 vehicle-box">
                            <div class="vehicle-card">
                                <div class="vehicle-header">
                                    <div class="vehicle-targa">
                                        <i class="fas fa-car me-2"></i>
                                        <?php echo htmlspecialchars($row['targa']); ?>
                                    </div>
                                    <div class="vehicle-status">
                                        <span class="status-badge status-warning">
                                            <i class="fas fa-clock me-1"></i>In Attesa
                                        </span>
                                    </div>
                                </div>
                                
                                <div class="vehicle-body">
                                    <div class="vehicle-info">
                                        <div class="info-row">
                                            <span class="info-label">Marca/Modello:</span>
                                            <span class="info-value"><?php echo htmlspecialchars($row['marca'] . ' ' . $row['modello']); ?></span>
                                        </div>
                                        <div class="info-row">
                                            <span class="info-label">Telaio:</span>
                                            <span class="info-value telaio-code"><?php echo htmlspecialchars($row['telaio']); ?></span>
                                        </div>
                                        <div class="info-row">
                                            <span class="info-label">Proprietario:</span>
                                            <span class="info-value"><?php echo htmlspecialchars($row['proprietario']); ?></span>
                                        </div>
                                        <?php if (!empty($row['nome']) && !empty($row['cognome'])): ?>
                                        <div class="info-row">
                                            <span class="info-label">Nome:</span>
                                            <span class="info-value"><?php echo htmlspecialchars($row['nome'] . ' ' . $row['cognome']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <div class="info-row">
                                            <span class="info-label">Registrato:</span>
                                            <span class="info-value"><?php echo $row['data_formatted']; ?></span>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="vehicle-footer">
                                    <button type="button" class="btn btn-primary w-100 process-btn" 
                                            data-id="<?php echo $row['id']; ?>"
                                            data-targa="<?php echo htmlspecialchars($row['targa']); ?>"
                                            data-proprietario="<?php echo htmlspecialchars($row['proprietario']); ?>">
                                        <i class="fas fa-eye me-2"></i>Verifica Veicolo
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php 
                            endforeach;
                        else:
                        ?>
                        <div class="col-12">
                            <div class="empty-state">
                                <div class="empty-icon">
                                    <i class="fas fa-inbox"></i>
                                </div>
                                <h4>Nessun veicolo registrato</h4>
                                <p class="text-muted">Non ci sono veicoli in attesa di verifica al momento.</p>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Simplified Verification Modal -->
<div class="modal fade" id="verificationModal" tabindex="-1" aria-labelledby="verificationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="verificationModalLabel">Verifica Veicolo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <!-- Visible Steps Progress -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card bg-light">
                            <div class="card-body py-2">
                                <div class="row text-center">
                                    <div class="col-md-4">
                                        <div class="step-indicator" id="stepIndicator1">
                                            <i class="fas fa-info-circle fa-2x text-primary mb-1"></i>
                                            <h6 class="text-primary">1. Informazioni</h6>
                                            <small class="text-muted">Dettagli veicolo</small>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="step-indicator" id="stepIndicator2">
                                            <i class="fas fa-upload fa-2x text-muted mb-1" id="step2Icon"></i>
                                            <h6 class="text-muted" id="step2Title">2. Carica Visura</h6>
                                            <small class="text-muted">Dal portale trasporti</small>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="step-indicator" id="stepIndicator3">
                                            <i class="fas fa-check-circle fa-2x text-muted mb-1" id="step3Icon"></i>
                                            <h6 class="text-muted" id="step3Title">3. Decisione</h6>
                                            <small class="text-muted">Approva o rifiuta</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Step Content -->
                <div class="step-content">
                <!-- Step 1: Vehicle Info -->
                <div class="verification-step" id="step1">
                    <div class="card">
                        <div class="card-body">
                                <h6>Informazioni Veicolo</h6>
                            <div class="row">
                                <div class="col-md-6">
                                        <strong>Targa:</strong> <span id="modalTarga" class="badge bg-primary"></span>
                                </div>
                                <div class="col-md-6">
                                    <strong>Proprietario:</strong> <span id="modalProprietario"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="text-center mt-3">
                        <button type="button" class="btn btn-primary" id="nextStep1">
                                Inizia Verifica <i class="fas fa-arrow-right"></i>
                        </button>
                    </div>
                </div>
                
                <!-- Step 2: Upload Visura -->
                <div class="verification-step d-none" id="step2">
                        <div class="card">
                            <div class="card-body">
                                <h6>Carica Visura dal Portale Trasporti</h6>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> 
                                    Carica la visura ottenuta dal Portale del Trasporto per procedere con la verifica.
                    </div>
                    
                        <div class="mb-3">
                            <label for="visuraFile" class="form-label">Seleziona file visura</label>
                            <input type="file" class="form-control" id="visuraFile" name="visura_file" accept=".pdf,.jpg,.jpeg,.png" required>
                            <div class="form-text">Formati supportati: PDF, JPG, PNG (max 5MB)</div>
                        </div>
                        
                        <div class="upload-progress d-none">
                            <div class="progress mb-2">
                                <div class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%"></div>
                            </div>
                            <div class="text-center">
                                <small class="text-muted">Caricamento in corso...</small>
                            </div>
                        </div>
                        
                        <div class="upload-result"></div>
                            </div>
                        </div>
                    <div class="text-center mt-3">
                            <button type="button" class="btn btn-outline-secondary me-2" id="backStep2">
                            <i class="fas fa-arrow-left"></i> Indietro
                        
                        <button type="button" class="btn btn-success" id="uploadVisura">
                            <i class="fas fa-upload"></i> Carica Visura
                        </button>
                    </div>
                </div>
                
                <!-- Step 2.5: Conferma post-upload -->
                <div class="verification-step d-none" id="step2_5">
                    <div class="card border-info">
                        <div class="card-body text-center">
                            <i class="fas fa-question-circle fa-3x text-info mb-3"></i>
                            <h5 class="mb-3">Vuoi proseguire a registrare il veicolo al portale dei trasporti?</h5>
                            <div class="d-grid gap-2 d-md-flex justify-content-md-center">
                                <a id="proseguiRegistrazioneBtn" href="#" class="btn btn-success btn-lg px-4"><i class="fas fa-arrow-right me-2"></i>Procedi</a>
                                <button id="altraVisuraBtn" class="btn btn-primary btn-lg px-4"><i class="fas fa-file-upload me-2"></i>Inserisci un'altra visura</button>
                                <a href="../pages/dashboard.php" class="btn btn-secondary btn-lg px-4"><i class="fas fa-home me-2"></i>Torna alla Dashboard</a>
                            </div>
                        </div>
                    </div>
                </div>
                
                    <!-- Step 3: Quick Decision -->
                <div class="verification-step d-none" id="step3">
                        <div class="card">
                            <div class="card-body">
                                <h6>Decisione sulla Verifica</h6>
                                <p>Basandoti sulla visura caricata, scegli:</p>
                                
                                <div class="row">
                        <div class="col-md-6">
                                        <div class="card border-success">
                                <div class="card-body text-center">
                                                <i class="fas fa-check-circle text-success fa-2x mb-2"></i>
                                                <h6>Approva Veicolo</h6>
                                                <textarea class="form-control mb-2" id="approveNotes" placeholder="Note (opzionale)" rows="2"></textarea>
                                                <button type="button" class="btn btn-success" id="approveVehicle">
                                        <i class="fas fa-thumbs-up"></i> Approva
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                                        <div class="card border-danger">
                                <div class="card-body text-center">
                                                <i class="fas fa-times-circle text-danger fa-2x mb-2"></i>
                                                <h6>Rifiuta Veicolo</h6>
                                                <textarea class="form-control mb-2" id="rejectReason" placeholder="Motivo rifiuto (obbligatorio)" rows="2" required></textarea>
                                                <button type="button" class="btn btn-danger" id="rejectVehicle">
                                        <i class="fas fa-thumbs-down"></i> Rifiuta
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                            </div>
                        </div>
                    <div class="text-center mt-3">
                        <button type="button" class="btn btn-outline-secondary" id="backStep3">
                            <i class="fas fa-arrow-left"></i> Indietro
                        </button>
                        </div>
                    </div>
                </div>
                
                <!-- Step 4: Conferma finale -->
                <div class="verification-step d-none" id="step4">
                    <div class="card border-success">
                        <div class="card-body text-center">
                            <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                            <h4 class="mb-3">Operazione completata!</h4>
                            <p class="lead">Il veicolo è stato aggiornato con successo.</p>
                            <div class="d-grid gap-2 d-md-flex justify-content-md-center mt-4">
                                <a id="proseguiBtn" class="btn btn-success btn-lg px-5" href="#">Procedi</a>
                                <a href="../pages/dashboard.php" class="btn btn-secondary btn-lg px-5">Torna alla Home</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>



<style>
.card {
    box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
    border: 1px solid rgba(0, 0, 0, 0.125);
}

.table th {
    border-top: none;
    font-weight: 600;
    font-size: 0.875rem;
}

.btn-group-sm > .btn {
    padding: 0.25rem 0.4rem;
}

.badge {
    font-size: 0.75rem;
}

.dataTables_wrapper .dataTables_length,
.dataTables_wrapper .dataTables_filter,
.dataTables_wrapper .dataTables_info,
.dataTables_wrapper .dataTables_paginate {
    margin-top: 10px;
}

.verification-step {
    min-height: 200px;
}

.upload-progress .progress-bar {
    transition: width 0.3s ease;
}

.step-indicator {
    padding: 10px;
    transition: all 0.3s ease;
}

.step-indicator i {
    transition: color 0.3s ease;
}

.step-indicator h6 {
    transition: color 0.3s ease;
    margin-bottom: 0;
}

.step-content {
    background: #f8f9fa;
    border-radius: 0.375rem;
    padding: 15px;
}

/* Compact statistics */
.row .col-md-3 .d-flex {
    min-height: 60px;
}

@media (max-width: 768px) {
    .btn-group-sm {
        display: flex;
        flex-direction: column;
    }
    
    .btn-group-sm > .btn {
        margin-bottom: 2px;
        border-radius: 0.25rem !important;
    }
    
    .step-indicator {
        margin-bottom: 10px;
    }
}
</style>



    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
    <script>
        // Funzione per toggle del menu a tendina utente
        function toggleUserDropdown() {
            const dropdown = document.getElementById('userDropdown');
            dropdown.classList.toggle('active');
        }

        // Chiudi il dropdown quando si clicca fuori
        document.addEventListener('click', function(event) {
            const dropdown = document.getElementById('userDropdown');
            const trigger = dropdown.querySelector('.user-trigger');
            
            if (!dropdown.contains(event.target)) {
                dropdown.classList.remove('active');
            }
        });
    </script>
</body>
</html>

<script>
$(document).ready(function() {
    let currentVehicleId = null;
    let currentStep = 1;
    
    console.log('✅ Verifica.php - JavaScript caricato');
    
    // ===== RICERCA SEMPLICE E FUNZIONANTE =====
    $('#globalSearch').on('keyup input', function() {
        const searchValue = $(this).val().toLowerCase();
        console.log('🔍 Ricerca:', searchValue);
        
        const rows = $('#veicoliTable tbody tr');
        let visibleCount = 0;
        
        if (!searchValue) {
            // Mostra tutte le righe
            rows.show();
            visibleCount = rows.length;
        } else {
            // Filtra le righe
            rows.each(function() {
                const text = $(this).text().toLowerCase();
                if (text.includes(searchValue)) {
                    $(this).show();
                    visibleCount++;
                } else {
                    $(this).hide();
                }
            });
        }
        
        // Aggiorna contatore
        $('#tableInfo').text('Visualizzati ' + visibleCount + ' veicoli');
    });
    
    // Clear search button
    $('#clearSearch').on('click', function() {
        console.log('🗑️ Reset ricerca');
        $('#globalSearch').val('');
        
        // Mostra tutte le righe
        const rows = $('#veicoliTable tbody tr');
        rows.show();
        $('#tableInfo').text('Visualizzati ' + rows.length + ' veicoli');
        
        showAlert('✅ Ricerca azzerata', 'success');
    });
    
    // Test AJAX button
    $('#testAjax').on('click', function() {
        console.log('🧪 Test AJAX avviato');
        
        const $btn = $(this);
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Test...');
        
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: {
                ajax: true,
                action: 'test_ajax'
            },
            timeout: 10000,
            success: function(response) {
                console.log('✅ Test AJAX riuscito:', response);
                showAlert('✅ Test AJAX riuscito! Server risponde correttamente.', 'success');
                $btn.prop('disabled', false).html('<i class="fas fa-cog"></i> Test AJAX');
            },
            error: function(xhr, status, error) {
                console.error('❌ Test AJAX fallito:');
                console.error('Status:', status);
                console.error('Error:', error);
                console.error('XHR:', xhr);
                showAlert('❌ Test AJAX fallito: ' + error + ' (Status: ' + status + ')', 'danger');
                $btn.prop('disabled', false).html('<i class="fas fa-cog"></i> Test AJAX');
            }
        });
    });
    
    // ===== PULSANTE VERIFICA =====
    $(document).on('click', '.process-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        console.log('🔧 Pulsante Verifica cliccato');
        
        currentVehicleId = $(this).data('id');
        const targa = $(this).data('targa');
        const proprietario = $(this).data('proprietario');
        
        console.log('Vehicle ID:', currentVehicleId, 'Targa:', targa);
        
        if (!currentVehicleId) {
            showAlert('Errore: ID veicolo non trovato', 'danger');
            return;
        }
        
        $('#modalTarga').text(targa);
        $('#modalProprietario').text(proprietario);
        
        // Reset modal to step 1
        showStep(1);
        $('#verificationModal').modal('show');
    });
    
    // ===== MODAL NAVIGATION =====
    $('#nextStep1').on('click', function() {
        showStep(2);
    });
    
    $('#backStep2').on('click', function() {
        showStep(1);
    });
    
    $('#backStep3').on('click', function() {
        showStep(2);
    });
    
    // ===== UPLOAD VISURA SEMPLIFICATO =====
    $('#uploadVisura').on('click', function() {
        const fileInput = $('#visuraFile')[0];
        if (!fileInput.files.length) {
            showAlert('❌ Seleziona un file da caricare', 'warning');
            return;
        }
        
        console.log('📤 Caricamento visura per veicolo:', currentVehicleId);
        
        const formData = new FormData();
        formData.append('ajax', '1');
        formData.append('action', 'upload_visura');
        formData.append('vehicle_id', currentVehicleId);
        formData.append('visura_file', fileInput.files[0]);
        
        // Show progress
        $('.upload-progress').removeClass('d-none');
        $('#uploadVisura').prop('disabled', true);
        
        $.ajax({
            url: window.location.href, // URL corrente
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            timeout: 30000, // 30 secondi timeout
            beforeSend: function() {
                console.log('📤 Invio richiesta upload a:', window.location.href);
                console.log('📋 Dati FormData:', {
                    ajax: formData.get('ajax'),
                    action: formData.get('action'),
                    vehicle_id: formData.get('vehicle_id'),
                    file_name: formData.get('visura_file') ? formData.get('visura_file').name : 'Nessun file'
                });
            },
            success: function(response, textStatus, xhr) {
                console.log('✅ Richiesta upload completata con successo');
                console.log('📥 Status HTTP:', xhr.status);
                console.log('📥 Risposta upload raw:', response);
                console.log('📋 Tipo risposta:', typeof response);
                console.log('📋 Text Status:', textStatus);
                
                $('.upload-progress').addClass('d-none');
                $('#uploadVisura').prop('disabled', false);
                
                try {
                    let jsonResponse;
                    
                    // Se la risposta è già un oggetto
                    if (typeof response === 'object') {
                        jsonResponse = response;
                    } else if (typeof response === 'string') {
                        // Se è una stringa, controlla se inizia con HTML
                        if (response.trim().startsWith('<')) {
                            console.error('❌ Ricevuto HTML invece di JSON:', response.substring(0, 500));
                            $('.upload-result').html('<div class="alert alert-danger">❌ Errore del server: risposta HTML ricevuta invece di JSON<br><small>Controlla la console per dettagli</small></div>');
                            return;
                        }
                        
                        // Prova a parsare come JSON
                        jsonResponse = JSON.parse(response);
                } else {
                        throw new Error('Tipo di risposta non supportato: ' + typeof response);
                    }
                    
                    handleUploadResponse(jsonResponse);
                    
                } catch (e) {
                    console.error('❌ Errore parsing risposta:', e);
                    console.error('📄 Risposta completa:', response);
                    $('.upload-result').html('<div class="alert alert-danger">❌ Errore nel formato della risposta: ' + e.message + '<br><small>Controlla la console per dettagli</small></div>');
                }
            },
            error: function(xhr, status, error) {
                console.error('❌ Errore AJAX completo:');
                console.error('📄 XHR Object:', xhr);
                console.error('📄 Status:', status);
                console.error('📄 Error:', error);
                console.error('📄 HTTP Status:', xhr.status);
                console.error('📄 Response Text:', xhr.responseText);
                console.error('📄 Ready State:', xhr.readyState);
                
                $('.upload-progress').addClass('d-none');
                $('#uploadVisura').prop('disabled', false);
                
                let errorMsg = '❌ Errore di connessione: ' + error;
                if (xhr.status) {
                    errorMsg += ' (HTTP ' + xhr.status + ')';
                }
                if (xhr.responseText && xhr.responseText.length < 500) {
                    errorMsg += '<br><small>Risposta server: ' + xhr.responseText + '</small>';
                }
                errorMsg += '<br><small>Controlla la console per dettagli completi</small>';
                
                $('.upload-result').html('<div class="alert alert-danger">' + errorMsg + '</div>');
            }
        });
    });
    
    function handleUploadResponse(response) {
        console.log('📋 Risposta completa upload:', response);
        if (response.debug) {
            console.log('🔍 Debug info:', response.debug);
        }
        if (response.success) {
            $('.upload-result').html('<div class="alert alert-success">✅ ' + response.message + '</div>');
            // Mostra direttamente la schermata di decisione (approva/rifiuta)
            setTimeout(function() {
                showStep(3);
            }, 500);
        } else {
            let errorMsg = '❌ ' + response.message;
            if (response.debug) {
                errorMsg += '<br><small class="text-muted">Controlla la console per dettagli tecnici</small>';
            }
            $('.upload-result').html('<div class="alert alert-danger">' + errorMsg + '</div>');
        }
    }
    
    // Gestione pulsante "Inserisci un'altra visura"
    $(document).on('click', '#altraVisuraBtn', function(e) {
        e.preventDefault();
        // Reset file input e messaggi
        $('#visuraFile').val('');
        $('.upload-result').html('');
        showStep(2);
    });
    
    // ===== APPROVE/REJECT =====
    $('#approveVehicle').on('click', function() {
        const notes = $('#approveNotes').val();
        updateVehicleStatus('verificato', notes);
    });
    
    $('#rejectVehicle').on('click', function() {
        const reason = $('#rejectReason').val();
        if (!reason.trim()) {
            showAlert('❌ Inserisci il motivo del rifiuto', 'warning');
            return;
        }
        updateVehicleStatus('rifiutato', '', reason);
    });
    
    // ===== FUNCTIONS =====
    function showStep(step) {
        $('.verification-step').addClass('d-none');
        $('#step' + step).removeClass('d-none');
        currentStep = step;
        // Aggiorna href del bottone Procedi se siamo allo step 4
        if (step === 4 && typeof currentVehicleId !== 'undefined' && currentVehicleId) {
            $('#proseguiBtn').attr('href', 'registrazione.php?veicolo_id=' + currentVehicleId);
        }
        // Update step indicators
        for (let i = 1; i <= 4; i++) {
            const indicator = $('#stepIndicator' + i);
            
            if (i < step) {
                // Completed step
                indicator.find('i').removeClass('text-muted text-primary').addClass('text-success');
                indicator.find('h6').removeClass('text-muted text-primary').addClass('text-success');
            } else if (i === step) {
                // Current active step
                indicator.find('i').removeClass('text-muted text-success').addClass('text-primary');
                indicator.find('h6').removeClass('text-muted text-success').addClass('text-primary');
            } else {
                // Future step (locked)
                indicator.find('i').removeClass('text-primary text-success').addClass('text-muted');
                indicator.find('h6').removeClass('text-primary text-success').addClass('text-muted');
            }
        }
    }
    
    function updateVehicleStatus(status, notes = '', motivo_rifiuto = '') {
        console.log('🔄 Aggiornamento stato:', status, 'per veicolo:', currentVehicleId);
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: {
                ajax: true,
                action: 'update_vehicle_status',
                vehicle_id: currentVehicleId,
                status: status,
                notes: notes,
                motivo_rifiuto: motivo_rifiuto
            },
            success: function(response) {
                console.log('📥 Risposta aggiornamento stato:', response);
                try {
                    let jsonResponse;
                    if (typeof response === 'object') {
                        jsonResponse = response;
                    } else if (typeof response === 'string') {
                        if (response.trim().startsWith('<')) {
                            console.error('❌ Ricevuto HTML invece di JSON:', response.substring(0, 200));
                            showAlert('❌ Errore del server: risposta HTML ricevuta', 'danger');
                            return;
                        }
                        jsonResponse = JSON.parse(response);
                    } else {
                        throw new Error('Tipo di risposta non supportato');
                    }
                    if (jsonResponse.success) {
                        showStep(4);
                    } else {
                        showAlert('❌ Errore: ' + jsonResponse.message, 'danger');
                    }
                } catch (e) {
                    console.error('❌ Errore parsing risposta:', e);
                    showAlert('❌ Errore nel formato della risposta', 'danger');
                }
            },
            error: function(xhr, status, error) {
                console.error('❌ Errore AJAX:', status, error);
                showAlert('❌ Errore di connessione: ' + error, 'danger');
            }
        });
    }
    
    // Gestione click su Procedi
    $(document).on('click', '#proseguiBtn', function() {
        $('#verificationModal').modal('hide');
        location.reload();
    });
    
    function showAlert(message, type) {
        const alertHtml = '<div class="alert alert-' + type + ' alert-dismissible fade show" role="alert">' +
            message +
            '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
            '</div>';
        
        $('.row:first').after('<div class="row"><div class="col-12">' + alertHtml + '</div></div>');
        
        setTimeout(function() {
            $('.alert').alert('close');
        }, 4000);
    }
    
    console.log('✅ Tutti gli eventi collegati');
});
</script>
