<?php
/**
 * Dashboard Admin - Gestione Codici CER
 * Interfaccia per amministratori per gestire i codici CER
 */

// Include header
require_once '../templates/header.php';

// Require login and admin role
require_login();
if ($_SESSION['ruolo'] !== 'amministratore') {
    set_flash_message('danger', 'Accesso non autorizzato.');
    redirect('dashboard.php');
}

// Check if CER tables exist
$hasCERTables = false;
try {
    $cerCheck = db_query("SHOW TABLES LIKE 'codici_cer'");
    $hasCERTables = ($cerCheck && mysqli_num_rows($cerCheck) > 0);
} catch (Exception $e) {
    // CER tables not yet created
}

if (!$hasCERTables) {
    ?>
    <div class="container mt-4">
        <div class="alert alert-warning">
            <h4>⚠️ Setup Database Richiesto</h4>
            <p>Per utilizzare il sistema Codici CER è necessario eseguire prima le query SQL per creare le tabelle.</p>
            <p>Esegui il contenuto del file <code>sql_codici_cer_completo.sql</code> in phpMyAdmin.</p>
            <a href="../pages/dashboard.php" class="btn btn-primary">Torna alla Dashboard</a>
        </div>
    </div>
    <?php
    require_once '../templates/footer.php';
    exit;
}

// Get CER codes statistics
$stats = [];
try {
    $stats['total_codes'] = db_get_row("SELECT COUNT(*) as count FROM codici_cer")['count'] ?? 0;
    $stats['active_codes'] = db_get_row("SELECT COUNT(*) as count FROM codici_cer WHERE attivo = TRUE")['count'] ?? 0;
    $stats['pericolosi'] = db_get_row("SELECT COUNT(*) as count FROM codici_cer WHERE categoria = 'pericoloso' AND attivo = TRUE")['count'] ?? 0;
    $stats['non_pericolosi'] = db_get_row("SELECT COUNT(*) as count FROM codici_cer WHERE categoria = 'non_pericoloso' AND attivo = TRUE")['count'] ?? 0;
    $stats['total_movements'] = db_get_row("SELECT COUNT(*) as count FROM movimenti_rifiuti")['count'] ?? 0;
    $stats['this_month_movements'] = db_get_row("SELECT COUNT(*) as count FROM movimenti_rifiuti WHERE MONTH(data_movimento) = MONTH(NOW()) AND YEAR(data_movimento) = YEAR(NOW())")['count'] ?? 0;
} catch (Exception $e) {
    $stats = array_fill_keys(['total_codes', 'active_codes', 'pericolosi', 'non_pericolosi', 'total_movements', 'this_month_movements'], 0);
}
?>

<div class="container-fluid py-4">
    
    <!-- Header -->
    <div class="admin-header">
        <div class="admin-header-content">
            <div class="admin-title">
                <h1>⚙️ Gestione Codici CER</h1>
                <p class="admin-subtitle">Amministrazione codici per classificazione rifiuti</p>
            </div>
            <div class="admin-actions">
                <button type="button" class="btn-admin btn-admin-primary" onclick="openAddCERModal()">
                    ➕ Nuovo Codice CER
                </button>
                <button type="button" class="btn-admin btn-admin-secondary" onclick="exportCERCodes()">
                    📊 Esporta
                </button>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="admin-tabs">
        <nav>
            <div class="nav nav-tabs" role="tablist">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#cer-tab">
                    📋 Codici CER
                </button>
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#enti-tab">
                    🏢 Ditte e Trasportatori
                </button>
            </div>
        </nav>
    </div>

    <!-- Tab Content -->
    <div class="tab-content">
        <!-- CER Codes Tab -->
        <div class="tab-pane active" id="cer-tab">
            <!-- Statistics Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">📋</div>
                    <div class="stat-content">
                        <div class="stat-value"><?= $stats['total_codes'] ?></div>
                        <div class="stat-label">Codici Totali</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">✅</div>
                    <div class="stat-content">
                        <div class="stat-value"><?= $stats['active_codes'] ?></div>
                        <div class="stat-label">Codici Attivi</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">⚠️</div>
                    <div class="stat-content">
                        <div class="stat-value"><?= $stats['pericolosi'] ?></div>
                        <div class="stat-label">Pericolosi</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">🟢</div>
                    <div class="stat-content">
                        <div class="stat-value"><?= $stats['non_pericolosi'] ?></div>
                        <div class="stat-label">Non Pericolosi</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">📦</div>
                    <div class="stat-content">
                        <div class="stat-value"><?= $stats['total_movements'] ?></div>
                        <div class="stat-label">Movimenti Totali</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">📅</div>
                    <div class="stat-content">
                        <div class="stat-value"><?= $stats['this_month_movements'] ?></div>
                        <div class="stat-label">Questo Mese</div>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="filters-section">
                <div class="filters-row">
                    <div class="filter-group">
                        <input type="text" 
                               id="cer-search" 
                               class="form-control" 
                               placeholder="🔍 Cerca codici CER o descrizioni...">
                    </div>
                    <div class="filter-group">
                        <select id="category-filter" class="form-select">
                            <option value="">Tutte le categorie</option>
                            <option value="pericoloso">Pericoloso</option>
                            <option value="non_pericoloso">Non Pericoloso</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <select id="status-filter" class="form-select">
                            <option value="">Tutti gli stati</option>
                            <option value="1">Attivo</option>
                            <option value="0">Disattivo</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <button type="button" class="btn-filter" onclick="clearFilters()">
                            🗑️ Pulisci
                        </button>
                    </div>
                </div>
            </div>

            <!-- CER Codes Table -->
            <div class="admin-table-container">
                <div class="table-header">
                    <h3>📋 Lista Codici CER</h3>
                    <div class="table-info">
                        <span id="table-count">0</span> codici trovati
                    </div>
                </div>
                
                <div class="table-wrapper">
                    <table class="admin-table" id="cer-table">
                        <thead>
                            <tr>
                                <th>Codice CER</th>
                                <th>Descrizione</th>
                                <th>Categoria</th>
                                <th>Unità</th>
                                <th>Giacenza</th>
                                <th>Movimenti</th>
                                <th>Stato</th>
                                <th>Azioni</th>
                            </tr>
                        </thead>
                        <tbody id="cer-table-body">
                            <!-- Populated via AJAX -->
                        </tbody>
                    </table>
                </div>
                
                <div class="table-loading" id="table-loading">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p>Caricamento codici CER...</p>
                </div>
            </div>
        </div>

        <!-- Enti Tab -->
        <div class="tab-pane" id="enti-tab">
            <!-- Enti Statistics -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">🏢</div>
                    <div class="stat-content">
                        <div class="stat-value" id="enti-total">0</div>
                        <div class="stat-label">Enti Totali</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">🚛</div>
                    <div class="stat-content">
                        <div class="stat-value" id="trasportatori-total">0</div>
                        <div class="stat-label">Trasportatori</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">🏭</div>
                    <div class="stat-content">
                        <div class="stat-value" id="destinazioni-total">0</div>
                        <div class="stat-label">Destinazioni</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">✅</div>
                    <div class="stat-content">
                        <div class="stat-value" id="enti-attivi">0</div>
                        <div class="stat-label">Enti Attivi</div>
                    </div>
                </div>
            </div>

            <!-- Enti Actions -->
            <div class="enti-actions mb-4">
                <button type="button" class="btn-admin btn-admin-primary" onclick="openAddEnteModal()">
                    ➕ Nuovo Ente
                </button>
                <button type="button" class="btn-admin btn-admin-secondary" onclick="exportEnti()">
                    📊 Esporta Enti
                </button>
            </div>

            <!-- Enti Table -->
            <div class="admin-table-container">
                <div class="table-header">
                    <h3>🏢 Gestione Enti e Trasportatori</h3>
                    <div class="table-info">
                        <span id="enti-table-count">0</span> enti trovati
                    </div>
                </div>
                
                <div class="table-wrapper">
                    <table class="admin-table" id="enti-table">
                        <thead>
                            <tr>
                                <th>Nome Ente</th>
                                <th>Tipo</th>
                                <th>Partita IVA</th>
                                <th>Telefono</th>
                                <th>Email</th>
                                <th>Autorizzazioni</th>
                                <th>Stato</th>
                                <th>Azioni</th>
                            </tr>
                        </thead>
                        <tbody id="enti-table-body">
                            <!-- Populated via AJAX -->
                        </tbody>
                    </table>
                </div>
                
                <div class="table-loading" id="enti-table-loading">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p>Caricamento enti...</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add/Edit CER Modal -->
<div class="modal fade" id="cerModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content admin-modal">
            <div class="modal-header">
                <h5 class="modal-title" id="cerModalTitle">Nuovo Codice CER</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="cerForm">
                    <input type="hidden" id="cer-id" name="cer_id">
                    
                    <div class="form-group">
                        <label for="cer-code" class="form-label">Codice CER *</label>
                        <input type="text" 
                               id="cer-code" 
                               name="codice" 
                               class="form-control" 
                               placeholder="es: 16.01.03"
                               required>
                        <div class="form-help">Formato: XX.XX.XX oppure XX.XX.XX.XX</div>
                    </div>
                    
                    <div class="form-group">
                        <label for="cer-description" class="form-label">Descrizione *</label>
                        <textarea id="cer-description" 
                                  name="descrizione" 
                                  class="form-control" 
                                  rows="3"
                                  placeholder="Descrizione completa del rifiuto..."
                                  required></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="cer-category" class="form-label">Categoria *</label>
                            <select id="cer-category" name="categoria" class="form-control" required>
                                <option value="non_pericoloso">🟢 Non Pericoloso</option>
                                <option value="pericoloso">⚠️ Pericoloso</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="cer-unit" class="form-label">Unità Misura *</label>
                            <select id="cer-unit" name="unita_misura" class="form-control" required>
                                <option value="kg">kg (chilogrammi)</option>
                                <option value="litri">litri</option>
                                <option value="pezzi">pezzi</option>
                                <option value="tonnellate">tonnellate</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="cer-notes" class="form-label">Note</label>
                        <textarea id="cer-notes" 
                                  name="note" 
                                  class="form-control" 
                                  rows="2"
                                  placeholder="Note aggiuntive (opzionale)..."></textarea>
                    </div>
                    
                    <div class="form-group" id="cer-active-group" style="display: none;">
                        <div class="form-check">
                            <input type="checkbox" id="cer-active" name="attivo" class="form-check-input" checked>
                            <label for="cer-active" class="form-check-label">Codice attivo</label>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-modal btn-modal-secondary" data-bs-dismiss="modal">
                    Annulla
                </button>
                <button type="button" class="btn-modal btn-modal-primary" onclick="saveCER()">
                    <span id="save-btn-text">Salva Codice</span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content admin-modal">
            <div class="modal-header">
                <h5 class="modal-title">Conferma Eliminazione</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="delete-confirmation">
                    <div class="delete-icon">🗑️</div>
                    <h6>Eliminare questo codice CER?</h6>
                    <p>Questa azione non può essere annullata. Se il codice ha movimenti registrati, verrà solo disattivato.</p>
                    <div class="delete-info">
                        <strong id="delete-cer-code"></strong><br>
                        <span id="delete-cer-description"></span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-modal btn-modal-secondary" data-bs-dismiss="modal">
                    Annulla
                </button>
                <button type="button" class="btn-modal btn-modal-danger" onclick="confirmDelete()">
                    Elimina
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Add/Edit Ente -->
<div class="modal fade" id="enteModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content admin-modal">
            <div class="modal-header">
                <h5 class="modal-title" id="enteModalTitle">Nuovo Ente</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="enteForm">
                    <input type="hidden" id="ente-id" name="ente_id">
                    
                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label for="ente-nome" class="form-label">Nome Ente *</label>
                            <input type="text" 
                                   id="ente-nome" 
                                   name="nome" 
                                   class="form-control" 
                                   placeholder="Nome completo dell'ente"
                                   required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="ente-tipo" class="form-label">Tipo *</label>
                            <select id="ente-tipo" name="tipo" class="form-select" required>
                                <option value="">Seleziona tipo...</option>
                                <option value="trasportatore">Trasportatore</option>
                                <option value="destinazione">Destinazione Finale</option>
                                <option value="generico">Ente Generico</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="ente-piva" class="form-label">Partita IVA</label>
                            <input type="text" 
                                   id="ente-piva" 
                                   name="partita_iva" 
                                   class="form-control" 
                                   placeholder="IT12345678901">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="ente-cf" class="form-label">Codice Fiscale</label>
                            <input type="text" 
                                   id="ente-cf" 
                                   name="codice_fiscale" 
                                   class="form-control" 
                                   placeholder="RSSMRA80A01H501U">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="ente-telefono" class="form-label">Telefono</label>
                            <input type="tel" 
                                   id="ente-telefono" 
                                   name="telefono" 
                                   class="form-control" 
                                   placeholder="+39 123 456 7890">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="ente-email" class="form-label">Email</label>
                            <input type="email" 
                                   id="ente-email" 
                                   name="email" 
                                   class="form-control" 
                                   placeholder="info@ente.it">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="ente-indirizzo" class="form-label">Indirizzo</label>
                            <input type="text" 
                                   id="ente-indirizzo" 
                                   name="indirizzo" 
                                   class="form-control" 
                                   placeholder="Via Roma 123">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="ente-cap" class="form-label">CAP</label>
                            <input type="text" 
                                   id="ente-cap" 
                                   name="cap" 
                                   class="form-control" 
                                   placeholder="12345">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="ente-citta" class="form-label">Città</label>
                            <input type="text" 
                                   id="ente-citta" 
                                   name="citta" 
                                   class="form-control" 
                                   placeholder="Milano">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="ente-autorizzazione" class="form-label">Numero Autorizzazione</label>
                            <input type="text" 
                                   id="ente-autorizzazione" 
                                   name="numero_autorizzazione" 
                                   class="form-control" 
                                   placeholder="AUT-001-2024">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="ente-certificato" class="form-label">Certificato Trasportatore</label>
                            <input type="text" 
                                   id="ente-certificato" 
                                   name="certificato_trasportatore" 
                                   class="form-control" 
                                   placeholder="Numero certificato">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="ente-note" class="form-label">Note</label>
                        <textarea id="ente-note" 
                                  name="note" 
                                  class="form-control" 
                                  rows="3"
                                  placeholder="Note aggiuntive sull'ente..."></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check">
                            <input type="checkbox" id="ente-attivo" name="attivo" class="form-check-input" checked>
                            <label for="ente-attivo" class="form-check-label">Ente Attivo</label>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-modal btn-modal-secondary" data-bs-dismiss="modal">
                    Annulla
                </button>
                <button type="button" class="btn-modal btn-modal-primary" onclick="saveEnte()">
                    <span id="save-ente-btn-text">Salva Ente</span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Delete Ente -->
<div class="modal fade" id="deleteEnteModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content admin-modal">
            <div class="modal-header">
                <h5 class="modal-title">Conferma Eliminazione</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="delete-confirmation">
                    <div class="delete-icon">🗑️</div>
                    <h6>Eliminare questo ente?</h6>
                    <p>Questa azione non può essere annullata. Se l'ente ha movimenti registrati, verrà solo disattivato.</p>
                    <div class="delete-info">
                        <strong id="delete-ente-nome"></strong><br>
                        <span id="delete-ente-tipo"></span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-modal btn-modal-secondary" data-bs-dismiss="modal">
                    Annulla
                </button>
                <button type="button" class="btn-modal btn-modal-danger" onclick="confirmDeleteEnte()">
                    Elimina
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Include CSS -->
<style>
/* Admin Dashboard Styles */
:root {
    --primary-blue: #007AFF;
    --primary-green: #34C759;
    --primary-red: #FF3B30;
    --primary-orange: #FF9500;
    --surface-primary: #FFFFFF;
    --surface-secondary: #F2F2F7;
    --surface-tertiary: #E5E5EA;
    --text-primary: #000000;
    --text-secondary: #8E8E93;
    --shadow-light: 0 2px 10px rgba(0,0,0,0.1);
    --shadow-medium: 0 4px 20px rgba(0,0,0,0.15);
    --border-radius: 12px;
}

/* Admin Header */
.admin-header {
    background: var(--surface-primary);
    border-radius: var(--border-radius);
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: var(--shadow-light);
}

.admin-header-content {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}

.admin-title h1 {
    font-size: 28px;
    font-weight: 700;
    margin: 0;
    color: var(--text-primary);
}

.admin-subtitle {
    color: var(--text-secondary);
    margin: 4px 0 0 0;
    font-size: 16px;
}

.admin-actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.btn-admin {
    padding: 12px 20px;
    border: none;
    border-radius: 8px;
    font-weight: 600;
    font-size: 14px;
    cursor: pointer;
    transition: all 0.2s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.btn-admin-primary {
    background: var(--primary-blue);
    color: white;
}

.btn-admin-primary:hover {
    background: #0056CC;
    color: white;
}

.btn-admin-secondary {
    background: var(--surface-secondary);
    color: var(--text-primary);
}

.btn-admin-secondary:hover {
    background: var(--surface-tertiary);
    color: var(--text-primary);
}

/* Admin Tabs */
.admin-tabs {
    margin-bottom: 24px;
}

.admin-tabs .nav-tabs {
    border: none;
    background: var(--surface-primary);
    border-radius: var(--border-radius);
    padding: 4px;
    box-shadow: var(--shadow-light);
}

.admin-tabs .nav-link {
    border: none;
    border-radius: 6px;
    padding: 12px 20px;
    font-weight: 600;
    color: var(--text-secondary);
    transition: all 0.2s ease;
}

.admin-tabs .nav-link:hover {
    color: var(--text-primary);
    background: var(--surface-secondary);
}

.admin-tabs .nav-link.active {
    background: var(--primary-blue);
    color: white;
}

/* Statistics Grid */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    background: var(--surface-primary);
    border-radius: var(--border-radius);
    padding: 20px;
    box-shadow: var(--shadow-light);
    display: flex;
    align-items: center;
    gap: 16px;
    transition: transform 0.2s ease;
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-medium);
}

.stat-icon {
    font-size: 32px;
    width: 48px;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: var(--surface-secondary);
}

.stat-content {
    flex: 1;
}

.stat-value {
    font-size: 24px;
    font-weight: 700;
    color: var(--text-primary);
    line-height: 1;
}

.stat-label {
    font-size: 14px;
    color: var(--text-secondary);
    margin-top: 4px;
}

/* Filters Section */
.filters-section {
    background: var(--surface-primary);
    border-radius: var(--border-radius);
    padding: 20px;
    margin-bottom: 24px;
    box-shadow: var(--shadow-light);
}

.filters-row {
    display: flex;
    gap: 16px;
    align-items: center;
    flex-wrap: wrap;
}

.filter-group {
    flex: 1;
    min-width: 200px;
}

.btn-filter {
    padding: 8px 16px;
    border: 1px solid var(--surface-tertiary);
    background: var(--surface-secondary);
    border-radius: 6px;
    font-size: 14px;
    cursor: pointer;
    transition: all 0.2s ease;
}

.btn-filter:hover {
    background: var(--surface-tertiary);
}

/* Table Styles */
.admin-table-container {
    background: var(--surface-primary);
    border-radius: var(--border-radius);
    box-shadow: var(--shadow-light);
    overflow: hidden;
}

.table-header {
    padding: 20px;
    border-bottom: 1px solid var(--surface-tertiary);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.table-header h3 {
    margin: 0;
    font-size: 18px;
    font-weight: 600;
}

.table-info {
    color: var(--text-secondary);
    font-size: 14px;
}

.admin-table {
    width: 100%;
    border-collapse: collapse;
}

.admin-table th {
    background: var(--surface-secondary);
    padding: 16px 12px;
    text-align: left;
    font-weight: 600;
    font-size: 14px;
    color: var(--text-primary);
    border-bottom: 1px solid var(--surface-tertiary);
}

.admin-table td {
    padding: 16px 12px;
    border-bottom: 1px solid var(--surface-tertiary);
    font-size: 14px;
}

.admin-table tbody tr:hover {
    background: var(--surface-secondary);
}

.table-loading {
    padding: 40px;
    text-align: center;
    color: var(--text-secondary);
}

.table-loading p {
    margin: 16px 0 0 0;
}

/* Badges */
.category-badge {
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 600;
}

.category-pericoloso {
    background: #FFE5E5;
    color: #D70015;
}

.category-non_pericoloso {
    background: #E5F4E5;
    color: #248A3D;
}

.status-badge {
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 600;
}

.status-active {
    background: #E5F4E5;
    color: #248A3D;
}

.status-inactive {
    background: #FFE5E5;
    color: #D70015;
}

/* Action Buttons */
.action-buttons {
    display: flex;
    gap: 8px;
}

.btn-action {
    width: 32px;
    height: 32px;
    border: none;
    border-radius: 6px;
    background: var(--surface-secondary);
    color: var(--text-secondary);
    cursor: pointer;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    justify-content: center;
}

.btn-action:hover {
    background: var(--primary-blue);
    color: white;
}

.btn-edit:hover {
    background: var(--primary-orange);
}

.btn-delete:hover {
    background: var(--primary-red);
}

/* Modal Styles */
.admin-modal .modal-header {
    background: var(--surface-secondary);
    border-bottom: 1px solid var(--surface-tertiary);
}

.admin-modal .modal-title {
    font-weight: 600;
}

.btn-modal {
    padding: 10px 20px;
    border: none;
    border-radius: 6px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}

.btn-modal-primary {
    background: var(--primary-blue);
    color: white;
}

.btn-modal-primary:hover {
    background: #0056CC;
}

.btn-modal-secondary {
    background: var(--surface-secondary);
    color: var(--text-primary);
}

.btn-modal-secondary:hover {
    background: var(--surface-tertiary);
}

.btn-modal-danger {
    background: var(--primary-red);
    color: white;
}

.btn-modal-danger:hover {
    background: #CC0000;
}

/* Delete Confirmation */
.delete-confirmation {
    text-align: center;
    padding: 20px 0;
}

.delete-icon {
    font-size: 48px;
    margin-bottom: 16px;
}

.delete-info {
    background: var(--surface-secondary);
    padding: 16px;
    border-radius: 8px;
    margin-top: 16px;
    text-align: left;
}

/* Responsive */
@media (max-width: 768px) {
    .admin-header-content {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .filters-row {
        flex-direction: column;
    }
    
    .filter-group {
        width: 100%;
    }
    
    .action-buttons {
        flex-direction: column;
    }
}

/* Enti specific styles */
.enti-actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.ente-type-badge {
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 600;
}

.ente-type-trasportatore {
    background: #E5F4FF;
    color: #007AFF;
}

.ente-type-destinazione {
    background: #FFF4E5;
    color: #FF9500;
}

.ente-type-generico {
    background: #F0F0F0;
    color: #666;
}
</style>

<!-- Include JavaScript -->
<script src="../assets/js/admin-cer.js"></script>

<script>
// Initialize Admin CER Dashboard
document.addEventListener('DOMContentLoaded', function() {
    window.adminCER = new AdminCERManager();
});

// AdminCERManager class now loaded from external admin-cer.js file

// Global functions for backward compatibility
function openAddCERModal() {
    if (window.adminCER) window.adminCER.openAddCERModal();
}

function saveCER() {
    if (window.adminCER) window.adminCER.saveCER();
}

function confirmDelete() {
    if (window.adminCER) window.adminCER.confirmDelete();
}

function clearFilters() {
    if (window.adminCER) window.adminCER.clearFilters();
}

function exportCERCodes() {
    if (window.adminCER) window.adminCER.exportCERCodes();
}

/* OLD INLINE CODE REMOVED - NOW IN admin-cer.js
    init() {
        this.loadCERCodes();
        this.bindEvents();
        this.initModals();
    }
    
    bindEvents() {
        // Search filter
        document.getElementById('cer-search').addEventListener('input', () => {
            this.applyFilters();
        });
        
        // Category filter
        document.getElementById('category-filter').addEventListener('change', () => {
            this.applyFilters();
        });
        
        // Status filter
        document.getElementById('status-filter').addEventListener('change', () => {
            this.applyFilters();
        });
    }
    
    initModals() {
        // Initialize Bootstrap modals if available
        if (typeof bootstrap !== 'undefined') {
            this.cerModal = new bootstrap.Modal(document.getElementById('cerModal'));
            this.deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
        }
    }
    
    async loadCERCodes() {
        try {
            this.showTableLoading(true);
            
            const response = await fetch(this.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    ajax: '1',
                    action: 'get_cer_codes_admin'
                })
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.cerCodes = data.codes || [];
                this.filteredCodes = [...this.cerCodes];
                this.renderTable();
                this.updateTableCount();
            } else {
                this.showError('Errore nel caricamento: ' + data.message);
            }
        } catch (error) {
            this.showError('Errore di connessione: ' + error.message);
        } finally {
            this.showTableLoading(false);
        }
    }
    
    renderTable() {
        const tbody = document.getElementById('cer-table-body');
        
        if (this.filteredCodes.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="8" class="text-center py-4">
                        <div style="padding: 40px;">
                            <div style="font-size: 48px; margin-bottom: 16px;">📭</div>
                            <h6>Nessun codice CER trovato</h6>
                            <p class="text-muted">Prova a modificare i filtri di ricerca</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }
        
        tbody.innerHTML = this.filteredCodes.map(code => `
            <tr>
                <td>
                    <span class="cer-code-cell">${code.codice_cer}</span>
                </td>
                <td>
                    <div style="max-width: 300px;">
                        ${code.descrizione}
                    </div>
                </td>
                <td>
                    <span class="category-badge category-${code.categoria}">
                        ${code.categoria === 'pericoloso' ? '⚠️ Pericoloso' : '🟢 Non Pericoloso'}
                    </span>
                </td>
                <td>${code.unita_misura}</td>
                <td>
                    ${parseFloat(code.quantita_attuale || 0).toFixed(2)} ${code.unita_misura}
                </td>
                <td>
                    ${code.totale_movimenti || 0}
                </td>
                <td>
                    <span class="status-badge status-${code.attivo ? 'active' : 'inactive'}">
                        ${code.attivo ? '✅ Attivo' : '❌ Disattivo'}
                    </span>
                </td>
                <td>
                    <div class="action-buttons">
                        <button class="btn-action btn-edit" onclick="adminCER.editCER(${code.id})" title="Modifica">
                            ✏️
                        </button>
                        <button class="btn-action btn-delete" onclick="adminCER.deleteCER(${code.id})" title="Elimina">
                            🗑️
                        </button>
                    </div>
                </td>
            </tr>
        `).join('');
    }
    
    applyFilters() {
        const searchTerm = document.getElementById('cer-search').value.toLowerCase();
        const categoryFilter = document.getElementById('category-filter').value;
        const statusFilter = document.getElementById('status-filter').value;
        
        this.filteredCodes = this.cerCodes.filter(code => {
            const matchesSearch = !searchTerm || 
                code.codice_cer.toLowerCase().includes(searchTerm) ||
                code.descrizione.toLowerCase().includes(searchTerm);
            
            const matchesCategory = !categoryFilter || code.categoria === categoryFilter;
            
            const matchesStatus = statusFilter === '' || 
                (statusFilter === '1' && code.attivo) ||
                (statusFilter === '0' && !code.attivo);
            
            return matchesSearch && matchesCategory && matchesStatus;
        });
        
        this.renderTable();
        this.updateTableCount();
    }
    
    updateTableCount() {
        document.getElementById('table-count').textContent = this.filteredCodes.length;
    }
    
    clearFilters() {
        document.getElementById('cer-search').value = '';
        document.getElementById('category-filter').value = '';
        document.getElementById('status-filter').value = '';
        this.applyFilters();
    }
    
    openAddCERModal() {
        this.currentEditId = null;
        document.getElementById('cerModalTitle').textContent = 'Nuovo Codice CER';
        document.getElementById('save-btn-text').textContent = 'Salva Codice';
        document.getElementById('cer-active-group').style.display = 'none';
        
        // Reset form
        document.getElementById('cerForm').reset();
        document.getElementById('cer-code').disabled = false;
        
        if (this.cerModal) {
            this.cerModal.show();
        }
    }
    
    editCER(id) {
        const code = this.cerCodes.find(c => c.id == id);
        if (!code) return;
        
        this.currentEditId = id;
        document.getElementById('cerModalTitle').textContent = 'Modifica Codice CER';
        document.getElementById('save-btn-text').textContent = 'Aggiorna Codice';
        document.getElementById('cer-active-group').style.display = 'block';
        
        // Populate form
        document.getElementById('cer-id').value = code.id;
        document.getElementById('cer-code').value = code.codice_cer;
        document.getElementById('cer-code').disabled = true; // Don't allow code change
        document.getElementById('cer-description').value = code.descrizione;
        document.getElementById('cer-category').value = code.categoria;
        document.getElementById('cer-unit').value = code.unita_misura;
        document.getElementById('cer-notes').value = code.note || '';
        document.getElementById('cer-active').checked = code.attivo;
        
        if (this.cerModal) {
            this.cerModal.show();
        }
    }
    
    async saveCER() {
        const form = document.getElementById('cerForm');
        const formData = new FormData(form);
        
        try {
            const action = this.currentEditId ? 'admin_update_cer' : 'admin_add_cer';
            
            const params = new URLSearchParams({
                ajax: '1',
                action: action
            });
            
            // Add form data
            for (const [key, value] of formData.entries()) {
                params.append(key, value);
            }
            
            const response = await fetch(this.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: params
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.showSuccess(data.message);
                
                if (this.cerModal) {
                    this.cerModal.hide();
                }
                
                // Reload data
                this.loadCERCodes();
            } else {
                this.showError(data.message);
            }
        } catch (error) {
            this.showError('Errore di connessione: ' + error.message);
        }
    }
    
    deleteCER(id) {
        const code = this.cerCodes.find(c => c.id == id);
        if (!code) return;
        
        this.currentDeleteId = id;
        document.getElementById('delete-cer-code').textContent = code.codice_cer;
        document.getElementById('delete-cer-description').textContent = code.descrizione;
        
        if (this.deleteModal) {
            this.deleteModal.show();
        }
    }
    
    async confirmDelete() {
        if (!this.currentDeleteId) return;
        
        try {
            const response = await fetch(this.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    ajax: '1',
                    action: 'admin_delete_cer',
                    cer_id: this.currentDeleteId
                })
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.showSuccess(data.message);
                
                if (this.deleteModal) {
                    this.deleteModal.hide();
                }
                
                // Reload data
                this.loadCERCodes();
            } else {
                this.showError(data.message);
            }
        } catch (error) {
            this.showError('Errore di connessione: ' + error.message);
        }
    }
    
    exportCERCodes() {
        // Create CSV export
        const headers = ['Codice CER', 'Descrizione', 'Categoria', 'Unità Misura', 'Giacenza', 'Movimenti', 'Stato'];
        const csvContent = [
            headers.join(','),
            ...this.filteredCodes.map(code => [
                code.codice_cer,
                `"${code.descrizione.replace(/"/g, '""')}"`,
                code.categoria,
                code.unita_misura,
                parseFloat(code.quantita_attuale || 0).toFixed(2),
                code.totale_movimenti || 0,
                code.attivo ? 'Attivo' : 'Disattivo'
            ].join(','))
        ].join('\n');
        
        // Download file
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `codici_cer_${new Date().toISOString().split('T')[0]}.csv`;
        link.click();
    }
    
    showTableLoading(show) {
        document.getElementById('table-loading').style.display = show ? 'block' : 'none';
        document.querySelector('.table-wrapper').style.display = show ? 'none' : 'block';
    }
    
    showError(message) {
        this.showNotification(message, 'error');
    }
    
    showSuccess(message) {
        this.showNotification(message, 'success');
    }
    
    showNotification(message, type = 'info') {
        // Remove existing notifications
        document.querySelectorAll('.admin-notification').forEach(n => n.remove());
        
        const notification = document.createElement('div');
        notification.className = `admin-notification admin-notification-${type}`;
        notification.innerHTML = `
            <span>${message}</span>
            <button onclick="this.parentElement.remove()">×</button>
        `;
        
        // Styles for notification
        notification.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            background: ${type === 'error' ? '#FF3B30' : type === 'success' ? '#34C759' : '#007AFF'};
            color: white;
            padding: 16px 20px;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.15);
            z-index: 10000;
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 500;
            animation: slideIn 0.3s ease;
        `;
        
        document.body.appendChild(notification);
        
        // Auto-remove after 5 seconds
        setTimeout(() => {
            if (notification.parentElement) {
                notification.remove();
            }
        }, 5000);
    }
}

// Global functions for modal actions
function openAddCERModal() {
    adminCER.openAddCERModal();
}

function saveCER() {
    adminCER.saveCER();
}

function confirmDelete() {
    adminCER.confirmDelete();
}

function clearFilters() {
    adminCER.clearFilters();
}

*/
</script>

<?php require_once '../templates/footer.php'; ?> 