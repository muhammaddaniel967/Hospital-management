<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
if (!isLoggedIn() || !isDoctor()) {
    http_response_code(403);
    echo '<div class="glass-card"><p>Unauthorized</p></div>';
    exit();
}

$conn = getDBConnection();
$userId = (int)($_SESSION['user_id'] ?? 0);
$msg = '';
$err = '';

// ensure profile_picture column
$col = $conn->query("SHOW COLUMNS FROM users LIKE 'profile_picture'");
if ($col && $col->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) NULL AFTER phone");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'change_password') {
        $old = $_POST['old_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        if ($old === '' || $new === '') {
            $err = 'Please fill old and new password.';
        } elseif (strlen($new) < 6) {
            $err = 'New password must be at least 6 characters.';
        } else {
            $s = $conn->prepare("SELECT password FROM users WHERE id = ?");
            $s->bind_param("i", $userId);
            $s->execute();
            $r = $s->get_result()->fetch_assoc();
            $s->close();
            if (!$r || !password_verify($old, $r['password'])) {
                $err = 'Old password is incorrect.';
            } else {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $u = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $u->bind_param("si", $hash, $userId);
                $u->execute();
                $u->close();
                $msg = 'Password changed successfully.';
            }
        }
    } elseif (isset($_POST['action']) && $_POST['action'] === 'update_profile') {
        $name = trim($_POST['name'] ?? '');
        $picPath = null;
        if (!empty($_FILES['profile_picture']['name']) && isset($_FILES['profile_picture']['tmp_name'])) {
            $dir = '../../uploads/profile';
            if (!is_dir($dir)) mkdir($dir, 0777, true);
            $ext = strtolower(pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg','jpeg','png','webp'])) {
                $err = 'Invalid image format. Use jpg, png, or webp.';
            } else {
                $file = 'doctor_' . $userId . '_' . time() . '.' . $ext;
                $target = $dir . '/' . $file;
                if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $target)) {
                    $picPath = 'uploads/profile/' . $file;
                } else {
                    $err = 'Failed to upload image.';
                }
            }
        }
        if ($err === '') {
            if ($picPath) {
                $u = $conn->prepare("UPDATE users SET name = ?, profile_picture = ? WHERE id = ?");
                $u->bind_param("ssi", $name, $picPath, $userId);
            } else {
                $u = $conn->prepare("UPDATE users SET name = ? WHERE id = ?");
                $u->bind_param("si", $name, $userId);
            }
            $u->execute();
            $u->close();
            $msg = 'Profile updated successfully.';
        }
    }
}

$s = $conn->prepare("SELECT name, email, profile_picture FROM users WHERE id = ?");
$s->bind_param("i", $userId);
$s->execute();
$me = $s->get_result()->fetch_assoc();
$s->close();
$conn->close();

$name = $me['name'] ?? 'Doctor';
$email = $me['email'] ?? '';
$pic = $me['profile_picture'] ?? '';
?>
<div class="glass-card">
    <h3><i class="fas fa-user-circle"></i> My Profile</h3>
    <?php if ($msg): ?><p style="color:#22c55e;"><?php echo htmlspecialchars($msg); ?></p><?php endif; ?>
    <?php if ($err): ?><p style="color:#ef4444;"><?php echo htmlspecialchars($err); ?></p><?php endif; ?>

    <div style="display:grid; grid-template-columns: 180px 1fr; gap:20px; align-items:start;">
        <div style="text-align:center;">
            <?php if ($pic): ?>
                <img src="../<?php echo htmlspecialchars($pic); ?>" alt="Profile" style="width:140px;height:140px;border-radius:50%;object-fit:cover;border:2px solid rgba(255,255,255,0.2);">
            <?php else: ?>
                <div style="width:140px;height:140px;border-radius:50%;background:rgba(255,255,255,0.08);display:flex;align-items:center;justify-content:center;margin:0 auto;">
                    <i class="fas fa-user-md" style="font-size:40px;color:#94a3b8;"></i>
                </div>
            <?php endif; ?>
        </div>
        <div>
            <form method="POST" enctype="multipart/form-data" style="margin-bottom:18px;">
                <input type="hidden" name="action" value="update_profile">
                <div style="margin-bottom:10px;">
                    <label>Name</label>
                    <input type="text" name="name" value="<?php echo htmlspecialchars($name); ?>" required style="width:100%;padding:10px;">
                </div>
                <div style="margin-bottom:10px;">
                    <label>Email</label>
                    <input type="email" value="<?php echo htmlspecialchars($email); ?>" disabled style="width:100%;padding:10px;">
                </div>
                <div style="margin-bottom:10px;">
                    <label>Profile Picture</label>
                    <input type="file" name="profile_picture" accept=".jpg,.jpeg,.png,.webp" style="width:100%;padding:10px;">
                </div>
                <button type="submit" class="btn btn-primary">Update Profile</button>
            </form>

            <form method="POST">
                <input type="hidden" name="action" value="change_password">
                <div style="margin-bottom:10px;">
                    <label>Old Password</label>
                    <input type="password" name="old_password" required style="width:100%;padding:10px;">
                </div>
                <div style="margin-bottom:10px;">
                    <label>New Password</label>
                    <input type="password" name="new_password" required minlength="6" style="width:100%;padding:10px;">
                </div>
                <button type="submit" class="btn btn-success">Change Password</button>
            </form>
        </div>
    </div>
</div>

