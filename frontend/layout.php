<?php
defined('SHIPFLOW') || exit;
// Giao diện dùng chung được gọi từ các trang PHP.
function render_head(?string $title = null): void {
?>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <!-- JavaScript đọc mã từ đây để gửi kèm các yêu cầu cần xác thực biểu mẫu. -->
    <meta name="csrf-token" content="<?= e($_SESSION['csrf']) ?>">
    <title><?= e($title ?? 'ShipFlow') ?></title>
    <link rel="icon" href="assets/shipflow-mark.svg" type="image/svg+xml">
    <!-- Bootstrap trước, CSS tùy chỉnh sau: cùng thứ tự trong ví dụ W3Schools. -->
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/style.css">
</head>

<?php
}
function render_footer(array $scripts = []): void {
?>
<footer class="site-footer mt-auto">
    <div class="container">
        <div class="row site-footer-main">
            <div class="col-md-5 mb-4 mb-md-0">
                <a class="site-brand" href="index.php">
                    <img src="assets/shipflow-mark.svg" width="32" height="32" alt=""> ShipFlow
                </a>
                <p class="site-footer-description mt-3 mb-0">Quản lý người vận chuyển, phân công giao hàng và tra cứu tiến độ đơn trong cùng một hệ thống.</p>
            </div>
            <nav class="col-12 col-sm-5 col-md-3 mb-4 mb-sm-0" aria-label="Liên kết cuối trang">
                <h2 class="site-footer-heading">Truy cập nhanh</h2>
                <ul class="list-unstyled mb-0">
                    <li><a href="index.php#tra-cuu">Tra cứu đơn hàng</a></li>
                    <li><a href="index.php#guide">Hướng dẫn tra cứu</a></li>
                    <li><a href="login.php">Khu vực quản trị</a></li>
                </ul>
            </nav>
            <div class="col-12 col-sm-7 col-md-4">
                <h2 class="site-footer-heading">Bạn chưa có mã?</h2>
                <p class="mb-0">Hỏi người gửi hoặc đơn vị giao hàng để lấy mã đơn và mã tra cứu riêng.</p>
            </div>
        </div>
        <div class="site-footer-bottom">
            <span>© <?= date('Y') ?> ShipFlow</span>
            <span>Đồ án Lập trình Web</span>
        </div>
    </div>
</footer>
<!-- Bootstrap 4 cần jQuery; bundle đã chứa Popper. Thư viện được lưu local. -->
<script src="assets/vendor/jquery/jquery.slim.min.js"></script>
<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/common.js"></script>
<!-- Sau thư viện và common.js, nạp script riêng do từng trang khai báo. -->
<?php foreach ($scripts ?? [] as $script): ?>
<script src="<?= e($script) ?>"></script>
<?php endforeach; ?>

<?php
}
function render_modal(): void {
?>
<!-- Cấu trúc modal Bootstrap 4: modal > modal-dialog > modal-content. -->
<div class="modal fade" id="modal" tabindex="-1" role="dialog" aria-labelledby="modal-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="modal-title"></h2>
                <button type="button" class="close" data-dismiss="modal" aria-label="Đóng"><span aria-hidden="true">&times;</span></button>
            </div>
            <!-- admin.js điền biểu mẫu hoặc chi tiết đơn vào vùng này khi mở hộp thoại. -->
            <div class="modal-body" id="modal-content"></div>
        </div>
    </div>
</div>

<?php
}
