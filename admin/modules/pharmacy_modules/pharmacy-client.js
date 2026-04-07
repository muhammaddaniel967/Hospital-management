/**
 * Pharmacy Client (Admin Slide Panel)
 * Renders modules and talks to `modules/pharmacy_api.php`.
 */

(function() {
    'use strict';

    const PharmacyClient = {
        apiBase: null,

        init: function() {
            if (this.apiBase) return;
            // Loaded inside /admin/dashboard.php, so this relative path is correct.
            this.apiBase = 'modules/pharmacy_api.php';
        },

        api: async function(action, { method = 'GET', data = null, params = null } = {}) {
            this.init();
            const url = new URL(this.apiBase, window.location.href);
            url.searchParams.set('action', action);
            if (params) {
                Object.entries(params).forEach(([k, v]) => {
                    if (v !== undefined && v !== null) url.searchParams.set(k, String(v));
                });
            }

            const options = { method, cache: 'no-store' };
            if (method !== 'GET') {
                const fd = new FormData();
                fd.append('action', action);
                if (data) Object.entries(data).forEach(([k, v]) => fd.append(k, v === null ? '' : String(v)));
                options.body = fd;
            }

            const res = await fetch(url.toString(), options);
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const payload = await res.json();
            if (!payload.success) throw new Error(payload.message || 'Request failed');
            return payload;
        },

        toast: function(message, type = 'success') {
            if (window.MedHospitalApp && window.MedHospitalApp.showToast) {
                window.MedHospitalApp.showToast(message, type);
            } else if (window.PharmacyManager && window.PharmacyManager.showNotification) {
                window.PharmacyManager.showNotification(message, type);
            } else {
                alert(message);
            }
        },

        refreshDashboard: function() {
            if (typeof window.refreshDashboardStats === 'function') {
                window.refreshDashboardStats();
            }
        },

        escape: function(text) {
            const div = document.createElement('div');
            div.textContent = text ?? '';
            return div.innerHTML;
        },

        // ---------- Manage ----------
        mountManage: async function(root) {
            root.innerHTML = `
                <div class="module-content-section">
                    <div style="display:flex; gap:12px; align-items:center; justify-content:space-between; flex-wrap:wrap;">
                        <input id="medSearch" class="search-input" placeholder="Search medicines..." style="flex:1; min-width:220px;">
                        <button type="button" class="btn btn-primary" id="btnAddMed"><i class="fas fa-plus"></i> Add Medicine</button>
                    </div>
                </div>
                <div class="module-content-section">
                    <div id="medTableWrap"></div>
                </div>

                <div class="modal" id="medModal">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h3 id="medModalTitle">Add Medicine</h3>
                            <button type="button" class="modal-close" id="medModalClose"><i class="fas fa-times"></i></button>
                        </div>
                        <div class="modal-body">
                            <form id="medForm">
                                <input type="hidden" id="medId" value="0">
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>Medicine Name *</label>
                                        <input id="medicine_name" required>
                                        <div class="error-message" id="err_medicine_name"></div>
                                    </div>
                                    <div class="form-group">
                                        <label>Status</label>
                                        <select id="status">
                                            <option value="Active">Active</option>
                                            <option value="Inactive">Inactive</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>Category</label>
                                        <input id="category">
                                    </div>
                                    <div class="form-group">
                                        <label>Supplier</label>
                                        <input id="supplier">
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>Dosage Form</label>
                                        <input id="dosage_form" placeholder="e.g., Tablet, Syrup">
                                    </div>
                                    <div class="form-group">
                                        <label>Strength</label>
                                        <input id="strength" placeholder="e.g., 500mg">
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>Stock Qty *</label>
                                        <input id="stock_qty" type="number" min="0" required>
                                        <div class="error-message" id="err_stock_qty"></div>
                                    </div>
                                    <div class="form-group">
                                        <label>Reorder Level *</label>
                                        <input id="reorder_level" type="number" min="0" required value="10">
                                        <div class="error-message" id="err_reorder_level"></div>
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>Expiry Date</label>
                                        <input id="expiry_date" type="date">
                                        <div class="error-message" id="err_expiry_date"></div>
                                    </div>
                                    <div class="form-group">
                                        <label>Batch No</label>
                                        <input id="batch_no">
                                    </div>
                                </div>
                                <div class="form-actions">
                                    <button type="button" class="btn-cancel" id="medCancel">Cancel</button>
                                    <button type="submit" class="btn-save">Save</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="modal" id="medViewModal">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h3>Medicine Details</h3>
                            <button type="button" class="modal-close" id="medViewClose"><i class="fas fa-times"></i></button>
                        </div>
                        <div class="modal-body" id="medViewBody"></div>
                    </div>
                </div>
            `;

            const modal = root.querySelector('#medModal');
            const viewModal = root.querySelector('#medViewModal');
            let originalValues = null; // Store original values for cancel functionality
            
            const closeModal = () => { 
                modal.classList.remove('active'); 
                modal.style.display = 'none';
                originalValues = null; // Clear stored values
            };
            const openModal = () => { 
                modal.style.display = 'flex'; 
                modal.classList.add('active');
            };
            const closeView = () => { viewModal.classList.remove('active'); viewModal.style.display = 'none'; };
            const openView = () => { viewModal.style.display = 'flex'; viewModal.classList.add('active'); };
            
            // Function to revert form to original values
            const revertForm = () => {
                if (!originalValues) return;
                root.querySelector('#medId').value = originalValues.id || '0';
                root.querySelector('#medicine_name').value = originalValues.medicine_name || '';
                root.querySelector('#category').value = originalValues.category || '';
                root.querySelector('#dosage_form').value = originalValues.dosage_form || '';
                root.querySelector('#strength').value = originalValues.strength || '';
                root.querySelector('#stock_qty').value = originalValues.stock_qty ?? 0;
                root.querySelector('#reorder_level').value = originalValues.reorder_level ?? 10;
                root.querySelector('#expiry_date').value = originalValues.expiry_date || '';
                root.querySelector('#batch_no').value = originalValues.batch_no || '';
                root.querySelector('#supplier').value = originalValues.supplier || '';
                root.querySelector('#status').value = originalValues.status || 'Active';
                clearErr();
            };

            const clearErr = () => {
                root.querySelectorAll('.error-message').forEach(e => { e.textContent=''; e.classList.remove('show'); });
                root.querySelectorAll('input.error,select.error').forEach(e => e.classList.remove('error'));
            };
            const setErr = (id, msg) => {
                const el = root.querySelector('#' + id);
                const err = root.querySelector('#err_' + id);
                if (el) el.classList.add('error');
                if (err) { err.textContent = msg; err.classList.add('show'); }
            };

            const renderTable = (items) => {
                const wrap = root.querySelector('#medTableWrap');
                if (!items.length) {
                    wrap.innerHTML = `<div class="empty-state">No medicines found</div>`;
                    return;
                }
                wrap.innerHTML = `
                    <table class="module-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Category</th>
                                <th>Stock</th>
                                <th>Reorder</th>
                                <th>Expiry</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${items.map(m => {
                                const exp = m.expiry_date ? new Date(m.expiry_date) : null;
                                const expTxt = exp ? exp.toLocaleDateString() : '-';
                                const stock = Number(m.stock_qty ?? 0);
                                const rl = Number(m.reorder_level ?? 0);
                                const low = stock <= rl;
                                return `
                                    <tr>
                                        <td><strong>${this.escape(m.medicine_name)}</strong></td>
                                        <td>${this.escape(m.category || '-')}</td>
                                        <td>${low ? `<span style="color:#f59e0b;font-weight:700;">${stock}</span>` : stock}</td>
                                        <td>${rl}</td>
                                        <td>${this.escape(expTxt)}</td>
                                        <td>${this.escape(m.status || 'Active')}</td>
                                        <td>
                                            <button type="button" class="btn-action btn-view" data-act="view" data-id="${m.id}"><i class="fas fa-eye"></i> View</button>
                                            <button type="button" class="btn-action btn-edit" data-act="edit" data-id="${m.id}"><i class="fas fa-edit"></i> Edit</button>
                                            <button type="button" class="btn-action btn-delete" data-act="delete" data-id="${m.id}"><i class="fas fa-trash"></i> Delete</button>
                                        </td>
                                    </tr>
                                `;
                            }).join('')}
                        </tbody>
                    </table>
                `;
            };

            let current = [];
            const load = async () => {
                const search = root.querySelector('#medSearch').value || '';
                const payload = await this.api('list_medicines', { method: 'GET', params: { search } });
                current = payload.data || [];
                renderTable(current);
            };

            root.querySelector('#medSearch').addEventListener('input', () => {
                clearTimeout(root.__medT);
                root.__medT = setTimeout(load, 250);
            });

            root.querySelector('#btnAddMed').addEventListener('click', () => {
                clearErr();
                originalValues = null; // Clear original values for add mode
                root.querySelector('#medModalTitle').textContent = 'Add Medicine';
                root.querySelector('#medId').value = '0';
                root.querySelector('#medForm').reset();
                root.querySelector('#reorder_level').value = '10';
                // Update Save button text
                const saveBtn = root.querySelector('#medForm button[type="submit"]');
                if (saveBtn) saveBtn.textContent = 'Save';
                openModal();
            });

            root.querySelector('#medModalClose').addEventListener('click', () => {
                revertForm();
                closeModal();
            });
            root.querySelector('#medCancel').addEventListener('click', () => {
                revertForm();
                closeModal();
            });
            root.querySelector('#medViewClose').addEventListener('click', closeView);

            document.addEventListener('keydown', (e) => {
                if (e.key !== 'Escape') return;
                closeModal();
                closeView();
            });

            root.addEventListener('click', async (e) => {
                const btn = e.target.closest('button[data-act]');
                if (!btn) return;
                const act = btn.getAttribute('data-act');
                const id = btn.getAttribute('data-id');

                if (act === 'view') {
                    const p = await this.api('get_medicine', { method: 'GET', params: { id } });
                    const m = p.data;
                    root.querySelector('#medViewBody').innerHTML = `
                        <div class="view-detail"><strong>Name:</strong> <span>${this.escape(m.medicine_name)}</span></div>
                        <div class="view-detail"><strong>Category:</strong> <span>${this.escape(m.category || '-')}</span></div>
                        <div class="view-detail"><strong>Dosage:</strong> <span>${this.escape(m.dosage_form || '-')}</span></div>
                        <div class="view-detail"><strong>Strength:</strong> <span>${this.escape(m.strength || '-')}</span></div>
                        <div class="view-detail"><strong>Stock:</strong> <span>${this.escape(String(m.stock_qty))}</span></div>
                        <div class="view-detail"><strong>Reorder:</strong> <span>${this.escape(String(m.reorder_level))}</span></div>
                        <div class="view-detail"><strong>Expiry:</strong> <span>${this.escape(m.expiry_date || '-')}</span></div>
                        <div class="view-detail"><strong>Batch:</strong> <span>${this.escape(m.batch_no || '-')}</span></div>
                        <div class="view-detail"><strong>Supplier:</strong> <span>${this.escape(m.supplier || '-')}</span></div>
                        <div class="view-detail"><strong>Status:</strong> <span>${this.escape(m.status || 'Active')}</span></div>
                    `;
                    openView();
                }

                if (act === 'edit') {
                    clearErr();
                    const p = await this.api('get_medicine', { method: 'GET', params: { id } });
                    const m = p.data;
                    
                    // Store original values for cancel functionality
                    originalValues = {
                        id: String(m.id),
                        medicine_name: m.medicine_name || '',
                        category: m.category || '',
                        dosage_form: m.dosage_form || '',
                        strength: m.strength || '',
                        stock_qty: m.stock_qty ?? 0,
                        reorder_level: m.reorder_level ?? 10,
                        expiry_date: m.expiry_date || '',
                        batch_no: m.batch_no || '',
                        supplier: m.supplier || '',
                        status: m.status || 'Active'
                    };
                    
                    root.querySelector('#medModalTitle').textContent = 'Edit Medicine';
                    root.querySelector('#medId').value = originalValues.id;
                    root.querySelector('#medicine_name').value = originalValues.medicine_name;
                    root.querySelector('#category').value = originalValues.category;
                    root.querySelector('#dosage_form').value = originalValues.dosage_form;
                    root.querySelector('#strength').value = originalValues.strength;
                    root.querySelector('#stock_qty').value = originalValues.stock_qty;
                    root.querySelector('#reorder_level').value = originalValues.reorder_level;
                    root.querySelector('#expiry_date').value = originalValues.expiry_date;
                    root.querySelector('#batch_no').value = originalValues.batch_no;
                    root.querySelector('#supplier').value = originalValues.supplier;
                    root.querySelector('#status').value = originalValues.status;
                    
                    // Update Save button text to "Save Changes"
                    const saveBtn = root.querySelector('#medForm button[type="submit"]');
                    if (saveBtn) saveBtn.textContent = 'Save Changes';
                    
                    openModal();
                }

                if (act === 'delete') {
                    if (!confirm('Delete this medicine?')) return;
                    await this.api('delete_medicine', { method: 'POST', data: { id } });
                    this.toast('Medicine deleted successfully', 'success');
                    await load();
                    this.refreshDashboard();
                }
            });

            root.querySelector('#medForm').addEventListener('submit', async (e) => {
                e.preventDefault();
                clearErr();

                const id = Number(root.querySelector('#medId').value || 0);
                const medicine_name = root.querySelector('#medicine_name').value.trim();
                const stock_qty = Number(root.querySelector('#stock_qty').value || 0);
                const reorder_level = Number(root.querySelector('#reorder_level').value || 0);
                const expiry_date = root.querySelector('#expiry_date').value || '';

                let ok = true;
                if (!medicine_name) { setErr('medicine_name', 'Medicine name is required'); ok = false; }
                if (stock_qty < 0) { setErr('stock_qty', 'Stock cannot be negative'); ok = false; }
                if (reorder_level < 0) { setErr('reorder_level', 'Reorder level cannot be negative'); ok = false; }
                if (expiry_date && isNaN(new Date(expiry_date).getTime())) { setErr('expiry_date', 'Invalid expiry date'); ok = false; }
                if (!ok) return;

                const payload = {
                    id,
                    medicine_name,
                    category: root.querySelector('#category').value.trim(),
                    dosage_form: root.querySelector('#dosage_form').value.trim(),
                    strength: root.querySelector('#strength').value.trim(),
                    stock_qty,
                    reorder_level,
                    expiry_date: expiry_date || null,
                    batch_no: root.querySelector('#batch_no').value.trim(),
                    supplier: root.querySelector('#supplier').value.trim(),
                    status: root.querySelector('#status').value
                };

                // Show loading state on save button
                const saveBtn = root.querySelector('#medForm button[type="submit"]');
                const originalBtnText = saveBtn ? saveBtn.textContent : 'Save';
                if (saveBtn) {
                    saveBtn.disabled = true;
                    saveBtn.textContent = 'Saving...';
                }

                try {
                    if (id === 0) {
                        await this.api('create_medicine', { method: 'POST', data: payload });
                        this.toast('Medicine added successfully', 'success');
                    } else {
                        await this.api('update_medicine', { method: 'POST', data: payload });
                        this.toast('Medicine updated successfully', 'success');
                    }
                    originalValues = null; // Clear stored values after successful save
                    closeModal();
                    await load();
                    this.refreshDashboard(); // Refresh dashboard stats
                } catch (error) {
                    this.toast(error.message || 'Failed to save medicine', 'error');
                } finally {
                    // Restore button state
                    if (saveBtn) {
                        saveBtn.disabled = false;
                        saveBtn.textContent = originalBtnText;
                    }
                }
            });

            await load();
        },

        // ---------- Inventory ----------
        mountInventory: async function(root) {
            root.innerHTML = `
                <div class="module-content-section">
                    <div style="display:flex; gap:12px; align-items:center; justify-content:space-between; flex-wrap:wrap;">
                        <input id="invSearch" class="search-input" placeholder="Search medicines..." style="flex:1; min-width:220px;">
                    </div>
                </div>
                <div class="module-content-section" id="invTableWrap"></div>
            `;

            const render = (items) => {
                const wrap = root.querySelector('#invTableWrap');
                if (!items.length) {
                    wrap.innerHTML = `<div class="empty-state">No medicines found</div>`;
                    return;
                }
                wrap.innerHTML = `
                    <table class="module-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Stock</th>
                                <th>Reorder</th>
                                <th>Adjust</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${items.map(m => {
                                const stock = Number(m.stock_qty ?? 0);
                                const rl = Number(m.reorder_level ?? 0);
                                const low = stock <= rl;
                                return `
                                    <tr>
                                        <td><strong>${this.escape(m.medicine_name)}</strong><div style="color:var(--text-muted);font-size:.8rem;">${this.escape(m.category||'')}</div></td>
                                        <td>${low ? `<span style="color:#f59e0b;font-weight:700;">${stock}</span>` : stock}</td>
                                        <td>${rl}</td>
                                        <td>
                                            <input type="number" min="1" value="1" style="width:80px" class="search-input" data-qty="${m.id}">
                                            <button type="button" class="btn-action btn-edit" data-stock="add" data-id="${m.id}">+ Add</button>
                                            <button type="button" class="btn-action btn-delete" data-stock="sub" data-id="${m.id}">- Sub</button>
                                        </td>
                                    </tr>
                                `;
                            }).join('')}
                        </tbody>
                    </table>
                `;
            };

            let current = [];
            const load = async () => {
                const search = root.querySelector('#invSearch').value || '';
                const payload = await this.api('list_medicines', { method: 'GET', params: { search } });
                current = payload.data || [];
                render(current);
            };

            root.querySelector('#invSearch').addEventListener('input', () => {
                clearTimeout(root.__invT);
                root.__invT = setTimeout(load, 250);
            });

            root.addEventListener('click', async (e) => {
                const btn = e.target.closest('button[data-stock]');
                if (!btn) return;
                const id = btn.getAttribute('data-id');
                const mode = btn.getAttribute('data-stock');
                const qtyInput = root.querySelector(`input[data-qty="${id}"]`);
                const qty = Math.max(1, Number(qtyInput?.value || 1));
                const delta = mode === 'add' ? qty : -qty;
                try {
                    await this.api('adjust_stock', { method: 'POST', data: { id, delta } });
                    this.toast('Stock updated successfully', 'success');
                    await load();
                    this.refreshDashboard();
                } catch (err) {
                    this.toast(err.message, 'error');
                }
            });

            await load();
        },

        // ---------- Low Stock ----------
        mountLowStock: async function(root) {
            root.innerHTML = `<div id="lsWrap"></div>`;
            const wrap = root.querySelector('#lsWrap');
            const payload = await this.api('low_stock', { method: 'GET' });
            const items = payload.data || [];
            wrap.innerHTML = `
                <div class="module-content-section">
                    <div class="module-stats">
                        <div class="module-stat-card">
                            <p class="module-stat-value">${items.length}</p>
                            <p class="module-stat-label">Low Stock Medicines</p>
                        </div>
                    </div>
                </div>
                <div class="module-content-section">
                    ${items.length ? `
                        <table class="module-table">
                            <thead><tr><th>Medicine</th><th>Stock</th><th>Reorder</th></tr></thead>
                            <tbody>
                                ${items.map(m => `
                                    <tr>
                                        <td><strong>${this.escape(m.medicine_name)}</strong><div style="color:var(--text-muted);font-size:.8rem;">${this.escape(m.category||'')}</div></td>
                                        <td><span style="color:#f59e0b;font-weight:800;">${Number(m.stock_qty)}</span></td>
                                        <td>${Number(m.reorder_level)}</td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    ` : `<div class="empty-state">No low stock medicines 🎉</div>`}
                </div>
            `;
        },

        // ---------- Expiry ----------
        mountExpiry: async function(root) {
            root.innerHTML = `
                <div class="module-content-section">
                    <div style="display:flex; gap:12px; align-items:center;">
                        <label style="color:var(--text-muted); font-weight:600;">Window:</label>
                        <select id="expDays" class="filter-select">
                            <option value="30">30 days</option>
                            <option value="60">60 days</option>
                            <option value="90">90 days</option>
                        </select>
                    </div>
                </div>
                <div id="expWrap"></div>
            `;

            const wrap = root.querySelector('#expWrap');
            const load = async () => {
                const days = Number(root.querySelector('#expDays').value || 30);
                const payload = await this.api('expiry', { method: 'GET', params: { days } });
                const expiring = payload.data.expiring || [];
                const expired = payload.data.expired || [];
                wrap.innerHTML = `
                    <div class="module-content-section">
                        <div class="module-stats">
                            <div class="module-stat-card"><p class="module-stat-value">${expiring.length}</p><p class="module-stat-label">Expiring Soon</p></div>
                            <div class="module-stat-card"><p class="module-stat-value">${expired.length}</p><p class="module-stat-label">Expired</p></div>
                        </div>
                    </div>
                    <div class="module-content-section">
                        <h3 style="margin:0 0 12px 0;">Expiring Soon</h3>
                        ${expiring.length ? this._expiryTable(expiring, 'soon') : `<div class="empty-state">No medicines expiring in ${days} days.</div>`}
                    </div>
                    <div class="module-content-section">
                        <h3 style="margin:0 0 12px 0;">Expired</h3>
                        ${expired.length ? this._expiryTable(expired, 'expired') : `<div class="empty-state">No expired medicines.</div>`}
                    </div>
                `;
            };

            root.querySelector('#expDays').addEventListener('change', load);
            await load();
        },

        _expiryTable: function(items, mode) {
            const badge = (mode === 'expired')
                ? `<span class="status-badge inactive">Expired</span>`
                : `<span class="status-badge on-leave">Expiring Soon</span>`;
            return `
                <table class="module-table">
                    <thead><tr><th>Medicine</th><th>Expiry</th><th>Status</th></tr></thead>
                    <tbody>
                        ${items.map(m => `
                            <tr>
                                <td><strong>${this.escape(m.medicine_name)}</strong><div style="color:var(--text-muted);font-size:.8rem;">${this.escape(m.batch_no||'')}</div></td>
                                <td>${this.escape(m.expiry_date || '-')}</td>
                                <td>${badge}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            `;
        },

        // ---------- Dispense ----------
        mountDispense: async function(root) {
            root.innerHTML = `
                <div class="module-content-section">
                    <form id="dispForm" class="module-form">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Patient</label>
                                <select id="patient_id">
                                    <option value="">Manual entry</option>
                                </select>
                                <input id="patient_name" placeholder="Patient name (required if manual)" />
                            </div>
                            <div class="form-group">
                                <label>Medicine *</label>
                                <select id="medicine_id" required></select>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Quantity *</label>
                                <input id="qty" type="number" min="1" value="1" required />
                            </div>
                            <div class="form-group">
                                <label>Notes</label>
                                <input id="notes" placeholder="Optional notes" />
                            </div>
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn-save"><i class="fas fa-pills"></i> Dispense</button>
                        </div>
                    </form>
                    <div id="dispHint" style="margin-top:12px;color:var(--text-muted);"></div>
                </div>
            `;

            // Load patients (optional)
            try {
                const p = await this.api('list_patients', { method: 'GET' });
                const sel = root.querySelector('#patient_id');
                (p.data || []).forEach(u => {
                    const opt = document.createElement('option');
                    opt.value = String(u.id);
                    const label = (u.name && u.name.trim()) ? u.name : u.email;
                    opt.textContent = `${label} (#${u.id})`;
                    sel.appendChild(opt);
                });
            } catch {
                // ignore
            }

            // Load medicines
            const m = await this.api('list_medicines', { method: 'GET' });
            const medSel = root.querySelector('#medicine_id');
            medSel.innerHTML = `<option value="">Select...</option>`;
            (m.data || []).forEach(row => {
                const opt = document.createElement('option');
                opt.value = String(row.id);
                opt.textContent = `${row.medicine_name} (Stock: ${row.stock_qty})`;
                opt.setAttribute('data-stock', String(row.stock_qty));
                medSel.appendChild(opt);
            });

            const hint = root.querySelector('#dispHint');
            medSel.addEventListener('change', () => {
                const opt = medSel.selectedOptions[0];
                const stock = opt ? Number(opt.getAttribute('data-stock') || 0) : 0;
                hint.textContent = opt && opt.value ? `Available stock: ${stock}` : '';
            });

            root.querySelector('#dispForm').addEventListener('submit', async (e) => {
                e.preventDefault();
                const patient_id = root.querySelector('#patient_id').value || '';
                const patient_name = root.querySelector('#patient_name').value.trim();
                const medicine_id = root.querySelector('#medicine_id').value;
                const qty = Number(root.querySelector('#qty').value || 0);
                const notes = root.querySelector('#notes').value.trim();

                if (!medicine_id) return this.toast('Medicine is required', 'error');
                if (!qty || qty <= 0) return this.toast('Quantity must be greater than 0', 'error');
                if (!patient_id && !patient_name) return this.toast('Patient is required', 'error');

                await this.api('dispense', { method: 'POST', data: { patient_id, patient_name, medicine_id, qty, notes } });
                this.toast('Medication dispensed successfully', 'success');
                this.refreshDashboard();
                // Refresh medicine dropdown stock
                this.mountDispense(root);
            });
        },

        // ---------- Report ----------
        mountReport: async function(root) {
            root.innerHTML = `<div class="module-content-section"><div class="empty-state">Loading...</div></div>`;
            const payload = await this.api('report', { method: 'GET' });
            const stats = payload.data.stats;
            const logs = payload.data.recentDispenses || [];
            root.innerHTML = `
                <div class="module-content-section">
                    <div class="module-stats">
                        <div class="module-stat-card"><p class="module-stat-value">${stats.totalMedicines}</p><p class="module-stat-label">Medicines</p></div>
                        <div class="module-stat-card"><p class="module-stat-value">${stats.lowStock}</p><p class="module-stat-label">Low Stock</p></div>
                        <div class="module-stat-card"><p class="module-stat-value">${stats.expiring30}</p><p class="module-stat-label">Expiring (30d)</p></div>
                        <div class="module-stat-card"><p class="module-stat-value">${stats.expired}</p><p class="module-stat-label">Expired</p></div>
                    </div>
                </div>
                <div class="module-content-section">
                    <h3 style="margin:0 0 12px 0;">Recent Dispenses</h3>
                    ${logs.length ? `
                        <table class="module-table">
                            <thead><tr><th>When</th><th>Patient</th><th>Medicine</th><th>Qty</th></tr></thead>
                            <tbody>
                                ${logs.map(l => `
                                    <tr>
                                        <td>${this.escape(l.dispensed_at || '')}</td>
                                        <td>${this.escape(l.patient_name || ('#' + l.patient_id))}</td>
                                        <td>${this.escape(l.medicine_name || ('#' + l.medicine_id))}</td>
                                        <td>${this.escape(String(l.qty))}</td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    ` : `<div class="empty-state">No dispense records yet.</div>`}
                </div>
            `;
        }
    };

    window.PharmacyClient = PharmacyClient;
})();

