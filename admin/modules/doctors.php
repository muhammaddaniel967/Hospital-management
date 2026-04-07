<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();
?>
<style>
    .doctors-management {
        color: var(--text-primary);
        height: 100%;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        position: relative;
        z-index: 1;
        pointer-events: auto;
    }
    
    /* Ensure no overlays block the action bar */
    .doctors-management::before,
    .doctors-management::after {
        display: none !important;
        pointer-events: none !important;
    }
    
    .doctors-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: var(--spacing-lg);
        flex-shrink: 0;
    }
    
    .doctors-header h2 {
        color: var(--text-primary);
        font-size: 1.5rem;
        margin: 0;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: var(--spacing-md);
    }
    
    .search-filters-bar {
        display: flex;
        gap: var(--spacing-md);
        margin-bottom: var(--spacing-lg);
        flex-shrink: 0;
        flex-wrap: wrap;
        position: relative;
        z-index: 50;
        pointer-events: auto;
        background: var(--bg-primary);
        padding: var(--spacing-md) 0;
    }
    
    .search-input {
        flex: 1;
        min-width: 200px;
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
    
    .filter-select {
        padding: var(--spacing-md);
        background: var(--bg-tertiary);
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: var(--radius-md);
        color: var(--text-primary);
        font-size: 0.95rem;
        min-width: 150px;
        cursor: pointer;
    }
    
    .filter-select:focus {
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
        cursor: pointer !important;
        transition: all var(--transition-normal);
        white-space: nowrap;
        position: relative !important;
        z-index: 10000 !important;
        pointer-events: auto !important;
        user-select: none;
        -webkit-user-select: none;
    }
    
    /* CRITICAL: Ensure Add Doctor button is always clickable */
    #btnAddDoctor {
        pointer-events: auto !important;
        cursor: pointer !important;
        z-index: 10000 !important;
        position: relative !important;
        opacity: 1 !important;
        visibility: visible !important;
        display: inline-block !important;
    }
    
    /* Ensure nothing blocks the search-filters-bar */
    .search-filters-bar {
        position: relative !important;
        z-index: 1000 !important;
        pointer-events: auto !important;
    }
    
    .search-filters-bar * {
        pointer-events: auto !important;
    }
    
    /* Ensure loading overlay doesn't block the button */
    .table-container .loading-overlay {
        pointer-events: none !important;
    }
    
    .btn-add:hover {
        background: #2563eb;
        transform: translateY(-2px);
    }
    
    .btn-add:active {
        transform: translateY(0);
    }
    
    .table-container {
        flex: 1;
        overflow-y: auto;
        overflow-x: hidden;
        background: var(--bg-card);
        border-radius: var(--radius-md);
        border: 1px solid rgba(255, 255, 255, 0.05);
        position: relative;
        z-index: 1;
    }
    
    /* Ensure loading state doesn't block clicks outside table */
    .table-container .empty-state {
        pointer-events: none;
    }
    
    .table-container .loading-overlay {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(15, 23, 42, 0.8);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 5;
        pointer-events: none !important;
    }
    
    /* CRITICAL: Ensure search-filters-bar is always above everything */
    .search-filters-bar {
        z-index: 10000 !important;
        position: relative !important;
        pointer-events: auto !important;
    }
    
    /* Ensure button is always on top and clickable */
    #btnAddDoctor {
        z-index: 10001 !important;
        position: relative !important;
        pointer-events: auto !important;
        cursor: pointer !important;
        opacity: 1 !important;
        visibility: visible !important;
        display: inline-block !important;
    }
    
    .doctors-table {
        width: 100%;
        border-collapse: collapse;
    }
    
    .doctors-table thead {
        position: sticky;
        top: 0;
        background: var(--bg-tertiary);
        z-index: 10;
    }
    
    .doctors-table th {
        padding: var(--spacing-md);
        text-align: left;
        color: var(--text-primary);
        font-weight: 600;
        font-size: 0.875rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.05);
    }
    
    .doctors-table td {
        padding: var(--spacing-md);
        color: var(--text-secondary);
        border-bottom: 1px solid rgba(255, 255, 255, 0.03);
        font-size: 0.9rem;
    }
    
    .doctors-table tbody tr:hover {
        background: var(--bg-hover);
        transform: translateX(4px);
        transition: all 0.2s ease;
    }
    
    .status-badge {
        padding: 0.25rem 0.75rem;
        border-radius: var(--radius-sm);
        font-size: 0.75rem;
        font-weight: 600;
        display: inline-block;
    }
    
    .status-badge.active {
        background: rgba(16, 185, 129, 0.2);
        color: #10b981;
    }
    
    .status-badge.on-leave,
    .status-badge.inactive {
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
        pointer-events: auto;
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
        z-index: 100000 !important;
        align-items: center;
        justify-content: center;
        backdrop-filter: blur(4px);
        pointer-events: auto !important;
    }
    
    .modal.active {
        display: flex !important;
    }
    
    .modal-content {
        background: var(--bg-secondary);
        border-radius: var(--radius-lg);
        padding: var(--spacing-xl);
        width: 90%;
        max-width: 700px;
        max-height: 90vh;
        overflow-y: auto;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
        position: relative;
        z-index: 20001;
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
    
    .modal-body {
        margin-top: var(--spacing-md);
    }
    
    .form-group {
        margin-bottom: var(--spacing-md);
    }
    
    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: var(--spacing-md);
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
    
    .view-detail {
        margin-bottom: var(--spacing-md);
        padding-bottom: var(--spacing-md);
        border-bottom: 1px solid rgba(255, 255, 255, 0.05);
    }
    
    .view-detail:last-child {
        border-bottom: none;
    }
    
    .view-detail strong {
        color: var(--text-primary);
        display: inline-block;
        min-width: 120px;
    }
    
    .view-detail span {
        color: var(--text-secondary);
    }
    
    .error-message {
        color: var(--status-danger);
        font-size: 0.875rem;
        margin-top: 0.25rem;
        display: none;
    }
    
    .error-message.show {
        display: block;
    }
    
    .form-group input.error,
    .form-group select.error {
        border-color: var(--status-danger);
        box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.1);
    }
    
    .form-group input:valid:not(:placeholder-shown),
    .form-group select:valid {
        border-color: #10b981;
    }
    
    /* Expert checkbox styling */
    .form-group input[type="checkbox"] {
        width: auto;
        min-width: 20px;
        height: 20px;
        cursor: pointer;
        margin-right: var(--spacing-xs);
        accent-color: var(--accent-primary);
    }
    
    .form-hint {
        color: var(--text-muted);
        font-size: 0.8rem;
        margin-top: 0.25rem;
        display: block;
    }
</style>

<div class="doctors-management" id="doctorsManagement">
    <div class="doctors-header">
        <h2>
            <i class="fas fa-user-md"></i> Doctor Management
        </h2>
    </div>
    
    <div class="search-filters-bar">
        <input 
            type="text" 
            class="search-input" 
            id="searchInput" 
            placeholder="Search by name, specialty, phone, or email..."
        >
        <select class="filter-select" id="specialtyFilter">
            <option value="">All Specialties</option>
        </select>
        <select class="filter-select" id="statusFilter">
            <option value="">All Status</option>
            <option value="Active">Active</option>
            <option value="Inactive">Inactive</option>
        </select>
        <button type="button" class="btn-add" id="btnAddDoctor" data-action="add-doctor" style="pointer-events: auto !important; cursor: pointer !important; z-index: 1000 !important; position: relative !important;">
            <i class="fas fa-plus"></i> Add Doctor
        </button>
        <button type="button" class="btn-add" id="btnDoctorAccount" style="background:#facc15; color:#111; border-color:#eab308;">
            <i class="fas fa-user-lock"></i> Doctor Account
        </button>
    </div>
    
    <div class="table-container">
        <div class="loading-overlay" id="loadingOverlay" style="display: none;">
            <div style="text-align: center; color: var(--text-primary);">
                <i class="fas fa-spinner fa-spin" style="font-size: 2rem; margin-bottom: 1rem;"></i>
                <p>Loading doctors...</p>
            </div>
        </div>
        <table class="doctors-table">
            <thead>
                <tr>
                    <th>Doctor Name</th>
                    <th>Gender</th>
                    <th>Qualification</th>
                    <th>Specialty</th>
                    <th>Designation</th>
                    <th>Phone</th>
                    <th>Email</th>
                    <th>Day Off</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="doctorsTableBody">
                <tr>
                    <td colspan="10" class="empty-state">
                        <p>No doctors found. Click "Add Doctor" to get started.</p>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Doctor Account Modal -->
<div class="modal" id="doctorAccountModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Create Doctor Account</h3>
            <button type="button" class="modal-close" id="doctorAccountModalClose">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body">
            <form id="doctorAccountForm">
                <div class="form-group">
                    <label for="account_doctor_id">Doctor <span style="color: var(--status-danger);">*</span></label>
                    <select id="account_doctor_id" name="doctor_id" required>
                        <option value="">Select Doctor</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="account_email">Email <span style="color: var(--status-danger);">*</span></label>
                    <input type="email" id="account_email" name="email" required placeholder="doctor@medhospital.com">
                </div>
                <div class="form-group">
                    <label for="account_password">Password <span style="color: var(--status-danger);">*</span></label>
                    <input type="password" id="account_password" name="password" required minlength="6" placeholder="At least 6 characters">
                </div>
                <div class="form-actions">
                    <button type="button" class="btn-cancel" id="btnDoctorAccountCancel">Cancel</button>
                    <button type="submit" class="btn-save">Create Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add/Edit Modal -->
<div class="modal" id="doctorModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="modalTitle">Add Doctor</h3>
            <button type="button" class="modal-close" id="modalClose">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body">
            <form id="doctorForm">
                <input type="hidden" id="doctorId" name="id" value="0">
                
                <div class="form-group">
                    <label for="doctor_name">Doctor Name <span style="color: var(--status-danger);">*</span></label>
                    <input type="text" id="doctor_name" name="doctor_name" required>
                    <div class="error-message" id="error_doctor_name"></div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="gender">Gender</label>
                        <select id="gender" name="gender">
                            <option value="">Select Gender</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="status">Status <span style="color: var(--status-danger);">*</span></label>
                        <select id="status" name="status" required>
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                        <div class="error-message" id="error_status"></div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="qualification">Qualification <span style="color: var(--status-danger);">*</span></label>
                    <input type="text" id="qualification" name="qualification" placeholder="e.g., MBBS, MD, PhD" required>
                    <div class="error-message" id="error_qualification"></div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="specialty">Specialty <span style="color: var(--status-danger);">*</span></label>
                        <input type="text" id="specialty" name="specialty" placeholder="e.g., Cardiology, Surgery" required>
                        <div class="error-message" id="error_specialty"></div>
                    </div>
                    
                    <div class="form-group">
                        <label for="designation">Designation <span style="color: var(--status-danger);">*</span></label>
                        <input type="text" id="designation" name="designation" placeholder="e.g., Senior Consultant" required>
                        <div class="error-message" id="error_designation"></div>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="phone">Phone <span style="color: var(--status-danger);">*</span></label>
                        <input type="tel" id="phone" name="phone" placeholder="+1-555-0101" required>
                        <div class="error-message" id="error_phone"></div>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email <span style="color: var(--status-danger);">*</span></label>
                        <input type="email" id="email" name="email" placeholder="doctor@medhospital.com" required>
                        <div class="error-message" id="error_email"></div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="day_off">Day Off</label>
                    <select id="day_off" name="day_off">
                        <option value="">No Day Off</option>
                        <option value="Monday">Monday</option>
                        <option value="Tuesday">Tuesday</option>
                        <option value="Wednesday">Wednesday</option>
                        <option value="Thursday">Thursday</option>
                        <option value="Friday">Friday</option>
                        <option value="Saturday">Saturday</option>
                        <option value="Sunday">Sunday</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="is_expert" style="display: flex; align-items: center; gap: var(--spacing-sm); cursor: pointer;">
                        <input type="checkbox" id="is_expert" name="is_expert" value="1" style="width: auto; margin: 0;">
                        <span>Expert Doctor</span>
                    </label>
                    <small class="form-hint" style="color: var(--text-muted); font-size: 0.8rem; margin-top: 0.25rem; display: block;">
                        Mark this doctor as an expert to display on the public "Our Expert Doctors" page
                    </small>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn-cancel" id="btnCancel">Cancel</button>
                    <button type="submit" class="btn-save" id="btnSaveDoctor">
                        <span id="saveBtnText">Save</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- View Modal -->
<div class="modal" id="viewModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Doctor Details</h3>
            <button type="button" class="modal-close" id="viewModalClose">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body">
            <div id="viewContent">
                <p style="color: var(--text-muted);">Loading doctor details...</p>
            </div>
        </div>
    </div>
</div>

<script>
// Inline initialization to ensure it works with dynamic loading
(function() {
    // Wait for module to be fully loaded
    function initDoctors() {
        if (typeof DoctorsManager !== 'undefined') {
            const container = document.getElementById('doctorsManagement');
            if (container && container.dataset.initialized !== 'true') {
                console.log('Initializing Doctors Manager from inline script');
                if (typeof initDoctorsManager === 'function') {
                    initDoctorsManager();
                } else {
                    // Fallback: direct initialization
                    setTimeout(() => {
                        if (window.DoctorsManager) {
                            window.DoctorsManager.init();
                        }
                    }, 100);
                }
            }
        } else {
            setTimeout(initDoctors, 100);
        }
    }
    
    // Try immediately
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDoctors);
    } else {
        setTimeout(initDoctors, 100);
    }
    
    // Also listen for module loaded event
    document.addEventListener('moduleLoaded', (e) => {
        if (e.detail && e.detail.module === 'doctors') {
            setTimeout(initDoctors, 200);
        }
    });
})();
</script>
 <script src="../assets/js/doctors-sync.js"></script>
 <!-- IMPORTANT: this module is loaded from admin/dashboard.php, so script paths must be relative to /admin/ -->
 <script src="modules/doctors.js"></script>
