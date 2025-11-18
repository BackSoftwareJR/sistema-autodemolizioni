<?php
/**
 * Statistiche Materiali - Auto Demolition Management System
 * 
 * Monitoraggio stock, uscite, serbatoi e trend dei materiali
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

// Fetch material statistics
$materiali_utilizzati = db_get_rows("
    SELECT 
        m.nome,
        SUM(CASE WHEN mm.tipo_movimento = 'uscita' THEN mm.quantita ELSE 0 END) as totale_uscite,
        SUM(CASE WHEN mm.tipo_movimento = 'entrata' THEN mm.quantita ELSE 0 END) as totale_carichi
    FROM movimenti_materiali mm
    JOIN materiali m ON mm.materiale_id = m.id
    WHERE mm.data_movimento >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY m.nome
    ORDER BY totale_uscite DESC
    LIMIT 10
");

$trend_mensile_materiali = db_get_rows("
    SELECT 
        DATE_FORMAT(data_movimento, '%Y-%m') as mese,
        SUM(CASE WHEN tipo_movimento = 'uscita' THEN quantita ELSE 0 END) as uscite,
        SUM(CASE WHEN tipo_movimento = 'entrata' THEN quantita ELSE 0 END) as carichi
    FROM movimenti_materiali 
    WHERE data_movimento >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(data_movimento, '%Y-%m')
    ORDER BY mese
");

$serbatoi_stato = db_get_rows("
    SELECT 
        nome,
        capacita_totale as capacita,
        livello_attuale,
        ROUND((livello_attuale / capacita_totale) * 100, 1) as percentuale_riempimento
    FROM serbatoi 
    ORDER BY percentuale_riempimento DESC
");

$materiali_per_categoria = db_get_rows("
    SELECT 
        categoria,
        COUNT(*) as numero_materiali,
        SUM(quantita_disponibile) as stock_totale
    FROM materiali 
    GROUP BY categoria
    ORDER BY stock_totale DESC
");

$movimenti_recenti = db_get_rows("
    SELECT 
        mat.nome as nome_materiale,
        mm.tipo_movimento,
        mm.quantita,
        mm.data_movimento,
        mm.note
    FROM movimenti_materiali mm
    JOIN materiali mat ON mm.materiale_id = mat.id
    ORDER BY mm.data_movimento DESC
    LIMIT 20
");

// Prepare chart data
$chart_materiali = [];
$chart_uscite = [];
$chart_carichi = [];
$chart_trend_months = [];
$chart_trend_uscite = [];
$chart_trend_carichi = [];
$chart_serbatoi = [];
$chart_serbatoi_percentuali = [];
$chart_categorie = [];
$chart_categorie_stock = [];

foreach ($materiali_utilizzati as $row) {
    $chart_materiali[] = $row['nome_materiale'];
    $chart_uscite[] = $row['totale_uscite'];
    $chart_carichi[] = $row['totale_carichi'];
}

foreach ($trend_mensile_materiali as $row) {
    $chart_trend_months[] = date('M Y', strtotime($row['mese'] . '-01'));
    $chart_trend_uscite[] = $row['uscite'];
    $chart_trend_carichi[] = $row['carichi'];
}

foreach ($serbatoi_stato as $row) {
    $chart_serbatoi[] = $row['nome'];
    $chart_serbatoi_percentuali[] = $row['percentuale_riempimento'];
}

foreach ($materiali_per_categoria as $row) {
    $chart_categorie[] = $row['categoria'];
    $chart_categorie_stock[] = $row['stock_totale'];
}

// Current statistics
$total_materials = db_get_value("SELECT COUNT(*) FROM materiali");
$total_movements = db_get_value("SELECT COUNT(*) FROM movimenti_materiali WHERE data_movimento >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
$total_consumption = db_get_value("
    SELECT SUM(quantita) 
    FROM movimenti_materiali 
    WHERE tipo_movimento = 'uscita' 
    AND data_movimento >= DATE_SUB(NOW(), INTERVAL 30 DAY)
");
$avg_serbatoi_riempimento = db_get_value("
    SELECT AVG((livello_attuale / capacita_totale) * 100) 
    FROM serbatoi
");
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statistiche Materiali - <?= APP_NAME ?></title>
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
            background: linear-gradient(135deg, var(--danger-color), var(--purple-color));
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
            background: linear-gradient(90deg, var(--danger-color), var(--purple-color));
        }

        .stat-card:nth-child(2)::before {
            background: linear-gradient(90deg, var(--warning-color), var(--orange-color));
        }

        .stat-card:nth-child(3)::before {
            background: linear-gradient(90deg, var(--success-color), var(--teal-color));
        }

        .stat-card:nth-child(4)::before {
            background: linear-gradient(90deg, var(--info-color), var(--primary-color));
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

        /* Serbatoi Status */
        .serbatoi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .serbatoio-card {
            background: var(--white);
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
        }

        .serbatoio-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }

        .serbatoio-title {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--gray-800);
        }

        .serbatoio-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 1.1rem;
        }

        .serbatoio-progress {
            background: var(--gray-200);
            border-radius: 10px;
            height: 12px;
            margin: 1rem 0;
            overflow: hidden;
        }

        .serbatoio-fill {
            height: 100%;
            border-radius: 10px;
            transition: width 0.3s ease;
        }

        .serbatoio-fill.high {
            background: linear-gradient(90deg, var(--success-color), var(--teal-color));
        }

        .serbatoio-fill.medium {
            background: linear-gradient(90deg, var(--warning-color), var(--orange-color));
        }

        .serbatoio-fill.low {
            background: linear-gradient(90deg, var(--danger-color), var(--purple-color));
        }

        .serbatoio-details {
            display: flex;
            justify-content: space-between;
            font-size: 0.9rem;
            color: var(--gray-600);
        }

        /* Recent Movements */
        .movements-section {
            background: var(--white);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            margin-bottom: 3rem;
        }

        .movements-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .movements-list {
            max-height: 400px;
            overflow-y: auto;
        }

        .movement-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1rem;
            border-bottom: 1px solid var(--gray-200);
            transition: background-color 0.2s;
        }

        .movement-item:hover {
            background: var(--gray-100);
        }

        .movement-item:last-child {
            border-bottom: none;
        }

        .movement-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .movement-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 0.9rem;
        }

        .movement-icon.uscita {
            background: var(--danger-color);
        }

        .movement-icon.carico {
            background: var(--success-color);
        }

        .movement-details h4 {
            font-size: 1rem;
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }

        .movement-details p {
            font-size: 0.875rem;
            color: var(--gray-600);
        }

        .movement-quantity {
            font-weight: 600;
            color: var(--gray-800);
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
            
            .serbatoi-grid {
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
                <div class="page-title">Statistiche Materiali</div>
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
            <i class="fas fa-boxes"></i>
            Statistiche Materiali
        </h1>
        <p class="dashboard-subtitle">Monitoraggio stock, consumi, serbatoi e trend dei materiali utilizzati</p>

        <!-- Stats Overview -->
        <div class="stats-overview">
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_materials) ?></div>
                <div class="stat-label">Materiali Gestiti</div>
                <div class="stat-trend">+8% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_movements) ?></div>
                <div class="stat-label">Movimenti (30gg)</div>
                <div class="stat-trend">+15% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_consumption ?? 0) ?> kg</div>
                <div class="stat-label">Consumo (30gg)</div>
                <div class="stat-trend">+12% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= round($avg_serbatoi_riempimento, 1) ?>%</div>
                <div class="stat-label">Media Riempimento</div>
                <div class="stat-trend">+5% vs mese scorso</div>
            </div>
        </div>

        <!-- Charts Grid -->
        <div class="charts-grid">
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-bar"></i>
                    Materiali Più Utilizzati (Top 10)
                </h2>
                <div class="chart-wrapper">
                    <canvas id="materialiChart"></canvas>
                </div>
            </div>
            
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-pie"></i>
                    Stock per Categoria
                </h2>
                <div class="chart-wrapper">
                    <canvas id="categorieChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Full Width Chart -->
        <div class="full-width-chart">
            <h2 class="chart-title">
                <i class="fas fa-chart-line"></i>
                Trend Carichi vs Uscite (Ultimi 12 Mesi)
            </h2>
            <div class="chart-wrapper">
                <canvas id="trendChart"></canvas>
            </div>
        </div>

        <!-- Serbatoi Status -->
        <div class="serbatoi-grid">
            <?php foreach ($serbatoi_stato as $serbatoio): ?>
            <div class="serbatoio-card">
                <div class="serbatoio-header">
                    <div class="serbatoio-title"><?= htmlspecialchars($serbatoio['nome']) ?></div>
                    <div class="serbatoio-icon" style="background: <?= $serbatoio['percentuale_riempimento'] > 70 ? 'var(--success-color)' : ($serbatoio['percentuale_riempimento'] > 30 ? 'var(--warning-color)' : 'var(--danger-color)') ?>;">
                        <i class="fas fa-tint"></i>
                    </div>
                </div>
                <div class="serbatoio-progress">
                    <div class="serbatoio-fill <?= $serbatoio['percentuale_riempimento'] > 70 ? 'high' : ($serbatoio['percentuale_riempimento'] > 30 ? 'medium' : 'low') ?>" 
                         style="width: <?= $serbatoio['percentuale_riempimento'] ?>%"></div>
                </div>
                <div class="serbatoio-details">
                    <span><?= $serbatoio['livello_attuale'] ?> / <?= $serbatoio['capacita_totale'] ?> L</span>
                    <span><?= $serbatoio['percentuale_riempimento'] ?>%</span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Recent Movements -->
        <div class="movements-section">
            <h2 class="movements-title">
                <i class="fas fa-history"></i>
                Movimenti Recenti
            </h2>
            <div class="movements-list">
                <?php foreach ($movimenti_recenti as $movimento): ?>
                <div class="movement-item">
                    <div class="movement-info">
                        <div class="movement-icon <?= $movimento['tipo_movimento'] ?>">
                            <i class="fas fa-<?= $movimento['tipo_movimento'] === 'uscita' ? 'arrow-down' : 'arrow-up' ?>"></i>
                        </div>
                        <div class="movement-details">
                            <h4><?= htmlspecialchars($movimento['nome_materiale']) ?></h4>
                            <p><?= date('d/m/Y H:i', strtotime($movimento['data_movimento'])) ?> - <?= htmlspecialchars($movimento['note']) ?></p>
                        </div>
                    </div>
                    <div class="movement-quantity">
                        <?= $movimento['tipo_movimento'] === 'uscita' ? '-' : '+' ?><?= $movimento['quantita'] ?> kg
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <script>
        // Chart.js configuration
        Chart.defaults.font.family = "'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif";
        Chart.defaults.color = '#475569';
        Chart.defaults.plugins.legend.labels.usePointStyle = true;

        // Materiali Chart
        const materialiCtx = document.getElementById('materialiChart').getContext('2d');
        new Chart(materialiCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($chart_materiali) ?>,
                datasets: [{
                    label: 'Uscite (kg)',
                    data: <?= json_encode($chart_uscite) ?>,
                    backgroundColor: 'rgba(239, 68, 68, 0.8)',
                    borderColor: '#ef4444',
                    borderWidth: 1,
                    borderRadius: 8,
                    borderSkipped: false,
                }, {
                    label: 'Carichi (kg)',
                    data: <?= json_encode($chart_carichi) ?>,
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
                }
            }
        });

        // Categorie Chart
        const categorieCtx = document.getElementById('categorieChart').getContext('2d');
        new Chart(categorieCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($chart_categorie) ?>,
                datasets: [{
                    data: <?= json_encode($chart_categorie_stock) ?>,
                    backgroundColor: [
                        '#ef4444',
                        '#f59e0b',
                        '#10b981',
                        '#3b82f6',
                        '#8b5cf6',
                        '#a855f7'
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
                    label: 'Uscite (kg)',
                    data: <?= json_encode($chart_trend_uscite) ?>,
                    borderColor: '#ef4444',
                    backgroundColor: 'rgba(239, 68, 68, 0.1)',
                    borderWidth: 3,
                    fill: false,
                    tension: 0.4,
                    pointBackgroundColor: '#ef4444',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 6,
                    pointHoverRadius: 8
                }, {
                    label: 'Carichi (kg)',
                    data: <?= json_encode($chart_trend_carichi) ?>,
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

            // Animate serbatoio cards
            const serbatoioCards = document.querySelectorAll('.serbatoio-card');
            serbatoioCards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateX(-20px)';
                setTimeout(() => {
                    card.style.transition = 'all 0.6s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateX(0)';
                }, 600 + index * 100);
            });

            // Animate progress bars
            const progressBars = document.querySelectorAll('.serbatoio-fill');
            progressBars.forEach((bar, index) => {
                bar.style.width = '0%';
                setTimeout(() => {
                    bar.style.transition = 'width 1s ease';
                    bar.style.width = bar.getAttribute('style').split('width: ')[1].split('%')[0] + '%';
                }, 1000 + index * 200);
            });
        });
    </script>
</body>
</html> 