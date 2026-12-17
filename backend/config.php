<?php
// Máy của bạn dùng MySQL cổng 3308; XAMPP thông thường là 3306. Chỉ sửa thông tin tại đây.
return [
    'app_name' => 'ShipFlow',
    'timezone' => 'Asia/Ho_Chi_Minh',
    // Dùng thông tin kết nối từ biến môi trường nếu có. Các giá trị bên phải ?: là mặc định cho máy chạy local.
    'db' => [
        'host' => getenv('SHIPFLOW_DB_HOST') ?: '127.0.0.1',
        'port' => getenv('SHIPFLOW_DB_PORT') ?: '3308',
        'name' => getenv('SHIPFLOW_DB_NAME') ?: 'delivery_management',
        'user' => getenv('SHIPFLOW_DB_USER') ?: 'root',
        'pass' => getenv('SHIPFLOW_DB_PASS') ?: '',
    ],
];
