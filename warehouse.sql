-- Tạo CSDL
CREATE DATABASE IF NOT EXISTS warehouse;
USE warehouse;

-- Bảng Account
CREATE TABLE Account (
    account_id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL, -- Hashed password
    email VARCHAR(100) NOT NULL,
    role ENUM('admin', 'staff') NOT NULL DEFAULT 'staff',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT unique_account_email UNIQUE (email)
);

-- Bảng Agent
CREATE TABLE Agent (
    agent_id INT PRIMARY KEY AUTO_INCREMENT,
    agent_code VARCHAR(20) UNIQUE NOT NULL,
    name VARCHAR(100) NOT NULL,
    address VARCHAR(255),
    phone VARCHAR(20),
    email VARCHAR(100),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT unique_agent_name UNIQUE (name),
    CONSTRAINT unique_agent_address UNIQUE (address),
    CONSTRAINT unique_agent_phone UNIQUE (phone),
    CONSTRAINT unique_agent_email UNIQUE (email)
);

-- Bảng Product
CREATE TABLE Product (
    product_id INT PRIMARY KEY AUTO_INCREMENT,
    product_code VARCHAR(20) UNIQUE NOT NULL,
    name VARCHAR(100) NOT NULL,
    type VARCHAR(50) NOT NULL,
    size VARCHAR(50),
    unit VARCHAR(20) NOT NULL,
    price_per_unit DECIMAL(15,2) NOT NULL,
    stock_quantity INT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT unique_product_name UNIQUE (name)
);

-- Bảng ImportOrder
CREATE TABLE ImportOrder (
    import_order_id INT PRIMARY KEY AUTO_INCREMENT,
    order_code VARCHAR(20) UNIQUE NOT NULL,
    import_date DATE NOT NULL,
    agent_id INT NOT NULL,
    total_amount DECIMAL(15,2) NOT NULL,
    status ENUM('pending', 'completed') NOT NULL DEFAULT 'pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (agent_id) REFERENCES Agent(agent_id) ON DELETE RESTRICT
);

-- Bảng ImportOrderDetail
CREATE TABLE ImportOrderDetail (
    import_order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(15,2) NOT NULL,
    PRIMARY KEY (import_order_id, product_id),
    FOREIGN KEY (import_order_id) REFERENCES ImportOrder(import_order_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES Product(product_id) ON DELETE RESTRICT
);

-- Bảng ExportOrder
CREATE TABLE ExportOrder (
    export_order_id INT PRIMARY KEY AUTO_INCREMENT,
    order_code VARCHAR(20) UNIQUE NOT NULL,
    export_date DATE NOT NULL,
    agent_id INT NOT NULL,
    total_amount DECIMAL(15,2) NOT NULL,
    status ENUM('pending', 'completed') NOT NULL DEFAULT 'pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (agent_id) REFERENCES Agent(agent_id) ON DELETE RESTRICT
);

-- Bảng ExportOrderDetail
CREATE TABLE ExportOrderDetail (
    export_order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(15,2) NOT NULL,
    PRIMARY KEY (export_order_id, product_id),
    FOREIGN KEY (export_order_id) REFERENCES ExportOrder(export_order_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES Product(product_id) ON DELETE RESTRICT
);

-- Bảng ActivityLog
CREATE TABLE ActivityLog (
    log_id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    action_type ENUM('create', 'update', 'delete', 'login', 'logout') NOT NULL,
    description TEXT NOT NULL,
    action_time DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (account_id) REFERENCES Account(account_id) ON DELETE CASCADE
);

-- Bảng Report
CREATE TABLE Report (
    report_id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(100) NOT NULL,
    month_year VARCHAR(7) NOT NULL,
    total_import DECIMAL(15,2) DEFAULT 0,
    total_export DECIMAL(15,2) DEFAULT 0,
    total_stock INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT unique_month_year UNIQUE (month_year)
);

-- Index
CREATE INDEX idx_import_order_code ON ImportOrder(order_code);
CREATE INDEX idx_export_order_code ON ExportOrder(order_code);
CREATE INDEX idx_agent_code ON Agent(agent_code);
CREATE INDEX idx_product_code ON Product(product_code);
CREATE INDEX idx_report_month_year ON Report(month_year);

-- Thêm dữ liệu vào Account
INSERT INTO Account (username, password, email, role) VALUES
('admin1', 'hashed_pwd_admin1', 'admin1@example.com', 'admin'),
('staff1', 'hashed_pwd_staff1', 'staff1@example.com', 'staff'),
('staff2', 'hashed_pwd_staff2', 'staff2@example.com', 'staff');

-- Thêm dữ liệu vào Agent
INSERT INTO Agent (agent_code, name, address, phone, email) VALUES
('DL001', 'Đại lý Kim Khí Long An', '123 KCN Long Hậu, Long An', '0909123456', 'longan@daily.com'),
('DL002', 'Đại lý Thép Miền Tây', '456 QL1A, Tiền Giang', '0911222333', 'mientay@daily.com');

-- Thêm dữ liệu vào Product
INSERT INTO Product (product_code, name, type, size, unit, price_per_unit, stock_quantity) VALUES
('SP001', 'Thép cuộn phi 6', 'Thép cuộn', '6mm', 'Tấn', 15500000.00, 20),
('SP002', 'Thép ống 114', 'Thép ống', '114mm', 'Mét', 220000.00, 300),
('SP003', 'Nhôm tấm 3mm', 'Hợp kim nhôm', '3mm', 'Tấm', 1800000.00, 100);

-- Thêm dữ liệu vào ImportOrder
INSERT INTO ImportOrder (order_code, import_date, agent_id, total_amount, status) VALUES
('NH001', '2025-05-10', 1, 310000000.00, 'completed'),
('NH002', '2025-05-11', 2, 50000000.00, 'pending');

-- Thêm dữ liệu vào ImportOrderDetail
INSERT INTO ImportOrderDetail (import_order_id, product_id, quantity, unit_price) VALUES
(1, 1, 10, 15500000.00),
(1, 2, 100, 220000.00),
(2, 3, 20, 1800000.00);

-- Thêm dữ liệu vào ExportOrder
INSERT INTO ExportOrder (order_code, export_date, agent_id, total_amount, status) VALUES
('XH001', '2025-05-12', 1, 120000000.00, 'completed'),
('XH002', '2025-05-13', 2, 36000000.00, 'pending');

-- Thêm dữ liệu vào ExportOrderDetail
INSERT INTO ExportOrderDetail (export_order_id, product_id, quantity, unit_price) VALUES
(1, 1, 5, 16000000.00),
(1, 2, 50, 230000.00),
(2, 3, 10, 1900000.00);

-- Thêm dữ liệu vào ActivityLog
INSERT INTO ActivityLog (account_id, action_type, description) VALUES
(1, 'login', 'Admin đăng nhập hệ thống'),
(1, 'create', 'Tạo đơn nhập kho NH001'),
(2, 'update', 'Cập nhật số lượng tồn kho sản phẩm SP001');

-- Thêm dữ liệu vào Report
INSERT INTO Report (title, month_year, total_import, total_export, total_stock) VALUES
('Báo cáo tháng 04/2025', '2025-04', 200000000.00, 80000000.00, 150),
('Báo cáo tháng 05/2025', '2025-05', 360000000.00, 156000000.00, 170);
