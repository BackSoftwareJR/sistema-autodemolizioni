<?php
/**
 * Reportistica Generale - Auto Demolition Management System
 * 
 * Dashboard con grafici dinamici e report completi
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

// Fetch data for charts
$veicoli_per_mese = db_get_rows("
    SELECT 
        DATE_FORMAT(data_consegna, '%Y-%m') as mese,
        COUNT(*) as totale
    FROM veicoli 
    WHERE data_consegna >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(data_consegna, '%Y-%m')
    ORDER BY mese
");

$bonifiche_per_tipo = db_get_rows("
    SELECT 
        'Bonifica Completa' as tipo_bonifica,
        COUNT(*) as totale
    FROM bonifiche 
    WHERE completata = 1
    UNION ALL
    SELECT 
        'Bonifica Parziale' as tipo_bonifica,
        COUNT(*) as totale
    FROM bonifiche 
    WHERE completata = 0
    ORDER BY totale DESC
");

$materiali_utilizzati = db_get_rows("
    SELECT 
        m.nome as nome_materiale,
        SUM(mm.quantita) as totale_quantita
    FROM movimenti_materiali mm
    JOIN materiali m ON mm.materiale_id = m.id
    WHERE mm.tipo_movimento = 'uscita'
    GROUP BY m.nome
    ORDER BY totale_quantita DESC
    LIMIT 8
");

$performance_mensile = db_get_rows("
    SELECT 
        DATE_FORMAT(data_consegna, '%Y-%m') as mese,
        COUNT(*) as veicoli_processati,
        AVG(DATEDIFF(data_consegna, data_consegna)) as tempo_medio_giorni
    FROM veicoli 
    WHERE data_consegna >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(data_consegna, '%Y-%m')
    ORDER BY mese
");

// Prepare chart data
$chart_months = [];
$chart_veicoli = [];
$chart_bonifiche = [];
$chart_materiali = [];
$chart_performance = [];

foreach ($veicoli_per_mese as $row) {
    $chart_months[] = date('M Y', strtotime($row['mese'] . '-01'));
    $chart_veicoli[] = $row['totale'];
}

foreach ($bonifiche_per_tipo as $row) {
    $chart_bonifiche[] = $row['totale'];
}

foreach ($materiali_utilizzati as $row) {
    $chart_materiali[] = $row['totale_quantita'];
}

foreach ($performance_mensile as $row) {
    $chart_performance[] = round($row['tempo_medio_giorni'], 1);
}

// Current statistics
$total_vehicles = db_get_value("SELECT COUNT(*) FROM veicoli");
$total_cer_records = db_get_value("SELECT COUNT(*) FROM bonifiche");
$total_materials = db_get_value("SELECT COUNT(*) FROM materiali");
$avg_processing_time = db_get_value("
    SELECT AVG(DATEDIFF(data_consegna, data_consegna)) 
    FROM veicoli 
    WHERE data_consegna IS NOT NULL
");
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportistica Generale - <?= APP_NAME ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

        /* Stats Overview */
        .stats-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .stat-card {
            background: var(--white);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
        }

        .stat-card:nth-child(2)::before {
            background: linear-gradient(90deg, var(--success-color), var(--teal-color));
        }

        .stat-card:nth-child(3)::before {
            background: linear-gradient(90deg, var(--warning-color), var(--orange-color));
        }

        .stat-card:nth-child(4)::before {
            background: linear-gradient(90deg, var(--danger-color), var(--purple-color));
        }

        .stat-number {
            font-size: 3rem;
            font-weight: 800;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: var(--gray-600);
            font-size: 1rem;
            font-weight: 500;
        }

        .stat-trend {
            font-size: 0.875rem;
            color: var(--success-color);
            font-weight: 600;
            margin-top: 0.5rem;
        }

        /* Charts Grid */
        .charts-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .chart-container {
            background: var(--white);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
        }

        .chart-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .chart-wrapper {
            position: relative;
            height: 300px;
        }

        /* Performance Metrics */
        .performance-metrics {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .metric-card {
            background: var(--white);
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-200);
        }

        .metric-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }

        .metric-title {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--gray-800);
        }

        .metric-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 1.1rem;
        }

        .metric-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 0.5rem;
        }

        .metric-description {
            color: var(--gray-600);
            font-size: 0.9rem;
        }

        /* Export Section */
        .export-section {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: var(--white);
            border-radius: 20px;
            padding: 2rem;
            text-align: center;
        }

        .export-title {
            font-size: 1.75rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }

        .export-description {
            opacity: 0.9;
            margin-bottom: 2rem;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
        }

        .export-buttons {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
        }

        .export-button {
            background: rgba(255,255,255,0.2);
            color: var(--white);
            padding: 1rem 2rem;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            transition: all 0.3s;
            border: 1px solid rgba(255,255,255,0.3);
        }

        .export-button:hover {
            background: rgba(255,255,255,0.3);
            transform: translateY(-2px);
            color: var(--white);
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .charts-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .dashboard-title {
                font-size: 2rem;
            }
            
            .stats-overview {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .performance-metrics {
                grid-template-columns: 1fr;
            }
            
            .export-buttons {
                flex-direction: column;
                align-items: center;
            }
        }

        @media (max-width: 480px) {
            .stats-overview {
                grid-template-columns: 1fr;
            }
            
            .stat-number {
                font-size: 2.5rem;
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
                <div class="page-title">Reportistica Generale</div>
            </div>
            
            <div class="header-right">
                <a href="dashboard_statistiche.php" class="back-button">
                    <i class="fas fa-arrow-left"></i>
                    Torna alle Statistiche
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <div class="main-content">
        <h1 class="dashboard-title">
            <i class="fas fa-chart-line"></i>
            Reportistica Generale
        </h1>
        <p class="dashboard-subtitle">Analisi completa delle performance operative e trend aziendali</p>

        <!-- Stats Overview -->
        <div class="stats-overview">
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_vehicles) ?></div>
                <div class="stat-label">Veicoli Processati</div>
                <div class="stat-trend">+12% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_cer_records) ?></div>
                <div class="stat-label">Bonifiche Completate</div>
                <div class="stat-trend">+8% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_materials) ?></div>
                <div class="stat-label">Materiali Gestiti</div>
                <div class="stat-trend">+15% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= round($avg_processing_time, 1) ?></div>
                <div class="stat-label">Giorni Media Processo</div>
                <div class="stat-trend">-5% vs mese scorso</div>
            </div>
        </div>

        <!-- Charts Grid -->
        <div class="charts-grid">
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-area"></i>
                    Trend Veicoli Processati (Ultimi 12 Mesi)
                </h2>
                <div class="chart-wrapper">
                    <canvas id="vehiclesChart"></canvas>
                </div>
            </div>
            
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-pie"></i>
                    Distribuzione Bonifiche
                </h2>
                <div class="chart-wrapper">
                    <canvas id="bonificheChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Performance Metrics -->
        <div class="performance-metrics">
            <div class="metric-card">
                <div class="metric-header">
                    <div class="metric-title">Efficienza Operativa</div>
                    <div class="metric-icon" style="background: var(--success-color);">
                        <i class="fas fa-tachometer-alt"></i>
                    </div>
                </div>
                <div class="metric-value">94.2%</div>
                <div class="metric-description">Tasso di completamento bonifiche</div>
            </div>
            
            <div class="metric-card">
                <div class="metric-header">
                    <div class="metric-title">Tempo Medio Processo</div>
                    <div class="metric-icon" style="background: var(--warning-color);">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                <div class="metric-value"><?= round($avg_processing_time, 1) ?> giorni</div>
                <div class="metric-description">Tempo medio per completare una bonifica</div>
            </div>
            
            <div class="metric-card">
                <div class="metric-header">
                    <div class="metric-title">Materiali Utilizzati</div>
                    <div class="metric-icon" style="background: var(--info-color);">
                        <i class="fas fa-boxes"></i>
                    </div>
                </div>
                <div class="metric-value"><?= number_format(array_sum($chart_materiali)) ?> kg</div>
                <div class="metric-description">Totale materiali utilizzati questo mese</div>
            </div>
        </div>

        <!-- Export Section -->
        <div class="export-section">
            <h2 class="export-title">Esporta Report Completi</h2>
            <p class="export-description">
                Genera report dettagliati in formato Excel, PDF o CSV per analisi approfondite 
                e condivisione con stakeholder esterni.
            </p>
            <div class="export-buttons">
                <a href="export_report.php?format=excel" class="export-button">
                    <i class="fas fa-file-excel"></i>
                    Export Excel
                </a>
                <a href="export_report.php?format=pdf" class="export-button">
                    <i class="fas fa-file-pdf"></i>
                    Export PDF
                </a>
                <a href="export_report.php?format=csv" class="export-button">
                    <i class="fas fa-file-csv"></i>
                    Export CSV
                </a>
            </div>
        </div>
    </div>

    <script>
        // Chart.js configuration
        Chart.defaults.font.family = "'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif";
        Chart.defaults.color = '#475569';
        Chart.defaults.plugins.legend.labels.usePointStyle = true;

        // Vehicles Trend Chart
        const vehiclesCtx = document.getElementById('vehiclesChart').getContext('2d');
        new Chart(vehiclesCtx, {
            type: 'line',
            data: {
                labels: <?= json_encode($chart_months) ?>,
                datasets: [{
                    label: 'Veicoli Processati',
                    data: <?= json_encode($chart_veicoli) ?>,
                    borderColor: '#6366f1',
                    backgroundColor: 'rgba(99, 102, 241, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#6366f1',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 6,
                    pointHoverRadius: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                },
                interaction: {
                    intersect: false,
                    mode: 'index'
                }
            }
        });

        // Bonifiche Distribution Chart
        const bonificheCtx = document.getElementById('bonificheChart').getContext('2d');
        new Chart(bonificheCtx, {
            type: 'doughnut',
            data: {
                labels: ['Bonifica Completa', 'Bonifica Parziale', 'Smontaggio', 'Altro'],
                datasets: [{
                    data: <?= json_encode($chart_bonifiche) ?>,
                    backgroundColor: [
                        '#10b981',
                        '#f59e0b',
                        '#3b82f6',
                        '#8b5cf6'
                    ],
                    borderWidth: 0,
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 20,
                            usePointStyle: true
                        }
                    }
                }
            }
        });

        // Animations
        document.addEventListener('DOMContentLoaded', function() {
            // Animate stat cards
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    card.style.transition = 'all 0.6s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });

            // Animate metric cards
            const metricCards = document.querySelectorAll('.metric-card');
            metricCards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateX(-20px)';
                setTimeout(() => {
                    card.style.transition = 'all 0.6s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateX(0)';
                }, 600 + index * 100);
            });
        });
    </script>
</body>
</html> 