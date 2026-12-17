<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new AppError('Tra cứu yêu cầu POST.', 405);
    // Khách gửi hai mã qua POST. Kiểm tra mã CSRF và giới hạn tần suất trước khi truy vấn.
    $data = input();
    csrf_check($data);
    tracking_rate_limit();
    $code = text_field($data, 'order_code', 'mã đơn hàng', 30);
    $token = text_field($data, 'tracking_token', 'mã tra cứu riêng', 32);
    if (!preg_match('/^[a-fA-F0-9]{32}$/', $token)) throw new AppError('Mã tra cứu riêng gồm 32 ký tự chữ số và chữ a–f.');
    if (!installed() || !schema_ready()) throw new AppError('Dịch vụ đang được chuẩn bị. Vui lòng liên hệ đơn vị giao hàng.', 503);
    $o = transaction(function () use ($code, $token) {
        // Shared lock ngắn để trạng thái và lịch sử cùng phản ánh một lần đọc.
        $o = row('SELECT id,order_code,status,created_at,updated_at FROM orders WHERE order_code=? AND tracking_token=? LOCK IN SHARE MODE',
            [$code, strtolower($token)]);
        if (!$o) throw new AppError('Không tìm thấy đơn phù hợp. Kiểm tra lại mã đơn và mã tra cứu.', 404);
        $history = query('SELECT event_type,new_status,created_at FROM delivery_events WHERE order_id=? ORDER BY id ASC', [$o['id']])->fetchAll();
        // Whitelist trường công khai; không trả token, id, điện thoại, địa chỉ, tên admin hay ghi chú nội bộ.
        unset($o['id']);
        $o['history'] = $history;
        return $o;
    });
    json_response($o, 'Đã tìm thấy hành trình giao hàng.');
} catch (AppError $ex) {
    json_response(null, $ex->getMessage(), $ex->status);
} catch (Throwable $ex) {
    error_log((string)$ex);
    json_response(null, 'Dịch vụ tra cứu tạm thời gián đoạn. Vui lòng thử lại sau.', 503);
}
