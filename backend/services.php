<?php
declare(strict_types=1);
defined('SHIPFLOW') || exit;
// PHÂN CÔNG VÀ QUY TẮC TRẠNG THÁI

const ORDER_STATUSES = ['pending', 'assigned', 'delivering', 'delivered', 'failed', 'cancelled'];

// Kiểm tra từng trường của biểu mẫu đơn hàng trước khi đưa dữ liệu vào câu SQL.
function order_fields(array $data): array {
    return [
        'order_code' => text_field($data, 'order_code', 'mã đơn', 30),
        'sender_name' => text_field($data, 'sender_name', 'tên người gửi', 100),
        'sender_phone' => phone_field($data, 'sender_phone', 'số điện thoại người gửi'),
        'pickup_address' => text_field($data, 'pickup_address', 'địa chỉ lấy hàng', 255),
        'recipient_name' => text_field($data, 'recipient_name', 'tên người nhận', 100),
        'recipient_phone' => phone_field($data, 'recipient_phone', 'số điện thoại người nhận'),
        'delivery_address' => text_field($data, 'delivery_address', 'địa chỉ giao hàng', 255),
        'package_description' => text_field($data, 'package_description', 'mô tả hàng', 255, false),
        'delivery_note' => text_field($data, 'delivery_note', 'ghi chú giao hàng', 2000, false),
        'cod_amount' => money_field($data, 'cod_amount'),
        'shipping_fee' => money_field($data, 'shipping_fee'),
    ];
}
function save_record(string $table, array $fields, ?int $id = null): int {
    // Tên bảng/cột chỉ đến từ mã nguồn nội bộ, không lấy từ request.
    if ($id === null) {
        query('INSERT INTO ' . $table . ' (' . implode(',', array_keys($fields)) .
            ') VALUES (' . implode(',', array_fill(0, count($fields), '?')) . ')', array_values($fields));
        return (int)db()->lastInsertId();
    }
    query('UPDATE ' . $table . ' SET ' . implode(',', array_map(
        fn($key) => $key . '=?', array_keys($fields))) . ' WHERE id=?', [...array_values($fields), $id]);
    return $id;
}
// Khóa đơn trong transaction để thao tác khác phải chờ trước khi cập nhật cùng đơn.
function lock_order(int $id): array {
    $o = row('SELECT * FROM orders WHERE id=? FOR UPDATE', [$id]);
    if (!$o) throw new AppError('Không tìm thấy đơn hàng.', 404);
    return $o;
}
function lock_shippers(array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    sort($ids, SORT_NUMERIC);
    $result = [];
    foreach ($ids as $id) {
        $s = row('SELECT * FROM shippers WHERE id=? FOR UPDATE', [$id]);
        if (!$s) throw new AppError('Không tìm thấy người vận chuyển.', 404);
        $result[$id] = $s;
    }
    return $result;
}
// Đếm các đơn đã phân công hoặc đang giao. Khi cần, bỏ qua đơn đang được xử lý.
function workload(int $shipperId, ?int $exceptOrder = null): int {
    return (int)scalar("SELECT COUNT(*) FROM assignments a JOIN orders o ON o.id=a.order_id
        WHERE a.shipper_id=? AND o.status IN ('assigned','delivering') AND o.id<>?",
        [$shipperId, $exceptOrder ?? 0]);
}
// Lưu mốc lịch sử, gồm trạng thái và người giao trước/sau cùng admin thực hiện.
function add_event(int $orderId, string $type, ?string $oldStatus, string $newStatus,
        ?int $oldShipper, ?int $newShipper, int $actor, ?string $note): void {
    query('INSERT INTO delivery_events
        (order_id,event_type,old_status,new_status,old_shipper_id,new_shipper_id,changed_by,note)
        VALUES (?,?,?,?,?,?,?,?)',
        [$orderId, $type, $oldStatus, $newStatus, $oldShipper, $newShipper, $actor, $note]);
}
// Dùng chung luồng phân công lần đầu và đổi/giao lại đơn.
function assign_order(array $data, int $actor, bool $reassign = false): void {
    $id = id_field($data['order_id'] ?? null);
    $shipperId = id_field($data['shipper_id'] ?? null);
    $note = text_field($data, 'note', 'ghi chú', 500, false);
    transaction(function () use ($id, $shipperId, $note, $actor, $reassign) {
        // Mọi thao tác: khóa đơn trước, sau đó khóa shipper theo id tăng dần.
        $o = lock_order($id);
        $a = row('SELECT * FROM assignments WHERE order_id=? FOR UPDATE', [$id]);
        if (!$reassign && ($o['status'] !== 'pending' || $a)) {
            throw new AppError('Đơn không còn ở trạng thái chờ phân công. Hãy làm mới danh sách.', 409);
        }
        if ($reassign && (!in_array($o['status'], ['assigned','failed'], true) || !$a)) {
            throw new AppError('Chỉ đổi/gán lại người giao cho đơn đã phân công hoặc giao thất bại.', 409);
        }
        $old = $a ? (int)$a['shipper_id'] : null;
        if ($reassign && $o['status'] === 'assigned' && $old === $shipperId) {
            throw new AppError('Hãy chọn người vận chuyển khác.');
        }
        // Khóa hồ sơ người giao trước khi kiểm tra lại trạng thái hoạt động và số đơn còn nhận được.
        $shippers = lock_shippers([$shipperId, $old]);
        $s = $shippers[$shipperId];
        if ($s['status'] !== 'active') throw new AppError('Người vận chuyển đã ngừng hoạt động.', 409);
        if (workload($shipperId, $id) >= (int)$s['max_active_orders']) {
            throw new AppError('Người vận chuyển đã đạt số đơn tối đa.', 409);
        }
        if ($a) {
            query('UPDATE assignments SET shipper_id=?,assigned_by=?,assigned_at=NOW(),
                started_at=NULL,finished_at=NULL WHERE order_id=?', [$shipperId, $actor, $id]);
        } else {
            query('INSERT INTO assignments(order_id,shipper_id,assigned_by) VALUES(?,?,?)',
                [$id, $shipperId, $actor]);
        }
        // Cập nhật trạng thái đơn và ghi lịch sử trong cùng transaction với bản ghi phân công.
        query("UPDATE orders SET status='assigned' WHERE id=?", [$id]);
        add_event($id, $a ? 'reassigned' : 'assigned', $o['status'], 'assigned',
            $old, $shipperId, $actor, $note);
    });
}
// Bỏ người giao trước khi đơn bắt đầu giao. Đơn quay về hàng chờ và lịch sử ghi lại lý do.
function unassign_order(array $data, int $actor): void {
    $id = id_field($data['order_id'] ?? null);
    $note = text_field($data, 'note', 'lý do hủy phân công', 500);
    transaction(function () use ($id, $note, $actor) {
        $o = lock_order($id);
        $a = row('SELECT * FROM assignments WHERE order_id=? FOR UPDATE', [$id]);
        if ($o['status'] !== 'assigned' || !$a) throw new AppError('Chỉ hủy phân công trước khi bắt đầu giao.', 409);
        lock_shippers([(int)$a['shipper_id']]);
        add_event($id, 'reopened', $o['status'], 'pending', (int)$a['shipper_id'], null, $actor, $note);
        query('DELETE FROM assignments WHERE order_id=?', [$id]);
        query("UPDATE orders SET status='pending' WHERE id=?", [$id]);
    });
}
function change_order_status(array $data, int $actor): void {
    $id = id_field($data['id'] ?? null);
    $status = enum_field($data['status'] ?? '', ['delivering','delivered','failed','cancelled'], 'Trạng thái');
    $note = text_field($data, 'note', 'lý do/ghi chú', 500, in_array($status, ['failed','cancelled'], true));
    transaction(function () use ($id, $status, $note, $actor) {
        $o = lock_order($id);
        // Bảng chuyển trạng thái xác định mỗi trạng thái hiện tại có thể chuyển sang trạng thái nào.
        $allowed = [
            'pending' => ['cancelled'],
            'assigned' => ['delivering','cancelled'],
            'delivering' => ['delivered','failed'],
            'failed' => ['cancelled'],
            'delivered' => [], 'cancelled' => [],
        ];
        if (!in_array($status, $allowed[$o['status']], true)) {
            throw new AppError('Không thể chuyển từ ' . $o['status'] . ' sang ' . $status . '.', 409);
        }
        $a = row('SELECT * FROM assignments WHERE order_id=? FOR UPDATE', [$id]);
        if (in_array($status, ['delivering','delivered','failed'], true) && !$a) {
            throw new AppError('Đơn chưa có phân công hợp lệ.', 409);
        }
        $shipper = $a ? (int)$a['shipper_id'] : null;
        if ($shipper) lock_shippers([$shipper]);
        query('UPDATE orders SET status=? WHERE id=?', [$status, $id]);
        if ($a) {
            if ($status === 'delivering') {
                query('UPDATE assignments SET started_at=NOW(),finished_at=NULL WHERE order_id=?', [$id]);
            } else {
                query('UPDATE assignments SET finished_at=NOW() WHERE order_id=?', [$id]);
            }
        }
        add_event($id, $status, $o['status'], $status, $shipper, $shipper, $actor, $note);
    });
}
function history_rows(?int $orderId = null, bool $paged = true): array {
    $from = 'FROM delivery_events d JOIN orders o ON o.id=d.order_id
        JOIN admin_users u ON u.id=d.changed_by
        LEFT JOIN shippers s1 ON s1.id=d.old_shipper_id
        LEFT JOIN shippers s2 ON s2.id=d.new_shipper_id WHERE 1=1';
    $params = [];
    if ($orderId) { $from .= ' AND d.order_id=?'; $params[] = $orderId; }
    if ($paged && ($q = search_term()) !== '') {
        $from .= ' AND (o.order_code LIKE ? OR u.full_name LIKE ?)';
        $params = [...$params, '%' . $q . '%', '%' . $q . '%'];
    }
    $select = 'd.*,o.order_code,u.full_name AS actor_name,s1.full_name AS old_shipper_name,
        s2.full_name AS new_shipper_name';
    return $paged ? page_result($select, $from, $params, 'd.id DESC') :
        query('SELECT ' . $select . ' ' . $from . ' ORDER BY d.id DESC', $params)->fetchAll();
}


// THÊM SỬA XÓA CÁC HỒ SƠ

// Xử lý danh sách, chi tiết và thao tác thêm, sửa, xóa hồ sơ người vận chuyển.
function handle_shippers(string $action, array $data): void {
    if ($action === 'list') {
        $params = []; $where = ' WHERE 1=1';
        if (($q = search_term()) !== '') {
            $where .= ' AND (s.full_name LIKE ? OR s.shipper_code LIKE ? OR s.phone LIKE ?)';
            $params = array_fill(0, 3, '%' . $q . '%');
        }
        if (!empty($_GET['status'])) {
            $where .= ' AND s.status=?';
            $params[] = enum_field($_GET['status'], ['active','inactive'], 'Trạng thái');
        }
        json_response(page_result('s.*,v.active_order_count', 'FROM shippers s
            JOIN v_shipper_workload v ON v.id=s.id' . $where, $params, 's.id DESC'));
    }
    if ($action === 'options') {
        json_response(query('SELECT * FROM v_shipper_workload ORDER BY status,full_name')->fetchAll());
    }
    if ($action === 'get') {
        $s = row('SELECT s.*,v.active_order_count FROM shippers s
            JOIN v_shipper_workload v ON v.id=s.id WHERE s.id=?', [id_field($_GET['id'] ?? null)]);
        if (!$s) throw new AppError('Không tìm thấy người vận chuyển.', 404);
        json_response($s);
    }
    if (in_array($action, ['create','update'], true)) {
        $f = [
            'shipper_code' => text_field($data, 'shipper_code', 'mã người vận chuyển', 20),
            'full_name' => text_field($data, 'full_name', 'họ tên', 100),
            'phone' => phone_field($data, 'phone', 'số điện thoại'),
            'email' => text_field($data, 'email', 'email', 150, false),
            'vehicle_type' => enum_field($data['vehicle_type'] ?? '', ['motorbike','car','van','bicycle'], 'Phương tiện'),
            'license_plate' => text_field($data, 'license_plate', 'biển số', 20, false),
            'max_active_orders' => id_field($data['max_active_orders'] ?? null),
            'status' => enum_field($data['status'] ?? '', ['active','inactive'], 'Trạng thái'),
        ];
        if ($f['email'] && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) throw new AppError('Email không hợp lệ.');
        if ($f['max_active_orders'] > 100) throw new AppError('Số đơn tối đa phải từ 1 đến 100.');
        $id = $action === 'update' ? id_field($data['id'] ?? null) : null;
        $saved = transaction(function () use ($f, $id) {
            if ($id) {
                lock_shippers([$id]);
                // So sánh giới hạn mới với số đơn đang làm trước khi cho đổi tải hoặc ngừng hoạt động.
                $load = workload($id);
                if ($f['max_active_orders'] < $load) throw new AppError('Giới hạn mới thấp hơn số đơn đang làm.');
                if ($f['status'] === 'inactive' && $load > 0) throw new AppError('Hãy xử lý các đơn đang làm trước khi ngừng hoạt động.');
            }
            return save_record('shippers', $f, $id);
        });
        json_response(['id'=>$saved], 'Đã lưu người vận chuyển.');
    }
    if ($action === 'delete') {
        $id = id_field($data['id'] ?? null);
        transaction(function () use ($id) {
            lock_shippers([$id]);
            $refs = (int)scalar('SELECT COUNT(*) FROM assignments WHERE shipper_id=?', [$id]) +
                (int)scalar('SELECT COUNT(*) FROM delivery_events WHERE old_shipper_id=? OR new_shipper_id=?', [$id,$id]);
            if ($refs) throw new AppError('Người vận chuyển có lịch sử giao hàng. Hãy sửa trạng thái thành Ngừng hoạt động.', 409);
            query('DELETE FROM shippers WHERE id=?', [$id]);
        });
        json_response(null, 'Đã xóa người vận chuyển.');
    }
    throw new AppError('Chức năng không tồn tại.', 404);
}

// Tạo điều kiện lọc và danh sách tham số SQL theo từ khóa, trạng thái hoặc người giao.
function order_filter(): array {
    $where = ' WHERE 1=1'; $params = [];
    if (($q = search_term()) !== '') {
        $where .= ' AND (order_code LIKE ? OR recipient_name LIKE ? OR recipient_phone LIKE ? OR sender_name LIKE ?)';
        $params = array_fill(0, 4, '%' . $q . '%');
    }
    if (!empty($_GET['status'])) {
        $where .= ' AND status=?';
        $params[] = enum_field($_GET['status'], ORDER_STATUSES, 'Trạng thái');
    } elseif (!empty($_GET['work'])) {
        $where .= " AND status IN ('pending','assigned','delivering','failed')";
    }
    if (!empty($_GET['shipper_id'])) { $where .= ' AND shipper_id=?'; $params[] = id_field($_GET['shipper_id']); }
    return [$where, $params];
}
function handle_orders(string $action, array $data, array $user): void {
    if ($action === 'list') {
        [$where, $params] = order_filter();
        json_response(page_result('*', 'FROM v_order_overview' . $where, $params, 'id DESC'));
    }
    if ($action === 'get') {
        $id = id_field($_GET['id'] ?? null);
        $o = row('SELECT * FROM v_order_overview WHERE id=?', [$id]);
        if (!$o) throw new AppError('Không tìm thấy đơn hàng.', 404);
        $o['history'] = history_rows($id, false);
        json_response($o);
    }
    if ($action === 'create') {
        $fields = order_fields($data);
        // Tạo mã tra cứu riêng ngẫu nhiên cho đơn mới để khách dùng cùng mã đơn.
        $fields['tracking_token'] = bin2hex(random_bytes(16));
        $id = save_record('orders', $fields);
        json_response(['id'=>$id], 'Đã tạo đơn hàng.');
    }
    if ($action === 'update') {
        $id = id_field($data['id'] ?? null); $fields = order_fields($data);
        transaction(function () use ($id, $fields) {
            $o = lock_order($id);
            if (!in_array($o['status'], ['pending','assigned'], true)) throw new AppError('Chỉ sửa nội dung đơn trước khi bắt đầu giao.', 409);
            if ($fields['order_code'] !== $o['order_code']) throw new AppError('Không thay đổi mã của đơn đã tạo.');
            save_record('orders', $fields, $id);
        });
        json_response(['id'=>$id], 'Đã cập nhật đơn hàng.');
    }
    if ($action === 'delete') {
        $id = id_field($data['id'] ?? null);
        transaction(function () use ($id) {
            $o = lock_order($id);
            if ($o['status'] !== 'pending' ||
                scalar('SELECT COUNT(*) FROM assignments WHERE order_id=?', [$id]) ||
                scalar('SELECT COUNT(*) FROM delivery_events WHERE order_id=?', [$id])) {
                throw new AppError('Chỉ xóa đơn mới chưa có phân công/lịch sử. Với đơn khác, dùng Hủy đơn.', 409);
            }
            query('DELETE FROM orders WHERE id=?', [$id]);
        });
        json_response(null, 'Đã xóa đơn hàng.');
    }
    if ($action === 'status') {
        change_order_status($data, (int)$user['id']);
        json_response(null, 'Đã cập nhật trạng thái và lưu nhật ký.');
    }
    throw new AppError('Chức năng không tồn tại.', 404);
}

// Quản lý tài khoản admin và bảo đảm còn ít nhất một admin hoạt động.
function handle_users(string $action, array $data, array $actor): void {
    require_user(true);
    if ($action === 'list') {
        $q = search_term();
        json_response(page_result('id,username,full_name,role,is_active,created_at',
            'FROM admin_users WHERE username LIKE ? OR full_name LIKE ?', ['%'.$q.'%','%'.$q.'%'], 'id DESC'));
    }
    $id = isset($data['id']) ? id_field($data['id']) : null;
    if (in_array($action, ['create','update'], true)) {
        if (isset($data['role']) && $data['role'] !== 'admin') {
            throw new AppError('Phiên bản này chỉ có tài khoản admin. Khách hàng không cần tài khoản.');
        }
        $f = [
            'username' => text_field($data, 'username', 'tên đăng nhập', 50),
            'full_name' => text_field($data, 'full_name', 'họ tên', 100),
            'role' => 'admin',
            'is_active' => (int)enum_field((string)($data['is_active'] ?? ''), ['0','1'], 'Trạng thái tài khoản'),
        ];
        if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $f['username'])) throw new AppError('Tên đăng nhập: 3–50 ký tự chữ, số, _, . hoặc -.');
        if ($action === 'create' || !empty($data['password'])) $f['password_hash'] = password_hash(password_field($data), PASSWORD_DEFAULT);
        if ($action === 'create') $id = null;
        elseif (!$id) throw new AppError('Thiếu mã tài khoản.');
        $saved = transaction(function () use ($f, $id, $actor) {
            // Khóa tập tài khoản trước khi kiểm tra quản trị viên cuối cùng.
            query('SELECT id FROM admin_users ORDER BY id FOR UPDATE')->fetchAll();
            if ($id) {
                $old = row('SELECT * FROM admin_users WHERE id=?', [$id]);
                if (!$old) throw new AppError('Không tìm thấy tài khoản.', 404);
                if ($id === (int)$actor['id'] && (!$f['is_active'] || $f['role'] !== 'admin')) {
                    throw new AppError('Không thể tự khóa hoặc hạ quyền tài khoản đang đăng nhập.');
                }
                if ($old['role'] === 'admin' && $old['is_active'] && ($f['role'] !== 'admin' || !$f['is_active']) &&
                    (int)scalar("SELECT COUNT(*) FROM admin_users WHERE role='admin' AND is_active=1") <= 1) {
                    throw new AppError('Phải giữ ít nhất một quản trị viên hoạt động.');
                }
            }
            return save_record('admin_users', $f, $id);
        });
        json_response(['id'=>$saved], 'Đã lưu tài khoản.');
    }
    if ($action === 'delete' && $id) {
        transaction(function () use ($id, $actor) {
            query('SELECT id FROM admin_users ORDER BY id FOR UPDATE')->fetchAll();
            if ($id === (int)$actor['id']) throw new AppError('Không thể xóa tài khoản đang đăng nhập.');
            $old = row('SELECT * FROM admin_users WHERE id=?', [$id]);
            if (!$old) throw new AppError('Không tìm thấy tài khoản.', 404);
            if ((int)scalar('SELECT COUNT(*) FROM assignments WHERE assigned_by=?', [$id]) ||
                (int)scalar('SELECT COUNT(*) FROM delivery_events WHERE changed_by=?', [$id])) {
                throw new AppError('Tài khoản có lịch sử thao tác. Hãy khóa tài khoản thay vì xóa.', 409);
            }
            query('DELETE FROM admin_users WHERE id=?', [$id]);
        });
        json_response(null, 'Đã xóa tài khoản.');
    }
    throw new AppError('Chức năng không tồn tại.', 404);
}


// THỐNG KÊ VÀ XUẤT BÁO CÁO

// Tổng hợp số đơn theo trạng thái, phí giao thành công, tải người giao và xu hướng bảy ngày gần nhất.
function dashboard_data(): array {
    $counts = array_fill_keys(ORDER_STATUSES, 0);
    foreach (query('SELECT status,COUNT(*) n FROM orders GROUP BY status')->fetchAll() as $r) {
        $counts[$r['status']] = (int)$r['n'];
    }
    $trend = query("SELECT DATE(created_at) day,COUNT(*) total,
        SUM(status='delivered') delivered FROM orders
        WHERE created_at >= CURDATE()-INTERVAL 6 DAY GROUP BY DATE(created_at) ORDER BY day")->fetchAll();
    return [
        'counts'=>$counts,
        'active_shippers'=>(int)scalar("SELECT COUNT(*) FROM shippers WHERE status='active'"),
        'shipping_total'=>scalar("SELECT COALESCE(SUM(shipping_fee),0) FROM orders WHERE status='delivered'"),
        'recent'=>query('SELECT * FROM v_order_overview ORDER BY id DESC LIMIT 6')->fetchAll(),
        'workload'=>query("SELECT * FROM v_shipper_workload WHERE status='active'
            ORDER BY active_order_count DESC,full_name LIMIT 6")->fetchAll(),
        'trend'=>$trend,
    ];
}
// Kiểm tra khoảng ngày. Mốc kết thúc là đầu ngày kế tiếp để tính đủ ngày cuối.
function report_dates(): array {
    $from = $_GET['from'] ?? date('Y-m-01');
    $to = $_GET['to'] ?? date('Y-m-d');
    foreach ([$from, $to] as $date) {
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new AppError('Ngày không hợp lệ.');
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) throw new AppError('Ngày không hợp lệ.');
    }
    if ($from > $to) throw new AppError('Ngày bắt đầu phải trước hoặc bằng ngày kết thúc.');
    return [$from, $to, $from.' 00:00:00', (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d').' 00:00:00'];
}
function handle_reports(string $action): void {
    [$from,$to,$start,$end] = report_dates();
    // Xuất các đơn trong khoảng ngày đã chọn dưới dạng tệp CSV tải về.
    if ($action === 'export') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="ShipFlow_'.$from.'_'.$to.'.csv"');
        echo "\xEF\xBB\xBF";
        $fp = fopen('php://output', 'w');
        fputcsv($fp, ['Mã đơn','Người nhận','Số điện thoại','Địa chỉ giao','Trạng thái','Người giao','Thu hộ','Phí giao','Ngày tạo'], ',', '"', '');
        $stmt = query('SELECT * FROM v_order_overview WHERE created_at>=? AND created_at<? ORDER BY id DESC', [$start,$end]);
        while ($r = $stmt->fetch()) {
            $fields = [$r['order_code'],$r['recipient_name'],$r['recipient_phone'],$r['delivery_address'],
                $r['status'],$r['shipper_name'] ?? '',$r['cod_amount'],$r['shipping_fee'],$r['created_at']];
            // Tránh dữ liệu người dùng bị Excel diễn giải thành công thức.
            $fields = array_map(fn($v) => preg_match('/^[\s]*[=+\-@]/u', (string)$v) ? "'".$v : $v, $fields);
            fputcsv($fp, $fields, ',', '"', '');
        }
        fclose($fp); exit;
    }
    $totals = row("SELECT COUNT(*) total,COALESCE(SUM(status='delivered'),0) delivered,
        COALESCE(SUM(status='failed'),0) failed,
        COALESCE(SUM(CASE WHEN status='delivered' THEN shipping_fee ELSE 0 END),0) shipping_total,
        COALESCE(SUM(CASE WHEN status='delivered' THEN cod_amount ELSE 0 END),0) cod_total
        FROM orders WHERE created_at>=? AND created_at<?", [$start,$end]);
    $byStatus = query('SELECT status,COUNT(*) total FROM orders WHERE created_at>=? AND created_at<? GROUP BY status', [$start,$end])->fetchAll();
    $byShipper = query("SELECT s.id,s.shipper_code,s.full_name,COUNT(o.id) total,
        COALESCE(SUM(o.status='delivered'),0) delivered,
        COALESCE(SUM(o.status='failed'),0) failed,
        COALESCE(SUM(o.status IN ('assigned','delivering')),0) active,
        COALESCE(SUM(CASE WHEN o.status='delivered' THEN o.shipping_fee ELSE 0 END),0) shipping_total
        FROM shippers s LEFT JOIN assignments a ON a.shipper_id=s.id
        LEFT JOIN orders o ON o.id=a.order_id AND o.created_at>=? AND o.created_at<?
        GROUP BY s.id,s.shipper_code,s.full_name ORDER BY total DESC,s.full_name", [$start,$end])->fetchAll();
    json_response(['from'=>$from,'to'=>$to,'totals'=>$totals,'by_status'=>$byStatus,'by_shipper'=>$byShipper]);
}


// DỮ LIỆU MẪU KHI CÀI MỚI

// Thêm người vận chuyển và đơn ở nhiều trạng thái để có dữ liệu trình diễn khi mới cài.
function seed_demo(int $admin): bool {
    // Không trộn dữ liệu mẫu vào dữ liệu nhóm đã tạo từ SQL trước đó.
    if ((int)scalar('SELECT COUNT(*) FROM orders') || (int)scalar('SELECT COUNT(*) FROM shippers')) return false;
    $names = ['Nguyễn Văn An','Trần Thị Bình','Lê Quốc Cường','Phạm Minh Đức','Hoàng Thu Hà','Đỗ Gia Huy'];
    foreach ($names as $i=>$name) {
        query('INSERT INTO shippers(shipper_code,full_name,phone,email,vehicle_type,license_plate,max_active_orders,status)
            VALUES(?,?,?,?,?,?,?,?)', ['SHP00'.($i+1),$name,'090100000'.($i+1),
            'shipper'.($i+1).'@example.com',$i===2?'car':'motorbike','29A1-'.(12345+$i),5,$i===5?'inactive':'active']);
    }
    $shipperIds = array_column(query('SELECT id FROM shippers ORDER BY id')->fetchAll(), 'id');
    $recipients = ['Nguyễn Thu Trang','Đặng Hoàng Nam','Trần Ngọc Anh','Vũ Minh Khang','Lê Phương Linh',
        'Phạm Hồng Sơn','Bùi Thảo Vy','Đỗ Hải Đăng','Ngô Bảo Châu','Trịnh Minh Quân','Nguyễn Lan Chi',
        'Hoàng Đức Anh','Vũ Tuấn Kiệt','Trần Mai Phương'];
    $addresses = ['18 Nguyễn Trãi, Thanh Xuân, Hà Nội','22 Trần Phú, Hà Đông, Hà Nội',
        '35 Cầu Giấy, Hà Nội','10 Lê Văn Lương, Hà Nội','42 Quang Trung, Hà Đông, Hà Nội'];
    $statuses = ['pending','pending','assigned','delivering','delivered','failed','assigned',
        'delivered','pending','delivering','delivered','assigned','cancelled','pending'];
    foreach ($recipients as $i=>$name) {
        $status = $statuses[$i]; $days = $i % 7;
        $created = date('Y-m-d H:i:s', strtotime('-'.$days.' days -3 hours'));
        query('INSERT INTO orders(order_code,tracking_token,sender_name,sender_phone,pickup_address,recipient_name,
            recipient_phone,delivery_address,package_description,delivery_note,cod_amount,shipping_fee,status,created_at)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)', ['DH'.str_pad((string)($i+1),4,'0',STR_PAD_LEFT),bin2hex(random_bytes(16)),
            $i%2 ? 'Cửa hàng Mộc' : 'Nhà sách Minh Châu','0911000001','12 Trần Phú, Hà Đông, Hà Nội',
            $name,'092200'.str_pad((string)$i,4,'0',STR_PAD_LEFT),$addresses[$i%5],
            $i%2?'Hộp quà nhỏ':'Sách và văn phòng phẩm',$i%3===0?'Gọi trước khi đến.':null,
            ($i+1)*45000,20000+($i%3)*5000,$status,$created]);
        $orderId = (int)db()->lastInsertId();
        if (in_array($status, ['pending','cancelled'], true)) {
            if ($status === 'cancelled') add_event($orderId,'cancelled','pending','cancelled',null,null,$admin,'Khách đổi lịch nhận hàng.');
            continue;
        }
        $sid = (int)$shipperIds[$i%5];
        $started = in_array($status, ['delivering','delivered','failed'], true) ? date('Y-m-d H:i:s',strtotime($created.' +30 minutes')) : null;
        $finished = in_array($status, ['delivered','failed'], true) ? date('Y-m-d H:i:s',strtotime($created.' +2 hours')) : null;
        query('INSERT INTO assignments(order_id,shipper_id,assigned_by,assigned_at,started_at,finished_at) VALUES(?,?,?,?,?,?)',
            [$orderId,$sid,$admin,$created,$started,$finished]);
        query("INSERT INTO delivery_events(order_id,event_type,old_status,new_status,new_shipper_id,changed_by,created_at)
            VALUES(?,'assigned','pending','assigned',?,?,?)", [$orderId,$sid,$admin,$created]);
        if ($started) query("INSERT INTO delivery_events(order_id,event_type,old_status,new_status,old_shipper_id,new_shipper_id,changed_by,created_at)
            VALUES(?,'delivering','assigned','delivering',?,?,?,?)", [$orderId,$sid,$sid,$admin,$started]);
        if ($finished) query('INSERT INTO delivery_events(order_id,event_type,old_status,new_status,old_shipper_id,new_shipper_id,changed_by,note,created_at)
            VALUES(?,?,?,?,?,?,?,?,?)', [$orderId,$status,'delivering',$status,$sid,$sid,$admin,
            $status==='failed'?'Không liên lạc được người nhận.':'Người nhận đã nhận đủ hàng.',$finished]);
    }
    return true;
}
