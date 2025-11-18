<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Handler per errori PHP in AJAX: mostra errore come JSON
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if (isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => "PHP ERROR: $errstr in $errfile on line $errline"
        ]);
        exit;
    }
    return false;
});
set_exception_handler(function($e) {
    if (isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'EXCEPTION: ' . $e->getMessage()
        ]);
        exit;
    }
    return false;
});
/**
 * STEP 1: Richiedi Radiazione - Registrazione Portale Trasporti
 * 
 * Gestisce i veicoli verificati pronti per la registrazione nel Portale Trasporti.
 * L'utente marca "Ho richiesto la radiazione" e il veicolo passa allo STEP 2.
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
    
    if ($_POST['action'] === 'mark_registered') {
        $vehicle_id = intval($_POST['vehicle_id']);
        
        // Controlla se esiste già una richiesta di radiazione per questo veicolo
        $existing_radiazione = db_get_row("SELECT id, stato FROM radiazioni WHERE veicolo_id = ?", [$vehicle_id]);
        
        if ($existing_radiazione) {
            // Se esiste già una richiesta
            if ($existing_radiazione['stato'] === 'in_attesa') {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Esiste già una richiesta di radiazione in attesa per questo veicolo!'
                ]);
                exit;
            } elseif ($existing_radiazione['stato'] === 'radiato') {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Questo veicolo è già stato radiato!'
                ]);
                exit;
            }
        }
        
        // Recupera le note attuali
        $note_attuali = db_get_row("SELECT note FROM veicoli WHERE id = ?", [$vehicle_id]);
        $note_nuove = rtrim(($note_attuali['note'] ?? '')) . "\nRegistrato nel Portale Trasporti il " . date('d/m/Y H:i');
        
        // Update vehicle status to registered in portal
        $success = db_update('veicoli', [
            'stato' => 'registrato',
            'note' => $note_nuove
        ], 'id = ? AND stato = ?', [$vehicle_id, 'attesa']);
        
        // CREA RIGA IN RADIAZIONI solo se non esiste già
        if ($success && !$existing_radiazione) {
            require_once '../includes/db.php';
            db_insert('radiazioni', [
                'veicolo_id' => $vehicle_id,
                'data_richiesta' => date('Y-m-d H:i:s'),
                'stato' => 'in_attesa'
            ]);
        }
        
        if ($success) {
            echo json_encode([
                'success' => true, 
                'message' => 'Richiesta radiazione registrata! Il veicolo è ora in attesa di conferma.'
            ]);
        } else {
            echo json_encode([
                'success' => false, 
                'message' => 'Errore durante l\'aggiornamento dello stato'
            ]);
        }
        exit;
    }
    
    if ($_POST['action'] === 'upload_certificato_provvisorio') {
        $vehicle_id = intval($_POST['vehicle_id']);
        $response = ['success' => false, 'message' => ''];
        
        if (isset($_FILES['certificato_file']) && $_FILES['certificato_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['certificato_file'];
            $file_name = $file['name'];
            $file_tmp = $file['tmp_name'];
            $file_size = $file['size'];
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            
            // Validazione file
            $allowed_extensions = ['pdf', 'jpg', 'jpeg', 'png'];
            $max_size = 10 * 1024 * 1024; // 10MB
            
            if (!in_array($file_ext, $allowed_extensions)) {
                $response['message'] = 'Errore: Solo file PDF, JPG, JPEG e PNG sono consentiti.';
            } elseif ($file_size > $max_size) {
                $response['message'] = 'Errore: Il file è troppo grande. Dimensione massima: 10MB.';
            } else {
                // Crea directory se non esiste
                $upload_dir = '../uploads/documenti/certificati_provvisori/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                // Genera nome file unico
                $new_file_name = 'certificato_provvisorio_' . $vehicle_id . '_' . date('Y-m-d_H-i-s') . '.' . $file_ext;
                $upload_path = $upload_dir . $new_file_name;
                
                if (move_uploaded_file($file_tmp, $upload_path)) {
                    // Salva nel database
                    $success = db_insert('documenti', [
                        'veicolo_id' => $vehicle_id,
                        'tipo_documento' => 'certificato_provvisorio',
                        'file_path' => $new_file_name,
                        'note' => 'Certificato provvisorio: ' . $file_name . ' (' . number_format($file_size / 1024, 2) . ' KB)',
                        'creato_da' => $_SESSION['user_id'] ?? 1
                    ]);
                    
                    if ($success) {
                        // Aggiorna flag nel veicolo
                        db_update('veicoli', [
                            'certificato_provvisorio_caricato' => 1,
                            'note' => rtrim((db_get_row("SELECT note FROM veicoli WHERE id = ?", [$vehicle_id])['note'] ?? '')) . "\nCertificato provvisorio caricato il " . date('d/m/Y H:i')
                        ], 'id = ?', [$vehicle_id]);
                        
                        $response['success'] = true;
                        $response['message'] = 'Certificato provvisorio caricato con successo!';
                    } else {
                        $response['message'] = 'Errore nel salvataggio nel database.';
                        unlink($upload_path); // Rimuovi file se errore DB
                    }
                } else {
                    $response['message'] = 'Errore nel caricamento del file.';
                }
            }
        } else {
            $response['message'] = 'Errore: Nessun file selezionato o errore nel caricamento.';
        }
        
        echo json_encode($response);
        exit;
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

// Handle direct vehicle access from verification
$selectedVehicleId = null;
$selectedVehicle = null;

if (isset($_GET['veicolo_id'])) {
    $selectedVehicleId = intval($_GET['veicolo_id']);
    
    // Get specific vehicle data
    $query = "SELECT v.*, 
                     DATE_FORMAT(v.data_creazione, '%d/%m/%Y %H:%i') as data_formatted
              FROM veicoli v 
              WHERE v.id = ? AND v.stato = 'attesa'";
    $selectedVehicle = db_get_row($query, [$selectedVehicleId]);
    
    if (!$selectedVehicle) {
        set_flash_message('danger', 'Veicolo non trovato o non in attesa di radiazione.');
        redirect('registrazione.php');
    }
}

// Get all vehicles in 'attesa' state that need radiazione request
$query = "SELECT v.*, 
                 DATE_FORMAT(v.data_creazione, '%d/%m/%Y %H:%i') as data_formatted,
                 CASE 
                     WHEN v.tipo_veicolo IS NOT NULL THEN v.tipo_veicolo
                     ELSE 'Non specificato'
                 END as tipo_veicolo_display,
                 r.stato as radiazione_stato,
                 r.data_richiesta as radiazione_data
          FROM veicoli v 
          LEFT JOIN radiazioni r ON v.id = r.veicolo_id
          WHERE v.stato = 'attesa' 
          ORDER BY v.data_creazione DESC";
$vehicles = db_get_rows($query);

// Get statistics
$stats_query = "SELECT 
    COUNT(*) as totale_attesa,
    COUNT(CASE WHEN stato = 'attesa' THEN 1 END) as da_richiedere,
    COUNT(CASE WHEN stato = 'registrato' THEN 1 END) as richiesti_oggi
    FROM veicoli 
    WHERE stato IN ('attesa', 'registrato')";
$stats = db_get_row($stats_query);

if (!$stats) {
    $stats = ['totale_attesa' => 0, 'da_richiedere' => 0, 'richiesti_oggi' => 0];
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Richiedi Radiazione - <?= APP_NAME ?></title>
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

        .btn-success {
            background: var(--success-color);
            border-color: var(--success-color);
        }

        .btn-success:hover {
            background: #059669;
            border-color: #059669;
        }

        /* Barra di ricerca migliorata */
        .search-container {
            position: relative;
        }

        .input-group .form-control:focus {
            box-shadow: 0 0 0 0.2rem rgba(99, 102, 241, 0.25);
            border-color: var(--primary-color);
        }

        .input-group-text {
            border: none;
            background: linear-gradient(135deg, var(--success-color), #059669);
            color: var(--white);
        }

        .input-group .btn {
            border-left: 1px solid var(--gray-200);
        }

        .search-info {
            color: var(--gray-600);
        }

        /* Tabella migliorata */
        .table {
            border-radius: 12px;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            margin-bottom: 0;
        }

        .table-dark {
            background: linear-gradient(135deg, var(--gray-800), var(--gray-700));
        }

        .table-dark th {
            border: none;
            padding: 1.25rem 1rem;
            font-weight: 600;
            font-size: 0.9rem;
            color: var(--white);
        }

        .table-dark th small {
            color: rgba(255, 255, 255, 0.8);
            font-weight: 400;
        }

        .table tbody tr {
            transition: all 0.3s ease;
            border-bottom: 1px solid var(--gray-100);
        }

        .table tbody tr:hover {
            background: linear-gradient(135deg, var(--gray-50), var(--gray-100));
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .table tbody tr:last-child {
            border-bottom: none;
        }

        .table td {
            padding: 1.25rem 1rem;
            vertical-align: middle;
            border: none;
        }

        .table-primary {
            background: linear-gradient(135deg, rgba(99, 102, 241, 0.1), rgba(99, 102, 241, 0.05));
            border-left: 4px solid var(--primary-color);
        }

        /* Badge nella tabella */
        .table .badge {
            font-size: 0.75rem;
            padding: 0.5rem 0.75rem;
        }

        /* Bottoni nella tabella */
        .table .btn-sm {
            padding: 0.375rem 0.75rem;
            font-size: 0.8rem;
            border-radius: 8px;
        }

        .table .copy-btn {
            transition: all 0.2s ease;
        }

        .table .copy-btn:hover {
            transform: scale(1.1);
        }

        .table .copy-btn.copied {
            background: var(--success-color);
            color: var(--white);
            border-color: var(--success-color);
        }

        /* Codice telaio */
        .table code {
            background: var(--gray-100);
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.85rem;
            color: var(--gray-700);
        }

        /* Messaggio tabella vuota */
        .table .text-muted {
            color: var(--gray-500) !important;
        }

        .table         .fa-inbox {
            color: var(--gray-400);
            margin-bottom: 1rem;
        }

        /* Modal personalizzato */
        .modal-content {
            border: none;
            border-radius: 16px;
            box-shadow: var(--shadow-lg);
        }

        .modal-header {
            border-radius: 16px 16px 0 0;
            border-bottom: none;
        }

        .modal-footer {
            border-top: none;
            padding: 1.5rem;
        }

        .modal-body {
            padding: 2rem 1.5rem;
        }

        /* Modal certificato provvisorio */
        .modal-lg .modal-content {
            max-width: 800px;
        }

        .modal-lg .card {
            border: 1px solid var(--gray-200);
            box-shadow: none;
        }

        .modal-lg .card:hover {
            transform: none;
            box-shadow: none;
        }

        .modal-lg .card-header {
            background: var(--gray-100);
            border-bottom: 1px solid var(--gray-200);
            padding: 1rem;
        }

        .modal-lg .card-body {
            padding: 1rem;
        }

        /* Card migliorate */
        .card {
            border: none;
            border-radius: 16px;
            box-shadow: var(--shadow-lg);
            background: var(--white);
            transition: all 0.3s ease;
        }

        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }

        .card-header {
            background: linear-gradient(135deg, var(--gray-50), var(--gray-100));
            border-bottom: 1px solid var(--gray-200);
            border-radius: 16px 16px 0 0 !important;
            padding: 1.5rem;
        }

        .card-body {
            padding: 1.5rem;
        }

        /* Bottoni migliorati */
        .btn {
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            border: none;
        }

        .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }

        .btn-outline-danger {
            border: 2px solid var(--danger-color);
            color: var(--danger-color);
        }

        .btn-outline-danger:hover {
            background: var(--danger-color);
            color: var(--white);
        }

        /* Badge migliorati */
        .badge {
            border-radius: 8px;
            font-weight: 600;
            padding: 0.5rem 0.75rem;
        }

        /* Statistiche migliorate */
        .stats-card {
            background: linear-gradient(135deg, var(--white), var(--gray-50));
            border: 1px solid var(--gray-200);
        }

        .stats-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            margin-right: 1rem;
        }

        .stats-icon.success {
            background: linear-gradient(135deg, var(--success-color), #059669);
            color: var(--white);
        }

        .stats-icon.primary {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: var(--white);
        }

        .stats-icon.info {
            background: linear-gradient(135deg, var(--info-color), #2563eb);
            color: var(--white);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .card-header {
                padding: 1rem;
            }
            
            .card-body {
                padding: 1rem;
            }
            
            .table td, .table th {
                padding: 0.75rem 0.5rem;
                font-size: 0.9rem;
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
                <div class="page-title">Richiedi Radiazione</div>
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
        renderWorkflowNav('registrazione');
        ?>



<?php if ($selectedVehicle): ?>
<!-- =============== CONFERMA RICHIESTA RADIAZIONE =============== -->
<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card shadow-lg border-0">
            <div class="card-header bg-primary text-white text-center">
                <h4 class="mb-0">
                    <i class="fas fa-file-signature me-2"></i>
                    Richiedi Radiazione Veicolo
                </h4>
            </div>
            <div class="card-body p-4">
                <!-- Dettagli Veicolo -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <h6 class="text-muted mb-2">Targa</h6>
                        <p class="h5 text-primary"><?php echo htmlspecialchars($selectedVehicle['targa']); ?></p>
                    </div>
                    <div class="col-md-6">
                        <h6 class="text-muted mb-2">Telaio</h6>
                        <p class="h6"><?php echo htmlspecialchars($selectedVehicle['telaio']); ?></p>
                    </div>
                </div>
                
                <div class="row mb-4">
                    <div class="col-md-6">
                        <h6 class="text-muted mb-2">Proprietario</h6>
                        <p class="h6"><?php echo htmlspecialchars($selectedVehicle['proprietario']); ?></p>
                    </div>
                    <div class="col-md-6">
                        <h6 class="text-muted mb-2">Codice Fiscale</h6>
                        <p class="h6"><?php echo htmlspecialchars($selectedVehicle['codice_fiscale'] ?? $selectedVehicle['piva'] ?? 'N/D'); ?></p>
                    </div>
                </div>

                <!-- Domanda di Conferma -->
                <div class="alert alert-info text-center mb-4">
                    <i class="fas fa-question-circle fa-2x mb-3 text-info"></i>
                    <h5 class="mb-3">Hai richiesto la radiazione del veicolo all'agenzia pratiche auto?</h5>
                    <p class="mb-0">Conferma per procedere con la registrazione della richiesta nel sistema.</p>
                </div>

                <!-- Azioni -->
                <div class="text-center">
                    <a href="<?php echo BASE_URL; ?>/pages/registrazione.php" class="btn btn-outline-secondary me-3">
                        <i class="fas fa-arrow-left me-2"></i>Torna alla Lista
                    </a>
                    <button class="btn btn-success btn-lg" onclick="confermaRichiestaRadiazione(<?php echo $selectedVehicle['id']; ?>)">
                        <i class="fas fa-check me-2"></i>Sì, Ho Richiesto la Radiazione
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php else: ?>
<!-- =============== LISTA VEICOLI (SENZA VEICOLO SELEZIONATO) =============== -->
<!-- Statistics Cards - Modern -->
<div class="row mb-4">
    <div class="col-md-4 mb-3">
        <div class="card stats-card h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="stats-icon success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                            <div>
                        <h3 class="mb-1 fw-bold text-success"><?php echo $stats['da_richiedere']; ?></h3>
                        <p class="mb-0 text-muted">Da Richiedere</p>
                                </div>
                            </div>
                        </div>
                                </div>
                            </div>
    <div class="col-md-4 mb-3">
        <div class="card stats-card h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="stats-icon primary">
                        <i class="fas fa-desktop"></i>
                        </div>
                            <div>
                        <h3 class="mb-1 fw-bold text-primary"><?php echo $stats['richiesti_oggi']; ?></h3>
                        <p class="mb-0 text-muted">Richiesti Oggi</p>
                                </div>
                            </div>
                        </div>
                                </div>
                            </div>
    <div class="col-md-4 mb-3">
        <div class="card stats-card h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="stats-icon info">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <div>
                        <h3 class="mb-1 fw-bold text-info"><?php echo $stats['totale_attesa']; ?></h3>
                        <p class="mb-0 text-muted">Totale in Attesa</p>
                    </div>
                </div>
            </div>
                        </div>
                    </div>
                </div>


<!-- Search Bar - Modern -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-body p-4">
                <div class="row align-items-end">
                    <div class="col-lg-10 col-md-9 mb-3">
                        <label for="globalSearch" class="form-label fw-semibold mb-2">
                            <i class="fas fa-search me-2"></i>Ricerca Veloce
                        </label>
                        <div class="search-container">
                            <div class="input-group input-group-lg shadow-sm">
                                <span class="input-group-text border-0">
                                <i class="fas fa-search"></i>
                            </span>
                                <input type="text" class="form-control border-0 ps-0" id="globalSearch" 
                                   placeholder="Cerca per targa, telaio, marca, modello o proprietario...">
                                <button type="button" class="btn btn-outline-secondary border-0" id="clearSearch">
                                    <i class="fas fa-times"></i>
                                </button>
                        </div>
                            <div class="search-info mt-2">
                        <small class="text-muted">
                            <i class="fas fa-info-circle me-1"></i>Cerca un veicolo e clicca "Procedi" per richiedere la radiazione
                        </small>
                    </div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-3 mb-3">
                        <div class="d-flex justify-content-md-end">
                            <button type="button" class="btn btn-outline-primary" id="clearSearch">
                                <i class="fas fa-times me-1"></i>Reset
                        </button>
                        </div>
                    </div>
                </div>
            </div>
                        </div>
                    </div>
                </div>
                
<?php endif; ?>

<!-- Vehicles Table -->
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-0">
                        <i class="fas fa-list me-2"></i>Veicoli in Attesa - Pronti per Richiesta Radiazione
                    </h5>
                    <small class="text-muted">Clicca sui pulsanti <i class="fas fa-copy"></i> per copiare rapidamente i dati nel portale</small>
                </div>
                <div class="text-muted small" id="tableInfo">
                    Caricamento...
                </div>
                    </div>
                    <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover" id="veicoliTable">
                        <thead class="table-dark">
                            <tr>
                                <th>
                                    <i class="fas fa-car me-1"></i>Tipo
                                    <small class="d-block fw-normal">Categoria veicolo</small>
                                </th>
                                <th>
                                    <i class="fas fa-id-badge me-1"></i>Targa
                                    <small class="d-block fw-normal">Numero identificativo</small>
                                </th>
                                <th>
                                    <i class="fas fa-barcode me-1"></i>Telaio
                                    <small class="d-block fw-normal">Numero chassis</small>
                                </th>
                                <th>
                                    <i class="fas fa-id-card me-1"></i>Codice Fiscale
                                    <small class="d-block fw-normal">CF o P.IVA proprietario</small>
                                </th>
                                <th>
                                    <i class="fas fa-user me-1"></i>Proprietario
                                    <small class="d-block fw-normal">Nome intestatario</small>
                                </th>
                                <th>
                                    <i class="fas fa-calendar me-1"></i>Verificato
                                    <small class="d-block fw-normal">Data/ora verifica</small>
                                </th>
                                <th>
                                    <i class="fas fa-cogs me-1"></i>Azioni
                                    <small class="d-block fw-normal">Copia dati / Conferma</small>
                                </th>
                                    </tr>
                                </thead>
                                <tbody>
                            <?php if ($vehicles && count($vehicles) > 0): ?>
                                <?php foreach ($vehicles as $row): ?>
                                <tr class="<?php echo ($selectedVehicleId && $row['id'] == $selectedVehicleId) ? 'table-primary' : ''; ?>">
                                    <td>
                                        <span class="badge bg-secondary"><?php echo htmlspecialchars($row['tipo_veicolo_display']); ?></span>
                                        </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <strong class="me-2"><?php echo htmlspecialchars($row['targa']); ?></strong>
                                            <button class="btn btn-outline-primary btn-sm copy-btn" data-value="<?php echo htmlspecialchars($row['targa']); ?>" title="Copia targa">
                                                <i class="fas fa-copy"></i>
                                            </button>
                                        </div>
                                        </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <code class="me-2"><?php echo htmlspecialchars($row['telaio']); ?></code>
                                            <button class="btn btn-outline-info btn-sm copy-btn" data-value="<?php echo htmlspecialchars($row['telaio']); ?>" title="Copia telaio">
                                                <i class="fas fa-copy"></i>
                                            </button>
                                        </div>
                                        </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <span class="me-2"><?php echo htmlspecialchars($row['codice_fiscale'] ?? $row['piva'] ?? 'N/D'); ?></span>
                                            <?php if (!empty($row['codice_fiscale']) || !empty($row['piva'])): ?>
                                            <button class="btn btn-outline-success btn-sm copy-btn" data-value="<?php echo htmlspecialchars($row['codice_fiscale'] ?? $row['piva']); ?>" title="Copia codice fiscale">
                                                <i class="fas fa-copy"></i>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                        </td>
                                    <td>
                                        <?php echo htmlspecialchars($row['proprietario']); ?>
                                        <?php if (!empty($row['nome']) && !empty($row['cognome'])): ?>
                                            <br><small class="text-muted"><?php echo htmlspecialchars($row['nome'] . ' ' . $row['cognome']); ?></small>
                                        <?php endif; ?>
                                        </td>
                                    <td><?php echo $row['data_formatted']; ?></td>
                                    <td>
                                        <div class="d-flex flex-column gap-1">
                                            <?php if ($selectedVehicleId && $row['id'] == $selectedVehicleId): ?>
                                                <span class="btn btn-primary btn-sm disabled">
                                                    <i class="fas fa-star me-1"></i>In Corso
                                                </span>
                                            <?php elseif ($row['radiazione_stato'] === 'in_attesa'): ?>
                                                <span class="btn btn-warning btn-sm disabled" title="Richiesta di radiazione già in attesa">
                                                    <i class="fas fa-clock me-1"></i>Già Richiesta
                                                </span>
                                            <?php elseif ($row['radiazione_stato'] === 'radiato'): ?>
                                                <span class="btn btn-success btn-sm disabled" title="Veicolo già radiato">
                                                    <i class="fas fa-check me-1"></i>Radiato
                                                </span>
                                            <?php else: ?>
                                                <a href="<?php echo BASE_URL; ?>/pages/registrazione.php?veicolo_id=<?php echo $row['id']; ?>" class="btn btn-outline-primary btn-sm" title="Avvia la procedura guidata per questo veicolo">
                                                    <i class="fas fa-arrow-right me-1"></i>Procedi
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">
                                    <i class="fas fa-inbox fa-2x mb-2"></i><br>
                                    Nessun veicolo verificato in attesa di registrazione
                                        </td>
                                    </tr>
                            <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        </div>
                        </div>
                                </div>
                </div>
                
<style>
.copy-field {
    cursor: pointer;
    transition: all 0.2s ease;
}

.copy-field:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.copy-btn {
    transition: all 0.2s ease;
}

.copy-btn:hover {
    transform: scale(1.1);
}

.copy-btn.copied {
    background-color: #28a745;
    border-color: #28a745;
    color: white;
}

.table-responsive {
    border-radius: 0.375rem;
}

.badge {
    font-size: 0.75rem;
}

code {
    background-color: #f8f9fa;
    padding: 0.2rem 0.4rem;
    border-radius: 0.25rem;
    font-size: 0.875rem;
}

/* Step Guide Styles */
.step-guide {
    transition: all 0.2s ease;
    border: 1px solid transparent;
}

.step-guide:hover {
    background-color: #e9ecef !important;
    border-color: #adb5bd;
    transform: translateY(-1px);
}

.step-number {
    min-width: 30px;
    min-height: 30px;
    font-size: 0.875rem;
}

/* Enhanced table headers */
thead th {
    border-top: none !important;
}

thead th small {
    font-size: 0.7rem;
    opacity: 0.8;
    font-weight: 400;
}

/* Action buttons improvements */
.mark-registered-btn {
    transition: all 0.3s ease;
}

.mark-registered-btn:hover {
    transform: scale(1.05);
    box-shadow: 0 4px 8px rgba(40, 167, 69, 0.3);
}

/* Copy animation enhancement */
@keyframes copySuccess {
    0% { background-color: #28a745; transform: scale(1); }
    50% { background-color: #20c997; transform: scale(1.1); }
    100% { background-color: #28a745; transform: scale(1); }
}

.copy-btn.copied {
    animation: copySuccess 0.6s ease;
}

/* Card hover effects */
.card {
    transition: all 0.2s ease;
}

.card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

/* Alert improvements */
.alert-sm {
    padding: 0.5rem 0.75rem;
    font-size: 0.875rem;
}

/* Notification animations */
@keyframes slideInRight {
    from {
        transform: translateX(100%);
        opacity: 0;
    }
    to {
        transform: translateX(0);
        opacity: 1;
    }
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.05); }
    100% { transform: scale(1); }
}

/* Interactive hover effects */
.btn-primary:hover,
.btn-success:hover {
    animation: pulse 0.6s ease-in-out;
}

/* Improved table row hover */
tbody tr:hover {
    background-color: rgba(0, 123, 255, 0.05) !important;
    transform: translateX(2px);
    transition: all 0.2s ease;
}

/* Enhanced button groups */
.d-flex.flex-column .btn {
    transition: all 0.2s ease;
}

.d-flex.flex-column .btn:hover {
    transform: translateX(3px);
    box-shadow: 0 2px 4px rgba(0,0,0,0.15);
}

/* ========== NUOVO WIZARD STEP-BY-STEP ========== */

/* Progress Steps Bar */
.progress-steps {
    position: relative;
    padding: 1rem 0;
}

.step-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    position: relative;
    z-index: 2;
    transition: all 0.3s ease;
}

.step-circle {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content-center;
    font-weight: bold;
    font-size: 1.2rem;
    margin-bottom: 0.5rem;
    border: 3px solid transparent;
    transition: all 0.3s ease;
}

.step-item.active .step-circle {
    border-color: #fff;
    box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.25);
}

.step-label {
    font-size: 0.9rem;
    font-weight: 600;
    text-align: center;
    color: #6c757d;
}

.step-item.active .step-label {
    color: #0d6efd;
}

.step-line {
    flex: 1;
    height: 3px;
    background-color: #e9ecef;
    margin: 25px 1rem 0;
    border-radius: 2px;
}

/* Wizard Steps */
.wizard-step {
    display: none;
    animation: fadeInSlide 0.5s ease;
}

.wizard-step.active {
    display: block;
}

@keyframes fadeInSlide {
    from {
        opacity: 0;
        transform: translateX(30px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

/* Data Rows Compatte */
.data-row {
    background: #f8f9fa;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    padding: 1rem;
    margin-bottom: 1rem;
    transition: all 0.2s ease;
}

.data-row:hover {
    background: #e9ecef;
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.data-label {
    font-weight: 600;
    font-size: 0.9rem;
    margin-bottom: 0.5rem;
    color: #495057;
}

.data-value {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.value-text {
    font-size: 1.1rem;
    color: #212529;
    flex: 1;
    min-width: 0;
    word-break: break-all;
}

/* Enhanced copy buttons */
.copy-btn {
    transition: all 0.3s ease;
    border-width: 2px;
    font-weight: 600;
}

.copy-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.copy-btn.copied {
    animation: copySuccess 0.8s ease;
}

@keyframes copySuccess {
    0% { 
        transform: scale(1);
        background-color: var(--bs-success);
        border-color: var(--bs-success);
    }
    50% { 
        transform: scale(1.1);
        background-color: var(--bs-info);
        border-color: var(--bs-info);
    }
    100% { 
        transform: scale(1);
        background-color: var(--bs-success);
        border-color: var(--bs-success);
    }
}

/* Large Action Buttons */
.btn-lg.px-5 {
    padding-left: 3rem !important;
    padding-right: 3rem !important;
    font-size: 1.2rem;
    font-weight: 600;
}

/* Wizard Step Cards */
.wizard-step .card {
    border-width: 2px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.1);
}

.wizard-step .card-header {
    border-bottom-width: 2px;
}

/* Icon styling in steps */
.fa-3x {
    font-size: 3rem !important;
    margin-bottom: 1rem;
}

/* Alert compatto */
.alert-light {
    background-color: #f8f9fa;
    border-color: #e9ecef;
    color: #495057;
}

/* Responsive improvements */
@media (max-width: 768px) {
    .step-item {
        margin-bottom: 1rem;
    }
    
    .step-circle {
        width: 40px;
        height: 40px;
        font-size: 1rem;
    }
    
    .step-line {
        display: none;
    }
    
    .progress-steps {
        flex-direction: column;
        gap: 0.5rem;
    }
    
    .data-value {
        flex-direction: column;
        align-items: stretch;
        gap: 1rem;
    }
    
    .btn-lg.px-5 {
        padding-left: 2rem !important;
        padding-right: 2rem !important;
        font-size: 1rem;
    }
    
    .value-text {
        text-align: center;
        margin-bottom: 0.5rem;
    }
}

/* Progress line completion */
.step-item.completed + .step-line {
    background-color: #28a745;
}

.step-item.completed .step-circle {
    background-color: #28a745;
    border-color: #28a745;
}

/* Pulse animation for active buttons */
.pulse-btn {
    animation: pulseGlow 2s ease-in-out infinite;
}

@keyframes pulseGlow {
    0% { box-shadow: 0 0 0 0 rgba(13, 110, 253, 0.4); }
    70% { box-shadow: 0 0 0 10px rgba(13, 110, 253, 0); }
    100% { box-shadow: 0 0 0 0 rgba(13, 110, 253, 0); }
}

/* Responsive improvements */
@media (max-width: 768px) {
    .step-guide {
        margin-bottom: 0.5rem;
    }
    
    .step-guide .step-number {
        width: 25px;
        height: 25px;
        font-size: 0.75rem;
    }
    
    .d-flex.flex-column .btn {
        margin-bottom: 0.25rem;
    }
    
    /* Stack cards vertically on mobile */
    .step-guide {
        flex-direction: column;
        text-align: center;
    }
    
    .step-guide .step-number {
        margin-bottom: 0.5rem;
        margin-right: 0;
    }
    
    /* Mobile wizard adjustments */
    .col-lg-3, .col-lg-9 {
        margin-bottom: 1rem;
    }
    
    .badge.fs-5 {
        font-size: 1rem !important;
    }
}

.data-box {
    box-shadow: 0 1px 4px rgba(13,110,253,0.04);
    transition: box-shadow 0.2s;
}
.data-box:hover {
    box-shadow: 0 2px 12px rgba(13,110,253,0.10);
    background: #f1f8ff;
}
.data-label {
    font-size: 0.98rem;
    font-weight: 500;
    letter-spacing: 0.01em;
}
.value-text {
    font-size: 1.15rem;
}
.copy-btn {
    min-width: 44px;
}
</style>

<?php
// Include footer
require_once '../templates/footer.php';
?>

<script>
// ========== FUNZIONE showAlert GLOBALE ========== //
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

// ========== FUNZIONE CONFERMA RICHIESTA RADIAZIONE ========== //
function confermaRichiestaRadiazione(vehicleId) {
    console.log('🚀 Conferma richiesta radiazione per veicolo:', vehicleId);
    
    // Disabilita il pulsante per evitare doppi click
    const btn = $('button[onclick*="confermaRichiestaRadiazione"]');
    btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Elaborazione...');
    
    $.ajax({
        url: window.location.href,
        type: 'POST',
        data: {
            ajax: true,
            action: 'mark_registered',
            vehicle_id: vehicleId
        },
        success: function(response) {
            console.log('✅ Risposta conferma radiazione:', response);
            
            try {
                let jsonResponse = (typeof response === 'object') ? response : JSON.parse(response);
                
                if (jsonResponse.success) {
                    showAlert('✅ ' + jsonResponse.message, 'success');
                    
                    // Mostra modal di successo
                    setTimeout(function() {
                        showSuccessModal();
                    }, 1000);
                } else {
                    showAlert('❌ ' + (jsonResponse.message || 'Errore durante la conferma'), 'danger');
                    btn.prop('disabled', false).html('<i class="fas fa-check me-2"></i>Sì, Ho Richiesto la Radiazione');
                }
            } catch (e) {
                console.error('❌ Errore parsing risposta:', e);
                showAlert('❌ Errore durante l\'elaborazione della risposta', 'danger');
                btn.prop('disabled', false).html('<i class="fas fa-check me-2"></i>Sì, Ho Richiesto la Radiazione');
            }
        },
        error: function(xhr, status, error) {
            console.error('❌ Errore AJAX conferma radiazione:', error);
            showAlert('❌ Errore di connessione al server', 'danger');
            btn.prop('disabled', false).html('<i class="fas fa-check me-2"></i>Sì, Ho Richiesto la Radiazione');
        }
    });
}

// ========== FUNZIONE MODAL SUCCESSO ========== //
function showSuccessModal() {
    const modalHtml = `
        <div class="modal fade" id="successModal" tabindex="-1" aria-labelledby="successModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title" id="successModalLabel">
                            <i class="fas fa-check-circle me-2"></i>Richiesta Registrata!
                        </h5>
                    </div>
                    <div class="modal-body text-center">
                        <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                        <h5 class="mb-3">Richiesta radiazione registrata con successo!</h5>
                        <p class="text-muted">Il veicolo è ora in attesa di conferma dall'agenzia pratiche auto.</p>
                    </div>
                    <div class="modal-footer justify-content-center">
                        <a href="<?php echo BASE_URL; ?>/pages/radiazione.php" class="btn btn-success btn-lg">
                            <i class="fas fa-arrow-right me-2"></i>Procedi alla Radiazione in Attesa
                        </a>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Rimuovi modal esistenti
    $('#successModal').remove();
    
    // Aggiungi e mostra la modal
    $('body').append(modalHtml);
    $('#successModal').modal('show');
    
    // Rimuovi la modal quando viene chiusa
    $('#successModal').on('hidden.bs.modal', function() {
        $(this).remove();
    });
}

$(document).ready(function() {
    console.log('✅ Registrazione.php - JavaScript caricato');
    
    // ===== GESTIONE STEP-BY-STEP WIZARD =====
    let currentStep = 1;
    const totalSteps = 3;
    
    // Update step navigation
    function updateStepNavigation(step) {
        currentStep = step;
        
        // Update step list items
        $('.list-group-item').removeClass('active');
        $('.step-number').removeClass('bg-primary').addClass('bg-secondary');
        
        for (let i = 1; i <= step; i++) {
            $(`.list-group-item:nth-child(${i})`).addClass('active');
            $(`.list-group-item:nth-child(${i}) .step-number`).removeClass('bg-secondary').addClass('bg-primary');
        }
        
        // Enable/disable next step button
        if (step >= totalSteps) {
            $('#nextStepBtn').hide();
            $('#completeBtn').show();
        }
    }
    
    // Next step function (called by button)
    window.nextStep = function() {
        if (currentStep < totalSteps) {
            updateStepNavigation(currentStep + 1);
            
            // Show success message for copying data
            showStepMessage(currentStep - 1);
            
            // Auto-focus on portal button
            setTimeout(() => {
                $('#openPortalBtn')[0]?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                $('#openPortalBtn').addClass('pulse-animation');
                setTimeout(() => $('#openPortalBtn').removeClass('pulse-animation'), 2000);
            }, 500);
        }
    };
    
    // Show step-specific messages
    function showStepMessage(completedStep) {
        const messages = [
            '', // Step 0 (none)
            'Dati copiati! Ora apri il Portale Trasporti cliccando il pulsante verde.',
            'Portale aperto! Inserisci i dati copiati nel modulo del portale.',
            'Ottimo! Hai completato l\'inserimento. Conferma la registrazione quando hai finito.'
        ];
        
        if (messages[completedStep]) {
            const notification = $(`
                <div class="alert alert-success alert-dismissible fade show position-fixed" 
                     style="top: 80px; right: 20px; z-index: 9999; max-width: 400px;">
                    <i class="fas fa-check-circle me-2"></i>
                    <strong>Step ${completedStep} completato!</strong><br>
                    ${messages[completedStep]}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            `);
            
            $('body').append(notification);
            
            setTimeout(() => {
                notification.alert('close');
            }, 5000);
        }
    }
    
    // Track portal opening
    $('#openPortalBtn').on('click', function() {
        setTimeout(() => {
            updateStepNavigation(2);
            showStepMessage(1);
        }, 1000);
    });
    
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
    
    // ===== COPY FUNCTIONALITY WITH PROGRESS TRACKING =====
    let copiedItems = new Set();
    
    $(document).on('click', '.copy-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        const value = $(this).data('value');
        const $btn = $(this);
        
        if (value) {
            // Copy to clipboard with enhanced feedback
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(value).then(function() {
                    showCopySuccess($btn, value);
                }).catch(function(err) {
                    console.error('Errore clipboard API:', err);
                    fallbackCopyTextToClipboard(value, $btn);
                });
            } else {
                fallbackCopyTextToClipboard(value, $btn);
            }
        }
    });
    
    function fallbackCopyTextToClipboard(text, $btn) {
        try {
            const textArea = document.createElement('textarea');
            textArea.value = text;
            textArea.style.position = 'fixed';  // Evita scroll
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();
            const successful = document.execCommand('copy');
            document.body.removeChild(textArea);
            if (successful) {
                showCopySuccess($btn, text, true);
            } else {
                showCopyError($btn, text);
            }
        } catch (err) {
            showCopyError($btn, text);
        }
    }
    
    function showCopySuccess($btn, value, fallback = false) {
        copiedItems.add(value);
        const originalHtml = $btn.html();
        $btn.addClass('copied')
            .html('<i class="fas fa-check me-1"></i>Copiato!')
            .prop('disabled', true);
        setTimeout(function() {
            $btn.removeClass('copied')
                .html(originalHtml)
                .prop('disabled', false);
        }, 2000);
        const notification = $('<div class="position-fixed bg-success text-white px-3 py-2 rounded-3 shadow-lg" style="top: 20px; right: 20px; z-index: 9999; animation: slideInRight 0.3s ease;"><i class="fas fa-copy me-2"></i><strong>Copiato!</strong><br><small>' + value + (fallback ? ' <span class="badge bg-warning ms-1">Fallback</span>' : '') + '</small></div>');
        $('body').append(notification);
        setTimeout(function() {
            notification.fadeOut(300, function() {
                notification.remove();
            });
        }, 3000);
        checkCopyProgress();
    }
    
    function showCopyError($btn, value) {
        const originalHtml = $btn.html();
        $btn.addClass('copied')
            .html('<i class="fas fa-times me-1"></i>Errore')
            .prop('disabled', true);
        setTimeout(function() {
            $btn.removeClass('copied')
                .html(originalHtml)
                .prop('disabled', false);
        }, 2500);
        const notification = $('<div class="position-fixed bg-danger text-white px-3 py-2 rounded-3 shadow-lg" style="top: 20px; right: 20px; z-index: 9999; animation: slideInRight 0.3s ease;"><i class="fas fa-exclamation-triangle me-2"></i><strong>Errore copia!</strong><br><small>Non è stato possibile copiare.<br>Seleziona e copia manualmente:<br>' + value + '</small></div>');
        $('body').append(notification);
        setTimeout(function() {
            notification.fadeOut(300, function() {
                notification.remove();
            });
        }, 4000);
    }
    
    // Smart progress checking
    function checkCopyProgress() {
        if (copiedItems.size >= 2 && currentStep === 1) {
            setTimeout(() => {
                const $nextBtn = $('button[onclick="nextStep()"]');
                if ($nextBtn.length && !$nextBtn.hasClass('pulse-animation')) {
                    $nextBtn.addClass('pulse-animation');
                    
                    // Show encouraging message
                    const encouragement = $(`
                        <div class="alert alert-success alert-dismissible fade show mt-3" id="copyProgressAlert">
                            <i class="fas fa-thumbs-up me-2"></i>
                            <strong>Perfetto!</strong> Hai copiato ${copiedItems.size} elementi. 
                            <button type="button" class="btn btn-sm btn-primary ms-2" onclick="nextStep(); $('#copyProgressAlert').remove();">
                                Procedi al Portale <i class="fas fa-arrow-right ms-1"></i>
                            </button>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    `);
                    
                    if (!$('#copyProgressAlert').length) {
                        $('#step1 .card-body').append(encouragement);
                    }
                    
                    setTimeout(() => $nextBtn.removeClass('pulse-animation'), 4000);
                }
            }, 800);
        }
    }
    
    // ===== MARK AS REGISTERED =====
    $(document).on('click', '.mark-registered-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        const vehicleId = $(this).data('id');
        const $btn = $(this);
        const $row = $btn.closest('tr');
        
        if (!vehicleId) {
            showAlert('❌ ID veicolo non trovato', 'danger');
            return;
        }
        
        // Confirm action
        if (!confirm('Hai richiesto la radiazione del veicolo all\'agenzia pratiche auto?')) {
            return;
        }
        
        console.log('🔄 Marcando veicolo come registrato:', vehicleId);
        
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Registrando...');
        
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: {
                ajax: true,
                action: 'mark_registered',
                vehicle_id: vehicleId
            },
            success: function(response) {
                console.log('✅ Risposta registrazione:', response);
                
                try {
                    let jsonResponse = (typeof response === 'object') ? response : JSON.parse(response);
                    
                    if (jsonResponse.success) {
                        showAlert('✅ ' + jsonResponse.message, 'success');
                        
                        // Remove row from table with animation
                        $row.fadeOut(500, function() {
                            $(this).remove();
                            
                            // Update counter
                            const remainingRows = $('#veicoliTable tbody tr:visible').length;
                            $('#tableInfo').text('Visualizzati ' + remainingRows + ' veicoli');
                            
                            // Reload page after 2 seconds to update stats
                            setTimeout(function() {
                                window.location.reload();
                            }, 2000);
                        });
                    } else {
                        showAlert('❌ ' + jsonResponse.message, 'danger');
                        $btn.prop('disabled', false).html('<i class="fas fa-check"></i> Registrato');
                    }
                } catch (e) {
                    console.error('❌ Errore parsing risposta:', e);
                    showAlert('❌ Errore nel formato della risposta', 'danger');
                    $btn.prop('disabled', false).html('<i class="fas fa-check"></i> Registrato');
                }
            },
            error: function(xhr, status, error) {
                console.error('❌ Errore AJAX:', status, error);
                showAlert('❌ Errore di connessione: ' + error, 'danger');
                $btn.prop('disabled', false).html('<i class="fas fa-check"></i> Registrato');
            }
        });
    });
    
    // ===== UTILITY FUNCTIONS =====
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
    
    // Initialize table counter
    setTimeout(function() {
        const totalRows = $('#veicoliTable tbody tr').length;
        $('#tableInfo').text('Visualizzati ' + totalRows + ' veicoli');
    }, 100);
    
    console.log('✅ Tutti gli eventi collegati');
});

// ===== NUOVO WIZARD SYSTEM =====
window.goToStep = function(stepNumber) {
    console.log('🎯 Vai allo step:', stepNumber);
    
    // Nascondi tutti gli step
    $('.wizard-step').removeClass('active');
    
    // Mostra step corrente
    $('#wizard-step-' + stepNumber).addClass('active');
    
    // Aggiorna progress bar
    $('.step-item').removeClass('active completed');
    
    // Marca step completati (verdi)
    for (let i = 1; i < stepNumber; i++) {
        $('.step-item[data-step="' + i + '"]').addClass('completed');
        $('.step-item[data-step="' + i + '"] .step-circle').removeClass('bg-secondary').addClass('bg-success');
    }
    
    // Marca step attivo (blu)
    $('.step-item[data-step="' + stepNumber + '"]').addClass('active');
    $('.step-item[data-step="' + stepNumber + '"] .step-circle').removeClass('bg-secondary').addClass('bg-primary');
    
    // Step futuri (grigi)
    for (let i = stepNumber + 1; i <= 3; i++) {
        $('.step-item[data-step="' + i + '"] .step-circle').removeClass('bg-primary bg-success').addClass('bg-secondary');
    }
    
    // Scroll to top
    $('html, body').animate({ scrollTop: 0 }, 500);
    
    // Notifica progresso
    const stepMessages = {
        1: 'Apri il Portale Trasporti',
        2: 'Conferma la registrazione'
    };
    
    if (stepMessages[stepNumber]) {
        showAlert('Step ' + stepNumber + ': ' + stepMessages[stepNumber], 'info');
    }
};

$(document).on('click', '#completeOnPortalBtn', function(e) {
    e.preventDefault();
    var btn = $(this);
    btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Aggiornamento...');
    $.ajax({
        url: window.location.href,
        type: 'POST',
        data: {
            ajax: true,
            action: 'mark_registered',
            vehicle_id: <?php echo (int)$selectedVehicle['id']; ?>
        },
        success: function(response) {
            try {
                var jsonResponse = (typeof response === 'object') ? response : JSON.parse(response);
                if (jsonResponse.success) {
                    // Mostra modal per caricare certificato provvisorio
                    showCertificatoProvvisorioModal(<?php echo (int)$selectedVehicle['id']; ?>, '<?php echo addslashes($selectedVehicle['targa']); ?>');
                    btn.prop('disabled', false).html('<i class="fas fa-check me-2"></i>Ho completato la registrazione sul portale');
                } else {
                    showAlert('❌ ' + jsonResponse.message, 'danger');
                    btn.prop('disabled', false).html('<i class="fas fa-check me-2"></i>Ho completato la registrazione sul portale');
                }
            } catch (e) {
                showAlert('❌ Errore nel formato della risposta:<br><small>' + response + '</small>', 'danger');
                btn.prop('disabled', false).html('<i class="fas fa-check me-2"></i>Ho completato la registrazione sul portale');
            }
        },
        error: function(xhr, status, error) {
            showAlert('❌ Errore di connessione: ' + error, 'danger');
            btn.prop('disabled', false).html('<i class="fas fa-check me-2"></i>Ho completato la registrazione sul portale');
        }
    });
});

// Funzione per mostrare il modal del certificato provvisorio
function showCertificatoProvvisorioModal(vehicleId, targa) {
    const modalHtml = `
        <div class="modal fade" id="certificatoProvvisorioModal" tabindex="-1" aria-labelledby="certificatoProvvisorioModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header bg-warning text-white">
                        <h5 class="modal-title" id="certificatoProvvisorioModalLabel">
                            <i class="fas fa-file-upload me-2"></i>Carica Certificato Provvisorio
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body py-4">
                        <div class="text-center mb-4">
                            <i class="fas fa-file-pdf fa-3x text-warning mb-3"></i>
                            <h4 class="text-warning">Passaggio Obbligatorio</h4>
                            <p class="text-muted">Per il veicolo con targa <strong>${targa}</strong> è necessario caricare il certificato provvisorio di rottamazione scaricato dal portale trasporti.</p>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="card h-100">
                                    <div class="card-header bg-light">
                                        <h6 class="mb-0"><i class="fas fa-download me-2"></i>Scarica dal Portale</h6>
                                    </div>
                                    <div class="card-body">
                                        <ol class="ps-3">
                                            <li>Accedi al <a href="https://www.ilportaledeltrasporto.it" target="_blank" class="text-primary">Portale Trasporti</a></li>
                                            <li>Vai alla sezione "Demolizione"</li>
                                            <li>Trova il veicolo con targa <strong>${targa}</strong></li>
                                            <li>Scarica il <strong>certificato provvisorio</strong> di rottamazione</li>
                                        </ol>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card h-100">
                                    <div class="card-header bg-light">
                                        <h6 class="mb-0"><i class="fas fa-upload me-2"></i>Carica nel Sistema</h6>
                                    </div>
                                    <div class="card-body">
                                        <form id="certificatoProvvisorioForm" enctype="multipart/form-data">
                                            <input type="hidden" name="vehicle_id" value="${vehicleId}">
                                            <input type="hidden" name="ajax" value="true">
                                            <input type="hidden" name="action" value="upload_certificato_provvisorio">
                                            
                                            <div class="mb-3">
                                                <label for="certificatoFile" class="form-label fw-semibold">
                                                    <i class="fas fa-file me-2"></i>Seleziona Certificato Provvisorio
                                                </label>
                                                <input type="file" class="form-control" id="certificatoFile" name="certificato_file" 
                                                       accept=".pdf,.jpg,.jpeg,.png" required>
                                                <div class="form-text">
                                                    Formati supportati: PDF, JPG, JPEG, PNG (max 10MB)
                                                </div>
                                            </div>
                                            
                                            <div id="uploadFeedback" class="alert" style="display: none;"></div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="goToDashboard()">
                            <i class="fas fa-home me-2"></i>Torna alla Dashboard
                        </button>
                        <button type="button" class="btn btn-warning" onclick="uploadCertificatoProvvisorio()">
                            <i class="fas fa-upload me-2"></i>Carica e Continua
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Rimuovi modal esistente se presente
    $('#certificatoProvvisorioModal').remove();
    
    // Aggiungi modal al body
    $('body').append(modalHtml);
    
    // Mostra modal
    const modal = new bootstrap.Modal(document.getElementById('certificatoProvvisorioModal'));
    modal.show();
}

// Funzione per caricare il certificato provvisorio
function uploadCertificatoProvvisorio() {
    const formData = new FormData(document.getElementById('certificatoProvvisorioForm'));
    const $feedback = $('#uploadFeedback');
    const $btn = $('.modal-footer .btn-warning');
    
    $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Caricamento...');
    $feedback.hide();
    
    $.ajax({
        url: window.location.href,
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        success: function(response) {
            try {
                const jsonResponse = typeof response === 'object' ? response : JSON.parse(response);
                
                if (jsonResponse.success) {
                    $feedback.removeClass('alert-danger').addClass('alert-success')
                        .html('<i class="fas fa-check-circle me-2"></i>' + jsonResponse.message)
                        .show();
                    
                    // Dopo successo, mostra il popup finale
                    setTimeout(function() {
                        const vehicleId = formData.get('vehicle_id');
                        const targa = $('#certificatoProvvisorioModal .text-muted strong').text();
                        
                        // Chiudi modal corrente
                        bootstrap.Modal.getInstance(document.getElementById('certificatoProvvisorioModal')).hide();
                        
                        // Mostra popup finale
                        showRegistrationSuccessModal(vehicleId, targa);
                    }, 1500);
                } else {
                    $feedback.removeClass('alert-success').addClass('alert-danger')
                        .html('<i class="fas fa-exclamation-triangle me-2"></i>' + jsonResponse.message)
                        .show();
                }
            } catch (e) {
                $feedback.removeClass('alert-success').addClass('alert-danger')
                    .html('<i class="fas fa-exclamation-triangle me-2"></i>Errore nel formato della risposta')
                    .show();
            }
        },
        error: function(xhr, status, error) {
            $feedback.removeClass('alert-success').addClass('alert-danger')
                .html('<i class="fas fa-exclamation-triangle me-2"></i>Errore di connessione: ' + error)
                .show();
        },
        complete: function() {
            $btn.prop('disabled', false).html('<i class="fas fa-upload me-2"></i>Carica e Continua');
        }
    });
}

// Funzione per mostrare il popup di successo finale
function showRegistrationSuccessModal(vehicleId, targa) {
    const modalHtml = `
        <div class="modal fade" id="registrationSuccessModal" tabindex="-1" aria-labelledby="registrationSuccessModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title" id="registrationSuccessModalLabel">
                            <i class="fas fa-check-circle me-2"></i>Processo Completato!
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body text-center py-4">
                        <div class="mb-4">
                            <i class="fas fa-car fa-3x text-success mb-3"></i>
                            <h4 class="text-success">Veicolo Completamente Processato!</h4>
                            <p class="text-muted">Il veicolo con targa <strong>${targa}</strong> è stato registrato e il certificato provvisorio è stato caricato.</p>
                        </div>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Prossimo step:</strong> Controllo stato radiazione
                        </div>
                    </div>
                    <div class="modal-footer justify-content-center">
                        <button type="button" class="btn btn-outline-secondary" onclick="goToDashboard()">
                            <i class="fas fa-home me-2"></i>Torna alla Dashboard
                        </button>
                        <button type="button" class="btn btn-primary" onclick="proceedToRadiazione(${vehicleId})">
                            <i class="fas fa-arrow-right me-2"></i>Procedi alla Radiazione in Attesa
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Rimuovi modal esistente se presente
    $('#registrationSuccessModal').remove();
    
    // Aggiungi modal al body
    $('body').append(modalHtml);
    
    // Mostra modal
    const modal = new bootstrap.Modal(document.getElementById('registrationSuccessModal'));
    modal.show();
}

// Funzione per tornare alla dashboard
function goToDashboard() {
    window.location.href = 'dashboard_segreteria.php';
}

// Funzione per procedere al controllo radiazione
function proceedToRadiazione(vehicleId) {
    window.location.href = `radiazione.php?veicolo_id=${vehicleId}`;
}

// Aggiungo la logica JS per il redirect automatico
$(document).on('click', '#confirmRegistrationBtn', function(e) {
    e.preventDefault();
    var btn = $(this);
    btn.prop('disabled', true);
    
    // Mostra messaggio di redirect
    $('#redirectMessage').removeClass('d-none');
    
    // Countdown e redirect
    var seconds = 3;
    var countdownInterval = setInterval(function() {
        seconds--;
        $('#countdown').text(seconds);
        if (seconds <= 0) {
            clearInterval(countdownInterval);
            window.location.href = '<?php echo BASE_URL; ?>/pages/radiazione.php';
        }
    }, 1000);
});
</script>
