<?php
/**
 * Chat Settings API
 * Returns chatbot settings for public display
 */

require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

$conn = getDBConnection();

try {
    // Check if table exists first
    $tableCheck = $conn->query("SHOW TABLES LIKE 'chat_settings'");
    if (!$tableCheck || $tableCheck->num_rows == 0) {
        // Return default settings if table doesn't exist
        echo json_encode([
            'success' => true,
            'data' => [
                'id' => 0,
                'title' => 'MedHospital Chat',
                'welcome_message' => 'Hi! How can I help you today?',
                'fallback_message' => 'Sorry, I\'m not sure. Please contact us.',
                'business_hours_message' => null
            ]
        ]);
        $conn->close();
        return;
    }
    
    $stmt = $conn->prepare("SELECT id, title, welcome_message, fallback_message, business_hours_message FROM chat_settings ORDER BY id DESC LIMIT 1");
    if (!$stmt) {
        throw new Exception('Database error: ' . $conn->error);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $settings = $result->fetch_assoc();
    $stmt->close();
    
    if (!$settings) {
        // Return default settings if none exist
        $settings = [
            'id' => 0,
            'title' => 'MedHospital Chat',
            'welcome_message' => 'Hi! How can I help you today?',
            'fallback_message' => 'Sorry, I\'m not sure. Please contact us.',
            'business_hours_message' => null
        ];
    }
    
    echo json_encode([
        'success' => true,
        'data' => $settings
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to load chat settings: ' . $e->getMessage(),
        'data' => [
            'title' => 'MedHospital Chat',
            'welcome_message' => 'Hi! How can I help you today?',
            'fallback_message' => 'Sorry, I\'m not sure. Please contact us.',
            'business_hours_message' => null
        ]
    ]);
} finally {
    $conn->close();
}
