<?php
require_once '../../config/database.php';
require_once '../../config/session.php';

$isAjaxRequest = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']));
if (!isLoggedIn() || !isDoctor()) {
    if ($isAjaxRequest) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['success' => false, 'data' => [], 'message' => 'Session expired or unauthorized. Please login again.']);
    } else {
        http_response_code(403);
        echo '<div class="glass-card"><p>Unauthorized</p></div>';
    }
    exit();
}

$conn = getDBConnection();
$userId = (int)($_SESSION['user_id'] ?? 0);
$doctorId = 0;
$doctorName = '';
$stmt = $conn->prepare("SELECT doctor_id, name FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$res = $stmt->get_result();
if ($res && ($row = $res->fetch_assoc())) {
    $doctorId = (int)($row['doctor_id'] ?? 0);
    $doctorName = (string)($row['name'] ?? '');
}
$stmt->close();

// Ensure table exists for doctor -> admin patient appointment reports
$conn->query("CREATE TABLE IF NOT EXISTS doctor_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    doctor_id INT NOT NULL,
    doctor_name VARCHAR(255) DEFAULT NULL,
    appointment_id INT DEFAULT NULL,
    patient_name VARCHAR(255) NOT NULL,
    patient_ic VARCHAR(100) DEFAULT NULL,
    subject VARCHAR(255) NOT NULL,
    message TEXT DEFAULT NULL,
    file_path VARCHAR(500) DEFAULT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_doctor_reports_doctor (doctor_id),
    INDEX idx_doctor_reports_appointment (appointment_id)
)");

function jsonResponse($success, $message = '', $data = []) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => (bool)$success,
        'data' => $data,
        'message' => $message
    ]);
    exit();
}

if ($isAjaxRequest) {
    ini_set('display_errors', 0);
    try {
        if ($doctorId <= 0) {
            jsonResponse(false, 'Doctor account is not linked.');
        }
        $action = trim((string)$_POST['action']);

        if ($action === 'send_report') {
            $appointmentId = (int)($_POST['appointment_id'] ?? 0);
            $patientName = trim((string)($_POST['patient_name'] ?? ''));
            $patientIc = trim((string)($_POST['patient_ic'] ?? ''));
            $subject = trim((string)($_POST['subject'] ?? ''));
            $message = trim((string)($_POST['message'] ?? ''));

            if ($patientName === '' || $subject === '') {
                jsonResponse(false, 'Patient name and subject are required.');
            }

            // Ownership check when appointment is provided
            if ($appointmentId > 0) {
                $own = $conn->prepare("SELECT id, patient_name, patient_ic FROM appointments WHERE id = ? AND doctor_id = ?");
                $own->bind_param("ii", $appointmentId, $doctorId);
                $own->execute();
                $ownRes = $own->get_result();
                $ownRow = $ownRes ? $ownRes->fetch_assoc() : null;
                $own->close();
                if (!$ownRow) {
                    jsonResponse(false, 'Invalid appointment selected.');
                }
                if ($patientName === '') $patientName = (string)($ownRow['patient_name'] ?? '');
                if ($patientIc === '') $patientIc = (string)($ownRow['patient_ic'] ?? '');
            }

            $savedPath = null;
            if (isset($_FILES['report_file']) && is_array($_FILES['report_file']) && ($_FILES['report_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $err = (int)($_FILES['report_file']['error'] ?? UPLOAD_ERR_OK);
                if ($err !== UPLOAD_ERR_OK) {
                    jsonResponse(false, 'File upload failed (error code: ' . $err . ').');
                }
                $uploadDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'doctor_reports';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $original = (string)($_FILES['report_file']['name'] ?? 'report_file');
                $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $original);
                $target = $uploadDir . DIRECTORY_SEPARATOR . time() . '_' . $doctorId . '_' . $safeName;
                if (!move_uploaded_file($_FILES['report_file']['tmp_name'], $target)) {
                    jsonResponse(false, 'Failed to save uploaded file.');
                }
                $savedPath = 'uploads/doctor_reports/' . basename($target);
            }

            $ins = $conn->prepare("INSERT INTO doctor_reports (doctor_id, doctor_name, appointment_id, patient_name, patient_ic, subject, message, file_path, status)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')");
            $ins->bind_param(
                "isisssss",
                $doctorId,
                $doctorName,
                $appointmentId,
                $patientName,
                $patientIc,
                $subject,
                $message,
                $savedPath
            );
            $ok = $ins->execute();
            $newId = (int)$ins->insert_id;
            $ins->close();

            if (!$ok) {
                jsonResponse(false, 'Failed to send report.');
            }
            jsonResponse(true, 'Report sent to admin successfully.', ['id' => $newId]);
        }

        if ($action === 'list_reports') {
            $out = [];
            $list = $conn->prepare("SELECT id, appointment_id, patient_name, patient_ic, subject, message, file_path, status, created_at
                                    FROM doctor_reports
                                    WHERE doctor_id = ?
                                    ORDER BY created_at DESC, id DESC");
            $list->bind_param("i", $doctorId);
            $list->execute();
            $lr = $list->get_result();
            while ($lr && ($row = $lr->fetch_assoc())) {
                $out[] = $row;
            }
            $list->close();
            jsonResponse(true, '', $out);
        }

        jsonResponse(false, 'Unknown action.');
    } catch (Throwable $e) {
        jsonResponse(false, 'Server error: ' . $e->getMessage());
    }
}

$appointments = [];
if ($doctorId > 0) {
    $q = $conn->prepare("SELECT id, patient_name, patient_ic, appointment_date, appointment_time
                         FROM appointments
                         WHERE doctor_id = ?
                         ORDER BY appointment_date DESC, appointment_time DESC
                         LIMIT 500");
    $q->bind_param("i", $doctorId);
    $q->execute();
    $qr = $q->get_result();
    while ($qr && ($r = $qr->fetch_assoc())) {
        $appointments[] = $r;
    }
    $q->close();
}
$conn->close();
?>

<div class="glass-card" id="docReportsPage">
    <style>
        #docReportsPage {
            border: 1px solid rgba(255, 255, 255, 0.16);
            box-shadow: 0 16px 45px rgba(0, 0, 0, 0.28);
        }
        #docReportsPage .reports-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 10px;
        }
        #docReportsPage .reports-sub {
            margin: 0;
            opacity: .86;
            font-size: 13px;
        }
        #docReportsPage .reports-card {
            background: rgba(255,255,255,0.04);
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 12px;
            padding: 14px;
            margin-top: 12px;
        }
        #docReportsPage label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
            color: rgba(255,255,255,0.92);
            font-size: 13px;
        }
        #docReportsPage input[type="text"],
        #docReportsPage input[type="file"],
        #docReportsPage select,
        #docReportsPage textarea {
            width: 100%;
            padding: 10px 12px;
            border-radius: 10px;
            border: 1px solid rgba(255,255,255,0.16);
            background: rgba(17,25,40,0.65);
            color: #fff;
            outline: none;
        }
        #docReportsPage input:focus,
        #docReportsPage select:focus,
        #docReportsPage textarea:focus {
            border-color: rgba(59,130,246,0.75);
            box-shadow: 0 0 0 3px rgba(59,130,246,0.2);
        }
        #docReportsPage .btn {
            border-radius: 10px;
            font-weight: 600;
        }
        #docReportsPage .table-wrap {
            overflow: auto;
            max-height: 380px;
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 12px;
        }
        #docReportsPage table {
            width: 100%;
            border-collapse: collapse;
        }
        #docReportsPage table thead th {
            position: sticky;
            top: 0;
            background: rgba(17,25,40,0.92);
            z-index: 1;
        }
        #docReportsPage th, #docReportsPage td {
            text-align: left;
            padding: 10px;
            border-bottom: 1px solid rgba(255,255,255,0.08);
            white-space: nowrap;
        }
        #docReportsPage tbody tr:hover {
            background: rgba(255,255,255,0.04);
        }
        #docReportsPage .status-badge {
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }
        #docReportsPage .status-pending {
            background: rgba(245,158,11,0.2);
            color: #fcd34d;
        }
        #docReportsPage .status-approved {
            background: rgba(34,197,94,0.2);
            color: #86efac;
        }
        #docReportsPage .status-rejected {
            background: rgba(239,68,68,0.2);
            color: #fca5a5;
        }
        #docReportsPage .status-default {
            background: rgba(59,130,246,0.2);
            color: #93c5fd;
        }
        #docReportsPage .open-file-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            color: #93c5fd;
            font-weight: 600;
        }
        #docReportsPage .open-file-link:hover {
            color: #bfdbfe;
        }
    </style>
    <div class="reports-header">
        <div>
            <h3 style="margin:0;display:flex;align-items:center;gap:10px;">
                <i class="fas fa-file-medical"></i> Send Patient Report to Admin
            </h3>
            <p class="reports-sub">Upload clinical notes/documents for appointments and track delivery status.</p>
        </div>
        <button type="button" id="docReportRefreshBtn" class="btn" style="background:#3b82f6;border-color:#2563eb;color:#fff;">Refresh</button>
    </div>

    <div class="reports-card">
    <form id="docReportForm" enctype="multipart/form-data" style="margin-top:4px;display:grid;grid-template-columns:repeat(2,minmax(240px,1fr));gap:12px;">
        <input type="hidden" name="action" value="send_report">
        <div>
            <label>Appointment</label>
            <select id="docReportAppointment" name="appointment_id" style="width:100%;padding:8px;border-radius:8px;">
                <option value="">Select appointment (optional)</option>
                <?php foreach ($appointments as $a): ?>
                    <option value="<?php echo (int)$a['id']; ?>"
                            data-patient="<?php echo htmlspecialchars($a['patient_name'] ?? '', ENT_QUOTES); ?>"
                            data-ic="<?php echo htmlspecialchars($a['patient_ic'] ?? '', ENT_QUOTES); ?>">
                        #<?php echo (int)$a['id']; ?> - <?php echo htmlspecialchars($a['patient_name'] ?? ''); ?> (<?php echo htmlspecialchars($a['appointment_date'] ?? ''); ?> <?php echo htmlspecialchars($a['appointment_time'] ?? ''); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Patient Name *</label>
            <input type="text" id="docReportPatientName" name="patient_name" required style="width:100%;padding:8px;border-radius:8px;">
        </div>
        <div>
            <label>Patient IC</label>
            <input type="text" id="docReportPatientIc" name="patient_ic" style="width:100%;padding:8px;border-radius:8px;">
        </div>
        <div>
            <label>Subject *</label>
            <input type="text" id="docReportSubject" name="subject" required placeholder="e.g. Follow-up summary" style="width:100%;padding:8px;border-radius:8px;">
        </div>
        <div style="grid-column:1 / -1;">
            <label>Message</label>
            <textarea id="docReportMessage" name="message" rows="4" style="width:100%;padding:8px;border-radius:8px;"></textarea>
        </div>
        <div>
            <label>Select File (PDF/Image/Doc)</label>
            <input type="file" id="docReportFile" name="report_file" accept=".pdf,.png,.jpg,.jpeg,.doc,.docx,.txt" style="width:100%;">
        </div>
        <div style="display:flex;align-items:flex-end;gap:8px;">
            <button type="submit" class="btn" style="background:#22c55e;border-color:#16a34a;color:#fff;">Send to Admin</button>
            <button type="button" id="docReportCancelBtn" class="btn" style="background:#6b7280;border-color:#4b5563;color:#fff;">Cancel</button>
        </div>
    </form>
    </div>

    <div id="docReportMsg" style="margin-top:10px;"></div>

    <h4 style="margin-top:18px;margin-bottom:10px;">My Sent Reports</h4>
    <div class="table-wrap">
        <table style="width:100%;border-collapse:collapse;">
            <thead>
                <tr>
                    <th style="text-align:left;padding:10px;">Date</th>
                    <th style="text-align:left;padding:10px;">Appointment</th>
                    <th style="text-align:left;padding:10px;">Patient</th>
                    <th style="text-align:left;padding:10px;">Subject</th>
                    <th style="text-align:left;padding:10px;">Status</th>
                    <th style="text-align:left;padding:10px;">File</th>
                </tr>
            </thead>
            <tbody id="docReportsBody">
                <tr><td colspan="6" style="padding:12px;">Loading...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<script>
(function() {
    const page = document.getElementById('docReportsPage');
    if (!page) return;
    const form = document.getElementById('docReportForm');
    const msg = document.getElementById('docReportMsg');
    const body = document.getElementById('docReportsBody');
    const appt = document.getElementById('docReportAppointment');
    const patient = document.getElementById('docReportPatientName');
    const ic = document.getElementById('docReportPatientIc');
    const cancelBtn = document.getElementById('docReportCancelBtn');
    const refreshBtn = document.getElementById('docReportRefreshBtn');

    function showMsg(text, ok) {
        msg.style.color = ok ? '#86efac' : '#fca5a5';
        msg.style.background = ok ? 'rgba(34,197,94,.12)' : 'rgba(239,68,68,.12)';
        msg.style.border = ok ? '1px solid rgba(34,197,94,.28)' : '1px solid rgba(239,68,68,.28)';
        msg.style.padding = text ? '10px 12px' : '0';
        msg.style.borderRadius = '10px';
        msg.style.display = text ? 'block' : 'none';
        msg.textContent = text || '';
    }

    async function loadReports() {
        try {
            const fd = new FormData();
            fd.append('action', 'list_reports');
            const res = await fetch('modules/reports.php', { method: 'POST', body: fd, credentials: 'same-origin' });
            const raw = await res.text();
            let data;
            try {
                data = JSON.parse(raw);
            } catch (parseErr) {
                throw new Error('API returned non-JSON response: ' + raw.trim().slice(0, 180));
            }
            if (!data.success) throw new Error(data.message || 'Failed to load reports.');
            if (!Array.isArray(data.data) || data.data.length === 0) {
                body.innerHTML = '<tr><td colspan="6" style="padding:12px;">No reports sent yet.</td></tr>';
                return;
            }
            body.innerHTML = data.data.map(r => {
                const statusRaw = (r.status || 'Pending').toString();
                const status = statusRaw.toLowerCase();
                const statusClass = status === 'pending'
                    ? 'status-pending'
                    : (status === 'approved' ? 'status-approved' : (status === 'rejected' ? 'status-rejected' : 'status-default'));
                const fileLink = r.file_path
                    ? `<a class="open-file-link" href="../${r.file_path}" target="_blank" rel="noopener"><i class="fas fa-file-arrow-up"></i> Open file</a>`
                    : '<span style="opacity:.7;">-</span>';
                return `<tr>
                    <td style="padding:10px;">${(r.created_at || '').toString().slice(0, 19).replace('T',' ')}</td>
                    <td style="padding:10px;">${r.appointment_id || '-'}</td>
                    <td style="padding:10px;">${(r.patient_name || '')} ${r.patient_ic ? '(' + r.patient_ic + ')' : ''}</td>
                    <td style="padding:10px;">${r.subject || ''}</td>
                    <td style="padding:10px;"><span class="status-badge ${statusClass}">${statusRaw}</span></td>
                    <td style="padding:10px;">${fileLink}</td>
                </tr>`;
            }).join('');
        } catch (e) {
            body.innerHTML = `<tr><td colspan="6" style="padding:12px;color:#ef4444;">${e.message}</td></tr>`;
        }
    }

    if (appt) {
        appt.addEventListener('change', () => {
            const selected = appt.options[appt.selectedIndex];
            if (!selected) return;
            if (patient && !patient.value) patient.value = selected.getAttribute('data-patient') || '';
            if (ic && !ic.value) ic.value = selected.getAttribute('data-ic') || '';
        });
    }

    if (cancelBtn) {
        cancelBtn.addEventListener('click', () => {
            if (form) form.reset();
            showMsg('', true);
        });
    }

    if (refreshBtn) {
        refreshBtn.addEventListener('click', () => loadReports());
    }

    if (form) {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            showMsg('', true);
            try {
                const fd = new FormData(form);
                const res = await fetch('modules/reports.php', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                });
                const raw = await res.text();
                let data;
                try {
                    data = JSON.parse(raw);
                } catch (parseErr) {
                    throw new Error('API returned non-JSON response: ' + raw.trim().slice(0, 180));
                }
                if (!data.success) throw new Error(data.message || 'Send report failed.');
                showMsg(data.message || 'Report sent.', true);
                form.reset();
                loadReports();
            } catch (err) {
                showMsg(err.message || 'Error sending report.', false);
            }
        });
    }

    loadReports();
})();
</script>

