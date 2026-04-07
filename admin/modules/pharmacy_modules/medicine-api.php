<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

header('Content-Type: application/json');

$conn = getDBConnection();

// Ensure pharmacy table has all required columns
$columns = $conn->query("SHOW COLUMNS FROM pharmacy LIKE 'medicine_code'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE pharmacy ADD COLUMN medicine_code VARCHAR(50) DEFAULT NULL");
}
$columns = $conn->query("SHOW COLUMNS FROM pharmacy LIKE 'description'");
if ($columns->num_rows == 0) {
    $conn->query("ALTER TABLE pharmacy ADD COLUMN description TEXT DEFAULT NULL");
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    switch ($method) {
        case 'GET':
            handleGet($conn, $action);
            break;
        case 'POST':
            handlePost($conn, $action);
            break;
        case 'PUT':
        case 'DELETE':
            parse_str(file_get_contents('php://input'), $_REQUEST);
            if ($method === 'PUT') {
                handlePost($conn, 'update');
            } else {
                handlePost($conn, 'delete');
            }
            break;
        default:
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} finally {
    $conn->close();
}

function handleGet($conn, $action) {
    if ($action === 'list') {
        $search = $_GET['search'] ?? '';
        $filter = $_GET['filter'] ?? 'all'; // all, lowstock, expiring, expired
        $view = $_GET['view'] ?? 'manage'; // manage, inventory, lowstock, expiry, report
        
        $where = [];
        $params = [];
        $types = '';
        
        // Search filter
        if (!empty($search)) {
            $where[] = "(product_name LIKE ? OR medicine_code LIKE ? OR category LIKE ?)";
            $searchParam = "%$search%";
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $types .= 'sss';
        }
        
        // View-specific filters
        if ($view === 'inventory' || $filter === 'lowstock') {
            $where[] = "quantity <= 10 AND quantity > 0";
        } elseif ($view === 'lowstock') {
            $where[] = "quantity <= 10 AND quantity > 0";
        } elseif ($view === 'expiry') {
            $where[] = "expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND expiry_date >= CURDATE()";
        } elseif ($filter === 'expired') {
            $where[] = "expiry_date IS NOT NULL AND expiry_date < CURDATE()";
        } elseif ($filter === 'expiring') {
            $where[] = "expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND expiry_date >= CURDATE()";
        }
        
        $sql = "SELECT id, product_name as medicine_name, 
                       COALESCE(medicine_code, '') as medicine_code,
                       category, quantity as quantity_stock, 
                       unit_price, expiry_date, 
                       COALESCE(description, '') as description,
                       status, created_at
                FROM pharmacy";
        
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        
        $sql .= " ORDER BY product_name";
        
        if (!empty($params)) {
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
        } else {
            $result = $conn->query($sql);
        }
        
        $medicines = [];
        while ($row = $result->fetch_assoc()) {
            $medicines[] = $row;
        }
        
        echo json_encode(['success' => true, 'data' => $medicines]);
        
    } elseif ($action === 'get') {
        $id = intval($_GET['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid ID']);
            return;
        }
        
        $stmt = $conn->prepare("SELECT id, product_name as medicine_name, 
                                       COALESCE(medicine_code, '') as medicine_code,
                                       category, quantity as quantity_stock, 
                                       unit_price, expiry_date, 
                                       COALESCE(description, '') as description,
                                       status, created_at
                                FROM pharmacy WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $medicine = $result->fetch_assoc();
        $stmt->close();
        
        if ($medicine) {
            echo json_encode(['success' => true, 'data' => $medicine]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Medicine not found']);
        }
        
    } elseif ($action === 'stats') {
        $total = $conn->query("SELECT COUNT(*) as count FROM pharmacy")->fetch_assoc()['count'];
        $lowStock = $conn->query("SELECT COUNT(*) as count FROM pharmacy WHERE quantity <= 10 AND quantity > 0")->fetch_assoc()['count'];
        $expiring = $conn->query("SELECT COUNT(*) as count FROM pharmacy WHERE expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND expiry_date >= CURDATE()")->fetch_assoc()['count'];
        $expired = $conn->query("SELECT COUNT(*) as count FROM pharmacy WHERE expiry_date IS NOT NULL AND expiry_date < CURDATE()")->fetch_assoc()['count'];
        $outOfStock = $conn->query("SELECT COUNT(*) as count FROM pharmacy WHERE quantity = 0")->fetch_assoc()['count'];
        
        echo json_encode([
            'success' => true,
            'data' => [
                'total' => intval($total),
                'lowStock' => intval($lowStock),
                'expiring' => intval($expiring),
                'expired' => intval($expired),
                'outOfStock' => intval($outOfStock)
            ]
        ]);
    }
}

function handlePost($conn, $action) {
    if ($action === 'add' || $action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $medicine_name = trim($_POST['medicine_name'] ?? '');
        $medicine_code = trim($_POST['medicine_code'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $quantity_stock = intval($_POST['quantity_stock'] ?? 0);
        $unit_price = floatval($_POST['unit_price'] ?? 0);
        $expiry_date = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
        $description = trim($_POST['description'] ?? '');
        
        // Validation
        if (empty($medicine_name)) {
            echo json_encode(['success' => false, 'message' => 'Medicine name is required']);
            return;
        }
        
        if ($quantity_stock < 0) {
            echo json_encode(['success' => false, 'message' => 'Stock quantity cannot be negative']);
            return;
        }
        
        // Calculate status
        if ($quantity_stock == 0) {
            $status = 'Out of Stock';
        } elseif ($quantity_stock <= 10) {
            $status = 'Low Stock';
        } else {
            $status = 'In Stock';
        }
        
        if ($action === 'add') {
            $stmt = $conn->prepare("INSERT INTO pharmacy (product_name, medicine_code, category, quantity, unit_price, expiry_date, description, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssidsss", $medicine_name, $medicine_code, $category, $quantity_stock, $unit_price, $expiry_date, $description, $status);
        } else {
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid ID']);
                return;
            }
            $stmt = $conn->prepare("UPDATE pharmacy SET product_name=?, medicine_code=?, category=?, quantity=?, unit_price=?, expiry_date=?, description=?, status=? WHERE id=?");
            $stmt->bind_param("sssidsssi", $medicine_name, $medicine_code, $category, $quantity_stock, $unit_price, $expiry_date, $description, $status, $id);
        }
        
        if ($stmt->execute()) {
            $newId = $action === 'add' ? $conn->insert_id : $id;
            echo json_encode(['success' => true, 'message' => 'Medicine ' . ($action === 'add' ? 'added' : 'updated') . ' successfully', 'id' => $newId]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
        
    } elseif ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid ID']);
            return;
        }
        
        $stmt = $conn->prepare("DELETE FROM pharmacy WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Medicine deleted successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
    }
}
?>
