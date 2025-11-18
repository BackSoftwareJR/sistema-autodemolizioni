/**
 * Main JavaScript file for the Auto Demolition Management System
 */

document.addEventListener('DOMContentLoaded', function() {
    // Initialize tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    var tooltipList = tooltipTriggerList.map(function(tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
    
    // Initialize popovers
    var popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    var popoverList = popoverTriggerList.map(function(popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });
    
    // Auto-hide alerts after 5 seconds
    setTimeout(function() {
        var alerts = document.querySelectorAll('.alert:not(.alert-permanent)');
        alerts.forEach(function(alert) {
            var bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);
    
    // Confirm delete actions
    document.querySelectorAll('.confirm-delete').forEach(function(element) {
        element.addEventListener('click', function(e) {
            if (!confirm('Sei sicuro di voler eliminare questo elemento? Questa azione non può essere annullata.')) {
                e.preventDefault();
                return false;
            }
        });
    });
    
    // Form validation
    var forms = document.querySelectorAll('.needs-validation');
    Array.prototype.slice.call(forms).forEach(function(form) {
        form.addEventListener('submit', function(event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        }, false);
    });
    
    // Toggle password visibility
    document.querySelectorAll('.toggle-password').forEach(function(button) {
        button.addEventListener('click', function() {
            var input = document.querySelector(button.getAttribute('data-target'));
            if (input.type === 'password') {
                input.type = 'text';
                button.innerHTML = '<i class="fas fa-eye-slash"></i>';
            } else {
                input.type = 'password';
                button.innerHTML = '<i class="fas fa-eye"></i>';
            }
        });
    });
    
    // Datepicker initialization for date inputs
    document.querySelectorAll('.datepicker').forEach(function(input) {
        if (typeof flatpickr !== 'undefined') {
            flatpickr(input, {
                dateFormat: "d/m/Y",
                locale: "it"
            });
        }
    });
    
    // Copy to clipboard functionality
    document.querySelectorAll('.copy-to-clipboard').forEach(function(button) {
        button.addEventListener('click', function() {
            var text = document.querySelector(button.getAttribute('data-target')).value;
            navigator.clipboard.writeText(text).then(function() {
                // Show success message
                var originalText = button.innerHTML;
                button.innerHTML = '<i class="fas fa-check"></i> Copiato!';
                setTimeout(function() {
                    button.innerHTML = originalText;
                }, 2000);
            }, function() {
                // Show error message
                alert('Impossibile copiare il testo negli appunti');
            });
        });
    });
    
    // Print functionality
    document.querySelectorAll('.print-content').forEach(function(button) {
        button.addEventListener('click', function() {
            var contentId = button.getAttribute('data-target');
            var content = document.querySelector(contentId);
            
            if (content) {
                var printWindow = window.open('', '_blank');
                printWindow.document.write('<html><head><title>Stampa</title>');
                printWindow.document.write('<link rel="stylesheet" href="' + window.location.origin + '/autodemolizioni/assets/css/style.css">');
                printWindow.document.write('</head><body>');
                printWindow.document.write(content.innerHTML);
                printWindow.document.write('</body></html>');
                printWindow.document.close();
                printWindow.focus();
                
                // Wait for resources to load before printing
                setTimeout(function() {
                    printWindow.print();
                    printWindow.close();
                }, 500);
            }
        });
    });
    
    // Dynamic form fields
    var addFieldButtons = document.querySelectorAll('.add-field');
    addFieldButtons.forEach(function(button) {
        button.addEventListener('click', function() {
            var container = document.querySelector(button.getAttribute('data-container'));
            var template = document.querySelector(button.getAttribute('data-template'));
            
            if (container && template) {
                var clone = template.content.cloneNode(true);
                var index = container.querySelectorAll('.dynamic-field').length;
                
                // Update IDs and names with new index
                clone.querySelectorAll('[id], [name], [for]').forEach(function(el) {
                    if (el.hasAttribute('id')) {
                        el.id = el.id.replace(/\[INDEX\]/g, '[' + index + ']');
                    }
                    if (el.hasAttribute('name')) {
                        el.name = el.name.replace(/\[INDEX\]/g, '[' + index + ']');
                    }
                    if (el.hasAttribute('for')) {
                        el.setAttribute('for', el.getAttribute('for').replace(/\[INDEX\]/g, '[' + index + ']'));
                    }
                });
                
                // Add remove button event listener
                var removeButton = clone.querySelector('.remove-field');
                if (removeButton) {
                    removeButton.addEventListener('click', function() {
                        this.closest('.dynamic-field').remove();
                    });
                }
                
                container.appendChild(clone);
            }
        });
    });
    
    // Search functionality for tables
    document.querySelectorAll('.table-search').forEach(function(input) {
        input.addEventListener('keyup', function() {
            var table = document.querySelector(input.getAttribute('data-table'));
            var value = this.value.toLowerCase();
            
            if (table) {
                var rows = table.querySelectorAll('tbody tr');
                
                rows.forEach(function(row) {
                    var text = row.textContent.toLowerCase();
                    row.style.display = text.indexOf(value) > -1 ? '' : 'none';
                });
            }
        });
    });
});
