<?php
/**
 * Pharmacy API (Admin)
 * Single shared data source: MySQL `medicines` + `dispense_logs`.
 */

require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

header('Content-Type: application/json');

$conn = getDBConnection();

// Ensure required tables exist (defensive; init_tables.php also creates these)
$conn->query("CREATE TABLE IF NOT EXISTS medicines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    medicine_name VARCHAR(255) NOT NULL,
    category VARCHAR(255) DEFAULT NULL,
    dosage_form VARCHAR(100) DEFAULT NULL,
    strength VARCHAR(100) DEFAULT NULL,
    stock_qty INT NOT NULL DEFAULT 0,
    reorder_level INT NOT NULL DEFAULT 10,
    expiry_date DATE DEFAULT NULL,
    batch_no VARCHAR(100) DEFAULT NULL,
    supplier VARCHAR(255) DEFAULT NULL,
    status VARCHAR(50) DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$conn->query("CREATE TABLE IF NOT EXISTS dispense_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    patient_id INT DEFAULT NULL,
    patient_name VARCHAR(255) DEFAULT NULL,
    medicine_id INT NOT NULL,
    qty INT NOT NULL,
    notes TEXT DEFAULT NULL,
    dispensed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by INT DEFAULT NULL,
    created_by_email VARCHAR(255) DEFAULT NULL
)");

function json_fail($msg, $extra = []) {
    echo json_encode(array_merge(['success' => false, 'message' => $msg], $extra));
    exit();
}

function json_ok($data = [], $extra = []) {
    echo json_encode(array_merge(['success' => true, 'data' => $data], $extra));
    exit();
}

function is_valid_date($date) {
    if ($date === null || $date === '') return true;
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    switch ($action) {
        case 'list_medicines': {
            $search = trim($_GET['search'] ?? '');
            $sql = "SELECT * FROM medicines";
            $params = [];
            $types = '';
            if ($search !== '') {
                $sql .= " WHERE medicine_name LIKE ? OR category LIKE ? OR batch_no LIKE ? OR supplier LIKE ?";
                $s = '%' . $search . '%';
                $params = [$s, $s, $s, $s];
                $types = 'ssss';
            }
            $sql .= " ORDER BY medicine_name";

            if ($params) {
                $stmt = $conn->prepare($sql);
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $res = $stmt->get_result();
            } else {
                $res = $conn->query($sql);
            }

            $rows = [];
            while ($r = $res->fetch_assoc()) $rows[] = $r;
            if (isset($stmt)) $stmt->close();
            json_ok($rows);
        }

        case 'get_medicine': {
            $id = intval($_GET['id'] ?? 0);
            if ($id <= 0) json_fail('Invalid ID');
            $stmt = $conn->prepare("SELECT * FROM medicines WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res->fetch_assoc();
            $stmt->close();
            if (!$row) json_fail('Medicine not found');
            json_ok($row);
        }

        case 'create_medicine':
        case 'update_medicine': {
            $id = intval($_POST['id'] ?? 0);
            $medicine_name = trim($_POST['medicine_name'] ?? '');
            $category = trim($_POST['category'] ?? '');
            $dosage_form = trim($_POST['dosage_form'] ?? '');
            $strength = trim($_POST['strength'] ?? '');
            $stock_qty = intval($_POST['stock_qty'] ?? 0);
            $reorder_level = intval($_POST['reorder_level'] ?? 10);
            $expiry_date = $_POST['expiry_date'] ?? null;
            $batch_no = trim($_POST['batch_no'] ?? '');
            $supplier = trim($_POST['supplier'] ?? '');
            $status = trim($_POST['status'] ?? 'Active');

            if ($medicine_name === '') json_fail('Medicine name is required');
            if ($stock_qty < 0) json_fail('Stock quantity cannot be negative');
            if ($reorder_level < 0) json_fail('Reorder level cannot be negative');
            if (!is_valid_date($expiry_date)) json_fail('Invalid expiry date format (YYYY-MM-DD)');
            if ($status !== 'Active' && $status !== 'Inactive') json_fail('Invalid status');

            if ($action === 'create_medicine') {
                $stmt = $conn->prepare("INSERT INTO medicines (medicine_name, category, dosage_form, strength, stock_qty, reorder_level, expiry_date, batch_no, supplier, status)
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param(
                    "ssssisssss",
                    $medicine_name,
                    $category,
                    $dosage_form,
                    $strength,
                    $stock_qty,
                    $reorder_level,
                    $expiry_date,
                    $batch_no,
                    $supplier,
                    $status
                );
                if (!$stmt->execute()) json_fail('Database error: ' . $stmt->error);
                $newId = $conn->insert_id;
                $stmt->close();
                json_ok(['id' => $newId], ['message' => 'Medicine added successfully']);
            } else {
                if ($id <= 0) json_fail('Invalid ID');
                $stmt = $conn->prepare("UPDATE medicines
                                        SET medicine_name=?, category=?, dosage_form=?, strength=?, stock_qty=?, reorder_level=?, expiry_date=?, batch_no=?, supplier=?, status=?
                                        WHERE id=?");
                $stmt->bind_param(
                    "ssssisssssi",
                    $medicine_name,
                    $category,
                    $dosage_form,
                    $strength,
                    $stock_qty,
                    $reorder_level,
                    $expiry_date,
                    $batch_no,
                    $supplier,
                    $status,
                    $id
                );
                if (!$stmt->execute()) json_fail('Database error: ' . $stmt->error);
                $stmt->close();
                json_ok(['id' => $id], ['message' => 'Medicine updated successfully']);
            }
        }

        case 'delete_medicine': {
            $id = intval($_POST['id'] ?? 0);
            if ($id <= 0) json_fail('Invalid ID');
            $stmt = $conn->prepare("DELETE FROM medicines WHERE id = ?");
            $stmt->bind_param("i", $id);
            if (!$stmt->execute()) json_fail('Database error: ' . $stmt->error);
            $stmt->close();
            json_ok([], ['message' => 'Medicine deleted successfully']);
        }

        case 'adjust_stock': {
            $id = intval($_POST['id'] ?? 0);
            $delta = intval($_POST['delta'] ?? 0); // can be positive or negative
            if ($id <= 0) json_fail('Invalid ID');
            if ($delta === 0) json_fail('No stock change provided');

            $stmt = $conn->prepare("SELECT stock_qty FROM medicines WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$row) json_fail('Medicine not found');

            $newQty = intval($row['stock_qty']) + $delta;
            if ($newQty < 0) json_fail('Stock cannot go negative');

            $stmt = $conn->prepare("UPDATE medicines SET stock_qty = ? WHERE id = ?");
            $stmt->bind_param("ii", $newQty, $id);
            if (!$stmt->execute()) json_fail('Database error: ' . $stmt->error);
            $stmt->close();
            json_ok(['id' => $id, 'stock_qty' => $newQty], ['message' => 'Stock updated successfully']);
        }

        case 'low_stock': {
            $sql = "SELECT * FROM medicines WHERE stock_qty <= reorder_level ORDER BY stock_qty ASC, medicine_name ASC";
            $res = $conn->query($sql);
            $rows = [];
            while ($r = $res->fetch_assoc()) $rows[] = $r;
            json_ok($rows);
        }

        case 'expiry': {
            $days = intval($_GET['days'] ?? 30);
            if (!in_array($days, [30,60,90], true)) $days = 30;

            $expiring = [];
            $expired = [];

            $stmt = $conn->prepare("SELECT * FROM medicines WHERE expiry_date IS NOT NULL AND expiry_date >= CURDATE() AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY) ORDER BY expiry_date ASC");
            $stmt->bind_param("i", $days);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) $expiring[] = $r;
            $stmt->close();

            $res = $conn->query("SELECT * FROM medicines WHERE expiry_date IS NOT NULL AND expiry_date < CURDATE() ORDER BY expiry_date ASC");
            while ($r = $res->fetch_assoc()) $expired[] = $r;

            json_ok(['days' => $days, 'expiring' => $expiring, 'expired' => $expired]);
        }

        case 'list_patients': {
            $stmt = $conn->prepare("SELECT id, COALESCE(name, '') AS name, email FROM users WHERE role = ? ORDER BY id DESC LIMIT 200");
            $role = 'patient';
            $stmt->bind_param("s", $role);
            $stmt->execute();
            $res = $stmt->get_result();
            $rows = [];
            while ($r = $res->fetch_assoc()) $rows[] = $r;
            $stmt->close();
            json_ok($rows);
        }

        case 'dispense': {
            $medicine_id = intval($_POST['medicine_id'] ?? 0);
            $qty = intval($_POST['qty'] ?? 0);
            $patient_id = isset($_POST['patient_id']) && $_POST['patient_id'] !== '' ? intval($_POST['patient_id']) : null;
            $patient_name = trim($_POST['patient_name'] ?? '');
            $notes = trim($_POST['notes'] ?? '');

            if ($medicine_id <= 0) json_fail('Invalid medicine');
            if ($qty <= 0) json_fail('Quantity must be greater than 0');
            if ($patient_id === null && $patient_name === '') json_fail('Patient is required');

            $created_by = intval($_SESSION['user_id'] ?? 0);
            $created_by_email = $_SESSION['user_email'] ?? null;

            $conn->begin_transaction();

            // Lock row to prevent race conditions
            $stmt = $conn->prepare("SELECT stock_qty FROM medicines WHERE id = ? FOR UPDATE");
            $stmt->bind_param("i", $medicine_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$row) {
                $conn->rollback();
                json_fail('Medicine not found');
            }

            $stock = intval($row['stock_qty']);
            if ($stock < $qty) {
                $conn->rollback();
                json_fail('Insufficient stock. Available: ' . $stock);
            }

            $newStock = $stock - $qty;
            $stmt = $conn->prepare("UPDATE medicines SET stock_qty = ? WHERE id = ?");
            $stmt->bind_param("ii", $newStock, $medicine_id);
            if (!$stmt->execute()) {
                $conn->rollback();
                json_fail('Failed to update stock: ' . $stmt->error);
            }
            $stmt->close();

            $stmt = $conn->prepare("INSERT INTO dispense_logs (patient_id, patient_name, medicine_id, qty, notes, created_by, created_by_email) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param(
                "isiisis",
                $patient_id,
                $patient_name,
                $medicine_id,
                $qty,
                $notes,
                $created_by,
                $created_by_email
            );
            if (!$stmt->execute()) {
                $conn->rollback();
                json_fail('Failed to save dispense log: ' . $stmt->error);
            }
            $logId = $conn->insert_id;
            $stmt->close();

            $conn->commit();
            json_ok(['log_id' => $logId, 'medicine_id' => $medicine_id, 'stock_qty' => $newStock], ['message' => 'Medication dispensed successfully']);
        }

        case 'report': {
            $total = $conn->query("SELECT COUNT(*) AS c FROM medicines")->fetch_assoc()['c'] ?? 0;
            $low = $conn->query("SELECT COUNT(*) AS c FROM medicines WHERE stock_qty <= reorder_level")->fetch_assoc()['c'] ?? 0;
            $exp30 = $conn->query("SELECT COUNT(*) AS c FROM medicines WHERE expiry_date IS NOT NULL AND expiry_date >= CURDATE() AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)")->fetch_assoc()['c'] ?? 0;
            $expired = $conn->query("SELECT COUNT(*) AS c FROM medicines WHERE expiry_date IS NOT NULL AND expiry_date < CURDATE()")->fetch_assoc()['c'] ?? 0;

            $logs = [];
            $res = $conn->query("SELECT dl.id, dl.patient_name, dl.patient_id, dl.medicine_id, dl.qty, dl.dispensed_at, m.medicine_name
                                 FROM dispense_logs dl
                                 LEFT JOIN medicines m ON m.id = dl.medicine_id
                                 ORDER BY dl.dispensed_at DESC
                                 LIMIT 20");
            while ($r = $res->fetch_assoc()) $logs[] = $r;

            json_ok([
                'stats' => [
                    'totalMedicines' => intval($total),
                    'lowStock' => intval($low),
                    'expiring30' => intval($exp30),
                    'expired' => intval($expired),
                ],
                'recentDispenses' => $logs
            ]);
        }

        default:
            json_fail('Unknown action');
    }
} catch (Exception $e) {
    json_fail('Server error: ' . $e->getMessage());
} finally {
    $conn->close();
}

