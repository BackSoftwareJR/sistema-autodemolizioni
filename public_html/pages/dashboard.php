<?php
/**
 * Dashboard page for the Auto Demolition Management System
 * 
 * Provides access to all microservices
 */

// Include only necessary functions, not complete header
require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application
init_app();

// Require login
if (!is_logged_in()) {
    redirect('pages/login.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?= APP_NAME ?></title>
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

        /* Header personalizzato */
        .dashboard-header {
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
            margin-bottom: 2rem;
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

        /* Workflow Section */
        .workflow-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            margin-bottom: 2rem;
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .section-description {
            color: var(--gray-600);
            margin-bottom: 2rem;
        }

        .workflow-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
        }

        .workflow-item {
            background: var(--white);
            border: 2px solid var(--gray-200);
            border-radius: 12px;
            padding: 1.5rem;
            transition: all 0.3s;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
            position: relative;
        }

        .workflow-item:hover {
            border-color: var(--primary-color);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.15);
            transform: translateY(-2px);
        }

        .workflow-item.featured {
            background: linear-gradient(135deg, #f0fdf4, #ecfdf5);
            border-color: var(--success-color);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.15);
        }

        .workflow-item.featured:hover {
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.25);
        }

        .workflow-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .workflow-number {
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
            transition: all 0.3s;
        }

        .workflow-item.featured .workflow-icon {
            background: var(--success-color);
            color: var(--white);
        }

        .workflow-content {
            flex: 1;
        }

        .workflow-title {
            font-weight: 600;
            font-size: 1.125rem;
            margin-bottom: 0.5rem;
            color: var(--gray-800);
        }

        .workflow-description {
            font-size: 0.875rem;
            color: var(--gray-600);
            margin-bottom: 1rem;
        }

        .workflow-button {
            background: var(--primary-color);
            color: var(--white);
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 500;
            font-size: 0.875rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }

        .workflow-button:hover {
            background: var(--primary-dark);
            color: var(--white);
            transform: translateY(-1px);
        }

        .workflow-item.featured .workflow-button {
            background: var(--success-color);
        }

        .workflow-item.featured .workflow-button:hover {
            background: #059669;
        }

        .workflow-badge {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: var(--success-color);
            color: var(--white);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        /* Admin Section */
        .admin-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            margin-bottom: 2rem;
        }

        .admin-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
        }

        .admin-item {
            background: var(--white);
            border: 2px solid var(--gray-200);
            border-radius: 12px;
            padding: 1.5rem;
            text-align: center;
            transition: all 0.3s;
            text-decoration: none;
            color: inherit;
            position: relative;
        }

        .admin-item:hover {
            border-color: var(--primary-color);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.15);
            transform: translateY(-2px);
        }

        .admin-item.border-success {
            border-color: var(--success-color);
            background: linear-gradient(135deg, #f0fdf4, #ecfdf5);
        }

        .admin-item.border-warning {
            border-color: var(--warning-color);
            background: linear-gradient(135deg, #fffbeb, #fef3c7);
        }

        .admin-icon {
            width: 64px;
            height: 64px;
            border-radius: 16px;
            background: var(--gray-100);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--primary-color);
            margin: 0 auto 1rem;
            transition: all 0.3s;
        }

        .admin-item.border-success .admin-icon {
            background: var(--success-color);
            color: var(--white);
        }

        .admin-item.border-warning .admin-icon {
            background: var(--warning-color);
            color: var(--white);
        }

        .admin-title {
            font-weight: 600;
            font-size: 1.125rem;
            margin-bottom: 0.5rem;
            color: var(--gray-800);
        }

        .admin-description {
            font-size: 0.875rem;
            color: var(--gray-600);
            margin-bottom: 1rem;
        }

        .admin-button {
            background: var(--primary-color);
            color: var(--white);
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 500;
            font-size: 0.875rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }

        .admin-button:hover {
            background: var(--primary-dark);
            color: var(--white);
            transform: translateY(-1px);
        }

        .admin-item.border-success .admin-button {
            background: var(--success-color);
        }

        .admin-item.border-success .admin-button:hover {
            background: #059669;
        }

        .admin-item.border-warning .admin-button {
            background: var(--warning-color);
            color: var(--gray-800);
        }

        .admin-item.border-warning .admin-button:hover {
            background: #d97706;
            color: var(--white);
        }

        .admin-badge {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: var(--primary-color);
            color: var(--white);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .admin-item.border-success .admin-badge {
            background: var(--success-color);
        }

        .admin-item.border-warning .admin-badge {
            background: var(--warning-color);
            color: var(--gray-800);
        }

        /* Main Dashboard Grid */
        .dashboard-main-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 2rem;
            margin-top: 2rem;
        }

        .dashboard-box {
            background: var(--white);
            border: 2px solid var(--gray-200);
            border-radius: 16px;
            padding: 2rem;
            text-decoration: none;
            color: inherit;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            min-height: 280px;
        }

        .dashboard-box:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            border-color: var(--primary-color);
        }

        .dashboard-box::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }

        .dashboard-box:hover::before {
            transform: scaleX(1);
        }

        .box-icon {
            width: 80px;
            height: 80px;
            border-radius: 20px;
            background: var(--gray-100);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: var(--primary-color);
            margin-bottom: 1.5rem;
            transition: all 0.3s ease;
        }

        .dashboard-box:hover .box-icon {
            transform: scale(1.1);
            background: var(--primary-color);
            color: var(--white);
        }

        .box-content {
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .box-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.75rem;
        }

        .box-description {
            color: var(--gray-600);
            font-size: 1rem;
            line-height: 1.6;
            margin-bottom: 1.5rem;
            flex: 1;
        }

        .box-button {
            background: var(--primary-color);
            color: var(--white);
            padding: 1rem 1.5rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            transition: all 0.3s ease;
            margin-top: auto;
        }

        .dashboard-box:hover .box-button {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3);
        }

        .box-badge {
            position: absolute;
            top: 1.5rem;
            right: 1.5rem;
            background: var(--primary-color);
            color: var(--white);
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Box specific styles */
        .segreteria-box {
            border-color: var(--success-color);
        }

        .segreteria-box:hover {
            border-color: var(--success-color);
            box-shadow: 0 8px 25px rgba(16, 185, 129, 0.2);
        }

        .segreteria-box .box-icon {
            background: var(--success-color);
            color: var(--white);
        }

        .segreteria-box .box-button {
            background: var(--success-color);
        }

        .segreteria-box:hover .box-button {
            background: #059669;
        }

        .segreteria-box .box-badge {
            background: var(--success-color);
        }

        .amministrazione-box {
            border-color: var(--warning-color);
        }

        .amministrazione-box:hover {
            border-color: var(--warning-color);
            box-shadow: 0 8px 25px rgba(245, 158, 11, 0.2);
        }

        .amministrazione-box .box-icon {
            background: var(--warning-color);
            color: var(--white);
        }

        .amministrazione-box .box-button {
            background: var(--warning-color);
            color: var(--gray-800);
        }

        .amministrazione-box:hover .box-button {
            background: #d97706;
            color: var(--white);
        }

        .amministrazione-box .box-badge {
            background: var(--warning-color);
            color: var(--gray-800);
        }

        .statistiche-box {
            border-color: var(--info-color);
        }

        .statistiche-box:hover {
            border-color: var(--info-color);
            box-shadow: 0 8px 25px rgba(59, 130, 246, 0.2);
        }

        .statistiche-box .box-icon {
            background: var(--info-color);
            color: var(--white);
        }

        .statistiche-box .box-button {
            background: var(--info-color);
        }

        .statistiche-box:hover .box-button {
            background: #2563eb;
        }

        .statistiche-box .box-badge {
            background: var(--info-color);
        }

        .materiali-box {
            border-color: var(--danger-color);
        }

        .materiali-box:hover {
            border-color: var(--danger-color);
            box-shadow: 0 8px 25px rgba(239, 68, 68, 0.2);
        }

        .materiali-box .box-icon {
            background: var(--danger-color);
            color: var(--white);
        }

        .materiali-box .box-button {
            background: var(--danger-color);
        }

        .materiali-box:hover .box-button {
            background: #dc2626;
        }

        .materiali-box .box-badge {
            background: var(--danger-color);
        }

        .dipendenti-box {
            border-color: var(--secondary-color);
        }

        .dipendenti-box:hover {
            border-color: var(--secondary-color);
            box-shadow: 0 8px 25px rgba(139, 92, 246, 0.2);
        }

        .dipendenti-box .box-icon {
            background: var(--secondary-color);
            color: var(--white);
        }

        .dipendenti-box .box-button {
            background: var(--secondary-color);
        }

        .dipendenti-box:hover .box-button {
            background: #7c3aed;
        }

        .dipendenti-box .box-badge {
            background: var(--secondary-color);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .public-request-content {
                flex-direction: column;
                text-align: center;
            }
            
            .dashboard-main-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }
            
            .dashboard-box {
                min-height: 250px;
                padding: 1.5rem;
            }
            
            .box-icon {
                width: 60px;
                height: 60px;
                font-size: 1.5rem;
                margin-bottom: 1rem;
            }
            
            .box-title {
                font-size: 1.25rem;
            }
            
            .box-description {
                font-size: 0.9rem;
            }
            
            .box-button {
                padding: 0.875rem 1.25rem;
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <!-- Header personalizzato -->
    <header class="dashboard-header">
        <div class="header-content">
            <div class="header-left">
                <div class="logo">
                    <i class="fas fa-car-crash"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">Dashboard</div>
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
        <div class="dashboard-header">
            <h1 class="dashboard-title">
                Buongiorno, <span class="gradient-name"><?= $_SESSION['nome'] ?? 'Utente' ?></span>
                <i class="fas fa-tachometer-alt"></i>
            </h1>
            <p class="dashboard-subtitle">Benvenuto nel sistema di gestione autodemolizioni. Accedi alle diverse aree di lavoro tramite i box sottostanti.</p>
        </div>


        <!-- Main Dashboard Grid -->
        <div class="dashboard-main-grid">
            <!-- Box 1: Segreteria -->
            <a href="<?php echo BASE_URL; ?>/pages/dashboard_segreteria.php" class="dashboard-box segreteria-box">
                <div class="box-icon">
                    <i class="fas fa-clipboard-list"></i>
                </div>
                <div class="box-content">
                    <h3 class="box-title">Segreteria</h3>
                    <p class="box-description">Gestione registrazioni veicoli, documenti e flussi di lavoro amministrativi</p>
                    <div class="box-button">
                        <i class="fas fa-arrow-right"></i>
                        Accedi alla Segreteria
                    </div>
                </div>
                <div class="box-badge">PRINCIPALE</div>
            </a>

            <!-- Box 2: Amministrazione -->
            <a href="<?php echo BASE_URL; ?>/pages/dashboard_amministrazione.php" class="dashboard-box amministrazione-box">
                <div class="box-icon">
                    <i class="fas fa-cogs"></i>
                </div>
                <div class="box-content">
                    <h3 class="box-title">Amministrazione</h3>
                    <p class="box-description">Configurazioni, report, documenti e gestione utenti del sistema</p>
                    <div class="box-button">
                        <i class="fas fa-arrow-right"></i>
                        Accedi all'Amministrazione
                    </div>
                </div>
                <div class="box-badge">ADMIN</div>
            </a>

            <!-- Box 3: Statistiche -->
            <a href="<?php echo BASE_URL; ?>/pages/dashboard_statistiche.php" class="dashboard-box statistiche-box">
                <div class="box-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="box-content">
                    <h3 class="box-title">Statistiche</h3>
                    <p class="box-description">Report, analisi dati e statistiche operative del sistema</p>
                    <div class="box-button">
                        <i class="fas fa-arrow-right"></i>
                        Visualizza Statistiche
                    </div>
                </div>
                <div class="box-badge">ANALISI</div>
            </a>

            <!-- Box 4: Gestione Materiale e Servizi -->
            <a href="<?php echo BASE_URL; ?>/pages/dashboard_materiali.php" class="dashboard-box materiali-box">
                <div class="box-icon">
                    <i class="fas fa-tools"></i>
                </div>
                <div class="box-content">
                    <h3 class="box-title">Gestione Materiale e Servizi</h3>
                    <p class="box-description">Stock, uscite, serbatoi e monitoraggio materiali</p>
                    <div class="box-button">
                        <i class="fas fa-arrow-right"></i>
                        Gestisci Materiali
                    </div>
                </div>
                <div class="box-badge">MATERIALI</div>
            </a>

            <!-- Box 5: Dipendenti -->
            <a href="<?php echo BASE_URL; ?>/pages/dashboard_dipendenti.php" class="dashboard-box dipendenti-box">
                <div class="box-icon">
                    <i class="fas fa-users"></i>
                </div>
                <div class="box-content">
                    <h3 class="box-title">Dipendenti</h3>
                    <p class="box-description">Gestione presenze, turni e attività del personale</p>
                    <div class="box-button">
                        <i class="fas fa-arrow-right"></i>
                        Gestisci Dipendenti
                    </div>
                </div>
                <div class="box-badge">PERSONALE</div>
            </a>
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

        // Hover effects per dashboard boxes
        document.addEventListener('DOMContentLoaded', function() {
            const dashboardBoxes = document.querySelectorAll('.dashboard-box');
            dashboardBoxes.forEach(box => {
                box.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-4px)';
                });
                
                box.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });
    </script>
</body>
</html>
