'use strict';
// Hàm dùng chung: escape HTML, định dạng dữ liệu và gọi API PHP bằng AJAX.
const csrf = document.querySelector('meta[name="csrf-token"]').content;

// Đổi ký tự đặc biệt để giá trị từ API có thể được chèn vào HTML dưới dạng văn bản.
function h(value) {
    const symbols = {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'};
    return String(value ?? '').replace(/[&<>"']/g, character => symbols[character]);
}

function money(value) {
    return new Intl.NumberFormat('vi-VN', {
        style: 'currency', currency: 'VND', minimumFractionDigits: 0, maximumFractionDigits: 2
    }).format(Number(value) || 0);
}

function dateTime(value) {
    if (!value) return '—';
    const date = new Date(String(value).replace(' ', 'T') + '+07:00');
    if (Number.isNaN(date.getTime())) return '—';
    return new Intl.DateTimeFormat('vi-VN', {
        dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Ho_Chi_Minh'
    }).format(date);
}

// GET: đọc dữ liệu. POST: thêm/sửa/xóa, gửi JSON và CSRF.
async function api(resource, action = 'list', params = {}, method = 'GET') {
    const url = new URL('api/index.php', window.location.href);
    url.searchParams.set('resource', resource);
    url.searchParams.set('action', action);
    const options = {method, credentials: 'same-origin', headers: {'Accept': 'application/json'}};
    if (method === 'GET') {
        for (const [key, value] of Object.entries(params)) {
            if (value !== '' && value !== null) url.searchParams.set(key, value);
        }
    } else {
        options.headers['Content-Type'] = 'application/json';
        options.headers['X-CSRF-Token'] = csrf;
        options.body = JSON.stringify(params);
    }
    const response = await fetch(url, options);
    let json;
    try { json = await response.json(); }
    catch (error) { throw new Error('Máy chủ chưa trả JSON hợp lệ. Kiểm tra nhật ký PHP.'); }
    // Đưa người dùng về trang đăng nhập khi phiên hết hạn. Các lỗi khác được chuyển cho màn hình xử lý.
    if (!json.success) {
        if (response.status === 401) window.location.href = 'login.php';
        throw new Error(json.message || 'Không thực hiện được thao tác.');
    }
    return json;
}
