<?php
require 'includes/config.php';
redirectIfNotLoggedIn();

// Lấy role của người dùng từ session
$account_id = $_SESSION['account_id'];

// Lấy role từ bảng Account
$stmt = $conn->prepare("SELECT role FROM Account WHERE account_id = ?");
$stmt->bind_param("i", $account_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();
$user_role = $user['role'] ?? 'staff';

// Initialize notification message and type
$notification_message = '';
$notification_type = ''; // 'success' or 'error'

/**
 * Validates product input data
 * @param array $data POST data
 * @param bool $is_edit Whether this is an edit operation
 * @return array Array of error messages
 */
function validateProductInput($data, $is_edit = false) {
    $errors = [];
    
    // Required fields
    $required_fields = ['product_code', 'name', 'type', 'unit', 'price_per_unit', 'stock_quantity'];
    foreach ($required_fields as $field) {
        if (empty($data[$field])) {
            $errors[] = "Trường " . str_replace('_', ' ', $field) . " là bắt buộc.";
        }
    }
    
    // Validate product code format (SP followed by numbers)
    if (!empty($data['product_code'])) {
        if (!preg_match('/^SP[0-9]+$/', $data['product_code'])) {
            $errors[] = "Mã sản phẩm phải bắt đầu bằng 'SP' và theo sau là các chữ số (ví dụ: SP123).";
        }
        if (strlen($data['product_code']) > 20) {
            $errors[] = "Mã sản phẩm không được vượt quá 20 ký tự.";
        }
    }
    
    // Validate name length
    if (!empty($data['name']) && strlen($data['name']) > 100) {
        $errors[] = "Tên sản phẩm không được vượt quá 100 ký tự.";
    }
    
    // Validate type length
    if (!empty($data['type']) && strlen($data['type']) > 50) {
        $errors[] = "Loại sản phẩm không được vượt quá 50 ký tự.";
    }
    
    // Validate size length
    if (!empty($data['size']) && strlen($data['size']) > 50) {
        $errors[] = "Kích thước không được vượt quá 50 ký tự.";
    }
    
    // Validate unit length
    if (!empty($data['unit']) && strlen($data['unit']) > 20) {
        $errors[] = "Đơn vị không được vượt quá 20 ký tự.";
    }
    
    // Validate numeric fields
    if (!empty($data['price_per_unit']) && (!is_numeric($data['price_per_unit']) || $data['price_per_unit'] < 0)) {
        $errors[] = "Giá trên đơn vị phải là số không âm.";
    }
    
    if (!empty($data['stock_quantity']) && (!is_numeric($data['stock_quantity']) || $data['stock_quantity'] < 0)) {
        $errors[] = "Số lượng tồn phải là số không âm.";
    }
    
    return $errors;
}

/**
 * Checks if product code already exists
 * @param mysqli $conn Database connection
 * @param string $product_code Product code to check
 * @param int|null $exclude_id Product ID to exclude (for edit operations)
 * @return bool True if duplicate exists, false otherwise
 */
function isDuplicateProductCode($conn, $product_code, $exclude_id = null) {
    $sql = "SELECT COUNT(*) as count FROM Product WHERE product_code = ?";
    if ($exclude_id !== null) {
        $sql .= " AND product_id != ?";
    }
    $stmt = $conn->prepare($sql);
    if ($exclude_id !== null) {
        $stmt->bind_param("si", $product_code, $exclude_id);
    } else {
        $stmt->bind_param("s", $product_code);
    }
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $result['count'] > 0;
}

/**
 * Checks if product name already exists
 * @param mysqli $conn Database connection
 * @param string $name Product name to check
 * @param int|null $exclude_id Product ID to exclude (for edit operations)
 * @return bool True if duplicate exists, false otherwise
 */
function isDuplicateProductName($conn, $name, $exclude_id = null) {
    $sql = "SELECT COUNT(*) as count FROM Product WHERE name = ?";
    if ($exclude_id !== null) {
        $sql .= " AND product_id != ?";
    }
    $stmt = $conn->prepare($sql);
    if ($exclude_id !== null) {
        $stmt->bind_param("si", $name, $exclude_id);
    } else {
        $stmt->bind_param("s", $name);
    }
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $result['count'] > 0;
}

// Thêm sản phẩm
if (isset($_POST['add_product'])) {
    $errors = validateProductInput($_POST);
    
    if (empty($errors)) {
        $product_code = $_POST['product_code'];
        $name = $_POST['name'];
        
        // Check for duplicate product code and name
        if (isDuplicateProductCode($conn, $product_code)) {
            $errors[] = "Mã sản phẩm '$product_code' đã tồn tại.";
        }
        if (isDuplicateProductName($conn, $name)) {
            $errors[] = "Tên sản phẩm '$name' đã tồn tại.";
        }
        
        if (empty($errors)) {
            $type = $_POST['type'];
            $size = $_POST['size'] ?? '';
            $unit = $_POST['unit'];
            $price_per_unit = (float)$_POST['price_per_unit'];
            $stock_quantity = (int)$_POST['stock_quantity'];
            
            $sql = "INSERT INTO Product (product_code, name, type, size, unit, price_per_unit, stock_quantity, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssssdi", $product_code, $name, $type, $size, $unit, $price_per_unit, $stock_quantity);
            
            try {
                if ($stmt->execute()) {
                    // Ghi log
                    $action_type = 'create';
                    $description = "Thêm sản phẩm: $name (Mã: $product_code)";
                    $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description, action_time) VALUES (?, ?, ?, NOW())");
                    $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                    $log_stmt->execute();
                    $log_stmt->close();
                    
                    $notification_message = "Sản phẩm đã được thêm thành công.";
                    $notification_type = "success";
                }
            } catch (mysqli_sql_exception $e) {
                if ($e->getCode() == 1062) {
                    $errors[] = "Mã sản phẩm '$product_code' hoặc tên '$name' đã tồn tại trong cơ sở dữ liệu.";
                } else {
                    $errors[] = "Lỗi khi thêm sản phẩm: " . $e->getMessage();
                }
            }
            $stmt->close();
        }
    }
    
    if (!empty($errors)) {
        $notification_message = implode("<br>", $errors);
        $notification_type = "error";
    }
}

// Sửa sản phẩm
if (isset($_POST['edit_product'])) {
    $errors = validateProductInput($_POST, true);
    
    if (empty($errors)) {
        $product_id = (int)$_POST['product_id'];
        $product_code = $_POST['product_code'];
        $name = $_POST['name'];
        
        // Check for duplicate product code and name
        if (isDuplicateProductCode($conn, $product_code, $product_id)) {
            $errors[] = "Mã sản phẩm '$product_code' đã tồn tại.";
        }
        if (isDuplicateProductName($conn, $name, $product_id)) {
            $errors[] = "Tên sản phẩm '$name' đã tồn tại.";
        }
        
        if (empty($errors)) {
            $type = $_POST['type'];
            $size = $_POST['size'] ?? '';
            $unit = $_POST['unit'];
            $price_per_unit = (float)$_POST['price_per_unit'];
            $stock_quantity = (int)$_POST['stock_quantity'];
            
            $sql = "UPDATE Product SET product_code=?, name=?, type=?, size=?, unit=?, price_per_unit=?, stock_quantity=?, updated_at=NOW() 
                    WHERE product_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssssdii", $product_code, $name, $type, $size, $unit, $price_per_unit, $stock_quantity, $product_id);
            
            try {
                if ($stmt->execute()) {
                    // Ghi log
                    $action_type = 'update';
                    $description = "Sửa sản phẩm: $name (Mã: $product_code)";
                    $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description, action_time) VALUES (?, ?, ?, NOW())");
                    $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                    $log_stmt->execute();
                    $log_stmt->close();
                    
                    $notification_message = "Sản phẩm đã được cập nhật thành công.";
                    $notification_type = "success";
                }
            } catch (mysqli_sql_exception $e) {
                if ($e->getCode() == 1062) {
                    $errors[] = "Mã sản phẩm '$product_code' hoặc tên '$name' đã tồn tại trong cơ sở dữ liệu.";
                } else {
                    $errors[] = "Lỗi khi sửa sản phẩm: " . $e->getMessage();
                }
            }
            $stmt->close();
        }
    }
    
    if (!empty($errors)) {
        $notification_message = implode("<br>", $errors);
        $notification_type = "error";
    }
}

// Xóa sản phẩm (chỉ admin)
if (isset($_GET['delete']) && $user_role === 'admin') {
    $product_id = (int)$_GET['delete'];
    
    // Lấy thông tin sản phẩm trước khi xóa để ghi log
    $stmt = $conn->prepare("SELECT product_code, name FROM Product WHERE product_id = ?");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($product) {
        $product_name = $product['name'];
        $product_code = $product['product_code'];
        
        // Check if product is referenced
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM ExportOrderDetail WHERE product_id = ?");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $export_count = $stmt->get_result()->fetch_assoc()['count'];
        $stmt->close();

        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM ImportOrderDetail WHERE product_id = ?");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $import_count = $stmt->get_result()->fetch_assoc()['count'];
        $stmt->close();

        if ($export_count > 0 || $import_count > 0) {
            $notification_message = "Không thể xóa sản phẩm '$product_name' vì đang được tham chiếu trong phiếu xuất hoặc nhập.";
            $notification_type = "error";
        } else {
            // Proceed with deletion
            $stmt = $conn->prepare("DELETE FROM Product WHERE product_id = ?");
            $stmt->bind_param("i", $product_id);
            
            if ($stmt->execute()) {
                // Ghi log
                $action_type = 'delete';
                $description = "Xóa sản phẩm: $product_name (Mã: $product_code)";
                $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description, action_time) VALUES (?, ?, ?, NOW())");
                $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                $log_stmt->execute();
                $log_stmt->close();
                
                $notification_message = "Sản phẩm '$product_name' đã được xóa thành công.";
                $notification_type = "success";
            } else {
                $notification_message = "Lỗi khi xóa sản phẩm: " . $conn->error;
                $notification_type = "error";
            }
            $stmt->close();
        }
    } else {
        $notification_message = "Sản phẩm không tồn tại.";
        $notification_type = "error";
    }
} elseif (isset($_GET['delete']) && $user_role === 'staff') {
    $notification_message = "Bạn không có quyền xóa sản phẩm.";
    $notification_type = "error";
}

// Tìm kiếm sản phẩm
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';

$sql = "SELECT * FROM Product WHERE (name LIKE ? OR product_code LIKE ?)";
$params = ["%$search%", "%$search%"];
$types = "ss";

// Thêm điều kiện lọc theo ngày nếu có
if ($start_date && $end_date) {
    if (strtotime($start_date) > strtotime($end_date)) {
        $notification_message = "Ngày bắt đầu không được lớn hơn ngày kết thúc.";
        $notification_type = "error";
    } else {
        $sql .= " AND created_at BETWEEN ? AND ?";
        $params[] = $start_date . " 00:00:00";
        $params[] = $end_date . " 23:59:59";
        $types .= "ss";
    }
} elseif ($start_date) {
    $sql .= " AND created_at >= ?";
    $params[] = $start_date . " 00:00:00";
    $types .= "s";
} elseif ($end_date) {
    $sql .= " AND created_at <= ?";
    $params[] = $end_date . " 23:59:59";
    $types .= "s";
}

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$products = $stmt->get_result();
$stmt->close();

// Xử lý sửa sản phẩm
$edit_product = null;
if (isset($_GET['edit'])) {
    $product_id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM Product WHERE product_id = ?");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $edit_product = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$edit_product) {
        $notification_message = "Sản phẩm không tồn tại.";
        $notification_type = "error";
    }
}
?>

<?php include 'includes/header.php'; ?>
<div class="container">
    <h3>Quản lý hàng hóa</h3>

    <!-- Form thêm/sửa sản phẩm -->
    <form method="POST" class="product-form">
        <input type="hidden" name="product_id" value="<?php echo $edit_product ? $edit_product['product_id'] : ''; ?>">
        <div class="form-group">
            <label for="product_code">Mã sản phẩm:</label>
            <input type="text" id="product_code" name="product_code" value="<?php echo $edit_product ? htmlspecialchars($edit_product['product_code']) : ''; ?>" required>
        </div>
        <div class="form-group">
            <label for="name">Tên sản phẩm:</label>
            <input type="text" id="name" name="name" value="<?php echo $edit_product ? htmlspecialchars($edit_product['name']) : ''; ?>" required>
        </div>
        <div class="form-group">
            <label for="type">Loại:</label>
            <input type="text" id="type" name="type" value="<?php echo $edit_product ? htmlspecialchars($edit_product['type']) : ''; ?>" required>
        </div>
        <div class="form-group">
            <label for="size">Kích thước:</label>
            <input type="text" id="size" name="size" value="<?php echo $edit_product ? htmlspecialchars($edit_product['size']) : ''; ?>">
        </div>
        <div class="form-group">
            <label for="unit">Đơn vị:</label>
            <input type="text" id="unit" name="unit" value="<?php echo $edit_product ? htmlspecialchars($edit_product['unit']) : ''; ?>" required>
        </div>
        <div class="form-group">
            <label for="price_per_unit">Giá trên đơn vị:</label>
            <input type="number" step="0.01" id="price_per_unit" name="price_per_unit" value="<?php echo $edit_product ? $edit_product['price_per_unit'] : ''; ?>" required>
        </div>
        <div class="form-group">
            <label for="stock_quantity">Số lượng tồn:</label>
            <input type="number" id="stock_quantity" name="stock_quantity" value="<?php echo $edit_product ? $edit_product['stock_quantity'] : ''; ?>" required>
        </div>
        <button type="submit" name="<?php echo $edit_product ? 'edit_product' : 'add_product'; ?>">
            <?php echo $edit_product ? 'Sửa' : 'Thêm'; ?>
        </button>
    </form>

    <!-- Form tìm kiếm -->
    <form class="search-form" method="GET">
        <div class="form-group">
            <label for="search">Tìm kiếm:</label>
            <input type="text" id="search" name="search" placeholder="Tìm theo mã hoặc tên sản phẩm..." value="<?php echo htmlspecialchars($search); ?>">
        </div>
        <div class="form-group">
            <label for="start_date">Từ ngày:</label>
            <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
        </div>
        <div class="form-group">
            <label for="end_date">Đến ngày:</label>
            <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
        </div>
        <button type="submit">Tìm</button>
    </form>

    <!-- Danh sách sản phẩm -->
    <table>
        <tr>
            <th>Mã SP</th>
            <th>Tên SP</th>
            <th>Loại</th>
            <th>Kích thước</th>
            <th>Đơn vị</th>
            <th>Giá trên đơn vị</th>
            <th>Tồn kho</th>
            <th>Hành động</th>
        </tr>
        <?php while ($row = $products->fetch_assoc()): ?>
            <tr>
                <td><?php echo htmlspecialchars($row['product_code']); ?></td>
                <td><?php echo htmlspecialchars($row['name']); ?></td>
                <td><?php echo htmlspecialchars($row['type']); ?></td>
                <td><?php echo htmlspecialchars($row['size']); ?></td>
                <td><?php echo htmlspecialchars($row['unit']); ?></td>
                <td><?php echo number_format($row['price_per_unit'], 2); ?></td>
                <td><?php echo $row['stock_quantity']; ?></td>
                <td>
                    <a href="?edit=<?php echo $row['product_id']; ?>" class="action-btn edit-btn">✎</a>
                    <?php if ($user_role === 'admin'): ?>
                        <a href="javascript:void(0);" onclick="confirmDelete(<?php echo $row['product_id']; ?>)" class="action-btn delete-btn">🗑️</a>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endwhile; ?>
    </table>
</div>

<!-- Modal xác nhận xóa -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <p>Bạn có chắc chắn muốn xóa sản phẩm này? Hành động này không thể hoàn tác.</p>
        <button id="confirmDeleteBtn" class="btn-confirm">Xác nhận</button>
        <button onclick="closeModal('deleteModal')" class="btn-cancel">Hủy</button>
    </div>
</div>

<!-- Notification Modal -->
<div id="notificationModal" class="modal">
    <div class="modal-content">
        <p id="notificationMessage"></p>
        <button onclick="closeModal('notificationModal')" class="btn-cancel">Đóng</button>
    </div>
</div>

<style>
/* Container */
.container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
}

/* Form styles */
.product-form, .search-form {
    background: #f9f9f9;
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 20px;
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
}

.form-group {
    flex: 1 1 300px;
    display: flex;
    flex-direction: column;
}

.form-group label {
    margin-bottom: 5px;
    font-weight: bold;
}

.form-group input {
    padding: 8px;
    border: 1px solid #ccc;
    border-radius: 4px;
    font-size: 14px;
}

.product-form button, .search-form button {
    padding: 10px 20px;
    background-color: #5bc0de;
    color: white;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    align-self: flex-end;
}

.product-form button:hover, .search-form button:hover {
    background-color: #31b0d5;
}

/* Table styles */
table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
}

th, td {
    padding: 10px;
    text-align: left;
    border: 1px solid var(--border-color);
}

th {
    background-color: var(--primary-color);
    color: var(--white);
    font-weight: bold;
}

tr:nth-child(even) {
    background-color: var(--background-color);
}

tr:hover {
    background-color: rgba(0, 196, 180, 0.1);
}

/* Action Buttons */
.action-btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    width: 30px;
    height: 30px;
    border-radius: 50%;
    text-decoration: none;
    font-size: 16px;
    margin-right: 5px;
}

.edit-btn {
    background-color: #5bc0de;
    color: #fff;
}

.edit-btn:hover {
    background-color: #31b0d5;
}

.delete-btn {
    background-color: #d9534f;
    color: #fff;
}

.delete-btn:hover {
    background-color: #c9302c;
}

/* Modal */
.modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.5);
    justify-content: center;
    align-items: center;
}

.modal-content {
    background: #fff;
    padding: 20px;
    border-radius: 10px;
    text-align: center;
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
    width: 400px;
}

.modal-content p {
    font-size: 16px;
    margin-bottom: 20px;
}

.modal-content .btn-confirm {
    background-color: #d9534f;
    color: #fff;
    border: none;
    padding: 10px 20px;
    border-radius: 5px;
    cursor: pointer;
    margin-right: 10px;
}

.modal-content .btn-confirm:hover {
    background-color: #c9302c;
}

.modal-content .btn-cancel {
    background-color: #5bc0de;
    color: #fff;
    border: none;
    padding: 10px 20px;
    border-radius: 5px;
    cursor: pointer;
}

.notification-success p {
    color: #3c763d;
}

.notification-error p {
    color: #a94442;
}
</style>

<script>
let deleteProductId = null;

function confirmDelete(productId) {
    deleteProductId = productId;
    document.getElementById('deleteModal').style.display = 'flex';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

document.getElementById('confirmDeleteBtn').addEventListener('click', function () {
    if (deleteProductId) {
        window.location.href = "?delete=" + deleteProductId;
    }
});

// Display notification if message exists
<?php if ($notification_message): ?>
    document.getElementById('notificationMessage').innerHTML = <?php echo json_encode($notification_message); ?>;
    document.getElementById('notificationModal').style.display = 'flex';
    document.getElementById('notificationMessage').className = 'notification-<?php echo $notification_type; ?>';
    
    // Auto-redirect on success
    <?php if ($notification_type === 'success'): ?>
        setTimeout(function() {
            window.location.href = 'products.php';
        }, 2000);
    <?php endif; ?>
<?php endif; ?>
</script>