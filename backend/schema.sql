-- ShipFlow v2: Khách hàng (không đăng nhập) và Admin. 5 bảng + 2 view.
-- Lưu tên đăng nhập, mã băm mật khẩu và trạng thái hoạt động của từng admin.
CREATE TABLE IF NOT EXISTS admin_users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(50) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(100) NOT NULL,
  role ENUM('admin') NOT NULL DEFAULT 'admin',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admin_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- status = inactive: ngung phan cong moi, van giu du lieu va lich su cu.
-- max_active_orders: gioi han do ung dung kiem tra trong transaction.
CREATE TABLE IF NOT EXISTS shippers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  shipper_code VARCHAR(20) NOT NULL,
  full_name VARCHAR(100) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  email VARCHAR(150) NULL,
  vehicle_type ENUM('motorbike', 'car', 'van', 'bicycle') NOT NULL DEFAULT 'motorbike',
  license_plate VARCHAR(20) NULL,
  max_active_orders SMALLINT UNSIGNED NOT NULL DEFAULT 5,
  status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_shippers_code (shipper_code),
  UNIQUE KEY uq_shippers_phone (phone),
  KEY idx_shippers_status_name (status, full_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Thong tin nguoi gui/nguoi nhan nam ngay tren don, de khong phu thuoc
-- vao viec co tai khoan khach hang hay khong.
-- Luong trang thai: pending -> assigned -> delivering -> delivered/failed.
-- cancelled la don da huy; failed co the duoc gan lai neu nghiep vu cho phep.
CREATE TABLE IF NOT EXISTS orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_code VARCHAR(30) NOT NULL,
  -- Mã riêng được dùng cùng mã đơn để tra cứu từ trang khách.
  tracking_token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  sender_name VARCHAR(100) NOT NULL,
  sender_phone VARCHAR(20) NOT NULL,
  pickup_address VARCHAR(255) NOT NULL,
  recipient_name VARCHAR(100) NOT NULL,
  recipient_phone VARCHAR(20) NOT NULL,
  delivery_address VARCHAR(255) NOT NULL,
  package_description VARCHAR(255) NULL,
  delivery_note TEXT NULL,
  cod_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  shipping_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  status ENUM('pending', 'assigned', 'delivering', 'delivered', 'failed', 'cancelled')
    NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_code (order_code),
  UNIQUE KEY uq_orders_tracking (tracking_token),
  KEY idx_orders_status_created (status, created_at),
  KEY idx_orders_recipient_phone (recipient_phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mot don chi co MOT dong phan cong hien tai (UNIQUE order_id).
-- Khi doi shipper: UPDATE dong nay, INSERT mot dong vao delivery_events.
-- Khong xoa shipper/don/admin da duoc tham chieu; dung inactive/cancelled.
CREATE TABLE IF NOT EXISTS assignments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  shipper_id INT UNSIGNED NOT NULL,
  assigned_by INT UNSIGNED NOT NULL,
  assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_assignments_order (order_id),
  KEY idx_assignments_shipper (shipper_id),
  KEY idx_assignments_admin (assigned_by),
  CONSTRAINT fk_assignments_order FOREIGN KEY (order_id)
    REFERENCES orders(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_assignments_shipper FOREIGN KEY (shipper_id)
    REFERENCES shippers(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_assignments_admin FOREIGN KEY (assigned_by)
    REFERENCES admin_users(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nhat ky trang thai va phan cong; mot lan thay doi = mot dong.
-- old_shipper_id/new_shipper_id co the NULL (vi du: phan cong lan dau).
CREATE TABLE IF NOT EXISTS delivery_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  event_type ENUM('assigned', 'reassigned', 'delivering', 'delivered',
                  'failed', 'cancelled', 'reopened') NOT NULL,
  old_status ENUM('pending', 'assigned', 'delivering', 'delivered', 'failed', 'cancelled') NULL,
  new_status ENUM('pending', 'assigned', 'delivering', 'delivered', 'failed', 'cancelled') NOT NULL,
  old_shipper_id INT UNSIGNED NULL,
  new_shipper_id INT UNSIGNED NULL,
  changed_by INT UNSIGNED NOT NULL,
  note VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_events_order_time (order_id, created_at),
  KEY idx_events_old_shipper (old_shipper_id),
  KEY idx_events_new_shipper (new_shipper_id),
  KEY idx_events_actor (changed_by),
  CONSTRAINT fk_events_order FOREIGN KEY (order_id)
    REFERENCES orders(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_events_old_shipper FOREIGN KEY (old_shipper_id)
    REFERENCES shippers(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_events_new_shipper FOREIGN KEY (new_shipper_id)
    REFERENCES shippers(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_events_actor FOREIGN KEY (changed_by)
    REFERENCES admin_users(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Danh sach don + nguoi giao hien tai cho bang quan ly / AJAX.
-- View lấy đơn cùng người giao hiện tại. LEFT JOIN giữ cả các đơn chưa phân công.
CREATE OR REPLACE VIEW v_order_overview AS
SELECT o.id, o.order_code, o.tracking_token, o.sender_name, o.sender_phone,
       o.pickup_address, o.recipient_name, o.recipient_phone,
       o.delivery_address, o.package_description, o.delivery_note,
       o.cod_amount, o.shipping_fee, o.status, o.created_at, o.updated_at,
       a.id AS assignment_id, a.assigned_at, a.started_at, a.finished_at,
       s.id AS shipper_id, s.shipper_code, s.full_name AS shipper_name,
       s.phone AS shipper_phone
FROM orders AS o
LEFT JOIN assignments AS a ON a.order_id = o.id
LEFT JOIN shippers AS s ON s.id = a.shipper_id;

-- So don dang lam cua shipper: KHONG luu cot busy de tranh lech du lieu.
CREATE OR REPLACE VIEW v_shipper_workload AS
SELECT s.id, s.shipper_code, s.full_name, s.phone, s.status,
       s.max_active_orders,
       COUNT(CASE WHEN o.status IN ('assigned', 'delivering') THEN 1 END)
         AS active_order_count
FROM shippers AS s
LEFT JOIN assignments AS a ON a.shipper_id = s.id
LEFT JOIN orders AS o ON o.id = a.order_id
GROUP BY s.id, s.shipper_code, s.full_name, s.phone, s.status, s.max_active_orders;

