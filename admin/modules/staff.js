/**
 * Staff Management - Database API-based
 * Uses staff_api.php for all CRUD operations
 */

(function() {
    'use strict';
    
    const StaffManager = {
        staff: [],
        roles: [],
        searchTimeout: null,
        apiPath: 'modules/staff.php',
        useLocalStorage: false,
        originalValues: null,
        currentViewedStaff: null,
        
        init: function() {
            console.log('Initializing Staff Manager...');
            // This module is loaded from /admin/dashboard.php, so use admin-relative API path.
            this.apiPath = 'modules/staff.php';
            this.setupEventListeners();
            this.loadStaff();
        },

        apiFetch: function(url, options = {}) {
            const headers = new Headers(options.headers || {});
            if (!headers.has('Accept')) headers.set('Accept', 'application/json');
            if (!headers.has('X-Requested-With')) headers.set('X-Requested-With', 'XMLHttpRequest');
            return fetch(url, {
                credentials: 'same-origin',
                ...options,
                headers
            });
        },
        
        setupEventListeners: function() {
            const container = document.getElementById('staffManagement');
            if (!container) {
                console.error('Staff management container not found');
                return;
            }
            
            // Event delegation for Add Staff button - works even if button is added later
            container.addEventListener('click', (e) => {
                const btnAdd = e.target.closest('#btnAddStaff') || 
                               e.target.closest('[data-action="add-staff"]') ||
                               (e.target.id === 'btnAddStaff' ? e.target : null);
                
                if (btnAdd) {
                    e.preventDefault();
                    e.stopPropagation();
                    e.stopImmediatePropagation();
                    console.log('=== Add Staff clicked ===');
                    console.log('Button element:', btnAdd);
                    console.log('Target element:', e.target);
                    this.openAddModal();
                    return;
                }
            }, true); // Use capture phase
            
            // Direct binding as backup (if button exists now)
            const btnAdd = document.getElementById('btnAddStaff');
            if (btnAdd) {
                console.log('Direct binding to btnAddStaff');
                btnAdd.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    console.log('Add Staff clicked (direct binding)');
                    this.openAddModal();
                }, true);
            } else {
                console.warn('btnAddStaff not found during init, will use event delegation');
            }
            
            // Search input - real-time filtering
            const searchInput = container.querySelector('#searchInput') || document.getElementById('searchInput');
            if (searchInput) {
                searchInput.addEventListener('input', (e) => {
                    clearTimeout(this.searchTimeout);
                    this.searchTimeout = setTimeout(() => {
                        this.filterStaff();
                    }, 300);
                });
            }
            
            // Filter selects
            const roleFilter = container.querySelector('#roleFilter') || document.getElementById('roleFilter');
            const departmentFilter = container.querySelector('#departmentFilter') || document.getElementById('departmentFilter');
            const statusFilter = container.querySelector('#statusFilter') || document.getElementById('statusFilter');
            if (roleFilter) {
                roleFilter.addEventListener('change', () => this.filterStaff());
            }
            if (departmentFilter) {
                departmentFilter.addEventListener('change', () => this.filterStaff());
            }
            if (statusFilter) {
                statusFilter.addEventListener('change', () => this.filterStaff());
            }
            
            // Modal close buttons
            const modalClose = document.getElementById('modalClose');
            if (modalClose) {
                modalClose.addEventListener('click', () => this.closeModal());
            }
            
            // View modal close buttons
            const viewModalClose = document.getElementById('viewStaffModalClose');
            const viewStaffCloseBtn = document.getElementById('viewStaffCloseBtn');
            const viewStaffSavePdfBtn = document.getElementById('viewStaffSavePdf');
            if (viewModalClose) {
                viewModalClose.addEventListener('click', () => this.closeViewModal());
            }
            if (viewStaffCloseBtn) {
                viewStaffCloseBtn.addEventListener('click', () => this.closeViewModal());
            }
            if (viewStaffSavePdfBtn) {
                viewStaffSavePdfBtn.addEventListener('click', () => this.saveViewAsPdf());
            }
            
            // Cancel button - always reset & close modal
            const btnCancel = document.getElementById('btnCancel');
            if (btnCancel) {
                btnCancel.addEventListener('click', () => {
                    this.revertForm();
                    this.closeModal();
                });
            }
            
            // Store reference to this for event handlers
            const self = this;
            
            // Single, central handler for form submit (covers Add & Edit)
            document.addEventListener('submit', function(e) {
                if (e.target && e.target.id === 'staffForm') {
                    e.preventDefault();
                    e.stopPropagation();
                    console.log('=== Staff form submit ===');
                    self.saveStaff();
                }
            }, true);
            
            // Real-time validation
            const requiredFields = ['name', 'role', 'department', 'email', 'phone'];
            requiredFields.forEach(fieldId => {
                const field = document.getElementById(fieldId);
                if (field) {
                    field.addEventListener('blur', () => {
                        this.validateField(fieldId);
                    });
                    field.addEventListener('input', () => {
                        if (field.classList.contains('error')) {
                            this.clearFieldError(fieldId);
                        }
                    });
                }
            });
            
            // ESC to close modals
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    const staffModal = document.getElementById('staffModal');
                    const viewModal = document.getElementById('viewStaffModal');
                    
                    if (staffModal && staffModal.classList.contains('active')) {
                        this.revertForm();
                        this.closeModal();
                    } else if (viewModal && viewModal.classList.contains('active')) {
                        this.closeViewModal();
                    }
                }
            });
            
            // Click outside modals to close
            const staffModal = document.getElementById('staffModal');
            const viewModal = document.getElementById('viewStaffModal');
            
            if (staffModal) {
                staffModal.addEventListener('click', (e) => {
                    if (e.target === staffModal) {
                        this.revertForm();
                        this.closeModal();
                    }
                });
            }
            
            if (viewModal) {
                viewModal.addEventListener('click', (e) => {
                    if (e.target === viewModal) {
                        this.closeViewModal();
                    }
                });
            }
            
            // Event delegation for table actions (Edit/Delete buttons)
            container.addEventListener('click', function(e) {
                const target = e.target.closest('[data-action]');
                if (!target) return;
                
                const action = target.getAttribute('data-action');
                const idStr = target.getAttribute('data-id');
                
                if (!action || !idStr) return;
                
                const id = parseInt(idStr);
                if (isNaN(id) || id <= 0) {
                    console.error('Invalid staff ID:', idStr);
                    return;
                }
                
                console.log('Table action clicked:', action, 'ID:', id);
                
                e.preventDefault();
                e.stopPropagation();
                
                if (action === 'view') {
                    self.viewStaff(id);
                } else if (action === 'edit') {
                    self.editStaff(id);
                } else if (action === 'delete') {
                    self.deleteStaff(id);
                }
            }, true);
        },
        
        loadStaff: function() {
            const loadingOverlay = document.getElementById('loadingOverlay');
            
            if (loadingOverlay) {
                loadingOverlay.style.display = 'flex';
            }
            
            const apiUrl = `${this.apiPath}?action=get_staff`;
            console.log('Loading staff from API URL:', apiUrl);

            const loadTimeout = setTimeout(() => {
                if (loadingOverlay) loadingOverlay.style.display = 'none';
                console.warn('Staff API timeout after 5s');
            }, 5000);
            
            this.apiFetch(apiUrl)
                .then(response => {
                    clearTimeout(loadTimeout);
                    console.log('Staff API HTTP status:', response.status, response.statusText);
                    if (!response.ok) {
                        return response.text().then(text => {
                            console.error('Staff API non-OK response body:', text);
                            throw new Error(`HTTP ${response.status} ${response.statusText}`);
                        });
                    }
                    return response.json();
                })
                .then(data => {
                    clearTimeout(loadTimeout);
                    if (data.success) {
                        const rows = Array.isArray(data.data) ? data.data : (data.data ? [data.data] : []);
                        console.log('Loaded staff from API:', rows.length);
                        this.staff = rows;
                        this.roles = [...new Set(this.staff.map(s => (s.position || s.role || '').trim()).filter(Boolean))].sort();
                        this.departments = [...new Set(this.staff.map(s => (s.department || '').trim()).filter(Boolean))].sort();
                        this.populateRoleFilter();
                        this.populateDepartmentFilter();
                        this.useLocalStorage = false;
                        this.filterStaffLocal();
                    } else {
                        console.error('Staff API returned success=false:', data);
                        this.showError((data && data.message) ? data.message : 'Failed to load staff from API');
                        this.staff = [];
                        this.renderTable();
                    }
                    if (loadingOverlay) loadingOverlay.style.display = 'none';
                })
                .catch(error => {
                    clearTimeout(loadTimeout);
                    console.error('Error fetching staff from API:', error);
                    this.showError(error?.message || 'Failed to load staff from API');
                    this.staff = [];
                    this.renderTable();
                    if (loadingOverlay) loadingOverlay.style.display = 'none';
                });
        },
        
        loadFromLocalStorage: function() {
            console.log('Loading from localStorage fallback');
            try {
                const stored = localStorage.getItem('staff_data');
                if (stored) {
                    this.staff = JSON.parse(stored);
                    this.useLocalStorage = true;
                    this.roles = [...new Set(this.staff.map(s => (s.position || s.role || '').trim()).filter(Boolean))].sort();
                    this.departments = [...new Set(this.staff.map(s => s.department).filter(d => d))].sort();
                    this.populateRoleFilter();
                    this.populateDepartmentFilter();
                    this.filterStaffLocal();
                } else {
                    this.staff = [];
                    this.renderTable();
                }
            } catch (e) {
                console.error('Error loading from localStorage:', e);
                this.staff = [];
                this.renderTable();
            }
        },
        
        populateRoleFilter: function() {
            const roleFilter = document.getElementById('roleFilter');
            if (!roleFilter) return;
            
            const currentValue = roleFilter.value;
            roleFilter.innerHTML = '<option value="">All Roles</option>';
            
            this.roles.forEach(role => {
                const option = document.createElement('option');
                option.value = role;
                option.textContent = role;
                roleFilter.appendChild(option);
            });
            
            roleFilter.value = currentValue;
        },
        
        populateDepartmentFilter: function() {
            const deptFilter = document.getElementById('departmentFilter');
            if (!deptFilter) return;
            
            const currentValue = deptFilter.value;
            deptFilter.innerHTML = '<option value="">All Departments</option>';
            
            this.departments.forEach(dept => {
                const option = document.createElement('option');
                option.value = dept;
                option.textContent = dept;
                deptFilter.appendChild(option);
            });
            
            deptFilter.value = currentValue;
        },
        
        renderTable: function(staff = null) {
            const tbody = document.getElementById('staffTableBody');
            if (!tbody) return;
            
            const data = staff || this.staff;
            
            if (data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="empty-state">No staff found. Click "Add Staff" to get started.</td></tr>';
                return;
            }
            
            tbody.style.opacity = '0';
            tbody.style.transition = 'opacity 0.2s';
            
            setTimeout(() => {
                tbody.innerHTML = data.map(s => {
                    return `
                        <tr>
                            <td>${this.escapeHtml(s.staff_id || '')}</td>
                            <td><strong>${this.escapeHtml(s.name || '')}</strong></td>
                            <td>${this.escapeHtml(s.position || '')}</td>
                            <td>${this.escapeHtml(s.department || '')}</td>
                            <td>${this.escapeHtml(s.phone || '')}</td>
                            <td>${this.escapeHtml(s.email || '')}</td>
                            <td>
                                <button type="button" class="btn-action btn-view" data-action="view" data-id="${s.id}">
                                    <i class="fas fa-eye"></i> View
                                </button>
                                <button type="button" class="btn-action btn-edit" data-action="edit" data-id="${s.id}">
                                    <i class="fas fa-edit"></i> Edit
                                </button>
                                <button type="button" class="btn-action btn-delete" data-action="delete" data-id="${s.id}">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </td>
                        </tr>
                    `;
                }).join('');
                
                tbody.style.opacity = '1';
            }, 100);
        },
        
        filterStaff: function() {
            this.filterStaffLocal();
        },
        
        filterStaffLocal: function() {
            const container = document.getElementById('staffManagement');
            const search = ((container?.querySelector('#searchInput') || document.getElementById('searchInput'))?.value || '').trim().toLowerCase();
            const role = (container?.querySelector('#roleFilter') || document.getElementById('roleFilter'))?.value || '';
            const department = (container?.querySelector('#departmentFilter') || document.getElementById('departmentFilter'))?.value || '';
            const status = (container?.querySelector('#statusFilter') || document.getElementById('statusFilter'))?.value || '';
            
            const source = Array.isArray(this.staff) ? this.staff : [];
            let filtered = source.filter(s => {
                const roleValue = String(s.position || s.role || '');
                const deptValue = String(s.department || '');
                const emailValue = String(s.email || '');
                const phoneValue = String(s.phone || '');
                const nameValue = String(s.name || '');
                const staffIdValue = String(s.staff_id || s.id || '');
                const statusValue = String(s.status || 'Active');
                const matchSearch = !search || 
                    nameValue.toLowerCase().includes(search) ||
                    staffIdValue.toLowerCase().includes(search) ||
                    roleValue.toLowerCase().includes(search) ||
                    deptValue.toLowerCase().includes(search) ||
                    emailValue.toLowerCase().includes(search) ||
                    phoneValue.toLowerCase().includes(search);
                
                const matchRole = !role || roleValue === role;
                const matchDepartment = !department || deptValue === department;
                const matchStatus = !status || statusValue === status;
                
                return matchSearch && matchRole && matchDepartment && matchStatus;
            });
            
            this.renderTable(filtered);
        },
        
        openAddModal: function() {
            console.log('=== openAddModal called ===');
            const modal = document.getElementById('staffModal');
            const form = document.getElementById('staffForm');
            const title = document.getElementById('modalTitle');
            const idInput = document.getElementById('staffId');
            const saveBtnText = document.getElementById('saveBtnText');
            const submitBtn = document.getElementById('btnSave');
            
            if (!modal || !form || !title || !idInput) {
                console.error('Modal elements not found');
                return;
            }
            
            // Reset form to pristine Add state
            idInput.value = '0';
            form.reset();
            this.originalValues = null;
            if (saveBtnText) saveBtnText.textContent = 'Save';
            if (title) title.textContent = 'Add Staff';
            this.clearFormErrors();
            
            // Re-enable Save button if it was disabled
            if (submitBtn) {
                submitBtn.disabled = false;
            }
            
            // Lock body scroll
            document.body.style.overflow = 'hidden';
            
            modal.style.display = 'flex';
            modal.classList.add('active');
            
            console.log('Modal opened successfully');
        },
        
        editStaff: function(id) {
            let staff = this.staff.find(s => s.id == id);
            
            if (staff) {
                this.populateEditForm(staff);
            } else {
                // Fetch from API
                this.apiFetch(`${this.apiPath}?action=get_staff&id=${id}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success && data.data) {
                            this.populateEditForm(data.data);
                        } else {
                            this.showError(data.message || 'Staff not found');
                        }
                    })
                    .catch(error => {
                        console.error('Error fetching staff:', error);
                        this.showError('Failed to load staff details');
                    });
            }
        },
        
        populateEditForm: function(staff) {
            const modal = document.getElementById('staffModal');
            const form = document.getElementById('staffForm');
            const title = document.getElementById('modalTitle');
            const idInput = document.getElementById('staffId');
            const saveBtnText = document.getElementById('saveBtnText');
            
            if (!modal || !form || !title || !idInput) {
                console.error('Modal form elements not found');
                return;
            }
            
            // Store original values for cancel
            this.originalValues = {
                id: staff.id,
                staff_id: staff.staff_id || '',
                name: staff.name || '',
                position: staff.position || '',
                department: staff.department || '',
                phone: staff.phone || '',
                email: staff.email || '',
                gender: staff.gender || '',
                ic_number: staff.staff_id || staff.ic_number || '',
                address: staff.address || '',
                working_shift: staff.working_shift || '',
                join_date: staff.join_date || '',
                status: staff.status || 'Active',
                notes: staff.notes || ''
            };
            
            this.clearFormErrors();
            
            idInput.value = staff.id;
            document.getElementById('name').value = staff.name || '';
            document.getElementById('role').value = staff.position || '';
            document.getElementById('department').value = staff.department || '';
            document.getElementById('email').value = staff.email || '';
            document.getElementById('phone').value = staff.phone || '';
            if (document.getElementById('gender')) document.getElementById('gender').value = staff.gender || '';
            if (document.getElementById('ic_number')) document.getElementById('ic_number').value = staff.staff_id || staff.ic_number || '';
            if (document.getElementById('address')) document.getElementById('address').value = staff.address || '';
            if (document.getElementById('working_shift')) document.getElementById('working_shift').value = staff.working_shift || '';
            if (document.getElementById('join_date')) document.getElementById('join_date').value = staff.join_date || '';
            if (document.getElementById('status')) document.getElementById('status').value = staff.status || 'Active';
            if (document.getElementById('notes')) document.getElementById('notes').value = staff.notes || '';
            
            if (title) title.textContent = 'Edit Staff';
            if (saveBtnText) saveBtnText.textContent = 'Save Changes';
            
            // Lock body scroll
            document.body.style.overflow = 'hidden';
            
            modal.style.display = 'flex';
            modal.classList.add('active');
        },
        
        revertForm: function() {
            const form = document.getElementById('staffForm');
            const idInput = document.getElementById('staffId');

            // If we are in Add mode (no originalValues), just fully reset the form
            if (!this.originalValues) {
                if (form) {
                    form.reset();
                }
                if (idInput) {
                    idInput.value = '0';
                }
                this.clearFormErrors();
                return;
            }

            // Edit mode: restore original values
            document.getElementById('staffId').value = this.originalValues.id || '0';
            document.getElementById('name').value = this.originalValues.name || '';
            document.getElementById('role').value = this.originalValues.position || '';
            document.getElementById('department').value = this.originalValues.department || '';
            document.getElementById('email').value = this.originalValues.email || '';
            document.getElementById('phone').value = this.originalValues.phone || '';
            if (document.getElementById('gender')) document.getElementById('gender').value = this.originalValues.gender || '';
            if (document.getElementById('ic_number')) document.getElementById('ic_number').value = this.originalValues.ic_number || '';
            if (document.getElementById('address')) document.getElementById('address').value = this.originalValues.address || '';
            if (document.getElementById('working_shift')) document.getElementById('working_shift').value = this.originalValues.working_shift || '';
            if (document.getElementById('join_date')) document.getElementById('join_date').value = this.originalValues.join_date || '';
            if (document.getElementById('status')) document.getElementById('status').value = this.originalValues.status || 'Active';
            if (document.getElementById('notes')) document.getElementById('notes').value = this.originalValues.notes || '';
            
            this.clearFormErrors();
        },
        
        closeModal: function() {
            const modal = document.getElementById('staffModal');
            if (modal) {
                modal.style.display = 'none';
                modal.classList.remove('active');
            }
            
            // Restore body scroll
            document.body.style.overflow = '';
            
            this.originalValues = null;
        },
        
        saveStaff: function() {
            console.log('=== saveStaff called ===');
            const form = document.getElementById('staffForm');
            if (!form) {
                console.error('Staff form not found');
                alert('Error: Form not found. Please refresh the page.');
                return;
            }
            
            const submitBtn = document.getElementById('btnSave');
            const saveBtnText = document.getElementById('saveBtnText');
            const originalText = submitBtn ? submitBtn.innerHTML : '';
            
            // Prevent double submission
            if (submitBtn && submitBtn.disabled) {
                console.log('Save already in progress, ignoring duplicate call');
                return;
            }
            
            // Clear previous errors
            this.clearFormErrors();
            
            // Validate all fields
            const validationErrors = this.validateForm();
            if (validationErrors.length > 0) {
                console.log('Validation errors:', validationErrors);
                validationErrors.forEach(error => {
                    this.showFieldError(error.field, error.message);
                });
                // Scroll to first error
                const firstErrorField = document.getElementById(validationErrors[0].field);
                if (firstErrorField) {
                    firstErrorField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    firstErrorField.focus();
                }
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
            const actionName = id === 0 ? 'add_staff' : 'update_staff';
            
            const staffData = {
                id: id,
                staff_id: (formData.get('staff_id') || '').trim(),
                name: (formData.get('name') || '').trim(),
                position: (formData.get('role') || '').trim(),
                department: (formData.get('department') || '').trim(),
                email: (formData.get('email') || '').trim(),
                phone: (formData.get('phone') || '').trim(),
                gender: (formData.get('gender') || '').trim(),
                ic_number: (formData.get('ic_number') || '').trim(),
                address: (formData.get('address') || '').trim(),
                working_shift: (formData.get('working_shift') || '').trim(),
                join_date: (formData.get('join_date') || '').trim() || null,
                status: formData.get('status') || 'Active',
                notes: (formData.get('notes') || '').trim()
            };
            
            console.log('Saving staff data:', staffData);
            
            // Try API first, fallback to localStorage
            if (!this.useLocalStorage) {
                const apiData = new FormData();
                // Send action both in the URL and the body to avoid any PHP $_POST parsing edge cases.
                apiData.append('action', actionName);
                apiData.append('id', id);
                apiData.append('staff_id', staffData.staff_id);
                apiData.append('name', staffData.name);
                apiData.append('position', staffData.position);
                apiData.append('department', staffData.department);
                apiData.append('email', staffData.email);
                apiData.append('phone', staffData.phone);
                apiData.append('gender', staffData.gender);
                apiData.append('ic_number', staffData.ic_number);
                apiData.append('address', staffData.address);
                apiData.append('working_shift', staffData.working_shift);
                apiData.append('join_date', staffData.join_date || '');
                apiData.append('status', staffData.status);
                apiData.append('notes', staffData.notes);
                
                this.apiFetch(`${this.apiPath}?action=${encodeURIComponent(actionName)}`, {
                    method: 'POST',
                    body: apiData
                })
                .then(async response => {
                    console.log('API Response status:', response.status);
                    const text = await response.text();
                    let data = null;
                    try {
                        data = text ? JSON.parse(text) : null;
                    } catch (e) {
                        throw new Error(`Invalid JSON response from API: ${String(text).slice(0, 180)}`);
                    }
                    console.log('API Response data:', data ?? text);

                    if (!response.ok) {
                        const msg = (data && data.message) ? data.message : `HTTP ${response.status}: ${response.statusText}`;
                        throw new Error(msg);
                    }
                    return data;
                })
                .then(data => {
                    if (data && data.success) {
                        const successMessage = data.message || (id === 0 ? 'Staff added successfully' : 'Staff updated successfully');
                        console.log('Save successful:', successMessage);
                        this.showNotification(successMessage, 'success');
                        
                        // Close modal first
                        this.closeModal();

                        // Always reload from API to ensure we are in sync with the real database
                        console.log('Reloading staff list from API after save');
                        setTimeout(() => {
                            this.loadStaff();
                        }, 200);
                    } else {
                        const msg = (data && data.message) ? data.message : 'Failed to save staff';
                        console.error('API returned error:', msg, data);
                        this.showError(msg);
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
                    console.error('Error saving staff:', error);
                    this.showError(error?.message || 'Failed to save staff. Please try again.');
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
                // Currently we expect API to be available; do not fall back to localStorage
                this.showError('API is not available. Please refresh the page.');
                if (submitBtn) {
                    submitBtn.disabled = false;
                    if (saveBtnText) {
                        saveBtnText.textContent = id === 0 ? 'Save' : 'Save Changes';
                    } else {
                        submitBtn.innerHTML = originalText;
                    }
                }
            }
        },
        
        validateForm: function() {
            const errors = [];
            
            const name = document.getElementById('name')?.value.trim() || '';
            const role = document.getElementById('role')?.value.trim() || '';
            const department = document.getElementById('department')?.value.trim() || '';
            const email = document.getElementById('email')?.value.trim() || '';
            const phone = document.getElementById('phone')?.value.trim() || '';
            const status = document.getElementById('status')?.value || '';
            
            if (!name) {
                errors.push({ field: 'name', message: 'Full name is required' });
            }
            
            if (!role) {
                errors.push({ field: 'role', message: 'Role is required' });
            }
            
            if (!department) {
                errors.push({ field: 'department', message: 'Department is required' });
            }
            
            if (!email) {
                errors.push({ field: 'email', message: 'Email is required' });
            } else {
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(email)) {
                    errors.push({ field: 'email', message: 'Please enter a valid email address' });
                }
            }
            
            if (!phone) {
                errors.push({ field: 'phone', message: 'Phone number is required' });
            } else {
                const phoneRegex = /^[\d\s\-\+\(\)]+$/;
                if (!phoneRegex.test(phone) || phone.replace(/\D/g, '').length < 7) {
                    errors.push({ field: 'phone', message: 'Please enter a valid phone number' });
                }
            }
            
            // status/ic_number are not part of the staff DB update contract
            // keep UI fields optional without blocking save
            
            return errors;
        },
        
        validateField: function(fieldId) {
            const field = document.getElementById(fieldId);
            if (!field) return true;
            
            const value = field.value.trim();
            let isValid = true;
            let errorMessage = '';
            
            if (fieldId === 'name' || fieldId === 'role') {
                if (!value) {
                    isValid = false;
                    errorMessage = `${fieldId === 'name' ? 'Name' : 'Role'} is required`;
                }
            } else if (fieldId === 'department') {
                if (!value) {
                    isValid = false;
                    errorMessage = 'Department is required';
                }
            } else if (fieldId === 'email') {
                if (!value) {
                    isValid = false;
                    errorMessage = 'Email is required';
                } else {
                    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                    if (!emailRegex.test(value)) {
                        isValid = false;
                        errorMessage = 'Please enter a valid email address';
                    }
                }
            } else if (fieldId === 'phone') {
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
            }
            
            if (isValid) {
                this.clearFieldError(fieldId);
            } else {
                this.showFieldError(fieldId, errorMessage);
            }
            
            return isValid;
        },
        
        showFieldError: function(fieldId, message) {
            const errorDiv = document.getElementById(`error_${fieldId}`);
            const field = document.getElementById(fieldId);
            
            if (errorDiv) {
                errorDiv.textContent = message;
                errorDiv.classList.add('show');
            }
            
            if (field) {
                field.classList.add('error');
            }
        },
        
        clearFieldError: function(fieldId) {
            const errorDiv = document.getElementById(`error_${fieldId}`);
            const field = document.getElementById(fieldId);
            
            if (errorDiv) {
                errorDiv.classList.remove('show');
                errorDiv.textContent = '';
            }
            
            if (field) {
                field.classList.remove('error');
            }
        },
        
        clearFormErrors: function() {
            [
                'name',
                'role',
                'department',
                'email',
                'phone',
                'ic_number',
                'status',
                'gender',
                'address',
                'working_shift',
                'join_date',
                'notes'
            ].forEach(fieldId => {
                this.clearFieldError(fieldId);
            });
        },
        
        saveToLocalStorageDirect: function(staffData, isNew) {
            try {
                console.log('Saving to localStorage:', staffData, 'isNew:', isNew);
                let staff = [];
                const stored = localStorage.getItem('staff_data');
                if (stored) {
                    staff = JSON.parse(stored);
                }
                
                if (isNew) {
                    const maxId = staff.length > 0 ? Math.max(...staff.map(s => s.id || 0)) : 0;
                    staffData.id = maxId + 1;
                    staffData.created_at = new Date().toISOString();
                    staff.push(staffData);
                    console.log('Added new staff with ID:', staffData.id);
                } else {
                    const index = staff.findIndex(s => s.id == staffData.id);
                    if (index !== -1) {
                        staff[index] = { ...staff[index], ...staffData };
                        console.log('Updated existing staff at index:', index);
                    } else {
                        staff.push(staffData);
                        console.log('Staff not found, added as new');
                    }
                }
                
                localStorage.setItem('staff_data', JSON.stringify(staff));
                this.staff = staff;
                this.useLocalStorage = true;
                
                const successMessage = isNew ? 'Staff added successfully' : 'Staff updated successfully';
                console.log('Save successful:', successMessage);
                this.showNotification(successMessage, 'success');
                
                // Close modal
                this.closeModal();
                
                // Refresh dashboard stats
                if (typeof window.refreshDashboardStats === 'function') {
                    window.refreshDashboardStats();
                }
                
                // Re-render table immediately
                console.log('Re-rendering table with localStorage data');
                setTimeout(() => {
                    this.renderTable();
                }, 100);
            } catch (e) {
                console.error('Error saving to localStorage:', e);
                this.showError('Failed to save staff. Please try again.');
            }
        },
        
        deleteStaff: function(id) {
            if (!confirm('Are you sure you want to delete this staff member? This action cannot be undone.')) {
                return;
            }
            
            console.log('Deleting staff with ID:', id);
            
            const row = document.querySelector(`[data-action="delete"][data-id="${id}"]`)?.closest('tr');
            if (row) {
                row.style.transition = 'all 0.3s ease';
                row.style.opacity = '0';
                row.style.transform = 'translateX(-100%)';
            }
            
            if (this.useLocalStorage) {
                try {
                    const stored = localStorage.getItem('staff_data');
                    if (stored) {
                        let staff = JSON.parse(stored);
                        staff = staff.filter(s => s.id != id);
                        localStorage.setItem('staff_data', JSON.stringify(staff));
                        this.staff = staff;
                        this.showNotification('Staff deleted successfully', 'success');
                        // Re-render table
                        this.renderTable();
                    }
                } catch (e) {
                    console.error('Error deleting from localStorage:', e);
                    if (row) {
                        row.style.opacity = '1';
                        row.style.transform = 'translateX(0)';
                    }
                    this.showError('Failed to delete staff. Please try again.');
                }
            } else {
                const deleteData = new FormData();
                deleteData.append('action', 'delete_staff');
                deleteData.append('id', id);
                
                this.apiFetch(this.apiPath, {
                    method: 'POST',
                    body: deleteData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        console.log('Staff deleted successfully');
                        this.showNotification('Staff deleted successfully', 'success');
                        // Remove from array and re-render immediately
                        this.staff = this.staff.filter(s => s.id != id);
                        this.renderTable();
                        
                        // Refresh dashboard stats
                        if (typeof window.refreshDashboardStats === 'function') {
                            window.refreshDashboardStats();
                        }
                    } else {
                        if (row) {
                            row.style.opacity = '1';
                            row.style.transform = 'translateX(0)';
                        }
                        this.showError(data.message || 'Failed to delete staff');
                    }
                })
                .catch(error => {
                    console.error('Error deleting staff:', error);
                    if (row) {
                        row.style.opacity = '1';
                        row.style.transform = 'translateX(0)';
                    }
                    this.showError('Failed to delete staff. Please try again.');
                });
            }
        },
        
        viewStaff: function(id) {
            console.log('View staff called with ID:', id);
            let staff = this.staff.find(s => s.id == id);
            
            if (staff) {
                this.openViewModal(staff);
            } else {
                // Fetch from API if not in local array
                this.apiFetch(`${this.apiPath}?action=get_staff&id=${id}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success && data.data) {
                            this.openViewModal(data.data);
                        } else {
                            this.showError(data.message || 'Staff not found');
                        }
                    })
                    .catch(error => {
                        console.error('Error fetching staff:', error);
                        this.showError('Failed to load staff details');
                    });
            }
        },
        
        openViewModal: function(staff) {
            console.log('Opening view modal for staff:', staff);
            const modal = document.getElementById('viewStaffModal');
            const content = document.getElementById('viewStaffContent');
            
            if (!modal || !content) {
                console.error('View modal elements not found');
                this.showError('View modal not found. Please refresh the page.');
                return;
            }
            
            this.currentViewedStaff = staff || null;

            content.innerHTML = `
                <div class="detail-row">
                    <span class="detail-label">Staff ID:</span>
                    <span class="detail-value">${this.escapeHtml(staff.staff_id || '')}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Full Name:</span>
                    <span class="detail-value">${this.escapeHtml(staff.name || 'N/A')}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Position:</span>
                    <span class="detail-value">${this.escapeHtml(staff.position || 'N/A')}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Department:</span>
                    <span class="detail-value">${this.escapeHtml(staff.department || 'N/A')}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Email:</span>
                    <span class="detail-value">${this.escapeHtml(staff.email || 'N/A')}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Phone Number:</span>
                    <span class="detail-value">${this.escapeHtml(staff.phone || 'N/A')}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Gender:</span>
                    <span class="detail-value">${this.escapeHtml(staff.gender || 'N/A')}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Address:</span>
                    <span class="detail-value">${this.escapeHtml(staff.address || 'N/A')}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Working Shift:</span>
                    <span class="detail-value">${this.escapeHtml(staff.working_shift || 'N/A')}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Join Date:</span>
                    <span class="detail-value">${this.escapeHtml(staff.join_date || 'N/A')}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Status:</span>
                    <span class="detail-value">${this.escapeHtml(staff.status || 'N/A')}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Notes:</span>
                    <span class="detail-value">${this.escapeHtml(staff.notes || 'N/A')}</span>
                </div>
                ${staff.created_at ? `
                <div class="detail-row">
                    <span class="detail-label">Created At:</span>
                    <span class="detail-value">${this.formatDate(staff.created_at)}</span>
                </div>
                ` : ''}
            `;
            
            // Lock body scroll
            document.body.style.overflow = 'hidden';
            
            modal.style.display = 'flex';
            modal.classList.add('active');
        },
        
        closeViewModal: function() {
            const modal = document.getElementById('viewStaffModal');
            if (modal) {
                modal.style.display = 'none';
                modal.classList.remove('active');
            }
            
            // Restore body scroll
            document.body.style.overflow = '';
            this.currentViewedStaff = null;
        },

        saveViewAsPdf: function() {
            const staff = this.currentViewedStaff;
            if (!staff) {
                this.showError('No staff details to export.');
                return;
            }

            const html = `
                <!doctype html>
                <html>
                <head>
                    <meta charset="utf-8">
                    <title>Staff Bio Data - ${this.escapeHtml(staff.name || 'Staff')}</title>
                    <style>
                        body { font-family: Arial, sans-serif; padding: 24px; color: #111; }
                        h2 { margin: 0 0 14px 0; }
                        table { width: 100%; border-collapse: collapse; }
                        td { border: 1px solid #ccc; padding: 8px; vertical-align: top; }
                        td:first-child { width: 220px; font-weight: 700; background: #f8f8f8; }
                    </style>
                </head>
                <body>
                    <h2>Staff Bio Data</h2>
                    <table>
                        <tr><td>Staff ID</td><td>${this.escapeHtml(staff.staff_id || '')}</td></tr>
                        <tr><td>Full Name</td><td>${this.escapeHtml(staff.name || 'N/A')}</td></tr>
                        <tr><td>Position</td><td>${this.escapeHtml(staff.position || 'N/A')}</td></tr>
                        <tr><td>Department</td><td>${this.escapeHtml(staff.department || 'N/A')}</td></tr>
                        <tr><td>Email</td><td>${this.escapeHtml(staff.email || 'N/A')}</td></tr>
                        <tr><td>Phone</td><td>${this.escapeHtml(staff.phone || 'N/A')}</td></tr>
                        <tr><td>Gender</td><td>${this.escapeHtml(staff.gender || 'N/A')}</td></tr>
                        <tr><td>Address</td><td>${this.escapeHtml(staff.address || 'N/A')}</td></tr>
                        <tr><td>Working Shift</td><td>${this.escapeHtml(staff.working_shift || 'N/A')}</td></tr>
                        <tr><td>Join Date</td><td>${this.escapeHtml(staff.join_date || 'N/A')}</td></tr>
                        <tr><td>Status</td><td>${this.escapeHtml(staff.status || 'N/A')}</td></tr>
                        <tr><td>Notes</td><td>${this.escapeHtml(staff.notes || 'N/A')}</td></tr>
                    </table>
                </body>
                </html>
            `;

            const win = window.open('', '_blank');
            if (!win) {
                this.showError('Popup blocked. Please allow popups to save PDF.');
                return;
            }
            win.document.open();
            win.document.write(html);
            win.document.close();
            win.focus();
            setTimeout(() => win.print(), 350);
        },
        
        formatDate: function(dateString) {
            if (!dateString) return 'N/A';
            try {
                const date = new Date(dateString);
                return date.toLocaleDateString('en-US', { 
                    year: 'numeric', 
                    month: 'long', 
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit'
                });
            } catch (e) {
                return dateString;
            }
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
        document.addEventListener('DOMContentLoaded', () => StaffManager.init());
    } else {
        StaffManager.init();
    }
    
    // Make available globally
    window.StaffManager = StaffManager;
})();
