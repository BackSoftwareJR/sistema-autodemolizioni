<?php
/**
 * Dashboard Registro di Carico e Scarico
 * Dashboard dedicata per la segretaria per gestire il registro dei materiali
 */

// Include header
require_once '../templates/header.php';

// Require login
require_login();

// Check if user has access (admin or segreteria)
if (!in_array($_SESSION['ruolo'], ['amministratore', 'segreteria'])) {
    set_flash_message('danger', 'Accesso non autorizzato.');
    redirect('dashboard.php');
}

// Handle AJAX requests
if (isset($_POST['ajax']) && $_POST['ajax'] == '1') {
    header('Content-Type: application/json');
    
    if ($_POST['action'] == 'get_weekly_summary') {
        $startDate = $_POST['start_date'] ?? date('Y-m-d', strtotime('monday this week'));
        $endDate = $_POST['end_date'] ?? date('Y-m-d', strtotime('sunday this week'));
        
        // Get weekly movements summary
        $movements = db_get_rows("
            SELECT 
                mm.id,
                mm.data_movimento,
                mm.quantita,
                mm.note,
                m.nome as materiale_nome,
                m.categoria,
                m.unita_misura,
                v.targa,
                v.marca,
                v.modello,
                u.nome as operatore_nome,
                u.cognome as operatore_cognome
            FROM movimenti_materiali mm
            LEFT JOIN materiali m ON mm.materiale_id = m.id
            LEFT JOIN veicoli v ON mm.veicolo_id = v.id
            LEFT JOIN utenti u ON mm.operatore_id = u.id
            WHERE mm.data_movimento BETWEEN ? AND ?
            AND mm.tipo_movimento = 'entrata'
            ORDER BY mm.data_movimento DESC, mm.data_creazione DESC
        ", [$startDate, $endDate], 'ss');
        
        // Get tank movements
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
                v.marca,
                v.modello,
                u.nome as operatore_nome,
                u.cognome as operatore_cognome
            FROM movimenti_serbatoi ms
            LEFT JOIN serbatoi s ON ms.serbatoio_id = s.id
            LEFT JOIN veicoli v ON ms.veicolo_id = v.id
            LEFT JOIN utenti u ON ms.operatore_id = u.id
            WHERE ms.data_movimento BETWEEN ? AND ?
            AND ms.tipo_movimento = 'riempimento'
            ORDER BY ms.data_movimento DESC, ms.data_creazione DESC
        ", [$startDate, $endDate], 'ss');
        
        echo json_encode([
            'success' => true,
            'movements' => $movements,
            'tank_movements' => $tankMovements,
            'start_date' => $startDate,
            'end_date' => $endDate
        ]);
        exit;
    }
    
    if ($_POST['action'] == 'get_tanks_for_discharge') {
        // Get tanks that have content and CER codes
        $tanks = db_get_rows("
            SELECT 
                s.id,
                s.nome,
                s.tipo_fluido,
                s.livello_attuale,
                s.capacita_totale,
                s.unita_misura,
                s.codice_cer,
                s.soglia_allarme
            FROM serbatoi s
            WHERE s.livello_attuale > 0 
            AND s.codice_cer IS NOT NULL
            ORDER BY s.livello_attuale DESC
        ");
        
        echo json_encode([
            'success' => true,
            'tanks' => $tanks
        ]);
        exit;
    }
    
    if ($_POST['action'] == 'process_discharge') {
        $tankId = $_POST['tank_id'] ?? 0;
        $quantity = $_POST['quantity'] ?? 0;
        $notes = $_POST['notes'] ?? '';
        $dischargeDate = $_POST['discharge_date'] ?? date('Y-m-d');
        
        if (!$tankId || $quantity <= 0) {
            echo json_encode(['success' => false, 'message' => 'Dati mancanti o non validi']);
            exit;
        }
        
        // Get tank info
        $tank = db_get_row("SELECT * FROM serbatoi WHERE id = ?", [$tankId], 'i');
        if (!$tank) {
            echo json_encode(['success' => false, 'message' => 'Serbatoio non trovato']);
            exit;
        }
        
        if ($tank['livello_attuale'] < $quantity) {
            echo json_encode(['success' => false, 'message' => 'Quantità di scarico superiore al livello disponibile']);
            exit;
        }
        
        // Start transaction
        $conn = db_connect();
        mysqli_begin_transaction($conn);
        
        try {
            // 1. Update tank level
            $newLevel = $tank['livello_attuale'] - $quantity;
            $updateTank = mysqli_prepare($conn, "
                UPDATE serbatoi 
                SET livello_attuale = ?, data_ultima_misurazione = ?, data_modifica = NOW()
                WHERE id = ?
            ");
            mysqli_stmt_bind_param($updateTank, 'ddi', $newLevel, $dischargeDate, $tankId);
            mysqli_stmt_execute($updateTank);
            
            // 2. Record tank movement
            $insertMovement = mysqli_prepare($conn, "
                INSERT INTO movimenti_serbatoi 
                (serbatoio_id, tipo_movimento, quantita, data_movimento, operatore_id, note)
                VALUES (?, 'svuotamento', ?, ?, ?, ?)
            ");
            mysqli_stmt_bind_param($insertMovement, 'idsis', $tankId, $quantity, $dischargeDate, $_SESSION['user_id'], $notes);
            mysqli_stmt_execute($insertMovement);
            
            // 3. Create CER discharge movement
            $insertCerMovement = mysqli_prepare($conn, "
                INSERT INTO movimenti_cer 
                (codice_cer, tipo_movimento, quantita, data_movimento, operatore_id, note, serbatoio_id)
                VALUES (?, 'scarico', ?, ?, ?, ?, ?)
            ");
            mysqli_stmt_bind_param($insertCerMovement, 'sdsisi', $tank['codice_cer'], $quantity, $dischargeDate, $_SESSION['user_id'], $notes, $tankId);
            mysqli_stmt_execute($insertCerMovement);
            
            // 4. Log the action
            log_action('tank_discharge', "Scarico serbatoio {$tank['nome']}: $quantity {$tank['unita_misura']}", $_SESSION['user_id']);
            
            mysqli_commit($conn);
            
            echo json_encode([
                'success' => true, 
                'message' => "Scarico registrato con successo: $quantity {$tank['unita_misura']} dal serbatoio {$tank['nome']}",
                'new_level' => $newLevel
            ]);
            
        } catch (Exception $e) {
            mysqli_rollback($conn);
            echo json_encode(['success' => false, 'message' => 'Errore durante lo scarico: ' . $e->getMessage()]);
        }
        
        exit;
    }
    
    if ($_POST['action'] == 'export_weekly_register') {
        $startDate = $_POST['start_date'] ?? date('Y-m-d', strtotime('monday this week'));
        $endDate = $_POST['end_date'] ?? date('Y-m-d', strtotime('sunday this week'));
        
        // Mark as exported in the system
        log_action('weekly_register_exported', "Registro esportato per periodo: $startDate - $endDate", $_SESSION['user_id']);
        
        echo json_encode([
            'success' => true,
            'message' => 'Registro esportato con successo'
        ]);
        exit;
    }
    
    echo json_encode(['success' => false, 'message' => 'Azione non riconosciuta']);
    exit;
}

// Get current week dates
$currentWeekStart = date('Y-m-d', strtotime('monday this week'));
$currentWeekEnd = date('Y-m-d', strtotime('sunday this week'));

// Get completed bonifiche for current week
$bonificheDellSettimana = db_get_rows("
    SELECT 
        b.id,
        b.data_bonifica,
        b.stato_bonifica,
        b.note_aggiuntive,
        v.targa,
        v.telaio,
        v.marca,
        v.modello,
        v.proprietario,
        u.nome as operatore_nome,
        u.cognome as operatore_cognome
    FROM bonifiche b
    LEFT JOIN veicoli v ON b.veicolo_id = v.id
    LEFT JOIN utenti u ON b.operatore_id = u.id
    WHERE b.stato_bonifica = 'Completata'
    AND b.data_bonifica BETWEEN ? AND ?
    ORDER BY b.data_bonifica DESC
", [$currentWeekStart, $currentWeekEnd], 'ss');

// Get weekly statistics
$stats = db_get_row("
    SELECT 
        COUNT(DISTINCT mm.veicolo_id) as veicoli_bonificati,
        COUNT(mm.id) as movimenti_materiali,
        SUM(CASE WHEN m.categoria = 'altro' AND m.unita_misura = 'lt' THEN mm.quantita ELSE 0 END) as litri_fluidi,
        SUM(CASE WHEN m.categoria = 'elettronica' THEN mm.quantita ELSE 0 END) as batterie,
        SUM(CASE WHEN m.categoria = 'gomma' THEN mm.quantita ELSE 0 END) as pneumatici
    FROM movimenti_materiali mm
    LEFT JOIN materiali m ON mm.materiale_id = m.id
    WHERE mm.data_movimento BETWEEN ? AND ?
    AND mm.tipo_movimento = 'entrata'
", [$currentWeekStart, $currentWeekEnd], 'ss');

// Get tank levels
$tankLevels = db_get_rows("
    SELECT 
        id,
        nome,
        tipo_fluido,
        livello_attuale,
        capacita_totale,
        unita_misura,
        soglia_allarme,
        codice_cer,
        data_ultima_misurazione
    FROM serbatoi
    ORDER BY nome
");

// Get discharge statistics
$dischargeStats = db_get_row("
    SELECT 
        COUNT(*) as scarichi_totali,
        SUM(quantita) as quantita_scaricata
    FROM movimenti_serbatoi 
    WHERE tipo_movimento = 'svuotamento' 
    AND data_movimento BETWEEN ? AND ?
", [$currentWeekStart, $currentWeekEnd], 'ss');
?>

<style>
/* Apple-style Dashboard */
.dashboard-header {
    background: linear-gradient(135deg, #34C759, #30B34D);
    color: white;
    padding: 2rem;
    border-radius: 16px;
    margin-bottom: 2rem;
}

.stat-card {
    background: white;
    border-radius: 16px;
    padding: 1.5rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    border: none;
    transition: transform 0.2s ease;
}

.stat-card:hover {
    transform: translateY(-2px);
}

.stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    margin-bottom: 1rem;
}

.week-selector {
    background: white;
    border-radius: 12px;
    padding: 1rem;
    margin-bottom: 1.5rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.material-table {
    background: white;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.tank-gauge {
    width: 100%;
    height: 20px;
    background: #E5E5EA;
    border-radius: 10px;
    overflow: hidden;
    margin-top: 0.5rem;
}

.tank-fill {
    height: 100%;
    border-radius: 10px;
    transition: width 0.5s ease;
}

.tank-fill.normal { background: #34C759; }
.tank-fill.warning { background: #FF9500; }
.tank-fill.danger { background: #FF3B30; }

.export-section {
    background: #F2F2F7;
    border-radius: 16px;
    padding: 2rem;
    text-align: center;
    margin-top: 2rem;
}

.btn-export {
    background: #007AFF;
    color: white;
    border: none;
    border-radius: 12px;
    padding: 1rem 2rem;
    font-size: 17px;
    font-weight: 600;
    transition: all 0.2s ease;
}

.btn-export:hover {
    background: #0056CC;
    transform: translateY(-1px);
}

.discharge-section {
    background: linear-gradient(135deg, #FF6B6B, #FF5252);
    color: white;
    border-radius: 16px;
    padding: 2rem;
    margin-bottom: 2rem;
}

.btn-discharge {
    background: rgba(255,255,255,0.2);
    color: white;
    border: 2px solid rgba(255,255,255,0.3);
    border-radius: 12px;
    padding: 1rem 2rem;
    font-size: 17px;
    font-weight: 600;
    transition: all 0.2s ease;
}

.btn-discharge:hover {
    background: rgba(255,255,255,0.3);
    border-color: rgba(255,255,255,0.5);
    transform: translateY(-1px);
}

.tank-discharge-item {
    background: white;
    border-radius: 12px;
    padding: 1rem;
    margin-bottom: 1rem;
    border-left: 4px solid #FF6B6B;
    transition: all 0.2s ease;
}

.tank-discharge-item:hover {
    transform: translateX(4px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.tank-discharge-item .tank-name {
    font-weight: 600;
    color: #333;
    margin-bottom: 0.5rem;
}

.tank-discharge-item .tank-details {
    font-size: 0.9rem;
    color: #666;
}

.tank-discharge-item .tank-level {
    font-weight: 600;
    color: #FF6B6B;
}

@media (max-width: 768px) {
    .dashboard-header {
        padding: 1rem;
        text-align: center;
    }
    
    .stat-card {
        margin-bottom: 1rem;
    }
}
</style>

<div class="container-fluid">
    <!-- Dashboard Header -->
    <div class="dashboard-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="h2 mb-2">📋 Registro di Carico e Scarico</h1>
                <p class="mb-0 opacity-90">Dashboard per la gestione settimanale del registro materiali</p>
            </div>
            <div class="col-md-4 text-md-end">
                <div class="d-flex flex-column align-items-md-end">
                    <div class="small opacity-75">Settimana corrente</div>
                    <div class="h5 mb-0"><?= date('d/m', strtotime($currentWeekStart)) ?> - <?= date('d/m/Y', strtotime($currentWeekEnd)) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Discharge Section -->
    <div class="discharge-section">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h3 class="mb-2">🚛 Gestione Scarichi Serbatoi</h3>
                <p class="mb-0 opacity-90">Gestisci gli scarichi dei serbatoi con codici CER per il trasporto e smaltimento</p>
            </div>
            <div class="col-md-4 text-md-end">
                <button id="open-discharge-modal" class="btn-discharge">
                    <i class="fas fa-truck me-2"></i>Nuovo Scarico
                </button>
            </div>
        </div>
    </div>

    <!-- Weekly Statistics -->
    <div class="row mb-4">
        <div class="col-md-2 col-6 mb-3">
            <div class="stat-card text-center">
                <div class="stat-icon bg-primary text-white mx-auto">🚗</div>
                <div class="h4 mb-1"><?= $stats['veicoli_bonificati'] ?? 0 ?></div>
                <div class="small text-muted">Veicoli Bonificati</div>
            </div>
        </div>
        <div class="col-md-2 col-6 mb-3">
            <div class="stat-card text-center">
                <div class="stat-icon bg-info text-white mx-auto">📦</div>
                <div class="h4 mb-1"><?= $stats['movimenti_materiali'] ?? 0 ?></div>
                <div class="small text-muted">Movimenti</div>
            </div>
        </div>
        <div class="col-md-2 col-6 mb-3">
            <div class="stat-card text-center">
                <div class="stat-icon bg-warning text-white mx-auto">🛢️</div>
                <div class="h4 mb-1"><?= number_format($stats['litri_fluidi'] ?? 0, 1) ?></div>
                <div class="small text-muted">Litri Fluidi</div>
            </div>
        </div>
        <div class="col-md-2 col-6 mb-3">
            <div class="stat-card text-center">
                <div class="stat-icon bg-danger text-white mx-auto">🔋</div>
                <div class="h4 mb-1"><?= $stats['batterie'] ?? 0 ?></div>
                <div class="small text-muted">Batterie</div>
            </div>
        </div>
        <div class="col-md-2 col-6 mb-3">
            <div class="stat-card text-center">
                <div class="stat-icon bg-dark text-white mx-auto">🛞</div>
                <div class="h4 mb-1"><?= $stats['pneumatici'] ?? 0 ?></div>
                <div class="small text-muted">Pneumatici</div>
            </div>
        </div>
        <div class="col-md-2 col-6 mb-3">
            <div class="stat-card text-center">
                <div class="stat-icon bg-success text-white mx-auto">✅</div>
                <div class="h4 mb-1"><?= count($bonificheDellSettimana) ?></div>
                <div class="small text-muted">Bonifiche Complete</div>
            </div>
        </div>
    </div>

    <!-- Discharge Statistics -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card text-center">
                <div class="stat-icon bg-danger text-white mx-auto">🚛</div>
                <div class="h4 mb-1"><?= $dischargeStats['scarichi_totali'] ?? 0 ?></div>
                <div class="small text-muted">Scarichi Settimana</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card text-center">
                <div class="stat-icon bg-warning text-white mx-auto">📊</div>
                <div class="h4 mb-1"><?= number_format($dischargeStats['quantita_scaricata'] ?? 0, 1) ?></div>
                <div class="small text-muted">Quantità Scaricata</div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="stat-card">
                <h6 class="mb-2">📋 Prossimi Scarichi Necessari</h6>
                <div id="discharge-alerts">
                    <!-- Will be populated by AJAX -->
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Main Content -->
        <div class="col-lg-8">
            <!-- Week Selector -->
            <div class="week-selector">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <h5 class="mb-0">Seleziona Settimana</h5>
                        <small class="text-muted">Visualizza i dati per una settimana specifica</small>
                    </div>
                    <div class="col-md-6">
                        <div class="row">
                            <div class="col-6">
                                <input type="date" id="start-date" class="form-control" value="<?= $currentWeekStart ?>">
                            </div>
                            <div class="col-6">
                                <input type="date" id="end-date" class="form-control" value="<?= $currentWeekEnd ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bonifiche della Settimana -->
            <div class="material-table mb-4">
                <div class="card-header bg-light border-0 p-3">
                    <h5 class="mb-0">🔧 Bonifiche Completate</h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Data</th>
                                <th>Veicolo</th>
                                <th>Proprietario</th>
                                <th>Operatore</th>
                                <th>Stato</th>
                                <th>Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($bonificheDellSettimana)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        Nessuna bonifica completata in questa settimana
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($bonificheDellSettimana as $bonifica): ?>
                                    <tr>
                                        <td><?= date('d/m/Y', strtotime($bonifica['data_bonifica'])) ?></td>
                                        <td>
                                            <div class="fw-bold"><?= htmlspecialchars($bonifica['targa']) ?></div>
                                            <small class="text-muted"><?= htmlspecialchars($bonifica['marca'] . ' ' . $bonifica['modello']) ?></small>
                                        </td>
                                        <td><?= htmlspecialchars($bonifica['proprietario']) ?></td>
                                        <td><?= htmlspecialchars($bonifica['operatore_nome'] . ' ' . $bonifica['operatore_cognome']) ?></td>
                                        <td>
                                            <span class="badge bg-success">Completata</span>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-outline-primary view-details" data-bonifica-id="<?= $bonifica['id'] ?>">
                                                <i class="fas fa-eye"></i> Dettagli
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Weekly Movements -->
            <div class="material-table">
                <div class="card-header bg-light border-0 p-3">
                    <h5 class="mb-0">📦 Movimenti Materiali della Settimana</h5>
                </div>
                <div id="movements-table">
                    <!-- Will be populated by AJAX -->
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <div class="col-lg-4">
            <!-- Tank Levels -->
            <div class="material-table mb-4">
                <div class="card-header bg-light border-0 p-3">
                    <h5 class="mb-0">⛽ Livelli Serbatoi</h5>
                </div>
                <div class="card-body">
                    <?php foreach ($tankLevels as $tank): ?>
                        <?php
                        $percentage = ($tank['capacita_totale'] > 0) ? ($tank['livello_attuale'] / $tank['capacita_totale']) * 100 : 0;
                        $alertLevel = 'normal';
                        if ($tank['soglia_allarme'] && $tank['livello_attuale'] > $tank['soglia_allarme']) {
                            $alertLevel = 'danger';
                        } elseif ($percentage > 80) {
                            $alertLevel = 'warning';
                        }
                        ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <h6 class="mb-1"><?= htmlspecialchars($tank['nome']) ?></h6>
                                <small class="text-muted"><?= number_format($tank['livello_attuale'], 1) ?>/<?= number_format($tank['capacita_totale'], 1) ?> <?= $tank['unita_misura'] ?></small>
                            </div>
                            <div class="tank-gauge">
                                <div class="tank-fill <?= $alertLevel ?>" style="width: <?= min($percentage, 100) ?>%"></div>
                            </div>
                            <small class="text-muted"><?= number_format($percentage, 1) ?>% pieno</small>
                            <?php if (!empty($tank['codice_cer'])): ?>
                            <br><small class="text-info">CER: <?= htmlspecialchars($tank['codice_cer']) ?></small>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Export Section -->
            <div class="export-section">
                <h5 class="mb-3">📄 Esporta Registro</h5>
                <p class="text-muted mb-3">
                    Genera il registro settimanale in formato PDF per l'archiviazione ufficiale.
                </p>
                <button id="export-register" class="btn-export">
                    <i class="fas fa-download me-2"></i>Esporta Registro PDF
                </button>
                <div class="mt-3">
                    <small class="text-muted">
                        Ultimo export: Non disponibile
                    </small>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Discharge Modal -->
<div class="modal fade" id="dischargeModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">🚛 Nuovo Scarico Serbatoio</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="discharge-tanks-list">
                    <!-- Will be populated by AJAX -->
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Discharge Form Modal -->
<div class="modal fade" id="dischargeFormModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">📝 Dettagli Scarico</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="discharge-form">
                    <input type="hidden" id="discharge-tank-id">
                    
                    <div class="mb-3">
                        <label class="form-label">Serbatoio</label>
                        <input type="text" id="discharge-tank-name" class="form-control" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Codice CER</label>
                        <input type="text" id="discharge-cer-code" class="form-control" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Livello Attuale</label>
                        <input type="text" id="discharge-current-level" class="form-control" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Quantità da Scaricare *</label>
                        <div class="input-group">
                            <input type="number" id="discharge-quantity" class="form-control" step="0.1" min="0.1" required>
                            <span class="input-group-text" id="discharge-unit"></span>
                        </div>
                        <div class="form-text">Inserisci la quantità da scaricare</div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Data Scarico</label>
                        <input type="date" id="discharge-date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Note</label>
                        <textarea id="discharge-notes" class="form-control" rows="3" placeholder="Note aggiuntive sullo scarico..."></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annulla</button>
                <button type="button" class="btn btn-danger" id="confirm-discharge">
                    <i class="fas fa-truck me-2"></i>Conferma Scarico
                </button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    let currentStartDate = '<?= $currentWeekStart ?>';
    let currentEndDate = '<?= $currentWeekEnd ?>';
    
    // Load initial movements
    loadWeeklyMovements();
    loadDischargeAlerts();
    
    // Date change handlers
    $('#start-date, #end-date').on('change', function() {
        currentStartDate = $('#start-date').val();
        currentEndDate = $('#end-date').val();
        loadWeeklyMovements();
    });
    
    function loadWeeklyMovements() {
        $.post(window.location.href, {
            ajax: 1,
            action: 'get_weekly_summary',
            start_date: currentStartDate,
            end_date: currentEndDate
        }, function(response) {
            if (response.success) {
                displayMovements(response.movements, response.tank_movements);
            }
        }, 'json');
    }
    
    function loadDischargeAlerts() {
        // Get tanks that need discharge
        $.post(window.location.href, {
            ajax: 1,
            action: 'get_tanks_for_discharge'
        }, function(response) {
            if (response.success) {
                displayDischargeAlerts(response.tanks);
            }
        }, 'json');
    }
    
    function displayDischargeAlerts(tanks) {
        let html = '';
        
        if (tanks.length === 0) {
            html = '<div class="text-muted small">Nessun serbatoio da scaricare</div>';
        } else {
            tanks.forEach(tank => {
                const percentage = (tank.livello_attuale / tank.capacita_totale) * 100;
                const alertClass = percentage > 80 ? 'text-danger' : 'text-warning';
                
                html += `
                    <div class="tank-discharge-item">
                        <div class="tank-name">${tank.nome}</div>
                        <div class="tank-details">
                            CER: ${tank.codice_cer} • ${tank.livello_attuale} ${tank.unita_misura} disponibili
                        </div>
                        <div class="tank-level ${alertClass}">
                            ${percentage.toFixed(1)}% pieno
                        </div>
                    </div>
                `;
            });
        }
        
        $('#discharge-alerts').html(html);
    }
    
    function displayMovements(movements, tankMovements) {
        let html = '<div class="table-responsive"><table class="table table-hover mb-0">';
        html += '<thead class="table-light"><tr>';
        html += '<th>Data</th><th>Materiale</th><th>Quantità</th><th>Veicolo</th><th>Operatore</th><th>Note</th>';
        html += '</tr></thead><tbody>';
        
        if (movements.length === 0 && tankMovements.length === 0) {
            html += '<tr><td colspan="6" class="text-center text-muted py-4">Nessun movimento registrato nel periodo selezionato</td></tr>';
        } else {
            // Combine and sort movements
            let allMovements = [...movements, ...tankMovements];
            allMovements.sort((a, b) => new Date(b.data_movimento) - new Date(a.data_movimento));
            
            allMovements.forEach(movement => {
                const date = new Date(movement.data_movimento).toLocaleDateString('it-IT');
                const materialName = movement.materiale_nome || movement.serbatoio_nome;
                const quantity = `${movement.quantita} ${movement.unita_misura || 'lt'}`;
                const vehicle = movement.targa ? `${movement.targa} (${movement.marca} ${movement.modello})` : 'N/A';
                const operator = `${movement.operatore_nome} ${movement.operatore_cognome}`;
                const notes = movement.note || '';
                
                html += `<tr>
                    <td>${date}</td>
                    <td>${materialName}</td>
                    <td>${quantity}</td>
                    <td><small>${vehicle}</small></td>
                    <td><small>${operator}</small></td>
                    <td><small class="text-muted">${notes}</small></td>
                </tr>`;
            });
        }
        
        html += '</tbody></table></div>';
        $('#movements-table').html(html);
    }
    
    // Open discharge modal
    $('#open-discharge-modal').on('click', function() {
        $.post(window.location.href, {
            ajax: 1,
            action: 'get_tanks_for_discharge'
        }, function(response) {
            if (response.success) {
                displayDischargeTanks(response.tanks);
                $('#dischargeModal').modal('show');
            }
        }, 'json');
    });
    
    function displayDischargeTanks(tanks) {
        let html = '';
        
        if (tanks.length === 0) {
            html = '<div class="text-center text-muted py-4">Nessun serbatoio da scaricare</div>';
        } else {
            tanks.forEach(tank => {
                const percentage = (tank.livello_attuale / tank.capacita_totale) * 100;
                const alertClass = percentage > 80 ? 'border-danger' : 'border-warning';
                
                html += `
                    <div class="tank-discharge-item ${alertClass}">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <div class="tank-name">${tank.nome}</div>
                                <div class="tank-details">
                                    CER: ${tank.codice_cer} • ${tank.livello_attuale} ${tank.unita_misura} disponibili
                                </div>
                                <div class="tank-level">
                                    ${percentage.toFixed(1)}% pieno
                                </div>
                            </div>
                            <button class="btn btn-sm btn-danger discharge-tank-btn" data-tank='${JSON.stringify(tank)}'>
                                <i class="fas fa-truck me-1"></i>Scarica
                            </button>
                        </div>
                    </div>
                `;
            });
        }
        
        $('#discharge-tanks-list').html(html);
    }
    
    // Handle discharge tank selection
    $(document).on('click', '.discharge-tank-btn', function() {
        const tank = $(this).data('tank');
        
        $('#discharge-tank-id').val(tank.id);
        $('#discharge-tank-name').val(tank.nome);
        $('#discharge-cer-code').val(tank.codice_cer);
        $('#discharge-current-level').val(`${tank.livello_attuale} ${tank.unita_misura}`);
        $('#discharge-quantity').attr('max', tank.livello_attuale);
        $('#discharge-unit').text(tank.unita_misura);
        
        $('#dischargeModal').modal('hide');
        $('#dischargeFormModal').modal('show');
    });
    
    // Handle discharge confirmation
    $('#confirm-discharge').on('click', function() {
        const formData = {
            tank_id: $('#discharge-tank-id').val(),
            quantity: parseFloat($('#discharge-quantity').val()),
            notes: $('#discharge-notes').val(),
            discharge_date: $('#discharge-date').val()
        };
        
        if (!formData.quantity || formData.quantity <= 0) {
            alert('Inserisci una quantità valida');
            return;
        }
        
        $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Elaborando...');
        
        $.post(window.location.href, {
            ajax: 1,
            action: 'process_discharge',
            ...formData
        }, function(response) {
            if (response.success) {
                // Show success message
                alert(response.message);
                
                // Close modal and refresh data
                $('#dischargeFormModal').modal('hide');
                loadWeeklyMovements();
                loadDischargeAlerts();
                
                // Reset form
                $('#discharge-form')[0].reset();
                $('#discharge-date').val('<?= date('Y-m-d') ?>');
            } else {
                alert('Errore: ' + response.message);
            }
            
            $('#confirm-discharge').prop('disabled', false).html('<i class="fas fa-truck me-2"></i>Conferma Scarico');
        }, 'json');
    });
    
    // Export register
    $('#export-register').on('click', function() {
        $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Generando...');
        
        $.post(window.location.href, {
            ajax: 1,
            action: 'export_weekly_register',
            start_date: currentStartDate,
            end_date: currentEndDate
        }, function(response) {
            if (response.success) {
                // Generate PDF export URL
                const exportUrl = `export_registro_pdf.php?start=${currentStartDate}&end=${currentEndDate}`;
                window.open(exportUrl, '_blank');
                
                // Show success message
                const $btn = $('#export-register');
                $btn.html('<i class="fas fa-check me-2"></i>Esportato!').removeClass('btn-export').addClass('btn-success');
                
                setTimeout(() => {
                    $btn.prop('disabled', false).html('<i class="fas fa-download me-2"></i>Esporta Registro PDF')
                        .removeClass('btn-success').addClass('btn-export');
                }, 3000);
            }
        }, 'json');
    });
    
    // View details
    $('.view-details').on('click', function() {
        const bonificaId = $(this).data('bonifica-id');
        // TODO: Implement details modal
        alert('Funzionalità dettagli in sviluppo');
    });
    
    // Auto-refresh every 5 minutes
    setInterval(function() {
        loadWeeklyMovements();
        loadDischargeAlerts();
    }, 5 * 60 * 1000);
});
</script>

<?php
// Include footer
require_once '../templates/footer.php';
?> 