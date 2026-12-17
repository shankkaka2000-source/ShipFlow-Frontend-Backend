'use strict';
// Gửi tài khoản và mật khẩu dưới dạng JSON. Chuyển đến admin.php khi API xác nhận đăng nhập.
document.getElementById('login-form').addEventListener('submit', async function (event) {
    event.preventDefault();
    const button = this.querySelector('button');
    const error = document.getElementById('login-error');
    button.disabled = true;
    error.hidden = true;
    try {
        const response = await fetch('api/index.php?resource=auth&action=login', {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type':'application/json','X-CSRF-Token':document.querySelector('meta[name="csrf-token"]').content},
            body: JSON.stringify(Object.fromEntries(new FormData(this)))
        });
        const json = await response.json();
        if (!json.success) throw new Error(json.message);
        window.location.href = 'admin.php';
    } catch (ex) {
        error.textContent = ex.message || 'Không kết nối được máy chủ.';
        error.hidden = false;
    } finally { button.disabled = false; }
});
