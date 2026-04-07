<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
// Allow public read-only doctors list for online booking.
// Keep all other module operations admin-only.
$publicAction = isset($_GET['action']) ? $_GET['action'] : '';
if ($publicAction !== 'list_doctors') {
    requireAdmin();
}

// Enable errors inside this module so a blank panel always shows a reason
error_reporting(E_ALL);
ini_set('display_errors', 1);

$conn = getDBConnection();

// Collect debug messages so they can be printed in-page if something goes wrong
$appointmentsDebug = [];

// Lightweight public doctors list for online booking (returns JSON)
if (isset($_GET['action']) && $_GET['action'] === 'list_doctors') {
    header('Content-Type: application/json');
    try {
        // Ensure columns for robust name/specialization
        $conn->query("ALTER TABLE doctors ADD COLUMN IF NOT EXISTS doctor_name VARCHAR(255) NULL");
        $conn->query("ALTER TABLE doctors ADD COLUMN IF NOT EXISTS name VARCHAR(255) NULL");
        $conn->query("ALTER TABLE doctors ADD COLUMN IF NOT EXISTS specialty VARCHAR(255) NULL");
        $conn->query("ALTER TABLE doctors ADD COLUMN IF NOT EXISTS specialization VARCHAR(255) NULL");
        $conn->query("ALTER TABLE doctors ADD COLUMN IF NOT EXISTS day_off VARCHAR(255) NULL");
        $conn->query("ALTER TABLE doctors ADD COLUMN IF NOT EXISTS status VARCHAR(50) NULL");
        // Optional vacations table
        $conn->query("CREATE TABLE IF NOT EXISTS doctor_timeoff (
            id INT AUTO_INCREMENT PRIMARY KEY,
            doctor_id INT NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            reason VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX(doctor_id),
            INDEX(start_date),
            INDEX(end_date)
        )");
    } catch (Throwable $e) {
        // ignore if MySQL version doesn't support IF NOT EXISTS in ALTER
    }
    // Build COALESCE expressions
    $nameExpr = "COALESCE(NULLIF(doctor_name,''), NULLIF(name,''))";
    $specExpr = "COALESCE(NULLIF(specialty,''), NULLIF(specialization,''))";
    $rows = [];
    try {
        // Include status and day_off to allow server-side filtering
        $res = $conn->query("SELECT id, {$nameExpr} AS name, {$specExpr} AS specialization, COALESCE(status,'Active') AS status, COALESCE(day_off,'') AS day_off FROM doctors ORDER BY name ASC");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
        }
        // If date provided, filter out off-day/inactive and vacations
        $date = isset($_GET['date']) ? trim($_GET['date']) : '';
        if ($date !== '') {
            // Gather doctor ids that are on vacation for this date
            $vacationIds = [];
            try {
                $stmt = $conn->prepare("SELECT DISTINCT doctor_id FROM doctor_timeoff WHERE ? BETWEEN start_date AND end_date");
                $stmt->bind_param("s", $date);
                $stmt->execute();
                $vr = $stmt->get_result();
                while ($vr && ($row = $vr->fetch_assoc())) {
                    $vacationIds[(int)$row['doctor_id']] = true;
                }
                $stmt->close();
            } catch (Throwable $e) {
                // ignore vacations if table/query fails
            }
            // Compute weekday string (Sun, Mon, ...)
            $weekdayShort = date('D', strtotime($date)); // e.g., Mon
            $weekdayLong  = date('l', strtotime($date)); // e.g., Monday
            $rows = array_values(array_filter($rows, function($d) use ($weekdayShort, $weekdayLong, $vacationIds) {
                $inactive = strtolower((string)$d['status']) === 'inactive';
                $off = strtolower(trim((string)$d['day_off']));
                // Match tokens like "Sun", "Sunday", comma/space separated, case-insensitive
                $isOff = false;
                if ($off !== '') {
                    $pattern = '/(^|[\\s,|\\/\\-])(' . preg_quote(strtolower($weekdayShort), '/') . '|' . preg_quote(strtolower($weekdayLong), '/') . ')([\\s,|\\/\\-]|$)/i';
                    $isOff = (bool)preg_match($pattern, $off);
                }
                $onVacation = isset($vacationIds[(int)$d['id']]);
                return !$inactive && !$isOff && !$onVacation;
            }));
        }
        echo json_encode(['success' => true, 'data' => $rows, 'message' => '']);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'data' => [], 'message' => 'Failed to load doctors: ' . $e->getMessage()]);
    }
    exit;
}

/**
 * Ensure required appointment columns exist for save/update flow.
 * Older databases may not have all queue/contact fields yet.
 */
function ensureAppointmentSchema(mysqli $conn): void {
    $requiredColumns = [
        'patient_ic' => "ALTER TABLE appointments ADD COLUMN patient_ic VARCHAR(50) DEFAULT NULL AFTER patient_id",
        'patient_phone' => "ALTER TABLE appointments ADD COLUMN patient_phone VARCHAR(20) DEFAULT NULL AFTER patient_ic",
        'patient_email' => "ALTER TABLE appointments ADD COLUMN patient_email VARCHAR(255) DEFAULT NULL AFTER patient_phone",
        'department' => "ALTER TABLE appointments ADD COLUMN department VARCHAR(255) DEFAULT NULL AFTER doctor_id",
        'duration_minutes' => "ALTER TABLE appointments ADD COLUMN duration_minutes INT NOT NULL DEFAULT 15 AFTER appointment_time",
        'reason' => "ALTER TABLE appointments ADD COLUMN reason TEXT DEFAULT NULL AFTER duration_minutes",
        'queue_number' => "ALTER TABLE appointments ADD COLUMN queue_number INT DEFAULT NULL AFTER reason",
        'priority' => "ALTER TABLE appointments ADD COLUMN priority VARCHAR(20) NOT NULL DEFAULT 'Normal' AFTER queue_number",
        'queue_status' => "ALTER TABLE appointments ADD COLUMN queue_status VARCHAR(50) DEFAULT 'Waiting' AFTER priority",
        'estimated_start_time' => "ALTER TABLE appointments ADD COLUMN estimated_start_time DATETIME DEFAULT NULL AFTER queue_status",
        'estimated_wait_minutes' => "ALTER TABLE appointments ADD COLUMN estimated_wait_minutes INT NOT NULL DEFAULT 0 AFTER estimated_start_time",
        'emergency_flag' => "ALTER TABLE appointments ADD COLUMN emergency_flag TINYINT(1) NOT NULL DEFAULT 0 AFTER estimated_wait_minutes",
        'override_reason' => "ALTER TABLE appointments ADD COLUMN override_reason TEXT DEFAULT NULL AFTER emergency_flag"
    ];

    foreach ($requiredColumns as $col => $sql) {
        $res = $conn->query("SHOW COLUMNS FROM appointments LIKE '{$col}'");
        if ($res && $res->num_rows === 0) {
            $conn->query($sql);
        }
    }
}

ensureAppointmentSchema($conn);

/**
 * Fetch a single appointment (with joined patient/doctor info)
 */
function fetchAppointmentById(mysqli $conn, int $id): ?array {
    $hasDoctorName = false;
    $hasLegacyName = false;
    $hasSpecialty = false;
    $hasSpecialization = false;
    $cols = $conn->query("SHOW COLUMNS FROM doctors LIKE 'doctor_name'");
    $hasDoctorName = $cols && $cols->num_rows > 0;

    $cols = $conn->query("SHOW COLUMNS FROM doctors LIKE 'name'");
    $hasLegacyName = $cols && $cols->num_rows > 0;

    $cols = $conn->query("SHOW COLUMNS FROM doctors LIKE 'specialty'");
    $hasSpecialty = $cols && $cols->num_rows > 0;

    $cols = $conn->query("SHOW COLUMNS FROM doctors LIKE 'specialization'");
    $hasSpecialization = $cols && $cols->num_rows > 0;

    if ($hasDoctorName && $hasLegacyName) {
        $doctorNameExpr = "COALESCE(NULLIF(d.doctor_name, ''), NULLIF(d.name, ''))";
    } elseif ($hasDoctorName) {
        $doctorNameExpr = "NULLIF(d.doctor_name, '')";
    } elseif ($hasLegacyName) {
        $doctorNameExpr = "NULLIF(d.name, '')";
            } else {
        $doctorNameExpr = "NULL";
    }

    $specializationExpr = ($hasSpecialty && $hasSpecialization)
        ? "COALESCE(NULLIF(d.specialty, ''), NULLIF(d.specialization, ''))"
        : ($hasSpecialization ? "NULLIF(d.specialization, '')" : ($hasSpecialty ? "NULLIF(d.specialty, '')" : "NULL"));

    $stmt = $conn->prepare("
        SELECT a.*, u.name AS patient_name, u.email AS patient_email, {$doctorNameExpr} AS doctor_name,
               {$specializationExpr} AS specialization
        FROM appointments a
        LEFT JOIN users u ON a.patient_id = u.id
        LEFT JOIN doctors d ON a.doctor_id = d.id
        WHERE a.id = ?
        LIMIT 1
    ");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc() ?: null;
            $stmt->close();
    return $row;
}

/**
 * Recompute queue numbers and estimated waiting times for a given date.
 * Queue is ordered by:
 *   - emergency_flag DESC
 *   - priority (Emergency, Urgent, Normal)
 *   - appointment_time ASC
 */
function recomputeQueueForDate(mysqli $conn, string $appointment_date): void {
    // Fetch active appointments for that date
    $stmt = $conn->prepare("
        SELECT id, appointment_date, appointment_time, duration_minutes, emergency_flag, priority, status
        FROM appointments
        WHERE appointment_date = ?
          AND status NOT IN ('Cancelled', 'No Show')
        ORDER BY emergency_flag DESC,
                 FIELD(priority, 'Emergency', 'Urgent', 'Normal'),
                 appointment_time ASC, id ASC
    ");
    if (!$stmt) {
        return;
    }
    $stmt->bind_param("s", $appointment_date);
    $stmt->execute();
    $result = $stmt->get_result();

    $queueNumber = 1;
    $runningMinutes = 0;
    $now = new DateTime();

    while ($row = $result->fetch_assoc()) {
        $id = (int)$row['id'];
        $duration = (int)($row['duration_minutes'] ?? 15);
        if ($duration <= 0) {
            $duration = 15;
        }

        // Estimated start time based on queue position and duration
        $startDateTime = DateTime::createFromFormat('Y-m-d H:i:s', $appointment_date . ' ' . $row['appointment_time'] . ':00');
        if (!$startDateTime) {
            $startDateTime = new DateTime($appointment_date . ' ' . ($row['appointment_time'] ?? '00:00:00'));
        }

        // Push start time forward so that appointments never overlap within the queue
        if ($runningMinutes > 0) {
            $adjusted = clone $startDateTime;
            $adjusted->modify('+' . $runningMinutes . ' minutes');
            $startDateTime = $adjusted;
        }

        $waitMinutes = 0;
        if ($startDateTime > $now) {
            $diff = $now->diff($startDateTime);
            $waitMinutes = ($diff->days * 24 * 60) + ($diff->h * 60) + $diff->i;
        }

        $update = $conn->prepare("
            UPDATE appointments
            SET queue_number = ?, 
                estimated_start_time = ?, 
                estimated_wait_minutes = ?,
                queue_status = IF(queue_status IS NULL OR queue_status = '', 'Waiting', queue_status)
            WHERE id = ?
        ");
        if ($update) {
            $startStr = $startDateTime->format('Y-m-d H:i:s');
            $update->bind_param("isii", $queueNumber, $startStr, $waitMinutes, $id);
            $update->execute();
            $update->close();
        }

        $queueNumber++;
        $runningMinutes += $duration;
    }

    $stmt->close();
}

/**
 * Find overlapping appointments for a doctor on a given date.
 */
function findConflictingAppointments(
    mysqli $conn,
    int $doctor_id,
    string $appointment_date,
    string $appointment_time,
    int $duration_minutes,
    ?int $excludeId = null
): array {
    $conflicts = [];

    $stmt = $conn->prepare("
        SELECT id, appointment_time, duration_minutes, status, priority, emergency_flag
        FROM appointments
        WHERE doctor_id = ?
          AND appointment_date = ?
          AND status NOT IN ('Cancelled', 'No Show')
          " . ($excludeId ? "AND id <> ?" : "") . "
    ");
    if (!$stmt) {
        return $conflicts;
    }

    if ($excludeId) {
        $stmt->bind_param("isi", $doctor_id, $appointment_date, $excludeId);
        } else {
        $stmt->bind_param("is", $doctor_id, $appointment_date);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $newStart = new DateTime($appointment_date . ' ' . $appointment_time);
    $newEnd = clone $newStart;
    $newEnd->modify('+' . $duration_minutes . ' minutes');

    while ($row = $result->fetch_assoc()) {
        $existingStart = new DateTime($appointment_date . ' ' . $row['appointment_time']);
        $existingDuration = (int)($row['duration_minutes'] ?? 15);
        if ($existingDuration <= 0) {
            $existingDuration = 15;
        }
        $existingEnd = clone $existingStart;
        $existingEnd->modify('+' . $existingDuration . ' minutes');

        // Overlap if start < otherEnd and end > otherStart
        if ($newStart < $existingEnd && $newEnd > $existingStart) {
            $conflicts[] = $row;
        }
    }

    $stmt->close();
    return $conflicts;
}

/**
 * Suggest the next available slot and alternative doctors with lower workload.
 */
function buildSchedulingSuggestions(
    mysqli $conn,
    int $doctor_id,
    string $appointment_date,
    string $appointment_time,
    int $duration_minutes
): array {
    $suggestions = [
        'next_available_slot' => null,
        'alternative_doctors' => []
    ];

    // Suggest next available time slot for the same doctor
    $probe = new DateTime($appointment_date . ' ' . $appointment_time);
    $maxProbe = clone $probe;
    $maxProbe->modify('+8 hours');

    while ($probe < $maxProbe) {
        $probeTime = $probe->format('H:i:s');
        $conflicts = findConflictingAppointments($conn, $doctor_id, $appointment_date, $probeTime, $duration_minutes, null);
        if (empty($conflicts)) {
            $suggestions['next_available_slot'] = [
                'date' => $appointment_date,
                'time' => $probe->format('H:i')
            ];
            break;
        }
        $probe->modify('+15 minutes');
    }

    // Suggest doctors with fewer appointments that day
    $hasDoctorName = false;
    $hasLegacyName = false;
    $hasSpecialty = false;
    $hasSpecialization = false;
    $cols = $conn->query("SHOW COLUMNS FROM doctors LIKE 'doctor_name'");
    $hasDoctorName = $cols && $cols->num_rows > 0;

    $cols = $conn->query("SHOW COLUMNS FROM doctors LIKE 'name'");
    $hasLegacyName = $cols && $cols->num_rows > 0;
    $cols = $conn->query("SHOW COLUMNS FROM doctors LIKE 'specialty'");
    $hasSpecialty = $cols && $cols->num_rows > 0;
    $cols = $conn->query("SHOW COLUMNS FROM doctors LIKE 'specialization'");
    $hasSpecialization = $cols && $cols->num_rows > 0;

    if ($hasDoctorName && $hasLegacyName) {
        $doctorNameExpr = "COALESCE(NULLIF(d.doctor_name, ''), NULLIF(d.name, ''))";
    } elseif ($hasDoctorName) {
        $doctorNameExpr = "NULLIF(d.doctor_name, '')";
    } elseif ($hasLegacyName) {
        $doctorNameExpr = "NULLIF(d.name, '')";
    } else {
        $doctorNameExpr = "NULL";
    }

    $specializationExpr = ($hasSpecialty && $hasSpecialization)
        ? "COALESCE(NULLIF(d.specialty, ''), NULLIF(d.specialization, ''))"
        : ($hasSpecialization ? "NULLIF(d.specialization, '')" : ($hasSpecialty ? "NULLIF(d.specialty, '')" : "NULL"));

    $sql = "
        SELECT d.id, {$doctorNameExpr} AS name, {$specializationExpr} AS specialization, COUNT(a.id) AS appt_count
        FROM doctors d
        LEFT JOIN appointments a 
          ON a.doctor_id = d.id 
         AND a.appointment_date = ?
         AND a.status NOT IN ('Cancelled', 'No Show')
        GROUP BY d.id
        ORDER BY appt_count ASC, name ASC
        LIMIT 3
    ";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("s", $appointment_date);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            if ((int)$row['id'] === $doctor_id) {
                continue;
            }
            $suggestions['alternative_doctors'][] = $row;
        }
        $stmt->close();
    }

    return $suggestions;
}

// Handle CRUD & queue/status operations via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    // Avoid HTML warnings breaking JSON responses for fetch calls.
    ini_set('display_errors', 0);
    $action = $_POST['action'] ?? '';
    $response = ['success' => false, 'message' => ''];

    try {
    if ($action === 'add' || $action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $patient_id = intval($_POST['patient_id'] ?? 0);
        $doctor_id = intval($_POST['doctor_id'] ?? 0);
        $appointment_date = trim($_POST['appointment_date'] ?? '');
        $appointment_time = trim($_POST['appointment_time'] ?? '');
        $status = trim($_POST['status'] ?? 'Pending');
        $notes = trim($_POST['notes'] ?? '');

        $patient_ic = trim($_POST['patient_ic'] ?? '');
        $patient_phone = trim($_POST['patient_phone'] ?? '');
        $patient_email = trim($_POST['patient_email'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $duration_minutes = intval($_POST['duration_minutes'] ?? 15);
        if ($duration_minutes <= 0) {
            $duration_minutes = 15;
        }
        $reason = trim($_POST['reason'] ?? '');
        $priority = trim($_POST['priority'] ?? 'Normal');
        $queue_status = trim($_POST['queue_status'] ?? 'Waiting');
        $emergency_flag = isset($_POST['emergency_flag']) && $_POST['emergency_flag'] == '1' ? 1 : 0;
        $override_reason = trim($_POST['override_reason'] ?? '');

        if (!$patient_id || !$doctor_id || !$appointment_date || !$appointment_time) {
            echo json_encode(['success' => false, 'message' => 'Please fill in all required fields']);
            exit();
        }

        // Prevent overlapping appointments unless emergency override
        if (!$emergency_flag) {
            $conflicts = findConflictingAppointments($conn, $doctor_id, $appointment_date, $appointment_time, $duration_minutes, $action === 'update' ? $id : null);
            if (!empty($conflicts)) {
                $suggestions = buildSchedulingSuggestions($conn, $doctor_id, $appointment_date, $appointment_time, $duration_minutes);
                echo json_encode([
                    'success' => false,
                    'message' => 'The selected doctor is not available at this time.',
                    'conflicts' => $conflicts,
                    'suggestions' => $suggestions
                ]);
                exit();
            }
        }

        if ($action === 'add') {
            $stmt = $conn->prepare("
                INSERT INTO appointments
                    (patient_id, doctor_id, appointment_date, appointment_time, status, notes,
                     patient_ic, patient_phone, patient_email, department,
                     duration_minutes, reason, queue_number, priority, queue_status,
                     estimated_start_time, estimated_wait_minutes, emergency_flag, override_reason)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, NULL, 0, ?, ?)
            ");
            if (!$stmt) {
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                exit();
            }
            $stmt->bind_param(
                "iissssssssisssis",
                $patient_id,
                $doctor_id,
                $appointment_date,
                $appointment_time,
                $status,
                $notes,
                $patient_ic,
                $patient_phone,
                $patient_email,
                $department,
                $duration_minutes,
                $reason,
                $priority,
                $queue_status,
                $emergency_flag,
                $override_reason
            );
        } else { // update
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid appointment ID']);
                exit();
            }
            $stmt = $conn->prepare("
                UPDATE appointments
                SET patient_id = ?, doctor_id = ?, appointment_date = ?, appointment_time = ?,
                    status = ?, notes = ?, patient_ic = ?, patient_phone = ?, patient_email = ?,
                    department = ?, duration_minutes = ?, reason = ?, priority = ?, queue_status = ?,
                    emergency_flag = ?, override_reason = ?
                WHERE id = ?
            ");
            if (!$stmt) {
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                exit();
            }
            $stmt->bind_param(
                "iissssssssisssisi",
                $patient_id,
                $doctor_id,
                $appointment_date,
                $appointment_time,
                $status,
                $notes,
                $patient_ic,
                $patient_phone,
                $patient_email,
                $department,
                $duration_minutes,
                $reason,
                $priority,
                $queue_status,
                $emergency_flag,
                $override_reason,
                $id
            );
        }

            if ($stmt->execute()) {
            $newId = $action === 'add' ? $conn->insert_id : $id;
            // Recompute queue for that date
            recomputeQueueForDate($conn, $appointment_date);

            $saved = fetchAppointmentById($conn, $newId);
            echo json_encode([
                'success' => true,
                'message' => 'Appointment ' . ($action === 'add' ? 'added' : 'updated') . ' successfully',
                'appointment' => $saved
            ]);
            } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
            }
            $stmt->close();
        exit();
    } elseif ($action === 'cancel') {
        $id = intval($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $conn->prepare("UPDATE appointments SET status='Cancelled', queue_status='Missed' WHERE id=?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                // Recompute queue for that date
                $dateRes = $conn->query("SELECT appointment_date FROM appointments WHERE id=" . (int)$id);
                if ($dateRow = $dateRes->fetch_assoc()) {
                    recomputeQueueForDate($conn, $dateRow['appointment_date']);
                }
                $response['success'] = true;
                $response['message'] = 'Appointment cancelled successfully';
            } else {
                $response['message'] = 'Error cancelling appointment: ' . $stmt->error;
            }
            $stmt->close();
        }
    } elseif ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        if ($id) {
            // Get date before deleting so we can recompute queue
            $dateRes = $conn->query("SELECT appointment_date FROM appointments WHERE id=" . (int)$id);
            $aptDate = null;
            if ($dateRes && $dateRes->num_rows > 0) {
                $row = $dateRes->fetch_assoc();
                $aptDate = $row['appointment_date'];
            }

            $stmt = $conn->prepare("DELETE FROM appointments WHERE id=?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                if ($aptDate) {
                    recomputeQueueForDate($conn, $aptDate);
                }
                $response['success'] = true;
                $response['message'] = 'Appointment deleted successfully';
            } else {
                $response['message'] = 'Error deleting appointment: ' . $stmt->error;
            }
            $stmt->close();
        }
    } elseif ($action === 'update_status') {
        // Quick status / queue status update from cards
        $id = intval($_POST['id'] ?? 0);
        $status = trim($_POST['status'] ?? '');
        $queue_status = trim($_POST['queue_status'] ?? '');
        if ($id && ($status || $queue_status)) {
            $fields = [];
            $types = '';
            $values = [];
            if ($status) {
                $fields[] = "status=?";
                $types .= "s";
                $values[] = $status;
            }
            if ($queue_status) {
                $fields[] = "queue_status=?";
                $types .= "s";
                $values[] = $queue_status;
            }
            $types .= "i";
            $values[] = $id;

            $sql = "UPDATE appointments SET " . implode(',', $fields) . " WHERE id=?";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param($types, ...$values);
                if ($stmt->execute()) {
                    // Recompute queue if not completed/cancelled
                    $dateRes = $conn->query("SELECT appointment_date FROM appointments WHERE id=" . (int)$id);
                    if ($dateRes && $dateRes->num_rows > 0) {
                        $row = $dateRes->fetch_assoc();
                        recomputeQueueForDate($conn, $row['appointment_date']);
                    }
                    $response['success'] = true;
                    $response['message'] = 'Appointment status updated';
                    $response['appointment'] = fetchAppointmentById($conn, $id);
                } else {
                    $response['message'] = 'Database error: ' . $stmt->error;
                }
                $stmt->close();
            } else {
                $response['message'] = 'Database error: ' . $conn->error;
            }
        } else {
            $response['message'] = 'Invalid status update request';
        }
    } elseif ($action === 'list_doctor_documents') {
        $appointmentId = intval($_POST['appointment_id'] ?? 0);
        if ($appointmentId <= 0) {
            $response['message'] = 'Invalid appointment ID';
        } else {
            try {
                // Ensure table exists (same schema used by doctor/modules/reports.php)
                $conn->query("CREATE TABLE IF NOT EXISTS doctor_reports (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    doctor_id INT NOT NULL,
                    doctor_name VARCHAR(255) DEFAULT NULL,
                    appointment_id INT DEFAULT NULL,
                    patient_name VARCHAR(255) NOT NULL,
                    patient_ic VARCHAR(100) DEFAULT NULL,
                    subject VARCHAR(255) NOT NULL,
                    message TEXT DEFAULT NULL,
                    file_path VARCHAR(500) DEFAULT NULL,
                    status VARCHAR(50) NOT NULL DEFAULT 'Pending',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_doctor_reports_doctor (doctor_id),
                    INDEX idx_doctor_reports_appointment (appointment_id)
                )");
            } catch (Throwable $e) {
                // Continue; select will return error message below if needed
            }

            $stmt = $conn->prepare("
                SELECT id, doctor_id, doctor_name, appointment_id, patient_name, patient_ic, subject, message, file_path, status, created_at
                FROM doctor_reports
                WHERE appointment_id = ?
                ORDER BY created_at DESC, id DESC
            ");
            if ($stmt) {
                $stmt->bind_param("i", $appointmentId);
                if ($stmt->execute()) {
                    $rows = [];
                    $res = $stmt->get_result();
                    while ($res && ($r = $res->fetch_assoc())) {
                        $rows[] = $r;
                    }
                    $response['success'] = true;
                    $response['data'] = $rows;
                    $response['message'] = '';
                } else {
                    $response['message'] = 'Database error: ' . $stmt->error;
                }
                $stmt->close();
            } else {
                $response['message'] = 'Database error: ' . $conn->error;
            }
        }
    }
    
    echo json_encode($response);
    exit();
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Server error: ' . $e->getMessage()
        ]);
    exit();
    }
}

// Get all appointments (including extended queue and contact fields)
// Build doctor display SQL safely (some schemas have `doctor_name`, others have legacy `name`).
function columnExists(mysqli $conn, string $table, string $column): bool {
    $column = $conn->real_escape_string($column);
    $table = $conn->real_escape_string($table);
    $res = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    return $res && $res->num_rows > 0;
}

$hasDoctorName = columnExists($conn, 'doctors', 'doctor_name');
$hasLegacyName = columnExists($conn, 'doctors', 'name');
$hasSpecialty = columnExists($conn, 'doctors', 'specialty');
$hasSpecialization = columnExists($conn, 'doctors', 'specialization');

// Ensure expected columns exist to keep queries stable across environments.
if (!$hasDoctorName) {
    $conn->query("ALTER TABLE doctors ADD COLUMN doctor_name VARCHAR(255) NULL AFTER id");
    // Only migrate from legacy `name` if it exists.
    if ($hasLegacyName) {
        $conn->query("UPDATE doctors SET doctor_name = name WHERE name IS NOT NULL AND name != ''");
    }
}
if (!$hasSpecialty) {
    $conn->query("ALTER TABLE doctors ADD COLUMN specialty VARCHAR(255) DEFAULT NULL");
}
if (!$hasSpecialization) {
    $conn->query("ALTER TABLE doctors ADD COLUMN specialization VARCHAR(255) DEFAULT NULL");
}

$doctorNameExpr = $hasLegacyName
    ? "COALESCE(NULLIF(d.doctor_name, ''), NULLIF(d.name, ''))"
    : "NULLIF(d.doctor_name, '')";

$specializationExpr = ($hasSpecialty && $hasSpecialization)
    ? "COALESCE(NULLIF(d.specialty, ''), NULLIF(d.specialization, ''))"
    : (($hasSpecialty)
        ? "NULLIF(d.specialty, '')"
        : "NULLIF(d.specialization, '')");

$appointmentsQuery = "SELECT a.*, u.name as patient_name, u.email as patient_email,
                             {$doctorNameExpr} as doctor_name,
                             {$specializationExpr} as specialization
                      FROM appointments a 
                      LEFT JOIN users u ON a.patient_id = u.id 
                      LEFT JOIN doctors d ON a.doctor_id = d.id
                      ORDER BY a.appointment_date DESC, a.appointment_time DESC";

try {
$appointmentsResult = $conn->query($appointmentsQuery);
    if (!$appointmentsResult) {
        $appointmentsDebug[] = 'Appointments query failed: ' . htmlspecialchars($conn->error);
        $allAppointments = [];
    } else {
$allAppointments = [];
while ($row = $appointmentsResult->fetch_assoc()) {
    $allAppointments[] = $row;
        }
    }
} catch (Throwable $e) {
    $appointmentsDebug[] = 'Exception querying appointments: ' . htmlspecialchars($e->getMessage());
    $allAppointments = [];
}

// Get patients and doctors for dropdowns
// `doctors` may differ between environments; build the dropdown query without referencing missing columns.
$patients = $conn->query("SELECT id, name, email FROM users WHERE role = 'patient' ORDER BY name");
$doctorNameSelectExpr = $hasLegacyName
    ? "COALESCE(NULLIF(doctor_name, ''), NULLIF(name, ''))"
    : "NULLIF(doctor_name, '')";

$specializationSelectExpr = ($hasSpecialty && $hasSpecialization)
    ? "COALESCE(NULLIF(specialty, ''), NULLIF(specialization, ''))"
    : (($hasSpecialty)
        ? "NULLIF(specialty, '')"
        : "NULLIF(specialization, '')");

$doctors = $conn->query("
    SELECT
        id,
        {$doctorNameSelectExpr} AS name,
        {$specializationSelectExpr} AS specialization
    FROM doctors
    ORDER BY doctor_name
");
?>
<div id="appointmentsPage" class="appointments-container">
    <!-- Header with Quick Actions -->
    <div class="appointments-header">
        <div class="header-left">
            <h2><i class="fas fa-calendar-check"></i> Appointments Management</h2>
            <p>Smart scheduling, live queue tracking, and doctor workload balancing</p>
        </div>
        <div class="header-actions">
            <button type="button" class="btn btn-primary" data-action="add-appointment">
                <i class="fas fa-plus"></i> New Appointment
            </button>
            <button type="button" class="btn" id="btnOnlineAppointments" title="Show online bookings (Pending)">
                <i class="fas fa-globe"></i> Appointments Online
            </button>
        </div>
    </div>

    <!-- View Toggle -->
    <div class="view-toggle">
        <button type="button" class="view-btn active" data-view="list">
            <i class="fas fa-list"></i> List View
        </button>
        <button type="button" class="view-btn" data-view="calendar">
            <i class="fas fa-calendar-alt"></i> Calendar View
        </button>
    </div>

    <!-- List View -->
    <div id="listView" class="view-content active">
        <!-- Search and Filters -->
        <div class="filters-bar">
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" id="searchInput" placeholder="Search by patient, IC, doctor, department, or date...">
            </div>
            <select id="statusFilter" class="filter-select">
                <option value="">All Status</option>
                <option value="Pending">Pending</option>
                <option value="Confirmed">Confirmed</option>
                <option value="Checked-In">Checked-In</option>
                <option value="Waiting">Waiting</option>
                <option value="Called">Called</option>
                <option value="In Consultation">In Consultation</option>
                <option value="Completed">Completed</option>
                <option value="Cancelled">Cancelled</option>
                <option value="No Show">No Show</option>
            </select>
            <select id="dateFilter" class="filter-select">
                <option value="">All Dates</option>
                <option value="today">Today</option>
                <option value="week">This Week</option>
                <option value="month">This Month</option>
                <option value="upcoming">Upcoming</option>
                <option value="past">Past</option>
            </select>
            <select id="sortSelect" class="filter-select">
                <option value="date-desc">Date (Newest)</option>
                <option value="date-asc">Date (Oldest)</option>
                <option value="patient-asc">Patient (A-Z)</option>
                <option value="doctor-asc">Doctor (A-Z)</option>
            </select>
        </div>

        <!-- Appointments Table -->
        <div class="table-wrapper">
            <table id="appointmentsTable">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Patient</th>
                        <th>IC Number</th>
                        <th>Doctor</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="appointmentsTableBody">
                    <!-- Populated by JavaScript -->
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="pagination-wrapper">
            <div class="pagination-info">
                Showing <span id="showingFrom">0</span> - <span id="showingTo">0</span> of <span id="totalAppointments">0</span> appointments
            </div>
            <div class="pagination-controls">
                <select id="rowsPerPage" class="rows-select">
                    <option value="10">10 per page</option>
                    <option value="20" selected>20 per page</option>
                    <option value="50">50 per page</option>
                    <option value="100">100 per page</option>
                </select>
                <div id="paginationButtons" class="pagination-buttons"></div>
            </div>
        </div>
    </div>

    <!-- Calendar View -->
    <div id="calendarView" class="view-content">
        <div class="calendar-container">
            <div class="calendar-header">
                <button type="button" class="calendar-nav" id="prevMonth">
                    <i class="fas fa-chevron-left"></i>
                </button>
                <h3 id="calendarMonthYear"></h3>
                <div class="calendar-month-stats"><span id="calendarMonthCount">0</span> appointments</div>
                <button type="button" class="calendar-nav" id="nextMonth">
                    <i class="fas fa-chevron-right"></i>
                </button>
            </div>
            <div id="calendarGrid" class="calendar-grid"></div>
        </div>
        <div id="calendarEvents" class="calendar-events">
            <h4>Appointments for <span id="selectedDate"></span></h4>
            <div id="selectedDateAppointments"></div>
        </div>
    </div>
    <?php if (!empty($appointmentsDebug)): ?>
        <div style="margin-top: 1rem; padding: 0.75rem 1rem; border-radius: 8px; background: rgba(248, 113, 113, 0.12); border: 1px solid rgba(248, 113, 113, 0.6); color: #fecaca; font-size: 0.8rem;">
            <strong>Appointments debug:</strong>
            <ul style="margin: 0.5rem 0 0 1rem; padding: 0;">
                <?php foreach ($appointmentsDebug as $msg): ?>
                    <li><?php echo $msg; ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>

<!-- Add/Edit Appointment Modal -->
<div id="appointmentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="modalTitle">Add Appointment</h3>
            <button type="button" class="modal-close" data-action="close-modal" data-modal="appointmentModal">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="appointmentForm" data-form-type="appointment">
            <input type="hidden" name="ajax" value="1">
            <input type="hidden" name="action" id="formAction" value="add">
            <input type="hidden" name="id" id="appointmentId">
            
            <div class="form-group">
                <label for="patient_id">Patient <span class="required">*</span></label>
                <select name="patient_id" id="patient_id" required>
                    <option value="">Select Patient</option>
                    <?php 
                    $patients->data_seek(0);
                    while ($p = $patients->fetch_assoc()): ?>
                        <option value="<?php echo $p['id']; ?>">
                            <?php echo htmlspecialchars($p['name'] . ' (' . $p['email'] . ')'); ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="doctor_id">Doctor <span class="required">*</span></label>
                <select name="doctor_id" id="doctor_id" required>
                    <option value="">Select Doctor</option>
                    <?php 
                    $doctors->data_seek(0);
                    while ($d = $doctors->fetch_assoc()): ?>
                        <option value="<?php echo $d['id']; ?>">
                            <?php echo htmlspecialchars($d['name'] . ' - ' . $d['specialization']); ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="appointment_date">Date <span class="required">*</span></label>
                    <input type="date" name="appointment_date" id="appointment_date" required>
                </div>
                <div class="form-group">
                    <label for="appointment_time">Time <span class="required">*</span></label>
                    <input type="time" name="appointment_time" id="appointment_time" required>
                </div>
            </div>
            
            <div class="form-row">
            <div class="form-group">
                    <label for="duration_minutes">Appointment Duration (minutes) <span class="required">*</span></label>
                    <select name="duration_minutes" id="duration_minutes" required>
                        <option value="15">15 minutes</option>
                        <option value="30">30 minutes</option>
                        <option value="45">45 minutes</option>
                        <option value="60">60 minutes</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="priority">Priority Level <span class="required">*</span></label>
                    <select name="priority" id="priority" required>
                        <option value="Normal">Normal</option>
                        <option value="Urgent">Urgent</option>
                        <option value="Emergency">Emergency</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="patient_ic">Patient IC Number</label>
                    <input type="text" name="patient_ic" id="patient_ic" placeholder="e.g., 900101-14-5678">
                </div>
                <div class="form-group">
                    <label for="patient_phone">Phone Number</label>
                    <input type="tel" name="patient_phone" id="patient_phone" placeholder="+60 1X-XXXX XXXX">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="patient_email">Email</label>
                    <input type="email" name="patient_email" id="patient_email" placeholder="patient@example.com">
                </div>
                <div class="form-group">
                    <label for="department">Department</label>
                    <input type="text" name="department" id="department" placeholder="e.g., Cardiology, General, Emergency">
                </div>
            </div>

            <div class="form-group">
                <label for="reason">Reason for Visit / Symptoms</label>
                <textarea name="reason" id="reason" rows="3" placeholder="Brief description of symptoms or reason for visit"></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="status">Appointment Status <span class="required">*</span></label>
                <select name="status" id="status" required>
                        <option value="Pending">Pending</option>
                        <option value="Confirmed">Confirmed</option>
                        <option value="Checked-In">Checked-In</option>
                        <option value="Waiting">Waiting</option>
                        <option value="Called">Called</option>
                        <option value="In Consultation">In Consultation</option>
                    <option value="Completed">Completed</option>
                    <option value="Cancelled">Cancelled</option>
                        <option value="No Show">No Show</option>
                </select>
                </div>
                <div class="form-group">
                    <label for="queue_status">Queue Status</label>
                    <select name="queue_status" id="queue_status">
                        <option value="Waiting">Waiting</option>
                        <option value="Called">Called</option>
                        <option value="In Consultation">In Consultation</option>
                        <option value="Completed">Completed</option>
                        <option value="Missed">Missed</option>
                    </select>
                </div>
            </div>
            
            <div class="form-group">
                <label>
                    <input type="checkbox" name="emergency_flag" id="emergency_flag" value="1">
                    Emergency override (allow booking even if schedule is full)
                </label>
                <small style="display:block;color:var(--text-muted);margin-top:4px;">
                    Use only for true emergencies. The system will record this override for tracking.
                </small>
            </div>

            <div class="form-group">
                <label for="override_reason">Override Reason (for Emergency cases)</label>
                <textarea name="override_reason" id="override_reason" rows="2" placeholder="Reason for overriding schedule"></textarea>
            </div>

            <div class="form-group">
                <label>System Queue Info</label>
                <div class="queue-info-row">
                    <div>
                        <span class="queue-label">Queue Number:</span>
                        <span id="queue_number_display" class="queue-value">Auto</span>
                    </div>
                    <div>
                        <span class="queue-label">Estimated Waiting Time:</span>
                        <span id="estimated_wait_display" class="queue-value">Auto</span>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label for="notes">Internal Notes</label>
                <textarea name="notes" id="notes" rows="3" placeholder="Internal notes (not shown to patient)"></textarea>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Appointment
                </button>
                <button type="button" class="btn btn-secondary" data-action="close-modal" data-modal="appointmentModal">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<!-- View Appointment Modal -->
<div id="viewAppointmentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Appointment Details</h3>
            <button type="button" class="modal-close" data-action="close-modal" data-modal="viewAppointmentModal">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div id="viewAppointmentContent" style="color: rgba(255,255,255,0.92); line-height: 1.65; white-space: pre-line;"></div>
        <div class="form-actions">
            <button type="button" class="btn" id="btnRejectAppointment" style="display:none;">
                <i class="fas fa-times"></i> Reject
            </button>
            <button type="button" class="btn btn-primary" id="btnApproveAppointment" style="display:none;">
                <i class="fas fa-check"></i> Approve
            </button>
            <button type="button" class="btn" id="btnMedicalCertificatePdf" style="background:#16a34a; border-color:#15803d; color:#fff;">
                <i class="fas fa-file-medical"></i> Medical Certificate
            </button>
            <button type="button" class="btn" id="btnDoctorDocuments" style="background:#0ea5e9; border-color:#0284c7; color:#fff;">
                <i class="fas fa-file-upload"></i> Doctor Documents
            </button>
            <button type="button" class="btn btn-primary" id="btnSaveAppointmentPdf">
                <i class="fas fa-file-pdf"></i> Save PDF
            </button>
            <button type="button" class="btn btn-secondary" data-action="close-modal" data-modal="viewAppointmentModal">
                Close
            </button>
        </div>
    </div>
</div>

<!-- Doctor Documents Modal -->
<div id="doctorDocumentsModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Doctor Documents</h3>
            <button type="button" class="modal-close" data-action="close-modal" data-modal="doctorDocumentsModal">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div id="doctorDocumentsContent" style="color: rgba(255,255,255,0.92); line-height:1.6;"></div>
        <div class="form-actions">
            <button type="button" class="btn btn-secondary" data-action="close-modal" data-modal="doctorDocumentsModal">Close</button>
        </div>
    </div>
</div>

<style>
.appointments-container {
    height: 100%;
    display: flex;
    flex-direction: column;
    gap: var(--spacing-lg);
    overflow: hidden;
}

.appointments-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: var(--spacing-lg);
    background: var(--bg-glass-light);
    backdrop-filter: blur(40px);
    border-radius: var(--radius-lg);
    border: 1px solid rgba(255, 255, 255, 0.15);
}

.header-left h2 {
    color: white;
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

.view-toggle {
    display: flex;
    gap: var(--spacing-sm);
    background: var(--bg-glass);
    padding: var(--spacing-xs);
    border-radius: var(--radius-md);
    width: fit-content;
}

.view-btn {
    padding: var(--spacing-sm) var(--spacing-lg);
    border: none;
    background: transparent;
    color: var(--text-muted);
    border-radius: var(--radius-sm);
    cursor: pointer;
    transition: all var(--transition-normal);
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: var(--spacing-sm);
}

.view-btn.active {
    background: rgba(102, 126, 234, 0.3);
    color: white;
}

.view-content {
    display: none;
    flex: 1;
    overflow: hidden;
    flex-direction: column;
}

.view-content.active {
    display: flex;
}

#listView.view-content {
    overflow: auto;
    -webkit-overflow-scrolling: touch;
}

#calendarView.view-content {
    overflow: auto;
    -webkit-overflow-scrolling: touch;
}

.filters-bar {
    display: flex;
    gap: var(--spacing-md);
    margin-bottom: var(--spacing-lg);
    flex-wrap: wrap;
}

.search-box {
    flex: 1;
    min-width: 250px;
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
    background: var(--bg-glass-light);
    border: 1px solid rgba(255, 255, 255, 0.15);
    border-radius: var(--radius-md);
    color: white;
    font-size: 0.95rem;
}

.search-box input::placeholder {
    color: var(--text-muted);
}

.filter-select {
    padding: var(--spacing-md);
    background: var(--bg-glass-light);
    border: 1px solid rgba(255, 255, 255, 0.15);
    border-radius: var(--radius-md);
    color: white;
    font-size: 0.95rem;
    cursor: pointer;
    min-width: 150px;
}

.filter-select option {
    background: var(--bg-dark);
    color: white;
}

.table-wrapper {
    flex: 1;
    min-height: 420px; /* ensure a tall visible list area */
    max-height: calc(100vh - 260px); /* keep within viewport under header */
    overflow-y: auto;
    overflow-x: hidden;
    -webkit-overflow-scrolling: touch;
    background: var(--bg-glass-light);
    backdrop-filter: blur(40px);
    border-radius: var(--radius-lg);
    border: 1px solid rgba(255, 255, 255, 0.15);
}

/* Appointments table styles */
#appointmentsTable {
    width: 100%;
    border-collapse: collapse;
}

#appointmentsTable thead {
    position: sticky;
    top: 0;
    z-index: 10;
    background: rgba(102, 126, 234, 0.2);
    backdrop-filter: blur(20px);
}

#appointmentsTable th {
    padding: var(--spacing-md);
    text-align: left;
    color: white;
    font-weight: 600;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 2px solid rgba(255, 255, 255, 0.1);
}

#appointmentsTable td {
    padding: var(--spacing-md);
    color: rgba(255, 255, 255, 0.9);
    border-bottom: 1px solid rgba(255, 255, 255, 0.05);
    white-space: nowrap;
}

#appointmentsTable tbody tr:hover {
    background: rgba(255, 255, 255, 0.05);
}

.status-badge {
    display: inline-block;
    padding: var(--spacing-xs) var(--spacing-md);
    border-radius: var(--radius-full);
    font-size: 0.85rem;
    font-weight: 600;
    text-transform: capitalize;
}

.status-pending,
.status-confirmed,
.status-waiting {
    background: rgba(96, 165, 250, 0.18);
    color: #60a5fa;
    border: 1px solid rgba(96, 165, 250, 0.4);
}

.status-checked-in,
.status-in-consultation {
    background: rgba(16, 185, 129, 0.2);
    color: #10b981;
    border: 1px solid rgba(16, 185, 129, 0.3);
}

.status-called {
    background: rgba(59, 130, 246, 0.22);
    color: #3b82f6;
    border: 1px solid rgba(59, 130, 246, 0.4);
}

.status-completed {
    background: rgba(148, 163, 184, 0.25);
    color: #e5e7eb;
    border: 1px solid rgba(148, 163, 184, 0.4);
}

.status-cancelled {
    background: rgba(239, 68, 68, 0.2);
    color: #ef4444;
    border: 1px solid rgba(239, 68, 68, 0.3);
}

.status-no-show {
    background: rgba(248, 113, 113, 0.2);
    color: #f97373;
    border: 1px solid rgba(248, 113, 113, 0.3);
}

/* Calendar dots inherit status colors for quick glance */
.calendar-event-dot.status-pending,
.calendar-event-dot.status-waiting,
.calendar-event-dot.status-confirmed {
    background: #60a5fa;
}
.calendar-event-dot.status-checked-in,
.calendar-event-dot.status-in-consultation,
.calendar-event-dot.status-completed {
    background: #10b981;
}
.calendar-event-dot.status-called {
    background: #3b82f6;
}
.calendar-event-dot.status-cancelled,
.calendar-event-dot.status-no-show {
    background: #ef4444;
}

.priority-badge {
    display: inline-flex;
    padding: 2px 10px;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.priority-normal {
    background: rgba(59, 130, 246, 0.15);
    color: #93c5fd;
}

.priority-urgent {
    background: rgba(245, 158, 11, 0.18);
    color: #fbbf24;
}

.priority-emergency {
    background: rgba(248, 113, 113, 0.2);
    color: #fecaca;
    box-shadow: 0 0 0 1px rgba(248, 113, 113, 0.4);
}

.queue-status-indicator {
    width: 10px;
    height: 10px;
    border-radius: 999px;
}

.queue-green { background: #22c55e; }
.queue-blue { background: #3b82f6; }
.queue-yellow { background: #eab308; }
.queue-gray { background: #9ca3af; }
.queue-red { background: #ef4444; }

.btn-action {
    padding: var(--spacing-xs) var(--spacing-md);
    border: none;
    border-radius: var(--radius-sm);
    cursor: pointer;
    font-size: 0.85rem;
    font-weight: 500;
    transition: all var(--transition-normal);
    margin-right: var(--spacing-xs);
    display: inline-flex;
    align-items: center;
    gap: var(--spacing-xs);
}

/* Actions column layout in table */
#appointmentsTable td:last-child {
    display: flex;
    gap: var(--spacing-xs);
    align-items: center;
    flex-wrap: nowrap;
}

.btn-edit {
    background: rgba(102, 126, 234, 0.2);
    color: #667eea;
    border: 1px solid rgba(102, 126, 234, 0.3);
}

.btn-edit:hover {
    background: rgba(102, 126, 234, 0.3);
    transform: translateY(-2px);
}

.btn-cancel {
    background: rgba(245, 158, 11, 0.2);
    color: #f59e0b;
    border: 1px solid rgba(245, 158, 11, 0.3);
}

.btn-cancel:hover {
    background: rgba(245, 158, 11, 0.3);
    transform: translateY(-2px);
}

.btn-delete {
    background: rgba(239, 68, 68, 0.2);
    color: #ef4444;
    border: 1px solid rgba(239, 68, 68, 0.3);
}

.btn-delete:hover {
    background: rgba(239, 68, 68, 0.3);
    transform: translateY(-2px);
}

.pagination-wrapper {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: var(--spacing-lg);
    background: var(--bg-glass-light);
    backdrop-filter: blur(40px);
    border-radius: var(--radius-lg);
    border: 1px solid rgba(255, 255, 255, 0.15);
    margin-top: var(--spacing-lg);
}

.pagination-info {
    color: var(--text-muted);
    font-size: 0.9rem;
}

.pagination-controls {
    display: flex;
    align-items: center;
    gap: var(--spacing-md);
}

.rows-select {
    padding: var(--spacing-sm) var(--spacing-md);
    background: var(--bg-glass);
    border: 1px solid rgba(255, 255, 255, 0.15);
    border-radius: var(--radius-sm);
    color: white;
    font-size: 0.9rem;
    cursor: pointer;
}

.pagination-buttons {
    display: flex;
    gap: var(--spacing-xs);
}

.pagination-btn {
    padding: var(--spacing-sm) var(--spacing-md);
    border: 1px solid rgba(255, 255, 255, 0.15);
    background: var(--bg-glass);
    color: white;
    border-radius: var(--radius-sm);
    cursor: pointer;
    transition: all var(--transition-normal);
    font-size: 0.9rem;
    min-width: 40px;
}

.pagination-btn:hover {
    background: rgba(102, 126, 234, 0.3);
    border-color: rgba(102, 126, 234, 0.5);
}

.pagination-btn.active {
    background: linear-gradient(135deg, rgba(102, 126, 234, 0.8), rgba(118, 75, 162, 0.8));
    border-color: rgba(102, 126, 234, 0.5);
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
}

/* Appointments Online button: make text black for better contrast on admin page */
#btnOnlineAppointments {
    color: #000000 !important;
    background: rgba(255,255,255,0.85);
    border-color: rgba(255,255,255,0.35);
}
#btnOnlineAppointments:hover {
    background: rgba(255,255,255,0.95);
}

/* Calendar View */
.calendar-container {
    background: var(--bg-glass-light);
    backdrop-filter: blur(40px);
    border-radius: var(--radius-lg);
    border: 1px solid rgba(255, 255, 255, 0.15);
    padding: var(--spacing-xl);
    margin-bottom: var(--spacing-lg);
    max-width: 980px;
    width: 100%;
    margin-left: auto;
    margin-right: auto;
}

.calendar-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: var(--spacing-xl);
}
.calendar-month-stats {
    color: var(--text-muted);
    font-size: 0.9rem;
}

.calendar-header h3 {
    color: white;
    font-size: 1.5rem;
    margin: 0;
}

.calendar-nav {
    padding: var(--spacing-sm) var(--spacing-md);
    background: var(--bg-glass);
    border: 1px solid rgba(255, 255, 255, 0.15);
    border-radius: var(--radius-sm);
    color: white;
    cursor: pointer;
    transition: all var(--transition-normal);
}

.calendar-nav:hover {
    background: rgba(102, 126, 234, 0.3);
}

.calendar-grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: var(--spacing-xs);
}

.calendar-day-header {
    padding: var(--spacing-md);
    text-align: center;
    color: var(--text-muted);
    font-weight: 600;
    font-size: 0.85rem;
    text-transform: uppercase;
}

.calendar-day {
    min-height: 96px;
    padding: var(--spacing-sm);
    background: var(--bg-glass);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: var(--radius-sm);
    cursor: pointer;
    transition: all var(--transition-normal);
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: flex-start;
}

.calendar-day:hover {
    background: rgba(102, 126, 234, 0.2);
    border-color: rgba(102, 126, 234, 0.5);
}

.calendar-day.other-month {
    opacity: 0.3;
}

.calendar-day.today {
    background: rgba(102, 126, 234, 0.3);
    border-color: rgba(102, 126, 234, 0.5);
    font-weight: 700;
}

.calendar-day.selected {
    background: linear-gradient(135deg, rgba(102, 126, 234, 0.5), rgba(118, 75, 162, 0.5));
    border-color: rgba(102, 126, 234, 0.8);
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
}

.calendar-day-number {
    color: white;
    font-weight: 600;
    margin-bottom: var(--spacing-xs);
}
.calendar-day-count {
    position: absolute;
    top: 6px;
    right: 6px;
    background: rgba(59,130,246,0.85);
    color: #fff;
    border-radius: 999px;
    padding: 0 6px;
    font-size: 0.7rem;
    line-height: 16px;
    height: 16px;
    min-width: 16px;
    text-align: center;
}

/* Heat map by busyness */
.calendar-day.busy-0 { background: var(--bg-glass); }
.calendar-day.busy-1 { background: rgba(59,130,246,0.10); }
.calendar-day.busy-2 { background: rgba(59,130,246,0.18); }
.calendar-day.busy-3 { background: rgba(59,130,246,0.26); }
.calendar-day.busy-4 { background: rgba(59,130,246,0.34); }

.calendar-day-events {
    display: flex;
    flex-wrap: wrap;
    gap: 2px;
    width: 100%;
    justify-content: center;
}

.calendar-event-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #667eea;
}

.calendar-events {
    background: var(--bg-glass-light);
    backdrop-filter: blur(40px);
    border-radius: var(--radius-lg);
    border: 1px solid rgba(255, 255, 255, 0.15);
    padding: var(--spacing-xl);
    max-width: 980px;
    width: 100%;
    margin-left: auto;
    margin-right: auto;
}

.calendar-events h4 {
    color: white;
    margin: 0 0 var(--spacing-lg) 0;
}

.event-item {
    padding: var(--spacing-md);
    background: var(--bg-glass);
    border-radius: var(--radius-md);
    margin-bottom: var(--spacing-md);
    border-left: 4px solid #667eea;
}

.event-item h5 {
    color: white;
    margin: 0 0 var(--spacing-xs) 0;
    font-size: 1rem;
}

.event-item p {
    color: var(--text-muted);
    margin: 0;
    font-size: 0.85rem;
}

/* Modal Styles */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.7);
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
    background: var(--bg-glass-light);
    backdrop-filter: blur(40px);
    border-radius: var(--radius-xl);
    padding: var(--spacing-2xl);
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
    border: 1px solid rgba(255, 255, 255, 0.2);
    box-shadow: var(--shadow-premium);
    animation: slideUp var(--transition-normal);
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: var(--spacing-xl);
}

.modal-header h3 {
    color: white;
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
}

.modal-close:hover {
    background: rgba(239, 68, 68, 0.2);
    color: #ef4444;
}

.form-group {
    margin-bottom: var(--spacing-lg);
}

.form-group label {
    display: block;
    color: white;
    margin-bottom: var(--spacing-sm);
    font-weight: 500;
    font-size: 0.95rem;
}

.required {
    color: #ef4444;
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    padding: var(--spacing-md);
    background: var(--bg-glass);
    border: 1px solid rgba(255, 255, 255, 0.15);
    border-radius: var(--radius-md);
    color: white;
    font-size: 0.95rem;
    font-family: 'Inter', sans-serif;
    transition: all var(--transition-normal);
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    outline: none;
    border-color: rgba(102, 126, 234, 0.5);
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.form-group input::placeholder,
.form-group textarea::placeholder {
    color: var(--text-muted);
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: var(--spacing-lg);
}

.form-actions {
    display: flex;
    gap: var(--spacing-md);
    margin-top: var(--spacing-xl);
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
    
    .filters-bar {
        flex-direction: column;
    }
    
    .pagination-wrapper {
        flex-direction: column;
        gap: var(--spacing-md);
    }

    .calendar-container,
    .calendar-events {
        max-width: 100%;
        padding: var(--spacing-md);
    }

    .calendar-header h3 {
        font-size: 1.1rem;
    }

    .calendar-day {
        min-height: 72px;
        padding: 6px;
    }

    .calendar-day-number {
        font-size: 0.8rem;
    }
}
</style>

<script>
(function() {
    'use strict';
    
    const AppointmentsManager = {
        appointments: <?php echo json_encode($allAppointments); ?>,
        currentViewedAppointment: null,
        filteredAppointments: [],
        currentView: 'list',
        currentPage: 1,
        rowsPerPage: 20,
        currentMonth: new Date().getMonth(),
        currentYear: new Date().getFullYear(),
        selectedDate: null,
        
        init: function() {
            this.filteredAppointments = [...this.appointments];
            this.setupEventListeners();
            this.renderListView();
            this.renderCalendar();
            this.loadFromLocalStorage();
        },
        
        // Normalize appointment date to YYYY-MM-DD for reliable comparisons
        getAppointmentDateStr: function(apt) {
            if (!apt || !apt.appointment_date) return '';
            // Expect formats like 'YYYY-MM-DD' or 'YYYY-MM-DD HH:MM:SS'
            return String(apt.appointment_date).substring(0, 10);
        },
        
        setupEventListeners: function() {
            // View toggle
            document.querySelectorAll('.view-btn').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    const view = btn.getAttribute('data-view');
                    this.switchView(view);
                });
            });
            
            // Search and filters
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.addEventListener('input', () => this.applyFilters());
            }
            
            const statusFilter = document.getElementById('statusFilter');
            if (statusFilter) {
                statusFilter.addEventListener('change', () => this.applyFilters());
            }
            
            const dateFilter = document.getElementById('dateFilter');
            if (dateFilter) {
                dateFilter.addEventListener('change', () => this.applyFilters());
            }
            
            const sortSelect = document.getElementById('sortSelect');
            if (sortSelect) {
                sortSelect.addEventListener('change', () => this.applyFilters());
            }
            
            const rowsPerPage = document.getElementById('rowsPerPage');
            if (rowsPerPage) {
                rowsPerPage.addEventListener('change', (e) => {
                    this.rowsPerPage = parseInt(e.target.value);
                    this.currentPage = 1;
                    this.renderListView();
                });
            }

            const savePdfBtn = document.getElementById('btnSaveAppointmentPdf');
            if (savePdfBtn) {
                savePdfBtn.addEventListener('click', () => this.saveViewedAppointmentPdf());
            }
            const certPdfBtn = document.getElementById('btnMedicalCertificatePdf');
            if (certPdfBtn) {
                certPdfBtn.addEventListener('click', () => this.saveMedicalCertificatePdf());
            }
            const doctorDocsBtn = document.getElementById('btnDoctorDocuments');
            if (doctorDocsBtn) {
                doctorDocsBtn.addEventListener('click', () => {
                    if (!this.currentViewedAppointment) {
                        this.showNotification('No appointment selected', 'error');
                        return;
                    }
                    this.openDoctorDocuments(this.currentViewedAppointment.id);
                });
            }

            const onlineBtn = document.getElementById('btnOnlineAppointments');
            if (onlineBtn) {
                onlineBtn.addEventListener('click', () => {
                    this.switchView('list');
                    const statusFilter = document.getElementById('statusFilter');
                    if (statusFilter) {
                        statusFilter.value = 'Pending';
                    }
                    this.applyFilters();
                    document.getElementById('appointmentsTable').scrollIntoView({ behavior: 'smooth' });
                });
            }

            const approveBtn = document.getElementById('btnApproveAppointment');
            const rejectBtn = document.getElementById('btnRejectAppointment');
            if (approveBtn) approveBtn.addEventListener('click', () => {
                if (!this.currentViewedAppointment) return;
                this.updateStatusFromView(this.currentViewedAppointment.id, 'Confirmed', 'Waiting');
            });
            if (rejectBtn) rejectBtn.addEventListener('click', () => {
                if (!this.currentViewedAppointment) return;
                this.updateStatusFromView(this.currentViewedAppointment.id, 'Cancelled', 'Cancelled');
            });
            
            // Add appointment button
            const addBtn = document.querySelector('[data-action="add-appointment"]');
            if (addBtn) {
                addBtn.addEventListener('click', () => this.openModal('add'));
            }
            
            // Modal close
            document.querySelectorAll('[data-action="close-modal"]').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    const modalId = e.target.closest('[data-modal]').getAttribute('data-modal');
                    this.closeModal(modalId);
                });
            });
            
            // Form submission
            const form = document.getElementById('appointmentForm');
            if (form) {
                form.addEventListener('submit', (e) => {
                    e.preventDefault();
                    this.submitForm();
                });
            }
            
            // Calendar navigation
            const prevMonth = document.getElementById('prevMonth');
            const nextMonth = document.getElementById('nextMonth');
            if (prevMonth) prevMonth.addEventListener('click', () => this.changeMonth(-1));
            if (nextMonth) nextMonth.addEventListener('click', () => this.changeMonth(1));
        },
        
        switchView: function(view) {
            this.currentView = view;
            document.querySelectorAll('.view-btn').forEach(btn => {
                btn.classList.toggle('active', btn.getAttribute('data-view') === view);
            });
            document.querySelectorAll('.view-content').forEach(content => {
                content.classList.toggle('active', content.id === view + 'View');
            });
            
            if (view === 'calendar') {
                this.renderCalendar();
            }
        },
        
        applyFilters: function() {
            const searchTerm = (document.getElementById('searchInput')?.value || '').toLowerCase();
            const statusFilter = document.getElementById('statusFilter')?.value || '';
            const dateFilter = document.getElementById('dateFilter')?.value || '';
            const sortValue = document.getElementById('sortSelect')?.value || 'date-desc';
            
            let filtered = this.appointments.filter(apt => {
                const matchesSearch = !searchTerm || 
                    (apt.patient_name || '').toLowerCase().includes(searchTerm) ||
                    (apt.patient_ic || '').toLowerCase().includes(searchTerm) ||
                    (apt.doctor_name || '').toLowerCase().includes(searchTerm) ||
                    (apt.department || '').toLowerCase().includes(searchTerm) ||
                    (apt.appointment_date || '').includes(searchTerm);
                
                const matchesStatus = !statusFilter || (apt.status || '') === statusFilter;
                
                let matchesDate = true;
                if (dateFilter) {
                    const aptDate = new Date(apt.appointment_date);
                    const today = new Date();
                    today.setHours(0, 0, 0, 0);
                    
                    switch(dateFilter) {
                        case 'today':
                            matchesDate = aptDate.getTime() === today.getTime();
                            break;
                        case 'week':
                            const weekFromNow = new Date(today);
                            weekFromNow.setDate(today.getDate() + 7);
                            matchesDate = aptDate >= today && aptDate <= weekFromNow;
                            break;
                        case 'month':
                            const monthFromNow = new Date(today);
                            monthFromNow.setMonth(today.getMonth() + 1);
                            matchesDate = aptDate >= today && aptDate <= monthFromNow;
                            break;
                        case 'upcoming':
                            matchesDate = aptDate >= today;
                            break;
                        case 'past':
                            matchesDate = aptDate < today;
                            break;
                    }
                }
                
                return matchesSearch && matchesStatus && matchesDate;
            });
            
            // Sort
            filtered.sort((a, b) => {
                switch(sortValue) {
                    case 'date-desc':
                        return new Date(b.appointment_date + ' ' + b.appointment_time) - new Date(a.appointment_date + ' ' + a.appointment_time);
                    case 'date-asc':
                        return new Date(a.appointment_date + ' ' + a.appointment_time) - new Date(b.appointment_date + ' ' + b.appointment_time);
                    case 'patient-asc':
                        return (a.patient_name || '').localeCompare(b.patient_name || '');
                    case 'doctor-asc':
                        return (a.doctor_name || '').localeCompare(b.doctor_name || '');
                    default:
                        return 0;
                }
            });
            
            this.filteredAppointments = filtered;
            this.currentPage = 1;
            this.renderListView();
        },
        
        renderListView: function() {
            const tbody = document.getElementById('appointmentsTableBody');
            if (!tbody) return;
            
            const start = (this.currentPage - 1) * this.rowsPerPage;
            const end = start + this.rowsPerPage;
            const pageAppointments = this.filteredAppointments.slice(start, end);
            
            tbody.innerHTML = '';
            
            if (pageAppointments.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 2rem; color: var(--text-muted);">No appointments found</td></tr>';
            } else {
                pageAppointments.forEach(apt => {
                    const row = document.createElement('tr');
                    const statusClass = (apt.status || 'Pending').toLowerCase().replace(/\s+/g, '-');
                    row.innerHTML = `
                        <td>${apt.id}</td>
                        <td>${this.escapeHtml(apt.patient_name || 'N/A')}</td>
                        <td>${this.escapeHtml(apt.patient_ic || 'N/A')}</td>
                        <td>${this.escapeHtml(apt.doctor_name || 'N/A')}</td>
                        <td>${this.formatDate(apt.appointment_date)}</td>
                        <td>${this.formatTime(apt.appointment_time)}</td>
                        <td><span class="status-badge status-${statusClass}">${this.escapeHtml(apt.status || 'Pending')}</span></td>
                        <td>
                            <button type="button" class="btn-action btn-edit" data-action="view-appointment" data-id="${apt.id}">
                                <i class="fas fa-eye"></i> View
                            </button>
                            <button type="button" class="btn-action" data-action="view-doctor-docs" data-id="${apt.id}" style="background:#22c55e;border-color:#16a34a;color:#000;">
                                <i class="fas fa-file-upload"></i> Docs
                            </button>
                            <button type="button" class="btn-action btn-edit" data-action="edit-appointment" data-id="${apt.id}">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                            ${((apt.status || 'Pending') === 'Pending') ? `
                            <button type="button" class="btn-action" data-action="approve-appointment" data-id="${apt.id}">
                                <i class="fas fa-check"></i> Approve
                                </button>
                            <button type="button" class="btn-action btn-delete" data-action="reject-appointment" data-id="${apt.id}">
                                <i class="fas fa-times"></i> Reject
                            </button>` : ''}
                            <button type="button" class="btn-action btn-delete" data-action="delete-appointment" data-id="${apt.id}">
                                <i class="fas fa-trash"></i> Delete
                            </button>
                        </td>
                    `;
                    tbody.appendChild(row);
                });
            }
            
            this.updatePagination();
            this.attachActionListeners();
        },
        
        attachActionListeners: function() {
            const tbody = document.getElementById('appointmentsTableBody');
            if (!tbody) return;

            tbody.querySelectorAll('[data-action="view-appointment"]').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    const id = e.currentTarget.getAttribute('data-id');
                    this.openViewDialog(id);
                });
            });
            
            tbody.querySelectorAll('[data-action="edit-appointment"]').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    const id = e.currentTarget.getAttribute('data-id');
                    this.openModal('edit', id);
                });
            });

            tbody.querySelectorAll('[data-action="view-doctor-docs"]').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    const id = e.currentTarget.getAttribute('data-id');
                    this.openDoctorDocuments(id);
                });
            });
            
            tbody.querySelectorAll('[data-action="delete-appointment"]').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    const id = e.currentTarget.getAttribute('data-id');
                    this.deleteAppointment(id);
                });
            });

            tbody.querySelectorAll('[data-action="approve-appointment"]').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    const id = e.currentTarget.getAttribute('data-id');
                    this.setAppointmentStatus(id, 'Approved');
                });
            });

            tbody.querySelectorAll('[data-action="reject-appointment"]').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    const id = e.currentTarget.getAttribute('data-id');
                    this.setAppointmentStatus(id, 'Rejected');
                });
            });
        },

        setAppointmentStatus: function(id, status) {
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('action', 'update_status');
            formData.append('id', id);
            formData.append('status', status);

            fetch('modules/appointments.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success && data.appointment) {
                    this.showNotification(`Appointment ${status.toLowerCase()}`, 'success');
                    const idx = this.appointments.findIndex(a => a.id == data.appointment.id);
                    if (idx !== -1) {
                        this.appointments[idx] = data.appointment;
                    }
                    this.applyFilters();
                } else {
                    this.showNotification(data.message || `Failed to set status: ${status}`, 'error');
                }
            })
            .catch(err => {
                this.showNotification('Error: ' + err.message, 'error');
            });
        },
        
        updatePagination: function() {
            const total = this.filteredAppointments.length;
            const totalPages = Math.ceil(total / this.rowsPerPage);
            const from = total === 0 ? 0 : (this.currentPage - 1) * this.rowsPerPage + 1;
            const to = Math.min(this.currentPage * this.rowsPerPage, total);
            
            document.getElementById('showingFrom').textContent = from;
            document.getElementById('showingTo').textContent = to;
            document.getElementById('totalAppointments').textContent = total;
            
            const paginationButtons = document.getElementById('paginationButtons');
            if (!paginationButtons) return;
            
            paginationButtons.innerHTML = '';
            
            for (let i = 1; i <= totalPages; i++) {
                const btn = document.createElement('button');
                btn.className = 'pagination-btn' + (i === this.currentPage ? ' active' : '');
                btn.textContent = i;
                btn.addEventListener('click', () => {
                    this.currentPage = i;
                    this.renderListView();
                });
                paginationButtons.appendChild(btn);
            }
        },
        
        renderCalendar: function() {
            const monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            const dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
            
            document.getElementById('calendarMonthYear').textContent = `${monthNames[this.currentMonth]} ${this.currentYear}`;
            // Compute month total
            const monthStartStr = this.formatDateForCalendar(new Date(this.currentYear, this.currentMonth, 1));
            const monthEndStr = this.formatDateForCalendar(new Date(this.currentYear, this.currentMonth + 1, 0));
            const monthTotal = this.appointments.filter(a => a.appointment_date >= monthStartStr && a.appointment_date <= monthEndStr).length;
            const monthCountEl = document.getElementById('calendarMonthCount');
            if (monthCountEl) monthCountEl.textContent = monthTotal;
            
            const firstDay = new Date(this.currentYear, this.currentMonth, 1);
            const lastDay = new Date(this.currentYear, this.currentMonth + 1, 0);
            const daysInMonth = lastDay.getDate();
            const startingDayOfWeek = firstDay.getDay();
            
            const grid = document.getElementById('calendarGrid');
            if (!grid) return;
            
            grid.innerHTML = '';
            
            // Day headers
            dayNames.forEach(day => {
                const header = document.createElement('div');
                header.className = 'calendar-day-header';
                header.textContent = day;
                grid.appendChild(header);
            });
            
            // Empty cells for days before month starts
            for (let i = 0; i < startingDayOfWeek; i++) {
                const empty = document.createElement('div');
                empty.className = 'calendar-day other-month';
                grid.appendChild(empty);
            }
            
            // Days of month
            const today = new Date();
            for (let day = 1; day <= daysInMonth; day++) {
                const date = new Date(this.currentYear, this.currentMonth, day);
                const dateStr = this.formatDateForCalendar(date);
                const dayAppointments = this.appointments.filter(apt => this.getAppointmentDateStr(apt) === dateStr);
                
                const dayDiv = document.createElement('div');
                dayDiv.className = 'calendar-day';
                if (date.toDateString() === today.toDateString()) {
                    dayDiv.classList.add('today');
                }
                if (this.selectedDate === dateStr) {
                    dayDiv.classList.add('selected');
                }
                
                const dotsHtml = dayAppointments.slice(0, 4).map(apt => {
                    const statusClass = (apt.status || 'Pending').toLowerCase().replace(/\s+/g, '-');
                    return `<div class="calendar-event-dot status-${statusClass}"></div>`;
                }).join('');
                
                // Heat scale thresholds (tweak as needed)
                const n = dayAppointments.length;
                const busyLevel = n === 0 ? 0 : n <= 2 ? 1 : n <= 4 ? 2 : n <= 7 ? 3 : 4;
                dayDiv.classList.add('busy-' + busyLevel);
                
                dayDiv.innerHTML = `
                    <div class="calendar-day-number">${day}</div>
                    ${n > 0 ? `<span class="calendar-day-count">${n}</span>` : ''}
                    <div class="calendar-day-events">
                        ${dotsHtml}
                    </div>
                `;
                
                dayDiv.addEventListener('click', () => {
                    this.selectedDate = dateStr;
                    this.renderCalendar();
                    this.showDateAppointments(dateStr);
                });
                
                grid.appendChild(dayDiv);
            }
        },
        
        showDateAppointments: function(dateStr) {
            document.getElementById('selectedDate').textContent = this.formatDate(dateStr);
            const appointments = this.appointments.filter(apt => this.getAppointmentDateStr(apt) === dateStr);
            const container = document.getElementById('selectedDateAppointments');
            
            if (appointments.length === 0) {
                container.innerHTML = '<p style="color: var(--text-muted);">No appointments scheduled for this date.</p>';
            } else {
                // Unique patients list (by name + ic)
                const uniquePatients = [];
                const seen = new Set();
                appointments.forEach(a => {
                    const key = (a.patient_name || 'N/A') + '|' + (a.patient_ic || '');
                    if (!seen.has(key)) {
                        seen.add(key);
                        uniquePatients.push({ name: a.patient_name || 'N/A', ic: a.patient_ic || '' });
                    }
                });
                
                const patientsListHtml = `
                    <div style="margin: 8px 0 14px 0; color: var(--text-muted); font-size: 0.9rem;">
                        Patients on this day: <strong>${uniquePatients.length}</strong>
                        ${uniquePatients.length ? `<div style="margin-top:6px;">${uniquePatients.map(p => 
                            `<span style="display:inline-block;margin:2px 6px 0 0;padding:4px 8px;border-radius:999px;background:rgba(59,130,246,0.15);color:#cbd5e1;">${this.escapeHtml(p.name)}${p.ic ? ` <small style='opacity:.7'>(IC ${this.escapeHtml(p.ic)})</small>` : ''}</span>`
                        ).join('')}</div>` : ''}
                    </div>
                `;

                const itemsHtml = appointments.map(apt => {
                    const statusClass = (apt.status || '').toLowerCase().replace(/\s+/g, '-');
                    const dept = this.escapeHtml(apt.department || apt.specialization || '—');
                    const ic = this.escapeHtml(apt.patient_ic || '');
                    return `
                        <div class="event-item" data-id="${apt.id}">
                        <h5>${this.escapeHtml(apt.patient_name || 'N/A')} with ${this.escapeHtml(apt.doctor_name || 'N/A')}</h5>
                            <p>
                                <i class="fas fa-clock"></i> ${this.formatTime(apt.appointment_time)}
                                &nbsp;|&nbsp;
                                <span class="status-badge status-${statusClass}">${this.escapeHtml(apt.status || 'Scheduled')}</span>
                                ${ic ? `&nbsp;|&nbsp;<span style="color: var(--text-muted); font-size: 0.8rem;">IC: ${ic}</span>` : ''}
                                &nbsp;|&nbsp;
                                <span style="color: var(--text-muted); font-size: 0.8rem;">${dept}</span>
                            </p>
                    </div>
                    `;
                }).join('');
                
                container.innerHTML = patientsListHtml + itemsHtml;

                // Make each calendar event clickable to open full details
                container.querySelectorAll('.event-item').forEach(item => {
                    const id = item.getAttribute('data-id');
                    if (id) {
                        item.style.cursor = 'pointer';
                        item.addEventListener('click', () => {
                            this.openViewDialog(id);
                        });
                    }
                });
            }
        },
        
        changeMonth: function(direction) {
            this.currentMonth += direction;
            if (this.currentMonth < 0) {
                this.currentMonth = 11;
                this.currentYear--;
            } else if (this.currentMonth > 11) {
                this.currentMonth = 0;
                this.currentYear++;
            }
            this.renderCalendar();
        },
        
        openModal: function(action, id = null) {
            const modal = document.getElementById('appointmentModal');
            const form = document.getElementById('appointmentForm');
            const title = document.getElementById('modalTitle');
            
            if (action === 'add') {
                title.textContent = 'Add Appointment';
                document.getElementById('formAction').value = 'add';
                document.getElementById('appointmentId').value = '';
                form.reset();
                document.getElementById('queue_status').value = 'Waiting';
                document.getElementById('priority').value = 'Normal';
            } else {
                title.textContent = 'Edit Appointment';
                document.getElementById('formAction').value = 'update';
                const appointment = this.appointments.find(apt => apt.id == id);
                if (appointment) {
                    document.getElementById('appointmentId').value = appointment.id;
                    document.getElementById('patient_id').value = appointment.patient_id;
                    document.getElementById('doctor_id').value = appointment.doctor_id;
                    document.getElementById('appointment_date').value = appointment.appointment_date;
                    document.getElementById('appointment_time').value = appointment.appointment_time;
                    document.getElementById('duration_minutes').value = appointment.duration_minutes || 15;
                    document.getElementById('priority').value = appointment.priority || 'Normal';
                    document.getElementById('patient_ic').value = appointment.patient_ic || '';
                    document.getElementById('patient_phone').value = appointment.patient_phone || '';
                    document.getElementById('patient_email').value = appointment.patient_email || appointment.patient_email || '';
                    document.getElementById('department').value = appointment.department || appointment.specialization || '';
                    document.getElementById('reason').value = appointment.reason || '';
                    document.getElementById('status').value = appointment.status || 'Pending';
                    document.getElementById('queue_status').value = appointment.queue_status || 'Waiting';
                    document.getElementById('emergency_flag').checked = appointment.emergency_flag == 1;
                    document.getElementById('override_reason').value = appointment.override_reason || '';
                    document.getElementById('notes').value = appointment.notes || '';
                    document.getElementById('queue_number_display').textContent = appointment.queue_number ? '#' + appointment.queue_number : 'Auto';
                    document.getElementById('estimated_wait_display').textContent = appointment.estimated_wait_minutes ? (appointment.estimated_wait_minutes + ' min') : 'Auto';
                }
            }
            
            modal.classList.add('active');
        },
        
        closeModal: function(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.remove('active');
            }
        },
        
        submitForm: function() {
            const form = document.getElementById('appointmentForm');
            const formData = new FormData(form);
            
            fetch('modules/appointments.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    this.showNotification(data.message, 'success');
                    if (data.appointment) {
                        const idx = this.appointments.findIndex(a => a.id == data.appointment.id);
                        if (idx !== -1) {
                            this.appointments[idx] = data.appointment;
                        } else {
                            this.appointments.unshift(data.appointment);
                        }
                        this.applyFilters();
                        // Ensure calendar view reflects the latest data
                        this.renderCalendar();
                    }
                    this.closeModal('appointmentModal');
                } else {
                    let message = data.message || 'Failed to save appointment';
                    if (data.suggestions && data.suggestions.next_available_slot) {
                        const s = data.suggestions.next_available_slot;
                        message += `\nSuggested next available slot: ${this.formatDate(s.date)} at ${this.formatTime(s.time + ':00')}`;
                    }
                    this.showNotification(message, 'error');
                }
            })
            .catch(err => {
                this.showNotification('Error: ' + err.message, 'error');
            });
        },
        
        cancelAppointment: function(id) {
            if (!confirm('Are you sure you want to cancel this appointment?')) return;
            
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('action', 'cancel');
            formData.append('id', id);
            
            fetch('modules/appointments.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    this.showNotification(data.message, 'success');
                    const idx = this.appointments.findIndex(a => a.id == id);
                    if (idx !== -1) {
                        this.appointments[idx].status = 'Cancelled';
                        this.appointments[idx].queue_status = 'Missed';
                    }
                    this.applyFilters();
                } else {
                    this.showNotification(data.message, 'error');
                }
            })
            .catch(err => {
                this.showNotification('Error: ' + err.message, 'error');
            });
        },
        
        deleteAppointment: function(id) {
            if (!confirm('Are you sure you want to delete this appointment? This action cannot be undone.')) return;
            
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('action', 'delete');
            formData.append('id', id);
            
            fetch('modules/appointments.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    this.showNotification(data.message, 'success');
                    this.appointments = this.appointments.filter(a => a.id != id);
                    this.applyFilters();
                } else {
                    this.showNotification(data.message, 'error');
                }
            })
            .catch(err => {
                this.showNotification('Error: ' + err.message, 'error');
            });
        },

        completeAppointment: function(id) {
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('action', 'update_status');
            formData.append('id', id);
            formData.append('status', 'Completed');
            formData.append('queue_status', 'Completed');

            fetch('modules/appointments.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success && data.appointment) {
                    this.showNotification('Appointment marked as completed', 'success');
                    const idx = this.appointments.findIndex(a => a.id == data.appointment.id);
                    if (idx !== -1) {
                        this.appointments[idx] = data.appointment;
                    }
                    this.applyFilters();
                } else {
                    this.showNotification(data.message || 'Failed to complete appointment', 'error');
                }
            })
            .catch(err => {
                this.showNotification('Error: ' + err.message, 'error');
            });
        },

        openViewDialog: function(id) {
            const apt = this.appointments.find(a => a.id == id);
            if (!apt) return;

            this.currentViewedAppointment = apt;
            const details = `
Patient: ${apt.patient_name || 'N/A'} (${apt.patient_ic || 'IC N/A'})
Doctor: ${apt.doctor_name || 'N/A'}
Department: ${apt.department || apt.specialization || '—'}
Date / Time: ${this.formatDate(apt.appointment_date)} @ ${this.formatTime(apt.appointment_time)}
Queue / Priority: #${apt.queue_number || '-'} (${apt.priority || 'Normal'})
Status: ${apt.status || 'Pending'} | Queue: ${apt.queue_status || 'Waiting'}
Reason: ${apt.reason || '—'}
Notes: ${apt.notes || '—'}
`;
            const content = document.getElementById('viewAppointmentContent');
            const modal = document.getElementById('viewAppointmentModal');
            if (content) content.textContent = details.trim();
            const approveBtn = document.getElementById('btnApproveAppointment');
            const rejectBtn = document.getElementById('btnRejectAppointment');
            const isPending = (apt.status || 'Pending') === 'Pending';
            if (approveBtn) approveBtn.style.display = isPending ? 'inline-block' : 'none';
            if (rejectBtn) rejectBtn.style.display = isPending ? 'inline-block' : 'none';
            if (modal) modal.classList.add('active');
        },

        openDoctorDocuments: function(appointmentId) {
            const content = document.getElementById('doctorDocumentsContent');
            const modal = document.getElementById('doctorDocumentsModal');
            if (!content || !modal) return;
            content.innerHTML = '<div style="padding:8px 0;">Loading doctor documents...</div>';
            modal.classList.add('active');

            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('action', 'list_doctor_documents');
            formData.append('appointment_id', String(appointmentId || ''));

            fetch('modules/appointments.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (!data.success) {
                    content.innerHTML = `<div style="color:#ef4444;">${this.escapeHtml(data.message || 'Failed to load documents')}</div>`;
                    return;
                }
                const docs = Array.isArray(data.data) ? data.data : [];
                if (!docs.length) {
                    content.innerHTML = '<div>No doctor documents found for this appointment.</div>';
                    return;
                }
                content.innerHTML = docs.map((d, idx) => {
                    const filePath = d.file_path ? String(d.file_path) : '';
                    const href = filePath ? ('../' + filePath.replace(/^\/+/, '')) : '';
                    const openBtn = href
                        ? `<a class="btn btn-secondary" style="padding:6px 10px;" href="${this.escapeHtml(href)}" target="_blank" rel="noopener">Open File</a>`
                        : '<button type="button" class="btn" style="padding:6px 10px;background:#ef4444;border-color:#dc2626;color:#000;cursor:not-allowed;" disabled>No File</button>';
                    return `
                        <div style="border:1px solid rgba(255,255,255,.12); border-radius:10px; padding:10px; margin-bottom:10px;">
                            <div><strong>#${idx + 1}</strong> ${this.escapeHtml(d.subject || 'Report')}</div>
                            <div style="opacity:.9;">Patient: ${this.escapeHtml(d.patient_name || 'N/A')} ${d.patient_ic ? '(' + this.escapeHtml(d.patient_ic) + ')' : ''}</div>
                            <div style="opacity:.85;">Doctor: ${this.escapeHtml(d.doctor_name || 'N/A')}</div>
                            <div style="opacity:.85;">Date: ${this.escapeHtml(d.created_at || '')}</div>
                            <div style="margin-top:8px;">${openBtn}</div>
                        </div>
                    `;
                }).join('');
            })
            .catch(err => {
                content.innerHTML = `<div style="color:#ef4444;">Error: ${this.escapeHtml(err.message || 'Unknown error')}</div>`;
            });
        },

        saveViewedAppointmentPdf: function() {
            const apt = this.currentViewedAppointment;
            if (!apt) {
                this.showNotification('No appointment selected for PDF export', 'error');
                return;
            }
            const html = `
                <!doctype html>
                <html><head><meta charset="utf-8"><title>Care Clinic</title>
                <style>
                    body { font-family: Arial, sans-serif; padding: 24px; color: #111; }
                    h1 { margin: 0 0 6px 0; font-size: 22px; }
                    .subtitle { margin: 0 0 18px 0; font-size: 12px; color: #555; }
                    h2 { margin: 16px 0 14px 0; }
                    table { width: 100%; border-collapse: collapse; }
                    td { border: 1px solid #ccc; padding: 8px; vertical-align: top; }
                    td:first-child { width: 220px; font-weight: 700; background: #f8f8f8; }
                </style></head><body>
                <h1>Care Clinic</h1>
                <div class="subtitle">Appointment Summary</div>
                <h2>Appointment Details</h2>
                <table>
                    <tr><td>Patient</td><td>${this.escapeHtml(apt.patient_name || 'N/A')}</td></tr>
                    <tr><td>IC Number</td><td>${this.escapeHtml(apt.patient_ic || 'N/A')}</td></tr>
                    <tr><td>Doctor</td><td>${this.escapeHtml(apt.doctor_name || 'N/A')}</td></tr>
                    <tr><td>Department</td><td>${this.escapeHtml(apt.department || apt.specialization || 'N/A')}</td></tr>
                    <tr><td>Date</td><td>${this.escapeHtml(this.formatDate(apt.appointment_date))}</td></tr>
                    <tr><td>Time</td><td>${this.escapeHtml(this.formatTime(apt.appointment_time))}</td></tr>
                    <tr><td>Status</td><td>${this.escapeHtml(apt.status || 'Pending')}</td></tr>
                    <tr><td>Queue Status</td><td>${this.escapeHtml(apt.queue_status || 'Waiting')}</td></tr>
                    <tr><td>Priority</td><td>${this.escapeHtml(apt.priority || 'Normal')}</td></tr>
                    <tr><td>Reason</td><td>${this.escapeHtml(apt.reason || '—')}</td></tr>
                    <tr><td>Notes</td><td>${this.escapeHtml(apt.notes || '—')}</td></tr>
                </table>
                </body></html>
            `;
            const win = window.open('', '_blank');
            if (!win) {
                this.showNotification('Popup blocked. Please allow popups to save PDF.', 'error');
                return;
            }
            win.document.open();
            win.document.write(html);
            win.document.close();
            win.focus();
            setTimeout(() => win.print(), 350);
        },

        saveMedicalCertificatePdf: function() {
            const apt = this.currentViewedAppointment;
            if (!apt) {
                this.showNotification('No appointment selected for certificate export', 'error');
                return;
            }

            const issueDate = new Date().toLocaleDateString('en-GB');
            const patientName = this.escapeHtml(apt.patient_name || 'N/A');
            const patientIc = this.escapeHtml(apt.patient_ic || 'N/A');
            const doctorName = this.escapeHtml(apt.doctor_name || 'N/A');
            const department = this.escapeHtml(apt.department || apt.specialization || 'N/A');
            const appointmentDate = this.escapeHtml(this.formatDate(apt.appointment_date));
            const appointmentTime = this.escapeHtml(this.formatTime(apt.appointment_time));
            const reason = this.escapeHtml(apt.reason || 'General consultation');
            const refNo = this.escapeHtml(String(apt.id || 'N/A'));

            const certHtml = `
                <!doctype html>
                <html>
                <head>
                    <meta charset="utf-8">
                    <title>Medical Certificate - Care Clinic</title>
                    <style>
                        body { font-family: "Times New Roman", serif; color:#111; background:#fff; margin:0; padding:32px; }
                        .certificate { border: 2px solid #1f2937; padding: 28px; max-width: 820px; margin: 0 auto; }
                        .header { text-align:center; margin-bottom: 22px; }
                        .clinic { font-size: 28px; font-weight: 700; letter-spacing: .5px; }
                        .subtitle { font-size: 13px; color: #444; margin-top: 4px; }
                        .title { margin-top: 16px; font-size: 26px; font-weight: 700; text-decoration: underline; }
                        .meta { margin: 16px 0 20px; font-size: 14px; }
                        .line { margin: 10px 0; font-size: 17px; line-height: 1.6; }
                        .strong { font-weight: 700; }
                        .details { margin-top: 18px; border-collapse: collapse; width: 100%; }
                        .details td { border: 1px solid #c7c7c7; padding: 8px 10px; font-size: 14px; }
                        .details td:first-child { width: 190px; font-weight: 700; background: #f5f5f5; }
                        .footer { margin-top: 42px; display: flex; justify-content: space-between; align-items: flex-end; }
                        .sign { text-align: center; width: 280px; }
                        .sign-line { border-top: 1px solid #000; margin-top: 44px; padding-top: 8px; font-size: 14px; }
                        .note { margin-top: 18px; font-size: 12px; color: #555; }
                    </style>
                </head>
                <body>
                    <div class="certificate">
                        <div class="header">
                            <div class="clinic">CARE CLINIC</div>
                            <div class="subtitle">2, Jalan Dwitasik, Bandar Sri Permaisuri, 56000 Cheras, Kuala Lumpur</div>
                            <div class="title">MEDICAL CERTIFICATE</div>
                        </div>
                        <div class="meta"><span class="strong">Date Issued:</span> ${issueDate}</div>
                        <div class="line">
                            This is to certify that <span class="strong">${patientName}</span>
                            (IC/Patient ID: <span class="strong">${patientIc}</span>)
                            attended our clinic for medical consultation.
                        </div>
                        <table class="details">
                            <tr><td>Appointment Date</td><td>${appointmentDate}</td></tr>
                            <tr><td>Appointment Time</td><td>${appointmentTime}</td></tr>
                            <tr><td>Department</td><td>${department}</td></tr>
                            <tr><td>Attending Doctor</td><td>${doctorName}</td></tr>
                            <tr><td>Reason / Remarks</td><td>${reason}</td></tr>
                        </table>
                        <div class="line" style="margin-top:16px;">
                            This certificate is issued upon patient's request for official purposes.
                        </div>
                        <div class="footer">
                            <div class="note">Ref: APPT-${refNo}</div>
                            <div class="sign">
                                <div class="sign-line">Authorized Medical Officer</div>
                            </div>
                        </div>
                    </div>
                </body>
                </html>
            `;

            const win = window.open('', '_blank');
            if (!win) {
                this.showNotification('Popup blocked. Please allow popups to save PDF.', 'error');
                return;
            }
            win.document.open();
            win.document.write(certHtml);
            win.document.close();
            win.focus();
            setTimeout(() => win.print(), 350);
        },

        updateStatusFromView: function(id, status, queueStatus) {
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('action', 'update_status');
            formData.append('id', id);
            formData.append('status', status);
            if (queueStatus) formData.append('queue_status', queueStatus);

            fetch('modules/appointments.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    this.showNotification(`Appointment ${status.toLowerCase()}`, 'success');
                    // Refresh local list
                    const idx = this.appointments.findIndex(a => a.id == id);
                    if (idx !== -1) {
                        this.appointments[idx].status = status;
                        if (queueStatus) this.appointments[idx].queue_status = queueStatus;
                    }
                    this.applyFilters();
                    this.renderCalendar();
                    // Hide approve/reject if not pending anymore
                    const approveBtn = document.getElementById('btnApproveAppointment');
                    const rejectBtn = document.getElementById('btnRejectAppointment');
                    if (approveBtn) approveBtn.style.display = 'none';
                    if (rejectBtn) rejectBtn.style.display = 'none';
                } else {
                    this.showNotification(data.message || 'Failed to update status', 'error');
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
            return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
        },
        
        formatTime: function(timeStr) {
            if (!timeStr) return 'N/A';
            const [hours, minutes] = timeStr.split(':');
            const hour = parseInt(hours);
            const ampm = hour >= 12 ? 'PM' : 'AM';
            const displayHour = hour % 12 || 12;
            return `${displayHour}:${minutes} ${ampm}`;
        },
        
        formatDateForCalendar: function(date) {
            const year = date.getFullYear();
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const day = String(date.getDate()).padStart(2, '0');
            return `${year}-${month}-${day}`;
        },
        
        escapeHtml: function(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        },
        
        saveToLocalStorage: function() {
            try {
                localStorage.setItem('appointments_settings', JSON.stringify({
                    view: this.currentView,
                    rowsPerPage: this.rowsPerPage,
                    filters: {
                        status: document.getElementById('statusFilter')?.value || '',
                        date: document.getElementById('dateFilter')?.value || '',
                        sort: document.getElementById('sortSelect')?.value || 'date-desc'
                    }
                }));
            } catch (e) {
                console.warn('Could not save to localStorage:', e);
            }
        },
        
        loadFromLocalStorage: function() {
            try {
                const saved = localStorage.getItem('appointments_settings');
                if (saved) {
                    const settings = JSON.parse(saved);
                    if (settings.rowsPerPage) {
                        this.rowsPerPage = settings.rowsPerPage;
                        document.getElementById('rowsPerPage').value = settings.rowsPerPage;
                    }
                    if (settings.filters) {
                        if (settings.filters.status) document.getElementById('statusFilter').value = settings.filters.status;
                        if (settings.filters.date) document.getElementById('dateFilter').value = settings.filters.date;
                        if (settings.filters.sort) document.getElementById('sortSelect').value = settings.filters.sort;
                    }
                    this.applyFilters();
                }
            } catch (e) {
                console.warn('Could not load from localStorage:', e);
            }
        }
    };
    
    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => AppointmentsManager.init());
    } else {
        AppointmentsManager.init();
    }
    
    // Save settings on change
    ['statusFilter', 'dateFilter', 'sortSelect', 'rowsPerPage'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => {
                setTimeout(() => AppointmentsManager.saveToLocalStorage(), 100);
            });
        }
    });
})();
</script>

<?php
if (isset($conn) && $conn instanceof mysqli) {
    @$conn->close();
}
?>
