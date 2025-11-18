/**
 * Serbatoi Management JavaScript
 * Sistema completo per la gestione dei serbatoi con operazioni real-time
 */

// Funzione globale per movimenti rapidi
function quickMovement(tankId, type) {
    // Prevenzione doppi click
    const button = event.target;
    if (button.disabled) {
        return;
    }
    
    // Disabilita temporaneamente il pulsante
    button.disabled = true;
    setTimeout(() => {
        button.disabled = false;
    }, 2000); // Riabilita dopo 2 secondi
    
    // Verifica che Bootstrap sia caricato
    if (typeof bootstrap === 'undefined') {
        alert('Errore: Bootstrap non è disponibile. Ricarica la pagina.');
        return;
    }
    
    if (type === 'svuotamento') {
        // Mostra modal di svuotamento normativo
        const modalElement = document.getElementById('svuotamentoNormativoModal');
        if (!modalElement) {
            return;
        }
        
        const modal = new bootstrap.Modal(modalElement);
        
        // Imposta l'ID del serbatoio
        const tankIdInput = document.getElementById('svuotamento-tank-id');
        if (tankIdInput) {
            tankIdInput.value = tankId;
        }
        
        // Mostra il modal e poi popola le informazioni
        modal.show();
        
        // Aspetta che il modal sia completamente visibile prima di popolarlo
        modalElement.addEventListener('shown.bs.modal', function onModalShown() {
            // Popola le informazioni del serbatoio
            if (window.serbatoiManager) {
                window.serbatoiManager.populateSvuotamentoModal(tankId);
                window.serbatoiManager.loadEntiForSvuotamento();
            }
            
            // Rimuovi l'event listener per evitare duplicati
            modalElement.removeEventListener('shown.bs.modal', onModalShown);
        }, { once: true });
        
        // Reset del flag quando il modal viene chiuso
        modalElement.addEventListener('hidden.bs.modal', function() {
            if (window.serbatoiManager) {
                window.serbatoiManager.isSubmittingSvuotamento = false;
            }
        });
    } else {
        // Mostra modal di movimento rapido per riempimento
        const modalElement = document.getElementById('quickMovementModal');
        if (!modalElement) {
            return;
        }
        
        const modal = new bootstrap.Modal(modalElement);
        
        // Imposta l'ID del serbatoio e il tipo di movimento
        const tankIdInput = document.getElementById('quick-tank-id');
        const movementTypeInput = document.getElementById('quick-movement-type');
        
        if (tankIdInput) {
            tankIdInput.value = tankId;
        }
        if (movementTypeInput) {
            movementTypeInput.value = type;
        }
        
        // Aggiorna il titolo del modal
        const modalTitle = document.getElementById('quick-modal-title');
        if (modalTitle) {
            modalTitle.textContent = type === 'riempimento' ? 'Riempimento Serbatoio' : 'Svuotamento Serbatoio';
        }
        
        // Mostra il modal
            modal.show();
    }
}

// Evita doppia dichiarazione della classe
if (typeof SerbatoiManager === 'undefined') {
    class SerbatoiManager {
        constructor() {
            this.currentTankId = null;
            this.refreshInterval = null;
            this.isSubmittingSvuotamento = false;
            this.init();
        }

        init() {
            this.bindEvents();
            this.startAutoRefresh();
            this.updateTimestamp();
        }

        bindEvents() {
            // Form submissions
            document.getElementById('addTankForm')?.addEventListener('submit', this.handleAddTank.bind(this));
            document.getElementById('movementForm')?.addEventListener('submit', this.handleMovement.bind(this));
            document.getElementById('settingsForm')?.addEventListener('submit', this.handleUpdateSettings.bind(this));
            document.getElementById('quickMovementForm')?.addEventListener('submit', this.handleQuickMovement.bind(this));
            
            // Gestione speciale per il form di svuotamento normativo per evitare doppi event listener
            const svuotamentoForm = document.getElementById('svuotamentoNormativoForm');
            if (svuotamentoForm) {
                // Rimuovi tutti gli event listener esistenti clonando l'elemento
                const newForm = svuotamentoForm.cloneNode(true);
                svuotamentoForm.parentNode.replaceChild(newForm, svuotamentoForm);
                // Aggiungi il nuovo event listener
                newForm.addEventListener('submit', this.handleSvuotamentoNormativo.bind(this));
            }

            // Modal events
            document.getElementById('tankOperationsModal')?.addEventListener('show.bs.modal', this.onOperationsModalShow.bind(this));
        }

        startAutoRefresh() {
            // Auto-refresh every 30 seconds
            this.refreshInterval = setInterval(() => {
                this.refreshTankData();
            }, 30000);
        }

        updateTimestamp() {
            const timestampElement = document.getElementById('last-update');
            if (timestampElement) {
                const now = new Date();
                timestampElement.textContent = now.toLocaleTimeString('it-IT');
            }
        }

        async refreshTankData() {
            try {
                const response = await fetch('../pages/serbatoi_ajax.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=get_all_tanks'
                });

                const data = await response.json();

                if (data.success) {
                    this.updateTanksDisplay(data.tanks);
                    this.updateSummaryCards(data.summary);
                    this.updateTimestamp();
                }
            } catch (error) {
                console.error('Error refreshing tank data:', error);
            }
        }

        updateTanksDisplay(tanks) {
            const grid = document.getElementById('tanks-grid');
            if (!grid) return;

            tanks.forEach(tank => {
                const tankCard = grid.querySelector(`[data-tank-id="${tank.id}"]`);
                if (tankCard) {
                    this.updateTankCard(tankCard, tank);
                }
            });
        }

        updateTankCard(card, tank) {
            const percentage = tank.capacita_totale > 0 ? (tank.livello_attuale / tank.capacita_totale) * 100 : 0;
            
            // Update level visual
            const levelElement = card.querySelector('.tank-level');
            if (levelElement) {
                levelElement.style.height = `${Math.min(percentage, 100)}%`;
            }

            // Update percentage text
            const percentageElement = card.querySelector('.tank-percentage');
            if (percentageElement) {
                percentageElement.textContent = `${percentage.toFixed(1)}%`;
            }

            // Update stats
            const currentLevelStat = card.querySelector('.stat-row .value');
            if (currentLevelStat) {
                currentLevelStat.textContent = `${tank.livello_attuale} ${tank.unita_misura}`;
            }

            // Update status class
            const isWarning = tank.soglia_allarme && tank.livello_attuale > tank.soglia_allarme;
            const statusClass = isWarning ? 'warning' : (percentage > 90 ? 'danger' : (percentage > 70 ? 'caution' : 'normal'));
            
            card.className = `tank-card ${statusClass}`;
        }

        updateSummaryCards(summary) {
            if (summary) {
                document.getElementById('tanks-ok').textContent = summary.tanks_ok || 0;
                document.getElementById('tanks-warning').textContent = summary.tanks_warning || 0;
                document.getElementById('total-capacity').textContent = new Intl.NumberFormat('it-IT').format(summary.total_capacity || 0);
                document.getElementById('total-current').textContent = new Intl.NumberFormat('it-IT').format(summary.total_current || 0);
            }
        }

        async handleAddTank(e) {
            e.preventDefault();
            
            const formData = new FormData(e.target);
            formData.append('action', 'add_tank');

            try {
                const response = await fetch('../pages/serbatoi_ajax.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    // Chiudi il modal usando Bootstrap
                    const modalElement = document.getElementById('addTankModal');
                    if (modalElement && typeof bootstrap !== 'undefined') {
                        const modal = bootstrap.Modal.getInstance(modalElement);
                        if (modal) {
                            modal.hide();
                        }
                    }
                    this.showAlert('success', 'Serbatoio creato con successo!');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    this.showAlert('danger', data.message || 'Errore durante la creazione del serbatoio');
                }
            } catch (error) {
                console.error('Error adding tank:', error);
                this.showAlert('danger', 'Errore di connessione');
            }
        }

        async handleMovement(e) {
            e.preventDefault();
            
            const formData = new FormData(e.target);
            formData.append('action', 'add_movement');

            try {
                const response = await fetch('../pages/serbatoi_ajax.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    this.showAlert('success', 'Movimento registrato con successo!');
                    e.target.reset();
                    this.refreshTankData();
                    this.loadTankHistory(this.currentTankId);
                } else {
                    this.showAlert('danger', data.message || 'Errore durante la registrazione del movimento');
                }
            } catch (error) {
                console.error('Error adding movement:', error);
                this.showAlert('danger', 'Errore di connessione');
            }
        }

        async handleUpdateSettings(e) {
            e.preventDefault();
            
            const formData = new FormData(e.target);
            formData.append('action', 'update_tank');

            try {
                const response = await fetch('../pages/serbatoi_ajax.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    this.showAlert('success', 'Impostazioni aggiornate con successo!');
                    this.refreshTankData();
                } else {
                    this.showAlert('danger', data.message || 'Errore durante l\'aggiornamento');
                }
            } catch (error) {
                console.error('Error updating tank:', error);
                this.showAlert('danger', 'Errore di connessione');
            }
        }

        async handleQuickMovement(e) {
            e.preventDefault();
            
            const formData = new FormData(e.target);
            formData.append('action', 'add_movement');

            try {
                const response = await fetch('../pages/serbatoi_ajax.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    bootstrap.Modal.getInstance(document.getElementById('quickMovementModal')).hide();
                    this.showAlert('success', 'Movimento rapido registrato con successo!');
                    e.target.reset();
                    this.refreshTankData();
                } else {
                    this.showAlert('danger', data.message || 'Errore durante la registrazione del movimento');
                }
            } catch (error) {
                console.error('Error adding quick movement:', error);
                this.showAlert('danger', 'Errore di connessione');
            }
        }

        async onOperationsModalShow(e) {
            // Get tank ID from the modal element
            const modalElement = e.target;
            const tankId = modalElement.getAttribute('data-tank-id');
            
            if (!tankId) {
                console.error('No tank ID found in modal');
                return;
            }
            
            this.currentTankId = tankId;
            console.log('Loading tank data for ID:', tankId);
            
            try {
                const response = await fetch('serbatoi_ajax.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=get_tank&tank_id=${tankId}`
                });

                const data = await response.json();
                console.log('Tank data response:', data);

                if (data.success) {
                    this.populateSettingsForm(data.tank);
                    this.loadTankHistory(tankId);
                } else {
                    console.error('Error loading tank:', data.message);
                    this.showAlert('danger', 'Errore nel caricamento dati serbatoio: ' + data.message);
                }
            } catch (error) {
                console.error('Error loading tank data:', error);
                this.showAlert('danger', 'Errore di connessione nel caricamento dati');
            }
        }

        populateSettingsForm(tank) {
            document.getElementById('settings-tank-id').value = tank.id;
            document.getElementById('settings-nome').value = tank.nome;
            document.getElementById('settings-capacita').value = tank.capacita_totale;
            document.getElementById('settings-livello').value = tank.livello_attuale;
            document.getElementById('settings-soglia').value = tank.soglia_allarme || '';
            document.getElementById('settings-cer').value = tank.codice_cer || '';
            document.getElementById('settings-note').value = tank.note || '';
        }

        async loadTankHistory(tankId) {
            try {
                const response = await fetch('../pages/serbatoi_ajax.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=get_history&tank_id=${tankId}`
                });

                const data = await response.json();

                if (data.success) {
                    this.displayHistory(data.history);
                }
            } catch (error) {
                console.error('Error loading tank history:', error);
            }
        }

        displayHistory(history) {
            const historyContainer = document.getElementById('tank-history');
            if (!historyContainer) return;

            if (!history || history.length === 0) {
                historyContainer.innerHTML = '<p class="text-muted text-center">Nessun movimento registrato</p>';
                return;
            }

            let html = '<div class="history-list">';
            history.forEach(movement => {
                const date = new Date(movement.data_movimento).toLocaleDateString('it-IT');
                const typeClass = movement.tipo_movimento === 'riempimento' ? 'text-success' : 'text-danger';
                const typeIcon = movement.tipo_movimento === 'riempimento' ? 'fa-plus' : 'fa-minus';
                
                html += `
                    <div class="history-item">
                        <div class="history-header">
                            <span class="history-date">${date}</span>
                            <span class="history-type ${typeClass}">
                                <i class="fas ${typeIcon}"></i> ${movement.tipo_movimento}
                            </span>
                        </div>
                        <div class="history-details">
                            <span class="history-quantity">${movement.quantita} ${movement.unita_misura}</span>
                            ${movement.note ? `<span class="history-note">${movement.note}</span>` : ''}
                        </div>
                `;
                
                // Aggiungi informazioni normative per svuotamenti
                if (movement.tipo_movimento === 'svuotamento' && movement.ente_svuotamento) {
                    html += `
                        <div class="history-normative">
                            <div class="normative-item">
                                <strong>Ente:</strong> ${movement.ente_svuotamento}
                            </div>
                            ${movement.targa_mezzo ? `<div class="normative-item"><strong>Mezzo:</strong> ${movement.targa_mezzo}</div>` : ''}
                            ${movement.destinazione_finale ? `<div class="normative-item"><strong>Destinazione:</strong> ${movement.destinazione_finale}</div>` : ''}
                            ${movement.numero_formulario ? `<div class="normative-item"><strong>Formulario:</strong> ${movement.numero_formulario}</div>` : ''}
                            ${movement.note_svuotamento ? `<div class="normative-item"><strong>Note:</strong> ${movement.note_svuotamento}</div>` : ''}
                        </div>
                    `;
                }
                
                html += `</div>`;
            });
            html += '</div>';
            
            historyContainer.innerHTML = html;
        }

        showAlert(type, message) {
            // Remove existing alerts
            const existingAlerts = document.querySelectorAll('.alert');
            existingAlerts.forEach(alert => alert.remove());

            // Create new alert
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
            alertDiv.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
            alertDiv.innerHTML = `
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;

            document.body.appendChild(alertDiv);

            // Auto-remove after 5 seconds
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 5000);
        }

        async deleteTank() {
            if (!this.currentTankId) return;

            if (!confirm('Sei sicuro di voler eliminare questo serbatoio? Questa azione non può essere annullata.')) {
                return;
            }

            try {
                const response = await fetch('../pages/serbatoi_ajax.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=delete_tank&tank_id=${this.currentTankId}`
                });

                const data = await response.json();

                if (data.success) {
                    bootstrap.Modal.getInstance(document.getElementById('tankOperationsModal')).hide();
                    this.showAlert('success', 'Serbatoio eliminato con successo!');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    this.showAlert('danger', data.message || 'Errore durante l\'eliminazione');
                }
            } catch (error) {
                console.error('Error deleting tank:', error);
                this.showAlert('danger', 'Errore di connessione');
            }
        }

        async handleSvuotamentoNormativo(e) {
            e.preventDefault();
            
            // Prevenzione doppi invii - controllo globale
            if (this.isSubmittingSvuotamento) {
                return;
            }
            
            this.isSubmittingSvuotamento = true;
            
            // Prevenzione doppi invii
            const submitButton = e.target.querySelector('button[type="submit"]');
            if (submitButton.disabled) {
                this.isSubmittingSvuotamento = false;
                return;
            }
            
            // Disabilita il pulsante durante l'invio
            submitButton.disabled = true;
            const originalText = submitButton.innerHTML;
            submitButton.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Registrando...';
            
            const formData = new FormData(e.target);
            formData.append('action', 'add_movement_normativo');

            try {
                const response = await fetch('../pages/serbatoi_ajax.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    bootstrap.Modal.getInstance(document.getElementById('svuotamentoNormativoModal')).hide();
                    this.showAlert('success', 'Svuotamento normativo registrato con successo!');
                    e.target.reset();
                    
                    // Refresh dei dati del serbatoio
                    await this.refreshTankData();
                } else {
                    this.showAlert('danger', data.message || 'Errore durante la registrazione dello svuotamento');
                }
            } catch (error) {
                console.error('Error adding normative discharge:', error);
                this.showAlert('danger', 'Errore di connessione');
            } finally {
                // Riabilita il pulsante
                submitButton.disabled = false;
                submitButton.innerHTML = originalText;
                // Reset del flag di invio
                this.isSubmittingSvuotamento = false;
            }
        }

        // Carica gli enti per il modal di svuotamento
        async loadEntiForSvuotamento() {
            try {
                const response = await fetch('../pages/bonifica_cer_ajax.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        ajax: '1',
                        action: 'get_enti_for_svuotamento'
                    })
                });

                const data = await response.json();

                if (data.success) {
                    this.populateEntiSelect(data.enti);
                }
            } catch (error) {
                console.error('Error loading enti:', error);
            }
        }

        // Popola le informazioni del serbatoio nel modal di svuotamento
        populateSvuotamentoModal(tankId) {
            // Verifica che il modal sia visibile
            const modalElement = document.getElementById('svuotamentoNormativoModal');
            if (!modalElement || !modalElement.classList.contains('show')) {
                // Riprova dopo un breve delay
                setTimeout(() => this.populateSvuotamentoModal(tankId), 100);
                return;
            }
            
            // Trova il serbatoio nei dati correnti
            const tankCard = document.querySelector(`[data-tank-id="${tankId}"]`);
            if (!tankCard) {
                return;
            }

            // Estrai i dati dal card del serbatoio
            const tankName = tankCard.querySelector('.tank-name')?.textContent || 'Serbatoio';
            
            // Trova il livello attuale dalla prima riga di statistiche (Livello Attuale)
            const statRows = tankCard.querySelectorAll('.stat-row');
            let currentLevel = '0 lt';
            let unitaMisura = 'lt';
            let livelloNumerico = 0;
            
            for (let row of statRows) {
                const label = row.querySelector('.label')?.textContent;
                if (label && label.includes('Livello Attuale')) {
                    const valueElement = row.querySelector('.value');
                    if (valueElement) {
                        currentLevel = valueElement.textContent.trim();
                        
                        // CORREZIONE: Parsing corretto del numero con separatori delle migliaia
                        // Il formato è "1,100.0 kg" quindi dobbiamo rimuovere le virgole prima di parsare
                        const levelText = currentLevel.replace(/,/g, ''); // Rimuove le virgole
                        const parts = levelText.split(' ');
                        livelloNumerico = parseFloat(parts[0]) || 0;
                        unitaMisura = parts[1] || 'lt';
                        break;
                    }
                }
            }

            // CONTROLLO DI SICUREZZA: Se il parsing fallisce, prova un approccio alternativo
            if (livelloNumerico <= 0) {
                // Prova a estrarre il numero direttamente dal testo
                const numberMatch = currentLevel.match(/([\d,]+\.?\d*)/);
                if (numberMatch) {
                    const cleanNumber = numberMatch[1].replace(/,/g, '');
                    livelloNumerico = parseFloat(cleanNumber) || 0;
                }
            }

            // Popola le informazioni nel modal con controlli di sicurezza
            const tankNameElement = document.getElementById('svuotamento-tank-name');
            const currentLevelElement = document.getElementById('svuotamento-current-level');
            const unitaMisuraElement = document.getElementById('svuotamento-unita-misura');
            const maxQuantitaElement = document.getElementById('svuotamento-max-quantita');
            const quantitaInput = document.getElementById('svuotamento-quantita');
            const quantitaSuffix = document.getElementById('quantita-suffix');

            // Verifica che tutti gli elementi esistano prima di procedere
            if (!tankNameElement || !currentLevelElement || !unitaMisuraElement || !maxQuantitaElement || !quantitaInput) {
                return;
            }

            // CONTROLLO FINALE: Assicurati che il valore sia valido
            if (livelloNumerico <= 0) {
                livelloNumerico = 0;
            }

            // Popola le informazioni
            tankNameElement.textContent = tankName;
            currentLevelElement.textContent = currentLevel;
            unitaMisuraElement.textContent = unitaMisura;
            maxQuantitaElement.textContent = `${livelloNumerico} ${unitaMisura}`;

            // Imposta il massimo valore per il campo quantità
            quantitaInput.max = livelloNumerico;
            quantitaInput.placeholder = `0.1 - ${livelloNumerico}`;
            quantitaInput.value = ''; // Reset del valore

            // Aggiorna il suffisso dell'unità di misura
            if (quantitaSuffix) {
                quantitaSuffix.textContent = unitaMisura;
            }

            // Rimuovi event listener precedenti per evitare duplicati
            const newQuantitaInput = quantitaInput.cloneNode(true);
            quantitaInput.parentNode.replaceChild(newQuantitaInput, quantitaInput);

            // Aggiungi validazione in tempo reale con feedback visivo
            newQuantitaInput.addEventListener('input', function() {
                const value = parseFloat(this.value);
                const max = parseFloat(this.max);
                
                // Rimuovi classi precedenti
                this.classList.remove('is-valid', 'is-invalid');
                
                if (value > max) {
                    this.setCustomValidity(`La quantità non può superare ${max} ${unitaMisura}`);
                    this.classList.add('is-invalid');
                    
                    // Mostra messaggio di errore
                    this.style.borderColor = 'var(--danger-color)';
                    this.style.boxShadow = '0 0 0 3px rgba(239, 68, 68, 0.1)';
                } else if (value <= 0) {
                    this.setCustomValidity('La quantità deve essere maggiore di 0');
                    this.classList.add('is-invalid');
                    
                    // Mostra messaggio di errore
                    this.style.borderColor = 'var(--danger-color)';
                    this.style.boxShadow = '0 0 0 3px rgba(239, 68, 68, 0.1)';
                } else {
                    this.setCustomValidity('');
                    this.classList.add('is-valid');
                    
                    // Mostra feedback positivo
                    this.style.borderColor = 'var(--success-color)';
                    this.style.boxShadow = '0 0 0 3px rgba(16, 185, 129, 0.1)';
                }
            });

            // Aggiungi animazione di caricamento per le informazioni
            const infoItems = document.querySelectorAll('.info-item');
            infoItems.forEach((item, index) => {
                item.style.opacity = '0';
                item.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    item.style.transition = 'all 0.3s ease';
                    item.style.opacity = '1';
                    item.style.transform = 'translateY(0)';
                }, index * 100);
            });

            // Aggiungi effetto hover per le card
            const infoCards = document.querySelectorAll('.info-card');
            infoCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-4px)';
                    this.style.boxShadow = 'var(--shadow-lg)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                    this.style.boxShadow = 'var(--shadow)';
                });
            });
        }

        populateEntiSelect(enti) {
            const select = document.querySelector('#svuotamentoNormativoModal select[name="ente_svuotamento"]');
            if (!select) return;

            // Svuota il select
            select.innerHTML = '';

            // Aggiungi l'opzione "Seleziona ente..."
            const defaultOption = document.createElement('option');
            defaultOption.value = '';
            defaultOption.textContent = 'Seleziona ente...';
            select.appendChild(defaultOption);

            // Raggruppa gli enti per tipo
            const trasportatori = enti.filter(e => e.tipo === 'trasportatore');
            const destinazioni = enti.filter(e => e.tipo === 'destinazione');

            // Aggiungi gruppo trasportatori
            if (trasportatori.length > 0) {
                const trasportatoriGroup = document.createElement('optgroup');
                trasportatoriGroup.label = 'Trasportatori';
                trasportatori.forEach(ente => {
                    const option = document.createElement('option');
                    option.value = ente.nome;
                    option.textContent = `🚛 ${ente.nome}`;
                    trasportatoriGroup.appendChild(option);
                });
                select.appendChild(trasportatoriGroup);
            }

            // Aggiungi gruppo destinazioni
            if (destinazioni.length > 0) {
                const destinazioniGroup = document.createElement('optgroup');
                destinazioniGroup.label = 'Destinazioni';
                destinazioni.forEach(ente => {
                    const option = document.createElement('option');
                    option.value = ente.nome;
                    option.textContent = `🏭 ${ente.nome}`;
                    destinazioniGroup.appendChild(option);
                });
                select.appendChild(destinazioniGroup);
            }

            // Aggiungi l'opzione "Altro"
            const altroOption = document.createElement('option');
            altroOption.value = 'altro';
            altroOption.textContent = 'Altro';
            select.appendChild(altroOption);
        }
    }

    // Global functions for button clicks
    function showAddTankModal() {
        // Verifica che Bootstrap sia disponibile
        if (typeof bootstrap === 'undefined') {
            console.error('Bootstrap non è disponibile');
            return;
        }
        
        const modalElement = document.getElementById('addTankModal');
        if (!modalElement) {
            console.error('Modal element not found');
            return;
        }
        
        const modal = new bootstrap.Modal(modalElement);
        modal.show();
    }

    function refreshTankData() {
        if (window.serbatoiManager) {
            window.serbatoiManager.refreshTankData();
        }
    }

    function showTankOperations(tankId) {
        const modal = new bootstrap.Modal(document.getElementById('tankOperationsModal'));
        const modalElement = document.getElementById('tankOperationsModal');
        modalElement.setAttribute('data-tank-id', tankId);
        modal.show();
    }

    function showMovementHistory(tankId) {
        const modal = new bootstrap.Modal(document.getElementById('tankOperationsModal'));
        const modalElement = document.getElementById('tankOperationsModal');
        modalElement.setAttribute('data-tank-id', tankId);
        
        // Switch to history tab
        const historyTab = document.querySelector('[data-bs-target="#history-tab"]');
        if (historyTab) {
            historyTab.click();
        }
        
        modal.show();
    }



    function manualUpdate(tankId) {
        // Show operations modal in settings tab
        const modal = new bootstrap.Modal(document.getElementById('tankOperationsModal'));
        const modalElement = document.getElementById('tankOperationsModal');
        modalElement.setAttribute('data-tank-id', tankId);
        
        // Switch to settings tab
        const settingsTab = document.querySelector('[data-bs-target="#settings-tab"]');
        if (settingsTab) {
            settingsTab.click();
        }
        
        modal.show();
    }

    function deleteTank() {
        if (window.serbatoiManager) {
            window.serbatoiManager.deleteTank();
        }
    }

    // Initialize when DOM is ready
    document.addEventListener('DOMContentLoaded', function() {
        window.serbatoiManager = new SerbatoiManager();
    });

    // Cleanup on page unload
    window.addEventListener('beforeunload', function() {
        if (window.serbatoiManager && window.serbatoiManager.refreshInterval) {
            clearInterval(window.serbatoiManager.refreshInterval);
        }
    });
} 