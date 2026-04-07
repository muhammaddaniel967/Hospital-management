<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

// Show errors inside the module for easier debugging (you can disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

$conn = getDBConnection();
$reportDebug = [];

function reportJsonResponse(bool $success, string $message = '', array $data = [], int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit();
}

function ensureReportsSubmissionSchema(mysqli $conn): void {
    $conn->query("
        CREATE TABLE IF NOT EXISTS department_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            department VARCHAR(120) NOT NULL,
            report_date DATE NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'Pending',
            notes TEXT DEFAULT NULL,
            file_name VARCHAR(255) DEFAULT NULL,
            file_path VARCHAR(255) DEFAULT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
}

function listDepartmentReports(mysqli $conn): array {
    $rows = [];
    $result = $conn->query("SELECT * FROM department_reports ORDER BY report_date DESC, id DESC");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

ensureReportsSubmissionSchema($conn);

// Reports workflow API (send/save/list/update status) handled in this module file.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    try {
        if ($action === 'submit_report') {
            $title = trim($_POST['title'] ?? '');
            $department = trim($_POST['department'] ?? '');
            $reportDate = trim($_POST['report_date'] ?? '');
            $notes = trim($_POST['notes'] ?? '');
            $status = trim($_POST['status'] ?? 'Pending');

            if ($title === '' || $department === '' || $reportDate === '') {
                reportJsonResponse(false, 'Title, Department, and Report Date are required.', [], 400);
            }
            if ($status !== 'Pending' && $status !== 'Approved') {
                $status = 'Pending';
            }

            $uploadFileName = null;
            $uploadRelativePath = null;
            if (isset($_FILES['report_file']) && ($_FILES['report_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES['report_file']['error'] !== UPLOAD_ERR_OK) {
                    reportJsonResponse(false, 'Failed to upload file.', [], 400);
                }

                $allowedExt = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'png', 'jpg', 'jpeg'];
                $originalName = $_FILES['report_file']['name'] ?? 'report_file';
                $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                if (!in_array($ext, $allowedExt, true)) {
                    reportJsonResponse(false, 'Unsupported file type. Allowed: PDF, DOC, DOCX, XLS, XLSX, CSV, PNG, JPG.', [], 400);
                }

                $projectRoot = realpath(__DIR__ . '/../../');
                $uploadDir = $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'reports';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $safeBase = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', pathinfo($originalName, PATHINFO_FILENAME));
                $uploadFileName = $safeBase . '_' . date('Ymd_His') . '.' . $ext;
                $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $uploadFileName;
                if (!move_uploaded_file($_FILES['report_file']['tmp_name'], $targetPath)) {
                    reportJsonResponse(false, 'Failed to save uploaded file.', [], 500);
                }

                // Store path relative to /admin/dashboard.php for opening links in module content.
                $uploadRelativePath = '../uploads/reports/' . $uploadFileName;
            }

            $createdBy = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            $stmt = $conn->prepare("
                INSERT INTO department_reports
                    (title, department, report_date, status, notes, file_name, file_path, created_by)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param(
                'sssssssi',
                $title,
                $department,
                $reportDate,
                $status,
                $notes,
                $uploadFileName,
                $uploadRelativePath,
                $createdBy
            );
            if (!$stmt->execute()) {
                reportJsonResponse(false, 'Database error: ' . $stmt->error, [], 500);
            }
            $stmt->close();
            reportJsonResponse(true, 'Report saved successfully.', listDepartmentReports($conn));
        } elseif ($action === 'update_report_status') {
            $id = (int)($_POST['id'] ?? 0);
            $status = trim($_POST['status'] ?? '');
            if ($id <= 0 || ($status !== 'Pending' && $status !== 'Approved')) {
                reportJsonResponse(false, 'Invalid status update request.', [], 400);
            }
            $stmt = $conn->prepare("UPDATE department_reports SET status = ? WHERE id = ?");
            $stmt->bind_param('si', $status, $id);
            if (!$stmt->execute()) {
                reportJsonResponse(false, 'Database error: ' . $stmt->error, [], 500);
            }
            $stmt->close();
            reportJsonResponse(true, 'Report status updated.', listDepartmentReports($conn));
        } elseif ($action === 'list_reports') {
            reportJsonResponse(true, '', listDepartmentReports($conn));
        }
    } catch (Throwable $e) {
        reportJsonResponse(false, 'Report API error: ' . $e->getMessage(), [], 500);
    }
}

// Helper to safely run COUNT queries
function safeCount(mysqli $conn, string $sql): int {
    global $reportDebug;
    $result = $conn->query($sql);
    if (!$result) {
        $reportDebug[] = "COUNT query failed: " . htmlspecialchars($conn->error) . " | SQL: " . htmlspecialchars($sql);
        return 0;
    }
    $row = $result->fetch_assoc();
    if ($row && isset($row['count'])) {
        return (int)$row['count'];
    }
    return 0;
}

// Helper to safely run SUM queries
function safeSum(mysqli $conn, string $sql): float {
    global $reportDebug;
    $result = $conn->query($sql);
    if (!$result) {
        $reportDebug[] = "SUM query failed: " . htmlspecialchars($conn->error) . " | SQL: " . htmlspecialchars($sql);
        return 0.0;
    }
    $row = $result->fetch_assoc();
    if ($row && isset($row['total']) && $row['total'] !== null) {
        return (float)$row['total'];
    }
    return 0.0;
}

// Get report data (all queries are defensive so missing tables never break the page)
$totalPatients = safeCount($conn, "SELECT COUNT(*) as count FROM users WHERE role = 'patient'");
$totalDoctors = safeCount($conn, "SELECT COUNT(*) as count FROM doctors");
$totalStaff = safeCount($conn, "SELECT COUNT(*) as count FROM staff");
$totalAppointments = safeCount($conn, "SELECT COUNT(*) as count FROM appointments");
$completedAppointments = safeCount($conn, "SELECT COUNT(*) as count FROM appointments WHERE status = 'Completed'");
// Support both legacy 'Scheduled' and newer 'Pending/Confirmed' style
$scheduledAppointments = safeCount($conn, "SELECT COUNT(*) as count FROM appointments WHERE status IN ('Scheduled','Pending','Confirmed')");

// Medicines / pharmacy
$totalMedicines = safeCount($conn, "SELECT COUNT(*) as count FROM medicines");
$totalProducts = safeCount($conn, "SELECT COUNT(*) as count FROM pharmacy");
$inStockProducts = safeCount($conn, "SELECT COUNT(*) as count FROM pharmacy WHERE status = 'In Stock'");
$lowStockProducts = safeCount($conn, "SELECT COUNT(*) as count FROM pharmacy WHERE status = 'Low Stock'");
$outOfStockProducts = safeCount($conn, "SELECT COUNT(*) as count FROM pharmacy WHERE status = 'Out of Stock'");
$totalPharmacyValue = safeSum($conn, "SELECT SUM(quantity * unit_price) as total FROM pharmacy");

// Patient orders – safe even if patient_orders table is missing
$totalOrders = safeCount($conn, "SELECT COUNT(*) as count FROM patient_orders");
$paidOrders = safeCount($conn, "SELECT COUNT(*) as count FROM patient_orders WHERE payment_status = 'Paid'");
$unpaidOrders = safeCount($conn, "SELECT COUNT(*) as count FROM patient_orders WHERE payment_status = 'Unpaid'");
$totalRevenue = safeSum($conn, "SELECT SUM(total_amount) as total FROM patient_orders WHERE payment_status = 'Paid'");

// Daily / Weekly / Monthly appointment summaries
$todayAppointments = safeCount(
    $conn,
    "SELECT COUNT(*) as count FROM appointments WHERE DATE(appointment_date) = CURDATE()"
);
$weekAppointments = safeCount(
    $conn,
    "SELECT COUNT(*) as count FROM appointments WHERE YEARWEEK(appointment_date, 1) = YEARWEEK(CURDATE(), 1)"
);
$monthAppointments = safeCount(
    $conn,
    "SELECT COUNT(*) as count FROM appointments WHERE YEAR(appointment_date) = YEAR(CURDATE()) AND MONTH(appointment_date) = MONTH(CURDATE())"
);

// Department-level appointment stats (defensive: if column missing, we just show empty list)
$departmentStats = [];
$deptResult = $conn->query("
    SELECT 
        COALESCE(NULLIF(department, ''), 'Unassigned') AS department,
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed,
        SUM(CASE WHEN status IN ('Scheduled','Pending','Confirmed') THEN 1 ELSE 0 END) AS scheduled
    FROM appointments
    GROUP BY COALESCE(NULLIF(department, ''), 'Unassigned')
    ORDER BY total DESC
");
if ($deptResult) {
    while ($row = $deptResult->fetch_assoc()) {
        $departmentStats[] = $row;
    }
} else {
    $reportDebug[] = "Department stats query failed: " . htmlspecialchars($conn->error);
}

// Recent appointments – if query fails, use an empty result set
// Use doctor_name column only to avoid unknown-column errors on older schemas.
$recentAppointments = $conn->query("SELECT a.*, u.name as patient_name, d.doctor_name as doctor_name 
    FROM appointments a 
    LEFT JOIN users u ON a.patient_id = u.id 
    LEFT JOIN doctors d ON a.doctor_id = d.id 
    ORDER BY a.created_at DESC LIMIT 10");
if (!$recentAppointments) {
    $reportDebug[] = "Recent appointments query failed: " . htmlspecialchars($conn->error);
    // Create an empty result-like object to avoid PHP notices
    $recentAppointments = new class {
        public $num_rows = 0;
        public function fetch_assoc() { return null; }
    };
}

$savedReports = listDepartmentReports($conn);
?>
<style>
    .reports-root {
        display: flex;
        flex-direction: column;
        gap: var(--spacing-lg);
        color: #e5e7eb;
    }
    .reports-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: var(--spacing-md);
    }
    .report-card {
        background: var(--bg-glass-light);
        padding: var(--spacing-lg);
        border-radius: var(--radius-lg);
        border: 1px solid rgba(148, 163, 184, 0.35);
        box-shadow: 0 18px 45px rgba(15, 23, 42, 0.75);
    }
    .report-card h3 {
        color: #93c5fd;
        margin-bottom: var(--spacing-xs);
        font-size: 1rem;
        text-transform: uppercase;
        letter-spacing: 0.06em;
    }
    .report-card .value {
        font-size: 1.9rem;
        font-weight: 700;
        color: #e5e7eb;
        margin: 4px 0 6px 0;
    }
    .report-card .label {
        color: var(--text-muted);
        font-size: 0.85rem;
    }
    .report-section {
        background: var(--bg-glass-light);
        padding: var(--spacing-lg);
        border-radius: var(--radius-lg);
        border: 1px solid rgba(148, 163, 184, 0.3);
        box-shadow: 0 18px 45px rgba(15, 23, 42, 0.75);
    }
    .report-section h2 {
        color: #bfdbfe;
        margin-bottom: var(--spacing-md);
        font-size: 1.15rem;
        border-bottom: 1px solid rgba(148, 163, 184, 0.4);
        padding-bottom: var(--spacing-xs);
    }
    .report-kpi-row {
        display: flex;
        flex-wrap: wrap;
        gap: var(--spacing-md);
        margin-bottom: var(--spacing-md);
        font-size: 0.9rem;
        color: var(--text-muted);
    }
    .report-kpi-pill {
        padding: 4px 10px;
        border-radius: 999px;
        background: rgba(30, 64, 175, 0.45);
        border: 1px solid rgba(129, 140, 248, 0.7);
        color: #e5e7eb;
        font-size: 0.8rem;
    }
    .report-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: var(--spacing-sm);
        font-size: 0.85rem;
    }
    .report-table th,
    .report-table td {
        padding: 8px 10px;
        text-align: left;
        border-bottom: 1px solid rgba(30, 64, 175, 0.35);
    }
    .report-table th {
        background: rgba(30, 64, 175, 0.65);
        color: #e5e7eb;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        font-size: 0.75rem;
    }
    .report-table tr:hover td {
        background: rgba(30, 64, 175, 0.25);
    }
    .bar-row {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 6px;
        font-size: 0.85rem;
    }
    .bar-label {
        width: 120px;
        color: var(--text-muted);
    }
    .bar-track {
        flex: 1;
        height: 6px;
        border-radius: 999px;
        background: rgba(15, 23, 42, 1);
        overflow: hidden;
    }
    .bar-fill {
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, #22c55e, #16a34a);
        width: 0;
    }
    /* Filters */
    .reports-filters {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        margin-bottom: var(--spacing-md);
        align-items: center;
    }
    .reports-filters input,
    .reports-filters select {
        background: rgba(15, 23, 42, 0.9);
        border-radius: 999px;
        border: 1px solid rgba(148, 163, 184, 0.6);
        padding: 6px 14px;
        color: #e5e7eb;
        font-size: 0.85rem;
        min-height: 34px;
    }
    .reports-filters input::placeholder {
        color: rgba(148, 163, 184, 0.8);
    }
    .reports-filters button {
        border-radius: 999px;
        border: none;
        padding: 6px 16px;
        font-size: 0.85rem;
        cursor: pointer;
    }
    .btn-report-primary {
        background: linear-gradient(90deg,#3b82f6,#22c55e);
        color: #e5e7eb;
    }
    .btn-report-secondary {
        background: rgba(15,23,42,0.95);
        color: #e5e7eb;
        border: 1px solid rgba(148,163,184,0.7);
    }
    .btn-report-secondary:hover {
        background: rgba(30,64,175,0.85);
    }
    .debug-box {
        margin-top: var(--spacing-md);
        padding: var(--spacing-md);
        border-radius: var(--radius-md);
        background: rgba(248, 113, 113, 0.12);
        border: 1px solid rgba(248, 113, 113, 0.6);
        font-size: 0.8rem;
        color: #fecaca;
    }
    .report-workflow-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: var(--spacing-md);
    }
    .report-form input,
    .report-form select,
    .report-form textarea {
        width: 100%;
        margin-bottom: 10px;
        background: rgba(15, 23, 42, 0.9);
        border: 1px solid rgba(148, 163, 184, 0.6);
        color: #e5e7eb;
        border-radius: 8px;
        padding: 8px 10px;
    }
    .report-file-link {
        color: #93c5fd;
        text-decoration: underline;
    }
    @media (max-width: 900px) {
        .report-workflow-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="reports-root" id="reportsPage">
<h2>System Reports</h2>

    <div class="report-section">
        <h2>Department Report Workflow</h2>
        <div class="report-workflow-grid">
            <div>
                <h3 style="font-size:0.95rem;color:#bfdbfe;margin-bottom:8px;">Send / Save Report</h3>
                <form id="departmentReportForm" class="report-form" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="submit_report">
                    <input type="text" name="title" placeholder="Report title" required>
                    <select name="department" required>
                        <option value="">Select department</option>
                        <option>Cardiology</option>
                        <option>Neurology</option>
                        <option>Orthopedics</option>
                        <option>Oncology</option>
                        <option>Gynecology</option>
                        <option>Internal Medicine</option>
                        <option>General</option>
                    </select>
                    <input type="date" name="report_date" required>
                    <select name="status">
                        <option value="Pending" selected>Pending</option>
                        <option value="Approved">Approved</option>
                    </select>
                    <textarea name="notes" rows="3" placeholder="Report details / notes"></textarea>
                    <input type="file" name="report_file" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.png,.jpg,.jpeg">
                    <button type="submit" class="btn-report-primary">Save & Send Report</button>
                </form>
                <p style="margin-top:8px;color:var(--text-muted);font-size:0.8rem;">
                    You can upload a file and open it later from the report list.
                </p>
            </div>
            <div>
                <h3 style="font-size:0.95rem;color:#bfdbfe;margin-bottom:8px;">Saved Reports (All Departments)</h3>
                <table class="report-table" id="departmentReportsTable">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Department</th>
                            <th>Title</th>
                            <th>Status</th>
                            <th>File</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="departmentReportsBody">
                        <?php if (!empty($savedReports)): ?>
                            <?php foreach ($savedReports as $r): ?>
                                <tr data-report-id="<?php echo (int)$r['id']; ?>">
                                    <td><?php echo htmlspecialchars($r['report_date']); ?></td>
                                    <td><?php echo htmlspecialchars($r['department']); ?></td>
                                    <td><?php echo htmlspecialchars($r['title']); ?></td>
                                    <td class="report-status"><?php echo htmlspecialchars($r['status']); ?></td>
                                    <td>
                                        <?php if (!empty($r['file_path'])): ?>
                                            <a class="report-file-link" href="<?php echo htmlspecialchars($r['file_path']); ?>" target="_blank">Open File</a>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <button type="button" class="btn-report-secondary report-status-btn" data-status="Approved">Approve</button>
                                        <button type="button" class="btn-report-secondary report-status-btn" data-status="Pending">Pending</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" style="text-align:center;">No saved reports yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Summary cards -->
<div class="reports-grid">
        <div class="report-card">
            <h3>Total Appointments</h3>
            <div class="value"><?php echo (int)$totalAppointments; ?></div>
            <div class="label">Completed: <?php echo (int)$completedAppointments; ?> &nbsp;|&nbsp; Scheduled: <?php echo (int)$scheduledAppointments; ?></div>
        </div>
    <div class="report-card">
        <h3>Total Patients</h3>
            <div class="value"><?php echo (int)$totalPatients; ?></div>
            <div class="label">Registered patients in the system</div>
    </div>
    <div class="report-card">
        <h3>Total Doctors</h3>
            <div class="value"><?php echo (int)$totalDoctors; ?></div>
            <div class="label">Licensed medical professionals</div>
    </div>
    <div class="report-card">
        <h3>Total Staff</h3>
            <div class="value"><?php echo (int)$totalStaff; ?></div>
            <div class="label">Administrative and support staff</div>
    </div>
    <div class="report-card">
            <h3>Total Medicines</h3>
            <div class="value"><?php echo (int)$totalMedicines; ?></div>
            <div class="label">Unique medicines in inventory</div>
    </div>
    <div class="report-card">
        <h3>Total Revenue</h3>
        <div class="value">$<?php echo number_format($totalRevenue, 2); ?></div>
            <div class="label">From <?php echo (int)$paidOrders; ?> paid orders</div>
        </div>
    </div>

    <!-- Time-based Appointment Overview -->
    <div class="report-section">
        <h2>Appointment Overview (Daily / Weekly / Monthly)</h2>
        <div class="report-kpi-row">
            <span class="report-kpi-pill">Today: <?php echo (int)$todayAppointments; ?></span>
            <span class="report-kpi-pill">This Week: <?php echo (int)$weekAppointments; ?></span>
            <span class="report-kpi-pill">This Month: <?php echo (int)$monthAppointments; ?></span>
        </div>
        <?php
            $periodTotal = max(1, (int)$monthAppointments);
            $todayPct = round(($todayAppointments / $periodTotal) * 100);
            $weekPct = round(($weekAppointments / $periodTotal) * 100);
        ?>
        <div>
            <div class="bar-row">
                <div class="bar-label">Today</div>
                <div class="bar-track"><div class="bar-fill" style="width: <?php echo $todayPct; ?>%;"></div></div>
                <div><?php echo $todayPct; ?>%</div>
            </div>
            <div class="bar-row">
                <div class="bar-label">This Week</div>
                <div class="bar-track"><div class="bar-fill" style="width: <?php echo $weekPct; ?>%; background: linear-gradient(90deg,#3b82f6,#2563eb);"></div></div>
                <div><?php echo $weekPct; ?>%</div>
            </div>
        </div>
    </div>

    <!-- Appointment Report -->
    <div class="report-section">
        <h2>Appointment Report</h2>
        <div class="report-kpi-row">
            <span class="report-kpi-pill">Total: <?php echo (int)$totalAppointments; ?></span>
            <span class="report-kpi-pill">Completed: <?php echo (int)$completedAppointments; ?></span>
            <span class="report-kpi-pill">Scheduled / Pending: <?php echo (int)$scheduledAppointments; ?></span>
        </div>
        <div>
            <?php
                $appTotal = max(1, (int)$totalAppointments);
                $completedPct = round(($completedAppointments / $appTotal) * 100);
                $scheduledPct = round(($scheduledAppointments / $appTotal) * 100);
            ?>
            <div class="bar-row">
                <div class="bar-label">Completed</div>
                <div class="bar-track"><div class="bar-fill" style="width: <?php echo $completedPct; ?>%;"></div></div>
                <div><?php echo $completedPct; ?>%</div>
            </div>
            <div class="bar-row">
                <div class="bar-label">Scheduled</div>
                <div class="bar-track"><div class="bar-fill" style="width: <?php echo $scheduledPct; ?>%; background: linear-gradient(90deg,#3b82f6,#2563eb);"></div></div>
                <div><?php echo $scheduledPct; ?>%</div>
            </div>
    </div>
</div>

    <!-- Patient Report -->
    <div class="report-section">
        <h2>Patient Report</h2>
        <p style="margin-bottom: var(--spacing-sm); color: var(--text-muted);">
            Snapshot of registered patients in the system. If your database is empty, these values will be zero but this section will still be visible as a template.
        </p>
        <table class="report-table">
            <thead>
                <tr>
                    <th>Metric</th>
                    <th>Value</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Total Registered Patients</td>
                    <td><?php echo (int)$totalPatients; ?></td>
                </tr>
                <tr>
                    <td>Patients With Orders</td>
                    <td><?php echo (int)$totalOrders; ?> (approximate by orders count)</td>
                </tr>
                <?php if ($totalPatients === 0): ?>
                <tr>
                    <td colspan="2">No patient data yet. This is a demo layout – once you add patients, the live values will appear here.</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Doctor and Staff Report -->
    <div class="report-section">
        <h2>Doctor &amp; Staff Report</h2>
        <table class="report-table">
            <thead>
                <tr>
                    <th>Role</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Doctors</td>
                    <td><?php echo (int)$totalDoctors; ?></td>
                </tr>
                <tr>
                    <td>Other Staff</td>
                    <td><?php echo (int)$totalStaff; ?></td>
                </tr>
                <?php if ($totalDoctors === 0 && $totalStaff === 0): ?>
                <tr>
                    <td colspan="2">No doctors or staff found yet. This section will populate as you add records.</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pharmacy Report -->
<div class="report-section">
        <h2>Pharmacy Report</h2>
        <div class="report-kpi-row">
            <span class="report-kpi-pill">Products: <?php echo (int)$totalProducts; ?></span>
            <span class="report-kpi-pill">In Stock: <?php echo (int)$inStockProducts; ?></span>
            <span class="report-kpi-pill">Low Stock: <?php echo (int)$lowStockProducts; ?></span>
            <span class="report-kpi-pill">Out of Stock: <?php echo (int)$outOfStockProducts; ?></span>
        </div>
    <p><strong>Total Inventory Value:</strong> $<?php echo number_format($totalPharmacyValue, 2); ?></p>
        <table class="report-table" style="margin-top: var(--spacing-md);">
            <thead>
                <tr>
                    <th>Status</th>
                    <th>Count</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>In Stock</td>
                    <td><?php echo (int)$inStockProducts; ?></td>
                </tr>
                <tr>
                    <td>Low Stock</td>
                    <td><?php echo (int)$lowStockProducts; ?></td>
                </tr>
                <tr>
                    <td>Out of Stock</td>
                    <td><?php echo (int)$outOfStockProducts; ?></td>
                </tr>
                <?php if ($totalProducts === 0): ?>
                <tr>
                    <td colspan="2">No pharmacy data yet. This table will show live stock breakdown once medicines are configured.</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
</div>

    <!-- Department Comparison & Detailed Appointments -->
<div class="report-section">
        <h2>Department Reports &amp; Appointments</h2>

        <!-- Filters & actions -->
        <div class="reports-filters">
            <input type="text" id="reportSearch" placeholder="Search by patient, doctor, department...">
            <select id="reportDepartment">
                <option value="">All Departments</option>
                <?php foreach ($departmentStats as $dept): ?>
                    <option value="<?php echo htmlspecialchars($dept['department']); ?>">
                        <?php echo htmlspecialchars($dept['department']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select id="reportPeriod">
                <option value="">All Time</option>
                <option value="today">Today</option>
                <option value="week">This Week</option>
                <option value="month">This Month</option>
            </select>
            <input type="date" id="reportFrom">
            <input type="date" id="reportTo">
            <button type="button" class="btn-report-primary" id="btnApplyReportsFilter">
                <i class="fas fa-filter"></i> Apply
            </button>
            <button type="button" class="btn-report-secondary" id="btnResetReportsFilter">
                Reset
            </button>
            <button type="button" class="btn-report-secondary" id="btnPrintReports">
                <i class="fas fa-print"></i> Print
            </button>
            <button type="button" class="btn-report-secondary" id="btnExportReports">
                <i class="fas fa-file-export"></i> Export CSV
            </button>
        </div>

        <!-- Department comparison chart -->
        <div style="margin-bottom: var(--spacing-md);">
            <h3 style="font-size: 0.95rem; color: #bfdbfe; margin-bottom: 0.5rem;">Department Comparison</h3>
            <?php
                $maxDeptTotal = 0;
                foreach ($departmentStats as $d) {
                    $maxDeptTotal = max($maxDeptTotal, (int)$d['total']);
                }
                $maxDeptTotal = max($maxDeptTotal, 1);
            ?>
            <?php if (!empty($departmentStats)): ?>
                <?php foreach ($departmentStats as $d): 
                    $width = round(((int)$d['total'] / $maxDeptTotal) * 100);
                ?>
                    <div class="bar-row" data-report-dept-row="<?php echo htmlspecialchars($d['department']); ?>">
                        <div class="bar-label"><?php echo htmlspecialchars($d['department']); ?></div>
                        <div class="bar-track">
                            <div class="bar-fill" style="width: <?php echo $width; ?>%; background: linear-gradient(90deg,#22c55e,#16a34a);"></div>
                        </div>
                        <div><?php echo (int)$d['total']; ?> total</div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="color: var(--text-muted); font-size: 0.9rem;">No department data yet. Once appointments are recorded with departments, a comparison will appear here.</p>
            <?php endif; ?>
</div>

        <!-- Detailed appointments table -->
        <table class="report-table" id="reportsAppointmentsTable">
        <thead>
            <tr>
                <th>Date</th>
                <th>Time</th>
                <th>Patient</th>
                <th>Doctor</th>
                    <th>Department</th>
                <th>Status</th>
                    <th>View</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($recentAppointments->num_rows > 0): ?>
                <?php while ($apt = $recentAppointments->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo date('M d, Y', strtotime($apt['appointment_date'])); ?></td>
                        <td><?php echo date('h:i A', strtotime($apt['appointment_time'])); ?></td>
                        <td><?php echo htmlspecialchars($apt['patient_name'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($apt['doctor_name'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($apt['department'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($apt['status'] ?? ''); ?></td>
                            <td>
                                <button type="button" class="btn-report-secondary" style="padding: 4px 10px; font-size: 0.8rem;">
                                    View
                                </button>
                            </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                    <tr><td colspan="7" style="text-align: center; padding: 1.5rem;">No appointments found yet. This area will list the latest bookings once they are created.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

    <?php if (!empty($reportDebug)): ?>
        <div class="debug-box">
            <strong>Debug information (Reports module):</strong>
            <ul>
                <?php foreach ($reportDebug as $msg): ?>
                    <li><?php echo $msg; ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>

<script>
// Lightweight front-end filtering, print, and CSV export for the reports table
(function() {
    const reportForm = document.getElementById('departmentReportForm');
    const reportBody = document.getElementById('departmentReportsBody');
    const searchInput = document.getElementById('reportSearch');
    const deptSelect = document.getElementById('reportDepartment');
    const periodSelect = document.getElementById('reportPeriod');
    const fromInput = document.getElementById('reportFrom');
    const toInput = document.getElementById('reportTo');
    const applyBtn = document.getElementById('btnApplyReportsFilter');
    const resetBtn = document.getElementById('btnResetReportsFilter');
    const printBtn = document.getElementById('btnPrintReports');
    const exportBtn = document.getElementById('btnExportReports');
    const table = document.getElementById('reportsAppointmentsTable');

    function renderDepartmentReports(rows) {
        if (!reportBody) return;
        if (!Array.isArray(rows) || rows.length === 0) {
            reportBody.innerHTML = '<tr><td colspan="6" style="text-align:center;">No saved reports yet.</td></tr>';
            return;
        }
        reportBody.innerHTML = rows.map(r => {
            const safeDate = (r.report_date || '').toString();
            const safeDept = (r.department || '').toString();
            const safeTitle = (r.title || '').toString();
            const safeStatus = (r.status || 'Pending').toString();
            const fileCell = r.file_path
                ? `<a class="report-file-link" href="${r.file_path}" target="_blank">Open File</a>`
                : '-';
            return `
                <tr data-report-id="${r.id}">
                    <td>${safeDate}</td>
                    <td>${safeDept}</td>
                    <td>${safeTitle}</td>
                    <td class="report-status">${safeStatus}</td>
                    <td>${fileCell}</td>
                    <td>
                        <button type="button" class="btn-report-secondary report-status-btn" data-status="Approved">Approve</button>
                        <button type="button" class="btn-report-secondary report-status-btn" data-status="Pending">Pending</button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    if (reportForm) {
        reportForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(reportForm);
            try {
                const res = await fetch('modules/reports.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (!data.success) {
                    alert(data.message || 'Failed to save report');
                    return;
                }
                renderDepartmentReports(data.data || []);
                reportForm.reset();
                alert('Report saved successfully');
            } catch (err) {
                alert('Failed to save report: ' + err.message);
            }
        });
    }

    if (reportBody) {
        reportBody.addEventListener('click', async (e) => {
            const btn = e.target.closest('.report-status-btn');
            if (!btn) return;
            const row = e.target.closest('tr[data-report-id]');
            if (!row) return;
            const reportId = row.getAttribute('data-report-id');
            const status = btn.getAttribute('data-status');

            const fd = new FormData();
            fd.append('action', 'update_report_status');
            fd.append('id', reportId);
            fd.append('status', status);

            try {
                const res = await fetch('modules/reports.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (!data.success) {
                    alert(data.message || 'Failed to update status');
                    return;
                }
                renderDepartmentReports(data.data || []);
            } catch (err) {
                alert('Failed to update report status: ' + err.message);
            }
        });
    }

    if (!table) return;

    const rows = Array.from(table.querySelectorAll('tbody tr'));

    function parseDate(text) {
        const d = new Date(text);
        return isNaN(d.getTime()) ? null : d;
    }

    function applyFilters() {
        const q = (searchInput?.value || '').toLowerCase();
        const dept = deptSelect?.value || '';
        const period = periodSelect?.value || '';
        const fromDate = fromInput?.value ? new Date(fromInput.value) : null;
        const toDate = toInput?.value ? new Date(toInput.value) : null;

        rows.forEach(row => {
            const cells = row.querySelectorAll('td');
            if (cells.length < 7) return;

            const dateText = cells[0].textContent.trim();
            const patient = cells[2].textContent.trim().toLowerCase();
            const doctor = cells[3].textContent.trim().toLowerCase();
            const department = cells[4].textContent.trim();
            const status = cells[5].textContent.trim().toLowerCase();

            const rowDate = parseDate(dateText);

            let visible = true;

            // Search
            if (q) {
                const haystack = `${patient} ${doctor} ${department.toLowerCase()} ${status}`;
                if (!haystack.includes(q)) visible = false;
            }

            // Department filter
            if (visible && dept && department !== dept) {
                visible = false;
            }

            // Period quick filter (client-side approximation)
            if (visible && period && rowDate) {
                const today = new Date();
                const startOfToday = new Date(today.getFullYear(), today.getMonth(), today.getDate());
                const startOfWeek = new Date(startOfToday);
                startOfWeek.setDate(startOfWeek.getDate() - startOfWeek.getDay() + 1); // Monday
                const startOfMonth = new Date(today.getFullYear(), today.getMonth(), 1);

                if (period === 'today' && rowDate.toDateString() !== startOfToday.toDateString()) {
                    visible = false;
                } else if (period === 'week' && rowDate < startOfWeek) {
                    visible = false;
                } else if (period === 'month' && rowDate < startOfMonth) {
                    visible = false;
                }
            }

            // Date range filter
            if (visible && fromDate && rowDate && rowDate < fromDate) {
                visible = false;
            }
            if (visible && toDate && rowDate && rowDate > toDate) {
                visible = false;
            }

            row.style.display = visible ? '' : 'none';
        });
    }

    applyBtn?.addEventListener('click', applyFilters);
    [searchInput, deptSelect, periodSelect, fromInput, toInput].forEach(el => {
        el?.addEventListener('change', applyFilters);
        el?.addEventListener('keyup', (e) => {
            if (e.key === 'Enter') applyFilters();
        });
    });

    resetBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (deptSelect) deptSelect.value = '';
        if (periodSelect) periodSelect.value = '';
        if (fromInput) fromInput.value = '';
        if (toInput) toInput.value = '';
        rows.forEach(r => r.style.display = '');
    });

    printBtn?.addEventListener('click', () => {
        window.print();
    });

    exportBtn?.addEventListener('click', () => {
        const visibleRows = rows.filter(r => r.style.display !== 'none');
        const headerCells = table.querySelectorAll('thead th');
        const header = Array.from(headerCells).map(th => `"${th.textContent.trim()}"`).join(',');

        const bodyLines = visibleRows.map(row => {
            const cols = row.querySelectorAll('td');
            return Array.from(cols).slice(0, 6).map(td => {
                const text = td.textContent.replace(/"/g, '""').trim();
                return `"${text}"`;
            }).join(',');
        });

        const csv = [header, ...bodyLines].join('\r\n');
        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'appointments-report.csv';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
    });
})();
</script>

<?php $conn->close(); ?>
