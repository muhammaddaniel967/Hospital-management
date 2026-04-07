/**
 * Chatbox Management - Admin Module
 * Handles chat settings and FAQ CRUD operations
 */

(function() {
    'use strict';
    
    const ChatboxManager = {
        apiPath: 'modules/chatbox_api.php',
        settings: null,
        faqs: [],
        currentTab: 'settings',
        
        init: function() {
            console.log('Initializing Chatbox Manager...');
            this.setupEventListeners();
            this.loadSettings();
            this.loadFAQs();
            
            // Re-setup event listeners after FAQs are loaded (in case table wasn't ready)
            setTimeout(() => {
                this.setupFAQEventDelegation();
            }, 500);
        },
        
        setupEventListeners: function() {
            const container = document.getElementById('chatboxManagement');
            if (!container) {
                console.error('Chatbox management container not found');
                return;
            }
            
            // Tab switching
            document.querySelectorAll('.chatbox-tab').forEach(tab => {
                tab.addEventListener('click', (e) => {
                    const tabName = e.target.getAttribute('data-tab');
                    this.switchTab(tabName);
                });
            });
            
            // Settings form
            const settingsForm = document.getElementById('settingsForm');
            if (settingsForm) {
                settingsForm.addEventListener('submit', (e) => {
                    e.preventDefault();
                    this.saveSettings();
                });
            }
            
            const settingsCancel = document.getElementById('settingsCancel');
            if (settingsCancel) {
                settingsCancel.addEventListener('click', () => {
                    this.loadSettings(); // Reload to reset form
                });
            }
            
            // FAQ form
            const faqForm = document.getElementById('faqForm');
            if (faqForm) {
                faqForm.addEventListener('submit', (e) => {
                    e.preventDefault();
                    this.saveFAQ();
                });
            }
            
            const faqCancel = document.getElementById('faqCancel');
            if (faqCancel) {
                faqCancel.addEventListener('click', () => {
                    this.closeFAQModal();
                });
            }
            
            // Add FAQ button
            const btnAddFAQ = document.getElementById('btnAddFAQ');
            if (btnAddFAQ) {
                btnAddFAQ.addEventListener('click', () => {
                    this.openFAQModal();
                });
            }
            
            // FAQ Modal close
            const faqModalClose = document.getElementById('faqModalClose');
            if (faqModalClose) {
                faqModalClose.addEventListener('click', () => {
                    this.closeFAQModal();
                });
            }
            
            // Setup FAQ event delegation (will be called again after table renders)
            this.setupFAQEventDelegation();
            
            // ESC to close modal
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    const modal = document.getElementById('faqModal');
                    if (modal && modal.classList.contains('active')) {
                        this.closeFAQModal();
                    }
                }
            });
        },
        
        setupFAQEventDelegation: function() {
            const faqsTableBody = document.getElementById('faqsTableBody');
            if (!faqsTableBody) {
                console.warn('faqsTableBody not found, will retry after render');
                return;
            }
            
            // Use a flag to prevent duplicate listeners
            if (faqsTableBody.hasAttribute('data-listener-attached')) {
                console.log('Event listener already attached to tbody');
                return;
            }
            
            // Mark as attached
            faqsTableBody.setAttribute('data-listener-attached', 'true');
            
            // Single unified click handler
            const clickHandler = (e) => {
                // Find the button (handle clicks on button, icon, or text inside)
                let button = null;
                
                if (e.target.tagName === 'BUTTON' && e.target.hasAttribute('data-action')) {
                    button = e.target;
                } else if (e.target.closest('button[data-action]')) {
                    button = e.target.closest('button[data-action]');
                } else if (e.target.tagName === 'I' && e.target.closest('button[data-action]')) {
                    button = e.target.closest('button[data-action]');
                }
                
                if (!button) {
                    return; // Not a button click
                }
                
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                
                const action = button.getAttribute('data-action');
                const idStr = button.getAttribute('data-id');
                
                console.log('=== FAQ BUTTON CLICKED ===');
                console.log('Action:', action);
                console.log('ID:', idStr);
                console.log('Button element:', button);
                console.log('Target element:', e.target);
                
                if (!action || !idStr) {
                    console.warn('Missing action or id:', { action, idStr, button });
                    return;
                }
                
                const id = parseInt(idStr);
                if (isNaN(id) || id <= 0) {
                    console.error('Invalid FAQ ID:', idStr);
                    return;
                }
                
                console.log('Calling handler for:', action, 'with ID:', id);
                
                if (action === 'edit-faq') {
                    console.log('Edit FAQ called');
                    this.editFAQ(id);
                } else if (action === 'delete-faq') {
                    console.log('Delete FAQ called');
                    this.deleteFAQ(id);
                }
            };
            
            // Add listener in capture phase (fires first, before other handlers)
            faqsTableBody.addEventListener('click', clickHandler, { capture: true, passive: false });
            
            // Also add in bubble phase as backup
            faqsTableBody.addEventListener('click', clickHandler, { capture: false, passive: false });
            
            // Add mousedown as ultimate fallback
            faqsTableBody.addEventListener('mousedown', (e) => {
                const button = e.target.closest('button[data-action]');
                if (button) {
                    e.preventDefault();
                    clickHandler(e);
                }
            }, { capture: true, passive: false });
            
            console.log('FAQ event delegation set up on tbody (capture + bubble + mousedown)');
        },
        
        switchTab: function(tabName) {
            this.currentTab = tabName;
            
            // Update tab buttons
            document.querySelectorAll('.chatbox-tab').forEach(tab => {
                tab.classList.remove('active');
                if (tab.getAttribute('data-tab') === tabName) {
                    tab.classList.add('active');
                }
            });
            
            // Update tab content
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.remove('active');
            });
            
            const activeTab = document.getElementById(tabName + 'Tab');
            if (activeTab) {
                activeTab.classList.add('active');
            }
        },
        
        loadSettings: function() {
            fetch(`${this.apiPath}?action=settings`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.data) {
                        this.settings = data.data;
                        this.populateSettingsForm();
                        this.hideSetupMessage();
                    } else {
                        console.error('Failed to load settings:', data.message);
                        if (data.error_type === 'missing_table') {
                            this.showSetupMessage('settings');
                        } else {
                            this.showError(data.message || 'Failed to load settings');
                        }
                    }
                })
                .catch(error => {
                    console.error('Error loading settings:', error);
                    this.showSetupMessage('settings');
                });
        },
        
        populateSettingsForm: function() {
            if (!this.settings) return;
            
            document.getElementById('settingsId').value = this.settings.id || 0;
            document.getElementById('chatTitle').value = this.settings.title || '';
            document.getElementById('welcomeMessage').value = this.settings.welcome_message || '';
            document.getElementById('fallbackMessage').value = this.settings.fallback_message || '';
            document.getElementById('businessHoursMessage').value = this.settings.business_hours_message || '';
            
            this.clearFormErrors('settingsForm');
        },
        
        saveSettings: function() {
            const form = document.getElementById('settingsForm');
            const formData = new FormData(form);
            
            // Clear errors
            this.clearFormErrors('settingsForm');
            
            // Validate
            const title = formData.get('title')?.trim() || '';
            const welcomeMessage = formData.get('welcome_message')?.trim() || '';
            const fallbackMessage = formData.get('fallback_message')?.trim() || '';
            
            let hasErrors = false;
            
            if (!title) {
                this.showFieldError('title', 'Title is required');
                hasErrors = true;
            }
            
            if (!welcomeMessage) {
                this.showFieldError('welcome_message', 'Welcome message is required');
                hasErrors = true;
            }
            
            if (!fallbackMessage) {
                this.showFieldError('fallback_message', 'Fallback message is required');
                hasErrors = true;
            }
            
            if (hasErrors) return;
            
            const saveData = new FormData();
            saveData.append('action', 'save_settings');
            saveData.append('id', formData.get('id'));
            saveData.append('title', title);
            saveData.append('welcome_message', welcomeMessage);
            saveData.append('fallback_message', fallbackMessage);
            saveData.append('business_hours_message', formData.get('business_hours_message')?.trim() || '');
            
            const saveBtn = form.querySelector('button[type="submit"]');
            const originalText = saveBtn ? saveBtn.innerHTML : '';
            
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            }
            
            fetch(this.apiPath, {
                method: 'POST',
                body: saveData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    this.showNotification('Settings saved successfully', 'success');
                    this.loadSettings();
                } else {
                    this.showError(data.message || 'Failed to save settings');
                }
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = originalText;
                }
            })
            .catch(error => {
                console.error('Error saving settings:', error);
                this.showError('Failed to save settings. Please try again.');
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = originalText;
                }
            });
        },
        
        loadFAQs: function() {
            fetch(`${this.apiPath}?action=faqs`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && Array.isArray(data.data)) {
                        this.faqs = data.data;
                        this.renderFAQs();
                        this.hideSetupMessage();
                    } else {
                        console.error('Failed to load FAQs:', data.message);
                        if (data.error_type === 'missing_table') {
                            this.showSetupMessage('faqs');
                        } else {
                            this.showError(data.message || 'Failed to load FAQs');
                        }
                        this.faqs = [];
                        this.renderFAQs();
                    }
                })
                .catch(error => {
                    console.error('Error loading FAQs:', error);
                    this.showSetupMessage('faqs');
                    this.faqs = [];
                    this.renderFAQs();
                });
        },
        
        renderFAQs: function() {
            const tbody = document.getElementById('faqsTableBody');
            if (!tbody) {
                console.error('FAQs table body not found');
                return;
            }
            
            if (this.faqs.length === 0) {
                tbody.innerHTML = '<tr><td colspan="4" class="empty-state">No FAQs found. Click "Add FAQ" to get started.</td></tr>';
                return;
            }
            
            tbody.innerHTML = this.faqs.map(faq => {
                const statusBadge = faq.is_active == 1 
                    ? '<span class="status-badge active">Active</span>'
                    : '<span class="status-badge inactive">Inactive</span>';
                
                const answerPreview = faq.answer.length > 100 
                    ? faq.answer.substring(0, 100) + '...'
                    : faq.answer;
                
                // Ensure ID is valid
                const faqId = parseInt(faq.id) || 0;
                if (faqId <= 0) {
                    console.warn('Invalid FAQ ID:', faq);
                    return '';
                }
                
                return `
                    <tr data-faq-id="${faqId}" style="position: relative; z-index: 1;">
                        <td><strong>${this.escapeHtml(faq.keyword)}</strong></td>
                        <td>${this.escapeHtml(answerPreview)}</td>
                        <td>${statusBadge}</td>
                        <td style="white-space: nowrap; position: relative; z-index: 100;">
                            <button type="button" 
                                    class="btn-action btn-edit" 
                                    data-action="edit-faq" 
                                    data-id="${faqId}" 
                                    onclick="return false;"
                                    style="pointer-events: auto !important; z-index: 101 !important; position: relative !important; cursor: pointer !important;">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                            <button type="button" 
                                    class="btn-action btn-delete" 
                                    data-action="delete-faq" 
                                    data-id="${faqId}" 
                                    onclick="return false;"
                                    style="pointer-events: auto !important; z-index: 101 !important; position: relative !important; cursor: pointer !important;">
                                <i class="fas fa-trash"></i> Delete
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');
            
            console.log('FAQs rendered:', this.faqs.length, 'items');
            
            // Re-setup event delegation after rendering
            setTimeout(() => {
                this.setupFAQEventDelegation();
            }, 100);
        },
        
        openFAQModal: function(faqId = null) {
            const modal = document.getElementById('faqModal');
            const form = document.getElementById('faqForm');
            const title = document.getElementById('faqModalTitle');
            
            if (!modal || !form) return;
            
            if (faqId) {
                // Edit mode
                if (title) title.textContent = 'Edit FAQ';
                this.loadFAQ(faqId);
            } else {
                // Add mode
                if (title) title.textContent = 'Add FAQ';
                form.reset();
                document.getElementById('faqId').value = '0';
                document.getElementById('faqStatus').value = '1';
                this.clearFormErrors('faqForm');
            }
            
            modal.classList.add('active');
        },
        
        closeFAQModal: function() {
            const modal = document.getElementById('faqModal');
            if (modal) {
                modal.classList.remove('active');
            }
        },
        
        loadFAQ: function(id) {
            console.log('Loading FAQ for edit, ID:', id);
            if (!id || id <= 0) {
                console.error('Invalid FAQ ID for load:', id);
                this.showError('Invalid FAQ ID');
                return;
            }
            
            fetch(`${this.apiPath}?action=faq&id=${id}`)
                .then(response => {
                    console.log('Load FAQ API response status:', response.status);
                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Load FAQ API response data:', data);
                    if (data.success && data.data) {
                        const faq = data.data;
                        const idInput = document.getElementById('faqId');
                        const keywordInput = document.getElementById('faqKeyword');
                        const answerInput = document.getElementById('faqAnswer');
                        const statusInput = document.getElementById('faqStatus');
                        
                        if (idInput) idInput.value = faq.id || '0';
                        if (keywordInput) keywordInput.value = faq.keyword || '';
                        if (answerInput) answerInput.value = faq.answer || '';
                        if (statusInput) statusInput.value = faq.is_active != null ? faq.is_active : '1';
                        
                        this.clearFormErrors('faqForm');
                        console.log('FAQ loaded successfully for edit');
                    } else {
                        console.error('Failed to load FAQ:', data.message);
                        this.showError(data.message || 'Failed to load FAQ');
                    }
                })
                .catch(error => {
                    console.error('Error loading FAQ:', error);
                    this.showError('Failed to load FAQ. Please try again.');
                });
        },
        
        editFAQ: function(id) {
            console.log('editFAQ called with ID:', id);
            if (!id || id <= 0) {
                console.error('Invalid FAQ ID for edit:', id);
                this.showError('Invalid FAQ ID');
                return;
            }
            this.openFAQModal(id);
        },
        
        saveFAQ: function() {
            const form = document.getElementById('faqForm');
            const formData = new FormData(form);
            
            // Clear errors
            this.clearFormErrors('faqForm');
            
            // Validate
            const keyword = formData.get('keyword')?.trim().toLowerCase() || '';
            const answer = formData.get('answer')?.trim() || '';
            
            let hasErrors = false;
            
            if (!keyword) {
                this.showFieldError('keyword', 'Keyword is required');
                hasErrors = true;
            }
            
            if (!answer) {
                this.showFieldError('answer', 'Answer is required');
                hasErrors = true;
            }
            
            if (hasErrors) return;
            
            const saveData = new FormData();
            saveData.append('action', 'save_faq');
            saveData.append('id', formData.get('id'));
            saveData.append('keyword', keyword);
            saveData.append('answer', answer);
            saveData.append('is_active', formData.get('is_active') || '1');
            
            const saveBtn = form.querySelector('button[type="submit"]');
            const originalText = saveBtn ? saveBtn.innerHTML : '';
            
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            }
            
            fetch(this.apiPath, {
                method: 'POST',
                body: saveData
            })
            .then(response => {
                console.log('Save FAQ API response status:', response.status);
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                }
                return response.json();
            })
            .then(data => {
                console.log('Save FAQ API response data:', data);
                if (data.success) {
                    this.showNotification('FAQ saved successfully', 'success');
                    this.closeFAQModal();
                    // Reload FAQs immediately
                    setTimeout(() => {
                        this.loadFAQs();
                    }, 300);
                } else {
                    console.error('Save FAQ failed:', data.message);
                    this.showError(data.message || 'Failed to save FAQ');
                }
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = originalText;
                }
            })
            .catch(error => {
                console.error('Error saving FAQ:', error);
                this.showError('Failed to save FAQ. Please try again.');
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = originalText;
                }
            });
        },
        
        deleteFAQ: function(id) {
            console.log('deleteFAQ called with ID:', id);
            if (!id || id <= 0) {
                console.error('Invalid FAQ ID for delete:', id);
                this.showError('Invalid FAQ ID');
                return;
            }
            
            if (!confirm('Are you sure you want to delete this FAQ? This action cannot be undone.')) {
                console.log('Delete cancelled by user');
                return;
            }
            
            console.log('Deleting FAQ:', id);
            
            const deleteData = new FormData();
            deleteData.append('action', 'delete_faq');
            deleteData.append('id', id);
            
            fetch(this.apiPath, {
                method: 'POST',
                body: deleteData
            })
            .then(response => {
                console.log('Delete API response status:', response.status);
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                }
                return response.json();
            })
            .then(data => {
                console.log('Delete API response data:', data);
                if (data.success) {
                    this.showNotification('FAQ deleted successfully', 'success');
                    // Reload FAQs immediately
                    setTimeout(() => {
                        this.loadFAQs();
                    }, 300);
                } else {
                    console.error('Delete failed:', data.message);
                    this.showError(data.message || 'Failed to delete FAQ');
                }
            })
            .catch(error => {
                console.error('Error deleting FAQ:', error);
                this.showError('Failed to delete FAQ. Please try again.');
            });
        },
        
        showFieldError: function(fieldName, message) {
            const errorDiv = document.getElementById(`error_${fieldName}`);
            if (errorDiv) {
                errorDiv.textContent = message;
                errorDiv.classList.add('show');
            }
        },
        
        clearFormErrors: function(formId) {
            const form = document.getElementById(formId);
            if (!form) return;
            
            form.querySelectorAll('.error-message').forEach(error => {
                error.classList.remove('show');
                error.textContent = '';
            });
        },
        
        showNotification: function(message, type = 'success') {
            // Simple notification - you can enhance this with a toast library
            alert(message);
        },
        
        showError: function(message) {
            alert('Error: ' + message);
        },
        
        escapeHtml: function(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    };
    
    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => ChatboxManager.init());
    } else {
        ChatboxManager.init();
    }
    
    // Make available globally
    window.ChatboxManager = ChatboxManager;
})();
