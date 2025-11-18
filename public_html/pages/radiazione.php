<?php
/**
 * STEP 2: Radiazione in Attesa
 * 
 * Monitora i veicoli registrati nel Portale Trasporti in attesa di conferma radiazione.
 * Include timer 30 giorni e upload conferma radiazione.
 * Dopo la conferma, il veicolo passa allo STEP 3 (Certificato di Demolizione).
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

// Gestione upload conferma radiazione (AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax']) && $_POST['ajax'] === 'upload_conferma') {
    $radiazione_id = intval($_POST['radiazione_id']);
    $response = ['success' => false, 'message' => ''];
    
    if (isset($_FILES['file_conferma']) && $_FILES['file_conferma']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['file_conferma'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'])) {
            $response['message'] = 'Formato file non supportato. Usa PDF, JPG o PNG.';
        } elseif ($file['size'] > 5 * 1024 * 1024) {
            $response['message'] = 'File troppo grande. Massimo 5MB.';
        } else {
            $uploadDir = __DIR__ . '/../uploads/radiazioni/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            
            $filename = 'radiazione_' . $radiazione_id . '_' . date('Ymd_His') . '.' . $ext;
            $destination = $uploadDir . $filename;
            
            if (move_uploaded_file($file['tmp_name'], $destination)) {
                $success = db_update('radiazioni', [
                    'stato' => 'radiato',
                    'file_conferma' => 'radiazioni/' . $filename,
                    'data_conferma' => date('Y-m-d H:i:s')
                ], 'id = ?', [$radiazione_id]);
                
                // Aggiorna anche lo stato del veicolo
                $radiazione = db_get_row("SELECT veicolo_id FROM radiazioni WHERE id = ?", [$radiazione_id]);
                if ($radiazione) {
                    db_update('veicoli', ['stato' => 'radiato'], 'id = ?', [$radiazione['veicolo_id']]);
                    db_insert('gestione_targhe', [
                        'veicolo_id' => $radiazione['veicolo_id'],
                        'data_gestione' => date('Y-m-d H:i:s')
                    ]);
                }
                
                if ($success) {
                    $response['success'] = true;
                    $response['message'] = 'Conferma radiazione caricata con successo!';
                    $response['redirect_url'] = 'certificato_rottamazione.php?veicolo_id=' . $radiazione['veicolo_id'];
                } else {
                    $response['message'] = 'Errore durante l\'aggiornamento del database.';
                }
            } else {
                $response['message'] = 'Errore durante il caricamento del file.';
            }
        }
    } else {
        $response['message'] = 'Seleziona un file da caricare.';
    }
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Recupera veicoli in attesa di radiazione
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$whereClause = "r.stato = 'in_attesa' AND v.stato = 'registrato'";
$params = [];

if (!empty($search)) {
    $whereClause .= " AND (v.targa LIKE ? OR v.telaio LIKE ? OR v.marca LIKE ? OR v.modello LIKE ? OR v.proprietario LIKE ?)";
    for ($i = 0; $i < 5; $i++) $params[] = "%$search%";
}

// Non filtrare per veicolo_id specifico, mostreremo tutti i veicoli
// e evidenzieremo quello specifico se presente

$radiazioni = db_get_rows(
    "SELECT r.*, v.targa, v.telaio, v.marca, v.modello, v.proprietario, v.data_creazione, v.id as veicolo_id 
     FROM radiazioni r 
     JOIN veicoli v ON r.veicolo_id = v.id 
     WHERE $whereClause 
     ORDER BY v.data_creazione ASC", 
    $params
);

$veicoliRadiati = db_get_rows(
    "SELECT r.*, v.targa, v.telaio, v.marca, v.modello, v.proprietario, v.data_creazione 
     FROM radiazioni r 
     JOIN veicoli v ON r.veicolo_id = v.id 
     WHERE r.stato = 'radiato' 
     ORDER BY r.data_conferma DESC 
     LIMIT 10"
);

function giorni_alla_scadenza($data_creazione_veicolo) {
    $scadenza = strtotime($data_creazione_veicolo . ' +30 days');
    $oggi = time();
    return floor(($scadenza - $oggi) / 86400);
}

// Statistiche
$stats_query = "SELECT 
    COUNT(*) as totale_radiazioni,
    COUNT(CASE WHEN r.stato = 'in_attesa' THEN 1 END) as in_attesa,
    COUNT(CASE WHEN r.stato = 'radiato' THEN 1 END) as completate
    FROM radiazioni r 
    JOIN veicoli v ON r.veicolo_id = v.id 
    WHERE v.stato IN ('registrato', 'radiato')";
$stats = db_get_row($stats_query);

if (!$stats) {
    $stats = ['totale_radiazioni' => 0, 'in_attesa' => 0, 'completate' => 0];
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Controllo Radiazione - <?= APP_NAME ?></title>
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

        /* Messaggio Amichevole */
        .friendly-message {
            background: linear-gradient(135deg, #f0f9ff, #e0f2fe);
            border: 1px solid #bae6fd;
            border-radius: 16px;
            padding: 1rem 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.1);
            animation: fadeInUp 0.5s ease-out;
            position: relative;
        }

        @keyframes fadeInUp {
            from {
                transform: translateY(20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .message-content {
            display: flex;
            align-items: center;
            gap: 1rem;
            position: relative;
        }

        .message-icon {
            flex-shrink: 0;
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.1rem;
        }

        .message-text {
            flex: 1;
        }

        .message-title {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
            font-size: 0.95rem;
        }

        .message-details {
            color: var(--gray-600);
            font-size: 0.9rem;
            line-height: 1.4;
            margin-bottom: 0.25rem;
        }

        .message-link {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.2s;
        }

        .message-link:hover {
            color: var(--primary-dark);
            text-decoration: underline;
        }

        .message-note {
            color: var(--gray-500);
            font-size: 0.8rem;
            font-style: italic;
        }

        .message-close {
            background: rgba(59, 130, 246, 0.1);
            border: none;
            color: var(--primary-color);
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s;
            flex-shrink: 0;
        }

        .message-close:hover {
            background: rgba(59, 130, 246, 0.2);
            transform: scale(1.1);
        }

        .message-close i {
            font-size: 0.9rem;
        }

        /* Animazione di chiusura */
        .friendly-message.closing {
            animation: fadeOutUp 0.5s ease-in forwards;
        }

        @keyframes fadeOutUp {
            from {
                transform: translateY(0);
                opacity: 1;
            }
            to {
                transform: translateY(-20px);
                opacity: 0;
            }
        }

        /* Evidenziazione veicolo specifico */
        .highlighted-row {
            animation: highlightPulse 2s ease-in-out;
            background: linear-gradient(135deg, #fef3c7, #fde68a) !important;
            border-left: 4px solid #f59e0b;
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.2);
        }

        @keyframes highlightPulse {
            0% {
                background: linear-gradient(135deg, #fef3c7, #fde68a);
                transform: scale(1);
            }
            50% {
                background: linear-gradient(135deg, #fbbf24, #f59e0b);
                transform: scale(1.02);
            }
            100% {
                background: linear-gradient(135deg, #fef3c7, #fde68a);
                transform: scale(1);
            }
        }

        .highlighted-row:hover {
            background: linear-gradient(135deg, #fde68a, #fbbf24) !important;
        }

        /* Responsive per messaggio */
        @media (max-width: 768px) {
            .friendly-message {
                padding: 0.75rem 1rem;
            }

            .message-content {
                flex-direction: column;
                text-align: center;
                gap: 0.75rem;
            }

            .message-icon {
                width: 35px;
                height: 35px;
                font-size: 1rem;
            }

            .message-close {
                position: absolute;
                top: 0.5rem;
                right: 0.5rem;
                width: 28px;
                height: 28px;
            }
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

        /* Statistiche */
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

        .stats-icon.warning {
            background: linear-gradient(135deg, var(--warning-color), #d97706);
            color: var(--white);
        }

        .stats-icon.success {
            background: linear-gradient(135deg, var(--success-color), #059669);
            color: var(--white);
        }

        .stats-icon.info {
            background: linear-gradient(135deg, var(--info-color), #2563eb);
            color: var(--white);
        }

        /* Barra di ricerca */
        .search-container {
  position: relative;
}

        .input-group .form-control:focus {
            box-shadow: 0 0 0 0.2rem rgba(99, 102, 241, 0.25);
            border-color: var(--primary-color);
        }

        .input-group-text {
            border: none;
            background: linear-gradient(135deg, var(--info-color), #2563eb);
            color: var(--white);
        }

        /* Tabella */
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

        /* Badge */
        .badge {
            border-radius: 8px;
            font-weight: 600;
            padding: 0.5rem 0.75rem;
        }

        /* Bottoni */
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

        .btn-warning {
            background: var(--warning-color);
            border-color: var(--warning-color);
        }

        .btn-warning:hover {
            background: #d97706;
            border-color: #d97706;
        }

        /* Modal */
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
                <div class="page-title">Controllo Radiazione</div>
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
        renderWorkflowNav('radiazione');
        ?>

        <!-- Messaggio Amichevole Agenzia Pratiche Auto -->
        <?php if ($veicolo_id): ?>
        <div class="friendly-message" id="friendlyMessage">
            <div class="message-content">
                <div class="message-icon">
                    <i class="fas fa-handshake"></i>
                </div>
                <div class="message-text">
                    <div class="message-title">
                        <i class="fas fa-building me-2"></i>Hai bisogno di aiuto con le pratiche?
                    </div>
                    <div class="message-details">
                        Contatta <strong>AutoPratiche Express SRL</strong> - 
                        <a href="mailto:info@autopratiche-express.it" class="message-link">info@autopratiche-express.it</a> 
                        o <a href="tel:+390212345678" class="message-link">+39 02 12345678</a>
                    </div>
                    <div class="message-note">
                        <i class="fas fa-clock me-1"></i>
                        <small><em>(Invio email automatico disponibile nella prossima versione)</em></small>
                    </div>
                </div>
                <button class="message-close" onclick="closeFriendlyMessage()" title="Chiudi messaggio">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
        <?php endif; ?>

        <!-- Messaggio Veicolo Evidenziato -->
        <?php if ($veicolo_id): ?>
        <div class="row mb-4">
            <div class="col-12">
                <div class="alert alert-warning border-0" style="background: linear-gradient(135deg, #fef3c7, #fde68a); border-left: 4px solid #f59e0b;">
                    <div class="d-flex align-items-center">
                        <div class="me-3">
                            <i class="fas fa-star fa-2x text-warning"></i>
                        </div>
                        <div>
                            <h6 class="mb-1 text-warning">Veicolo Evidenziato</h6>
                            <p class="mb-0">
                                Il veicolo appena aggiunto è evidenziato nella tabella con un'animazione speciale. 
                                Puoi caricare la conferma di radiazione per procedere al certificato di demolizione.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="card stats-card h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="stats-icon warning">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div>
                                <h3 class="mb-1 fw-bold text-warning"><?= $stats['in_attesa'] ?></h3>
                                <p class="mb-0 text-muted">In Attesa di Radiazione</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="card stats-card h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="stats-icon success">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div>
                                <h3 class="mb-1 fw-bold text-success"><?= $stats['completate'] ?></h3>
                                <p class="mb-0 text-muted">Radiazioni Completate</p>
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
                                <h3 class="mb-1 fw-bold text-info"><?= $stats['totale_radiazioni'] ?></h3>
                                <p class="mb-0 text-muted">Totale Radiazioni</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Search Bar -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body p-4">
                        <div class="row align-items-end">
                            <div class="col-lg-10 col-md-9 mb-3">
                                <label for="searchRadiazioni" class="form-label fw-semibold mb-2">
                                    <i class="fas fa-search me-2"></i>Ricerca Veicoli
                                </label>
                                <div class="search-container">
                                    <div class="input-group input-group-lg shadow-sm">
                                        <span class="input-group-text border-0">
                                            <i class="fas fa-search"></i>
                                        </span>
                                        <input type="text" class="form-control border-0 ps-0" id="searchRadiazioni" 
                                               placeholder="Cerca per targa, telaio, marca, modello o proprietario..."
                                               value="<?= htmlspecialchars($search) ?>">
                                        <button type="button" class="btn btn-outline-secondary border-0" id="clearSearch">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-2 col-md-3 mb-3">
                                <div class="d-flex justify-content-md-end">
                                    <button type="button" class="btn btn-outline-primary" id="clearSearchBtn">
                                        <i class="fas fa-times me-1"></i>Reset
                                    </button>
                                </div>
                            </div>
        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabella Radiazioni -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-0">
                                <i class="fas fa-list me-2"></i>Veicoli in Attesa di Radiazione
                            </h5>
                            <small class="text-muted">Carica la conferma di radiazione per ogni veicolo</small>
                        </div>
                        <div class="text-muted small" id="tableInfo">
                            Caricamento...
                        </div>
            </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover" id="radiazioniTable">
                                <thead class="table-dark">
                                    <tr>
                                        <th>
                                            <i class="fas fa-car me-1"></i>Veicolo
                                            <small class="d-block fw-normal">Targa e dettagli</small>
                                        </th>
                                        <th>
                                            <i class="fas fa-calendar me-1"></i>Data Registrazione
                                            <small class="d-block fw-normal">Quando registrato</small>
                                        </th>
                                        <th>
                                            <i class="fas fa-clock me-1"></i>Scadenza
                                            <small class="d-block fw-normal">Giorni rimanenti</small>
                                        </th>
                                        <th>
                                            <i class="fas fa-upload me-1"></i>Azioni
                                            <small class="d-block fw-normal">Carica conferma</small>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($radiazioni && count($radiazioni) > 0): ?>
                                        <?php foreach ($radiazioni as $radiazione): ?>
                <?php
                                            $giorni_scadenza = giorni_alla_scadenza($radiazione['data_creazione']);
                                            $scadenza_class = $giorni_scadenza <= 0 ? 'danger' : ($giorni_scadenza <= 7 ? 'warning' : 'success');
                                            ?>
                                            <tr class="<?= ($veicolo_id && $veicolo_id == $radiazione['veicolo_id']) ? 'highlighted-row' : '' ?>">
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <div class="me-3">
                                                            <strong class="badge bg-primary fs-6"><?= htmlspecialchars($radiazione['targa']) ?></strong>
                                                        </div>
                                                        <div>
                                                            <div class="fw-semibold"><?= htmlspecialchars($radiazione['marca'] . ' ' . $radiazione['modello']) ?></div>
                                                            <small class="text-muted"><?= htmlspecialchars($radiazione['proprietario']) ?></small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="fw-semibold"><?= date('d/m/Y', strtotime($radiazione['data_creazione'])) ?></div>
                                                    <small class="text-muted"><?= date('H:i', strtotime($radiazione['data_creazione'])) ?></small>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?= $scadenza_class ?>">
                                                        <?php if ($giorni_scadenza <= 0): ?>
                                                            <i class="fas fa-exclamation-triangle me-1"></i>Scaduto
                                                        <?php elseif ($giorni_scadenza <= 7): ?>
                                                            <i class="fas fa-clock me-1"></i><?= $giorni_scadenza ?> giorni
                                                        <?php else: ?>
                                                            <i class="fas fa-check me-1"></i><?= $giorni_scadenza ?> giorni
                                                        <?php endif; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <button type="button" class="btn btn-primary btn-sm" 
                                                            onclick="showUploadModal(<?= $radiazione['id'] ?>, '<?= htmlspecialchars($radiazione['targa']) ?>')">
                                                        <i class="fas fa-upload me-1"></i>Carica Conferma
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center text-muted py-4">
                                                <i class="fas fa-inbox fa-2x mb-2"></i><br>
                                                Nessun veicolo in attesa di radiazione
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

        <!-- Veicoli Recentemente Radiati -->
        <?php if ($veicoliRadiati && count($veicoliRadiati) > 0): ?>
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-check-circle me-2"></i>Veicoli Recentemente Radiati
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead class="table-light">
                                    <tr>
                                        <th>Targa</th>
                                        <th>Veicolo</th>
                                        <th>Data Radiazione</th>
                                        <th>Stato</th>
                                    </tr>
                                </thead>
                    <tbody>
                                    <?php foreach ($veicoliRadiati as $radiato): ?>
                                        <tr>
                                            <td>
                                                <span class="badge bg-success"><?= htmlspecialchars($radiato['targa']) ?></span>
                                            </td>
                                            <td><?= htmlspecialchars($radiato['marca'] . ' ' . $radiato['modello']) ?></td>
                                            <td><?= date('d/m/Y H:i', strtotime($radiato['data_conferma'])) ?></td>
                                            <td>
                                                <span class="badge bg-success">
                                                    <i class="fas fa-check me-1"></i>Radiato
                                                </span>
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
        <?php endif; ?>
    </div>

    <!-- Modal Upload Conferma -->
    <div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="uploadModalLabel">
                        <i class="fas fa-upload me-2"></i>Carica Conferma Radiazione
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <i class="fas fa-file-upload fa-3x text-primary mb-3"></i>
                        <h5>Conferma Radiazione per <span id="modalTarga" class="fw-bold"></span></h5>
                        <p class="text-muted">Carica il documento di conferma radiazione dal portale trasporti</p>
                    </div>
                    
                    <form id="uploadForm" enctype="multipart/form-data">
                        <input type="hidden" id="radiazioneId" name="radiazione_id">
                        <input type="hidden" name="ajax" value="upload_conferma">
                        
                        <div class="mb-3">
                            <label for="fileConferma" class="form-label fw-semibold">
                                <i class="fas fa-file me-2"></i>Seleziona File
                            </label>
                            <input type="file" class="form-control" id="fileConferma" name="file_conferma" 
                                   accept=".pdf,.jpg,.jpeg,.png" required>
                            <div class="form-text">
                                Formati supportati: PDF, JPG, JPEG, PNG (max 5MB)
    </div>
</div>
                        
                        <div id="uploadFeedback" class="alert" style="display: none;"></div>
    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i>Annulla
                    </button>
                    <button type="button" class="btn btn-primary" onclick="uploadConferma()">
                        <i class="fas fa-upload me-2"></i>Carica Conferma
                    </button>
                </div>
    </div>
  </div>
</div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
<script>
        // Funzione per chiudere il messaggio amichevole
        function closeFriendlyMessage() {
            const message = document.getElementById('friendlyMessage');
            if (message) {
                message.classList.add('closing');
                setTimeout(function() {
                    message.remove();
                }, 500);
            }
        }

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

        // Ricerca
        $('#searchRadiazioni').on('keyup input', function() {
            const searchValue = $(this).val().toLowerCase();
            const rows = $('#radiazioniTable tbody tr');
            let visibleCount = 0;
            
            if (!searchValue) {
                rows.show();
                visibleCount = rows.length;
            } else {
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
            
            $('#tableInfo').text('Visualizzati ' + visibleCount + ' veicoli');
        });

        // Clear search
        $('#clearSearch, #clearSearchBtn').on('click', function() {
            $('#searchRadiazioni').val('');
            $('#radiazioniTable tbody tr').show();
            $('#tableInfo').text('Visualizzati ' + $('#radiazioniTable tbody tr').length + ' veicoli');
        });

        // Modal upload
        function showUploadModal(radiazioneId, targa) {
            $('#radiazioneId').val(radiazioneId);
            $('#modalTarga').text(targa);
            $('#uploadFeedback').hide();
            $('#fileConferma').val('');
            
            const modal = new bootstrap.Modal(document.getElementById('uploadModal'));
            modal.show();
        }

        // Upload conferma
        function uploadConferma() {
            const formData = new FormData(document.getElementById('uploadForm'));
            const $feedback = $('#uploadFeedback');
            const $btn = $('.modal-footer .btn-primary');
            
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
                            
                            setTimeout(function() {
                                if (jsonResponse.redirect_url) {
                                    window.location.href = jsonResponse.redirect_url;
                                } else {
                                    window.location.reload();
                                }
                            }, 2000);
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
                    $btn.prop('disabled', false).html('<i class="fas fa-upload me-2"></i>Carica Conferma');
                }
            });
        }

        // Initialize table counter
        setTimeout(function() {
            const totalRows = $('#radiazioniTable tbody tr').length;
            $('#tableInfo').text('Visualizzati ' + totalRows + ' veicoli');
        }, 100);
</script>
</body>
</html> 