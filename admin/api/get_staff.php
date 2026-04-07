<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();
header('Content-Type: application/json');
$id = intval($_GET['id'] ?? 0);
$conn = getDBConnection();
$conn->set_charset('utf8mb4');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Ensure schema (so this endpoint never crashes if department column is missing)
try {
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
    $col = $conn->query("SHOW COLUMNS FROM staff LIKE 'department'");
    if ($col && $col->num_rows === 0) {
        $conn->query("ALTER TABLE staff ADD COLUMN department VARCHAR(100) NOT NULL DEFAULT 'General' AFTER role");
    }
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'data' => [], 'message' => 'SQL error: ' . $e->getMessage()]);
    $conn->close();
    exit;
}

$stmt = $conn->prepare("SELECT * FROM staff WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
if ($row) {
    echo json_encode(['success' => true, 'data' => $row, 'message' => '']);
} else {
    echo json_encode(['success' => false, 'data' => [], 'message' => 'Staff not found']);
}
$stmt->close();
$conn->close();
?>
