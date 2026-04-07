<?php
require_once '../config/database.php';
require_once '../config/session.php';

// If already logged in, redirect to dashboard
if (isAdmin()) {
    header('Location: dashboard.php');
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
 
    if (empty($email) || empty($password)) {
        $error = 'Please fill in all fields.';
        } else {
        $conn = getDBConnection();
        $stmt = $conn->prepare("SELECT id, email, password, role FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password']) && $user['role'] === 'admin') {
                loginUser($user['id'], $user['email'], $user['role']);
                header('Location: dashboard.php');
                exit();
            }
        }
        
        $error = 'Invalid email or password.';
        $stmt->close();
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - MedHospital</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="admin-container">
        <div class="admin-card fade-in">
            <h2>Admin Login</h2>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="text" id="email" name="email" required autofocus>
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                </div>
                
                <button type="submit" class="btn btn-primary" style="width: 100%;">Login</button>
            </form>
            
            <p style="text-align: center; margin-top: var(--spacing-md); color: var(--text-muted);">
                <a href="register.php" style="color: var(--gold-primary); text-decoration: none;">Register New Admin</a>
            </p>
            
            <p style="text-align: center; margin-top: var(--spacing-sm);">
                <a href="../index.php" style="color: var(--text-muted); text-decoration: none; font-size: 0.9rem;">← Back to Website</a>
            </p>
        </div>
    </div>
</body>
</html>
