<?php
/**
 * Chat Tables Setup Script
 * Creates chat_settings and chat_faq tables if they don't exist
 * Can be called manually or automatically from admin
 */

require_once 'database.php';

function setupChatTables() {
    $conn = getDBConnection();
    
    if ($conn->connect_error) {
        return [
            'success' => false,
            'message' => 'Database connection failed: ' . $conn->connect_error
        ];
    }
    
    try {
        // Chat Settings table
        $sql = "CREATE TABLE IF NOT EXISTS chat_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL DEFAULT 'MedHospital Chat',
            welcome_message TEXT NOT NULL DEFAULT 'Hi! How can I help you today?',
            fallback_message TEXT NOT NULL DEFAULT 'Sorry, I''m not sure. Please contact us.',
            business_hours_message TEXT DEFAULT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        if (!$conn->query($sql)) {
            throw new Exception('Failed to create chat_settings table: ' . $conn->error);
        }
        
        // Insert default chat settings if table is empty
        $result = $conn->query("SELECT COUNT(*) as count FROM chat_settings");
        if ($result) {
            $row = $result->fetch_assoc();
            if ($row['count'] == 0) {
                $insertSql = "INSERT INTO chat_settings (title, welcome_message, fallback_message) VALUES ('MedHospital Chat', 'Hi! How can I help you today?', 'Sorry, I''m not sure. Please contact us.')";
                if (!$conn->query($insertSql)) {
                    throw new Exception('Failed to insert default chat settings: ' . $conn->error);
                }
            }
        }
        
        // Chat FAQ table
        $sql = "CREATE TABLE IF NOT EXISTS chat_faq (
            id INT AUTO_INCREMENT PRIMARY KEY,
            keyword VARCHAR(255) NOT NULL,
            answer TEXT NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_keyword (keyword)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        if (!$conn->query($sql)) {
            throw new Exception('Failed to create chat_faq table: ' . $conn->error);
        }
        
        // Insert default FAQs if table is empty
        $result = $conn->query("SELECT COUNT(*) as count FROM chat_faq");
        if ($result) {
            $row = $result->fetch_assoc();
            if ($row['count'] == 0) {
                $defaultFAQs = [
                    ['appointment', 'To book an appointment, please call us at +60 1158504910 during business hours (8:00 AM - 8:00 PM) or visit our online portal.', 1],
                    ['appointments', 'To book an appointment, please call us at +60 1158504910 during business hours (8:00 AM - 8:00 PM) or visit our online portal.', 1],
                    ['doctor', 'You can view our expert doctors on the "Our Expert Doctors" section of our website. All our doctors are highly qualified and experienced.', 1],
                    ['doctors', 'You can view our expert doctors on the "Our Expert Doctors" section of our website. All our doctors are highly qualified and experienced.', 1],
                    ['pharmacy', 'Our pharmacy is open during business hours. You can get your prescriptions filled at our in-house pharmacy.', 1],
                    ['emergency', 'For emergencies, please call us immediately or visit our emergency department which is available 24/7.', 1],
                    ['contact', 'You can contact us at +60 1158504910 or email us at danieljka16@gmail.com. Our business hours are 8:00 AM - 8:00 PM.', 1],
                    ['hours', 'Our business hours are 8:00 AM - 8:00 PM. Emergency services are available 24/7.', 1]
                ];
                
                $stmt = $conn->prepare("INSERT INTO chat_faq (keyword, answer, is_active) VALUES (?, ?, ?)");
                if ($stmt) {
                    foreach ($defaultFAQs as $faq) {
                        $stmt->bind_param("ssi", $faq[0], $faq[1], $faq[2]);
                        $stmt->execute();
                    }
                    $stmt->close();
                }
            }
        }
        
        $conn->close();
        
        return [
            'success' => true,
            'message' => 'Chat tables created successfully'
        ];
        
    } catch (Exception $e) {
        $conn->close();
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

// If called directly, run setup and return JSON
if (basename($_SERVER['PHP_SELF']) === 'setup_chat_tables.php') {
    header('Content-Type: application/json');
    $result = setupChatTables();
    echo json_encode($result);
}
