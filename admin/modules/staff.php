<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

$conn = getDBConnection();
$conn->set_charset('utf8mb4');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// JSON API mode for staff management
if (isset($_GET['action']) || isset($_POST['action'])) {
    header('Content-Type: application/json');

    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    $response = [
        'success' => false,
        'data' => [],
        'staff' => null,
        'message' => ''
    ];

    try {
        // Keep this module compatible with multiple historical `staff` schemas.
        // This file's UI expects `staff_id` and `position`, but your DB schema (init_tables.php)
        // uses `ic_number` and `role`. We normalize here and alias columns in SELECTs.
        $colExists = function ($column) use ($conn) {
            $res = $conn->query("SHOW COLUMNS FROM staff LIKE '" . $column . "'");
            return $res && (int)$res->num_rows > 0;
        };

        $hadOldStaffId = $colExists('staff_id');
        $hadOldPosition = $colExists('position');

        // Base table (best-effort). If the table already exists, CREATE won't change it.
        // We'll then ADD missing columns and migrate old data when possible.
        $conn->query("CREATE TABLE IF NOT EXISTS staff (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            role VARCHAR(255) NOT NULL,
            department VARCHAR(100) NOT NULL DEFAULT 'General',
            email VARCHAR(255) NOT NULL UNIQUE,
            phone VARCHAR(50) NOT NULL,
            gender VARCHAR(20) DEFAULT NULL,
            ic_number VARCHAR(50) NOT NULL DEFAULT '',
            address TEXT DEFAULT NULL,
            working_shift VARCHAR(50) DEFAULT NULL,
            join_date DATE DEFAULT NULL,
            status VARCHAR(50) DEFAULT 'Active',
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");

        // Add missing columns (best-effort)
        if (!$colExists('role')) {
            $conn->query("ALTER TABLE staff ADD COLUMN role VARCHAR(255) NOT NULL DEFAULT ''");
        }
        if (!$colExists('ic_number')) {
            $conn->query("ALTER TABLE staff ADD COLUMN ic_number VARCHAR(50) NOT NULL DEFAULT ''");
        }
        if (!$colExists('department')) {
            $conn->query("ALTER TABLE staff ADD COLUMN department VARCHAR(100) NOT NULL DEFAULT 'General'");
        }
        if (!$colExists('created_at')) {
            $conn->query("ALTER TABLE staff ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        }
        if (!$colExists('updated_at')) {
            $conn->query("ALTER TABLE staff ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        }

        // Migrate legacy values into the normalized columns (only where normalized columns are empty).
        if ($hadOldStaffId && $colExists('ic_number')) {
            $conn->query("UPDATE staff SET ic_number = staff_id WHERE (ic_number = '' OR ic_number IS NULL) AND staff_id IS NOT NULL");
        }
        if ($hadOldPosition && $colExists('role')) {
            $conn->query("UPDATE staff SET role = position WHERE (role = '' OR role IS NULL) AND position IS NOT NULL");
        }

        if ($action === 'get_staff') {
            $id = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);

            if ($id > 0) {
                // Single staff member
                $stmt = $conn->prepare("SELECT id, ic_number AS staff_id, name, role AS position, department, phone, email, gender, address, working_shift, join_date, status, notes, created_at FROM staff WHERE id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result->fetch_assoc();
                $stmt->close();

                if ($row) {
                    $response['success'] = true;
                    $response['data'] = $row;
                    $response['staff'] = $row;
                } else {
                    $response['message'] = 'Staff not found';
                }
            } else {
                // Full list
                $sql = "SELECT id, ic_number AS staff_id, name, role AS position, department, phone, email, gender, address, working_shift, join_date, status, notes, created_at
                        FROM staff
                        ORDER BY created_at DESC";
                $result = $conn->query($sql);
                $rows = [];
                while ($row = $result->fetch_assoc()) {
                    $rows[] = $row;
                }
                $response['success'] = true;
                $response['data'] = $rows;
            }
        } elseif ($action === 'add_staff') {
            $staff_id   = trim($_POST['staff_id'] ?? '');
            $ic_number  = trim($_POST['ic_number'] ?? '');
            $name       = trim($_POST['name'] ?? '');
            $position   = trim($_POST['position'] ?? '');
            $department = trim($_POST['department'] ?? '');
            $phone      = trim($_POST['phone'] ?? '');
            $email      = trim($_POST['email'] ?? '');
            $gender     = trim($_POST['gender'] ?? '');
            $address    = trim($_POST['address'] ?? '');
            $working_shift = trim($_POST['working_shift'] ?? '');
            $join_date  = trim($_POST['join_date'] ?? '');
            $status     = trim($_POST['status'] ?? 'Active');
            $notes      = trim($_POST['notes'] ?? '');

            if ($name === '' || $position === '' || $department === '' || $phone === '' || $email === '') {
                $response['message'] = 'Please fill in all required fields';
            } else {
                // Map UI "staff_id" to DB "ic_number". If neither provided, generate one.
                if ($staff_id === '' && $ic_number !== '') {
                    $staff_id = $ic_number;
                }
                if ($staff_id === '') {
                    $staff_id = 'STF-' . date('YmdHis');
                }

                $stmt = $conn->prepare("INSERT INTO staff (ic_number, name, role, department, phone, email, gender, address, working_shift, join_date, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssssssssss", $staff_id, $name, $position, $department, $phone, $email, $gender, $address, $working_shift, $join_date, $status, $notes);
                $stmt->execute();
                $newId = $stmt->insert_id;
                $stmt->close();

                $stmt = $conn->prepare("SELECT id, ic_number AS staff_id, name, role AS position, department, phone, email, gender, address, working_shift, join_date, status, notes, created_at FROM staff WHERE id = ?");
                $stmt->bind_param("i", $newId);
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result->fetch_assoc();
                $stmt->close();

                $response['success'] = true;
                $response['data'] = $row ?: [];
                $response['staff'] = $row ?: null;
                $response['message'] = 'Staff added successfully';
            }
        } elseif ($action === 'update_staff') {
            $id         = (int)($_POST['id'] ?? 0);
            $staff_id   = trim($_POST['staff_id'] ?? '');
            $ic_number  = trim($_POST['ic_number'] ?? '');
            $name       = trim($_POST['name'] ?? '');
            $position   = trim($_POST['position'] ?? '');
            $department = trim($_POST['department'] ?? '');
            $phone      = trim($_POST['phone'] ?? '');
            $email      = trim($_POST['email'] ?? '');
            $gender     = trim($_POST['gender'] ?? '');
            $address    = trim($_POST['address'] ?? '');
            $working_shift = trim($_POST['working_shift'] ?? '');
            $join_date  = trim($_POST['join_date'] ?? '');
            $status     = trim($_POST['status'] ?? 'Active');
            $notes      = trim($_POST['notes'] ?? '');

            if ($id <= 0) {
                $response['message'] = 'Invalid staff ID';
            } elseif ($name === '' || $position === '' || $department === '' || $phone === '' || $email === '') {
                $response['message'] = 'Please fill in all required fields';
            } else {
                // Map UI "staff_id"/"ic_number" to DB "ic_number". If empty, keep existing value.
                if ($staff_id === '' && $ic_number !== '') {
                    $staff_id = $ic_number;
                }

                $stmt = $conn->prepare("
                    UPDATE staff
                    SET
                        name=?,
                        role=?,
                        department=?,
                        phone=?,
                        email=?,
                        gender=?,
                        address=?,
                        working_shift=?,
                        join_date=?,
                        status=?,
                        notes=?,
                        ic_number = IF(? = '', ic_number, ?),
                        updated_at=NOW()
                    WHERE id=?
                ");
                $stmt->bind_param("sssssssssssssi", $name, $position, $department, $phone, $email, $gender, $address, $working_shift, $join_date, $status, $notes, $staff_id, $staff_id, $id);
        $stmt->execute();
        $stmt->close();

                $stmt = $conn->prepare("SELECT id, ic_number AS staff_id, name, role AS position, department, phone, email, gender, address, working_shift, join_date, status, notes, created_at FROM staff WHERE id = ?");
                $stmt->bind_param("i", $id);
        $stmt->execute();
                $result = $stmt->get_result();
                $row = $result->fetch_assoc();
        $stmt->close();

                $response['success'] = true;
                $response['data'] = $row ?: [];
                $response['staff'] = $row ?: null;
                $response['message'] = 'Staff updated successfully';
            }
        } elseif ($action === 'delete_staff') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                $response['message'] = 'Invalid staff ID';
            } else {
                $stmt = $conn->prepare("DELETE FROM staff WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
                $affected = $stmt->affected_rows;
        $stmt->close();

                if ($affected > 0) {
                    $response['success'] = true;
                    $response['message'] = 'Staff deleted successfully';
                } else {
                    $response['message'] = 'Staff not found or already deleted';
                }
            }
        } else {
            $response['message'] = 'Invalid action';
        }
    } catch (mysqli_sql_exception $e) {
        http_response_code(500);
        $response['success'] = false;
        $response['data'] = [];
        $response['message'] = 'Database error: ' . $e->getMessage();
    } catch (Exception $e) {
        http_response_code(500);
        $response['success'] = false;
        $response['data'] = [];
        $response['message'] = 'Server error: ' . $e->getMessage();
    }

    echo json_encode($response);
    $conn->close();
    exit;
}
?>
<style>
    .staff-management {
        color: var(--text-primary);
        height: 100%;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }
    
    .staff-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: var(--spacing-lg);
        flex-shrink: 0;
    }
    
    .staff-header h2 {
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
    
    /* CRITICAL: Ensure Add Staff button is always clickable */
    #btnAddStaff {
        pointer-events: auto !important;
        cursor: pointer !important;
        z-index: 10000 !important;
        position: relative !important;
        opacity: 1 !important;
        visibility: visible !important;
        display: inline-block !important;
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
        position: relative;
    }
    
    .staff-table {
        width: 100%;
        border-collapse: collapse;
    }
    
    .staff-table thead {
        position: sticky;
        top: 0;
        background: var(--bg-tertiary);
        z-index: 10;
    }
    
    .staff-table th {
        padding: var(--spacing-md);
        text-align: left;
        color: var(--text-primary);
        font-weight: 600;
        font-size: 0.875rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.05);
    }
    
    .staff-table td {
        padding: var(--spacing-md);
        color: var(--text-secondary);
        border-bottom: 1px solid rgba(255, 255, 255, 0.03);
        font-size: 0.9rem;
    }
    
    .staff-table tbody tr:hover {
        background: var(--bg-hover);
        transform: translateX(4px);
        transition: all 0.2s ease;
    }
    
    /* Actions column with flex layout for 3 buttons (View, Edit, Delete) */
    .staff-table tbody td:last-child {
        position: relative;
        z-index: 1;
        padding: var(--spacing-sm) var(--spacing-md);
        display: flex;
        gap: 8px;
        flex-wrap: nowrap; /* Prevent wrapping */
        align-items: center;
        justify-content: flex-start;
        white-space: nowrap;
    }
    
    /* Ensure action buttons don't shrink and are clickable */
    .staff-table tbody td:last-child .btn-action {
        position: relative;
        z-index: 2;
        pointer-events: auto !important;
        flex-shrink: 0; /* Prevent buttons from shrinking */
        white-space: nowrap; /* Prevent button text wrapping */
        min-width: fit-content;
        cursor: pointer !important;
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
        pointer-events: auto !important;
        z-index: 10;
        position: relative;
    }
    
    .btn-view {
        background: var(--accent-primary);
        color: white;
    }
    
    .btn-view:hover {
        background: #2563eb;
        transform: translateY(-1px);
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
    
    /* Modal Styles - Dark Theme */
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
        padding: 0;
        width: 90%;
        max-width: 700px;
        max-height: 90vh;
        overflow: hidden;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
        position: relative;
        z-index: 20001;
        display: flex;
        flex-direction: column;
    }
    
    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: var(--spacing-xl);
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        flex-shrink: 0;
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
    
    .modal-body-scrollable {
        flex: 1;
        overflow-y: auto;
        padding: var(--spacing-xl);
        max-height: calc(90vh - 140px);
        -webkit-overflow-scrolling: touch;
    }
    
    .form-group {
        margin-bottom: var(--spacing-lg);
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
    .form-group select {
        width: 100%;
        padding: var(--spacing-md);
        background: var(--bg-tertiary);
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: var(--radius-md);
        color: var(--text-primary);
        font-size: 0.95rem;
        font-family: 'Inter', sans-serif;
        box-sizing: border-box;
        transition: all var(--transition-normal);
    }
    
    .form-group input:focus,
    .form-group select:focus {
        outline: none;
        border-color: var(--accent-primary);
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }
    
    .form-group input.error,
    .form-group select.error {
        border-color: var(--status-danger);
        box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.1);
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
    
    .required {
        color: var(--status-danger);
    }
    
    .form-hint {
        color: var(--text-muted);
        font-size: 0.8rem;
        margin-top: 0.25rem;
    }
    
    .modal-footer.form-actions {
        display: flex !important;
        justify-content: flex-end;
        gap: var(--spacing-md);
        margin: 0;
        padding: var(--spacing-lg) var(--spacing-xl);
        border-top: 1px solid rgba(255, 255, 255, 0.1);
        background: var(--bg-secondary);
        position: sticky;
        bottom: 0;
        z-index: 10;
        flex-shrink: 0;
        visibility: visible !important;
        opacity: 1 !important;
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
        min-width: 120px;
    }
    
    .btn-save:hover {
        background: #2563eb;
    }
    
    .btn-save:disabled {
        opacity: 0.5;
        cursor: not-allowed;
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
        min-width: 120px;
    }
    
    .btn-cancel:hover {
        background: var(--bg-hover);
    }
    
    .empty-state {
        text-align: center;
        padding: 3rem;
        color: var(--text-muted);
    }
    
    /* View Content Styles */
    .view-content {
        color: var(--text-secondary);
    }
    
    .view-content .detail-row {
        display: flex;
        justify-content: space-between;
        padding: var(--spacing-md);
        border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        align-items: center;
    }
    
    .view-content .detail-row:last-child {
        border-bottom: none;
    }
    
    .view-content .detail-label {
        font-weight: 600;
        color: var(--text-primary);
        font-size: 0.9rem;
        min-width: 120px;
    }
    
    .view-content .detail-value {
        color: var(--text-secondary);
        font-size: 0.95rem;
        text-align: right;
        flex: 1;
    }
    
    .view-content .status-badge {
        display: inline-block;
    }
    
    .loading-overlay {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(15, 23, 42, 0.8);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 5;
        pointer-events: none;
    }
</style>

<div class="staff-management" id="staffManagement">
    <div class="staff-header">
        <h2>
            <i class="fas fa-users"></i> Other Staff
        </h2>
</div>

    <div class="search-filters-bar">
        <input 
            type="text" 
            class="search-input" 
            id="searchInput" 
            placeholder="Search by name, role, department, email, or phone..."
        >
        <select class="filter-select" id="roleFilter">
            <option value="">All Roles</option>
        </select>
        <select class="filter-select" id="departmentFilter">
            <option value="">All Departments</option>
        </select>
        <select class="filter-select" id="statusFilter">
            <option value="">All Status</option>
            <option value="Active">Active</option>
            <option value="Inactive">Inactive</option>
        </select>
        <button type="button" class="btn-add" id="btnAddStaff" data-action="add-staff">
            <i class="fas fa-plus"></i> Add Staff
        </button>
</div>

<div class="table-container">
        <div class="loading-overlay" id="loadingOverlay" style="display: none;">
            <div style="text-align: center; color: var(--text-primary);">
                <i class="fas fa-spinner fa-spin" style="font-size: 2rem; margin-bottom: 1rem;"></i>
                <p>Loading staff...</p>
            </div>
        </div>
        <table class="staff-table">
        <thead>
            <tr>
                    <th>Staff ID</th>
                <th>Name</th>
                    <th>Position</th>
                    <th>Department</th>
                    <th>Phone</th>
                <th>Email</th>
                <th>Actions</th>
            </tr>
        </thead>
            <tbody id="staffTableBody">
                <tr>
                    <td colspan="7" class="empty-state">
                        <p>No staff found. Click "Add Staff" to get started.</p>
                        </td>
                    </tr>
        </tbody>
    </table>
    </div>
</div>

<!-- Add/Edit Modal -->
<div class="modal" id="staffModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="modalTitle">Add Staff</h3>
            <button type="button" class="modal-close" id="modalClose">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body-scrollable">
            <form id="staffForm" data-form-type="staff">
                <input type="hidden" id="staffId" name="id" value="0">
                
                <div class="form-group">
                    <label for="name">Full Name <span class="required">*</span></label>
                    <input type="text" id="name" name="name" required placeholder="Enter full name">
                    <div class="error-message" id="error_name"></div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="role">Role/Position <span class="required">*</span></label>
                        <input type="text" id="role" name="role" required list="staffRoleList" placeholder="Select or type role">
                        <datalist id="staffRoleList">
                            <option value="Receptionist"></option>
                            <option value="Nurse Assistant"></option>
                            <option value="Admin Clerk"></option>
                            <option value="Pharmacist Assistant"></option>
                            <option value="Cashier"></option>
                            <option value="Cleaner"></option>
                            <option value="Lab Assistant"></option>
                            <option value="Support Staff"></option>
                        </datalist>
                        <div class="error-message" id="error_role"></div>
                    </div>
            
            <div class="form-group">
                        <label for="department">Department <span class="required">*</span></label>
                        <input type="text" id="department" name="department" required list="staffDepartmentList" placeholder="Select or type department">
                        <datalist id="staffDepartmentList">
                            <option value="General"></option>
                            <option value="Reception"></option>
                            <option value="Pharmacy"></option>
                            <option value="Laboratory"></option>
                            <option value="Administration"></option>
                            <option value="Billing"></option>
                            <option value="Emergency"></option>
                            <option value="Ward"></option>
                            <option value="Cardiology"></option>
                            <option value="Neurology"></option>
                            <option value="Orthopedics"></option>
                            <option value="Oncology"></option>
                            <option value="Gynecology"></option>
                            <option value="Internal Medicine"></option>
                        </datalist>
                        <div class="error-message" id="error_department"></div>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="email">Email <span class="required">*</span></label>
                        <input type="email" id="email" name="email" required placeholder="staff@medhospital.com">
                        <div class="error-message" id="error_email"></div>
            </div>
            
            <div class="form-group">
                        <label for="phone">Phone Number <span class="required">*</span></label>
                        <input type="tel" id="phone" name="phone" required placeholder="+60 1158504910" pattern="[0-9\s\-\+\(\)]+">
                        <div class="form-hint">Numbers, spaces, dashes, plus, parentheses</div>
                        <div class="error-message" id="error_phone"></div>
                    </div>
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
                        <div class="error-message" id="error_gender"></div>
                </div>
                    
                <div class="form-group">
                        <label for="ic_number">IC Number (Optional)</label>
                        <input type="text" id="ic_number" name="ic_number" placeholder="Optional">
                        <div class="error-message" id="error_ic_number"></div>
                </div>
            </div>
            
            <div class="form-group">
                    <label for="address">Address</label>
                    <textarea id="address" name="address" rows="3" placeholder="Enter full address"></textarea>
                    <div class="error-message" id="error_address"></div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="working_shift">Working Shift</label>
                        <select id="working_shift" name="working_shift">
                            <option value="">Select Shift</option>
                            <option value="Morning">Morning</option>
                            <option value="Afternoon">Afternoon</option>
                            <option value="Night">Night</option>
                            <option value="Full Day">Full Day</option>
                        </select>
                        <div class="error-message" id="error_working_shift"></div>
                    </div>
                    
                    <div class="form-group">
                        <label for="join_date">Join Date</label>
                        <input type="date" id="join_date" name="join_date">
                        <div class="error-message" id="error_join_date"></div>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="status">Status <span class="required">*</span></label>
                        <select id="status" name="status" required>
                    <option value="Active">Active</option>
                    <option value="Inactive">Inactive</option>
                </select>
                        <div class="error-message" id="error_status"></div>
                    </div>
            </div>
            
                <div class="form-group">
                    <label for="notes">Notes</label>
                    <textarea id="notes" name="notes" rows="3" placeholder="Additional notes or remarks"></textarea>
                    <div class="error-message" id="error_notes"></div>
            </div>
        </form>
        </div>
        <div class="modal-footer form-actions">
            <button type="button" class="btn-cancel" id="btnCancel">Cancel</button>
            <button type="submit" class="btn-save" id="btnSave" form="staffForm">
                <i class="fas fa-save"></i> <span id="saveBtnText">Save</span>
            </button>
        </div>
    </div>
</div>

<!-- View Staff Modal -->
<div class="modal" id="viewStaffModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Staff Details</h3>
            <button type="button" class="modal-close" id="viewStaffModalClose">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body-scrollable">
            <div id="viewStaffContent" class="view-content">
                <!-- Populated by JavaScript -->
            </div>
        </div>
        <div class="modal-footer form-actions">
            <button type="button" class="btn-save" id="viewStaffSavePdf">
                <i class="fas fa-file-pdf"></i> Save PDF
            </button>
            <button type="button" class="btn-cancel" id="viewStaffCloseBtn">Close</button>
        </div>
    </div>
</div>

<script src="modules/staff.js"></script>
