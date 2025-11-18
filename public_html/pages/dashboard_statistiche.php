<?php
/**
 * Dashboard Statistiche - Auto Demolition Management System
 * 
 * Report, analisi dati e statistiche operative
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

// Fetch statistics data
$total_vehicles = db_get_value("SELECT COUNT(*) FROM veicoli");
$total_cer_records = db_get_value("SELECT COUNT(*) FROM bonifiche");
$total_materials = db_get_value("SELECT COUNT(*) FROM materiali");
$total_reports = db_get_value("SELECT COUNT(*) FROM documenti");
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statistiche - <?= APP_NAME ?></title>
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

        .page-header {
            margin-bottom: 2rem;
        }

        .dashboard-title {
            font-size: 2rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .page-subtitle {
            color: var(--gray-600);
            font-size: 1.125rem;
        }

        /* Stats Section */
        .stats-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            margin-bottom: 2rem;
            border: 2px solid var(--info-color);
        }

        .stats-section h2 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--info-color);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .stats-grid-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
        }

        .stat-card {
            background: linear-gradient(135deg, var(--info-color), #2563eb);
            color: var(--white);
            padding: 1.5rem;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            font-size: 0.9rem;
            opacity: 0.9;
        }

        /* Info Section */
        .info-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            margin-bottom: 2rem;
            border-left: 4px solid var(--info-color);
        }

        .info-section h2 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .info-section p {
            color: var(--gray-600);
            margin-bottom: 1rem;
            line-height: 1.7;
        }

        .info-highlight {
            background: linear-gradient(135deg, var(--info-color), #2563eb);
            color: var(--white);
            padding: 1rem;
            border-radius: 10px;
            margin: 1rem 0;
            font-weight: 600;
        }

        .info-features {
            list-style: none;
            margin-top: 1rem;
        }

        .info-features li {
            padding: 0.5rem 0;
            color: var(--gray-700);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-features li::before {
            content: '✓';
            color: var(--info-color);
            font-weight: bold;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 2rem;
        }

        .stats-card {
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

        .stats-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            border-color: var(--info-color);
        }

        .stats-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--info-color), #2563eb);
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }

        .stats-card:hover::before {
            transform: scaleX(1);
        }

        .card-icon {
            width: 70px;
            height: 70px;
            border-radius: 16px;
            background: var(--info-color);
            color: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            margin-bottom: 1.5rem;
            transition: all 0.3s ease;
        }

        .stats-card:hover .card-icon {
            transform: scale(1.1);
        }

        .card-content {
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .card-title {
            font-size: 1.375rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.75rem;
        }

        .card-description {
            color: var(--gray-600);
            font-size: 0.95rem;
            line-height: 1.6;
            margin-bottom: 1rem;
        }

        .card-features {
            margin-bottom: 1.5rem;
            flex: 1;
        }

        .feature-list {
            list-style: none;
            padding: 0;
        }

        .feature-item {
            padding: 0.25rem 0;
            color: var(--gray-700);
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .feature-item::before {
            content: '•';
            color: var(--info-color);
            font-weight: bold;
        }

        .card-button {
            background: var(--info-color);
            color: var(--white);
            padding: 0.875rem 1.5rem;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            margin-top: auto;
        }

        .stats-card:hover .card-button {
            background: #2563eb;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }

        .card-badge {
            position: absolute;
            top: 1.5rem;
            right: 1.5rem;
            background: var(--info-color);
            color: var(--white);
            padding: 0.375rem 0.875rem;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-button {
            position: absolute;
            top: 1.5rem;
            right: 4rem;
            background: var(--gray-100);
            color: var(--gray-600);
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            cursor: pointer;
            transition: all 0.2s;
            border: 1px solid var(--gray-200);
        }

        .info-button:hover {
            background: var(--info-color);
            color: var(--white);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }
            
            .stats-card {
                min-height: 250px;
                padding: 1.5rem;
            }
            
            .card-icon {
                width: 60px;
                height: 60px;
                font-size: 1.5rem;
                margin-bottom: 1rem;
            }
            
            .card-title {
                font-size: 1.25rem;
            }
            
            .card-description {
                font-size: 0.9rem;
            }

            .stats-grid-overview {
                grid-template-columns: repeat(2, 1fr);
            }

            .info-button {
                right: 3rem;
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
                <div class="page-title">Statistiche</div>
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
        <div class="page-header">
            <h1 class="dashboard-title">
                <i class="fas fa-chart-line"></i>
                Area Statistiche
            </h1>
            <p class="page-subtitle">Report, analisi dati e statistiche operative del sistema</p>
        </div>

        <!-- Panoramica Sistema -->
        <div class="stats-section">
            <h2>
                <i class="fas fa-chart-pie"></i>
                Panoramica Sistema
            </h2>
            <div class="stats-grid-overview">
                <div class="stat-card">
                    <div class="stat-number"><?= number_format($total_vehicles) ?></div>
                    <div class="stat-label">Veicoli Totali</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?= number_format($total_cer_records) ?></div>
                    <div class="stat-label">Bonifiche</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?= number_format($total_materials) ?></div>
                    <div class="stat-label">Materiali</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?= number_format($total_reports) ?></div>
                    <div class="stat-label">Documenti</div>
                </div>
            </div>
        </div>

        <div class="stats-grid">
            <!-- Reportistica Generale -->
            <a href="reportistica.php" class="stats-card">
                <div class="card-badge">REPORT</div>
                <div class="info-button" onclick="showInfo('reportistica')">i</div>
                <div class="card-icon">
                    <i class="fas fa-chart-bar"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Reportistica Generale</h3>
                    <p class="card-description">Genera report dettagliati su veicoli, bonifiche, materiali e attività operative.</p>
                    <div class="card-features">
                        <ul class="feature-list">
                            <li class="feature-item">Report veicoli processati</li>
                            <li class="feature-item">Analisi bonifiche per periodo</li>
                            <li class="feature-item">Statistiche materiali utilizzati</li>
                            <li class="feature-item">Performance operative</li>
                        </ul>
                    </div>
                    <div class="card-button">
                        <i class="fas fa-file-alt"></i>
                        Visualizza Report
                    </div>
                </div>
            </a>

            <!-- Statistiche Veicoli -->
            <a href="statistiche_veicoli.php" class="stats-card">
                <div class="card-badge">VEICOLI</div>
                <div class="info-button" onclick="showInfo('veicoli')">i</div>
                <div class="card-icon">
                    <i class="fas fa-car"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Statistiche Veicoli</h3>
                    <p class="card-description">Analisi dettagliata sui veicoli processati, tempi di lavorazione e stati.</p>
                    <div class="card-features">
                        <ul class="feature-list">
                            <li class="feature-item">Veicoli per marca e modello</li>
                            <li class="feature-item">Tempi medi di lavorazione</li>
                            <li class="feature-item">Stati di avanzamento</li>
                            <li class="feature-item">Trend temporali</li>
                        </ul>
                    </div>
                    <div class="card-button">
                        <i class="fas fa-chart-pie"></i>
                        Analizza Veicoli
                    </div>
                </div>
            </a>

            <!-- Statistiche Materiali -->
            <a href="statistiche_materiali.php" class="stats-card">
                <div class="card-badge">MATERIALI</div>
                <div class="info-button" onclick="showInfo('materiali')">i</div>
                <div class="card-icon">
                    <i class="fas fa-boxes"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Statistiche Materiali</h3>
                    <p class="card-description">Monitoraggio stock, uscite, serbatoi e trend dei materiali utilizzati.</p>
                    <div class="card-features">
                        <ul class="feature-list">
                            <li class="feature-item">Consumo materiali per periodo</li>
                            <li class="feature-item">Livelli stock e riordini</li>
                            <li class="feature-item">Monitoraggio serbatoi</li>
                            <li class="feature-item">Analisi costi materiali</li>
                        </ul>
                    </div>
                    <div class="card-button">
                        <i class="fas fa-chart-area"></i>
                        Monitora Materiali
                    </div>
                </div>
            </a>

            <!-- Statistiche CER -->
            <a href="statistiche_cer.php" class="stats-card">
                <div class="card-badge">CER</div>
                <div class="info-button" onclick="showInfo('cer')">i</div>
                <div class="card-icon">
                    <i class="fas fa-recycle"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Statistiche CER</h3>
                    <p class="card-description">Analisi dei codici CER utilizzati, bonifiche e conformità normative.</p>
                    <div class="card-features">
                        <ul class="feature-list">
                            <li class="feature-item">Codici CER più utilizzati</li>
                            <li class="feature-item">Conformità normative</li>
                            <li class="feature-item">Bonifiche per categoria</li>
                            <li class="feature-item">Report ambientali</li>
                        </ul>
                    </div>
                    <div class="card-button">
                        <i class="fas fa-chart-line"></i>
                        Analizza CER
                    </div>
                </div>
            </a>

            <!-- Statistiche Dipendenti -->
            <a href="statistiche_dipendenti.php" class="stats-card">
                <div class="card-badge">PERSONALE</div>
                <div class="info-button" onclick="showInfo('dipendenti')">i</div>
                <div class="card-icon">
                    <i class="fas fa-users"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Statistiche Dipendenti</h3>
                    <p class="card-description">Presenze, produttività e performance del personale operativo.</p>
                    <div class="card-features">
                        <ul class="feature-list">
                            <li class="feature-item">Presenze e ore lavorate</li>
                            <li class="feature-item">Produttività per dipendente</li>
                            <li class="feature-item">Turni e permessi</li>
                            <li class="feature-item">Performance KPI</li>
                        </ul>
                    </div>
                    <div class="card-button">
                        <i class="fas fa-user-chart"></i>
                        Analizza Personale
                    </div>
                </div>
            </a>

            <!-- Export Dati -->
            <a href="export_dati.php" class="stats-card">
                <div class="card-badge">EXPORT</div>
                <div class="info-button" onclick="showInfo('export')">i</div>
                <div class="card-icon">
                    <i class="fas fa-download"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Export Dati</h3>
                    <p class="card-description">Esporta dati in formato Excel, CSV o PDF per analisi esterne.</p>
                    <div class="card-features">
                        <ul class="feature-list">
                            <li class="feature-item">Export Excel con formattazione</li>
                            <li class="feature-item">File CSV per analisi</li>
                            <li class="feature-item">Report PDF professionali</li>
                            <li class="feature-item">Archiviazione automatica</li>
                        </ul>
                    </div>
                    <div class="card-button">
                        <i class="fas fa-file-export"></i>
                        Esporta Dati
                    </div>
                </div>
            </a>
        </div>
    </div>

    <script>
        // Hover effects per stats cards
        document.addEventListener('DOMContentLoaded', function() {
            const statsCards = document.querySelectorAll('.stats-card');
            statsCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-4px)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });

        // Info button tooltips
        function showInfo(type) {
            const infoMessages = {
                'reportistica': 'Genera report completi su tutte le attività operative del sistema',
                'veicoli': 'Analizza i veicoli processati con statistiche dettagliate',
                'materiali': 'Monitora l\'utilizzo e lo stock dei materiali',
                'cer': 'Analizza i codici CER e la conformità ambientale',
                'dipendenti': 'Valuta performance e presenze del personale',
                'export': 'Esporta dati in vari formati per analisi esterne'
            };
            
            alert(infoMessages[type] || 'Informazioni non disponibili');
        }
    </script>
</body>
</html> 