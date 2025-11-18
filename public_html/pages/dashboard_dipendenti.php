<?php
/**
 * Dashboard Dipendenti - Auto Demolition Management System
 * 
 * Gestione presenze, turni e attività del personale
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
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestione Dipendenti - <?= APP_NAME ?></title>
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

        .page-title {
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

        /* Employees Grid */
        .employees-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
        }

        .employee-card {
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
            min-height: 250px;
        }

        .employee-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            border-color: var(--secondary-color);
        }

        .employee-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--secondary-color), #7c3aed);
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }

        .employee-card:hover::before {
            transform: scaleX(1);
        }

        .card-icon {
            width: 70px;
            height: 70px;
            border-radius: 16px;
            background: var(--secondary-color);
            color: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            margin-bottom: 1.5rem;
            transition: all 0.3s ease;
        }

        .employee-card:hover .card-icon {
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
            margin-bottom: 1.5rem;
            flex: 1;
        }

        .card-button {
            background: var(--secondary-color);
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

        .employee-card:hover .card-button {
            background: #7c3aed;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(139, 92, 246, 0.3);
        }

        .card-badge {
            position: absolute;
            top: 1.5rem;
            right: 1.5rem;
            background: var(--secondary-color);
            color: var(--white);
            padding: 0.375rem 0.875rem;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .employees-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }
            
            .employee-card {
                min-height: 220px;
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
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="dashboard-header">
        <div class="header-content">
            <div class="header-left">
                <div class="logo">
                    <i class="fas fa-car-crash"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">Gestione Dipendenti</div>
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
            <h1 class="page-title">
                <i class="fas fa-users"></i>
                Gestione Dipendenti
            </h1>
            <p class="page-subtitle">Gestione presenze, turni e attività del personale</p>
        </div>

        <div class="employees-grid">
            <!-- Presenze Dashboard -->
            <a href="admin_presenze_dashboard.php" class="employee-card">
                <div class="card-badge">PRESENZE</div>
                <div class="card-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Dashboard Presenze</h3>
                    <p class="card-description">Monitora presenze in tempo reale, gestisci entrate/uscite e controlla orari.</p>
                    <div class="card-button">
                        <i class="fas fa-chart-line"></i>
                        Monitora Presenze
                    </div>
                </div>
            </a>

            <!-- Gestione Turni -->
            <a href="gestione_turni.php" class="employee-card">
                <div class="card-badge">TURNI</div>
                <div class="card-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Gestione Turni</h3>
                    <p class="card-description">Pianifica turni di lavoro, assegna dipendenti e gestisci calendari.</p>
                    <div class="card-button">
                        <i class="fas fa-calendar-plus"></i>
                        Gestisci Turni
                    </div>
                </div>
            </a>

            <!-- Anagrafica Dipendenti -->
            <a href="anagrafica_dipendenti.php" class="employee-card">
                <div class="card-badge">ANAGRAFICA</div>
                <div class="card-icon">
                    <i class="fas fa-user-edit"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Anagrafica Dipendenti</h3>
                    <p class="card-description">Gestisci dati personali, contratti e informazioni dei dipendenti.</p>
                    <div class="card-button">
                        <i class="fas fa-user-cog"></i>
                        Gestisci Anagrafica
                    </div>
                </div>
            </a>

            <!-- Report Presenze -->
            <a href="report_presenze.php" class="employee-card">
                <div class="card-badge">REPORT</div>
                <div class="card-icon">
                    <i class="fas fa-file-alt"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Report Presenze</h3>
                    <p class="card-description">Genera report dettagliati su presenze, ore lavorate e assenze.</p>
                    <div class="card-button">
                        <i class="fas fa-chart-bar"></i>
                        Visualizza Report
                    </div>
                </div>
            </a>

            <!-- Permessi e Ferie -->
            <a href="permessi_ferie.php" class="employee-card">
                <div class="card-badge">PERMESSI</div>
                <div class="card-icon">
                    <i class="fas fa-umbrella-beach"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Permessi e Ferie</h3>
                    <p class="card-description">Gestisci richieste di permessi, ferie e assenze del personale.</p>
                    <div class="card-button">
                        <i class="fas fa-calendar-check"></i>
                        Gestisci Permessi
                    </div>
                </div>
            </a>

            <!-- Performance Dipendenti -->
            <a href="performance_dipendenti.php" class="employee-card">
                <div class="card-badge">PERFORMANCE</div>
                <div class="card-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Performance Dipendenti</h3>
                    <p class="card-description">Analizza performance, produttività e metriche del personale.</p>
                    <div class="card-button">
                        <i class="fas fa-trophy"></i>
                        Analizza Performance
                    </div>
                </div>
            </a>
        </div>
    </div>

    <script>
        // Hover effects per employee cards
        document.addEventListener('DOMContentLoaded', function() {
            const employeeCards = document.querySelectorAll('.employee-card');
            employeeCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-4px)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });
    </script>
</body>
</html> 