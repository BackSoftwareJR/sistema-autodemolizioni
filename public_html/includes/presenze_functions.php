<?php
/**
 * Presenze Functions for Auto Demolition Management System
 * 
 * Handles attendance tracking, reports generation and email sending
 */

require_once 'config.php';
require_once 'config.email.php';
require_once 'db.php';
require_once 'functions.php';

// Include Composer autoloader for PHPMailer
require_once __DIR__ . '/../vendor/autoload.php';

// Include email templates
require_once __DIR__ . '/../templates/email/daily_report.php';
require_once __DIR__ . '/../templates/email/weekly_report.php';
require_once __DIR__ . '/../templates/email/monthly_report.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

/**
 * Get current attendance status for a user
 * 
 * @param int $userId User ID
 * @return array|null Current attendance record or null if not clocked in
 */
function get_current_attendance($userId) {
    $today = date('Y-m-d');
    
    // Get the most recent record for today
    $latestRecord = db_get_row(
        "SELECT * FROM presenze WHERE utente_id = ? AND data = ? ORDER BY id DESC LIMIT 1",
        [$userId, $today]
    );
    
    // If the latest record is an 'in' status, the user is still clocked in
    if ($latestRecord && $latestRecord['stato'] === 'in') {
        return $latestRecord;
    }
    
    return null;
}

/**
 * Check if user has an active attendance session
 * 
 * @param int $userId User ID
 * @return bool True if user has an active session
 */
function has_active_attendance($userId) {
    $currentAttendance = get_current_attendance($userId);
    return $currentAttendance !== null;
}

/**
 * Calculate elapsed time since clock in
 * 
 * @param int $userId User ID
 * @return array Elapsed time information
 */
function get_elapsed_time_since_clock_in($userId) {
    $currentAttendance = get_current_attendance($userId);
    
    if (!$currentAttendance) {
        return [
            'is_active' => false,
            'elapsed_seconds' => 0,
            'elapsed_formatted' => '00:00:00',
            'clock_in_time' => null
        ];
    }
    
    $clockInTime = strtotime($currentAttendance['ora_entrata']);
    $currentTime = time();
    $elapsedSeconds = $currentTime - $clockInTime;
    
    $hours = floor($elapsedSeconds / 3600);
    $minutes = floor(($elapsedSeconds % 3600) / 60);
    $seconds = $elapsedSeconds % 60;
    
    return [
        'is_active' => true,
        'elapsed_seconds' => $elapsedSeconds,
        'elapsed_formatted' => sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds),
        'clock_in_time' => $currentAttendance['ora_entrata'],
        'clock_in_timestamp' => $clockInTime
    ];
}

/**
 * Get today's total working hours for a user
 * 
 * @param int $userId User ID
 * @return array Total hours worked today
 */
function get_today_total_hours($userId) {
    $today = date('Y-m-d');
    
    // Get all attendance records for today
    $records = db_get_rows(
        "SELECT * FROM presenze WHERE utente_id = ? AND data = ? ORDER BY id ASC",
        [$userId, $today]
    );
    
    $totalSeconds = 0;
    $entries = 0;
    $exits = 0;
    $currentEntry = null;
    
    foreach ($records as $record) {
        if ($record['stato'] === 'in') {
            $entries++;
            $currentEntry = $record;
        } elseif ($record['stato'] === 'out' && $currentEntry) {
            $exits++;
            // Calculate time between entry and exit
            $entryTime = strtotime($currentEntry['ora_entrata']);
            $exitTime = strtotime($record['ora_uscita']);
            $totalSeconds += ($exitTime - $entryTime);
            $currentEntry = null; // Reset for next pair
        }
    }
    
    $hours = floor($totalSeconds / 3600);
    $minutes = floor(($totalSeconds % 3600) / 60);
    $seconds = $totalSeconds % 60;
    
    return [
        'total_seconds' => $totalSeconds,
        'total_hours' => sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds),
        'entries' => $entries,
        'exits' => $exits
    ];
}

/**
 * Get today's attendance history for a user
 * 
 * @param int $userId User ID
 * @return array Attendance records for today
 */
function get_today_attendance_history($userId) {
    $today = date('Y-m-d');
    
    return db_get_rows(
        "SELECT * FROM presenze WHERE utente_id = ? AND data = ? ORDER BY id ASC",
        [$userId, $today]
    );
}

/**
 * Get attendance statistics for admin dashboard
 * 
 * @param string $month Year-month format (YYYY-MM)
 * @param int|null $userId Optional user filter
 * @return array Statistics
 */
function get_attendance_statistics($month, $userId = null) {
    $startDate = date('Y-m-01', strtotime("$month-01"));
    $endDate = date('Y-m-t', strtotime("$month-01"));
    
    $whereClause = "WHERE data BETWEEN ? AND ?";
    $params = [$startDate, $endDate];
    
    if ($userId) {
        $whereClause .= " AND utente_id = ?";
        $params[] = $userId;
    }
    
    // Get all records for the period
    $records = db_get_rows(
        "SELECT * FROM presenze $whereClause ORDER BY id ASC",
        $params
    );
    
    $totalSeconds = 0;
    $totalEntries = 0;
    $totalExits = 0;
    $currentEntry = null;
    
    foreach ($records as $record) {
        if ($record['stato'] === 'in') {
            $totalEntries++;
            $currentEntry = $record;
        } elseif ($record['stato'] === 'out' && $currentEntry) {
            $totalExits++;
            $entryTime = strtotime($currentEntry['ora_entrata']);
            $exitTime = strtotime($record['ora_uscita']);
            $totalSeconds += ($exitTime - $entryTime);
            $currentEntry = null;
        }
    }
    
    $hours = floor($totalSeconds / 3600);
    $minutes = floor(($totalSeconds % 3600) / 60);
    
    // Get active users today
    $today = date('Y-m-d');
    $activeUsersQuery = "SELECT COUNT(DISTINCT utente_id) as count FROM presenze WHERE data = ? AND stato = 'in'";
    $activeUsersParams = [$today];
    
    if ($userId) {
        $activeUsersQuery .= " AND utente_id = ?";
        $activeUsersParams[] = $userId;
    }
    
    $activeUsersResult = db_get_row($activeUsersQuery, $activeUsersParams);
    $activeUsers = $activeUsersResult['count'] ?? 0;
    
    return [
        'total_hours' => sprintf('%02d:%02d', $hours, $minutes),
        'total_entries' => $totalEntries,
        'total_exits' => $totalExits,
        'active_users' => $activeUsers
    ];
}

/**
 * Get recent attendance records for admin dashboard
 * 
 * @param int|null $userId Optional user filter
 * @param int $limit Number of records to return
 * @return array Recent attendance records
 */
function get_recent_attendance_records($userId = null, $limit = 20) {
    $whereClause = "";
    $params = [];
    
    if ($userId) {
        $whereClause = "WHERE p.utente_id = ?";
        $params[] = $userId;
    }
    
    $query = "
        SELECT p.*, u.nome, u.cognome, u.nome_utente
        FROM presenze p
        JOIN utenti u ON p.utente_id = u.id
        $whereClause
        ORDER BY p.id DESC
        LIMIT ?
    ";
    
    $params[] = $limit;
    
    return db_get_rows($query, $params);
}

/**
 * Start attendance (clock in)
 * 
 * @param int $userId User ID
 * @param string $note Optional note
 * @return bool Success status
 */
function start_attendance($userId, $note = '') {
    $today = date('Y-m-d');
    $currentTime = date('H:i:s');
    
    $data = [
        'utente_id' => $userId,
        'data' => $today,
        'ora_entrata' => $currentTime,
        'stato' => 'in',
        'note' => $note
    ];
    
    $insertId = db_insert('presenze', $data);
    
    if ($insertId) {
        log_action('presenza_entrata', "Utente ID $userId ha iniziato il turno alle $currentTime");
        return true;
    }
    
    return false;
}

/**
 * End attendance (clock out)
 * 
 * @param int $userId User ID
 * @param string $note Optional note
 * @return bool Success status
 */
function end_attendance($userId, $note = '') {
    $today = date('Y-m-d');
    $currentTime = date('H:i:s');
    
    // Create new record for clock out
    $data = [
        'utente_id' => $userId,
        'data' => $today,
        'ora_uscita' => $currentTime,
        'stato' => 'out',
        'note' => $note
    ];
    
    $insertId = db_insert('presenze', $data);
    
    if ($insertId) {
        log_action('presenza_uscita', "Utente ID $userId ha terminato il turno alle $currentTime");
        return true;
    }
    
    return false;
}

/**
 * Calculate working hours for a day
 * 
 * @param string $timeIn Entry time (H:i:s)
 * @param string $timeOut Exit time (H:i:s)
 * @return array Hours, minutes, seconds
 */
function calculate_working_hours($timeIn, $timeOut) {
    $timeInSeconds = strtotime($timeIn);
    $timeOutSeconds = strtotime($timeOut);
    
    if ($timeInSeconds === false || $timeOutSeconds === false) {
        return ['hours' => 0, 'minutes' => 0, 'seconds' => 0];
    }
    
    $diffSeconds = $timeOutSeconds - $timeInSeconds;
    
    if ($diffSeconds < 0) {
        return ['hours' => 0, 'minutes' => 0, 'seconds' => 0];
    }
    
    $hours = floor($diffSeconds / 3600);
    $minutes = floor(($diffSeconds % 3600) / 60);
    $seconds = $diffSeconds % 60;
    
    return [
        'hours' => $hours,
        'minutes' => $minutes,
        'seconds' => $seconds,
        'total_seconds' => $diffSeconds
    ];
}

/**
 * Format working hours for display
 * 
 * @param array $hours Hours array from calculate_working_hours
 * @return string Formatted time string
 */
function format_working_hours($hours) {
    return sprintf('%02d:%02d:%02d', $hours['hours'], $hours['minutes'], $hours['seconds']);
}

/**
 * Get daily attendance report
 * 
 * @param string $date Date in Y-m-d format
 * @return array Report data
 */
function get_daily_attendance_report($date = null) {
    if (!$date) {
        $date = date('Y-m-d');
    }
    
    // Prima otteniamo tutti i record di presenze per la data
    $query = "
        SELECT p.*, u.nome, u.cognome, u.nome_utente
        FROM presenze p
        JOIN utenti u ON p.utente_id = u.id
        WHERE p.data = ?
        ORDER BY p.ora_entrata ASC
    ";
    
    $attendance = db_get_rows($query, [$date]);
    
    // Raggruppiamo per utente per creare i turni
    $usersData = [];
    foreach ($attendance as $record) {
        $userId = $record['utente_id'];
        
        if (!isset($usersData[$userId])) {
            $usersData[$userId] = [
                'id' => $userId,
                'nome' => $record['nome'],
                'cognome' => $record['cognome'],
                'nome_utente' => $record['nome_utente'],
                'shifts' => [],
                'total_hours' => 0
            ];
        }
        
        // Aggiungiamo il record al turno appropriato
        if ($record['stato'] === 'in') {
            // Cerca un turno aperto o creane uno nuovo
            $foundShift = false;
            foreach ($usersData[$userId]['shifts'] as &$shift) {
                if (!isset($shift['uscita'])) {
                    $shift['entrata'] = $record['ora_entrata'];
                    $shift['note_entrata'] = $record['note'];
                    $foundShift = true;
                    break;
                }
            }
            
            if (!$foundShift) {
                $usersData[$userId]['shifts'][] = [
                    'entrata' => $record['ora_entrata'],
                    'note_entrata' => $record['note']
                ];
            }
        } elseif ($record['stato'] === 'out') {
            // Cerca un turno aperto per chiuderlo
            foreach ($usersData[$userId]['shifts'] as &$shift) {
                if (!isset($shift['uscita'])) {
                    $shift['uscita'] = $record['ora_uscita'];
                    $shift['note_uscita'] = $record['note'];
                    
                    // Calcola le ore lavorate
                    if ($shift['entrata'] && $shift['uscita']) {
                        $workingHours = calculate_working_hours($shift['entrata'], $shift['uscita']);
                        $shift['durata'] = format_working_hours($workingHours);
                        $shift['ore_secondi'] = $workingHours['total_seconds'];
                        $usersData[$userId]['total_hours'] += $workingHours['total_seconds'];
                    }
                    break;
                }
            }
        }
    }
    
    // Calcola le statistiche totali
    $totalHours = 0;
    $totalEmployees = 0;
    $employeesWithShifts = [];
    
    foreach ($usersData as $user) {
        if (!empty($user['shifts'])) {
            $totalEmployees++;
            $totalHours += $user['total_hours'];
            $employeesWithShifts[] = $user;
        }
    }
    
    $report = [
        'date' => $date,
        'total_employees' => $totalEmployees, // Solo utenti con turni completati
        'present_today' => $totalEmployees,
        'total_hours' => $totalHours,
        'total_hours_formatted' => format_working_hours([
            'hours' => floor($totalHours / 3600),
            'minutes' => floor(($totalHours % 3600) / 60),
            'seconds' => $totalHours % 60
        ]),
        'users' => $employeesWithShifts
    ];
    
    return $report;
}

/**
 * Get weekly attendance report
 * 
 * @param string $startDate Start date in Y-m-d format
 * @return array Report data
 */
function get_weekly_attendance_report($startDate = null) {
    if (!$startDate) {
        $startDate = date('Y-m-d', strtotime('monday this week'));
    }
    
    $endDate = date('Y-m-d', strtotime($startDate . ' +6 days'));
    
    $query = "
        SELECT p.*, u.nome, u.cognome, u.nome_utente
        FROM presenze p
        JOIN utenti u ON p.utente_id = u.id
        WHERE p.data BETWEEN ? AND ?
        ORDER BY p.data ASC, p.ora_entrata ASC
    ";
    
    $attendance = db_get_rows($query, [$startDate, $endDate]);
    
    $report = [
        'start_date' => $startDate,
        'end_date' => $endDate,
        'total_employees' => 0,
        'total_hours' => 0,
        'days' => [],
        'employees_summary' => []
    ];
    
    // Group by date
    $daysData = [];
    $employeesData = [];
    
    foreach ($attendance as $record) {
        $date = $record['data'];
        
        if (!isset($daysData[$date])) {
            $daysData[$date] = [];
        }
        
        $workingHours = ['hours' => 0, 'minutes' => 0, 'seconds' => 0];
        
        if ($record['ora_entrata'] && $record['ora_uscita']) {
            $workingHours = calculate_working_hours($record['ora_entrata'], $record['ora_uscita']);
            $report['total_hours'] += $workingHours['total_seconds'];
        }
        
        $employeeRecord = [
            'id' => $record['id'],
            'user_id' => $record['utente_id'],
            'nome' => $record['nome'],
            'cognome' => $record['cognome'],
            'nome_utente' => $record['nome_utente'],
            'ora_entrata' => $record['ora_entrata'],
            'ora_uscita' => $record['ora_uscita'],
            'stato' => $record['stato'],
            'working_hours' => $workingHours,
            'formatted_hours' => format_working_hours($workingHours)
        ];
        
        $daysData[$date][] = $employeeRecord;
        
        // Track employee summary
        $employeeKey = $record['utente_id'];
        if (!isset($employeesData[$employeeKey])) {
            $employeesData[$employeeKey] = [
                'user_id' => $record['utente_id'],
                'nome' => $record['nome'],
                'cognome' => $record['cognome'],
                'nome_utente' => $record['nome_utente'],
                'total_hours' => 0,
                'days_worked' => 0
            ];
        }
        
        $employeesData[$employeeKey]['total_hours'] += $workingHours['total_seconds'];
        $employeesData[$employeeKey]['days_worked']++;
    }
    
    // Format days data
    foreach ($daysData as $date => $employees) {
        $report['days'][] = [
            'date' => $date,
            'day_name' => date('l', strtotime($date)),
            'employees' => $employees,
            'total_employees' => count($employees)
        ];
    }
    
    // Format employees summary
    foreach ($employeesData as $employee) {
        $report['employees_summary'][] = [
            'user_id' => $employee['user_id'],
            'nome' => $employee['nome'],
            'cognome' => $employee['cognome'],
            'nome_utente' => $employee['nome_utente'],
            'total_hours' => format_working_hours([
                'hours' => floor($employee['total_hours'] / 3600),
                'minutes' => floor(($employee['total_hours'] % 3600) / 60),
                'seconds' => $employee['total_hours'] % 60
            ]),
            'days_worked' => $employee['days_worked']
        ];
    }
    
    $report['total_employees'] = count($employeesData);
    $report['total_hours_formatted'] = format_working_hours([
        'hours' => floor($report['total_hours'] / 3600),
        'minutes' => floor(($report['total_hours'] % 3600) / 60),
        'seconds' => $report['total_hours'] % 60
    ]);
    
    return $report;
}

/**
 * Get monthly attendance report
 * 
 * @param string $yearMonth Year and month in Y-m format
 * @return array Report data
 */
function get_monthly_attendance_report($yearMonth = null) {
    if (!$yearMonth) {
        $yearMonth = date('Y-m');
    }
    
    $startDate = $yearMonth . '-01';
    $endDate = date('Y-m-t', strtotime($startDate));
    
    $query = "
        SELECT p.*, u.nome, u.cognome, u.nome_utente
        FROM presenze p
        JOIN utenti u ON p.utente_id = u.id
        WHERE p.data BETWEEN ? AND ?
        ORDER BY p.data ASC, p.ora_entrata ASC
    ";
    
    $attendance = db_get_rows($query, [$startDate, $endDate]);
    
    $report = [
        'year_month' => $yearMonth,
        'start_date' => $startDate,
        'end_date' => $endDate,
        'total_employees' => 0,
        'total_hours' => 0,
        'working_days' => 0,
        'employees_summary' => []
    ];
    
    // Group by employee
    $employeesData = [];
    $workingDays = [];
    
    foreach ($attendance as $record) {
        $date = $record['data'];
        $employeeKey = $record['utente_id'];
        
        if (!isset($employeesData[$employeeKey])) {
            $employeesData[$employeeKey] = [
                'user_id' => $record['utente_id'],
                'nome' => $record['nome'],
                'cognome' => $record['cognome'],
                'nome_utente' => $record['nome_utente'],
                'total_hours' => 0,
                'days_worked' => 0,
                'days' => []
            ];
        }
        
        $workingHours = ['hours' => 0, 'minutes' => 0, 'seconds' => 0];
        
        if ($record['ora_entrata'] && $record['ora_uscita']) {
            $workingHours = calculate_working_hours($record['ora_entrata'], $record['ora_uscita']);
            $employeesData[$employeeKey]['total_hours'] += $workingHours['total_seconds'];
            $employeesData[$employeeKey]['days_worked']++;
            $report['total_hours'] += $workingHours['total_seconds'];
        }
        
        $employeesData[$employeeKey]['days'][] = [
            'date' => $date,
            'ora_entrata' => $record['ora_entrata'],
            'ora_uscita' => $record['ora_uscita'],
            'working_hours' => $workingHours,
            'formatted_hours' => format_working_hours($workingHours)
        ];
        
        $workingDays[$date] = true;
    }
    
    $report['working_days'] = count($workingDays);
    
    // Format employees summary
    foreach ($employeesData as $employee) {
        $report['employees_summary'][] = [
            'user_id' => $employee['user_id'],
            'nome' => $employee['nome'],
            'cognome' => $employee['cognome'],
            'nome_utente' => $employee['nome_utente'],
            'total_hours' => format_working_hours([
                'hours' => floor($employee['total_hours'] / 3600),
                'minutes' => floor(($employee['total_hours'] % 3600) / 60),
                'seconds' => $employee['total_hours'] % 60
            ]),
            'days_worked' => $employee['days_worked'],
            'average_hours_per_day' => $employee['days_worked'] > 0 ? 
                format_working_hours([
                    'hours' => floor(($employee['total_hours'] / $employee['days_worked']) / 3600),
                    'minutes' => floor((($employee['total_hours'] / $employee['days_worked']) % 3600) / 60),
                    'seconds' => ($employee['total_hours'] / $employee['days_worked']) % 60
                ]) : '00:00:00'
        ];
    }
    
    $report['total_employees'] = count($employeesData);
    $report['total_hours_formatted'] = format_working_hours([
        'hours' => floor($report['total_hours'] / 3600),
        'minutes' => floor(($report['total_hours'] % 3600) / 60),
        'seconds' => $report['total_hours'] % 60
    ]);
    
    return $report;
} 

/**
 * Get monthly attendance data for calendar
 */
function get_monthly_attendance_data($startDate, $endDate) {
    $query = "
        SELECT p.*, u.nome, u.cognome, u.nome_utente
        FROM presenze p
        JOIN utenti u ON p.utente_id = u.id
        WHERE p.data BETWEEN ? AND ?
        ORDER BY p.data ASC, p.ora_entrata ASC, p.ora_uscita ASC
    ";
    
    $monthlyAttendance = db_get_rows($query, [$startDate, $endDate]);
    
    // Group attendance by date
    $attendanceByDate = [];
    foreach ($monthlyAttendance as $record) {
        $date = $record['data'];
        if (!isset($attendanceByDate[$date])) {
            $attendanceByDate[$date] = [];
        }
        $attendanceByDate[$date][] = $record;
    }
    
    // Calculate working hours and create shifts for each day
    $dailyTotals = [];
    foreach ($attendanceByDate as $date => $records) {
        $totalSeconds = 0;
        $entries = 0;
        $exits = 0;
        $shifts = [];
        
        // Group records by user for this day
        $userRecords = [];
        foreach ($records as $record) {
            $userId = $record['utente_id'];
            if (!isset($userRecords[$userId])) {
                $userRecords[$userId] = [];
            }
            $userRecords[$userId][] = $record;
        }
        
        // Create shifts for each user
        foreach ($userRecords as $userId => $userDayRecords) {
            $userTotalSeconds = 0;
            $userEntries = 0;
            $userExits = 0;
            
            // Sort records by time
            usort($userDayRecords, function($a, $b) {
                $timeA = $a['ora_entrata'] ?: $a['ora_uscita'];
                $timeB = $b['ora_entrata'] ?: $b['ora_uscita'];
                return strcmp($timeA, $timeB);
            });
            
            $currentEntry = null;
            foreach ($userDayRecords as $record) {
                if ($record['stato'] === 'in') {
                    $userEntries++;
                    $currentEntry = $record;
                } elseif ($record['stato'] === 'out' && $currentEntry && $currentEntry['ora_entrata'] && $record['ora_uscita']) {
                    $userExits++;
                    
                    // Create a shift record
                    $shift = [
                        'user_id' => $userId,
                        'nome' => $currentEntry['nome'],
                        'cognome' => $currentEntry['cognome'],
                        'nome_utente' => $currentEntry['nome_utente'],
                        'ora_entrata' => $currentEntry['ora_entrata'],
                        'ora_uscita' => $record['ora_uscita'],
                        'note_entrata' => $currentEntry['note'] ?? '',
                        'note_uscita' => $record['note'] ?? '',
                        'data' => $date
                    ];
                    
                    // Calculate shift duration
                    $entryTime = $currentEntry['ora_entrata'];
                    $exitTime = $record['ora_uscita'];
                    
                    $entrySeconds = strtotime($entryTime);
                    $exitSeconds = strtotime($exitTime);
                    
                    if ($entrySeconds !== false && $exitSeconds !== false && $exitSeconds > $entrySeconds) {
                        $shiftSeconds = $exitSeconds - $entrySeconds;
                        $shift['duration_seconds'] = $shiftSeconds;
                        $shift['duration_formatted'] = sprintf('%02d:%02d', floor($shiftSeconds / 3600), floor(($shiftSeconds % 3600) / 60));
                        $userTotalSeconds += $shiftSeconds;
                    } else {
                        $shift['duration_seconds'] = 0;
                        $shift['duration_formatted'] = '00:00';
                    }
                    
                    $shifts[] = $shift;
                    $currentEntry = null; // Reset for next pair
                }
            }
            
            $totalSeconds += $userTotalSeconds;
            $entries += $userEntries;
            $exits += $userExits;
        }
        
        $hours = floor($totalSeconds / 3600);
        $minutes = floor(($totalSeconds % 3600) / 60);
        
        $dailyTotals[$date] = [
            'total_hours' => sprintf('%02d:%02d', $hours, $minutes),
            'entries' => $entries,
            'exits' => $exits,
            'shifts' => $shifts,
            'records' => $records // Keep original records for backward compatibility
        ];
    }
    
    return $dailyTotals;
}

/**
 * Get monthly summary data
 */
function get_monthly_summary($startDate, $endDate) {
    $query = "
        SELECT p.*, u.nome, u.cognome
        FROM presenze p
        JOIN utenti u ON p.utente_id = u.id
        WHERE p.data BETWEEN ? AND ?
        ORDER BY p.data ASC, p.ora_entrata ASC, p.ora_uscita ASC
    ";
    
    $monthlyAttendance = db_get_rows($query, [$startDate, $endDate]);
    
    $totalSeconds = 0;
    $totalEntries = 0;
    $totalExits = 0;
    $activeUsers = [];
    
    // Group records by user and date
    $userDateRecords = [];
    foreach ($monthlyAttendance as $record) {
        $key = $record['utente_id'] . '_' . $record['data'];
        if (!isset($userDateRecords[$key])) {
            $userDateRecords[$key] = [];
        }
        $userDateRecords[$key][] = $record;
    }
    
    // Calculate hours for each user per day
    foreach ($userDateRecords as $key => $records) {
        $userTotalSeconds = 0;
        $userEntries = 0;
        $userExits = 0;
        
        // Sort records by time
        usort($records, function($a, $b) {
            $timeA = $a['ora_entrata'] ?: $a['ora_uscita'];
            $timeB = $b['ora_entrata'] ?: $b['ora_uscita'];
            return strcmp($timeA, $timeB);
        });
        
        $currentEntry = null;
        foreach ($records as $record) {
            if ($record['stato'] === 'in') {
                $userEntries++;
                $currentEntry = $record;
                $activeUsers[$record['utente_id']] = $record['nome'] . ' ' . $record['cognome'];
            } elseif ($record['stato'] === 'out' && $currentEntry && $currentEntry['ora_entrata'] && $record['ora_uscita']) {
                $userExits++;
                // Calculate time between entry and exit
                $entryTime = $currentEntry['ora_entrata'];
                $exitTime = $record['ora_uscita'];
                
                $entrySeconds = strtotime($entryTime);
                $exitSeconds = strtotime($exitTime);
                
                if ($entrySeconds !== false && $exitSeconds !== false && $exitSeconds > $entrySeconds) {
                    $userTotalSeconds += ($exitSeconds - $entrySeconds);
                }
                
                $currentEntry = null; // Reset for next pair
            }
        }
        
        $totalSeconds += $userTotalSeconds;
        $totalEntries += $userEntries;
        $totalExits += $userExits;
    }
    
    $hours = floor($totalSeconds / 3600);
    $minutes = floor(($totalSeconds % 3600) / 60);
    
    return [
        'total_hours' => sprintf('%02d:%02d', $hours, $minutes),
        'total_entries' => $totalEntries,
        'total_exits' => $totalExits,
        'active_users' => count($activeUsers)
    ];
}

/**
 * Get weekly attendance data for calendar
 */
function get_weekly_attendance_data($weekStart, $weekEnd) {
    $query = "
        SELECT p.*, u.nome, u.cognome, u.nome_utente
        FROM presenze p
        JOIN utenti u ON p.utente_id = u.id
        WHERE p.data BETWEEN ? AND ?
        ORDER BY p.data ASC, p.ora_entrata ASC, p.ora_uscita ASC
    ";
    
    $weeklyAttendance = db_get_rows($query, [$weekStart, $weekEnd]);
    
    // Group attendance by date
    $attendanceByDate = [];
    foreach ($weeklyAttendance as $record) {
        $date = $record['data'];
        if (!isset($attendanceByDate[$date])) {
            $attendanceByDate[$date] = [];
        }
        $attendanceByDate[$date][] = $record;
    }
    
    // Calculate working hours and create shifts for each day
    $dailyTotals = [];
    foreach ($attendanceByDate as $date => $records) {
        $totalSeconds = 0;
        $entries = 0;
        $exits = 0;
        $shifts = [];
        
        // Group records by user for this day
        $userRecords = [];
        foreach ($records as $record) {
            $userId = $record['utente_id'];
            if (!isset($userRecords[$userId])) {
                $userRecords[$userId] = [];
            }
            $userRecords[$userId][] = $record;
        }
        
        // Create shifts for each user
        foreach ($userRecords as $userId => $userDayRecords) {
            $userTotalSeconds = 0;
            $userEntries = 0;
            $userExits = 0;
            
            // Sort records by time
            usort($userDayRecords, function($a, $b) {
                $timeA = $a['ora_entrata'] ?: $a['ora_uscita'];
                $timeB = $b['ora_entrata'] ?: $b['ora_uscita'];
                return strcmp($timeA, $timeB);
            });
            
            $currentEntry = null;
            foreach ($userDayRecords as $record) {
                if ($record['stato'] === 'in') {
                    $userEntries++;
                    $currentEntry = $record;
                } elseif ($record['stato'] === 'out' && $currentEntry && $currentEntry['ora_entrata'] && $record['ora_uscita']) {
                    $userExits++;
                    
                    // Create a shift record
                    $shift = [
                        'user_id' => $userId,
                        'nome' => $currentEntry['nome'],
                        'cognome' => $currentEntry['cognome'],
                        'nome_utente' => $currentEntry['nome_utente'],
                        'ora_entrata' => $currentEntry['ora_entrata'],
                        'ora_uscita' => $record['ora_uscita'],
                        'note_entrata' => $currentEntry['note'] ?? '',
                        'note_uscita' => $record['note'] ?? '',
                        'data' => $date
                    ];
                    
                    // Calculate shift duration
                    $entryTime = $currentEntry['ora_entrata'];
                    $exitTime = $record['ora_uscita'];
                    
                    $entrySeconds = strtotime($entryTime);
                    $exitSeconds = strtotime($exitTime);
                    
                    if ($entrySeconds !== false && $exitSeconds !== false && $exitSeconds > $entrySeconds) {
                        $shiftSeconds = $exitSeconds - $entrySeconds;
                        $shift['duration_seconds'] = $shiftSeconds;
                        $shift['duration_formatted'] = sprintf('%02d:%02d', floor($shiftSeconds / 3600), floor(($shiftSeconds % 3600) / 60));
                        $userTotalSeconds += $shiftSeconds;
                    } else {
                        $shift['duration_seconds'] = 0;
                        $shift['duration_formatted'] = '00:00';
                    }
                    
                    $shifts[] = $shift;
                    $currentEntry = null; // Reset for next pair
                }
            }
            
            $totalSeconds += $userTotalSeconds;
            $entries += $userEntries;
            $exits += $userExits;
        }
        
        $hours = floor($totalSeconds / 3600);
        $minutes = floor(($totalSeconds % 3600) / 60);
        
        $dailyTotals[$date] = [
            'total_hours' => sprintf('%02d:%02d', $hours, $minutes),
            'entries' => $entries,
            'exits' => $exits,
            'shifts' => $shifts,
            'records' => $records // Keep original records for backward compatibility
        ];
    }
    
    return $dailyTotals;
}

/**
 * Get weekly summary data
 */
function get_weekly_summary($weekStart, $weekEnd) {
    $query = "
        SELECT p.*, u.nome, u.cognome
        FROM presenze p
        JOIN utenti u ON p.utente_id = u.id
        WHERE p.data BETWEEN ? AND ?
        ORDER BY p.data ASC, p.ora_entrata ASC, p.ora_uscita ASC
    ";
    
    $weeklyAttendance = db_get_rows($query, [$weekStart, $weekEnd]);
    
    $totalSeconds = 0;
    $totalEntries = 0;
    $totalExits = 0;
    $activeUsers = [];
    
    // Group records by user and date
    $userDateRecords = [];
    foreach ($weeklyAttendance as $record) {
        $key = $record['utente_id'] . '_' . $record['data'];
        if (!isset($userDateRecords[$key])) {
            $userDateRecords[$key] = [];
        }
        $userDateRecords[$key][] = $record;
    }
    
    // Calculate hours for each user per day
    foreach ($userDateRecords as $key => $records) {
        $userTotalSeconds = 0;
        $userEntries = 0;
        $userExits = 0;
        
        // Sort records by time
        usort($records, function($a, $b) {
            $timeA = $a['ora_entrata'] ?: $a['ora_uscita'];
            $timeB = $b['ora_entrata'] ?: $b['ora_uscita'];
            return strcmp($timeA, $timeB);
        });
        
        $currentEntry = null;
        foreach ($records as $record) {
            if ($record['stato'] === 'in') {
                $userEntries++;
                $currentEntry = $record;
                $activeUsers[$record['utente_id']] = $record['nome'] . ' ' . $record['cognome'];
            } elseif ($record['stato'] === 'out' && $currentEntry && $currentEntry['ora_entrata'] && $record['ora_uscita']) {
                $userExits++;
                // Calculate time between entry and exit
                $entryTime = $currentEntry['ora_entrata'];
                $exitTime = $record['ora_uscita'];
                
                $entrySeconds = strtotime($entryTime);
                $exitSeconds = strtotime($exitTime);
                
                if ($entrySeconds !== false && $exitSeconds !== false && $exitSeconds > $entrySeconds) {
                    $userTotalSeconds += ($exitSeconds - $entrySeconds);
                }
                
                $currentEntry = null; // Reset for next pair
            }
        }
        
        $totalSeconds += $userTotalSeconds;
        $totalEntries += $userEntries;
        $totalExits += $userExits;
    }
    
    $hours = floor($totalSeconds / 3600);
    $minutes = floor(($totalSeconds % 3600) / 60);
    
    return [
        'total_hours' => sprintf('%02d:%02d', $hours, $minutes),
        'total_entries' => $totalEntries,
        'total_exits' => $totalExits,
        'active_users' => count($activeUsers)
    ];
}

/**
 * Get daily attendance data for calendar
 */
function get_daily_attendance_data($date) {
    $query = "
        SELECT p.*, u.nome, u.cognome, u.nome_utente
        FROM presenze p
        JOIN utenti u ON p.utente_id = u.id
        WHERE p.data = ?
        ORDER BY p.ora_entrata ASC, p.ora_uscita ASC
    ";
    
    $dailyAttendance = db_get_rows($query, [$date]);
    
    // Group records by user
    $userRecords = [];
    foreach ($dailyAttendance as $record) {
        $userId = $record['utente_id'];
        if (!isset($userRecords[$userId])) {
            $userRecords[$userId] = [];
        }
        $userRecords[$userId][] = $record;
    }
    
    // Create shifts for each user
    $shifts = [];
    foreach ($userRecords as $userId => $records) {
        // Sort records by time
        usort($records, function($a, $b) {
            $timeA = $a['ora_entrata'] ?: $a['ora_uscita'];
            $timeB = $b['ora_entrata'] ?: $b['ora_uscita'];
            return strcmp($timeA, $timeB);
        });
        
        $currentEntry = null;
        foreach ($records as $record) {
            if ($record['stato'] === 'in') {
                $currentEntry = $record;
            } elseif ($record['stato'] === 'out' && $currentEntry && $currentEntry['ora_entrata'] && $record['ora_uscita']) {
                // Create a shift record
                $shift = [
                    'user_id' => $userId,
                    'nome' => $currentEntry['nome'],
                    'cognome' => $currentEntry['cognome'],
                    'nome_utente' => $currentEntry['nome_utente'],
                    'ora_entrata' => $currentEntry['ora_entrata'],
                    'ora_uscita' => $record['ora_uscita'],
                    'note_entrata' => $currentEntry['note'] ?? '',
                    'note_uscita' => $record['note'] ?? '',
                    'data' => $date
                ];
                
                // Calculate shift duration
                $entryTime = $currentEntry['ora_entrata'];
                $exitTime = $record['ora_uscita'];
                
                $entrySeconds = strtotime($entryTime);
                $exitSeconds = strtotime($exitTime);
                
                if ($entrySeconds !== false && $exitSeconds !== false && $exitSeconds > $entrySeconds) {
                    $shiftSeconds = $exitSeconds - $entrySeconds;
                    $shift['duration_seconds'] = $shiftSeconds;
                    $shift['duration_formatted'] = sprintf('%02d:%02d', floor($shiftSeconds / 3600), floor(($shiftSeconds % 3600) / 60));
                } else {
                    $shift['duration_seconds'] = 0;
                    $shift['duration_formatted'] = '00:00';
                }
                
                $shifts[] = $shift;
                $currentEntry = null; // Reset for next pair
            }
        }
    }
    
    return $shifts;
}

/**
 * Get daily summary data
 */
function get_daily_summary($date) {
    $query = "
        SELECT p.*, u.nome, u.cognome
        FROM presenze p
        JOIN utenti u ON p.utente_id = u.id
        WHERE p.data = ?
        ORDER BY p.ora_entrata ASC, p.ora_uscita ASC
    ";
    
    $dailyAttendance = db_get_rows($query, [$date]);
    
    $totalSeconds = 0;
    $totalEntries = 0;
    $totalExits = 0;
    $activeUsers = [];
    
    // Group records by user
    $userRecords = [];
    foreach ($dailyAttendance as $record) {
        $userId = $record['utente_id'];
        if (!isset($userRecords[$userId])) {
            $userRecords[$userId] = [];
        }
        $userRecords[$userId][] = $record;
    }
    
    // Calculate hours for each user
    foreach ($userRecords as $userId => $records) {
        $userTotalSeconds = 0;
        $userEntries = 0;
        $userExits = 0;
        
        // Sort records by time
        usort($records, function($a, $b) {
            $timeA = $a['ora_entrata'] ?: $a['ora_uscita'];
            $timeB = $b['ora_entrata'] ?: $b['ora_uscita'];
            return strcmp($timeA, $timeB);
        });
        
        $currentEntry = null;
        foreach ($records as $record) {
            if ($record['stato'] === 'in') {
                $userEntries++;
                $currentEntry = $record;
                $activeUsers[$record['utente_id']] = $record['nome'] . ' ' . $record['cognome'];
            } elseif ($record['stato'] === 'out' && $currentEntry && $currentEntry['ora_entrata'] && $record['ora_uscita']) {
                $userExits++;
                // Calculate time between entry and exit
                $entryTime = $currentEntry['ora_entrata'];
                $exitTime = $record['ora_uscita'];
                
                $entrySeconds = strtotime($entryTime);
                $exitSeconds = strtotime($exitTime);
                
                if ($entrySeconds !== false && $exitSeconds !== false && $exitSeconds > $entrySeconds) {
                    $userTotalSeconds += ($exitSeconds - $entrySeconds);
                }
                
                $currentEntry = null; // Reset for next pair
            }
        }
        
        $totalSeconds += $userTotalSeconds;
        $totalEntries += $userEntries;
        $totalExits += $userExits;
    }
    
    $hours = floor($totalSeconds / 3600);
    $minutes = floor(($totalSeconds % 3600) / 60);
    
    return [
        'total_hours' => sprintf('%02d:%02d', $hours, $minutes),
        'total_entries' => $totalEntries,
        'total_exits' => $totalExits,
        'active_users' => count($activeUsers)
    ];
}

/**
 * Send attendance report email using PHPMailer
 * 
 * @param string $to Recipient email
 * @param string $subject Email subject
 * @param string $body Email body (HTML)
 * @param array $attachments Optional attachments
 * @return bool Success status
 */
function send_attendance_email($to, $subject, $body, $attachments = []) {
    try {
        $mail = new PHPMailer(true);
        
        // Server settings
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_SECURE;
        $mail->Port = SMTP_PORT;
        $mail->CharSet = 'UTF-8';
        
        // Recipients
        $mail->setFrom(EMAIL_FROM, EMAIL_FROM_NAME);
        $mail->addAddress($to);
        $mail->addReplyTo(EMAIL_REPLY_TO, EMAIL_FROM_NAME);
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $body;
        
        // Attachments
        foreach ($attachments as $attachment) {
            if (file_exists($attachment['path'])) {
                $mail->addAttachment($attachment['path'], $attachment['name'] ?? '');
            }
        }
        
        $mail->send();
        return true;
        
    } catch (Exception $e) {
        error_log("Email sending failed: " . $mail->ErrorInfo);
        return false;
    }
}

/**
 * Get email recipients for reports
 * 
 * @param string $reportType Type of report (daily, weekly, monthly)
 * @return array Recipients array
 */
function get_email_recipients($reportType = 'daily') {
    try {
        $pdo = get_pdo();
        
        $sql = "SELECT email, nome, tipo FROM email_recipients WHERE attivo = 1";
        if ($reportType !== 'all') {
            $sql .= " AND tipo IN ('admin', 'segreteria')";
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        $recipients = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $recipients;
        
    } catch (Exception $e) {
        error_log("Error getting email recipients: " . $e->getMessage());
        return [];
    }
}
function get_report_recipients($reportType = 'tutti') {
    $recipients = db_get_rows(
        "SELECT email, nome FROM destinatari_report WHERE attivo = 1 AND (tipo_report = ? OR tipo_report = 'tutti')",
        [$reportType]
    );
    
    if (empty($recipients)) {
        // Return default recipients if none configured
        $defaultRecipients = [];
        foreach (DEFAULT_REPORT_RECIPIENTS as $email => $name) {
            $defaultRecipients[] = ['email' => $email, 'nome' => $name];
        }
        return $defaultRecipients;
    }
    
    return $recipients;
}

/**
 * Log report sending
 * 
 * @param string $reportType Type of report
 * @param string $reportDate Report date
 * @param array $recipients Recipients list
 * @param bool $success Success status
 * @param string $errorMessage Error message if failed
 */
function log_report_sending($reportType, $reportDate, $recipients, $success, $errorMessage = '') {
    $recipientsList = implode(', ', array_column($recipients, 'email'));
    
    $data = [
        'tipo_report' => $reportType,
        'data_report' => $reportDate,
        'destinatari' => $recipientsList,
        'stato' => $success ? 'inviato' : 'errore',
        'messaggio_errore' => $errorMessage
    ];
    
    db_insert('log_report_presenze', $data);
}

/**
 * Generate and send daily report
 * 
 * @param string $date Date in Y-m-d format
 * @return bool Success status
 */
function send_daily_report($date = null) {
    if (!$date) {
        $date = date('Y-m-d');
    }
    
    $report = get_daily_attendance_report($date);
    $recipients = get_email_recipients('daily');
    
    if (empty($recipients)) {
        return false;
    }
    
    $subject = 'Report Presenze Giornaliero - ' . date('d/m/Y', strtotime($date));
    
    // Genera il corpo dell'email
    $body = '
    <h2>Report Presenze - ' . date('d/m/Y', strtotime($date)) . '</h2>
    <p>Report giornaliero delle presenze per il ' . date('d/m/Y', strtotime($date)) . '</p>
    <hr>
    <h3>Riepilogo</h3>
    <ul>
        <li><strong>Ore totali lavorate:</strong> ' . $report['total_hours_formatted'] . '</li>
        <li><strong>Utenti presenti:</strong> ' . $report['total_employees'] . '</li>
    </ul>
    <hr>
    <h3>Dettaglio Utenti</h3>
    ';
    
    if (!empty($report['users'])) {
        $body .= '
        <table border="1" style="border-collapse: collapse; width: 100%; margin-top: 10px;">
            <tr style="background-color: #f2f2f2;">
                <th style="padding: 8px; text-align: left;">Utente</th>
                <th style="padding: 8px; text-align: left;">Entrata</th>
                <th style="padding: 8px; text-align: left;">Uscita</th>
                <th style="padding: 8px; text-align: left;">Durata</th>
                <th style="padding: 8px; text-align: left;">Note</th>
            </tr>
        ';
        
        foreach ($report['users'] as $user) {
            foreach ($user['shifts'] as $shift) {
                $note = '';
                if (!empty($shift['note_entrata'])) $note .= 'Entrata: ' . $shift['note_entrata'] . ' ';
                if (!empty($shift['note_uscita'])) $note .= 'Uscita: ' . $shift['note_uscita'];
                
                $body .= '
                <tr>
                    <td style="padding: 8px;">' . htmlspecialchars($user['nome'] . ' ' . $user['cognome']) . '</td>
                    <td style="padding: 8px;">' . ($shift['entrata'] ?? '-') . '</td>
                    <td style="padding: 8px;">' . ($shift['uscita'] ?? '-') . '</td>
                    <td style="padding: 8px;">' . ($shift['durata'] ?? '-') . '</td>
                    <td style="padding: 8px;">' . htmlspecialchars($note) . '</td>
                </tr>
                ';
            }
        }
        
        $body .= '</table>';
    } else {
        $body .= '<p>Nessun dato di presenza per oggi.</p>';
    }
    
    $body .= '
    <hr>
    <p style="color: #666; font-size: 12px; margin-top: 20px;">
        Report generato automaticamente dal sistema Autodemolizioni Europa<br>
        Data e ora: ' . date('d/m/Y H:i:s') . '
    </p>
    ';
    
    $success = true;
    $errorMessage = '';
    
    foreach ($recipients as $recipient) {
        $emailSuccess = send_attendance_email($recipient['email'], $subject, $body);
        if (!$emailSuccess) {
            $success = false;
            $errorMessage = "Failed to send to " . $recipient['email'];
        }
    }
    
    // Log del tentativo di invio
    $recipientsList = implode(', ', array_column($recipients, 'email'));
    $logData = [
        'report_type' => 'daily',
        'report_date' => $date,
        'recipients' => $recipientsList,
        'success' => $success ? 1 : 0,
        'error_message' => $errorMessage
    ];
    
    try {
        $pdo = get_pdo();
        $stmt = $pdo->prepare("INSERT INTO email_logs (report_type, report_date, recipients, success, error_message) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$logData['report_type'], $logData['report_date'], $logData['recipients'], $logData['success'], $logData['error_message']]);
    } catch (Exception $e) {
        error_log("Error logging email report: " . $e->getMessage());
    }
    
    return $success;
}

/**
 * Generate and send weekly report
 * 
 * @param string $startDate Start date in Y-m-d format
 * @return bool Success status
 */
function send_weekly_report($startDate = null) {
    if (!$startDate) {
        $startDate = date('Y-m-d', strtotime('monday last week'));
    }
    
    $report = get_weekly_attendance_report($startDate);
    $recipients = get_report_recipients('settimanale');
    
    if (empty($recipients)) {
        return false;
    }
    
    $weekRange = date('d/m/Y', strtotime($startDate)) . ' - ' . date('d/m/Y', strtotime($startDate . ' +6 days'));
    $subject = str_replace('{settimana}', $weekRange, EMAIL_SUBJECT_WEEKLY);
    $body = generate_weekly_report_html($report);
    
    $success = true;
    $errorMessage = '';
    
    foreach ($recipients as $recipient) {
        $emailSuccess = send_attendance_email($recipient['email'], $subject, $body);
        if (!$emailSuccess) {
            $success = false;
            $errorMessage = "Failed to send to " . $recipient['email'];
        }
    }
    
    log_report_sending('settimanale', $startDate, $recipients, $success, $errorMessage);
    
    return $success;
}

/**
 * Generate and send monthly report
 * 
 * @param string $yearMonth Year and month in Y-m format
 * @return bool Success status
 */
function send_monthly_report($yearMonth = null) {
    if (!$yearMonth) {
        $yearMonth = date('Y-m', strtotime('first day of last month'));
    }
    
    $report = get_monthly_attendance_report($yearMonth);
    $recipients = get_report_recipients('mensile');
    
    if (empty($recipients)) {
        return false;
    }
    
    $monthName = date('F Y', strtotime($yearMonth . '-01'));
    $subject = str_replace(['{mese}', '{anno}'], [date('F', strtotime($yearMonth . '-01')), date('Y', strtotime($yearMonth . '-01'))], EMAIL_SUBJECT_MONTHLY);
    $body = generate_monthly_report_html($report);
    
    $success = true;
    $errorMessage = '';
    
    foreach ($recipients as $recipient) {
        $emailSuccess = send_attendance_email($recipient['email'], $subject, $body);
        if (!$emailSuccess) {
            $success = false;
            $errorMessage = "Failed to send to " . $recipient['email'];
        }
    }
    
    log_report_sending('mensile', $yearMonth . '-01', $recipients, $success, $errorMessage);
    
    return $success;
} 