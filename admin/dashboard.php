<?php
// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';
require_once '../config/session.php';

// Require admin access
requireAdmin();

// Initialize tables
try {
    require_once '../config/init_tables.php';
} catch (Exception $e) {
    // Log error but continue
    error_log("Table initialization error: " . $e->getMessage());
}

// Handle logout
if (isset($_GET['logout'])) {
    logoutUser();
    header('Location: login.php');
    exit();
}

$conn = getDBConnection();
$userEmail = isset($_SESSION['user_email']) ? $_SESSION['user_email'] : '';

// Get statistics with error handling
$totalPatients = 0;
$totalDoctors = 0;
$upcomingAppointments = 0;
$totalPharmacyItems = 0;
$lowStockItems = 0;
$LOW_STOCK_THRESHOLD = 10;

try {
    $stmt = $conn->prepare("SELECT COUNT(*) AS count FROM users WHERE role = ?");
    $role = 'patient';
    $stmt->bind_param("s", $role);
    $stmt->execute();
    $result = $stmt->get_result();
    $totalPatients = $result ? ($result->fetch_assoc()['count'] ?? 0) : 0;
    $stmt->close();
} catch (Exception $e) {
    error_log("Error getting patients count: " . $e->getMessage());
}

try {
    // Total Doctors counts all doctors in the system (Active + Inactive)
    $stmt = $conn->prepare("SELECT COUNT(*) AS count FROM doctors");
    $stmt->execute();
    $result = $stmt->get_result();
    $totalDoctors = $result ? ($result->fetch_assoc()['count'] ?? 0) : 0;
    $stmt->close();
} catch (Exception $e) {
    error_log("Error getting doctors count: " . $e->getMessage());
}

try {
    // Appointments Today (appointment_date = CURRENT_DATE)
    $stmt = $conn->prepare("SELECT COUNT(*) AS count FROM appointments WHERE appointment_date = CURDATE()");
    $stmt->execute();
    $result = $stmt->get_result();
    $upcomingAppointments = $result ? ($result->fetch_assoc()['count'] ?? 0) : 0;
    $stmt->close();
} catch (Exception $e) {
    error_log("Error getting appointments count: " . $e->getMessage());
}

try {
    $stmt = $conn->prepare("SELECT COUNT(*) AS count FROM medicines");
    $stmt->execute();
    $result = $stmt->get_result();
    $totalPharmacyItems = $result ? ($result->fetch_assoc()['count'] ?? 0) : 0;
    $stmt->close();
} catch (Exception $e) {
    error_log("Error getting pharmacy count: " . $e->getMessage());
}

try {
    // Low stock = stock_qty <= reorder_level (medicines table)
    $stmt = $conn->prepare("SELECT COUNT(*) AS count FROM medicines WHERE stock_qty <= reorder_level");
    $stmt->execute();
    $result = $stmt->get_result();
    $lowStockItems = $result ? ($result->fetch_assoc()['count'] ?? 0) : 0;
    $stmt->close();
} catch (Exception $e) {
    error_log("Error getting low stock count: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - MedHospital</title>
    <!-- Google Fonts - Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Admin Panel Custom CSS -->
    <link rel="stylesheet" href="assets/css/admin.css">
    <!-- Click Fix CSS - Ensures all buttons/cards are clickable -->
    <link rel="stylesheet" href="assets/css/click-fix.css">
    <!-- Effects CSS - Modern animations and transitions -->
    <link rel="stylesheet" href="assets/css/effects.css">
</head>
<body>
    <div class="admin-wrapper">
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-content">
                <div class="sidebar-header">
                    <h2>MedHospital</h2>
                    <p>Admin Panel</p>
                </div>
                <ul class="sidebar-menu">
                    <li><a href="#" class="menu-item active" data-module="dashboard" data-action="load-module"><i class="fas fa-chart-line"></i> Dashboard</a></li>
                    <li><a href="#" class="menu-item" data-module="appointments" data-action="load-module"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                    <li><a href="#" class="menu-item" data-module="doctors" data-action="load-module"><i class="fas fa-user-md"></i> Doctors</a></li>
                    <li><a href="#" class="menu-item" data-module="staff" data-action="load-module"><i class="fas fa-users"></i> Other Staff</a></li>
                    <li><a href="#" class="menu-item" data-module="patients" data-action="load-module"><i class="fas fa-hospital-user"></i> Patients</a></li>
                    <li><a href="#" class="menu-item" data-module="location" data-action="load-module"><i class="fas fa-map-marker-alt"></i> Location</a></li>
                    <li><a href="#" class="menu-item" data-module="pharmacy" data-action="load-module"><i class="fas fa-pills"></i> Pharmacy</a></li>
                    <li><a href="#" class="menu-item" data-module="chatbox" data-action="load-module"><i class="fas fa-comments"></i> Chatbox</a></li>
                    <li><a href="#" class="menu-item" data-module="reports" data-action="load-module"><i class="fas fa-chart-bar"></i> Reports</a></li>
                    <li><a href="dashboard.php?logout=1" class="menu-item logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                </ul>
            </div>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <div class="content-header">
                <h1 id="page-title">Dashboard</h1>
                <div class="user-info">
                    <span>Welcome, <strong><?php echo htmlspecialchars($userEmail); ?></strong></span>
                    <a href="../index.php" target="_blank">View Website</a>
                </div>
            </div>
            
            <div class="content-area" id="mainContent">
                <!-- Dashboard Content Panel -->
                <div class="content-panel active" id="panel-dashboard">
                    <div class="stats-grid">
                        <div class="stat-card" data-action="load-module" data-module="patients">
                            <h3 id="statTotalPatients"><?php echo $totalPatients; ?></h3>
                            <p><i class="fas fa-hospital-user"></i> Total Patients</p>
                        </div>
                        <div class="stat-card success" data-action="load-module" data-module="doctors">
                            <h3 id="statTotalDoctors"><?php echo $totalDoctors; ?></h3>
                            <p><i class="fas fa-user-md"></i> Total Doctors</p>
                        </div>
                        <div class="stat-card purple" data-action="load-module" data-module="appointments">
                            <h3 id="statAppointmentsToday"><?php echo $upcomingAppointments; ?></h3>
                            <p><i class="fas fa-calendar-check"></i> Appointments Today</p>
                        </div>
                        <div class="stat-card warning" data-action="load-module" data-module="pharmacy">
                            <h3 id="statLowStockMedicines"><?php echo $lowStockItems; ?></h3>
                            <p><i class="fas fa-exclamation-triangle"></i> Low Stock Medicines</p>
                        </div>
                    </div>
                    
                    <div class="stats-grid">
                        <div class="stat-card" data-action="load-module" data-module="pharmacy">
                            <h3 id="statPharmacyItems"><?php echo $totalPharmacyItems; ?></h3>
                            <p><i class="fas fa-pills"></i> Pharmacy Items</p>
                        </div>
                        <div class="stat-card" data-action="load-module" data-module="reports">
                            <h3><i class="fas fa-file-alt"></i></h3>
                            <p>Reports</p>
                        </div>
                    </div>
                    
                    <div class="glass-card">
                        <h3><i class="fas fa-bolt"></i> Quick Actions</h3>
                        <div class="quick-actions">
                            <button type="button" class="btn btn-primary" data-action="load-module" data-module="appointments">
                                <i class="fas fa-calendar-plus"></i> New Appointment
                            </button>
                            <button type="button" class="btn btn-success" data-action="load-module" data-module="doctors">
                                <i class="fas fa-user-plus"></i> Add Doctor
                            </button>
                            <button type="button" class="btn btn-primary" data-action="load-module" data-module="patients">
                                <i class="fas fa-user-plus"></i> Add Patient
                            </button>
                            <button type="button" class="btn btn-success" data-action="load-module" data-module="pharmacy">
                                <i class="fas fa-pills"></i> Pharmacy
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <?php $conn->close(); ?>
    
    <!-- Effects JavaScript -->
    <script src="assets/js/effects.js"></script>
    <!-- Main JavaScript -->
    <script src="js/app.js"></script>
    <!-- Dashboard live stats polling -->
    <script src="js/dashboard-stats.js"></script>
</body>
</html>
