<?php
require 'includes/config.php';

// Redirect to dashboard if already logged in
if (isLoggedIn()) {
    header("Location: dashboard.php");
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $_POST['username'] ?? '';

    // Validate input
    if (empty($username)) {
        $error = "Vui lòng nhập tên tài khoản.";
    } else {
        // Prepare query to fetch account by username
        $stmt = $conn->prepare("SELECT account_id, username, role FROM Account WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        // Check if user exists
        if ($user) {
            // Set session variables
            $_SESSION['account_id'] = $user['account_id'];
            $_SESSION['role'] = $user['role'];

            // Log login activity
            $action_type = 'login';
            $description = "Đăng nhập hệ thống: {$user['username']}";
            $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description, action_time) VALUES (?, ?, ?, NOW())");
            $log_stmt->bind_param("iss", $user['account_id'], $action_type, $description);
            $log_stmt->execute();
            $log_stmt->close();

            // Redirect to dashboard
            header("Location: dashboard.php");
            exit();
        } else {
            $error = "Tên tài khoản không đúng.";
        }
    }
}
?>

<?php include 'includes/header.php'; ?>

<div>
    <?php if ($error): ?>
        <p style='color:red;'><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>
    <form method="POST">
        <label class="green-box">Tên đăng nhập:</label>
        <input type="text" name="username" required>
        <label class="green-box">Mật khẩu:</label>
        <input type="password" name="password">
        <button type="submit">Đăng nhập</button>
    </form>
</div>
</body>
</html>