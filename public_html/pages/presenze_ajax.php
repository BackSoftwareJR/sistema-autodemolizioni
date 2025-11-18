<?php
/**
 * AJAX Handler for Attendance Management
 * 
 * Handles clock in/out requests and attendance status
 */

require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';
require_once '../includes/presenze_functions.php';

// Initialize application
init_app();

// Check if user is logged in
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Non autorizzato']);
    exit;
}

// Set content type to JSON
header('Content-Type: application/json');

// Get request method and action
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    switch ($method) {
        case 'GET':
            switch ($action) {
                case 'status':
                    // Get current attendance status and today's totals
                    $currentAttendance = get_current_attendance($_SESSION['user_id']);
                    $todayTotals = get_today_total_hours($_SESSION['user_id']);
                    $todayHistory = get_today_attendance_history($_SESSION['user_id']);
                    $elapsedTime = get_elapsed_time_since_clock_in($_SESSION['user_id']);
                    
                    $response = [
                        'success' => true,
                        'data' => [
                            'is_clocked_in' => $currentAttendance && $currentAttendance['stato'] === 'in',
                            'current_record' => $currentAttendance,
                            'today_totals' => $todayTotals,
                            'today_history' => $todayHistory,
                            'elapsed_time' => $elapsedTime,
                            'current_time' => date('H:i:s'),
                            'current_date' => date('Y-m-d')
                        ]
                    ];
                    break;
                    
                case 'daily_report':
                    // Get daily report for current user
                    $date = $_GET['date'] ?? date('Y-m-d');
                    $report = get_daily_attendance_report($date);
                    $response = [
                        'success' => true,
                        'data' => $report
                    ];
                    break;
                    
                case 'weekly_report':
                    // Get weekly report
                    $startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('monday this week'));
                    $report = get_weekly_attendance_report($startDate);
                    $response = [
                        'success' => true,
                        'data' => $report
                    ];
                    break;
                    
                case 'monthly_report':
                    // Get monthly report
                    $yearMonth = $_GET['year_month'] ?? date('Y-m');
                    $report = get_monthly_attendance_report($yearMonth);
                    $response = [
                        'success' => true,
                        'data' => $report
                    ];
                    break;
                    
                default:
                    http_response_code(400);
                    $response = ['error' => 'Azione non valida'];
            }
            break;
            
        case 'POST':
            switch ($action) {
                case 'clock_in':
                    // Clock in
                    $note = sanitize($_POST['note'] ?? '');
                    $success = start_attendance($_SESSION['user_id'], $note);
                    
                    if ($success) {
                        $currentAttendance = get_current_attendance($_SESSION['user_id']);
                        $response = [
                            'success' => true,
                            'message' => 'Entrata registrata con successo',
                            'data' => [
                                'attendance' => $currentAttendance,
                                'current_time' => date('H:i:s')
                            ]
                        ];
                    } else {
                        $response = [
                            'success' => false,
                            'error' => 'Errore durante la registrazione dell\'entrata'
                        ];
                    }
                    break;
                    
                case 'clock_out':
                    // Clock out
                    $note = sanitize($_POST['note'] ?? '');
                    $success = end_attendance($_SESSION['user_id'], $note);
                    
                    if ($success) {
                        // Get updated data
                        $currentAttendance = get_current_attendance($_SESSION['user_id']);
                        $todayTotals = get_today_total_hours($_SESSION['user_id']);
                        $todayHistory = get_today_attendance_history($_SESSION['user_id']);
                        
                        // Send daily report immediately
                        try {
                            $reportSent = send_daily_report(date('Y-m-d'));
                            if ($reportSent) {
                                error_log("Daily report sent successfully for user " . $_SESSION['user_id']);
                            } else {
                                error_log("Daily report failed to send for user " . $_SESSION['user_id'] . " - no recipients or email error");
                            }
                        } catch (Exception $e) {
                            // Log error but don't fail the clock out
                            error_log("Errore invio daily report: " . $e->getMessage());
                        }
                        
                        $response = [
                            'success' => true,
                            'message' => 'Uscita registrata con successo',
                            'data' => [
                                'attendance' => $currentAttendance,
                                'today_totals' => $todayTotals,
                                'today_history' => $todayHistory,
                                'current_time' => date('H:i:s'),
                                'current_date' => date('Y-m-d')
                            ]
                        ];
                    } else {
                        $response = [
                            'success' => false,
                            'error' => 'Errore durante la registrazione dell\'uscita'
                        ];
                    }
                    break;
                    
                case 'send_daily_report':
                    // Send daily report manually
                    $date = $_POST['date'] ?? date('Y-m-d');
                    $success = send_daily_report($date);
                    
                    $response = [
                        'success' => $success,
                        'message' => $success ? 'Report giornaliero inviato con successo' : 'Errore durante l\'invio del report'
                    ];
                    break;
                    
                case 'send_weekly_report':
                    // Send weekly report manually
                    $startDate = $_POST['start_date'] ?? date('Y-m-d', strtotime('monday last week'));
                    $success = send_weekly_report($startDate);
                    
                    $response = [
                        'success' => $success,
                        'message' => $success ? 'Report settimanale inviato con successo' : 'Errore durante l\'invio del report'
                    ];
                    break;
                    
                case 'send_monthly_report':
                    // Send monthly report manually
                    $yearMonth = $_POST['year_month'] ?? date('Y-m', strtotime('first day of last month'));
                    $success = send_monthly_report($yearMonth);
                    
                    $response = [
                        'success' => $success,
                        'message' => $success ? 'Report mensile inviato con successo' : 'Errore durante l\'invio del report'
                    ];
                    break;
                    
                default:
                    http_response_code(400);
                    $response = ['error' => 'Azione non valida'];
            }
            break;
            
        default:
            http_response_code(405);
            $response = ['error' => 'Metodo non consentito'];
    }
    
} catch (Exception $e) {
    error_log("Presenze AJAX Error: " . $e->getMessage());
    http_response_code(500);
    $response = ['error' => 'Errore interno del server'];
}

// Return JSON response
echo json_encode($response);
exit; 