<?php
/**
 * Dashboard Segretaria - Registro di Carico e Scarico CER
 * Dashboard specializzata per segretaria per export settimanali conformi alle normative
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

// Check if user has access (admin or segreteria)
if (!in_array($_SESSION['ruolo'], ['amministratore', 'segreteria'])) {
    set_flash_message('danger', 'Accesso non autorizzato.');
    redirect('dashboard.php');
}

// Check if CER tables exist
$hasCERTables = false;
try {
    $cerCheck = db_query("SHOW TABLES LIKE 'codici_cer'");
    $hasCERTables = ($cerCheck && mysqli_num_rows($cerCheck) > 0);
} catch (Exception $e) {
    // CER tables not yet created
}

if (!$hasCERTables) {
    ?>
    <div class="container mt-4">
        <div class="alert alert-warning">
            <h4><i class="fas fa-exclamation-triangle"></i> Setup Database Richiesto</h4>
            <p>Per utilizzare il sistema Registro CER è necessario eseguire prima le query SQL per creare le tabelle.</p>
            <p>Esegui il contenuto del file <code>sql_codici_cer_completo.sql</code> in phpMyAdmin.</p>
            <a href="../pages/dashboard.php" class="btn btn-primary">Torna alla Dashboard</a>
        </div>
    </div>
    <?php
    exit;
}

// Get current week dates
$currentWeekStart = date('Y-m-d', strtotime('monday this week'));
$currentWeekEnd = date('Y-m-d', strtotime('sunday this week'));

// Get selected week from URL or use current
$selectedWeekStart = $_GET['week_start'] ?? $currentWeekStart;
$selectedWeekEnd = $_GET['week_end'] ?? $currentWeekEnd;

// Get statistics for selected week
$stats = [];
try {
    // Movements for selected week
    $stats['selected_week_carico'] = db_get_row("
        SELECT COUNT(*) as count, COALESCE(SUM(peso_effettivo_kg), 0) as peso 
        FROM movimenti_rifiuti 
        WHERE tipo_movimento = 'carico' 
        AND data_movimento BETWEEN ? AND ?
    ", [$selectedWeekStart, $selectedWeekEnd], 'ss');
    
    $stats['selected_week_scarico'] = db_get_row("
        SELECT COUNT(*) as count, COALESCE(SUM(peso_effettivo_kg), 0) as peso 
        FROM movimenti_rifiuti 
        WHERE tipo_movimento = 'scarico' 
        AND data_movimento BETWEEN ? AND ?
    ", [$selectedWeekStart, $selectedWeekEnd], 'ss');
    
    // Check if PDFs already generated for this week
    $existingCarico = db_get_row("
        SELECT numero_progressivo, data_generazione 
        FROM registro_pdf_generazioni 
        WHERE tipo_registro = 'carico' 
        AND data_inizio = ? AND data_fine = ?
        ORDER BY data_generazione DESC LIMIT 1
    ", [$selectedWeekStart, $selectedWeekEnd], 'ss');
    
    $existingScarico = db_get_row("
        SELECT numero_progressivo, data_generazione 
        FROM registro_pdf_generazioni 
        WHERE tipo_registro = 'scarico' 
        AND data_inizio = ? AND data_fine = ?
        ORDER BY data_generazione DESC LIMIT 1
    ", [$selectedWeekStart, $selectedWeekEnd], 'ss');
    
    // Total stock
    $stats['total_stock'] = db_get_row("
        SELECT COALESCE(SUM(peso_attuale_kg), 0) as peso_totale
        FROM magazzino m
        JOIN codici_cer cer ON m.codice_cer_id = cer.id
        WHERE cer.attivo = TRUE
    ");
    
    // Dangerous waste stock
    $stats['dangerous_stock'] = db_get_row("
        SELECT COALESCE(SUM(peso_attuale_kg), 0) as peso_pericolosi
        FROM magazzino m
        JOIN codici_cer cer ON m.codice_cer_id = cer.id
        WHERE cer.attivo = TRUE AND cer.categoria = 'pericoloso'
    ");
    
    // This month totals
    $stats['this_month'] = db_get_row("
        SELECT 
            COUNT(*) as movimenti,
            COALESCE(SUM(peso_effettivo_kg), 0) as peso_totale
        FROM movimenti_rifiuti 
        WHERE MONTH(data_movimento) = MONTH(NOW()) 
        AND YEAR(data_movimento) = YEAR(NOW())
    ");
    
} catch (Exception $e) {
    $stats = [
        'selected_week_carico' => ['count' => 0, 'peso' => 0],
        'selected_week_scarico' => ['count' => 0, 'peso' => 0],
        'total_stock' => ['peso_totale' => 0],
        'dangerous_stock' => ['peso_pericolosi' => 0],
        'this_month' => ['movimenti' => 0, 'peso_totale' => 0]
    ];
    $existingCarico = null;
    $existingScarico = null;
}
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro di Carico e Scarico CER - <?= APP_NAME ?></title>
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

        .dashboard-subtitle {
            color: var(--gray-600);
            font-size: 1.125rem;
        }

        /* Week Selection - Modern Style */
        .week-selection-enhanced {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
        }

        .week-info h4 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
            text-align: center;
        }

        .week-info p {
            color: var(--gray-600);
            margin-bottom: 1.5rem;
            text-align: center;
        }

        .week-controls-enhanced {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .btn-week {
            padding: 0.75rem 1.5rem;
            border: 2px solid var(--gray-200);
            background: var(--white);
            color: var(--gray-700);
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-week:hover {
            border-color: var(--primary-color);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.15);
            transform: translateY(-2px);
        }

        .btn-week.btn-current {
            background: var(--primary-color);
            color: var(--white);
            border-color: var(--primary-color);
        }

        .btn-week.btn-current:hover {
            background: var(--primary-dark);
            border-color: var(--primary-dark);
        }

        .current-week-display {
            text-align: center;
            background: var(--gray-50);
            padding: 1rem 1.5rem;
            border-radius: 12px;
            border: 2px solid var(--gray-200);
        }

        .week-dates {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.5rem;
            justify-content: center;
        }

        .week-dates input[type="date"] {
            padding: 0.5rem;
            border: 2px solid var(--gray-200);
            border-radius: 8px;
            font-size: 0.9rem;
        }

        .week-dates span {
            color: var(--gray-600);
            font-weight: 500;
        }

        .week-label {
            font-size: 0.9rem;
            color: var(--gray-600);
            font-weight: 500;
        }

        /* Main Actions - Modern Style */
        .main-actions {
            margin-bottom: 2rem;
        }

        .action-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 2rem;
        }

        .action-card {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 2px solid var(--gray-200);
            transition: all 0.3s;
            text-align: center;
            position: relative;
        }

        .action-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }

        .action-card.generated {
            border-left: 6px solid var(--success-color);
            background: linear-gradient(135deg, var(--white) 0%, #f0fdf4 100%);
        }

        .action-card.carico-card {
            border-left: 6px solid var(--success-color);
        }

        .action-card.scarico-card {
            border-left: 6px solid var(--warning-color);
        }

        .action-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
            display: block;
            color: var(--primary-color);
        }

        .action-icon i {
            font-size: 3rem;
            color: var(--primary-color);
        }

        .action-content h3 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.75rem;
        }

        .action-content p {
            font-size: 1rem;
            color: var(--gray-600);
            margin-bottom: 1.5rem;
            line-height: 1.6;
        }

        .generation-status {
            background: var(--success-color);
            color: var(--white);
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            text-align: center;
        }

        .status-badge.generated {
            background: var(--white);
            color: var(--success-color);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
            display: inline-block;
            margin-bottom: 0.5rem;
        }

        .status-badge.generated i {
            margin-right: 0.5rem;
        }

        .status-details {
            font-size: 0.9rem;
            color: var(--white);
        }

        .action-stats {
            display: flex;
            justify-content: center;
            gap: 2rem;
            margin-bottom: 1.5rem;
        }

        .stat-item {
            text-align: center;
        }

        .stat-value {
            display: block;
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 0.25rem;
        }

        .stat-label {
            font-size: 0.8rem;
            color: var(--gray-600);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-action-detail {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid var(--gray-200);
            background: var(--white);
            color: var(--gray-700);
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 0.75rem;
        }

        .btn-action-detail:hover {
            border-color: var(--primary-color);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.15);
            transform: translateY(-2px);
        }

        .btn-action-detail i {
            margin-right: 0.5rem;
        }

        .btn-action-main {
            width: 100%;
            padding: 1rem 1.5rem;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 1rem;
        }

        .btn-action-main i {
            margin-right: 0.5rem;
        }

        .btn-carico {
            background: var(--success-color);
            color: var(--white);
        }

        .btn-carico:hover {
            background: #059669;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }

        .btn-scarico {
            background: var(--warning-color);
            color: var(--white);
        }

        .btn-scarico:hover {
            background: #d97706;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
        }

        .btn-action-ministerial {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid var(--gray-600);
            background: var(--gray-700);
            color: var(--white);
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 0.75rem;
        }

        .btn-action-ministerial:hover {
            background: var(--gray-800);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(55, 65, 81, 0.3);
        }

        .btn-action-ministerial i {
            margin-right: 0.5rem;
        }

        .btn-ministerial-carico:hover {
            border-color: var(--success-color);
        }

        .btn-ministerial-scarico:hover {
            border-color: var(--warning-color);
        }

        /* Quick Summary - Modern Style */
        .quick-summary {
            margin-bottom: 2rem;
        }

        .summary-card {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
        }

        .summary-card h4 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
            text-align: center;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
        }

        .summary-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1.5rem;
            background: var(--gray-50);
            border-radius: 12px;
            border: 2px solid var(--gray-200);
            transition: all 0.3s;
        }

        .summary-item:hover {
            border-color: var(--primary-color);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.15);
            transform: translateY(-2px);
        }

        .summary-icon {
            font-size: 2rem;
            color: var(--primary-color);
        }

        .summary-icon i {
            font-size: 2rem;
            color: var(--primary-color);
        }

        .summary-content {
            flex: 1;
        }

        .summary-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 0.25rem;
        }

        .summary-label {
            font-size: 0.8rem;
            color: var(--gray-600);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Recent Generations - Modern Style */
        .recent-generations {
            margin-bottom: 2rem;
        }

        .generations-card {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
        }

        .generations-card h4 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
            text-align: center;
        }

        .generations-list {
            max-height: 400px;
            overflow-y: auto;
        }

        .generation-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            border-bottom: 1px solid var(--gray-200);
            transition: all 0.3s;
        }

        .generation-item:hover {
            background: var(--gray-50);
            border-radius: 8px;
        }

        .generation-item:last-child {
            border-bottom: none;
        }

        .generation-icon {
            font-size: 1.5rem;
            width: 3rem;
            text-align: center;
            color: var(--primary-color);
        }

        .generation-icon i {
            font-size: 1.5rem;
            color: var(--primary-color);
        }

        .generation-info {
            flex: 1;
        }

        .generation-title {
            font-size: 1rem;
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }

        .generation-period {
            font-size: 0.9rem;
            color: var(--gray-600);
        }

        .generation-date {
            font-size: 0.9rem;
            color: var(--gray-600);
            text-align: right;
        }

        .no-generations {
            text-align: center;
            padding: 3rem;
            color: var(--gray-600);
        }

        .no-generations i {
            font-size: 3rem;
            color: var(--gray-400);
            margin-bottom: 1rem;
            display: block;
        }

        .no-generations p {
            font-size: 1.1rem;
            color: var(--gray-500);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .week-controls-enhanced {
                flex-direction: column;
            }
            
            .action-cards {
                grid-template-columns: 1fr;
            }
            
            .summary-grid {
                grid-template-columns: 1fr;
            }
            
            .generation-item {
                flex-direction: column;
                text-align: center;
                gap: 0.5rem;
            }
            
            .generation-date {
                text-align: center;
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
                    <i class="fas fa-file-pdf"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">Registro di Carico e Scarico CER</div>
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
                        <a href="dashboard_segreteria.php" class="dropdown-item">
                            <i class="fas fa-tachometer-alt"></i>
                            <span>Dashboard</span>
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
        <a href="dashboard_segreteria.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            <span>Torna alla Dashboard</span>
        </a>
    </div>

    <!-- Week Selection - Enhanced -->
    <div class="week-selection-enhanced">
        <div class="week-info">
            <h4><i class="fas fa-calendar-days"></i> Selezione Settimana</h4>
            <p>Seleziona la settimana per cui generare i registri. I registri vengono generati per la settimana esatta selezionata.</p>
        </div>
        <div class="week-controls-enhanced">
            <button type="button" class="btn-week" onclick="changeWeek(-1)">
                <i class="fas fa-chevron-left"></i> Settimana Precedente
            </button>
            
            <div class="current-week-display">
                <div class="week-dates">
                    <input type="date" id="week-start" value="<?= $selectedWeekStart ?>" onchange="updateWeek()">
                    <span>—</span>
                    <input type="date" id="week-end" value="<?= $selectedWeekEnd ?>" onchange="updateWeek()">
                </div>
                <div class="week-label">
                    Settimana <?= date('W', strtotime($selectedWeekStart)) ?> / <?= date('Y', strtotime($selectedWeekStart)) ?>
                    (<?= date('d/m/Y', strtotime($selectedWeekStart)) ?> - <?= date('d/m/Y', strtotime($selectedWeekEnd)) ?>)
                </div>
            </div>
            
            <button type="button" class="btn-week" onclick="changeWeek(1)">
                Settimana Successiva <i class="fas fa-chevron-right"></i>
            </button>
            
            <button type="button" class="btn-week btn-current" onclick="goToCurrentWeek()">
                <i class="fas fa-calendar-day"></i> Settimana Corrente
            </button>
        </div>
    </div>

    <!-- Main Actions - Enhanced with Status -->
    <div class="main-actions">
        <div class="action-cards">
            <!-- Carico Action -->
            <div class="action-card carico-card <?= $existingCarico ? 'generated' : '' ?>">
                <div class="action-icon">
                    <i class="fas fa-truck-loading"></i>
                </div>
                <div class="action-content">
                    <h3>Registro di Carico</h3>
                    <p>Genera il PDF del registro di carico per la settimana selezionata, conforme DM 59/2023</p>
                    
                    <?php if ($existingCarico): ?>
                    <div class="generation-status">
                        <div class="status-badge generated">
                            <i class="fas fa-check"></i> Già Generato
                        </div>
                        <div class="status-details">
                            <small>Progressivo: <?= sprintf("%04d/%d", $existingCarico['numero_progressivo'], date('Y')) ?></small><br>
                            <small>Data: <?= date('d/m/Y H:i', strtotime($existingCarico['data_generazione'])) ?></small>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <div class="action-stats">
                        <div class="stat-item">
                            <span class="stat-value"><?= $stats['selected_week_carico']['count'] ?></span>
                            <span class="stat-label">Movimenti</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-value"><?= number_format($stats['selected_week_carico']['peso'], 2) ?> kg</span>
                            <span class="stat-label">Peso Totale</span>
                        </div>
                    </div>
                    
                    <!-- Pulsante Dettaglio Movimenti -->
                    <button type="button" class="btn-action-detail btn-dettaglio-carico" onclick="generateDettaglioCaricoPDF()">
                        <i class="fas fa-clipboard-list"></i> Dettaglio Movimenti
                    </button>
                    
                    <button type="button" class="btn-action-main btn-carico" onclick="generateCaricoPDF()">
                        <?php if ($existingCarico): ?>
                            <i class="fas fa-arrows-rotate"></i> Rigenera PDF Carico
                        <?php else: ?>
                            <i class="fas fa-file-pdf"></i> Genera PDF Carico
                        <?php endif; ?>
                    </button>
                    
                    <!-- Nuovo Pulsante PDF Ministeriale -->
                    <button type="button" class="btn-action-ministerial btn-ministerial-carico" onclick="generateMinisterialCaricoPDF()">
                        <i class="fas fa-building-columns"></i> PDF Ministeriale Carico
                    </button>
                </div>
            </div>
            
            <!-- Scarico Action -->
            <div class="action-card scarico-card <?= $existingScarico ? 'generated' : '' ?>">
                <div class="action-icon">
                    <i class="fas fa-truck"></i>
                </div>
                <div class="action-content">
                    <h3>Registro di Scarico</h3>
                    <p>Genera il PDF del registro di scarico per la settimana selezionata, conforme DM 59/2023</p>
                    
                    <?php if ($existingScarico): ?>
                    <div class="generation-status">
                        <div class="status-badge generated">
                            <i class="fas fa-check"></i> Già Generato
                        </div>
                        <div class="status-details">
                            <small>Progressivo: <?= sprintf("%04d/%d", $existingScarico['numero_progressivo'], date('Y')) ?></small><br>
                            <small>Data: <?= date('d/m/Y H:i', strtotime($existingScarico['data_generazione'])) ?></small>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <div class="action-stats">
                        <div class="stat-item">
                            <span class="stat-value"><?= $stats['selected_week_scarico']['count'] ?></span>
                            <span class="stat-label">Movimenti</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-value"><?= number_format($stats['selected_week_scarico']['peso'], 2) ?> kg</span>
                            <span class="stat-label">Peso Totale</span>
                        </div>
                    </div>
                    
                    <!-- Pulsante Dettaglio Movimenti -->
                    <button type="button" class="btn-action-detail btn-dettaglio-scarico" onclick="generateDettaglioScaricoPDF()">
                        <i class="fas fa-clipboard-list"></i> Dettaglio Movimenti
                    </button>
                    
                    <button type="button" class="btn-action-main btn-scarico" onclick="generateScaricoPDF()">
                        <?php if ($existingScarico): ?>
                            <i class="fas fa-arrows-rotate"></i> Rigenera PDF Scarico
                        <?php else: ?>
                            <i class="fas fa-file-pdf"></i> Genera PDF Scarico
                        <?php endif; ?>
                    </button>
                    
                    <!-- Nuovo Pulsante PDF Ministeriale -->
                    <button type="button" class="btn-action-ministerial btn-ministerial-scarico" onclick="generateMinisterialScaricoPDF()">
                        <i class="fas fa-building-columns"></i> PDF Ministeriale Scarico
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Summary -->
    <div class="quick-summary">
        <div class="summary-card">
            <h4><i class="fas fa-chart-bar"></i> Riepilogo Rapido</h4>
            <div class="summary-grid">
                <div class="summary-item">
                    <div class="summary-icon">
                        <i class="fas fa-boxes-stacked"></i>
                    </div>
                    <div class="summary-content">
                        <div class="summary-value"><?= number_format($stats['total_stock']['peso_totale'], 0) ?> kg</div>
                        <div class="summary-label">Stock Attuale</div>
                    </div>
                </div>
                <div class="summary-item">
                    <div class="summary-icon">
                        <i class="fas fa-triangle-exclamation"></i>
                    </div>
                    <div class="summary-content">
                        <div class="summary-value"><?= number_format($stats['dangerous_stock']['peso_pericolosi'], 0) ?> kg</div>
                        <div class="summary-label">Rifiuti Pericolosi</div>
                    </div>
                </div>
                <div class="summary-item">
                    <div class="summary-icon">
                        <i class="fas fa-calendar-month"></i>
                    </div>
                    <div class="summary-content">
                        <div class="summary-value"><?= $stats['this_month']['movimenti'] ?></div>
                        <div class="summary-label">Movimenti Mese</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Generations -->
    <div class="recent-generations">
        <div class="generations-card">
            <h4><i class="fas fa-history"></i> Ultime Generazioni</h4>
            <div class="generations-list">
                <?php
                $recentGenerations = db_get_rows("
                    SELECT tipo_registro, data_inizio, data_fine, numero_progressivo, anno, data_generazione
                    FROM registro_pdf_generazioni 
                    ORDER BY data_generazione DESC 
                    LIMIT 10
                ");
                
                if ($recentGenerations && count($recentGenerations) > 0):
                    foreach ($recentGenerations as $gen):
                ?>
                <div class="generation-item">
                    <div class="generation-icon">
                        <?= $gen['tipo_registro'] === 'carico' ? '<i class="fas fa-truck-loading"></i>' : '<i class="fas fa-truck"></i>' ?>
                    </div>
                    <div class="generation-info">
                        <div class="generation-title">
                            Registro di <?= ucfirst($gen['tipo_registro']) ?> #<?= $gen['numero_progressivo'] ?>/<?= $gen['anno'] ?>
                        </div>
                        <div class="generation-period">
                            <?= date('d/m/Y', strtotime($gen['data_inizio'])) ?> - <?= date('d/m/Y', strtotime($gen['data_fine'])) ?>
                        </div>
                    </div>
                    <div class="generation-date">
                        <?= date('d/m/Y H:i', strtotime($gen['data_generazione'])) ?>
                    </div>
                </div>
                <?php 
                    endforeach;
                else:
                ?>
                <div class="no-generations">
                    <i class="fas fa-inbox"></i>
                    <p>Nessuna generazione recente</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<!-- CSS Styles -->
<style>
:root {
    --secretary-primary: #5856D6;
    --secretary-secondary: #007AFF;
    --secretary-green: #34C759;
    --secretary-orange: #FF9500;
    --secretary-red: #FF3B30;
    --surface-primary: #FFFFFF;
    --surface-secondary: #F2F2F7;
    --surface-tertiary: #E5E5EA;
    --text-primary: #000000;
    --text-secondary: #8E8E93;
    --shadow-light: 0 2px 10px rgba(0,0,0,0.1);
    --shadow-medium: 0 4px 20px rgba(0,0,0,0.15);
    --border-radius: 12px;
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

/* Week Selection - Enhanced */
.week-selection-enhanced {
    background: var(--white);
    border-radius: 12px;
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: var(--shadow);
    border: 1px solid var(--gray-200);
}

.week-info {
    text-align: center;
    margin-bottom: 1.5rem;
}

.week-info h4 {
    font-size: 1.25rem;
    font-weight: 600;
    color: var(--gray-800);
    margin: 0 0 0.5rem 0;
}

.week-info p {
    font-size: 0.9rem;
    color: var(--gray-600);
    margin: 0;
}

.week-controls-enhanced {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 1rem;
    flex-wrap: wrap;
}

.btn-week {
    padding: 0.75rem 1.5rem;
    border: 1px solid var(--gray-300);
    background: var(--white);
    color: var(--gray-700);
    border-radius: 8px;
    font-size: 0.9rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
}

.btn-week:hover {
    background: var(--gray-50);
    border-color: var(--gray-400);
    transform: translateY(-1px);
}

.btn-week.btn-current {
    background: var(--primary-color);
    color: var(--white);
    border-color: var(--primary-color);
}

.btn-week.btn-current:hover {
    background: var(--primary-dark);
    border-color: var(--primary-dark);
}

.current-week-display {
    text-align: center;
    background: var(--gray-50);
    padding: 1rem 1.5rem;
    border-radius: 8px;
    border: 1px solid var(--gray-200);
}

.week-dates {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 0.5rem;
    justify-content: center;
}

.week-dates input[type="date"] {
    padding: 0.5rem;
    border: 1px solid var(--gray-300);
    border-radius: 6px;
    font-size: 0.9rem;
}

.week-dates span {
    color: var(--gray-600);
    font-weight: 500;
}

.week-label {
    font-size: 0.9rem;
    color: var(--gray-600);
    font-weight: 500;
}

/* Main Actions - Enhanced */
.main-actions {
    margin-bottom: 2rem;
}

.action-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
    gap: 2rem;
}

.action-card {
    background: var(--white);
    border-radius: 12px;
    padding: 2rem;
    box-shadow: var(--shadow);
    border: 1px solid var(--gray-200);
    transition: all 0.3s ease;
    text-align: center;
    position: relative;
}

.action-card:hover {
    transform: translateY(-4px);
    box-shadow: var(--shadow-lg);
}

.action-card.generated {
    border-left: 4px solid var(--success-color);
    background: linear-gradient(135deg, var(--white) 0%, #f8fff8 100%);
}

.action-card.carico-card {
    border-left: 4px solid var(--success-color);
}

.action-card.scarico-card {
    border-left: 4px solid var(--warning-color);
}

.action-icon {
    font-size: 3rem;
    margin-bottom: 1rem;
    display: block;
}

.action-icon i {
    font-size: 3rem;
    color: var(--primary-color);
}

.action-content h3 {
    font-size: 1.5rem;
    font-weight: 600;
    color: var(--gray-800);
    margin: 0 0 0.75rem 0;
}

.action-content p {
    font-size: 1rem;
    color: var(--gray-600);
    margin: 0 0 1.5rem 0;
    line-height: 1.6;
}

.generation-status {
    background: var(--success-light);
    border: 1px solid var(--success-color);
    border-radius: 8px;
    padding: 1rem;
    margin-bottom: 1.5rem;
    text-align: center;
}

.status-badge {
    display: inline-block;
    padding: 0.5rem 1rem;
    border-radius: 20px;
    font-size: 0.9rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 0.5rem;
}

.status-badge.generated {
    background: var(--success-color);
    color: var(--white);
}

.status-badge.generated i {
    margin-right: 0.5rem;
}

.status-details {
    font-size: 0.9rem;
    color: var(--gray-700);
}

.action-stats {
    display: flex;
    justify-content: center;
    gap: 2rem;
    margin-bottom: 1.5rem;
}

.stat-item {
    text-align: center;
}

.stat-value {
    display: block;
    font-size: 1.25rem;
    font-weight: 700;
    color: var(--primary-color);
    margin-bottom: 0.25rem;
}

.stat-label {
    font-size: 0.8rem;
    color: var(--gray-600);
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn-action-main {
    width: 100%;
    padding: 1rem 1.5rem;
    border: none;
    border-radius: 8px;
    font-size: 1rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    margin-top: 1rem;
}

.btn-action-main i {
    margin-right: 0.5rem;
}

.btn-action-detail {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 1px solid var(--gray-300);
    background: var(--gray-100);
    color: var(--gray-700);
    border-radius: 8px;
    font-size: 0.9rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    margin-top: 0.75rem;
}

.btn-action-detail:hover {
    background: var(--gray-200);
    border-color: var(--gray-400);
    transform: translateY(-1px);
}

.btn-action-detail i {
    margin-right: 0.5rem;
}

.btn-action-detail.btn-dettaglio-carico:hover {
    border-color: var(--success-color);
}

.btn-action-detail.btn-dettaglio-scarico:hover {
    border-color: var(--warning-color);
}

.btn-carico {
    background: var(--success-color);
    color: var(--white);
}

.btn-carico:hover {
    background: var(--success-dark);
    transform: translateY(-1px);
}

.btn-scarico {
    background: var(--warning-color);
    color: var(--white);
}

.btn-scarico:hover {
    background: var(--warning-dark);
    transform: translateY(-1px);
}

/* Nuovo stile per pulsante PDF Ministeriale */
.btn-action-ministerial {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 1px solid var(--gray-600);
    background: var(--gray-700);
    color: var(--white);
    border-radius: 8px;
    font-size: 0.9rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    margin-top: 0.75rem;
}

.btn-action-ministerial:hover {
    background: var(--gray-800);
    transform: translateY(-1px);
}

.btn-ministerial-carico:hover {
    border-color: var(--success-color);
}

.btn-ministerial-scarico:hover {
    border-color: var(--warning-color);
}

/* Quick Summary */
.quick-summary {
    margin-bottom: 2rem;
}

.summary-card {
    background: var(--white);
    border-radius: 12px;
    padding: 2rem;
    box-shadow: var(--shadow);
    border: 1px solid var(--gray-200);
}

.summary-card h4 {
    font-size: 1.25rem;
    font-weight: 600;
    color: var(--gray-800);
    margin: 0 0 1.5rem 0;
    text-align: center;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1.5rem;
}

.summary-item {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 1rem;
    background: var(--gray-50);
    border-radius: 8px;
    border: 1px solid var(--gray-200);
}

.summary-item:hover {
    border-color: var(--primary-color);
    box-shadow: 0 4px 12px rgba(99, 102, 241, 0.15);
    transform: translateY(-2px);
}

.summary-icon {
    font-size: 1.5rem;
}

.summary-icon i {
    font-size: 1.5rem;
}

.summary-content {
    flex: 1;
}

.summary-value {
    font-size: 1.125rem;
    font-weight: 700;
    color: var(--primary-color);
    margin-bottom: 0.25rem;
}

.summary-label {
    font-size: 0.8rem;
    color: var(--gray-600);
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Recent Generations */
.recent-generations {
    margin-bottom: 2rem;
}

.generations-card {
    background: var(--white);
    border-radius: 12px;
    padding: 2rem;
    box-shadow: var(--shadow);
    border: 1px solid var(--gray-200);
}

.generations-card h4 {
    font-size: 1.25rem;
    font-weight: 600;
    color: var(--gray-800);
    margin: 0 0 1.5rem 0;
    text-align: center;
}

.generations-list {
    max-height: 400px;
    overflow-y: auto;
}

.generation-item {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 1rem;
    border-bottom: 1px solid var(--gray-200);
    transition: background-color 0.2s ease;
}

.generation-item:hover {
    background: var(--gray-50);
}

.generation-item:last-child {
    border-bottom: none;
}

.generation-icon {
    font-size: 1.25rem;
    width: 2.5rem;
    text-align: center;
}

.generation-icon i {
    font-size: 1.25rem;
    color: var(--primary-color);
}

.generation-info {
    flex: 1;
}

.generation-title {
    font-size: 0.9rem;
    font-weight: 600;
    color: var(--gray-800);
    margin-bottom: 0.25rem;
}

.generation-period {
    font-size: 0.8rem;
    color: var(--gray-600);
}

.generation-date {
    font-size: 0.8rem;
    color: var(--gray-600);
    text-align: right;
}

.no-generations {
    text-align: center;
    padding: 2.5rem;
    color: var(--gray-600);
}

.no-generations i {
    font-size: 3rem;
    color: var(--gray-400);
    margin-bottom: 1rem;
    display: block;
}

.no-generations p {
    font-size: 1.1rem;
    color: var(--gray-500);
}

/* Responsive */
@media (max-width: 768px) {
    .week-controls-enhanced {
        flex-direction: column;
    }
    
    .action-cards {
        grid-template-columns: 1fr;
    }
    
    .summary-grid {
        grid-template-columns: 1fr;
    }
    
    .generation-item {
        flex-direction: column;
        text-align: center;
        gap: 8px;
    }
    
    .generation-date {
        text-align: center;
    }
}
</style>

<!-- JavaScript -->
<script>
// Global variables
let currentWeekStart = '';
let currentWeekEnd = '';

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    currentWeekStart = document.getElementById('week-start').value;
    currentWeekEnd = document.getElementById('week-end').value;
});

// Global functions for inline onclick handlers
function generateCaricoPDF() {
    // Show loading state
    showLoading(true);
    
    // Create form data with selected week
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'generate_carico_pdf');
    formData.append('data_inizio', currentWeekStart);
    formData.append('data_fine', currentWeekEnd);
    
    // Make request
    fetch('../pages/bonifica_cer_ajax.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (response.ok) {
            return response.blob();
        } else {
            return response.json().then(data => {
                throw new Error(data.message || 'Errore nella generazione PDF');
            });
        }
    })
    .then(blob => {
        // Download the PDF
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Registro_Carico_${currentWeekStart}_${currentWeekEnd}.pdf`;
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
        
        showSuccess('PDF Registro di Carico generato con successo!');
        
        // Reload page to update status
        setTimeout(() => {
            location.reload();
        }, 2000);
    })
    .catch(error => {
        showError('Errore: ' + error.message);
    })
    .finally(() => {
        showLoading(false);
    });
}

function generateScaricoPDF() {
    // Show loading state
    showLoading(true);
    
    // Create form data with selected week
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'generate_scarico_pdf');
    formData.append('data_inizio', currentWeekStart);
    formData.append('data_fine', currentWeekEnd);
    
    // Make request
    fetch('../pages/bonifica_cer_ajax.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (response.ok) {
            return response.blob();
        } else {
            return response.json().then(data => {
                throw new Error(data.message || 'Errore nella generazione PDF');
            });
        }
    })
    .then(blob => {
        // Download the PDF
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Registro_Scarico_${currentWeekStart}_${currentWeekEnd}.pdf`;
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
        
        showSuccess('PDF Registro di Scarico generato con successo!');
        
        // Reload page to update status
        setTimeout(() => {
            location.reload();
        }, 2000);
    })
    .catch(error => {
        showError('Errore: ' + error.message);
    })
    .finally(() => {
        showLoading(false);
    });
}

function generateDettaglioCaricoPDF() {
    // Show loading state
    showLoading(true);
    
    // Create form data with selected week
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'generate_dettaglio_carico_pdf');
    formData.append('data_inizio', currentWeekStart);
    formData.append('data_fine', currentWeekEnd);
    
    // Make request
    fetch('../pages/bonifica_cer_ajax.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (response.ok) {
            return response.blob();
        } else {
            return response.json().then(data => {
                throw new Error(data.message || 'Errore nella generazione PDF');
            });
        }
    })
    .then(blob => {
        // Download the PDF
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Dettaglio_Movimenti_Carico_${currentWeekStart}_${currentWeekEnd}.pdf`;
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
        
        showSuccess('PDF Dettaglio Movimenti Carico generato con successo!');
        
        // Reload page to update status
        setTimeout(() => {
            location.reload();
        }, 2000);
    })
    .catch(error => {
        showError('Errore: ' + error.message);
    })
    .finally(() => {
        showLoading(false);
    });
}

function generateDettaglioScaricoPDF() {
    // Show loading state
    showLoading(true);
    
    // Create form data with selected week
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'generate_dettaglio_scarico_pdf');
    formData.append('data_inizio', currentWeekStart);
    formData.append('data_fine', currentWeekEnd);
    
    // Make request
    fetch('../pages/bonifica_cer_ajax.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (response.ok) {
            return response.blob();
        } else {
            return response.json().then(data => {
                throw new Error(data.message || 'Errore nella generazione PDF');
            });
        }
    })
    .then(blob => {
        // Download the PDF
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Dettaglio_Movimenti_Scarico_${currentWeekStart}_${currentWeekEnd}.pdf`;
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
        
        showSuccess('PDF Dettaglio Movimenti Scarico generato con successo!');
        
        // Reload page to update status
        setTimeout(() => {
            location.reload();
        }, 2000);
    })
    .catch(error => {
        showError('Errore: ' + error.message);
    })
    .finally(() => {
        showLoading(false);
    });
}

// Nuove funzioni per PDF Ministeriali
function generateMinisterialCaricoPDF() {
    // Show loading state
    showLoading(true);
    
    // Create form data with selected week
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'generate_ministerial_carico_pdf');
    formData.append('data_inizio', currentWeekStart);
    formData.append('data_fine', currentWeekEnd);
    
    // Make request
    fetch('../pages/bonifica_cer_ajax.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (response.ok) {
            return response.blob();
        } else {
            return response.json().then(data => {
                throw new Error(data.message || 'Errore nella generazione PDF Ministeriale');
            });
        }
    })
    .then(blob => {
        // Download the PDF
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Registro_Ministeriale_Carico_${currentWeekStart}_${currentWeekEnd}.pdf`;
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
        
        showSuccess('PDF Ministeriale Carico generato con successo!');
        
        // Reload page to update status
        setTimeout(() => {
            location.reload();
        }, 2000);
    })
    .catch(error => {
        showError('Errore: ' + error.message);
    })
    .finally(() => {
        showLoading(false);
    });
}

function generateMinisterialScaricoPDF() {
    // Show loading state
    showLoading(true);
    
    // Create form data with selected week
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'generate_ministerial_scarico_pdf');
    formData.append('data_inizio', currentWeekStart);
    formData.append('data_fine', currentWeekEnd);
    
    // Make request
    fetch('../pages/bonifica_cer_ajax.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (response.ok) {
            return response.blob();
        } else {
            return response.json().then(data => {
                throw new Error(data.message || 'Errore nella generazione PDF Ministeriale');
            });
        }
    })
    .then(blob => {
        // Download the PDF
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Registro_Ministeriale_Scarico_${currentWeekStart}_${currentWeekEnd}.pdf`;
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
        
        showSuccess('PDF Ministeriale Scarico generato con successo!');
        
        // Reload page to update status
        setTimeout(() => {
            location.reload();
        }, 2000);
    })
    .catch(error => {
        showError('Errore: ' + error.message);
    })
    .finally(() => {
        showLoading(false);
    });
}

function changeWeek(direction) {
    const startDate = new Date(document.getElementById('week-start').value);
    const endDate = new Date(document.getElementById('week-end').value);
    
    startDate.setDate(startDate.getDate() + (direction * 7));
    endDate.setDate(endDate.getDate() + (direction * 7));
    
    document.getElementById('week-start').value = startDate.toISOString().split('T')[0];
    document.getElementById('week-end').value = endDate.toISOString().split('T')[0];
    
    updateWeek();
}

function goToCurrentWeek() {
    const today = new Date();
    const monday = new Date(today);
    monday.setDate(today.getDate() - today.getDay() + 1);
    
    const sunday = new Date(monday);
    sunday.setDate(monday.getDate() + 6);
    
    document.getElementById('week-start').value = monday.toISOString().split('T')[0];
    document.getElementById('week-end').value = sunday.toISOString().split('T')[0];
    
    updateWeek();
}

function updateWeek() {
    currentWeekStart = document.getElementById('week-start').value;
    currentWeekEnd = document.getElementById('week-end').value;
    
    // Update week label
    const startDate = new Date(currentWeekStart);
    const weekNumber = getWeekNumber(startDate);
    const year = startDate.getFullYear();
    
    const weekLabel = document.querySelector('.week-label');
    if (weekLabel) {
        weekLabel.textContent = `Settimana ${weekNumber} / ${year} (${formatDate(startDate)} - ${formatDate(new Date(currentWeekEnd))})`;
    }
    
    // Update URL without reloading
    const url = new URL(window.location);
    url.searchParams.set('week_start', currentWeekStart);
    url.searchParams.set('week_end', currentWeekEnd);
    window.history.pushState({}, '', url);
    
    // Reload page to update statistics
    location.reload();
}

function formatDate(date) {
    return date.toLocaleDateString('it-IT');
}

function getWeekNumber(date) {
    const firstDayOfYear = new Date(date.getFullYear(), 0, 1);
    const pastDaysOfYear = (date - firstDayOfYear) / 86400000;
    return Math.ceil((pastDaysOfYear + firstDayOfYear.getDay() + 1) / 7);
}

function showLoading(show) {
    // Create or update loading overlay
    let loadingOverlay = document.getElementById('loading-overlay');
    
    if (show) {
        if (!loadingOverlay) {
            loadingOverlay = document.createElement('div');
            loadingOverlay.id = 'loading-overlay';
            loadingOverlay.style.cssText = `
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0,0,0,0.5);
                display: flex;
                justify-content: center;
                align-items: center;
                z-index: 10000;
            `;
            loadingOverlay.innerHTML = `
                <div style="
                    background: white;
                    padding: 32px;
                    border-radius: 12px;
                    text-align: center;
                    box-shadow: 0 4px 20px rgba(0,0,0,0.15);
                ">
                    <div style="font-size: 48px; margin-bottom: 16px;">⏳</div>
                    <div style="font-weight: 600; margin-bottom: 8px;">Generazione PDF in corso...</div>
                    <div style="color: #8E8E93;">Attendere prego</div>
                </div>
            `;
            document.body.appendChild(loadingOverlay);
        } else {
            loadingOverlay.style.display = 'flex';
        }
    } else {
        if (loadingOverlay) {
            loadingOverlay.style.display = 'none';
        }
    }
}

function showSuccess(message) {
    showNotification(message, 'success');
}

function showError(message) {
    showNotification(message, 'error');
}

function showNotification(message, type) {
    const notification = document.createElement('div');
    notification.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        background: ${type === 'success' ? '#34C759' : '#FF3B30'};
        color: white;
        padding: 16px 20px;
        border-radius: 12px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.15);
        z-index: 10001;
        font-weight: 500;
        max-width: 400px;
        animation: slideIn 0.3s ease;
    `;
    notification.textContent = message;
    document.body.appendChild(notification);
    
    setTimeout(() => {
        if (notification.parentElement) {
            notification.remove();
        }
    }, 5000);
}

// Add CSS animation
const style = document.createElement('style');
style.textContent = `
    @keyframes slideIn {
        from {
            transform: translateX(100%);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }
`;
document.head.appendChild(style);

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
    </script>

<?php require_once '../templates/footer.php'; ?> 