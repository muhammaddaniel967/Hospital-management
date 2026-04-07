<?php
require_once '../../config/database.php';
require_once '../../config/session.php';

$isAjaxRequest = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax']));
if (!isLoggedIn() || !isDoctor()) {
    if ($isAjaxRequest) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Session expired or unauthorized. Please login again.']);
    } else {
        http_response_code(403);
        echo '<div class="glass-card"><p>Unauthorized</p></div>';
    }
    exit();
}

$conn = getDBConnection();
$userId = (int)($_SESSION['user_id'] ?? 0);
$doctorId = 0;
$stmt = $conn->prepare("SELECT doctor_id FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$res = $stmt->get_result();
if ($res && ($row = $res->fetch_assoc())) {
    $doctorId = (int)($row['doctor_id'] ?? 0);
}
$stmt->close();

if ($isAjaxRequest) {
    header('Content-Type: application/json');
    ini_set('display_errors', 0);
    $response = ['success' => false, 'message' => 'Invalid request'];
    try {
        if ($doctorId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Doctor account is not linked.']);
            exit();
        }

        $action = trim((string)($_POST['action'] ?? ''));
        if ($action === 'save_doctor_appointment') {
            $id = (int)($_POST['id'] ?? 0);
            $mode = trim((string)($_POST['mode'] ?? 'add'));
            $patientName = trim((string)($_POST['patient_name'] ?? ''));
            $patientIc = trim((string)($_POST['patient_ic'] ?? ''));
            $appointmentDate = trim((string)($_POST['appointment_date'] ?? ''));
            $appointmentTime = trim((string)($_POST['appointment_time'] ?? ''));
            $department = trim((string)($_POST['department'] ?? ''));
            $status = trim((string)($_POST['status'] ?? 'Pending'));
            $reason = trim((string)($_POST['reason'] ?? ''));

            if ($patientName === '' || $appointmentDate === '' || $appointmentTime === '') {
                echo json_encode(['success' => false, 'message' => 'Please fill patient name, date, and time.']);
                exit();
            }

            $hasUpdatedAt = false;
            $hasCreatedAt = false;
            $colCheck = $conn->query("SHOW COLUMNS FROM appointments LIKE 'updated_at'");
            if ($colCheck && $colCheck->num_rows > 0) $hasUpdatedAt = true;
            $colCheck = $conn->query("SHOW COLUMNS FROM appointments LIKE 'created_at'");
            if ($colCheck && $colCheck->num_rows > 0) $hasCreatedAt = true;

            if ($mode === 'edit') {
                if ($id <= 0) {
                    echo json_encode(['success' => false, 'message' => 'Invalid appointment ID.']);
                    exit();
                }
                $updateSql = "
                    UPDATE appointments
                    SET patient_name = ?, patient_ic = ?, appointment_date = ?, appointment_time = ?,
                        department = ?, status = ?, reason = ?" . ($hasUpdatedAt ? ", updated_at = NOW()" : "") . "
                    WHERE id = ? AND doctor_id = ?
                ";
                $upd = $conn->prepare($updateSql);
                if (!$upd) {
                    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                    exit();
                }
                $upd->bind_param(
                    "sssssssii",
                    $patientName,
                    $patientIc,
                    $appointmentDate,
                    $appointmentTime,
                    $department,
                    $status,
                    $reason,
                    $id,
                    $doctorId
                );
                $ok = $upd->execute();
                $affected = $upd->affected_rows;
                $upd->close();
                if (!$ok) {
                    echo json_encode(['success' => false, 'message' => 'Failed to update appointment.']);
                    exit();
                }
                if ($affected < 0) {
                    echo json_encode(['success' => false, 'message' => 'No permission to update this appointment.']);
                    exit();
                }
                echo json_encode(['success' => true, 'message' => 'Appointment updated successfully.']);
                exit();
            }

            // Add mode: resolve patient_id if possible to satisfy FK constraints.
            $patientId = 0;
            if ($patientIc !== '') {
                $qPatient = $conn->prepare("
                    SELECT patient_id
                    FROM appointments
                    WHERE patient_ic = ? AND patient_id IS NOT NULL AND patient_id > 0
                    ORDER BY id DESC
                    LIMIT 1
                ");
                if ($qPatient) {
                    $qPatient->bind_param("s", $patientIc);
                    $qPatient->execute();
                    $resPid = $qPatient->get_result();
                    if ($resPid && ($rPid = $resPid->fetch_assoc())) {
                        $patientId = (int)($rPid['patient_id'] ?? 0);
                    }
                    $qPatient->close();
                }
            }

            if ($patientId <= 0) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Cannot create new appointment from doctor page without a linked patient account. Please create from admin or use an existing patient IC.'
                ]);
                exit();
            }

            $insertColumns = "patient_id, doctor_id, patient_name, patient_ic, appointment_date, appointment_time, department, status, reason";
            $insertValues = "?, ?, ?, ?, ?, ?, ?, ?, ?";
            if ($hasCreatedAt) {
                $insertColumns .= ", created_at";
                $insertValues .= ", NOW()";
            }
            if ($hasUpdatedAt) {
                $insertColumns .= ", updated_at";
                $insertValues .= ", NOW()";
            }
            $ins = $conn->prepare("INSERT INTO appointments ({$insertColumns}) VALUES ({$insertValues})");
            if (!$ins) {
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                exit();
            }
            $ins->bind_param(
                "iisssssss",
                $patientId,
                $doctorId,
                $patientName,
                $patientIc,
                $appointmentDate,
                $appointmentTime,
                $department,
                $status,
                $reason
            );
            $ok = $ins->execute();
            $ins->close();
            if (!$ok) {
                echo json_encode(['success' => false, 'message' => 'Failed to add appointment.']);
                exit();
            }
            echo json_encode(['success' => true, 'message' => 'Appointment added successfully.']);
            exit();
        }
        $response['message'] = 'Unknown action';
    } catch (Throwable $e) {
        $response['message'] = 'Server error: ' . $e->getMessage();
    }
    echo json_encode($response);
    exit();
}

$appointments = [];
if ($doctorId > 0) {
    $q = $conn->prepare("SELECT id, patient_name, patient_ic, appointment_date, appointment_time, department, status, reason
                         FROM appointments
                         WHERE doctor_id = ?
                         ORDER BY appointment_date DESC, appointment_time DESC");
    $q->bind_param("i", $doctorId);
    $q->execute();
    $rr = $q->get_result();
    while ($rr && ($r = $rr->fetch_assoc())) $appointments[] = $r;
    $q->close();
}
$conn->close();
?>
<div class="glass-card" id="docAptCard">
    <style>
        /* Scoped styles for doctor appointments card */
        #docAptCard .btn { cursor: pointer; transition: all .15s ease; }
        #docAptCard .btn.btn-sm { padding: 6px 10px; font-size: 12px; border-radius: 8px; }
        #docAptCard table thead th { position: sticky; top: 0; background: rgba(17,25,40,0.85); }
        #docAptCard table tbody tr:hover { background: rgba(255,255,255,0.04); }
        #docAptCard .badge-pending { background: rgba(250,204,21,.18); color: #fde68a; padding: 4px 8px; border-radius: 999px; }
        #docAptCard .badge-approved { background: rgba(59,130,246,.18); color: #93c5fd; padding: 4px 8px; border-radius: 999px; }
        #docAptCard .badge-completed { background: rgba(34,197,94,.18); color: #86efac; padding: 4px 8px; border-radius: 999px; }
        #docAptCard .badge-cancelled { background: rgba(239,68,68,.18); color: #fca5a5; padding: 4px 8px; border-radius: 999px; }
        #docAptCard input[type="text"], #docAptCard input[type="date"], #docAptCard input[type="time"], #docAptCard select, #docAptCard textarea {
            outline: none;
        }
    </style>
    <h3 style="display:flex;align-items:center;justify-content:space-between;">
        <span><i class="fas fa-calendar-check"></i> My Appointments</span>
        <span style="display:flex;gap:8px;align-items:center;">
            <input type="text" id="docAptSearch" placeholder="Search appointments..." style="padding:8px 10px;border-radius:8px;border:1px solid rgba(255,255,255,0.18);background:rgba(255,255,255,0.06);color:#fff;min-width:240px;">
            <button type="button" id="docAptSearchBtn" class="btn" style="background:#22c55e;border-color:#16a34a;color:#fff;"><i class="fas fa-search"></i> Search</button>
        </span>
    </h3>
    <div style="overflow:auto; margin-top:12px;">
        <table style="width:100%; border-collapse: collapse;">
            <thead>
                <tr>
                    <th style="text-align:left;padding:10px;">ID</th>
                    <th style="text-align:left;padding:10px;">Patient</th>
                    <th style="text-align:left;padding:10px;">IC</th>
                    <th style="text-align:left;padding:10px;">Date</th>
                    <th style="text-align:left;padding:10px;">Time</th>
                    <th style="text-align:left;padding:10px;">Department</th>
                    <th style="text-align:left;padding:10px;">Status</th>
                    <th style="text-align:left;padding:10px;">Reason</th>
                    <th style="text-align:left;padding:10px;">
                        Actions
                        <div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap;">
                            <button type="button" id="docAptAddBtn" class="btn btn-sm" style="background:#3b82f6;border-color:#2563eb;color:#fff;"><i class="fas fa-plus"></i> Add Appointment</button>
                            <button type="button" id="docAptCancelBtn" class="btn btn-sm" style="background:#ef4444;border-color:#dc2628;color:#fff;"><i class="fas fa-times"></i> Cancel</button>
                        </div>
                    </th>
                </tr>
            </thead>
            <tbody id="docAptTableBody">
                <?php if (empty($appointments)): ?>
                    <tr><td colspan="9" style="padding:12px;">No appointments assigned to your account.</td></tr>
                <?php else: ?>
                    <?php foreach ($appointments as $a): ?>
                        <tr>
                            <td style="padding:10px;"><?php echo (int)$a['id']; ?></td>
                            <td style="padding:10px;"><?php echo htmlspecialchars($a['patient_name'] ?? 'N/A'); ?></td>
                            <td style="padding:10px;"><?php echo htmlspecialchars($a['patient_ic'] ?? 'N/A'); ?></td>
                            <td style="padding:10px;"><?php echo htmlspecialchars($a['appointment_date'] ?? ''); ?></td>
                            <td style="padding:10px;"><?php echo htmlspecialchars($a['appointment_time'] ?? ''); ?></td>
                            <td style="padding:10px;"><?php echo htmlspecialchars($a['department'] ?? ''); ?></td>
                            <td style="padding:10px;"><?php echo htmlspecialchars($a['status'] ?? 'Pending'); ?></td>
                            <td style="padding:10px;"><?php echo htmlspecialchars($a['reason'] ?? ''); ?></td>
                            <td style="padding:10px;">
                                <button type="button"
                                        class="btn btn-sm docAptViewBtn"
                                        style="background:#0ea5e9;border-color:#0284c7;color:#fff;"
                                        data-id="<?php echo (int)$a['id']; ?>"
                                        data-patient="<?php echo htmlspecialchars($a['patient_name'] ?? 'N/A'); ?>"
                                        data-ic="<?php echo htmlspecialchars($a['patient_ic'] ?? 'N/A'); ?>"
                                        data-date="<?php echo htmlspecialchars($a['appointment_date'] ?? ''); ?>"
                                        data-time="<?php echo htmlspecialchars($a['appointment_time'] ?? ''); ?>"
                                        data-dept="<?php echo htmlspecialchars($a['department'] ?? ''); ?>"
                                        data-status="<?php echo htmlspecialchars($a['status'] ?? 'Pending'); ?>"
                                        data-reason="<?php echo htmlspecialchars($a['reason'] ?? ''); ?>"
                                ><i class="fas fa-eye"></i> View</button>
                                <button type="button"
                                        class="btn btn-sm docAptEditBtn"
                                        style="background:#f59e0b;border-color:#d97706;color:#1f2937;margin-left:6px;"
                                        data-id="<?php echo (int)$a['id']; ?>"
                                        data-patient="<?php echo htmlspecialchars($a['patient_name'] ?? 'N/A'); ?>"
                                        data-ic="<?php echo htmlspecialchars($a['patient_ic'] ?? 'N/A'); ?>"
                                        data-date="<?php echo htmlspecialchars($a['appointment_date'] ?? ''); ?>"
                                        data-time="<?php echo htmlspecialchars($a['appointment_time'] ?? ''); ?>"
                                        data-dept="<?php echo htmlspecialchars($a['department'] ?? ''); ?>"
                                        data-status="<?php echo htmlspecialchars($a['status'] ?? 'Pending'); ?>"
                                        data-reason="<?php echo htmlspecialchars($a['reason'] ?? ''); ?>"
                                ><i class="fas fa-edit"></i> Edit</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Appointment Modal -->
<div id="docAptAddModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.55);z-index:9999;align-items:center;justify-content:center;">
    <div style="width:96%;max-width:720px;background:rgba(17,25,40,0.85);backdrop-filter: blur(8px);border:1px solid rgba(255,255,255,0.18);border-radius:12px;color:#fff;padding:16px;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
            <h4 style="margin:0;">Add Appointment</h4>
            <button type="button" id="docAptAddClose" class="btn" style="background:#ef4444;border-color:#dc2628;color:#fff;"><i class="fas fa-times"></i></button>
        </div>
        <input type="hidden" id="docAptFormId">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
            <div>
                <label>Patient Name</label>
                <input type="text" id="docAptFormPatient" style="width:100%;padding:8px;border-radius:8px;border:1px solid rgba(255,255,255,0.18);background:rgba(255,255,255,0.06);color:#fff;">
            </div>
            <div>
                <label>Patient ID / IC</label>
                <input type="text" id="docAptFormPid" style="width:100%;padding:8px;border-radius:8px;border:1px solid rgba(255,255,255,0.18);background:rgba(255,255,255,0.06);color:#fff;">
            </div>
            <div>
                <label>Date</label>
                <input type="date" id="docAptFormDate" style="width:100%;padding:8px;border-radius:8px;border:1px solid rgba(255,255,255,0.18);background:rgba(255,255,255,0.06);color:#fff;">
            </div>
            <div>
                <label>Time</label>
                <input type="time" id="docAptFormTime" style="width:100%;padding:8px;border-radius:8px;border:1px solid rgba(255,255,255,0.18);background:rgba(255,255,255,0.06);color:#fff;">
            </div>
            <div>
                <label>Department</label>
                <input type="text" id="docAptFormDept" style="width:100%;padding:8px;border-radius:8px;border:1px solid rgba(255,255,255,0.18);background:rgba(255,255,255,0.06);color:#fff;">
            </div>
            <div>
                <label>Status</label>
                <select id="docAptFormStatus" style="width:100%;padding:8px;border-radius:8px;border:1px solid rgba(255,255,255,0.18);background:rgba(255,255,255,0.06);color:#fff;">
                    <option>Pending</option>
                    <option>Approved</option>
                    <option>Completed</option>
                    <option>Cancelled</option>
                </select>
            </div>
            <div style="grid-column:1 / -1;">
                <label>Reason</label>
                <textarea id="docAptFormReason" rows="3" style="width:100%;padding:8px;border-radius:8px;border:1px solid rgba(255,255,255,0.18);background:rgba(255,255,255,0.06);color:#fff;"></textarea>
            </div>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
            <button type="button" id="docAptFormCancel" class="btn" style="background:#6b7280;border-color:#4b5563;color:#fff;">Cancel</button>
            <button type="button" id="docAptFormSave" class="btn" style="background:#22c55e;border-color:#16a34a;color:#fff;">Save</button>
        </div>
    </div>
</div>

<!-- View Appointment Modal -->
<div id="docAptViewModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.55);z-index:9999;align-items:center;justify-content:center;">
    <div style="width:96%;max-width:640px;background:rgba(17,25,40,0.85);backdrop-filter: blur(8px);border:1px solid rgba(255,255,255,0.18);border-radius:12px;color:#fff;padding:16px;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
            <h4 style="margin:0;">Appointment Details</h4>
            <button type="button" id="docAptViewClose" class="btn" style="background:#ef4444;border-color:#dc2628;color:#fff;"><i class="fas fa-times"></i></button>
        </div>
        <div id="docAptViewBody" style="display:grid;grid-template-columns:1fr 1fr;gap:10px;"></div>
        <div style="display:flex;justify-content:flex-end;margin-top:12px;">
            <button type="button" id="docAptViewOk" class="btn" style="background:#3b82f6;border-color:#2563eb;color:#fff;">OK</button>
        </div>
    </div>
</div>
<script>
(function() {
    const card = document.getElementById('docAptCard');
    const input = document.getElementById('docAptSearch');
    const tbody = document.getElementById('docAptTableBody');
    const addModal = document.getElementById('docAptAddModal');
    const viewModal = document.getElementById('docAptViewModal');
    const viewBody = document.getElementById('docAptViewBody');
    const addClose = document.getElementById('docAptAddClose');
    const addCancel = document.getElementById('docAptFormCancel');
    const addSave = document.getElementById('docAptFormSave');
    const viewClose = document.getElementById('docAptViewClose');
    const viewOk = document.getElementById('docAptViewOk');

    let editingId = null;

    function filter() {
        const q = (input?.value || '').trim().toLowerCase();
        if (!tbody) return;
        Array.from(tbody.querySelectorAll('tr')).forEach(tr => {
            const text = tr.textContent.toLowerCase();
            tr.style.display = (!q || text.includes(q)) ? '' : 'none';
        });
    }
    function show(el) { if (el) { el.style.display = 'flex'; } }
    function hide(el) { if (el) { el.style.display = 'none'; } }
    function clearAddForm() {
        ['docAptFormPatient','docAptFormPid','docAptFormDate','docAptFormTime','docAptFormDept','docAptFormReason'].forEach(id=>{
            const el=document.getElementById(id); if (el) el.value='';
        });
        const st = document.getElementById('docAptFormStatus'); if (st) st.value='Pending';
    }
    function openViewModal(data) {
        if (!viewBody) return;
        viewBody.innerHTML = ''
            + `<div><strong>ID</strong><div>${data.id}</div></div>`
            + `<div><strong>Status</strong><div>${data.status}</div></div>`
            + `<div><strong>Patient</strong><div>${data.patient}</div></div>`
            + `<div><strong>IC</strong><div>${data.ic}</div></div>`
            + `<div><strong>Date</strong><div>${data.date}</div></div>`
            + `<div><strong>Time</strong><div>${data.time}</div></div>`
            + `<div style="grid-column:1 / -1;"><strong>Department</strong><div>${data.dept}</div></div>`
            + `<div style="grid-column:1 / -1;"><strong>Reason</strong><div>${data.reason}</div></div>`;
        show(viewModal);
    }

    // Container-level delegation for all clicks to avoid missing bindings on dynamic loads
    if (card) {
        card.addEventListener('click', (e) => {
            const searchBtn = e.target.closest('#docAptSearchBtn');
            if (searchBtn) { e.preventDefault(); filter(); return; }
            const addBtn = e.target.closest('#docAptAddBtn');
            if (addBtn) { e.preventDefault(); clearAddForm(); show(addModal); return; }
            const cancelBtn = e.target.closest('#docAptCancelBtn');
            if (cancelBtn) { e.preventDefault(); if (input) { input.value=''; filter(); } hide(addModal); return; }
            const vb = e.target.closest('.docAptViewBtn');
            if (vb) {
                e.preventDefault();
                const data = {
                    id: vb.getAttribute('data-id') || '',
                    patient: vb.getAttribute('data-patient') || '',
                    ic: vb.getAttribute('data-ic') || '',
                    date: vb.getAttribute('data-date') || '',
                    time: vb.getAttribute('data-time') || '',
                    dept: vb.getAttribute('data-dept') || '',
                    status: vb.getAttribute('data-status') || '',
                    reason: vb.getAttribute('data-reason') || ''
                };
                openViewModal(data);
                return;
            }
            const viewCloseBtn = e.target.closest('#docAptViewClose, #docAptViewOk');
            if (viewCloseBtn) { e.preventDefault(); hide(viewModal); return; }
            const eb = e.target.closest('.docAptEditBtn');
            if (eb) {
                e.preventDefault();
                // Enter edit mode and prefill modal fields
                editingId = eb.getAttribute('data-id') || null;
                const set = (id, val) => { const el = document.getElementById(id); if (el) el.value = val || ''; };
                set('docAptFormId', editingId || '');
                set('docAptFormPatient', eb.getAttribute('data-patient') || '');
                set('docAptFormPid', eb.getAttribute('data-ic') || '');
                set('docAptFormDate', eb.getAttribute('data-date') || '');
                set('docAptFormTime', eb.getAttribute('data-time') || '');
                set('docAptFormDept', eb.getAttribute('data-dept') || '');
                const st = document.getElementById('docAptFormStatus'); if (st) st.value = eb.getAttribute('data-status') || 'Pending';
                set('docAptFormReason', eb.getAttribute('data-reason') || '');
                show(addModal);
                return;
            }
        });
    }
    if (input) input.addEventListener('input', () => filter());

    // Direct listeners for modal buttons (modal is outside card container)
    if (viewClose) viewClose.addEventListener('click', () => hide(viewModal));
    if (viewOk) viewOk.addEventListener('click', () => hide(viewModal));
    if (addClose) addClose.addEventListener('click', () => hide(addModal));
    if (addCancel) addCancel.addEventListener('click', () => hide(addModal));
    if (addSave) {
        addSave.addEventListener('click', async () => {
            const getVal = (id) => {
                const el = document.getElementById(id);
                return el ? String(el.value || '').trim() : '';
            };
            const payload = new FormData();
            payload.append('ajax', '1');
            payload.append('action', 'save_doctor_appointment');
            payload.append('mode', editingId ? 'edit' : 'add');
            payload.append('id', editingId || getVal('docAptFormId'));
            payload.append('patient_name', getVal('docAptFormPatient'));
            payload.append('patient_ic', getVal('docAptFormPid'));
            payload.append('appointment_date', getVal('docAptFormDate'));
            payload.append('appointment_time', getVal('docAptFormTime'));
            payload.append('department', getVal('docAptFormDept'));
            payload.append('status', getVal('docAptFormStatus'));
            payload.append('reason', getVal('docAptFormReason'));

            try {
                const res = await fetch('modules/appointments.php', {
                    method: 'POST',
                    body: payload,
                    credentials: 'same-origin'
                });
                const raw = await res.text();
                let data;
                try {
                    data = JSON.parse(raw);
                } catch (parseErr) {
                    const snippet = (raw || '').trim().slice(0, 180);
                    throw new Error(`API returned non-JSON response. ${snippet}`);
                }
                if (!data.success) {
                    alert(data.message || 'Save failed.');
                    return;
                }
                alert(data.message || 'Saved successfully.');
                hide(addModal);
                // Reload current module content so table reflects DB changes
                if (window.location && window.location.pathname.includes('/doctor/dashboard.php')) {
                    const main = document.getElementById('mainContent');
                    if (main) {
                        const html = await (await fetch('modules/appointments.php', { credentials: 'same-origin' })).text();
                        main.innerHTML = html;
                        const scripts = main.querySelectorAll('script');
                        scripts.forEach(oldScript => {
                            const newScript = document.createElement('script');
                            Array.from(oldScript.attributes).forEach(attr => newScript.setAttribute(attr.name, attr.value));
                            newScript.textContent = oldScript.textContent || '';
                            oldScript.parentNode.replaceChild(newScript, oldScript);
                        });
                    } else {
                        window.location.reload();
                    }
                } else {
                    window.location.reload();
                }
            } catch (err) {
                alert('Save failed: ' + (err.message || 'Unknown error'));
            }
        });
    }
    if (addModal) {
        addModal.addEventListener('click', (e) => {
            if (e.target === addModal) hide(addModal);
        });
    }
    if (viewModal) {
        viewModal.addEventListener('click', (e) => {
            if (e.target === viewModal) hide(viewModal);
        });
    }
})();
</script>

