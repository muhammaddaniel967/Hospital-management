<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();
header('Content-Type: application/json');
$id = intval($_GET['id'] ?? 0);
$conn = getDBConnection();
$stmt = $conn->prepare("SELECT * FROM doctors WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
echo json_encode($result->fetch_assoc() ?: ['error' => 'Doctor not found']);
$stmt->close();
$conn->close();
?>
