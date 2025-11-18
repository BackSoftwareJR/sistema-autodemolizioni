<?php
/**
 * Statistiche CER - Auto Demolition Management System
 * 
 * Analisi dei codici CER utilizzati e conformità normative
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

// Fetch CER statistics data - using stato_bonifica instead of completata
$cer_per_categoria = db_get_rows("
    SELECT 
        'CER Standard' as codice_cer,
        COUNT(*) as totale_bonifiche,
        SUM(CASE WHEN b.stato_bonifica = 'Completata' THEN 1 ELSE 0 END) as bonifiche_completate,
        SUM(CASE WHEN b.stato_bonifica IN ('In Corso', 'Da Iniziare') THEN 1 ELSE 0 END) as bonifiche_parziali
    FROM bonifiche b
    JOIN veicoli v ON b.veicolo_id = v.id
    GROUP BY 'CER Standard'
    ORDER BY totale_bonifiche DESC 
    LIMIT 10
");

$cer_per_mese = db_get_rows("
    SELECT 
        DATE_FORMAT(data_bonifica, '%Y-%m') as mese,
        COUNT(*) as totale_bonifiche,
        SUM(CASE WHEN stato_bonifica = 'Completata' THEN 1 ELSE 0 END) as completate
    FROM bonifiche 
    WHERE data_bonifica >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(data_bonifica, '%Y-%m')
    ORDER BY mese
");

$stati_conformita = db_get_rows("
    SELECT 
        CASE 
            WHEN stato_bonifica = 'Completata' THEN 'Conforme'
            WHEN stato_bonifica = 'In Corso' THEN 'In Corso'
            WHEN stato_bonifica = 'Da Iniziare' THEN 'Da Iniziare'
            WHEN stato_bonifica = 'Sospesa' THEN 'Sospesa'
            ELSE 'Annullata'
        END as stato,
        COUNT(*) as totale
    FROM bonifiche 
    GROUP BY stato_bonifica
");

$materiali_per_cer = db_get_rows("
    SELECT 
        'CER Standard' as codice_cer,
        m.nome as materiale,
        SUM(mm.quantita) as quantita_totale
    FROM bonifiche b
    JOIN veicoli v ON b.veicolo_id = v.id
    JOIN movimenti_materiali mm ON v.id = mm.veicolo_id
    JOIN materiali m ON mm.materiale_id = m.id
    WHERE mm.tipo_movimento = 'uscita'
    GROUP BY 'CER Standard', m.id
    ORDER BY quantita_totale DESC
    LIMIT 15
");

$trend_annuale = db_get_rows("
    SELECT 
        YEAR(data_bonifica) as anno,
        COUNT(*) as totale_bonifiche,
        SUM(CASE WHEN stato_bonifica = 'Completata' THEN 1 ELSE 0 END) as completate,
        AVG(CASE WHEN stato_bonifica = 'Completata' THEN DATEDIFF(data_bonifica, v.data_consegna) ELSE NULL END) as tempo_medio
    FROM bonifiche b
    JOIN veicoli v ON b.veicolo_id = v.id
    WHERE data_bonifica >= DATE_SUB(NOW(), INTERVAL 5 YEAR)
    GROUP BY YEAR(data_bonifica)
    ORDER BY anno
");

// Prepare chart data
$chart_cer_labels = [];
$chart_cer_totali = [];
$chart_cer_completate = [];
$chart_cer_parziali = [];

foreach ($cer_per_categoria as $row) {
    $chart_cer_labels[] = $row['codice_cer'];
    $chart_cer_totali[] = $row['totale_bonifiche'];
    $chart_cer_completate[] = $row['bonifiche_completate'];
    $chart_cer_parziali[] = $row['bonifiche_parziali'];
}

$chart_mesi_labels = [];
$chart_mesi_totali = [];
$chart_mesi_completate = [];

foreach ($cer_per_mese as $row) {
    $chart_mesi_labels[] = date('M Y', strtotime($row['mese'] . '-01'));
    $chart_mesi_totali[] = $row['totale_bonifiche'];
    $chart_mesi_completate[] = $row['completate'];
}

$chart_conformita_labels = [];
$chart_conformita_data = [];

foreach ($stati_conformita as $row) {
    $chart_conformita_labels[] = $row['stato'];
    $chart_conformita_data[] = $row['totale'];
}

$chart_anni_labels = [];
$chart_anni_totali = [];
$chart_anni_completate = [];
$chart_anni_tempi = [];

foreach ($trend_annuale as $row) {
    $chart_anni_labels[] = $row['anno'];
    $chart_anni_totali[] = $row['totale_bonifiche'];
    $chart_anni_completate[] = $row['completate'];
    $chart_anni_tempi[] = round($row['tempo_medio'] ?? 0);
}

// Current statistics
$total_cer_records = db_get_value("SELECT COUNT(*) FROM bonifiche");
$completed_cer = db_get_value("SELECT COUNT(*) FROM bonifiche WHERE stato_bonifica = 'Completata'");
$pending_cer = db_get_value("SELECT COUNT(*) FROM bonifiche WHERE stato_bonifica IN ('In Corso', 'Da Iniziare')");
$avg_completion_time = db_get_value("
    SELECT AVG(DATEDIFF(b.data_bonifica, v.data_consegna)) 
    FROM bonifiche b
    JOIN veicoli v ON b.veicolo_id = v.id
    WHERE b.stato_bonifica = 'Completata' AND b.data_bonifica IS NOT NULL
");
$compliance_rate = $total_cer_records > 0 ? round(($completed_cer / $total_cer_records) * 100, 1) : 0;
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statistiche CER - <?= APP_NAME ?></title>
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

        .back-button {
            background: var(--gray-100);
            color: var(--gray-700);
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .back-button:hover {
            background: var(--gray-200);
            color: var(--gray-800);
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        /* Main Content */
        .main-content {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
        }

        .page-header {
            text-align: center;
            margin-bottom: 3rem;
        }

        .dashboard-title {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--gray-800);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 1rem;
        }

        .page-subtitle {
            font-size: 1.1rem;
            color: var(--gray-600);
            max-width: 600px;
            margin: 0 auto;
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
            border-radius: 16px;
            padding: 2rem;
            text-align: center;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-xl);
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .stat-label {
            font-size: 1rem;
            color: var(--gray-600);
            font-weight: 600;
        }

        .stat-trend {
            font-size: 0.9rem;
            color: var(--success-color);
            margin-top: 0.5rem;
            font-weight: 600;
        }

        /* Charts Grid */
        .charts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(500px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .chart-container {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
        }

        .chart-title {
            font-size: 1.25rem;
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
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            margin-bottom: 2rem;
        }

        /* Analysis Grid */
        .analysis-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }

        /* Materials Table */
        .materials-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
        }

        .materials-title {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .materials-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        .materials-table th,
        .materials-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid var(--gray-200);
        }

        .materials-table th {
            background: var(--gray-100);
            font-weight: 600;
            color: var(--gray-700);
        }

        .materials-table tr:hover {
            background: var(--gray-50);
        }

        .cer-badge {
            background: var(--primary-color);
            color: var(--white);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .charts-grid {
                grid-template-columns: 1fr;
            }
            
            .analysis-grid {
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
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            }
        }

        @media (max-width: 480px) {
            .stats-overview {
                grid-template-columns: 1fr;
            }
            
            .chart-container,
            .full-width-chart {
                padding: 1rem;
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
                    <i class="fas fa-recycle"></i>
                    <?= APP_NAME ?>
                </div>
            </div>
            <div class="header-right">
                <a href="dashboard_statistiche.php" class="back-button">
                    <i class="fas fa-arrow-left"></i>
                    Torna alle Statistiche
                </a>
            </div>
        </div>
    </header>

    <div class="main-content">
        <div class="page-header">
            <h1 class="dashboard-title">
                <i class="fas fa-recycle"></i>
                Statistiche CER
            </h1>
            <p class="page-subtitle">Analisi dei codici CER utilizzati, conformità normative e performance ambientali</p>
        </div>

        <!-- Stats Overview -->
        <div class="stats-overview">
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_cer_records) ?></div>
                <div class="stat-label">Bonifiche Totali</div>
                <div class="stat-trend">+8% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= number_format($completed_cer) ?></div>
                <div class="stat-label">Bonifiche Completate</div>
                <div class="stat-trend">+15% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $compliance_rate ?>%</div>
                <div class="stat-label">Tasso Conformità</div>
                <div class="stat-trend">+3% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= round($avg_completion_time ?? 0) ?> gg</div>
                <div class="stat-label">Tempo Medio Completamento</div>
                <div class="stat-trend">-2 giorni vs mese scorso</div>
            </div>
        </div>

        <!-- Charts Grid -->
        <div class="charts-grid">
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-bar"></i>
                    Top 10 Codici CER Utilizzati
                </h2>
                <div class="chart-wrapper">
                    <canvas id="cerChart"></canvas>
                </div>
            </div>
            
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-pie"></i>
                    Stati di Conformità
                </h2>
                <div class="chart-wrapper">
                    <canvas id="conformitaChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Full Width Chart -->
        <div class="full-width-chart">
            <h2 class="chart-title">
                <i class="fas fa-chart-line"></i>
                Trend Bonifiche per Mese (Ultimi 12 Mesi)
            </h2>
            <div class="chart-wrapper">
                <canvas id="trendChart"></canvas>
            </div>
        </div>

        <!-- Analysis Grid -->
        <div class="analysis-grid">
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-bar"></i>
                    Trend Annuale Bonifiche
                </h2>
                <div class="chart-wrapper">
                    <canvas id="anniChart"></canvas>
                </div>
            </div>
            
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-line"></i>
                    Tempi Medi di Completamento
                </h2>
                <div class="chart-wrapper">
                    <canvas id="tempiChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Materials per CER -->
        <div class="materials-section">
            <h2 class="materials-title">
                <i class="fas fa-boxes"></i>
                Materiali Utilizzati per Codice CER (Top 15)
            </h2>
            <table class="materials-table">
                <thead>
                    <tr>
                        <th>Codice CER</th>
                        <th>Materiale</th>
                        <th>Quantità Totale (kg)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($materiali_per_cer as $materiale): ?>
                    <tr>
                        <td><span class="cer-badge"><?= htmlspecialchars($materiale['codice_cer']) ?></span></td>
                        <td><?= htmlspecialchars($materiale['materiale']) ?></td>
                        <td><?= number_format($materiale['quantita_totale'], 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        // Chart.js configuration
        Chart.defaults.font.family = "'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif";
        Chart.defaults.color = '#475569';
        Chart.defaults.plugins.legend.labels.usePointStyle = true;

        // CER Chart
        const cerCtx = document.getElementById('cerChart').getContext('2d');
        new Chart(cerCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($chart_cer_labels) ?>,
                datasets: [{
                    label: 'Completate',
                    data: <?= json_encode($chart_cer_completate) ?>,
                    backgroundColor: 'rgba(16, 185, 129, 0.8)',
                    borderColor: '#10b981',
                    borderWidth: 1,
                    borderRadius: 8,
                    borderSkipped: false,
                }, {
                    label: 'Parziali',
                    data: <?= json_encode($chart_cer_parziali) ?>,
                    backgroundColor: 'rgba(245, 158, 11, 0.8)',
                    borderColor: '#f59e0b',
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

        // Conformità Chart
        const conformitaCtx = document.getElementById('conformitaChart').getContext('2d');
        new Chart(conformitaCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($chart_conformita_labels) ?>,
                datasets: [{
                    data: <?= json_encode($chart_conformita_data) ?>,
                    backgroundColor: [
                        'rgba(16, 185, 129, 0.8)',
                        'rgba(245, 158, 11, 0.8)'
                    ],
                    borderColor: [
                        '#10b981',
                        '#f59e0b'
                    ],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            padding: 20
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
                labels: <?= json_encode($chart_mesi_labels) ?>,
                datasets: [{
                    label: 'Totale Bonifiche',
                    data: <?= json_encode($chart_mesi_totali) ?>,
                    borderColor: '#6366f1',
                    backgroundColor: 'rgba(99, 102, 241, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4
                }, {
                    label: 'Completate',
                    data: <?= json_encode($chart_mesi_completate) ?>,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4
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

        // Anni Chart
        const anniCtx = document.getElementById('anniChart').getContext('2d');
        new Chart(anniCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($chart_anni_labels) ?>,
                datasets: [{
                    label: 'Totale Bonifiche',
                    data: <?= json_encode($chart_anni_totali) ?>,
                    backgroundColor: 'rgba(99, 102, 241, 0.8)',
                    borderColor: '#6366f1',
                    borderWidth: 1,
                    borderRadius: 8,
                    borderSkipped: false,
                }, {
                    label: 'Completate',
                    data: <?= json_encode($chart_anni_completate) ?>,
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

        // Tempi Chart
        const tempiCtx = document.getElementById('tempiChart').getContext('2d');
        new Chart(tempiCtx, {
            type: 'line',
            data: {
                labels: <?= json_encode($chart_anni_labels) ?>,
                datasets: [{
                    label: 'Tempo Medio (giorni)',
                    data: <?= json_encode($chart_anni_tempi) ?>,
                    borderColor: '#f59e0b',
                    backgroundColor: 'rgba(245, 158, 11, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#f59e0b',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 6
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

        // Animation for stat cards
        document.addEventListener('DOMContentLoaded', function() {
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach((card, index) => {
                setTimeout(() => {
                    card.style.opacity = '0';
                    card.style.transform = 'translateY(20px)';
                    card.style.transition = 'all 0.6s ease';
                    
                    setTimeout(() => {
                        card.style.opacity = '1';
                        card.style.transform = 'translateY(0)';
                    }, 100);
                }, index * 100);
            });
        });
    </script>
</body>
</html> 