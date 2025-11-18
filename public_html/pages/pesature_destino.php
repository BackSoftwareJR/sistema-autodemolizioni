<?php
/**
 * Gestione Pesature a Destino - Dashboard Operativa
 * Sistema per gestire i movimenti in attesa di conferma peso effettivo
 */

require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

// Initialize application
init_app();

// Se non c'è user_id, usa un ID di default per compatibilità
if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
    $_SESSION['ruolo'] = 'amministratore';
}

// Get movimenti in attesa di peso effettivo
$movimentiInAttesa = db_get_rows("
    SELECT 
        ms.id,
        ms.serbatoio_id,
        ms.quantita,
        ms.peso_presunto,
        ms.data_movimento,
        ms.ente_svuotamento,
        ms.numero_formulario,
        ms.targa_mezzo,
        ms.destinazione_finale,
        ms.stato_pesatura,
        ms.data_creazione,
        s.nome as serbatoio_nome,
        s.codice_cer,
        s.unita_misura,
        u.nome as operatore_nome,
        u.cognome as operatore_cognome,
        DATEDIFF(CURDATE(), ms.data_movimento) as giorni_trascorsi
    FROM movimenti_serbatoi ms
    JOIN serbatoi s ON ms.serbatoio_id = s.id
    LEFT JOIN utenti u ON ms.operatore_id = u.id
    WHERE ms.peso_da_verificare_destino = 1 
    AND ms.stato_pesatura IN ('presunto', 'in_attesa')
    ORDER BY ms.data_movimento ASC, ms.data_creazione ASC
");

// Ensure we have an array
if (!$movimentiInAttesa) {
    $movimentiInAttesa = [];
}

// Calcola statistiche
$totaleMovimenti = count($movimentiInAttesa);
$movimentiUrgenti = array_filter($movimentiInAttesa, function($m) {
    return $m['giorni_trascorsi'] > 90;
});
$movimentiScaduti = array_filter($movimentiInAttesa, function($m) {
    return $m['giorni_trascorsi'] > 60;
});
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestione Pesature a Destino - <?= APP_NAME ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #6366f1;
            --primary-dark: #4f46e5;
            --primary-50: #eef2ff;
            --success-color: #10b981;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;
            --white: #ffffff;
            --shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--gray-50);
            color: var(--gray-800);
            line-height: 1.6;
        }

        /* Header */
        .segreteria-header {
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
            padding: 1rem 2rem;
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1400px;
            margin: 0 auto;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-color);
        }

        .page-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--gray-800);
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        /* Back Button */
        .back-button {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1.5rem;
            background: var(--gray-100);
            color: var(--gray-700);
            text-decoration: none;
            border-radius: 12px;
            border: 1px solid var(--gray-200);
            font-weight: 500;
            transition: all 0.3s ease;
            box-shadow: var(--shadow);
        }

        .back-button:hover {
            background: var(--primary-color);
            color: var(--white);
            border-color: var(--primary-color);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3);
            text-decoration: none;
        }

        /* Main Content */
        .main-content {
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
        }

        .dashboard-header {
            margin-bottom: 2rem;
        }

        .dashboard-title {
            font-size: 2rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .dashboard-subtitle {
            color: var(--gray-600);
            font-size: 1.125rem;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--white);
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-200);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .stat-card.urgent {
            border-left: 4px solid var(--danger-color);
        }

        .stat-card.warning {
            border-left: 4px solid var(--warning-color);
        }

        .stat-card.info {
            border-left: 4px solid var(--primary-color);
        }

        .stat-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--white);
        }

        .stat-icon.urgent {
            background: var(--danger-color);
        }

        .stat-icon.warning {
            background: var(--warning-color);
        }

        .stat-icon.info {
            background: var(--primary-color);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }

        .stat-label {
            color: var(--gray-600);
            font-size: 0.9rem;
        }

        /* Movimenti Table */
        .movimenti-container {
            background: var(--white);
            border-radius: 16px;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-200);
            overflow: hidden;
        }

        .table-header {
            background: var(--gray-50);
            padding: 1.5rem 2rem;
            border-bottom: 1px solid var(--gray-200);
        }

        .table-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }

        .table-subtitle {
            color: var(--gray-600);
            font-size: 0.9rem;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .table-modern {
            width: 100%;
            border-collapse: collapse;
        }

        .table-modern th {
            background: var(--gray-50);
            padding: 1rem 1.5rem;
            text-align: left;
            font-weight: 600;
            color: var(--gray-700);
            border-bottom: 1px solid var(--gray-200);
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .table-modern td {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--gray-100);
            vertical-align: middle;
        }

        .table-modern tbody tr:hover {
            background: var(--gray-50);
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .status-badge.urgent {
            background: #fef2f2;
            color: var(--danger-color);
            border: 1px solid #fecaca;
        }

        .status-badge.warning {
            background: #fffbeb;
            color: var(--warning-color);
            border: 1px solid #fed7aa;
        }

        .status-badge.info {
            background: var(--primary-50);
            color: var(--primary-color);
            border: 1px solid #c7d2fe;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: var(--primary-color);
            color: var(--white);
            text-decoration: none;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 500;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
        }

        .btn-action:hover {
            background: var(--primary-dark);
            color: var(--white);
            text-decoration: none;
            transform: translateY(-1px);
        }

        /* Modal Styles */
        .modal-modern .modal-content {
            border-radius: 16px;
            border: none;
            box-shadow: var(--shadow-lg);
        }

        .modal-modern .modal-header {
            background: var(--gray-50);
            border-bottom: 1px solid var(--gray-200);
            border-radius: 16px 16px 0 0;
            padding: 1.5rem 2rem;
        }

        .modal-modern .modal-title {
            font-weight: 600;
            color: var(--gray-800);
        }

        .modal-modern .modal-body {
            padding: 2rem;
        }

        .modal-modern .modal-footer {
            background: var(--gray-50);
            border-top: 1px solid var(--gray-200);
            border-radius: 0 0 16px 16px;
            padding: 1.5rem 2rem;
        }

        .form-group-modern {
            margin-bottom: 1.5rem;
        }

        .form-label-modern {
            display: block;
            font-weight: 500;
            color: var(--gray-700);
            margin-bottom: 0.5rem;
        }

        .form-control-modern {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid var(--gray-200);
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-control-modern:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }

        .btn-modern {
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
        }

        .btn-primary-modern {
            background: var(--primary-color);
            color: var(--white);
        }

        .btn-primary-modern:hover {
            background: var(--primary-dark);
        }

        .btn-secondary-modern {
            background: var(--gray-200);
            color: var(--gray-700);
        }

        .btn-secondary-modern:hover {
            background: var(--gray-300);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: var(--gray-500);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
            color: var(--gray-600);
        }

        .empty-state p {
            font-size: 1rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .table-modern th,
            .table-modern td {
                padding: 0.75rem;
                font-size: 0.9rem;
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
                    <i class="fas fa-balance-scale"></i>
                    <span><?= APP_NAME ?></span>
                </div>
                <div class="page-title">Gestione Pesature a Destino</div>
            </div>
            
            <div class="header-right">
                <a href="documenti_fir.php" class="back-button me-2">
                    <i class="fas fa-file-pdf"></i>
                    <span>Documenti FIR</span>
                </a>
                <a href="<?php echo ($_SESSION['ruolo'] ?? '') === 'operatore' ? 'dashboard_operatore.php' : 'dashboard_segreteria.php'; ?>" class="back-button">
                    <i class="fas fa-arrow-left"></i>
                    <span>Torna alla Dashboard</span>
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Dashboard Header -->
        <div class="dashboard-header">
            <h1 class="dashboard-title">
                <i class="fas fa-balance-scale"></i>
                Gestione Pesature a Destino
            </h1>
            <p class="dashboard-subtitle">
                Monitoraggio e gestione dei movimenti in attesa di conferma peso effettivo
            </p>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card info">
                <div class="stat-header">
                    <div class="stat-icon info">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                <div class="stat-number"><?= $totaleMovimenti ?></div>
                <div class="stat-label">Movimenti in Attesa</div>
            </div>
            
            <div class="stat-card warning">
                <div class="stat-header">
                    <div class="stat-icon warning">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                </div>
                <div class="stat-number"><?= count($movimentiScaduti) ?></div>
                <div class="stat-label">Oltre 60 Giorni</div>
            </div>
            
            <div class="stat-card urgent">
                <div class="stat-header">
                    <div class="stat-icon urgent">
                        <i class="fas fa-exclamation-circle"></i>
                    </div>
                </div>
                <div class="stat-number"><?= count($movimentiUrgenti) ?></div>
                <div class="stat-label">Oltre 90 Giorni</div>
            </div>
        </div>

        <!-- Movimenti Table -->
        <div class="movimenti-container">
            <div class="table-header">
                <h2 class="table-title">Movimenti in Attesa di Peso Effettivo</h2>
                <p class="table-subtitle">
                    Elenco dei movimenti che richiedono la verifica del peso a destino
                </p>
            </div>
            
            <?php if (empty($movimentiInAttesa)): ?>
                <div class="empty-state">
                    <i class="fas fa-check-circle"></i>
                    <h3>Nessun movimento in attesa</h3>
                    <p>Tutti i movimenti sono stati verificati o non ci sono pesature da confermare.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table-modern">
                        <thead>
                            <tr>
                                <th>Data Movimento</th>
                                <th>Serbatoio</th>
                                <th>Codice CER</th>
                                <th>Quantità</th>
                                <th>Peso Presunto</th>
                                <th>Ente</th>
                                <th>Formulario</th>
                                <th>Giorni Trascorsi</th>
                                <th>Stato</th>
                                <th>Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($movimentiInAttesa as $movimento): ?>
                                <?php
                                $statusClass = 'info';
                                $statusText = 'In Attesa';
                                $statusIcon = 'clock';
                                
                                if ($movimento['giorni_trascorsi'] > 90) {
                                    $statusClass = 'urgent';
                                    $statusText = 'URGENTE';
                                    $statusIcon = 'exclamation-circle';
                                } elseif ($movimento['giorni_trascorsi'] > 60) {
                                    $statusClass = 'warning';
                                    $statusText = 'SCADUTO';
                                    $statusIcon = 'exclamation-triangle';
                                }
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= date('d/m/Y', strtotime($movimento['data_movimento'])) ?></strong>
                                    </td>
                                    <td>
                                        <div>
                                            <strong><?= htmlspecialchars($movimento['serbatoio_nome']) ?></strong>
                                            <br>
                                            <small class="text-muted"><?= htmlspecialchars($movimento['unita_misura']) ?></small>
                                        </div>
                                    </td>
                                    <td>
                                        <code><?= htmlspecialchars($movimento['codice_cer'] ?? 'N/A') ?></code>
                                    </td>
                                    <td>
                                        <strong><?= number_format($movimento['quantita'], 2) ?></strong>
                                        <small class="text-muted"><?= htmlspecialchars($movimento['unita_misura']) ?></small>
                                    </td>
                                    <td>
                                        <strong><?= $movimento['peso_presunto'] ? number_format($movimento['peso_presunto'], 2) . ' kg' : 'N/A' ?></strong>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($movimento['ente_svuotamento'] ?? 'N/A') ?>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($movimento['numero_formulario'] ?? 'N/A') ?>
                                    </td>
                                    <td>
                                        <strong><?= $movimento['giorni_trascorsi'] ?></strong> giorni
                                    </td>
                                    <td>
                                        <span class="status-badge <?= $statusClass ?>">
                                            <i class="fas fa-<?= $statusIcon ?>"></i>
                                            <?= $statusText ?>
                                        </span>
                                    </td>
                                    <td>
                                        <button class="btn-action" onclick="inserisciPesoEffettivo(<?= $movimento['id'] ?>)">
                                            <i class="fas fa-edit"></i>
                                            Inserisci Peso
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal: Inserisci Peso Effettivo -->
    <div class="modal fade modal-modern" id="pesoEffettivoModal" tabindex="-1" aria-labelledby="peso-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="peso-modal-title">
                        <i class="fas fa-weight"></i>
                        Inserisci Peso Effettivo
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                
                <form id="pesoEffettivoForm">
                    <div class="modal-body">
                        <input type="hidden" id="movimento-id" name="movimento_id">
                        
                        <div class="form-group-modern">
                            <label for="peso-effettivo" class="form-label-modern">
                                <i class="fas fa-weight-hanging"></i>
                                Peso Effettivo (kg) *
                            </label>
                            <input type="number" class="form-control-modern" id="peso-effettivo" name="peso_effettivo_kg" step="0.1" min="0.1" required>
                        </div>
                        
                        <div class="form-group-modern">
                            <label for="data-pesatura" class="form-label-modern">
                                <i class="fas fa-calendar-alt"></i>
                                Data Pesatura Effettiva *
                            </label>
                            <input type="date" class="form-control-modern" id="data-pesatura" name="data_pesatura_effettiva" required>
                        </div>
                        
                        <div class="form-group-modern">
                            <label for="data-ricezione-fir" class="form-label-modern">
                                <i class="fas fa-calendar-check"></i>
                                Data Ricezione FIR
                            </label>
                            <input type="date" class="form-control-modern" id="data-ricezione-fir" name="data_ricezione_fir">
                        </div>
                        
                        <div class="form-group-modern">
                            <label for="fir-finale" class="form-label-modern">
                                <i class="fas fa-file-upload"></i>
                                FIR Finale (PDF/Immagine)
                            </label>
                            <input type="file" class="form-control-modern" id="fir-finale" name="file_fir_finale" accept=".pdf,.jpg,.jpeg,.png">
                        </div>
                        
                        <div class="form-group-modern">
                            <label for="annotazioni" class="form-label-modern">
                                <i class="fas fa-comment"></i>
                                Annotazioni
                            </label>
                            <textarea class="form-control-modern" id="annotazioni" name="annotazioni_peso" rows="3" placeholder="Note sulla pesatura, differenze di peso, motivi..."></textarea>
                        </div>
                    </div>
                    
                    <div class="modal-footer">
                        <button type="button" class="btn-modern btn-secondary-modern" data-bs-dismiss="modal">
                            <i class="fas fa-times"></i>
                            Annulla
                        </button>
                        <button type="submit" class="btn-modern btn-primary-modern">
                            <i class="fas fa-save"></i>
                            Conferma Peso
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Imposta data odierna come default
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('data-pesatura').value = today;
        });

        // Funzione per aprire modal peso effettivo
        function inserisciPesoEffettivo(movimentoId) {
            document.getElementById('movimento-id').value = movimentoId;
            const modal = new bootstrap.Modal(document.getElementById('pesoEffettivoModal'));
            modal.show();
        }

        // Gestione form peso effettivo
        document.getElementById('pesoEffettivoForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            formData.append('action', 'conferma_peso_effettivo');
            
            // Disabilita il pulsante durante l'invio
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Elaborazione...';
            submitBtn.disabled = true;
            
            fetch('pesature_destino_ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Peso effettivo confermato con successo!');
                    location.reload();
                } else {
                    alert('Errore: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Errore:', error);
                alert('Si è verificato un errore durante l\'elaborazione.');
            })
            .finally(() => {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            });
        });
    </script>
</body>
</html> 