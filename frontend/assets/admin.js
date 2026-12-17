'use strict';
// PHẦN 1: dữ liệu của màn hình quản trị và cách hiển thị bảng Bootstrap.
// PHP đặt data-page trên thẻ <body> để JavaScript biết đang mở mục quản trị nào.
const PAGE = document.body.dataset.page;
const content = document.getElementById('page-content');
const modal = document.getElementById('modal');
const labels = {
    pending: 'Chờ phân công', assigned: 'Đã phân công', delivering: 'Đang giao',
    delivered: 'Giao thành công', failed: 'Giao thất bại', cancelled: 'Đã hủy',
    active: 'Hoạt động', inactive: 'Ngừng hoạt động'
};
const events = {
    assigned: 'Phân công', reassigned: 'Đổi / gán lại người giao', reopened: 'Hủy phân công',
    delivering: 'Bắt đầu giao', delivered: 'Giao thành công', failed: 'Giao thất bại', cancelled: 'Hủy đơn'
};
const vehicles = {motorbike: 'Xe máy', car: 'Ô tô', van: 'Xe tải nhỏ', bicycle: 'Xe đạp'};
// Lưu bộ lọc, số trang, số thứ tự yêu cầu và dữ liệu đang hiển thị.
const state = {q: '', status: '', shipperId: '', page: 1, sequence: 0, items: []};
const today = new Date();
function localDate(date) {
    return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
}
state.from = localDate(new Date(today.getFullYear(), today.getMonth(), 1));
state.to = localDate(today);
document.getElementById('today-label').textContent = new Intl.DateTimeFormat('vi-VN', {dateStyle: 'full'}).format(today);

function badge(status) {
    const colors = {pending: 'warning', assigned: 'info', delivering: 'primary', delivered: 'success', failed: 'danger', cancelled: 'secondary', active: 'success', inactive: 'secondary'};
    return `<span class="badge badge-${colors[status] || 'secondary'}">${h(labels[status] || status)}</span>`;
}
// data-action xác định thao tác. data-id xác định bản ghi mà nút tác động.
function actionButton(action, id, label, kind = '') {
    const color = kind === 'danger-text' ? 'danger' : 'primary';
    return `<button type="button" class="btn btn-outline-${color} btn-sm mr-1 mb-1" data-action="${h(action)}" data-id="${h(id)}">${h(label)}</button>`;
}
function toast(message, isError = false) {
    const alert = document.createElement('div');
    alert.className = 'alert alert-' + (isError ? 'danger' : 'success');
    alert.setAttribute('role', 'alert');
    alert.textContent = message;
    document.getElementById('toasts').appendChild(alert);
    setTimeout(() => alert.remove(), 6000);
}
function empty(message = 'Không tìm thấy dữ liệu') {
    return `<p class="text-center text-muted p-4 mb-0">${h(message)}</p>`;
}
function loading() {
    return '<p class="text-center text-muted p-4"><span class="spinner-border spinner-border-sm mr-2" aria-hidden="true"></span>Đang tải dữ liệu…</p>';
}
function table(headers, rows) {
    if (!rows.length) return empty();
    return `<div class="table-responsive"><table class="table table-bordered table-hover table-sm mb-0">
        <thead class="thead-light"><tr>${headers.map(title => `<th scope="col">${h(title)}</th>`).join('')}</tr></thead>
        <tbody>${rows.join('')}</tbody>
    </table></div>`;
}
function pager(data) {
    const first = data.total ? (data.page - 1) * data.per_page + 1 : 0;
    const last = Math.min(data.page * data.per_page, data.total);
    return `<div class="d-flex justify-content-between align-items-center flex-wrap p-3 border-top">
        <small class="text-muted mb-2">Hiển thị ${first}–${last} / ${data.total} kết quả</small>
        <ul class="pagination pagination-sm mb-2">
            <li class="page-item ${data.page <= 1 ? 'disabled' : ''}"><button class="page-link" data-action="page" data-page="${data.page - 1}" ${data.page <= 1 ? 'disabled' : ''} aria-label="Trang trước">Trước</button></li>
            <li class="page-item active"><span class="page-link">${data.page} / ${data.pages}</span></li>
            <li class="page-item ${data.page >= data.pages ? 'disabled' : ''}"><button class="page-link" data-action="page" data-page="${data.page + 1}" ${data.page >= data.pages ? 'disabled' : ''} aria-label="Trang sau">Sau</button></li>
        </ul>
    </div>`;
}
function stat(label, value, note) {
    return `<div class="col-sm-6 col-xl-3 mb-3"><div class="card h-100"><div class="card-body">
        <p class="text-muted small mb-2">${h(label)}</p><p class="h3 text-primary">${h(value)}</p>
        <small class="text-muted">${h(note)}</small>
    </div></div></div>`;
}
function progress(value, max) {
    const width = max ? Math.min(100, Number(value) / Number(max) * 100) : 0;
    return `<div class="progress mt-2"><div class="progress-bar bg-success" role="progressbar" style="width:${width}%" aria-valuenow="${width}" aria-valuemin="0" aria-valuemax="100"></div></div>`;
}
function statusOptions(allLabel = 'Tất cả trạng thái') {
    return `<option value="">${h(allLabel)}</option>` + Object.keys(labels)
        .filter(key => !['active', 'inactive'].includes(key))
        .map(key => `<option value="${key}">${h(labels[key])}</option>`).join('');
}

// Bộ lọc ở trên; bảng ở dưới. Khi đổi lọc chỉ gọi AJAX, không tải lại trang.
function renderShell() {
    if (PAGE === 'dashboard') return;
    if (PAGE === 'reports') {
        content.innerHTML = `<section class="card mb-3"><div class="card-body"><div class="row align-items-end">
            <div class="form-group col-md-3"><label for="report-from">Từ ngày</label><input class="form-control" id="report-from" type="date" value="${state.from}"></div>
            <div class="form-group col-md-3"><label for="report-to">Đến ngày</label><input class="form-control" id="report-to" type="date" value="${state.to}"></div>
            <div class="form-group col-md-6"><button class="btn btn-primary mr-1 mb-1" data-action="report-filter">Xem báo cáo</button><button class="btn btn-success mb-1" data-action="export">Xuất CSV</button></div>
        </div><small class="text-muted">Lọc theo ngày tạo đơn, tổng hợp trạng thái hiện tại.</small></div></section><div id="list-target">${loading()}</div>`;
        return;
    }
    let filters = '';
    if (PAGE === 'shippers') {
        filters = '<div class="col-md-3 mb-2"><select class="form-control" id="filter-status" aria-label="Lọc trạng thái"><option value="">Tất cả trạng thái</option><option value="active">Hoạt động</option><option value="inactive">Ngừng hoạt động</option></select></div>';
    }
    if (PAGE === 'orders' || PAGE === 'assignments') {
        filters = `<div class="col-md-3 mb-2"><select class="form-control" id="filter-status" aria-label="Lọc trạng thái">${statusOptions(PAGE === 'assignments' ? 'Đơn cần xử lý' : 'Tất cả trạng thái')}</select></div>
            <div class="col-md-3 mb-2"><select class="form-control" id="filter-shipper" aria-label="Lọc người vận chuyển"><option value="">Tất cả người giao</option></select></div>`;
    }
    const hint = PAGE === 'shippers' ? 'Tìm tên, mã, số điện thoại…' : PAGE === 'users' ? 'Tìm tài khoản, họ tên…' : PAGE === 'history' ? 'Tìm mã đơn, người thao tác…' : 'Tìm mã đơn, người nhận, số điện thoại…';
    content.innerHTML = `${PAGE === 'assignments' ? '<div class="alert alert-info">Mỗi đơn một người giao. Hệ thống kiểm tra lại giới hạn số đơn khi lưu phân công.</div>' : ''}
        <section class="card"><div class="card-body border-bottom"><div class="row">
            <div class="col-md-6 mb-2"><input class="form-control" id="search" type="search" placeholder="${h(hint)}" aria-label="Tìm kiếm"></div>${filters}
        </div></div><div id="list-target">${loading()}</div></section>`;
    let timer;
    document.getElementById('search').addEventListener('input', event => {
        clearTimeout(timer);
        timer = setTimeout(() => { state.q = event.target.value; state.page = 1; load(); }, 300);
    });
    const status = document.getElementById('filter-status');
    if (status) status.addEventListener('change', () => { state.status = status.value; state.page = 1; load(); });
    const shipper = document.getElementById('filter-shipper');
    if (shipper) {
        shipper.addEventListener('change', () => { state.shipperId = shipper.value; state.page = 1; load(); });
        api('shippers', 'options').then(response => {
            shipper.innerHTML = '<option value="">Tất cả người giao</option>' + response.data.map(item => `<option value="${h(item.id)}">${h(item.full_name)}</option>`).join('');
        }).catch(error => toast(error.message, true));
    }
}
// Chọn nút theo màn hình và trạng thái đơn. PHP kiểm tra lại điều kiện khi nhận yêu cầu.
function orderActions(order, mode) {
    const id = order.id;
    let html = '';
    if (mode === 'recent') return actionButton('detail', id, 'Xem');
    if (mode === 'assignments' || mode === 'detail') {
        if (order.status === 'pending') html += actionButton('assign', id, 'Phân công');
        if (order.status === 'assigned') html += actionButton('start', id, 'Bắt đầu') + actionButton('reassign', id, 'Đổi người') + actionButton('unassign', id, 'Bỏ gán', 'danger-text');
        if (order.status === 'delivering') html += actionButton('deliver', id, 'Hoàn tất') + actionButton('fail', id, 'Thất bại', 'danger-text');
        if (order.status === 'failed') html += actionButton('reassign', id, 'Giao lại');
        if (['pending', 'assigned', 'failed'].includes(order.status)) html += actionButton('cancel-order', id, 'Hủy đơn', 'danger-text');
    } else {
        html += actionButton('detail', id, 'Chi tiết');
        if (['pending', 'assigned'].includes(order.status)) html += actionButton('edit-order', id, 'Sửa');
        if (order.status === 'pending') html += actionButton('delete-order', id, 'Xóa', 'danger-text');
    }
    return html || actionButton('detail', id, 'Chi tiết');
}
function orderRows(items, mode = 'orders') {
    return items.map(order => `<tr>
        <td>${actionButton('detail', order.id, order.order_code)}<small class="table-secondary-text">${dateTime(order.created_at)}</small></td>
        <td>${h(order.recipient_name)}<small class="table-secondary-text">${h(order.recipient_phone)}</small></td>
        <td>${h(order.shipper_name || 'Chưa phân công')}<span class="cell-address">${h(order.delivery_address)}</span></td>
        <td>${badge(order.status)}</td>
        ${mode === 'recent' ? '' : `<td>${money(order.cod_amount)}<small class="table-secondary-text">Phí: ${money(order.shipping_fee)}</small></td>`}
        <td>${orderActions(order, mode)}</td>
    </tr>`);
}
function renderList(data) {
    state.items = data.items;
    state.page = data.page;
    let html = '';
    if (PAGE === 'orders' || PAGE === 'assignments') {
        html = table(['Mã đơn / Ngày tạo', 'Người nhận', 'Người giao / Điểm đến', 'Trạng thái', 'Thu hộ / Phí', 'Thao tác'], orderRows(data.items, PAGE));
    } else if (PAGE === 'shippers') {
        html = table(['Người vận chuyển', 'Liên hệ', 'Phương tiện', 'Số đơn', 'Trạng thái', 'Thao tác'], data.items.map(item => `<tr>
            <td><strong>${h(item.full_name)}</strong><small class="table-secondary-text">${h(item.shipper_code)}</small></td>
            <td>${h(item.phone)}<small class="table-secondary-text">${h(item.email || '—')}</small></td>
            <td>${h(vehicles[item.vehicle_type])}<small class="table-secondary-text">${h(item.license_plate || '—')}</small></td>
            <td>${h(item.active_order_count)} / ${h(item.max_active_orders)}${progress(item.active_order_count, item.max_active_orders)}</td>
            <td>${badge(item.status)}</td><td>${actionButton('edit-shipper', item.id, 'Sửa')}${actionButton('delete-shipper', item.id, 'Xóa', 'danger-text')}</td>
        </tr>`));
    } else if (PAGE === 'users') {
        html = table(['Tài khoản', 'Họ tên', 'Vai trò', 'Trạng thái', 'Ngày tạo', 'Thao tác'], data.items.map(item => `<tr>
            <td>${h(item.username)}</td><td>${h(item.full_name)}</td><td>Admin</td><td>${badge(Number(item.is_active) ? 'active' : 'inactive')}</td>
            <td>${dateTime(item.created_at)}</td><td>${actionButton('edit-user', item.id, 'Sửa')}${actionButton('delete-user', item.id, 'Xóa', 'danger-text')}</td>
        </tr>`));
    } else if (PAGE === 'history') {
        html = table(['Thời gian', 'Đơn', 'Hoạt động', 'Người giao', 'Admin', 'Ghi chú'], data.items.map(item => `<tr>
            <td>${dateTime(item.created_at)}</td><td>${actionButton('detail', item.order_id, item.order_code)}</td>
            <td>${h(events[item.event_type])}<small class="table-secondary-text">${h(labels[item.old_status] || '—')} → ${h(labels[item.new_status])}</small></td>
            <td>${h(item.new_shipper_name || '—')}<small class="table-secondary-text">Trước: ${h(item.old_shipper_name || '—')}</small></td>
            <td>${h(item.actor_name)}</td><td><span class="cell-address">${h(item.note || '—')}</span></td>
        </tr>`));
    }
    return html + pager(data);
}
function statusBars(counts, total) {
    return Object.keys(labels).filter(key => !['active', 'inactive'].includes(key)).map(key => `<div class="mb-3">
        <div class="d-flex justify-content-between"><small>${h(labels[key])}</small><strong>${Number(counts[key] || 0)}</strong></div>${progress(counts[key] || 0, total)}
    </div>`).join('');
}
function renderDashboard(data) {
    const total = Object.values(data.counts).reduce((sum, value) => sum + Number(value), 0);
    const c = data.counts;
    const days = Array.from({length: 7}, (_, index) => {
        const date = new Date(today); date.setDate(today.getDate() - 6 + index);
        const item = data.trend.find(item => item.day === localDate(date));
        return `<tr><td>${h(localDate(date))}</td><td>${Number(item?.total || 0)}</td></tr>`;
    });
    return `<div class="row">${stat('Tổng đơn', total, 'Tất cả trạng thái')}${stat('Chờ phân công', c.pending, 'Chưa có người giao')}${stat('Đang giao', c.delivering, c.assigned + ' đơn đã phân công')}${stat('Giao thành công', c.delivered, data.active_shippers + ' shipper hoạt động')}</div>
        <div class="row"><div class="col-xl-8 mb-3"><section class="card"><div class="card-header d-flex justify-content-between"><h2 class="h6 mb-0">Đơn gần đây</h2><a href="admin.php?page=orders">Tất cả đơn</a></div>${table(['Mã đơn', 'Người nhận', 'Người giao', 'Trạng thái', 'Thao tác'], orderRows(data.recent, 'recent'))}</section></div>
        <div class="col-xl-4 mb-3"><section class="card"><div class="card-header"><h2 class="h6 mb-0">Tải công việc</h2></div><div class="card-body">${data.workload.map(item => `<div class="mb-3"><strong>${h(item.full_name)}</strong><small class="float-right">${h(item.active_order_count)} / ${h(item.max_active_orders)}</small>${progress(item.active_order_count, item.max_active_orders)}</div>`).join('') || empty()}</div></section></div></div>
        <div class="row"><div class="col-lg-6 mb-3"><section class="card"><div class="card-header"><h2 class="h6 mb-0">Đơn mới trong 7 ngày</h2></div>${table(['Ngày tạo', 'Số đơn'], days)}</section></div><div class="col-lg-6 mb-3"><section class="card"><div class="card-header"><h2 class="h6 mb-0">Phân bố trạng thái</h2></div><div class="card-body">${statusBars(c, total)}</div></section></div></div>`;
}
function renderReport(data) {
    const t = data.totals, counts = {};
    data.by_status.forEach(item => counts[item.status] = item.total);
    const rows = data.by_shipper.map(item => `<tr><td>${h(item.full_name)}</td><td>${h(item.total)}</td><td>${h(item.active)}</td><td>${h(item.delivered)}</td><td>${h(item.failed)}</td><td>${money(item.shipping_total)}</td></tr>`);
    return `<div class="row">${stat('Đơn trong kỳ', t.total, data.from + ' → ' + data.to)}${stat('Giao thành công', t.delivered, t.failed + ' đơn thất bại')}${stat('Phí giao đơn thành công', money(t.shipping_total), 'Không cộng COD')}${stat('COD đơn thành công', money(t.cod_total), 'Tiền thu hộ')}</div>
        <div class="row"><div class="col-xl-8 mb-3"><section class="card"><div class="card-header"><h2 class="h6 mb-0">Theo người vận chuyển hiện tại</h2></div>${table(['Người vận chuyển', 'Tổng', 'Đang làm', 'Thành công', 'Thất bại', 'Phí giao'], rows)}</section></div>
        <div class="col-xl-4 mb-3"><section class="card"><div class="card-header"><h2 class="h6 mb-0">Trạng thái trong kỳ</h2></div><div class="card-body">${statusBars(counts, Number(t.total))}</div></section></div></div>`;
}

// Hàm đọc API và thay nội dung HTML tương ứng với trang hiện tại.
async function load() {
    // Tăng số thứ tự mỗi lần tải để nhận biết phản hồi nào thuộc yêu cầu mới nhất.
    const sequence = ++state.sequence;
    const target = PAGE === 'dashboard' ? content : document.getElementById('list-target');
    try {
        let data;
        if (PAGE === 'dashboard') data = (await api('dashboard', 'summary')).data;
        else if (PAGE === 'reports') data = (await api('reports', 'report', {from: state.from, to: state.to})).data;
        // Mục Phân công dùng chung API danh sách đơn và gửi work=1 để lọc các đơn cần xử lý.
        else data = (await api(PAGE === 'assignments' ? 'orders' : PAGE, 'list', {
            q: state.q, status: state.status, page: state.page, shipper_id: state.shipperId, work: PAGE === 'assignments' ? '1' : ''
        })).data;
        if (sequence !== state.sequence) return; // Không để response cũ ghi đè bộ lọc mới.
        target.innerHTML = PAGE === 'dashboard' ? renderDashboard(data) : PAGE === 'reports' ? renderReport(data) : renderList(data);
    } catch (error) {
        if (sequence !== state.sequence) return;
        target.innerHTML = `<div class="p-3"><div class="alert alert-danger">${h(error.message)}</div><button class="btn btn-secondary" data-action="refresh">Thử lại</button></div>`;
    }
}


'use strict';
// PHẦN 2: tạo biểu mẫu trong modal Bootstrap và gửi POST qua AJAX.
// Dùng lại một modal Bootstrap, thay tiêu đề và nội dung theo thao tác được chọn.
function openModal(title, html, narrow = false) {
    document.getElementById('modal-title').textContent = title;
    document.getElementById('modal-content').innerHTML = html;
    modal.querySelector('.modal-dialog').classList.toggle('modal-lg', !narrow);
    $('#modal').modal('show');
}
$('#modal').on('shown.bs.modal', function () {
    const first = this.querySelector('input:not([type=hidden]):not([readonly]), select, textarea');
    if (first) first.focus();
});
function field(label, name, value = '', type = 'text', attributes = '', wide = false) {
    return `<div class="form-group ${wide ? 'col-12' : 'col-md-6'}">
        <label for="field-${h(name)}">${h(label)}</label>
        <input class="form-control" id="field-${h(name)}" name="${h(name)}" type="${type}" value="${h(value)}" ${attributes}>
    </div>`;
}
function selectField(label, name, options, value, wide = false) {
    const items = Object.entries(options).map(([key, text]) => `<option value="${h(key)}" ${String(key) === String(value) ? 'selected' : ''}>${h(text)}</option>`).join('');
    return `<div class="form-group ${wide ? 'col-12' : 'col-md-6'}"><label for="field-${h(name)}">${h(label)}</label><select class="form-control" id="field-${h(name)}" name="${h(name)}">${items}</select></div>`;
}
function area(label, name, value = '', required = false) {
    return `<div class="form-group col-12"><label for="field-${h(name)}">${h(label)}</label><textarea class="form-control" id="field-${h(name)}" name="${h(name)}" rows="3" maxlength="${name === 'delivery_note' ? 2000 : 500}" ${required ? 'required' : ''}>${h(value)}</textarea></div>`;
}
function formHtml(fields, submit = 'Lưu thay đổi') {
    return `<form id="editor-form">
        <div id="form-error" class="alert alert-danger" role="alert" hidden></div>
        <div class="form-row">${fields}</div>
        <div class="text-right border-top pt-3"><button type="button" class="btn btn-secondary mr-1" data-dismiss="modal">Đóng</button><button class="btn btn-primary" type="submit">${h(submit)}</button></div>
    </form>`;
}
// Dùng chung cho CRUD: đọc FormData -> POST -> đóng modal -> tải lại bảng.
function bindSubmit(saveData) {
    document.getElementById('editor-form').addEventListener('submit', async function (event) {
        // Giữ nguyên trang và khóa nút lưu trong lúc chờ API để tránh bấm lặp.
        event.preventDefault();
        if (this.dataset.busy) return;
        const button = this.querySelector('button[type=submit]');
        const error = document.getElementById('form-error');
        error.hidden = true;
        this.dataset.busy = '1';
        button.disabled = true;
        try {
            // Lấy dữ liệu biểu mẫu theo thuộc tính name rồi giao cho hàm lưu của từng form.
            const response = await saveData(Object.fromEntries(new FormData(this)));
            $('#modal').modal('hide');
            toast(response.message);
            await load();
        } catch (exception) {
            error.textContent = exception.message;
            error.hidden = false;
            error.scrollIntoView({block: 'nearest'});
        } finally {
            delete this.dataset.busy;
            button.disabled = false;
        }
    });
}
async function shipperForm(id = null) {
    const item = id ? (await api('shippers', 'get', {id})).data : {vehicle_type: 'motorbike', max_active_orders: 5, status: 'active'};
    const fields = (id ? `<input type="hidden" name="id" value="${h(id)}">` : '') +
        field('Mã người vận chuyển *', 'shipper_code', item.shipper_code || '', 'text', 'required maxlength="20"') +
        field('Họ tên *', 'full_name', item.full_name || '', 'text', 'required maxlength="100"') +
        field('Điện thoại *', 'phone', item.phone || '', 'tel', 'required maxlength="20"') +
        field('Email', 'email', item.email || '', 'email', 'maxlength="150"') +
        selectField('Phương tiện', 'vehicle_type', vehicles, item.vehicle_type) +
        field('Biển số', 'license_plate', item.license_plate || '', 'text', 'maxlength="20"') +
        field('Số đơn đang làm tối đa *', 'max_active_orders', item.max_active_orders, 'number', 'required min="1" max="100"') +
        selectField('Trạng thái', 'status', {active: 'Hoạt động', inactive: 'Ngừng hoạt động'}, item.status) +
        '<p class="col-12 small text-muted">Số đơn đang làm gồm Đã phân công và Đang giao.</p>';
    openModal(id ? 'Sửa người vận chuyển' : 'Thêm người vận chuyển', formHtml(fields));
    bindSubmit(data => api('shippers', id ? 'update' : 'create', data, 'POST'));
}
// Có ID thì tải dữ liệu đơn để sửa. Khi tạo mới, form có sẵn COD và phí giao mặc định.
async function orderForm(id = null) {
    const item = id ? (await api('orders', 'get', {id})).data : {cod_amount: 0, shipping_fee: 25000};
    const fields = (id ? `<input type="hidden" name="id" value="${h(id)}">` : '') +
        '<div class="form-section-title">1. Thông tin đơn</div>' +
        field('Mã đơn *', 'order_code', item.order_code || '', 'text', 'required maxlength="30" ' + (id ? 'readonly' : '')) +
        field('Hàng hóa', 'package_description', item.package_description || '', 'text', 'maxlength="255"') +
        '<div class="form-section-title">2. Người gửi</div>' +
        field('Tên người gửi *', 'sender_name', item.sender_name || '', 'text', 'required maxlength="100"') +
        field('Điện thoại người gửi *', 'sender_phone', item.sender_phone || '', 'tel', 'required maxlength="20"') +
        field('Địa chỉ lấy hàng *', 'pickup_address', item.pickup_address || '', 'text', 'required maxlength="255"', true) +
        '<div class="form-section-title">3. Người nhận</div>' +
        field('Tên người nhận *', 'recipient_name', item.recipient_name || '', 'text', 'required maxlength="100"') +
        field('Điện thoại người nhận *', 'recipient_phone', item.recipient_phone || '', 'tel', 'required maxlength="20"') +
        field('Địa chỉ giao *', 'delivery_address', item.delivery_address || '', 'text', 'required maxlength="255"', true) +
        field('Thu hộ / COD (đ) *', 'cod_amount', item.cod_amount, 'number', 'required min="0" max="9999999999.99" step="0.01"') +
        field('Phí giao (đ) *', 'shipping_fee', item.shipping_fee, 'number', 'required min="0" max="9999999999.99" step="0.01"') +
        area('Ghi chú giao hàng', 'delivery_note', item.delivery_note || '');
    openModal(id ? 'Sửa đơn ' + item.order_code : 'Tạo đơn hàng', formHtml(fields));
    bindSubmit(data => api('orders', id ? 'update' : 'create', data, 'POST'));
}
function userForm(id = null) {
    const item = id ? state.items.find(item => String(item.id) === String(id)) : {is_active: 1};
    if (!item) throw new Error('Hãy làm mới danh sách tài khoản.');
    const fields = (id ? `<input type="hidden" name="id" value="${h(id)}">` : '') +
        '<input type="hidden" name="role" value="admin">' +
        field('Tên đăng nhập *', 'username', item.username || '', 'text', 'required minlength="3" maxlength="50" pattern="[a-zA-Z0-9_.-]{3,50}"') +
        field('Họ tên *', 'full_name', item.full_name || '', 'text', 'required maxlength="100"') +
        selectField('Trạng thái', 'is_active', {'1': 'Hoạt động', '0': 'Đã khóa'}, item.is_active) +
        field(id ? 'Mật khẩu mới (để trống để giữ nguyên)' : 'Mật khẩu *', 'password', '', 'password', (id ? '' : 'required ') + 'minlength="8" maxlength="72" autocomplete="new-password"', true) +
        '<p class="col-12 text-muted small">Đây là tài khoản admin. Khách hàng không cần tài khoản.</p>';
    openModal(id ? 'Sửa admin' : 'Thêm admin', formHtml(fields));
    bindSubmit(data => api('users', id ? 'update' : 'create', data, 'POST'));
}
// Tải chi tiết đơn và lịch sử từ API để dựng hộp thoại, gồm mã tra cứu dành cho khách.
async function detail(id) {
    const item = (await api('orders', 'get', {id})).data;
    const history = item.history.map(event => `<li class="list-group-item">
        <strong>${h(events[event.event_type])}</strong><small class="d-block text-muted">${dateTime(event.created_at)} · ${h(event.actor_name)}</small>
        <p class="small mb-1">${h(labels[event.old_status] || '—')} → ${h(labels[event.new_status])}</p>
        <p class="small mb-1">Người giao: ${h(event.old_shipper_name || '—')} → ${h(event.new_shipper_name || '—')}</p>
        <p class="small mb-0">${h(event.note || '')}</p>
    </li>`).join('');
    openModal('Chi tiết đơn hàng', `
        <div class="d-flex justify-content-between mb-3"><h3 class="h5">${h(item.order_code)}</h3>${badge(item.status)}</div>
        <div class="row"><div class="col-md-6 mb-3"><div class="border rounded p-3 h-100"><h4 class="h6">Người gửi</h4><p>${h(item.sender_name)} · ${h(item.sender_phone)}</p><p class="mb-0">${h(item.pickup_address)}</p></div></div>
        <div class="col-md-6 mb-3"><div class="border rounded p-3 h-100"><h4 class="h6">Người nhận</h4><p>${h(item.recipient_name)} · ${h(item.recipient_phone)}</p><p class="mb-0">${h(item.delivery_address)}</p></div></div></div>
        <p>Người vận chuyển: <strong>${h(item.shipper_name || 'Chưa phân công')}</strong></p>
        <p>Thu hộ: ${money(item.cod_amount)} · Phí: ${money(item.shipping_fee)}</p>
        <p>Hàng hóa: ${h(item.package_description || '—')}<br>Ghi chú: ${h(item.delivery_note || '—')}</p>
        <section class="alert alert-info"><h4 class="h6">Thông tin gửi cho khách hàng</h4><p class="small">Khách mở trang tra cứu và nhập hai mã, không cần đăng nhập.</p><div class="form-row">
            ${field('Mã đơn', 'share_order_code', item.order_code, 'text', 'readonly')}
            ${field('Mã tra cứu riêng', 'share_tracking_token', item.tracking_token, 'text', 'readonly')}
        </div><a href="index.php" target="_blank" rel="noopener">Mở trang khách hàng</a></section>
        <div class="mb-3">${orderActions(item, 'detail')}</div>
        <h4 class="h6">Lịch sử giao hàng</h4><ul class="list-group">${history || '<li class="list-group-item text-muted">Chưa có sự kiện giao hàng.</li>'}</ul>`);
}
async function assignmentForm(id, reassign = false) {
    // Lấy chi tiết đơn và danh sách người vận chuyển song song để mở form.
    const [orderResult, shipperResult] = await Promise.all([api('orders', 'get', {id}), api('shippers', 'options')]);
    const order = orderResult.data;
    // Chỉ hiện người đang hoạt động còn chỗ. Khi đổi người cho đơn đã gán, loại người hiện tại.
    const available = shipperResult.data.filter(item => item.status === 'active' &&
        Number(item.active_order_count) < Number(item.max_active_orders) &&
        !(reassign && order.status === 'assigned' && String(item.id) === String(order.shipper_id)));
    if (!available.length) {
        openModal('Chưa có người giao phù hợp', '<div class="alert alert-info">Không có shipper hoạt động còn chỗ nhận đơn. Xử lý đơn đang làm hoặc thêm người vận chuyển.</div>', true);
        return;
    }
    const options = {};
    available.forEach(item => options[item.id] = item.full_name + ' · ' + item.active_order_count + '/' + item.max_active_orders + ' đơn');
    const fields = `<input type="hidden" name="order_id" value="${h(id)}">` +
        selectField('Chọn người vận chuyển *', 'shipper_id', options, available[0].id, true) + area('Ghi chú', 'note');
    openModal((reassign ? 'Đổi / giao lại đơn ' : 'Phân công đơn ') + order.order_code,
        `<div class="alert alert-info">${h(order.recipient_name)}<br>${h(order.delivery_address)}</div>` + formHtml(fields, 'Xác nhận phân công'), true);
    // Gửi yêu cầu gán lần đầu hoặc đổi/giao lại. PHP quyết định có lưu được hay không.
    bindSubmit(data => api('assignments', reassign ? 'reassign' : 'assign', data, 'POST'));
}
function confirmAction(title, message, callback, reason = false) {
    openModal(title, `<p>${h(message)}</p>` + formHtml(reason ? area('Lý do / ghi chú *', 'note', '', true) : '', 'Xác nhận'), true);
    bindSubmit(callback);
}
function passwordForm() {
    const fields = field('Mật khẩu hiện tại *', 'old_password', '', 'password', 'required autocomplete="current-password"', true) +
        field('Mật khẩu mới *', 'new_password', '', 'password', 'required minlength="8" maxlength="72" autocomplete="new-password"', true) +
        field('Nhập lại mật khẩu *', 'confirm_password', '', 'password', 'required minlength="8" maxlength="72" autocomplete="new-password"', true);
    openModal('Đổi mật khẩu', formHtml(fields), true);
    bindSubmit(data => {
        if (data.new_password !== data.confirm_password) throw new Error('Hai mật khẩu mới chưa khớp.');
        return api('auth', 'password', data, 'POST');
    });
}
// Yêu cầu backend xuất CSV theo khoảng ngày đang chọn trên màn hình báo cáo.
async function exportReport() {
    const url = 'api/index.php?resource=reports&action=export&from=' + encodeURIComponent(state.from) + '&to=' + encodeURIComponent(state.to);
    const response = await fetch(url, {credentials: 'same-origin'});
    if (!response.ok) throw new Error((await response.json()).message);
    const blob = await response.blob();
    const link = document.createElement('a');
    const objectUrl = URL.createObjectURL(blob);
    link.href = objectUrl;
    link.download = 'ShipFlow_' + state.from + '_' + state.to + '.csv';
    link.click();
    setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
    toast('Đã xuất CSV để mở bằng Excel.');
}


'use strict';
// PHẦN 3: nút có data-action nào thì gọi chức năng tương ứng.
// Dùng một event listener vì bảng được tạo lại sau mỗi lần AJAX.
document.addEventListener('click', async function (event) {
    // Tìm nút mang data-action ngay cả khi người dùng bấm vào một phần tử bên trong nút.
    const button = event.target.closest('[data-action]');
    if (!button || button.disabled) return;
    const action = button.dataset.action;
    const id = button.dataset.id;
    try {
        switch (action) {
            case 'refresh':
                await load();
                break;
            case 'page':
                state.page = Number(button.dataset.page);
                await load();
                break;
            case 'detail':
                await detail(id);
                break;
            case 'create':
                if (PAGE === 'shippers') await shipperForm();
                else if (PAGE === 'users') userForm();
                else await orderForm();
                break;
            case 'edit-shipper':
                await shipperForm(id);
                break;
            case 'edit-order':
                await orderForm(id);
                break;
            case 'edit-user':
                userForm(id);
                break;
            case 'delete-shipper':
                confirmAction('Xóa người vận chuyển', 'Chỉ xóa hồ sơ chưa có phân công/lịch sử.', () => api('shippers', 'delete', {id}, 'POST'));
                break;
            case 'delete-order':
                confirmAction('Xóa đơn hàng', 'Chỉ xóa đơn mới chưa có lịch sử. Thao tác không thể hoàn tác.', () => api('orders', 'delete', {id}, 'POST'));
                break;
            case 'delete-user':
                confirmAction('Xóa admin', 'Admin có lịch sử thao tác cần được khóa thay vì xóa.', () => api('users', 'delete', {id}, 'POST'));
                break;
            case 'assign':
                await assignmentForm(id);
                break;
            case 'reassign':
                await assignmentForm(id, true);
                break;
            case 'unassign':
                confirmAction('Hủy phân công', 'Đơn trở về Chờ phân công, giữ lại lịch sử.', data => api('assignments', 'unassign', {order_id: id, ...data}, 'POST'), true);
                break;
            case 'start':
            case 'deliver':
            case 'fail':
            case 'cancel-order':
                confirmStatus(action, id);
                break;
            case 'password':
                passwordForm();
                break;
            case 'logout':
                confirmAction('Đăng xuất', 'Bạn muốn kết thúc phiên làm việc?', async () => {
                    const response = await api('auth', 'logout', {}, 'POST');
                    window.location.href = 'login.php';
                    return response;
                });
                break;
            case 'report-filter':
                state.from = document.getElementById('report-from').value;
                state.to = document.getElementById('report-to').value;
                await load();
                break;
            case 'export':
                await exportReport();
                break;
        }
    } catch (error) {
        toast(error.message, true);
    }
});
// Chuyển hành động trên nút thành trạng thái gửi tới API. Thất bại và hủy đơn cần lý do.
function confirmStatus(action, id) {
    const choices = {
        start: ['delivering', 'Bắt đầu giao', 'Xác nhận người vận chuyển bắt đầu giao?'],
        deliver: ['delivered', 'Giao thành công', 'Xác nhận người nhận đã nhận được hàng?'],
        fail: ['failed', 'Giao thất bại', 'Nhập lý do để xử lý hoặc giao lại.'],
        'cancel-order': ['cancelled', 'Hủy đơn hàng', 'Đơn sẽ đóng, lịch sử vẫn được giữ.']
    };
    const [status, title, message] = choices[action];
    const reasonRequired = status === 'failed' || status === 'cancelled';
    confirmAction(title, message, data => api('orders', 'status', {id, status, ...data}, 'POST'), reasonRequired);
}

// Bắt đầu tải màn hình sau khi các file hàm đã được nạp.
renderShell();
load();
