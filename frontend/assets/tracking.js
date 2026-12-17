'use strict';
// Khách không đăng nhập: gửi hai mã đến PHP rồi hiển thị kết quả bằng card/list-group Bootstrap.
const form = document.getElementById('tracking-form');
const result = document.getElementById('tracking-result');
const statusNames = {pending: 'Chờ phân công', assigned: 'Đã phân công', delivering: 'Đang giao', delivered: 'Giao thành công', failed: 'Giao thất bại', cancelled: 'Đã hủy'};
const eventNames = {assigned: 'Đã phân công người vận chuyển', reassigned: 'Đã cập nhật phân công', reopened: 'Trở lại chờ phân công', delivering: 'Bắt đầu giao hàng', delivered: 'Giao thành công', failed: 'Giao chưa thành công', cancelled: 'Đã hủy đơn'};
function renderTracking(order) {
    if (!Object.prototype.hasOwnProperty.call(statusNames, order.status)) throw new Error('Trạng thái chưa được hỗ trợ.');
    // Ghép thời điểm tạo đơn với các sự kiện trả về để hiển thị hành trình.
    const timeline = [{event_type: 'created', created_at: order.created_at}, ...order.history];
    result.innerHTML = `<div class="card-header site-result-header"><h2 class="h5 mb-0">Kết quả tra cứu: ${h(order.order_code)}</h2></div>
        <div class="card-body"><p class="site-result-status">${h(statusNames[order.status])}</p><p class="text-muted small">Trạng thái tại thời điểm tra cứu. Thời gian Việt Nam (UTC+7).</p>
        <h3 class="h6 font-weight-bold mt-4">Hành trình giao hàng</h3><ul class="list-group list-group-flush site-timeline">${timeline.reverse().map(item => `<li class="list-group-item"><strong>${h(item.event_type === 'created' ? 'Đơn hàng được tiếp nhận' : eventNames[item.event_type] || 'Cập nhật giao hàng')}</strong><small class="d-block text-muted">${dateTime(item.created_at)}</small></li>`).join('')}</ul></div>`;
    result.hidden = false;
    result.focus();
}
form.addEventListener('submit', async function (event) {
    event.preventDefault();
    if (this.dataset.busy) return;
    const button = this.querySelector('button');
    const error = document.getElementById('tracking-error');
    this.dataset.busy = '1';
    button.disabled = true;
    button.textContent = 'Đang tra cứu…';
    error.hidden = true;
    result.hidden = true;
    result.innerHTML = '';
    try {
        // Gửi mã đơn và mã tra cứu trong phần dữ liệu của yêu cầu POST.
        const response = await fetch('api/tracking.php', {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf},
            body: JSON.stringify(Object.fromEntries(new FormData(this)))
        });
        let json;
        try { json = await response.json(); }
        catch (exception) { throw new Error('Không nhận được dữ liệu hợp lệ. Vui lòng thử lại sau.'); }
        if (!response.ok || !json.success) throw new Error(json.message || 'Không tra cứu được đơn.');
        renderTracking(json.data);
    } catch (exception) {
        error.textContent = exception.message;
        error.hidden = false;
    } finally {
        delete this.dataset.busy;
        button.disabled = false;
        button.textContent = 'Tra cứu ngay';
    }
});
