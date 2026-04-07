<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

$conn = getDBConnection();

// Update stock status automatically
$conn->query("UPDATE pharmacy SET status = CASE 
    WHEN quantity = 0 THEN 'Out of Stock'
    WHEN quantity >= 1 AND quantity <= 10 THEN 'Low Stock'
    ELSE 'In Stock'
END");

// Handle CRUD operations
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add' || $action === 'edit') {
        $product_name = trim($_POST['product_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $quantity = intval($_POST['quantity'] ?? 0);
        $unit_price = floatval($_POST['unit_price'] ?? 0);
        $expiry_date = $_POST['expiry_date'] ?? null;
        $description = trim($_POST['description'] ?? '');
        
        // Determine status
        if ($quantity == 0) {
            $status = 'Out of Stock';
        } elseif ($quantity >= 1 && $quantity <= 10) {
            $status = 'Low Stock';
        } else {
            $status = 'In Stock';
        }
        
        if ($action === 'add') {
            $stmt = $conn->prepare("INSERT INTO pharmacy (product_name, category, quantity, unit_price, expiry_date, description, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssidsss", $product_name, $category, $quantity, $unit_price, $expiry_date, $description, $status);
            if ($stmt->execute()) {
                $success = "Medicine added successfully!";
            } else {
                $error = "Error adding medicine.";
            }
        } else {
            $id = intval($_POST['id'] ?? 0);
            $stmt = $conn->prepare("UPDATE pharmacy SET product_name = ?, category = ?, quantity = ?, unit_price = ?, expiry_date = ?, description = ?, status = ? WHERE id = ?");
            $stmt->bind_param("ssidsssi", $product_name, $category, $quantity, $unit_price, $expiry_date, $description, $status, $id);
            if ($stmt->execute()) {
                $success = "Medicine updated successfully!";
            } else {
                $error = "Error updating medicine.";
            }
        }
        $stmt->close();
    } elseif ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        $stmt = $conn->prepare("DELETE FROM pharmacy WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            $success = "Medicine deleted successfully!";
        } else {
            $error = "Error deleting medicine.";
        }
        $stmt->close();
    }
}

// Get all products
$products = $conn->query("SELECT * FROM pharmacy ORDER BY product_name");
$categories = $conn->query("SELECT DISTINCT category FROM pharmacy WHERE category IS NOT NULL AND category != '' ORDER BY category");

// Get statistics
$totalProducts = $conn->query("SELECT COUNT(*) as count FROM pharmacy")->fetch_assoc()['count'];
$lowStockCount = $conn->query("SELECT COUNT(*) as count FROM pharmacy WHERE quantity >= 1 AND quantity <= 10")->fetch_assoc()['count'];
$outOfStockCount = $conn->query("SELECT COUNT(*) as count FROM pharmacy WHERE quantity = 0")->fetch_assoc()['count'];
$inStockCount = $conn->query("SELECT COUNT(*) as count FROM pharmacy WHERE quantity > 10")->fetch_assoc()['count'];

$conn->close();
?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    .module-container {
        background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
        min-height: 100vh;
        padding: 2rem;
        animation: fadeIn 0.5s ease;
    }
    
    .module-header {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        padding: 1.5rem;
        border-radius: 15px;
        margin-bottom: 2rem;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
    }
    
    .module-header h2 {
        color: #2c3e50;
        margin: 0;
        font-size: 1.8rem;
        font-weight: 700;
    }
    
    .controls-bar {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        padding: 1.5rem;
        border-radius: 15px;
        margin-bottom: 2rem;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        display: grid;
        grid-template-columns: 2fr 1fr 1fr 1fr auto;
        gap: 1rem;
        align-items: center;
    }
    
    .search-input {
        width: 100%;
        padding: 0.8rem 1rem;
        border: 2px solid #e0e0e0;
        border-radius: 10px;
        font-size: 0.95rem;
        transition: all 0.3s ease;
    }
    
    .search-input:focus {
        outline: none;
        border-color: #667eea;
        box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
    }
    
    .filter-select, .sort-select, .rows-select {
        padding: 0.8rem 1rem;
        border: 2px solid #e0e0e0;
        border-radius: 10px;
        font-size: 0.95rem;
        background: white;
        cursor: pointer;
        transition: all 0.3s ease;
    }
    
    .filter-select:focus, .sort-select:focus, .rows-select:focus {
        outline: none;
        border-color: #667eea;
        box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
    }
    
    .btn-add {
        background: linear-gradient(135deg, #50C878 0%, #4CAF50 100%);
        color: white;
        border: none;
        padding: 0.8rem 1.5rem;
        border-radius: 10px;
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        box-shadow: 0 4px 15px rgba(80, 200, 120, 0.3);
        white-space: nowrap;
    }
    
    .btn-add:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(80, 200, 120, 0.4);
    }
    
    .table-wrapper {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        border-radius: 15px;
        padding: 1.5rem;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        overflow-x: auto;
    }
    
    table {
        width: 100%;
        border-collapse: collapse;
        min-width: 1000px;
    }
    
    thead {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    }
    
    th {
        padding: 1rem;
        text-align: left;
        color: white;
        font-weight: 600;
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    
    td {
        padding: 1rem;
        border-bottom: 1px solid #f0f0f0;
        font-size: 0.9rem;
        color: #2c3e50;
    }
    
    tbody tr {
        transition: all 0.2s ease;
    }
    
    tbody tr:hover {
        background: rgba(102, 126, 234, 0.05);
        transform: scale(1.01);
    }
    
    .status-badge {
        display: inline-block;
        padding: 0.4rem 0.8rem;
        border-radius: 20px;
        font-size: 0.8rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    
    .status-badge.in-stock {
        background: linear-gradient(135deg, #50C878, #4CAF50);
        color: white;
    }
    
    .status-badge.low-stock {
        background: linear-gradient(135deg, #FFA07A, #FF8C69);
        color: white;
    }
    
    .status-badge.out-of-stock {
        background: linear-gradient(135deg, #FF6B6B, #FF5252);
        color: white;
    }
    
    .status-badge.expired {
        background: linear-gradient(135deg, #9B59B6, #8E44AD);
        color: white;
    }
    
    .btn-action {
        padding: 0.5rem 1rem;
        border: none;
        border-radius: 8px;
        font-size: 0.85rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        margin-right: 0.5rem;
    }
    
    .btn-edit {
        background: linear-gradient(135deg, #4A90E2, #357ABD);
        color: white;
    }
    
    .btn-edit:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(74, 144, 226, 0.4);
    }
    
    .btn-delete {
        background: linear-gradient(135deg, #FF6B6B, #FF5252);
        color: white;
    }
    
    .btn-delete:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(255, 107, 107, 0.4);
    }
    
    .pagination {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 1.5rem;
        padding-top: 1.5rem;
        border-top: 2px solid #f0f0f0;
    }
    
    .pagination-info {
        color: #7f8c8d;
        font-size: 0.9rem;
    }
    
    .pagination-buttons {
        display: flex;
        gap: 0.5rem;
    }
    
    .pagination-btn {
        padding: 0.5rem 1rem;
        border: 2px solid #e0e0e0;
        background: white;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.3s ease;
        font-size: 0.9rem;
    }
    
    .pagination-btn:hover:not(:disabled) {
        border-color: #667eea;
        background: #667eea;
        color: white;
    }
    
    .pagination-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }
    
    .pagination-btn.active {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-color: transparent;
    }
    
    @media (max-width: 1200px) {
        .controls-bar {
            grid-template-columns: 1fr;
        }
    }
    
    @keyframes fadeIn {
        from {
            opacity: 0;
            transform: translateY(20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
</style>

<div class="module-container">
    <div class="module-header">
        <h2><i class="fas fa-cog"></i> Manage Medicine Inventory</h2>
        <button class="btn-add" onclick="openModal('add')">
            <i class="fas fa-plus"></i> Add Medicine
        </button>
    </div>
    
    <?php if ($success): ?>
        <div class="notification" style="background: linear-gradient(135deg, #50C878, #4CAF50); color: white; padding: 1rem; border-radius: 10px; margin-bottom: 1rem; text-align: center;">
            <strong>✓</strong> <?php echo htmlspecialchars($success); ?>
        </div>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <div class="notification" style="background: linear-gradient(135deg, #FF6B6B, #FF5252); color: white; padding: 1rem; border-radius: 10px; margin-bottom: 1rem; text-align: center;">
            <strong>✗</strong> <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>
    
    <!-- Controls Bar -->
    <div class="controls-bar">
        <input type="text" id="searchInput" class="search-input" placeholder="🔍 Search by name or category...">
        
        <select id="categoryFilter" class="filter-select">
            <option value="">All Categories</option>
            <?php while ($cat = $categories->fetch_assoc()): ?>
                <option value="<?php echo htmlspecialchars($cat['category']); ?>">
                    <?php echo htmlspecialchars($cat['category']); ?>
                </option>
            <?php endwhile; ?>
        </select>
        
        <select id="statusFilter" class="filter-select">
            <option value="">All Status</option>
            <option value="In Stock">In Stock</option>
            <option value="Low Stock">Low Stock</option>
            <option value="Out of Stock">Out of Stock</option>
        </select>
        
        <select id="sortSelect" class="sort-select">
            <option value="name">Sort by Name</option>
            <option value="stock">Sort by Stock</option>
            <option value="expiry">Sort by Expiry</option>
            <option value="price">Sort by Price</option>
        </select>
        
        <select id="rowsPerPage" class="rows-select">
            <option value="10">10 rows</option>
            <option value="20" selected>20 rows</option>
            <option value="50">50 rows</option>
            <option value="100">100 rows</option>
        </select>
    </div>
    
    <!-- Table -->
    <div class="table-wrapper">
        <table id="inventoryTable">
            <thead>
                <tr>
                    <th>Medicine Name</th>
                    <th>Category</th>
                    <th>Stock</th>
                    <th>Expiry Date</th>
                    <th>Price</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="tableBody">
                <?php 
                $rowCount = 0;
                while ($product = $products->fetch_assoc()): 
                    $rowCount++;
                    $expiryDate = $product['expiry_date'] ? date('Y-m-d', strtotime($product['expiry_date'])) : '';
                    $isExpired = $expiryDate && strtotime($expiryDate) < strtotime('today');
                    $statusClass = strtolower(str_replace(' ', '-', $product['status']));
                    if ($isExpired) $statusClass = 'expired';
                ?>
                    <tr class="product-row" 
                        data-name="<?php echo strtolower(htmlspecialchars($product['product_name'])); ?>" 
                        data-category="<?php echo strtolower(htmlspecialchars($product['category'])); ?>"
                        data-status="<?php echo htmlspecialchars($product['status']); ?>"
                        data-stock="<?php echo $product['quantity']; ?>"
                        data-expiry="<?php echo $expiryDate; ?>"
                        data-price="<?php echo $product['unit_price']; ?>">
                        <td><strong><?php echo htmlspecialchars($product['product_name']); ?></strong></td>
                        <td><?php echo htmlspecialchars($product['category']); ?></td>
                        <td><?php echo $product['quantity']; ?></td>
                        <td><?php echo $expiryDate ? date('M d, Y', strtotime($expiryDate)) : 'N/A'; ?></td>
                        <td>$<?php echo number_format($product['unit_price'], 2); ?></td>
                        <td>
                            <span class="status-badge <?php echo $statusClass; ?>">
                                <?php echo $isExpired ? 'Expired' : htmlspecialchars($product['status']); ?>
                            </span>
                        </td>
                        <td>
                            <button class="btn-action btn-edit" onclick="openModal('edit', <?php echo $product['id']; ?>)">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                            <button class="btn-action btn-delete" onclick="deleteProduct(<?php echo $product['id']; ?>, '<?php echo htmlspecialchars($product['product_name']); ?>')">
                                <i class="fas fa-trash"></i> Delete
                            </button>
                        </td>
                    </tr>
                <?php endwhile; ?>
                
                <?php if ($rowCount === 0): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 3rem; color: #7f8c8d;">
                            <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 1rem; display: block; opacity: 0.5;"></i>
                            <p>No medicines found. Click "Add Medicine" to get started.</p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Pagination -->
    <div class="pagination">
        <div class="pagination-info" id="paginationInfo">
            Showing <span id="showingFrom">1</span> - <span id="showingTo">20</span> of <span id="totalRows"><?php echo $rowCount; ?></span> medicines
        </div>
        <div class="pagination-buttons" id="paginationButtons">
            <!-- Pagination buttons will be generated by JavaScript -->
        </div>
    </div>
</div>

<!-- Add/Edit Modal -->
<div id="productModal" class="modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 10000; align-items: center; justify-content: center;">
    <div class="modal-content" style="background: white; padding: 2rem; border-radius: 20px; max-width: 600px; width: 90%; max-height: 90vh; overflow-y: auto; box-shadow: 0 20px 60px rgba(0,0,0,0.3);">
        <h2 id="modalTitle" style="margin: 0 0 1.5rem 0; color: #2c3e50;">Add Medicine</h2>
        <form id="productForm" method="POST">
            <input type="hidden" name="action" id="formAction" value="add">
            <input type="hidden" name="id" id="productId">
            
            <div style="margin-bottom: 1.5rem;">
                <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50;">Product Name *</label>
                <input type="text" name="product_name" id="product_name" required style="width: 100%; padding: 0.8rem; border: 2px solid #e0e0e0; border-radius: 10px; font-size: 0.95rem;">
            </div>
            
            <div style="margin-bottom: 1.5rem;">
                <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50;">Category *</label>
                <input type="text" name="category" id="category" required style="width: 100%; padding: 0.8rem; border: 2px solid #e0e0e0; border-radius: 10px; font-size: 0.95rem;">
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem;">
                <div>
                    <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50;">Quantity *</label>
                    <input type="number" name="quantity" id="quantity" min="0" required style="width: 100%; padding: 0.8rem; border: 2px solid #e0e0e0; border-radius: 10px; font-size: 0.95rem;">
                </div>
                <div>
                    <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50;">Unit Price *</label>
                    <input type="number" step="0.01" name="unit_price" id="unit_price" min="0" required style="width: 100%; padding: 0.8rem; border: 2px solid #e0e0e0; border-radius: 10px; font-size: 0.95rem;">
                </div>
            </div>
            
            <div style="margin-bottom: 1.5rem;">
                <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50;">Expiry Date</label>
                <input type="date" name="expiry_date" id="expiry_date" style="width: 100%; padding: 0.8rem; border: 2px solid #e0e0e0; border-radius: 10px; font-size: 0.95rem;">
            </div>
            
            <div style="margin-bottom: 1.5rem;">
                <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50;">Description</label>
                <textarea name="description" id="description" rows="3" style="width: 100%; padding: 0.8rem; border: 2px solid #e0e0e0; border-radius: 10px; font-size: 0.95rem; resize: vertical;"></textarea>
            </div>
            
            <div style="display: flex; gap: 1rem; justify-content: flex-end; margin-top: 2rem;">
                <button type="button" onclick="closeModal()" style="padding: 0.8rem 1.5rem; background: #e0e0e0; color: #2c3e50; border: none; border-radius: 10px; font-weight: 600; cursor: pointer;">Cancel</button>
                <button type="submit" style="padding: 0.8rem 1.5rem; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; border-radius: 10px; font-weight: 600; cursor: pointer;">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
// Initialize table functionality
document.addEventListener('DOMContentLoaded', function() {
    if (window.pharmacyManager) {
        window.pharmacyManager.initInventoryTable();
    }
    initTableControls();
});

function initTableControls() {
    const searchInput = document.getElementById('searchInput');
    const categoryFilter = document.getElementById('categoryFilter');
    const statusFilter = document.getElementById('statusFilter');
    const sortSelect = document.getElementById('sortSelect');
    const rowsPerPage = document.getElementById('rowsPerPage');
    
    let currentPage = 1;
    let rowsPerPageValue = parseInt(rowsPerPage.value);
    
    function filterAndSort() {
        const searchTerm = searchInput.value.toLowerCase();
        const categoryValue = categoryFilter.value.toLowerCase();
        const statusValue = statusFilter.value;
        const sortValue = sortSelect.value;
        
        const rows = Array.from(document.querySelectorAll('.product-row'));
        let visibleRows = rows.filter(row => {
            const name = row.getAttribute('data-name') || '';
            const category = row.getAttribute('data-category') || '';
            const status = row.getAttribute('data-status') || '';
            
            const matchesSearch = name.includes(searchTerm) || category.includes(searchTerm);
            const matchesCategory = !categoryValue || category === categoryValue;
            const matchesStatus = !statusValue || status === statusValue;
            
            return matchesSearch && matchesCategory && matchesStatus;
        });
        
        // Sort
        visibleRows.sort((a, b) => {
            switch(sortValue) {
                case 'name':
                    return a.getAttribute('data-name').localeCompare(b.getAttribute('data-name'));
                case 'stock':
                    return parseInt(b.getAttribute('data-stock')) - parseInt(a.getAttribute('data-stock'));
                case 'expiry':
                    const dateA = a.getAttribute('data-expiry') || '9999-12-31';
                    const dateB = b.getAttribute('data-expiry') || '9999-12-31';
                    return dateA.localeCompare(dateB);
                case 'price':
                    return parseFloat(b.getAttribute('data-price')) - parseFloat(a.getAttribute('data-price'));
                default:
                    return 0;
            }
        });
        
        // Hide all rows
        rows.forEach(row => row.style.display = 'none');
        
        // Show paginated rows
        const start = (currentPage - 1) * rowsPerPageValue;
        const end = start + rowsPerPageValue;
        const paginatedRows = visibleRows.slice(start, end);
        
        paginatedRows.forEach(row => row.style.display = '');
        
        // Update pagination
        updatePagination(visibleRows.length, currentPage, rowsPerPageValue);
    }
    
    function updatePagination(total, page, perPage) {
        const totalPages = Math.ceil(total / perPage);
        const from = total === 0 ? 0 : (page - 1) * perPage + 1;
        const to = Math.min(page * perPage, total);
        
        document.getElementById('showingFrom').textContent = from;
        document.getElementById('showingTo').textContent = to;
        document.getElementById('totalRows').textContent = total;
        
        const paginationButtons = document.getElementById('paginationButtons');
        paginationButtons.innerHTML = '';
        
        for (let i = 1; i <= totalPages; i++) {
            const btn = document.createElement('button');
            btn.className = 'pagination-btn' + (i === page ? ' active' : '');
            btn.textContent = i;
            btn.onclick = () => {
                currentPage = i;
                filterAndSort();
            };
            paginationButtons.appendChild(btn);
        }
    }
    
    searchInput.addEventListener('input', () => {
        currentPage = 1;
        filterAndSort();
    });
    
    categoryFilter.addEventListener('change', () => {
        currentPage = 1;
        filterAndSort();
    });
    
    statusFilter.addEventListener('change', () => {
        currentPage = 1;
        filterAndSort();
    });
    
    sortSelect.addEventListener('change', () => {
        currentPage = 1;
        filterAndSort();
    });
    
    rowsPerPage.addEventListener('change', () => {
        rowsPerPageValue = parseInt(rowsPerPage.value);
        currentPage = 1;
        filterAndSort();
    });
    
    // Initial filter
    filterAndSort();
}

function openModal(action, id = null) {
    const modal = document.getElementById('productModal');
    const form = document.getElementById('productForm');
    const title = document.getElementById('modalTitle');
    
    form.reset();
    
    if (action === 'add') {
        title.textContent = 'Add Medicine';
        document.getElementById('formAction').value = 'add';
        document.getElementById('productId').value = '';
    } else {
        title.textContent = 'Edit Medicine';
        document.getElementById('formAction').value = 'edit';
        document.getElementById('productId').value = id;
        
        // Fetch product data
        fetch(`../../api/get_product.php?id=${id}`)
            .then(r => r.json())
            .then(data => {
                if (data.success && data.product) {
                    document.getElementById('product_name').value = data.product.product_name || '';
                    document.getElementById('category').value = data.product.category || '';
                    document.getElementById('quantity').value = data.product.quantity || 0;
                    document.getElementById('unit_price').value = data.product.unit_price || 0;
                    document.getElementById('expiry_date').value = data.product.expiry_date ? data.product.expiry_date.split(' ')[0] : '';
                    document.getElementById('description').value = data.product.description || '';
                } else {
                    console.error('Product not found');
                    if (window.pharmacyManager) {
                        window.pharmacyManager.showNotification('Product not found', 'error');
                    }
                }
            })
            .catch(err => {
                console.error('Error fetching product:', err);
                if (window.pharmacyManager) {
                    window.pharmacyManager.showNotification('Error loading product data', 'error');
                }
            });
    }
    
    modal.style.display = 'flex';
}

function closeModal() {
    document.getElementById('productModal').style.display = 'none';
}

function deleteProduct(id, name) {
    if (!confirm(`Are you sure you want to delete "${name}"? This action cannot be undone.`)) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'delete');
    formData.append('id', id);
    
    fetch('products.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.text())
    .then(html => {
        if (window.pharmacyManager) {
            window.pharmacyManager.showNotification('Medicine deleted successfully!', 'success');
        }
        // Reload the tab content
        if (window.pharmacyManager) {
            window.pharmacyManager.loadTabContent('inventory');
        } else {
            location.reload();
        }
    })
    .catch(err => {
        if (window.pharmacyManager) {
            window.pharmacyManager.showNotification('Error deleting medicine: ' + err.message, 'error');
        } else {
            alert('Error: ' + err.message);
        }
    });
}

// Handle form submission
document.getElementById('productForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    
    fetch('products.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.text())
    .then(html => {
        closeModal();
        if (window.pharmacyManager) {
            window.pharmacyManager.showNotification('Medicine saved successfully!', 'success');
            window.pharmacyManager.loadTabContent('inventory');
        } else {
            location.reload();
        }
    })
    .catch(err => {
        if (window.pharmacyManager) {
            window.pharmacyManager.showNotification('Error saving medicine: ' + err.message, 'error');
        } else {
            alert('Error: ' + err.message);
        }
    });
});

// Close modal on outside click
document.getElementById('productModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeModal();
    }
});
</script>
