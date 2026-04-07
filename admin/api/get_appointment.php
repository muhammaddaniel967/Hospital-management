<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

header('Content-Type: application/json');

$id = intval($_GET['id'] ?? 0);
$conn = getDBConnection();

$stmt = $conn->prepare("SELECT * FROM appointments WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    echo json_encode($row);
} else {
    echo json_encode(['error' => 'Appointment not found']);
}

$stmt->close();
$conn->close();
?>
