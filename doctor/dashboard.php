<?php
require_once '../config/database.php';
require_once '../config/session.php';

if (!isLoggedIn() || !isDoctor()) {
    header('Location: ../login.php');
    exit();
}

if (isset($_GET['logout'])) {
    logoutUser();
    header('Location: ../login.php');
    exit();
}

$conn = getDBConnection();
$userId = (int)($_SESSION['user_id'] ?? 0);
$userEmail = $_SESSION['user_email'] ?? '';
$stmt = $conn->prepare("SELECT name, doctor_id FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$res = $stmt->get_result();
$me = $res ? $res->fetch_assoc() : null;
$stmt->close();
$conn->close();

$doctorName = $me['name'] ?? 'Doctor';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Panel - MedHospital</title>
    <link rel="stylesheet" href="../admin/assets/css/admin.css">
    <link rel="stylesheet" href="../admin/assets/css/effects.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
<div class="admin-wrapper">
    <aside class="sidebar">
        <div class="sidebar-content">
            <div class="sidebar-header">
                <h2>MedHospital</h2>
                <p>Doctor Panel</p>
            </div>
            <ul class="sidebar-menu">
                <li><a href="#" class="menu-item active" data-module="appointments"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                <li><a href="#" class="menu-item" data-module="patients"><i class="fas fa-hospital-user"></i> Patients</a></li>
                <li><a href="#" class="menu-item" data-module="reports"><i class="fas fa-file-medical"></i> Reports</a></li>
                <li><a href="#" class="menu-item" data-module="profile"><i class="fas fa-user-circle"></i> Profile</a></li>
                <li><a href="dashboard.php?logout=1" class="menu-item logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </div>
    </aside>

    <main class="main-content">
        <div class="content-header">
            <h1 id="page-title">Appointments</h1>
            <div class="user-info">
                <span>Welcome, <strong><?php echo htmlspecialchars($doctorName); ?></strong></span>
                <span><?php echo htmlspecialchars($userEmail); ?></span>
            </div>
        </div>
        <div class="content-area" id="mainContent"></div>
    </main>
</div>

<script>
(function() {
    'use strict';
    const App = {
        current: 'appointments',
        init() {
            document.querySelectorAll('.menu-item[data-module]').forEach(item => {
                item.addEventListener('click', (e) => {
                    e.preventDefault();
                    this.load(item.getAttribute('data-module'));
                });
            });
            this.load('appointments');
        },
        load(module) {
            this.current = module;
            document.querySelectorAll('.menu-item[data-module]').forEach(i => i.classList.toggle('active', i.getAttribute('data-module') === module));
            const titles = { appointments: 'Appointments', patients: 'Patients', reports: 'Reports', profile: 'Profile' };
            const pageTitle = document.getElementById('page-title');
            if (pageTitle) pageTitle.textContent = titles[module] || 'Doctor Panel';
            const content = document.getElementById('mainContent');
            content.innerHTML = '<div class="glass-card"><p>Loading...</p></div>';
            fetch(`modules/${module}.php`)
                .then(r => r.text())
                .then(html => {
                    content.innerHTML = html;
                    this.runInjectedScripts(content);
                })
                .catch(err => { content.innerHTML = `<div class="glass-card"><p style="color:#ef4444;">${err.message}</p></div>`; });
        },
        runInjectedScripts(container) {
            // Scripts inserted via innerHTML do not execute automatically.
            // Recreate script nodes so module-level handlers (View/Edit/Search) can bind.
            const scripts = container.querySelectorAll('script');
            scripts.forEach(oldScript => {
                const newScript = document.createElement('script');
                Array.from(oldScript.attributes).forEach(attr => newScript.setAttribute(attr.name, attr.value));
                newScript.textContent = oldScript.textContent || '';
                oldScript.parentNode.replaceChild(newScript, oldScript);
            });
        }
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => App.init());
    } else {
        App.init();
    }
})();
</script>
</body>
</html>

