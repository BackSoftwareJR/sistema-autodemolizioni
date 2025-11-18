/**
 * ADMIN CER - JavaScript per Gestione Amministrativa Codici CER
 * Dashboard completa per amministratori con CRUD e filtri
 */

class AdminCERManager {
    constructor() {
        this.apiEndpoint = '../pages/bonifica_cer_ajax.php';
        this.cerCodes = [];
        this.filteredCodes = [];
        this.enti = [];
        this.filteredEnti = [];
        this.currentEditId = null;
        this.currentDeleteId = null;
        this.currentEnteEditId = null;
        this.currentEnteDeleteId = null;
        
        this.init();
    }

    init() {
        this.loadCERCodes();
        this.loadEnti();
        this.bindEvents();
        this.initModals();
    }

    bindEvents() {
        // CER search filter
        document.getElementById('cer-search')?.addEventListener('input', () => {
            this.applyFilters();
        });
        
        // CER category filter
        document.getElementById('category-filter')?.addEventListener('change', () => {
            this.applyFilters();
        });
        
        // CER status filter
        document.getElementById('status-filter')?.addEventListener('change', () => {
            this.applyFilters();
        });

        // Tab switching
        document.querySelectorAll('[data-bs-toggle="tab"]').forEach(tab => {
            tab.addEventListener('shown.bs.tab', (e) => {
                if (e.target.getAttribute('data-bs-target') === '#enti-tab') {
                    this.loadEnti();
                } else if (e.target.getAttribute('data-bs-target') === '#cer-tab') {
                    this.loadCERCodes();
                }
            });
        });
    }

    initModals() {
        // Initialize Bootstrap modals if available
        if (typeof bootstrap !== 'undefined') {
            this.cerModal = new bootstrap.Modal(document.getElementById('cerModal'));
            this.deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
            this.enteModal = new bootstrap.Modal(document.getElementById('enteModal'));
            this.deleteEnteModal = new bootstrap.Modal(document.getElementById('deleteEnteModal'));
        }
    }

    // ===== CER CODES MANAGEMENT =====
    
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
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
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
            console.error('Error loading CER codes:', error);
            this.showError('Errore di connessione: ' + error.message);
        } finally {
            this.showTableLoading(false);
        }
    }

    renderTable() {
        const tbody = document.getElementById('cer-table-body');
        if (!tbody) return;
        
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
        const searchTerm = document.getElementById('cer-search')?.value.toLowerCase() || '';
        const categoryFilter = document.getElementById('category-filter')?.value || '';
        const statusFilter = document.getElementById('status-filter')?.value || '';
        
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
        const countElement = document.getElementById('table-count');
        if (countElement) {
            countElement.textContent = this.filteredCodes.length;
        }
    }

    clearFilters() {
        if (document.getElementById('cer-search')) document.getElementById('cer-search').value = '';
        if (document.getElementById('category-filter')) document.getElementById('category-filter').value = '';
        if (document.getElementById('status-filter')) document.getElementById('status-filter').value = '';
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
            
            // Handle checkbox for attivo field - add explicitly even if not checked
            const attivoCheckbox = document.getElementById('cer-active');
            if (attivoCheckbox) {
                params.append('attivo', attivoCheckbox.checked ? '1' : '0');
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

    // ===== ENTI MANAGEMENT =====

    async loadEnti() {
        try {
            this.showEntiTableLoading(true);
            
            const response = await fetch(this.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    ajax: '1',
                    action: 'get_enti_admin'
                })
            });
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
            const data = await response.json();
            
            if (data.success) {
                this.enti = data.enti || [];
                this.filteredEnti = [...this.enti];
                this.renderEntiTable();
                this.updateEntiTableCount();
                this.updateEntiStats(data.stats);
            } else {
                this.showError('Errore nel caricamento enti: ' + data.message);
            }
        } catch (error) {
            console.error('Error loading enti:', error);
            this.showError('Errore di connessione: ' + error.message);
        } finally {
            this.showEntiTableLoading(false);
        }
    }

    renderEntiTable() {
        const tbody = document.getElementById('enti-table-body');
        if (!tbody) return;
        
        if (this.filteredEnti.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="8" class="text-center py-4">
                        <div style="padding: 40px;">
                            <div style="font-size: 48px; margin-bottom: 16px;">🏢</div>
                            <h6>Nessun ente trovato</h6>
                            <p class="text-muted">Aggiungi il primo ente o trasportatore</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }
        
        tbody.innerHTML = this.filteredEnti.map(ente => `
            <tr>
                <td>
                    <strong>${ente.nome}</strong>
                </td>
                <td>
                    <span class="ente-type-badge ente-type-${ente.tipo}">
                        ${this.getTipoLabel(ente.tipo)}
                    </span>
                </td>
                <td>${ente.partita_iva || '-'}</td>
                <td>${ente.telefono || '-'}</td>
                <td>${ente.email || '-'}</td>
                <td>
                    ${ente.numero_autorizzazione ? `<div><strong>Aut:</strong> ${ente.numero_autorizzazione}</div>` : ''}
                    ${ente.certificato_trasportatore ? `<div><strong>Cert:</strong> ${ente.certificato_trasportatore}</div>` : ''}
                </td>
                <td>
                    <span class="status-badge status-${ente.attivo ? 'active' : 'inactive'}">
                        ${ente.attivo ? '✅ Attivo' : '❌ Disattivo'}
                    </span>
                </td>
                <td>
                    <div class="action-buttons">
                        <button class="btn-action btn-edit" onclick="adminCER.editEnte(${ente.id})" title="Modifica">
                            ✏️
                        </button>
                        <button class="btn-action btn-delete" onclick="adminCER.deleteEnte(${ente.id})" title="Elimina">
                            🗑️
                        </button>
                    </div>
                </td>
            </tr>
        `).join('');
    }

    getTipoLabel(tipo) {
        const labels = {
            'trasportatore': '🚛 Trasportatore',
            'destinazione': '🏭 Destinazione',
            'generico': '🏢 Generico'
        };
        return labels[tipo] || tipo;
    }

    updateEntiTableCount() {
        const countElement = document.getElementById('enti-table-count');
        if (countElement) {
            countElement.textContent = this.filteredEnti.length;
        }
    }

    updateEntiStats(stats) {
        if (stats) {
            document.getElementById('enti-total').textContent = stats.total || 0;
            document.getElementById('trasportatori-total').textContent = stats.trasportatori || 0;
            document.getElementById('destinazioni-total').textContent = stats.destinazioni || 0;
            document.getElementById('enti-attivi').textContent = stats.attivi || 0;
        }
    }

    showEntiTableLoading(show) {
        const loadingElement = document.getElementById('enti-table-loading');
        const wrapperElement = document.querySelector('#enti-tab .table-wrapper');
        
        if (loadingElement) {
            loadingElement.style.display = show ? 'block' : 'none';
        }
        if (wrapperElement) {
            wrapperElement.style.display = show ? 'none' : 'block';
        }
    }

    openAddEnteModal() {
        this.currentEnteEditId = null;
        document.getElementById('enteModalTitle').textContent = 'Nuovo Ente';
        document.getElementById('save-ente-btn-text').textContent = 'Salva Ente';
        
        // Reset form
        document.getElementById('enteForm').reset();
        document.getElementById('ente-attivo').checked = true;
        
        if (this.enteModal) {
            this.enteModal.show();
        }
    }

    editEnte(id) {
        const ente = this.enti.find(e => e.id == id);
        if (!ente) return;
        
        this.currentEnteEditId = id;
        document.getElementById('enteModalTitle').textContent = 'Modifica Ente';
        document.getElementById('save-ente-btn-text').textContent = 'Aggiorna Ente';
        
        // Populate form
        document.getElementById('ente-id').value = ente.id;
        document.getElementById('ente-nome').value = ente.nome;
        document.getElementById('ente-tipo').value = ente.tipo;
        document.getElementById('ente-piva').value = ente.partita_iva || '';
        document.getElementById('ente-cf').value = ente.codice_fiscale || '';
        document.getElementById('ente-telefono').value = ente.telefono || '';
        document.getElementById('ente-email').value = ente.email || '';
        document.getElementById('ente-indirizzo').value = ente.indirizzo || '';
        document.getElementById('ente-cap').value = ente.cap || '';
        document.getElementById('ente-citta').value = ente.citta || '';
        document.getElementById('ente-autorizzazione').value = ente.numero_autorizzazione || '';
        document.getElementById('ente-certificato').value = ente.certificato_trasportatore || '';
        document.getElementById('ente-note').value = ente.note || '';
        document.getElementById('ente-attivo').checked = ente.attivo;
        
        if (this.enteModal) {
            this.enteModal.show();
        }
    }

    async saveEnte() {
        const form = document.getElementById('enteForm');
        const formData = new FormData(form);
        
        try {
            const action = this.currentEnteEditId ? 'admin_update_ente' : 'admin_add_ente';
            
            const params = new URLSearchParams({
                ajax: '1',
                action: action
            });
            
            // Add form data
            for (const [key, value] of formData.entries()) {
                params.append(key, value);
            }
            
            // Handle checkbox for attivo field - add explicitly even if not checked
            const attivoCheckbox = document.getElementById('ente-attivo');
            if (attivoCheckbox) {
                params.append('attivo', attivoCheckbox.checked ? '1' : '0');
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
                
                if (this.enteModal) {
                    this.enteModal.hide();
                }
                
                // Reload data
                this.loadEnti();
            } else {
                this.showError(data.message);
            }
        } catch (error) {
            this.showError('Errore di connessione: ' + error.message);
        }
    }

    deleteEnte(id) {
        const ente = this.enti.find(e => e.id == id);
        if (!ente) return;
        
        this.currentEnteDeleteId = id;
        document.getElementById('delete-ente-nome').textContent = ente.nome;
        document.getElementById('delete-ente-tipo').textContent = this.getTipoLabel(ente.tipo);
        
        if (this.deleteEnteModal) {
            this.deleteEnteModal.show();
        }
    }

    async confirmDeleteEnte() {
        if (!this.currentEnteDeleteId) return;
        
        try {
            const response = await fetch(this.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    ajax: '1',
                    action: 'admin_delete_ente',
                    ente_id: this.currentEnteDeleteId
                })
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.showSuccess(data.message);
                
                if (this.deleteEnteModal) {
                    this.deleteEnteModal.hide();
                }
                
                // Reload data
                this.loadEnti();
            } else {
                this.showError(data.message);
            }
        } catch (error) {
            this.showError('Errore di connessione: ' + error.message);
        }
    }

    exportEnti() {
        // Create CSV export
        const headers = ['Nome', 'Tipo', 'Partita IVA', 'Codice Fiscale', 'Telefono', 'Email', 'Indirizzo', 'CAP', 'Città', 'Autorizzazione', 'Certificato', 'Stato'];
        const csvContent = [
            headers.join(','),
            ...this.filteredEnti.map(ente => [
                `"${ente.nome.replace(/"/g, '""')}"`,
                ente.tipo,
                ente.partita_iva || '',
                ente.codice_fiscale || '',
                ente.telefono || '',
                ente.email || '',
                `"${(ente.indirizzo || '').replace(/"/g, '""')}"`,
                ente.cap || '',
                ente.citta || '',
                ente.numero_autorizzazione || '',
                ente.certificato_trasportatore || '',
                ente.attivo ? 'Attivo' : 'Disattivo'
            ].join(','))
        ].join('\n');
        
        // Download file
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `enti_trasportatori_${new Date().toISOString().split('T')[0]}.csv`;
        link.click();
    }

    // ===== UTILITY METHODS =====

    showTableLoading(show) {
        const loadingElement = document.getElementById('table-loading');
        const wrapperElement = document.querySelector('.table-wrapper');
        
        if (loadingElement) {
            loadingElement.style.display = show ? 'block' : 'none';
        }
        if (wrapperElement) {
            wrapperElement.style.display = show ? 'none' : 'block';
        }
    }

    showError(message) {
        this.showNotification(message, 'error');
    }

    showSuccess(message) {
        this.showNotification(message, 'success');
    }

    showNotification(message, type) {
        // Remove existing notifications
        const existingNotifications = document.querySelectorAll('.admin-notification');
        existingNotifications.forEach(notification => notification.remove());

        // Create new notification
        const notification = document.createElement('div');
        notification.className = `admin-notification alert alert-${type === 'error' ? 'danger' : 'success'} alert-dismissible fade show position-fixed`;
        notification.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px; max-width: 400px;';
        notification.innerHTML = `
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;

        document.body.appendChild(notification);

        // Auto-remove after 5 seconds
        setTimeout(() => {
            if (notification.parentNode) {
                notification.remove();
            }
        }, 5000);
    }
}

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

// New global functions for enti
function openAddEnteModal() {
    if (window.adminCER) window.adminCER.openAddEnteModal();
}

function saveEnte() {
    if (window.adminCER) window.adminCER.saveEnte();
}

function confirmDeleteEnte() {
    if (window.adminCER) window.adminCER.confirmDeleteEnte();
}

function exportEnti() {
    if (window.adminCER) window.adminCER.exportEnti();
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    window.adminCER = new AdminCERManager();
}); 