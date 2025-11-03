<!-- filepath: d:\xampp\htdocs\warehouse\activity_log.php -->
<?php
require 'includes/config.php';
redirectIfNotLoggedIn();

// Lấy danh sách nhật ký hoạt động
$logs = $conn->query("SELECT ActivityLog.*, Account.username FROM ActivityLog JOIN Account ON ActivityLog.account_id = Account.account_id ORDER BY action_time DESC");
?>
<?php include 'includes/header.php'; ?>
<div class="container">
    <h3>Nhật ký hoạt động</h3>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Tài khoản</th>
                <th>Thời gian</th>
                <th>Loại hành động</th>
                <th>Mô tả</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = $logs->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo $row['log_id']; ?></td>
                    <td><?php echo $row['username']; ?></td>
                    <td><?php echo $row['action_time']; ?></td>
                    <td><?php echo $row['action_type']; ?></td>
                    <td><?php echo $row['description']; ?></td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>
<?php ?>