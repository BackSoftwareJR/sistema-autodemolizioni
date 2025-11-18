<?php
/**
 * STEP 4: Gestione Targhe
 * 
 * Gestisce la restituzione delle targhe al PRA dopo la radiazione.
 * Questo è l'ultimo step del processo di demolizione.
 */

require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application (inizia la sessione)
init_app();

// Controllo login e ruolo
if (!is_logged_in()) {
    redirect('pages/login.php');
    exit;
}

// Verifica ruolo (tutti i ruoli possono accedere)
$user_role = $_SESSION['ruolo'] ?? '';

// Gestione del veicolo specifico se passato come parametro
$veicolo_id = isset($_GET['veicolo_id']) ? intval($_GET['veicolo_id']) : 0;
$veicolo = null;
$gestione_targhe = null;

if ($veicolo_id > 0) {
    $veicolo = db_get_row(
        "SELECT v.*, r.id as radiazione_id, r.data_conferma, r.file_conferma 
         FROM veicoli v 
         JOIN radiazioni r ON v.id = r.veicolo_id 
         WHERE v.id = ? AND r.stato = 'radiato'", 
        [$veicolo_id]
    );
    
    if ($veicolo) {
        $gestione_targhe = db_get_row(
            "SELECT * FROM gestione_targhe WHERE veicolo_id = ? ORDER BY id DESC LIMIT 1", 
            [$veicolo_id]
        );
    }
}

// Gestione form di aggiornamento stato targhe
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['veicolo_id'])) {
    $post_veicolo_id = intval($_POST['veicolo_id']);
    $stato_targhe = sanitize($_POST['stato_targhe'] ?? '');
    $note = sanitize($_POST['note'] ?? '');
    $success = false;
    $message = '';
    
    // Verifica se è stato caricato un file
    $file_path = '';
    if (isset($_FILES['file_prova']) && $_FILES['file_prova']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['file_prova'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        // Controlla estensione
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'])) {
            $message = 'Formato file non supportato. Usa PDF, JPG o PNG.';
        } 
        // Controlla dimensione (max 5MB)
        else if ($file['size'] > 5 * 1024 * 1024) {
            $message = 'File troppo grande. Massimo 5MB.';
        } 
        else {
            // Crea cartella se non esiste
            $uploadDir = __DIR__ . '/../uploads/targhe/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            
            // Genera nome file unico
            $filename = 'targhe_' . $post_veicolo_id . '_' . date('Ymd_His') . '.' . $ext;
            $destination = $uploadDir . $filename;
            
            // Sposta il file
            if (move_uploaded_file($file['tmp_name'], $destination)) {
                $file_path = 'targhe/' . $filename;
            } else {
                $message = 'Errore durante il caricamento del file.';
            }
        }
    }
    
    // Se non ci sono errori con il file, procedi con l'aggiornamento
    if (empty($message)) {
        // Controlla se esiste già una gestione targhe per questo veicolo
        $existing = db_get_row("SELECT id FROM gestione_targhe WHERE veicolo_id = ?", [$post_veicolo_id]);
        
        if ($existing) {
            // Aggiorna il record esistente
            $data = [
                'stato_targhe' => $stato_targhe,
                'note' => $note
            ];
            
            if (!empty($file_path)) {
                $data['file_prova'] = $file_path;
            }
            
            $success = db_update('gestione_targhe', $data, 'veicolo_id = ?', [$post_veicolo_id]);
            $message = $success ? 'Stato targhe aggiornato con successo!' : 'Errore durante l\'aggiornamento dello stato targhe.';
        } else {
            // Crea un nuovo record
            $data = [
                'veicolo_id' => $post_veicolo_id,
                'stato_targhe' => $stato_targhe,
                'note' => $note,
                'data_gestione' => date('Y-m-d H:i:s')
            ];
            
            if (!empty($file_path)) {
                $data['file_prova'] = $file_path;
            }
            
            $success = db_insert('gestione_targhe', $data);
            $message = $success ? 'Stato targhe registrato con successo!' : 'Errore durante la registrazione dello stato targhe.';
        }
    }
    
    // Imposta messaggio flash
    if ($success) {
        set_flash_message('success', $message);
    } else {
        set_flash_message('danger', $message);
    }
    
    // Redirect per evitare ricaricamento form
    header('Location: ' . $_SERVER['PHP_SELF'] . '?veicolo_id=' . $post_veicolo_id);
    exit;
}

// Recupera veicoli radiati che necessitano gestione targhe
$veicoliDaGestire = db_get_rows(
    "SELECT v.id, v.targa, v.marca, v.modello, v.proprietario, r.data_conferma
     FROM veicoli v 
     JOIN radiazioni r ON v.id = r.veicolo_id 
     LEFT JOIN gestione_targhe g ON v.id = g.veicolo_id
     WHERE r.stato = 'radiato' AND g.id IS NULL
     ORDER BY r.data_conferma DESC"
);

// Recupera veicoli con targhe già gestite
$veicoliGestiti = db_get_rows(
    "SELECT v.id, v.targa, v.marca, v.modello, v.proprietario, 
            g.stato_targhe, g.data_gestione, g.data_scadenza
     FROM veicoli v 
     JOIN gestione_targhe g ON v.id = g.veicolo_id
     ORDER BY g.data_gestione DESC
          LIMIT 5"
 );





?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestione Targhe - <?= APP_NAME ?></title>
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

        /* Header personalizzato */
        .custom-header {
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
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: var(--gray-100);
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .user-trigger:hover {
            background: var(--gray-200);
        }

        .user-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: var(--primary-color);
            color: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 0.875rem;
        }

        .user-dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            background: var(--white);
            border: 1px solid var(--gray-200);
            border-radius: 8px;
            box-shadow: var(--shadow-lg);
            padding: 0.5rem 0;
            min-width: 200px;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.2s;
            z-index: 1000;
        }

        .user-dropdown.active .user-dropdown-menu {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .user-dropdown-item {
            display: block;
            padding: 0.5rem 1rem;
            color: var(--gray-700);
            text-decoration: none;
            transition: background 0.2s;
        }

        .user-dropdown-item:hover {
            background: var(--gray-100);
            color: var(--gray-800);
        }

        /* Main content */
        .main-content {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
        }

        /* Dashboard header */
        .dashboard-header {
            margin-bottom: 2rem;
        }

        .dashboard-title {
            font-size: 2rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }

        .gradient-name {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .dashboard-subtitle {
            color: var(--gray-600);
            font-size: 1.1rem;
        }

        /* Cards */
        .card {
            background: var(--white);
            border: 1px solid var(--gray-200);
            border-radius: 12px;
            box-shadow: var(--shadow);
            overflow: hidden;
            transition: all 0.2s;
        }

        .card:hover {
            box-shadow: var(--shadow-lg);
        }

        .card-header {
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
            padding: 1.25rem 1.5rem;
        }

        .card-header h5 {
            color: var(--gray-800);
            font-weight: 600;
            margin: 0;
        }

        .card-body {
            padding: 1.5rem;
        }

        /* Vehicle info */
        .vehicle-info {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--gray-200);
        }

        .info-item:last-child {
            border-bottom: none;
        }

        .info-label {
            font-weight: 500;
            color: var(--gray-600);
            min-width: 120px;
        }

        .info-value {
            font-weight: 600;
            color: var(--gray-800);
            text-align: right;
        }

        /* Buttons */
        .btn {
            border-radius: 8px;
            font-weight: 500;
            padding: 0.5rem 1rem;
            transition: all 0.2s;
            border: none;
        }

        .btn-primary {
            background: var(--primary-color);
            color: var(--white);
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-1px);
        }

        .btn-success {
            background: var(--success-color);
            color: var(--white);
        }

        .btn-warning {
            background: var(--warning-color);
            color: var(--white);
        }

        .btn-outline-primary {
            border: 1px solid var(--primary-color);
            color: var(--primary-color);
        }

        .btn-outline-primary:hover {
            background: var(--primary-color);
            color: var(--white);
        }

        /* Form elements */
        .form-control, .form-select {
            border: 1px solid var(--gray-300);
            border-radius: 8px;
            padding: 0.75rem;
            transition: all 0.2s;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }

        .form-label {
            font-weight: 500;
            color: var(--gray-700);
            margin-bottom: 0.5rem;
        }

        /* Tables */
        .table {
            border-radius: 8px;
            overflow: hidden;
        }

        .table th {
            background: var(--gray-100);
            border: none;
            font-weight: 600;
            color: var(--gray-700);
        }

        .table td {
            border: none;
            border-bottom: 1px solid var(--gray-200);
            vertical-align: middle;
        }

        /* Badges */
        .badge {
            border-radius: 6px;
            font-weight: 500;
            padding: 0.375rem 0.75rem;
        }

        /* Alerts */
        .alert {
            border: none;
            border-radius: 8px;
            padding: 1rem 1.25rem;
        }

        /* Stats cards */
        .stats-card {
            background: var(--white);
            border: 1px solid var(--gray-200);
            border-radius: 12px;
            padding: 1.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            box-shadow: var(--shadow);
            transition: all 0.2s;
        }

        .stats-card:hover {
            box-shadow: var(--shadow-lg);
            transform: translateY(-2px);
        }

        .stats-card.warning {
            border-left: 4px solid var(--warning-color);
        }

        .stats-card.success {
            border-left: 4px solid var(--success-color);
        }

        .stats-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--white);
        }

        .stats-card.warning .stats-icon {
            background: var(--warning-color);
        }

        .stats-card.success .stats-icon {
            background: var(--success-color);
        }

        .stats-content {
            flex: 1;
        }

        .stats-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--gray-800);
            line-height: 1;
        }

        .stats-label {
            color: var(--gray-600);
            font-weight: 500;
            margin-top: 0.25rem;
        }

        /* Vehicle list */
        .vehicle-list {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .vehicle-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            background: var(--gray-100);
            border-radius: 8px;
            transition: all 0.2s;
        }

        .vehicle-item:hover {
            background: var(--gray-200);
        }

        .vehicle-info {
            flex: 1;
        }

        .vehicle-targa {
            font-weight: 700;
            font-size: 1.1rem;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }

        .vehicle-details {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .vehicle-model {
            font-weight: 500;
            color: var(--gray-700);
        }

        .vehicle-owner {
            font-size: 0.875rem;
            color: var(--gray-600);
        }

        .vehicle-date {
            font-size: 0.875rem;
            color: var(--gray-600);
            margin-top: 0.5rem;
        }

        .vehicle-status {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-top: 0.5rem;
        }

        .vehicle-actions {
            display: flex;
            gap: 0.5rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .dashboard-title {
                font-size: 1.5rem;
            }
            
            .header-content {
                flex-direction: column;
                gap: 1rem;
            }
            
            .info-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }
            
            .info-value {
                text-align: left;
            }

            .vehicle-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

                    .vehicle-actions {
            width: 100%;
            justify-content: flex-end;
        }

        /* Workflow Navigation Styles */
        .workflow-nav-container {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 8px 32px rgba(0,0,0,0.1);
        }
        
        .workflow-nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .workflow-steps {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            flex: 1;
        }
        
        .workflow-step {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            background: rgba(255,255,255,0.1);
            border-radius: 10px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.2);
        }
        
        .workflow-step:hover {
            background: rgba(255,255,255,0.2);
            color: white;
            transform: translateY(-2px);
            text-decoration: none;
        }
        
        .workflow-step.active {
            background: rgba(255,255,255,0.25);
            color: white;
            border-color: rgba(255,255,255,0.4);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        
        .step-number {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: rgba(255,255,255,0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 0.9rem;
        }
        
        .workflow-step.active .step-number {
            background: rgba(255,255,255,0.3);
        }
        
        .step-info {
            display: flex;
            flex-direction: column;
        }
        
        .step-title {
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .step-subtitle {
            font-size: 0.75rem;
            opacity: 0.8;
        }
        
        .workflow-home {
            display: flex;
            align-items: center;
        }
        
        .home-btn {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1rem;
            background: rgba(255,255,255,0.15);
            border-radius: 10px;
            color: white;
            text-decoration: none;
            transition: all 0.3s ease;
            border: 1px solid rgba(255,255,255,0.2);
        }
        
        .home-btn:hover {
            background: rgba(255,255,255,0.25);
            color: white;
            transform: translateY(-2px);
            text-decoration: none;
        }

        /* Targhe List Styles */
        .targhe-list {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            overflow: hidden;
        }
        
        .targhe-list .table {
            margin: 0;
        }
        
        .targhe-list .table th {
            background: #f8f9fa;
            border: none;
            padding: 1rem;
            font-weight: 600;
            color: #495057;
        }
        
        .targhe-list .table td {
            padding: 1rem;
            border: none;
            border-bottom: 1px solid #f1f3f4;
            vertical-align: middle;
        }
        
        .targhe-list .table tbody tr:hover {
            background: #f8f9fa;
        }
        
        .targa-badge {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
            display: inline-block;
        }
        
        .status-badge {
            padding: 0.4rem 0.8rem;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .status-consegnate {
            background: #d4edda;
            color: #155724;
        }
        
        .status-pendenti {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-scadute {
            background: #f8d7da;
            color: #721c24;
        }
        
        @media (max-width: 768px) {
            .workflow-steps {
                flex-direction: column;
                width: 100%;
            }
            
            .workflow-step {
                width: 100%;
                justify-content: flex-start;
            }
            
            .workflow-home {
                width: 100%;
                justify-content: center;
            }
            
            .home-btn {
                width: 100%;
                justify-content: center;
            }
        }
    }
    </style>
</head>
<body>
    <!-- Header personalizzato -->
    <header class="custom-header">
        <div class="header-content">
            <div class="header-left">
                <div class="logo">
                    <i class="fas fa-car"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">
                    <i class="fas fa-car-side me-2"></i>Gestione Targhe
                </div>
            </div>
            <div class="header-right">
                <div class="user-dropdown" id="userDropdown">
                    <button class="user-trigger" onclick="toggleUserDropdown()">
                        <div class="user-avatar">
                            <?= strtoupper(substr($_SESSION['nome'] ?? 'U', 0, 1)) ?>
                        </div>
                        <span><?= $_SESSION['nome'] ?? 'Utente' ?></span>
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="user-dropdown-menu">
                        <a href="dashboard_segreteria.php" class="user-dropdown-item">
                            <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                        </a>
                        <a href="../logout.php" class="user-dropdown-item">
                            <i class="fas fa-sign-out-alt me-2"></i>Logout
                        </a>
                    </div>
                </div>
            </div>
    </div>
    </header>


    
    <div class="main-content">
        <?php
        // Include il template del menu workflow
        require_once '../templates/workflow_nav.php';
        renderWorkflowNav('targhe');
        ?>
        
        <!-- Flash Messages -->
    <?php if ($flash = get_flash_message()): ?>
        <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show mb-4">
            <?= $flash['message'] ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    
    <?php if ($veicolo): // Visualizza dettagli del veicolo specifico ?>
    

    <!-- Menu Workflow Navigation -->
    <div class="workflow-nav-container mb-4">
        <div class="workflow-nav">
            <div class="workflow-steps">
                <a href="verifica.php" class="workflow-step">
                    <div class="step-number">1</div>
                    <div class="step-info">
                        <div class="step-title">Controllo Stato Visure</div>
                        <div class="step-subtitle">Verifica documenti</div>
                    </div>
                </a>
                <a href="registrazione.php" class="workflow-step">
                    <div class="step-number">2</div>
                    <div class="step-info">
                        <div class="step-title">Registrazione Veicolo</div>
                        <div class="step-subtitle">Inserimento dati</div>
                    </div>
                </a>
                <a href="radiazione.php" class="workflow-step">
                    <div class="step-number">3</div>
                    <div class="step-info">
                        <div class="step-title">Controllo Radiazione</div>
                        <div class="step-subtitle">Stato processo</div>
                    </div>
                </a>
                <a href="certificato_rottamazione.php" class="workflow-step">
                    <div class="step-number">4</div>
                    <div class="step-info">
                        <div class="step-title">Certificato Demolizione</div>
                        <div class="step-subtitle">Carica documento</div>
                    </div>
                </a>
                <a href="targhe.php" class="workflow-step active">
                    <div class="step-number">5</div>
                    <div class="step-info">
                        <div class="step-title">Gestione Targhe</div>
                        <div class="step-subtitle">Gestione numeri</div>
                    </div>
                </a>
            </div>
            <div class="workflow-home">
                <a href="dashboard_segreteria.php" class="home-btn">
                    <i class="fas fa-home"></i>
                    <span>Dashboard</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Dettagli Veicolo -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
            <h5 class="mb-0">
                        <i class="fas fa-car me-2"></i>Dettagli Veicolo
            </h5>
        </div>
        <div class="card-body">
                    <div class="vehicle-info">
                        <div class="info-item">
                            <div class="info-label">Targa</div>
                            <div class="info-value"><?php echo htmlspecialchars($veicolo['targa']); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Telaio</div>
                            <div class="info-value"><?php echo htmlspecialchars($veicolo['telaio']); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Marca/Modello</div>
                            <div class="info-value"><?php echo htmlspecialchars($veicolo['marca'] . ' ' . $veicolo['modello']); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Proprietario</div>
                            <div class="info-value"><?php echo htmlspecialchars($veicolo['proprietario']); ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
                <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-file-contract me-2"></i>Dettagli Radiazione
                    </h5>
                </div>
                <div class="card-body">
                    <div class="vehicle-info">
                        <div class="info-item">
                            <div class="info-label">Data Radiazione</div>
                            <div class="info-value"><?php echo date('d/m/Y', strtotime($veicolo['data_conferma'])); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Documento PRA</div>
                            <div class="info-value">
                            <?php if ($veicolo['file_conferma']): ?>
                            <a href="<?php echo BASE_URL; ?>/uploads/<?php echo $veicolo['file_conferma']; ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-file-alt me-1"></i> Visualizza
                            </a>
                            <?php else: ?>
                            <span class="badge bg-secondary">Non disponibile</span>
                            <?php endif; ?>
                            </div>
                        </div>
                        
                        <?php if ($gestione_targhe): ?>
                        <div class="info-item">
                            <div class="info-label">Stato Targhe</div>
                            <div class="info-value">
                            <span class="badge bg-success"><?php echo ucfirst($gestione_targhe['stato_targhe']); ?></span>
                            </div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Data Gestione</div>
                            <div class="info-value"><?php echo date('d/m/Y', strtotime($gestione_targhe['data_gestione'])); ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                    </div>
                </div>
            </div>
            
            <!-- Alert informativo -->
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <strong>Importante:</strong> Le targhe devono essere gestite entro 7 giorni dalla data di radiazione.
                <?php if ($gestione_targhe && isset($gestione_targhe['data_scadenza'])): ?>
                    <strong>Scadenza:</strong> <?php echo date('d/m/Y', strtotime($gestione_targhe['data_scadenza'])); ?>
                <?php endif; ?>
            </div>
            
            <!-- Form Gestione Targhe -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-edit me-2"></i><?php echo $gestione_targhe ? 'Aggiorna Stato Targhe' : 'Registra Stato Targhe'; ?>
                    </h5>
                </div>
                <div class="card-body">
                    <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="veicolo_id" value="<?php echo $veicolo['id']; ?>">
                
                <div class="row mb-3">
                    <div class="col-md-6">
                                <label for="stato_targhe" class="form-label">
                                    <i class="fas fa-tag me-1"></i>Stato Targhe
                                </label>
                        <select name="stato_targhe" id="stato_targhe" class="form-select" required>
                            <option value="">-- Seleziona stato --</option>
                            <option value="distrutte" <?php echo ($gestione_targhe && $gestione_targhe['stato_targhe'] == 'distrutte') ? 'selected' : ''; ?>>Distrutte</option>
                            <option value="conservate" <?php echo ($gestione_targhe && $gestione_targhe['stato_targhe'] == 'conservate') ? 'selected' : ''; ?>>Conservate</option>
                            <option value="altro" <?php echo ($gestione_targhe && $gestione_targhe['stato_targhe'] == 'altro') ? 'selected' : ''; ?>>Altro</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                                <label for="file_prova" class="form-label">
                                    <i class="fas fa-file-upload me-1"></i>Documento/Foto (opzionale)
                                </label>
                        <input type="file" name="file_prova" id="file_prova" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                        <small class="text-muted">Carica una foto o un documento che attesti lo stato delle targhe (max 5MB)</small>
                    </div>
                </div>
                
                <div class="mb-3">
                            <label for="note" class="form-label">
                                <i class="fas fa-sticky-note me-1"></i>Note
                            </label>
                            <textarea name="note" id="note" rows="3" class="form-control" placeholder="Inserisci eventuali note sulla gestione delle targhe..."><?php echo $gestione_targhe ? htmlspecialchars($gestione_targhe['note']) : ''; ?></textarea>
                </div>
                
                <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-save me-2"></i> <?php echo $gestione_targhe ? 'Aggiorna stato targhe' : 'Registra stato targhe'; ?>
                    </button>
                </div>
            </form>
                </div>
            </div>
        </div>
    </div>
    <?php else: // Visualizza lista veicoli ?>
    

    <!-- Menu Workflow Navigation -->
    <div class="workflow-nav-container mb-4">
        <div class="workflow-nav">
            <div class="workflow-steps">
                <a href="verifica.php" class="workflow-step">
                    <div class="step-number">1</div>
                    <div class="step-info">
                        <div class="step-title">Controllo Stato Visure</div>
                        <div class="step-subtitle">Verifica documenti</div>
                    </div>
                </a>
                <a href="registrazione.php" class="workflow-step">
                    <div class="step-number">2</div>
                    <div class="step-info">
                        <div class="step-title">Registrazione Veicolo</div>
                        <div class="step-subtitle">Inserimento dati</div>
                    </div>
                </a>
                <a href="radiazione.php" class="workflow-step">
                    <div class="step-number">3</div>
                    <div class="step-info">
                        <div class="step-title">Controllo Radiazione</div>
                        <div class="step-subtitle">Stato processo</div>
                    </div>
                </a>
                <a href="certificato_rottamazione.php" class="workflow-step">
                    <div class="step-number">4</div>
                    <div class="step-info">
                        <div class="step-title">Certificato Demolizione</div>
                        <div class="step-subtitle">Carica documento</div>
                    </div>
                </a>
                <a href="targhe.php" class="workflow-step active">
                    <div class="step-number">5</div>
                    <div class="step-info">
                        <div class="step-title">Gestione Targhe</div>
                        <div class="step-subtitle">Gestione numeri</div>
                    </div>
                </a>
            </div>
            <div class="workflow-home">
                <a href="dashboard_segreteria.php" class="home-btn">
                    <i class="fas fa-home"></i>
                    <span>Dashboard</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Statistiche -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="stats-card warning">
                <div class="stats-icon">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <div class="stats-content">
                    <div class="stats-number"><?= count($veicoliDaGestire) ?></div>
                    <div class="stats-label">Targhe da Gestire</div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="stats-card success">
                <div class="stats-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stats-content">
                    <div class="stats-number"><?= count($veicoliGestiti) ?></div>
                    <div class="stats-label">Targhe Gestite</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Lista Veicoli -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-exclamation-triangle me-2 text-warning"></i>Targhe da Gestire
                    </h5>
                    <small class="text-muted">Veicoli radiati che necessitano gestione targhe</small>
                </div>
                <div class="card-body">
                    <?php if ($veicoliDaGestire && count($veicoliDaGestire) > 0): ?>
                    <div class="vehicle-list">
                                <?php foreach ($veicoliDaGestire as $v): ?>
                        <div class="vehicle-item">
                            <div class="vehicle-info">
                                <div class="vehicle-targa"><?php echo htmlspecialchars($v['targa']); ?></div>
                                <div class="vehicle-details">
                                    <span class="vehicle-model"><?php echo htmlspecialchars($v['marca'] . ' ' . $v['modello']); ?></span>
                                    <span class="vehicle-owner"><?php echo htmlspecialchars($v['proprietario']); ?></span>
                                </div>
                                <div class="vehicle-date">
                                    <i class="fas fa-calendar me-1"></i>
                                    <?php echo date('d/m/Y', strtotime($v['data_conferma'])); ?>
                                </div>
                            </div>
                            <div class="vehicle-actions">
                                <a href="targhe.php?veicolo_id=<?php echo $v['id']; ?>" class="btn btn-primary btn-sm">
                                            <i class="fas fa-cog me-1"></i> Gestisci
                                        </a>
                            </div>
                        </div>
                                <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="text-center py-5">
                        <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                        <h5 class="text-success">Nessuna targa da gestire</h5>
                        <p class="text-muted">Tutti i veicoli radiati hanno le targhe gestite</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-check-circle me-2 text-success"></i>Targhe Gestite
                    </h5>
                    <small class="text-muted">Ultimi 5 veicoli con targhe gestite</small>
                </div>
                <div class="card-body">
                    <?php if ($veicoliGestiti && count($veicoliGestiti) > 0): ?>
                    <div class="targhe-list">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Targa</th>
                                    <th>Stato</th>
                                    <th>Data</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($veicoliGestiti, 0, 5) as $v): ?>
                                <tr>
                                    <td>
                                        <span class="targa-badge"><?php echo htmlspecialchars($v['targa']); ?></span>
                                    </td>
                                    <td>
                                        <span class="status-badge status-consegnate"><?php echo ucfirst($v['stato_targhe']); ?></span>
                                    </td>
                                    <td>
                                        <small class="text-muted">
                                            <i class="fas fa-calendar me-1"></i>
                                            <?php echo date('d/m/Y', strtotime($v['data_gestione'])); ?>
                                        </small>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="text-center mt-3">
                        <a href="radiazioni_archivio.php" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-list me-1"></i> Visualizza tutti
                        </a>
                    </div>
                    <?php else: ?>
                    <div class="text-center py-4">
                        <i class="fas fa-info-circle fa-2x text-muted mb-2"></i>
                        <p class="text-muted mb-0">Nessuna targa gestita</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Informazioni -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">
                <i class="fas fa-info-circle me-2 text-info"></i>Informazioni sulla gestione delle targhe
            </h5>
        </div>
        <div class="card-body">
            <div class="accordion" id="accordionInfo">
                <div class="accordion-item">
                    <h2 class="accordion-header" id="headingOne">
                        <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapseOne" aria-expanded="true" aria-controls="collapseOne">
                            <i class="fas fa-question-circle me-2"></i>Cosa fare con le targhe dopo la radiazione
                        </button>
                    </h2>
                    <div id="collapseOne" class="accordion-collapse collapse show" aria-labelledby="headingOne" data-bs-parent="#accordionInfo">
                        <div class="accordion-body">
                            <p>Dopo la radiazione di un veicolo, le targhe devono essere gestite secondo la normativa vigente:</p>
                            <ul>
                                <li><strong>Distruzione:</strong> Le targhe possono essere distrutte, documentando l'avvenuta distruzione.</li>
                                <li><strong>Conservazione:</strong> Le targhe possono essere conservate in alcuni casi specifici previsti dalla legge.</li>
                                <li><strong>Consegna:</strong> Le targhe possono essere consegnate agli uffici competenti.</li>
                            </ul>
                            <p>La gestione delle targhe deve avvenire entro 7 giorni dalla radiazione del veicolo.</p>
                        </div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h2 class="accordion-header" id="headingTwo">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTwo" aria-expanded="false" aria-controls="collapseTwo">
                            <i class="fas fa-file-alt me-2"></i>Documenti necessari
                        </button>
                    </h2>
                    <div id="collapseTwo" class="accordion-collapse collapse" aria-labelledby="headingTwo" data-bs-parent="#accordionInfo">
                        <div class="accordion-body">
                            <p>Per la corretta gestione delle targhe, è consigliabile documentare lo stato delle stesse con:</p>
                            <ul>
                                <li>Fotografie delle targhe prima della distruzione</li>
                                <li>Verbale di distruzione (se applicabile)</li>
                                <li>Ricevuta di consegna agli uffici competenti (se applicabile)</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="text-center mb-4">
        <a href="radiazione.php" class="btn btn-primary">
            <i class="fas fa-arrow-left me-1"></i> Torna alla gestione radiazioni
        </a>
        <a href="dashboard_segreteria.php" class="btn btn-secondary ms-2">
            <i class="fas fa-tachometer-alt me-1"></i> Dashboard
        </a>
    </div>
</div>

    </div>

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