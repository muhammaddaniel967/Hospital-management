<?php
/**
 * Admin Chatbox API
 * Handles CRUD operations for chat settings and FAQs
 */

require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

header('Content-Type: application/json');

// Check if tables exist, if not try to create them
function checkAndSetupTables() {
    $conn = getDBConnection();
    
    // Check if chat_settings table exists
    $result = $conn->query("SHOW TABLES LIKE 'chat_settings'");
    $settingsExists = $result && $result->num_rows > 0;
    
    // Check if chat_faq table exists
    $result = $conn->query("SHOW TABLES LIKE 'chat_faq'");
    $faqExists = $result && $result->num_rows > 0;
    
    $conn->close();
    
    if (!$settingsExists || !$faqExists) {
        // Try to setup tables
        require_once '../../config/setup_chat_tables.php';
        $setupResult = setupChatTables();
        return $setupResult['success'];
    }
    
    return true;
}

// Auto-setup tables if missing
if (!checkAndSetupTables()) {
    // If setup failed, return error but don't crash
    // The frontend will show a friendly message
}

$conn = getDBConnection();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    switch ($method) {
        case 'GET':
            handleGet($conn, $action);
            break;
        case 'POST':
            handlePost($conn, $action);
            break;
        default:
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    }
} catch (Exception $e) {
    // Check if error is about missing table
    $errorMsg = $e->getMessage();
    if (strpos($errorMsg, "doesn't exist") !== false || strpos($errorMsg, "Unknown table") !== false) {
        echo json_encode([
            'success' => false,
            'message' => 'Database tables are missing. Please run the setup script.',
            'error_type' => 'missing_tables',
            'setup_url' => '../../config/setup_chat_tables.php'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => $errorMsg]);
    }
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}

function handleGet($conn, $action) {
    if ($action === 'settings') {
        // Check if table exists first
        $tableCheck = $conn->query("SHOW TABLES LIKE 'chat_settings'");
        if (!$tableCheck || $tableCheck->num_rows == 0) {
            echo json_encode([
                'success' => false,
                'message' => 'Chat settings table does not exist. Please run the setup script.',
                'error_type' => 'missing_table'
            ]);
            return;
        }
        
        $stmt = $conn->prepare("SELECT id, title, welcome_message, fallback_message, business_hours_message FROM chat_settings ORDER BY id DESC LIMIT 1");
        if (!$stmt) {
            echo json_encode([
                'success' => false,
                'message' => 'Database error: ' . $conn->error,
                'error_type' => 'database_error'
            ]);
            return;
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        $settings = $result->fetch_assoc();
        $stmt->close();
        
        if (!$settings) {
            $settings = [
                'id' => 0,
                'title' => 'MedHospital Chat',
                'welcome_message' => 'Hi! How can I help you today?',
                'fallback_message' => 'Sorry, I\'m not sure. Please contact us.',
                'business_hours_message' => null
            ];
        }
        
        echo json_encode(['success' => true, 'data' => $settings]);
    } elseif ($action === 'faqs') {
        // Check if table exists first
        $tableCheck = $conn->query("SHOW TABLES LIKE 'chat_faq'");
        if (!$tableCheck || $tableCheck->num_rows == 0) {
            echo json_encode([
                'success' => false,
                'message' => 'Chat FAQ table does not exist. Please run the setup script.',
                'error_type' => 'missing_table'
            ]);
            return;
        }
        
        $stmt = $conn->prepare("SELECT id, keyword, answer, is_active, created_at, updated_at FROM chat_faq ORDER BY keyword ASC");
        if (!$stmt) {
            echo json_encode([
                'success' => false,
                'message' => 'Database error: ' . $conn->error,
                'error_type' => 'database_error'
            ]);
            return;
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $faqs = [];
        while ($row = $result->fetch_assoc()) {
            $faqs[] = $row;
        }
        $stmt->close();
        
        echo json_encode(['success' => true, 'data' => $faqs]);
    } elseif ($action === 'faq') {
        $id = intval($_GET['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid ID']);
            return;
        }
        
        // Check if table exists first
        $tableCheck = $conn->query("SHOW TABLES LIKE 'chat_faq'");
        if (!$tableCheck || $tableCheck->num_rows == 0) {
            echo json_encode([
                'success' => false,
                'message' => 'Chat FAQ table does not exist. Please run the setup script.',
                'error_type' => 'missing_table'
            ]);
            return;
        }
        
        $stmt = $conn->prepare("SELECT id, keyword, answer, is_active FROM chat_faq WHERE id = ?");
        if (!$stmt) {
            echo json_encode([
                'success' => false,
                'message' => 'Database error: ' . $conn->error,
                'error_type' => 'database_error'
            ]);
            return;
        }
        
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $faq = $result->fetch_assoc();
        $stmt->close();
        
        if ($faq) {
            echo json_encode(['success' => true, 'data' => $faq]);
        } else {
            echo json_encode(['success' => false, 'message' => 'FAQ not found']);
        }
    }
}

function handlePost($conn, $action) {
    if ($action === 'save_settings') {
        // Check if table exists first
        $tableCheck = $conn->query("SHOW TABLES LIKE 'chat_settings'");
        if (!$tableCheck || $tableCheck->num_rows == 0) {
            echo json_encode([
                'success' => false,
                'message' => 'Chat settings table does not exist. Please run the setup script.',
                'error_type' => 'missing_table'
            ]);
            return;
        }
        
        $id = intval($_POST['id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $welcome_message = trim($_POST['welcome_message'] ?? '');
        $fallback_message = trim($_POST['fallback_message'] ?? '');
        $business_hours_message = trim($_POST['business_hours_message'] ?? '');
        
        if (empty($title)) {
            echo json_encode(['success' => false, 'message' => 'Title is required']);
            return;
        }
        
        if (empty($welcome_message)) {
            echo json_encode(['success' => false, 'message' => 'Welcome message is required']);
            return;
        }
        
        if (empty($fallback_message)) {
            echo json_encode(['success' => false, 'message' => 'Fallback message is required']);
            return;
        }
        
        if ($id > 0) {
            // Update existing
            $stmt = $conn->prepare("UPDATE chat_settings SET title = ?, welcome_message = ?, fallback_message = ?, business_hours_message = ? WHERE id = ?");
            $stmt->bind_param("ssssi", $title, $welcome_message, $fallback_message, $business_hours_message, $id);
        } else {
            // Insert new
            $stmt = $conn->prepare("INSERT INTO chat_settings (title, welcome_message, fallback_message, business_hours_message) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $title, $welcome_message, $fallback_message, $business_hours_message);
        }
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Settings saved successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
        
    } elseif ($action === 'save_faq') {
        // Check if table exists first
        $tableCheck = $conn->query("SHOW TABLES LIKE 'chat_faq'");
        if (!$tableCheck || $tableCheck->num_rows == 0) {
            echo json_encode([
                'success' => false,
                'message' => 'Chat FAQ table does not exist. Please run the setup script.',
                'error_type' => 'missing_table'
            ]);
            return;
        }
        
        $id = intval($_POST['id'] ?? 0);
        $keyword = trim(strtolower($_POST['keyword'] ?? ''));
        $answer = trim($_POST['answer'] ?? '');
        $is_active = intval($_POST['is_active'] ?? 1);
        
        if (empty($keyword)) {
            echo json_encode(['success' => false, 'message' => 'Keyword is required']);
            return;
        }
        
        if (empty($answer)) {
            echo json_encode(['success' => false, 'message' => 'Answer is required']);
            return;
        }
        
        // Check for duplicate keyword (excluding current ID)
        $checkStmt = $conn->prepare("SELECT id FROM chat_faq WHERE keyword = ? AND id != ?");
        $checkId = $id > 0 ? $id : 0;
        $checkStmt->bind_param("si", $keyword, $checkId);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Keyword already exists']);
            $checkStmt->close();
            return;
        }
        $checkStmt->close();
        
        if ($id > 0) {
            // Update existing
            $stmt = $conn->prepare("UPDATE chat_faq SET keyword = ?, answer = ?, is_active = ? WHERE id = ?");
            $stmt->bind_param("ssii", $keyword, $answer, $is_active, $id);
        } else {
            // Insert new
            $stmt = $conn->prepare("INSERT INTO chat_faq (keyword, answer, is_active) VALUES (?, ?, ?)");
            $stmt->bind_param("ssi", $keyword, $answer, $is_active);
        }
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'FAQ saved successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
        
    } elseif ($action === 'delete_faq') {
        // Check if table exists first
        $tableCheck = $conn->query("SHOW TABLES LIKE 'chat_faq'");
        if (!$tableCheck || $tableCheck->num_rows == 0) {
            echo json_encode([
                'success' => false,
                'message' => 'Chat FAQ table does not exist. Please run the setup script.',
                'error_type' => 'missing_table'
            ]);
            return;
        }
        
        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid ID']);
            return;
        }
        
        $stmt = $conn->prepare("DELETE FROM chat_faq WHERE id = ?");
        if (!$stmt) {
            echo json_encode([
                'success' => false,
                'message' => 'Database error: ' . $conn->error,
                'error_type' => 'database_error'
            ]);
            return;
        }
        
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'FAQ deleted successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
    }
}
