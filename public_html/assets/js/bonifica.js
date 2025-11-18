/**
 * Bonifica.js - Gestione interattiva della sezione bonifica
 * Design Apple-style con workflow step-by-step
 */

$(document).ready(function() {
    console.log('Bonifica.js loaded');
    
    // Variables
    let currentStep = 'search';
    let selectedVehicle = null;
    let completedMaterials = {};
    let quantities = {};
    
    // Initialize
    initBonifica();
    
    function initBonifica() {
        // Get current step from URL
        const urlParams = new URLSearchParams(window.location.search);
        currentStep = urlParams.get('step') || 'search';
        
        // Initialize based on current step
        switch(currentStep) {
            case 'search':
                initSearchStep();
                break;
            case 'fluids':
                initFluidsStep();
                break;
            case 'filters':
                initFiltersStep();
                break;
            case 'components':
                initComponentsStep();
                break;
            case 'summary':
                initSummaryStep();
                break;
        }
        
        // Load saved data from localStorage
        loadSavedData();
    }
    
    function initSearchStep() {
        console.log('Initializing search step');
        
        // Real-time search
        $('#vehicle-search').on('input', function() {
            const searchTerm = $(this).val().trim();
            if (searchTerm.length >= 2) {
                searchVehicles(searchTerm);
            } else {
                $('#search-results').empty();
            }
        });
        
        // Show all vehicles button
        $('#showAllVehicles').on('click', function() {
            loadAllVehicles();
        });
    }
    
    function initFluidsStep() {
        console.log('Initializing fluids step');
        setupMaterialBoxes('fluids');
    }
    
    function initFiltersStep() {
        console.log('Initializing filters step');
        setupMaterialBoxes('filters');
    }
    
    function initComponentsStep() {
        console.log('Initializing components step');
        setupMaterialBoxes('components');
    }
    
    function initSummaryStep() {
        console.log('Initializing summary step');
        loadSummaryData();
    }
    
    function setupMaterialBoxes(stepType) {
        console.log('Setting up material boxes for:', stepType);
        
        // Make all material boxes clickable
        $('.component-card').off('click').on('click', function(e) {
            // Don't trigger if clicking on input or button
            if ($(e.target).is('input, button, .btn')) {
                return;
            }
            
            const box = $(this);
            const materialId = box.data('component');
            const materialName = box.find('h5').text().trim();
            
            console.log('Material box clicked:', materialId, materialName);
            
            // Show quantity input
            showQuantityInput(box, materialId, materialName);
        });
        
        // Handle quantity input submission
        $(document).on('keypress', '.quantity-input', function(e) {
            if (e.which === 13) { // Enter key
                e.preventDefault();
                const input = $(this);
                const box = input.closest('.material-box');
                const materialId = box.data('material');
                const quantity = parseFloat(input.val()) || 0;
                
                confirmQuantity(box, materialId, quantity);
            }
        });
        
        // Handle confirm button clicks
        $(document).on('click', '.confirm-quantity', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const btn = $(this);
            const box = btn.closest('.material-box');
            const materialId = box.data('material');
            const input = box.find('.quantity-input');
            const quantity = parseFloat(input.val()) || 0;
            
            confirmQuantity(box, materialId, quantity);
        });
        
        // Handle cancel button clicks
        $(document).on('click', '.cancel-quantity', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const btn = $(this);
            const box = btn.closest('.material-box');
            hideQuantityInput(box);
        });
        
        // Update next button state
        updateNextButton();
    }
    
    function showQuantityInput(box, materialId, materialName) {
        console.log('Showing quantity input for:', materialId);
        
        // Hide any other open inputs first
        $('.component-card').not(box).removeClass('editing');
        $('.component-card').not(box).find('.quantity-input-container').remove();
        
        // Add input container if not exists
        if (box.find('.quantity-input-container').length === 0) {
            const inputHtml = `
                <div class="quantity-input-container">
                    <div class="input-group mb-2">
                        <input type="number" class="form-control quantity-input" 
                               placeholder="Quantità" step="0.1" min="0">
                        <button class="btn btn-success confirm-quantity" type="button">
                            <i class="fas fa-check"></i>
                        </button>
                        <button class="btn btn-secondary cancel-quantity" type="button">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <div class="weight-display"></div>
                </div>
            `;
            box.append(inputHtml);
        }
        
        // Show input
        box.addClass('editing');
        box.find('.quantity-input').focus();
        
        // Always start with empty input for new bonifiche
        box.find('.quantity-input').val('');
        
        // Calculate and show weight (start with 0)
        updateWeightDisplay(box, materialId, 0);
        
        // Handle input changes
        box.find('.quantity-input').off('input').on('input', function() {
            const quantity = parseFloat($(this).val()) || 0;
            updateWeightDisplay(box, materialId, quantity);
        });
    }
    
    function hideQuantityInput(box) {
        console.log('Hiding quantity input');
        box.removeClass('editing');
        box.find('.quantity-input-container').remove();
    }
    
    function confirmQuantity(box, materialId, quantity) {
        console.log('Confirming quantity:', materialId, quantity);
        
        if (quantity <= 0) {
            alert('Inserisci una quantità valida maggiore di zero');
            return;
        }
        
        // Calculate weight
        const weight = calculateWeight(materialId, quantity);
        
        // Save quantity and weight
        quantities[materialId] = quantity;
        completedMaterials[materialId] = {
            quantity: quantity,
            weight: weight,
            timestamp: new Date().toISOString()
        };
        
        // Update box appearance
        box.removeClass('editing pending').addClass('completed');
        box.html(`
            <div class="material-header">
                <h5 class="material-title">${materialName}</h5>
                <div class="completion-badge">
                    <i class="fas fa-check-circle text-success"></i>
                </div>
            </div>
            <div class="material-details">
                <div class="quantity-info">
                    <span class="quantity-value">${quantity}</span>
                    <span class="quantity-unit">${getUnitForMaterial(materialId)}</span>
                </div>
                <div class="weight-info">
                    <span class="weight-value">${weight.toFixed(2)}</span>
                    <span class="weight-unit">kg</span>
                </div>
            </div>
        `);
        
        // Save to localStorage
        saveToLocalStorage();
        
        // Save to database
        saveStepData();
        
        // Update next button
        updateNextButton();
        
        // Show success feedback
        showSuccessFeedback(box);
    }
    
    function updateWeightDisplay(box, materialId, quantity) {
        const weight = calculateWeight(materialId, quantity);
        const weightDisplay = box.find('.weight-display');
        
        if (quantity > 0) {
            weightDisplay.html(`
                <small class="text-muted">
                    Peso calcolato: <strong>${weight.toFixed(2)} kg</strong>
                </small>
            `);
        } else {
            weightDisplay.empty();
        }
    }
    
    function calculateWeight(materialId, quantity) {
        const weightMappings = {
            'olio_motore': 0.9,
            'olio_cambio': 0.9,
            'liquido_raffreddamento': 1.1,
            'liquido_freni': 1.0,
            'liquido_lavavetri': 1.0,
            'carburante_residuo': 0.75,
            'filtro_olio': 0.3,
            'filtro_aria': 0.2,
            'filtro_carburante': 0.15,
            'batteria': 20,
            'pneumatici': 8,
            'climatizzatore': 1.0
        };
        
        const weightPerUnit = weightMappings[materialId] || 0;
        return quantity * weightPerUnit;
    }
    
    function getUnitForMaterial(materialId) {
        const unitMappings = {
            'olio_motore': 'L',
            'olio_cambio': 'L',
            'liquido_raffreddamento': 'L',
            'liquido_freni': 'L',
            'liquido_lavavetri': 'L',
            'carburante_residuo': 'L',
            'filtro_olio': 'pz',
            'filtro_aria': 'pz',
            'filtro_carburante': 'pz',
            'batteria': 'pz',
            'pneumatici': 'pz',
            'climatizzatore': 'kg'
        };
        
        return unitMappings[materialId] || 'pz';
    }
    
    function showSuccessFeedback(box) {
        // Add temporary success animation
        box.addClass('success-animation');
        setTimeout(() => {
            box.removeClass('success-animation');
        }, 1000);
    }
    
    function updateNextButton() {
        const totalMaterials = $('.component-card').length;
        const completedCount = Object.keys(completedMaterials).length;
        
        const nextBtn = $('#next-btn');
        if (nextBtn.length > 0) {
            if (completedCount > 0) {
                nextBtn.removeClass('btn-secondary').addClass('btn-primary');
                nextBtn.html(`Avanti (${completedCount}/${totalMaterials}) <i class="fas fa-arrow-right ms-2"></i>`);
            } else {
                nextBtn.removeClass('btn-primary').addClass('btn-secondary');
                nextBtn.html('Avanti <i class="fas fa-arrow-right ms-2"></i>');
            }
        }
    }
    
    function searchVehicles(searchTerm) {
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: {
                ajax: '1',
                action: 'search_vehicles',
                search: searchTerm
            },
            success: function(response) {
                if (response.success) {
                    displaySearchResults(response.vehicles);
                }
            },
            error: function() {
                console.error('Error searching vehicles');
            }
        });
    }
    
    function loadAllVehicles() {
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: {
                ajax: '1',
                action: 'get_all_vehicles'
            },
            success: function(response) {
                if (response.success) {
                    displaySearchResults(response.vehicles);
                }
            },
            error: function() {
                console.error('Error loading all vehicles');
            }
        });
    }
    
    function displaySearchResults(vehicles) {
        const resultsContainer = $('#search-results');
        resultsContainer.empty();
        
        if (vehicles.length === 0) {
            resultsContainer.html('<p class="text-muted">Nessun veicolo trovato</p>');
            return;
        }
        
        vehicles.forEach(vehicle => {
            const statusClass = getStatusClass(vehicle.stato_bonifica);
            const resultHtml = `
                <div class="vehicle-result" data-vehicle-id="${vehicle.id}">
                    <div class="vehicle-info">
                        <h6 class="vehicle-targa">${vehicle.targa}</h6>
                        <p class="vehicle-details">
                            ${vehicle.marca} ${vehicle.modello} - ${vehicle.proprietario}
                        </p>
                    </div>
                    <div class="vehicle-status">
                        <span class="badge ${statusClass}">${vehicle.stato_bonifica}</span>
                    </div>
                </div>
            `;
            resultsContainer.append(resultHtml);
        });
        
        // Make results clickable
        $('.vehicle-result').on('click', function() {
            const vehicleId = $(this).data('vehicle-id');
            window.location.href = `?step=fluids&vehicle_id=${vehicleId}`;
        });
    }
    
    function getStatusClass(status) {
        switch(status) {
            case 'Da Iniziare': return 'bg-secondary';
            case 'In Corso': return 'bg-warning';
            case 'Completata': return 'bg-success';
            default: return 'bg-secondary';
        }
    }
    
    function saveStepData() {
        const urlParams = new URLSearchParams(window.location.search);
        const vehicleId = urlParams.get('vehicle_id');
        
        if (!vehicleId) return;
        
        // Prepare data for current step
        const stepData = {};
        const stepQuantities = {};
        
        $('.component-card').each(function() {
            const materialId = $(this).data('component');
            const isCompleted = $(this).hasClass('completed');
            
            stepData[materialId] = isCompleted;
            if (isCompleted && quantities[materialId]) {
                stepQuantities[materialId] = quantities[materialId];
            }
        });
        
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: {
                ajax: '1',
                action: 'save_step',
                step: currentStep,
                data: stepData,
                quantities: stepQuantities
            },
            success: function(response) {
                if (response.success) {
                    console.log('Step data saved successfully');
                }
            },
            error: function() {
                console.error('Error saving step data');
            }
        });
    }
    
    function loadSummaryData() {
        // Load all completed materials for summary display
        const summaryContainer = $('#summary-content');
        if (summaryContainer.length > 0) {
            let totalQuantity = 0;
            let totalWeight = 0;
            
            Object.keys(completedMaterials).forEach(materialId => {
                const material = completedMaterials[materialId];
                totalQuantity += material.quantity;
                totalWeight += material.weight;
            });
            
            summaryContainer.html(`
                <div class="summary-stats">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="stat-card">
                                <h4>${Object.keys(completedMaterials).length}</h4>
                                <p>Materiali Bonificati</p>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="stat-card">
                                <h4>${totalQuantity.toFixed(2)}</h4>
                                <p>Quantità Totale</p>
                            </div>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-12">
                            <div class="stat-card">
                                <h4>${totalWeight.toFixed(2)} kg</h4>
                                <p>Peso Totale Registrato</p>
                            </div>
                        </div>
                    </div>
                </div>
            `);
        }
    }
    
    function saveToLocalStorage() {
        const data = {
            completedMaterials: completedMaterials,
            quantities: quantities,
            timestamp: new Date().toISOString()
        };
        
        const urlParams = new URLSearchParams(window.location.search);
        const vehicleId = urlParams.get('vehicle_id');
        const key = `bonifica_${vehicleId}_${currentStep}`;
        
        localStorage.setItem(key, JSON.stringify(data));
    }
    
    function loadSavedData() {
        const urlParams = new URLSearchParams(window.location.search);
        const vehicleId = urlParams.get('vehicle_id');
        
        if (!vehicleId) return;
        
        const key = `bonifica_${vehicleId}_${currentStep}`;
        const savedData = localStorage.getItem(key);
        
        if (savedData) {
            try {
                const data = JSON.parse(savedData);
                completedMaterials = data.completedMaterials || {};
                quantities = data.quantities || {};
                
                // Restore completed materials
                Object.keys(completedMaterials).forEach(materialId => {
                    const material = completedMaterials[materialId];
                    const box = $(`.component-card[data-component="${materialId}"]`);
                    
                    if (box.length > 0) {
                        const materialName = box.find('h5').text().trim();
                        box.removeClass('pending').addClass('completed');
                        box.html(`
                            <div class="material-header">
                                <h5 class="material-title">${materialName}</h5>
                                <div class="completion-badge">
                                    <i class="fas fa-check-circle text-success"></i>
                                </div>
                            </div>
                            <div class="material-details">
                                <div class="quantity-info">
                                    <span class="quantity-value">${material.quantity}</span>
                                    <span class="quantity-unit">${getUnitForMaterial(materialId)}</span>
                                </div>
                                <div class="weight-info">
                                    <span class="weight-value">${material.weight.toFixed(2)}</span>
                                    <span class="weight-unit">kg</span>
                                </div>
                            </div>
                        `);
                    }
                });
                
                updateNextButton();
                console.log('Saved data loaded');
            } catch (e) {
                console.error('Error loading saved data:', e);
            }
        }
    }
    
    // Navigation handlers
    $('#next-btn').on('click', function() {
        const nextStep = getNextStep(currentStep);
        if (nextStep) {
            const urlParams = new URLSearchParams(window.location.search);
            const vehicleId = urlParams.get('vehicle_id');
            window.location.href = `?step=${nextStep}&vehicle_id=${vehicleId}`;
        }
    });
    
    $('.btn-outline-secondary').on('click', function() {
        const prevStep = getPrevStep(currentStep);
        if (prevStep) {
            const urlParams = new URLSearchParams(window.location.search);
            const vehicleId = urlParams.get('vehicle_id');
            window.location.href = `?step=${prevStep}&vehicle_id=${vehicleId}`;
        }
    });
    
    function getNextStep(currentStep) {
        const steps = ['search', 'fluids', 'filters', 'components', 'summary'];
        const currentIndex = steps.indexOf(currentStep);
        return currentIndex < steps.length - 1 ? steps[currentIndex + 1] : null;
    }
    
    function getPrevStep(currentStep) {
        const steps = ['search', 'fluids', 'filters', 'components', 'summary'];
        const currentIndex = steps.indexOf(currentStep);
        return currentIndex > 0 ? steps[currentIndex - 1] : null;
    }
    
    // Complete bonifica
    $('#complete-btn').on('click', function() {
        const notes = $('#bonificaNotes').val() || '';
        
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: {
                ajax: '1',
                action: 'complete_bonifica',
                notes: notes
            },
            success: function(response) {
                if (response.success) {
                    alert('Bonifica completata con successo!');
                    window.location.href = '../pages/dashboard.php';
                } else {
                    alert('Errore durante il completamento della bonifica');
                }
            },
            error: function() {
                alert('Errore durante il completamento della bonifica');
            }
        });
    });
    
    // Handle existing complete buttons
    $(document).on('click', '.complete-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        const btn = $(this);
        const box = btn.closest('.component-card');
        const materialId = box.data('component');
        const input = box.find('.quantity-input');
        const quantity = parseFloat(input.val()) || 0;
        
        if (quantity > 0) {
            confirmQuantity(box, materialId, quantity);
        } else {
            alert('Inserisci una quantità valida maggiore di zero');
            input.focus();
        }
    });
});
