/**
 * Admin Dashboard - Main JavaScript Controller
 * Handles all navigation, interactions, and dynamic content loading
 */

(function() {
    'use strict';
    
    const AdminSystem = {
        currentModule: null,
        modules: {},
        localStorageEnabled: true,
        
        init: function() {
            console.log('Admin System initializing...');
            this.setupEventDelegation();
            this.initSidebar();
            this.initPharmacy();
            this.checkLocalStorage();
            console.log('Admin System initialized');
        },
        
        setupEventDelegation: function() {
            // Global click handler using event delegation
            document.addEventListener('click', (e) => {
                const target = e.target.closest('[data-action]');
                if (!target) return;
                
                e.preventDefault();
                e.stopPropagation();
                
                const action = target.getAttribute('data-action');
                const module = target.getAttribute('data-module');
                
                console.log('Action clicked:', action, 'Module:', module, 'Target:', target);
                
                // Handle module navigation (load-module action or menu items)
                if (action === 'load-module' || (module && target.classList.contains('menu-item'))) {
                    if (module) {
                        this.loadModule(module);
                        return;
                    }
                }
                
                // Handle specific actions
                this.handleAction(action, target);
            });
            
            // Handle form submissions
            document.addEventListener('submit', (e) => {
                const form = e.target;
                if (form.hasAttribute('data-form-type')) {
                    e.preventDefault();
                    this.handleFormSubmit(form);
                }
            });
        },
        
        initSidebar: function() {
            // Highlight active menu item
            const currentModule = this.getCurrentModule();
            document.querySelectorAll('.menu-item').forEach(item => {
                item.classList.remove('active');
                if (item.getAttribute('data-module') === currentModule) {
                    item.classList.add('active');
                }
            });
        },
        
        getCurrentModule: function() {
            const urlParams = new URLSearchParams(window.location.search);
            return urlParams.get('module') || 'dashboard';
        },
        
        loadModule: function(module) {
            console.log('Loading module:', module);
            this.currentModule = module;
            
            // Update active menu - ONLY highlight the clicked menu
            document.querySelectorAll('.menu-item').forEach(item => {
                item.classList.remove('active');
                const itemModule = item.getAttribute('data-module');
                if (itemModule === module) {
                    item.classList.add('active');
                }
            });
            
            // Update page title
            const titles = {
                'dashboard': 'Dashboard',
                'appointments': 'Appointments',
                'doctors': 'Doctors',
                'staff': 'Other Staff',
                'patients': 'Patients',
                'pharmacy': 'Pharmacy',
                'chatbox': 'Chatbox Settings',
                'reports': 'Reports'
            };
            
            const pageTitle = document.getElementById('page-title');
            if (pageTitle) {
                pageTitle.textContent = titles[module] || 'Dashboard';
            }
            
            // Load module content
            const contentArea = document.getElementById('content-area');
            if (!contentArea) {
                console.error('Content area not found');
                return;
            }
            
            // Hide ALL panels first (including dashboard)
            document.querySelectorAll('.content-panel').forEach(panel => {
                panel.classList.remove('active');
            });
            
            // Show dashboard panel ONLY if dashboard module
            if (module === 'dashboard') {
                const dashboardPanel = document.getElementById('panel-dashboard');
                if (dashboardPanel) {
                    dashboardPanel.classList.add('active');
                }
                return;
            }
            
            // For other modules, check if panel already exists
            let modulePanel = document.getElementById(`panel-${module}`);
            
            if (!modulePanel) {
                // Create new panel
                modulePanel = document.createElement('div');
                modulePanel.className = 'content-panel';
                modulePanel.id = `panel-${module}`;
                contentArea.appendChild(modulePanel);
                
                // Show loading
                modulePanel.innerHTML = `
                    <div style="display: flex; align-items: center; justify-content: center; height: 100%; flex-direction: column;">
                        <div class="loading-spinner"></div>
                        <p style="margin-top: 1rem; color: rgba(255, 255, 255, 0.9); font-weight: 500;">Loading ${titles[module]}...</p>
                    </div>
                `;
                
                // Load module PHP file
                fetch(`modules/${module}.php`)
                    .then(response => {
                        if (!response.ok) throw new Error(`HTTP ${response.status}`);
                        return response.text();
                    })
                    .then(html => {
                        modulePanel.innerHTML = html;
                        // Wait for scripts to execute
                        setTimeout(() => {
                            this.initModuleSpecific(module);
                            // Trigger custom event for module-specific initialization
                            const event = new CustomEvent('moduleLoaded', { detail: { module: module } });
                            document.dispatchEvent(event);
                        }, 100);
                    })
                    .catch(error => {
                        console.error('Error loading module:', error);
                        modulePanel.innerHTML = `
                            <div class="glass-card" style="text-align: center;">
                                <h2 style="color: #FF6B6B; margin: 0 0 1rem 0;">Error Loading Module</h2>
                                <p style="color: #7f8c8d; margin: 0 0 1.5rem 0;">${error.message}</p>
                                <button type="button" class="btn btn-primary" onclick="location.reload()">Retry</button>
                            </div>
                        `;
                    });
            }
            
            // Show ONLY the current module panel
            modulePanel.classList.add('active');
        },
        
        initModuleSpecific: function(module) {
            if (module === 'pharmacy') {
                this.initPharmacy();
            } else if (module === 'appointments') {
                this.initAppointments();
            } else if (module === 'patients') {
                this.initPatients();
            }
        },
        
        initPatients: function() {
            console.log('Initializing Patients module...');
            // Patients-specific initialization is handled in the module's own script
        },
        
        initAppointments: function() {
            console.log('Initializing Appointments module...');
            // Appointments-specific initialization will be handled in the module
        },
        
        initPharmacy: function() {
            console.log('Initializing Pharmacy module...');
            
            // Initialize pharmacy-specific handlers
            this.initPharmacyTabs();
            this.initPharmacyModals();
            this.initPharmacyTable();
            this.initPharmacyForms();
        },
        
        initPharmacyTabs: function() {
            // Tab switching
            const pharmacyPage = document.getElementById('pharmacyPage');
            if (!pharmacyPage) return;
            
            pharmacyPage.addEventListener('click', (e) => {
                const tabBtn = e.target.closest('.tab-btn');
                if (tabBtn) {
                    e.preventDefault();
                    e.stopPropagation();
                    const tabName = tabBtn.getAttribute('data-tab');
                    this.switchPharmacyTab(tabName);
                }
            });
        },
        
        switchPharmacyTab: function(tabName) {
            console.log('Switching to tab:', tabName);
            
            // Update tab buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
                if (btn.getAttribute('data-tab') === tabName) {
                    btn.classList.add('active');
                }
            });
            
            // Update tab content
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.remove('active');
            });
            
            const activeContent = document.getElementById(`tab-${tabName}`);
            if (activeContent) {
                activeContent.classList.add('active');
                console.log('Tab switched successfully');
            } else {
                console.error('Tab content not found:', tabName);
            }
        },
        
        initPharmacyModals: function() {
            // Close modals on outside click
            document.querySelectorAll('.modal').forEach(modal => {
                modal.addEventListener('click', (e) => {
                    if (e.target === modal) {
                        modal.classList.remove('active');
                    }
                });
            });
        },
        
        initPharmacyTable: function() {
            // Table filtering and sorting
            const searchInput = document.getElementById('searchInput');
            const categoryFilter = document.getElementById('categoryFilter');
            const statusFilter = document.getElementById('statusFilter');
            const sortSelect = document.getElementById('sortSelect');
            
            if (!searchInput) return;
            
            const filterTable = () => {
                const searchTerm = (searchInput.value || '').toLowerCase();
                const categoryValue = (categoryFilter?.value || '').toLowerCase();
                const statusValue = statusFilter?.value || '';
                const sortValue = sortSelect?.value || 'name';
                
                const rows = Array.from(document.querySelectorAll('.product-row'));
                
                let visibleRows = rows.filter(row => {
                    const name = row.getAttribute('data-name') || '';
                    const category = row.getAttribute('data-category') || '';
                    const status = row.getAttribute('data-status') || '';
                    
                    const matchesSearch = name.includes(searchTerm) || category.includes(searchTerm);
                    const matchesCategory = !categoryValue || category === categoryValue;
                    const matchesStatus = !statusValue || status === statusValue;
                    
                    return matchesSearch && matchesCategory && matchesStatus;
                });
                
                visibleRows.sort((a, b) => {
                    switch(sortValue) {
                        case 'name':
                            return a.getAttribute('data-name').localeCompare(b.getAttribute('data-name'));
                        case 'stock':
                            return parseInt(b.getAttribute('data-stock')) - parseInt(a.getAttribute('data-stock'));
                        case 'expiry':
                            const dateA = a.getAttribute('data-expiry') || '9999-12-31';
                            const dateB = b.getAttribute('data-expiry') || '9999-12-31';
                            return dateA.localeCompare(dateB);
                        case 'price':
                            return parseFloat(b.getAttribute('data-price')) - parseFloat(a.getAttribute('data-price'));
                        default:
                            return 0;
                    }
                });
                
                rows.forEach(row => row.style.display = 'none');
                visibleRows.forEach(row => row.style.display = '');
            };
            
            if (searchInput) searchInput.addEventListener('input', filterTable);
            if (categoryFilter) categoryFilter.addEventListener('change', filterTable);
            if (statusFilter) statusFilter.addEventListener('change', filterTable);
            if (sortSelect) sortSelect.addEventListener('change', filterTable);
        },
        
        initPharmacyForms: function() {
            // Forms are handled by handleFormSubmit
        },
        
        handleAction: function(action, element) {
            console.log('Handling action:', action, element);
            
            // Handle module loading
            if (action === 'load-module') {
                const module = element.getAttribute('data-module');
                if (module) {
                    this.loadModule(module);
                    return;
                }
            }
            
            switch(action) {
                case 'add-medicine':
                    console.log('Opening add medicine modal');
                    this.openMedicineModal('add');
                    break;
                case 'edit-medicine':
                    const editId = element.getAttribute('data-id');
                    console.log('Opening edit medicine modal for ID:', editId);
                    this.openMedicineModal('edit', editId);
                    break;
                case 'delete-medicine':
                    const deleteId = element.getAttribute('data-id');
                    const deleteName = element.getAttribute('data-name');
                    console.log('Deleting medicine:', deleteId, deleteName);
                    this.deleteMedicine(deleteId, deleteName);
                    break;
                case 'restock':
                    console.log('Switching to lowstock tab');
                    this.switchPharmacyTab('lowstock');
                    break;
                case 'restock-medicine':
                    const restockId = element.getAttribute('data-id');
                    const restockName = element.getAttribute('data-name');
                    const restockStock = element.getAttribute('data-stock');
                    console.log('Opening restock modal:', restockId, restockName, restockStock);
                    this.openRestockModal(restockId, restockName, restockStock);
                    break;
                case 'dispense':
                    console.log('Switching to dispense tab');
                    this.switchPharmacyTab('dispense');
                    break;
                case 'report':
                    console.log('Switching to report tab');
                    this.switchPharmacyTab('report');
                    break;
                case 'inventory':
                case 'lowstock':
                case 'expiry':
                    console.log('Switching to tab:', action);
                    this.switchPharmacyTab(action);
                    break;
                case 'close-modal':
                    const modalId = element.getAttribute('data-modal');
                    console.log('Closing modal:', modalId);
                    this.closeModal(modalId);
                    break;
                case 'update-expiry':
                    const expiryId = element.getAttribute('data-id');
                    const expiryName = element.getAttribute('data-name');
                    const expiryDate = element.getAttribute('data-date');
                    console.log('Opening expiry modal:', expiryId, expiryName, expiryDate);
                    this.openExpiryModal(expiryId, expiryName, expiryDate);
                    break;
                default:
                    console.warn('Unknown action:', action);
            }
        },
        
        openMedicineModal: function(action, id = null) {
            console.log('Opening medicine modal:', action, id);
            const modal = document.getElementById('medicineModal');
            if (!modal) {
                console.error('Medicine modal not found');
                return;
            }
            
            const form = document.getElementById('medicineForm');
            const title = document.getElementById('modalTitle');
            
            if (form) form.reset();
            
            if (action === 'add') {
                if (title) title.textContent = 'Add Medicine';
                const formAction = document.getElementById('formAction');
                const medicineId = document.getElementById('medicineId');
                if (formAction) formAction.value = 'add';
                if (medicineId) medicineId.value = '';
            } else {
                if (title) title.textContent = 'Edit Medicine';
                const formAction = document.getElementById('formAction');
                const medicineId = document.getElementById('medicineId');
                if (formAction) formAction.value = 'edit';
                if (medicineId) medicineId.value = id;
                
                // Fetch product data
                fetch(`api/get_product.php?id=${id}`)
                    .then(r => r.json())
                    .then(data => {
                        if (data.success && data.product) {
                            const p = data.product;
                            if (document.getElementById('product_name')) document.getElementById('product_name').value = p.product_name || '';
                            if (document.getElementById('category')) document.getElementById('category').value = p.category || '';
                            if (document.getElementById('quantity')) document.getElementById('quantity').value = p.quantity || 0;
                            if (document.getElementById('unit_price')) document.getElementById('unit_price').value = p.unit_price || 0;
                            if (document.getElementById('expiry_date')) document.getElementById('expiry_date').value = p.expiry_date ? p.expiry_date.split(' ')[0] : '';
                            if (document.getElementById('supplier')) document.getElementById('supplier').value = p.supplier || '';
                            if (document.getElementById('description')) document.getElementById('description').value = p.description || '';
                        }
                    })
                    .catch(err => console.error('Error fetching product:', err));
            }
            
            modal.classList.add('active');
        },
        
        closeModal: function(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.remove('active');
            }
        },
        
        openRestockModal: function(id, name, currentStock) {
            console.log('Opening restock modal:', id, name, currentStock);
            if (document.getElementById('restockId')) document.getElementById('restockId').value = id;
            if (document.getElementById('restockName')) document.getElementById('restockName').value = name;
            if (document.getElementById('currentStock')) document.getElementById('currentStock').value = currentStock;
            if (document.getElementById('addQuantity')) document.getElementById('addQuantity').value = '';
            const modal = document.getElementById('restockModal');
            if (modal) modal.classList.add('active');
        },
        
        openExpiryModal: function(id, name, currentDate) {
            console.log('Opening expiry modal:', id, name, currentDate);
            if (document.getElementById('expiryId')) document.getElementById('expiryId').value = id;
            if (document.getElementById('expiryName')) document.getElementById('expiryName').value = name;
            if (document.getElementById('expiryDate')) document.getElementById('expiryDate').value = currentDate;
            const modal = document.getElementById('expiryModal');
            if (modal) modal.classList.add('active');
        },
        
        deleteMedicine: function(id, name) {
            if (!confirm(`Are you sure you want to delete "${name}"? This action cannot be undone.`)) {
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', id);
            
            fetch('modules/pharmacy_modules/products.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.text())
            .then(() => {
                this.showNotification('Medicine deleted successfully!', 'success');
                setTimeout(() => location.reload(), 1000);
            })
            .catch(err => {
                this.showNotification('Error: ' + err.message, 'error');
            });
        },
        
        handleFormSubmit: function(form) {
            const formType = form.getAttribute('data-form-type');
            const formData = new FormData(form);
            
            console.log('Form submitted:', formType);
            
            switch(formType) {
                case 'medicine':
                    this.submitMedicineForm(formData);
                    break;
                case 'dispense':
                    this.submitDispenseForm(formData);
                    break;
                case 'restock':
                    this.submitRestockForm(formData);
                    break;
                case 'expiry':
                    this.submitExpiryForm(formData);
                    break;
            }
        },
        
        submitMedicineForm: function(formData) {
            fetch('modules/pharmacy_modules/products.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.text())
            .then(() => {
                this.showNotification('Medicine saved successfully!', 'success');
                this.closeModal('medicineModal');
                setTimeout(() => location.reload(), 1000);
            })
            .catch(err => {
                this.showNotification('Error: ' + err.message, 'error');
            });
        },
        
        submitDispenseForm: function(formData) {
            fetch('modules/pharmacy_modules/dispense.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.text())
            .then(() => {
                this.showNotification('Medication dispensed successfully!', 'success');
                const form = document.getElementById('dispenseForm');
                if (form) form.reset();
            })
            .catch(err => {
                this.showNotification('Error: ' + err.message, 'error');
            });
        },
        
        submitRestockForm: function(formData) {
            const id = document.getElementById('restockId').value;
            const addQty = parseInt(document.getElementById('addQuantity').value);
            const currentQty = parseInt(document.getElementById('currentStock').value);
            const newQty = currentQty + addQty;
            
            fetch(`api/get_product.php?id=${id}`)
                .then(r => r.json())
                .then(data => {
                    if (data.success && data.product) {
                        const fd = new FormData();
                        fd.append('action', 'edit');
                        fd.append('id', id);
                        fd.append('product_name', data.product.product_name);
                        fd.append('category', data.product.category);
                        fd.append('quantity', newQty);
                        fd.append('unit_price', data.product.unit_price);
                        fd.append('expiry_date', data.product.expiry_date ? data.product.expiry_date.split(' ')[0] : '');
                        fd.append('description', data.product.description || '');
                        
                        return fetch('modules/pharmacy_modules/products.php', {
                            method: 'POST',
                            body: fd
                        });
                    }
                })
                .then(r => r.text())
                .then(() => {
                    this.showNotification('Stock updated successfully!', 'success');
                    this.closeModal('restockModal');
                    setTimeout(() => location.reload(), 1000);
                })
                .catch(err => {
                    this.showNotification('Error: ' + err.message, 'error');
                });
        },
        
        submitExpiryForm: function(formData) {
            const id = document.getElementById('expiryId').value;
            const expiryDate = document.getElementById('expiryDate').value;
            
            const fd = new FormData();
            fd.append('action', 'update_expiry');
            fd.append('id', id);
            fd.append('expiry_date', expiryDate);
            
            fetch('modules/pharmacy_modules/expiry.php', {
                method: 'POST',
                body: fd
            })
            .then(r => r.text())
            .then(() => {
                this.showNotification('Expiry date updated successfully!', 'success');
                this.closeModal('expiryModal');
                setTimeout(() => location.reload(), 1000);
            })
            .catch(err => {
                this.showNotification('Error: ' + err.message, 'error');
            });
        },
        
        showNotification: function(message, type = 'success') {
            const existing = document.querySelector('.admin-notification');
            if (existing) existing.remove();
            
            const notification = document.createElement('div');
            notification.className = 'admin-notification';
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: ${type === 'success' ? 'linear-gradient(135deg, #50C878, #4CAF50)' : 'linear-gradient(135deg, #FF6B6B, #FF5252)'};
                color: white;
                padding: 1.2rem 1.8rem;
                border-radius: 12px;
                box-shadow: 0 8px 32px rgba(0, 0, 0, 0.25);
                z-index: 1000000;
                animation: slideInRight 0.5s ease;
                max-width: 400px;
                font-weight: 500;
                font-size: 0.95rem;
            `;
            notification.innerHTML = `<strong>${type === 'success' ? '✓' : '✗'}</strong> ${message}`;
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.style.animation = 'slideOutRight 0.5s ease';
                setTimeout(() => notification.remove(), 500);
            }, 3000);
        },
        
        checkLocalStorage: function() {
            try {
                localStorage.setItem('test', 'test');
                localStorage.removeItem('test');
                this.localStorageEnabled = true;
            } catch (e) {
                this.localStorageEnabled = false;
                console.warn('LocalStorage not available');
            }
        },
        
        saveToLocalStorage: function(key, data) {
            if (!this.localStorageEnabled) return;
            try {
                localStorage.setItem(key, JSON.stringify(data));
            } catch (e) {
                console.error('Error saving to localStorage:', e);
            }
        },
        
        loadFromLocalStorage: function(key) {
            if (!this.localStorageEnabled) return null;
            try {
                const data = localStorage.getItem(key);
                return data ? JSON.parse(data) : null;
            } catch (e) {
                console.error('Error loading from localStorage:', e);
                return null;
            }
        }
    };
    
    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => AdminSystem.init());
    } else {
        AdminSystem.init();
    }
    
    // Expose globally
    window.AdminSystem = AdminSystem;
    
    // Add CSS animations
    if (!document.getElementById('admin-animations')) {
        const style = document.createElement('style');
        style.id = 'admin-animations';
        style.textContent = `
            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
            @keyframes slideInRight {
                from { transform: translateX(400px); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
            @keyframes slideOutRight {
                from { transform: translateX(0); opacity: 1; }
                to { transform: translateX(400px); opacity: 0; }
            }
        `;
        document.head.appendChild(style);
    }
})();
