<?php
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

$response = ['success' => false, 'data' => [], 'message' => ''];

try {
    $conn = getDBConnection();
    if (!$conn) {
        throw new Exception('Database connection failed');
    }

    // Ensure minimal schema for booking exists
    $required = [
        'patient_name' => "ALTER TABLE appointments ADD COLUMN patient_name VARCHAR(255) DEFAULT NULL AFTER patient_id",
        'patient_ic' => "ALTER TABLE appointments ADD COLUMN patient_ic VARCHAR(50) DEFAULT NULL AFTER patient_name",
        'patient_phone' => "ALTER TABLE appointments ADD COLUMN patient_phone VARCHAR(20) DEFAULT NULL AFTER patient_ic",
        'patient_email' => "ALTER TABLE appointments ADD COLUMN patient_email VARCHAR(255) DEFAULT NULL AFTER patient_phone",
        'department' => "ALTER TABLE appointments ADD COLUMN department VARCHAR(255) DEFAULT NULL AFTER doctor_id",
        'reason' => "ALTER TABLE appointments ADD COLUMN reason TEXT DEFAULT NULL",
        'queue_status' => "ALTER TABLE appointments ADD COLUMN queue_status VARCHAR(50) DEFAULT 'Waiting'",
        'status' => "ALTER TABLE appointments ADD COLUMN status VARCHAR(50) DEFAULT 'Pending'"
    ];
    foreach ($required as $col => $sql) {
        $chk = $conn->query("SHOW COLUMNS FROM appointments LIKE '{$col}'");
        if ($chk && $chk->num_rows === 0) {
            $conn->query($sql);
        }
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method !== 'POST') {
        throw new Exception('Invalid request');
    }

    $action = $_POST['action'] ?? 'book';
    if ($action !== 'book') {
        throw new Exception('Unknown action');
    }

    $patient_name  = trim($_POST['patient_name'] ?? '');
    $patient_ic    = trim($_POST['patient_ic'] ?? '');
    $patient_phone = trim($_POST['patient_phone'] ?? '');
    $patient_email = trim($_POST['patient_email'] ?? '');
    $doctor_id     = (int)($_POST['doctor_id'] ?? 0);
    $department    = trim($_POST['department'] ?? '');
    $appointment_date = trim($_POST['appointment_date'] ?? '');
    $appointment_time = trim($_POST['appointment_time'] ?? '');
    $reason        = trim($_POST['reason'] ?? '');

    if ($patient_name === '' || $patient_ic === '' || $patient_phone === '' || $appointment_date === '' || $appointment_time === '') {
        throw new Exception('Please fill all required fields');
    }

    $stmt = $conn->prepare("
        INSERT INTO appointments
        (patient_name, patient_ic, patient_phone, patient_email, doctor_id, department, appointment_date, appointment_time, reason, status, queue_status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', 'Waiting')
    ");
    $stmt->bind_param(
        "ssssissss",
        $patient_name, $patient_ic, $patient_phone, $patient_email,
        $doctor_id, $department, $appointment_date, $appointment_time, $reason
    );
    $stmt->execute();
    $newId = $stmt->insert_id;
    $stmt->close();

    $res = $conn->query("SELECT * FROM appointments WHERE id = " . (int)$newId);
    $row = $res ? $res->fetch_assoc() : null;

    $response['success'] = true;
    $response['data'] = $row ?: [];
    $response['message'] = 'Appointment requested. Awaiting approval.';
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    $response['success'] = false;
    $response['message'] = 'Database error: ' . $e->getMessage();
} catch (Exception $e) {
    http_response_code(400);
    $response['success'] = false;
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
*** End Patch
