<?php
/**
 * Statistiche Veicoli - Auto Demolition Management System
 * 
 * Analisi dettagliata sui veicoli processati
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

// Fetch vehicle statistics
$veicoli_per_marca = db_get_rows("
    SELECT 
        marca,
        COUNT(*) as totale
    FROM veicoli 
    GROUP BY marca
    ORDER BY totale DESC
    LIMIT 10
");

$veicoli_per_anno = db_get_rows("
    SELECT 
        YEAR(data_consegna) as anno_consegna,
        COUNT(*) as totale
    FROM veicoli 
    WHERE data_consegna IS NOT NULL
    GROUP BY YEAR(data_consegna)
    ORDER BY anno_consegna DESC
    LIMIT 15
");

$stati_veicoli = db_get_rows("
    SELECT 
        stato,
        COUNT(*) as totale
    FROM veicoli 
    GROUP BY stato
");

$tempi_lavorazione = db_get_rows("
    SELECT 
        CASE 
            WHEN DATEDIFF(data_consegna, data_consegna) <= 7 THEN '0-7 giorni'
            WHEN DATEDIFF(data_consegna, data_consegna) <= 14 THEN '8-14 giorni'
            WHEN DATEDIFF(data_consegna, data_consegna) <= 30 THEN '15-30 giorni'
            ELSE 'Oltre 30 giorni'
        END as fascia_tempo,
        COUNT(*) as totale
    FROM veicoli 
    WHERE data_consegna IS NOT NULL
    GROUP BY fascia_tempo
    ORDER BY 
        CASE fascia_tempo
            WHEN '0-7 giorni' THEN 1
            WHEN '8-14 giorni' THEN 2
            WHEN '15-30 giorni' THEN 3
            ELSE 4
        END
");

$trend_mensile = db_get_rows("
    SELECT 
        DATE_FORMAT(data_consegna, '%Y-%m') as mese,
        COUNT(*) as veicoli_registrati,
        COUNT(CASE WHEN stato = 'completato' THEN 1 END) as veicoli_completati
    FROM veicoli 
    WHERE data_consegna >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(data_consegna, '%Y-%m')
    ORDER BY mese
");

// Prepare chart data
$chart_marche = [];
$chart_marche_data = [];
$chart_anni = [];
$chart_anni_data = [];
$chart_stati = [];
$chart_stati_data = [];
$chart_tempi = [];
$chart_tempi_data = [];
$chart_trend_months = [];
$chart_registrati = [];
$chart_completati = [];

foreach ($veicoli_per_marca as $row) {
    $chart_marche[] = $row['marca'];
    $chart_marche_data[] = $row['totale'];
}

foreach ($veicoli_per_anno as $row) {
    $chart_anni[] = $row['anno_consegna'];
    $chart_anni_data[] = $row['totale'];
}

foreach ($stati_veicoli as $row) {
    $chart_stati[] = $row['stato'];
    $chart_stati_data[] = $row['totale'];
}

foreach ($tempi_lavorazione as $row) {
    $chart_tempi[] = $row['fascia_tempo'];
    $chart_tempi_data[] = $row['totale'];
}

foreach ($trend_mensile as $row) {
    $chart_trend_months[] = date('M Y', strtotime($row['mese'] . '-01'));
    $chart_registrati[] = $row['veicoli_registrati'];
    $chart_completati[] = $row['veicoli_completati'];
}

// Current statistics
$total_vehicles = db_get_value("SELECT COUNT(*) FROM veicoli");
$completed_vehicles = db_get_value("SELECT COUNT(*) FROM veicoli WHERE stato = 'completato'");
$avg_processing_time = db_get_value("
    SELECT AVG(DATEDIFF(data_consegna, data_consegna)) 
    FROM veicoli 
    WHERE data_consegna IS NOT NULL
");
$completion_rate = $total_vehicles > 0 ? round(($completed_vehicles / $total_vehicles) * 100, 1) : 0;
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statistiche Veicoli - <?= APP_NAME ?></title>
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
            background: linear-gradient(90deg, var(--success-color), var(--teal-color));
        }

        .stat-card:nth-child(2)::before {
            background: linear-gradient(90deg, var(--warning-color), var(--orange-color));
        }

        .stat-card:nth-child(3)::before {
            background: linear-gradient(90deg, var(--info-color), var(--primary-color));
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
            grid-template-columns: 1fr 1fr;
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

        /* Full Width Chart */
        .full-width-chart {
            background: var(--white);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            margin-bottom: 3rem;
        }

        .full-width-chart .chart-wrapper {
            height: 400px;
        }

        /* Analysis Cards */
        .analysis-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .analysis-card {
            background: var(--white);
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-200);
        }

        .analysis-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }

        .analysis-title {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--gray-800);
        }

        .analysis-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 1.1rem;
        }

        .analysis-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--success-color);
            margin-bottom: 0.5rem;
        }

        .analysis-description {
            color: var(--gray-600);
            font-size: 0.9rem;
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
            
            .analysis-grid {
                grid-template-columns: 1fr;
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
                <div class="page-title">Statistiche Veicoli</div>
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
            <i class="fas fa-car"></i>
            Statistiche Veicoli
        </h1>
        <p class="dashboard-subtitle">Analisi dettagliata sui veicoli processati, tempi di lavorazione e performance operative</p>

        <!-- Stats Overview -->
        <div class="stats-overview">
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_vehicles) ?></div>
                <div class="stat-label">Veicoli Totali</div>
                <div class="stat-trend">+15% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= number_format($completed_vehicles) ?></div>
                <div class="stat-label">Veicoli Completati</div>
                <div class="stat-trend">+12% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $completion_rate ?>%</div>
                <div class="stat-label">Tasso Completamento</div>
                <div class="stat-trend">+3% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= round($avg_processing_time, 1) ?></div>
                <div class="stat-label">Giorni Media Processo</div>
                <div class="stat-trend">-8% vs mese scorso</div>
            </div>
        </div>

        <!-- Charts Grid -->
        <div class="charts-grid">
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-bar"></i>
                    Veicoli per Marca (Top 10)
                </h2>
                <div class="chart-wrapper">
                    <canvas id="marcheChart"></canvas>
                </div>
            </div>
            
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-pie"></i>
                    Stati Veicoli
                </h2>
                <div class="chart-wrapper">
                    <canvas id="statiChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Full Width Chart -->
        <div class="full-width-chart">
            <h2 class="chart-title">
                <i class="fas fa-chart-line"></i>
                Trend Registrazione vs Completamento (Ultimi 12 Mesi)
            </h2>
            <div class="chart-wrapper">
                <canvas id="trendChart"></canvas>
            </div>
        </div>

        <!-- Analysis Cards -->
        <div class="analysis-grid">
            <div class="analysis-card">
                <div class="analysis-header">
                    <div class="analysis-title">Veicoli per Anno</div>
                    <div class="analysis-icon" style="background: var(--info-color);">
                        <i class="fas fa-calendar"></i>
                    </div>
                </div>
                <div class="analysis-value"><?= count($veicoli_per_anno) ?></div>
                <div class="analysis-description">Anni di immatricolazione diversi gestiti</div>
            </div>
            
            <div class="analysis-card">
                <div class="analysis-header">
                    <div class="analysis-title">Tempi di Lavorazione</div>
                    <div class="analysis-icon" style="background: var(--warning-color);">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                <div class="analysis-value"><?= round($avg_processing_time, 1) ?> giorni</div>
                <div class="analysis-description">Tempo medio per completare un veicolo</div>
            </div>
            
            <div class="analysis-card">
                <div class="analysis-header">
                    <div class="analysis-title">Efficienza Operativa</div>
                    <div class="analysis-icon" style="background: var(--success-color);">
                        <i class="fas fa-tachometer-alt"></i>
                    </div>
                </div>
                <div class="analysis-value"><?= $completion_rate ?>%</div>
                <div class="analysis-description">Percentuale veicoli completati con successo</div>
            </div>
        </div>

        <!-- Additional Charts -->
        <div class="charts-grid">
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-bar"></i>
                    Veicoli per Anno di Immatricolazione
                </h2>
                <div class="chart-wrapper">
                    <canvas id="anniChart"></canvas>
                </div>
            </div>
            
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-doughnut"></i>
                    Distribuzione Tempi di Lavorazione
                </h2>
                <div class="chart-wrapper">
                    <canvas id="tempiChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Chart.js configuration
        Chart.defaults.font.family = "'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif";
        Chart.defaults.color = '#475569';
        Chart.defaults.plugins.legend.labels.usePointStyle = true;

        // Marche Chart
        const marcheCtx = document.getElementById('marcheChart').getContext('2d');
        new Chart(marcheCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($chart_marche) ?>,
                datasets: [{
                    label: 'Veicoli',
                    data: <?= json_encode($chart_marche_data) ?>,
                    backgroundColor: 'rgba(99, 102, 241, 0.8)',
                    borderColor: '#6366f1',
                    borderWidth: 1,
                    borderRadius: 8,
                    borderSkipped: false,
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
                }
            }
        });

        // Stati Chart
        const statiCtx = document.getElementById('statiChart').getContext('2d');
        new Chart(statiCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($chart_stati) ?>,
                datasets: [{
                    data: <?= json_encode($chart_stati_data) ?>,
                    backgroundColor: [
                        '#10b981',
                        '#f59e0b',
                        '#3b82f6',
                        '#8b5cf6',
                        '#ef4444'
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

        // Trend Chart
        const trendCtx = document.getElementById('trendChart').getContext('2d');
        new Chart(trendCtx, {
            type: 'line',
            data: {
                labels: <?= json_encode($chart_trend_months) ?>,
                datasets: [{
                    label: 'Veicoli Registrati',
                    data: <?= json_encode($chart_registrati) ?>,
                    borderColor: '#6366f1',
                    backgroundColor: 'rgba(99, 102, 241, 0.1)',
                    borderWidth: 3,
                    fill: false,
                    tension: 0.4,
                    pointBackgroundColor: '#6366f1',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 6,
                    pointHoverRadius: 8
                }, {
                    label: 'Veicoli Completati',
                    data: <?= json_encode($chart_completati) ?>,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    borderWidth: 3,
                    fill: false,
                    tension: 0.4,
                    pointBackgroundColor: '#10b981',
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
                        position: 'top',
                        labels: {
                            usePointStyle: true,
                            padding: 20
                        }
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

        // Anni Chart
        const anniCtx = document.getElementById('anniChart').getContext('2d');
        new Chart(anniCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($chart_anni) ?>,
                datasets: [{
                    label: 'Veicoli',
                    data: <?= json_encode($chart_anni_data) ?>,
                    backgroundColor: 'rgba(16, 185, 129, 0.8)',
                    borderColor: '#10b981',
                    borderWidth: 1,
                    borderRadius: 8,
                    borderSkipped: false,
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
                }
            }
        });

        // Tempi Chart
        const tempiCtx = document.getElementById('tempiChart').getContext('2d');
        new Chart(tempiCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($chart_tempi) ?>,
                datasets: [{
                    data: <?= json_encode($chart_tempi_data) ?>,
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

            // Animate analysis cards
            const analysisCards = document.querySelectorAll('.analysis-card');
            analysisCards.forEach((card, index) => {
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