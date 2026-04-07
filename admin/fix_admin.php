<?php
// Script to ensure admin user exists
require_once '../config/database.php';

$conn = getDBConnection();

// Check if admin user exists
$checkAdmin = $conn->query("SELECT id, email, role FROM users WHERE email = 'MEDHOSPITAL'");

if ($checkAdmin->num_rows == 0) {
    // Create admin user
    $hashedPassword = password_hash('Admin1234', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (email, password, role) VALUES ('MEDHOSPITAL', ?, 'admin')");
    $stmt->bind_param("s", $hashedPassword);
    
    if ($stmt->execute()) {
        echo "<h2 style='color: green;'>✓ Admin user created successfully!</h2>";
        echo "<p>Email: MEDHOSPITAL</p>";
        echo "<p>Password: Admin1234</p>";
    } else {
        echo "<h2 style='color: red;'>✗ Error creating admin user: " . $stmt->error . "</h2>";
    }
    $stmt->close();
} else {
    $admin = $checkAdmin->fetch_assoc();
    echo "<h2 style='color: blue;'>✓ Admin user already exists!</h2>";
    echo "<p>ID: " . $admin['id'] . "</p>";
    echo "<p>Email: " . $admin['email'] . "</p>";
    echo "<p>Role: " . $admin['role'] . "</p>";
    
    // Verify password
    $stmt = $conn->prepare("SELECT password FROM users WHERE email = 'MEDHOSPITAL'");
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    if (password_verify('Admin1234', $user['password'])) {
        echo "<p style='color: green;'>✓ Password is correct!</p>";
    } else {
        echo "<p style='color: orange;'>⚠ Password doesn't match. Resetting...</p>";
        $hashedPassword = password_hash('Admin1234', PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE email = 'MEDHOSPITAL'");
        $stmt->bind_param("s", $hashedPassword);
        $stmt->execute();
        echo "<p style='color: green;'>✓ Password reset successfully!</p>";
    }
    $stmt->close();
}

echo "<hr>";
echo "<p><a href='login.php'>Go to Login Page</a></p>";
echo "<p><a href='test.php'>Run Diagnostic Test</a></p>";

$conn->close();
?>
