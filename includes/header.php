<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý kho hàng</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <header>
        <div class="header-bar">
            <h2>Quản lý kho hàng</h2>
        </div>
        <?php if (isLoggedIn()): ?>
            <nav class="nav-bar">
                <div class="nav-links">
                    <a href="dashboard.php">Trang chủ</a>
                    <a href="accounts.php">Tài khoản</a>
                    <a href="products.php">Sản phẩm</a>
                    <a href="agents.php">Đại lý</a>
                    <a href="import_orders.php">Nhập kho</a>
                    <a href="export_orders.php">Xuất kho</a>
                    <a href="reports.php">Báo cáo</a>
                    <a href="activity_log.php">Nhật ký</a>
                </div>
                <a href="logout.php" class="logout-btn">Đăng xuất</a>
            </nav>
        <?php endif; ?>
    </header>
</body>
</html>