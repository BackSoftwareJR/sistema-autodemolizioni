<?php
/**
 * Daily Attendance Report Email Template
 * 
 * @param array $report Report data from get_daily_attendance_report()
 */
function generate_daily_report_html($report) {
    $date = date('d/m/Y', strtotime($report['date']));
    $dayName = date('l', strtotime($report['date']));
    
    return '
    <!DOCTYPE html>
    <html lang="it">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Report Presenze Giornaliero</title>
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
                max-width: 800px;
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
            .status-badge {
                padding: 4px 8px;
                border-radius: 4px;
                font-size: 12px;
                font-weight: 600;
                text-transform: uppercase;
            }
            .status-in {
                background: #d4edda;
                color: #155724;
            }
            .status-out {
                background: #f8d7da;
                color: #721c24;
            }
            .footer {
                background: #f8f9fa;
                padding: 20px 30px;
                text-align: center;
                color: #666;
                font-size: 14px;
            }
            .time-cell {
                font-family: "Courier New", monospace;
                font-weight: 600;
            }
            @media (max-width: 600px) {
                .summary-grid {
                    grid-template-columns: 1fr;
                }
                .employees-table {
                    font-size: 14px;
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
                <h1>📊 Report Presenze Giornaliero</h1>
                <div class="date">' . ucfirst($dayName) . ' ' . $date . '</div>
            </div>
            
            <div class="content">
                <div class="summary">
                    <h2>📈 Riepilogo Giornaliero</h2>
                    <div class="summary-grid">
                        <div class="summary-item">
                            <div class="summary-number">' . $report['total_employees'] . '</div>
                            <div class="summary-label">Dipendenti Totali</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-number">' . $report['present_today'] . '</div>
                            <div class="summary-label">Presenti Oggi</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-number">' . $report['total_hours_formatted'] . '</div>
                            <div class="summary-label">Ore Totali Lavorate</div>
                        </div>
                    </div>
                </div>
                
                <h2>👥 Dettaglio Presenze</h2>
                <table class="employees-table">
                    <thead>
                        <tr>
                            <th>Dipendente</th>
                            <th>Entrata</th>
                            <th>Uscita</th>
                            <th>Ore Lavorate</th>
                            <th>Stato</th>
                        </tr>
                    </thead>
                    <tbody>';
    
    if (empty($report['employees'])) {
        $html .= '
                        <tr>
                            <td colspan="5" style="text-align: center; padding: 30px; color: #666;">
                                Nessuna presenza registrata oggi
                            </td>
                        </tr>';
    } else {
        foreach ($report['employees'] as $employee) {
            $statusClass = $employee['stato'] === 'in' ? 'status-in' : 'status-out';
            $statusText = $employee['stato'] === 'in' ? 'In Servizio' : 'Uscito';
            
            $html .= '
                        <tr>
                            <td><strong>' . htmlspecialchars($employee['nome'] . ' ' . $employee['cognome']) . '</strong><br><small>' . htmlspecialchars($employee['nome_utente']) . '</small></td>
                            <td class="time-cell">' . ($employee['ora_entrata'] ? date('H:i', strtotime($employee['ora_entrata'])) : '-') . '</td>
                            <td class="time-cell">' . ($employee['ora_uscita'] ? date('H:i', strtotime($employee['ora_uscita'])) : '-') . '</td>
                            <td class="time-cell">' . $employee['formatted_hours'] . '</td>
                            <td><span class="status-badge ' . $statusClass . '">' . $statusText . '</span></td>
                        </tr>';
        }
    }
    
    $html .= '
                    </tbody>
                </table>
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