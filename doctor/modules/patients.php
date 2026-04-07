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
$doctorId = 0;
$stmt = $conn->prepare("SELECT doctor_id FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$res = $stmt->get_result();
if ($res && ($row = $res->fetch_assoc())) {
    $doctorId = (int)($row['doctor_id'] ?? 0);
}
$stmt->close();

$patients = [];
if ($doctorId > 0) {
    $q = $conn->prepare("SELECT DISTINCT patient_name, patient_ic, patient_phone, patient_email, department
                         FROM appointments
                         WHERE doctor_id = ?
                         ORDER BY patient_name ASC");
    $q->bind_param("i", $doctorId);
    $q->execute();
    $rr = $q->get_result();
    while ($rr && ($r = $rr->fetch_assoc())) $patients[] = $r;
    $q->close();
}
$conn->close();
?>
<div class="glass-card" id="docPatCard">
    <style>
        /* Scoped styles for doctor patients card */
        #docPatCard .btn { cursor: pointer; transition: all .15s ease; }
        #docPatCard .btn.btn-sm { padding: 6px 10px; font-size: 12px; border-radius: 8px; }
        #docPatCard table thead th { position: sticky; top: 0; background: rgba(17,25,40,0.85); }
        #docPatCard table tbody tr:hover { background: rgba(255,255,255,0.04); }
        #docPatCard input[type="text"] { outline: none; }
    </style>
    <h3 style="display:flex;align-items:center;justify-content:space-between;">
        <span><i class="fas fa-hospital-user"></i> My Patients</span>
        <span style="display:flex;gap:8px;align-items:center;">
            <button type="button" id="docPatAddBtn" class="btn" style="background:#3b82f6;border-color:#2563eb;color:#fff;"><i class="fas fa-plus"></i> Add</button>
            <button type="button" id="docPatCancelBtn" class="btn" style="background:#ef4444;border-color:#dc2628;color:#fff;"><i class="fas fa-times"></i> Cancel</button>
            <input type="text" id="docPatSearch" placeholder="Search patients..." style="padding:8px 10px;border-radius:8px;border:1px solid rgba(255,255,255,0.18);background:rgba(255,255,255,0.06);color:#fff;min-width:240px;">
            <button type="button" id="docPatSearchBtn" class="btn" style="background:#22c55e;border-color:#16a34a;color:#fff;"><i class="fas fa-search"></i> Search</button>
        </span>
    </h3>
    <div style="overflow:auto; margin-top:12px;">
        <table style="width:100%; border-collapse: collapse;">
            <thead>
                <tr>
                    <th style="text-align:left;padding:10px;">Name</th>
                    <th style="text-align:left;padding:10px;">IC</th>
                    <th style="text-align:left;padding:10px;">Phone</th>
                    <th style="text-align:left;padding:10px;">Email</th>
                    <th style="text-align:left;padding:10px;">Department</th>
                    <th style="text-align:left;padding:10px;">Actions</th>
                </tr>
            </thead>
            <tbody id="docPatTableBody">
                <?php if (empty($patients)): ?>
                    <tr><td colspan="6" style="padding:12px;">No patient records from your appointments yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($patients as $p): ?>
                        <tr>
                            <td style="padding:10px;"><?php echo htmlspecialchars($p['patient_name'] ?? 'N/A'); ?></td>
                            <td style="padding:10px;"><?php echo htmlspecialchars($p['patient_ic'] ?? 'N/A'); ?></td>
                            <td style="padding:10px;"><?php echo htmlspecialchars($p['patient_phone'] ?? 'N/A'); ?></td>
                            <td style="padding:10px;"><?php echo htmlspecialchars($p['patient_email'] ?? 'N/A'); ?></td>
                            <td style="padding:10px;"><?php echo htmlspecialchars($p['department'] ?? ''); ?></td>
                            <td style="padding:10px;">
                                <button type="button"
                                        class="btn btn-sm docPatViewBtn"
                                        style="background:#0ea5e9;border-color:#0284c7;color:#fff;"
                                        data-name="<?php echo htmlspecialchars($p['patient_name'] ?? 'N/A'); ?>"
                                        data-ic="<?php echo htmlspecialchars($p['patient_ic'] ?? 'N/A'); ?>"
                                        data-phone="<?php echo htmlspecialchars($p['patient_phone'] ?? 'N/A'); ?>"
                                        data-email="<?php echo htmlspecialchars($p['patient_email'] ?? 'N/A'); ?>"
                                        data-dept="<?php echo htmlspecialchars($p['department'] ?? ''); ?>"
                                ><i class="fas fa-eye"></i> View</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- View Patient Modal -->
<div id="docPatViewModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.55);z-index:9999;align-items:center;justify-content:center;">
    <div style="width:96%;max-width:640px;background:rgba(17,25,40,0.85);backdrop-filter: blur(8px);border:1px solid rgba(255,255,255,0.18);border-radius:12px;color:#fff;padding:16px;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
            <h4 style="margin:0;">Patient Details</h4>
            <button type="button" id="docPatViewClose" class="btn" style="background:#ef4444;border-color:#dc2628;color:#fff;"><i class="fas fa-times"></i></button>
        </div>
        <div id="docPatViewBody" style="display:grid;grid-template-columns:1fr 1fr;gap:10px;"></div>
        <div style="display:flex;justify-content:flex-end;margin-top:12px;">
            <button type="button" id="docPatViewOk" class="btn" style="background:#3b82f6;border-color:#2563eb;color:#fff;">OK</button>
        </div>
    </div>
</div>

<script>
(function() {
    const card = document.getElementById('docPatCard');
    const input = document.getElementById('docPatSearch');
    const tbody = document.getElementById('docPatTableBody');
    const viewModal = document.getElementById('docPatViewModal');
    const viewClose = document.getElementById('docPatViewClose');
    const viewOk = document.getElementById('docPatViewOk');
    const viewBody = document.getElementById('docPatViewBody');

    function filter() {
        const q = (input?.value || '').trim().toLowerCase();
        if (!tbody) return;
        Array.from(tbody.querySelectorAll('tr')).forEach(tr => {
            const text = tr.textContent.toLowerCase();
            tr.style.display = (!q || text.includes(q)) ? '' : 'none';
        });
    }
    function show(el) { if (el) el.style.display = 'flex'; }
    function hide(el) { if (el) el.style.display = 'none'; }
    function openView(data) {
        if (!viewBody) return;
        viewBody.innerHTML = ''
            + `<div><strong>Name</strong><div>${data.name}</div></div>`
            + `<div><strong>IC</strong><div>${data.ic}</div></div>`
            + `<div><strong>Phone</strong><div>${data.phone}</div></div>`
            + `<div><strong>Email</strong><div>${data.email}</div></div>`
            + `<div style="grid-column:1 / -1;"><strong>Department</strong><div>${data.dept}</div></div>`;
        show(viewModal);
    }

    if (card) {
        card.addEventListener('click', (e) => {
            const searchBtn = e.target.closest('#docPatSearchBtn');
            if (searchBtn) { e.preventDefault(); filter(); return; }
            const cancelBtn = e.target.closest('#docPatCancelBtn');
            if (cancelBtn) { e.preventDefault(); if (input) { input.value=''; filter(); } return; }
            const addBtn = e.target.closest('#docPatAddBtn');
            if (addBtn) { e.preventDefault(); alert('Add clicked (demo). Doctor-side patient creation is usually managed by admin.'); return; }
            const vb = e.target.closest('.docPatViewBtn');
            if (vb) {
                e.preventDefault();
                const data = {
                    name: vb.getAttribute('data-name') || '',
                    ic: vb.getAttribute('data-ic') || '',
                    phone: vb.getAttribute('data-phone') || '',
                    email: vb.getAttribute('data-email') || '',
                    dept: vb.getAttribute('data-dept') || ''
                };
                openView(data);
                return;
            }
            const viewCloseBtn = e.target.closest('#docPatViewClose, #docPatViewOk');
            if (viewCloseBtn) { e.preventDefault(); hide(viewModal); return; }
        });
    }
    if (input) input.addEventListener('input', () => filter());

    // Direct listeners for modal buttons (modal is outside card container)
    if (viewClose) viewClose.addEventListener('click', () => hide(viewModal));
    if (viewOk) viewOk.addEventListener('click', () => hide(viewModal));
    if (viewModal) {
        viewModal.addEventListener('click', (e) => {
            if (e.target === viewModal) hide(viewModal);
        });
    }
})();
</script>

