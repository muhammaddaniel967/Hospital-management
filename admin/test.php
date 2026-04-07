<?php
// Test file to check if admin access works
require_once '../config/database.php';
require_once '../config/session.php';

echo "<h1>Admin Test Page</h1>";
echo "<p>Session Status: " . (session_status() === PHP_SESSION_ACTIVE ? "Active" : "Not Active") . "</p>";

if (isLoggedIn()) {
    echo "<p>Logged In: Yes</p>";
    echo "<p>User ID: " . ($_SESSION['user_id'] ?? 'Not set') . "</p>";
    echo "<p>User Email: " . ($_SESSION['user_email'] ?? 'Not set') . "</p>";
    echo "<p>User Role: " . ($_SESSION['user_role'] ?? 'Not set') . "</p>";
    echo "<p>Is Admin: " . (isAdmin() ? "Yes" : "No") . "</p>";
} else {
    echo "<p>Logged In: No</p>";
    echo "<p><a href='login.php'>Go to Login</a></p>";
}

echo "<hr>";
echo "<h2>Database Test</h2>";
try {
    $conn = getDBConnection();
    echo "<p>Database Connection: Success</p>";
    
    // Test if tables exist
    $tables = ['users', 'doctors', 'appointments', 'staff', 'pharmacy', 'patient_orders'];
    foreach ($tables as $table) {
        $result = $conn->query("SHOW TABLES LIKE '$table'");
        echo "<p>Table '$table': " . ($result->num_rows > 0 ? "Exists" : "Missing") . "</p>";
    }
    
    $conn->close();
} catch (Exception $e) {
    echo "<p>Database Error: " . $e->getMessage() . "</p>";
}
?>
