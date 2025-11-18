<?php
/**
 * Certificato di Demolizione - Step 4 del workflow
 * Pagina per caricare il certificato di demolizione finale scaricato dal portale trasporti
 * Prerequisito: veicolo deve essere radiato
 */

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

// Gestione parametri
    $veicolo_id = $_GET['veicolo_id'] ?? '';

// Se non è specificato un veicolo_id, mostra la lista dei certificati caricati
if (!$veicolo_id) {
    // Recupera tutti i veicoli con certificato di demolizione caricato
    $certificati_caricati = db_get_rows(
        "SELECT v.*, d.file_path, d.note as documento_note, d.data_creazione as data_caricamento
         FROM veicoli v 
         JOIN documenti d ON v.id = d.veicolo_id 
         WHERE d.tipo_documento = 'certificato_rottamazione'
         ORDER BY d.data_creazione DESC"
    );
    
    // Include la vista per la lista
    include 'certificato_rottamazione_lista.php';
    exit;
    }

    // Recupera dati veicolo
    $veicolo = db_get_row('SELECT * FROM veicoli WHERE id = ?', [$veicolo_id]);
if (!$veicolo) {
    set_flash_message('danger', 'Veicolo non trovato nel database!');
    redirect('pages/radiazione.php');
    exit;
}

// Controllo prerequisiti: il veicolo deve essere radiato
$radiazione = db_get_row("SELECT * FROM radiazioni WHERE veicolo_id = ? AND stato = 'radiato'", [$veicolo_id]);
if (!$radiazione) {
    set_flash_message('warning', 'Prima di caricare il certificato di demolizione è necessario completare la radiazione del veicolo. Vai al Controllo Radiazione.');
    redirect('pages/radiazione.php?veicolo_id=' . $veicolo_id);
    exit;
}

// Gestione upload certificato
$upload_success = false;
$upload_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_certificato'])) {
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
            $upload_message = 'Errore: Solo file PDF, JPG, JPEG e PNG sono consentiti.';
        } elseif ($file_size > $max_size) {
            $upload_message = 'Errore: Il file è troppo grande. Dimensione massima: 10MB.';
        } else {
            // Crea directory se non esiste
            $upload_dir = '../uploads/documenti/certificati/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            // Genera nome file unico
            $new_file_name = 'certificato_rottamazione_' . $veicolo['targa'] . '_' . date('Y-m-d_H-i-s') . '.' . $file_ext;
            $upload_path = $upload_dir . $new_file_name;
            
            if (move_uploaded_file($file_tmp, $upload_path)) {
                // Salva nel database
                $success = db_insert('documenti', [
                    'veicolo_id' => $veicolo_id,
                    'tipo_documento' => 'certificato_rottamazione',
                    'file_path' => $new_file_name,
                    'note' => 'Certificato di demolizione finale: ' . $file_name . ' (' . number_format($file_size / 1024, 2) . ' KB)',
                    'creato_da' => $_SESSION['user_id'] ?? 1
                ]);
                
                if ($success) {
                    // Aggiorna stato veicolo
                    db_update('veicoli', [
                        'stato' => 'certificato_caricato',
                        'note' => rtrim(($veicolo['note'] ?? '')) . "\nCertificato di rottamazione caricato il " . date('d/m/Y H:i')
                    ], 'id = ?', [$veicolo_id]);
                    
                    $upload_success = true;
                    $upload_message = 'Certificato caricato con successo! Il veicolo è stato aggiornato.';
                } else {
                    $upload_message = 'Errore nel salvataggio nel database.';
                    unlink($upload_path); // Rimuovi file se errore DB
                }
            } else {
                $upload_message = 'Errore nel caricamento del file.';
            }
        }
    } else {
        $upload_message = 'Errore: Nessun file selezionato o errore nel caricamento.';
    }
}

// Verifica se esiste già un certificato
$certificato_esistente = db_get_row("SELECT * FROM documenti WHERE veicolo_id = ? AND tipo_documento = 'certificato_rottamazione'", [$veicolo_id]);
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificato di Demolizione - <?= APP_NAME ?></title>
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
            font-family: inherit;
            font-size: inherit;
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

        .user-info {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .user-name {
            font-weight: 600;
            font-size: 0.875rem;
            color: var(--gray-800);
        }

        .user-role {
            font-size: 0.75rem;
            color: var(--gray-600);
        }

        .dropdown-arrow {
            font-size: 0.75rem;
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
            border-radius: 8px;
            box-shadow: var(--shadow-lg);
            padding: 0.5rem 0;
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

        /* Fallback per hover se JavaScript non funziona */
        .user-dropdown:hover .dropdown-menu {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            color: var(--gray-700);
            text-decoration: none;
            transition: background 0.2s;
        }

        .dropdown-item:hover {
            background: var(--gray-100);
            color: var(--gray-800);
            text-decoration: none;
        }

        .dropdown-item.logout {
            color: var(--danger-color);
        }

        .dropdown-item.logout:hover {
            background: #fef2f2;
            color: var(--danger-color);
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

        /* Upload area */
        .upload-area {
            border: 2px dashed var(--gray-300);
            border-radius: 12px;
            padding: 3rem 2rem;
            text-align: center;
            transition: all 0.3s ease;
            background: var(--gray-50);
            cursor: pointer;
        }

        .upload-area:hover {
            border-color: var(--primary-color);
            background: rgba(99, 102, 241, 0.05);
        }

        .upload-area.dragover {
            border-color: var(--success-color);
            background: rgba(16, 185, 129, 0.05);
        }

        .upload-icon {
            font-size: 3rem;
            color: var(--gray-400);
            margin-bottom: 1rem;
        }

        .upload-area:hover .upload-icon {
            color: var(--primary-color);
        }

        .upload-text {
            font-size: 1.1rem;
            color: var(--gray-600);
            margin-bottom: 0.5rem;
        }

        .upload-hint {
            font-size: 0.9rem;
            color: var(--gray-500);
        }

        /* File info */
        .file-info {
            background: var(--gray-50);
            border-radius: 8px;
            padding: 1rem;
            margin-top: 1rem;
        }

        .file-name {
            font-weight: 600;
            color: var(--gray-800);
        }

        .file-size {
            color: var(--gray-600);
            font-size: 0.9rem;
        }

        /* Bottoni personalizzati */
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
            
            .upload-area {
                padding: 2rem 1rem;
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
                    <i class="fas fa-car-crash"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">Certificato di Demolizione</div>
            </div>
            
            <div class="header-right">
                <!-- Menu a tendina utente -->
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

    <!-- Main Content -->
    <div class="main-content">
        <?php
        // Include il template del menu workflow
        require_once '../templates/workflow_nav.php';
        renderWorkflowNav('certificato');
        ?>

        <!-- Messaggio Informativo Flusso -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="alert alert-info border-0" style="background: linear-gradient(135deg, #dbeafe, #bfdbfe); border-left: 4px solid #3b82f6;">
                    <div class="d-flex align-items-center">
                        <div class="me-3">
                            <i class="fas fa-info-circle fa-2x text-primary"></i>
                        </div>
                        <div>
                            <h6 class="mb-1 text-primary">Flusso Corretto Completato</h6>
                            <p class="mb-0">
                                ✅ <strong>Certificato Provvisorio</strong> caricato → 
                                ✅ <strong>Radiazione</strong> completata → 
                                🔄 <strong>Certificato di Demolizione Finale</strong> (questo step)
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Informazioni veicolo -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-car me-2"></i>Informazioni Veicolo
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <strong>Targa:</strong><br>
                                <span class="badge bg-primary fs-6"><?= htmlspecialchars($veicolo['targa']) ?></span>
                            </div>
                            <div class="col-md-3 mb-3">
                                <strong>Telaio:</strong><br>
                                <code><?= htmlspecialchars($veicolo['telaio']) ?></code>
                            </div>
                            <div class="col-md-3 mb-3">
                                <strong>Marca/Modello:</strong><br>
                                <?= htmlspecialchars($veicolo['marca'] . ' ' . $veicolo['modello']) ?>
                            </div>
                            <div class="col-md-3 mb-3">
                                <strong>Proprietario:</strong><br>
                                <?= htmlspecialchars($veicolo['proprietario']) ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($upload_success): ?>
        <!-- Messaggio di successo -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <strong>Successo!</strong> <?= $upload_message ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            </div>
        </div>
        <?php elseif ($upload_message): ?>
        <!-- Messaggio di errore -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <strong>Errore!</strong> <?= $upload_message ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            </div>
            </div>
        <?php endif; ?>

        <?php if ($certificato_esistente): ?>
        <!-- Certificato già caricato -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-file-pdf me-2"></i>Certificato Già Caricato
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <div class="file-info">
                                    <div class="file-name">
                                        <i class="fas fa-file-pdf me-2 text-danger"></i>
                                        <?= htmlspecialchars($certificato_esistente['file_path']) ?>
                                    </div>
                                    <div class="file-size">
                                        Caricato il <?= date('d/m/Y H:i', strtotime($certificato_esistente['data_creazione'])) ?>
                                        (<?= htmlspecialchars($certificato_esistente['note'] ?? 'N/A') ?>)
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 text-end">
                                <a href="../uploads/documenti/certificati/<?= $certificato_esistente['file_path'] ?>" 
                                   class="btn btn-primary" target="_blank">
                                    <i class="fas fa-download me-2"></i>Visualizza
                                </a>
                                <a href="targhe.php?veicolo_id=<?= $veicolo_id ?>" class="btn btn-success">
                                    <i class="fas fa-arrow-right me-2"></i>Prossimo Step
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php else: ?>
        <!-- Upload certificato -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-upload me-2"></i>Carica Certificato di Demolizione
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" enctype="multipart/form-data" id="uploadForm">
                            <div class="upload-area" id="uploadArea">
                                <div class="upload-icon">
                                    <i class="fas fa-cloud-upload-alt"></i>
                                </div>
                                <div class="upload-text">
                                    Trascina qui il certificato di demolizione<br>
                                    oppure clicca per selezionare
                                </div>
                                <div class="upload-hint">
                                    Formati supportati: PDF, JPG, JPEG, PNG (max 10MB)
                                </div>
                                <input type="file" name="certificato_file" id="certificatoFile" 
                                       accept=".pdf,.jpg,.jpeg,.png" style="display: none;" required>
                            </div>
                            
                            <div id="filePreview" style="display: none;" class="mt-3">
                                <div class="file-info">
                                    <div class="file-name" id="fileName"></div>
                                    <div class="file-size" id="fileSize"></div>
                                </div>
                            </div>
                            
                            <div class="text-center mt-4">
                                <button type="submit" name="upload_certificato" class="btn btn-primary btn-lg">
                                    <i class="fas fa-upload me-2"></i>Carica Certificato
                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            </div>

        <!-- Istruzioni -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-info-circle me-2"></i>Istruzioni
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <h6><i class="fas fa-download me-2 text-primary"></i>Scarica dal Portale</h6>
                                <ol class="ps-3">
                                    <li>Accedi al <a href="https://www.ilportaledeltrasporto.it" target="_blank" class="text-primary">Portale Trasporti</a></li>
                                    <li>Vai alla sezione "Demolizione"</li>
                                    <li>Trova il veicolo con targa <strong><?= htmlspecialchars($veicolo['targa']) ?></strong></li>
                                    <li>Scarica il certificato di demolizione finale</li>
                                </ol>
                            </div>
                            <div class="col-md-6">
                                <h6><i class="fas fa-upload me-2 text-success"></i>Carica nel Sistema</h6>
                                <ol class="ps-3">
                                    <li>Trascina il file qui sopra o clicca per selezionare</li>
                                    <li>Verifica che il file sia corretto</li>
                                    <li>Clicca "Carica Certificato"</li>
                                    <li>Procedi al prossimo step (Gestione Targhe)</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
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

        // Gestione upload area
        const uploadArea = document.getElementById('uploadArea');
        const fileInput = document.getElementById('certificatoFile');
        const filePreview = document.getElementById('filePreview');
        const fileName = document.getElementById('fileName');
        const fileSize = document.getElementById('fileSize');

        // Click sull'area di upload
        uploadArea.addEventListener('click', () => {
            fileInput.click();
        });

        // Drag and drop
        uploadArea.addEventListener('dragover', (e) => {
            e.preventDefault();
            uploadArea.classList.add('dragover');
        });

        uploadArea.addEventListener('dragleave', () => {
            uploadArea.classList.remove('dragover');
        });

        uploadArea.addEventListener('drop', (e) => {
            e.preventDefault();
            uploadArea.classList.remove('dragover');
            
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                fileInput.files = files;
                handleFileSelect();
            }
        });

        // Selezione file
        fileInput.addEventListener('change', handleFileSelect);

        function handleFileSelect() {
            const file = fileInput.files[0];
            if (file) {
                // Mostra preview
                fileName.textContent = file.name;
                fileSize.textContent = `Dimensione: ${(file.size / 1024).toFixed(1)} KB`;
                filePreview.style.display = 'block';
                
                // Aggiorna icona
                const uploadIcon = uploadArea.querySelector('.upload-icon i');
                uploadIcon.className = 'fas fa-file-pdf text-danger';
                
                // Aggiorna testo
                const uploadText = uploadArea.querySelector('.upload-text');
                uploadText.textContent = `File selezionato: ${file.name}`;
            }
    }
    </script>
</body>
</html>