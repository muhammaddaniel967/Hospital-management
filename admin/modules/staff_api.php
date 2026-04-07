<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

header('Content-Type: application/json');

$conn = getDBConnection();
$conn->set_charset('utf8mb4');

// Throw exceptions for SQL errors so we can return clean JSON (instead of blank pages)
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/**
 * Ensure staff table + required columns exist (non-breaking migration).
 * This fixes: Unknown column 'department' in 'field list'
 */
function ensureStaffSchema(mysqli $conn): void {
    // Create table if missing (minimal but complete set used by this module)
    $conn->query("CREATE TABLE IF NOT EXISTS staff (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        role VARCHAR(255) NOT NULL,
        department VARCHAR(100) NOT NULL DEFAULT 'General',
        email VARCHAR(255) NOT NULL UNIQUE,
        phone VARCHAR(50) NOT NULL,
        gender VARCHAR(20) DEFAULT NULL,
        ic_number VARCHAR(50) NOT NULL,
        address TEXT DEFAULT NULL,
        working_shift VARCHAR(50) DEFAULT NULL,
        join_date DATE DEFAULT NULL,
        status VARCHAR(50) DEFAULT 'Active',
        notes TEXT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");

    // Add/ensure department column exists (required by filters + form + queries)
    $col = $conn->query("SHOW COLUMNS FROM staff LIKE 'department'");
    if ($col && $col->num_rows === 0) {
        // Safe: add with default to avoid failing existing inserts
        $conn->query("ALTER TABLE staff ADD COLUMN department VARCHAR(100) NOT NULL DEFAULT 'General' AFTER role");
    }
}

try {
    ensureStaffSchema($conn);
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'data' => [],
        'message' => 'Database schema error (staff): ' . $e->getMessage()
    ]);
    $conn->close();
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    switch ($method) {
        case 'GET':
            handleGet($conn, $action);
            break;
        case 'POST':
            handlePost($conn, $action);
            break;
        default:
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Method not allowed']);
    }
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'data' => [],
        'message' => 'SQL error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'data' => [], 'message' => $e->getMessage()]);
} finally {
    $conn->close();
}

function handleGet($conn, $action) {
    if ($action === 'list') {
        $search = $_GET['search'] ?? '';
        $roleFilter = $_GET['role'] ?? '';
        $departmentFilter = $_GET['department'] ?? '';
        $statusFilter = $_GET['status'] ?? '';
        
        $where = [];
        $params = [];
        $types = '';
        
        // Search filter
        if (!empty($search)) {
            $where[] = "(name LIKE ? OR role LIKE ? OR department LIKE ? OR email LIKE ? OR phone LIKE ?)";
            $searchParam = "%$search%";
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $types .= 'sssss';
        }
        
        // Role filter
        if (!empty($roleFilter)) {
            $where[] = "role = ?";
            $params[] = $roleFilter;
            $types .= 's';
        }
        
        // Department filter
        if (!empty($departmentFilter)) {
            $where[] = "department = ?";
            $params[] = $departmentFilter;
            $types .= 's';
        }
        
        // Status filter
        if (!empty($statusFilter)) {
            $where[] = "status = ?";
            $params[] = $statusFilter;
            $types .= 's';
        }
        
        $sql = "SELECT id, name, role, department, email, phone, gender, ic_number, address, working_shift, join_date, status, notes, created_at, updated_at FROM staff";
        
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        
        $sql .= " ORDER BY name";
        
        if (!empty($params)) {
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
        } else {
            $result = $conn->query($sql);
        }
        
        $staff = [];
        while ($row = $result->fetch_assoc()) {
            $staff[] = $row;
        }
        
        // Get unique roles for filter
        $roles = $conn->query("SELECT DISTINCT role FROM staff WHERE role IS NOT NULL AND role != '' ORDER BY role");
        $roleList = [];
        while ($role = $roles->fetch_assoc()) {
            $roleList[] = $role['role'];
        }
        
        // Get unique departments for filter
        $departments = $conn->query("SELECT DISTINCT department FROM staff WHERE department IS NOT NULL AND department != '' ORDER BY department");
        $deptList = [];
        while ($dept = $departments->fetch_assoc()) {
            $deptList[] = $dept['department'];
        }
        
        echo json_encode([
            'success' => true,
            'data' => $staff,
            'message' => '',
            'roles' => $roleList,
            'departments' => $deptList
        ]);
        
    } elseif ($action === 'get') {
        $id = intval($_GET['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Invalid ID']);
            return;
        }
        
        $stmt = $conn->prepare("SELECT id, name, role, email, phone, status, created_at FROM staff WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $staff = $result->fetch_assoc();
        $stmt->close();
        
        if ($staff) {
            echo json_encode(['success' => true, 'data' => $staff, 'message' => '']);
        } else {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Staff not found']);
        }
    }
}

function handlePost($conn, $action) {
    if ($action === 'add' || $action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $role = trim($_POST['role'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $gender = trim($_POST['gender'] ?? '');
        $ic_number = trim($_POST['ic_number'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $working_shift = trim($_POST['working_shift'] ?? '');
        $join_date = trim($_POST['join_date'] ?? '') ?: null;
        $status = trim($_POST['status'] ?? 'Active');
        $notes = trim($_POST['notes'] ?? '');
        
        // Validation
        if (empty($name)) {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Full name is required']);
            return;
        }
        
        if (empty($role)) {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Role is required']);
            return;
        }
        
        if (empty($department)) {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Department is required']);
            return;
        }
        
        if (empty($email)) {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Email is required']);
            return;
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Invalid email format']);
            return;
        }
        
        if (empty($phone)) {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Phone number is required']);
            return;
        }
        
        if (empty($ic_number)) {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'IC Number / Staff Number is required']);
            return;
        }
        
        // Check email uniqueness (if updating, exclude current staff)
        $checkStmt = $conn->prepare("SELECT id FROM staff WHERE email = ? AND id != ?");
        $checkId = $action === 'update' ? $id : 0;
        $checkStmt->bind_param("si", $email, $checkId);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows > 0) {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Email already exists']);
            $checkStmt->close();
            return;
        }
        $checkStmt->close();
        
        if ($action === 'add') {
            $stmt = $conn->prepare("INSERT INTO staff (name, role, department, email, phone, gender, ic_number, address, working_shift, join_date, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssssssssss", $name, $role, $department, $email, $phone, $gender, $ic_number, $address, $working_shift, $join_date, $status, $notes);
        } else {
            if ($id <= 0) {
                echo json_encode(['success' => false, 'data' => [], 'message' => 'Invalid ID']);
                return;
            }
            $stmt = $conn->prepare("UPDATE staff SET name=?, role=?, department=?, email=?, phone=?, gender=?, ic_number=?, address=?, working_shift=?, join_date=?, status=?, notes=? WHERE id=?");
            $stmt->bind_param("ssssssssssssi", $name, $role, $department, $email, $phone, $gender, $ic_number, $address, $working_shift, $join_date, $status, $notes, $id);
        }
        
        if ($stmt->execute()) {
            $newId = $action === 'add' ? $conn->insert_id : $id;
            
            // Fetch the saved staff data to return
            $fetchStmt = $conn->prepare("SELECT id, name, role, department, email, phone, gender, ic_number, address, working_shift, join_date, status, notes, created_at, updated_at FROM staff WHERE id = ?");
            $fetchStmt->bind_param("i", $newId);
            $fetchStmt->execute();
            $result = $fetchStmt->get_result();
            $savedStaff = $result->fetch_assoc();
            $fetchStmt->close();
            
            echo json_encode([
                'success' => true, 
                'message' => 'Staff ' . ($action === 'add' ? 'added' : 'updated') . ' successfully', 
                'id' => $newId,
                'staff' => $savedStaff // Return saved staff data for table refresh
            ]);
        } else {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
        
    } elseif ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Invalid ID']);
            return;
        }
        
        $stmt = $conn->prepare("DELETE FROM staff WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'data' => [], 'message' => 'Staff deleted successfully']);
        } else {
            echo json_encode(['success' => false, 'data' => [], 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
    }
}
?>
