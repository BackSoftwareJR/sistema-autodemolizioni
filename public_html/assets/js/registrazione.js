/**
 * JavaScript for the Registration page
 * Handles form tabs and copy functionality
 */

document.addEventListener('DOMContentLoaded', function() {
    // Initialize clipboard.js
    var clipboard = new ClipboardJS('.copy-btn');
    
    // Success feedback for copy
    clipboard.on('success', function(e) {
        // Change button style temporarily to show success
        var button = e.trigger;
        var originalClass = button.className;
        
        // Change to success style
        button.className = button.className.replace('btn-outline-primary', 'btn-success');
        
        // Show a tooltip or change icon
        var originalHTML = button.innerHTML;
        button.innerHTML = '<i class="fas fa-check"></i>';
        
        // Reset after a short delay
        setTimeout(function() {
            button.className = originalClass;
            button.innerHTML = originalHTML;
        }, 1500);
        
        e.clearSelection();
    });
    
    // Error handling
    clipboard.on('error', function(e) {
        var button = e.trigger;
        button.className = button.className.replace('btn-outline-primary', 'btn-danger');
        button.innerHTML = '<i class="fas fa-times"></i>';
        
        setTimeout(function() {
            button.className = button.className.replace('btn-danger', 'btn-outline-primary');
            button.innerHTML = '<i class="fas fa-copy"></i>';
        }, 1500);
    });
    
    // Tab navigation for registration form
    // Next tab buttons
    const nextTabButtons = document.querySelectorAll('.next-tab');
    nextTabButtons.forEach(button => {
        button.addEventListener('click', function() {
            const nextTabId = this.getAttribute('data-next');
            const nextTab = document.getElementById(nextTabId);
            if (nextTab) {
                nextTab.click();
            }
        });
    });
    
    // Previous tab buttons
    const prevTabButtons = document.querySelectorAll('.prev-tab');
    prevTabButtons.forEach(button => {
        button.addEventListener('click', function() {
            const prevTabId = this.getAttribute('data-prev');
            const prevTab = document.getElementById(prevTabId);
            if (prevTab) {
                prevTab.click();
            }
        });
    });
    
    // Form validation
    const form = document.querySelector('.needs-validation');
    if (form) {
        form.addEventListener('submit', function(event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
                
                // Find the first invalid field and switch to its tab
                const invalidFields = form.querySelectorAll(':invalid');
                if (invalidFields.length > 0) {
                    const invalidField = invalidFields[0];
                    const tabPane = invalidField.closest('.tab-pane');
                    if (tabPane) {
                        const tabId = tabPane.getAttribute('aria-labelledby');
                        const tab = document.getElementById(tabId);
                        if (tab) {
                            tab.click();
                            invalidField.focus();
                        }
                    }
                }
            }
            
            form.classList.add('was-validated');
        }, false);
    }
});
