<?php
/**
 * Public Expert Doctors API
 * Returns ACTIVE AND EXPERT doctors from the shared MySQL `doctors` table.
 *
 * Output shape:
 * {
 *   success: boolean,
 *   data: [
 *     { id, doctor_name, gender, qualification, specialty, designation, phone, email, day_off, status, is_expert, created_at }
 *   ]
 * }
 */

require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

$conn = getDBConnection();

try {
    // Harden against legacy schema differences (some DBs may miss legacy columns like `name`).
    $cols = $conn->query("SHOW COLUMNS FROM doctors LIKE 'name'");
    if ($cols && $cols->num_rows == 0) {
        $conn->query("ALTER TABLE doctors ADD COLUMN name VARCHAR(255) NOT NULL DEFAULT ''");
        $colsDoctorName = $conn->query("SHOW COLUMNS FROM doctors LIKE 'doctor_name'");
        if ($colsDoctorName && $colsDoctorName->num_rows > 0) {
            $conn->query("UPDATE doctors SET name = doctor_name WHERE (name IS NULL OR name = '') AND doctor_name IS NOT NULL AND doctor_name != ''");
        }
    }
    $cols = $conn->query("SHOW COLUMNS FROM doctors LIKE 'specialization'");
    if ($cols && $cols->num_rows == 0) {
        $conn->query("ALTER TABLE doctors ADD COLUMN specialization VARCHAR(255) DEFAULT NULL");
        $conn->query("UPDATE doctors SET specialization = specialty WHERE (specialization IS NULL OR specialization = '') AND specialty IS NOT NULL AND specialty != ''");
    }

    // Only show Active AND Expert doctors publicly.
    // Backward compatible mapping:
    // - doctor_name falls back to legacy column `name`
    // - specialty falls back to legacy column `specialization`
    // - status falls back to legacy `availability`
    // - is_expert defaults to 0 if column doesn't exist
    $sql = "
        SELECT
            id,
            COALESCE(NULLIF(doctor_name, ''), NULLIF(name, '')) AS doctor_name,
            COALESCE(gender, '') AS gender,
            COALESCE(qualification, '') AS qualification,
            COALESCE(NULLIF(specialty, ''), NULLIF(specialization, '')) AS specialty,
            COALESCE(designation, '') AS designation,
            COALESCE(phone, '') AS phone,
            COALESCE(email, '') AS email,
            COALESCE(day_off, '') AS day_off,
            COALESCE(status, CASE WHEN availability = 'Available' THEN 'Active' ELSE 'Inactive' END) AS status,
            COALESCE(is_expert, 0) AS is_expert,
            created_at
        FROM doctors
        WHERE COALESCE(status, CASE WHEN availability = 'Available' THEN 'Active' ELSE 'Inactive' END) = 'Active'
          AND COALESCE(is_expert, 0) = 1
        ORDER BY doctor_name ASC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $result = $stmt->get_result();

    $doctors = [];
    while ($row = $result->fetch_assoc()) {
        $doctors[] = $row;
    }

    $stmt->close();

    echo json_encode([
        'success' => true,
        'data' => $doctors
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to load expert doctors: ' . $e->getMessage(),
        'data' => []
    ]);
} finally {
    $conn->close();
}
