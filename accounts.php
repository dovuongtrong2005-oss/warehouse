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
    echo "<script>alert('Tài khoản không tồn tại. Vui lòng đăng nhập lại.'); window.location.href='login.php';</script>";
    exit;
}

$user_role = $user['role'] ?? 'staff';

// Restrict access to admin only
if ($user_role !== 'admin') {
    echo "<script>alert('Bạn không có quyền truy cập chức năng này.'); window.location.href='index.php';</script>";
    exit;
}

// Initialize notification message and type
$notification_message = '';
$notification_type = ''; // 'success' or 'error'

/**
 * Validates account input data
 * @param array $data POST data
 * @param bool $is_edit Whether this is an edit operation
 * @return array Array of error messages
 */
function validateAccountInput($data, $is_edit = false) {
    $errors = [];
    
    // Required fields
    $required_fields = ['username', 'role', 'email'];
    foreach ($required_fields as $field) {
        if (empty($data[$field])) {
            $errors[] = "Trường " . str_replace('_', ' ', $field) . " là bắt buộc.";
        }
    }
    
    // Validate username format (alphanumeric only) and length
    if (!empty($data['username'])) {
        if (!preg_match('/^[a-zA-Z0-9]+$/', $data['username'])) {
            $errors[] = "Tên tài khoản chỉ được chứa chữ cái và số (không chứa ký tự đặc biệt hoặc khoảng trắng).";
        }
        if (strlen($data['username']) > 50) {
            $errors[] = "Tên tài khoản không được vượt quá 50 ký tự.";
        }
    }
    
    // Validate email format and length
    if (!empty($data['email'])) {
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Định dạng email không hợp lệ. Vui lòng nhập email đúng định dạng (ví dụ: user@example.com).";
        }
        if (strlen($data['email']) > 100) {
            $errors[] = "Email không được vượt quá 100 ký tự.";
        }
    }
    
    // Validate role
    if (!empty($data['role']) && !in_array($data['role'], ['admin', 'staff'])) {
        $errors[] = "Vai trò không hợp lệ. Chỉ được chọn 'admin' hoặc 'staff'.";
    }
    
    return $errors;
}

/**
 * Checks if username already exists
 * @param mysqli $conn Database connection
 * @param string $username Username to check
 * @param int|null $exclude_id Account ID to exclude (for edit operations)
 * @return bool True if duplicate exists, false otherwise
 */
function isDuplicateUsername($conn, $username, $exclude_id = null) {
    $sql = "SELECT COUNT(*) as count FROM Account WHERE username = ?";
    if ($exclude_id !== null) {
        $sql .= " AND account_id != ?";
    }
    $stmt = $conn->prepare($sql);
    if ($exclude_id !== null) {
        $stmt->bind_param("si", $username, $exclude_id);
    } else {
        $stmt->bind_param("s", $username);
    }
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $result['count'] > 0;
}

/**
 * Checks if email already exists
 * @param mysqli $conn Database connection
 * @param string $email Email to check
 * @param int|null $exclude_id Account ID to exclude (for edit operations)
 * @return bool True if duplicate exists, false otherwise
 */
function isDuplicateEmail($conn, $email, $exclude_id = null) {
    $sql = "SELECT COUNT(*) as count FROM Account WHERE email = ?";
    if ($exclude_id !== null) {
        $sql .= " AND account_id != ?";
    }
    $stmt = $conn->prepare($sql);
    if ($exclude_id !== null) {
        $stmt->bind_param("si", $email, $exclude_id);
    } else {
        $stmt->bind_param("s", $email);
    }
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $result['count'] > 0;
}

// Thêm tài khoản
if (isset($_POST['add_account'])) {
    $errors = validateAccountInput($_POST);
    
    if (empty($errors)) {
        $username = $_POST['username'];
        $email = $_POST['email'];
        
        // Check for duplicate username and email
        if (isDuplicateUsername($conn, $username)) {
            $errors[] = "Tên tài khoản '$username' đã được sử dụng. Vui lòng chọn tên khác.";
        }
        if (isDuplicateEmail($conn, $email)) {
            $errors[] = "Email '$email' đã được sử dụng. Vui lòng chọn email khác.";
        }
        
        if (empty($errors)) {
            $password = $_POST['password'] ?? ''; // Allow any password, default to empty string
            $role = $_POST['role'];
            
            $stmt = $conn->prepare("INSERT INTO Account (username, password, role, email, created_at) 
                                    VALUES (?, ?, ?, ?, NOW())");
            $stmt->bind_param("ssss", $username, $password, $role, $email);
            
            if ($stmt->execute()) {
                // Ghi log
                $action_type = 'create';
                $description = "Thêm tài khoản: $username (Vai trò: $role)";
                $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description) VALUES (?, ?, ?)");
                $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                $log_stmt->execute();
                $log_stmt->close();
                
                $notification_message = "Tài khoản đã được thêm thành công.";
                $notification_type = "success";
            } else {
                $notification_message = "Lỗi khi thêm tài khoản: " . $conn->error;
                $notification_type = "error";
            }
            $stmt->close();
        }
    }
    
    if (!empty($errors)) {
        $notification_message = implode("<br>", $errors);
        $notification_type = "error";
    }
}

// Sửa tài khoản
if (isset($_POST['edit_account'])) {
    $errors = validateAccountInput($_POST, true);
    
    if (empty($errors)) {
        $account_id_to_edit = (int)$_POST['account_id'];
        $username = $_POST['username'];
        $email = $_POST['email'];
        
        // Check for duplicate username and email (excluding current account)
        if (isDuplicateUsername($conn, $username, $account_id_to_edit)) {
            $errors[] = "Tên tài khoản '$username' đã được sử dụng. Vui lòng chọn tên khác.";
        }
        if (isDuplicateEmail($conn, $email, $account_id_to_edit)) {
            $errors[] = "Email '$email' đã được sử dụng. Vui lòng chọn email khác.";
        }
        
        if (empty($errors)) {
            $role = $_POST['role'];
            
            if (!empty($_POST['password'])) {
                $password = $_POST['password'];
                $stmt = $conn->prepare("UPDATE Account SET username=?, password=?, role=?, email=?, updated_at=NOW() 
                                        WHERE account_id=?");
                $stmt->bind_param("ssssi", $username, $password, $role, $email, $account_id_to_edit);
            } else {
                $stmt = $conn->prepare("UPDATE Account SET username=?, role=?, email=?, updated_at=NOW() 
                                        WHERE account_id=?");
                $stmt->bind_param("sssi", $username, $role, $email, $account_id_to_edit);
            }
            
            if ($stmt->execute()) {
                // Ghi log
                $action_type = 'update';
                $description = "Sửa tài khoản: $username (Vai trò: $role)";
                $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description) VALUES (?, ?, ?)");
                $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                $log_stmt->execute();
                $log_stmt->close();
                
                $notification_message = "Tài khoản đã được cập nhật thành công.";
                $notification_type = "success";
            } else {
                $notification_message = "Lỗi khi sửa tài khoản: " . $conn->error;
                $notification_type = "error";
            }
            $stmt->close();
        }
    }
    
    if (!empty($errors)) {
        $notification_message = implode("<br>", $errors);
        $notification_type = "error";
    }
}

// Xóa tài khoản
if (isset($_GET['delete'])) {
    $account_id_to_delete = (int)$_GET['delete'];
    
    // Prevent deletion of the current user's account
    if ($account_id_to_delete === $account_id) {
        $notification_message = "Bạn không thể xóa tài khoản của chính mình.";
        $notification_type = "error";
    } else {
        // Lấy thông tin tài khoản để ghi log
        $stmt = $conn->prepare("SELECT username, role FROM Account WHERE account_id = ?");
        $stmt->bind_param("i", $account_id_to_delete);
        $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        if ($account) {
            $username = $account['username'];
            $role = $account['role'];
            
            // Xóa dữ liệu liên quan trong bảng ActivityLog
            $stmt = $conn->prepare("DELETE FROM ActivityLog WHERE account_id = ?");
            $stmt->bind_param("i", $account_id_to_delete);
            $stmt->execute();
            $stmt->close();
            
            // Xóa tài khoản
            $stmt = $conn->prepare("DELETE FROM Account WHERE account_id = ?");
            $stmt->bind_param("i", $account_id_to_delete);
            
            if ($stmt->execute()) {
                // Ghi log
                $action_type = 'delete';
                $description = "Xóa tài khoản: $username (Vai trò: $role)";
                $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description) VALUES (?, ?, ?)");
                $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                $log_stmt->execute();
                $log_stmt->close();
                
                $notification_message = "Tài khoản và dữ liệu liên quan đã được xóa thành công.";
                $notification_type = "success";
            } else {
                $notification_message = "Lỗi khi xóa tài khoản: " . $conn->error;
                $notification_type = "error";
            }
            $stmt->close();
        } else {
            $notification_message = "Tài khoản không tồn tại.";
            $notification_type = "error";
        }
    }
}

// Tìm kiếm và lọc tài khoản
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$role_filter = isset($_GET['role_filter']) ? $_GET['role_filter'] : '';

$sql = "SELECT * FROM Account WHERE (username LIKE ? OR email LIKE ?)";
$params = ["%$search%", "%$search%"];
$types = "ss";

if ($role_filter && in_array($role_filter, ['admin', 'staff'])) {
    $sql .= " AND role = ?";
    $params[] = $role_filter;
    $types .= "s";
}

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$accounts = $stmt->get_result();
$stmt->close();

// Lấy thông tin tài khoản để sửa
$edit_account = null;
if (isset($_GET['edit'])) {
    $account_id_to_edit = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM Account WHERE account_id = ?");
    $stmt->bind_param("i", $account_id_to_edit);
    $stmt->execute();
    $edit_account = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$edit_account) {
        $notification_message = "Tài khoản không tồn tại.";
        $notification_type = "error";
    }
}
?>

<?php include 'includes/header.php'; ?>
<div class="container">
    <h3>Quản lý tài khoản</h3>

    <!-- Form thêm/sửa tài khoản -->
    <form method="POST" class="account-form">
        <input type="hidden" name="account_id" value="<?php echo $edit_account['account_id'] ?? ''; ?>">
        <div class="form-group">
            <label for="username">Tên tài khoản:</label>
            <input type="text" id="username" name="username" value="<?php echo $edit_account['username'] ?? ''; ?>" required>
        </div>
        <div class="form-group">
            <label for="password">Mật khẩu:</label>
            <input type="password" id="password" name="password" placeholder="Nhập mật khẩu (có thể để trống)">
        </div>
        <div class="form-group">
            <label for="role">Vai trò:</label>
            <select id="role" name="role" required>
                <option value="admin" <?php echo (isset($edit_account['role']) && $edit_account['role'] == 'admin') ? 'selected' : ''; ?>>Admin</option>
                <option value="staff" <?php echo (isset($edit_account['role']) && $edit_account['role'] == 'staff') ? 'selected' : ''; ?>>Nhân viên</option>
            </select>
        </div>
        <div class="form-group">
            <label for="email">Email:</label>
            <input type="email" id="email" name="email" value="<?php echo $edit_account['email'] ?? ''; ?>" required>
        </div>
        <button type="submit" name="<?php echo isset($edit_account) ? 'edit_account' : 'add_account'; ?>">
            <?php echo isset($edit_account) ? 'Cập nhật tài khoản' : 'Thêm tài khoản'; ?>
        </button>
    </form>

    <!-- Form tìm kiếm và lọc -->
    <form class="search-form" method="GET">
        <div class="form-group">
            <label for="search">Tìm kiếm:</label>
            <input type="text" id="search" name="search" placeholder="Tìm theo tên tài khoản hoặc email..." value="<?php echo htmlspecialchars($search); ?>">
        </div>
        <div class="form-group">
            <label for="role_filter">Vai trò:</label>
            <select id="role_filter" name="role_filter">
                <option value="">Tất cả</option>
                <option value="admin" <?php echo $role_filter === 'admin' ? 'selected' : ''; ?>>Admin</option>
                <option value="staff" <?php echo $role_filter === 'staff' ? 'selected' : ''; ?>>Nhân viên</option>
            </select>
        </div>
        <button type="submit">Tìm</button>
    </form>

    <!-- Danh sách tài khoản -->
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Tên tài khoản</th>
                <th>Email</th>
                <th>Vai trò</th>
                <th>Hành động</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = $accounts->fetch_assoc()): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['account_id']); ?></td>
                    <td><?php echo htmlspecialchars($row['username']); ?></td>
                    <td><?php echo htmlspecialchars($row['email']); ?></td>
                    <td><?php echo htmlspecialchars($row['role']); ?></td>
                    <td>
                        <a href="?edit=<?php echo $row['account_id']; ?>" class="action-btn edit-btn">✎</a>
                        <a href="javascript:void(0);" onclick="confirmDelete(<?php echo $row['account_id']; ?>)" class="action-btn delete-btn">🗑️</a>
                    </td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>

<!-- Modal xác nhận xóa -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <p>Bạn có chắc chắn muốn xóa tài khoản này? Hành động này không thể hoàn tác.</p>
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
.account-form, .search-form {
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

.form-group input, .form-group select {
    padding: 8px;
    border: 1px solid #ccc;
    border-radius: 4px;
    font-size: 14px;
}

.account-form button, .search-form button {
    padding: 10px 20px;
    background-color: #5bc0de;
    color: white;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    align-self: flex-end;
}

.account-form button:hover, .search-form button:hover {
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
    border: 1px solid var(--border-color); /* Use SkilLed's border color (#E0E0E0) */
}

th {
    background-color: var(--primary-color); /* Use SkilLed's primary color (#00C4B4) */
    color: var(--white); /* White text for contrast */
    font-weight: bold;
}

tr:nth-child(even) {
    background-color: var(--background-color); /* Use SkilLed's background color (#F8F9FA) */
}

tr:hover {
    background-color: rgba(0, 196, 180, 0.1); /* A light tint of the primary color for hover */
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
let deleteAccountId = null;

function confirmDelete(accountId) {
    deleteAccountId = accountId;
    document.getElementById('deleteModal').style.display = 'flex';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

document.getElementById('confirmDeleteBtn').addEventListener('click', function () {
    if (deleteAccountId) {
        window.location.href = "?delete=" + deleteAccountId;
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
            window.location.href = 'accounts.php';
        }, 2000);
    <?php endif; ?>
<?php endif; ?>
</script>