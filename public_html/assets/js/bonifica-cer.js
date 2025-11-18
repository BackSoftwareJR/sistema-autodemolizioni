/**
 * BONIFICA CER - JavaScript Completo
 * Gestione dinamica codici CER con caricamento AJAX
 * Integrazione con sistema esistente
 */

class BonificaCERManager {
    constructor() {
        this.cerCodes = [];
        this.completedCodes = new Set();
        this.vehicleId = null;
        this.currentQuantities = {};
        this.totalWeight = 0;
        this.apiEndpoint = '../pages/bonifica_cer_ajax.php';
        
        this.init();
    }
    
    init() {
        this.loadCERCodes();
        this.bindEvents();
        this.bindFilters();
        this.updateProgress();
    }
    
    /**
     * Carica i codici CER dal database via AJAX
     */
    async loadCERCodes() {
        try {
            this.showLoading(true);
            
            const response = await fetch(this.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    ajax: '1',
                    action: 'get_cer_codes',
                    vehicle_id: this.getVehicleId()
                })
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.cerCodes = data.codes;
                this.renderCERBoxes();
                this.loadSavedProgress();
            } else {
                this.showError('Errore nel caricamento dei codici CER: ' + data.message);
            }
        } catch (error) {
            this.showError('Errore di connessione: ' + error.message);
        } finally {
            this.showLoading(false);
        }
    }
    
    /**
     * Genera i box CER dinamicamente basati sui codici del database
     */
    renderCERBoxes() {
        const container = document.getElementById('cer-boxes-container');
        if (!container) return;
        
        container.innerHTML = '';
        
        this.cerCodes.forEach(code => {
            const boxElement = this.createCERBox(code);
            container.appendChild(boxElement);
        });
        
        // Animate entrance
        this.animateBoxes();
    }
    
    /**
     * Crea un singolo box CER
     */
    createCERBox(code) {
        const box = document.createElement('div');
        box.className = `cer-box cer-fade-in ${code.categoria}`;
        box.dataset.cerId = code.id;
        box.dataset.cerCode = code.codice_cer;
        box.dataset.cerDescription = code.descrizione.toLowerCase();
        box.dataset.cerCategory = code.categoria;
        
        // Icona automatica basata sulla descrizione
        const icon = this.getIconForCER(code.descrizione);
        
        // Controlla se questo CER è già stato completato per questo veicolo
        const isCompleted = this.completedCodes.has(code.id.toString());
        const savedQuantity = this.currentQuantities[code.id]?.quantity || 0;
        
        // IMPORTANTE: Per nuove bonifiche, l'input parte sempre da zero
        // Solo se è già stato bonificato per questo veicolo, mostra la quantità salvata
        const inputValue = isCompleted ? savedQuantity : '';
        const inputPlaceholder = isCompleted ? 'Quantità già inserita' : 'Inserisci quantità (parte da 0)';
        
        box.innerHTML = `
            <div class="cer-completion-indicator"></div>
            
            <div class="cer-box-icon">${icon}</div>
            
            <div class="cer-box-header">
                <span class="cer-code">${code.codice_cer}</span>
                <span class="cer-category-badge ${code.categoria}">${code.categoria}</span>
            </div>
            
            <div class="cer-description">
                ${code.descrizione}
            </div>
            
            <div class="cer-stock" id="stock-${code.id}">
                <div class="cer-stock-label">Giacenza attuale</div>
                <div class="cer-stock-value">
                    ${parseFloat(code.quantita_attuale || 0).toFixed(2)}
                    <span class="cer-stock-unit">${code.unita_misura}</span>
                </div>
            </div>
            
            <div class="cer-quantity-section" id="quantity-${code.id}">
                <div class="cer-input-group">
                    <input 
                        type="number" 
                        class="cer-quantity-input" 
                        placeholder="${inputPlaceholder}"
                        step="0.01"
                        min="0"
                        data-cer-id="${code.id}"
                        value="${inputValue}"
                        ${isCompleted ? 'readonly' : ''}
                    >
                    <span class="cer-unit-label">${code.unita_misura}</span>
                </div>
                
                <div class="cer-actions">
                    ${isCompleted ? `
                        <button class="cer-btn cer-btn-complete" onclick="cerManager.editQuantity(${code.id})">
                            ✏️ Modifica
                        </button>
                    ` : `
                        <button class="cer-btn cer-btn-complete" onclick="cerManager.confirmQuantity(${code.id})">
                            ✓ Conferma
                        </button>
                        <button class="cer-btn cer-btn-cancel" onclick="cerManager.cancelQuantity(${code.id})">
                            ✕ Annulla
                        </button>
                    `}
                </div>
            </div>
        `;
        
        // Aggiungi classe completed se già completato
        if (isCompleted) {
            box.classList.add('completed');
        }
        
        // Bind click event
        box.addEventListener('click', (e) => {
            if (!e.target.closest('.cer-quantity-section')) {
                this.toggleCERBox(code.id);
            }
        });
        
        return box;
    }
    
    /**
     * Ottiene l'icona automatica per il codice CER
     */
    getIconForCER(description) {
        const desc = description.toLowerCase();
        
        if (desc.includes('olio')) return '🛢️';
        if (desc.includes('gomme') || desc.includes('pneumatici')) return '🛞';
        if (desc.includes('autoveicoli') || desc.includes('auto')) return '🚗';
        if (desc.includes('filtri')) return '🔧';
        if (desc.includes('freni')) return '🛑';
        if (desc.includes('antigelo')) return '❄️';
        if (desc.includes('metalli') || desc.includes('ferro') || desc.includes('acciaio')) return '🔩';
        if (desc.includes('batterie')) return '🔋';
        if (desc.includes('marmitte') || desc.includes('catalizzatori')) return '🔧';
        if (desc.includes('motori')) return '⚙️';
        if (desc.includes('rame') || desc.includes('bronzo') || desc.includes('ottone')) return '🔶';
        if (desc.includes('vetro')) return '🪟';
        if (desc.includes('plastica')) return '🥤';
        if (desc.includes('tessuti') || desc.includes('tappezzeria')) return '🧵';
        if (desc.includes('liquidi')) return '💧';
        if (desc.includes('gas')) return '💨';
        if (desc.includes('terra') || desc.includes('sabbia')) return '🏔️';
        if (desc.includes('legno')) return '🪵';
        if (desc.includes('carta') || desc.includes('cartone')) return '📦';
        
        return '♻️'; // Icona di default
    }
    
    /**
     * Toggle stato del box CER
     */
    toggleCERBox(cerId) {
        const box = document.querySelector(`[data-cer-id="${cerId}"]`);
        const quantitySection = document.getElementById(`quantity-${cerId}`);
        
        if (box.classList.contains('completed')) {
            // Se è completato, permette di modificare
            this.editQuantity(cerId);
            return;
        }
        
        if (box.classList.contains('active')) {
            // Chiudi
            box.classList.remove('active');
            quantitySection.classList.remove('active');
        } else {
            // Chiudi tutti gli altri
            this.closeAllCERBoxes();
            
            // Apri questo
            box.classList.add('active');
            quantitySection.classList.add('active');
            
            // Focus sull'input
            setTimeout(() => {
                const input = quantitySection.querySelector('.cer-quantity-input');
                if (input && !input.readOnly) {
                    input.focus();
                }
            }, 100);
        }
    }
    
    /**
     * Chiudi tutti i box CER
     */
    closeAllCERBoxes() {
        document.querySelectorAll('.cer-box').forEach(box => {
            box.classList.remove('active');
        });
        
        document.querySelectorAll('.cer-quantity-section').forEach(section => {
            section.classList.remove('active');
        });
    }
    
    /**
     * Conferma quantità inserita
     */
    async confirmQuantity(cerId) {
        const input = document.querySelector(`[data-cer-id="${cerId}"] .cer-quantity-input`);
        const quantity = parseFloat(input.value);
        
        if (!quantity || quantity <= 0) {
            this.showError('Inserire una quantità valida');
            return;
        }
        
        const code = this.cerCodes.find(c => c.id == cerId);
        if (!code) return;
        
        // Calcola peso
        const weight = this.calculateWeight(code, quantity);
        
        try {
            this.showBoxLoading(cerId, true);
            
            const response = await fetch(this.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    ajax: '1',
                    action: 'save_cer_quantity',
                    vehicle_id: this.getVehicleId(),
                    cer_id: cerId,
                    quantity: quantity,
                    weight: weight
                })
            });
            
            const data = await response.json();
            
            if (data.success) {
                // Marca come completato
                this.markCERCompleted(cerId, quantity, weight);
                this.saveProgress();
                this.updateProgress();
                
                this.showSuccess('Quantità registrata con successo!');
            } else {
                this.showError('Errore nel salvataggio: ' + data.message);
            }
        } catch (error) {
            this.showError('Errore di connessione: ' + error.message);
        } finally {
            this.showBoxLoading(cerId, false);
        }
    }
    
    /**
     * Annulla inserimento quantità
     */
    cancelQuantity(cerId) {
        const box = document.querySelector(`[data-cer-id="${cerId}"]`);
        const input = box.querySelector('.cer-quantity-input');
        
        input.value = '';
        this.toggleCERBox(cerId);
    }
    
    /**
     * Modifica quantità già inserita
     */
    editQuantity(cerId) {
        const box = document.querySelector(`[data-cer-id="${cerId}"]`);
        const input = box.querySelector('.cer-quantity-input');
        const actions = box.querySelector('.cer-actions');
        
        // Rimuovi classe completed temporaneamente
        box.classList.remove('completed');
        
        // Abilita input
        input.readOnly = false;
        input.placeholder = 'Inserisci nuova quantità';
        
        // Cambia pulsanti
        actions.innerHTML = `
            <button class="cer-btn cer-btn-complete" onclick="cerManager.confirmQuantity(${cerId})">
                ✓ Conferma
            </button>
            <button class="cer-btn cer-btn-cancel" onclick="cerManager.cancelEdit(${cerId})">
                ✕ Annulla
            </button>
        `;
        
        // Focus sull'input
        input.focus();
        input.select();
    }
    
    /**
     * Annulla modifica quantità
     */
    cancelEdit(cerId) {
        const box = document.querySelector(`[data-cer-id="${cerId}"]`);
        const input = box.querySelector('.cer-quantity-input');
        const actions = box.querySelector('.cer-actions');
        const savedQuantity = this.currentQuantities[cerId]?.quantity || 0;
        
        // Ripristina classe completed
        box.classList.add('completed');
        
        // Ripristina input
        input.readOnly = true;
        input.value = savedQuantity;
        input.placeholder = 'Quantità già inserita per questo veicolo';
        
        // Ripristina pulsanti
        actions.innerHTML = `
            <button class="cer-btn cer-btn-complete" onclick="cerManager.editQuantity(${cerId})">
                ✏️ Modifica
            </button>
        `;
        
        this.toggleCERBox(cerId);
    }
    
    /**
     * Marca CER come completato
     */
    markCERCompleted(cerId, quantity, weight) {
        const box = document.querySelector(`[data-cer-id="${cerId}"]`);
        const quantitySection = document.getElementById(`quantity-${cerId}`);
        
        box.classList.remove('active');
        box.classList.add('completed');
        quantitySection.classList.remove('active');
        
        this.completedCodes.add(cerId.toString());
        this.currentQuantities[cerId] = { quantity, weight };
        
        // Aggiorna giacenza automaticamente
        this.updateStockDisplay(cerId, quantity);
        
        // Animazione di successo
        this.playSuccessAnimation(box);
    }
    
    /**
     * Aggiorna visualizzazione giacenza con animazione
     */
    updateStockDisplay(cerId, newQuantity) {
        const stockElement = document.getElementById(`stock-${cerId}`);
        const stockValue = stockElement?.querySelector('.cer-stock-value');
        const code = this.cerCodes.find(c => c.id == cerId);
        
        if (!stockElement || !stockValue || !code) return;
        
        // Calcola nuova giacenza
        const currentStock = parseFloat(code.quantita_attuale || 0);
        const newStock = currentStock + newQuantity;
        
        // Aggiorna valore
        stockValue.innerHTML = `
            ${newStock.toFixed(2)}
            <span class="cer-stock-unit">${code.unita_misura}</span>
        `;
        
        // Aggiungi classe per animazione
        stockElement.classList.add('cer-stock-updated');
        
        // Rimuovi classe dopo animazione
        setTimeout(() => {
            stockElement.classList.remove('cer-stock-updated');
        }, 2000);
        
        // Aggiorna anche il codice nel database per mantenere sincronizzazione
        code.quantita_attuale = newStock;
    }
    
    /**
     * Calcola peso basato su quantità e fattore di conversione
     */
    calculateWeight(code, quantity) {
        const conversionFactor = parseFloat(code.fattore_conversione || 1.0);
        return quantity * conversionFactor;
    }
    
    /**
     * Aggiorna barra di progresso
     */
    updateProgress() {
        const total = this.cerCodes.length;
        const completed = this.completedCodes.size;
        const percentage = total > 0 ? (completed / total) * 100 : 0;
        
        // Aggiorna progress bar
        const progressFill = document.querySelector('.cer-progress-fill');
        const progressText = document.querySelector('.cer-progress-text');
        const progressCounter = document.querySelector('.cer-progress-counter');
        
        if (progressFill) {
            progressFill.style.width = `${percentage}%`;
        }
        
        if (progressText) {
            progressText.textContent = `${completed} di ${total} codici completati`;
        }
        
        if (progressCounter) {
            progressCounter.textContent = `${completed}/${total}`;
        }
        
        // Aggiorna totali nel riepilogo
        this.updateSummary();
        
        // Aggiorna pulsante navigazione
        this.updateNavigationButton();
    }
    
    /**
     * Aggiorna riepilogo
     */
    updateSummary() {
        const totalQuantity = Object.values(this.currentQuantities)
            .reduce((sum, item) => sum + item.quantity, 0);
        
        const totalWeight = Object.values(this.currentQuantities)
            .reduce((sum, item) => sum + item.weight, 0);
        
        const pericolosiCount = Array.from(this.completedCodes)
            .filter(id => {
                const code = this.cerCodes.find(c => c.id == id);
                return code && code.categoria === 'pericoloso';
            }).length;
        
        // Aggiorna elementi del DOM
        const summaryQuantity = document.getElementById('summary-total-quantity');
        const summaryWeight = document.getElementById('summary-total-weight');
        const summaryPericolosi = document.getElementById('summary-pericolosi');
        const summaryCompleted = document.getElementById('summary-completed');
        
        if (summaryQuantity) summaryQuantity.textContent = totalQuantity.toFixed(2);
        if (summaryWeight) summaryWeight.textContent = totalWeight.toFixed(2) + ' kg';
        if (summaryPericolosi) summaryPericolosi.textContent = pericolosiCount;
        if (summaryCompleted) summaryCompleted.textContent = this.completedCodes.size;
    }
    
    /**
     * Aggiorna pulsante di navigazione
     */
    updateNavigationButton() {
        const nextBtn = document.getElementById('cer-next-btn');
        if (!nextBtn) return;
        
        const completed = this.completedCodes.size;
        const total = this.cerCodes.length;
        
        if (completed === 0) {
            nextBtn.textContent = 'Avanti';
            nextBtn.disabled = true;
            nextBtn.className = 'cer-nav-btn cer-nav-btn-next';
        } else if (completed === total) {
            nextBtn.textContent = `Completa Bonifica (${completed}/${total})`;
            nextBtn.disabled = false;
            nextBtn.className = 'cer-nav-btn cer-nav-btn-next completed';
        } else {
            nextBtn.textContent = `Avanti (${completed}/${total} completati)`;
            nextBtn.disabled = false;
            nextBtn.className = 'cer-nav-btn cer-nav-btn-next';
        }
    }
    
    /**
     * Salva progresso in localStorage
     */
    saveProgress() {
        const vehicleId = this.getVehicleId();
        if (!vehicleId) return;
        
        const progressData = {
            completedCodes: Array.from(this.completedCodes),
            quantities: this.currentQuantities,
            timestamp: new Date().toISOString()
        };
        
        localStorage.setItem(`bonifica_cer_${vehicleId}`, JSON.stringify(progressData));
    }
    
    /**
     * Carica progresso da localStorage
     */
    loadSavedProgress() {
        const vehicleId = this.getVehicleId();
        if (!vehicleId) return;
        
        const saved = localStorage.getItem(`bonifica_cer_${vehicleId}`);
        if (!saved) return;
        
        try {
            const progressData = JSON.parse(saved);
            
            this.completedCodes = new Set(progressData.completedCodes || []);
            this.currentQuantities = progressData.quantities || {};
            
            // Aggiorna UI
            this.updateProgress();
            
            // Aggiorna i box già completati
            this.completedCodes.forEach(cerId => {
                const box = document.querySelector(`[data-cer-id="${cerId}"]`);
                if (box) {
                    box.classList.add('completed');
                    
                    const input = box.querySelector('.cer-quantity-input');
                    const actions = box.querySelector('.cer-actions');
                    const quantity = this.currentQuantities[cerId]?.quantity || 0;
                    
                    if (input && actions) {
                        // IMPORTANTE: Mostra solo la quantità inserita per questo veicolo, NON la giacenza del serbatoio
                        input.value = quantity;
                        input.readOnly = true;
                        input.placeholder = 'Quantità già inserita per questo veicolo';
                        
                        actions.innerHTML = `
                            <button class="cer-btn cer-btn-complete" onclick="cerManager.editQuantity(${cerId})">
                                ✏️ Modifica
                            </button>
                        `;
                    }
                }
            });
            
        } catch (error) {
            console.error('Errore nel caricamento progresso:', error);
        }
    }
    
    /**
     * Utilità per ottenere vehicle ID
     */
    getVehicleId() {
        if (this.vehicleId) return this.vehicleId;
        
        // Prova da URL
        const urlParams = new URLSearchParams(window.location.search);
        this.vehicleId = urlParams.get('vehicle_id');
        
        // Prova da elemento nascosto nel DOM
        if (!this.vehicleId) {
            const hiddenInput = document.getElementById('current-vehicle-id');
            if (hiddenInput) this.vehicleId = hiddenInput.value;
        }
        
        return this.vehicleId;
    }
    
    /**
     * Mostra/nasconde loading generale
     */
    showLoading(show) {
        const loader = document.getElementById('cer-loading');
        if (loader) {
            loader.style.display = show ? 'block' : 'none';
        }
    }
    
    /**
     * Mostra loading per singolo box
     */
    showBoxLoading(cerId, show) {
        const box = document.querySelector(`[data-cer-id="${cerId}"]`);
        if (box) {
            if (show) {
                box.classList.add('loading');
            } else {
                box.classList.remove('loading');
            }
        }
    }
    
    /**
     * Mostra messaggio di errore
     */
    showError(message) {
        this.showNotification(message, 'error');
    }
    
    /**
     * Mostra messaggio di successo
     */
    showSuccess(message) {
        this.showNotification(message, 'success');
    }
    
    /**
     * Sistema di notifiche
     */
    showNotification(message, type = 'info') {
        // Rimuovi notifiche esistenti
        document.querySelectorAll('.cer-notification').forEach(n => n.remove());
        
        const notification = document.createElement('div');
        notification.className = `cer-notification cer-notification-${type}`;
        notification.innerHTML = `
            <span>${message}</span>
            <button onclick="this.parentElement.remove()">×</button>
        `;
        
        // Stili per notifica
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
        
        // Auto-remove dopo 5 secondi
        setTimeout(() => {
            if (notification.parentElement) {
                notification.remove();
            }
        }, 5000);
    }
    
    /**
     * Animazione di successo per box
     */
    playSuccessAnimation(box) {
        box.style.animation = 'successPulse 0.6s ease';
        
        setTimeout(() => {
            box.style.animation = '';
        }, 600);
    }
    
    /**
     * Anima l'entrata dei box
     */
    animateBoxes() {
        const boxes = document.querySelectorAll('.cer-box');
        boxes.forEach((box, index) => {
            setTimeout(() => {
                box.classList.add('cer-slide-up');
            }, index * 100);
        });
    }
    
    /**
     * Bind eventi globali
     */
    bindEvents() {
        // Enter per confermare input
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                const activeInput = document.querySelector('.cer-quantity-section.active .cer-quantity-input');
                if (activeInput) {
                    const cerId = activeInput.dataset.cerId;
                    this.confirmQuantity(cerId);
                }
            }
        });
        
        // Auto-save al blur dell'input
        document.addEventListener('blur', (e) => {
            if (e.target.classList.contains('cer-quantity-input')) {
                // Salva bozza
                const cerId = e.target.dataset.cerId;
                const value = e.target.value;
                if (value) {
                    localStorage.setItem(`cer_draft_${cerId}`, value);
                }
            }
        }, true);
        
        // Ripristina bozze
        document.addEventListener('focus', (e) => {
            if (e.target.classList.contains('cer-quantity-input')) {
                const cerId = e.target.dataset.cerId;
                const draft = localStorage.getItem(`cer_draft_${cerId}`);
                if (draft && !e.target.value) {
                    e.target.value = draft;
                }
            }
        }, true);
        
        // Bind vehicle search
        this.bindVehicleSearch();
        
        // Load radiated vehicles on page load
        this.loadRadiatedVehicles();
    }
    
    /**
     * Debounce function
     */
    debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }
    
    /**
     * Bind filtri CER
     */
    bindFilters() {
        // Category filter
        const categoryFilter = document.getElementById('cer-category-filter');
        if (categoryFilter) {
            categoryFilter.addEventListener('change', () => {
                this.applyFilters();
            });
        }
        
        // Search filter - AJAX in tempo reale
        const searchFilter = document.getElementById('cer-search');
        if (searchFilter) {
            searchFilter.addEventListener('input', this.debounce((e) => {
                const query = e.target.value.trim();
                if (query.length >= 2) {
                    this.searchCERCodes(query);
                } else {
                    this.renderCERBoxes(); // Mostra tutti i codici
                }
            }, 300));
        }
        
        // Show/hide completed
        const showCompleted = document.getElementById('cer-show-completed');
        if (showCompleted) {
            showCompleted.addEventListener('change', () => {
                this.applyFilters();
            });
        }
    }
    
    /**
     * Ricerca codici CER via AJAX
     */
    async searchCERCodes(query) {
        try {
            const response = await fetch(this.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    ajax: '1',
                    action: 'search_cer_codes',
                    query: query,
                    vehicle_id: this.getVehicleId()
                })
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.cerCodes = data.codes;
                this.renderCERBoxes();
                this.loadSavedProgress(); // Ripristina progresso salvato
            } else {
                console.error('Errore nella ricerca CER:', data.message);
            }
        } catch (error) {
            console.error('Errore di connessione:', error.message);
        }
    }
    
    /**
     * Applica filtri ai box CER
     */
    applyFilters() {
        const categoryFilter = document.getElementById('cer-category-filter')?.value || '';
        const searchFilter = document.getElementById('cer-search')?.value.toLowerCase() || '';
        const showCompleted = document.getElementById('cer-show-completed')?.checked || false;
        
        const boxes = document.querySelectorAll('.cer-box');
        let visibleCount = 0;
        
        boxes.forEach(box => {
            const category = box.dataset.cerCategory;
            const code = box.dataset.cerCode;
            const description = box.dataset.cerDescription;
            const isCompleted = box.classList.contains('completed');
            
            // Filtro categoria
            const categoryMatch = !categoryFilter || category === categoryFilter;
            
            // Filtro ricerca
            const searchMatch = !searchFilter || 
                code.includes(searchFilter) || 
                description.includes(searchFilter);
            
            // Filtro completati
            const completedMatch = showCompleted || !isCompleted;
            
            // Mostra/nascondi box
            if (categoryMatch && searchMatch && completedMatch) {
                box.classList.remove('hidden');
                visibleCount++;
            } else {
                box.classList.add('hidden');
            }
        });
        
        // Mostra messaggio "nessun risultato"
        const noResults = document.getElementById('cer-no-results');
        if (noResults) {
            if (visibleCount === 0) {
                noResults.style.display = 'block';
            } else {
                noResults.style.display = 'none';
            }
        }
    }
    
    /**
     * Bind vehicle search functionality
     */
    bindVehicleSearch() {
        const searchInput = document.getElementById('vehicle-search');
        if (!searchInput) return;
        
        let searchTimeout;
        
        searchInput.addEventListener('input', (e) => {
            const query = e.target.value.trim();
            
            // Clear previous timeout
            clearTimeout(searchTimeout);
            
            if (query.length < 2) {
                this.hideSearchResults();
                return;
            }
            
            // Show loading
            this.showSearchLoading(true);
            
            // Debounce search
            searchTimeout = setTimeout(() => {
                this.searchVehicles(query);
            }, 300);
        });
        
        // Clear search on escape
        searchInput.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                e.target.value = '';
                this.hideSearchResults();
            }
        });
    }
    
    /**
     * Load radiated vehicles for the main list
     */
    async loadRadiatedVehicles() {
        try {
            const response = await fetch(this.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    ajax: '1',
                    action: 'get_radiated_vehicles'
                })
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.renderRadiatedVehicles(data.vehicles);
            } else {
                console.error('Errore nel caricamento veicoli radiati:', data.message);
            }
        } catch (error) {
            console.error('Errore di connessione:', error.message);
        }
    }
    
    /**
     * Search vehicles across all states
     */
    async searchVehicles(query) {
        try {
            const response = await fetch(this.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    ajax: '1',
                    action: 'search_vehicles',
                    query: query
                })
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.renderSearchResults(data.vehicles, query);
            } else {
                this.showSearchError('Errore nella ricerca: ' + data.message);
            }
        } catch (error) {
            this.showSearchError('Errore di connessione: ' + error.message);
        } finally {
            this.showSearchLoading(false);
        }
    }
    
    /**
     * Render radiated vehicles in the main list
     */
    renderRadiatedVehicles(vehicles) {
        const container = document.getElementById('recent-vehicles');
        if (!container) return;
        
        if (!vehicles || vehicles.length === 0) {
            container.innerHTML = `
                <div class="no-vehicles">
                    <div class="no-vehicles-icon">🚗</div>
                    <h5>Nessun veicolo radiato</h5>
                    <p>Non ci sono veicoli con stato "Radiato" disponibili per la bonifica</p>
                </div>
            `;
            return;
        }
        
        container.innerHTML = vehicles.map(vehicle => this.createVehicleCard(vehicle, false)).join('');
    }
    
    /**
     * Render search results
     */
    renderSearchResults(vehicles, query) {
        const container = document.getElementById('search-results-list');
        const section = document.getElementById('search-results-section');
        
        if (!container || !section) return;
        
        if (!vehicles || vehicles.length === 0) {
            container.innerHTML = `
                <div class="no-results">
                    <div class="no-results-icon">🔍</div>
                    <h5>Nessun risultato trovato</h5>
                    <p>Nessun veicolo trovato per: "${query}"</p>
                </div>
            `;
            section.style.display = 'block';
            return;
        }
        
        container.innerHTML = vehicles.map(vehicle => this.createVehicleCard(vehicle, true)).join('');
        section.style.display = 'block';
    }
    
    /**
     * Create vehicle card
     */
    createVehicleCard(vehicle, isSearchResult = false) {
        const statusClass = vehicle.stato === 'radiato' ? 'status-radiato' : 'status-other';
        const statusIcon = vehicle.stato === 'radiato' ? '<i class="fas fa-check"></i>' : '<i class="fas fa-exclamation-triangle"></i>';
        const statusText = vehicle.stato === 'radiato' ? 'Pronto per Bonifica' : 'Richiede Radiazione';
        
        const warningClass = vehicle.stato !== 'radiato' ? 'vehicle-warning' : '';
        const warningMessage = vehicle.stato !== 'radiato' ? 
            `<div class="vehicle-warning-message">
                <i class="fas fa-exclamation-triangle"></i> Questo veicolo non è ancora radiato. È necessario completare la radiazione prima della bonifica.
            </div>` : '';
        
        return `
            <div class="vehicle-card ${warningClass}" onclick="cerManager.selectVehicle(${vehicle.id}, '${vehicle.stato}')">
                <div class="vehicle-card-header">
                    <div class="vehicle-info">
                        <h5>${vehicle.marca} ${vehicle.modello}</h5>
                        <div class="vehicle-details">
                            <span class="vehicle-targa">${vehicle.targa}</span>
                            <span class="vehicle-telaio">${vehicle.telaio}</span>
                        </div>
                        <div class="vehicle-owner">${vehicle.proprietario}</div>
                    </div>
                    <div class="vehicle-status">
                        <span class="status-badge ${statusClass}">
                            ${statusIcon} ${statusText}
                        </span>
                    </div>
                </div>
                ${warningMessage}
                <div class="vehicle-card-actions">
                    <button class="btn-select-vehicle" onclick="event.stopPropagation(); cerManager.selectVehicle(${vehicle.id}, '${vehicle.stato}')">
                        ${vehicle.stato === 'radiato' ? '<i class="fas fa-truck"></i> Inizia Bonifica' : '<i class="fas fa-clipboard-list"></i> Vedi Dettagli'}
                    </button>
                </div>
            </div>
        `;
    }
    
    /**
     * Select vehicle for bonifica
     */
    selectVehicle(vehicleId, status) {
        if (status !== 'radiato') {
            // Show warning but allow proceeding
            const proceed = confirm(
                '⚠️ ATTENZIONE: Questo veicolo non è ancora radiato.\n\n' +
                'È necessario completare la radiazione prima della bonifica CER.\n\n' +
                'Vuoi comunque procedere alla bonifica? (Non raccomandato)'
            );
            
            if (!proceed) {
                return;
            }
        }
        
        // Navigate to bonifica page
        window.location.href = `?step=cer&vehicle_id=${vehicleId}`;
    }
    
    /**
     * Hide search results
     */
    hideSearchResults() {
        const section = document.getElementById('search-results-section');
        if (section) {
            section.style.display = 'none';
        }
    }
    
    /**
     * Show search loading
     */
    showSearchLoading(show) {
        const spinner = document.getElementById('search-spinner');
        if (spinner) {
            spinner.style.display = show ? 'flex' : 'none';
        }
    }
    
    /**
     * Show search error
     */
    showSearchError(message) {
        const container = document.getElementById('search-results-list');
        if (container) {
            container.innerHTML = `
                <div class="search-error">
                    <div class="search-error-icon">❌</div>
                    <h5>Errore nella ricerca</h5>
                    <p>${message}</p>
                </div>
            `;
        }
    }
    
    /**
     * Completa l'intera bonifica
     */
    async completeBonifica() {
        if (this.completedCodes.size === 0) {
            this.showError('Completare almeno un codice CER prima di procedere');
            return;
        }
        
        try {
            this.showLoading(true);
            
            const response = await fetch(this.apiEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    ajax: '1',
                    action: 'complete_bonifica',
                    vehicle_id: this.getVehicleId(),
                    completed_codes: JSON.stringify(Array.from(this.completedCodes)),
                    quantities: JSON.stringify(this.currentQuantities)
                })
            });
            
            const data = await response.json();
            
            if (data.success) {
                // Rimuovi dati salvati
                const vehicleId = this.getVehicleId();
                localStorage.removeItem(`bonifica_cer_${vehicleId}`);
                
                this.showSuccess('Bonifica completata con successo!');
                
                // Aggiorna il progresso e il riepilogo
                this.updateProgress();
                this.updateSummary();
                
                // Disabilita il pulsante "Completa Bonifica" e cambia il testo
                const nextBtn = document.getElementById('cer-next-btn');
                if (nextBtn) {
                    nextBtn.disabled = true;
                    nextBtn.innerHTML = '<i class="fas fa-check"></i> Bonifica Completata';
                    nextBtn.style.background = 'var(--success-color)';
                }
                
                // Mostra il pulsante "Nuova Bonifica"
                const newBtn = document.getElementById('cer-new-btn');
                if (newBtn) {
                    newBtn.style.display = 'flex';
                }
                
                // Aggiorna il testo del progresso
                const progressText = document.getElementById('progress-text');
                if (progressText) {
                    progressText.textContent = 'Bonifica completata con successo!';
                }
                
                // Mostra un messaggio di conferma più dettagliato
                setTimeout(() => {
                    this.showNotification(
                        `Bonifica completata! ${this.completedCodes.size} codici CER processati. ` +
                        `Peso totale: ${this.totalWeight.toFixed(2)} kg.`,
                        'success'
                    );
                }, 1000);
                
            } else {
                this.showError('Errore nel completamento: ' + data.message);
            }
        } catch (error) {
            this.showError('Errore di connessione: ' + error.message);
        } finally {
            this.showLoading(false);
        }
    }
}

// Inizializza quando il DOM è pronto
document.addEventListener('DOMContentLoaded', () => {
    window.cerManager = new BonificaCERManager();
});

// CSS dinamico per animazioni
const style = document.createElement('style');
style.textContent = `
    @keyframes successPulse {
        0% { transform: scale(1); }
        50% { transform: scale(1.05); box-shadow: 0 8px 25px rgba(52, 199, 89, 0.3); }
        100% { transform: scale(1); }
    }
    
    @keyframes slideIn {
        from {
            opacity: 0;
            transform: translateX(100%);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }
`;
document.head.appendChild(style); 