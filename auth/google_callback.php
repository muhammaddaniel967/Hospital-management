<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/oauth.php';
require_once __DIR__ . '/../config/session.php';

session_start();

function json_post(string $url, array $data): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
    $resp = curl_exec($ch);
    if ($resp === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new Exception('cURL error: ' . $err);
    }
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode($resp, true);
    if (!is_array($json)) {
        throw new Exception('Invalid response: ' . substr($resp, 0, 180));
    }
    if ($code >= 400) {
        throw new Exception('HTTP ' . $code . ': ' . ($json['error_description'] ?? $json['error'] ?? 'Unknown error'));
    }
    return $json;
}

try {
    if (!isset($_GET['state']) || !isset($_SESSION['oauth_state']) || $_GET['state'] !== $_SESSION['oauth_state']) {
        throw new Exception('Invalid OAuth state');
    }
    if (!isset($_GET['code'])) {
        throw new Exception('Missing authorization code');
    }

    $code = $_GET['code'];

    // Exchange code for tokens
    $tokenData = json_post('https://oauth2.googleapis.com/token', [
        'code' => $code,
        'client_id' => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri' => GOOGLE_REDIRECT_URI,
        'grant_type' => 'authorization_code'
    ]);

    $idToken = $tokenData['id_token'] ?? null;
    $accessToken = $tokenData['access_token'] ?? null;
    if (!$idToken && !$accessToken) {
        throw new Exception('Failed to obtain tokens');
    }

    // Fetch userinfo
    $ch = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $accessToken]);
    $userinfoResp = curl_exec($ch);
    if ($userinfoResp === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new Exception('cURL error: ' . $err);
    }
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $userinfo = json_decode($userinfoResp, true);
    if (!is_array($userinfo)) {
        throw new Exception('Invalid userinfo response');
    }
    if ($code >= 400) {
        throw new Exception('Failed to fetch userinfo (HTTP ' . $code . ')');
    }

    $googleId = $userinfo['sub'] ?? '';
    $email = $userinfo['email'] ?? '';
    $name = $userinfo['name'] ?? ($userinfo['given_name'] ?? 'Patient');
    if ($googleId === '' || $email === '') {
        throw new Exception('Missing required profile fields');
    }

    $conn = getDBConnection();
    $conn->set_charset('utf8mb4');

    // Ensure users table has google_id and role columns
    $conn->query("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255),
        email VARCHAR(255) UNIQUE,
        password VARCHAR(255),
        role VARCHAR(50) DEFAULT 'patient',
        google_id VARCHAR(255) UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
    $hasGoogleId = $conn->query("SHOW COLUMNS FROM users LIKE 'google_id'");
    if ($hasGoogleId && $hasGoogleId->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN google_id VARCHAR(255) UNIQUE");
    }
    $hasRole = $conn->query("SHOW COLUMNS FROM users LIKE 'role'");
    if ($hasRole && $hasRole->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN role VARCHAR(50) DEFAULT 'patient'");
    }

    // Find by google_id
    $stmt = $conn->prepare("SELECT id, name, email, role FROM users WHERE google_id = ?");
    $stmt->bind_param('s', $googleId);
    $stmt->execute();
    $res = $stmt->get_result();
    $user = $res->fetch_assoc();
    $stmt->close();

    if (!$user) {
        // Try by email, then link google_id
        $stmt = $conn->prepare("SELECT id, name, email, role FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $res = $stmt->get_result();
        $user = $res->fetch_assoc();
        $stmt->close();

        if ($user) {
            $stmt = $conn->prepare("UPDATE users SET google_id = ?, updated_at = NOW() WHERE id = ?");
            $stmt->bind_param('si', $googleId, $user['id']);
            $stmt->execute();
            $stmt->close();
        } else {
            // Create new patient user
            $role = 'patient';
            $stmt = $conn->prepare("INSERT INTO users (name, email, role, google_id) VALUES (?, ?, ?, ?)");
            $stmt->bind_param('ssss', $name, $email, $role, $googleId);
            $stmt->execute();
            $newId = $stmt->insert_id;
            $stmt->close();

            $user = ['id' => $newId, 'name' => $name, 'email' => $email, 'role' => 'patient'];
        }
    }

    // Set session for logged-in patient
    $_SESSION['id'] = (int)$user['id'];
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['name'] = $user['name'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['role'] = $user['role'] ?: 'patient';
    $_SESSION['last_activity'] = time();

    // Redirect
    header('Location: /Med_system/dashboard.php');
    exit;
} catch (Throwable $e) {
    http_response_code(302);
    $msg = urlencode('OAuth error: ' . $e->getMessage());
    header('Location: /Med_system/login.php?error=' . $msg);
    exit;
}

