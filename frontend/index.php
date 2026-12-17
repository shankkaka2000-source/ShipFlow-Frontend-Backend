<?php
require_once __DIR__ . '/../backend/bootstrap.php';
require_once __DIR__ . '/layout.php';
$title = 'Tra cứu giao hàng · ShipFlow';
// Chỉ nạp JavaScript tra cứu cho trang khách. Script dùng chung được nạp từ chân trang.
$scripts = ['assets/tracking.js'];
?>
<!doctype html>
<html lang="vi">
<?php render_head($title ?? null); ?>
<body class="site-page">
<nav class="navbar navbar-expand-sm navbar-light site-navbar" aria-label="Điều hướng chính">
    <div class="container">
        <a class="navbar-brand site-brand" href="index.php">
            <img src="assets/shipflow-mark.svg" width="36" height="36" alt=""> ShipFlow
        </a>
        <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#customer-navbar" aria-controls="customer-navbar" aria-expanded="false" aria-label="Mở menu"><span class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="customer-navbar">
            <ul class="navbar-nav align-items-sm-center ml-auto">
                <li class="nav-item"><a class="nav-link" href="#guide">Hướng dẫn</a></li>
                <li class="nav-item ml-sm-3"><a class="btn btn-outline-primary site-nav-button" href="login.php">Đăng nhập quản trị</a></li>
            </ul>
        </div>
    </div>
</nav>
<main class="container site-main">
    <!-- Bootstrap chia hai cột trên máy tính và xếp dọc trên màn hình nhỏ. -->
    <div class="row no-gutters site-panel mb-4">
        <div class="col-lg-6 site-intro">
            <p class="site-eyebrow">Theo dõi giao hàng</p>
            <h1>Đơn hàng của bạn<br class="d-none d-sm-inline"> đang ở đâu?</h1>
            <p class="site-intro-text">Xem trạng thái hiện tại và các mốc giao hàng bằng mã được cung cấp cùng đơn.</p>
            <img class="site-route" src="assets/delivery-route.svg" width="500" height="178" alt="">
        </div>
        <div class="col-lg-6 d-flex align-items-center">
            <section class="site-form w-100" id="tra-cuu" aria-labelledby="tracking-heading">
                <h2 class="site-form-title" id="tracking-heading">Tra cứu đơn hàng</h2>
                <p class="site-form-description">Điền hai mã bên dưới để xem hành trình đơn.</p>
                <form id="tracking-form">
                    <div class="form-group">
                        <label for="order-code">Mã đơn hàng</label>
                        <input class="form-control" id="order-code" name="order_code" required maxlength="30" placeholder="Ví dụ: DH0001" autocomplete="off" spellcheck="false">
                    </div>
                    <div class="form-group">
                        <label for="tracking-token">Mã tra cứu riêng</label>
                        <input class="form-control" id="tracking-token" name="tracking_token" required minlength="32" maxlength="32" pattern="[a-fA-F0-9]{32}" placeholder="32 ký tự được cung cấp cùng đơn" autocomplete="off" spellcheck="false" aria-describedby="tracking-help">
                        <small id="tracking-help" class="form-text text-muted">Liên hệ người gửi hoặc đơn vị giao hàng nếu bạn chưa có mã.</small>
                    </div>
                    <div id="tracking-error" class="alert alert-danger" role="alert" hidden></div>
                    <button class="btn btn-primary btn-block site-submit" type="submit">Tra cứu ngay</button>
                </form>
            </section>
        </div>
    </div>
    <section id="tracking-result" class="card site-result mb-4" aria-live="polite" tabindex="-1" hidden></section>
    <section class="site-guide" id="guide" aria-labelledby="guide-heading">
        <h2 class="h4 font-weight-bold mb-2" id="guide-heading">Hướng dẫn tra cứu</h2>
        <p class="site-form-description mb-4">Bạn có thể tra cứu mà không cần tài khoản.</p>
        <ol class="row list-unstyled mb-0">
            <li class="col-md-4">
                <div class="site-step">
                    <span class="site-step-number" aria-hidden="true">01</span>
                    <div><h3 class="h6 font-weight-bold">Nhận mã</h3><p>Hỏi người gửi hoặc đơn vị giao hàng để lấy hai mã của đơn.</p></div>
                </div>
            </li>
            <li class="col-md-4">
                <div class="site-step">
                    <span class="site-step-number" aria-hidden="true">02</span>
                    <div><h3 class="h6 font-weight-bold">Điền thông tin</h3><p>Nhập mã đơn và mã tra cứu riêng, rồi bấm Tra cứu ngay.</p></div>
                </div>
            </li>
            <li class="col-md-4">
                <div class="site-step">
                    <span class="site-step-number" aria-hidden="true">03</span>
                    <div><h3 class="h6 font-weight-bold">Xem hành trình</h3><p>Kiểm tra trạng thái và thời điểm của từng mốc giao hàng.</p></div>
                </div>
            </li>
        </ol>
    </section>
</main>
<?php render_footer($scripts ?? []); ?>
</body>
</html>
