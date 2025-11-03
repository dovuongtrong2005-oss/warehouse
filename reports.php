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

// Initialize notification message and type
$notification_message = '';
$notification_type = ''; // 'success' or 'error'

/**
 * Validates report input data
 * @param array $data POST data
 * @return array Array of error messages
 */
function validateReportInput($data) {
    $errors = [];

    // Validate month_year format (YYYY-MM)
    if (empty($data['month_year']) || !preg_match('/^\d{4}-\d{2}$/', $data['month_year'])) {
        $errors[] = "Tháng/Năm phải có định dạng YYYY-MM (ví dụ: 2023-01).";
    } else {
        list($year, $month) = explode('-', $data['month_year']);
        if ($month < 1 || $month > 12) {
            $errors[] = "Tháng phải từ 01 đến 12.";
        }
        if ($year < 2000 || $year > date('Y') + 1) {
            $errors[] = "Năm phải từ 2000 đến " . (date('Y') + 1) . ".";
        }
    }

    return $errors;
}

/**
 * Checks if a report for the given month/year already exists
 * @param mysqli $conn Database connection
 * @param string $month_year Month/Year to check
 * @param int|null $exclude_id Report ID to exclude (for edit operations)
 * @return bool True if duplicate exists, false otherwise
 */
function isDuplicateReport($conn, $month_year, $exclude_id = null) {
    $sql = "SELECT COUNT(*) as count FROM Report WHERE month_year = ?";
    if ($exclude_id !== null) {
        $sql .= " AND report_id != ?";
    }
    $stmt = $conn->prepare($sql);
    if ($exclude_id !== null) {
        $stmt->bind_param("si", $month_year, $exclude_id);
    } else {
        $stmt->bind_param("s", $month_year);
    }
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $result['count'] > 0;
}

/**
 * Calculates report data for a given month_year
 * @param mysqli $conn Database connection
 * @param string $month_year Month/Year in YYYY-MM format
 * @return array Array containing total_import, total_export, total_stock
 */
function calculateReportData($conn, $month_year) {
    $data = ['total_import' => 0, 'total_export' => 0, 'total_stock' => 0];

    // Calculate total_import from completed ImportOrder
    $stmt = $conn->prepare("SELECT SUM(total_amount) as total
                            FROM ImportOrder
                            WHERE status = 'completed' AND DATE_FORMAT(import_date, '%Y-%m') = ?");
    $stmt->bind_param("s", $month_year);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $data['total_import'] = $result['total'] ? (float)$result['total'] : 0;
    $stmt->close();

    // Calculate total_export from completed ExportOrder
    $stmt = $conn->prepare("SELECT SUM(total_amount) as total
                            FROM ExportOrder
                            WHERE status = 'completed' AND DATE_FORMAT(export_date, '%Y-%m') = ?");
    $stmt->bind_param("s", $month_year);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $data['total_export'] = $result['total'] ? (float)$result['total'] : 0;
    $stmt->close();

    // Calculate total_stock from Product
    $stmt = $conn->prepare("SELECT SUM(stock_quantity) as total FROM Product");
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $data['total_stock'] = $result['total'] ? (int)$result['total'] : 0;
    $stmt->close();

    return $data;
}

// Tạo báo cáo
if (isset($_POST['generate_report'])) {
    if ($user_role === 'admin' || $user_role === 'staff') {
        $errors = validateReportInput($_POST);

        if (empty($errors)) {
            $month_year = $_POST['month_year'];

            if (isDuplicateReport($conn, $month_year)) {
                $errors[] = "Báo cáo cho tháng $month_year đã tồn tại.";
            }

            if (empty($errors)) {
                $report_data = calculateReportData($conn, $month_year);
                $total_import = $report_data['total_import'];
                $total_export = $report_data['total_export'];
                $total_stock = $report_data['total_stock'];

                $title = "Báo cáo tháng $month_year";
                $stmt = $conn->prepare("INSERT INTO Report (title, month_year, total_import, total_export, total_stock, created_at) 
                                        VALUES (?, ?, ?, ?, ?, NOW())");
                $stmt->bind_param("ssddi", $title, $month_year, $total_import, $total_export, $total_stock);

                try {
                    if ($stmt->execute()) {
                        // Ghi log
                        $action_type = 'Tạo báo cáo';
                        $description = "Tạo báo cáo: $title";
                        $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description) VALUES (?, ?, ?)");
                        $log_stmt->bind_param("iss", $account_id, $action_type, $description);
                        $log_stmt->execute();
                        $log_stmt->close();

                        $notification_message = "Báo cáo đã được tạo thành công.";
                        $notification_type = "success";
                    }
                } catch (mysqli_sql_exception $e) {
                    if ($e->getCode() == 1062) {
                        $errors[] = "Báo cáo cho tháng $month_year đã tồn tại.";
                    } else {
                        $errors[] = "Lỗi khi tạo báo cáo: " . $e->getMessage();
                    }
                }
                $stmt->close();
            }
        }

        if (!empty($errors)) {
            $notification_message = implode("<br>", $errors);
            $notification_type = "error";
        }
    } else {
        $notification_message = "Bạn không có quyền tạo báo cáo.";
        $notification_type = "error";
    }
}

// Xóa báo cáo (chỉ admin)
if (isset($_GET['delete']) && $user_role === 'admin') {
    $report_id = (int)$_GET['delete'];

    $stmt = $conn->prepare("SELECT title FROM Report WHERE report_id = ?");
    $stmt->bind_param("i", $report_id);
    $stmt->execute();
    $report = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($report) {
        $title = $report['title'];

        $stmt = $conn->prepare("DELETE FROM Report WHERE report_id = ?");
        $stmt->bind_param("i", $report_id);

        if ($stmt->execute()) {
            // Ghi log
            $action_type = 'Xóa báo cáo';
            $description = "Xóa báo cáo: $title";
            $log_stmt = $conn->prepare("INSERT INTO ActivityLog (account_id, action_type, description) VALUES (?, ?, ?)");
            $log_stmt->bind_param("iss", $account_id, $action_type, $description);
            $log_stmt->execute();
            $log_stmt->close();

            $notification_message = "Báo cáo đã được xóa.";
            $notification_type = "success";
        } else {
            $notification_message = "Lỗi khi xóa báo cáo: " . $conn->error;
            $notification_type = "error";
        }
        $stmt->close();
    } else {
        $notification_message = "Báo cáo không tồn tại.";
        $notification_type = "error";
    }
}

// Tìm kiếm và lọc báo cáo
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';

$reports = null;
if ($user_role === 'admin') {
    $sql = "SELECT * FROM Report WHERE (title LIKE ? OR report_id LIKE ?)";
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
    $reports = $stmt->get_result();
    $stmt->close();
}

// Xem chi tiết báo cáo (chỉ admin)
$report_details = null;
$inventory_data = [];
$import_data = [];
$export_data = [];
$chart_data = [];
if (isset($_GET['view']) && $user_role === 'admin') {
    $report_id = (int)$_GET['view'];
    $stmt = $conn->prepare("SELECT * FROM Report WHERE report_id = ?");
    $stmt->bind_param("i", $report_id);
    $stmt->execute();
    $report_details = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($report_details) {
        $month_year = $report_details['month_year'];

        // Báo cáo tồn kho
        $stmt = $conn->prepare("SELECT product_code, name, unit, stock_quantity, price_per_unit, 
                                (stock_quantity * price_per_unit) as total_value 
                                FROM Product 
                                WHERE stock_quantity > 0");
        $stmt->execute();
        $inventory_query = $stmt->get_result();
        while ($row = $inventory_query->fetch_assoc()) {
            $inventory_data[] = $row;
        }
        $stmt->close();

        // Báo cáo nhập kho
        $stmt = $conn->prepare("SELECT io.import_date, p.name as product_name, 
                                iod.quantity, iod.unit_price, (iod.quantity * iod.unit_price) as total_amount
                                FROM ImportOrder io
                                JOIN ImportOrderDetail iod ON io.import_order_id = iod.import_order_id
                                JOIN Product p ON iod.product_id = p.product_id
                                WHERE io.status = 'completed' AND DATE_FORMAT(io.import_date, '%Y-%m') = ?");
        $stmt->bind_param("s", $month_year);
        $stmt->execute();
        $import_query = $stmt->get_result();
        while ($row = $import_query->fetch_assoc()) {
            $import_data[] = $row;
        }
        $stmt->close();

        // Báo cáo xuất kho
        $stmt = $conn->prepare("SELECT eo.export_date, a.name as agent_name, p.name as product_name, 
                                eod.quantity, eod.unit_price, (eod.quantity * eod.unit_price) as total_amount
                                FROM ExportOrder eo
                                LEFT JOIN Agent a ON eo.agent_id = a.agent_id
                                JOIN ExportOrderDetail eod ON eo.export_order_id = eod.export_order_id
                                JOIN Product p ON eod.product_id = p.product_id
                                WHERE eo.status = 'completed' AND DATE_FORMAT(eo.export_date, '%Y-%m') = ?");
        $stmt->bind_param("s", $month_year);
        $stmt->execute();
        $export_query = $stmt->get_result();
        while ($row = $export_query->fetch_assoc()) {
            $export_data[] = $row;
        }
        $stmt->close();

        // Dữ liệu cho biểu đồ
        $chart_data['inventory'] = array_map(function($item) {
            return [
                'label' => $item['name'],
                'value' => $item['stock_quantity']
            ];
        }, $inventory_data);

        $chart_data['import'] = array_map(function($item) {
            return [
                'label' => $item['product_name'],
                'value' => $item['quantity']
            ];
        }, $import_data);

        $chart_data['export'] = array_map(function($item) {
            return [
                'label' => $item['product_name'],
                'value' => $item['quantity']
            ];
        }, $export_data);
    }
}
?>

<?php include 'includes/header.php'; ?>
<div class="container">
    <h3>Quản lý báo cáo</h3>

    <!-- Form tạo báo cáo -->
    <form method="POST" class="report-form">
        <div class="form-group">
            <label for="month_year">Tháng/Năm (YYYY-MM):</label>
            <input type="text" id="month_year" name="month_year" placeholder="YYYY-MM" pattern="\d{4}-\d{2}" required>
        </div>
        <button type="submit" name="generate_report">Tạo báo cáo</button>
    </form>

    <!-- Form tìm kiếm và lọc -->
    <form class="search-form" method="GET">
        <div class="form-group">
            <label for="search">Tìm kiếm:</label>
            <input type="text" id="search" name="search" placeholder="Tìm theo mã hoặc tiêu đề báo cáo..." value="<?php echo htmlspecialchars($search); ?>">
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

    <!-- Danh sách báo cáo (chỉ admin) -->
    <?php if ($user_role === 'admin'): ?>
        <table>
            <thead>
                <tr>
                    <th>Mã báo cáo</th>
                    <th>Tiêu đề</th>
                    <th>Tháng/Năm</th>
                    <th>Tổng nhập</th>
                    <th>Tổng xuất</th>
                    <th>Tổng tồn</th>
                    <th>Hành động</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($reports): ?>
                    <?php while ($row = $reports->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['report_id']); ?></td>
                            <td><?php echo htmlspecialchars($row['title']); ?></td>
                            <td><?php echo htmlspecialchars($row['month_year']); ?></td>
                            <td><?php echo number_format($row['total_import'], 2); ?></td>
                            <td><?php echo number_format($row['total_export'], 2); ?></td>
                            <td><?php echo $row['total_stock']; ?></td>
                            <td>
                                <a href="?view=<?php echo $row['report_id']; ?>" class="action-btn view-btn">👁</a>
                                <a href="javascript:void(0);" onclick="confirmDelete(<?php echo $row['report_id']; ?>)" class="action-btn delete-btn">🗑️</a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <!-- Chi tiết báo cáo -->
    <?php if ($report_details): ?>
        <div id="report-details">
            <h4>Báo cáo chi tiết: <?php echo htmlspecialchars($report_details['title']); ?></h4>

            <!-- Báo cáo tồn kho -->
            <h5>Báo cáo tồn kho</h5>
            <div class="report-section">
                <div class="report-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Mã sản phẩm</th>
                                <th>Tên sản phẩm</th>
                                <th>Đơn vị tính</th>
                                <th>Số lượng tồn</th>
                                <th>Đơn giá mỗi đơn vị</th>
                                <th>Tổng giá trị</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($inventory_data as $row): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['product_code']); ?></td>
                                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['unit']); ?></td>
                                    <td><?php echo $row['stock_quantity']; ?></td>
                                    <td><?php echo number_format($row['price_per_unit'], 2); ?></td>
                                    <td><?php echo number_format($row['total_value'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="report-chart">
                    <canvas id="inventoryChart"></canvas>
                </div>
            </div>

            <!-- Báo cáo nhập kho -->
            <h5>Báo cáo nhập kho</h5>
            <div class="report-section">
                <div class="report-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Ngày nhập</th>
                                <th>Tên hàng hóa</th>
                                <th>Số lượng</th>
                                <th>Đơn giá</th>
                                <th>Tổng tiền</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($import_data as $row): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['import_date']); ?></td>
                                    <td><?php echo htmlspecialchars($row['product_name']); ?></td>
                                    <td><?php echo $row['quantity']; ?></td>
                                    <td><?php echo number_format($row['unit_price'], 2); ?></td>
                                    <td><?php echo number_format($row['total_amount'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="report-chart">
                    <canvas id="importChart"></canvas>
                </div>
            </div>

            <!-- Báo cáo xuất kho -->
            <h5>Báo cáo xuất kho</h5>
            <div class="report-section">
                <div class="report-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Ngày xuất</th>
                                <th>Tên đại lý</th>
                                <th>Tên hàng hóa</th>
                                <th>Số lượng</th>
                                <th>Đơn giá</th>
                                <th>Tổng tiền</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($export_data as $row): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['export_date']); ?></td>
                                    <td><?php echo htmlspecialchars($row['agent_name'] ?: '-'); ?></td>
                                    <td><?php echo htmlspecialchars($row['product_name']); ?></td>
                                    <td><?php echo $row['quantity']; ?></td>
                                    <td><?php echo number_format($row['unit_price'], 2); ?></td>
                                    <td><?php echo number_format($row['total_amount'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="report-chart">
                    <canvas id="exportChart"></canvas>
                </div>
            </div>

            <!-- Nút xuất báo cáo -->
            <div class="export-buttons">
                <button onclick="exportToPDF()">Xuất PDF</button>
                <button onclick="exportToCSV()">Xuất CSV</button>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal xác nhận xóa -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <p>Bạn có chắc chắn muốn xóa báo cáo này? Hành động này không thể hoàn tác.</p>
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

<!-- Thêm Chart.js và jsPDF -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.13/jspdf.plugin.autotable.min.js"></script>

<style>
/* Container */
.container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
}

/* Form styles */
.report-form, .search-form {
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

.report-form button, .search-form button {
    padding: 10px 20px;
    background-color: #5bc0de;
    color: white;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    align-self: flex-end;
}

.report-form button:hover, .search-form button:hover {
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

.view-btn {
    background-color: #5cb85c;
    color: #fff;
}

.view-btn:hover {
    background-color: #4cae4c;
}

.delete-btn {
    background-color: #d9534f;
    color: #fff;
}

.delete-btn:hover {
    background-color: #c9302c;
}

/* Report Details */
#report-details {
    margin-top: 20px;
}

.report-section {
    display: flex;
    gap: 20px;
    margin-bottom: 30px;
}

.report-table {
    flex: 2;
}

.report-chart {
    flex: 1;
    max-width: 400px;
}

/* Export Buttons */
.export-buttons {
    margin-top: 20px;
}

.export-buttons button {
    padding: 10px 20px;
    margin-right: 10px;
    background-color: #5bc0de;
    color: white;
    border: none;
    border-radius: 4px;
    cursor: pointer;
}

.export-buttons button:hover {
    background-color: #31b0d5;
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
// Dữ liệu cho biểu đồ
const chartData = <?php echo json_encode($chart_data, JSON_UNESCAPED_UNICODE); ?>;

// Vẽ biểu đồ
document.addEventListener('DOMContentLoaded', function () {
    // Biểu đồ tồn kho (Bar chart)
    if (document.getElementById('inventoryChart')) {
        new Chart(document.getElementById('inventoryChart'), {
            type: 'bar',
            data: {
                labels: chartData.inventory.map(item => item.label),
                datasets: [{
                    label: 'Số lượng tồn',
                    data: chartData.inventory.map(item => item.value),
                    backgroundColor: 'rgba(54, 162, 235, 0.6)',
                    borderColor: 'rgba(54, 162, 235, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    }

    // Biểu đồ nhập kho (Pie chart)
    if (document.getElementById('importChart')) {
        new Chart(document.getElementById('importChart'), {
            type: 'pie',
            data: {
                labels: chartData.import.map(item => item.label),
                datasets: [{
                    label: 'Số lượng nhập',
                    data: chartData.import.map(item => item.value),
                    backgroundColor: [
                        'rgba(255, 99, 132, 0.6)',
                        'rgba(54, 162, 235, 0.6)',
                        'rgba(255, 206, 86, 0.6)',
                        'rgba(75, 192, 192, 0.6)',
                        'rgba(153, 102, 255, 0.6)',
                    ]
                }]
            },
            options: {
                responsive: true
            }
        });
    }

    // Biểu đồ xuất kho (Line chart)
    if (document.getElementById('exportChart')) {
        new Chart(document.getElementById('exportChart'), {
            type: 'line',
            data: {
                labels: chartData.export.map(item => item.label),
                datasets: [{
                    label: 'Số lượng xuất',
                    data: chartData.export.map(item => item.value),
                    borderColor: 'rgba(75, 192, 192, 1)',
                    fill: false
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    }
});

// Hàm xuất PDF
function exportToPDF() {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF();

    // Thêm font DejaVu Sans (giả định base64 đã được thêm vào)
    doc.addFileToVFS('DejaVuSans.ttf', 'data:font/truetype;base64,AAEAAAARAQAABAAQRFVUPV5c...'); // Thay bằng base64 thực tế
    doc.addFont('DejaVuSans.ttf', 'DejaVuSans', 'normal');
    doc.setFont('DejaVuSans');

    doc.text("Báo cáo chi tiết", 10, 10);

    // Báo cáo tồn kho
    doc.text("Báo cáo tồn kho", 10, 20);
    let y = 30;
    doc.autoTable({
        startY: y,
        head: [['Mã sản phẩm', 'Tên sản phẩm', 'Đơn vị tính', 'Số lượng tồn', 'Đơn giá mỗi đơn vị', 'Tổng giá trị']],
        body: <?php echo json_encode(array_map(function($row) {
            return [
                $row['product_code'],
                $row['name'],
                $row['unit'],
                $row['stock_quantity'],
                number_format($row['price_per_unit'], 2),
                number_format($row['total_value'], 2)
            ];
        }, $inventory_data), JSON_UNESCAPED_UNICODE); ?>,
        styles: { font: 'DejaVuSans' }
    });

    // Báo cáo nhập kho
    y = doc.lastAutoTable.finalY + 10;
    doc.text("Báo cáo nhập kho", 10, y);
    y += 10;
    doc.autoTable({
        startY: y,
        head: [['Ngày nhập', 'Tên hàng hóa', 'Số lượng', 'Đơn giá', 'Tổng tiền']],
        body: <?php echo json_encode(array_map(function($row) {
            return [
                $row['import_date'],
                $row['product_name'],
                $row['quantity'],
                number_format($row['unit_price'], 2),
                number_format($row['total_amount'], 2)
            ];
        }, $import_data), JSON_UNESCAPED_UNICODE); ?>,
        styles: { font: 'DejaVuSans' }
    });

    // Báo cáo xuất kho
    y = doc.lastAutoTable.finalY + 10;
    doc.text("Báo cáo xuất kho", 10, y);
    y += 10;
    doc.autoTable({
        startY: y,
        head: [['Ngày xuất', 'Tên đại lý', 'Tên hàng hóa', 'Số lượng', 'Đơn giá', 'Tổng tiền']],
        body: <?php echo json_encode(array_map(function($row) {
            return [
                $row['export_date'],
                $row['agent_name'] ?: '-',
                $row['product_name'],
                $row['quantity'],
                number_format($row['unit_price'], 2),
                number_format($row['total_amount'], 2)
            ];
        }, $export_data), JSON_UNESCAPED_UNICODE); ?>,
        styles: { font: 'DejaVuSans' }
    });

    doc.save('bao_cao.pdf');
}

// Hàm xuất CSV
function exportToCSV() {
    let csv = ['\uFEFF']; // Thêm UTF-8 BOM

    // Báo cáo tồn kho
    csv.push("Báo cáo tồn kho");
    csv.push("Mã sản phẩm,Tên sản phẩm,Đơn vị tính,Số lượng tồn,Đơn giá mỗi đơn vị,Tổng giá trị");
    <?php foreach ($inventory_data as $row): ?>
        csv.push(`<?php echo implode(',', array_map(function($value) {
            return '"' . str_replace('"', '""', $value) . '"';
        }, [
            $row['product_code'],
            $row['name'],
            $row['unit'],
            $row['stock_quantity'],
            number_format($row['price_per_unit'], 2),
            number_format($row['total_value'], 2)
        ])); ?>`);
    <?php endforeach; ?>

    csv.push("\nBáo cáo nhập kho");
    csv.push("Ngày nhập,Tên hàng hóa,Số lượng,Đơn giá,Tổng tiền");
    <?php foreach ($import_data as $row): ?>
        csv.push(`<?php echo implode(',', array_map(function($value) {
            return '"' . str_replace('"', '""', $value) . '"';
        }, [
            $row['import_date'],
            $row['product_name'],
            $row['quantity'],
            number_format($row['unit_price'], 2),
            number_format($row['total_amount'], 2)
        ])); ?>`);
    <?php endforeach; ?>

    csv.push("\nBáo cáo xuất kho");
    csv.push("Ngày xuất,Tên đại lý,Tên hàng hóa,Số lượng,Đơn giá,Tổng tiền");
    <?php foreach ($export_data as $row): ?>
        csv.push(`<?php echo implode(',', array_map(function($value) {
            return '"' . str_replace('"', '""', $value) . '"';
        }, [
            $row['export_date'],
            $row['agent_name'] ?: '-',
            $row['product_name'],
            $row['quantity'],
            number_format($row['unit_price'], 2),
            number_format($row['total_amount'], 2)
        ])); ?>`);
    <?php endforeach; ?>

    const csvContent = "data:text/csv;charset=utf-8," + csv.join("\n");
    const link = document.createElement("a");
    link.setAttribute("href", encodeURI(csvContent));
    link.setAttribute("download", "bao_cao.csv");
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

let deleteReportId = null;

function confirmDelete(reportId) {
    deleteReportId = reportId;
    document.getElementById('deleteModal').style.display = 'flex';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

document.getElementById('confirmDeleteBtn').addEventListener('click', function () {
    if (deleteReportId) {
        window.location.href = "?delete=" + deleteReportId;
    }
});

// Display notification if message exists
<?php if ($notification_message): ?>
    document.getElementById('notificationMessage').innerHTML = <?php echo json_encode($notification_message, JSON_UNESCAPED_UNICODE); ?>;
    document.getElementById('notificationModal').style.display = 'flex';
    document.getElementById('notificationMessage').className = 'notification-<?php echo $notification_type; ?>';
    
    // Auto-redirect on success
    <?php if ($notification_type === 'success'): ?>
        setTimeout(function() {
            window.location.href = 'reports.php';
        }, 2000);
    <?php endif; ?>
<?php endif; ?>
</script>