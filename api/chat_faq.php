<?php
/**
 * Chat FAQ API
 * Returns active FAQs for chatbot keyword matching
 */

require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

$conn = getDBConnection();

try {
    // Check if table exists first
    $tableCheck = $conn->query("SHOW TABLES LIKE 'chat_faq'");
    if (!$tableCheck || $tableCheck->num_rows == 0) {
        // Return empty array if table doesn't exist
        echo json_encode([
            'success' => true,
            'data' => []
        ]);
        $conn->close();
        return;
    }
    
    $stmt = $conn->prepare("SELECT id, keyword, answer, is_active FROM chat_faq WHERE is_active = 1 ORDER BY keyword ASC");
    if (!$stmt) {
        throw new Exception('Database error: ' . $conn->error);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $faqs = [];
    while ($row = $result->fetch_assoc()) {
        $faqs[] = $row;
    }
    $stmt->close();
    
    echo json_encode([
        'success' => true,
        'data' => $faqs
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to load FAQs: ' . $e->getMessage(),
        'data' => []
    ]);
} finally {
    $conn->close();
}
