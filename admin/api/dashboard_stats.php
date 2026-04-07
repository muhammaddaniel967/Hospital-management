<?php
require_once '../../config/database.php';
require_once '../../config/session.php';

requireAdmin();

header('Content-Type: application/json');

$conn = getDBConnection();

// Define low stock threshold (quantity <= threshold is considered low)
$LOW_STOCK_THRESHOLD = 10;

try {
    // Total Patients
    // NOTE: This project stores patients in `users` with role='patient' (no separate `patients` table).
    $totalPatients = 0;
    $stmt = $conn->prepare("SELECT COUNT(*) AS count FROM users WHERE role = ?");
    $role = 'patient';
    $stmt->bind_param("s", $role);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $totalPatients = intval($res['count'] ?? 0);
    $stmt->close();

    // Total Doctors (counts all doctors in the system)
    $totalDoctors = 0;
    $stmt = $conn->prepare("SELECT COUNT(*) AS count FROM doctors");
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $totalDoctors = intval($res['count'] ?? 0);
    $stmt->close();

    // Pharmacy Items (medicines table)
    $totalPharmacyItems = 0;
    $stmt = $conn->prepare("SELECT COUNT(*) AS count FROM medicines");
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $totalPharmacyItems = intval($res['count'] ?? 0);
    $stmt->close();

    // Appointments Today (appointment_date = CURRENT_DATE)
    $appointmentsToday = 0;
    $stmt = $conn->prepare("SELECT COUNT(*) AS count FROM appointments WHERE appointment_date = CURDATE()");
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $appointmentsToday = intval($res['count'] ?? 0);
    $stmt->close();

    // Low Stock Medicines (stock_qty <= reorder_level)
    $lowStockItems = 0;
    $stmt = $conn->prepare("SELECT COUNT(*) AS count FROM medicines WHERE stock_qty <= reorder_level");
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $lowStockItems = intval($res['count'] ?? 0);
    $stmt->close();

    echo json_encode([
        'success' => true,
        'data' => [
            'totalPatients' => $totalPatients,
            'totalDoctors' => $totalDoctors,
            'pharmacyItems' => $totalPharmacyItems,
            'appointmentsToday' => $appointmentsToday,
            'lowStockMedicines' => $lowStockItems,
            'lowStockThreshold' => $LOW_STOCK_THRESHOLD
        ]
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} finally {
    $conn->close();
}

