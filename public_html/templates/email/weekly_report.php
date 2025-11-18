<?php
/**
 * Weekly Attendance Report Email Template
 * 
 * @param array $report Report data from get_weekly_attendance_report()
 */
function generate_weekly_report_html($report) {
    $startDate = date('d/m/Y', strtotime($report['start_date']));
    $endDate = date('d/m/Y', strtotime($report['end_date']));
    
    return '
    <!DOCTYPE html>
    <html lang="it">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Report Presenze Settimanale</title>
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
                max-width: 900px;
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
            .days-summary {
                margin-top: 30px;
            }
            .day-card {
                background: white;
                border-radius: 8px;
                padding: 20px;
                margin-bottom: 15px;
                box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            }
            .day-header {
                display: flex;
                justify-content: space-between;
                align-items: center;
                margin-bottom: 15px;
                padding-bottom: 10px;
                border-bottom: 2px solid #f0f0f0;
            }
            .day-name {
                font-size: 18px;
                font-weight: 700;
                color: #667eea;
            }
            .day-date {
                font-size: 14px;
                color: #666;
            }
            .day-employees {
                font-size: 14px;
                color: #666;
            }
            .day-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 14px;
            }
            .day-table th {
                background: #f8f9fa;
                padding: 8px 12px;
                text-align: left;
                font-weight: 600;
                color: #333;
            }
            .day-table td {
                padding: 8px 12px;
                border-bottom: 1px solid #eee;
            }
            .time-cell {
                font-family: "Courier New", monospace;
                font-weight: 600;
            }
            .footer {
                background: #f8f9fa;
                padding: 20px 30px;
                text-align: center;
                color: #666;
                font-size: 14px;
            }
            @media (max-width: 600px) {
                .summary-grid {
                    grid-template-columns: 1fr;
                }
                .employees-table, .day-table {
                    font-size: 12px;
                }
                .employees-table th,
                .employees-table td,
                .day-table th,
                .day-table td {
                    padding: 6px;
                }
            }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h1>📊 Report Presenze Settimanale</h1>
                <div class="date">' . $startDate . ' - ' . $endDate . '</div>
            </div>
            
            <div class="content">
                <div class="summary">
                    <h2>📈 Riepilogo Settimanale</h2>
                    <div class="summary-grid">
                        <div class="summary-item">
                            <div class="summary-number">' . $report['total_employees'] . '</div>
                            <div class="summary-label">Dipendenti Attivi</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-number">' . count($report['days']) . '</div>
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
                                    Nessuna presenza registrata questa settimana
                                </td>
                            </tr>';
    } else {
        foreach ($report['employees_summary'] as $employee) {
            $html .= '
                            <tr>
                                <td><strong>' . htmlspecialchars($employee['nome'] . ' ' . $employee['cognome']) . '</strong><br><small>' . htmlspecialchars($employee['nome_utente']) . '</small></td>
                                <td class="time-cell">' . $employee['total_hours'] . '</td>
                                <td>' . $employee['days_worked'] . '</td>
                                <td class="time-cell">' . ($employee['days_worked'] > 0 ? format_working_hours([
                                    'hours' => floor((strtotime('1970-01-01 ' . $employee['total_hours'] . ':00') - strtotime('1970-01-01 00:00:00')) / 3600 / $employee['days_worked']),
                                    'minutes' => floor(((strtotime('1970-01-01 ' . $employee['total_hours'] . ':00') - strtotime('1970-01-01 00:00:00')) % 3600) / 60 / $employee['days_worked']),
                                    'seconds' => 0
                                ]) : '00:00:00') . '</td>
                            </tr>';
        }
    }
    
    $html .= '
                        </tbody>
                    </table>
                </div>
                
                <div class="days-summary">
                    <h2>📅 Dettaglio Giornaliero</h2>';
    
    foreach ($report['days'] as $day) {
        $dayName = ucfirst($day['day_name']);
        $dayDate = date('d/m/Y', strtotime($day['date']));
        
        $html .= '
                    <div class="day-card">
                        <div class="day-header">
                            <div>
                                <div class="day-name">' . $dayName . '</div>
                                <div class="day-date">' . $dayDate . '</div>
                            </div>
                            <div class="day-employees">' . $day['total_employees'] . ' dipendenti</div>
                        </div>
                        
                        <table class="day-table">
                            <thead>
                                <tr>
                                    <th>Dipendente</th>
                                    <th>Entrata</th>
                                    <th>Uscita</th>
                                    <th>Ore Lavorate</th>
                                </tr>
                            </thead>
                            <tbody>';
        
        if (empty($day['employees'])) {
            $html .= '
                                <tr>
                                    <td colspan="4" style="text-align: center; padding: 15px; color: #666;">
                                        Nessuna presenza registrata
                                    </td>
                                </tr>';
        } else {
            foreach ($day['employees'] as $employee) {
                $html .= '
                                <tr>
                                    <td><strong>' . htmlspecialchars($employee['nome'] . ' ' . $employee['cognome']) . '</strong></td>
                                    <td class="time-cell">' . ($employee['ora_entrata'] ? date('H:i', strtotime($employee['ora_entrata'])) : '-') . '</td>
                                    <td class="time-cell">' . ($employee['ora_uscita'] ? date('H:i', strtotime($employee['ora_uscita'])) : '-') . '</td>
                                    <td class="time-cell">' . $employee['formatted_hours'] . '</td>
                                </tr>';
            }
        }
        
        $html .= '
                            </tbody>
                        </table>
                    </div>';
    }
    
    $html .= '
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