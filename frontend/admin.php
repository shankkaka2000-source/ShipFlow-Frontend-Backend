<?php
require_once __DIR__ . '/../backend/bootstrap.php';
require_once __DIR__ . '/layout.php';
// Kiểm tra cài đặt, phiên đăng nhập và phiên bản cấu trúc dữ liệu trước khi dựng giao diện admin.
if (!installed()) { header('Location: setup.php'); exit; }
$user = current_user();
if (!$user) { header('Location: login.php'); exit; }
if (!schema_ready()) { header('Location: upgrade.php'); exit; }

// Danh sách trang cố định; không include file do người dùng tùy ý truyền lên.
$pages = [
    'dashboard' => 'Tổng quan',
    'orders' => 'Đơn hàng',
    'shippers' => 'Người vận chuyển',
    'assignments' => 'Phân công giao hàng',
    'history' => 'Lịch sử hoạt động',
    'reports' => 'Báo cáo',
    'users' => 'Tài khoản admin',
];
// Đọc mục cần mở từ URL. Tên mục ngoài danh sách sẽ trở về trang Tổng quan.
$page = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'dashboard';
if (!isset($pages[$page])) $page = 'dashboard';
$title = $pages[$page] . ' · ShipFlow';
$scripts = ['assets/admin.js'];
?>
<!doctype html>
<html lang="vi">
<?php render_head($title ?? null); ?>
<body class="site-page" data-page="<?= e($page) ?>">
<a class="sr-only sr-only-focusable" href="#main-content">Đến nội dung chính</a>
<!-- 1. Navbar Bootstrap; thu gọn trên điện thoại bằng collapse. -->
<nav class="navbar navbar-expand-md navbar-dark site-admin-navbar">
    <a class="navbar-brand font-weight-bold" href="admin.php">ShipFlow</a>
    <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#admin-navbar" aria-controls="admin-navbar" aria-expanded="false" aria-label="Mở menu">
        <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="admin-navbar">
        <a class="nav-link text-light" href="index.php">Trang khách hàng</a>
        <div class="ml-auto d-flex align-items-center flex-wrap">
            <span class="text-light mr-3 my-2"><?= e($user['full_name']) ?> · Admin</span>
            <button class="btn btn-outline-light btn-sm mr-2 my-1" data-action="password">Đổi mật khẩu</button>
            <button class="btn btn-light btn-sm my-1" data-action="logout">Đăng xuất</button>
        </div>
    </div>
</nav>
<!-- 2. Grid 12 cột: menu 2/3 cột và nội dung 10/9 cột. -->
<div class="container-fluid py-4">
    <div class="row">
        <aside class="col-md-3 col-xl-2 mb-4">
            <nav class="list-group" aria-label="Chức năng quản trị">
                <?php foreach ($pages as $key => $label): ?>
                <a class="list-group-item list-group-item-action <?= $page === $key ? 'active' : '' ?>" href="admin.php?page=<?= e($key) ?>" <?= $page === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>
        </aside>
        <main class="col-md-9 col-xl-10" id="main-content">
            <div class="d-flex justify-content-between align-items-start flex-wrap mb-3">
                <div><h1 class="h3"><?= e($pages[$page]) ?></h1><p class="small text-muted" id="today-label"></p></div>
                <div class="mb-2">
                    <button class="btn btn-outline-secondary mr-1 mb-1" data-action="refresh">Làm mới</button>
                    <?php if (in_array($page, ['orders', 'shippers', 'users'], true)): ?>
                    <button class="btn btn-primary mb-1" data-action="create"><?= $page === 'orders' ? 'Tạo đơn hàng' : ($page === 'shippers' ? 'Thêm người vận chuyển' : 'Thêm admin') ?></button>
                    <?php endif; ?>
                </div>
            </div>
            <div id="toasts" aria-live="polite"></div>
            <!-- 3. JavaScript tải dữ liệu PHP qua AJAX rồi hiển thị vào vùng này. -->
            <div id="page-content" aria-live="polite"><p>Đang tải dữ liệu…</p></div>
        </main>
    </div>
</div>
<?php render_modal(); ?>
<?php render_footer($scripts ?? []); ?>
</body>
</html>
