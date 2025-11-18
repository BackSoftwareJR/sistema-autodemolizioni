<?php
/**
 * Export Weekly Register to PDF
 * Generates official cargo register documentation
 */

require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../dompdf/autoload.inc.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// Initialize application
init_app();

// Require login and proper permissions
require_login();
if (!in_array($_SESSION['ruolo'], ['amministratore', 'segreteria'])) {
    die('Accesso non autorizzato');
}

// Get date range from parameters
$startDate = $_GET['start'] ?? date('Y-m-d', strtotime('monday this week'));
$endDate = $_GET['end'] ?? date('Y-m-d', strtotime('sunday this week'));

// Validate dates
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    die('Formato date non valido');
}

// Get data for the report
$movements = db_get_rows("
    SELECT 
        mm.id,
        mm.data_movimento,
        mm.quantita,
        mm.note,
        m.nome as materiale_nome,
        m.categoria,
        m.unita_misura,
        m.codice,
        v.targa,
        v.telaio,
        v.marca,
        v.modello,
        v.proprietario,
        u.nome as operatore_nome,
        u.cognome as operatore_cognome
    FROM movimenti_materiali mm
    LEFT JOIN materiali m ON mm.materiale_id = m.id
    LEFT JOIN veicoli v ON mm.veicolo_id = v.id
    LEFT JOIN utenti u ON mm.operatore_id = u.id
    WHERE mm.data_movimento BETWEEN ? AND ?
    AND mm.tipo_movimento = 'entrata'
    ORDER BY mm.data_movimento ASC, m.categoria, m.nome
", [$startDate, $endDate], 'ss');

$tankMovements = db_get_rows("
    SELECT 
        ms.id,
        ms.data_movimento,
        ms.quantita,
        ms.note,
        s.nome as serbatoio_nome,
        s.tipo_fluido,
        s.unita_misura,
        v.targa,
        v.telaio,
        v.marca,
        v.modello,
        v.proprietario,
        u.nome as operatore_nome,
        u.cognome as operatore_cognome
    FROM movimenti_serbatoi ms
    LEFT JOIN serbatoi s ON ms.serbatoio_id = s.id
    LEFT JOIN veicoli v ON ms.veicolo_id = v.id
    LEFT JOIN utenti u ON ms.operatore_id = u.id
    WHERE ms.data_movimento BETWEEN ? AND ?
    AND ms.tipo_movimento = 'riempimento'
    ORDER BY ms.data_movimento ASC, s.tipo_fluido
", [$startDate, $endDate], 'ss');

// Calculate totals
$totals = db_get_row("
    SELECT 
        COUNT(DISTINCT mm.veicolo_id) as veicoli_bonificati,
        COUNT(mm.id) as totale_movimenti,
        SUM(CASE WHEN m.categoria = 'altro' AND m.unita_misura = 'lt' THEN mm.quantita ELSE 0 END) as totale_fluidi,
        SUM(CASE WHEN m.categoria = 'elettronica' THEN mm.quantita ELSE 0 END) as totale_batterie,
        SUM(CASE WHEN m.categoria = 'gomma' THEN mm.quantita ELSE 0 END) as totale_pneumatici,
        SUM(CASE WHEN m.categoria = 'metallo' THEN mm.quantita ELSE 0 END) as totale_metalli
    FROM movimenti_materiali mm
    LEFT JOIN materiali m ON mm.materiale_id = m.id
    WHERE mm.data_movimento BETWEEN ? AND ?
    AND mm.tipo_movimento = 'entrata'
", [$startDate, $endDate], 'ss');

// Generate HTML content
$html = generatePDFContent($startDate, $endDate, $movements, $tankMovements, $totals);

// Configure DOMPDF
$options = new Options();
$options->set('defaultFont', 'DejaVu Sans');
$options->set('isRemoteEnabled', false);
$options->set('isHtml5ParserEnabled', true);

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Log the export
log_action('pdf_export', "Registro esportato per periodo: $startDate - $endDate", $_SESSION['user_id']);

// Output PDF
$filename = "Registro_Carico_Scarico_" . date('Ymd', strtotime($startDate)) . "_" . date('Ymd', strtotime($endDate)) . ".pdf";
$dompdf->stream($filename, array('Attachment' => true));

function generatePDFContent($startDate, $endDate, $movements, $tankMovements, $totals) {
    $startDateFormatted = date('d/m/Y', strtotime($startDate));
    $endDateFormatted = date('d/m/Y', strtotime($endDate));
    $currentDate = date('d/m/Y H:i');
    
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Registro di Carico e Scarico</title>
        <style>
            body { 
                font-family: DejaVu Sans, sans-serif; 
                font-size: 10px; 
                margin: 0;
                padding: 20px;
            }
            .header {
                text-align: center;
                border-bottom: 2px solid #333;
                padding-bottom: 15px;
                margin-bottom: 20px;
            }
            .company-info {
                font-size: 14px;
                font-weight: bold;
                margin-bottom: 5px;
            }
            .document-title {
                font-size: 16px;
                font-weight: bold;
                margin: 10px 0;
            }
            .period-info {
                font-size: 12px;
                margin-bottom: 10px;
            }
            .summary-section {
                background-color: #f8f9fa;
                padding: 10px;
                margin: 15px 0;
                border: 1px solid #ddd;
            }
            .summary-title {
                font-size: 12px;
                font-weight: bold;
                margin-bottom: 8px;
            }
            .summary-grid {
                display: table;
                width: 100%;
            }
            .summary-row {
                display: table-row;
            }
            .summary-cell {
                display: table-cell;
                padding: 3px 8px;
                border-right: 1px solid #ccc;
            }
            .summary-cell:last-child {
                border-right: none;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin: 10px 0;
            }
            th, td {
                border: 1px solid #333;
                padding: 6px 4px;
                text-align: left;
                font-size: 9px;
            }
            th {
                background-color: #e9ecef;
                font-weight: bold;
                text-align: center;
            }
            .section-title {
                font-size: 12px;
                font-weight: bold;
                margin: 20px 0 10px 0;
                padding: 5px 0;
                border-bottom: 1px solid #666;
            }
            .footer {
                margin-top: 30px;
                border-top: 1px solid #333;
                padding-top: 15px;
                font-size: 9px;
            }
            .signature-area {
                margin-top: 40px;
                display: table;
                width: 100%;
            }
            .signature-box {
                display: table-cell;
                width: 50%;
                text-align: center;
                padding: 20px;
            }
            .page-break {
                page-break-before: always;
            }
            .center { text-align: center; }
            .right { text-align: right; }
            .small { font-size: 8px; }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="company-info">AUTODEMOLIZIONI EUROPA S.R.L.</div>
            <div class="small">Via Esempio 123, 00100 Roma (RM)</div>
            <div class="small">P.IVA: 12345678901 | Autorizzazione: AUT-2024-001</div>
            
            <div class="document-title">REGISTRO DI CARICO E SCARICO</div>
            <div class="period-info">Periodo: ' . $startDateFormatted . ' - ' . $endDateFormatted . '</div>
            <div class="small">Generato il: ' . $currentDate . '</div>
        </div>

        <div class="summary-section">
            <div class="summary-title">RIEPILOGO SETTIMANALE</div>
            <div class="summary-grid">
                <div class="summary-row">
                    <div class="summary-cell"><strong>Veicoli Bonificati:</strong> ' . ($totals['veicoli_bonificati'] ?? 0) . '</div>
                    <div class="summary-cell"><strong>Movimenti Totali:</strong> ' . ($totals['totale_movimenti'] ?? 0) . '</div>
                    <div class="summary-cell"><strong>Fluidi (Lt):</strong> ' . number_format($totals['totale_fluidi'] ?? 0, 1) . '</div>
                </div>
                <div class="summary-row">
                    <div class="summary-cell"><strong>Batterie (Pz):</strong> ' . ($totals['totale_batterie'] ?? 0) . '</div>
                    <div class="summary-cell"><strong>Pneumatici (Pz):</strong> ' . ($totals['totale_pneumatici'] ?? 0) . '</div>
                    <div class="summary-cell"><strong>Metalli (Kg):</strong> ' . number_format($totals['totale_metalli'] ?? 0, 1) . '</div>
                </div>
            </div>
        </div>';

    // Materials movements table
    if (!empty($movements)) {
        $html .= '
        <div class="section-title">MOVIMENTI MATERIALI</div>
        <table>
            <thead>
                <tr>
                    <th width="8%">Data</th>
                    <th width="12%">Codice</th>
                    <th width="20%">Materiale</th>
                    <th width="8%">Qtà</th>
                    <th width="6%">U.M.</th>
                    <th width="18%">Veicolo</th>
                    <th width="15%">Proprietario</th>
                    <th width="13%">Operatore</th>
                </tr>
            </thead>
            <tbody>';

        foreach ($movements as $movement) {
            $date = date('d/m/Y', strtotime($movement['data_movimento']));
            $vehicle = $movement['targa'] ? $movement['targa'] . ' (' . $movement['marca'] . ' ' . $movement['modello'] . ')' : 'N/A';
            $operator = $movement['operatore_nome'] . ' ' . $movement['operatore_cognome'];
            
            $html .= '<tr>
                <td class="center">' . $date . '</td>
                <td>' . htmlspecialchars($movement['codice']) . '</td>
                <td>' . htmlspecialchars($movement['materiale_nome']) . '</td>
                <td class="right">' . number_format($movement['quantita'], 1) . '</td>
                <td class="center">' . htmlspecialchars($movement['unita_misura']) . '</td>
                <td class="small">' . htmlspecialchars($vehicle) . '</td>
                <td class="small">' . htmlspecialchars($movement['proprietario']) . '</td>
                <td class="small">' . htmlspecialchars($operator) . '</td>
            </tr>';
        }

        $html .= '</tbody></table>';
    }

    // Tank movements table
    if (!empty($tankMovements)) {
        $html .= '
        <div class="section-title">MOVIMENTI SERBATOI</div>
        <table>
            <thead>
                <tr>
                    <th width="10%">Data</th>
                    <th width="25%">Serbatoio</th>
                    <th width="10%">Qtà</th>
                    <th width="8%">U.M.</th>
                    <th width="20%">Veicolo</th>
                    <th width="15%">Proprietario</th>
                    <th width="12%">Operatore</th>
                </tr>
            </thead>
            <tbody>';

        foreach ($tankMovements as $movement) {
            $date = date('d/m/Y', strtotime($movement['data_movimento']));
            $vehicle = $movement['targa'] ? $movement['targa'] . ' (' . $movement['marca'] . ' ' . $movement['modello'] . ')' : 'N/A';
            $operator = $movement['operatore_nome'] . ' ' . $movement['operatore_cognome'];
            
            $html .= '<tr>
                <td class="center">' . $date . '</td>
                <td>' . htmlspecialchars($movement['serbatoio_nome']) . '</td>
                <td class="right">' . number_format($movement['quantita'], 1) . '</td>
                <td class="center">' . htmlspecialchars($movement['unita_misura']) . '</td>
                <td class="small">' . htmlspecialchars($vehicle) . '</td>
                <td class="small">' . htmlspecialchars($movement['proprietario']) . '</td>
                <td class="small">' . htmlspecialchars($operator) . '</td>
            </tr>';
        }

        $html .= '</tbody></table>';
    }

    $html .= '
        <div class="footer">
            <div class="small">
                <strong>Note:</strong><br>
                - Tutti i movimenti sono registrati automaticamente dal sistema di bonifica<br>
                - I dati sono conformi alla normativa vigente per la gestione dei rifiuti<br>
                - Documento generato automaticamente dal sistema gestionale
            </div>
            
            <div class="signature-area">
                <div class="signature-box">
                    <div style="border-bottom: 1px solid #333; margin-bottom: 5px;"></div>
                    <div class="small">Firma del Responsabile Tecnico</div>
                </div>
                <div class="signature-box">
                    <div style="border-bottom: 1px solid #333; margin-bottom: 5px;"></div>
                    <div class="small">Timbro Aziendale</div>
                </div>
            </div>
        </div>
    </body>
    </html>';

    return $html;
}
?> 