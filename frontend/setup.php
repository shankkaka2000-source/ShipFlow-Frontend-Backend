<?php
require_once __DIR__ . '/../backend/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../backend/services.php';

$error = ''; $success = false; $seeded = false;
$ready = version_compare(PHP_VERSION, '8.0.0', '>=') && extension_loaded('pdo_mysql');
$already = $ready && installed();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$already) {
    $lock = null;
    try {
        csrf_check($_POST);
        if (!$ready) throw new AppError('Cần PHP 8.0 trở lên và extension pdo_mysql.');
        $username = text_field($_POST, 'username', 'tên đăng nhập', 50);
        if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) throw new AppError('Tên đăng nhập: 3–50 ký tự chữ, số, _, . hoặc -.');
        $fullName = text_field($_POST, 'full_name', 'họ tên', 100);
        $password = password_field($_POST);
        if ($password !== ($_POST['confirm_password'] ?? '')) throw new AppError('Hai mật khẩu chưa khớp.');
        // Khóa bước cài đặt để hai yêu cầu đồng thời không cùng tạo tài khoản đầu tiên.
        $lock = fopen(__DIR__ . '/../backend/storage/install.lock', 'c+');
        if (!$lock || !flock($lock, LOCK_EX)) throw new AppError('Không ghi được thư mục storage.');
        if (installed()) throw new AppError('Hệ thống đã có tài khoản. Vui lòng đăng nhập.');
        $server = db(true);
        $server->exec('CREATE DATABASE IF NOT EXISTS '.$config['db']['name'].' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $sql = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/../backend/schema.sql'));
        foreach (explode(';', $sql) as $statement) {
            // Bảng v1 có thể đã tồn tại nhưng chưa có admin/tracking_token.
            // Tạo view sau khi migrate_v2() đã thêm các cột còn thiếu.
            if (trim($statement) !== '' && !preg_match('/^\s*CREATE OR REPLACE VIEW/i', $statement)) db()->exec(trim($statement));
        }
        migrate_v2();
        // Tạo admin đầu tiên và thêm dữ liệu mẫu nếu được chọn. Mật khẩu được băm trước khi lưu.
        $seeded = transaction(function () use ($username, $fullName, $password) {
            query('INSERT INTO admin_users(username,password_hash,full_name,role) VALUES(?,?,?,?)',
                [$username,password_hash($password,PASSWORD_DEFAULT),$fullName,'admin']);
            $id = (int)db()->lastInsertId();
            return !empty($_POST['demo']) ? seed_demo($id) : false;
        });
        fwrite($lock, 'Installed '.date(DATE_ATOM));
        $success = true; $already = true;
    } catch (AppError $ex) {
        $error = $ex->getMessage();
    } catch (Throwable $ex) {
        error_log((string)$ex);
        $error = 'Không kết nối hoặc khởi tạo được MySQL. Kiểm tra MySQL đã chạy và backend/config.php (host, port, user, pass, name). Chi tiết trong storage/php-error.log.';
    } finally {
        if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
    }
}
?>
<!doctype html>
<html lang="vi">
<?php $title = 'Cài đặt ShipFlow'; render_head($title ?? null); ?>
<body>
<main class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8 col-xl-6">
            <section class="card shadow-sm">
                <div class="card-header bg-primary text-white"><h1 class="h4 mb-0">Khởi tạo ShipFlow</h1></div>
                <div class="card-body">
                    <p>Tạo cơ sở dữ liệu và tài khoản admin đầu tiên.</p>
                    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
                    <?php if ($already): ?>
                        <div class="alert alert-success"><?= $success ? 'Cài đặt hoàn tất. ' . ($seeded ? 'Đã thêm dữ liệu mẫu.' : 'Dữ liệu hiện có được giữ nguyên.') : 'Hệ thống đã được cài đặt. Không thể tạo thêm quản trị viên bằng trang này.' ?></div>
                        <a class="btn btn-primary btn-block" href="login.php">Đến trang đăng nhập</a>
                    <?php else: ?>
                        <div class="alert alert-info small"><?= version_compare(PHP_VERSION, '8.0.0', '>=') ? '✓' : '✗' ?> PHP <?= e(PHP_VERSION) ?> · <?= extension_loaded('pdo_mysql') ? '✓' : '✗' ?> PDO MySQL · UTF-8 / InnoDB</div>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <div class="form-group"><label for="full-name">Họ tên admin</label><input class="form-control" id="full-name" name="full_name" required maxlength="100" value="<?= e($_POST['full_name'] ?? '') ?>"></div>
                            <div class="form-group"><label for="username">Tên đăng nhập</label><input class="form-control" id="username" name="username" required pattern="[a-zA-Z0-9_.-]{3,50}" value="<?= e($_POST['username'] ?? 'admin') ?>" autocomplete="username"></div>
                            <div class="form-row">
                                <div class="form-group col-md-6"><label for="password">Mật khẩu</label><input class="form-control" id="password" type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password"></div>
                                <div class="form-group col-md-6"><label for="confirm-password">Nhập lại mật khẩu</label><input class="form-control" id="confirm-password" type="password" name="confirm_password" minlength="8" maxlength="72" required autocomplete="new-password"></div>
                            </div>
                            <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="demo" name="demo" value="1" checked><label class="form-check-label font-weight-normal" for="demo">Thêm 6 shipper và 14 đơn mẫu nếu database trống</label></div>
                            <button class="btn btn-primary btn-block" type="submit" <?= !$ready ? 'disabled' : '' ?>>Khởi tạo hệ thống</button>
                        </form>
                        <p class="small text-muted mt-3 mb-0">Database: <?= e($config['db']['name']) ?>. Sửa kết nối ở backend/config.php; cổng MySQL máy bạn là 3308.</p>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>
<?php render_footer($scripts ?? []); ?>
</body>
</html>
