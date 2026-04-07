<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_role']);
}

// Check if user is admin
function isAdmin() {
    return isLoggedIn() && $_SESSION['user_role'] === 'admin';
}

// Check if user is patient
function isPatient() {
    return isLoggedIn() && $_SESSION['user_role'] === 'patient';
}

// Check if user is doctor
function isDoctor() {
    return isLoggedIn() && $_SESSION['user_role'] === 'doctor';
}

// Require admin access - redirect to login if not admin
function requireAdmin() {
    if (!isAdmin()) {
        header('Location: /Med_system/admin/login.php');
        exit();
    }
}

// Require patient access - redirect to login if not patient
function requirePatient() {
    if (!isPatient()) {
        header('Location: /Med_system/login.php');
        exit();
    }
}

// Login user
function loginUser($userId, $userEmail, $userRole) {
    $_SESSION['user_id'] = $userId;
    $_SESSION['user_email'] = $userEmail;
    $_SESSION['user_role'] = $userRole;
}

// Logout user
function logoutUser() {
    session_unset();
    session_destroy();
}

// Auto logout after inactivity.
// Patients must be logged out after 3 minutes of inactivity.
$SESSION_INACTIVITY_TIMEOUT_SECONDS = 15 * 60; // default
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'patient') {
    $SESSION_INACTIVITY_TIMEOUT_SECONDS = 3 * 60;
}

// Only enforce for authenticated sessions.
if (isLoggedIn()) {
    if (isset($_SESSION['last_activity']) && is_numeric($_SESSION['last_activity'])) {
        $lastActivity = (int)$_SESSION['last_activity'];
        if ($lastActivity > 0 && (time() - $lastActivity) > $SESSION_INACTIVITY_TIMEOUT_SECONDS) {
            $role = $_SESSION['user_role'] ?? '';
            logoutUser();

            $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
            $xhr = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
            $expectsJson = (strpos($accept, 'application/json') !== false) ||
                (strtolower($xhr) === 'xmlhttprequest');

            if ($expectsJson) {
                header('Content-Type: application/json', true, 401);
                echo json_encode([
                    'success' => false,
                    'message' => 'Session expired due to inactivity. Please login again.'
                ]);
                exit();
            }

            if ($role === 'admin') {
                header('Location: /Med_system/admin/login.php');
            } else {
                header('Location: /Med_system/login.php');
            }
            exit();
        }
    }

    // Refresh activity timestamp on every request.
    $_SESSION['last_activity'] = time();
}
?>
