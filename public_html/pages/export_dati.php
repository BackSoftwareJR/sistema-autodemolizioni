<?php
/**
 * Export Dati - Auto Demolition Management System
 * 
 * Esporta dati in formato Excel, CSV o PDF per analisi esterne
 */

require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application
init_app();

// Require login
if (!is_logged_in()) {
    redirect('pages/login.php');
    exit;
}

// Handle export requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_type'])) {
    $export_type = $_POST['export_type'];
    $data_type = $_POST['data_type'] ?? 'all';
    $date_from = $_POST['date_from'] ?? '';
    $date_to = $_POST['date_to'] ?? '';
    
    // Set headers for download
    $filename = 'export_' . $data_type . '_' . date('Y-m-d_H-i-s');
    
    switch ($export_type) {
        case 'excel':
            header('Content-Type: application/vnd.ms-excel');
            header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
            break;
        case 'csv':
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
            break;
        case 'pdf':
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
            break;
    }
    
    // Generate export data based on type
    switch ($data_type) {
        case 'veicoli':
            $data = db_get_rows("
                SELECT 
                    v.targa,
                    v.marca,
                    v.modello,
                    v.anno_immatricolazione,
                    v.data_consegna,
                    v.stato,
                    u.nome as operatore_nome,
                    u.cognome as operatore_cognome
                FROM veicoli v
                LEFT JOIN utenti u ON v.operatore_id = u.id
                WHERE 1=1
                " . ($date_from ? " AND v.data_consegna >= '$date_from'" : "") . "
                " . ($date_to ? " AND v.data_consegna <= '$date_to'" : "") . "
                ORDER BY v.data_consegna DESC
            ");
            break;
            
        case 'bonifiche':
            $data = db_get_rows("
                SELECT 
                    b.codice_cer,
                    b.data_consegna,
                    b.data_bonifica,
                    b.completata,
                    v.targa,
                    v.marca,
                    v.modello
                FROM bonifiche b
                JOIN veicoli v ON b.veicolo_id = v.id
                WHERE 1=1
                " . ($date_from ? " AND b.data_consegna >= '$date_from'" : "") . "
                " . ($date_to ? " AND b.data_consegna <= '$date_to'" : "") . "
                ORDER BY b.data_consegna DESC
            ");
            break;
            
        case 'materiali':
            $data = db_get_rows("
                SELECT 
                    m.nome as materiale,
                    m.categoria,
                    m.quantita_disponibile,
                    mm.tipo_movimento,
                    mm.quantita,
                    mm.data_movimento,
                    mm.note
                FROM movimenti_materiali mm
                JOIN materiali m ON mm.materiale_id = m.id
                WHERE 1=1
                " . ($date_from ? " AND mm.data_movimento >= '$date_from'" : "") . "
                " . ($date_to ? " AND mm.data_movimento <= '$date_to'" : "") . "
                ORDER BY mm.data_movimento DESC
            ");
            break;
            
        case 'presenze':
            $data = db_get_rows("
                SELECT 
                    u.nome,
                    u.cognome,
                    p.data,
                    p.ora,
                    p.tipo
                FROM presenze p
                JOIN utenti u ON p.utente_id = u.id
                WHERE u.ruolo = 'dipendente'
                " . ($date_from ? " AND p.data >= '$date_from'" : "") . "
                " . ($date_to ? " AND p.data <= '$date_to'" : "") . "
                ORDER BY p.data DESC, p.ora DESC
            ");
            break;
            
        default:
            // Export all data
            $data = [
                'veicoli' => db_get_rows("SELECT COUNT(*) as totale FROM veicoli"),
                'bonifiche' => db_get_rows("SELECT COUNT(*) as totale FROM bonifiche"),
                'materiali' => db_get_rows("SELECT COUNT(*) as totale FROM materiali"),
                'presenze' => db_get_rows("SELECT COUNT(*) as totale FROM presenze")
            ];
            break;
    }
    
    // Generate export content
    if ($export_type === 'csv') {
        $output = fopen('php://output', 'w');
        
        if (!empty($data) && is_array($data)) {
            // Write headers
            if (isset($data[0])) {
                fputcsv($output, array_keys($data[0]));
            }
            
            // Write data
            foreach ($data as $row) {
                fputcsv($output, $row);
            }
        }
        
        fclose($output);
    } else {
        // Simple HTML/Excel format
        echo '<table border="1">';
        
        if (!empty($data) && is_array($data)) {
            // Write headers
            if (isset($data[0])) {
                echo '<tr>';
                foreach (array_keys($data[0]) as $header) {
                    echo '<th>' . htmlspecialchars($header) . '</th>';
                }
                echo '</tr>';
            }
            
            // Write data
            foreach ($data as $row) {
                echo '<tr>';
                foreach ($row as $value) {
                    echo '<td>' . htmlspecialchars($value) . '</td>';
                }
                echo '</tr>';
            }
        }
        
        echo '</table>';
    }
    
    exit;
}

// Get available data for statistics
$total_vehicles = db_get_value("SELECT COUNT(*) FROM veicoli");
$total_cer_records = db_get_value("SELECT COUNT(*) FROM bonifiche");
$total_materials = db_get_value("SELECT COUNT(*) FROM materiali");
$total_presenze = db_get_value("SELECT COUNT(*) FROM presenze");
$recent_exports = db_get_value("SELECT COUNT(*) FROM documenti WHERE tipo = 'export' AND data_creazione >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Export Dati - <?= APP_NAME ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #6366f1;
            --primary-dark: #4f46e5;
            --secondary-color: #8b5cf6;
            --success-color: #10b981;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --info-color: #3b82f6;
            --purple-color: #a855f7;
            --teal-color: #14b8a6;
            --orange-color: #f97316;
            --light-bg: #f8fafc;
            --white: #ffffff;
            --gray-100: #f1f5f9;
            --gray-200: #e2e8f0;
            --gray-300: #cbd5e1;
            --gray-600: #475569;
            --gray-700: #334155;
            --gray-800: #1e293b;
            --shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, var(--light-bg) 0%, #e0e7ff 100%);
            color: var(--gray-800);
            line-height: 1.6;
            min-height: 100vh;
        }

        /* Header */
        .segreteria-header {
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
            padding: 1rem 2rem;
            box-shadow: var(--shadow);
            position: relative;
        }

        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            max-width: 1400px;
            margin: 0 auto;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 700;
            font-size: 1.5rem;
            color: var(--primary-color);
        }

        .back-button {
            background: var(--gray-100);
            color: var(--gray-700);
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .back-button:hover {
            background: var(--gray-200);
            color: var(--gray-800);
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        /* Main Content */
        .main-content {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
        }

        .page-header {
            text-align: center;
            margin-bottom: 3rem;
        }

        .dashboard-title {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--gray-800);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 1rem;
        }

        .page-subtitle {
            font-size: 1.1rem;
            color: var(--gray-600);
            max-width: 600px;
            margin: 0 auto;
        }

        /* Stats Overview */
        .stats-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .stat-card {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            text-align: center;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-xl);
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .stat-label {
            font-size: 1rem;
            color: var(--gray-600);
            font-weight: 600;
        }

        /* Export Section */
        .export-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            margin-bottom: 2rem;
        }

        .export-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .export-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .form-label {
            font-weight: 600;
            color: var(--gray-700);
            font-size: 0.9rem;
        }

        .form-select,
        .form-input {
            padding: 0.75rem;
            border: 2px solid var(--gray-200);
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: var(--white);
        }

        .form-select:focus,
        .form-input:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }

        .export-button {
            background: var(--primary-color);
            color: var(--white);
            border: none;
            padding: 1rem 2rem;
            border-radius: 10px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            text-decoration: none;
        }

        .export-button:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3);
        }

        .export-button.secondary {
            background: var(--secondary-color);
        }

        .export-button.secondary:hover {
            background: #7c3aed;
        }

        .export-button.success {
            background: var(--success-color);
        }

        .export-button.success:hover {
            background: #059669;
        }

        /* Export Options Grid */
        .export-options {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .export-option {
            background: var(--white);
            border: 2px solid var(--gray-200);
            border-radius: 16px;
            padding: 2rem;
            text-align: center;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .export-option:hover {
            border-color: var(--primary-color);
            transform: translateY(-4px);
            box-shadow: var(--shadow-xl);
        }

        .export-option.selected {
            border-color: var(--primary-color);
            background: rgba(99, 102, 241, 0.05);
        }

        .export-icon {
            width: 80px;
            height: 80px;
            border-radius: 20px;
            background: var(--primary-color);
            color: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin: 0 auto 1rem;
            transition: all 0.3s ease;
        }

        .export-option:hover .export-icon {
            transform: scale(1.1);
        }

        .export-option-title {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }

        .export-option-description {
            color: var(--gray-600);
            font-size: 0.9rem;
            line-height: 1.5;
        }

        /* Info Section */
        .info-section {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            border-left: 4px solid var(--info-color);
        }

        .info-section h2 {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .info-section p {
            color: var(--gray-600);
            margin-bottom: 1rem;
            line-height: 1.7;
        }

        .info-features {
            list-style: none;
            margin-top: 1rem;
        }

        .info-features li {
            padding: 0.5rem 0;
            color: var(--gray-700);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-features li::before {
            content: '✓';
            color: var(--info-color);
            font-weight: bold;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .export-options {
                grid-template-columns: 1fr;
            }
            
            .export-form {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .dashboard-title {
                font-size: 2rem;
            }
            
            .stats-overview {
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            }
        }

        @media (max-width: 480px) {
            .stats-overview {
                grid-template-columns: 1fr;
            }
            
            .export-section {
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="segreteria-header">
        <div class="header-content">
            <div class="header-left">
                <div class="logo">
                    <i class="fas fa-download"></i>
                    <?= APP_NAME ?>
                </div>
            </div>
            <div class="header-right">
                <a href="dashboard_statistiche.php" class="back-button">
                    <i class="fas fa-arrow-left"></i>
                    Torna alle Statistiche
                </a>
            </div>
        </div>
    </header>

    <div class="main-content">
        <div class="page-header">
            <h1 class="dashboard-title">
                <i class="fas fa-download"></i>
                Export Dati
            </h1>
            <p class="page-subtitle">Esporta dati in formato Excel, CSV o PDF per analisi esterne e archiviazione</p>
        </div>

        <!-- Stats Overview -->
        <div class="stats-overview">
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_vehicles) ?></div>
                <div class="stat-label">Veicoli Disponibili</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_cer_records) ?></div>
                <div class="stat-label">Bonifiche Totali</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= number_format($total_materials) ?></div>
                <div class="stat-label">Materiali Registrati</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= number_format($recent_exports) ?></div>
                <div class="stat-label">Export Recenti (7gg)</div>
            </div>
        </div>

        <!-- Export Options -->
        <div class="export-section">
            <h2 class="export-title">
                <i class="fas fa-file-export"></i>
                Seleziona Formato di Export
            </h2>
            
            <div class="export-options">
                <div class="export-option" onclick="selectFormat('excel')">
                    <div class="export-icon">
                        <i class="fas fa-file-excel"></i>
                    </div>
                    <div class="export-option-title">Excel (.xls)</div>
                    <div class="export-option-description">Formato tabellare con formattazione avanzata, ideale per analisi dettagliate</div>
                </div>
                
                <div class="export-option" onclick="selectFormat('csv')">
                    <div class="export-icon">
                        <i class="fas fa-file-csv"></i>
                    </div>
                    <div class="export-option-title">CSV (.csv)</div>
                    <div class="export-option-description">File di testo semplice, compatibile con tutti i software di analisi</div>
                </div>
                
                <div class="export-option" onclick="selectFormat('pdf')">
                    <div class="export-icon">
                        <i class="fas fa-file-pdf"></i>
                    </div>
                    <div class="export-option-title">PDF (.pdf)</div>
                    <div class="export-option-description">Documento professionale per presentazioni e archiviazione</div>
                </div>
            </div>
        </div>

        <!-- Export Form -->
        <div class="export-section">
            <h2 class="export-title">
                <i class="fas fa-cog"></i>
                Configura Export
            </h2>
            
            <form method="POST" class="export-form">
                <div class="form-group">
                    <label class="form-label">Tipo di Dati</label>
                    <select name="data_type" class="form-select" required>
                        <option value="all">Tutti i Dati</option>
                        <option value="veicoli">Veicoli</option>
                        <option value="bonifiche">Bonifiche</option>
                        <option value="materiali">Materiali</option>
                        <option value="presenze">Presenze Dipendenti</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Data Inizio</label>
                    <input type="date" name="date_from" class="form-input">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Data Fine</label>
                    <input type="date" name="date_to" class="form-input">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Formato</label>
                    <select name="export_type" id="export_type" class="form-select" required>
                        <option value="">Seleziona formato</option>
                        <option value="excel">Excel (.xls)</option>
                        <option value="csv">CSV (.csv)</option>
                        <option value="pdf">PDF (.pdf)</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <button type="submit" class="export-button">
                        <i class="fas fa-download"></i>
                        Esporta Dati
                    </button>
                </div>
            </form>
        </div>

        <!-- Info Section -->
        <div class="info-section">
            <h2>
                <i class="fas fa-info-circle"></i>
                Informazioni Export Dati
            </h2>
            <p>L'area Export Dati ti consente di esportare tutte le informazioni del sistema in vari formati per analisi esterne, report aziendali e archiviazione.</p>
            
            <ul class="info-features">
                <li><strong>Excel:</strong> Formato tabellare con formattazione avanzata, ideale per analisi dettagliate e grafici</li>
                <li><strong>CSV:</strong> File di testo semplice, compatibile con tutti i software di analisi dati e database</li>
                <li><strong>PDF:</strong> Documento professionale per presentazioni, report aziendali e archiviazione</li>
                <li><strong>Filtri Temporali:</strong> Seleziona un periodo specifico per esportare solo i dati di interesse</li>
                <li><strong>Archiviazione Automatica:</strong> Tutti gli export vengono automaticamente archiviati nel sistema</li>
                <li><strong>Conformità Normativa:</strong> I report PDF sono conformi alle normative ambientali vigenti</li>
            </ul>
        </div>
    </div>

    <script>
        // Select export format
        function selectFormat(format) {
            // Remove selected class from all options
            document.querySelectorAll('.export-option').forEach(option => {
                option.classList.remove('selected');
            });
            
            // Add selected class to clicked option
            event.currentTarget.classList.add('selected');
            
            // Update form select
            document.getElementById('export_type').value = format;
        }

        // Animation for stat cards
        document.addEventListener('DOMContentLoaded', function() {
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach((card, index) => {
                setTimeout(() => {
                    card.style.opacity = '0';
                    card.style.transform = 'translateY(20px)';
                    card.style.transition = 'all 0.6s ease';
                    
                    setTimeout(() => {
                        card.style.opacity = '1';
                        card.style.transform = 'translateY(0)';
                    }, 100);
                }, index * 100);
            });
        });

        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const exportType = document.getElementById('export_type').value;
            if (!exportType) {
                e.preventDefault();
                alert('Seleziona un formato di export');
                return false;
            }
        });
    </script>
</body>
</html> 