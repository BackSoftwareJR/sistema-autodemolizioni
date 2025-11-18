<?php
/**
 * Sezione Bonifica CER - Workflow Guidato con Codici CER Dinamici
 * Design moderno e responsive con header coerente
 */

require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application
init_app();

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

// Check if database has CER tables
$hasCERTables = false;
try {
    $cerCheck = db_query("SHOW TABLES LIKE 'codici_cer'");
    $hasCERTables = ($cerCheck && mysqli_num_rows($cerCheck) > 0);
} catch (Exception $e) {
    // CER tables not yet created
}
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bonifica CER - <?= APP_NAME ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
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

        /* Tasto Torna alla Dashboard */
        .back-to-dashboard {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 1rem 2rem;
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
        }

        .back-button {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1.5rem;
            background: var(--gray-100);
            color: var(--gray-700);
            text-decoration: none;
            border-radius: 12px;
            border: 1px solid var(--gray-200);
            font-weight: 500;
            transition: all 0.3s ease;
            box-shadow: var(--shadow);
        }

        .back-button:hover {
            background: var(--primary-color);
            color: var(--white);
            border-color: var(--primary-color);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3);
            text-decoration: none;
        }

        .back-button i {
            font-size: 1rem;
            transition: transform 0.3s ease;
        }

        .back-button:hover i {
            transform: translateX(-3px);
        }

        .back-button span {
            font-size: 1rem;
            font-weight: 600;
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

        .dashboard-subtitle {
            color: var(--gray-600);
            font-size: 1.125rem;
        }

        /* Progress Bar */
        .progress-container {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            margin-bottom: 2rem;
        }

        .progress-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }

        .progress-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--gray-800);
        }

        .progress-counter {
            background: var(--primary-color);
            color: var(--white);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
        }

        .progress-bar {
            width: 100%;
            height: 8px;
            background: var(--gray-200);
            border-radius: 4px;
            overflow: hidden;
            margin-bottom: 0.5rem;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
            border-radius: 4px;
            transition: width 0.3s ease;
            width: 0%;
        }

        .progress-text {
            color: var(--gray-600);
            font-size: 0.9rem;
        }

        /* Search Section */
        .search-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            margin-bottom: 2rem;
        }

        .search-header {
            text-align: center;
            margin-bottom: 2rem;
        }

        .search-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }

        .search-subtitle {
            color: var(--gray-600);
        }

        .search-container {
            max-width: 500px;
            margin: 0 auto 2rem;
            position: relative;
        }

        .search-box {
            position: relative;
        }

        .search-input {
            width: 100%;
            height: 48px;
            padding: 0 50px 0 16px;
            border: 1px solid var(--gray-300);
            border-radius: 12px;
            font-size: 0.95rem;
            background: var(--white);
            transition: all 0.3s ease;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }

        .search-input:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }

        .search-icon {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-500);
            font-size: 1rem;
        }

        .search-spinner {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            display: none;
        }

        .search-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: var(--white);
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
            max-height: 300px;
            overflow-y: auto;
            z-index: 1000;
            margin-top: 8px;
            display: none;
            border: 1px solid var(--gray-200);
        }

        .vehicle-result {
            padding: 12px 16px;
            border-bottom: 1px solid var(--gray-100);
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .vehicle-result:hover {
            background: var(--gray-50);
        }

        .vehicle-result:last-child {
            border-bottom: none;
        }

        .vehicle-info {
            flex: 1;
        }

        .vehicle-title {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
            font-size: 0.95rem;
        }

        .vehicle-details {
            font-size: 0.85rem;
            color: var(--gray-600);
        }

        .select-btn {
            background: var(--primary-color);
            color: var(--white);
            border: none;
            border-radius: 8px;
            padding: 6px 12px;
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.2s ease;
            cursor: pointer;
        }

        .select-btn:hover {
            background: var(--primary-dark);
            transform: scale(1.05);
        }

        /* Vehicles Grid */
        .vehicles-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
        }

        .vehicles-header {
            margin-bottom: 1.5rem;
        }

        .vehicles-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }

        .vehicles-subtitle {
            color: var(--gray-600);
        }

        .vehicles-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 1rem;
        }

        .vehicle-card {
            background: var(--white);
            border: 1px solid var(--gray-200);
            border-radius: 12px;
            padding: 1.25rem;
            transition: all 0.3s ease;
            cursor: pointer;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .vehicle-card:hover {
            border-color: var(--primary-color);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(99, 102, 241, 0.15);
        }

        .vehicle-card-title {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
            font-size: 1rem;
        }

        .vehicle-card-details {
            font-size: 0.9rem;
            color: var(--gray-600);
            margin-bottom: 1rem;
        }

        .status-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 8px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-verificato {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success-color);
        }

        .status-registrato {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning-color);
        }

        .status-bonificato {
            background: rgba(99, 102, 241, 0.1);
            color: var(--primary-color);
        }

        .status-radiato {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger-color);
        }

        .status-attesa {
            background: rgba(107, 114, 128, 0.1);
            color: var(--gray-600);
        }

        /* Vehicle Info Header */
        .vehicle-info-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            color: var(--white);
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .vehicle-info-main h3 {
            margin: 0 0 1rem 0;
            font-size: 1.5rem;
            font-weight: 700;
        }

        .vehicle-details-list {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .vehicle-detail {
            background: rgba(255, 255, 255, 0.2);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 500;
        }

        /* CER Section */
        .cer-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            margin-bottom: 2rem;
        }

        .cer-header {
            margin-bottom: 2rem;
        }

        .cer-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }

        .cer-subtitle {
            color: var(--gray-600);
        }

        /* Filters */
        .filters-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .filter-label {
            font-size: 0.9rem;
            font-weight: 500;
            color: var(--gray-700);
        }

        .filter-select,
        .filter-input {
            padding: 0.75rem 1rem;
            border: 1px solid var(--gray-300);
            border-radius: 8px;
            font-size: 0.9rem;
            background: var(--white);
            transition: border-color 0.2s;
        }

        .filter-select:focus,
        .filter-input:focus {
            outline: none;
            border-color: var(--primary-color);
        }

        .filter-checkbox {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
        }

        .filter-checkbox input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: var(--primary-color);
        }

        /* Summary */
        .summary-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            margin-bottom: 2rem;
        }

        .summary-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
        }

        .summary-item {
            text-align: center;
            padding: 1.5rem;
            background: var(--gray-50);
            border-radius: 12px;
        }

        .summary-label {
            font-size: 0.9rem;
            color: var(--gray-600);
            margin-bottom: 0.5rem;
        }

        .summary-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-color);
        }

        /* Navigation */
        .navigation {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
        }

        .nav-btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .nav-btn-back {
            background: var(--gray-100);
            color: var(--gray-700);
        }

        .nav-btn-back:hover {
            background: var(--gray-200);
        }

        .nav-btn-next {
            background: var(--primary-color);
            color: var(--white);
        }

        .nav-btn-next:hover {
            background: var(--primary-dark);
        }

        .nav-btn-next:disabled {
            background: var(--gray-300);
            color: var(--gray-500);
            cursor: not-allowed;
        }

        .nav-btn-new {
            background: var(--success-color);
            color: var(--white);
        }

        .nav-btn-new:hover {
            background: #059669;
        }

        /* Loading */
        .loading-container {
            text-align: center;
            padding: 3rem;
            color: var(--gray-600);
        }

        .loading-spinner {
            width: 40px;
            height: 40px;
            border: 4px solid var(--gray-200);
            border-top: 4px solid var(--primary-color);
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .dashboard-title {
                font-size: 1.5rem;
            }
            
            .vehicle-info-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }
            
            .vehicle-details-list {
                gap: 0.5rem;
            }
            
            .vehicles-grid {
                grid-template-columns: 1fr;
            }
            
            .filters-container {
                grid-template-columns: 1fr;
            }
            
            .summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .navigation {
                flex-direction: column;
            }
            
            .nav-btn {
                width: 100%;
                justify-content: center;
            }
        }

        @media (max-width: 480px) {
            .summary-grid {
                grid-template-columns: 1fr;
            }
            
            .vehicle-details-list {
                flex-direction: column;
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
                    <i class="fas fa-recycle"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">Bonifica CER</div>
            </div>
            
            <div class="header-right">
                <!-- Menu a tendina utente -->
                <div class="user-dropdown" id="userDropdown">
                    <div class="user-trigger" onclick="toggleUserDropdown()">
                        <div class="user-avatar">
                            <?= strtoupper(substr($_SESSION['nome'] ?? 'O', 0, 1)) ?>
                        </div>
                        <div class="user-info">
                            <div class="user-name"><?= $_SESSION['nome'] ?? 'Operatore' ?></div>
                            <div class="user-role"><?= ucfirst($_SESSION['ruolo'] ?? 'operatore') ?></div>
                        </div>
                        <i class="fas fa-chevron-down dropdown-arrow"></i>
                    </div>
                    
                    <div class="dropdown-menu">
                        <a href="dashboard_operatore.php" class="dropdown-item">
                            <i class="fas fa-tachometer-alt"></i>
                            <span>Dashboard Operatore</span>
                        </a>
                        <a href="dashboard.php" class="dropdown-item">
                            <i class="fas fa-home"></i>
                            <span>Dashboard Principale</span>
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

    <!-- Tasto Torna alla Dashboard -->
    <div class="back-to-dashboard">
        <a href="dashboard_operatore.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            <span>Torna alla Dashboard</span>
        </a>
    </div>

    
        <?php if (!$hasCERTables): ?>
        <!-- Setup Required -->
        <div class="search-section">
            <div class="search-header">
                <h2 class="search-title">
                    <i class="fas fa-exclamation-triangle"></i>
                    Setup Database Richiesto
                </h2>
                <p class="search-subtitle">Per utilizzare il sistema Bonifica CER è necessario eseguire prima le query SQL per creare le tabelle.</p>
            </div>
            <div style="text-align: center;">
                <p>Esegui il contenuto del file <code>sql_codici_cer_completo.sql</code> in phpMyAdmin.</p>
                <a href="bonifica.php" class="nav-btn nav-btn-back">
                    <i class="fas fa-arrow-left"></i>
                    Torna alla Bonifica Standard
                </a>
            </div>
        </div>
        <?php else: ?>

      
        <?php if ($currentStep === 'search' || !$vehicleId): ?>
        <!-- STEP 1: Vehicle Search -->
        <div class="search-section">
            <div class="search-header">
                <h2 class="search-title">
                    <i class="fas fa-search"></i>
                    Ricerca Veicolo
                </h2>
                <p class="search-subtitle">Cerca e seleziona il veicolo da sottoporre a bonifica con codici CER</p>
            </div>

            <div class="search-container">
                <div class="search-box">
                    <input type="text" 
                           id="vehicle-search" 
                           class="search-input" 
                           placeholder="Digita targa, telaio, marca o proprietario..."
                           autocomplete="off">
                    <i class="fas fa-search search-icon"></i>
                    <div class="search-spinner" id="search-spinner">
                        <div class="loading-spinner"></div>
                    </div>
                </div>
                <div class="search-results" id="search-results"></div>
            </div>
        </div>

        <!-- Vehicles Grid -->
        <div class="vehicles-section">
            <div class="vehicles-header">
                <h3 class="vehicles-title">
                    <i class="fas fa-list"></i>
                    Tutti i Veicoli Disponibili
                </h3>
                <p class="vehicles-subtitle">Lista di tutti i veicoli presenti nel sistema, disponibili per la bonifica con codici CER</p>
            </div>
            <div id="recent-vehicles" class="vehicles-grid">
                <!-- Loaded via AJAX -->
            </div>
        </div>

        <?php elseif ($currentStep === 'cer' && $vehicle): ?>
        <!-- STEP 2: CER Materials Selection -->
        
        <!-- Vehicle Info Header -->
        <div class="vehicle-info-header">
            <div class="vehicle-info-main">
                <h3>
                    <i class="fas fa-car"></i>
                    <?= htmlspecialchars($vehicle['marca'] . ' ' . $vehicle['modello']) ?>
                </h3>
                <div class="vehicle-details-list">
                    <span class="vehicle-detail"><?= htmlspecialchars($vehicle['targa']) ?></span>
                    <span class="vehicle-detail"><?= htmlspecialchars($vehicle['telaio']) ?></span>
                    <span class="vehicle-detail"><?= htmlspecialchars($vehicle['proprietario']) ?></span>
                </div>
            </div>
            <div class="status-badge status-<?= $vehicle['stato'] ?>">
                <?= ucfirst($vehicle['stato']) ?>
            </div>
        </div>

        <!-- CER Section -->
        <div class="cer-section">
            <div class="cer-header">
                <h3 class="cer-title">
                    <i class="fas fa-recycle"></i>
                    Selezione Materiali con Codici CER
                </h3>
                <p class="cer-subtitle">Inserisci le quantità dei materiali bonificati per questo veicolo</p>
            </div>

            <!-- Filters -->
            <div class="filters-container">
                <div class="filter-group">
                    <label class="filter-label">Categoria</label>
                    <select id="cer-category-filter" class="filter-select">
                        <option value="">Tutte le categorie</option>
                        <option value="pericoloso">Pericoloso</option>
                        <option value="non_pericoloso">Non Pericoloso</option>
                    </select>
                </div>

                <div class="filter-group">
                    <label class="filter-label">Cerca</label>
                    <input type="text" 
                           id="cer-search" 
                           class="filter-input" 
                           placeholder="🔍 Cerca codice CER o descrizione...">
                </div>

                <div class="filter-group">
                    <label class="filter-checkbox">
                        <input type="checkbox" id="cer-show-completed" checked>
                        <span>Mostra completati</span>
                    </label>
                </div>
            </div>

            <!-- Loading Indicator -->
            <div id="cer-loading" class="loading-container" style="display: none;">
                <div class="loading-spinner"></div>
                <p>Caricamento codici CER...</p>
            </div>

            <!-- CER Boxes Container -->
            <div class="cer-boxes-container" id="cer-boxes-container">
                <!-- Populated via JavaScript -->
            </div>

            <!-- No Results Message -->
            <div id="cer-no-results" class="loading-container" style="display: none;">
                <i class="fas fa-search" style="font-size: 3rem; color: var(--gray-400); margin-bottom: 1rem;"></i>
                <h4>Nessun codice CER trovato</h4>
                <p>Prova a modificare i filtri di ricerca</p>
            </div>
        </div>

        <!-- Summary Section -->
        <div class="summary-section">
            <h3 class="summary-title">
                <i class="fas fa-chart-bar"></i>
                Riepilogo Bonifica
            </h3>
            <div class="summary-grid">
                <div class="summary-item">
                    <div class="summary-label">Codici Completati</div>
                    <div class="summary-value" id="summary-completed">0</div>
                </div>
                <div class="summary-item">
                    <div class="summary-label">Quantità Totale</div>
                    <div class="summary-value" id="summary-total-quantity">0.00</div>
                </div>
                <div class="summary-item">
                    <div class="summary-label">Peso Totale</div>
                    <div class="summary-value" id="summary-total-weight">0.00 kg</div>
                </div>
                <div class="summary-item">
                    <div class="summary-label">Rifiuti Pericolosi</div>
                    <div class="summary-value" id="summary-pericolosi">0</div>
                </div>
            </div>
        </div>

        <!-- Navigation -->
        <div class="navigation">
            <button type="button" 
                    class="nav-btn nav-btn-back"
                    onclick="window.location.href='?step=search'">
                <i class="fas fa-arrow-left"></i>
                Indietro
            </button>
            
            <button type="button" 
                    class="nav-btn nav-btn-next"
                    id="cer-next-btn"
                    disabled
                    onclick="cerManager.completeBonifica()">
                <i class="fas fa-check"></i>
                Completa Bonifica
            </button>
            
            <button type="button" 
                    class="nav-btn nav-btn-new"
                    id="cer-new-btn"
                    style="display: none;"
                    onclick="window.location.href='?step=search'">
                <i class="fas fa-plus"></i>
                Nuova Bonifica
            </button>
        </div>

        <!-- Hidden Vehicle ID -->
        <input type="hidden" id="current-vehicle-id" value="<?= $vehicleId ?>">

        <?php endif; ?>
        <?php endif; ?>
    </div>

    <script>
        // Funzione per toggle del menu a tendina utente
        function toggleUserDropdown() {
            const dropdown = document.getElementById('userDropdown');
            dropdown.classList.toggle('active');
        }

        // Chiudi il dropdown quando si clicca fuori
        document.addEventListener('click', function(event) {
            const dropdown = document.getElementById('userDropdown');
            if (dropdown && !dropdown.contains(event.target)) {
                dropdown.classList.remove('active');
            }
        });

        // Initialize vehicle search for the search step
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('vehicle-search');
            const searchResults = document.getElementById('search-results');
            const searchSpinner = document.getElementById('search-spinner');
            
            if (searchInput) {
                let searchTimeout;
                
                // Load recent vehicles
                loadRecentVehicles();
                
                searchInput.addEventListener('input', function() {
                    const query = this.value.trim();
                    
                    clearTimeout(searchTimeout);
                    
                    if (query.length < 2) {
                        hideSearchResults();
                        return;
                    }
                    
                    searchTimeout = setTimeout(() => {
                        searchVehicles(query);
                    }, 300);
                });
                
                // Hide results when clicking outside
                document.addEventListener('click', function(e) {
                    if (!e.target.closest('.search-container')) {
                        hideSearchResults();
                    }
                });
            }
            
            function searchVehicles(query) {
                showSearchSpinner(true);
                
                fetch('bonifica_cer_ajax.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        ajax: '1',
                        action: 'search_vehicles',
                        search: query
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.vehicles) {
                        displaySearchResults(data.vehicles);
                    } else {
                        displaySearchResults([]);
                    }
                })
                .catch(error => {
                    console.error('Search error:', error);
                    displaySearchResults([]);
                })
                .finally(() => {
                    showSearchSpinner(false);
                });
            }
            
            function displaySearchResults(vehicles) {
                if (vehicles.length === 0) {
                    searchResults.innerHTML = '<div class="vehicle-result"><div class="vehicle-info">Nessun veicolo trovato</div></div>';
                } else {
                    searchResults.innerHTML = vehicles.map(vehicle => `
                        <div class="vehicle-result" onclick="selectVehicle(${vehicle.id})">
                            <div class="vehicle-info">
                                <div class="vehicle-title">${vehicle.marca} ${vehicle.modello}</div>
                                <div class="vehicle-details">
                                    <i class="fas fa-car"></i> ${vehicle.targa} • ${vehicle.telaio} • ${vehicle.proprietario}
                                </div>
                            </div>
                            <button class="select-btn" type="button">
                                <i class="fas fa-arrow-right"></i> Seleziona
                            </button>
                        </div>
                    `).join('');
                }
                
                searchResults.style.display = 'block';
            }
            
            function hideSearchResults() {
                searchResults.style.display = 'none';
            }
            
            function showSearchSpinner(show) {
                searchSpinner.style.display = show ? 'block' : 'none';
            }
            
            function loadRecentVehicles() {
                fetch('bonifica_cer_ajax.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        ajax: '1',
                        action: 'get_all_vehicles'
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.vehicles) {
                        displayRecentVehicles(data.vehicles.slice(0, 6)); // Show only first 6
                    }
                })
                .catch(error => {
                    console.error('Recent vehicles error:', error);
                });
            }
            
            function displayRecentVehicles(vehicles) {
                const container = document.getElementById('recent-vehicles');
                if (!container) return;
                
                container.innerHTML = vehicles.map(vehicle => `
                    <div class="vehicle-card" onclick="selectVehicle(${vehicle.id})">
                        <div class="vehicle-card-title">
                            <i class="fas fa-car"></i> ${vehicle.marca} ${vehicle.modello}
                        </div>
                        <div class="vehicle-card-details">
                            <i class="fas fa-id-card"></i> ${vehicle.targa} • ${vehicle.proprietario}
                        </div>
                        <div class="status-badge status-${vehicle.stato}">
                            <i class="fas fa-${vehicle.stato === 'bonificato' ? 'check' : vehicle.stato === 'radiato' ? 'check-circle' : vehicle.stato === 'attesa' ? 'clock' : 'info-circle'}"></i>
                            ${vehicle.stato.toUpperCase()}
                        </div>
                    </div>
                `).join('');
            }
            
            // Global function for vehicle selection
            window.selectVehicle = function(vehicleId) {
                window.location.href = `?step=cer&vehicle_id=${vehicleId}`;
            };
            
            // Initialize BonificaCERManager if we're on CER step
            <?php if ($currentStep === 'cer' && $vehicleId): ?>
            // Initialize CER Manager for step 2
            window.cerManager = new BonificaCERManager();
            <?php endif; ?>
        });
    </script>

    <!-- Include CSS and JavaScript -->
    <link rel="stylesheet" href="../assets/css/bonifica-cer.css">
    <script src="../assets/js/bonifica-cer.js"></script>
</body>
</html> 