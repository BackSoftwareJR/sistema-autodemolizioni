<?php
/**
 * Admin Presenze Dashboard - Auto Demolition Management System
 * 
 * Dashboard amministrativa per la gestione delle presenze
 */

require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';
require_once '../includes/presenze_functions.php';

// Initialize application
init_app();

// Verifica login e ruolo admin
if (!is_logged_in() || $_SESSION['user_role'] !== 'admin') {
    redirect('pages/login.php');
    exit;
}

// Get filter parameters
$selectedUser = $_GET['user'] ?? '';
$selectedDate = $_GET['date'] ?? date('Y-m-d');
$selectedMonth = $_GET['month'] ?? date('Y-m');

// Get all users for filter
$users = db_get_rows("SELECT id, nome, cognome, nome_utente FROM utenti ORDER BY nome, cognome");

// Get attendance statistics
$stats = get_attendance_statistics($selectedMonth, $selectedUser);

// Get recent attendance records
$recentAttendance = get_recent_attendance_records($selectedUser, 20);

$page_title = 'Dashboard Presenze Admin';
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?> - <?= APP_NAME ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary-color: #667eea;
            --secondary-color: #764ba2;
            --success-color: #28a745;
            --danger-color: #dc3545;
            --warning-color: #ffc107;
            --info-color: #17a2b8;
            --light-color: #f8f9fa;
            --dark-color: #343a40;
            --border-radius: 12px;
            --box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .admin-container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            overflow: hidden;
        }

        .admin-header {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 30px;
            text-align: center;
        }

        .admin-header h1 {
            margin: 0;
            font-size: 2rem;
            font-weight: 700;
        }

        .admin-nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 20px;
        }

        .nav-btn {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .nav-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            color: white;
            transform: translateY(-2px);
        }

        .admin-body {
            padding: 30px;
        }

        .filters-section {
            background: var(--light-color);
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 30px;
        }

        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            align-items: end;
        }

        .filter-group label {
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 5px;
            display: block;
        }

        .filter-group select,
        .filter-group input {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }

        .filter-actions {
            display: flex;
            gap: 10px;
        }

        .btn-filter {
            background: var(--primary-color);
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-filter:hover {
            background: var(--secondary-color);
            transform: translateY(-1px);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            border-left: 4px solid var(--primary-color);
        }

        .stat-card.success {
            border-left-color: var(--success-color);
        }

        .stat-card.warning {
            border-left-color: var(--warning-color);
        }

        .stat-card.info {
            border-left-color: var(--info-color);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 0.9rem;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-card.success .stat-number {
            color: var(--success-color);
        }

        .stat-card.warning .stat-number {
            color: var(--warning-color);
        }

        .stat-card.info .stat-number {
            color: var(--info-color);
        }

        .attendance-table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .table-header {
            background: var(--primary-color);
            color: white;
            padding: 15px 20px;
            font-weight: 600;
        }

        .attendance-list {
            max-height: 500px;
            overflow-y: auto;
        }

        .attendance-item {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr 1fr auto;
            gap: 15px;
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
            align-items: center;
        }

        .attendance-item:last-child {
            border-bottom: none;
        }

        .attendance-item:hover {
            background: #f8f9fa;
        }

        .user-info {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            color: var(--dark-color);
        }

        .user-username {
            font-size: 0.8rem;
            color: #666;
        }

        .attendance-time {
            font-family: 'Courier New', monospace;
            font-weight: 600;
            color: var(--primary-color);
        }

        .attendance-status {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
            text-align: center;
        }

        .status-in {
            background: #d4edda;
            color: #155724;
        }

        .status-out {
            background: #f8d7da;
            color: #721c24;
        }

        .attendance-date {
            color: #666;
            font-size: 0.9rem;
        }

        .attendance-note {
            font-size: 0.8rem;
            color: #888;
            font-style: italic;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            color: #666;
        }

        .empty-state i {
            font-size: 3rem;
            color: #ddd;
            margin-bottom: 15px;
        }

        @media (max-width: 768px) {
            .attendance-item {
                grid-template-columns: 1fr;
                gap: 8px;
            }
            
            .filters-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>👥 Dashboard Presenze Admin</h1>
            
            <div class="admin-nav">
                <a href="dashboard_segreteria.php" class="nav-btn">
                    <i class="fas fa-arrow-left"></i> Torna alla Dashboard
                </a>
                
                <div>
                    <a href="calendario_presenze.php" class="nav-btn">
                        <i class="fas fa-calendar-alt"></i> Calendario Presenze
                    </a>
                    <a href="admin_report_presenze.php" class="nav-btn">
                        <i class="fas fa-file-alt"></i> Report
                    </a>
                </div>
            </div>
        </div>
        
        <div class="admin-body">
            <!-- Filters -->
            <div class="filters-section">
                <h3>🔍 Filtri</h3>
                <form method="GET" class="filters-grid">
                    <div class="filter-group">
                        <label for="user">Utente</label>
                        <select name="user" id="user">
                            <option value="">Tutti gli utenti</option>
                            <?php foreach ($users as $user): ?>
                                <option value="<?= $user['id'] ?>" <?= $selectedUser == $user['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($user['nome'] . ' ' . $user['cognome']) ?> (<?= htmlspecialchars($user['nome_utente']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="date">Data</label>
                        <input type="date" name="date" id="date" value="<?= $selectedDate ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="month">Mese</label>
                        <input type="month" name="month" id="month" value="<?= $selectedMonth ?>">
                    </div>
                    
                    <div class="filter-actions">
                        <button type="submit" class="btn-filter">
                            <i class="fas fa-search"></i> Filtra
                        </button>
                        <a href="?" class="btn-filter" style="text-decoration: none;">
                            <i class="fas fa-times"></i> Reset
                        </a>
                    </div>
                </form>
            </div>
            
            <!-- Statistics -->
            <div class="stats-grid">
                <div class="stat-card success">
                    <div class="stat-number"><?= $stats['total_hours'] ?></div>
                    <div class="stat-label">Ore Totali Lavorate</div>
                </div>
                
                <div class="stat-card info">
                    <div class="stat-number"><?= $stats['total_entries'] ?></div>
                    <div class="stat-label">Entrate Totali</div>
                </div>
                
                <div class="stat-card warning">
                    <div class="stat-number"><?= $stats['total_exits'] ?></div>
                    <div class="stat-label">Uscite Totali</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-number"><?= $stats['active_users'] ?></div>
                    <div class="stat-label">Utenti Attivi Oggi</div>
                </div>
            </div>
            
            <!-- Recent Attendance -->
            <div class="attendance-table">
                <div class="table-header">
                    <h3>📋 Presenze Recenti</h3>
                </div>
                
                <div class="attendance-list">
                    <?php if (empty($recentAttendance)): ?>
                        <div class="empty-state">
                            <i class="fas fa-clock"></i>
                            <p>Nessuna presenza trovata per i filtri selezionati</p>
                        </div>
                    <?php else: ?>
                        <div class="attendance-item" style="background: #f8f9fa; font-weight: 600; color: #666;">
                            <div>Utente</div>
                            <div>Orario</div>
                            <div>Stato</div>
                            <div>Data</div>
                            <div>Note</div>
                        </div>
                        
                        <?php foreach ($recentAttendance as $record): ?>
                            <div class="attendance-item">
                                <div class="user-info">
                                    <div class="user-name">
                                        <?= htmlspecialchars($record['nome'] . ' ' . $record['cognome']) ?>
                                    </div>
                                    <div class="user-username">
                                        <?= htmlspecialchars($record['nome_utente']) ?>
                                    </div>
                                </div>
                                
                                <div class="attendance-time">
                                    <?php if ($record['ora_entrata']): ?>
                                        <?= date('H:i', strtotime($record['ora_entrata'])) ?>
                                    <?php elseif ($record['ora_uscita']): ?>
                                        <?= date('H:i', strtotime($record['ora_uscita'])) ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </div>
                                
                                <div class="attendance-status status-<?= $record['stato'] ?>">
                                    <?= $record['stato'] === 'in' ? 'Entrata' : 'Uscita' ?>
                                </div>
                                
                                <div class="attendance-date">
                                    <?= date('d/m/Y', strtotime($record['data'])) ?>
                                </div>
                                
                                <div class="attendance-note">
                                    <?= htmlspecialchars($record['note'] ?: '-') ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html> 