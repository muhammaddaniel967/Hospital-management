/**
 * Doctors Management - Database API-based
 * Uses doctors_api.php for all CRUD operations
 */

(function() {
    'use strict';
    
    const DoctorsManager = {
        doctors: [],
        specialties: [],
        searchTimeout: null,
        apiPath: 'modules/doctors_api.php',
        broadcastChannel: null,
        useLocalStorage: false,
        
        init: function() {
            console.log('Initializing Doctors Manager (API)...');
            // Determine API path based on current location
            const currentPath = window.location.pathname;
            // This script runs on admin pages (e.g. /admin/dashboard.php),
            // so the API endpoint should be relative to `/admin/`.
            // Using `admin/modules/...` would resolve to `/admin/admin/modules/...` and 404.
            if (currentPath.includes('/admin/')) {
                this.apiPath = 'modules/doctors_api.php';
            }
            this.setupEventListeners();
            this.loadDoctors();
        },
        
        setupEventListeners: function() {
            const container = document.getElementById('doctorsManagement');
            if (!container) {
                console.error('Doctors management container not found');
                return;
            }
            
            // Add button - CRITICAL: Set up immediately with multiple methods
            const btnAdd = document.getElementById('btnAddDoctor');
            if (!btnAdd) {
                console.error('Add Doctor button not found in DOM');
                return;
            }
            
            // CRITICAL: Force button to be clickable FIRST
            btnAdd.style.pointerEvents = 'auto';
            btnAdd.style.cursor = 'pointer';
            btnAdd.style.zIndex = '1000';
            btnAdd.style.position = 'relative';
            btnAdd.removeAttribute('disabled');
            
            // Remove any onclick that might interfere, then add our handler
            btnAdd.removeAttribute('onclick');
            
            // Method 1: Direct event listener (capture phase) - PRIMARY METHOD
            btnAdd.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                console.log('Add Doctor clicked'); // TEMP DEBUG (requested)
                console.log('Add Doctor button clicked (direct listener)');
                this.openAddModal();
                return false;
            }, true);
            
            // Method 2: Also add in bubble phase
            btnAdd.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                console.log('Add Doctor button clicked (bubble phase)');
                this.openAddModal();
                return false;
            }, false);
            
            // Method 3: Event delegation on container (backup)
            container.addEventListener('click', (e) => {
                if (e.target.closest('#btnAddDoctor') || e.target.id === 'btnAddDoctor' || e.target.closest('button#btnAddDoctor')) {
                    e.preventDefault();
                    e.stopPropagation();
                    console.log('Add Doctor button clicked (delegation)');
                    this.openAddModal();
                    return false;
                }
            }, true);
            
            // Method 4: Add onclick as final fallback
            btnAdd.onclick = (e) => {
                e.preventDefault();
                e.stopPropagation();
                console.log('Add Doctor button clicked (onclick handler)');
                this.openAddModal();
                return false;
            };
            
            console.log('Add Doctor button fully initialized with all handlers');

            // Doctor Account button
            const btnDoctorAccount = document.getElementById('btnDoctorAccount');
            if (btnDoctorAccount) {
                btnDoctorAccount.addEventListener('click', (e) => {
                    e.preventDefault();
                    this.openDoctorAccountModal();
                });
            }
            
            // Search input - real-time filtering
            const searchInput = container.querySelector('#searchInput') || document.getElementById('searchInput');
            if (searchInput) {
                searchInput.addEventListener('input', (e) => {
                    clearTimeout(this.searchTimeout);
                    this.searchTimeout = setTimeout(() => {
                        this.filterDoctors();
                    }, 300);
                });
                
                // Also filter on paste
                searchInput.addEventListener('paste', () => {
                    clearTimeout(this.searchTimeout);
                    this.searchTimeout = setTimeout(() => {
                        this.filterDoctors();
                    }, 300);
                });
            }
            
            // Filter selects
            const specialtyFilter = container.querySelector('#specialtyFilter') || document.getElementById('specialtyFilter');
            const statusFilter = container.querySelector('#statusFilter') || document.getElementById('statusFilter');
            if (specialtyFilter) {
                specialtyFilter.addEventListener('change', () => this.filterDoctors());
            }
            if (statusFilter) {
                statusFilter.addEventListener('change', () => this.filterDoctors());
            }
            
            // Modal close buttons
            const modalClose = document.getElementById('modalClose');
            const viewModalClose = document.getElementById('viewModalClose');
            const doctorAccountModalClose = document.getElementById('doctorAccountModalClose');
            if (modalClose) modalClose.addEventListener('click', () => this.closeModal());
            if (viewModalClose) viewModalClose.addEventListener('click', () => this.closeViewModal());
            if (doctorAccountModalClose) doctorAccountModalClose.addEventListener('click', () => this.closeDoctorAccountModal());
            
            // Cancel button
            const btnCancel = document.getElementById('btnCancel');
            if (btnCancel) btnCancel.addEventListener('click', () => this.closeModal());
            const btnDoctorAccountCancel = document.getElementById('btnDoctorAccountCancel');
            if (btnDoctorAccountCancel) btnDoctorAccountCancel.addEventListener('click', () => this.closeDoctorAccountModal());
            
            // Form submit - CRITICAL: Ensure handler is bound
            const form = document.getElementById('doctorForm');
            if (form) {
                // Remove any existing listeners to avoid duplicates
                const newForm = form.cloneNode(true);
                form.parentNode.replaceChild(newForm, form);
                const freshForm = document.getElementById('doctorForm');
                
                freshForm.addEventListener('submit', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    console.log('Form submit event triggered');
                    this.saveDoctor();
                    return false;
                }, true);
                
                // Also bind to Save button directly as backup
                const saveBtn = document.getElementById('btnSaveDoctor');
                if (saveBtn) {
                    saveBtn.addEventListener('click', (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        console.log('Save button clicked directly');
                        if (freshForm) {
                            freshForm.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
                        } else {
                            this.saveDoctor();
                        }
                        return false;
                    }, true);
                }
                
                // Real-time validation
                const requiredFields = ['doctor_name', 'qualification', 'specialty', 'designation', 'phone', 'email'];
                requiredFields.forEach(fieldId => {
                    const field = document.getElementById(fieldId);
                    if (field) {
                        field.addEventListener('blur', () => {
                            this.validateField(fieldId);
                        });
                        field.addEventListener('input', () => {
                            if (field.classList.contains('error')) {
                                this.validateField(fieldId);
                            }
                        });
                    }
                });
                
                // Email validation
                const emailField = document.getElementById('email');
                if (emailField) {
                    emailField.addEventListener('blur', () => {
                        this.validateEmail();
                    });
                }
                
                // Phone validation
                const phoneField = document.getElementById('phone');
                if (phoneField) {
                    phoneField.addEventListener('blur', () => {
                        this.validatePhone();
                    });
                }
            }

            // Doctor account form submit
            const accountForm = document.getElementById('doctorAccountForm');
            if (accountForm) {
                accountForm.addEventListener('submit', (e) => {
                    e.preventDefault();
                    this.createDoctorAccount();
                });
            }
            
            // Click outside modal to close
            const modal = document.getElementById('doctorModal');
            const viewModal = document.getElementById('viewModal');
            if (modal) {
                modal.addEventListener('click', (e) => {
                    if (e.target === modal || e.target.classList.contains('modal')) {
                        this.closeModal();
                    }
                });
            }
            if (viewModal) {
                viewModal.addEventListener('click', (e) => {
                    if (e.target === viewModal || e.target.classList.contains('modal')) {
                        this.closeViewModal();
                    }
                });
            }
            
            // Event delegation for table actions
            container.addEventListener('click', (e) => {
                const target = e.target.closest('[data-action]');
                if (!target) return;
                
                const action = target.getAttribute('data-action');
                const id = parseInt(target.getAttribute('data-id'));
                
                if (action === 'view') {
                    this.viewDoctor(id);
                } else if (action === 'edit') {
                    this.editDoctor(id);
                } else if (action === 'delete') {
                    this.deleteDoctor(id);
                }
            });

            // ESC to close modals
            document.addEventListener('keydown', (e) => {
                if (e.key !== 'Escape') return;
                const addEditModal = document.getElementById('doctorModal');
                const viewModalEl = document.getElementById('viewModal');
                if (addEditModal && addEditModal.classList.contains('active')) {
                    this.closeModal();
                }
                if (viewModalEl && viewModalEl.classList.contains('active')) {
                    this.closeViewModal();
                }
            });
        },

        openDoctorAccountModal: function() {
            const modal = document.getElementById('doctorAccountModal');
            const select = document.getElementById('account_doctor_id');
            const email = document.getElementById('account_email');
            const password = document.getElementById('account_password');
            if (!modal || !select) return;

            // Populate doctor options
            select.innerHTML = '<option value="">Select Doctor</option>';
            this.doctors.forEach(doc => {
                const opt = document.createElement('option');
                opt.value = doc.id;
                opt.textContent = doc.name || doc.doctor_name || `Doctor #${doc.id}`;
                opt.setAttribute('data-email', doc.email || '');
                select.appendChild(opt);
            });

            if (email) email.value = '';
            if (password) password.value = '';

            select.onchange = () => {
                const selected = select.options[select.selectedIndex];
                if (email && selected) email.value = selected.getAttribute('data-email') || '';
            };

            modal.classList.add('active');
        },

        closeDoctorAccountModal: function() {
            const modal = document.getElementById('doctorAccountModal');
            if (modal) modal.classList.remove('active');
        },

        createDoctorAccount: function() {
            const doctorId = parseInt(document.getElementById('account_doctor_id')?.value || '0', 10);
            const email = (document.getElementById('account_email')?.value || '').trim();
            const password = document.getElementById('account_password')?.value || '';
            if (!doctorId || !email || !password) {
                this.showError('Please fill Doctor, Email and Password.');
                return;
            }

            const fd = new FormData();
            fd.append('action', 'create_account');
            fd.append('doctor_id', String(doctorId));
            fd.append('email', email);
            fd.append('password', password);

            fetch(this.apiPath, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        this.showSuccess(data.message || 'Doctor account created.');
                        this.closeDoctorAccountModal();
                    } else {
                        this.showError(data.message || 'Failed to create doctor account.');
                    }
                })
                .catch(err => this.showError('Error: ' + err.message));
        },
        
        loadDoctors: function() {
            const loadingOverlay = document.getElementById('loadingOverlay');
            const tableContainer = document.querySelector('.table-container');
            const tbody = document.getElementById('doctorsTableBody');
            
            // Show loading only briefly
            if (loadingOverlay && tableContainer) {
                loadingOverlay.style.display = 'flex';
                loadingOverlay.style.pointerEvents = 'none';
            }
            
            // CRITICAL: Ensure Add Doctor button is always clickable
            const btnAdd = document.getElementById('btnAddDoctor');
            if (btnAdd) {
                btnAdd.style.setProperty('pointer-events', 'auto', 'important');
                btnAdd.style.setProperty('z-index', '10001', 'important');
                btnAdd.style.setProperty('position', 'relative', 'important');
            }
            
            // Try API first, fallback to localStorage
            const search = document.getElementById('searchInput')?.value || '';
            const specialty = document.getElementById('specialtyFilter')?.value || '';
            const status = document.getElementById('statusFilter')?.value || '';
            
            // Build query parameters
            const params = new URLSearchParams();
            params.append('action', 'list');
            if (search) params.append('search', search);
            if (specialty) params.append('specialty', specialty);
            if (status) params.append('status', status);
            
            // Set timeout to prevent infinite loading
            const loadTimeout = setTimeout(() => {
                if (loadingOverlay) loadingOverlay.style.display = 'none';
                if (tbody && tbody.innerHTML.includes('Loading')) {
                    console.warn('API timeout, using localStorage fallback');
                    this.loadFromLocalStorage();
                }
            }, 5000);
            
            fetch(`${this.apiPath}?${params.toString()}`)
                .then(response => {
                    clearTimeout(loadTimeout);
                    if (!response.ok) throw new Error('Network error');
                    return response.json();
                })
                .then(data => {
                    clearTimeout(loadTimeout);
                    if (data.success) {
                        console.log('Loaded doctors from API:', data.data.length);
                        this.doctors = Array.isArray(data.data) ? data.data : [];
                        this.useLocalStorage = false;
                        // Update specialties from API response
                        if (data.specialties) {
                            this.specialties = data.specialties;
                            this.populateSpecialtyFilter();
                        }
                        this.saveToLocalStorage();
                        this.filterDoctorsLocal();
                    } else {
                        console.error('Error loading doctors:', data.message);
                        this.loadFromLocalStorage();
                    }
                    if (loadingOverlay) loadingOverlay.style.display = 'none';
                })
                .catch(error => {
                    clearTimeout(loadTimeout);
                    console.error('Error fetching doctors:', error);
                    this.loadFromLocalStorage();
                    if (loadingOverlay) loadingOverlay.style.display = 'none';
                });
        },
        
        loadFromLocalStorage: function() {
            console.log('Loading from localStorage fallback');
            try {
                const stored = localStorage.getItem('doctors_data');
                if (stored) {
                    this.doctors = JSON.parse(stored);
                    this.useLocalStorage = true;
                    // Extract specialties from stored data
                    this.specialties = [...new Set(this.doctors.map(doc => doc.specialization || doc.specialty).filter(s => s))].sort();
                    this.populateSpecialtyFilter();
                    this.filterDoctorsLocal();
                } else {
                    this.doctors = [];
                    this.renderTable();
                }
            } catch (e) {
                console.error('Error loading from localStorage:', e);
                this.doctors = [];
                this.renderTable();
            }
        },
        
        saveToLocalStorage: function() {
            try {
                localStorage.setItem('doctors_data', JSON.stringify(this.doctors));
            } catch (e) {
                console.error('Error saving to localStorage:', e);
            }
        },
        
        filterDoctorsLocal: function() {
            const container = document.getElementById('doctorsManagement');
            const search = ((container?.querySelector('#searchInput') || document.getElementById('searchInput'))?.value || '').toLowerCase();
            const specialty = (container?.querySelector('#specialtyFilter') || document.getElementById('specialtyFilter'))?.value || '';
            const status = (container?.querySelector('#statusFilter') || document.getElementById('statusFilter'))?.value || '';
            
            let filtered = [...this.doctors];
            
            if (search) {
                filtered = filtered.filter(doc => {
                    const name = (doc.name || doc.doctor_name || '').toLowerCase();
                    const spec = (doc.specialization || doc.specialty || '').toLowerCase();
                    const phone = (doc.phone || '').toLowerCase();
                    const email = (doc.email || '').toLowerCase();
                    const designation = (doc.designation || '').toLowerCase();
                    return name.includes(search) || spec.includes(search) || phone.includes(search) || email.includes(search) || designation.includes(search);
                });
            }
            
            if (specialty) {
                filtered = filtered.filter(doc => (doc.specialization || doc.specialty) === specialty);
            }
            
            if (status) {
                filtered = filtered.filter(doc => {
                    const docStatus = doc.status || (doc.availability === 'Available' ? 'Active' : 'Inactive');
                    return docStatus === status;
                });
            }
            
            this.renderTable(filtered);
        },
        
        triggerSync: function() {
            // Trigger custom event for other components
            window.dispatchEvent(new CustomEvent('doctorsUpdated', {
                detail: { timestamp: Date.now() }
            }));
        },
        
        populateSpecialtyFilter: function() {
            const filter = document.getElementById('specialtyFilter');
            if (!filter) return;
            
            // Extract unique specialties from doctors or use stored specialties
            const specialties = this.specialties.length > 0 
                ? this.specialties 
                : [...new Set(this.doctors.map(doc => doc.specialization).filter(s => s))].sort();
            
            const currentValue = filter.value;
            filter.innerHTML = '<option value="">All Specialties</option>';
            
            specialties.forEach(spec => {
                const option = document.createElement('option');
                option.value = spec;
                option.textContent = spec;
                filter.appendChild(option);
            });
            
            if (currentValue) {
                filter.value = currentValue;
            }
        },
        
        filterDoctors: function() {
            // Always filter currently loaded dataset for instant UX.
            // Data is refreshed via loadDoctors() on module init/save/delete.
            this.filterDoctorsLocal();
        },
        
        renderTable: function(doctors = null) {
            const tbody = document.getElementById('doctorsTableBody');
            if (!tbody) return;
            
            const data = doctors || this.doctors;
            
            if (data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="10" class="empty-state">No doctors found. Click "Add Doctor" to get started.</td></tr>';
                return;
            }
            
            // Add fade transition
            tbody.style.opacity = '0';
            tbody.style.transition = 'opacity 0.2s';
            
            setTimeout(() => {
                tbody.innerHTML = data.map(doc => {
                    const docStatus = doc.status || (doc.availability === 'Available' ? 'Active' : 'Inactive');
                    const statusClass = docStatus === 'Active' ? 'active' : (docStatus === 'Inactive' ? 'inactive' : 'on-leave');
                    const statusText = docStatus;
                    
                    return `
                        <tr>
                            <td><strong>${this.escapeHtml(doc.name || '-')}</strong></td>
                            <td>${this.escapeHtml(doc.gender || '-')}</td>
                            <td>${this.escapeHtml(doc.qualification || '-')}</td>
                            <td>${this.escapeHtml(doc.specialization || doc.specialty || '-')}</td>
                            <td>${this.escapeHtml(doc.designation || '-')}</td>
                            <td>${this.escapeHtml(doc.phone || '-')}</td>
                            <td>${this.escapeHtml(doc.email || '-')}</td>
                            <td>${this.escapeHtml(doc.day_off || '-')}</td>
                            <td>
                                <span class="status-badge ${statusClass}">${statusText}</span>
                            </td>
                            <td>
                                <button type="button" class="btn-action btn-view" data-action="view" data-id="${doc.id}">
                                    <i class="fas fa-eye"></i> View
                                </button>
                                <button type="button" class="btn-action btn-edit" data-action="edit" data-id="${doc.id}">
                                    <i class="fas fa-edit"></i> Edit
                                </button>
                                <button type="button" class="btn-action btn-delete" data-action="delete" data-id="${doc.id}">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </td>
                        </tr>
                    `;
                }).join('');
                
                tbody.style.opacity = '1';
            }, 200);
        },
        
        openAddModal: function() {
            console.log('openAddModal called');
            const modal = document.getElementById('doctorModal');
            const form = document.getElementById('doctorForm');
            const title = document.getElementById('modalTitle');
            const idInput = document.getElementById('doctorId');
            const saveBtnText = document.getElementById('saveBtnText');
            const isExpertInput = document.getElementById('is_expert');
            
            if (!modal) {
                console.error('Modal element not found');
                this.showError('Modal not found. Please refresh the page.');
                return;
            }
            
            if (!form || !title || !idInput) {
                console.error('Modal form elements not found', { form: !!form, title: !!title, idInput: !!idInput });
                this.showError('Form elements not found. Please refresh the page.');
                return;
            }
            
            // Reset form and clear errors
            idInput.value = '0';
            form.reset();
            if (isExpertInput) isExpertInput.checked = false;
            if (saveBtnText) saveBtnText.textContent = 'Save';
            if (title) title.textContent = 'Add Doctor';
            title.textContent = 'Add Doctor';
            this.clearFormErrors();
            
            // CRITICAL: Ensure modal is visible and on top
            modal.style.display = 'flex';
            modal.style.zIndex = '100000';
            modal.classList.add('active');
            
            // Ensure modal content is visible
            const modalContent = modal.querySelector('.modal-content');
            if (modalContent) {
                modalContent.style.display = 'block';
                modalContent.style.zIndex = '100001';
            }
            
            // Hide loading overlay if it's showing
            const loadingOverlay = document.getElementById('loadingOverlay');
            if (loadingOverlay) {
                loadingOverlay.style.display = 'none';
            }
            
            // Focus first input for better UX
            const firstInput = form.querySelector('input[type="text"]');
            if (firstInput) {
                setTimeout(() => firstInput.focus(), 100);
            }
        },
        
        clearFormErrors: function() {
            const errorMessages = document.querySelectorAll('.error-message');
            errorMessages.forEach(el => {
                el.classList.remove('show');
                el.textContent = '';
            });
            
            const errorInputs = document.querySelectorAll('.form-group input.error, .form-group select.error');
            errorInputs.forEach(el => el.classList.remove('error'));
        },
        
        showFieldError: function(fieldId, message) {
            const field = document.getElementById(fieldId);
            const errorEl = document.getElementById(`error_${fieldId}`);
            
            if (field) {
                field.classList.add('error');
            }
            
            if (errorEl) {
                errorEl.textContent = message;
                errorEl.classList.add('show');
            }
        },
        
        clearFieldError: function(fieldId) {
            const field = document.getElementById(fieldId);
            const errorEl = document.getElementById(`error_${fieldId}`);
            
            if (field) {
                field.classList.remove('error');
            }
            
            if (errorEl) {
                errorEl.classList.remove('show');
                errorEl.textContent = '';
            }
        },
        
        validateField: function(fieldId) {
            const field = document.getElementById(fieldId);
            if (!field) return true;
            
            const value = field.value.trim();
            let isValid = true;
            let errorMessage = '';
            
            switch(fieldId) {
                case 'doctor_name':
                    if (!value) {
                        isValid = false;
                        errorMessage = 'Doctor name is required';
                    }
                    break;
                case 'qualification':
                    if (!value) {
                        isValid = false;
                        errorMessage = 'Qualification is required';
                    }
                    break;
                case 'specialty':
                    if (!value) {
                        isValid = false;
                        errorMessage = 'Specialty is required';
                    }
                    break;
                case 'designation':
                    if (!value) {
                        isValid = false;
                        errorMessage = 'Designation is required';
                    }
                    break;
                case 'phone':
                    if (!value) {
                        isValid = false;
                        errorMessage = 'Phone is required';
                    } else {
                        const phoneRegex = /^[\d\s\-\+\(\)]+$/;
                        if (!phoneRegex.test(value) || value.replace(/\D/g, '').length < 7) {
                            isValid = false;
                            errorMessage = 'Please enter a valid phone number';
                        }
                    }
                    break;
            }
            
            if (isValid) {
                this.clearFieldError(fieldId);
            } else {
                this.showFieldError(fieldId, errorMessage);
            }
            
            return isValid;
        },
        
        validateEmail: function() {
            const emailField = document.getElementById('email');
            if (!emailField) return true;
            
            const email = emailField.value.trim();
            let isValid = true;
            let errorMessage = '';
            
            if (!email) {
                isValid = false;
                errorMessage = 'Email is required';
            } else {
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(email)) {
                    isValid = false;
                    errorMessage = 'Please enter a valid email address';
                }
            }
            
            if (isValid) {
                this.clearFieldError('email');
            } else {
                this.showFieldError('email', errorMessage);
            }
            
            return isValid;
        },
        
        validatePhone: function() {
            return this.validateField('phone');
        },
        
        editDoctor: function(id) {
            // Try to get from current doctors array first (faster)
            let doc = this.doctors.find(d => d.id == id);
            
            if (doc) {
                this.populateEditForm(doc);
            } else {
                // Fetch from API or localStorage
                if (this.useLocalStorage) {
                    const stored = localStorage.getItem('doctors_data');
                    if (stored) {
                        const allDoctors = JSON.parse(stored);
                        doc = allDoctors.find(d => d.id == id);
                        if (doc) {
                            this.populateEditForm(doc);
                            return;
                        }
                    }
                }
                
                // Fetch from API
                fetch(`${this.apiPath}?action=get&id=${id}`)
                    .then(response => response.json())
                    .then(data => {
                        if (!data.success || !data.data) {
                            this.showError(data.message || 'Doctor not found');
                            return;
                        }
                        this.populateEditForm(data.data);
                    })
                    .catch(error => {
                        console.error('Error fetching doctor:', error);
                        this.showError('Failed to load doctor details');
                    });
            }
        },
        
        populateEditForm: function(doc) {
            const modal = document.getElementById('doctorModal');
            const idInput = document.getElementById('doctorId');
            const nameInput = document.getElementById('doctor_name');
            const genderInput = document.getElementById('gender');
            const qualificationInput = document.getElementById('qualification');
            const specialtyInput = document.getElementById('specialty');
            const designationInput = document.getElementById('designation');
            const phoneInput = document.getElementById('phone');
            const emailInput = document.getElementById('email');
            const dayOffInput = document.getElementById('day_off');
            const statusInput = document.getElementById('status');
            const isExpertInput = document.getElementById('is_expert');
            const title = document.getElementById('modalTitle');
            const saveBtnText = document.getElementById('saveBtnText');
            
            if (!modal || !idInput || !nameInput) {
                console.error('Modal form elements not found');
                return;
            }
            
            this.clearFormErrors();
            
            idInput.value = doc.id;
            nameInput.value = doc.name || doc.doctor_name || '';
            if (genderInput) genderInput.value = doc.gender || '';
            if (qualificationInput) qualificationInput.value = doc.qualification || '';
            if (specialtyInput) specialtyInput.value = doc.specialization || doc.specialty || '';
            if (designationInput) designationInput.value = doc.designation || '';
            if (phoneInput) phoneInput.value = doc.phone || '';
            if (emailInput) emailInput.value = doc.email || '';
            if (dayOffInput) dayOffInput.value = doc.day_off || '';
            const docStatus = doc.status || (doc.availability === 'Available' ? 'Active' : 'Inactive');
            if (statusInput) statusInput.value = docStatus;
            if (isExpertInput) {
                isExpertInput.checked = (doc.is_expert == 1 || doc.is_expert === true || doc.is_expert === '1');
            }
            if (title) title.textContent = 'Edit Doctor';
            if (saveBtnText) saveBtnText.textContent = 'Save Changes';
            
            modal.style.display = 'flex';
            modal.classList.add('active');
        },
        
        viewDoctor: function(id) {
            // Try to get from current doctors array first
            let doc = this.doctors.find(d => d.id == id);
            
            if (doc) {
                this.showViewModal(doc);
            } else {
                // Fetch from API or localStorage
                if (this.useLocalStorage) {
                    const stored = localStorage.getItem('doctors_data');
                    if (stored) {
                        const allDoctors = JSON.parse(stored);
                        doc = allDoctors.find(d => d.id == id);
                        if (doc) {
                            this.showViewModal(doc);
                            return;
                        }
                    }
                }
                
                // Fetch from API
                fetch(`${this.apiPath}?action=get&id=${id}`)
                    .then(response => response.json())
                    .then(data => {
                        if (!data.success || !data.data) {
                            this.showError(data.message || 'Doctor not found');
                            return;
                        }
                        this.showViewModal(data.data);
                    })
                    .catch(error => {
                        console.error('Error fetching doctor:', error);
                        this.showError('Failed to load doctor details');
                    });
            }
        },
        
        showViewModal: function(doc) {
            const viewContentEl = document.getElementById('viewContent');
            if (!viewContentEl) return;
            
            const docStatus = doc.status || (doc.availability === 'Available' ? 'Active' : 'Inactive');
            const statusClass = docStatus === 'Active' ? 'active' : (docStatus === 'Inactive' ? 'inactive' : 'on-leave');
            
            viewContentEl.innerHTML = `
                <div style="color: var(--text-primary);">
                    <div class="view-detail">
                        <strong>Doctor Name:</strong> <span>${this.escapeHtml(doc.name || '-')}</span>
                    </div>
                    <div class="view-detail">
                        <strong>Gender:</strong> <span>${this.escapeHtml(doc.gender || '-')}</span>
                    </div>
                    <div class="view-detail">
                        <strong>Qualification:</strong> <span>${this.escapeHtml(doc.qualification || '-')}</span>
                    </div>
                    <div class="view-detail">
                        <strong>Specialty:</strong> <span>${this.escapeHtml(doc.specialization || doc.specialty || '-')}</span>
                    </div>
                    <div class="view-detail">
                        <strong>Designation:</strong> <span>${this.escapeHtml(doc.designation || '-')}</span>
                    </div>
                    <div class="view-detail">
                        <strong>Phone:</strong> <span>${this.escapeHtml(doc.phone || '-')}</span>
                    </div>
                    <div class="view-detail">
                        <strong>Email:</strong> <span>${this.escapeHtml(doc.email || '-')}</span>
                    </div>
                    <div class="view-detail">
                        <strong>Day Off:</strong> <span>${this.escapeHtml(doc.day_off || '-')}</span>
                    </div>
                    <div class="view-detail">
                        <strong>Status:</strong> <span class="status-badge ${statusClass}">${docStatus}</span>
                    </div>
                </div>
            `;
            const viewModal = document.getElementById('viewModal');
            if (viewModal) {
                viewModal.style.display = 'flex';
                viewModal.classList.add('active');
            }
        },
        
        saveDoctor: function() {
            console.log('saveDoctor called');
            const form = document.getElementById('doctorForm');
            if (!form) {
                console.error('Doctor form not found');
                return;
            }
            
            const submitBtn = document.getElementById('btnSaveDoctor') || form.querySelector('button[type="submit"]');
            const saveBtnText = document.getElementById('saveBtnText');
            const originalText = submitBtn ? submitBtn.innerHTML : '';
            
            // Clear previous errors
            this.clearFormErrors();
            
            // Validate all fields
            const validationErrors = this.validateForm();
            if (validationErrors.length > 0) {
                console.log('Validation errors:', validationErrors);
                validationErrors.forEach(error => {
                    this.showFieldError(error.field, error.message);
                });
                return;
            }
            
            if (submitBtn) {
                submitBtn.disabled = true;
                if (saveBtnText) {
                    saveBtnText.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
                } else {
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
                }
            }
            
            const formData = new FormData(form);
            const id = parseInt(formData.get('id') || 0);
            const isExpert = formData.get('is_expert') === '1' ? 1 : 0;
            
            // Prepare data
            const doctorData = {
                id: id,
                name: (formData.get('doctor_name') || '').trim(),
                gender: formData.get('gender') || '',
                qualification: (formData.get('qualification') || '').trim(),
                specialization: (formData.get('specialty') || '').trim(),
                designation: (formData.get('designation') || '').trim(),
                phone: (formData.get('phone') || '').trim(),
                email: (formData.get('email') || '').trim(),
                day_off: formData.get('day_off') || '',
                status: formData.get('status') || 'Active',
                is_expert: isExpert
            };
            
            console.log('Saving doctor data:', doctorData);
            console.log('API Path:', this.apiPath);
            
            // Try API first, fallback to localStorage
            if (!this.useLocalStorage) {
                const apiData = new FormData();
                apiData.append('action', id === 0 ? 'add' : 'update');
                apiData.append('id', id);
                apiData.append('name', doctorData.name);
                apiData.append('doctor_name', doctorData.name);
                apiData.append('gender', doctorData.gender);
                apiData.append('qualification', doctorData.qualification);
                apiData.append('specialization', doctorData.specialization);
                apiData.append('specialty', doctorData.specialization);
                apiData.append('designation', doctorData.designation);
                apiData.append('phone', doctorData.phone);
                apiData.append('email', doctorData.email);
                apiData.append('day_off', doctorData.day_off);
                apiData.append('status', doctorData.status);
                apiData.append('is_expert', doctorData.is_expert);
                
                console.log('Sending API request to:', this.apiPath);
                
                fetch(this.apiPath, {
                    method: 'POST',
                    body: apiData
                })
                .then(response => {
                    console.log('API Response status:', response.status);
                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('API Response data:', data);
                    if (data.success) {
                        this.showNotification(data.message || (id === 0 ? 'Doctor added successfully' : 'Doctor updated successfully'), 'success');
                        this.closeModal();
                        
                        // Update doctors array with saved doctor data if available
                        if (data.patient) {
                            const action = id === 0 ? 'add' : 'update';
                            if (action === 'add') {
                                this.doctors.unshift(data.patient);
                            } else if (action === 'update') {
                                const index = this.doctors.findIndex(d => d.id == data.patient.id);
                                if (index !== -1) {
                                    this.doctors[index] = data.patient;
                                } else {
                                    this.doctors.push(data.patient);
                                }
                            }
                            // Re-render table with updated data
                            this.filterDoctors();
                        } else {
                            // Refresh doctors table from API
                            setTimeout(() => {
                                this.loadDoctors();
                            }, 300);
                        }
                        
                        // Refresh dashboard stats
                        if (typeof window.refreshDashboardStats === 'function') {
                            console.log('Refreshing dashboard stats');
                            window.refreshDashboardStats();
                        } else {
                            console.warn('refreshDashboardStats function not available');
                        }
                    } else {
                        console.error('API returned error:', data.message);
                        this.showError(data.message || 'Failed to save doctor');
                    }
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        if (saveBtnText) {
                            saveBtnText.textContent = id === 0 ? 'Save' : 'Save Changes';
                        } else {
                            submitBtn.innerHTML = originalText;
                        }
                    }
                })
                .catch(error => {
                    console.error('Error saving doctor:', error);
                    // Do NOT persist to localStorage. Appointments should read from DB, not localStorage.
                    this.showError(error?.message || 'Failed to save doctor (API error)');
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        if (saveBtnText) {
                            saveBtnText.textContent = id === 0 ? 'Save' : 'Save Changes';
                        } else {
                            submitBtn.innerHTML = originalText;
                        }
                    }
                });
            } else {
                // API previously failed; don't write to localStorage for data consistency.
                this.showError('Cannot save doctor: API is unavailable. Please fix the backend/API error and try again.');
                if (submitBtn) submitBtn.disabled = false;
                if (saveBtnText) saveBtnText.textContent = id === 0 ? 'Save' : 'Save Changes';
                if (submitBtn && !saveBtnText) submitBtn.innerHTML = originalText;
            }
        },
        
        validateForm: function() {
            const errors = [];
            
            const doctorName = document.getElementById('doctor_name')?.value.trim() || '';
            const qualification = document.getElementById('qualification')?.value.trim() || '';
            const specialty = document.getElementById('specialty')?.value.trim() || '';
            const designation = document.getElementById('designation')?.value.trim() || '';
            const phone = document.getElementById('phone')?.value.trim() || '';
            const email = document.getElementById('email')?.value.trim() || '';
            // Status should never block saving; default to Active when missing/empty.
            const status = document.getElementById('status')?.value || 'Active';
            
            if (!doctorName) {
                errors.push({ field: 'doctor_name', message: 'Doctor name is required' });
            }
            
            if (!qualification) {
                errors.push({ field: 'qualification', message: 'Qualification is required' });
            }
            
            if (!specialty) {
                errors.push({ field: 'specialty', message: 'Specialty is required' });
            }
            
            if (!designation) {
                errors.push({ field: 'designation', message: 'Designation is required' });
            }
            
            if (!phone) {
                errors.push({ field: 'phone', message: 'Phone is required' });
            } else {
                // Phone validation: allow digits, spaces, dashes, plus, parentheses
                const phoneRegex = /^[\d\s\-\+\(\)]+$/;
                if (!phoneRegex.test(phone) || phone.replace(/\D/g, '').length < 7) {
                    errors.push({ field: 'phone', message: 'Please enter a valid phone number' });
                }
            }
            
            if (!email) {
                errors.push({ field: 'email', message: 'Email is required' });
            } else {
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(email)) {
                    errors.push({ field: 'email', message: 'Please enter a valid email address' });
                }
            }
            
            return errors;
        },
        
        saveToLocalStorageDirect: function(doctorData, isNew) {
            try {
                let doctors = [];
                const stored = localStorage.getItem('doctors_data');
                if (stored) {
                    doctors = JSON.parse(stored);
                }
                
                if (isNew) {
                    // Generate new ID
                    const maxId = doctors.length > 0 ? Math.max(...doctors.map(d => d.id || 0)) : 0;
                    doctorData.id = maxId + 1;
                    doctorData.created_at = new Date().toISOString();
                    doctors.push(doctorData);
                } else {
                    // Update existing
                    const index = doctors.findIndex(d => d.id == doctorData.id);
                    if (index !== -1) {
                        doctors[index] = { ...doctors[index], ...doctorData };
                    } else {
                        doctors.push(doctorData);
                    }
                }
                
                localStorage.setItem('doctors_data', JSON.stringify(doctors));
                this.doctors = doctors;
                this.useLocalStorage = true;
                
                this.showNotification(isNew ? 'Doctor added successfully' : 'Doctor updated successfully', 'success');
                this.closeModal();
                
                // Refresh dashboard stats
                if (typeof window.refreshDashboardStats === 'function') {
                    console.log('Refreshing dashboard stats from localStorage save');
                    window.refreshDashboardStats();
                }
                
                setTimeout(() => {
                    this.filterDoctorsLocal();
                }, 300);
            } catch (e) {
                console.error('Error saving to localStorage:', e);
                this.showError('Failed to save doctor. Please try again.');
            }
        },
        
        deleteDoctor: function(id) {
            if (!confirm('Are you sure you want to delete this doctor? This action cannot be undone.')) return;
            
            const row = document.querySelector(`[data-id="${id}"]`)?.closest('tr');
            if (row) {
                row.style.transition = 'all 0.3s ease';
                row.style.opacity = '0';
                row.style.transform = 'translateX(-100%)';
            }
            
            if (this.useLocalStorage) {
                // Delete from localStorage
                try {
                    const stored = localStorage.getItem('doctors_data');
                    if (stored) {
                        let doctors = JSON.parse(stored);
                        doctors = doctors.filter(d => d.id != id);
                        localStorage.setItem('doctors_data', JSON.stringify(doctors));
                        this.doctors = doctors;
                        this.showNotification('Doctor deleted successfully', 'success');
                        this.filterDoctorsLocal();
                    }
                } catch (e) {
                    console.error('Error deleting from localStorage:', e);
                    if (row) {
                        row.style.opacity = '1';
                        row.style.transform = 'translateX(0)';
                    }
                    this.showError('Failed to delete doctor. Please try again.');
                }
            } else {
                // Delete via API
                const deleteData = new FormData();
                deleteData.append('action', 'delete');
                deleteData.append('id', id);
                
                fetch(this.apiPath, {
                    method: 'POST',
                    body: deleteData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        this.showNotification(data.message || 'Doctor deleted successfully', 'success');
                        this.loadDoctors();
                    } else {
                        if (row) {
                            row.style.opacity = '1';
                            row.style.transform = 'translateX(0)';
                        }
                        this.showError(data.message || 'Failed to delete doctor');
                    }
                })
                .catch(error => {
                    console.error('Error deleting doctor:', error);
                    // Fallback to localStorage
                    try {
                        const stored = localStorage.getItem('doctors_data');
                        if (stored) {
                            let doctors = JSON.parse(stored);
                            doctors = doctors.filter(d => d.id != id);
                            localStorage.setItem('doctors_data', JSON.stringify(doctors));
                            this.doctors = doctors;
                            this.useLocalStorage = true;
                            this.showNotification('Doctor deleted successfully', 'success');
                            this.filterDoctorsLocal();
                        } else {
                            if (row) {
                                row.style.opacity = '1';
                                row.style.transform = 'translateX(0)';
                            }
                            this.showError('Failed to delete doctor. Please try again.');
                        }
                    } catch (e) {
                        if (row) {
                            row.style.opacity = '1';
                            row.style.transform = 'translateX(0)';
                        }
                        this.showError('Failed to delete doctor. Please try again.');
                    }
                });
            }
        },
        
        closeModal: function() {
            const modal = document.getElementById('doctorModal');
            if (modal) {
                modal.classList.remove('active');
                modal.style.display = 'none';
                this.clearFormErrors();
            }
        },
        
        closeViewModal: function() {
            const viewModal = document.getElementById('viewModal');
            if (viewModal) {
                viewModal.classList.remove('active');
                viewModal.style.display = 'none';
            }
        },
        
        showNotification: function(message, type) {
            if (window.MedHospitalApp && window.MedHospitalApp.showToast) {
                window.MedHospitalApp.showToast(message, type);
            } else if (window.Effects && window.Effects.showToast) {
                window.Effects.showToast(message, type);
            } else {
                alert(message);
            }
        },
        
        showError: function(message) {
            this.showNotification(message, 'error');
        },

        showSuccess: function(message) {
            this.showNotification(message, 'success');
        },
        
        escapeHtml: function(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    };
    
    // Initialize when DOM is ready - with retry mechanism
    function initDoctorsManager() {
        const container = document.getElementById('doctorsManagement');
        if (!container) {
            console.warn('Doctors container not found, retrying...');
            setTimeout(initDoctorsManager, 200);
            return;
        }
        
        console.log('Initializing Doctors Manager...');
        
        // Check if already initialized
        if (container.dataset.initialized === 'true') {
            console.log('Doctors Manager already initialized');
            return;
        }
        
        DoctorsManager.init();
        container.dataset.initialized = 'true';
        
        // Verify button exists and is clickable
        const btnAdd = document.getElementById('btnAddDoctor');
        if (btnAdd) {
            console.log('Add Doctor button found and initialized');
            
            // Force clickable with multiple methods - CRITICAL
            btnAdd.style.setProperty('pointer-events', 'auto', 'important');
            btnAdd.style.setProperty('cursor', 'pointer', 'important');
            btnAdd.style.setProperty('z-index', '10000', 'important');
            btnAdd.style.setProperty('position', 'relative', 'important');
            btnAdd.style.setProperty('opacity', '1', 'important');
            btnAdd.style.setProperty('visibility', 'visible', 'important');
            btnAdd.style.setProperty('display', 'inline-block', 'important');
            btnAdd.removeAttribute('disabled');
            
            // Debug: Log button state
            const computedStyle = window.getComputedStyle(btnAdd);
            console.log('Button state:', {
                pointerEvents: computedStyle.pointerEvents,
                zIndex: computedStyle.zIndex,
                position: computedStyle.position,
                cursor: computedStyle.cursor,
                display: computedStyle.display,
                visibility: computedStyle.visibility,
                opacity: computedStyle.opacity
            });
            
            // Add direct click handler as backup - MULTIPLE METHODS
            const clickHandler = function(e) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                console.log('Add Doctor button clicked (initDoctorsManager handler)');
                if (window.DoctorsManager && window.DoctorsManager.openAddModal) {
                    window.DoctorsManager.openAddModal();
                } else {
                    console.error('DoctorsManager.openAddModal not available');
                    // Fallback: try to open modal directly
                    const modal = document.getElementById('doctorModal');
                    if (modal) {
                        modal.classList.add('active');
                        console.log('Modal opened via fallback');
                    }
                }
                return false;
            };
            
            // Add multiple event listeners
            btnAdd.addEventListener('click', clickHandler, { capture: true, once: false });
            btnAdd.addEventListener('click', clickHandler, { capture: false, once: false });
            btnAdd.addEventListener('mousedown', function(e) {
                e.preventDefault();
                e.stopPropagation();
                clickHandler(e);
            }, { capture: true });
            
            // Also set onclick as ultimate fallback
            btnAdd.setAttribute('onclick', 'event.preventDefault(); event.stopPropagation(); if(window.DoctorsManager && window.DoctorsManager.openAddModal){window.DoctorsManager.openAddModal();}else{const m=document.getElementById("doctorModal");if(m)m.classList.add("active");} return false;');
        } else {
            console.error('Add Doctor button NOT found after initialization');
        }
    }
    
    // Try initialization immediately if container exists
    if (document.getElementById('doctorsManagement')) {
        initDoctorsManager();
    } else {
        // Wait for DOM or module load
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initDoctorsManager);
        } else {
            setTimeout(initDoctorsManager, 100);
        }
    }
    
    // Listen for module loaded event from app.js
    document.addEventListener('moduleLoaded', (e) => {
        if (e.detail && e.detail.module === 'doctors') {
            setTimeout(initDoctorsManager, 200);
        }
    });
    
    // Also listen for custom event when module content is inserted
    const observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            mutation.addedNodes.forEach((node) => {
                if (node.nodeType === 1 && (node.id === 'doctorsManagement' || node.querySelector?.('#doctorsManagement'))) {
                    setTimeout(initDoctorsManager, 200);
                }
            });
        });
    });
    
    // Start observing when DOM is ready
    if (document.body) {
        observer.observe(document.body, { childList: true, subtree: true });
    } else {
        document.addEventListener('DOMContentLoaded', () => {
            observer.observe(document.body, { childList: true, subtree: true });
        });
    }
    
    window.DoctorsManager = DoctorsManager;
    
    // DEBUG: Test button clickability after a delay
    setTimeout(() => {
        const btn = document.getElementById('btnAddDoctor');
        if (btn) {
            console.log('=== ADD DOCTOR BUTTON DIAGNOSTIC ===');
            const rect = btn.getBoundingClientRect();
            const style = window.getComputedStyle(btn);
            console.log('Button found:', {
                id: btn.id,
                visible: rect.width > 0 && rect.height > 0,
                position: { x: rect.x, y: rect.y, width: rect.width, height: rect.height },
                pointerEvents: style.pointerEvents,
                zIndex: style.zIndex,
                cursor: style.cursor,
                display: style.display,
                visibility: style.visibility,
                opacity: style.opacity,
                disabled: btn.disabled
            });
            
            // Test if button is actually clickable
            const testClick = document.createElement('div');
            testClick.style.cssText = 'position: fixed; top: ' + (rect.top + 5) + 'px; left: ' + (rect.left + 5) + 'px; width: ' + rect.width + 'px; height: ' + rect.height + 'px; background: rgba(255,0,0,0.1); z-index: 99999; pointer-events: none;';
            testClick.innerHTML = '<div style="color: red; font-size: 10px;">Click Test Area</div>';
            document.body.appendChild(testClick);
            setTimeout(() => testClick.remove(), 3000);
        } else {
            console.error('=== ADD DOCTOR BUTTON NOT FOUND ===');
        }
    }, 2000);
})();
