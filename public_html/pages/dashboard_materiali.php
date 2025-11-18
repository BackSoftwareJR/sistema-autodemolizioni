<?php
/**
 * Dashboard Materiali - Auto Demolition Management System
 * 
 * Gestione stock, uscite, serbatoi e monitoraggio materiali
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
    <title>Gestione Materiali - <?= APP_NAME ?></title>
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

        /* Materials Grid */
        .materials-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
        }

        .material-card {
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

        .material-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            border-color: var(--danger-color);
        }

        .material-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--danger-color), #dc2626);
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }

        .material-card:hover::before {
            transform: scaleX(1);
        }

        .card-icon {
            width: 70px;
            height: 70px;
            border-radius: 16px;
            background: var(--danger-color);
            color: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            margin-bottom: 1.5rem;
            transition: all 0.3s ease;
        }

        .material-card:hover .card-icon {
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
            background: var(--danger-color);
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

        .material-card:hover .card-button {
            background: #dc2626;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
        }

        .card-badge {
            position: absolute;
            top: 1.5rem;
            right: 1.5rem;
            background: var(--danger-color);
            color: var(--white);
            padding: 0.375rem 0.875rem;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Special card for serbatoi */
        .material-card.serbatoi {
            border-color: var(--warning-color);
        }

        .material-card.serbatoi:hover {
            border-color: var(--warning-color);
            box-shadow: 0 8px 25px rgba(245, 158, 11, 0.2);
        }

        .material-card.serbatoi::before {
            background: linear-gradient(90deg, var(--warning-color), #d97706);
        }

        .material-card.serbatoi .card-icon {
            background: var(--warning-color);
            color: var(--gray-800);
        }

        .material-card.serbatoi .card-button {
            background: var(--warning-color);
            color: var(--gray-800);
        }

        .material-card.serbatoi:hover .card-button {
            background: #d97706;
            color: var(--white);
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
        }

        .material-card.serbatoi .card-badge {
            background: var(--warning-color);
            color: var(--gray-800);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .materials-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }
            
            .material-card {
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
                <div class="page-title">Gestione Materiali</div>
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
                <i class="fas fa-tools"></i>
                Gestione Materiali e Servizi
            </h1>
            <p class="page-subtitle">Stock, uscite, serbatoi e monitoraggio materiali</p>
        </div>

        <div class="materials-grid">
            <!-- Stock Materiali -->
            <a href="stock.php" class="material-card">
                <div class="card-badge">STOCK</div>
                <div class="card-icon">
                    <i class="fas fa-boxes"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Stock Materiali</h3>
                    <p class="card-description">Gestisci lo stock dei materiali, controlla disponibilità e aggiorna quantità.</p>
                    <div class="card-button">
                        <i class="fas fa-warehouse"></i>
                        Gestisci Stock
                    </div>
                </div>
            </a>

            <!-- Uscita Materiali -->
            <a href="uscita.php" class="material-card">
                <div class="card-badge">USCITE</div>
                <div class="card-icon">
                    <i class="fas fa-truck-loading"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Uscita Materiali</h3>
                    <p class="card-description">Registra uscite di materiali, gestisci movimenti e tracciabilità.</p>
                    <div class="card-button">
                        <i class="fas fa-sign-out-alt"></i>
                        Registra Uscita
                    </div>
                </div>
            </a>

            <!-- Peso Camion -->
            <a href="pesocamion.php" class="material-card">
                <div class="card-badge">PESO</div>
                <div class="card-icon">
                    <i class="fas fa-weight"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Peso Camion</h3>
                    <p class="card-description">Gestisci il peso dei camion, controlla carichi e bilancia pesi.</p>
                    <div class="card-button">
                        <i class="fas fa-balance-scale"></i>
                        Gestisci Pesi
                    </div>
                </div>
            </a>

            <!-- Serbatoi -->
            <a href="serbatoi.php" class="material-card serbatoi">
                <div class="card-badge">LIVE</div>
                <div class="card-icon">
                    <i class="fas fa-gas-pump"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Monitoraggio Serbatoi</h3>
                    <p class="card-description">Monitora livelli serbatoi in tempo reale, gestisci allarmi e manutenzioni.</p>
                    <div class="card-button">
                        <i class="fas fa-tachometer-alt"></i>
                        Monitor Serbatoi
                    </div>
                </div>
            </a>

            <!-- Bonifica Classica -->
            <a href="bonifica.php" class="material-card">
                <div class="card-badge">BONIFICA</div>
                <div class="card-icon">
                    <i class="fas fa-tools"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Bonifica Classica</h3>
                    <p class="card-description">Bonifica tradizionale senza codici CER, gestione manuale dei processi.</p>
                    <div class="card-button">
                        <i class="fas fa-wrench"></i>
                        Avvia Bonifica
                    </div>
                </div>
            </a>

            <!-- Registro Carico/Scarico -->
            <a href="dashboard_registro_carico_scarico.php" class="material-card">
                <div class="card-badge">REGISTRO</div>
                <div class="card-icon">
                    <i class="fas fa-clipboard-list"></i>
                </div>
                <div class="card-content">
                    <h3 class="card-title">Registro Carico/Scarico</h3>
                    <p class="card-description">Gestisci il registro di carico e scarico materiali con tracciabilità completa.</p>
                    <div class="card-button">
                        <i class="fas fa-book"></i>
                        Gestisci Registro
                    </div>
                </div>
            </a>
        </div>
    </div>

    <script>
        // Hover effects per material cards
        document.addEventListener('DOMContentLoaded', function() {
            const materialCards = document.querySelectorAll('.material-card');
            materialCards.forEach(card => {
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