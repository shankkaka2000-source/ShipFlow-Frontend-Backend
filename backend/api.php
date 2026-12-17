<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/services.php';
try {
    $method = $_SERVER['REQUEST_METHOD'];
    if (!in_array($method, ['GET','POST'], true)) throw new AppError('Phương thức không được hỗ trợ.', 405);
    $resource = $_GET['resource'] ?? '';
    $action = $_GET['action'] ?? 'list';
    if (!is_string($resource) || !is_string($action)) throw new AppError('Đường dẫn API không hợp lệ.');
    // GET dành cho thao tác đọc. Các yêu cầu POST phải gửi kèm mã CSRF của phiên.
    $readActions = ['list','get','options','summary','report','export','me'];
    if ($method === 'GET' && !in_array($action, $readActions, true)) throw new AppError('Thao tác này yêu cầu POST.', 405);
    $data = $method === 'POST' ? input() : [];
    if ($method === 'POST') csrf_check($data);
    if ($resource === 'auth' && $action === 'login') json_response(auth_login($data), 'Đăng nhập thành công.');
    // Sau nhánh đăng nhập, các thao tác quản trị yêu cầu phiên admin hợp lệ.
    $user = require_user();
    if ($resource === 'auth') {
        if ($action === 'me') json_response($user);
        if ($action === 'logout') { auth_logout(); json_response(null, 'Đã đăng xuất.'); }
        if ($action === 'password') {
            $old = row('SELECT password_hash FROM admin_users WHERE id=?', [$user['id']]);
            if (!is_string($data['old_password'] ?? null) || !password_verify($data['old_password'], $old['password_hash'])) {
                throw new AppError('Mật khẩu hiện tại không đúng.');
            }
            $new = password_field($data, 'new_password');
            query('UPDATE admin_users SET password_hash=? WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            json_response(null, 'Đã đổi mật khẩu.');
        }
    }
    if (!schema_ready()) throw new AppError('Cần nâng cấp CSDL. Admin mở upgrade.php để tiếp tục.', 503);
    if ($resource === 'shippers') handle_shippers($action, $data);
    if ($resource === 'orders') handle_orders($action, $data, $user);
    if ($resource === 'users') handle_users($action, $data, $user);
    // Chuyển yêu cầu gán, đổi hoặc bỏ gán tới các hàm nghiệp vụ trong app/domain.php.
    if ($resource === 'assignments') {
        if ($action === 'assign' || $action === 'reassign') {
            assign_order($data, (int)$user['id'], $action === 'reassign');
            json_response(null, 'Đã lưu phân công.');
        }
        if ($action === 'unassign') {
            unassign_order($data, (int)$user['id']);
            json_response(null, 'Đã hủy phân công, đơn trở về hàng chờ.');
        }
    }
    if ($resource === 'history' && $action === 'list') json_response(history_rows());
    if ($resource === 'dashboard' && $action === 'summary') json_response(dashboard_data());
    if ($resource === 'reports' && ($action === 'report' || $action === 'export')) handle_reports($action);
    throw new AppError('API không tồn tại.', 404);
} catch (AppError $ex) {
    json_response(null, $ex->getMessage(), $ex->status);
} catch (PDOException $ex) {
    error_log((string)$ex);
    $code = (int)($ex->errorInfo[1] ?? 0);
    if ($code === 1062) json_response(null, 'Mã, số điện thoại hoặc tên đăng nhập đã tồn tại.', 409);
    if (in_array($code, [1451,1452], true)) json_response(null, 'Dữ liệu đang được sử dụng hoặc tham chiếu không còn hợp lệ. Hãy làm mới danh sách.', 409);
    if (in_array($code, [1205,1213], true)) json_response(null, 'Dữ liệu đang được xử lý bởi thao tác khác. Vui lòng thử lại.', 409);
    json_response(null, 'Không thể xử lý cơ sở dữ liệu. Kiểm tra cấu hình hoặc nhật ký lỗi.', 500);
} catch (Throwable $ex) {
    error_log((string)$ex);
    json_response(null, 'Có lỗi hệ thống. Vui lòng thử lại hoặc kiểm tra storage/php-error.log.', 500);
}
