<?php
require_once __DIR__ . '/../backend/bootstrap.php';
require_once __DIR__ . '/layout.php';

if (!installed()) { header('Location: setup.php'); exit; }
$user = current_user();
if (!$user) { header('Location: login.php'); exit; }
$error = ''; $done = schema_ready();
// Chỉ chạy nâng cấp khi admin gửi biểu mẫu xác nhận và cấu trúc dữ liệu còn ở bản cũ.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$done) {
    try { csrf_check($_POST); migrate_v2(); $done = true; }
    catch (AppError $ex) { $error = $ex->getMessage(); }
    catch (Throwable $ex) { error_log((string)$ex); $error = 'Chưa nâng cấp được. Kiểm tra quyền ALTER/CREATE VIEW của MySQL và storage/php-error.log. Có thể chạy lại sau khi khắc phục.'; }
}
?>
<!doctype html>
<html lang="vi">
<?php $title = 'Nâng cấp ShipFlow'; render_head($title ?? null); ?>
<body>
<main class="container py-5">
    <div class="row justify-content-center"><div class="col-lg-7">
        <section class="card"><div class="card-header"><h1 class="h4 mb-0">Nâng cấp dữ liệu bản cũ</h1></div><div class="card-body">
            <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
            <?php if ($done): ?>
                <div class="alert alert-success">Cơ sở dữ liệu đã sẵn sàng cho khách hàng và admin.</div><a class="btn btn-primary" href="admin.php">Vào trang quản trị</a>
            <?php else: ?>
                <div class="alert alert-warning">Xuất bản sao database bằng phpMyAdmin trước khi nâng cấp. MySQL có thể tự commit từng bước thay đổi cấu trúc.</div>
                <ul><li>Thêm mã tra cứu cho đơn cũ; giữ đơn, phân công và lịch sử.</li><li>Giữ admin hiện có; khóa dispatcher cũ trước khi chuẩn hóa loại tài khoản.</li><li>Không xóa bảng/dữ liệu. Có thể chạy lại sau khi khắc phục lỗi.</li></ul>
                <form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><button class="btn btn-primary" type="submit">Nâng cấp cơ sở dữ liệu</button></form>
            <?php endif; ?>
        </div></section>
    </div></div>
</main>
<?php render_footer($scripts ?? []); ?>
</body>
</html>
