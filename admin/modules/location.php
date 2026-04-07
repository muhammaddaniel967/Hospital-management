<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

$conn = getDBConnection();
$conn->set_charset('utf8mb4');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function location_json(bool $success, string $message = '', array $data = []): void {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit();
}

function ensure_location_schema(mysqli $conn): void {
    $conn->query("
        CREATE TABLE IF NOT EXISTS clinic_locations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            clinic_name VARCHAR(255) NOT NULL,
            address TEXT NOT NULL,
            map_embed_url TEXT DEFAULT NULL,
            google_maps_url TEXT DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
}

function list_locations(mysqli $conn): array {
    $rows = [];
    $res = $conn->query("SELECT * FROM clinic_locations ORDER BY is_active DESC, updated_at DESC, id DESC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
    }
    return $rows;
}

ensure_location_schema($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        $action = $_POST['action'];

        if ($action === 'list') {
            location_json(true, '', list_locations($conn));
        }

        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $clinic_name = trim($_POST['clinic_name'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $map_embed_url = trim($_POST['map_embed_url'] ?? '');
            $google_maps_url = trim($_POST['google_maps_url'] ?? '');
            $is_active = isset($_POST['is_active']) ? 1 : 0;

            if ($clinic_name === '' || $address === '') {
                location_json(false, 'Clinic name and address are required.');
            }

            if ($id > 0) {
                $stmt = $conn->prepare("UPDATE clinic_locations SET clinic_name=?, address=?, map_embed_url=?, google_maps_url=?, is_active=? WHERE id=?");
                $stmt->bind_param("ssssii", $clinic_name, $address, $map_embed_url, $google_maps_url, $is_active, $id);
                $stmt->execute();
                $stmt->close();
            } else {
                $stmt = $conn->prepare("INSERT INTO clinic_locations (clinic_name, address, map_embed_url, google_maps_url, is_active) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssi", $clinic_name, $address, $map_embed_url, $google_maps_url, $is_active);
                $stmt->execute();
                $stmt->close();
            }

            if ($is_active === 1) {
                $savedId = $id > 0 ? $id : (int)$conn->insert_id;
                $conn->query("UPDATE clinic_locations SET is_active = 0 WHERE id <> " . $savedId);
            }

            location_json(true, 'Location saved successfully.', list_locations($conn));
        }

        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                location_json(false, 'Invalid location ID.');
            }
            $stmt = $conn->prepare("DELETE FROM clinic_locations WHERE id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
            location_json(true, 'Location deleted successfully.', list_locations($conn));
        }

        location_json(false, 'Invalid action.');
    } catch (Throwable $e) {
        location_json(false, 'Location API error: ' . $e->getMessage());
    }
}
?>
<style>
.location-module { color: var(--text-primary); }
.location-layout { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
.location-card { background: var(--bg-glass-light); border: 1px solid rgba(148,163,184,.3); border-radius: 12px; padding: 1rem; }
.location-card h3 { margin-bottom: .75rem; }
.location-card input, .location-card textarea { width: 100%; margin-bottom: .6rem; padding: .6rem .7rem; border-radius: 8px; border: 1px solid rgba(148,163,184,.5); background: rgba(15,23,42,.9); color: #e5e7eb; }
.location-table { width: 100%; border-collapse: collapse; font-size: .85rem; }
.location-table th, .location-table td { border-bottom: 1px solid rgba(148,163,184,.25); padding: .5rem; text-align: left; }
.location-actions button { margin-right: .4rem; }
@media (max-width: 900px) { .location-layout { grid-template-columns: 1fr; } }
</style>

<div class="location-module" id="locationModule">
    <h2 style="margin-bottom:1rem;"><i class="fas fa-map-marker-alt"></i> Clinic Location</h2>
    <div class="location-layout">
        <div class="location-card">
            <h3>Add / Edit Clinic Location</h3>
            <form id="locationForm">
                <input type="hidden" name="action" value="save">
                <input type="hidden" id="locationId" name="id" value="0">
                <input type="text" name="clinic_name" id="clinic_name" placeholder="Clinic name" required>
                <textarea name="address" id="address" rows="3" placeholder="Clinic address" required></textarea>
                <input type="url" name="map_embed_url" id="map_embed_url" placeholder="Map embed URL (https://www.google.com/maps/embed?...)">
                <input type="url" name="google_maps_url" id="google_maps_url" placeholder="Google Maps URL (https://maps.google.com/...)">
                <label style="display:flex;gap:.5rem;align-items:center;margin:.4rem 0 .7rem 0;">
                    <input type="checkbox" name="is_active" id="is_active" checked>
                    Set as active location
                </label>
                <button type="submit" class="btn btn-primary">Save Location</button>
                <button type="button" class="btn btn-secondary" id="resetLocationForm">Reset</button>
            </form>
        </div>

        <div class="location-card">
            <h3>Saved Locations</h3>
            <table class="location-table">
                <thead>
                    <tr>
                        <th>Clinic</th>
                        <th>Address</th>
                        <th>Active</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="locationTableBody">
                    <tr><td colspan="4">Loading...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function() {
    const form = document.getElementById('locationForm');
    const tbody = document.getElementById('locationTableBody');
    const resetBtn = document.getElementById('resetLocationForm');
    const endpoint = 'modules/location.php';
    let rows = [];

    function esc(v) {
        const d = document.createElement('div');
        d.textContent = v || '';
        return d.innerHTML;
    }

    function renderTable() {
        if (!Array.isArray(rows) || rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4">No locations saved yet.</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map(r => `
            <tr data-id="${r.id}">
                <td>${esc(r.clinic_name)}</td>
                <td>${esc(r.address)}</td>
                <td>${String(r.is_active) === '1' ? 'Yes' : 'No'}</td>
                <td class="location-actions">
                    <button type="button" class="btn btn-secondary btn-edit">Edit</button>
                    <button type="button" class="btn btn-secondary btn-delete">Delete</button>
                </td>
            </tr>
        `).join('');
    }

    function resetForm() {
        form.reset();
        document.getElementById('locationId').value = '0';
        document.getElementById('is_active').checked = true;
    }

    function loadRows() {
        const fd = new FormData();
        fd.append('action', 'list');
        fetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json())
            .then(data => {
                if (!data.success) throw new Error(data.message || 'Failed to load locations');
                rows = Array.isArray(data.data) ? data.data : [];
                renderTable();
            })
            .catch(err => {
                tbody.innerHTML = `<tr><td colspan="4">${esc(err.message)}</td></tr>`;
            });
    }

    form.addEventListener('submit', function(e) {
        e.preventDefault();
        const fd = new FormData(form);
        fetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json())
            .then(data => {
                if (!data.success) throw new Error(data.message || 'Save failed');
                rows = Array.isArray(data.data) ? data.data : [];
                renderTable();
                resetForm();
                if (window.MedHospitalApp?.showToast) window.MedHospitalApp.showToast('Location saved', 'success');
            })
            .catch(err => {
                if (window.MedHospitalApp?.showToast) window.MedHospitalApp.showToast(err.message, 'error');
            });
    });

    tbody.addEventListener('click', function(e) {
        const row = e.target.closest('tr[data-id]');
        if (!row) return;
        const id = parseInt(row.getAttribute('data-id'), 10);
        const item = rows.find(x => Number(x.id) === id);
        if (!item) return;

        if (e.target.closest('.btn-edit')) {
            document.getElementById('locationId').value = item.id;
            document.getElementById('clinic_name').value = item.clinic_name || '';
            document.getElementById('address').value = item.address || '';
            document.getElementById('map_embed_url').value = item.map_embed_url || '';
            document.getElementById('google_maps_url').value = item.google_maps_url || '';
            document.getElementById('is_active').checked = String(item.is_active) === '1';
            return;
        }

        if (e.target.closest('.btn-delete')) {
            if (!confirm('Delete this location?')) return;
            const fd = new FormData();
            fd.append('action', 'delete');
            fd.append('id', String(id));
            fetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(r => r.json())
                .then(data => {
                    if (!data.success) throw new Error(data.message || 'Delete failed');
                    rows = Array.isArray(data.data) ? data.data : [];
                    renderTable();
                    if (window.MedHospitalApp?.showToast) window.MedHospitalApp.showToast('Location deleted', 'success');
                })
                .catch(err => {
                    if (window.MedHospitalApp?.showToast) window.MedHospitalApp.showToast(err.message, 'error');
                });
        }
    });

    resetBtn.addEventListener('click', resetForm);
    loadRows();
})();
</script>
