<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'med_hospital');

// Create database connection
function getDBConnection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    return $conn;
}

// Initialize database and tables
function initDatabase() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS);
    
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    // Create database if it doesn't exist
    $sql = "CREATE DATABASE IF NOT EXISTS " . DB_NAME;
    $conn->query($sql);
    $conn->close();
    
    // Connect to the database
    $conn = getDBConnection();
    
    // Create users table
    $sql = "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(255) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        role VARCHAR(50) NOT NULL DEFAULT 'patient',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    $conn->query($sql);
    
    // Add name and phone columns if they don't exist (for patient info)
    $columns = $conn->query("SHOW COLUMNS FROM users LIKE 'name'");
    if ($columns->num_rows == 0) {
        $conn->query("ALTER TABLE users ADD COLUMN name VARCHAR(255) NULL AFTER email");
    }
    
    $columns = $conn->query("SHOW COLUMNS FROM users LIKE 'phone'");
    if ($columns->num_rows == 0) {
        $conn->query("ALTER TABLE users ADD COLUMN phone VARCHAR(20) NULL AFTER name");
    }

    // Link user account to doctor profile when role = doctor
    $columns = $conn->query("SHOW COLUMNS FROM users LIKE 'doctor_id'");
    if ($columns->num_rows == 0) {
        $conn->query("ALTER TABLE users ADD COLUMN doctor_id INT NULL AFTER role");
    }
    
    // Check if admin user exists, if not create it
    $checkAdmin = $conn->query("SELECT id FROM users WHERE email = 'MEDHOSPITAL'");
    if ($checkAdmin->num_rows == 0) {
        $hashedPassword = password_hash('Admin1234', PASSWORD_DEFAULT);
        $sql = "INSERT INTO users (email, password, role) VALUES ('MEDHOSPITAL', ?, 'admin')";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $hashedPassword);
        $stmt->execute();
        $stmt->close();
    }
    
    $conn->close();
}

// Initialize database on first run
initDatabase();
?>
