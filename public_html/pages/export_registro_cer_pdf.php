<?php
/**
 * Export Registro CER to PDF
 * Generates official weekly waste register documentation with CER codes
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
$reportType = $_GET['type'] ?? 'weekly'; // weekly or detailed

// Validate dates
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    die('Formato date non valido');
}

// Get movements data
$movements = db_get_rows("
    SELECT 
        mr.*,
        cer.codice_cer,
        cer.descrizione as descrizione_cer,
        cer.categoria as categoria_cer,
        cer.unita_misura,
        v.targa,
        v.marca,
        v.modello,
        v.proprietario,
        u.nome as operatore_nome,
        u.cognome as operatore_cognome
            FROM movimenti_rifiuti mr
        WHERE (mr.peso_da_verificare = 0 OR mr.peso_da_verificare IS NULL)
    JOIN codici_cer cer ON mr.codice_cer_id = cer.id
    LEFT JOIN veicoli v ON mr.veicolo_id = v.id
    LEFT JOIN utenti u ON mr.operatore_id = u.id
    WHERE mr.data_movimento BETWEEN ? AND ?
    ORDER BY mr.data_movimento ASC, cer.categoria DESC, cer.codice_cer ASC
", [$startDate, $endDate], 'ss');

// Calculate totals and group data
$totals = [
    'carico_count' => 0,
    'carico_peso' => 0,
    'scarico_count' => 0,
    'scarico_peso' => 0,
    'pericolosi_carico' => 0,
    'pericolosi_scarico' => 0,
    'non_pericolosi_carico' => 0,
    'non_pericolosi_scarico' => 0
];

$groupedByCER = [];

foreach ($movements as $movement) {
    $tipo = $movement['tipo_movimento'];
    $categoria = $movement['categoria_cer'];
    $peso = floatval($movement['peso_effettivo_kg']);
    
    // Update totals
    $totals["{$tipo}_count"]++;
    $totals["{$tipo}_peso"] += $peso;
    
    if ($categoria === 'pericoloso') {
        $totals["pericolosi_{$tipo}"] += $peso;
    } else {
        $totals["non_pericolosi_{$tipo}"] += $peso;
    }
    
    // Group by CER code
    $cerCode = $movement['codice_cer'];
    if (!isset($groupedByCER[$cerCode])) {
        $groupedByCER[$cerCode] = [
            'codice_cer' => $cerCode,
            'descrizione' => $movement['descrizione_cer'],
            'categoria' => $categoria,
            'unita_misura' => $movement['unita_misura'],
            'carico' => ['count' => 0, 'quantita' => 0, 'peso' => 0],
            'scarico' => ['count' => 0, 'quantita' => 0, 'peso' => 0],
            'movements' => []
        ];
    }
    
    $groupedByCER[$cerCode][$tipo]['count']++;
    $groupedByCER[$cerCode][$tipo]['quantita'] += floatval($movement['quantita']);
    $groupedByCER[$cerCode][$tipo]['peso'] += $peso;
    $groupedByCER[$cerCode]['movements'][] = $movement;
}

// Company info (configurabile)
$companyInfo = [
    'nome' => 'Autodemolizioni Europa S.r.l.',
    'indirizzo' => 'Via Industriale 123, 12345 Città (TO)',
    'telefono' => '+39 011 123456',
    'email' => 'info@autodemolizioni-europa.it',
    'partita_iva' => 'IT12345678901',
    'cod_fiscale' => '12345678901',
    'autorizzazione' => 'Autorizzazione Regionale n. 123/2024'
];

// Generate HTML content
$htmlContent = generatePDFContent($movements, $groupedByCER, $totals, $companyInfo, $startDate, $endDate, $reportType);

// Configure DOMPDF
$options = new Options();
$options->set('defaultFont', 'DejaVu Sans');
$options->set('isRemoteEnabled', false);
$options->set('isHtml5ParserEnabled', true);

$dompdf = new Dompdf($options);
$dompdf->loadHtml($htmlContent);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Generate filename
$weekNumber = date('W', strtotime($startDate));
$year = date('Y', strtotime($startDate));
$filename = "Registro_CER_Settimana_{$weekNumber}_{$year}_" . date('Y-m-d') . ".pdf";

// Output PDF
$dompdf->stream($filename, ['Attachment' => true]);

function generatePDFContent($movements, $groupedByCER, $totals, $companyInfo, $startDate, $endDate, $reportType) {
    $startDateFormatted = date('d/m/Y', strtotime($startDate));
    $endDateFormatted = date('d/m/Y', strtotime($endDate));
    $weekNumber = date('W', strtotime($startDate));
    $year = date('Y', strtotime($startDate));
    $generatedDate = date('d/m/Y H:i');
    
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Registro di Carico e Scarico CER</title>
        <style>
            body {
                font-family: "DejaVu Sans", Arial, sans-serif;
                font-size: 10px;
                line-height: 1.4;
                margin: 0;
                padding: 0;
            }
            
            .header {
                border-bottom: 2px solid #333;
                padding-bottom: 15px;
                margin-bottom: 20px;
            }
            
            .company-info {
                text-align: center;
                margin-bottom: 15px;
            }
            
            .company-name {
                font-size: 16px;
                font-weight: bold;
                margin-bottom: 5px;
            }
            
            .company-details {
                font-size: 9px;
                color: #666;
            }
            
            .report-title {
                text-align: center;
                font-size: 14px;
                font-weight: bold;
                margin: 15px 0;
            }
            
            .report-period {
                text-align: center;
                font-size: 11px;
                margin-bottom: 20px;
                background: #f5f5f5;
                padding: 8px;
                border-radius: 4px;
            }
            
            .summary-section {
                margin-bottom: 20px;
                background: #f9f9f9;
                padding: 10px;
                border-radius: 4px;
            }
            
            .summary-title {
                font-size: 12px;
                font-weight: bold;
                margin-bottom: 10px;
                color: #333;
            }
            
            .summary-grid {
                display: table;
                width: 100%;
                border-collapse: collapse;
            }
            
            .summary-row {
                display: table-row;
            }
            
            .summary-cell {
                display: table-cell;
                padding: 5px;
                border: 1px solid #ddd;
                text-align: center;
                background: white;
            }
            
            .summary-cell.header {
                background: #e9e9e9;
                font-weight: bold;
            }
            
            .movements-table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 20px;
                font-size: 9px;
            }
            
            .movements-table th {
                background: #333;
                color: white;
                padding: 6px 4px;
                text-align: center;
                font-weight: bold;
                border: 1px solid #333;
            }
            
            .movements-table td {
                padding: 4px;
                border: 1px solid #ddd;
                text-align: center;
                vertical-align: top;
            }
            
            .movements-table tr:nth-child(even) {
                background: #f9f9f9;
            }
            
            .cer-code {
                font-family: "DejaVu Sans Mono", monospace;
                font-weight: bold;
                color: #0066cc;
            }
            
            .movement-carico {
                background: #e8f5e8;
                color: #2d5a2d;
                font-weight: bold;
            }
            
            .movement-scarico {
                background: #fff3cd;
                color: #856404;
                font-weight: bold;
            }
            
            .category-pericoloso {
                background: #f8d7da;
                color: #721c24;
                font-weight: bold;
            }
            
            .category-non-pericoloso {
                background: #d4edda;
                color: #155724;
            }
            
            .totals-section {
                margin-top: 20px;
                background: #e9ecef;
                padding: 10px;
                border-radius: 4px;
            }
            
            .footer {
                position: fixed;
                bottom: 0;
                left: 0;
                right: 0;
                height: 30px;
                background: #f8f9fa;
                border-top: 1px solid #ddd;
                padding: 5px 10px;
                font-size: 8px;
                color: #666;
            }
            
            .footer-left {
                float: left;
            }
            
            .footer-right {
                float: right;
            }
            
            .page-break {
                page-break-before: always;
            }
            
            .text-right {
                text-align: right;
            }
            
            .text-center {
                text-align: center;
            }
            
            .font-bold {
                font-weight: bold;
            }
            
            .signatures {
                margin-top: 30px;
                display: table;
                width: 100%;
            }
            
            .signature-box {
                display: table-cell;
                width: 50%;
                padding: 10px;
                text-align: center;
                border: 1px solid #ddd;
                background: #f9f9f9;
            }
            
            .signature-line {
                border-bottom: 1px solid #333;
                margin-top: 30px;
                margin-bottom: 5px;
            }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="company-info">
                <div class="company-name">' . htmlspecialchars($companyInfo['nome']) . '</div>
                <div class="company-details">
                    ' . htmlspecialchars($companyInfo['indirizzo']) . ' | 
                    Tel: ' . htmlspecialchars($companyInfo['telefono']) . ' | 
                    Email: ' . htmlspecialchars($companyInfo['email']) . '<br>
                    P.IVA: ' . htmlspecialchars($companyInfo['partita_iva']) . ' | 
                    C.F.: ' . htmlspecialchars($companyInfo['cod_fiscale']) . '<br>
                    ' . htmlspecialchars($companyInfo['autorizzazione']) . '
                </div>
            </div>
            
            <div class="report-title">
                REGISTRO DI CARICO E SCARICO DEI RIFIUTI<br>
                (Art. 190 D.Lgs. 152/2006)
            </div>
            
            <div class="report-period">
                <strong>Periodo di Riferimento:</strong> ' . $startDateFormatted . ' - ' . $endDateFormatted . 
                ' | <strong>Settimana:</strong> ' . $weekNumber . '/' . $year . 
                ' | <strong>Generato il:</strong> ' . $generatedDate . '
            </div>
        </div>
        
        <div class="summary-section">
            <div class="summary-title">📊 RIEPILOGO SETTIMANALE</div>
            <div class="summary-grid">
                <div class="summary-row">
                    <div class="summary-cell header">Tipologia</div>
                    <div class="summary-cell header">Movimenti</div>
                    <div class="summary-cell header">Peso Totale (kg)</div>
                    <div class="summary-cell header">Rifiuti Pericolosi (kg)</div>
                    <div class="summary-cell header">Rifiuti Non Pericolosi (kg)</div>
                </div>
                <div class="summary-row">
                    <div class="summary-cell">📥 CARICHI</div>
                    <div class="summary-cell">' . $totals['carico_count'] . '</div>
                    <div class="summary-cell">' . number_format($totals['carico_peso'], 2) . '</div>
                    <div class="summary-cell">' . number_format($totals['pericolosi_carico'], 2) . '</div>
                    <div class="summary-cell">' . number_format($totals['non_pericolosi_carico'], 2) . '</div>
                </div>
                <div class="summary-row">
                    <div class="summary-cell">📤 SCARICHI</div>
                    <div class="summary-cell">' . $totals['scarico_count'] . '</div>
                    <div class="summary-cell">' . number_format($totals['scarico_peso'], 2) . '</div>
                    <div class="summary-cell">' . number_format($totals['pericolosi_scarico'], 2) . '</div>
                    <div class="summary-cell">' . number_format($totals['non_pericolosi_scarico'], 2) . '</div>
                </div>
                <div class="summary-row">
                    <div class="summary-cell font-bold">SALDO NETTO</div>
                    <div class="summary-cell">-</div>
                    <div class="summary-cell font-bold">' . number_format(($totals['carico_peso'] - $totals['scarico_peso']), 2) . '</div>
                    <div class="summary-cell">' . number_format(($totals['pericolosi_carico'] - $totals['pericolosi_scarico']), 2) . '</div>
                    <div class="summary-cell">' . number_format(($totals['non_pericolosi_carico'] - $totals['non_pericolosi_scarico']), 2) . '</div>
                </div>
            </div>
        </div>';
    
    if ($reportType === 'detailed' && !empty($movements)) {
        $html .= '
        <div class="page-break"></div>
        <h3 style="margin-bottom: 15px;">📋 DETTAGLIO MOVIMENTI</h3>
        
        <table class="movements-table">
            <thead>
                <tr>
                    <th style="width: 8%;">Data</th>
                    <th style="width: 10%;">N. Registro</th>
                    <th style="width: 8%;">Tipo</th>
                    <th style="width: 10%;">Codice CER</th>
                    <th style="width: 25%;">Descrizione Rifiuto</th>
                    <th style="width: 8%;">Categoria</th>
                    <th style="width: 8%;">Quantità</th>
                    <th style="width: 8%;">Peso (kg)</th>
                    <th style="width: 15%;">Veicolo/Origine</th>
                </tr>
            </thead>
            <tbody>';
        
        foreach ($movements as $movement) {
            $dataMovimento = date('d/m/Y', strtotime($movement['data_movimento']));
            $tipoClass = 'movement-' . $movement['tipo_movimento'];
            $categoriaClass = 'category-' . str_replace(' ', '-', $movement['categoria_cer']);
            $veicolo = $movement['targa'] ? $movement['targa'] . '<br>' . $movement['marca'] . ' ' . $movement['modello'] : 'N/A';
            
            $html .= '
                <tr>
                    <td>' . $dataMovimento . '</td>
                    <td>' . htmlspecialchars($movement['numero_registro']) . '</td>
                    <td class="' . $tipoClass . '">' . strtoupper($movement['tipo_movimento']) . '</td>
                    <td class="cer-code">' . htmlspecialchars($movement['codice_cer']) . '</td>
                    <td style="text-align: left; font-size: 8px;">' . htmlspecialchars($movement['descrizione_cer']) . '</td>
                    <td class="' . $categoriaClass . '">' . strtoupper(str_replace('_', ' ', $movement['categoria_cer'])) . '</td>
                    <td>' . number_format($movement['quantita'], 2) . ' ' . $movement['unita_misura'] . '</td>
                    <td>' . number_format($movement['peso_effettivo_kg'], 2) . '</td>
                    <td style="font-size: 8px;">' . $veicolo . '</td>
                </tr>';
        }
        
        $html .= '
            </tbody>
        </table>';
    }
    
    // Summary by CER codes
    if (!empty($groupedByCER)) {
        $html .= '
        <div class="page-break"></div>
        <h3 style="margin-bottom: 15px;">📋 RIEPILOGO PER CODICE CER</h3>
        
        <table class="movements-table">
            <thead>
                <tr>
                    <th style="width: 12%;">Codice CER</th>
                    <th style="width: 30%;">Descrizione</th>
                    <th style="width: 12%;">Categoria</th>
                    <th style="width: 10%;">Unità</th>
                    <th style="width: 12%;">Carichi (kg)</th>
                    <th style="width: 12%;">Scarichi (kg)</th>
                    <th style="width: 12%;">Saldo (kg)</th>
                </tr>
            </thead>
            <tbody>';
        
        foreach ($groupedByCER as $cer) {
            $saldo = $cer['carico']['peso'] - $cer['scarico']['peso'];
            $categoriaClass = 'category-' . str_replace(' ', '-', $cer['categoria']);
            
            $html .= '
                <tr>
                    <td class="cer-code">' . htmlspecialchars($cer['codice_cer']) . '</td>
                    <td style="text-align: left; font-size: 8px;">' . htmlspecialchars($cer['descrizione']) . '</td>
                    <td class="' . $categoriaClass . '">' . strtoupper(str_replace('_', ' ', $cer['categoria'])) . '</td>
                    <td>' . $cer['unita_misura'] . '</td>
                    <td>' . number_format($cer['carico']['peso'], 2) . '</td>
                    <td>' . number_format($cer['scarico']['peso'], 2) . '</td>
                    <td class="' . ($saldo >= 0 ? 'movement-carico' : 'movement-scarico') . '">' . number_format($saldo, 2) . '</td>
                </tr>';
        }
        
        $html .= '
            </tbody>
        </table>';
    }
    
    // Legal compliance section
    $html .= '
        <div class="totals-section">
            <div class="summary-title">⚖️ DICHIARAZIONE DI CONFORMITÀ</div>
            <p style="font-size: 9px; text-align: justify; line-height: 1.3;">
                Il presente registro è redatto in conformità all\'art. 190 del D.Lgs. 152/2006 e successive modificazioni.
                I dati riportati corrispondono alle effettive operazioni di carico e scarico dei rifiuti presso l\'impianto.
                La tenuta del registro è effettuata con modalità informatiche conformi alle disposizioni normative vigenti.
            </p>
            
            <div class="signatures">
                <div class="signature-box">
                    <strong>Responsabile Tecnico</strong>
                    <div class="signature-line"></div>
                    Data: _______________
                </div>
                <div class="signature-box">
                    <strong>Legale Rappresentante</strong>
                    <div class="signature-line"></div>
                    Data: _______________
                </div>
            </div>
        </div>
        
        <div class="footer">
            <div class="footer-left">
                Registro CER Settimana ' . $weekNumber . '/' . $year . ' - Generato il ' . $generatedDate . '
            </div>
            <div class="footer-right">
                Pagina <script type="text/php">
                    if (isset($pdf)) {
                        echo $pdf->get_page_number() . " di " . $pdf->get_page_count();
                    }
                </script>
            </div>
        </div>
    </body>
    </html>';
    
    return $html;
}
?> 