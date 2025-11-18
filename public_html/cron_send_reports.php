<?php
/**
 * Cron Script for Automatic Attendance Reports
 * 
 * This script should be run by a cron job to send automatic reports
 * 
 * Cron job examples:
 * - Daily report at 18:00: 0 18 * * * php /path/to/cron_send_reports.php daily
 * - Weekly report on Monday at 9:00: 0 9 * * 1 php /path/to/cron_send_reports.php weekly
 * - Monthly report on 1st at 9:00: 0 9 1 * * php /path/to/cron_send_reports.php monthly
 */

// Set timezone
date_default_timezone_set('Europe/Rome');

// Include necessary files
require_once 'includes/config.php';
require_once 'includes/config.email.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/presenze_functions.php';

// Initialize application
init_app();

// Get command line argument
$reportType = $argv[1] ?? '';

// Log function for cron
function log_cron($message) {
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[$timestamp] $message" . PHP_EOL;
    echo $logMessage;
    error_log($logMessage, 3, 'logs/cron_reports.log');
}

log_cron("Starting automatic report generation for type: $reportType");

try {
    switch ($reportType) {
        case 'daily':
            // Send daily report for yesterday
            $yesterday = date('Y-m-d', strtotime('-1 day'));
            log_cron("Sending daily report for: $yesterday");
            
            $success = send_daily_report($yesterday);
            
            if ($success) {
                log_cron("Daily report sent successfully for $yesterday");
            } else {
                log_cron("Failed to send daily report for $yesterday");
            }
            break;
            
        case 'weekly':
            // Send weekly report for last week
            $lastMonday = date('Y-m-d', strtotime('monday last week'));
            log_cron("Sending weekly report for week starting: $lastMonday");
            
            $success = send_weekly_report($lastMonday);
            
            if ($success) {
                log_cron("Weekly report sent successfully for week starting $lastMonday");
            } else {
                log_cron("Failed to send weekly report for week starting $lastMonday");
            }
            break;
            
        case 'monthly':
            // Send monthly report for last month
            $lastMonth = date('Y-m', strtotime('first day of last month'));
            log_cron("Sending monthly report for: $lastMonth");
            
            $success = send_monthly_report($lastMonth);
            
            if ($success) {
                log_cron("Monthly report sent successfully for $lastMonth");
            } else {
                log_cron("Failed to send monthly report for $lastMonth");
            }
            break;
            
        default:
            log_cron("Invalid report type: $reportType. Valid types: daily, weekly, monthly");
            exit(1);
    }
    
    log_cron("Report generation completed successfully");
    
} catch (Exception $e) {
    log_cron("Error during report generation: " . $e->getMessage());
    exit(1);
}

log_cron("Script execution completed");
exit(0);
?> 