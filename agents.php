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

/**
 * Validates agent input data
 * @param array $data POST data
 * @param bool $is_edit Whether this is an edit operation
 * @param mysqli $conn Database connection
 * @return array Array of error messages
 */
function validateAgentInput($data, $is_edit = false, $conn) {
    $errors = [];
    $required_fields = ['agent_code', 'name', 'address'];
    foreach ($required_fields as $field) {
        if (empty($data[$field])) {
            $errors[] = "Trường " . str_replace('_', ' ', $field) . " là bắt buộc.";
        }
    }

    // Validate agent code format (DL followed by numbers)
    if (!empty($data['agent_code'])) {
        if (!preg_match('/^DL[0-9]+$/', $data['agent_code'])) {
            $errors[] = "Mã đại lý phải bắt đầu bằng 'DL' và theo sau là các chữ số (ví dụ: DL001).";
        }
        if (strlen($data['agent_code']) > 20) {
            $errors[] = "Mã đại lý không được vượt quá 20 ký tự.";
        }
    }

    // Validate phone
    if (!empty($data['phone']) && !preg_match('/^(?:\+84|0)[0-9]{9,10}$/', $data['phone'])) {
        $errors[] = "Số điện thoại phải bắt đầu bằng +84 hoặc 0, theo sau là 9-10 chữ số.";
    }

    // Validate email
    if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Địa chỉ email không hợp lệ.";
    }

    // Check for duplicates (agent_code, email, phone, address)
    $exclude_id = $is_edit ? (int)($data['agent_id'] ?? 0) : null;
    
    // Agent code
    if (!empty($data['agent_code']) && isDuplicateAgentField($conn, 'agent_code', $data['agent_code'], $exclude_id)) {
        $errors[] = "Mã đại lý '{$data['agent_code']}' đã tồn tại.";
    }
    
    // Email
    if (!empty($data['email']) && isDuplicateAgentField($conn, 'email', $data['email'], $exclude_id)) {
        $errors[] = "Email '{$data['email']}' đã được sử dụng.";
    }
    
    // Phone
    if (!empty($data['phone']) && isDuplicateAgentField($conn, 'phone', $data['phone'], $exclude_id)) {
        $errors[] = "Số điện thoại '{$data['phone']}' đã được sử dụng.";
    }
    
    // Address
    if (!empty($data['address']) && isDuplicateAgentField($conn, 'address', $data['address'], $exclude_id)) {
        $errors[] = "Địa chỉ '{$data['address']}' đã được sử dụng.";
    }

    return $errors;
}

/**
 * Checks if a field value already exists in Agent table
 * @param mysqli $conn Database connection
 * @param string $field Field name to check
 * @param string $value Value to check
 * @param int|null $exclude_id Agent ID to exclude (for edit operations)
 * @return bool True if duplicate exists, false otherwise
 */
function isDuplicateAgentField($conn, $field, $value, $exclude_id = null) {
    $sql = "SELECT COUNT(*) as count FROM Agent WHERE $field = ?";
    if ($exclude_id !== null) {
        $sql .= " AND agent_id != ?";
    }
    $stmt = $conn->prepare($sql);
    if ($exclude_id !== null) {
        $stmt->bind_param("si", $value, $exclude_id);
    } else {
        $stmt->bind_param("s", $value);
    }
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $result['count'] > 0;
}

/**
 * Checks if agent is referenced in ExportOrder or ImportOrder
 * @param mysqli $conn Database connection
 * @param int $agent_id Agent ID to check
 * @return array Counts of references
 */
function checkAgentReferences($conn, $agent_id) {
    $references = ['export' => 0, 'import' => 0];
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM ExportOrder WHERE agent_id = ?");
    $stmt->bind_param("i", $agent_id);
    $stmt->execute();
    $references['export'] = $stmt->get_result()->fetch_assoc()['count'];
    $stmt->close();

    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM ImportOrder WHERE agent_id = ?");
    $stmt->bind_param("i", $agent_id);
    $stmt->execute();
    $references['import'] = $stmt->get_result()->fetch_assoc()['count'];
    $stmt->close();

    return $references;
}

// Thêm đại lý
if (isset($_POST['add_agent'])) {
    $errors = validateAgentInput($_POST, false, $conn);
    if (empty($errors)) {
        $agent_code = $_POST['agent_code'];
        $name = $_POST['name'];
        $address = $_POST['address'];
        $phone = $_POST['phone'] ?? '';
        $email = $_POST['email'] ?? '';

        $stmt = $conn->prepare("INSERT INTO Agent (agent_code, name, address, phone, email, created_at) 
                                VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("sssss", $agent_code, $name, $address, $phone, $email);
        try {
            if ($stmt->execute()) {
                // Ghi log
                $action_type = 'create';
                $description = "Thêm đại lý: $agent_code";
                $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description, action_time) 
                                           VALUES (?, ?, ?, NOW())");
                $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                $log_stmt->execute();
                $log_stmt->close();

                $notification_message = "Đại lý đã được thêm thành công.";
                $notification_type = "success";
            }
        } catch (mysqli_sql_exception $e) {
            $errors[] = "Lỗi khi thêm đại lý: " . $e->getMessage();
        }
        $stmt->close();
    }
    if (!empty($errors)) {
        $notification_message = implode("<br>", $errors);
        $notification_type = "error";
    }
}

// Sửa đại lý
if (isset($_POST['edit_agent'])) {
    $errors = validateAgentInput($_POST, true, $conn);
    if (empty($errors)) {
        $agent_id = (int)$_POST['agent_id'];
        $agent_code = $_POST['agent_code'];
        $name = $_POST['name'];
        $address = $_POST['address'];
        $phone = $_POST['phone'] ?? '';
        $email = $_POST['email'] ?? '';

        $stmt = $conn->prepare("UPDATE Agent SET agent_code=?, name=?, address=?, phone=?, email=?, updated_at=NOW() 
                                WHERE agent_id=?");
        $stmt->bind_param("sssssi", $agent_code, $name, $address, $phone, $email, $agent_id);
        try {
            if ($stmt->execute()) {
                // Ghi log
                $action_type = 'update';
                $description = "Sửa đại lý: $agent_code";
                $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description, action_time) 
                                           VALUES (?, ?, ?, NOW())");
                $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                $log_stmt->execute();
                $log_stmt->close();

                $notification_message = "Đại lý đã được cập nhật thành công.";
                $notification_type = "success";
            }
        } catch (mysqli_sql_exception $e) {
            $errors[] = "Lỗi khi sửa đại lý: " . $e->getMessage();
        }
        $stmt->close();
    }
    if (!empty($errors)) {
        $notification_message = implode("<br>", $errors);
        $notification_type = "error";
    }
}

// Xóa đại lý (chỉ admin)
if (isset($_GET['delete']) && $user_role === 'admin') {
    $agent_id = (int)$_GET['delete'];
    $stmt = $conn->prepare("SELECT agent_code FROM Agent WHERE agent_id = ?");
    $stmt->bind_param("i", $agent_id);
    $stmt->execute();
    $agent = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($agent) {
        $agent_code = $agent['agent_code'];
        $references = checkAgentReferences($conn, $agent_id);

        if ($references['export'] > 0 || $references['import'] > 0) {
            if (isset($_GET['force_delete']) && $_GET['force_delete'] == 1) {
                // Xóa dữ liệu liên quan
                $stmt = $conn->prepare("DELETE FROM ExportOrder WHERE agent_id = ?");
                $stmt->bind_param("i", $agent_id);
                $stmt->execute();
                $stmt->close();

                $stmt = $conn->prepare("DELETE FROM ImportOrder WHERE agent_id = ?");
                $stmt->bind_param("i", $agent_id);
                $stmt->execute();
                $stmt->close();

                // Xóa đại lý
                $stmt = $conn->prepare("DELETE FROM Agent WHERE agent_id = ?");
                $stmt->bind_param("i", $agent_id);
                if ($stmt->execute()) {
                    // Ghi log
                    $action_type = 'delete';
                    $description = "Xóa đại lý: $agent_code và các phiếu liên quan";
                    $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description, action_time) 
                                               VALUES (?, ?, ?, NOW())");
                    $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                    $log_stmt->execute();
                    $log_stmt->close();

                    $notification_message = "Đại lý và dữ liệu liên quan đã được xóa thành công.";
                    $notification_type = "success";
                } else {
                    $notification_message = "Lỗi khi xóa đại lý: " . $conn->error;
                    $notification_type = "error";
                }
                $stmt->close();
            } else {
                $message = "Đại lý này đang được tham chiếu trong ";
                if ($references['export'] > 0) {
                    $message .= $references['export'] . " phiếu xuất";
                }
                if ($references['import'] > 0) {
                    $message .= ($references['export'] > 0 ? " và " : "") . $references['import'] . " phiếu nhập";
                }
                $message .= ". Xóa sẽ xóa cả các phiếu liên quan. Bạn có chắc chắn muốn tiếp tục?";
                $notification_message = $message;
                $notification_type = "warning";
                $show_confirm_delete = true;
            }
        } else {
            // Không có tham chiếu, xóa trực tiếp
            $stmt = $conn->prepare("DELETE FROM Agent WHERE agent_id = ?");
            $stmt->bind_param("i", $agent_id);
            if ($stmt->execute()) {
                // Ghi log
                $action_type = 'delete';
                $description = "Xóa đại lý: $agent_code";
                $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description, action_time) 
                                           VALUES (?, ?, ?, NOW())");
                $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                $log_stmt->execute();
                $log_stmt->close();

                $notification_message = "Đại lý đã được xóa thành công.";
                $notification_type = "success";
            } else {
                $notification_message = "Lỗi khi xóa đại lý: " . $conn->error;
                $notification_type = "error";
            }
            $stmt->close();
        }
    } else {
        $notification_message = "Đại lý không tồn tại.";
        $notification_type = "error";
    }
} elseif (isset($_GET['delete']) && $user_role === 'staff') {
    $notification_message = "Bạn không có quyền xóa đại lý.";
    $notification_type = "error";
}

// Tìm kiếm và lọc đại lý
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';

$sql = "SELECT * FROM Agent WHERE (agent_code LIKE ? OR name LIKE ?)";
$params = ["%$search%", "%$search%"];
$types = "ss";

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
$agents = $stmt->get_result();
$stmt->close();

// Xử lý sửa đại lý
$edit_agent = null;
if (isset($_GET['edit'])) {
    $agent_id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM Agent WHERE agent_id = ?");
    $stmt->bind_param("i", $agent_id);
    $stmt->execute();
    $edit_agent = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$edit_agent) {
        $notification_message = "Đại lý không tồn tại.";
        $notification_type = "error";
    }
}
?>

<?php include 'includes/header.php'; ?>
<div class="container">
    <h3>Quản lý đại lý</h3>

    <!-- Form thêm/sửa đại lý -->
    <form method="POST" class="agent-form">
        <input type="hidden" name="agent_id" value="<?php echo $edit_agent ? $edit_agent['agent_id'] : ''; ?>">
        <div class="form-group">
            <label for="agent_code">Mã đại lý:</label>
            <input type="text" id="agent_code" name="agent_code" value="<?php echo $edit_agent ? htmlspecialchars($edit_agent['agent_code']) : ''; ?>" required>
        </div>
        <div class="form-group">
            <label for="name">Tên đại lý:</label>
            <input type="text" id="name" name="name" value="<?php echo $edit_agent ? htmlspecialchars($edit_agent['name']) : ''; ?>" required>
        </div>
        <div class="form-group">
            <label for="address">Địa chỉ:</label>
            <input type="text" id="address" name="address" value="<?php echo $edit_agent ? htmlspecialchars($edit_agent['address']) : ''; ?>" required>
        </div>
        <div class="form-group">
            <label for="phone">Số điện thoại:</label>
            <input type="text" id="phone" name="phone" value="<?php echo $edit_agent ? htmlspecialchars($edit_agent['phone']) : ''; ?>">
        </div>
        <div class="form-group">
            <label for="email">Email:</label>
            <input type="email" id="email" name="email" value="<?php echo $edit_agent ? htmlspecialchars($edit_agent['email']) : ''; ?>">
        </div>
        <button type="submit" name="<?php echo $edit_agent ? 'edit_agent' : 'add_agent'; ?>">
            <?php echo $edit_agent ? 'Sửa' : 'Thêm'; ?>
        </button>
    </form>

    <!-- Form tìm kiếm -->
    <form class="search-form" method="GET">
        <div class="form-group">
            <label for="search">Tìm kiếm:</label>
            <input type="text" id="search" name="search" placeholder="Tìm kiếm mã đại lý hoặc tên..." value="<?php echo htmlspecialchars($search); ?>">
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

    <!-- Danh sách đại lý -->
    <table>
        <thead>
            <tr>
                <th>Mã đại lý</th>
                <th>Tên đại lý</th>
                <th>Địa chỉ</th>
                <th>SĐT</th>
                <th>Email</th>
                <th>Ngày tạo</th>
                <th>Ngày cập nhật</th>
                <th>Hành động</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = $agents->fetch_assoc()): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['agent_code']); ?></td>
                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                    <td><?php echo htmlspecialchars($row['address']); ?></td>
                    <td><?php echo htmlspecialchars($row['phone']); ?></td>
                    <td><?php echo htmlspecialchars($row['email']); ?></td>
                    <td><?php echo $row['created_at']; ?></td>
                    <td><?php echo $row['updated_at'] ?: '-'; ?></td>
                    <td>
                        <a href="?edit=<?php echo $row['agent_id']; ?>" class="action-btn edit-btn">✎</a>
                        <?php if ($user_role === 'admin'): ?>
                            <a href="javascript:void(0);" onclick="confirmDelete(<?php echo $row['agent_id']; ?>)" class="action-btn delete-btn">🗑️</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>

<!-- Modal xác nhận xóa -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <p id="deleteMessage">Bạn có chắc chắn muốn xóa đại lý này? Hành động này không thể hoàn tác.</p>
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
.agent-form, .search-form {
    background: #f9f9f9;
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.agent-form {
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

.agent-form button[type="submit"], .search-form button {
    padding: 10px 20px;
    background-color: #5bc0de;
    color: white;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    align-self: flex-end;
}

.agent-form button:hover, .search-form button:hover {
    background-color: #31b0d5;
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
    max-width: 400px;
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

.modal-content .btn-cancel:hover {
    background-color: #31b0d5;
}

.notification-success p {
    color: #3c763d;
}

.notification-error p, .notification-warning p {
    color: #a94442;
}
</style>

<script>
let deleteAgentId = null;

document.addEventListener('DOMContentLoaded', function () {
    const deleteModal = document.getElementById('deleteModal');
    const notificationModal = document.getElementById('notificationModal');
    if (deleteModal) deleteModal.style.display = 'none';
    if (notificationModal) notificationModal.style.display = 'none';
});

function confirmDelete(agentId) {
    deleteAgentId = agentId;
    document.getElementById('deleteModal').style.display = 'flex';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

document.getElementById('confirmDeleteBtn').addEventListener('click', function () {
    if (deleteAgentId) {
        window.location.href = "?delete=" + deleteAgentId + "&force_delete=1";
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
            window.location.href = 'agents.php';
        }, 2000);
    <?php endif; ?>
    
    // Show delete confirmation modal for warning
    <?php if ($notification_type === 'warning' && isset($show_confirm_delete) && $show_confirm_delete): ?>
        confirmDelete(<?php echo $agent_id; ?>);
        document.getElementById('deleteMessage').innerHTML = <?php echo json_encode($notification_message); ?>;
    <?php endif; ?>
<?php endif; ?>

// Đóng modal khi nhấn phím Esc
document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        closeModal('deleteModal');
        closeModal('notificationModal');
    }
});

// Đóng modal khi nhấn vào nền
document.addEventListener('click', function (event) {
    const deleteModal = document.getElementById('deleteModal');
    const notificationModal = document.getElementById('notificationModal');
    if (deleteModal && event.target === deleteModal) {
        closeModal('deleteModal');
    }
    if (notificationModal && event.target === notificationModal) {
        closeModal('notificationModal');
    }
});
</script>