<?php
/**
 * Calendario Presenze - Auto Demolition Management System
 * 
 * Pagina per visualizzare le presenze in formato calendario semplificato
 */

require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';
require_once '../includes/presenze_functions.php';

// Initialize application
init_app();

// Verifica login
if (!is_logged_in()) {
    redirect('pages/login.php');
    exit;
}

// Get view type and date parameters
$view = $_GET['view'] ?? 'month'; // month, week, day
$currentDate = $_GET['date'] ?? date('Y-m-d');
$currentMonth = date('n', strtotime($currentDate));
$currentYear = date('Y', strtotime($currentDate));

// Get attendance data based on view
$attendanceData = [];
$summaryData = [];

switch ($view) {
    case 'month':
        $startDate = date('Y-m-01', strtotime($currentDate));
        $endDate = date('Y-m-t', strtotime($currentDate));
        $attendanceData = get_monthly_attendance_data($startDate, $endDate);
        $summaryData = get_monthly_summary($startDate, $endDate);
        break;
        
    case 'week':
        $weekStart = date('Y-m-d', strtotime('monday this week', strtotime($currentDate)));
        $weekEnd = date('Y-m-d', strtotime('sunday this week', strtotime($currentDate)));
        $attendanceData = get_weekly_attendance_data($weekStart, $weekEnd);
        $summaryData = get_weekly_summary($weekStart, $weekEnd);
        break;
        
    case 'day':
        $attendanceData = get_daily_attendance_data($currentDate);
        $summaryData = get_daily_summary($currentDate);
        break;
}

$page_title = 'Calendario Presenze';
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

        .calendar-container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            overflow: hidden;
        }

        .calendar-header {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 25px;
            text-align: center;
        }

        .calendar-header h1 {
            margin: 0;
            font-size: 1.8rem;
            font-weight: 700;
        }

        .calendar-nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 20px;
            flex-wrap: wrap;
            gap: 15px;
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
            font-size: 14px;
        }

        .nav-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            color: white;
            transform: translateY(-2px);
        }

        .nav-btn.active {
            background: rgba(255, 255, 255, 0.4);
            font-weight: 600;
        }

        .view-selector {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .current-period {
            font-size: 1.2rem;
            font-weight: 600;
            background: rgba(255, 255, 255, 0.2);
            padding: 8px 16px;
            border-radius: 8px;
        }

        .calendar-body {
            padding: 25px;
        }

        /* Summary Cards */
        .summary-section {
            margin-bottom: 30px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .summary-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            text-align: center;
            border-left: 4px solid var(--primary-color);
        }

        .summary-card.success {
            border-left-color: var(--success-color);
        }

        .summary-card.info {
            border-left-color: var(--info-color);
        }

        .summary-card.warning {
            border-left-color: var(--warning-color);
        }

        .summary-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 5px;
        }

        .summary-card.success .summary-number {
            color: var(--success-color);
        }

        .summary-card.info .summary-number {
            color: var(--info-color);
        }

        .summary-card.warning .summary-number {
            color: var(--warning-color);
        }

        .summary-label {
            font-size: 0.9rem;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Calendar Views */
        .calendar-view {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        /* Month View */
        .month-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 1px;
            background: #e9ecef;
        }

        .month-header {
            background: var(--primary-color);
            color: white;
            padding: 15px;
            text-align: center;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .month-day {
            background: white;
            min-height: 80px;
            padding: 10px;
            border: 1px solid #e9ecef;
            position: relative;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .month-day:hover {
            background: #f8f9fa;
        }

        .month-day.other-month {
            background: #f8f9fa;
            color: #6c757d;
        }

        .month-day.today {
            background: #e3f2fd;
            border: 2px solid var(--primary-color);
        }

        .month-day.has-attendance {
            background: linear-gradient(135deg, #f0f8ff, #e6f3ff);
            border: 1px solid #b3d9ff;
        }

        .day-number {
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 5px;
        }

        .day-attendance {
            font-size: 0.8rem;
            color: var(--success-color);
            font-weight: 600;
        }

        .day-entries {
            font-size: 0.7rem;
            color: var(--info-color);
            margin-top: 2px;
        }

        /* Week View */
        .week-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 1px;
            background: #e9ecef;
        }

        .week-day {
            background: white;
            padding: 15px;
            border: 1px solid #e9ecef;
            min-height: 120px;
        }

        .week-day-header {
            background: var(--primary-color);
            color: white;
            padding: 10px;
            text-align: center;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .week-day.today {
            background: #e3f2fd;
            border: 2px solid var(--primary-color);
        }

        .week-day.has-attendance {
            background: linear-gradient(135deg, #f0f8ff, #e6f3ff);
        }

        /* Day View */
        .day-view {
            padding: 20px;
        }

        .day-timeline {
            max-width: 600px;
            margin: 0 auto;
        }

        .timeline-item {
            display: flex;
            align-items: center;
            padding: 15px;
            border-left: 3px solid var(--primary-color);
            margin-bottom: 15px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .timeline-item.entry {
            border-left-color: var(--success-color);
        }

        .timeline-item.exit {
            border-left-color: var(--danger-color);
        }

        .timeline-item.shift {
            border-left-color: var(--primary-color);
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
        }

        .timeline-time {
            font-family: 'Courier New', monospace;
            font-weight: 600;
            font-size: 1.1rem;
            color: var(--primary-color);
            margin-right: 15px;
            min-width: 80px;
        }

        .timeline-status {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-right: 15px;
        }

        .timeline-status.entry {
            background: var(--success-color);
            color: white;
        }

        .timeline-status.exit {
            background: var(--danger-color);
            color: white;
        }

        .timeline-user {
            font-weight: 600;
            color: var(--dark-color);
        }

        .timeline-note {
            font-size: 0.9rem;
            color: #666;
            margin-top: 5px;
        }

        /* Popup Modal */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 12px;
            max-width: 500px;
            width: 100%;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
        }

        .modal-header {
            background: var(--primary-color);
            color: white;
            padding: 20px;
            border-radius: 12px 12px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin: 0;
        }

        .modal-close {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
            padding: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-body {
            padding: 20px;
        }

        .attendance-list {
            margin-bottom: 20px;
        }

        .attendance-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid #eee;
        }

        .attendance-item:last-child {
            border-bottom: none;
        }

        .attendance-user {
            font-weight: 600;
            color: var(--dark-color);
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
        }

        .attendance-status.entry {
            background: var(--success-color);
            color: white;
        }

        .attendance-status.exit {
            background: var(--danger-color);
            color: white;
        }

        .total-hours {
            background: var(--light-color);
            padding: 15px;
            border-radius: 8px;
            text-align: center;
            margin-top: 15px;
        }

        .total-hours-number {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 5px;
        }

        .total-hours-label {
            font-size: 0.9rem;
            color: #666;
        }

        /* Mobile Responsive */
        @media (max-width: 768px) {
            body {
                padding: 10px;
            }
            
            .calendar-container {
                border-radius: 8px;
            }
            
            .calendar-header {
                padding: 20px 15px;
            }
            
            .calendar-header h1 {
                font-size: 1.5rem;
            }
            
            .calendar-nav {
                flex-direction: column;
                gap: 10px;
            }
            
            .view-selector {
                justify-content: center;
            }
            
            .calendar-body {
                padding: 20px 15px;
            }
            
            .summary-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 15px;
            }
            
            .summary-card {
                padding: 15px;
            }
            
            .summary-number {
                font-size: 1.5rem;
            }
            
            .month-day {
                min-height: 60px;
                padding: 8px;
            }
            
            .day-number {
                font-size: 0.9rem;
            }
            
            .day-attendance {
                font-size: 0.7rem;
            }
            
            .week-day {
                padding: 10px;
                min-height: 100px;
            }
            
            .modal-content {
                margin: 10px;
                max-height: 90vh;
            }
        }

        @media (max-width: 480px) {
            .summary-grid {
                grid-template-columns: 1fr;
            }
            
            .month-day {
                min-height: 50px;
                padding: 5px;
            }
            
            .day-number {
                font-size: 0.8rem;
            }
            
            .day-attendance {
                font-size: 0.6rem;
            }
        }
    </style>
</head>
<body>
    <div class="calendar-container">
        <div class="calendar-header">
            <h1>📅 Calendario Presenze</h1>
            
            <div class="calendar-nav">
                <a href="dashboard_segreteria.php" class="nav-btn">
                    <i class="fas fa-arrow-left"></i> Torna alla Dashboard
                </a>
                
                <div class="view-selector">
                    <a href="?view=month&date=<?= $currentDate ?>" class="nav-btn <?= $view === 'month' ? 'active' : '' ?>">
                        <i class="fas fa-calendar-alt"></i> Mese
                    </a>
                    <a href="?view=week&date=<?= $currentDate ?>" class="nav-btn <?= $view === 'week' ? 'active' : '' ?>">
                        <i class="fas fa-calendar-week"></i> Settimana
                    </a>
                    <a href="?view=day&date=<?= $currentDate ?>" class="nav-btn <?= $view === 'day' ? 'active' : '' ?>">
                        <i class="fas fa-calendar-day"></i> Giorno
                    </a>
                </div>
                
                <div class="current-period">
                    <?php
                    switch ($view) {
                        case 'month':
                            echo date('F Y', strtotime($currentDate));
                            break;
                        case 'week':
                            $weekStart = date('d/m', strtotime('monday this week', strtotime($currentDate)));
                            $weekEnd = date('d/m/Y', strtotime('sunday this week', strtotime($currentDate)));
                            echo "$weekStart - $weekEnd";
                            break;
                        case 'day':
                            echo date('d/m/Y', strtotime($currentDate));
                            break;
                    }
                    ?>
                </div>
                
                <div>
                    <?php
                    $prevDate = '';
                    $nextDate = '';
                    
                    switch ($view) {
                        case 'month':
                            $prevDate = date('Y-m-d', strtotime($currentDate . ' -1 month'));
                            $nextDate = date('Y-m-d', strtotime($currentDate . ' +1 month'));
                            break;
                        case 'week':
                            $prevDate = date('Y-m-d', strtotime($currentDate . ' -1 week'));
                            $nextDate = date('Y-m-d', strtotime($currentDate . ' +1 week'));
                            break;
                        case 'day':
                            $prevDate = date('Y-m-d', strtotime($currentDate . ' -1 day'));
                            $nextDate = date('Y-m-d', strtotime($currentDate . ' +1 day'));
                            break;
                    }
                    ?>
                    
                    <a href="?view=<?= $view ?>&date=<?= $prevDate ?>" class="nav-btn">
                        <i class="fas fa-chevron-left"></i> Precedente
                    </a>
                    <a href="?view=<?= $view ?>&date=<?= $nextDate ?>" class="nav-btn">
                        Successivo <i class="fas fa-chevron-right"></i>
                    </a>
                </div>
            </div>
        </div>
        
        <div class="calendar-body">
            <!-- Summary Section -->
            <div class="summary-section">
                <div class="summary-grid">
                    <div class="summary-card success">
                        <div class="summary-number"><?= $summaryData['total_hours'] ?? '00:00' ?></div>
                        <div class="summary-label">Ore Totali</div>
                    </div>
                    
                    <div class="summary-card info">
                        <div class="summary-number"><?= $summaryData['total_entries'] ?? 0 ?></div>
                        <div class="summary-label">Entrate</div>
                    </div>
                    
                    <div class="summary-card warning">
                        <div class="summary-number"><?= $summaryData['total_exits'] ?? 0 ?></div>
                        <div class="summary-label">Uscite</div>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-number"><?= $summaryData['active_users'] ?? 0 ?></div>
                        <div class="summary-label">Utenti Attivi</div>
                    </div>
                </div>
            </div>
            
            <!-- Calendar View -->
            <div class="calendar-view">
                <?php if ($view === 'month'): ?>
                    <!-- Month View -->
                    <div class="month-grid">
                        <div class="month-header">Lun</div>
                        <div class="month-header">Mar</div>
                        <div class="month-header">Mer</div>
                        <div class="month-header">Gio</div>
                        <div class="month-header">Ven</div>
                        <div class="month-header">Sab</div>
                        <div class="month-header">Dom</div>
                        
                        <?php
                        $firstDay = date('N', strtotime($startDate));
                        $daysInMonth = date('t', strtotime($startDate));
                        $today = date('Y-m-d');
                        
                        // Previous month days
                        $prevMonth = date('Y-m-d', strtotime($startDate . ' -1 day'));
                        $daysInPrevMonth = date('t', strtotime($prevMonth));
                        
                        for ($i = $firstDay - 1; $i > 0; $i--) {
                            $day = $daysInPrevMonth - $i + 1;
                            $date = date('Y-m-d', strtotime($prevMonth . " +$day days"));
                            echo "<div class='month-day other-month'>";
                            echo "<div class='day-number'>$day</div>";
                            echo "</div>";
                        }
                        
                        // Current month days
                        for ($day = 1; $day <= $daysInMonth; $day++) {
                            $date = date('Y-m-d', strtotime($startDate . " +" . ($day - 1) . " days"));
                            $isToday = $date === $today;
                            $hasAttendance = isset($attendanceData[$date]);
                            $dayData = $attendanceData[$date] ?? null;
                            
                            echo "<div class='month-day" . ($isToday ? ' today' : '') . ($hasAttendance ? ' has-attendance' : '') . "' onclick='showDayDetails(\"$date\", " . json_encode($dayData) . ")'>";
                            echo "<div class='day-number'>$day</div>";
                            
                            if ($hasAttendance && $dayData) {
                                echo "<div class='day-attendance'>{$dayData['total_hours']}</div>";
                                echo "<div class='day-entries'>{$dayData['entries']} E, {$dayData['exits']} U</div>";
                                
                                if (!empty($dayData['shifts'])) {
                                    echo "<div style='margin-top: 10px;'>";
                                    foreach (array_slice($dayData['shifts'], 0, 3) as $shift) {
                                        $entryTime = substr($shift['ora_entrata'], 0, 5);
                                        $exitTime = substr($shift['ora_uscita'], 0, 5);
                                        
                                        echo "<div style='font-size: 0.8rem; margin-bottom: 2px; background: #f8f9fa; padding: 3px 6px; border-radius: 4px;'>";
                                        echo "<div style='font-weight: 600; color: var(--primary-color);'>" . htmlspecialchars($shift['nome'] . ' ' . $shift['cognome']) . "</div>";
                                        echo "<div style='font-size: 0.7rem; color: #666;'>";
                                        echo "<span style='color: var(--success-color);'>E: $entryTime</span> - <span style='color: var(--danger-color);'>U: $exitTime</span>";
                                        echo " <span style='color: var(--info-color); font-weight: 600;'>({$shift['duration_formatted']})</span>";
                                        echo "</div>";
                                        echo "</div>";
                                    }
                                    if (count($dayData['shifts']) > 3) {
                                        echo "<div style='font-size: 0.7rem; color: #666;'>+ " . (count($dayData['shifts']) - 3) . " altri turni</div>";
                                    }
                                    echo "</div>";
                                }
                            } else {
                                echo "<div style='padding: 10px; text-align: center; color: #666; font-size: 0.9rem;'>Nessuna presenza</div>";
                            }
                            
                            echo "</div>";
                        }
                        
                        // Next month days
                        $remainingDays = 42 - ($firstDay - 1 + $daysInMonth);
                        for ($day = 1; $day <= $remainingDays; $day++) {
                            echo "<div class='month-day other-month'>";
                            echo "<div class='day-number'>$day</div>";
                            echo "</div>";
                        }
                        ?>
                    </div>
                    
                <?php elseif ($view === 'week'): ?>
                    <!-- Week View -->
                    <div class="week-grid">
                        <?php
                        $weekDays = ['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'];
                        $weekStart = date('Y-m-d', strtotime('monday this week', strtotime($currentDate)));
                        
                        for ($i = 0; $i < 7; $i++) {
                            $date = date('Y-m-d', strtotime($weekStart . " +$i days"));
                            $dayName = $weekDays[$i];
                            $isToday = $date === date('Y-m-d');
                            $hasAttendance = isset($attendanceData[$date]);
                            $dayData = $attendanceData[$date] ?? null;
                            
                            echo "<div class='week-day" . ($isToday ? ' today' : '') . ($hasAttendance ? ' has-attendance' : '') . "'>";
                            echo "<div class='week-day-header'>$dayName " . date('d/m', strtotime($date)) . "</div>";
                            
                            if ($hasAttendance && $dayData) {
                                echo "<div style='padding: 10px;'>";
                                echo "<div style='font-size: 1.2rem; font-weight: 600; color: var(--success-color); margin-bottom: 5px;'>{$dayData['total_hours']}</div>";
                                echo "<div style='font-size: 0.9rem; color: var(--info-color);'>{$dayData['entries']} entrate, {$dayData['exits']} uscite</div>";
                                
                                                                 if (!empty($dayData['records'])) {
                                     echo "<div style='margin-top: 10px;'>";
                                     foreach (array_slice($dayData['records'], 0, 3) as $record) {
                                         $time = '-';
                                         if ($record['ora_entrata']) {
                                             $time = substr($record['ora_entrata'], 0, 5); // Get HH:MM from HH:MM:SS
                                         } elseif ($record['ora_uscita']) {
                                             $time = substr($record['ora_uscita'], 0, 5); // Get HH:MM from HH:MM:SS
                                         }
                                         $status = $record['stato'] === 'in' ? 'E' : 'U';
                                         $statusColor = $record['stato'] === 'in' ? 'var(--success-color)' : 'var(--danger-color)';
                                         
                                         echo "<div style='font-size: 0.8rem; margin-bottom: 2px;'>";
                                         echo "<span style='color: $statusColor; font-weight: 600;'>$status</span> $time - " . htmlspecialchars($record['nome'] . ' ' . $record['cognome']);
                                         echo "</div>";
                                     }
                                     if (count($dayData['records']) > 3) {
                                         echo "<div style='font-size: 0.7rem; color: #666;'>+ " . (count($dayData['records']) - 3) . " altre</div>";
                                     }
                                     echo "</div>";
                                 }
                                echo "</div>";
                            } else {
                                echo "<div style='padding: 10px; text-align: center; color: #666; font-size: 0.9rem;'>Nessuna presenza</div>";
                            }
                            
                            echo "</div>";
                        }
                        ?>
                    </div>
                    
                <?php else: ?>
                                        <!-- Day View -->
                    <div class="day-view">
                        <div class="day-timeline">
                            <?php if (!empty($attendanceData)): ?>
                                <?php foreach ($attendanceData as $shift): ?>
                                    <div class="timeline-item shift">
                                        <div class="timeline-time">
                                            <div style="font-size: 0.9rem; color: var(--success-color); font-weight: 600;">
                                                <?= substr($shift['ora_entrata'], 0, 5) ?>
                                            </div>
                                            <div style="font-size: 0.9rem; color: var(--danger-color); font-weight: 600;">
                                                <?= substr($shift['ora_uscita'], 0, 5) ?>
                                            </div>
                                        </div>
                                        
                                        <div class="timeline-status shift">
                                            <div style="background: var(--success-color); color: white; padding: 2px 6px; border-radius: 3px; font-size: 0.7rem; margin-bottom: 2px;">
                                                Entrata
                                            </div>
                                            <div style="background: var(--danger-color); color: white; padding: 2px 6px; border-radius: 3px; font-size: 0.7rem;">
                                                Uscita
                                            </div>
                                        </div>
                                        
                                        <div style="flex: 1;">
                                            <div class="timeline-user">
                                                <?= htmlspecialchars($shift['nome'] . ' ' . $shift['cognome']) ?>
                                            </div>
                                            <div style="font-size: 0.9rem; color: var(--info-color); font-weight: 600; margin-top: 2px;">
                                                Durata: <?= $shift['duration_formatted'] ?>
                                            </div>
                                            <?php if ($shift['note_entrata'] || $shift['note_uscita']): ?>
                                                <div class="timeline-note">
                                                    <?php if ($shift['note_entrata']): ?>
                                                        <div><strong>Entrata:</strong> <?= htmlspecialchars($shift['note_entrata']) ?></div>
                                                    <?php endif; ?>
                                                    <?php if ($shift['note_uscita']): ?>
                                                        <div><strong>Uscita:</strong> <?= htmlspecialchars($shift['note_uscita']) ?></div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div style="text-align: center; padding: 40px; color: #666;">
                                    <i class="fas fa-clock" style="font-size: 3rem; color: #ddd; margin-bottom: 15px;"></i>
                                    <p>Nessuna presenza registrata per questo giorno</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal for day details -->
    <div class="modal-overlay" id="dayModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle">Dettagli Presenze</h3>
                <button class="modal-close" onclick="closeModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body" id="modalBody">
                <!-- Content will be loaded here -->
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        function showDayDetails(date, dayData) {
            if (!dayData) return;
            
            const modal = document.getElementById('dayModal');
            const modalTitle = document.getElementById('modalTitle');
            const modalBody = document.getElementById('modalBody');
            
            // Format date properly - date is already in YYYY-MM-DD format
            const dateObj = new Date(date + 'T00:00:00');
            const dateFormatted = dateObj.toLocaleDateString('it-IT', {
                weekday: 'long',
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });
            
            modalTitle.textContent = `Dettagli Presenze - ${dateFormatted}`;
            
            let html = '<div class="attendance-list">';
            
            if (dayData.shifts && dayData.shifts.length > 0) {
                dayData.shifts.forEach(shift => {
                    const entryTime = shift.ora_entrata.substring(0, 5);
                    const exitTime = shift.ora_uscita.substring(0, 5);
                    
                    html += `
                        <div class="attendance-item" style="border: 2px solid #e9ecef; border-radius: 8px; padding: 15px; margin-bottom: 15px; background: #f8f9fa;">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 10px;">
                                <div>
                                    <div class="attendance-user" style="font-size: 1.1rem; margin-bottom: 5px;">${shift.nome} ${shift.cognome}</div>
                                    <div style="font-size: 0.9rem; color: var(--info-color); font-weight: 600;">
                                        Durata: ${shift.duration_formatted}
                                    </div>
                                </div>
                                <div style="text-align: right;">
                                    <div style="display: flex; gap: 10px; margin-bottom: 5px;">
                                        <div style="background: var(--success-color); color: white; padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: 600;">
                                            E: ${entryTime}
                                        </div>
                                        <div style="background: var(--danger-color); color: white; padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: 600;">
                                            U: ${exitTime}
                                        </div>
                                    </div>
                                </div>
                            </div>
                            ${(shift.note_entrata || shift.note_uscita) ? `
                                <div style="border-top: 1px solid #dee2e6; padding-top: 10px; margin-top: 10px;">
                                    ${shift.note_entrata ? `<div style="font-size: 0.9rem; margin-bottom: 5px;"><strong style="color: var(--success-color);">Entrata:</strong> ${shift.note_entrata}</div>` : ''}
                                    ${shift.note_uscita ? `<div style="font-size: 0.9rem;"><strong style="color: var(--danger-color);">Uscita:</strong> ${shift.note_uscita}</div>` : ''}
                                </div>
                            ` : ''}
                        </div>
                    `;
                });
            } else {
                html += '<p style="text-align: center; color: #666;">Nessuna presenza registrata</p>';
            }
            
            html += '</div>';
            
            if (dayData.total_hours && dayData.total_hours !== '00:00') {
                html += `
                    <div class="total-hours">
                        <div class="total-hours-number">${dayData.total_hours}</div>
                        <div class="total-hours-label">Ore Totali Lavorate</div>
                    </div>
                `;
            }
            
            modalBody.innerHTML = html;
            modal.classList.add('active');
        }
        
        function closeModal() {
            const modal = document.getElementById('dayModal');
            modal.classList.remove('active');
        }
        
        // Close modal when clicking outside
        document.getElementById('dayModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
            }
        });
    </script>
</body>
</html> 