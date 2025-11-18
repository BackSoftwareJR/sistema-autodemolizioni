<?php
/**
 * Monthly Attendance Report Email Template
 * 
 * @param array $report Report data from get_monthly_attendance_report()
 */
function generate_monthly_report_html($report) {
    $monthName = date('F Y', strtotime($report['year_month'] . '-01'));
    $startDate = date('d/m/Y', strtotime($report['start_date']));
    $endDate = date('d/m/Y', strtotime($report['end_date']));
    
    return '
    <!DOCTYPE html>
    <html lang="it">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Report Presenze Mensile</title>
        <style>
            body {
                font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
                line-height: 1.6;
                color: #333;
                background-color: #f8f9fa;
                margin: 0;
                padding: 20px;
            }
            .container {
                max-width: 1000px;
                margin: 0 auto;
                background: white;
                border-radius: 12px;
                box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
                overflow: hidden;
            }
            .header {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                color: white;
                padding: 30px;
                text-align: center;
            }
            .header h1 {
                margin: 0;
                font-size: 28px;
                font-weight: 700;
            }
            .header .date {
                font-size: 18px;
                opacity: 0.9;
                margin-top: 10px;
            }
            .content {
                padding: 30px;
            }
            .summary {
                background: #f8f9fa;
                border-radius: 8px;
                padding: 20px;
                margin-bottom: 30px;
            }
            .summary-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
                gap: 20px;
                margin-top: 20px;
            }
            .summary-item {
                text-align: center;
                padding: 15px;
                background: white;
                border-radius: 8px;
                box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            }
            .summary-number {
                font-size: 32px;
                font-weight: 700;
                color: #667eea;
                margin-bottom: 5px;
            }
            .summary-label {
                font-size: 14px;
                color: #666;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            .employees-summary {
                margin-bottom: 30px;
            }
            .employees-table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 20px;
                background: white;
                border-radius: 8px;
                overflow: hidden;
                box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            }
            .employees-table th {
                background: #667eea;
                color: white;
                padding: 15px;
                text-align: left;
                font-weight: 600;
            }
            .employees-table td {
                padding: 12px 15px;
                border-bottom: 1px solid #eee;
            }
            .employees-table tr:hover {
                background: #f8f9fa;
            }
            .time-cell {
                font-family: "Courier New", monospace;
                font-weight: 600;
            }
            .stats-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
                gap: 20px;
                margin-top: 30px;
            }
            .stat-card {
                background: white;
                border-radius: 8px;
                padding: 20px;
                box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            }
            .stat-card h3 {
                margin: 0 0 15px 0;
                color: #667eea;
                font-size: 18px;
                font-weight: 600;
            }
            .stat-item {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 8px 0;
                border-bottom: 1px solid #f0f0f0;
            }
            .stat-item:last-child {
                border-bottom: none;
            }
            .stat-label {
                font-weight: 500;
                color: #333;
            }
            .stat-value {
                font-weight: 600;
                color: #667eea;
            }
            .footer {
                background: #f8f9fa;
                padding: 20px 30px;
                text-align: center;
                color: #666;
                font-size: 14px;
            }
            @media (max-width: 600px) {
                .summary-grid,
                .stats-grid {
                    grid-template-columns: 1fr;
                }
                .employees-table {
                    font-size: 12px;
                }
                .employees-table th,
                .employees-table td {
                    padding: 8px;
                }
            }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h1>📊 Report Presenze Mensile</h1>
                <div class="date">' . $monthName . ' (' . $startDate . ' - ' . $endDate . ')</div>
            </div>
            
            <div class="content">
                <div class="summary">
                    <h2>📈 Riepilogo Mensile</h2>
                    <div class="summary-grid">
                        <div class="summary-item">
                            <div class="summary-number">' . $report['total_employees'] . '</div>
                            <div class="summary-label">Dipendenti Attivi</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-number">' . $report['working_days'] . '</div>
                            <div class="summary-label">Giorni Lavorativi</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-number">' . $report['total_hours_formatted'] . '</div>
                            <div class="summary-label">Ore Totali Lavorate</div>
                        </div>
                    </div>
                </div>
                
                <div class="employees-summary">
                    <h2>👥 Riepilogo per Dipendente</h2>
                    <table class="employees-table">
                        <thead>
                            <tr>
                                <th>Dipendente</th>
                                <th>Ore Totali</th>
                                <th>Giorni Lavorati</th>
                                <th>Media Giornaliera</th>
                            </tr>
                        </thead>
                        <tbody>';
    
    if (empty($report['employees_summary'])) {
        $html .= '
                            <tr>
                                <td colspan="4" style="text-align: center; padding: 30px; color: #666;">
                                    Nessuna presenza registrata questo mese
                                </td>
                            </tr>';
    } else {
        foreach ($report['employees_summary'] as $employee) {
            $html .= '
                            <tr>
                                <td><strong>' . htmlspecialchars($employee['nome'] . ' ' . $employee['cognome']) . '</strong><br><small>' . htmlspecialchars($employee['nome_utente']) . '</small></td>
                                <td class="time-cell">' . $employee['total_hours'] . '</td>
                                <td>' . $employee['days_worked'] . '</td>
                                <td class="time-cell">' . $employee['average_hours_per_day'] . '</td>
                            </tr>';
        }
    }
    
    $html .= '
                        </tbody>
                    </table>
                </div>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <h3>📊 Statistiche Generali</h3>
                        <div class="stat-item">
                            <span class="stat-label">Ore totali lavorate</span>
                            <span class="stat-value">' . $report['total_hours_formatted'] . '</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Giorni lavorativi</span>
                            <span class="stat-value">' . $report['working_days'] . '</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Dipendenti attivi</span>
                            <span class="stat-value">' . $report['total_employees'] . '</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Media ore per dipendente</span>
                            <span class="stat-value">' . ($report['total_employees'] > 0 ? format_working_hours([
                                'hours' => floor($report['total_hours'] / 3600 / $report['total_employees']),
                                'minutes' => floor(($report['total_hours'] % 3600) / 60 / $report['total_employees']),
                                'seconds' => 0
                            ]) : '00:00:00') . '</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <h3>🏆 Top Performers</h3>';
    
    // Sort employees by total hours
    $sortedEmployees = $report['employees_summary'];
    usort($sortedEmployees, function($a, $b) {
        $aHours = strtotime('1970-01-01 ' . $a['total_hours'] . ':00') - strtotime('1970-01-01 00:00:00');
        $bHours = strtotime('1970-01-01 ' . $b['total_hours'] . ':00') - strtotime('1970-01-01 00:00:00');
        return $bHours - $aHours;
    });
    
    $topEmployees = array_slice($sortedEmployees, 0, 5);
    
    foreach ($topEmployees as $index => $employee) {
        $medal = ['🥇', '🥈', '🥉', '4️⃣', '5️⃣'][$index];
        $html .= '
                        <div class="stat-item">
                            <span class="stat-label">' . $medal . ' ' . htmlspecialchars($employee['nome'] . ' ' . $employee['cognome']) . '</span>
                            <span class="stat-value">' . $employee['total_hours'] . '</span>
                        </div>';
    }
    
    $html .= '
                    </div>
                </div>
            </div>
            
            <div class="footer">
                <p>📧 Report generato automaticamente dal sistema di gestione presenze</p>
                <p>Autodemolizioni Europa - ' . date('d/m/Y H:i') . '</p>
            </div>
        </div>
    </body>
    </html>';
    
    return $html;
}
?> 