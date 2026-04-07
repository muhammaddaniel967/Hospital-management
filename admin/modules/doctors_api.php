<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

header('Content-Type: application/json');

$conn = getDBConnection();

// Ensure doctors table has all required columns
$columns = $conn->query("SHOW COLUMNS FROM doctors LIKE 'name'");
if (!$columns || $columns->num_rows == 0) {
    // Legacy column used across parts of the app; backfill from doctor_name.
    $conn->query("ALTER TABLE doctors ADD COLUMN name VARCHAR(255) NOT NULL DEFAULT ''");
    $colsDoctorName = $conn->query("SHOW COLUMNS FROM doctors LIKE 'doctor_name'");
    if ($colsDoctorName && $colsDoctorName->num_rows > 0) {
        $conn->query("UPDATE doctors SET name = doctor_name WHERE (name IS NULL OR name = '') AND doctor_name IS NOT NULL AND doctor_name != ''");
    }
}

$columns = $conn->query("SHOW COLUMNS FROM doctors LIKE 'doctor_name'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE doctors ADD COLUMN doctor_name VARCHAR(255) DEFAULT NULL AFTER id");
    // Migrate legacy `name` into `doctor_name`
    $conn->query("UPDATE doctors SET doctor_name = name WHERE (doctor_name IS NULL OR doctor_name = '') AND name IS NOT NULL AND name != ''");
}

$columns = $conn->query("SHOW COLUMNS FROM doctors LIKE 'specialty'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE doctors ADD COLUMN specialty VARCHAR(255) DEFAULT NULL");
    // Migrate legacy `specialization` into `specialty`
    $conn->query("UPDATE doctors SET specialty = specialization WHERE (specialty IS NULL OR specialty = '') AND specialization IS NOT NULL AND specialization != ''");
}

$columns = $conn->query("SHOW COLUMNS FROM doctors LIKE 'specialization'");
if ($columns->num_rows == 0) {
    // Legacy column used by older parts of the app; backfill from specialty.
    $conn->query("ALTER TABLE doctors ADD COLUMN specialization VARCHAR(255) DEFAULT NULL");
    $conn->query("UPDATE doctors SET specialization = specialty WHERE (specialization IS NULL OR specialization = '') AND specialty IS NOT NULL AND specialty != ''");
}

$columns = $conn->query("SHOW COLUMNS FROM doctors LIKE 'gender'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE doctors ADD COLUMN gender VARCHAR(10) DEFAULT NULL");
}
$columns = $conn->query("SHOW COLUMNS FROM doctors LIKE 'qualification'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE doctors ADD COLUMN qualification VARCHAR(255) DEFAULT NULL");
}
$columns = $conn->query("SHOW COLUMNS FROM doctors LIKE 'designation'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE doctors ADD COLUMN designation VARCHAR(255) DEFAULT NULL");
}
$columns = $conn->query("SHOW COLUMNS FROM doctors LIKE 'day_off'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE doctors ADD COLUMN day_off VARCHAR(20) DEFAULT NULL");
}
// Rename availability to status if needed
$columns = $conn->query("SHOW COLUMNS FROM doctors LIKE 'availability'");
if (!$columns || $columns->num_rows == 0) {
    // Some queries still use availability for backward compatibility.
    $conn->query("ALTER TABLE doctors ADD COLUMN availability VARCHAR(50) DEFAULT 'Available'");
    // If status already exists, map it into availability.
    $conn->query("UPDATE doctors SET availability = CASE WHEN status = 'Active' THEN 'Available' ELSE 'Unavailable' END");
}

$columns = $conn->query("SHOW COLUMNS FROM doctors LIKE 'status'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE doctors ADD COLUMN status VARCHAR(50) DEFAULT 'Active'");
    // Migrate existing availability to status
    $conn->query("UPDATE doctors SET status = CASE 
        WHEN availability = 'Available' THEN 'Active'
        ELSE 'Inactive'
    END WHERE status IS NULL OR status = ''");
}
// Add is_expert column if it doesn't exist
$columns = $conn->query("SHOW COLUMNS FROM doctors LIKE 'is_expert'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE doctors ADD COLUMN is_expert TINYINT(1) NOT NULL DEFAULT 0");
}
// Ensure users table has doctor_id for doctor account linking
$userCols = $conn->query("SHOW COLUMNS FROM users LIKE 'doctor_id'");
if ($userCols && $userCols->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD COLUMN doctor_id INT NULL AFTER role");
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
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} finally {
    $conn->close();
}

function handleGet($conn, $action) {
    if ($action === 'list') {
        $search = $_GET['search'] ?? '';
        $specialtyFilter = $_GET['specialty'] ?? '';
        $statusFilter = $_GET['status'] ?? '';
        
        $where = [];
        $params = [];
        $types = '';
        
        // Search filter
        if (!empty($search)) {
            $where[] = "(
                COALESCE(NULLIF(doctor_name, ''), NULLIF(name, '')) LIKE ?
                OR COALESCE(NULLIF(specialty, ''), NULLIF(specialization, '')) LIKE ?
                OR phone LIKE ?
                OR email LIKE ?
            )";
            $searchParam = "%$search%";
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $types .= 'ssss';
        }
        
        // Specialty filter
        if (!empty($specialtyFilter)) {
            $where[] = "COALESCE(NULLIF(specialty, ''), NULLIF(specialization, '')) = ?";
            $params[] = $specialtyFilter;
            $types .= 's';
        }
        
        // Status filter
        if (!empty($statusFilter)) {
            $where[] = "(status = ? OR (status IS NULL AND availability = ?))";
            $params[] = $statusFilter;
            if ($statusFilter === 'Active') {
                $params[] = 'Available';
            } elseif ($statusFilter === 'Inactive') {
                $params[] = 'Unavailable';
            } else {
                $params[] = 'Unavailable';
            }
            $types .= 'ss';
        }
        
        $sql = "SELECT id,
                       COALESCE(NULLIF(doctor_name, ''), NULLIF(name, '')) as name,
                       COALESCE(gender, '') as gender,
                       COALESCE(qualification, '') as qualification,
                       COALESCE(NULLIF(specialty, ''), NULLIF(specialization, '')) as specialization,
                       COALESCE(designation, '') as designation,
                       phone, email, 
                       COALESCE(day_off, '') as day_off,
                       COALESCE(status, CASE WHEN availability = 'Available' THEN 'Active' ELSE 'Inactive' END) as status,
                       COALESCE(is_expert, 0) as is_expert,
                       created_at
                FROM doctors";
        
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
        
        $doctors = [];
        while ($row = $result->fetch_assoc()) {
            $doctors[] = $row;
        }
        
        // Get unique specialties for filter
        $specialties = $conn->query("
            SELECT DISTINCT COALESCE(NULLIF(specialty, ''), NULLIF(specialization, '')) AS specialization
            FROM doctors
            WHERE COALESCE(NULLIF(specialty, ''), NULLIF(specialization, '')) IS NOT NULL
              AND COALESCE(NULLIF(specialty, ''), NULLIF(specialization, '')) != ''
            ORDER BY specialization
        ");
        $specialtyList = [];
        while ($spec = $specialties->fetch_assoc()) {
            $specialtyList[] = $spec['specialization'];
        }
        
        echo json_encode([
            'success' => true, 
            'data' => $doctors,
            'specialties' => $specialtyList
        ]);
        
    } elseif ($action === 'get') {
        $id = intval($_GET['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid ID']);
            return;
        }
        
        $stmt = $conn->prepare("SELECT id, 
                                       COALESCE(NULLIF(doctor_name, ''), NULLIF(name, '')) as name,
                                       COALESCE(gender, '') as gender,
                                       COALESCE(qualification, '') as qualification,
                                       COALESCE(NULLIF(specialty, ''), NULLIF(specialization, '')) as specialization,
                                       COALESCE(designation, '') as designation,
                                       phone, email, 
                                       COALESCE(day_off, '') as day_off,
                                       COALESCE(status, CASE WHEN availability = 'Available' THEN 'Active' ELSE 'Inactive' END) as status,
                                       COALESCE(is_expert, 0) as is_expert,
                                       created_at
                                FROM doctors WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $doctor = $result->fetch_assoc();
        $stmt->close();
        
        if ($doctor) {
            echo json_encode(['success' => true, 'data' => $doctor]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Doctor not found']);
        }
    }
}

function handlePost($conn, $action) {
    if ($action === 'add' || $action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        // Accept both new and legacy field names
        $name = trim(($_POST['doctor_name'] ?? $_POST['name'] ?? ''));
        $gender = trim($_POST['gender'] ?? '');
        $qualification = trim($_POST['qualification'] ?? '');
        $specialization = trim(($_POST['specialty'] ?? $_POST['specialization'] ?? ''));
        $designation = trim($_POST['designation'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $day_off = trim($_POST['day_off'] ?? '');
        $status = trim($_POST['status'] ?? 'Active');
        $is_expert = intval($_POST['is_expert'] ?? 0);
        
        // Validation
        if (empty($name)) {
            echo json_encode(['success' => false, 'message' => 'Doctor name is required']);
            return;
        }

        if (empty($qualification)) {
            echo json_encode(['success' => false, 'message' => 'Qualification is required']);
            return;
        }

        if (empty($specialization)) {
            echo json_encode(['success' => false, 'message' => 'Specialty is required']);
            return;
        }

        if (empty($designation)) {
            echo json_encode(['success' => false, 'message' => 'Designation is required']);
            return;
        }

        if (empty($phone)) {
            echo json_encode(['success' => false, 'message' => 'Phone is required']);
            return;
        }

        if (!preg_match('/^[0-9\\s\\-\\+\\(\\)]+$/', $phone) || strlen(preg_replace('/\\D/', '', $phone)) < 7) {
            echo json_encode(['success' => false, 'message' => 'Invalid phone number format']);
            return;
        }
        
        if (empty($email)) {
            echo json_encode(['success' => false, 'message' => 'Email is required']);
            return;
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Invalid email format']);
            return;
        }
        
        if ($status !== 'Active' && $status !== 'Inactive') {
            echo json_encode(['success' => false, 'message' => 'Invalid status']);
            return;
        }

        // Check email uniqueness (if updating, exclude current doctor)
        $checkStmt = $conn->prepare("SELECT id FROM doctors WHERE email = ? AND id != ?");
        $checkId = $action === 'update' ? $id : 0;
        $checkStmt->bind_param("si", $email, $checkId);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Email already exists']);
            $checkStmt->close();
            return;
        }
        $checkStmt->close();
        
        if ($action === 'add') {
            // Write to BOTH new and legacy columns for compatibility across the app
            $stmt = $conn->prepare("INSERT INTO doctors (doctor_name, name, gender, qualification, specialty, specialization, designation, phone, email, day_off, status, availability, is_expert) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $availability = ($status === 'Active') ? 'Available' : 'Unavailable';
            $stmt->bind_param("ssssssssssssi", $name, $name, $gender, $qualification, $specialization, $specialization, $designation, $phone, $email, $day_off, $status, $availability, $is_expert);
        } else {
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid ID']);
                return;
            }
            $stmt = $conn->prepare("UPDATE doctors SET doctor_name=?, name=?, gender=?, qualification=?, specialty=?, specialization=?, designation=?, phone=?, email=?, day_off=?, status=?, availability=?, is_expert=? WHERE id=?");
            $availability = ($status === 'Active') ? 'Available' : 'Unavailable';
            $stmt->bind_param("ssssssssssssii", $name, $name, $gender, $qualification, $specialization, $specialization, $designation, $phone, $email, $day_off, $status, $availability, $is_expert, $id);
        }
        
        if ($stmt->execute()) {
            $newId = $action === 'add' ? $conn->insert_id : $id;
            
            // Fetch the saved doctor data to return
            $fetchStmt = $conn->prepare("SELECT id,
                                               COALESCE(NULLIF(doctor_name, ''), NULLIF(name, '')) as name,
                                               COALESCE(gender, '') as gender,
                                               COALESCE(qualification, '') as qualification,
                                               COALESCE(NULLIF(specialty, ''), NULLIF(specialization, '')) as specialization,
                                               COALESCE(designation, '') as designation,
                                               phone, email, 
                                               COALESCE(day_off, '') as day_off,
                                               COALESCE(status, CASE WHEN availability = 'Available' THEN 'Active' ELSE 'Inactive' END) as status,
                                               COALESCE(is_expert, 0) as is_expert,
                                               created_at
                                        FROM doctors WHERE id = ?");
            $fetchStmt->bind_param("i", $newId);
            $fetchStmt->execute();
            $result = $fetchStmt->get_result();
            $savedDoctor = $result->fetch_assoc();
            $fetchStmt->close();
            
            echo json_encode([
                'success' => true, 
                'message' => 'Doctor ' . ($action === 'add' ? 'added' : 'updated') . ' successfully', 
                'id' => $newId,
                'patient' => $savedDoctor // Return saved doctor data for table refresh
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
        
    } elseif ($action === 'create_account') {
        $doctorId = intval($_POST['doctor_id'] ?? 0);
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($doctorId <= 0 || $email === '' || $password === '') {
            echo json_encode(['success' => false, 'message' => 'Doctor, email and password are required']);
            return;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Invalid email format']);
            return;
        }
        if (strlen($password) < 6) {
            echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters']);
            return;
        }

        // Ensure doctor exists
        $dStmt = $conn->prepare("SELECT id, COALESCE(NULLIF(doctor_name, ''), NULLIF(name, '')) AS name, phone FROM doctors WHERE id = ?");
        $dStmt->bind_param("i", $doctorId);
        $dStmt->execute();
        $dRes = $dStmt->get_result();
        $doctor = $dRes->fetch_assoc();
        $dStmt->close();
        if (!$doctor) {
            echo json_encode(['success' => false, 'message' => 'Doctor not found']);
            return;
        }

        // Check if email is used by another user
        $uStmt = $conn->prepare("SELECT id, role, doctor_id FROM users WHERE email = ?");
        $uStmt->bind_param("s", $email);
        $uStmt->execute();
        $uRes = $uStmt->get_result();
        $existing = $uRes->fetch_assoc();
        $uStmt->close();

        $hashed = password_hash($password, PASSWORD_DEFAULT);
        if ($existing) {
            // Update existing account to doctor role and link doctor_id
            $uid = intval($existing['id']);
            $name = $doctor['name'] ?: 'Doctor';
            $phone = $doctor['phone'] ?? null;
            $up = $conn->prepare("UPDATE users SET name = ?, phone = ?, password = ?, role = 'doctor', doctor_id = ? WHERE id = ?");
            $up->bind_param("sssii", $name, $phone, $hashed, $doctorId, $uid);
            $ok = $up->execute();
            $up->close();
            if ($ok) {
                echo json_encode(['success' => true, 'message' => 'Doctor account linked/updated successfully']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update account']);
            }
            return;
        }

        // Create new user account for doctor
        $name = $doctor['name'] ?: 'Doctor';
        $phone = $doctor['phone'] ?? null;
        $ins = $conn->prepare("INSERT INTO users (name, email, phone, password, role, doctor_id) VALUES (?, ?, ?, ?, 'doctor', ?)");
        $ins->bind_param("ssssi", $name, $email, $phone, $hashed, $doctorId);
        $ok = $ins->execute();
        $ins->close();
        if ($ok) {
            echo json_encode(['success' => true, 'message' => 'Doctor account created successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to create doctor account']);
        }
    } elseif ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid ID']);
            return;
        }
        
        $stmt = $conn->prepare("DELETE FROM doctors WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Doctor deleted successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
    }
}
?>
