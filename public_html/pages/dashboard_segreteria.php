<?php
/**
 * Dashboard Segreteria - Auto Demolition Management System
 * 
 * Dashboard dedicata per il ruolo segreteria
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

// Ottieni statistiche per la dashboard
$stats = [
    'veicoli_totali' => db_get_value("SELECT COUNT(*) FROM veicoli"),
    'veicoli_bonificati' => db_get_value("SELECT COUNT(*) FROM veicoli WHERE stato = 'bonificato'"),
    'veicoli_smontati' => db_get_value("SELECT COUNT(*) FROM veicoli WHERE stato = 'smontato'"),
                'movimenti_oggi' => db_get_value("SELECT COUNT(*) FROM movimenti_rifiuti WHERE DATE(data_movimento) = CURDATE() AND (peso_da_verificare = 0 OR peso_da_verificare IS NULL)"),
    'serbatoi_totali' => db_get_value("SELECT COUNT(*) FROM serbatoi"),
    'documenti_totali' => db_get_value("SELECT COUNT(*) FROM documenti")
];

// Ottieni movimenti in attesa di peso effettivo
$movimentiInAttesa = db_get_rows("
    SELECT COUNT(*) as totale,
           SUM(CASE WHEN DATEDIFF(CURDATE(), data_movimento) > 90 THEN 1 ELSE 0 END) as urgenti,
           SUM(CASE WHEN DATEDIFF(CURDATE(), data_movimento) > 60 THEN 1 ELSE 0 END) as scaduti
    FROM movimenti_serbatoi 
    WHERE peso_da_verificare_destino = 1 
    AND stato_pesatura IN ('presunto', 'in_attesa')
");

$stats['pesature_in_attesa'] = $movimentiInAttesa[0]['totale'] ?? 0;
$stats['pesature_urgenti'] = $movimentiInAttesa[0]['urgenti'] ?? 0;
$stats['pesature_scadute'] = $movimentiInAttesa[0]['scaduti'] ?? 0;

// Ottieni ultimi movimenti di carico/scarico
$ultimi_movimenti = db_get_rows("
    SELECT mr.*, cc.codice_cer, cc.descrizione 
    FROM movimenti_rifiuti mr
    JOIN codici_cer cc ON mr.codice_cer_id = cc.id 
    WHERE (mr.peso_da_verificare = 0 OR mr.peso_da_verificare IS NULL)
    ORDER BY mr.data_movimento DESC, mr.id DESC 
    LIMIT 5
");

// Ottieni stato serbatoi
$serbatoi = db_get_rows("
    SELECT *, 
           ROUND((livello_attuale / capacita_totale) * 100, 0) as percentuale_riempimento
    FROM serbatoi 
    ORDER BY percentuale_riempimento DESC
    LIMIT 5
");

        // Ottieni documenti recenti
        $documenti_recenti = db_get_rows("
            SELECT d.*, v.targa 
            FROM documenti d
            LEFT JOIN veicoli v ON d.veicolo_id = v.id
            ORDER BY d.data_creazione DESC 
            LIMIT 5
        ");

        // Include presenze functions
        require_once '../includes/presenze_functions.php';
        
        // Attendance status will be loaded via AJAX for persistent state
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Segreteria - <?= APP_NAME ?></title>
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

        /* Back Button */
        .back-button {
            background: var(--gray-100);
            color: var(--gray-700);
            padding: 0.75rem 1.5rem;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.2s;
            border: 1px solid var(--gray-200);
        }

        .back-button:hover {
            background: var(--gray-200);
            transform: translateY(-1px);
            color: var(--gray-800);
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
            color: var(--gray-800);
        }

        .user-role {
            font-size: 0.875rem;
            color: var(--gray-600);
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

        /* Public Request Section */
        .public-request-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            margin-bottom: 2rem;
            border: 2px solid var(--success-color);
        }

        .public-request-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 2rem;
        }

        .public-request-info {
            flex: 1;
        }

        .public-request-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--success-color);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .public-request-description {
            color: var(--gray-600);
            font-size: 1rem;
        }

        .public-request-button {
            background: linear-gradient(135deg, var(--success-color), #059669);
            color: var(--white);
            padding: 1rem 2rem;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            transition: all 0.3s;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }

        .public-request-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
            color: var(--white);
        }

        .dashboard-grid {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 2rem;
        }

        /* Left Column - Guided Workflow */
        .workflow-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }

        .section-description {
            color: var(--gray-600);
            margin-bottom: 2rem;
        }

        .workflow-items {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .workflow-item {
            display: flex;
            align-items: center;
            padding: 1.5rem;
            border-radius: 12px;
            border: 2px solid var(--gray-200);
            transition: all 0.3s;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
        }

        .workflow-item:hover {
            border-color: var(--primary-color);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.15);
            transform: translateY(-2px);
        }

        .workflow-item.active {
            background: var(--primary-color);
            border-color: var(--primary-color);
            color: var(--white);
        }

        .workflow-item.active .workflow-icon {
            background: rgba(255, 255, 255, 0.2);
            color: var(--white);
        }

        .workflow-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: var(--gray-100);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            color: var(--primary-color);
            margin-right: 1rem;
            transition: all 0.3s;
        }

        .workflow-content {
            flex: 1;
        }

        .workflow-title {
            font-weight: 600;
            font-size: 1.125rem;
            margin-bottom: 0.25rem;
        }

        .workflow-description {
            font-size: 0.875rem;
            opacity: 0.8;
        }

        .workflow-arrow {
            color: var(--gray-400);
            font-size: 1.25rem;
        }

        .workflow-item.active .workflow-arrow {
            color: var(--white);
        }

        /* Right Column - Widgets */
        .widgets-column {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .widget {
            background: var(--white);
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: var(--shadow-lg);
        }

        .widget-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }

        .widget-title {
            font-weight: 600;
            font-size: 1.125rem;
            color: var(--gray-800);
        }

        .widget-badge {
            background: var(--danger-color);
            color: var(--white);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .widget-badge.info {
            background: var(--info-color);
        }
        
        .widget-badge.warning {
            background: var(--warning-color);
        }
        
        .widget-badge.danger {
            background: var(--danger-color);
        }
        
        /* Alert Styles */
        .alert {
            padding: 0.75rem 1rem;
            border-radius: 8px;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.875rem;
        }
        
        .alert-danger {
            background: #fef2f2;
            color: var(--danger-color);
            border: 1px solid #fecaca;
        }
        
        .alert-warning {
            background: #fffbeb;
            color: var(--warning-color);
            border: 1px solid #fed7aa;
        }

        .widget-content {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .widget-item {
            display: flex;
            align-items: center;
            padding: 0.75rem;
            border-radius: 8px;
            background: var(--gray-50);
            transition: background 0.2s;
        }

        .widget-item:hover {
            background: var(--gray-100);
        }

        .widget-item-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 0.75rem;
            font-size: 0.875rem;
        }

        .widget-item-icon.blue {
            background: var(--info-color);
            color: var(--white);
        }

        .widget-item-icon.purple {
            background: var(--secondary-color);
            color: var(--white);
        }

        .widget-item-content {
            flex: 1;
        }

        .widget-item-title {
            font-weight: 500;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }

        .widget-item-time {
            font-size: 0.75rem;
            color: var(--gray-600);
        }

        .widget-link {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 500;
            font-size: 0.875rem;
            margin-top: 0.5rem;
            display: inline-block;
        }

        .widget-link:hover {
            text-decoration: underline;
        }

        /* Tank Status */
        .tank-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.75rem;
            border-radius: 8px;
            background: var(--gray-50);
        }

        .tank-info {
            display: flex;
            align-items: center;
        }

        .tank-status {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 0.75rem;
        }

        .tank-status.green { background: var(--success-color); }
        .tank-status.yellow { background: var(--warning-color); }
        .tank-status.red { background: var(--danger-color); }

        .tank-name {
            font-weight: 500;
            color: var(--gray-800);
        }

        .tank-level {
            font-size: 0.875rem;
            color: var(--gray-600);
        }

        /* Document Alerts */
        .document-alert {
            display: flex;
            align-items: center;
            padding: 0.75rem;
            border-radius: 8px;
            background: var(--gray-50);
            margin-bottom: 0.5rem;
        }

        .document-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            background: var(--warning-color);
            color: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 0.75rem;
            font-size: 0.875rem;
        }

        .document-content {
            flex: 1;
        }

        .document-title {
            font-weight: 500;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }

        .document-status {
            font-size: 0.75rem;
            color: var(--gray-600);
        }

        /* Attendance Widget Styles */
        .attendance-widget {
            border: 2px solid var(--primary-color);
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        }

        .attendance-status {
            text-align: center;
            margin-bottom: 20px;
        }

        .current-time {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-color);
            font-family: "Courier New", monospace;
            margin-bottom: 10px;
        }

        .attendance-info {
            font-size: 0.9rem;
            color: var(--gray-700);
        }

        .clock-in-time {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            padding: 10px 14px;
            border-radius: 8px;
            margin-bottom: 8px;
            font-weight: 600;
            text-align: center;
            box-shadow: 0 3px 8px rgba(40, 167, 69, 0.3);
        }

        .clock-in-time i {
            margin-right: 6px;
        }

        .working-time {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 12px 16px;
            border-radius: 10px;
            font-weight: 600;
            margin-top: 12px;
            text-align: center;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
            border: 2px solid rgba(255, 255, 255, 0.2);
        }

        .working-time #elapsedTime {
            font-family: 'Courier New', monospace;
            font-weight: 700;
            font-size: 1.2rem;
            color: #fff;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
            display: block;
            margin-top: 4px;
        }

        .working-time-label {
            font-size: 0.9rem;
            opacity: 0.9;
            margin-bottom: 4px;
        }

        .not-clocked-in {
            background: #fff3cd;
            color: #856404;
            padding: 8px 12px;
            border-radius: 6px;
            font-weight: 600;
        }

        .today-totals {
            background: linear-gradient(135deg, #17a2b8, #20c997);
            color: white;
            padding: 10px 14px;
            border-radius: 8px;
            font-weight: 600;
            margin-top: 10px;
            font-size: 0.9rem;
            text-align: center;
            box-shadow: 0 3px 8px rgba(23, 162, 184, 0.3);
        }

        .today-totals i {
            margin-right: 6px;
        }

        .completion-message {
            background: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 6px;
            font-weight: 600;
            text-align: center;
            margin-bottom: 10px;
        }

        .completion-timer {
            background: #fff3cd;
            color: #856404;
            padding: 12px;
            border-radius: 6px;
            font-weight: 600;
            text-align: center;
            font-size: 0.9rem;
        }

        .completion-timer #countdown {
            font-weight: 700;
            color: #dc3545;
        }

        .attendance-actions {
            text-align: center;
            margin-bottom: 15px;
        }

        .btn-clock-in, .btn-clock-out {
            width: 100%;
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-clock-in {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
        }

        .btn-clock-in:hover {
            background: linear-gradient(135deg, #218838, #1ea085);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(40, 167, 69, 0.3);
        }

        .btn-clock-out {
            background: linear-gradient(135deg, #dc3545, #fd7e14);
            color: white;
        }

        .btn-clock-out:hover {
            background: linear-gradient(135deg, #c82333, #e8590c);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.3);
        }

        .widget-badge.clocked-in {
            background: #28a745;
            color: white;
        }

        .widget-badge.clocked-out {
            background: #6c757d;
            color: white;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .public-request-content {
                flex-direction: column;
                text-align: center;
            }
            
            .top-nav {
                padding: 0 1rem;
            }
            
            .nav-links {
                display: none;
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
            </div>
            
            <div class="header-right">
                <?php if ($_SESSION['ruolo'] === 'amministratore'): ?>
                <!-- Back Button per amministratori -->
                <a href="dashboard.php" class="back-button">
                    <i class="fas fa-arrow-left"></i>
                    Torna alla Dashboard
                </a>
                <?php endif; ?>
                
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
        <div class="dashboard-header">
            <h1 class="dashboard-title">
                Buongiorno, <span class="gradient-name"><?= $_SESSION['nome'] ?? 'Utente' ?></span>
                <i class="fas fa-sun"></i>
            </h1>
            <p class="dashboard-subtitle">Benvenuto nella tua area di lavoro. Gestisci registrazioni veicoli, documenti e flussi di lavoro amministrativi</p>
        </div>

        <!-- Public Request Section -->
        <div class="public-request-section">
            <div class="public-request-content">
                <div class="public-request-info">
                    <h2 class="public-request-title">
                        <i class="fas fa-car-side"></i>
                        Registra Veicolo in Entrata
                    </h2>
                    <p class="public-request-description">
                        Consenti ai clienti di registrare il loro veicolo per la demolizione. Accesso pubblico senza necessità di login con compilazione automatica dati dal Certificato di Rottamazione.
                    </p>
                </div>
                <a href="<?php echo BASE_URL; ?>/pages/registrazione_pubblica.php" class="public-request-button" target="_blank">
                    <i class="fas fa-plus-circle"></i>
                    Registra Veicolo
                </a>
            </div>
        </div>

        <div class="dashboard-grid">
            <!-- Left Column - Guided Workflow -->
            <div class="workflow-section">
                <h2 class="section-title">Flusso di Lavoro Guidato</h2>
                <p class="section-description">Segui il processo step-by-step per la gestione veicoli e documenti</p>
                
                <div class="workflow-items">
                    <a href="registrazione.php" class="workflow-item active">
                        <div class="workflow-icon">
                            <i class="fas fa-file-signature"></i>
                        </div>
                        <div class="workflow-content">
                            <div class="workflow-title">1. Richiedi Radiazione</div>
                            <div class="workflow-description">Registra il veicolo nel Portale Trasporti e richiedi la radiazione</div>
                        </div>
                        <div class="workflow-arrow">
                            <i class="fas fa-arrow-right"></i>
                        </div>
                    </a>

                    <a href="radiazione.php" class="workflow-item">
                        <div class="workflow-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="workflow-content">
                            <div class="workflow-title">2. Radiazione in Attesa</div>
                            <div class="workflow-description">Monitora lo stato e carica la conferma di radiazione (timer 30gg)</div>
                        </div>
                        <div class="workflow-arrow">
                            <i class="fas fa-arrow-right"></i>
                        </div>
                    </a>

                    <a href="certificato_rottamazione.php" class="workflow-item">
                        <div class="workflow-icon">
                            <i class="fas fa-certificate"></i>
                        </div>
                        <div class="workflow-content">
                            <div class="workflow-title">3. Certificato di Demolizione</div>
                            <div class="workflow-description">Emetti e gestisci certificati di demolizione veicoli</div>
                        </div>
                        <div class="workflow-arrow">
                            <i class="fas fa-arrow-right"></i>
                        </div>
                    </a>

                    <a href="targhe.php" class="workflow-item">
                        <div class="workflow-icon">
                            <i class="fas fa-id-card"></i>
                        </div>
                        <div class="workflow-content">
                            <div class="workflow-title">4. Gestione Targhe</div>
                            <div class="workflow-description">Gestisci la restituzione delle targhe al PRA</div>
                        </div>
                        <div class="workflow-arrow">
                            <i class="fas fa-arrow-right"></i>
                        </div>
                    </a>
                </div>
            </div>

            <!-- Right Column - Widgets -->
            <div class="widgets-column">
                <!-- Attendance Widget -->
                <div class="widget attendance-widget">
                    <div class="widget-header">
                        <h3 class="widget-title">🕐 Gestione Presenze</h3>
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <a href="calendario_presenze.php" class="btn btn-sm btn-outline-primary" style="text-decoration: none; font-size: 12px; padding: 4px 8px;">
                                <i class="fas fa-calendar-alt"></i> Calendario
                            </a>
                            <?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
                                <a href="admin_presenze_dashboard.php" class="btn btn-sm btn-outline-warning" style="text-decoration: none; font-size: 12px; padding: 4px 8px;">
                                    <i class="fas fa-cog"></i> Admin
                                </a>
                            <?php endif; ?>
                                            <span class="widget-badge" id="attendanceBadge">
                    Caricamento...
                </span>
                        </div>
                    </div>
                    <div class="widget-content">
                        <div class="attendance-status">
                            <div class="current-time" id="currentTime">
                                <?= date('H:i:s') ?>
                            </div>
                            <div class="attendance-info" id="attendanceInfo">
                                <div style="text-align: center; color: #666;">
                                    <i class="fas fa-spinner fa-spin"></i>
                                    Caricamento stato presenze...
                                </div>
                            </div>
                        </div>
                        
                        <div class="attendance-actions" id="attendanceActions">
                            <div style="text-align: center; color: #666;">
                                <i class="fas fa-spinner fa-spin"></i>
                                Caricamento...
                            </div>
                        </div>
                        
                        <div class="attendance-notes" style="margin-top: 15px;">
                            <input type="text" id="attendanceNote" placeholder="Aggiungi una nota (opzionale)" 
                                   class="form-control" style="font-size: 14px;">
                        </div>
                    </div>
                </div>

                <!-- Pesature a Destino Notifiche -->
                <?php if ($stats['pesature_in_attesa'] > 0): ?>
                <div class="widget">
                    <div class="widget-header">
                        <h3 class="widget-title">Pesature a Destino</h3>
                        <span class="widget-badge <?= $stats['pesature_urgenti'] > 0 ? 'danger' : ($stats['pesature_scadute'] > 0 ? 'warning' : 'info') ?>">
                            <?= $stats['pesature_in_attesa'] ?> in attesa
                        </span>
                    </div>
                    <div class="widget-content">
                        <?php if ($stats['pesature_urgenti'] > 0): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i>
                            <strong><?= $stats['pesature_urgenti'] ?> movimenti urgenti</strong> oltre 90 giorni
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($stats['pesature_scadute'] > 0): ?>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong><?= $stats['pesature_scadute'] ?> movimenti scaduti</strong> oltre 60 giorni
                        </div>
                        <?php endif; ?>
                        
                        <a href="pesature_destino.php" class="widget-link">Gestisci Pesature a Destino</a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Load & Unload Registers -->
                <div class="widget">
                    <div class="widget-header">
                        <h3 class="widget-title">Registri di Carico e Scarico</h3>
                        <span class="widget-badge"><?= count($ultimi_movimenti) ?> Nuovi</span>
                    </div>
                    <div class="widget-content">
                        <?php foreach ($ultimi_movimenti as $movimento): ?>
                        <div class="widget-item">
                            <div class="widget-item-icon <?= $movimento['tipo_movimento'] === 'carico' ? 'blue' : 'purple' ?>">
                                <i class="fas fa-<?= $movimento['tipo_movimento'] === 'carico' ? 'truck' : 'shopping-cart' ?>"></i>
                            </div>
                            <div class="widget-item-content">
                                <div class="widget-item-title">
                                    <?= ucfirst($movimento['tipo_movimento']) ?> #<?= $movimento['numero_registro'] ?>
                                </div>
                                <div class="widget-item-time">
                                    <?= $movimento['codice_cer'] ?> - <?= timeAgo($movimento['data_movimento']) ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <a href="dashboard_segretaria_cer.php" class="widget-link">Visualizza Tutti i Registri</a>
                    </div>
                </div>

                <!-- Tanks Status -->
                <div class="widget">
                    <div class="widget-header">
                        <h3 class="widget-title">Stato Serbatoi</h3>
                    </div>
                    <div class="widget-content">
                        <?php foreach ($serbatoi as $serbatoio): ?>
                        <div class="tank-item">
                            <div class="tank-info">
                                <div class="tank-status <?= $serbatoio['percentuale_riempimento'] > 70 ? 'green' : ($serbatoio['percentuale_riempimento'] > 30 ? 'yellow' : 'red') ?>"></div>
                                <div>
                                    <div class="tank-name"><?= htmlspecialchars($serbatoio['nome']) ?></div>
                                    <div class="tank-level"><?= $serbatoio['percentuale_riempimento'] ?>% Pieno</div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <a href="serbatoi.php" class="widget-link">Gestisci Serbatoi</a>
                        <a href="pesature_destino.php" class="widget-link">Pesature a Destino</a>
                    </div>
                </div>

                <!-- Documents -->
                <div class="widget">
                    <div class="widget-header">
                        <h3 class="widget-title">Documenti</h3>
                        <span class="widget-badge info"><?= $stats['documenti_totali'] ?> Totali</span>
                    </div>
                    <div class="widget-content">
                        <?php foreach ($documenti_recenti as $documento): ?>
                        <div class="document-alert">
                            <div class="document-icon">
                                <i class="fas fa-file-pdf"></i>
                            </div>
                            <div class="document-content">
                                <div class="document-title">
                                    <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $documento['tipo_documento'] ?? 'altro'))) ?>
                                    <?php if (!empty($documento['targa'])): ?>
                                        - <?= htmlspecialchars($documento['targa']) ?>
                                    <?php endif; ?>
                                </div>
                                <div class="document-status">
                                    <?= $documento['numero_documento'] ? htmlspecialchars($documento['numero_documento']) : 'N/A' ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <a href="documenti.php" class="widget-link">Gestisci Documenti</a>
                    </div>
                </div>
            </div>
        </div>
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
            const trigger = dropdown.querySelector('.user-trigger');
            
            if (!dropdown.contains(event.target)) {
                dropdown.classList.remove('active');
            }
        });

        // Hover effects per workflow items
        document.addEventListener('DOMContentLoaded', function() {
            const workflowItems = document.querySelectorAll('.workflow-item');
            workflowItems.forEach(item => {
                item.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-2px)';
                });
                
                item.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });
    </script>

    <!-- Attendance Management JavaScript -->
    <script>
        let clockInTime = null;
        let timerInterval = null;
        
        // Update current time every second
        function updateCurrentTime() {
            const now = new Date();
            const timeString = now.toLocaleTimeString('it-IT', { 
                hour12: false,
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            });
            document.getElementById('currentTime').textContent = timeString;
        }
        
        // Update elapsed time if clocked in
        function updateElapsedTime() {
            if (clockInTime) {
                const now = new Date();
                const elapsed = now - clockInTime;
                const hours = Math.floor(elapsed / 3600000);
                const minutes = Math.floor((elapsed % 3600000) / 60000);
                const seconds = Math.floor((elapsed % 60000) / 1000);
                
                const timeString = `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
                document.getElementById('elapsedTime').textContent = timeString;
            }
        }
        
        // Clock in function
        function clockIn() {
            const note = document.getElementById('attendanceNote').value;
            
            // Show loading state
            const btn = document.getElementById('btnClockIn');
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Timbratura...';
            btn.disabled = true;
            
            fetch('presenze_ajax.php?action=clock_in', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `note=${encodeURIComponent(note)}`
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // Update UI
                    document.getElementById('attendanceBadge').textContent = 'In Servizio';
                    document.getElementById('attendanceBadge').className = 'widget-badge clocked-in';
                    
                    // Update attendance info
                    const attendanceInfo = document.getElementById('attendanceInfo');
                    let infoHTML = `
                        <div class="clock-in-time">
                            <i class="fas fa-sign-in-alt"></i>
                            Entrata: ${data.data.current_time.substring(0, 5)}
                        </div>
                        <div class="working-time" id="workingTime">
                            <div class="working-time-label">Tempo lavorato</div>
                            <span id="elapsedTime">00:00:00</span>
                        </div>
                    `;
                    
                    // Add today's totals if available
                    if (data.data.today_totals && data.data.today_totals.total_seconds > 0) {
                        infoHTML += `
                            <div class="today-totals">
                                <i class="fas fa-chart-line"></i>
                                Oggi: ${data.data.today_totals.total_hours} (${data.data.today_totals.entries} entrate, ${data.data.today_totals.exits} uscite)
                            </div>
                        `;
                    }
                    
                    attendanceInfo.innerHTML = infoHTML;
                    
                    // Update button
                    const actionsDiv = document.getElementById('attendanceActions');
                    actionsDiv.innerHTML = `
                        <button class="btn-clock-out" id="btnClockOut" onclick="clockOut()">
                            <i class="fas fa-stop"></i>
                            Timbra Uscita
                        </button>
                    `;
                    
                    // Start timer
                    clockInTime = new Date();
                    timerInterval = setInterval(updateElapsedTime, 1000);
                    
                    // Clear note
                    document.getElementById('attendanceNote').value = '';
                    
                    // Show success message
                    showNotification('Entrata registrata con successo!', 'success');
                } else {
                    showNotification(data.error || 'Errore durante la registrazione', 'error');
                    // Restore button
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('Errore di connessione. Riprovo...', 'warning');
                
                // Retry after 2 seconds
                setTimeout(() => {
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Riprovo...';
                    setTimeout(() => {
                        clockIn(); // Retry the same function
                    }, 2000);
                }, 2000);
            });
        }
        
        // Clock out function
        function clockOut() {
            const note = document.getElementById('attendanceNote').value;
            
            // Show loading state
            const btn = document.getElementById('btnClockOut');
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Timbratura...';
            btn.disabled = true;
            
            fetch('presenze_ajax.php?action=clock_out', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `note=${encodeURIComponent(note)}`
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // Show total hours worked
                    const totalHours = data.data.today_totals ? data.data.today_totals.total_hours : '00:00:00';
                    
                    // Update UI to show completion
                    document.getElementById('attendanceBadge').textContent = 'Completato';
                    document.getElementById('attendanceBadge').className = 'widget-badge clocked-out';
                    
                    // Update attendance info to show total
                    const attendanceInfo = document.getElementById('attendanceInfo');
                    attendanceInfo.innerHTML = `
                        <div class="completion-message">
                            <i class="fas fa-check-circle"></i>
                            Turno completato! Totale ore oggi: <strong>${totalHours}</strong>
                        </div>
                    `;
                    
                    // Hide button temporarily
                    const actionsDiv = document.getElementById('attendanceActions');
                    actionsDiv.innerHTML = `
                        <div class="completion-timer">
                            <i class="fas fa-clock"></i>
                            Ritorno al pulsante entrata tra <span id="countdown">30</span> secondi...
                        </div>
                    `;
                    
                    // Stop timer
                    if (timerInterval) {
                        clearInterval(timerInterval);
                        timerInterval = null;
                    }
                    clockInTime = null;
                    
                    // Clear note
                    document.getElementById('attendanceNote').value = '';
                    
                    // Show success message
                    showNotification(`Uscita registrata! Totale ore oggi: ${totalHours}`, 'success');
                    
                    // Start countdown to return to clock in button
                    let countdown = 30;
                    const countdownInterval = setInterval(() => {
                        countdown--;
                        document.getElementById('countdown').textContent = countdown;
                        
                        if (countdown <= 0) {
                            clearInterval(countdownInterval);
                            
                            // Update UI back to clock in state
                            document.getElementById('attendanceBadge').textContent = 'Non Presente';
                            
                            // Show today's totals
                            let infoHTML = `
                                <div class="not-clocked-in">
                                    <i class="fas fa-clock"></i>
                                    Non hai ancora timbrato l'entrata
                                </div>
                            `;
                            
                            if (data.data.today_totals && data.data.today_totals.total_seconds > 0) {
                                infoHTML += `
                                    <div class="today-totals">
                                        <i class="fas fa-chart-line"></i>
                                        Oggi: ${data.data.today_totals.total_hours} (${data.data.today_totals.entries} entrate, ${data.data.today_totals.exits} uscite)
                                    </div>
                                `;
                            }
                            
                            attendanceInfo.innerHTML = infoHTML;
                            
                            // Show clock in button
                            actionsDiv.innerHTML = `
                                <button class="btn-clock-in" id="btnClockIn" onclick="clockIn()">
                                    <i class="fas fa-play"></i>
                                    Timbra Entrata
                                </button>
                            `;
                        }
                    }, 1000);
                } else {
                    showNotification(data.error || 'Errore durante la registrazione', 'error');
                    // Restore button
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('Errore di connessione. Riprovo...', 'warning');
                
                // Retry after 2 seconds
                setTimeout(() => {
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Riprovo...';
                    setTimeout(() => {
                        clockOut(); // Retry the same function
                    }, 2000);
                }, 2000);
            });
        }
        
        // Load attendance status on page load
        function loadAttendanceStatus() {
            fetch('presenze_ajax.php?action=status')
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    const isClockedIn = data.data.is_clocked_in;
                    const todayTotals = data.data.today_totals;
                    const elapsedTime = data.data.elapsed_time;
                    
                    if (isClockedIn) {
                        // User is clocked in
                        document.getElementById('attendanceBadge').textContent = 'In Servizio';
                        document.getElementById('attendanceBadge').className = 'widget-badge clocked-in';
                        
                        const attendanceInfo = document.getElementById('attendanceInfo');
                        let infoHTML = `
                            <div class="clock-in-time">
                                <i class="fas fa-sign-in-alt"></i>
                                Entrata: ${data.data.current_record.ora_entrata.substring(0, 5)}
                            </div>
                            <div class="working-time" id="workingTime">
                                <div class="working-time-label">Tempo lavorato</div>
                                <span id="elapsedTime">${elapsedTime.elapsed_formatted}</span>
                            </div>
                        `;
                        
                        if (todayTotals && todayTotals.total_seconds > 0) {
                            infoHTML += `
                                <div class="today-totals">
                                    <i class="fas fa-chart-line"></i>
                                    Oggi: ${todayTotals.total_hours} (${todayTotals.entries} entrate, ${todayTotals.exits} uscite)
                                </div>
                            `;
                        }
                        
                        attendanceInfo.innerHTML = infoHTML;
                        
                        // Show clock out button
                        const actionsDiv = document.getElementById('attendanceActions');
                        actionsDiv.innerHTML = `
                            <button class="btn-clock-out" id="btnClockOut" onclick="clockOut()">
                                <i class="fas fa-stop"></i>
                                Timbra Uscita
                            </button>
                        `;
                        
                        // Start timer from the clock in time
                        const clockInTimeStr = data.data.current_record.ora_entrata;
                        const today = new Date().toISOString().split('T')[0];
                        clockInTime = new Date(today + 'T' + clockInTimeStr);
                        timerInterval = setInterval(updateElapsedTime, 1000);
                        
                    } else {
                        // User is not clocked in
                        document.getElementById('attendanceBadge').textContent = 'Non Presente';
                        document.getElementById('attendanceBadge').className = 'widget-badge';
                        
                        const attendanceInfo = document.getElementById('attendanceInfo');
                        let infoHTML = `
                            <div class="not-clocked-in">
                                <i class="fas fa-clock"></i>
                                Non hai ancora timbrato l'entrata
                            </div>
                        `;
                        
                        if (todayTotals && todayTotals.total_seconds > 0) {
                            infoHTML += `
                                <div class="today-totals">
                                    <i class="fas fa-chart-line"></i>
                                    Oggi: ${todayTotals.total_hours} (${todayTotals.entries} entrate, ${todayTotals.exits} uscite)
                                </div>
                            `;
                        }
                        
                        attendanceInfo.innerHTML = infoHTML;
                        
                        // Show clock in button
                        const actionsDiv = document.getElementById('attendanceActions');
                        actionsDiv.innerHTML = `
                            <button class="btn-clock-in" id="btnClockIn" onclick="clockIn()">
                                <i class="fas fa-play"></i>
                                Timbra Entrata
                            </button>
                        `;
                    }
                }
            })
            .catch(error => {
                console.error('Error loading attendance status:', error);
                showNotification('Errore nel caricamento dello stato presenze. Riprovo...', 'warning');
                
                // Retry after 3 seconds
                setTimeout(() => {
                    loadAttendanceStatus();
                }, 3000);
            });
        }

        // Show notification
        function showNotification(message, type) {
            // Create notification element
            const notification = document.createElement('div');
            notification.className = `notification ${type}`;
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                padding: 15px 20px;
                border-radius: 8px;
                color: white;
                font-weight: 600;
                z-index: 10000;
                animation: slideIn 0.3s ease;
                background: ${type === 'success' ? '#28a745' : type === 'warning' ? '#ffc107' : '#dc3545'};
            `;
            notification.textContent = message;
            
            // Add to page
            document.body.appendChild(notification);
            
            // Remove after 3 seconds
            setTimeout(() => {
                notification.style.animation = 'slideOut 0.3s ease';
                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.parentNode.removeChild(notification);
                    }
                }, 300);
            }, 3000);
        }
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Start time updates
            updateCurrentTime();
            setInterval(updateCurrentTime, 1000);
            
            // Load attendance status via AJAX for persistent state
            loadAttendanceStatus();
        });
        
        // Add CSS animations
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideIn {
                from { transform: translateX(100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
            @keyframes slideOut {
                from { transform: translateX(0); opacity: 1; }
                to { transform: translateX(100%); opacity: 0; }
            }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>

<?php
/**
 * Helper function to format time ago
 */
function timeAgo($datetime) {
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) {
        return 'Ora';
    } elseif ($diff < 3600) {
        $minutes = floor($diff / 60);
        return $minutes . ' min fa';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' ore fa';
    } else {
        $days = floor($diff / 86400);
        return $days . ' giorni fa';
    }
}
?> 