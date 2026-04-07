/**
 * MedHospital Admin System - Centralized JavaScript Controller
 * Clean, stable structure with event delegation and module management
 */

(function() {
    'use strict';
    
    const MedHospitalApp = {
        currentModule: 'dashboard',
        modules: {},
        initialized: false,
        
        /**
         * Initialize the application
         */
        init: function() {
            if (this.initialized) return;
            this.initialized = true;
            
            console.log('MedHospital App initializing...');
            
            // Setup event delegation for all interactions
            this.setupEventDelegation();
            
            // Initialize sidebar
            this.initSidebar();
            
            // Load initial module (dashboard)
            this.loadModule('dashboard');
            
            console.log('MedHospital App initialized');
        },
        
        /**
         * Setup global event delegation - prevents overlapping listeners
         */
        setupEventDelegation: function() {
            // Single event delegation for pharmacy cards - works after dynamic rendering
            document.addEventListener('click', (e) => {
                const card = e.target.closest('.pharmacy-card');
                if (card) {
                    const module = card.getAttribute('data-action') || card.getAttribute('data-module');
                    if (module) {
                        e.preventDefault();
                        e.stopPropagation();
                        console.log('Pharmacy card clicked:', module);
                        this.openPharmacyModule(module);
                        return;
                    }
                }
                
                // Handle other clicks
                this.handleClick(e);
            }, true); // Use capture phase for better delegation
            
            // Form submissions
            document.addEventListener('submit', (e) => {
                this.handleFormSubmit(e);
            }, true);
            
            // Input events for validation
            document.addEventListener('input', (e) => {
                this.handleInput(e);
            }, true);
        },
        
        /**
         * Handle all click events via delegation
         */
        handleClick: function(e) {
            // Handle Add Staff button - GLOBAL FALLBACK (must be before other handlers)
            const btnAddStaff =
                e.target.closest('#btnAddStaff') ||
                (e.target.id === 'btnAddStaff' ? e.target : null) ||
                e.target.closest('[data-action="add-staff"]');
            if (btnAddStaff) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                console.log('=== Add Staff clicked (global handler) ===');
                console.log('Button element:', btnAddStaff);
                console.log('Target element:', e.target);
                
                // Try to open modal immediately
                const tryOpenModal = () => {
                    if (window.StaffManager && typeof window.StaffManager.openAddModal === 'function') {
                        window.StaffManager.openAddModal();
                        return true;
                    }
                    return false;
                };
                
                if (!tryOpenModal()) {
                    console.warn('StaffManager not available yet, retrying...');
                    // Retry multiple times
                    let retries = 0;
                    const retryInterval = setInterval(() => {
                        retries++;
                        if (tryOpenModal() || retries > 10) {
                            clearInterval(retryInterval);
                            if (retries > 10) {
                                console.error('StaffManager failed to initialize after 10 retries');
                                alert('Please refresh the page. The Staff module failed to load properly.');
                            }
                        }
                    }, 100);
                }
                return false;
            }
            
            // Handle Add Doctor button specifically - GLOBAL FALLBACK
            const btnAddDoctor =
                e.target.closest('#btnAddDoctor') ||
                (e.target.id === 'btnAddDoctor' ? e.target : null) ||
                e.target.closest('[data-action="add-doctor"]');
            if (btnAddDoctor) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                console.log('Add Doctor clicked'); // TEMP DEBUG (requested)
                console.log('Add Doctor button clicked (global handler)', btnAddDoctor);
                
                // Try to open modal immediately
                const tryOpenModal = () => {
                    if (window.DoctorsManager && typeof window.DoctorsManager.openAddModal === 'function') {
                        window.DoctorsManager.openAddModal();
                        return true;
                    }
                    return false;
                };
                
                if (!tryOpenModal()) {
                    console.warn('DoctorsManager not available yet, retrying...');
                    // Retry multiple times
                    let retries = 0;
                    const retryInterval = setInterval(() => {
                        retries++;
                        if (tryOpenModal() || retries > 10) {
                            clearInterval(retryInterval);
                            if (retries > 10) {
                                console.error('DoctorsManager failed to initialize after 10 retries');
                                alert('Please refresh the page. The Doctors module failed to load properly.');
                            }
                        }
                    }, 100);
                }
                return false;
            }
            
            const target = e.target.closest('[data-action]');
            if (!target) return;
            
            const action = target.getAttribute('data-action');
            const module = target.getAttribute('data-module');
            
            // Let the Appointments module handle its own internal actions (add/edit/view/etc.)
            // so that its inline script click handlers can run without being blocked here.
            if (this.currentModule === 'appointments' &&
                action !== 'load-module' &&
                !(module && target.classList.contains('menu-item'))) {
                return;
            }

            // Let Staff module handle its own row/form actions (view/edit/delete/submit)
            // without global handler blocking delegated listeners in staff.js.
            if (this.currentModule === 'staff' &&
                action !== 'load-module' &&
                !(module && target.classList.contains('menu-item'))) {
                return;
            }
            
            e.preventDefault();
            e.stopPropagation();
            
            console.log('Action clicked:', action, 'Module:', module);
            
            // Handle module navigation
            if (action === 'load-module' || (module && target.classList.contains('menu-item'))) {
                if (module) {
                    this.loadModule(module);
                    return;
                }
            }
            
            // Handle module-specific actions
            if (this.currentModule === 'patients') {
                this.handlePatientsAction(action, target);
            } else if (this.currentModule === 'pharmacy') {
                // Pharmacy module uses its own inline script
                // Module cards handled by PharmacyManager
            } else if (this.currentModule === 'appointments') {
                // Appointments actions handled by its own script
            } else if (this.currentModule === 'doctors') {
                // Handle doctors module actions
                this.handleDoctorsAction(action, target);
            }
        },
        
        /**
         * Handle Doctors module specific actions
         */
        handleDoctorsAction: function(action, target) {
            if (!window.DoctorsManager) {
                console.warn('DoctorsManager not available');
                return;
            }
            
            const id = target.getAttribute('data-id');
            
            switch(action) {
                case 'view':
                    if (id) window.DoctorsManager.viewDoctor(parseInt(id));
                    break;
                case 'edit':
                    if (id) window.DoctorsManager.editDoctor(parseInt(id));
                    break;
                case 'delete':
                    if (id) window.DoctorsManager.deleteDoctor(parseInt(id));
                    break;
            }
        },
        
        /**
         * Open Pharmacy Module in modal
         */
        openPharmacyModule: function(module) {
            // Check if PharmacyManager exists (from pharmacy.php inline script)
            if (window.PharmacyManager && window.PharmacyManager.openPharmacyModal) {
                window.PharmacyManager.openPharmacyModal(module);
            } else if (window.openPharmacyModal) {
                // Fallback: use global function
                window.openPharmacyModal(module);
            } else {
                console.error('PharmacyManager not available. Module:', module);
                alert('Pharmacy module is not loaded. Please refresh the page.');
            }
        },
        
        /**
         * Handle Patients module specific actions
         */
        handlePatientsAction: function(action, target) {
            const patientsManager = this.modules.patients;
            if (!patientsManager) return;
            
            switch(action) {
                case 'add-patient':
                    patientsManager.openModal('add');
                    break;
                case 'edit-patient':
                    const editId = target.getAttribute('data-id');
                    if (editId) patientsManager.openModal('edit', editId);
                    break;
                case 'view-patient':
                    const viewId = target.getAttribute('data-id');
                    if (viewId) patientsManager.viewPatient(viewId);
                    break;
                case 'delete-patient':
                    const deleteId = target.getAttribute('data-id');
                    if (deleteId) patientsManager.deletePatient(deleteId);
                    break;
                case 'close-modal':
                    const modalId = target.getAttribute('data-modal');
                    if (modalId) patientsManager.closeModal(modalId);
                    break;
            }
        },
        
        /**
         * Handle form submissions
         */
        handleFormSubmit: function(e) {
            const form = e.target;
            if (!form.hasAttribute('data-form-type')) return;
            
            const formType = form.getAttribute('data-form-type');
            
            if (formType === 'patient' && this.currentModule === 'patients') {
                e.preventDefault();
                e.stopPropagation();
                const patientsManager = this.modules.patients;
                if (patientsManager) {
                    patientsManager.submitForm();
                }
            } else if (formType === 'staff' && this.currentModule === 'staff') {
                e.preventDefault();
                e.stopPropagation();
                if (window.StaffManager && typeof window.StaffManager.saveStaff === 'function') {
                    window.StaffManager.saveStaff();
                }
            }
        },
        
        /**
         * Handle input events for validation
         */
        handleInput: function(e) {
            // Numbers-only validation for IC and Phone
            if (e.target.id === 'phone' || e.target.id === 'ic_number') {
                e.target.value = e.target.value.replace(/[^0-9]/g, '');
            }
        },
        
        /**
         * Initialize sidebar - set active state
         */
        initSidebar: function() {
            // Highlight current module
            this.updateActiveMenu();
        },
        
        /**
         * Update active menu state
         */
        updateActiveMenu: function() {
            document.querySelectorAll('.menu-item').forEach(item => {
                item.classList.remove('active');
                const itemModule = item.getAttribute('data-module');
                if (itemModule === this.currentModule) {
                    item.classList.add('active');
                }
            });
        },
        
        /**
         * Load module content dynamically
         */
        loadModule: function(module) {
            console.log('Loading module:', module);
            this.currentModule = module;
            
            // Update active menu
            this.updateActiveMenu();
            
            // Update page title
            const titles = {
                'dashboard': 'Dashboard',
                'appointments': 'Appointments',
                'doctors': 'Doctors',
                'staff': 'Other Staff',
                'patients': 'Patients',
                'location': 'Location',
                'pharmacy': 'Pharmacy',
                'reports': 'Reports'
            };
            
            const pageTitle = document.getElementById('page-title');
            if (pageTitle) {
                pageTitle.textContent = titles[module] || 'Dashboard';
            }
            
            // Get content area (using #mainContent or #content-area)
            const contentArea = document.getElementById('mainContent') || document.getElementById('content-area');
            if (!contentArea) {
                console.error('Content area not found');
                return;
            }
            
            // Hide all panels
            document.querySelectorAll('.content-panel').forEach(panel => {
                panel.classList.remove('active');
            });
            
            // Show dashboard if dashboard module
            if (module === 'dashboard') {
                const dashboardPanel = document.getElementById('panel-dashboard');
                if (dashboardPanel) {
                    dashboardPanel.classList.add('active');
                }
                return;
            }
            
            // Check if panel already exists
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
                        // Set HTML content
                        modulePanel.innerHTML = html;
                        
                        // Extract and execute script tags IMMEDIATELY
                        const scripts = modulePanel.querySelectorAll('script');
                        const scriptPromises = [];
                        
                        scripts.forEach((oldScript) => {
                            const newScript = document.createElement('script');
                            if (oldScript.src) {
                                // For external scripts, load them
                                const promise = new Promise((resolve, reject) => {
                                    newScript.onload = resolve;
                                    newScript.onerror = reject;
                                    newScript.src = oldScript.src;
                                    document.head.appendChild(newScript);
                                });
                                scriptPromises.push(promise);
                            } else {
                                // For inline scripts, execute immediately
                                newScript.textContent = oldScript.textContent;
                                document.head.appendChild(newScript);
                                // Remove after execution
                                setTimeout(() => newScript.remove(), 100);
                            }
                            oldScript.remove();
                        });
                        
                        // Wait for all external scripts to load, then initialize
                        Promise.all(scriptPromises).then(() => {
                            // Initialize module-specific functionality
                            setTimeout(() => {
                                this.initModule(module);
                                // Dispatch module loaded event
                                const event = new CustomEvent('moduleLoaded', { 
                                    detail: { module: module } 
                                });
                                document.dispatchEvent(event);
                                
                                // Force button initialization for doctors module
                                if (module === 'doctors') {
                                    setTimeout(() => {
                                        const btn = document.getElementById('btnAddDoctor');
                                        if (btn) {
                                            btn.style.setProperty('pointer-events', 'auto', 'important');
                                            btn.style.setProperty('cursor', 'pointer', 'important');
                                            btn.style.setProperty('z-index', '10000', 'important');
                                            btn.style.setProperty('position', 'relative', 'important');
                                            
                                            // Add global click handler as ultimate fallback
                                            btn.addEventListener('click', function(e) {
                                                e.preventDefault();
                                                e.stopPropagation();
                                                console.log('Add Doctor clicked (app.js fallback)');
                                                if (window.DoctorsManager && window.DoctorsManager.openAddModal) {
                                                    window.DoctorsManager.openAddModal();
                                                } else {
                                                    // Direct modal open fallback
                                                    const modal = document.getElementById('doctorModal');
                                                    if (modal) {
                                                        modal.style.display = 'flex';
                                                        modal.classList.add('active');
                                                        console.log('Modal opened directly');
                                                    }
                                                }
                                                return false;
                                            }, { capture: true });
                                            
                                            console.log('Add Doctor button forced to be clickable with fallback handler');
                                        }
                                    }, 100);
                                }
                            }, 500);
                        }).catch(() => {
                            // Even if scripts fail, try to initialize
                            setTimeout(() => {
                                this.initModule(module);
                                const event = new CustomEvent('moduleLoaded', { 
                                    detail: { module: module } 
                                });
                                document.dispatchEvent(event);
                            }, 500);
                        });
                    })
                    .catch(error => {
                        console.error('Error loading module:', error);
                        modulePanel.innerHTML = `
                            <div class="glass-card" style="text-align: center; padding: 2rem;">
                                <h2 style="color: #ef4444; margin: 0 0 1rem 0;">Error Loading Module</h2>
                                <p style="color: var(--text-muted); margin: 0 0 1.5rem 0;">${error.message}</p>
                                <button type="button" class="btn btn-primary" onclick="location.reload()">Retry</button>
                            </div>
                        `;
                    });
            }
            
            // Show the panel
            modulePanel.classList.add('active');
            
            // Initialize module if already loaded
            if (modulePanel.innerHTML && !modulePanel.innerHTML.includes('Loading')) {
                this.initModule(module);
            }
        },
        
        /**
         * Initialize module-specific functionality
         */
        initModule: function(module) {
            if (module === 'patients') {
                this.initPatientsModule();
            } else if (module === 'pharmacy') {
                // Pharmacy initialization handled by its own script
            } else if (module === 'appointments') {
                // Appointments initialization handled by its own script
            }
        },
        
        /**
         * Initialize Patients Module
         */
        initPatientsModule: function() {
            const container = document.getElementById('patientsPage');
            if (!container) return;
            
            // Check if already initialized
            if (this.modules.patients && this.modules.patients.initialized) {
                return;
            }
            
            // Get patients data from the page
            const patientsData = container.getAttribute('data-patients');
            let patients = [];
            
            try {
                if (patientsData) {
                    patients = JSON.parse(patientsData);
                } else {
                    // Try to get from script tag
                    const scriptTag = document.querySelector('script[data-patients]');
                    if (scriptTag) {
                        patients = JSON.parse(scriptTag.getAttribute('data-patients'));
                    }
                }
            } catch (e) {
                console.warn('Could not parse patients data:', e);
            }
            
            // Initialize Patients Manager
            this.modules.patients = new PatientsManager(patients);
            this.modules.patients.init();
            
            console.log('Patients module initialized');
        },
        
        /**
         * Show toast notification
         */
        showToast: function(message, type = 'success') {
            // Remove existing toast
            const existing = document.querySelector('.app-toast');
            if (existing) existing.remove();
            
            const toast = document.createElement('div');
            toast.className = 'app-toast';
            toast.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: ${type === 'success' ? 'var(--status-success)' : type === 'error' ? 'var(--status-danger)' : 'var(--accent-primary)'};
                color: white;
                padding: 1rem 1.5rem;
                border-radius: var(--radius-md);
                box-shadow: var(--shadow-lg);
                z-index: 1000000;
                animation: slideInRight 0.3s ease;
                max-width: 400px;
                font-weight: 500;
                font-size: 0.95rem;
                pointer-events: auto;
            `;
            toast.innerHTML = `<strong>${type === 'success' ? '✓' : '✗'}</strong> ${message}`;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'slideOutRight 0.3s ease';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }
    };
    
    /**
     * Patients Manager Class - Handles all Patients module functionality
     */
    class PatientsManager {
        constructor(patients = []) {
            this.patients = patients;
            this.filteredPatients = [];
            this.currentPage = 1;
            this.rowsPerPage = 10;
            this.initialized = false;
        }
        
        init() {
            if (this.initialized) return;
            this.initialized = true;
            
            this.filteredPatients = [...this.patients];
            this.renderTable();
            this.setupModalHandlers();
        }
        
        setupModalHandlers() {
            // Close modal on outside click
            document.querySelectorAll('.modal').forEach(modal => {
                modal.addEventListener('click', (e) => {
                    if (e.target === modal) {
                        this.closeModal(modal.id);
                    }
                });
            });
        }
        
        openModal(action, id = null) {
            const modal = document.getElementById('patientModal');
            const form = document.getElementById('patientForm');
            const title = document.getElementById('modalTitle');
            
            if (!modal || !form || !title) {
                console.error('Modal elements not found');
                return;
            }
            
            if (action === 'add') {
                title.textContent = 'Add Patient';
                document.getElementById('formAction').value = 'add';
                document.getElementById('patientId').value = '';
                document.getElementById('patient_id_display').value = 'Auto-generated';
                form.reset();
                // Set today's date as default
                const today = new Date().toISOString().split('T')[0];
                const regDateInput = document.getElementById('registration_date');
                if (regDateInput) regDateInput.value = today;
            } else {
                title.textContent = 'Edit Patient';
                document.getElementById('formAction').value = 'update';
                
                // Fetch patient data
                const formData = new FormData();
                formData.append('ajax', '1');
                formData.append('action', 'get');
                formData.append('id', id);
                
                fetch('modules/patients.php', {
                    method: 'POST',
                    body: formData
                })
                .then(r => r.json())
                .then(data => {
                    if (data.success && data.patient) {
                        const p = data.patient;
                        document.getElementById('patientId').value = p.id;
                        document.getElementById('patient_id_display').value = p.id || 'Auto-generated';
                        document.getElementById('name').value = p.name || '';
                        document.getElementById('phone').value = p.phone || '';
                        document.getElementById('ic_number').value = p.ic_number || '';
                        document.getElementById('disease_type').value = p.disease_type || '';
                        document.getElementById('medicine').value = p.medicine || '';
                        // Set registration date
                        if (p.created_at) {
                            const regDate = new Date(p.created_at).toISOString().split('T')[0];
                            document.getElementById('registration_date').value = regDate;
                        } else {
                            const today = new Date().toISOString().split('T')[0];
                            document.getElementById('registration_date').value = today;
                        }
                    } else {
                        MedHospitalApp.showToast(data.message || 'Patient not found', 'error');
                    }
                })
                .catch(err => {
                    MedHospitalApp.showToast('Error loading patient data: ' + err.message, 'error');
                });
            }
            
            modal.classList.add('active');
        }
        
        closeModal(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.remove('active');
                if (modalId === 'patientModal') {
                    const form = document.getElementById('patientForm');
                    if (form) form.reset();
                }
            }
        }
        
        submitForm() {
            const form = document.getElementById('patientForm');
            if (!form) return;
            
            const formData = new FormData(form);
            
            // Client-side validation
            const name = formData.get('name');
            const phone = formData.get('phone');
            const ic_number = formData.get('ic_number');
            
            if (!name || !phone || !ic_number) {
                MedHospitalApp.showToast('Please fill in all required fields (Name, IC Number, Phone Number)', 'error');
                return;
            }
            
            if (!/^[0-9]+$/.test(phone)) {
                MedHospitalApp.showToast('Phone number must contain only numbers', 'error');
                return;
            }
            
            if (!/^[0-9]+$/.test(ic_number)) {
                MedHospitalApp.showToast('IC Number must contain only numbers', 'error');
                return;
            }
            
            // Submit via fetch
            fetch('modules/patients.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    MedHospitalApp.showToast(data.message, 'success');
                    this.closeModal('patientModal');
                    
                    // Refresh patient list
                    if (data.patient) {
                        const action = formData.get('action');
                        if (action === 'add') {
                            this.patients.unshift(data.patient);
                        } else if (action === 'update') {
                            const index = this.patients.findIndex(p => p.id == data.patient.id);
                            if (index !== -1) {
                                this.patients[index] = data.patient;
                            }
                        }
                    }
                    
                    // Update filtered list and re-render
                    this.applySearch();
                } else {
                    MedHospitalApp.showToast(data.message, 'error');
                }
            })
            .catch(err => {
                MedHospitalApp.showToast('Error: ' + err.message, 'error');
            });
        }
        
        viewPatient(id) {
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('action', 'get');
            formData.append('id', id);
            
            fetch('modules/patients.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success && data.patient) {
                    const p = data.patient;
                    const content = document.getElementById('viewPatientContent');
                    if (content) {
                        content.innerHTML = `
                            <div class="detail-row">
                                <span class="detail-label">Patient ID:</span>
                                <span>${p.id}</span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Name:</span>
                                <span>${this.escapeHtml(p.name || 'N/A')}</span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">IC Number:</span>
                                <span>${this.escapeHtml(p.ic_number || 'N/A')}</span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Phone Number:</span>
                                <span>${this.escapeHtml(p.phone || 'N/A')}</span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Disease Type:</span>
                                <span>${this.escapeHtml(p.disease_type || 'N/A')}</span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Medicine:</span>
                                <span>${this.escapeHtml(p.medicine || 'N/A')}</span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Registration Date:</span>
                                <span>${this.formatDate(p.created_at)}</span>
                            </div>
                        `;
                    }
                    document.getElementById('viewPatientModal').classList.add('active');
                } else {
                    MedHospitalApp.showToast(data.message || 'Patient not found', 'error');
                }
            })
            .catch(err => {
                MedHospitalApp.showToast('Error loading patient: ' + err.message, 'error');
            });
        }
        
        deletePatient(id) {
            if (!confirm('Are you sure you want to delete this patient? This action cannot be undone.')) return;
            
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('action', 'delete');
            formData.append('id', id);
            
            fetch('modules/patients.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    MedHospitalApp.showToast(data.message, 'success');
                    // Remove from list
                    this.patients = this.patients.filter(p => p.id != id);
                    this.applySearch();
                } else {
                    MedHospitalApp.showToast(data.message, 'error');
                }
            })
            .catch(err => {
                MedHospitalApp.showToast('Error: ' + err.message, 'error');
            });
        }
        
        applySearch() {
            const searchInput = document.getElementById('searchInput');
            if (!searchInput) return;
            
            const searchTerm = (searchInput.value || '').toLowerCase();
            
            this.filteredPatients = this.patients.filter(patient => {
                const name = (patient.name || '').toLowerCase();
                const ic = (patient.ic_number || '').toLowerCase();
                return name.includes(searchTerm) || ic.includes(searchTerm);
            });
            
            this.currentPage = 1;
            this.renderTable();
        }
        
        renderTable() {
            const tbody = document.getElementById('patientsTableBody');
            if (!tbody) return;
            
            const start = (this.currentPage - 1) * this.rowsPerPage;
            const end = start + this.rowsPerPage;
            const pagePatients = this.filteredPatients.slice(start, end);
            
            tbody.innerHTML = '';
            
            if (pagePatients.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 2rem; color: var(--text-muted);">No patients found</td></tr>';
            } else {
                pagePatients.forEach(patient => {
                    const row = document.createElement('tr');
                    row.innerHTML = `
                        <td>${patient.id}</td>
                        <td>${this.escapeHtml(patient.name || 'N/A')}</td>
                        <td>${this.escapeHtml(patient.ic_number || 'N/A')}</td>
                        <td>${this.escapeHtml(patient.phone || 'N/A')}</td>
                        <td>${this.escapeHtml(patient.disease_type || 'N/A')}</td>
                        <td>${this.escapeHtml(patient.medicine ? (patient.medicine.length > 50 ? patient.medicine.substring(0, 50) + '...' : patient.medicine) : 'N/A')}</td>
                        <td>${this.formatDate(patient.created_at)}</td>
                        <td>
                            <button type="button" class="btn-action btn-view" data-action="view-patient" data-id="${patient.id}">
                                <i class="fas fa-eye"></i> View
                            </button>
                            <button type="button" class="btn-action btn-edit" data-action="edit-patient" data-id="${patient.id}">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                            <button type="button" class="btn-action btn-delete" data-action="delete-patient" data-id="${patient.id}">
                                <i class="fas fa-trash"></i> Delete
                            </button>
                        </td>
                    `;
                    tbody.appendChild(row);
                });
            }
            
            this.updatePagination();
        }
        
        updatePagination() {
            const total = this.filteredPatients.length;
            const totalPages = Math.ceil(total / this.rowsPerPage);
            const from = total === 0 ? 0 : (this.currentPage - 1) * this.rowsPerPage + 1;
            const to = Math.min(this.currentPage * this.rowsPerPage, total);
            
            const showingFrom = document.getElementById('showingFrom');
            const showingTo = document.getElementById('showingTo');
            const totalPatients = document.getElementById('totalPatients');
            
            if (showingFrom) showingFrom.textContent = from;
            if (showingTo) showingTo.textContent = to;
            if (totalPatients) totalPatients.textContent = total;
            
            const paginationButtons = document.getElementById('paginationButtons');
            if (!paginationButtons) return;
            
            paginationButtons.innerHTML = '';
            
            for (let i = 1; i <= totalPages; i++) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'pagination-btn' + (i === this.currentPage ? ' active' : '');
                btn.textContent = i;
                btn.setAttribute('data-action', 'paginate');
                btn.setAttribute('data-page', i);
                paginationButtons.appendChild(btn);
            }
        }
        
        formatDate(dateStr) {
            if (!dateStr) return 'N/A';
            const date = new Date(dateStr);
            return date.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
        }
        
        escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    }
    
    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => MedHospitalApp.init());
    } else {
        MedHospitalApp.init();
    }
    
    // Add CSS animations for toast
    if (!document.getElementById('app-animations')) {
        const style = document.createElement('style');
        style.id = 'app-animations';
        style.textContent = `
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
    
    // Handle pagination clicks (delegated)
    document.addEventListener('click', (e) => {
        if (e.target.classList.contains('pagination-btn') && e.target.getAttribute('data-action') === 'paginate') {
            e.preventDefault();
            e.stopPropagation();
            const page = parseInt(e.target.getAttribute('data-page'));
            if (MedHospitalApp.modules.patients && page) {
                MedHospitalApp.modules.patients.currentPage = page;
                MedHospitalApp.modules.patients.renderTable();
            }
        }
    }, true);
    
    // Handle search input (delegated)
    document.addEventListener('input', (e) => {
        if (e.target.id === 'searchInput' && MedHospitalApp.currentModule === 'patients') {
            if (MedHospitalApp.modules.patients) {
                MedHospitalApp.modules.patients.applySearch();
            }
        }
    }, true);
    
    // Expose globally for debugging and external calls
    window.MedHospitalApp = MedHospitalApp;
    
    // Global function for pharmacy module opening
    window.openPharmacyModule = function(module) {
        if (MedHospitalApp && MedHospitalApp.openPharmacyModule) {
            MedHospitalApp.openPharmacyModule(module);
        } else {
            console.error('MedHospitalApp not initialized');
        }
    };
    
})();
