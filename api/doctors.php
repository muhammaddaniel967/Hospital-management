<?php
/**
 * Public Doctors API
 * Returns ACTIVE doctors from the shared MySQL `doctors` table.
 *
 * Output shape:
 * {
 *   success: boolean,
 *   data: [
 *     { id, doctor_name, gender, qualification, specialty, designation, phone, email, day_off, status, created_at }
 *   ]
 * }
 */

require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

$conn = getDBConnection();

try {
    // Only show Active doctors publicly.
    // Backward compatible mapping:
    // - doctor_name falls back to legacy column `name`
    // - specialty falls back to legacy column `specialization`
    // - status falls back to legacy `availability`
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
            created_at
        FROM doctors
        WHERE COALESCE(status, CASE WHEN availability = 'Available' THEN 'Active' ELSE 'Inactive' END) = 'Active'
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
        'message' => 'Failed to load doctors: ' . $e->getMessage(),
        'data' => []
    ]);
} finally {
    $conn->close();
}

