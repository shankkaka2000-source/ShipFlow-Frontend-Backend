<?php
declare(strict_types=1);
// KHỞI TẠO VÀ HÀM DÙNG CHUNG

define('SHIPFLOW', true);
$config = require __DIR__ . '/config.php';
date_default_timezone_set($config['timezone']);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/storage/php-error.log');
ini_set('session.use_strict_mode', '1');
session_name('shipflow_session');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true, 'samesite' => 'Lax',
]);
// Mở phiên để nhận diện admin và lưu mã CSRF dùng cho các biểu mẫu.
session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'");
header('Cache-Control: no-store');

class AppError extends RuntimeException {
    public int $status;
    public function __construct(string $message, int $status = 422) {
        parent::__construct($message);
        $this->status = $status;
    }
}
function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
// Mở kết nối PDO. Trình cài đặt có thể kết nối tới máy chủ MySQL trước khi chọn cơ sở dữ liệu.
function db(bool $withoutDatabase = false): PDO {
    global $config;
    static $connection = null;
    if (!$withoutDatabase && $connection instanceof PDO) return $connection;
    $c = $config['db'];
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $c['name'])) {
        throw new AppError('Tên database chỉ được chứa chữ, số và dấu gạch dưới.', 500);
    }
    $dsn = 'mysql:host=' . $c['host'] . ';port=' . $c['port'] .
        ($withoutDatabase ? '' : ';dbname=' . $c['name']) . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
    if (!$withoutDatabase) $connection = $pdo;
    return $pdo;
}
// Truyền giá trị qua tham số của câu SQL để tách dữ liệu nhập khỏi cú pháp truy vấn.
function query(string $sql, array $params = []): PDOStatement {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}
function row(string $sql, array $params = []): ?array {
    $result = query($sql, $params)->fetch();
    return $result === false ? null : $result;
}
function scalar(string $sql, array $params = []) {
    return query($sql, $params)->fetchColumn();
}
function installed(): bool {
    try { return (int)scalar('SELECT COUNT(*) FROM admin_users') > 0; }
    catch (Throwable $ex) { return false; }
}
// Trả cùng một cấu trúc JSON cho JavaScript, kèm mã HTTP thể hiện kết quả.
function json_response($data = null, string $message = 'Thành công', int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => $status < 400, 'message' => $message, 'data' => $data],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function input(): array {
    $content = $_SERVER['CONTENT_TYPE'] ?? '';
    if (strpos($content, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if (strlen($raw) > 32768) throw new AppError('Dữ liệu gửi quá lớn.');
        $data = json_decode($raw, true);
        if (!is_array($data)) throw new AppError('JSON không hợp lệ.');
        return $data;
    }
    return $_POST;
}
// So sánh mã gửi từ trình duyệt với mã lưu trong phiên để kiểm tra nguồn gửi biểu mẫu.
function csrf_check(?array $data = null): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($data['csrf'] ?? '');
    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        throw new AppError('Phiên biểu mẫu hết hạn. Hãy tải lại trang.', 419);
    }
}
// Lấy admin theo ID trong phiên, kiểm tra thời gian hoạt động và trạng thái tài khoản.
function current_user(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    if (time() - (int)($_SESSION['last_seen'] ?? 0) > 7200) {
        unset($_SESSION['user_id']);
        return null;
    }
    $u = row('SELECT id,username,full_name,role,is_active FROM admin_users WHERE id=?',
        [$_SESSION['user_id']]);
    if (!$u || !$u['is_active'] || $u['role'] !== 'admin') {
        unset($_SESSION['user_id']);
        return null;
    }
    $_SESSION['last_seen'] = time();
    return $u;
}
function require_user(bool $admin = false): array {
    $u = current_user();
    if (!$u) throw new AppError('Vui lòng đăng nhập lại.', 401);
    if ($admin && $u['role'] !== 'admin') throw new AppError('Chỉ quản trị viên được sử dụng chức năng này.', 403);
    return $u;
}
function text_field(array $data, string $key, string $label, int $max, bool $required = true): ?string {
    $v = $data[$key] ?? '';
    if (!is_string($v) && !is_numeric($v)) throw new AppError($label . ' không hợp lệ.');
    $v = trim((string)$v);
    if ($required && $v === '') throw new AppError('Vui lòng nhập ' . $label . '.');
    // Đếm ký tự Unicode cả khi máy chưa bật mbstring (tên/địa chỉ tiếng Việt).
    $length = preg_match_all('/./us', $v);
    if ($length === false) throw new AppError($label . ' phải là văn bản UTF-8 hợp lệ.');
    if ($length > $max) throw new AppError($label . ' tối đa ' . $max . ' ký tự.');
    return $v === '' ? null : $v;
}
function id_field($value): int {
    if (!is_scalar($value) || !preg_match('/^[1-9][0-9]{0,9}$/', (string)$value)) {
        throw new AppError('Mã định danh không hợp lệ.');
    }
    return (int)$value;
}
function enum_field($value, array $allowed, string $label): string {
    if (!is_string($value) || !in_array($value, $allowed, true)) throw new AppError($label . ' không hợp lệ.');
    return $value;
}
function phone_field(array $data, string $key, string $label): string {
    $v = text_field($data, $key, $label, 20);
    $v = preg_replace('/[\s().-]/', '', $v);
    if (!preg_match('/^\+?[0-9]{9,15}$/', $v)) throw new AppError($label . ' phải có 9–15 chữ số.');
    return $v;
}
function money_field(array $data, string $key): string {
    $v = $data[$key] ?? '0';
    if (!is_scalar($v) || !preg_match('/^\d{1,10}(\.\d{1,2})?$/', (string)$v)) {
        throw new AppError('Số tiền phải không âm, tối đa 10 chữ số và 2 số thập phân.');
    }
    return (string)$v;
}
function password_field(array $data, string $key = 'password'): string {
    $p = $data[$key] ?? '';
    if (!is_string($p) || strlen($p) < 8 || strlen($p) > 72) {
        throw new AppError('Mật khẩu phải dài từ 8 đến 72 byte.');
    }
    return $p;
}
function pagination(): array {
    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1;
    $size = filter_var($_GET['per_page'] ?? 10, FILTER_VALIDATE_INT) ?: 10;
    return [max(1, min($page, 100000)), max(5, min($size, 100))];
}
// Đếm số bản ghi phù hợp rồi chỉ lấy các dòng thuộc trang cần hiển thị.
function page_result(string $select, string $from, array $params, string $order): array {
    [$page, $size] = pagination();
    $total = (int)scalar('SELECT COUNT(*) ' . $from, $params);
    $pages = max(1, (int)ceil($total / $size));
    $page = min($page, $pages);
    $offset = ($page - 1) * $size;
    $items = query('SELECT ' . $select . ' ' . $from . ' ORDER BY ' . $order .
        ' LIMIT ' . $size . ' OFFSET ' . $offset, $params)->fetchAll();
    return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $size];
}
// Ghi cả nhóm thao tác khi thành công. Nếu một bước lỗi, hoàn tác các thay đổi trong nhóm.
function transaction(callable $fn) {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}
function search_term(): string {
    return text_field($_GET, 'q', 'từ khóa', 100, false) ?? '';
}



// KIỂM TRA VÀ NÂNG CẤP CƠ SỞ DỮ LIỆU

// Kiểm tra các dấu hiệu của cấu trúc v2 trước khi cho sử dụng khu vực quản trị.
function schema_ready(): bool {
    try {
        query('SELECT tracking_token FROM v_order_overview LIMIT 0');
        $role = row("SHOW COLUMNS FROM admin_users LIKE 'role'");
        return $role && $role['Type'] === "enum('admin')";
    } catch (Throwable $ex) { return false; }
}

/** Nâng cấp idempotent từ schema v1; không DROP bảng/đơn/lịch sử. DDL tự commit trong MySQL. */
function migrate_v2(): void {
    $file = fopen(__DIR__ . '/storage/schema-upgrade.lock', 'c+');
    if (!$file || !flock($file, LOCK_EX)) throw new AppError('Không khóa được bộ nâng cấp. Kiểm tra quyền ghi storage.', 500);
    try {
        if (!row("SHOW COLUMNS FROM orders LIKE 'tracking_token'")) {
            db()->exec('ALTER TABLE orders ADD tracking_token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER order_code');
        }
        // Bổ sung mã tra cứu cho đơn cũ theo từng nhóm tối đa 100 dòng.
        do {
            $items = query("SELECT id FROM orders WHERE tracking_token IS NULL OR tracking_token='' LIMIT 100")->fetchAll();
            foreach ($items as $item) {
                query("UPDATE orders SET tracking_token=? WHERE id=? AND (tracking_token IS NULL OR tracking_token='')",
                    [bin2hex(random_bytes(16)), $item['id']]);
            }
        } while ($items);
        db()->exec('ALTER TABLE orders MODIFY tracking_token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL');
        if (!row("SHOW INDEX FROM orders WHERE Key_name='uq_orders_tracking'")) {
            db()->exec('ALTER TABLE orders ADD UNIQUE KEY uq_orders_tracking (tracking_token)');
        }
        // Tài khoản điều phối v1 bị khóa trước khi chuẩn hóa vai; không tự cấp quyền admin đang hoạt động.
        query("UPDATE admin_users SET is_active=0 WHERE role<>'admin'");
        query("UPDATE admin_users SET role='admin' WHERE role<>'admin'");
        db()->exec("ALTER TABLE admin_users MODIFY role ENUM('admin') NOT NULL DEFAULT 'admin'");
        $schema = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/schema.sql'));
        foreach (explode(';', $schema) as $statement) {
            if (preg_match('/^\s*CREATE OR REPLACE VIEW/i', $statement)) db()->exec(trim($statement));
        }
        if (!schema_ready()) throw new AppError('Nâng cấp chưa hoàn tất. Có thể chạy lại.', 500);
    } finally { flock($file, LOCK_UN); fclose($file); }
}


// ĐĂNG NHẬP VÀ ĐĂNG XUẤT

function auth_login(array $data): array {
    $username = text_field($data, 'username', 'tên đăng nhập', 50);
    $password = $data['password'] ?? '';
    if (!is_string($password) || strlen($password) > 1000) throw new AppError('Thông tin đăng nhập không hợp lệ.');
    // Đếm lần sai theo IP bằng file có khóa; không phụ thuộc cookie của trình duyệt.
    $path = __DIR__ . '/storage/login_' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'local') . '.json';
    $file = fopen($path, 'c+');
    if (!$file || !flock($file, LOCK_EX)) throw new AppError('Không thể ghi thư mục storage.', 500);
    try {
        $rate = json_decode(stream_get_contents($file), true) ?: ['count'=>0, 'until'=>time()+900];
        if ($rate['until'] < time()) $rate = ['count'=>0, 'until'=>time()+900];
        if ($rate['count'] >= 10) throw new AppError('Đăng nhập sai nhiều lần. Vui lòng thử lại sau 15 phút.', 429);
        // Tra cứu tài khoản theo tên đăng nhập và đối chiếu mật khẩu với mã băm trong MySQL.
        $u = row('SELECT * FROM admin_users WHERE username=?', [$username]);
        if (!$u || !$u['is_active'] || $u['role'] !== 'admin' || !password_verify($password, $u['password_hash'])) {
            $rate['count']++;
            rewind($file); ftruncate($file, 0); fwrite($file, json_encode($rate)); fflush($file);
            throw new AppError('Tên đăng nhập hoặc mật khẩu không đúng, hoặc tài khoản đã bị khóa.', 401);
        }
        rewind($file); ftruncate($file, 0); fwrite($file, json_encode(['count'=>0,'until'=>time()+900]));
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            query('UPDATE admin_users SET password_hash=? WHERE id=?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        }
        // Tạo ID phiên mới sau đăng nhập và lưu ID admin cho các yêu cầu tiếp theo.
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$u['id'];
        $_SESSION['last_seen'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return ['csrf' => $_SESSION['csrf']];
    } finally {
        flock($file, LOCK_UN); fclose($file);
    }
}
function auth_logout(): void {
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time()-3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    session_destroy();
}


// GIỚI HẠN TRA CỨU

// Đếm tối đa 30 yêu cầu tra cứu trong một phút cho mỗi IP. Khóa tệp khi cập nhật bộ đếm.
function tracking_rate_limit(): void {
    $path = __DIR__ . '/storage/tracking_' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'local') . '.json';
    $file = fopen($path, 'c+');
    if (!$file || !flock($file, LOCK_EX)) throw new AppError('Dịch vụ tra cứu tạm thời chưa sẵn sàng.', 503);
    try {
        $rate = json_decode(stream_get_contents($file), true);
        if (!is_array($rate) || (int)($rate['until'] ?? 0) <= time()) $rate = ['count'=>0, 'until'=>time()+60];
        if ((int)$rate['count'] >= 30) {
            header('Retry-After: '.max(1, $rate['until']-time()));
            throw new AppError('Bạn đã tra cứu nhiều lần. Vui lòng chờ khoảng một phút rồi thử lại.', 429);
        }
        $rate['count']++;
        rewind($file); ftruncate($file, 0); fwrite($file, json_encode($rate)); fflush($file);
    } finally { flock($file, LOCK_UN); fclose($file); }
}
