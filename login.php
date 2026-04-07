<?php
require_once 'config/database.php';
require_once 'config/session.php';

// If already logged in, redirect based on role
if (isLoggedIn()) {
    if (isAdmin()) {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: dashboard.php');
    }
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
        $stmt = $conn->prepare("SELECT id, email, password, role, name FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                loginUser($user['id'], $user['email'], $user['role']);
                
                // Redirect based on role
                if ($user['role'] === 'admin') {
                    header('Location: admin/dashboard.php');
                } elseif ($user['role'] === 'doctor') {
                    header('Location: doctor/dashboard.php');
                } else {
                    header('Location: dashboard.php');
                }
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
    <title>Login - MedHospital</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="admin-container">
        <div class="admin-card fade-in">
            <h2>Patient Login</h2>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" required autofocus>
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%;">Login</button>
            </form>
            
            <div style="margin: 14px 0; text-align:center; color: var(--text-muted);">or</div>
            <div style="display:flex; justify-content:center;">
                <a href="auth/google_start.php" class="btn" style="display:inline-flex; align-items:center; gap:10px; padding:10px 16px; border:1px solid rgba(255,255,255,0.18); background: rgba(255,255,255,0.9); border-radius:10px; color:#000; text-decoration:none;">
                    <img src="https://www.gstatic.com/firebasejs/ui/2.0.0/images/auth/google.svg" alt="" style="height:18px; width:auto;">
                    <span style="color:#000;">Continue with Google</span>
                </a>
            </div>
            
            <p style="text-align: center; margin-top: var(--spacing-md); color: var(--text-light);">
                Don't have an account? <a href="register.php" style="color: var(--primary-blue); text-decoration: none; font-weight: 600;">Register here</a>
            </p>
            
            <p style="text-align: center; margin-top: var(--spacing-sm);">
                <a href="index.php" style="color: var(--text-light); text-decoration: none; font-size: 0.9rem;">← Back to Home</a>
            </p>
            
            <p style="text-align: center; margin-top: var(--spacing-sm);">
                <a href="admin/login.php" style="color: var(--text-light); text-decoration: none; font-size: 0.85rem;">Admin Login</a>
            </p>
        </div>
    </div>
</body>
</html>
