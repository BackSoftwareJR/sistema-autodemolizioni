<?php
/**
 * Dashboard Amministrazione - Auto Demolition Management System
 * 
 * Gestione configurazioni, report, documenti e utenti
 */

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

// Controllo accesso amministratore
if ($_SESSION['ruolo'] !== 'amministratore') {
    redirect('pages/dashboard.php');
    exit;
}

// Fetch statistics
$total_users = db_get_value("SELECT COUNT(*) FROM utenti");
$total_vehicles = db_get_value("SELECT COUNT(*) FROM veicoli");
$total_cer_records = db_get_value("SELECT COUNT(*) FROM bonifiche");
$pending_documents = db_get_value("SELECT COUNT(*) FROM documenti_archivio WHERE stato = 'in_attesa'");
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Amministrazione - <?= APP_NAME ?></title>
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
            --purple-color: #a855f7;
            --teal-color: #14b8a6;
            --orange-color: #f97316;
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
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, var(--light-bg) 0%, #e0e7ff 100%);
            color: var(--gray-800);
            line-height: 1.6;
            min-height: 100vh;
        }

        /* Header */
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

        /* Main Content */
        .main-content {
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Dashboard Title */
        .dashboard-title {
            font-size: 2.5rem;
            font-weight: 800;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .dashboard-subtitle {
            color: var(--gray-600);
            font-size: 1.25rem;
            margin-bottom: 3rem;
        }

        /* Stats Section */
        .stats-section {
            background: var(--white);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            margin-bottom: 3rem;
            border: 1px solid var(--gray-200);
        }

        .stats-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
        }

        .stat-card {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: var(--white);
            padding: 1.5rem;
            border-radius: 16px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .stat-card:nth-child(2) {
            background: linear-gradient(135deg, var(--success-color), var(--teal-color));
        }

        .stat-card:nth-child(3) {
            background: linear-gradient(135deg, var(--warning-color), var(--orange-color));
        }

        .stat-card:nth-child(4) {
            background: linear-gradient(135deg, var(--danger-color), var(--purple-color));
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            font-size: 0.9rem;
            opacity: 0.9;
            font-weight: 500;
        }

        /* Hero Section */
        .hero-section {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: var(--white);
            border-radius: 20px;
            padding: 3rem;
            margin-bottom: 3rem;
            position: relative;
            overflow: hidden;
        }

        .hero-section::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: float 6s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(180deg); }
        }

        .hero-content {
            position: relative;
            z-index: 2;
        }

        .hero-title {
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 1rem;
        }

        .hero-description {
            font-size: 1.125rem;
            opacity: 0.9;
            margin-bottom: 2rem;
            max-width: 600px;
        }

        .hero-features {
            display: flex;
            gap: 2rem;
            flex-wrap: wrap;
        }

        .hero-feature {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 500;
        }

        .hero-feature i {
            background: rgba(255,255,255,0.2);
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .quick-action-card {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 2px solid transparent;
            transition: all 0.3s ease;
            text-decoration: none;
            color: inherit;
            position: relative;
            overflow: hidden;
        }

        .quick-action-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-xl);
        }

        .quick-action-card.users {
            border-color: var(--success-color);
        }

        .quick-action-card.users:hover {
            background: linear-gradient(135deg, var(--success-color), var(--teal-color));
            color: var(--white);
        }

        .quick-action-card.cer {
            border-color: var(--warning-color);
        }

        .quick-action-card.cer:hover {
            background: linear-gradient(135deg, var(--warning-color), var(--orange-color));
            color: var(--white);
        }

        .quick-action-icon {
            width: 80px;
            height: 80px;
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin-bottom: 1.5rem;
            transition: all 0.3s ease;
        }

        .quick-action-card.users .quick-action-icon {
            background: var(--success-color);
            color: var(--white);
        }

        .quick-action-card.cer .quick-action-icon {
            background: var(--warning-color);
            color: var(--white);
        }

        .quick-action-title {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }

        .quick-action-description {
            color: var(--gray-600);
            margin-bottom: 1.5rem;
            line-height: 1.6;
        }

        .quick-action-button {
            background: var(--gray-100);
            color: var(--gray-700);
            padding: 0.875rem 1.5rem;
            border-radius: 10px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
        }

        .quick-action-card:hover .quick-action-button {
            background: rgba(255,255,255,0.2);
            color: var(--white);
        }

        /* Tools Grid */
        .tools-section {
            margin-bottom: 3rem;
        }

        .tools-title {
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .tools-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1.5rem;
        }

        .tool-card {
            background: var(--white);
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-200);
            transition: all 0.3s ease;
            text-decoration: none;
            color: inherit;
            position: relative;
        }

        .tool-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-color);
        }

        .tool-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .tool-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            color: var(--white);
        }

        .tool-card:nth-child(1) .tool-icon { background: var(--info-color); }
        .tool-card:nth-child(2) .tool-icon { background: var(--purple-color); }
        .tool-card:nth-child(3) .tool-icon { background: var(--teal-color); }
        .tool-card:nth-child(4) .tool-icon { background: var(--orange-color); }

        .tool-title {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--gray-800);
        }

        .tool-description {
            color: var(--gray-600);
            font-size: 0.9rem;
            line-height: 1.5;
        }

        /* Info Section */
        .info-section {
            background: linear-gradient(135deg, var(--gray-100), var(--gray-200));
            border-radius: 20px;
            padding: 2rem;
            border: 1px solid var(--gray-300);
        }

        .info-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .info-highlight {
            background: var(--warning-color);
            color: var(--white);
            padding: 1rem 1.5rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .info-features {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: var(--gray-700);
            font-weight: 500;
        }

        .feature-item i {
            color: var(--success-color);
            font-size: 1.1rem;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .quick-actions {
                grid-template-columns: 1fr;
            }
            
            .hero-features {
                flex-direction: column;
                gap: 1rem;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .dashboard-title {
                font-size: 2rem;
            }
            
            .hero-section {
                padding: 2rem;
            }
            
            .hero-title {
                font-size: 2rem;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .tools-grid {
                grid-template-columns: 1fr;
            }
            
            .info-features {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .stat-number {
                font-size: 2rem;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="segreteria-header">
        <div class="header-content">
            <div class="header-left">
                <div class="logo">
                    <i class="fas fa-car-crash"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">Amministrazione</div>
            </div>
            
            <div class="header-right">
                <a href="dashboard.php" class="back-button">
                    <i class="fas fa-arrow-left"></i>
                    Torna alla Dashboard
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <div class="main-content">
        <h1 class="dashboard-title">
            <i class="fas fa-cogs"></i>
            Area Amministrazione
        </h1>
        <p class="dashboard-subtitle">Gestisci configurazioni, report, documenti e utenti del sistema con strumenti avanzati</p>

        <!-- Stats Section -->
        <div class="stats-section">
            <h2 class="stats-title">
                <i class="fas fa-chart-line"></i>
                Panoramica Sistema
            </h2>
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-number"><?= $total_users ?></div>
                    <div class="stat-label">Utenti Registrati</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?= $total_vehicles ?></div>
                    <div class="stat-label">Veicoli Gestiti</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?= $total_cer_records ?></div>
                    <div class="stat-label">Bonifiche CER</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?= $pending_documents ?></div>
                    <div class="stat-label">Documenti in Attesa</div>
                </div>
            </div>
        </div>

        <!-- Hero Section -->
        <div class="hero-section">
            <div class="hero-content">
                <h2 class="hero-title">Gestione Completa del Sistema</h2>
                <p class="hero-description">
                    Accedi a tutti gli strumenti amministrativi per controllare utenti, configurare parametri CER, 
                    generare report dettagliati e gestire la documentazione del sistema.
                </p>
                <div class="hero-features">
                    <div class="hero-feature">
                        <i class="fas fa-shield-alt"></i>
                        <span>Controllo Accessi</span>
                    </div>
                    <div class="hero-feature">
                        <i class="fas fa-chart-bar"></i>
                        <span>Reportistica Avanzata</span>
                    </div>
                    <div class="hero-feature">
                        <i class="fas fa-cogs"></i>
                        <span>Configurazioni Sistema</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="gestione_utenti.php" class="quick-action-card users">
                <div class="quick-action-icon">
                    <i class="fas fa-users-cog"></i>
                </div>
                <h3 class="quick-action-title">Gestione Utenti</h3>
                <p class="quick-action-description">
                    Crea, modifica e gestisci gli utenti del sistema. Controlla permessi, ruoli e accessi.
                    Monitora le attività e gestisci la sicurezza.
                </p>
                <div class="quick-action-button">
                    <i class="fas fa-user-edit"></i>
                    Gestisci Utenti
                </div>
            </a>

            <a href="admin_cer_dashboard.php" class="quick-action-card cer">
                <div class="quick-action-icon">
                    <i class="fas fa-recycle"></i>
                </div>
                <h3 class="quick-action-title">Configurazione CER</h3>
                <p class="quick-action-description">
                    Gestisci codici CER, configurazioni e parametri per la bonifica automatica.
                    Personalizza i processi di smaltimento e tracciabilità.
                </p>
                <div class="quick-action-button">
                    <i class="fas fa-tools"></i>
                    Configura CER
                </div>
            </a>
        </div>

        <!-- Tools Section -->
        <div class="tools-section">
            <h2 class="tools-title">
                <i class="fas fa-toolbox"></i>
                Strumenti Amministrativi
            </h2>
            <div class="tools-grid">
                <a href="reportistica.php" class="tool-card">
                    <div class="tool-header">
                        <div class="tool-icon">
                            <i class="fas fa-chart-bar"></i>
                        </div>
                        <h3 class="tool-title">Reportistica</h3>
                    </div>
                    <p class="tool-description">Genera report dettagliati, statistiche e analisi dei dati operativi del sistema.</p>
                </a>

                <a href="documenti.php" class="tool-card">
                    <div class="tool-header">
                        <div class="tool-icon">
                            <i class="fas fa-file-alt"></i>
                        </div>
                        <h3 class="tool-title">Gestione Documenti</h3>
                    </div>
                    <p class="tool-description">Gestisci documenti, protocollo e archiviazione digitale dei file del sistema.</p>
                </a>

                <a href="dashboard_segretaria_cer.php" class="tool-card">
                    <div class="tool-header">
                        <div class="tool-icon">
                            <i class="fas fa-clipboard-list"></i>
                        </div>
                        <h3 class="tool-title">Registro CER Segretaria</h3>
                    </div>
                    <p class="tool-description">Dashboard segretaria con export PDF per la gestione dei registri CER.</p>
                </a>

                <a href="configurazioni.php" class="tool-card">
                    <div class="tool-header">
                        <div class="tool-icon">
                            <i class="fas fa-sliders-h"></i>
                        </div>
                        <h3 class="tool-title">Configurazioni Sistema</h3>
                    </div>
                    <p class="tool-description">Impostazioni generali, parametri e configurazioni avanzate del sistema.</p>
                </a>
            </div>
        </div>

        <!-- Info Section -->
        <div class="info-section">
            <h2 class="info-title">
                <i class="fas fa-info-circle"></i>
                Informazioni Area Amministrativa
            </h2>
            <div class="info-highlight">
                <i class="fas fa-exclamation-triangle"></i>
                Accesso riservato agli amministratori del sistema
            </div>
            <div class="info-features">
                <div class="feature-item">
                    <i class="fas fa-check-circle"></i>
                    <span>Gestione completa degli utenti e permessi</span>
                </div>
                <div class="feature-item">
                    <i class="fas fa-check-circle"></i>
                    <span>Configurazione parametri CER e bonifiche</span>
                </div>
                <div class="feature-item">
                    <i class="fas fa-check-circle"></i>
                    <span>Reportistica avanzata e analisi dati</span>
                </div>
                <div class="feature-item">
                    <i class="fas fa-check-circle"></i>
                    <span>Gestione documenti e archiviazione</span>
                </div>
                <div class="feature-item">
                    <i class="fas fa-check-circle"></i>
                    <span>Monitoraggio performance sistema</span>
                </div>
                <div class="feature-item">
                    <i class="fas fa-check-circle"></i>
                    <span>Configurazioni avanzate e personalizzazioni</span>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Animazioni e interazioni
        document.addEventListener('DOMContentLoaded', function() {
            // Animazione cards al caricamento
            const cards = document.querySelectorAll('.tool-card, .quick-action-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    card.style.transition = 'all 0.5s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });

            // Hover effects migliorati
            const interactiveElements = document.querySelectorAll('.tool-card, .quick-action-card, .stat-card');
            interactiveElements.forEach(element => {
                element.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-4px) scale(1.02)';
                });
                
                element.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0) scale(1)';
                });
            });
        });
    </script>
</body>
</html> 