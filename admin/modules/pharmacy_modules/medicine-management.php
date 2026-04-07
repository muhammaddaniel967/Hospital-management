<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

// Get view parameter (manage, inventory, lowstock, expiry, report)
$view = $_GET['view'] ?? 'manage';
?>
<style>
    .medicine-management {
        color: var(--text-primary);
        height: 100%;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }
    
    .medicine-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: var(--spacing-lg);
        flex-shrink: 0;
    }
    
    .medicine-header h2 {
        color: var(--text-primary);
        font-size: 1.5rem;
        margin: 0;
        font-weight: 700;
    }
    
    .search-add-bar {
        display: flex;
        gap: var(--spacing-md);
        margin-bottom: var(--spacing-lg);
        flex-shrink: 0;
    }
    
    .search-input {
        flex: 1;
        padding: var(--spacing-md);
        background: var(--bg-tertiary);
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: var(--radius-md);
        color: var(--text-primary);
        font-size: 0.95rem;
    }
    
    .search-input:focus {
        outline: none;
        border-color: var(--accent-primary);
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }
    
    .btn-add {
        padding: var(--spacing-md) var(--spacing-lg);
        background: var(--accent-primary);
        color: white;
        border: none;
        border-radius: var(--radius-md);
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        transition: all var(--transition-normal);
        white-space: nowrap;
    }
    
    .btn-add:hover {
        background: #2563eb;
        transform: translateY(-2px);
    }
    
    .table-container {
        flex: 1;
        overflow-y: auto;
        overflow-x: hidden;
        background: var(--bg-card);
        border-radius: var(--radius-md);
        border: 1px solid rgba(255, 255, 255, 0.05);
    }
    
    .medicine-table {
        width: 100%;
        border-collapse: collapse;
    }
    
    .medicine-table thead {
        position: sticky;
        top: 0;
        background: var(--bg-tertiary);
        z-index: 10;
    }
    
    .medicine-table th {
        padding: var(--spacing-md);
        text-align: left;
        color: var(--text-primary);
        font-weight: 600;
        font-size: 0.875rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.05);
    }
    
    .medicine-table td {
        padding: var(--spacing-md);
        color: var(--text-secondary);
        border-bottom: 1px solid rgba(255, 255, 255, 0.03);
    }
    
    .medicine-table tbody tr:hover {
        background: var(--bg-hover);
    }
    
    .medicine-table tbody tr.low-stock-row {
        background: rgba(245, 158, 11, 0.1);
    }
    
    .medicine-table tbody tr.expired-row {
        background: rgba(239, 68, 68, 0.1);
    }
    
    .status-badge {
        padding: 0.25rem 0.75rem;
        border-radius: var(--radius-sm);
        font-size: 0.75rem;
        font-weight: 600;
        display: inline-block;
    }
    
    .status-badge.in-stock {
        background: rgba(16, 185, 129, 0.2);
        color: #10b981;
    }
    
    .status-badge.low-stock {
        background: rgba(245, 158, 11, 0.2);
        color: #f59e0b;
    }
    
    .status-badge.out-of-stock {
        background: rgba(239, 68, 68, 0.2);
        color: #ef4444;
    }
    
    .btn-action {
        padding: var(--spacing-xs) var(--spacing-md);
        border: none;
        border-radius: var(--radius-sm);
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all var(--transition-normal);
        margin-right: var(--spacing-xs);
    }
    
    .btn-view {
        background: var(--accent-primary);
        color: white;
    }
    
    .btn-view:hover {
        background: #2563eb;
    }
    
    .btn-edit {
        background: #f59e0b;
        color: white;
    }
    
    .btn-edit:hover {
        background: #d97706;
    }
    
    .btn-delete {
        background: var(--status-danger);
        color: white;
    }
    
    .btn-delete:hover {
        background: #dc2626;
    }
    
    /* Modal Styles */
    .modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.7);
        z-index: 20000;
        align-items: center;
        justify-content: center;
        backdrop-filter: blur(4px);
    }
    
    .modal.active {
        display: flex;
    }
    
    .modal-content {
        background: var(--bg-secondary);
        border-radius: var(--radius-lg);
        padding: var(--spacing-xl);
        width: 90%;
        max-width: 600px;
        max-height: 90vh;
        overflow-y: auto;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
        position: relative;
        z-index: 20001;
    }
    
    .modal-body {
        margin-top: var(--spacing-md);
    }
    
    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: var(--spacing-lg);
    }
    
    .modal-header h3 {
        color: var(--text-primary);
        font-size: 1.5rem;
        margin: 0;
        font-weight: 700;
    }
    
    .modal-close {
        background: transparent;
        border: none;
        color: var(--text-secondary);
        font-size: 1.5rem;
        cursor: pointer;
        padding: var(--spacing-sm);
        border-radius: var(--radius-md);
        transition: all var(--transition-normal);
    }
    
    .modal-close:hover {
        background: var(--bg-hover);
        color: var(--text-primary);
    }
    
    .form-group {
        margin-bottom: var(--spacing-md);
    }
    
    .form-group label {
        display: block;
        color: var(--text-primary);
        font-size: 0.875rem;
        font-weight: 500;
        margin-bottom: var(--spacing-xs);
    }
    
    .form-group input,
    .form-group select,
    .form-group textarea {
        width: 100%;
        padding: var(--spacing-md);
        background: var(--bg-tertiary);
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: var(--radius-md);
        color: var(--text-primary);
        font-size: 0.95rem;
        font-family: 'Inter', sans-serif;
        box-sizing: border-box;
    }
    
    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
        outline: none;
        border-color: var(--accent-primary);
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }
    
    .form-actions {
        display: flex;
        gap: var(--spacing-md);
        justify-content: flex-end;
        margin-top: var(--spacing-lg);
    }
    
    .btn-save {
        padding: var(--spacing-md) var(--spacing-lg);
        background: var(--accent-primary);
        color: white;
        border: none;
        border-radius: var(--radius-md);
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        transition: all var(--transition-normal);
    }
    
    .btn-save:hover {
        background: #2563eb;
    }
    
    .btn-cancel {
        padding: var(--spacing-md) var(--spacing-lg);
        background: var(--bg-tertiary);
        color: var(--text-primary);
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: var(--radius-md);
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        transition: all var(--transition-normal);
    }
    
    .btn-cancel:hover {
        background: var(--bg-hover);
    }
    
    .empty-state {
        text-align: center;
        padding: 3rem;
        color: var(--text-muted);
    }
    
    .report-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: var(--spacing-md);
        margin-bottom: var(--spacing-lg);
    }
    
    .stat-card {
        background: var(--bg-card);
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: var(--radius-md);
        padding: var(--spacing-md);
        text-align: center;
    }
    
    .stat-value {
        color: var(--text-primary);
        font-size: 2rem;
        font-weight: 700;
        margin: 0;
    }
    
    .stat-label {
        color: var(--text-muted);
        font-size: 0.875rem;
        margin: var(--spacing-xs) 0 0 0;
    }
</style>

<div class="medicine-management" id="medicineManagement">
    <div class="medicine-header">
        <h2 id="pageTitle">
            <i class="fas fa-capsules"></i> 
            <span id="titleText">Medicine Management</span>
        </h2>
    </div>
    
    <div class="search-add-bar">
        <input 
            type="text" 
            class="search-input" 
            id="searchInput" 
            placeholder="Search by name, code, or category..."
        >
        <button type="button" class="btn-add" id="btnAddMedicine">
            <i class="fas fa-plus"></i> Add Medicine
        </button>
    </div>
    
    <div id="reportStats" class="report-stats" style="display: none;">
        <div class="stat-card">
            <p class="stat-value" id="statTotal">0</p>
            <p class="stat-label">Total Medicines</p>
        </div>
        <div class="stat-card">
            <p class="stat-value" id="statLowStock">0</p>
            <p class="stat-label">Low Stock</p>
        </div>
        <div class="stat-card">
            <p class="stat-value" id="statExpiring">0</p>
            <p class="stat-label">Expiring Soon</p>
        </div>
        <div class="stat-card">
            <p class="stat-value" id="statExpired">0</p>
            <p class="stat-label">Expired</p>
        </div>
    </div>
    
    <div class="table-container">
        <table class="medicine-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Code</th>
                    <th>Category</th>
                    <th>Stock</th>
                    <th>Expiry Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="medicineTableBody">
                <tr>
                    <td colspan="6" class="empty-state">
                        <i class="fas fa-spinner fa-spin" style="font-size: 2rem; margin-bottom: 1rem;"></i>
                        <p>Loading medicines...</p>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Modal -->
<div class="modal" id="medicineModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="modalTitle">Add Medicine</h3>
            <button type="button" class="modal-close" id="modalClose">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body">
        <form id="medicineForm">
            <input type="hidden" id="medicineId" name="id" value="0">
            
            <div class="form-group">
                <label for="medicine_name">Medicine Name <span style="color: var(--status-danger);">*</span></label>
                <input type="text" id="medicine_name" name="medicine_name" required>
            </div>
            
            <div class="form-group">
                <label for="medicine_code">Medicine Code</label>
                <input type="text" id="medicine_code" name="medicine_code">
            </div>
            
            <div class="form-group">
                <label for="category">Category</label>
                <input type="text" id="category" name="category" list="categoryList">
                <datalist id="categoryList"></datalist>
            </div>
            
            <div class="form-group">
                <label for="quantity_stock">Stock Quantity <span style="color: var(--status-danger);">*</span></label>
                <input type="number" id="quantity_stock" name="quantity_stock" min="0" required>
            </div>
            
            <div class="form-group">
                <label for="unit_price">Unit Price</label>
                <input type="number" id="unit_price" name="unit_price" min="0" step="0.01">
            </div>
            
            <div class="form-group">
                <label for="expiry_date">Expiry Date</label>
                <input type="date" id="expiry_date" name="expiry_date">
            </div>
            
            <div class="form-group">
                <label for="description">Description/Notes</label>
                <textarea id="description" name="description" rows="3"></textarea>
            </div>
            
            <div class="form-actions">
                <button type="button" class="btn-cancel" id="btnCancel">Cancel</button>
                <button type="submit" class="btn-save">Save</button>
            </div>
        </form>
        </div>
    </div>
</div>

<!-- View Modal -->
<div class="modal" id="viewModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Medicine Details</h3>
            <button type="button" class="modal-close" id="viewModalClose">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body">
            <div id="viewContent">
                <p style="color: var(--text-muted);">Loading medicine details...</p>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    'use strict';
    
    const MedicineManager = {
        view: '<?php echo $view; ?>',
        medicines: [],
        searchTimeout: null,
        
        init: function() {
            this.setupEventListeners();
            this.loadMedicines();
            this.updateTitle();
            if (this.view === 'report') {
                this.loadStats();
            }
        },
        
        setupEventListeners: function() {
            const container = document.getElementById('medicineManagement');
            if (!container) return;
            
            // Search input
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.addEventListener('input', (e) => {
                    clearTimeout(this.searchTimeout);
                    this.searchTimeout = setTimeout(() => {
                        this.filterMedicines(e.target.value);
                    }, 300);
                });
            }
            
            // Add button
            const btnAdd = document.getElementById('btnAddMedicine');
            if (btnAdd) {
                btnAdd.addEventListener('click', () => this.openAddModal());
            }
            
            // Modal close buttons
            const modalClose = document.getElementById('modalClose');
            const viewModalClose = document.getElementById('viewModalClose');
            if (modalClose) modalClose.addEventListener('click', () => this.closeModal());
            if (viewModalClose) viewModalClose.addEventListener('click', () => this.closeViewModal());
            
            // Cancel button
            const btnCancel = document.getElementById('btnCancel');
            if (btnCancel) btnCancel.addEventListener('click', () => this.closeModal());
            
            // Form submit
            const form = document.getElementById('medicineForm');
            if (form) {
                form.addEventListener('submit', (e) => {
                    e.preventDefault();
                    this.saveMedicine();
                });
            }
            
            // Click outside modal to close
            const modal = document.getElementById('medicineModal');
            const viewModal = document.getElementById('viewModal');
            if (modal) {
                modal.addEventListener('click', (e) => {
                    if (e.target === modal) this.closeModal();
                });
            }
            if (viewModal) {
                viewModal.addEventListener('click', (e) => {
                    if (e.target === viewModal) this.closeViewModal();
                });
            }
            
            // Event delegation for table actions
            container.addEventListener('click', (e) => {
                const target = e.target.closest('[data-action]');
                if (!target) return;
                
                const action = target.getAttribute('data-action');
                const id = parseInt(target.getAttribute('data-id'));
                
                if (action === 'view') {
                    this.viewMedicine(id);
                } else if (action === 'edit') {
                    this.editMedicine(id);
                } else if (action === 'delete') {
                    this.deleteMedicine(id);
                }
            });
        },
        
        updateTitle: function() {
            const titles = {
                'manage': 'Medicine Management',
                'inventory': 'Medicine Inventory',
                'lowstock': 'Low Stock Alert',
                'expiry': 'Expiry Monitoring',
                'report': 'Pharmacy Report'
            };
            const titleText = document.getElementById('titleText');
            if (titleText) {
                titleText.textContent = titles[this.view] || 'Medicine Management';
            }
        },
        
        loadMedicines: function() {
            const currentPath = window.location.pathname;
            let apiPath = 'modules/pharmacy_modules/medicine-api.php';
            if (!currentPath.includes('/admin/')) {
                apiPath = 'admin/modules/pharmacy_modules/medicine-api.php';
            }
            
            const params = new URLSearchParams({
                action: 'list',
                view: this.view
            });
            
            fetch(`${apiPath}?${params}`)
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        this.medicines = data.data;
                        this.renderTable();
                    } else {
                        this.showError(data.message || 'Failed to load medicines');
                    }
                })
                .catch(err => {
                    this.showError('Error loading medicines: ' + err.message);
                });
        },
        
        loadStats: function() {
            const currentPath = window.location.pathname;
            let apiPath = 'modules/pharmacy_modules/medicine-api.php';
            if (!currentPath.includes('/admin/')) {
                apiPath = 'admin/modules/pharmacy_modules/medicine-api.php';
            }
            
            fetch(`${apiPath}?action=stats`)
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('statTotal').textContent = data.data.total;
                        document.getElementById('statLowStock').textContent = data.data.lowStock;
                        document.getElementById('statExpiring').textContent = data.data.expiring;
                        document.getElementById('statExpired').textContent = data.data.expired;
                        document.getElementById('reportStats').style.display = 'grid';
                    }
                })
                .catch(err => console.error('Error loading stats:', err));
        },
        
        filterMedicines: function(search) {
            if (!search.trim()) {
                this.renderTable();
                return;
            }
            
            const filtered = this.medicines.filter(med => {
                const searchLower = search.toLowerCase();
                return med.medicine_name.toLowerCase().includes(searchLower) ||
                       med.medicine_code.toLowerCase().includes(searchLower) ||
                       med.category.toLowerCase().includes(searchLower);
            });
            
            this.renderTable(filtered);
        },
        
        renderTable: function(medicines = null) {
            const tbody = document.getElementById('medicineTableBody');
            if (!tbody) return;
            
            const data = medicines || this.medicines;
            
            if (data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="empty-state">No medicines found</td></tr>';
                return;
            }
            
            // Add fade out animation before clearing
            tbody.style.opacity = '0';
            tbody.style.transition = 'opacity 0.2s';
            
            setTimeout(() => {
                tbody.innerHTML = data.map(med => {
                const expiryDate = med.expiry_date ? new Date(med.expiry_date).toLocaleDateString() : 'N/A';
                const isExpired = med.expiry_date && new Date(med.expiry_date) < new Date();
                const isLowStock = med.quantity_stock <= 10 && med.quantity_stock > 0;
                const rowClass = isExpired ? 'expired-row' : (isLowStock ? 'low-stock-row' : '');
                const statusClass = med.quantity_stock === 0 ? 'out-of-stock' : (isLowStock ? 'low-stock' : 'in-stock');
                const statusText = med.quantity_stock === 0 ? 'Out of Stock' : (isLowStock ? 'Low Stock' : 'In Stock');
                
                return `
                    <tr class="${rowClass}">
                        <td><strong>${this.escapeHtml(med.medicine_name)}</strong></td>
                        <td>${this.escapeHtml(med.medicine_code || '-')}</td>
                        <td>${this.escapeHtml(med.category || '-')}</td>
                        <td>
                            <span class="status-badge ${statusClass}">${med.quantity_stock} units</span>
                        </td>
                        <td>${expiryDate}</td>
                        <td>
                            <button type="button" class="btn-action btn-view" data-action="view" data-id="${med.id}">
                                <i class="fas fa-eye"></i> View
                            </button>
                            <button type="button" class="btn-action btn-edit" data-action="edit" data-id="${med.id}">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                            <button type="button" class="btn-action btn-delete" data-action="delete" data-id="${med.id}">
                                <i class="fas fa-trash"></i> Delete
                            </button>
                        </td>
                    </tr>
                `;
                }).join('');
                
                // Fade in new content
                tbody.style.opacity = '1';
            }, 200);
        },
        
        openAddModal: function() {
            const modal = document.getElementById('medicineModal');
            const form = document.getElementById('medicineForm');
            const title = document.getElementById('modalTitle');
            const idInput = document.getElementById('medicineId');
            
            if (!modal || !form || !title || !idInput) {
                console.error('Modal elements not found');
                this.showError('Failed to open add modal');
                return;
            }
            
            idInput.value = '0';
            form.reset();
            title.textContent = 'Add Medicine';
            modal.classList.add('active');
        },
        
        editMedicine: function(id) {
            const med = this.medicines.find(m => m.id === id);
            if (!med) {
                this.showError('Medicine not found');
                return;
            }
            
            const modal = document.getElementById('medicineModal');
            const idInput = document.getElementById('medicineId');
            const nameInput = document.getElementById('medicine_name');
            const codeInput = document.getElementById('medicine_code');
            const categoryInput = document.getElementById('category');
            const stockInput = document.getElementById('quantity_stock');
            const priceInput = document.getElementById('unit_price');
            const expiryInput = document.getElementById('expiry_date');
            const descInput = document.getElementById('description');
            const title = document.getElementById('modalTitle');
            
            if (!modal || !idInput || !nameInput) {
                console.error('Modal form elements not found');
                this.showError('Failed to open edit modal');
                return;
            }
            
            idInput.value = med.id;
            nameInput.value = med.medicine_name || '';
            if (codeInput) codeInput.value = med.medicine_code || '';
            if (categoryInput) categoryInput.value = med.category || '';
            if (stockInput) stockInput.value = med.quantity_stock || 0;
            if (priceInput) priceInput.value = med.unit_price || '';
            if (expiryInput) expiryInput.value = med.expiry_date || '';
            if (descInput) descInput.value = med.description || '';
            if (title) title.textContent = 'Edit Medicine';
            modal.classList.add('active');
        },
        
        viewMedicine: function(id) {
            const med = this.medicines.find(m => m.id === id);
            if (!med) return;
            
            const expiryDate = med.expiry_date ? new Date(med.expiry_date).toLocaleDateString() : 'N/A';
            const isExpired = med.expiry_date && new Date(med.expiry_date) < new Date();
            const statusClass = med.quantity_stock === 0 ? 'out-of-stock' : (med.quantity_stock <= 10 ? 'low-stock' : 'in-stock');
            
            document.getElementById('viewContent').innerHTML = `
                <div style="color: var(--text-primary);">
                    <div style="margin-bottom: var(--spacing-md);">
                        <strong>Name:</strong> ${this.escapeHtml(med.medicine_name)}
                    </div>
                    <div style="margin-bottom: var(--spacing-md);">
                        <strong>Code:</strong> ${this.escapeHtml(med.medicine_code || '-')}
                    </div>
                    <div style="margin-bottom: var(--spacing-md);">
                        <strong>Category:</strong> ${this.escapeHtml(med.category || '-')}
                    </div>
                    <div style="margin-bottom: var(--spacing-md);">
                        <strong>Stock:</strong> 
                        <span class="status-badge ${statusClass}">${med.quantity_stock} units</span>
                    </div>
                    <div style="margin-bottom: var(--spacing-md);">
                        <strong>Unit Price:</strong> $${parseFloat(med.unit_price || 0).toFixed(2)}
                    </div>
                    <div style="margin-bottom: var(--spacing-md);">
                        <strong>Expiry Date:</strong> ${expiryDate} ${isExpired ? '<span style="color: var(--status-danger);">(Expired)</span>' : ''}
                    </div>
                    <div style="margin-bottom: var(--spacing-md);">
                        <strong>Description:</strong> ${this.escapeHtml(med.description || 'N/A')}
                    </div>
                    <div style="margin-bottom: var(--spacing-md);">
                        <strong>Status:</strong> <span class="status-badge ${statusClass}">${med.status}</span>
                    </div>
                </div>
            `;
            document.getElementById('viewModal').classList.add('active');
        },
        
        saveMedicine: function() {
            const form = document.getElementById('medicineForm');
            const submitBtn = form.querySelector('button[type="submit"]');
            const originalText = submitBtn ? submitBtn.innerHTML : '';
            
            // Add loading state
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            }
            
            const formData = new FormData(form);
            const id = parseInt(formData.get('id'));
            const action = id === 0 ? 'add' : 'update';
            
            formData.append('action', action);
            
            const currentPath = window.location.pathname;
            let apiPath = 'modules/pharmacy_modules/medicine-api.php';
            if (!currentPath.includes('/admin/')) {
                apiPath = 'admin/modules/pharmacy_modules/medicine-api.php';
            }
            
            fetch(apiPath, {
                method: 'POST',
                body: formData
            })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        // Add success flash effect
                        if (submitBtn) {
                            submitBtn.classList.add('success-flash');
                            setTimeout(() => submitBtn.classList.remove('success-flash'), 500);
                        }
                        
                        this.showNotification(data.message, 'success');
                        this.closeModal();
                        
                        // Reload with animation
                        setTimeout(() => {
                            this.loadMedicines();
                            if (this.view === 'report') {
                                this.loadStats();
                            }
                        }, 300);
                    } else {
                        // Add error flash effect
                        if (submitBtn) {
                            submitBtn.classList.add('error-flash');
                            setTimeout(() => submitBtn.classList.remove('error-flash'), 500);
                        }
                        this.showError(data.message || 'Failed to save medicine');
                    }
                })
                .catch(err => {
                    if (submitBtn) {
                        submitBtn.classList.add('error-flash');
                        setTimeout(() => submitBtn.classList.remove('error-flash'), 500);
                    }
                    this.showError('Error saving medicine: ' + err.message);
                })
                .finally(() => {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = originalText;
                    }
                });
        },
        
        deleteMedicine: function(id) {
            if (!confirm('Are you sure you want to delete this medicine?')) return;
            
            // Find the row to animate
            const row = document.querySelector(`[data-id="${id}"]`)?.closest('tr');
            if (row) {
                row.style.transition = 'all 0.3s ease';
                row.style.opacity = '0';
                row.style.transform = 'translateX(-100%)';
            }
            
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', id);
            
            const currentPath = window.location.pathname;
            let apiPath = 'modules/pharmacy_modules/medicine-api.php';
            if (!currentPath.includes('/admin/')) {
                apiPath = 'admin/modules/pharmacy_modules/medicine-api.php';
            }
            
            fetch(apiPath, {
                method: 'POST',
                body: formData
            })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        this.showNotification(data.message, 'success');
                        
                        // Remove row after animation
                        setTimeout(() => {
                            if (row) row.remove();
                            this.loadMedicines();
                            if (this.view === 'report') {
                                this.loadStats();
                            }
                        }, 300);
                    } else {
                        // Restore row on error
                        if (row) {
                            row.style.opacity = '1';
                            row.style.transform = 'translateX(0)';
                        }
                        this.showError(data.message || 'Failed to delete medicine');
                    }
                })
                .catch(err => {
                    // Restore row on error
                    if (row) {
                        row.style.opacity = '1';
                        row.style.transform = 'translateX(0)';
                    }
                    this.showError('Error deleting medicine: ' + err.message);
                });
        },
        
        closeModal: function() {
            document.getElementById('medicineModal').classList.remove('active');
        },
        
        closeViewModal: function() {
            document.getElementById('viewModal').classList.remove('active');
        },
        
        showNotification: function(message, type) {
            if (window.MedHospitalApp && window.MedHospitalApp.showToast) {
                window.MedHospitalApp.showToast(message, type);
            } else if (window.PharmacyManager && window.PharmacyManager.showNotification) {
                window.PharmacyManager.showNotification(message, type);
            } else {
                alert(message);
            }
        },
        
        showError: function(message) {
            this.showNotification(message, 'error');
        },
        
        escapeHtml: function(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    };
    
    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => MedicineManager.init());
    } else {
        MedicineManager.init();
    }
    
    window.MedicineManager = MedicineManager;
})();
</script>
