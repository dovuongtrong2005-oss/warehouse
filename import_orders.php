<?php
require 'includes/config.php';
redirectIfNotLoggedIn();

// Lấy role của người dùng từ session
$account_id = $_SESSION['account_id'];
$stmt = $conn->prepare("SELECT role FROM Account WHERE account_id = ?");
$stmt->bind_param("i", $account_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// Kiểm tra nếu account_id không tồn tại trong bảng Account
if (!$user) {
    session_destroy();
    echo "<script>window.location.href='login.php';</script>";
    exit;
}

$user_role = $user['role'] ?? 'staff';

// Initialize notification message and type
$notification_message = '';
$notification_type = ''; // 'success' or 'error'

// Xử lý yêu cầu lấy chi tiết phiếu nhập (AJAX)
if (isset($_POST['get_details'])) {
    header('Content-Type: application/json; charset=utf-8');
    $import_order_id = intval($_POST['get_details']);
    if ($import_order_id <= 0) {
        echo json_encode(['error' => 'ID phiếu nhập không hợp lệ'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Lấy thông tin phiếu nhập
    $stmt = $conn->prepare("SELECT io.order_code, io.import_date, a.name AS agent_name, io.total_amount, io.status
                            FROM ImportOrder io
                            JOIN Agent a ON io.agent_id = a.agent_id
                            WHERE io.import_order_id = ?");
    $stmt->bind_param("i", $import_order_id);
    $stmt->execute();
    $import_order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$import_order) {
        echo json_encode(['error' => 'Không tìm thấy phiếu nhập với ID: ' . $import_order_id], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Lấy danh sách sản phẩm
    $stmt = $conn->prepare("SELECT p.name, d.quantity, d.unit_price 
                            FROM ImportOrderDetail d 
                            JOIN Product p ON d.product_id = p.product_id 
                            WHERE d.import_order_id = ?");
    $stmt->bind_param("i", $import_order_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $products = [];
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
    $stmt->close();

    // Trả về dữ liệu JSON
    $response = [
        'order_code' => $import_order['order_code'],
        'import_date' => $import_order['import_date'],
        'agent_name' => $import_order['agent_name'],
        'total_amount' => $import_order['total_amount'],
        'status' => $import_order['status'],
        'products' => $products
    ];

    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Validates import order input data
 * @param array $data POST data
 * @param bool $is_edit Whether this is an edit operation
 * @return array Array of error messages
 */
function validateImportInput($data, $is_edit = false) {
    $errors = [];
    $required_fields = ['order_code', 'import_date', 'agent_id', 'total_amount'];
    foreach ($required_fields as $field) {
        if (empty($data[$field])) {
            $errors[] = "Trường " . str_replace('_', ' ', $field) . " là bắt buộc.";
        }
    }

    // Validate order code format (NH followed by numbers)
    if (!empty($data['order_code'])) {
        if (!preg_match('/^NH[0-9]+$/', $data['order_code'])) {
            $errors[] = "Mã phiếu nhập phải bắt đầu bằng 'NH' và theo sau là các chữ số (ví dụ: NH123).";
        }
        if (strlen($data['order_code']) > 20) {
            $errors[] = "Mã phiếu nhập không được vượt quá 20 ký tự.";
        }
    }

    // Validate total amount
    if (!empty($data['total_amount']) && (!is_numeric($data['total_amount']) || $data['total_amount'] < 0)) {
        $errors[] = "Tổng giá tiền phải là số không âm.";
    }

    // Validate products
    if (!isset($data['products']) || !is_array($data['products']) || empty($data['products'])) {
        $errors[] = "Phải có ít nhất một sản phẩm.";
    } else {
        foreach ($data['products'] as $index => $product) {
            if (empty($product['product_id'])) {
                $errors[] = "Sản phẩm thứ " . ($index + 1) . ": Chưa chọn sản phẩm.";
            }
            if (empty($product['quantity']) || !is_numeric($product['quantity']) || $product['quantity'] <= 0) {
                $errors[] = "Sản phẩm thứ " . ($index + 1) . ": Số lượng phải là số dương.";
            }
            if (empty($product['unit_price']) || !is_numeric($product['unit_price']) || $product['unit_price'] < 0) {
                $errors[] = "Sản phẩm thứ " . ($index + 1) . ": Đơn giá phải là số không âm.";
            }
        }
    }

    return $errors;
}

/**
 * Checks if order code already exists
 * @param mysqli $conn Database connection
 * @param string $order_code Order code to check
 * @param int|null $exclude_id Order ID to exclude (for edit operations)
 * @return bool True if duplicate exists, false otherwise
 */
function isDuplicateOrderCode($conn, $order_code, $exclude_id = null) {
    $sql = "SELECT COUNT(*) as count FROM ImportOrder WHERE order_code = ?";
    if ($exclude_id !== null) {
        $sql .= " AND import_order_id != ?";
    }
    $stmt = $conn->prepare($sql);
    if ($exclude_id !== null) {
        $stmt->bind_param("si", $order_code, $exclude_id);
    } else {
        $stmt->bind_param("s", $order_code);
    }
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $result['count'] > 0;
}

// Thêm phiếu nhập
if (isset($_POST['add_import'])) {
    $errors = validateImportInput($_POST);
    if (empty($errors)) {
        $order_code = $_POST['order_code'];
        if (isDuplicateOrderCode($conn, $order_code)) {
            $errors[] = "Mã phiếu nhập '$order_code' đã tồn tại.";
        }
        if (empty($errors)) {
            $import_date = $_POST['import_date'];
            $agent_id = (int)$_POST['agent_id'];
            $total_amount = (float)$_POST['total_amount'];
            $status = 'pending';
            $products = $_POST['products'];

            $stmt = $conn->prepare("INSERT INTO ImportOrder (order_code, import_date, agent_id, total_amount, status, created_at) 
                                    VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->bind_param("ssids", $order_code, $import_date, $agent_id, $total_amount, $status);
            try {
                if ($stmt->execute()) {
                    $import_order_id = $stmt->insert_id;

                    foreach ($products as $product) {
                        $product_id = (int)$product['product_id'];
                        $quantity = (int)$product['quantity'];
                        $unit_price = (float)$product['unit_price'];
                        $detail_stmt = $conn->prepare("INSERT INTO ImportOrderDetail (import_order_id, product_id, quantity, unit_price) 
                                                      VALUES (?, ?, ?, ?)");
                        $detail_stmt->bind_param("iiid", $import_order_id, $product_id, $quantity, $unit_price);
                        $detail_stmt->execute();
                        $detail_stmt->close();
                    }

                    // Ghi log
                    $action_type = 'create';
                    $description = "Thêm phiếu nhập: $order_code";
                    $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description, action_time) VALUES (?, ?, ?, NOW())");
                    $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                    $log_stmt->execute();
                    $log_stmt->close();

                    $notification_message = "Phiếu nhập đã được thêm thành công.";
                    $notification_type = "success";
                }
            } catch (mysqli_sql_exception $e) {
                if ($e->getCode() == 1062) {
                    $errors[] = "Mã phiếu nhập '$order_code' đã tồn tại trong cơ sở dữ liệu.";
                } else {
                    $errors[] = "Lỗi khi thêm phiếu nhập: " . $e->getMessage();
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

// Sửa phiếu nhập
if (isset($_POST['edit_import'])) {
    $errors = validateImportInput($_POST, true);
    if (empty($errors)) {
        $import_order_id = (int)$_POST['import_order_id'];
        $order_code = $_POST['order_code'];
        if (isDuplicateOrderCode($conn, $order_code, $import_order_id)) {
            $errors[] = "Mã phiếu nhập '$order_code' đã tồn tại.";
        }
        if (empty($errors)) {
            $import_date = $_POST['import_date'];
            $agent_id = (int)$_POST['agent_id'];
            $total_amount = (float)$_POST['total_amount'];
            $products = $_POST['products'];

            $stmt = $conn->prepare("UPDATE ImportOrder SET order_code=?, import_date=?, agent_id=?, total_amount=?, updated_at=NOW() 
                                    WHERE import_order_id=?");
            $stmt->bind_param("ssidi", $order_code, $import_date, $agent_id, $total_amount, $import_order_id);
            try {
                if ($stmt->execute()) {
                    // Xóa chi tiết cũ
                    $conn->query("DELETE FROM ImportOrderDetail WHERE import_order_id=$import_order_id");

                    // Thêm chi tiết mới
                    foreach ($products as $product) {
                        $product_id = (int)$product['product_id'];
                        $quantity = (int)$product['quantity'];
                        $unit_price = (float)$product['unit_price'];
                        $detail_stmt = $conn->prepare("INSERT INTO ImportOrderDetail (import_order_id, product_id, quantity, unit_price) 
                                                      VALUES (?, ?, ?, ?)");
                        $detail_stmt->bind_param("iiid", $import_order_id, $product_id, $quantity, $unit_price);
                        $detail_stmt->execute();
                        $detail_stmt->close();
                    }

                    // Ghi log
                    $action_type = 'update';
                    $description = "Sửa phiếu nhập: $order_code";
                    $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description, action_time) VALUES (?, ?, ?, NOW())");
                    $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                    $log_stmt->execute();
                    $log_stmt->close();

                    $notification_message = "Phiếu nhập đã được cập nhật thành công.";
                    $notification_type = "success";
                }
            } catch (mysqli_sql_exception $e) {
                if ($e->getCode() == 1062) {
                    $errors[] = "Mã phiếu nhập '$order_code' đã tồn tại trong cơ sở dữ liệu.";
                } else {
                    $errors[] = "Lỗi khi sửa phiếu nhập: " . $e->getMessage();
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

// Xóa phiếu nhập (chỉ admin)
if (isset($_GET['delete']) && $user_role === 'admin') {
    $import_order_id = (int)$_GET['delete'];
    $stmt = $conn->prepare("SELECT order_code, status FROM ImportOrder WHERE import_order_id = ?");
    $stmt->bind_param("i", $import_order_id);
    $stmt->execute();
    $import_order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($import_order) {
        $order_code = $import_order['order_code'];
        $status = $import_order['status'];

        // If the order is completed, reverse the stock quantities
        if ($status === 'completed') {
            $details_stmt = $conn->prepare("SELECT product_id, quantity FROM ImportOrderDetail WHERE import_order_id = ?");
            $details_stmt->bind_param("i", $import_order_id);
            $details_stmt->execute();
            $details_result = $details_stmt->get_result();
            while ($detail = $details_result->fetch_assoc()) {
                $product_id = $detail['product_id'];
                $quantity = $detail['quantity'];
                $update_stmt = $conn->prepare("UPDATE Product SET stock_quantity = stock_quantity - ? WHERE product_id = ?");
                $update_stmt->bind_param("ii", $quantity, $product_id);
                $update_stmt->execute();
                $update_stmt->close();
            }
            $details_stmt->close();
        }

        // Delete the order and its details
        $stmt = $conn->prepare("DELETE FROM ImportOrder WHERE import_order_id = ?");
        $stmt->bind_param("i", $import_order_id);
        if ($stmt->execute()) {
            $action_type = 'delete';
            $description = "Xóa phiếu nhập: $order_code";
            $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description, action_time) VALUES (?, ?, ?, NOW())");
            $log_stmt->bind_param("iss", $account_id, $action_type, $description);
            $log_stmt->execute();
            $log_stmt->close();

            $notification_message = "Phiếu nhập '$order_code' đã được xóa thành công.";
            $notification_type = "success";
        } else {
            $notification_message = "Lỗi khi xóa phiếu nhập: " . $conn->error;
            $notification_type = "error";
        }
        $stmt->close();
    } else {
        $notification_message = "Phiếu nhập không tồn tại.";
        $notification_type = "error";
    }
} elseif (isset($_GET['delete']) && $user_role === 'staff') {
    $notification_message = "Bạn không có quyền xóa phiếu nhập.";
    $notification_type = "error";
}

// Đổi trạng thái (chỉ admin)
if (isset($_GET['change_status']) && $user_role === 'admin') {
    $import_order_id = (int)$_GET['change_status'];
    $stmt = $conn->prepare("SELECT order_code FROM ImportOrder WHERE import_order_id = ? AND status = 'pending'");
    $stmt->bind_param("i", $import_order_id);
    $stmt->execute();
    $import_order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($import_order) {
        $order_code = $import_order['order_code'];
        $stmt = $conn->prepare("UPDATE ImportOrder SET status = 'completed', updated_at = NOW() WHERE import_order_id = ?");
        $stmt->bind_param("i", $import_order_id);
        if ($stmt->execute()) {
            // Update stock quantities for products in the order
            $details_stmt = $conn->prepare("SELECT product_id, quantity FROM ImportOrderDetail WHERE import_order_id = ?");
            $details_stmt->bind_param("i", $import_order_id);
            $details_stmt->execute();
            $details_result = $details_stmt->get_result();
            while ($detail = $details_result->fetch_assoc()) {
                $product_id = $detail['product_id'];
                $quantity = $detail['quantity'];
                $update_stmt = $conn->prepare("UPDATE Product SET stock_quantity = stock_quantity + ? WHERE product_id = ?");
                $update_stmt->bind_param("ii", $quantity, $product_id);
                $update_stmt->execute();
                $update_stmt->close();
            }
            $details_stmt->close();

            // Ghi log
            $action_type = 'update';
            $description = "Cập nhật trạng thái phiếu nhập $order_code thành hoàn thành";
            $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description, action_time) VALUES (?, ?, ?, NOW())");
            $log_stmt->bind_param("iss", $account_id, $action_type, $description);
            $log_stmt->execute();
            $log_stmt->close();

            $notification_message = "Trạng thái phiếu nhập '$order_code' đã được cập nhật thành hoàn thành.";
            $notification_type = "success";
        } else {
            $notification_message = "Lỗi khi cập nhật trạng thái: " . $conn->error;
            $notification_type = "error";
        }
        $stmt->close();
    } else {
        $notification_message = "Không thể cập nhật trạng thái: Phiếu nhập không tồn tại hoặc không ở trạng thái chờ.";
        $notification_type = "error";
    }
} elseif (isset($_GET['change_status']) && $user_role === 'staff') {
    $notification_message = "Bạn không có quyền thay đổi trạng thái phiếu nhập.";
    $notification_type = "error";
}

// Tìm kiếm phiếu nhập
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';
$status_filter = isset($_GET['status_filter']) ? $conn->real_escape_string($_GET['status_filter']) : '';

$sql = "SELECT io.*, a.name AS agent_name 
        FROM ImportOrder io 
        JOIN Agent a ON io.agent_id = a.agent_id 
        WHERE (io.order_code LIKE ? OR a.name LIKE ?)";
$params = ["%$search%", "%$search%"];
$types = "ss";

if ($start_date && $end_date) {
    if (strtotime($start_date) > strtotime($end_date)) {
        $notification_message = "Ngày bắt đầu không được lớn hơn ngày kết thúc.";
        $notification_type = "error";
    } else {
        $sql .= " AND io.import_date BETWEEN ? AND ?";
        $params[] = $start_date;
        $params[] = $end_date;
        $types .= "ss";
    }
} elseif ($start_date) {
    $sql .= " AND io.import_date >= ?";
    $params[] = $start_date;
    $types .= "s";
} elseif ($end_date) {
    $sql .= " AND io.import_date <= ?";
    $params[] = $end_date;
    $types .= "s";
}

if ($status_filter && $status_filter !== 'all') {
    $sql .= " AND io.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$imports = $stmt->get_result();
$stmt->close();

// Lấy danh sách sản phẩm và giá trên đơn vị
$stmt = $conn->prepare("SELECT product_id, name, price_per_unit FROM Product");
$stmt->execute();
$products_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Lấy danh sách đại lý
$stmt = $conn->prepare("SELECT agent_id, name FROM Agent");
$stmt->execute();
$agents_list = $stmt->get_result();
$stmt->close();

// Xử lý sửa phiếu nhập
$edit_import = null;
$edit_products = [];
if (isset($_GET['edit'])) {
    $import_order_id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT io.*, a.name AS agent_name 
                            FROM ImportOrder io 
                            JOIN Agent a ON io.agent_id = a.agent_id 
                            WHERE io.import_order_id = ?");
    $stmt->bind_param("i", $import_order_id);
    $stmt->execute();
    $edit_import = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($edit_import) {
        $stmt = $conn->prepare("SELECT product_id, quantity, unit_price 
                                FROM ImportOrderDetail 
                                WHERE import_order_id = ?");
        $stmt->bind_param("i", $import_order_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $edit_products[] = $row;
        }
        $stmt->close();
    } else {
        $notification_message = "Phiếu nhập không tồn tại.";
        $notification_type = "error";
    }
}
?>

<?php include 'includes/header.php'; ?>
<div class="container">
    <h3>Quản lý phiếu nhập</h3>

    <!-- Form thêm/sửa phiếu nhập -->
    <form method="POST" id="importForm" class="import-form">
        <input type="hidden" name="import_order_id" value="<?php echo $edit_import ? $edit_import['import_order_id'] : ''; ?>">
        <div class="form-group">
            <label for="order_code">Mã phiếu:</label>
            <input type="text" id="order_code" name="order_code" value="<?php echo $edit_import ? htmlspecialchars($edit_import['order_code']) : ''; ?>" required>
        </div>
        <div class="form-group">
            <label for="import_date">Ngày nhập:</label>
            <input type="date" id="import_date" name="import_date" value="<?php echo $edit_import ? $edit_import['import_date'] : date('Y-m-d'); ?>" required>
        </div>
        <div class="form-group">
            <label for="agent_id">Nhà cung cấp:</label>
            <select id="agent_id" name="agent_id" required>
                <option value="">Chọn nhà cung cấp</option>
                <?php $agents_list->data_seek(0); while ($agent = $agents_list->fetch_assoc()): ?>
                    <option value="<?php echo $agent['agent_id']; ?>" <?php echo $edit_import && $edit_import['agent_id'] == $agent['agent_id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($agent['name']); ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="total_amount">Tổng tiền:</label>
            <input type="number" step="0.01" id="total_amount" name="total_amount" value="<?php echo $edit_import ? $edit_import['total_amount'] : '0.00'; ?>" readonly>
        </div>

        <div class="form-group product-label">
            <label>Sản phẩm:</label>
        </div>
        <div id="product-list">
            <?php if ($edit_import && !empty($edit_products)): ?>
                <?php foreach ($edit_products as $index => $product): ?>
                    <div class="product-item">
                        <div class="product-inputs">
                            <select name="products[<?php echo $index; ?>][product_id]" class="product-select" onchange="updateUnitPrice(this)" required>
                                <option value="">Chọn sản phẩm</option>
                                <?php foreach ($products_list as $p): ?>
                                    <option value="<?php echo $p['product_id']; ?>" data-price="<?php echo $p['price_per_unit']; ?>" 
                                            <?php echo $p['product_id'] == $product['product_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($p['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="number" name="products[<?php echo $index; ?>][quantity]" class="quantity-input" placeholder="Số lượng" 
                                   value="<?php echo $product['quantity']; ?>" oninput="updateTotalAmount()" required>
                            <input type="number" step="0.01" name="products[<?php echo $index; ?>][unit_price]" class="unit-price-input" 
                                   placeholder="Đơn giá" value="<?php echo $product['unit_price']; ?>" readonly>
                        </div>
                        <div class="button-group">
                            <button type="button" class="btn-small btn-remove" onclick="removeProduct(this)">Xóa</button>
                            <button type="button" class="btn-small btn-add" onclick="addProduct()">Thêm</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="product-item">
                    <div class="product-inputs">
                        <select name="products[0][product_id]" class="product-select" onchange="updateUnitPrice(this)" required>
                            <option value="">Chọn sản phẩm</option>
                            <?php foreach ($products_list as $p): ?>
                                <option value="<?php echo $p['product_id']; ?>" data-price="<?php echo $p['price_per_unit']; ?>">
                                    <?php echo htmlspecialchars($p['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" name="products[0][quantity]" class="quantity-input" placeholder="Số lượng" 
                               oninput="updateTotalAmount()" required>
                        <input type="number" step="0.01" name="products[0][unit_price]" class="unit-price-input" 
                               placeholder="Đơn giá" readonly>
                    </div>
                    <div class="button-group">
                        <button type="button" class="btn-small btn-remove" onclick="removeProduct(this)">Xóa</button>
                        <button type="button" class="btn-small btn-add" onclick="addProduct()">Thêm</button>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <button type="submit" name="<?php echo $edit_import ? 'edit_import' : 'add_import'; ?>">
            <?php echo $edit_import ? 'Sửa' : 'Thêm'; ?>
        </button>
    </form>

    <!-- Form tìm kiếm -->
    <form class="search-form" method="GET">
        <div class="form-group">
            <label for="search">Tìm kiếm:</label>
            <input type="text" id="search" name="search" placeholder="Tìm theo mã phiếu hoặc nhà cung cấp..." 
                   value="<?php echo htmlspecialchars($search); ?>">
        </div>
        <div class="form-group">
            <label for="start_date">Từ ngày:</label>
            <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
        </div>
        <div class="form-group">
            <label for="end_date">Đến ngày:</label>
            <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
        </div>
        <div class="form-group">
            <label for="status_filter">Trạng thái:</label>
            <select id="status_filter" name="status_filter">
                <option value="all" <?php echo $status_filter === 'all' || empty($status_filter) ? 'selected' : ''; ?>>Tất cả trạng thái</option>
                <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Chờ xử lý</option>
                <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>Hoàn thành</option>
            </select>
        </div>
        <button type="submit">Tìm</button>
    </form>

    <!-- Danh sách phiếu nhập -->
    <table>
        <thead>
            <tr>
                <th>Mã phiếu</th>
                <th>Ngày nhập</th>
                <th>Nhà cung cấp</th>
                <th>Tổng tiền</th>
                <th>Trạng thái</th>
                <th>Sản phẩm</th>
                <th>Ngày tạo</th>
                <th>Ngày cập nhật</th>
                <th>Hành động</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = $imports->fetch_assoc()): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['order_code']); ?></td>
                    <td><?php echo $row['import_date']; ?></td>
                    <td><?php echo htmlspecialchars($row['agent_name']); ?></td>
                    <td><?php echo number_format($row['total_amount'], 2); ?></td>
                    <td><?php echo $row['status'] === 'pending' ? 'Chờ xử lý' : 'Hoàn thành'; ?></td>
                    <td>
                        <?php
                        $stmt = $conn->prepare("SELECT p.name, d.quantity, d.unit_price 
                                                FROM ImportOrderDetail d 
                                                JOIN Product p ON d.product_id = p.product_id 
                                                WHERE d.import_order_id = ?");
                        $stmt->bind_param("i", $row['import_order_id']);
                        $stmt->execute();
                        $details = $stmt->get_result();
                        while ($detail = $details->fetch_assoc()) {
                            echo htmlspecialchars($detail['name']) . " (" . $detail['quantity'] . " x " . number_format($detail['unit_price'], 2) . ")<br>";
                        }
                        $stmt->close();
                        ?>
                    </td>
                    <td><?php echo $row['created_at']; ?></td>
                    <td><?php echo $row['updated_at'] ?: '-'; ?></td>
                    <td>
                        <a href="?edit=<?php echo $row['import_order_id']; ?>" class="action-btn edit-btn">✎</a>
                        <?php if ($user_role === 'admin'): ?>
                            <a href="javascript:void(0);" onclick="confirmDelete(<?php echo $row['import_order_id']; ?>)" class="action-btn delete-btn">🗑️</a>
                            <?php if ($row['status'] == 'pending'): ?>
                                <a href="?change_status=<?php echo $row['import_order_id']; ?>" class="action-btn confirm-btn">✔</a>
                            <?php endif; ?>
                        <?php endif; ?>
                        <a href="javascript:void(0);" onclick="viewDetails(<?php echo $row['import_order_id']; ?>)" class="action-btn view-btn">👁</a>
                    </td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>

<!-- Modal xác nhận xóa -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <p>Bạn có chắc chắn muốn xóa phiếu nhập này? Hành động này không thể hoàn tác.</p>
        <button id="confirmDeleteBtn" class="btn-confirm">Xác nhận</button>
        <button onclick="closeModal('deleteModal')" class="btn-cancel">Hủy</button>
    </div>
</div>

<!-- Modal xem chi tiết -->
<div id="viewModal" class="modal">
    <div class="modal-content">
        <h3>Chi tiết phiếu nhập</h3>
        <form>
            <div class="form-group">
                <label for="viewOrderCode">Mã phiếu:</label>
                <input type="text" id="viewOrderCode" readonly>
            </div>
            <div class="form-group">
                <label for="viewImportDate">Ngày nhập:</label>
                <input type="text" id="viewImportDate" readonly>
            </div>
            <div class="form-group">
                <label for="viewAgentName">Nhà cung cấp:</label>
                <input type="text" id="viewAgentName" readonly>
            </div>
            <div class="form-group">
                <label for="viewTotalAmount">Tổng tiền:</label>
                <input type="text" id="viewTotalAmount" readonly>
            </div>
            <div class="form-group">
                <label for="viewStatus">Trạng thái:</label>
                <input type="text" id="viewStatus" readonly>
            </div>
            <div class="form-group">
                <label>Sản phẩm:</label>
                <ul id="viewProducts" class="product-list"></ul>
            </div>
        </form>
        <button onclick="closeModal('viewModal')" class="btn-cancel">Đóng</button>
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
.import-form, .search-form {
    background: #f9f9f9;
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.import-form {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
}

.form-group {
    flex: 1 1 300px;
    display: flex;
    flex-direction: column;
}

.product-label {
    flex: 0 0 100%; /* Đảm bảo nhãn "Sản phẩm:" chiếm toàn bộ chiều rộng và xuống dòng */
}

.form-group label {
    margin-bottom: 5px;
    font-weight: bold;
}

.form-group input, .form-group select {
    padding: 8px;
    border: 1px solid #ccc;
    border-radius: 4px;
    font-size: 14px;
}

.import-form button[type="submit"], .search-form button {
    padding: 10px 20px;
    background-color: #5bc0de;
    color: white;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    align-self: flex-end;
}

.import-form button:hover, .search-form button:hover {
    background-color: #31b0d5;
}

/* Product List */
#product-list {
    width: 100%;
    margin-top: 10px; /* Thêm khoảng cách trên để tách biệt với nhãn "Sản phẩm:" */
}

.product-item {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 15px;
    align-items: center;
}

.product-inputs {
    display: flex;
    gap: 15px;
    flex: 1;
    min-width: 0;
}

.product-item select.product-select {
    flex: 2;
    max-width: 500px;
}

.product-item input.quantity-input,
.product-item input.unit-price-input {
    flex: 1;
    max-width: 250px;
}

/* Button Group for Add/Remove Product */
.button-group {
    display: flex;
    gap: 10px;
}

.btn-small {
    padding: 6px 10px;
    border: none;
    border-radius: 5px;
    cursor: pointer;
    font-size: 14px;
}

.btn-remove {
    background-color: #d9534f;
    color: #fff;
}

.btn-remove:hover {
    background-color: #c9302c;
}

.btn-add {
    background-color: #5cb85c;
    color: #fff;
}

.btn-add:hover {
    background-color: #4cae4c;
}

/* Search Form */
.search-form {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.search-form .form-group {
    flex: 1 1 200px;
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

.view-btn {
    background-color: #5cb85c;
    color: #fff;
}

.view-btn:hover {
    background-color: #4cae4c;
}

.confirm-btn {
    background-color: #f0ad4e;
    color: #fff;
}

.confirm-btn:hover {
    background-color: #ec971f;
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
    width: 90%;
    max-width: 600px;
    max-height: 80vh;
    overflow-y: auto;
}

.modal-content h3 {
    margin-top: 0;
}

.modal-content form {
    text-align: left;
}

.modal-content .form-group {
    margin-bottom: 10px;
}

.modal-content .form-group label {
    margin-bottom: 5px;
}

.modal-content .form-group input {
    background: #f9f9f9;
}

.product-list {
    list-style: none;
    padding: 0;
    margin: 0;
    border: 1px solid #ddd;
    border-radius: 5px;
    max-height: 200px;
    overflow-y: auto;
}

.product-list li {
    padding: 10px;
    border-bottom: 1px solid #eee;
    font-size: 14px;
}

.product-list li:last-child {
    border-bottom: none;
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

.modal-content .btn-cancel:hover {
    background-color: #31b0d5;
}

.notification-success p {
    color: #3c763d;
}

.notification-error p {
    color: #a94442;
}
</style>

<script>
let deleteImportId = null;

// Product prices from PHP
const productPrices = <?php
    $prices = [];
    foreach ($products_list as $p) {
        $prices[$p['product_id']] = $p['price_per_unit'];
    }
    echo json_encode($prices);
?>;

// Đảm bảo các modal ẩn khi tải trang
document.addEventListener('DOMContentLoaded', function () {
    const viewModal = document.getElementById('viewModal');
    const deleteModal = document.getElementById('deleteModal');
    const notificationModal = document.getElementById('notificationModal');
    if (viewModal) viewModal.style.display = 'none';
    if (deleteModal) deleteModal.style.display = 'none';
    if (notificationModal) notificationModal.style.display = 'none';
    updateTotalAmount(); // Initialize total amount
});

function confirmDelete(importOrderId) {
    deleteImportId = importOrderId;
    document.getElementById('deleteModal').style.display = 'flex';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

document.getElementById('confirmDeleteBtn').addEventListener('click', function () {
    if (deleteImportId) {
        window.location.href = "?delete=" + deleteImportId;
    }
});

function addProduct() {
    const productList = document.getElementById('product-list');
    const productCount = productList.children.length;
    const productItem = document.createElement('div');
    productItem.className = 'product-item';
    productItem.innerHTML = `
        <div class="product-inputs">
            <select name="products[${productCount}][product_id]" class="product-select" onchange="updateUnitPrice(this)" required>
                <option value="">Chọn sản phẩm</option>
                <?php foreach ($products_list as $p): ?>
                    <option value="<?php echo $p['product_id']; ?>" data-price="<?php echo $p['price_per_unit']; ?>">
                        <?php echo htmlspecialchars($p['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="number" name="products[${productCount}][quantity]" class="quantity-input" placeholder="Số lượng" 
                   oninput="updateTotalAmount()" required>
            <input type="number" step="0.01" name="products[${productCount}][unit_price]" class="unit-price-input" 
                   placeholder="Đơn giá" readonly>
        </div>
        <div class="button-group">
            <button type="button" class="btn-small btn-remove" onclick="removeProduct(this)">Xóa</button>
            <button type="button" class="btn-small btn-add" onclick="addProduct()">Thêm</button>
        </div>
    `;
    productList.appendChild(productItem);
}

function removeProduct(button) {
    const productItem = button.closest('.product-item');
    if (document.querySelectorAll('.product-item').length > 1) {
        productItem.remove();
        updateTotalAmount();
    } else {
        alert('Phải có ít nhất một sản phẩm.');
    }
}

function updateUnitPrice(select) {
    const selectedOption = select.options[select.selectedIndex];
    const unitPriceInput = select.closest('.product-inputs').querySelector('.unit-price-input');
    const price = selectedOption.getAttribute('data-price') || '0';
    unitPriceInput.value = parseFloat(price).toFixed(2);
    updateTotalAmount();
}

function updateTotalAmount() {
    let total = 0;
    const productItems = document.querySelectorAll('.product-item');
    productItems.forEach(item => {
        const quantity = parseFloat(item.querySelector('.quantity-input').value) || 0;
        const unitPrice = parseFloat(item.querySelector('.unit-price-input').value) || 0;
        total += quantity * unitPrice;
    });
    const totalAmountInput = document.getElementById('total_amount');
    totalAmountInput.value = total.toFixed(2);
}

function viewDetails(importOrderId) {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'import_orders.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onreadystatechange = function () {
        if (xhr.readyState === 4 && xhr.status === 200) {
            try {
                const data = JSON.parse(xhr.responseText);
                if (data.error) {
                    alert('Lỗi: ' + data.error);
                    return;
                }
                document.getElementById('viewOrderCode').value = data.order_code || '';
                document.getElementById('viewImportDate').value = data.import_date || '';
                document.getElementById('viewAgentName').value = data.agent_name || '';
                document.getElementById('viewTotalAmount').value = data.total_amount ? parseFloat(data.total_amount).toFixed(2) : '0';
                document.getElementById('viewStatus').value = data.status === 'pending' ? 'Chờ xử lý' : 'Hoàn thành';

                const productsList = document.getElementById('viewProducts');
                productsList.innerHTML = '';
                if (data.products && data.products.length > 0) {
                    data.products.forEach(product => {
                        const li = document.createElement('li');
                        li.textContent = `${product.name} (Số lượng: ${product.quantity}, Đơn giá: ${parseFloat(product.unit_price).toFixed(2)})`;
                        productsList.appendChild(li);
                    });
                } else {
                    const li = document.createElement('li');
                    li.textContent = 'Không có sản phẩm trong phiếu nhập';
                    productsList.appendChild(li);
                }

                document.getElementById('viewModal').style.display = 'flex';
            } catch (e) {
                alert('Lỗi phân tích dữ liệu: ' + e.message);
            }
        }
    };
    xhr.send('get_details=' + encodeURIComponent(importOrderId));
}

// Display notification if message exists
<?php if ($notification_message): ?>
    document.getElementById('notificationMessage').innerHTML = <?php echo json_encode($notification_message); ?>;
    document.getElementById('notificationModal').style.display = 'flex';
    document.getElementById('notificationMessage').className = 'notification-<?php echo $notification_type; ?>';
    
    // Auto-redirect on success
    <?php if ($notification_type === 'success'): ?>
        setTimeout(function() {
            window.location.href = 'import_orders.php';
        }, 2000);
    <?php endif; ?>
<?php endif; ?>
</script>