<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

$conn = getDBConnection();

// Ensure additional patient fields exist in users table
$columns = $conn->query("SHOW COLUMNS FROM users LIKE 'ic_number'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD COLUMN ic_number VARCHAR(20) NULL AFTER phone");
}

$columns = $conn->query("SHOW COLUMNS FROM users LIKE 'disease_type'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD COLUMN disease_type VARCHAR(255) NULL AFTER ic_number");
}

$columns = $conn->query("SHOW COLUMNS FROM users LIKE 'medicine'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD COLUMN medicine TEXT NULL AFTER disease_type");
}

// Handle CRUD operations via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    $response = ['success' => false, 'message' => '', 'patient' => null];
    
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $ic_number = trim($_POST['ic_number'] ?? '');
        $disease_type = trim($_POST['disease_type'] ?? '');
        $medicine = trim($_POST['medicine'] ?? '');
        $registration_date = trim($_POST['registration_date'] ?? date('Y-m-d'));
        
        // Generate email from name if not provided (for login purposes)
        $email = strtolower(str_replace(' ', '.', $name)) . '@patient.medhospital.com';
        // Ensure unique email
        $emailCounter = 1;
        $checkEmail = $conn->prepare("SELECT id FROM users WHERE email = ?");
        while (true) {
            $checkEmail->bind_param("s", $email);
            $checkEmail->execute();
            if ($checkEmail->get_result()->num_rows == 0) {
                break;
            }
            $email = strtolower(str_replace(' ', '.', $name)) . $emailCounter . '@patient.medhospital.com';
            $emailCounter++;
        }
        $checkEmail->close();
        
        // Validation
        if (empty($name) || empty($phone) || empty($ic_number)) {
            $response['message'] = 'Please fill in all required fields';
        } elseif (!preg_match('/^[0-9]+$/', $phone)) {
            $response['message'] = 'Phone number must contain only numbers';
        } elseif (!preg_match('/^[0-9]+$/', $ic_number)) {
            $response['message'] = 'IC Number must contain only numbers';
        } else {
            // Check if IC number already exists
            $checkIC = $conn->prepare("SELECT id FROM users WHERE ic_number = ?");
            $checkIC->bind_param("s", $ic_number);
            $checkIC->execute();
            if ($checkIC->get_result()->num_rows > 0) {
                $response['message'] = 'IC Number already exists';
            } else {
                $hashedPassword = password_hash('Patient123', PASSWORD_DEFAULT);
                // If registration_date is provided, we'll set created_at manually
                $stmt = $conn->prepare("INSERT INTO users (name, email, password, phone, ic_number, disease_type, medicine, role, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'patient', ?)");
                $stmt->bind_param("ssssssss", $name, $email, $hashedPassword, $phone, $ic_number, $disease_type, $medicine, $registration_date);
                if ($stmt->execute()) {
                    $newId = $conn->insert_id;
                    $response['success'] = true;
                    $response['message'] = 'Patient added successfully';
                    // Return the new patient data
                    $getPatient = $conn->prepare("SELECT id, name, email, phone, ic_number, disease_type, medicine, created_at FROM users WHERE id = ?");
                    $getPatient->bind_param("i", $newId);
                    $getPatient->execute();
                    $result = $getPatient->get_result();
                    $response['patient'] = $result->fetch_assoc();
                    $getPatient->close();
                } else {
                    $response['message'] = 'Error adding patient: ' . $stmt->error;
                }
                $stmt->close();
            }
            $checkIC->close();
        }
    } elseif ($action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $ic_number = trim($_POST['ic_number'] ?? '');
        $disease_type = trim($_POST['disease_type'] ?? '');
        $medicine = trim($_POST['medicine'] ?? '');
        $registration_date = trim($_POST['registration_date'] ?? '');
        
        // Validation
        if (empty($name) || empty($phone) || empty($ic_number)) {
            $response['message'] = 'Please fill in all required fields';
        } elseif (!preg_match('/^[0-9]+$/', $phone)) {
            $response['message'] = 'Phone number must contain only numbers';
        } elseif (!preg_match('/^[0-9]+$/', $ic_number)) {
            $response['message'] = 'IC Number must contain only numbers';
        } else {
            // Check if IC number already exists (excluding current patient)
            $checkIC = $conn->prepare("SELECT id FROM users WHERE ic_number = ? AND id != ?");
            $checkIC->bind_param("si", $ic_number, $id);
            $checkIC->execute();
            if ($checkIC->get_result()->num_rows > 0) {
                $response['message'] = 'IC Number already exists';
            } else {
                // Update patient (email is auto-generated, so we don't update it)
                if ($registration_date) {
                    $stmt = $conn->prepare("UPDATE users SET name=?, phone=?, ic_number=?, disease_type=?, medicine=?, created_at=? WHERE id=? AND role='patient'");
                    $stmt->bind_param("ssssssi", $name, $phone, $ic_number, $disease_type, $medicine, $registration_date, $id);
                } else {
                    $stmt = $conn->prepare("UPDATE users SET name=?, phone=?, ic_number=?, disease_type=?, medicine=? WHERE id=? AND role='patient'");
                    $stmt->bind_param("sssssi", $name, $phone, $ic_number, $disease_type, $medicine, $id);
                }
                if ($stmt->execute()) {
                    $response['success'] = true;
                    $response['message'] = 'Patient updated successfully';
                    // Return updated patient data
                    $getPatient = $conn->prepare("SELECT id, name, email, phone, ic_number, disease_type, medicine, created_at FROM users WHERE id = ?");
                    $getPatient->bind_param("i", $id);
                    $getPatient->execute();
                    $result = $getPatient->get_result();
                    $response['patient'] = $result->fetch_assoc();
                    $getPatient->close();
                } else {
                    $response['message'] = 'Error updating patient: ' . $stmt->error;
                }
                $stmt->close();
            }
            $checkIC->close();
        }
    } elseif ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $conn->prepare("DELETE FROM users WHERE id=? AND role='patient'");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                $response['success'] = true;
                $response['message'] = 'Patient deleted successfully';
            } else {
                $response['message'] = 'Error deleting patient: ' . $stmt->error;
            }
            $stmt->close();
        }
    } elseif ($action === 'get') {
        $id = intval($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $conn->prepare("SELECT id, name, email, phone, ic_number, disease_type, medicine, created_at FROM users WHERE id=? AND role='patient'");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $response['success'] = true;
                $response['patient'] = $result->fetch_assoc();
            } else {
                $response['message'] = 'Patient not found';
            }
            $stmt->close();
        }
    }
    
    echo json_encode($response);
    exit();
}

// Get all patients
$patientsQuery = "SELECT id, name, email, phone, ic_number, disease_type, medicine, created_at 
                  FROM users 
                  WHERE role = 'patient' 
                  ORDER BY created_at DESC";
$patientsResult = $conn->query($patientsQuery);
$allPatients = [];
while ($row = $patientsResult->fetch_assoc()) {
    $allPatients[] = $row;
}
?>
<div id="patientsPage" class="patients-container" data-page="patients" data-patients='<?php echo json_encode($allPatients); ?>'>
    <!-- Header with Add Button -->
    <div class="patients-header">
        <div class="header-left">
            <h2><i class="fas fa-hospital-user"></i> Patients Management</h2>
            <p>Manage patient records with full CRUD functionality</p>
        </div>
        <div class="header-actions">
            <button type="button" class="btn btn-primary" id="addPatientBtn" data-action="add-patient">
                <i class="fas fa-plus"></i> Add Patient
            </button>
        </div>
    </div>

    <!-- Search Bar -->
    <div class="search-bar">
        <div class="search-box">
            <i class="fas fa-search"></i>
            <input type="text" id="searchInput" placeholder="Search by name or IC number...">
        </div>
    </div>

    <!-- Patients Table -->
    <div class="table-wrapper">
        <table id="patientsTable">
            <thead>
                <tr>
                    <th>Patient ID</th>
                    <th>Name</th>
                    <th>IC Number</th>
                    <th>Phone Number</th>
                    <th>Disease Type</th>
                    <th>Medicine</th>
                    <th>Registration Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="patientsTableBody">
                <!-- Populated by JavaScript -->
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <div class="pagination-wrapper">
        <div class="pagination-info">
            Showing <span id="showingFrom">0</span> - <span id="showingTo">0</span> of <span id="totalPatients">0</span> patients
        </div>
        <div class="pagination-controls">
            <div id="paginationButtons" class="pagination-buttons"></div>
        </div>
    </div>
</div>

<!-- Add/Edit Patient Modal -->
<div id="patientModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="modalTitle">Add Patient</h3>
            <button type="button" class="modal-close" id="patientModalClose" data-action="close-modal" data-modal="patientModal">
                <i class="fas fa-times"></i>
            </button>
        </div>
        //patient input form
        <div class="modal-body">
            <form id="patientForm" data-form-type="patient">
                <input type="hidden" name="ajax" value="1">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="id" id="patientId">
                
                <div class="form-group">
                    <label for="patient_id_display">Patient ID</label>
                    <input type="text" id="patient_id_display" readonly value="Auto-generated">
                    <small class="form-hint">Auto-generated when saved</small>
                </div>
                
                <div class="form-group">
                    <label for="name">Name <span class="required">*</span></label>
                    <input type="text" name="name" id="name" required>
                    <div class="error-message" id="error_name"></div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="ic_number">IC Number <span class="required">*</span></label>
                        <input type="text" name="ic_number" id="ic_number" pattern="[0-9]+" title="Numbers only" required>
                        <small class="form-hint">Numbers only</small>
                        <div class="error-message" id="error_ic_number"></div>
                    </div>
                    <div class="form-group">
                        <label for="phone">Phone Number <span class="required">*</span></label>
                        <input type="text" name="phone" id="phone" pattern="[0-9]+" title="Numbers only" required>
                        <small class="form-hint">Numbers only</small>
                        <div class="error-message" id="error_phone"></div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="disease_type">Disease Type</label>
                    <input type="text" name="disease_type" id="disease_type" placeholder="e.g., Diabetes, Hypertension">
                </div>
                
                <div class="form-group">
                    <label for="medicine">Medicine</label>
                    <textarea name="medicine" id="medicine" rows="3" placeholder="List of prescribed medicines..."></textarea>
                </div>
                
                <div class="form-group">
                    <label for="registration_date">Registration Date</label>
                    <input type="date" name="registration_date" id="registration_date">
                    <small class="form-hint">Defaults to today's date</small>
                </div>
            </form>
        </div>
        <div class="modal-footer">
            <div class="form-actions">
                <button type="button" class="btn btn-secondary" id="patientCancelBtn">
                    Cancel
                </button>
                <button type="submit" class="btn btn-primary" id="patientSaveBtn" form="patientForm">
                    <i class="fas fa-save"></i> <span id="saveBtnText">Save</span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- View Patient Modal -->
<div id="viewPatientModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Patient Details</h3>
            <button type="button" class="modal-close" data-action="close-modal" data-modal="viewPatientModal">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div id="viewPatientContent" class="view-content">
            <!-- Populated by JavaScript -->
        </div>
    </div>
</div>

<style>
.patients-container {
    height: 100%;
    min-height: 0; /* Critical for flexbox scrolling */
    display: flex;
    flex-direction: column;
    gap: var(--spacing-lg);
    overflow: hidden;
}

/* Ensure header and search bar don't shrink */
.patients-header,
.search-bar {
    flex-shrink: 0;
}

.patients-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: var(--spacing-lg);
    background: var(--bg-card);
    border-radius: var(--radius-lg);
    border: 1px solid rgba(255, 255, 255, 0.05);
}

.header-left h2 {
    color: var(--text-primary);
    margin: 0 0 var(--spacing-xs) 0;
    font-size: 1.75rem;
    display: flex;
    align-items: center;
    gap: var(--spacing-md);
}

.header-left p {
    color: var(--text-muted);
    margin: 0;
    font-size: 0.9rem;
}

.search-bar {
    margin-bottom: var(--spacing-md);
}

.search-box {
    position: relative;
    display: flex;
    align-items: center;
}

.search-box i {
    position: absolute;
    left: var(--spacing-md);
    color: var(--text-muted);
    z-index: 1;
}

.search-box input {
    width: 100%;
    padding: var(--spacing-md) var(--spacing-md) var(--spacing-md) 2.5rem;
    background: var(--bg-card);
    border: 1px solid rgba(255, 255, 255, 0.05);
    border-radius: var(--radius-md);
    color: var(--text-primary);
    font-size: 0.95rem;
}

.search-box input::placeholder {
    color: var(--text-muted);
}

.search-box input:focus {
    outline: none;
    border-color: var(--accent-primary);
    box-shadow: 0 0 0 3px var(--accent-primary-light);
}

.table-wrapper {
    flex: 1 1 auto;
    min-height: 0; /* Critical for flexbox scrolling */
    max-height: 320px; /* Fixed height for scrollable table */
    overflow-y: auto;
    overflow-x: auto; /* Allow horizontal scroll if needed */
    background: var(--bg-card);
    border-radius: var(--radius-lg);
    border: 1px solid rgba(255, 255, 255, 0.05);
    position: relative;
    -webkit-overflow-scrolling: touch;
    scroll-behavior: smooth;
}

/* Custom scrollbar styling */
.table-wrapper::-webkit-scrollbar {
    width: 8px;
}

.table-wrapper::-webkit-scrollbar-track {
    background: var(--bg-tertiary);
    border-radius: 4px;
}

.table-wrapper::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.2);
    border-radius: 4px;
}

.table-wrapper::-webkit-scrollbar-thumb:hover {
    background: rgba(255, 255, 255, 0.3);
}

#patientsTable {
    width: 100%;
    min-width: 1000px; /* Ensure minimum width for all columns */
    border-collapse: collapse;
    margin: 0;
    table-layout: auto; /* Allow columns to size based on content */
}

#patientsTable thead {
    position: sticky;
    top: 0;
    z-index: 20;
    background: var(--bg-secondary);
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

#patientsTable th {
    padding: var(--spacing-md);
    text-align: left;
    color: var(--text-primary);
    font-weight: 600;
    font-size: 0.85rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 2px solid rgba(255, 255, 255, 0.05);
    background: var(--bg-secondary);
    position: relative;
    white-space: nowrap; /* Prevent header text wrapping */
}

/* Set consistent column widths */
#patientsTable th:nth-child(1) { width: 80px; } /* Patient ID */
#patientsTable th:nth-child(2) { width: 150px; } /* Name */
#patientsTable th:nth-child(3) { width: 120px; } /* IC Number */
#patientsTable th:nth-child(4) { width: 130px; } /* Phone */
#patientsTable th:nth-child(5) { width: 150px; } /* Disease Type */
#patientsTable th:nth-child(6) { width: 200px; } /* Medicine */
#patientsTable th:nth-child(7) { width: 140px; } /* Registration Date */
#patientsTable th:nth-child(8) { width: 220px; } /* Actions */

#patientsTable td {
    padding: var(--spacing-md);
    color: var(--text-secondary);
    border-bottom: 1px solid rgba(255, 255, 255, 0.03);
    background: var(--bg-card);
    vertical-align: middle; /* Center content vertically */
}

/* Match column widths in body */
#patientsTable td:nth-child(1) { width: 80px; }
#patientsTable td:nth-child(2) { width: 150px; }
#patientsTable td:nth-child(3) { width: 120px; }
#patientsTable td:nth-child(4) { width: 130px; }
#patientsTable td:nth-child(5) { width: 150px; }
#patientsTable td:nth-child(6) { width: 200px; }
#patientsTable td:nth-child(7) { width: 140px; }
#patientsTable td:nth-child(8) { width: 220px; }

#patientsTable tbody tr {
    transition: background-color 0.2s ease;
}

#patientsTable tbody tr:hover {
    background: var(--bg-hover);
}

/* Actions column with flex layout */
#patientsTable tbody td:last-child {
    position: relative;
    z-index: 1;
    padding: var(--spacing-sm) var(--spacing-md);
    display: flex;
    gap: 8px;
    flex-wrap: nowrap; /* Prevent wrapping */
    align-items: center;
    justify-content: flex-start;
}

#patientsTable tbody td:last-child .btn-action {
    position: relative;
    z-index: 2;
    pointer-events: auto;
    flex-shrink: 0; /* Prevent buttons from shrinking */
    white-space: nowrap; /* Prevent button text wrapping */
}

.pagination-wrapper {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: var(--spacing-lg);
    background: var(--bg-card);
    border-radius: var(--radius-lg);
    border: 1px solid rgba(255, 255, 255, 0.05);
    flex-shrink: 0; /* Prevent pagination from shrinking */
}

.pagination-info {
    color: var(--text-muted);
    font-size: 0.9rem;
}

.pagination-buttons {
    display: flex;
    gap: var(--spacing-xs);
}

.pagination-btn {
    padding: var(--spacing-sm) var(--spacing-md);
    border: 1px solid rgba(255, 255, 255, 0.05);
    background: var(--bg-secondary);
    color: var(--text-primary);
    border-radius: var(--radius-sm);
    cursor: pointer;
    transition: all var(--transition-normal);
    font-size: 0.9rem;
    min-width: 40px;
    pointer-events: auto;
    z-index: 10;
}

.pagination-btn:hover {
    background: var(--bg-hover);
    border-color: rgba(255, 255, 255, 0.1);
}

.pagination-btn.active {
    background: var(--accent-primary);
    border-color: var(--accent-primary);
    color: white;
}

.btn-action {
    padding: var(--spacing-xs) var(--spacing-sm);
    border: none;
    border-radius: var(--radius-sm);
    cursor: pointer;
    font-size: 0.8rem;
    font-weight: 500;
    transition: all var(--transition-normal);
    display: inline-flex;
    align-items: center;
    gap: 4px;
    pointer-events: auto;
    z-index: 10;
    position: relative;
    white-space: nowrap; /* Prevent button text wrapping */
    flex-shrink: 0; /* Prevent buttons from shrinking */
}

.btn-view {
    background: var(--accent-primary-light);
    color: var(--accent-primary);
    border: 1px solid var(--accent-primary-border);
}

.btn-view:hover {
    background: var(--accent-primary);
    color: white;
}

.btn-edit {
    background: rgba(59, 130, 246, 0.1);
    color: var(--accent-primary);
    border: 1px solid rgba(59, 130, 246, 0.2);
}

.btn-edit:hover {
    background: var(--accent-primary);
    color: white;
}

.btn-delete {
    background: rgba(239, 68, 68, 0.1);
    color: #ef4444;
    border: 1px solid rgba(239, 68, 68, 0.2);
}

.btn-delete:hover {
    background: #ef4444;
    color: white;
}

/* Modal Styles */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.8);
    backdrop-filter: blur(5px);
    z-index: 10000;
    align-items: center;
    justify-content: center;
    animation: fadeIn var(--transition-normal);
}

.modal.active {
    display: flex;
}

.modal-content {
    background: var(--bg-card);
    border-radius: var(--radius-lg);
    max-width: 600px;
    width: 90%;
    max-height: 85vh;
    border: 1px solid rgba(255, 255, 255, 0.1);
    box-shadow: var(--shadow-xl);
    animation: slideUp var(--transition-normal);
    position: relative;
    z-index: 10001;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

.modal-body {
    flex: 1;
    overflow-y: auto;
    overflow-x: hidden;
    padding: var(--spacing-xl);
    min-height: 200px;
    max-height: calc(85vh - 140px); /* 85vh minus header and footer height */
    -webkit-overflow-scrolling: touch;
    scroll-behavior: smooth;
}

.modal-body::-webkit-scrollbar {
    width: 8px;
}

.modal-body::-webkit-scrollbar-track {
    background: rgba(255, 255, 255, 0.05);
    border-radius: 4px;
}

.modal-body::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.2);
    border-radius: 4px;
}

.modal-body::-webkit-scrollbar-thumb:hover {
    background: rgba(255, 255, 255, 0.3);
}

.modal-footer {
    padding: var(--spacing-lg) var(--spacing-xl);
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    background: var(--bg-card);
    flex-shrink: 0;
    z-index: 10;
    position: relative;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: var(--spacing-xl);
}

.modal-header h3 {
    color: var(--text-primary);
    margin: 0;
    font-size: 1.5rem;
}

.modal-close {
    padding: var(--spacing-sm);
    background: transparent;
    border: none;
    color: var(--text-muted);
    cursor: pointer;
    font-size: 1.2rem;
    transition: all var(--transition-normal);
    border-radius: var(--radius-sm);
    pointer-events: auto;
    z-index: 10002;
    position: relative;
}

.modal-close:hover {
    background: rgba(239, 68, 68, 0.1);
    color: #ef4444;
}

.form-group {
    margin-bottom: var(--spacing-lg);
}

.form-group label {
    display: block;
    color: var(--text-primary);
    margin-bottom: var(--spacing-sm);
    font-weight: 500;
    font-size: 0.95rem;
}

.required {
    color: #ef4444;
}

.form-hint {
    display: block;
    color: var(--text-muted);
    font-size: 0.8rem;
    margin-top: var(--spacing-xs);
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    padding: var(--spacing-md);
    background: var(--bg-secondary);
    border: 1px solid rgba(255, 255, 255, 0.05);
    border-radius: var(--radius-md);
    color: var(--text-primary);
    font-size: 0.95rem;
    font-family: 'Inter', sans-serif;
    transition: all var(--transition-normal);
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    outline: none;
    border-color: var(--accent-primary);
    box-shadow: 0 0 0 3px var(--accent-primary-light);
}

.form-group input:invalid {
    border-color: rgba(239, 68, 68, 0.5);
}

.form-group input[readonly] {
    background: var(--bg-secondary);
    color: var(--text-muted);
    cursor: not-allowed;
    opacity: 0.7;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: var(--spacing-lg);
}

.form-actions {
    display: flex !important;
    justify-content: flex-end;
    gap: var(--spacing-md);
    margin: 0;
    visibility: visible !important;
    opacity: 1 !important;
}

.form-actions .btn {
    padding: var(--spacing-md) var(--spacing-lg);
    border: none;
    border-radius: var(--radius-md);
    font-size: 0.95rem;
    font-weight: 600;
    cursor: pointer;
    transition: all var(--transition-normal);
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    gap: var(--spacing-xs);
    min-width: 120px;
    visibility: visible !important;
    opacity: 1 !important;
    z-index: 10;
    position: relative;
}

.form-actions .btn-primary {
    background: var(--accent-primary);
    color: white;
}

.form-actions .btn-primary:hover:not(:disabled) {
    background: #2563eb;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
}

.form-actions .btn-primary:disabled {
    opacity: 0.7;
    cursor: wait;
}

.form-actions .btn-secondary {
    background: var(--bg-tertiary);
    color: var(--text-primary);
    border: 1px solid rgba(255, 255, 255, 0.1);
}

.form-actions .btn-secondary:hover {
    background: var(--bg-hover);
}

.error-message {
    color: var(--status-danger);
    font-size: 0.875rem;
    margin-top: var(--spacing-xs);
    display: none;
}

.error-message.show {
    display: block;
}

.form-group input.error,
.form-group textarea.error {
    border-color: var(--status-danger) !important;
}

.view-content {
    color: var(--text-secondary);
}

.view-content .detail-row {
    display: flex;
    justify-content: space-between;
    padding: var(--spacing-md);
    border-bottom: 1px solid rgba(255, 255, 255, 0.05);
}

.view-content .detail-label {
    font-weight: 600;
    color: var(--text-primary);
}

@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

@keyframes slideUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@media (max-width: 768px) {
    .form-row {
        grid-template-columns: 1fr;
    }
    
    .pagination-wrapper {
        flex-direction: column;
        gap: var(--spacing-md);
    }
}
</style>

<script>
(function() {
    'use strict';
    
    const PatientsManager = {
        patients: <?php echo json_encode($allPatients); ?>,
        filteredPatients: [],
        currentPage: 1,
        rowsPerPage: 5, /* Reduced to show more rows in 320px height */
        initialized: false,
        originalValues: null, // Store original values for cancel functionality
        
        init: function() {
            if (this.initialized) return;
            this.initialized = true;
            
            this.filteredPatients = [...this.patients];
            this.setupEventDelegation();
            this.setupInputValidation();
            this.renderTable();
        },
        
        setupEventDelegation: function() {
            // Use event delegation on the container for all dynamic buttons
            const container = document.getElementById('patientsPage');
            if (!container) return;
            
            // Add Patient button
            container.addEventListener('click', (e) => {
                const target = e.target.closest('[data-action]');
                if (!target) return;
                
                const action = target.getAttribute('data-action');
                
                if (action === 'add-patient') {
                    e.preventDefault();
                    e.stopPropagation();
                    this.openModal('add');
                } else if (action === 'edit-patient') {
                    e.preventDefault();
                    e.stopPropagation();
                    const id = target.getAttribute('data-id');
                    this.openModal('edit', id);
                } else if (action === 'view-patient') {
                    e.preventDefault();
                    e.stopPropagation();
                    const id = target.getAttribute('data-id');
                    this.viewPatient(id);
                } else if (action === 'delete-patient') {
                    e.preventDefault();
                    e.stopPropagation();
                    const id = target.getAttribute('data-id');
                    this.deletePatient(id);
                } else if (action === 'close-modal') {
                    e.preventDefault();
                    e.stopPropagation();
                    const modalId = target.getAttribute('data-modal');
                    this.closeModal(modalId);
                }
            });
            
            // Search input (scoped to patients page to avoid ID collisions)
            const searchInput = container.querySelector('#searchInput') || document.getElementById('searchInput');
            if (searchInput) {
                searchInput.addEventListener('input', () => this.applySearch());
            }
            
            // Form submission
            const form = document.getElementById('patientForm');
            if (form) {
                form.addEventListener('submit', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    this.submitForm();
                });
            }
            
            // Cancel button
            const cancelBtn = document.getElementById('patientCancelBtn');
            if (cancelBtn) {
                cancelBtn.addEventListener('click', () => {
                    this.revertForm();
                    this.closeModal('patientModal');
                });
            }
            
            // Close button (X)
            const closeBtn = document.getElementById('patientModalClose');
            if (closeBtn) {
                closeBtn.addEventListener('click', () => {
                    this.revertForm();
                    this.closeModal('patientModal');
                });
            }
            
            // ESC key to close modal
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    const modal = document.getElementById('patientModal');
                    if (modal && modal.classList.contains('active')) {
                        this.revertForm();
                        this.closeModal('patientModal');
                    }
                }
            });
            
            // Lock body scroll when modal opens
            const observer = new MutationObserver((mutations) => {
                mutations.forEach((mutation) => {
                    if (mutation.type === 'attributes' && mutation.attributeName === 'class') {
                        const modal = document.getElementById('patientModal');
                        if (modal && modal.classList.contains('active')) {
                            document.body.style.overflow = 'hidden';
                        } else {
                            document.body.style.overflow = '';
                        }
                    }
                });
            });
            
            const patientModal = document.getElementById('patientModal');
            if (patientModal) {
                observer.observe(patientModal, { attributes: true });
            }
            
            // Pagination buttons (delegated)
            container.addEventListener('click', (e) => {
                if (e.target.classList.contains('pagination-btn')) {
                    e.preventDefault();
                    e.stopPropagation();
                    const page = parseInt(e.target.textContent);
                    if (page && page !== this.currentPage) {
                        this.currentPage = page;
                        this.renderTable();
                    }
                }
            });
            
            // Close modal on outside click
            document.querySelectorAll('.modal').forEach(modal => {
                modal.addEventListener('click', (e) => {
                    if (e.target === modal) {
                        this.closeModal(modal.id);
                    }
                });
            });
        },
        
        setupInputValidation: function() {
            // Real-time validation for numbers only
            const container = document.getElementById('patientsPage');
            if (!container) return;
            
            container.addEventListener('input', (e) => {
                if (e.target.id === 'phone' || e.target.id === 'ic_number') {
                    e.target.value = e.target.value.replace(/[^0-9]/g, '');
                }
            });
        },
        
        applySearch: function() {
            const container = document.getElementById('patientsPage');
            const searchTerm = ((container?.querySelector('#searchInput') || document.getElementById('searchInput'))?.value || '').trim().toLowerCase();
            
            this.filteredPatients = this.patients.filter(patient => {
                const name = (patient.name || '').toLowerCase();
                const ic = (patient.ic_number || '').toLowerCase();
                const phone = (patient.phone || '').toLowerCase();
                const disease = (patient.disease_type || '').toLowerCase();
                const medicine = (patient.medicine || '').toLowerCase();
                const pid = String(patient.id || '').toLowerCase();
                return name.includes(searchTerm) || ic.includes(searchTerm) || phone.includes(searchTerm) || disease.includes(searchTerm) || medicine.includes(searchTerm) || pid.includes(searchTerm);
            });
            
            this.currentPage = 1;
            this.renderTable();
        },
        
        renderTable: function() {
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
            
            // Update pagination
            this.updatePagination();
        },
        
        updatePagination: function() {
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
                paginationButtons.appendChild(btn);
            }
        },
        
        openModal: function(action, id = null) {
            const modal = document.getElementById('patientModal');
            const form = document.getElementById('patientForm');
            const title = document.getElementById('modalTitle');
            const saveBtnText = document.getElementById('saveBtnText');
            
            if (!modal || !form || !title) return;
            
            // Clear previous errors
            this.clearFormErrors();
            //add patient function
            if (action === 'add') {
                title.textContent = 'Add Patient';
                document.getElementById('formAction').value = 'add';
                document.getElementById('patientId').value = '';
                document.getElementById('patient_id_display').value = 'Auto-generated';
                if (saveBtnText) saveBtnText.textContent = 'Save';
                form.reset();
                // Set today's date as default
                const today = new Date().toISOString().split('T')[0];
                document.getElementById('registration_date').value = today;
                this.originalValues = null; // Clear original values for add mode
            } else {
                title.textContent = 'Edit Patient';
                document.getElementById('formAction').value = 'update';
                if (saveBtnText) saveBtnText.textContent = 'Save Changes';
                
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
                        
                        // Store original values for cancel functionality
                        this.originalValues = {
                            id: p.id || '',
                            patient_id_display: p.id || 'Auto-generated',
                            name: p.name || '',
                            phone: p.phone || '',
                            ic_number: p.ic_number || '',
                            disease_type: p.disease_type || '',
                            medicine: p.medicine || '',
                            registration_date: p.created_at ? new Date(p.created_at).toISOString().split('T')[0] : new Date().toISOString().split('T')[0]
                        };
                        
                        document.getElementById('patientId').value = this.originalValues.id;
                        document.getElementById('patient_id_display').value = this.originalValues.patient_id_display;
                        document.getElementById('name').value = this.originalValues.name;
                        document.getElementById('phone').value = this.originalValues.phone;
                        document.getElementById('ic_number').value = this.originalValues.ic_number;
                        document.getElementById('disease_type').value = this.originalValues.disease_type;
                        document.getElementById('medicine').value = this.originalValues.medicine;
                        document.getElementById('registration_date').value = this.originalValues.registration_date;
                    } else {
                        this.showNotification(data.message || 'Patient not found', 'error');
                    }
                })
                .catch(err => {
                    this.showNotification('Error loading patient data: ' + err.message, 'error');
                });
            }
            
            modal.classList.add('active');
            document.body.style.overflow = 'hidden'; // Lock body scroll
        },
        
        viewPatient: function(id) {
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
                                <span class="detail-label">Email:</span>
                                <span>${this.escapeHtml(p.email || 'N/A')}</span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Phone Number:</span>
                                <span>${this.escapeHtml(p.phone || 'N/A')}</span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">IC Number:</span>
                                <span>${this.escapeHtml(p.ic_number || 'N/A')}</span>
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
                    this.showNotification(data.message || 'Patient not found', 'error');
                }
            })
            .catch(err => {
                this.showNotification('Error loading patient: ' + err.message, 'error');
            });
        },
        
        clearFormErrors: function() {
            document.querySelectorAll('.error-message').forEach(el => {
                el.textContent = '';
                el.classList.remove('show');
            });
            document.querySelectorAll('.form-group input.error, .form-group textarea.error').forEach(el => {
                el.classList.remove('error');
            });
        },
        
        showFieldError: function(fieldId, message) {
            const field = document.getElementById(fieldId);
            const errorEl = document.getElementById('error_' + fieldId);
            if (field) field.classList.add('error');
            if (errorEl) {
                errorEl.textContent = message;
                errorEl.classList.add('show');
            }
        },
        
        revertForm: function() {
            if (!this.originalValues) return;
            document.getElementById('patientId').value = this.originalValues.id || '';
            document.getElementById('patient_id_display').value = this.originalValues.patient_id_display || 'Auto-generated';
            document.getElementById('name').value = this.originalValues.name || '';
            document.getElementById('phone').value = this.originalValues.phone || '';
            document.getElementById('ic_number').value = this.originalValues.ic_number || '';
            document.getElementById('disease_type').value = this.originalValues.disease_type || '';
            document.getElementById('medicine').value = this.originalValues.medicine || '';
            document.getElementById('registration_date').value = this.originalValues.registration_date || '';
            this.clearFormErrors();
        },
        
        closeModal: function(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.remove('active');
                // Reset form if it's the patient form
                if (modalId === 'patientModal') {
                    this.revertForm(); // Revert to original values
                    this.clearFormErrors();
                    this.originalValues = null; // Clear stored values
                }
            }
            // Restore body scroll
            document.body.style.overflow = '';
        },
        
        submitForm: function() {
            const form = document.getElementById('patientForm');
            if (!form) return;
            
            // Clear previous errors
            this.clearFormErrors();
            
            const formData = new FormData(form);
            
            // Client-side validation with inline error messages
            const name = formData.get('name')?.trim();
            const phone = formData.get('phone')?.trim();
            const ic_number = formData.get('ic_number')?.trim();
            
            let hasErrors = false;
            
            if (!name) {
                this.showFieldError('name', 'Name is required');
                hasErrors = true;
            }
            
            if (!ic_number) {
                this.showFieldError('ic_number', 'IC Number is required');
                hasErrors = true;
            } else if (!/^[0-9]+$/.test(ic_number)) {
                this.showFieldError('ic_number', 'IC Number must contain only numbers');
                hasErrors = true;
            }
            
            if (!phone) {
                this.showFieldError('phone', 'Phone Number is required');
                hasErrors = true;
            } else if (!/^[0-9]+$/.test(phone)) {
                this.showFieldError('phone', 'Phone Number must contain only numbers');
                hasErrors = true;
            }
            
            if (hasErrors) {
                return;
            }
            
            // Show loading state
            const saveBtn = document.getElementById('patientSaveBtn');
            const originalBtnText = saveBtn ? saveBtn.innerHTML : '';
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            }
            
            // Submit via fetch
            fetch('modules/patients.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    this.showNotification(data.message, 'success');
                    this.originalValues = null; // Clear stored values after successful save
                    this.closeModal('patientModal');
                    
                    // Refresh patient list
                    if (data.patient) {
                        // Add new patient to the list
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
                    this.showNotification(data.message, 'error');
                }
            })
            .catch(err => {
                this.showNotification('Error: ' + err.message, 'error');
            })
            .finally(() => {
                // Restore button state
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = originalBtnText;
                }
            });
        },
        
        deletePatient: function(id) {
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
                    this.showNotification(data.message, 'success');
                    // Remove from list
                    this.patients = this.patients.filter(p => p.id != id);
                    this.applySearch();
                } else {
                    this.showNotification(data.message, 'error');
                }
            })
            .catch(err => {
                this.showNotification('Error: ' + err.message, 'error');
            });
        },
        
        showNotification: function(message, type = 'success') {
            if (window.AdminSystem && window.AdminSystem.showNotification) {
                window.AdminSystem.showNotification(message, type);
            } else {
                alert(message);
            }
        },
        
        formatDate: function(dateStr) {
            if (!dateStr) return 'N/A';
            const date = new Date(dateStr);
            return date.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
        },
        
        escapeHtml: function(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        },
        
        refreshData: function() {
            // Reload patients from server
            fetch('modules/patients.php?refresh=1')
                .then(r => r.text())
                .then(html => {
                    // This would require server-side change to return JSON
                    // For now, just reload the page data
                    location.reload();
                })
                .catch(err => {
                    console.error('Error refreshing data:', err);
                });
        }
    };
    
    // Initialize function
    function initPatientsManager() {
        const container = document.getElementById('patientsPage');
        if (container && !PatientsManager.initialized) {
            PatientsManager.init();
            window.PatientsManager = PatientsManager; // Expose globally for debugging
        }
    }
    
    // Initialize immediately if container exists
    if (document.getElementById('patientsPage')) {
        initPatientsManager();
    }
    
    // Also listen for module loaded event
    document.addEventListener('moduleLoaded', (e) => {
        if (e.detail.module === 'patients') {
            setTimeout(initPatientsManager, 50);
        }
    });
    
    // Fallback: check periodically if container appears (for dynamic loading)
    const checkInterval = setInterval(() => {
        if (document.getElementById('patientsPage') && !PatientsManager.initialized) {
            initPatientsManager();
            clearInterval(checkInterval);
        }
    }, 200);
    
    // Clear interval after 5 seconds
    setTimeout(() => clearInterval(checkInterval), 5000);
})();
</script>

<?php $conn->close(); ?>
