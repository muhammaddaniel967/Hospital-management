<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
header('Content-Type: application/json');

$response = ['success' => false, 'data' => [], 'message' => ''];
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = getDBConnection();
    $conn->set_charset('utf8mb4');

    // Ensure minimal schema exists
    $needed = [
        'patient_name' => "ALTER TABLE appointments ADD COLUMN patient_name VARCHAR(255) DEFAULT NULL AFTER patient_id",
        'patient_ic' => "ALTER TABLE appointments ADD COLUMN patient_ic VARCHAR(50) DEFAULT NULL AFTER patient_name",
        'patient_phone' => "ALTER TABLE appointments ADD COLUMN patient_phone VARCHAR(20) DEFAULT NULL AFTER patient_ic",
        'patient_email' => "ALTER TABLE appointments ADD COLUMN patient_email VARCHAR(255) DEFAULT NULL AFTER patient_phone",
        'department' => "ALTER TABLE appointments ADD COLUMN department VARCHAR(255) DEFAULT NULL AFTER doctor_id",
        'reason' => "ALTER TABLE appointments ADD COLUMN reason TEXT DEFAULT NULL AFTER department",
        'queue_status' => "ALTER TABLE appointments ADD COLUMN queue_status VARCHAR(50) DEFAULT 'Waiting' AFTER status"
    ];
    foreach ($needed as $col => $sql) {
        $res = $conn->query("SHOW COLUMNS FROM appointments LIKE '{$col}'");
        if ($res && $res->num_rows === 0) {
            $conn->query($sql);
        }
    }

    // Read POST safely
    $name = trim($_POST['patient_name'] ?? '');
    $ic = trim($_POST['patient_ic'] ?? '');
    $phone = trim($_POST['patient_phone'] ?? '');
    $email = trim($_POST['patient_email'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $doctorId = intval($_POST['doctor_id'] ?? 0);
    $date = trim($_POST['appointment_date'] ?? '');
    $time = trim($_POST['appointment_time'] ?? '');
    $reason = trim($_POST['reason'] ?? '');

    $missing = [];
    if ($name === '') $missing[] = 'Patient Name';
    if ($ic === '') $missing[] = 'IC/Patient ID';
    if ($phone === '') $missing[] = 'Phone';
    if ($email === '') $missing[] = 'Email';
    if ($department === '') $missing[] = 'Department';
    if ($doctorId <= 0) $missing[] = 'Doctor';
    if ($date === '') $missing[] = 'Appointment Date';
    if ($time === '') $missing[] = 'Appointment Time';

    if (!empty($missing)) {
        $response['message'] = 'Please fill in required fields: ' . implode(', ', $missing);
        echo json_encode($response);
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $response['message'] = 'Please enter a valid email address.';
        echo json_encode($response);
        exit;
    }

    // Ensure selected doctor actually exists
    $docCheck = $conn->prepare("SELECT id FROM doctors WHERE id = ? LIMIT 1");
    $docCheck->bind_param("i", $doctorId);
    $docCheck->execute();
    $docRes = $docCheck->get_result();
    $docExists = $docRes && $docRes->num_rows > 0;
    $docCheck->close();
    if (!$docExists) {
        $response['message'] = 'Selected doctor is not available. Please choose another doctor.';
        echo json_encode($response);
        exit;
    }

    $status = 'Pending';
    $queueStatus = 'Waiting';
    $priority = 'Normal';

    // Determine patient_id to satisfy FK:
    // 1) If logged in, use session user id when available
    // 2) Else, reuse any existing patient user's id as placeholder for public booking
    // 3) If none found, return a clear error instructing to create at least one patient account
    $patientId = 0;
    if (isset($_SESSION) && (isset($_SESSION['user_id']) || isset($_SESSION['id']))) {
        $sid = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : intval($_SESSION['id']);
        if ($sid > 0) {
            $patientId = $sid;
        }
    }
    if ($patientId <= 0) {
        // Try to find any patient user
        try {
            $res = $conn->query("SELECT id FROM users WHERE (role='patient' OR role='Patient') ORDER BY id ASC LIMIT 1");
            if ($res && $res->num_rows > 0) {
                $rowU = $res->fetch_assoc();
                $patientId = intval($rowU['id'] ?? 0);
            }
        } catch (Throwable $e) {
            // ignore; will handle below
        }
    }
    if ($patientId <= 0) {
        $response['message'] = 'Online booking requires at least one patient account in users table to satisfy the patient_id foreign key. Please create a patient account or log in before booking.';
        echo json_encode($response);
        exit;
    }
    $stmt = $conn->prepare("INSERT INTO appointments
        (patient_name, patient_ic, patient_phone, patient_email, patient_id, doctor_id, department, appointment_date, appointment_time, reason, status, queue_status, priority, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param('ssssissssssss', $name, $ic, $phone, $email, $patientId, $doctorId, $department, $date, $time, $reason, $status, $queueStatus, $priority);
    $stmt->execute();
    $newId = $stmt->insert_id;
    $stmt->close();

    $row = null;
    $rs = $conn->query("SELECT a.*, a.patient_name, a.patient_ic FROM appointments a WHERE a.id=".(int)$newId);
    if ($rs && $rs->num_rows > 0) {
        $row = $rs->fetch_assoc();
    }

    $response['success'] = true;
    $response['data'] = $row ?: [];
    $response['message'] = 'Appointment request submitted. Awaiting approval.';
} catch (mysqli_sql_exception $e) {
    $response['message'] = 'Database error: ' . $e->getMessage();
} catch (Throwable $e) {
    $response['message'] = 'Server error: ' . $e->getMessage();
}

echo json_encode($response);
