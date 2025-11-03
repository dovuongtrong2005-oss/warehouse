<?php
require 'includes/config.php';
redirectIfNotLoggedIn();

// Fetch dashboard data
// 1. Total products in stock
$total_products = $conn->query("SELECT COUNT(*) FROM Product")->fetch_row()[0] ?? 0;
$total_stock_quantity = $conn->query("SELECT SUM(stock_quantity) FROM Product")->fetch_row()[0] ?? 0;

// 2. Pending export orders
$pending_export_orders = $conn->query("SELECT COUNT(*) FROM ExportOrder WHERE status = 'pending'")->fetch_row()[0] ?? 0;

// 3. Pending import orders
$pending_import_orders = $conn->query("SELECT COUNT(*) FROM ImportOrder WHERE status = 'pending'")->fetch_row()[0] ?? 0;

// 4. Low stock products (stock quantity < 10)
$low_stock_query = $conn->query("SELECT name, stock_quantity FROM Product WHERE stock_quantity < 10 AND stock_quantity > 0 ORDER BY stock_quantity ASC LIMIT 5");
$low_stock_products = [];
while ($row = $low_stock_query->fetch_assoc()) {
    $low_stock_products[] = $row;
}

// 5. Total agents
$total_agents = $conn->query("SELECT COUNT(*) FROM Agent")->fetch_row()[0] ?? 0;
?>

<?php include 'includes/header.php'; ?>

<div class="container">
    <!-- Welcome Message -->
    <div class="text-center welcome-section">
        <div class="welcome-frame">
            <h3>Chào mừng đến với hệ thống quản lý kho</h3>
            <div class="welcome-icon">💖</div>
            <h3>Chúc bạn có một ngày làm việc vui vẻ!</h3>
        </div>
    </div>

    <!-- Dashboard Metrics -->
    <div class="dashboard-metrics">
        <div class="metric-card products">
            <div class="metric-icon">📦</div>
            <h4>Tổng sản phẩm trong kho</h4>
            <p class="metric-value"><?php echo $total_products; ?> loại</p>
            <p class="metric-subvalue">Tổng số lượng: <?php echo $total_stock_quantity; ?> đơn vị</p>
        </div>
        <div class="metric-card export-orders">
            <div class="metric-icon">🚚</div>
            <h4>Phiếu xuất cần xác nhận</h4>
            <p class="metric-value"><?php echo $pending_export_orders; ?> phiếu</p>
        </div>
        <div class="metric-card import-orders">
            <div class="metric-icon">📥</div>
            <h4>Phiếu nhập cần xác nhận</h4>
            <p class="metric-value"><?php echo $pending_import_orders; ?> phiếu</p>
        </div>
        <div class="metric-card agents">
            <div class="metric-icon">🤝</div>
            <h4>Tổng số đại lý</h4>
            <p class="metric-value"><?php echo $total_agents; ?> đại lý</p>
        </div>
    </div>

    <!-- Low Stock Alerts -->
    <div class="low-stock-section">
        <h4>Cảnh báo hàng tồn kho thấp</h4>
        <?php if (empty($low_stock_products)): ?>
            <p class="no-alert">Không có sản phẩm nào sắp hết hàng! 🎉</p>
        <?php else: ?>
            <table class="low-stock-table">
                <thead>
                    <tr>
                        <th>Tên sản phẩm</th>
                        <th>Số lượng tồn</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($low_stock_products as $product): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($product['name']); ?></td>
                            <td class="<?php echo ($product['stock_quantity'] < 5) ? 'critically-low' : 'moderately-low'; ?>">
                                <?php echo $product['stock_quantity']; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<style>
/* Welcome Section */
.welcome-section {
    margin-top: 20px;
    animation: fadeIn 1s ease-in-out;
}

.welcome-frame {
  background: linear-gradient(135deg, #A8C0FF, #D9E4F5);
    border-radius: 20px;
    padding: 20px;
    box-shadow: var(--shadow-md);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    border: 2px solid rgba(255, 255, 255, 0.4);
    max-width: 500px;
    width: 90%;
    margin: 0 auto;
}

.welcome-section h3 {
    color: var(--text-primary);
    font-size: 1.8em;
    font-weight: 700;
    margin: 5px 0;
    text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.2);
}

.welcome-icon {
    font-size: 2em;
    margin: 8px 0;
    color: var(--white);
    text-shadow: 0 0 8px rgba(255, 255, 255, 0.5);
}

/* Fade-in Animation */
@keyframes fadeIn {
    0% { opacity: 0; transform: translateY(20px); }
    100% { opacity: 1; transform: translateY(0); }
}

/* Dashboard Metrics */
.dashboard-metrics {
    display: flex;
    flex-wrap: wrap;
    gap: 25px;
    margin: 40px 0;
    justify-content: center;
}

.metric-card {
    background: var(--white);
    border-radius: 20px;
    box-shadow: var(--shadow-md);
    padding: 25px;
    text-align: center;
    flex: 1 1 220px;
    min-width: 220px;
    max-width: 280px;
    transition: transform 0.3s ease, box-shadow 0.3s ease;
    position: relative;
    overflow: hidden;
}

.metric-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    opacity: 0.1;
    z-index: 0;
}

.metric-card.products::before {
    background: linear-gradient(135deg, var(--primary-color), #4DD0E1);
}

.metric-card.export-orders::before {
    background: linear-gradient(135deg, #FF6F61, #FF8A65);
}

.metric-card.import-orders::before {
    background: linear-gradient(135deg, #4CAF50, #81C784);
}

.metric-card.agents::before {
    background: linear-gradient(135deg, var(--accent-color), #FFD54F);
}

.metric-card:hover {
    transform: translateY(-8px);
    box-shadow: var(--shadow-lg);
}

.metric-icon {
    font-size: 2.5em;
    margin-bottom: 10px;
    z-index: 1;
    position: relative;
}

.metric-card h4 {
    font-size: 1.3em;
    color: var(--text-primary);
    margin-bottom: 10px;
    z-index: 1;
    position: relative;
}

.metric-value {
    font-size: 1.8em;
    font-weight: 700;
    color: var(--text-primary);
    margin: 5px 0;
    z-index: 1;
    position: relative;
}

.metric-subvalue {
    font-size: 1em;
    color: var(--text-secondary);
    z-index: 1;
    position: relative;
}

/* Low Stock Section */
.low-stock-section {
    background: var(--white);
    border-radius: 20px;
    box-shadow: var(--shadow-md);
    padding: 25px;
    margin: 30px 0;
    transition: transform 0.3s ease;
}

.low-stock-section:hover {
    transform: translateY(-5px);
}

.low-stock-section h4 {
    font-size: 1.6em;
    color: var(--text-primary);
    margin-bottom: 20px;
    font-weight: 600;
}

.no-alert {
    font-size: 1.2em;
    color: var(--primary-color);
    text-align: center;
    padding: 20px;
    background: rgba(0, 196, 180, 0.05);
    border-radius: 10px;
}

.low-stock-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    border-radius: 15px;
    overflow: hidden;
    box-shadow: var(--shadow-sm);
    background: var(--white);
}

.low-stock-table th,
.low-stock-table td {
    padding: 15px;
    text-align: left;
    border-bottom: 1px solid var(--border-color);
    transition: background 0.3s ease;
}

.low-stock-table th {
    background: linear-gradient(135deg, var(--primary-color), #4DD0E1);
    color: var(--white);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.low-stock-table td {
    background: var(--white);
    color: var(--text-primary);
}

.low-stock-table tr:nth-child(even) td {
    background: linear-gradient(90deg, rgba(0, 196, 180, 0.05), rgba(244, 208, 63, 0.05));
}

.low-stock-table tr:hover td {
    background: linear-gradient(90deg, rgba(0, 196, 180, 0.15), rgba(244, 208, 63, 0.15));
}

/* Low Stock Color Coding */
.critically-low {
    color: #FF4136;
    font-weight: bold;
    background: rgba(255, 65, 54, 0.1);
    border-radius: 5px;
    padding: 5px 10px;
    display: inline-block;
}

.moderately-low {
    color: #FF851B;
    font-weight: bold;
    background: rgba(255, 133, 27, 0.1);
    border-radius: 5px;
    padding: 5px 10px;
    display: inline-block;
}

/* Responsive */
@media (max-width: 768px) {
    .dashboard-metrics {
        flex-direction: column;
        align-items: center;
    }

    .metric-card {
        max-width: 100%;
    }

    .welcome-section h3 {
        font-size: 1.6em;
    }

    .welcome-icon {
        font-size: 2em;
    }

    .welcome-frame {
        padding: 5px;
        max-width: 90%;
    }

    .low-stock-section h4 {
        font-size: 1.4em;
    }

    .low-stock-table {
        font-size: 0.9em;
    }

    .low-stock-table th,
    .low-stock-table td {
        padding: 10px;
    }
}
</style>

</body>
</html>