<?php
require_once __DIR__ . '/../backend/bootstrap.php';
require_once __DIR__ . '/layout.php';
// Chuyển sang cài đặt nếu chưa có tài khoản. Người đã đăng nhập được đưa thẳng vào khu vực quản trị.
if (!installed()) { header('Location: setup.php'); exit; }
if (current_user()) { header('Location: admin.php'); exit; }
$title = 'Đăng nhập admin · ShipFlow';
$scripts = ['assets/login.js'];
?>
<!doctype html>
<html lang="vi">
<?php render_head($title ?? null); ?>
<body class="site-page">
<nav class="navbar navbar-light site-navbar" aria-label="Điều hướng chính">
    <div class="container">
        <a class="navbar-brand site-brand" href="index.php">
            <img src="assets/shipflow-mark.svg" width="36" height="36" alt=""> ShipFlow
        </a>
        <a class="site-back" href="index.php">← Trang khách hàng</a>
    </div>
</nav>
<main class="container site-main">
    <div class="row no-gutters site-panel site-login mx-auto">
        <div class="col-md-5 site-intro d-flex flex-column justify-content-center">
            <p class="site-eyebrow">Khu vực quản trị</p>
            <p class="site-intro-title">Điều phối giao hàng</p>
            <p class="site-intro-text mb-0">Quản lý đơn hàng, phân công người vận chuyển và theo dõi tiến độ giao.</p>
            <img class="site-route d-none d-md-block" src="assets/delivery-route.svg" width="500" height="178" alt="">
        </div>
        <div class="col-md-7">
            <section class="site-form" aria-labelledby="login-heading">
                <h1 class="site-form-title" id="login-heading">Đăng nhập quản trị</h1>
                <p class="site-form-description">Dùng tài khoản quản trị đã được cấp.</p>
                <form id="login-form">
                    <div class="form-group"><label for="username">Tên đăng nhập</label><input class="form-control" id="username" name="username" required maxlength="50" autocomplete="username" autofocus></div>
                    <div class="form-group"><label for="password">Mật khẩu</label><input class="form-control" id="password" type="password" name="password" required autocomplete="current-password"></div>
                    <div id="login-error" class="alert alert-danger" role="alert" hidden></div>
                    <button class="btn btn-primary btn-block site-submit" type="submit">Đăng nhập</button>
                </form>
            </section>
        </div>
    </div>
</main>
<?php render_footer($scripts ?? []); ?>
</body>
</html>
