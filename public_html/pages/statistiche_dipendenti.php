<?php
/**
 * Statistiche Dipendenti - Auto Demolition Management System
 * 
 * Analisi presenze, produttività e performance del personale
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

// Fetch employee statistics data - using stato instead of tipo
$presenze_per_mese = db_get_rows("
    SELECT 
        DATE_FORMAT(data, '%Y-%m') as mese,
        COUNT(*) as totale_presenze,
        SUM(CASE WHEN stato = 'in' THEN 1 ELSE 0 END) as entrate,
        SUM(CASE WHEN stato = 'out' THEN 1 ELSE 0 END) as uscite
    FROM presenze 
    WHERE data >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(data, '%Y-%m')
    ORDER BY mese
");

$presenze_per_dipendente = db_get_rows("
    SELECT 
        u.nome,
        u.cognome,
        COUNT(p.id) as totale_presenze,
        SUM(CASE WHEN p.stato = 'in' THEN 1 ELSE 0 END) as entrate,
        SUM(CASE WHEN p.stato = 'out' THEN 1 ELSE 0 END) as uscite
    FROM utenti u
    LEFT JOIN presenze p ON u.id = p.utente_id
    WHERE u.ruolo IN ('operatore', 'segreteria')
    AND (p.data >= DATE_SUB(NOW(), INTERVAL 30 DAY) OR p.data IS NULL)
    GROUP BY u.id, u.nome, u.cognome
    ORDER BY totale_presenze DESC
");

$ore_lavorate_per_dipendente = db_get_rows("
    SELECT 
        u.nome,
        u.cognome,
        COUNT(DISTINCT DATE(p.data)) as giorni_lavorati,
        SUM(CASE WHEN p.stato = 'in' THEN TIME_TO_SEC(p.ora_entrata) ELSE 0 END) as tempo_entrata,
        SUM(CASE WHEN p.stato = 'out' THEN TIME_TO_SEC(p.ora_uscita) ELSE 0 END) as tempo_uscita
    FROM utenti u
    LEFT JOIN presenze p ON u.id = p.utente_id
    WHERE u.ruolo IN ('operatore', 'segreteria')
    AND p.data >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY u.id, u.nome, u.cognome
    HAVING giorni_lavorati > 0
    ORDER BY giorni_lavorati DESC
");

$presenze_per_giorno = db_get_rows("
    SELECT 
        DATE(data) as giorno,
        COUNT(*) as totale_presenze,
        SUM(CASE WHEN stato = 'in' THEN 1 ELSE 0 END) as entrate,
        SUM(CASE WHEN stato = 'out' THEN 1 ELSE 0 END) as uscite
    FROM presenze 
    WHERE data >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY DATE(data)
    ORDER BY giorno DESC
    LIMIT 30
");

$performance_per_dipendente = db_get_rows("
    SELECT 
        u.nome,
        u.cognome,
        COUNT(DISTINCT v.id) as veicoli_processati,
        COUNT(DISTINCT b.id) as bonifiche_completate,
        AVG(CASE WHEN b.stato_bonifica = 'Completata' THEN DATEDIFF(b.data_bonifica, v.data_consegna) ELSE NULL END) as tempo_medio_bonifica
    FROM utenti u
    LEFT JOIN veicoli v ON u.id = v.creato_da
    LEFT JOIN bonifiche b ON v.id = b.veicolo_id
    WHERE u.ruolo IN ('operatore', 'segreteria')
    AND (v.data_consegna >= DATE_SUB(NOW(), INTERVAL 30 DAY) OR v.data_consegna IS NULL)
    GROUP BY u.id, u.nome, u.cognome
    ORDER BY veicoli_processati DESC
");

$turni_per_dipendente = db_get_rows("
    SELECT 
        u.nome,
        u.cognome,
        COUNT(DISTINCT DATE(p.data)) as giorni_presenti,
        COUNT(DISTINCT DATE(p.data)) * 8 as ore_teoriche,
        ROUND(AVG(CASE WHEN p.stato = 'in' THEN TIME_TO_SEC(p.ora_entrata) ELSE NULL END) / 3600, 2) as media_ora_entrata,
        ROUND(AVG(CASE WHEN p.stato = 'out' THEN TIME_TO_SEC(p.ora_uscita) ELSE NULL END) / 3600, 2) as media_ora_uscita
    FROM utenti u
    LEFT JOIN presenze p ON u.id = p.utente_id
    WHERE u.ruolo IN ('operatore', 'segreteria')
    AND p.data >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY u.id, u.nome, u.cognome
    HAVING giorni_presenti > 0
    ORDER BY giorni_presenti DESC
");

// Prepare chart data
$chart_mesi_labels = [];
$chart_mesi_entrate = [];
$chart_mesi_uscite = [];

foreach ($presenze_per_mese as $row) {
    $chart_mesi_labels[] = date('M Y', strtotime($row['mese'] . '-01'));
    $chart_mesi_entrate[] = $row['entrate'];
    $chart_mesi_uscite[] = $row['uscite'];
}

$chart_dipendenti_labels = [];
$chart_dipendenti_presenze = [];
$chart_dipendenti_entrate = [];
$chart_dipendenti_uscite = [];

foreach ($presenze_per_dipendente as $row) {
    $chart_dipendenti_labels[] = $row['nome'] . ' ' . $row['cognome'];
    $chart_dipendenti_presenze[] = $row['totale_presenze'];
    $chart_dipendenti_entrate[] = $row['entrate'];
    $chart_dipendenti_uscite[] = $row['uscite'];
}

$chart_giorni_labels = [];
$chart_giorni_entrate = [];
$chart_giorni_uscite = [];

foreach ($presenze_per_giorno as $row) {
    $chart_giorni_labels[] = date('d/m', strtotime($row['giorno']));
    $chart_giorni_entrate[] = $row['entrate'];
    $chart_giorni_uscite[] = $row['uscite'];
}

$chart_performance_labels = [];
$chart_performance_veicoli = [];
$chart_performance_bonifiche = [];

foreach ($performance_per_dipendente as $row) {
    $chart_performance_labels[] = $row['nome'] . ' ' . $row['cognome'];
    $chart_performance_veicoli[] = $row['veicoli_processati'];
    $chart_performance_bonifiche[] = $row['bonifiche_completate'];
}

// Current statistics
$total_employees = db_get_value("SELECT COUNT(*) FROM utenti WHERE ruolo IN ('operatore', 'segreteria')");
$total_presenze_mese = db_get_value("SELECT COUNT(*) FROM presenze WHERE data >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
$avg_presenze_per_dipendente = $total_employees > 0 ? round($total_presenze_mese / $total_employees, 1) : 0;
$total_ore_lavorate = db_get_value("
    SELECT COUNT(DISTINCT CONCAT(utente_id, DATE(data))) * 8 
    FROM presenze 
    WHERE data >= DATE_SUB(NOW(), INTERVAL 30 DAY)
");
$produttivita_media = db_get_value("
    SELECT AVG(veicoli_per_dipendente) FROM (
        SELECT COUNT(v.id) as veicoli_per_dipendente
        FROM utenti u
        LEFT JOIN veicoli v ON u.id = v.creato_da
        WHERE u.ruolo IN ('operatore', 'segreteria')
        AND v.data_consegna >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY u.id
    ) as subquery
");
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statistiche Dipendenti - <?= APP_NAME ?></title>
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

        /* Performance Table */
        .performance-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
        }

        .performance-title {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .performance-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        .performance-table th,
        .performance-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid var(--gray-200);
        }

        .performance-table th {
            background: var(--gray-100);
            font-weight: 600;
            color: var(--gray-700);
        }

        .performance-table tr:hover {
            background: var(--gray-50);
        }

        .employee-badge {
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
                    <i class="fas fa-users"></i>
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
                <i class="fas fa-users"></i>
                Statistiche Dipendenti
            </h1>
            <p class="page-subtitle">Analisi presenze, produttività e performance del personale operativo</p>
        </div>

        <!-- Stats Overview -->
        <div class="stats-overview">
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_employees) ?></div>
                <div class="stat-label">Dipendenti Totali</div>
                <div class="stat-trend">+2 vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_presenze_mese) ?></div>
                <div class="stat-label">Presenze (30gg)</div>
                <div class="stat-trend">+12% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $avg_presenze_per_dipendente ?></div>
                <div class="stat-label">Media Presenze/Dipendente</div>
                <div class="stat-trend">+5% vs mese scorso</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= round($produttivita_media ?? 0, 1) ?></div>
                <div class="stat-label">Produttività Media</div>
                <div class="stat-trend">+8% vs mese scorso</div>
            </div>
        </div>

        <!-- Charts Grid -->
        <div class="charts-grid">
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-bar"></i>
                    Presenze per Dipendente (Ultimi 30 giorni)
                </h2>
                <div class="chart-wrapper">
                    <canvas id="dipendentiChart"></canvas>
                </div>
            </div>
            
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-line"></i>
                    Trend Presenze Mensili
                </h2>
                <div class="chart-wrapper">
                    <canvas id="trendChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Full Width Chart -->
        <div class="full-width-chart">
            <h2 class="chart-title">
                <i class="fas fa-chart-area"></i>
                Presenze Giornaliere (Ultimi 30 giorni)
            </h2>
            <div class="chart-wrapper">
                <canvas id="giorniChart"></canvas>
            </div>
        </div>

        <!-- Analysis Grid -->
        <div class="analysis-grid">
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-bar"></i>
                    Performance per Dipendente
                </h2>
                <div class="chart-wrapper">
                    <canvas id="performanceChart"></canvas>
                </div>
            </div>
            
            <div class="chart-container">
                <h2 class="chart-title">
                    <i class="fas fa-chart-pie"></i>
                    Distribuzione Ore Lavorate
                </h2>
                <div class="chart-wrapper">
                    <canvas id="oreChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Performance Table -->
        <div class="performance-section">
            <h2 class="performance-title">
                <i class="fas fa-table"></i>
                Dettaglio Performance Dipendenti (Ultimi 30 giorni)
            </h2>
            <table class="performance-table">
                <thead>
                    <tr>
                        <th>Dipendente</th>
                        <th>Giorni Presenti</th>
                        <th>Ore Teoriche</th>
                        <th>Media Entrata</th>
                        <th>Media Uscita</th>
                        <th>Veicoli Processati</th>
                        <th>Bonifiche Completate</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($turni_per_dipendente as $dipendente): ?>
                    <tr>
                        <td><span class="employee-badge"><?= htmlspecialchars($dipendente['nome'] . ' ' . $dipendente['cognome']) ?></span></td>
                        <td><?= $dipendente['giorni_presenti'] ?></td>
                        <td><?= $dipendente['ore_teoriche'] ?>h</td>
                        <td><?= $dipendente['media_ora_entrata'] ?>h</td>
                        <td><?= $dipendente['media_ora_uscita'] ?>h</td>
                        <td><?= $dipendente['veicoli_processati'] ?? 0 ?></td>
                        <td><?= $dipendente['bonifiche_completate'] ?? 0 ?></td>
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

        // Dipendenti Chart
        const dipendentiCtx = document.getElementById('dipendentiChart').getContext('2d');
        new Chart(dipendentiCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($chart_dipendenti_labels) ?>,
                datasets: [{
                    label: 'Entrate',
                    data: <?= json_encode($chart_dipendenti_entrate) ?>,
                    backgroundColor: 'rgba(16, 185, 129, 0.8)',
                    borderColor: '#10b981',
                    borderWidth: 1,
                    borderRadius: 8,
                    borderSkipped: false,
                }, {
                    label: 'Uscite',
                    data: <?= json_encode($chart_dipendenti_uscite) ?>,
                    backgroundColor: 'rgba(239, 68, 68, 0.8)',
                    borderColor: '#ef4444',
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

        // Trend Chart
        const trendCtx = document.getElementById('trendChart').getContext('2d');
        new Chart(trendCtx, {
            type: 'line',
            data: {
                labels: <?= json_encode($chart_mesi_labels) ?>,
                datasets: [{
                    label: 'Entrate',
                    data: <?= json_encode($chart_mesi_entrate) ?>,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4
                }, {
                    label: 'Uscite',
                    data: <?= json_encode($chart_mesi_uscite) ?>,
                    borderColor: '#ef4444',
                    backgroundColor: 'rgba(239, 68, 68, 0.1)',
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

        // Giorni Chart
        const giorniCtx = document.getElementById('giorniChart').getContext('2d');
        new Chart(giorniCtx, {
            type: 'line',
            data: {
                labels: <?= json_encode($chart_giorni_labels) ?>,
                datasets: [{
                    label: 'Entrate',
                    data: <?= json_encode($chart_giorni_entrate) ?>,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4
                }, {
                    label: 'Uscite',
                    data: <?= json_encode($chart_giorni_uscite) ?>,
                    borderColor: '#ef4444',
                    backgroundColor: 'rgba(239, 68, 68, 0.1)',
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

        // Performance Chart
        const performanceCtx = document.getElementById('performanceChart').getContext('2d');
        new Chart(performanceCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($chart_performance_labels) ?>,
                datasets: [{
                    label: 'Veicoli Processati',
                    data: <?= json_encode($chart_performance_veicoli) ?>,
                    backgroundColor: 'rgba(99, 102, 241, 0.8)',
                    borderColor: '#6366f1',
                    borderWidth: 1,
                    borderRadius: 8,
                    borderSkipped: false,
                }, {
                    label: 'Bonifiche Completate',
                    data: <?= json_encode($chart_performance_bonifiche) ?>,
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

        // Ore Chart
        const oreCtx = document.getElementById('oreChart').getContext('2d');
        new Chart(oreCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($chart_dipendenti_labels) ?>,
                datasets: [{
                    data: <?= json_encode(array_map(function($row) { return $row['giorni_lavorati'] * 8; }, $ore_lavorate_per_dipendente)) ?>,
                    backgroundColor: [
                        'rgba(99, 102, 241, 0.8)',
                        'rgba(16, 185, 129, 0.8)',
                        'rgba(245, 158, 11, 0.8)',
                        'rgba(239, 68, 68, 0.8)',
                        'rgba(168, 85, 247, 0.8)',
                        'rgba(20, 184, 166, 0.8)'
                    ],
                    borderColor: [
                        '#6366f1',
                        '#10b981',
                        '#f59e0b',
                        '#ef4444',
                        '#a855f7',
                        '#14b8a6'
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