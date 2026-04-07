<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();
header('Content-Type: application/json');
$id = intval($_GET['id'] ?? 0);
$conn = getDBConnection();

// Add description column if not exists
$columns = $conn->query("SHOW COLUMNS FROM pharmacy LIKE 'description'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE pharmacy ADD COLUMN description TEXT NULL");
}

$stmt = $conn->prepare("SELECT * FROM pharmacy WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$product = $result->fetch_assoc();

if ($product) {
    echo json_encode(['success' => true, 'product' => $product]);
} else {
    echo json_encode(['success' => false, 'error' => 'Product not found']);
}

$stmt->close();
$conn->close();
?>
