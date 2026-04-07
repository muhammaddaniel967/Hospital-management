<?php
require_once 'config/database.php';
require_once 'config/session.php';

// Allow both patient and doctor dashboards
if (!isLoggedIn() || !(isPatient() || isDoctor())) {
    header('Location: login.php');
    exit();
}

// Handle logout
if (isset($_GET['logout'])) {
    logoutUser();
    header('Location: login.php');
    exit();
}

$conn = getDBConnection();
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['user_role'] ?? 'patient';
$userEmail = isset($_SESSION['user_email']) ? $_SESSION['user_email'] : '';

// Get user information
$stmt = $conn->prepare("SELECT name, email, phone, created_at, doctor_id FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();
$conn->close();

$userName = $user['name'] ?? ($userRole === 'doctor' ? 'Doctor' : 'Patient');
$userPhone = $user['phone'] ?? 'Not provided';
$joinDate = date('F Y', strtotime($user['created_at']));
$doctorId = isset($user['doctor_id']) ? intval($user['doctor_id']) : 0;

// Doctor-only appointments list
$doctorAppointments = [];
if ($userRole === 'doctor' && $doctorId > 0) {
    $conn2 = getDBConnection();
    $stmtA = $conn2->prepare("SELECT id, patient_name, patient_ic, appointment_date, appointment_time, department, status
                              FROM appointments
                              WHERE doctor_id = ?
                              ORDER BY appointment_date DESC, appointment_time DESC
                              LIMIT 100");
    $stmtA->bind_param("i", $doctorId);
    $stmtA->execute();
    $resA = $stmtA->get_result();
    while ($row = $resA->fetch_assoc()) {
        $doctorAppointments[] = $row;
    }
    $stmtA->close();
    $conn2->close();
}

// Patient booking history (online + admin-booked records linked to patient profile)
$patientAppointments = [];
if ($userRole === 'patient') {
    $conn3 = getDBConnection();
    $stmtP = $conn3->prepare("
        SELECT id, appointment_date, appointment_time, department, status, reason, patient_name, patient_ic, doctor_id
        FROM appointments
        WHERE patient_id = ? OR patient_email = ?
        ORDER BY appointment_date DESC, appointment_time DESC
        LIMIT 200
    ");
    if ($stmtP) {
        $stmtP->bind_param("is", $userId, $userEmail);
        $stmtP->execute();
        $resP = $stmtP->get_result();
        while ($row = $resP->fetch_assoc()) {
            $patientAppointments[] = $row;
        }
        $stmtP->close();
    }
    $conn3->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $userRole === 'doctor' ? 'Doctor Dashboard' : 'My Dashboard'; ?> - MedHospital</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .dashboard-header {
            text-align: center;
            margin-bottom: var(--spacing-xl);
        }
        
        .dashboard-content {
            max-width: 1000px;
            margin: 0 auto;
        }
        
        .welcome-card {
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-green));
            color: var(--text-white);
            padding: var(--spacing-xl);
            border-radius: 20px;
            margin-bottom: var(--spacing-lg);
            text-align: center;
            box-shadow: 0 10px 30px rgba(74, 144, 226, 0.3);
        }
        
        .welcome-card h2 {
            color: var(--text-white);
            margin-bottom: var(--spacing-sm);
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: var(--spacing-md);
            margin-bottom: var(--spacing-lg);
        }
        
        .info-card {
            background: var(--bg-secondary);
            padding: var(--spacing-lg);
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
        }
        
        .info-card h3 {
            color: var(--primary-blue);
            margin-bottom: var(--spacing-sm);
            font-size: 1.2rem;
        }
        
        .info-card p {
            color: var(--text-secondary);
            margin: 0;
        }
        
        .action-buttons {
            display: flex;
            gap: var(--spacing-md);
            justify-content: center;
            flex-wrap: wrap;
            margin-top: var(--spacing-lg);
        }
        .history-card { margin-top: var(--spacing-lg); display: none; }
        .history-card.active { display: block; }
        .history-wrap { overflow: auto; max-height: 420px; border-radius: 10px; }
        .history-table { width: 100%; border-collapse: collapse; }
        .history-table th, .history-table td { text-align: left; padding: 10px; border-bottom: 1px solid rgba(255,255,255,0.12); }
        .history-table thead th { position: sticky; top: 0; background: rgba(15, 23, 42, 0.95); }
        .status-pill { padding: 4px 9px; border-radius: 999px; font-size: 12px; font-weight: 700; }
        .status-pending { background: rgba(245, 158, 11, 0.2); color: #fcd34d; }
        .status-approved, .status-confirmed { background: rgba(59, 130, 246, 0.2); color: #93c5fd; }
        .status-completed { background: rgba(34, 197, 94, 0.2); color: #86efac; }
        .status-cancelled, .status-rejected { background: rgba(239, 68, 68, 0.2); color: #fca5a5; }
        .history-actions {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 10px;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="dashboard-content">
            <div class="dashboard-header">
                <h1><?php echo $userRole === 'doctor' ? 'Doctor Dashboard' : 'Patient Dashboard'; ?></h1>
            </div>
            
            <div class="welcome-card fade-in">
                <h2>Welcome back, <?php echo htmlspecialchars($userName); ?>!</h2>
                <p style="font-size: 1.1rem; opacity: 0.9;">We're here to help you manage your healthcare needs.</p>
            </div>
            
            <div class="info-grid">
                <div class="info-card fade-in">
                    <h3>Personal Information</h3>
                    <p><strong>Name:</strong> <?php echo htmlspecialchars($userName); ?></p>
                    <p><strong>Email:</strong> <?php echo htmlspecialchars($userEmail); ?></p>
                    <p><strong>Phone:</strong> <?php echo htmlspecialchars($userPhone); ?></p>
                </div>
                
                <div class="info-card fade-in">
                    <h3>Account Details</h3>
                    <p><strong>Member Since:</strong> <?php echo $joinDate; ?></p>
                    <p><strong>Account Type:</strong> <?php echo htmlspecialchars(ucfirst($userRole)); ?></p>
                    <p><strong>Status:</strong> <span style="color: var(--primary-green); font-weight: 600;">Active</span></p>
                </div>
                
                <div class="info-card fade-in">
                    <h3>Quick Actions</h3>
                    <?php if ($userRole === 'doctor'): ?>
                        <p style="margin-bottom: var(--spacing-sm);">View your appointments</p>
                        <p style="margin-bottom: var(--spacing-sm);">Manage consultation schedule</p>
                        <p>Contact admin support</p>
                    <?php else: ?>
                        <p style="margin-bottom: var(--spacing-sm);">Book an appointment</p>
                        <p style="margin-bottom: var(--spacing-sm);">View medical records</p>
                        <p>Contact support</p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($userRole === 'doctor'): ?>
            <div class="card" style="margin-bottom: var(--spacing-lg);">
                <h3 style="margin-bottom: var(--spacing-md);">My Appointments</h3>
                <div style="overflow:auto;">
                    <table style="width:100%; border-collapse: collapse;">
                        <thead>
                            <tr>
                                <th style="text-align:left; padding:10px; border-bottom:1px solid rgba(255,255,255,0.12);">ID</th>
                                <th style="text-align:left; padding:10px; border-bottom:1px solid rgba(255,255,255,0.12);">Patient</th>
                                <th style="text-align:left; padding:10px; border-bottom:1px solid rgba(255,255,255,0.12);">IC</th>
                                <th style="text-align:left; padding:10px; border-bottom:1px solid rgba(255,255,255,0.12);">Date</th>
                                <th style="text-align:left; padding:10px; border-bottom:1px solid rgba(255,255,255,0.12);">Time</th>
                                <th style="text-align:left; padding:10px; border-bottom:1px solid rgba(255,255,255,0.12);">Department</th>
                                <th style="text-align:left; padding:10px; border-bottom:1px solid rgba(255,255,255,0.12);">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($doctorAppointments)): ?>
                                <tr><td colspan="7" style="padding:12px;">No appointments assigned.</td></tr>
                            <?php else: ?>
                                <?php foreach ($doctorAppointments as $a): ?>
                                    <tr>
                                        <td style="padding:10px;"><?php echo (int)$a['id']; ?></td>
                                        <td style="padding:10px;"><?php echo htmlspecialchars($a['patient_name'] ?? 'N/A'); ?></td>
                                        <td style="padding:10px;"><?php echo htmlspecialchars($a['patient_ic'] ?? 'N/A'); ?></td>
                                        <td style="padding:10px;"><?php echo htmlspecialchars($a['appointment_date'] ?? ''); ?></td>
                                        <td style="padding:10px;"><?php echo htmlspecialchars($a['appointment_time'] ?? ''); ?></td>
                                        <td style="padding:10px;"><?php echo htmlspecialchars($a['department'] ?? ''); ?></td>
                                        <td style="padding:10px;"><?php echo htmlspecialchars($a['status'] ?? 'Pending'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($userRole === 'patient'): ?>
            <div class="card history-card" id="bookingHistoryCard">
                <h3 style="margin-bottom: var(--spacing-md);">Online Appointment Booking History</h3>
                <div class="history-actions">
                    <button type="button" id="btnSaveHistoryPdf" class="btn" style="background:#22c55e;border-color:#16a34a;color:#000;">
                        Save History as PDF
                    </button>
                </div>
                <div class="history-wrap">
                    <table class="history-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Department</th>
                                <th>Status</th>
                                <th>Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($patientAppointments)): ?>
                                <tr><td colspan="6" style="padding:12px;">No appointment history found yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($patientAppointments as $a): ?>
                                    <?php $statusRaw = strtolower((string)($a['status'] ?? 'pending')); ?>
                                    <tr>
                                        <td><?php echo (int)$a['id']; ?></td>
                                        <td><?php echo htmlspecialchars($a['appointment_date'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($a['appointment_time'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($a['department'] ?? ''); ?></td>
                                        <td>
                                            <span class="status-pill status-<?php echo preg_replace('/[^a-z0-9_-]/', '-', $statusRaw); ?>">
                                                <?php echo htmlspecialchars($a['status'] ?? 'Pending'); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($a['reason'] ?? '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
            
            <div class="card" style="text-align: center;">
                <h3 style="margin-bottom: var(--spacing-md);">What would you like to do?</h3>
                <div class="action-buttons">
                    <?php if ($userRole === 'doctor'): ?>
                        <a href="index.php#contact" class="btn btn-secondary">Contact Admin</a>
                    <?php else: ?>
                        <a href="index.php#appointment" class="btn btn-primary">Book Appointment</a>
                        <button type="button" id="btnBookingHistory" class="btn" style="background:#22c55e;border-color:#16a34a;color:#000;">History Booking Online Appointment</button>
                        <a href="index.php#contact" class="btn btn-secondary">Contact Us</a>
                    <?php endif; ?>
                    <a href="index.php" class="btn">Visit Website</a>
                    <a href="dashboard.php?logout=1" class="btn" style="background: transparent; border: 2px solid #FF6B6B; color: #FF6B6B;">Logout</a>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function() {
        const toggleBtn = document.getElementById('btnBookingHistory');
        const card = document.getElementById('bookingHistoryCard');
        const savePdfBtn = document.getElementById('btnSaveHistoryPdf');
        if (!toggleBtn || !card) return;

        function openHistory() {
            card.classList.add('active');
            card.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        function esc(v) {
            return String(v == null ? '' : v)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function saveHistoryPdf() {
            const table = card.querySelector('.history-table');
            if (!table) {
                alert('History table not found.');
                return;
            }
            const rows = Array.from(table.querySelectorAll('tbody tr'));
            const bodyRows = rows.map(tr => {
                const cells = Array.from(tr.querySelectorAll('td'));
                if (!cells.length) return '';
                return `<tr>${cells.map(td => `<td>${esc(td.innerText.trim())}</td>`).join('')}</tr>`;
            }).filter(Boolean).join('');

            const now = new Date();
            const issueDate = now.toLocaleString();
            const logoUrl = `${window.location.origin}/Med_system/assets/images/logo.png`;
            const html = `
                <!doctype html>
                <html>
                <head>
                    <meta charset="utf-8">
                    <title>Care Clinic - Booking History</title>
                    <style>
                        body { font-family: Arial, sans-serif; color:#111; margin:0; padding:24px; }
                        .header { display:flex; align-items:center; gap:14px; margin-bottom:14px; }
                        .logo { width:56px; height:56px; object-fit:contain; }
                        .clinic { font-size:26px; font-weight:700; margin:0; }
                        .sub { margin:2px 0 0 0; font-size:12px; color:#555; }
                        h2 { margin:14px 0; }
                        table { width:100%; border-collapse: collapse; }
                        th, td { border:1px solid #ccc; padding:8px; text-align:left; }
                        th { background:#f3f4f6; }
                        .foot { margin-top:12px; font-size:12px; color:#666; }
                    </style>
                </head>
                <body>
                    <div class="header">
                        <img class="logo" src="${esc(logoUrl)}" alt="Medical logo" onerror="this.style.display='none'">
                        <div>
                            <p class="clinic">Care Clinic</p>
                            <p class="sub">Online Appointment Booking History</p>
                        </div>
                    </div>
                    <h2>Patient Appointment History</h2>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Department</th>
                                <th>Status</th>
                                <th>Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${bodyRows || '<tr><td colspan="6">No booking history found.</td></tr>'}
                        </tbody>
                    </table>
                    <div class="foot">Generated at: ${esc(issueDate)}</div>
                </body>
                </html>
            `;
            const w = window.open('', '_blank');
            if (!w) {
                alert('Popup blocked. Please allow popups to save PDF.');
                return;
            }
            w.document.open();
            w.document.write(html);
            w.document.close();
            w.focus();
            setTimeout(() => w.print(), 300);
        }

        toggleBtn.addEventListener('click', openHistory);
        if (savePdfBtn) {
            savePdfBtn.addEventListener('click', saveHistoryPdf);
        }
        if (window.location.hash === '#booking-history') {
            openHistory();
        }
    })();
    </script>
</body>
</html>
