<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();
header('Content-Type: application/json');
$patient_id = intval($_GET['patient_id'] ?? 0);
$conn = getDBConnection();
$stmt = $conn->prepare("SELECT * FROM patient_orders WHERE patient_id = ? ORDER BY created_at DESC");
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$result = $stmt->get_result();
$orders = [];
while ($row = $result->fetch_assoc()) {
    $orders[] = $row;
}
echo json_encode($orders);
$stmt->close();
$conn->close();
?>
