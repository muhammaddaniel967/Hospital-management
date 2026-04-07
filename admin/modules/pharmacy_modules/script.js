/**
 * Pharmacy Management System - Main JavaScript Controller
 * Handles all navigation, UI interactions, and data management
 */

(function() {
    'use strict';

    class PharmacyManager {
        constructor() {
            this.currentModule = null;
            this.currentTab = 'inventory';
            this.modules = {
                'dispense': 'dispense',
                'inventory': 'inventory',
                'products': 'products',
                'lowstock': 'lowstock',
                'expiry': 'expiry',
                'report': 'report'
            };
            this.medicines = this.loadFromStorage();
            this.init();
        }

        init() {
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', () => {
                    this.setupEventListeners();
                    this.initTabs();
                    this.initQuickActions();
                    this.loadTabContent('inventory');
                });
            } else {
                this.setupEventListeners();
                this.initTabs();
                this.initQuickActions();
                this.loadTabContent('inventory');
            }
        }

        setupEventListeners() {
            // Module card buttons
            document.querySelectorAll('.module-btn, .module-card').forEach(element => {
                element.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    const moduleType = element.getAttribute('data-module') || 
                                     element.closest('.module-card')?.getAttribute('data-module');
                    if (moduleType) {
                        this.openModule(moduleType);
                    }
                });
            });
        }

        initTabs() {
            const tabButtons = document.querySelectorAll('.tab-btn');
            tabButtons.forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    const tabName = btn.getAttribute('data-tab');
                    this.switchTab(tabName);
                });
            });
        }

        initQuickActions() {
            document.querySelectorAll('.quick-action-btn').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    const action = btn.getAttribute('data-action');
                    this.handleQuickAction(action);
                });
            });
        }

        switchTab(tabName) {
            // Update active tab button
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
                if (btn.getAttribute('data-tab') === tabName) {
                    btn.classList.add('active');
                }
            });

            // Update active tab content
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.remove('active');
            });

            const activeContent = document.getElementById(`tab-${tabName}`);
            if (activeContent) {
                activeContent.classList.add('active');
                this.loadTabContent(tabName);
            }

            this.currentTab = tabName;
        }

        loadTabContent(tabName) {
            const contentArea = document.getElementById(`tab-${tabName}`);
            if (!contentArea) return;

            // Show loading
            contentArea.innerHTML = `
                <div style="text-align: center; padding: 3rem;">
                    <div class="loading-spinner" style="display: inline-block; width: 50px; height: 50px; border: 4px solid #f3f3f3; border-top: 4px solid #667eea; border-radius: 50%; animation: spin 1s linear infinite;"></div>
                    <p style="margin-top: 1rem; color: #667eea; font-weight: 600;">Loading...</p>
                </div>
            `;

            const moduleMap = {
                'inventory': 'products',
                'dispense': 'dispense',
                'lowstock': 'lowstock',
                'expiry': 'expiry',
                'report': 'report'
            };

            const fileName = moduleMap[tabName] || tabName;
            const modulePath = `modules/pharmacy_modules/${fileName}.php`;

            fetch(modulePath)
                .then(response => {
                    if (!response.ok) throw new Error(`HTTP ${response.status}`);
                    return response.text();
                })
                .then(html => {
                    contentArea.innerHTML = html;
                    contentArea.style.opacity = '0';
                    setTimeout(() => {
                        contentArea.style.opacity = '1';
                        contentArea.style.transition = 'opacity 0.4s ease';
                        this.initializeModuleScripts(tabName);
                    }, 50);
                })
                .catch(error => {
                    console.error('Error loading tab:', error);
                    contentArea.innerHTML = `
                        <div style="padding: 2rem; text-align: center; color: #FF6B6B; background: rgba(255, 255, 255, 0.95); border-radius: 15px;">
                            <i class="fas fa-exclamation-triangle" style="font-size: 3rem; margin-bottom: 1rem; display: block;"></i>
                            <p style="margin-bottom: 1rem;">Error loading content. Please try again.</p>
                            <button onclick="pharmacyManager.loadTabContent('${tabName}')" style="padding: 0.7rem 1.5rem; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; border-radius: 10px; cursor: pointer; font-weight: 600;">Retry</button>
                        </div>
                    `;
                });
        }

        handleQuickAction(action) {
            switch(action) {
                case 'add-medicine':
                    this.switchTab('inventory');
                    setTimeout(() => {
                        const addBtn = document.querySelector('[onclick*="openModal(\'add\')"]');
                        if (addBtn) addBtn.click();
                        else if (typeof openModal === 'function') openModal('add');
                    }, 500);
                    break;
                case 'restock':
                    this.switchTab('lowstock');
                    break;
                case 'dispense':
                    this.switchTab('dispense');
                    break;
                case 'report':
                    this.switchTab('report');
                    break;
            }
        }

        openModule(moduleType) {
            try {
                const contentArea = document.getElementById('content-area');
                if (!contentArea) {
                    // If no content-area, use tab system
                    const tabMap = {
                        'products': 'inventory',
                        'inventory': 'inventory',
                        'dispense': 'dispense',
                        'lowstock': 'lowstock',
                        'expiry': 'expiry',
                        'report': 'report'
                    };
                    const tabName = tabMap[moduleType] || 'inventory';
                    this.switchTab(tabName);
                    return;
                }

                // Hide dashboard module
                const dashboardModule = document.getElementById('dashboard-module');
                if (dashboardModule) {
                    dashboardModule.style.display = 'none';
                }

                // Hide pharmacy dashboard
                const pharmacyDashboard = document.querySelector('.pharmacy-dashboard');
                if (pharmacyDashboard) {
                    pharmacyDashboard.style.display = 'none';
                }

                this.showLoading();

                const fileName = this.modules[moduleType] || moduleType;
                const modulePath = `modules/pharmacy_modules/${fileName}.php`;

                fetch(modulePath)
                    .then(response => {
                        if (!response.ok) throw new Error(`HTTP ${response.status}`);
                        return response.text();
                    })
                    .then(html => {
                        this.displayModule(html, moduleType);
                        this.currentModule = moduleType;
                    })
                    .catch(error => {
                        console.error('Error loading module:', error);
                        this.showError(error.message);
                    });
            } catch (error) {
                console.error('Error in openModule:', error);
                this.showError('Failed to open module.');
            }
        }

        showLoading() {
            const contentArea = document.getElementById('content-area');
            if (contentArea) {
                contentArea.innerHTML = `
                    <div style="text-align: center; padding: 4rem; min-height: 400px; display: flex; flex-direction: column; align-items: center; justify-content: center; background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%); border-radius: 20px;">
                        <div class="loading-spinner" style="display: inline-block; width: 60px; height: 60px; border: 5px solid #f3f3f3; border-top: 5px solid #667eea; border-radius: 50%; animation: spin 1s linear infinite;"></div>
                        <p style="margin-top: 1.5rem; color: #667eea; font-weight: 600; font-size: 1.1rem;">Loading module...</p>
                    </div>
                `;
            }
        }

        displayModule(html, moduleType) {
            const contentArea = document.getElementById('content-area');
            if (!contentArea) return;

            contentArea.style.opacity = '0';
            contentArea.style.transition = 'opacity 0.3s ease';

            setTimeout(() => {
                contentArea.innerHTML = html;
                contentArea.style.opacity = '1';
                this.initializeModuleScripts(moduleType);
            }, 300);
        }

        initializeModuleScripts(moduleType) {
            // Re-setup back button listeners
            document.querySelectorAll('.back-btn, .close-module-btn').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    this.closeModule();
                });
            });

            // Initialize module-specific handlers
            switch(moduleType) {
                case 'dispense':
                    this.initDispenseModule();
                    break;
                case 'products':
                case 'inventory':
                    this.initProductModule();
                    break;
                case 'lowstock':
                    this.initLowStockModule();
                    break;
                case 'expiry':
                    this.initExpiryModule();
                    break;
                case 'report':
                    this.initReportModule();
                    break;
            }
        }

        initDispenseModule() {
            const form = document.getElementById('dispenseForm');
            if (form) {
                form.addEventListener('submit', (e) => {
                    e.preventDefault();
                    this.handleDispenseSubmit(form);
                });
            }
        }

        initProductModule() {
            // Initialize search, filter, sort, pagination
            this.initInventoryTable();
        }

        initInventoryTable() {
            // Search functionality
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.addEventListener('input', (e) => {
                    this.filterTable(e.target.value);
                });
            }

            // Filter dropdowns
            const categoryFilter = document.getElementById('categoryFilter');
            const statusFilter = document.getElementById('statusFilter');
            
            if (categoryFilter) {
                categoryFilter.addEventListener('change', () => this.applyFilters());
            }
            if (statusFilter) {
                statusFilter.addEventListener('change', () => this.applyFilters());
            }

            // Sort functionality
            const sortSelect = document.getElementById('sortSelect');
            if (sortSelect) {
                sortSelect.addEventListener('change', () => this.sortTable());
            }

            // Pagination
            const rowsPerPage = document.getElementById('rowsPerPage');
            if (rowsPerPage) {
                rowsPerPage.addEventListener('change', () => this.paginateTable());
            }
        }

        filterTable(searchTerm) {
            const rows = document.querySelectorAll('.inventory-row, .product-row');
            const term = searchTerm.toLowerCase();
            
            rows.forEach(row => {
                const name = row.getAttribute('data-name') || '';
                const category = row.getAttribute('data-category') || '';
                
                if (name.includes(term) || category.includes(term)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        applyFilters() {
            // Filter logic will be implemented
            this.updateTableDisplay();
        }

        sortTable() {
            // Sort logic will be implemented
            this.updateTableDisplay();
        }

        paginateTable() {
            // Pagination logic will be implemented
            this.updateTableDisplay();
        }

        updateTableDisplay() {
            // Update table display based on filters, sort, pagination
        }

        initLowStockModule() {
            // Low stock specific initialization
        }

        initExpiryModule() {
            // Expiry specific initialization
        }

        initReportModule() {
            // Report specific initialization
        }

        handleDispenseSubmit(form) {
            const formData = new FormData(form);
            
            const medicineId = formData.get('medicine_id');
            const patientName = formData.get('patient_name');
            const quantity = formData.get('quantity');

            if (!medicineId || !patientName || !quantity || parseInt(quantity) <= 0) {
                this.showNotification('Please fill in all required fields correctly.', 'error');
                return;
            }

            fetch('modules/pharmacy_modules/dispense.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) throw new Error('Server error');
                return response.text();
            })
            .then(html => {
                this.showNotification('Medication dispensed successfully!', 'success');
                form.reset();
                // Reload tab content
                setTimeout(() => this.loadTabContent('inventory'), 1000);
            })
            .catch(error => {
                this.showNotification('Error: ' + (error.message || 'Failed to dispense medication.'), 'error');
            });
        }

        closeModule() {
            const contentArea = document.getElementById('content-area');
            if (contentArea) {
                contentArea.style.opacity = '0';
                setTimeout(() => {
                    fetch('modules/pharmacy.php')
                        .then(response => response.text())
                        .then(html => {
                            contentArea.innerHTML = html;
                            contentArea.style.opacity = '1';
                            this.currentModule = null;
                            setTimeout(() => {
                                this.setupEventListeners();
                                this.initTabs();
                                this.initQuickActions();
                            }, 200);
                        })
                        .catch(() => location.reload());
                }, 300);
            } else {
                // Return to inventory tab
                this.switchTab('inventory');
            }
        }

        showError(message) {
            const contentArea = document.getElementById('content-area');
            if (contentArea) {
                contentArea.innerHTML = `
                    <div style="padding: 3rem; background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(10px); border-radius: 20px; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1); text-align: center; max-width: 600px; margin: 2rem auto;">
                        <div style="font-size: 3rem; margin-bottom: 1rem;">⚠️</div>
                        <h2 style="color: #FF6B6B; margin: 0 0 1rem 0;">Error Loading Module</h2>
                        <p style="color: #7f8c8d; margin: 0 0 2rem 0;">${message}</p>
                        <button onclick="pharmacyManager.closeModule()" style="padding: 0.8rem 2rem; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; border-radius: 25px; cursor: pointer; font-weight: 600; box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);">
                            Back to Dashboard
                        </button>
                    </div>
                `;
            }
        }

        showNotification(message, type = 'success') {
            const existing = document.querySelector('.pharmacy-notification');
            if (existing) existing.remove();

            const notification = document.createElement('div');
            notification.className = 'pharmacy-notification';
            const bgColor = type === 'success' 
                ? 'linear-gradient(135deg, #50C878 0%, #4CAF50 100%)' 
                : 'linear-gradient(135deg, #FF6B6B 0%, #FF5252 100%)';
            
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: ${bgColor};
                color: white;
                padding: 1.2rem 1.8rem;
                border-radius: 12px;
                box-shadow: 0 8px 32px rgba(0, 0, 0, 0.25);
                z-index: 10000;
                animation: slideInRight 0.5s ease;
                max-width: 400px;
                font-weight: 500;
                font-size: 0.95rem;
            `;
            notification.innerHTML = `
                <strong style="margin-right: 0.5rem;">${type === 'success' ? '✓' : '✗'}</strong> ${message}
            `;

            document.body.appendChild(notification);

            setTimeout(() => {
                notification.style.animation = 'slideOutRight 0.5s ease';
                setTimeout(() => notification.remove(), 500);
            }, 3000);
        }

        // LocalStorage support
        loadFromStorage() {
            try {
                const stored = localStorage.getItem('pharmacy_medicines');
                return stored ? JSON.parse(stored) : [];
            } catch (e) {
                return [];
            }
        }

        saveToStorage(data) {
            try {
                localStorage.setItem('pharmacy_medicines', JSON.stringify(data));
            } catch (e) {
                console.error('Failed to save to localStorage:', e);
            }
        }
    }

    // Initialize
    let pharmacyManager;
    
    function initPharmacyManager() {
        if (!pharmacyManager) {
            pharmacyManager = new PharmacyManager();
            window.pharmacyManager = pharmacyManager;
        }
        return pharmacyManager;
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPharmacyManager);
    } else {
        initPharmacyManager();
    }

    // Global functions
    window.openPharmacyModule = function(moduleType) {
        if (pharmacyManager) {
            pharmacyManager.openModule(moduleType);
        } else {
            initPharmacyManager();
            setTimeout(() => pharmacyManager.openModule(moduleType), 100);
        }
    };

    window.loadPharmacyDashboard = function() {
        if (pharmacyManager) {
            pharmacyManager.closeModule();
        } else {
            location.reload();
        }
    };

    // Add CSS animations
    if (!document.getElementById('pharmacy-animations-style')) {
        const style = document.createElement('style');
        style.id = 'pharmacy-animations-style';
        style.textContent = `
            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
            
            @keyframes slideInRight {
                from {
                    transform: translateX(400px);
                    opacity: 0;
                }
                to {
                    transform: translateX(0);
                    opacity: 1;
                }
            }
            
            @keyframes slideOutRight {
                from {
                    transform: translateX(0);
                    opacity: 1;
                }
                to {
                    transform: translateX(400px);
                    opacity: 0;
                }
            }
        `;
        document.head.appendChild(style);
    }
})();
