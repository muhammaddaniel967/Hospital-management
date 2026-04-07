<?php
require_once __DIR__ . '/config/database.php';

$conn = getDBConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    $ic = trim($_POST['patient_ic'] ?? '');
    if ($ic === '') {
        echo json_encode(['success' => false, 'message' => 'Please enter an IC number.']);
        exit();
    }

    $sql = "
        SELECT a.*, d.name AS doctor_name, d.specialization, u.name AS patient_name
        FROM appointments a
        LEFT JOIN doctors d ON a.doctor_id = d.id
        LEFT JOIN users u ON a.patient_id = u.id
        WHERE a.patient_ic = ?
          AND a.appointment_date >= CURDATE()
        ORDER BY a.appointment_date ASC, a.appointment_time ASC
        LIMIT 1
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit();
    }
    $stmt->bind_param("s", $ic);
    $stmt->execute();
    $result = $stmt->get_result();
    $apt = $result->fetch_assoc();
    $stmt->close();

    if (!$apt) {
        echo json_encode([
            'success' => false,
            'message' => 'No appointment found for this IC number.'
        ]);
        exit();
    }

    if (!isset($apt['estimated_wait_minutes']) || $apt['estimated_wait_minutes'] === null) {
        $avgDuration = (int)($apt['duration_minutes'] ?? 15);
        $avgDuration = $avgDuration > 0 ? $avgDuration : 15;
        $queuePos = (int)($apt['queue_number'] ?? 0);
        $apt['estimated_wait_minutes'] = max(0, ($queuePos - 1) * $avgDuration);
    }

    echo json_encode([
        'success' => true,
        'appointment' => [
            'patient_name' => $apt['patient_name'] ?? 'N/A',
            'appointment_date' => $apt['appointment_date'],
            'appointment_time' => $apt['appointment_time'],
            'doctor_name' => $apt['doctor_name'] ?? 'N/A',
            'department' => $apt['department'] ?? ($apt['specialization'] ?? '—'),
            'queue_number' => $apt['queue_number'],
            'status' => $apt['status'],
            'queue_status' => $apt['queue_status'],
            'estimated_wait_minutes' => (int)$apt['estimated_wait_minutes']
        ]
    ]);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Check Appointment Status</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --bg-dark: #020617;
            --bg-glass: rgba(15, 23, 42, 0.9);
            --bg-glass-light: rgba(30, 41, 59, 0.9);
            --radius-lg: 18px;
            --radius-md: 12px;
            --spacing-md: 12px;
            --spacing-lg: 20px;
            --transition-normal: 0.25s ease;
            --text-muted: #94a3b8;
        }
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Inter", sans-serif;
            background: radial-gradient(circle at top, #1d4ed8 0, #020617 55%);
            color: #e5e7eb;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .checker-shell {
            width: 100%;
            max-width: 720px;
            background: linear-gradient(135deg, rgba(15, 23, 42, 0.95), rgba(15, 23, 42, 0.98));
            border-radius: 24px;
            border: 1px solid rgba(148, 163, 184, 0.35);
            box-shadow: 0 24px 80px rgba(15, 23, 42, 0.9);
            padding: 28px 26px 26px;
            backdrop-filter: blur(32px);
        }
        .checker-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 24px;
        }
        .checker-header-left h1 {
            font-size: 1.5rem;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .checker-header-left p {
            font-size: 0.9rem;
            color: var(--text-muted);
        }
        .checker-form {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }
        .checker-input-wrap {
            flex: 1;
            min-width: 220px;
            position: relative;
        }
        .checker-input-wrap label {
            display: block;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--text-muted);
            margin-bottom: 6px;
        }
        .checker-input-wrap input {
            width: 100%;
            padding: 11px 38px 11px 12px;
            border-radius: var(--radius-md);
            border: 1px solid rgba(148, 163, 184, 0.5);
            background: var(--bg-glass);
            color: #e5e7eb;
            font-size: 0.95rem;
            outline: none;
            transition: border-color var(--transition-normal), box-shadow var(--transition-normal), background var(--transition-normal);
        }
        .checker-input-wrap input::placeholder {
            color: #64748b;
        }
        .checker-input-wrap input:focus {
            border-color: #60a5fa;
            box-shadow: 0 0 0 1px rgba(37, 99, 235, 0.4);
            background: #020617;
        }
        .checker-input-wrap .fa-id-card {
            position: absolute;
            right: 10px;
            top: 30px;
            color: #64748b;
            pointer-events: none;
        }
        .checker-button {
            padding: 11px 20px;
            border-radius: var(--radius-md);
            border: none;
            background: linear-gradient(135deg, #22c55e, #15803d);
            color: white;
            font-weight: 600;
            font-size: 0.95rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 14px 35px rgba(34, 197, 94, 0.35);
            transition: transform var(--transition-normal), box-shadow var(--transition-normal), filter var(--transition-normal);
            white-space: nowrap;
        }
        .checker-button:hover {
            transform: translateY(-1px);
            box-shadow: 0 20px 45px rgba(34, 197, 94, 0.5);
            filter: brightness(1.02);
        }
        .checker-button:disabled {
            opacity: 0.65;
            cursor: default;
            transform: none;
            box-shadow: none;
        }
        .checker-status {
            font-size: 0.85rem;
            color: var(--text-muted);
            margin-bottom: 6px;
            min-height: 18px;
        }
        .checker-result {
            border-radius: var(--radius-lg);
            background: var(--bg-glass-light);
            border: 1px solid rgba(148, 163, 184, 0.4);
            padding: 16px 16px 14px;
            min-height: 88px;
        }
        .checker-result.empty {
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            color: var(--text-muted);
        }
        .checker-apt-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
        }
        .checker-apt-patient {
            font-weight: 600;
            font-size: 1rem;
        }
        .checker-apt-queue {
            font-weight: 700;
            font-size: 0.9rem;
            color: #facc15;
        }
        .checker-apt-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 8px 18px;
            font-size: 0.84rem;
        }
        .checker-apt-item-label {
            color: var(--text-muted);
        }
        .checker-apt-item-value {
            color: #e5e7eb;
            font-weight: 500;
        }
        .checker-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 10px;
        }
        .tag-chip {
            font-size: 0.75rem;
            padding: 3px 10px;
            border-radius: 999px;
            border: 1px solid transparent;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .tag-status {
            background: rgba(59, 130, 246, 0.16);
            border-color: rgba(59, 130, 246, 0.4);
            color: #bfdbfe;
        }
        .tag-wait {
            background: rgba(250, 204, 21, 0.15);
            border-color: rgba(250, 204, 21, 0.45);
            color: #fef9c3;
        }
        .queue-dot {
            width: 9px;
            height: 9px;
            border-radius: 999px;
        }
        .queue-green { background: #22c55e; }
        .queue-blue { background: #3b82f6; }
        .queue-yellow { background: #eab308; }
        .queue-gray { background: #9ca3af; }
        .queue-red { background: #ef4444; }
        @media (max-width: 640px) {
            .checker-shell {
                padding: 20px 18px 18px;
            }
            .checker-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
            .checker-form {
                flex-direction: column;
            }
            .checker-button {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
<div class="checker-shell">
    <div class="checker-header">
        <div class="checker-header-left">
            <h1><i class="fas fa-user-clock"></i> Check Appointment Status</h1>
            <p>Enter your IC number to view your upcoming appointment, queue number, and live waiting time.</p>
        </div>
    </div>

    <form id="checkerForm" class="checker-form">
        <div class="checker-input-wrap">
            <label for="checker_ic">Patient IC Number</label>
            <input type="text" id="checker_ic" name="checker_ic" placeholder="e.g., 900101-14-5678" autocomplete="off">
            <i class="fas fa-id-card"></i>
        </div>
        <button type="submit" id="checkerButton" class="checker-button">
            <i class="fas fa-search"></i>
            Check Status
        </button>
    </form>

    <div id="checkerStatus" class="checker-status"></div>

    <div id="checkerResult" class="checker-result empty">
        No appointment loaded. Please enter your IC number.
    </div>
</div>

<script>
(function() {
    'use strict';

    const form = document.getElementById('checkerForm');
    const input = document.getElementById('checker_ic');
    const button = document.getElementById('checkerButton');
    const statusEl = document.getElementById('checkerStatus');
    const resultEl = document.getElementById('checkerResult');

    let lastIc = '';
    let pollTimer = null;

    function setLoading(loading) {
        if (loading) {
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Checking...';
        } else {
            button.disabled = false;
            button.innerHTML = '<i class="fas fa-search"></i> Check Status';
        }
    }

    function queueColor(status) {
        const s = (status || '').toLowerCase();
        if (s === 'waiting' || s === 'checked-in') return 'queue-green';
        if (s === 'called') return 'queue-blue';
        if (s === 'in consultation') return 'queue-yellow';
        if (s === 'completed') return 'queue-gray';
        if (s === 'missed' || s === 'cancelled' || s === 'no show') return 'queue-red';
        return 'queue-gray';
    }

    function formatDate(dateStr) {
        if (!dateStr) return 'N/A';
        const d = new Date(dateStr);
        if (Number.isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' });
    }

    function formatTime(timeStr) {
        if (!timeStr) return 'N/A';
        const parts = timeStr.split(':');
        if (parts.length < 2) return timeStr;
        const h = parseInt(parts[0], 10);
        const m = parts[1];
        const ampm = h >= 12 ? 'PM' : 'AM';
        const disp = (h % 12) || 12;
        return disp + ':' + m + ' ' + ampm;
    }

    function renderResult(data) {
        if (!data || !data.success || !data.appointment) {
            resultEl.classList.add('empty');
            resultEl.innerHTML = 'No appointment found for this IC number.';
            return;
        }
        resultEl.classList.remove('empty');

        const apt = data.appointment;
        const q = apt.queue_number ? '#' + apt.queue_number : '—';
        const wait = (apt.estimated_wait_minutes || 0) > 0
            ? apt.estimated_wait_minutes + ' minutes'
            : 'Now / Soon';

        const dotClass = queueColor(apt.queue_status || apt.status);

        resultEl.innerHTML = `
            <div class="checker-apt-header">
                <div class="checker-apt-patient">${apt.patient_name || 'N/A'}</div>
                <div class="checker-apt-queue">Queue ${q}</div>
            </div>
            <div class="checker-apt-grid">
                <div>
                    <div class="checker-apt-item-label">Appointment Date</div>
                    <div class="checker-apt-item-value">${formatDate(apt.appointment_date)}</div>
                </div>
                <div>
                    <div class="checker-apt-item-label">Time</div>
                    <div class="checker-apt-item-value">${formatTime(apt.appointment_time)}</div>
                </div>
                <div>
                    <div class="checker-apt-item-label">Doctor</div>
                    <div class="checker-apt-item-value">${apt.doctor_name || 'N/A'}</div>
                </div>
                <div>
                    <div class="checker-apt-item-label">Department</div>
                    <div class="checker-apt-item-value">${apt.department || '—'}</div>
                </div>
            </div>
            <div class="checker-tags">
                <span class="tag-chip tag-status">
                    <span class="queue-dot ${dotClass}"></span>
                    ${apt.status || 'Pending'}
                </span>
                <span class="tag-chip tag-wait">
                    <i class="fas fa-clock"></i>
                    Est. waiting time: ${wait}
                </span>
            </div>
        `;
    }

    function fetchStatus(ic, quiet) {
        if (!quiet) {
            statusEl.textContent = 'Checking appointment status...';
            setLoading(true);
        }
        const formData = new FormData();
        formData.append('ajax', '1');
        formData.append('patient_ic', ic);

        fetch('check_appointment.php', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (!quiet) {
                statusEl.textContent = data.success ? 'Latest appointment loaded.' : (data.message || 'Unable to find appointment.');
            }
            renderResult(data);
        })
        .catch(err => {
            if (!quiet) {
                statusEl.textContent = 'Error: ' + err.message;
            }
        })
        .finally(() => {
            if (!quiet) {
                setLoading(false);
            }
        });
    }

    form.addEventListener('submit', function(e) {
        e.preventDefault();
        const ic = (input.value || '').trim();
        if (!ic) {
            statusEl.textContent = 'Please enter an IC number.';
            input.focus();
            return;
        }
        lastIc = ic;
        if (pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
        fetchStatus(ic, false);
        pollTimer = setInterval(() => {
            if (lastIc) {
                fetchStatus(lastIc, true);
            }
        }, 10000);
    });
})();
</script>
</body>
</html>

