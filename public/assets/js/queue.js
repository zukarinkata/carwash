/* ===== Queue Kanban Board ===== */
(function() {
    'use strict';

    let queueData = [];
    let searchQuery = '';
    let timerInterval = null;
    const visitTimestamps = {};

    const statusMap = {
        'to_in_progress': 'in_progress',
        'to_waiting':     'waiting',
        'to_ready':       'ready',
        'to_delivered':   'delivered',
        'to_canceled':    'canceled'
    };

    /* --- API --- */
    function getApiUrl() {
        if (typeof window.BASE_URL !== 'undefined' && window.BASE_URL !== '') {
            return window.BASE_URL + '/api_queue.php';
        }
        const path = window.location.pathname;
        return path.substring(0, path.lastIndexOf('/') + 1) + 'api_queue.php';
    }

    function apiPost(body) {
        return fetch(getApiUrl(), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body)
        }).then(r => r.json());
    }

    /* --- Load & Render --- */
    function loadQueue() {
        const indicator = document.getElementById('refreshIndicator');
        if (indicator) indicator.classList.add('loading');

        fetch(getApiUrl())
            .then(r => r.json())
            .then(json => {
                if (indicator) indicator.classList.remove('loading');
                if (json.ok) {
                    queueData = json.data || [];
                    renderBoard();
                    updateStats();
                    updateTimestamp();
                }
            })
            .catch(() => {
                if (indicator) indicator.classList.remove('loading');
            });
    }

    function renderBoard() {
        const groups = { waiting: [], in_progress: [], ready: [] };
        queueData.forEach(v => {
            if (groups[v.status]) groups[v.status].push(v);
        });

        const cols = {
            waiting:    document.getElementById('cardsWaiting'),
            in_progress: document.getElementById('cardsInProgress'),
            ready:      document.getElementById('cardsReady')
        };

        for (const [status, items] of Object.entries(groups)) {
            const filtered = filterItems(items);
            cols[status].innerHTML = filtered.length === 0
                ? emptyHtml(status)
                : filtered.map(v => cardHtml(v)).join('');
        }

        updateCounts(groups);
        bindCardEvents();
        startTimers();
    }

    function filterItems(items) {
        if (!searchQuery) return items;
        const q = searchQuery.toLowerCase();
        return items.filter(v =>
            (v.plate_number || '').toLowerCase().includes(q) ||
            (v.owner_name || '').toLowerCase().includes(q) ||
            (v.model || '').toLowerCase().includes(q) ||
            (v.service_type || '').toLowerCase().includes(q)
        );
    }

    function emptyHtml(status) {
        const msgs = {
            waiting:    'خودرویی در انتظار نیست',
            in_progress: 'خودرویی در حال انجام نیست',
            ready:      'خودرویی آماده نیست'
        };
        const icons = { waiting: '<i class="fas fa-car"></i>', in_progress: '<i class="fas fa-wrench"></i>', ready: '<i class="fas fa-sparkles"></i>' };
        return `<div class="kanban-empty"><span class="ke-icon">${icons[status]}</span>${msgs[status]}</div>`;
    }

    function cardHtml(v) {
        const cost = Number(v.service_cost).toLocaleString('fa-IR');
        const paid = v.paid_amount ? Number(v.paid_amount).toLocaleString('fa-IR') : null;
        const pClass = v.payment_status || 'unpaid';
        const paymentLabels = { unpaid: 'پرداخت نشده', paid: 'پرداخت شده', partial: 'جزئی' };
        const timer = getTimerHtml(v);

        return `<div class="q-card" draggable="true" data-id="${v.visit_id}" data-status="${v.status}">
            <div class="q-card-top">
                <div class="q-card-plate">${esc(v.plate_number)}</div>
                <div class="q-card-pos">${v.queue_position}</div>
                ${timer}
            </div>
            <div class="q-card-body">
                <div class="q-card-row"><span class="qr-icon"><i class="fas fa-car"></i></span><strong>${esc(v.model || '—')}</strong> ${esc(v.color || '')}</div>
                <div class="q-card-row"><span class="qr-icon"><i class="fas fa-user"></i></span>${esc(v.owner_name || '—')}</div>
                ${v.phone_number ? `<div class="q-card-row muted"><span class="qr-icon"><i class="fas fa-phone"></i></span>${esc(v.phone_number)}</div>` : ''}
            </div>
            <div class="q-card-service"><i class="fas fa-soap"></i> ${esc(v.service_type)}</div>
            <div class="q-card-footer">
                <span class="q-card-price">${cost} <small>تومان</small></span>
                <span class="q-card-paid ${pClass}">${paid ? paid + ' ت' : paymentLabels[pClass]}</span>
            </div>
            <div class="q-card-actions">
                ${statusActions(v)}
                ${adminActions(v)}
            </div>
        </div>`;
    }

    function esc(text) {
        if (!text && text !== 0) return '';
        const d = document.createElement('div');
        d.textContent = text;
        return d.innerHTML;
    }

    function statusActions(v) {
        const isOp = (userRole === 'admin' || userRole === 'operator');
        const isTc = (userRole === 'admin' || userRole === 'technician');
        let b = '';
        if (v.status === 'waiting' && isTc) b += `<button class="qa-btn qa-start" data-id="${v.visit_id}" data-action="to_in_progress"><i class="fas fa-play"></i> شروع</button>`;
        if (v.status === 'in_progress') {
            if (isOp) b += `<button class="qa-btn qa-back" data-id="${v.visit_id}" data-action="to_waiting">↩</button>`;
            if (isTc) b += `<button class="qa-btn qa-ready" data-id="${v.visit_id}" data-action="to_ready">✓ آماده</button>`;
        }
        if (v.status === 'ready' && isOp) b += `<button class="qa-btn qa-deliver" data-id="${v.visit_id}" data-action="to_delivered"><i class="fas fa-car"></i> تحویل</button>`;
        if (isOp && v.status !== 'delivered' && v.status !== 'canceled') b += `<button class="qa-btn qa-cancel" data-id="${v.visit_id}" data-action="to_canceled">✕</button>`;
        return b;
    }

    function adminActions(v) {
        const isOp = (userRole === 'admin' || userRole === 'operator');
        if (!isOp) return '';
        let b = '';
        b += `<button class="qa-btn qa-detail" data-id="${v.visit_id}" data-action="detail"><i class="fas fa-clipboard-list"></i></button>`;
        b += `<button class="qa-btn qa-edit" data-id="${v.visit_id}" data-action="edit"><i class="fas fa-pencil"></i></button>`;
        if (v.payment_status !== 'paid') b += `<button class="qa-btn qa-pay" data-id="${v.visit_id}" data-action="pay"><i class="fas fa-credit-card"></i></button>`;
        b += `<button class="qa-btn qa-delete" data-id="${v.visit_id}" data-action="delete"><i class="fas fa-trash"></i></button>`;
        return b;
    }

    /* --- Timer --- */
    function getTimerHtml(v) {
        if (v.status === 'delivered' || v.status === 'canceled') return '';
        if (!v.visit_date) return '';
        const key = v.visit_id;
        if (!visitTimestamps[key]) {
            visitTimestamps[key] = new Date(v.visit_date).getTime();
        }
        const elapsed = Math.floor((Date.now() - visitTimestamps[key]) / 1000);
        const m = Math.floor(elapsed / 60);
        const h = Math.floor(m / 60);
        const mins = h > 0 ? `${h}س ${m % 60}د` : `${m} دقیقه`;
        const hot = m > 30;
        return `<span class="q-card-timer ${hot ? 'hot' : ''}" data-timer="${key}"><i class="fas fa-clock"></i> ${mins}</span>`;
    }

    function startTimers() {
        if (timerInterval) clearInterval(timerInterval);
        timerInterval = setInterval(() => {
            document.querySelectorAll('[data-timer]').forEach(el => {
                const id = el.dataset.timer;
                if (!visitTimestamps[id]) return;
                const elapsed = Math.floor((Date.now() - visitTimestamps[id]) / 1000);
                const m = Math.floor(elapsed / 60);
                const h = Math.floor(m / 60);
                const mins = h > 0 ? `${h}س ${m % 60}د` : `${m} دقیقه`;
                el.textContent = `${mins}`;
                el.classList.toggle('hot', m > 30);
            });
        }, 30000);
    }

    /* --- Stats --- */
    function updateStats() {
        let w = 0, p = 0, r = 0, income = 0;
        queueData.forEach(v => {
            if (v.status === 'waiting') w++;
            else if (v.status === 'in_progress') p++;
            else if (v.status === 'ready') r++;
            if (v.paid_amount) income += Number(v.paid_amount);
        });
        setText('statWaiting', w);
        setText('statInProgress', p);
        setText('statReady', r);
        setText('statIncome', income.toLocaleString('fa-IR'));
    }

    function updateCounts(groups) {
        setText('countWaiting', groups.waiting.length);
        setText('countInProgress', groups.in_progress.length);
        setText('countReady', groups.ready.length);
    }

    function setText(id, val) {
        const el = document.getElementById(id);
        if (el) el.textContent = val;
    }

    function updateTimestamp() {
        const now = new Date();
        const t = now.getHours().toString().padStart(2,'0') + ':' + now.getMinutes().toString().padStart(2,'0');
        setText('lastUpdate', 'بروزرسانی: ' + t);
    }

    /* --- Events --- */
    function bindCardEvents() {
        document.querySelectorAll('.qa-btn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                const id = this.dataset.id;
                const action = this.dataset.action;
                if (action === 'edit') editVisit(id);
                else if (action === 'delete') deleteVisit(id);
                else if (action === 'pay') showPaymentModal(id);
                else if (action === 'detail') showDetail(id);
                else updateStatus(id, action);
            });
        });
    }

    function updateStatus(visitId, action) {
        apiPost({ visit_id: visitId, action: action }).then(json => {
            if (json.ok) loadQueue();
            else alert('خطا: ' + (json.msg || 'نامشخص'));
        }).catch(() => alert('خطا در ارتباط با سرور'));
    }

    function deleteVisit(visitId) {
        if (!confirm('آیا از حذف این مراجعه اطمینان دارید؟')) return;
        apiPost({ visit_id: visitId, action: 'delete' }).then(json => {
            if (json.ok) loadQueue();
            else alert('خطا: ' + (json.msg || 'نامشخص'));
        });
    }

    /* --- Drag & Drop --- */
    function initKanbanDragDrop() {
        document.addEventListener('dragstart', function(e) {
            const card = e.target.closest('.q-card');
            if (!card) return;
            card.classList.add('dragging');
            e.dataTransfer.setData('text/plain', card.dataset.id);
            e.dataTransfer.effectAllowed = 'move';
            requestAnimationFrame(() => card.classList.add('drag-ghost'));
        });

        document.addEventListener('dragend', function(e) {
            const card = e.target.closest('.q-card');
            if (card) {
                card.classList.remove('dragging', 'drag-ghost');
            }
            document.querySelectorAll('.kanban-cards').forEach(col => col.classList.remove('drag-over'));
        });

        document.querySelectorAll('.kanban-cards').forEach(col => {
            col.addEventListener('dragover', function(e) {
                e.preventDefault();
                e.dataTransfer.dropEffect = 'move';
                this.classList.add('drag-over');
            });
            col.addEventListener('dragleave', function(e) {
                if (!this.contains(e.relatedTarget)) {
                    this.classList.remove('drag-over');
                }
            });
            col.addEventListener('drop', function(e) {
                e.preventDefault();
                this.classList.remove('drag-over');
                const visitId = e.dataTransfer.getData('text/plain');
                const targetStatus = this.dataset.status;
                if (!visitId || !targetStatus) return;

                const card = queueData.find(v => v.visit_id == visitId);
                if (!card || card.status === targetStatus) return;

                const actionMap = {
                    'waiting':     'to_waiting',
                    'in_progress': 'to_in_progress',
                    'ready':       'to_ready'
                };
                const action = actionMap[targetStatus];
                if (action) updateStatus(visitId, action);
            });
        });
    }

    /* --- Search --- */
    function initSearch() {
        const input = document.getElementById('queueSearch');
        if (!input) return;
        let debounce;
        input.addEventListener('input', function() {
            clearTimeout(debounce);
            debounce = setTimeout(() => {
                searchQuery = this.value.trim();
                renderBoard();
            }, 200);
        });
    }

    /* --- Detail Modal --- */
    function showDetail(visitId) {
        apiPost({ visit_id: visitId, action: 'get' }).then(json => {
            if (!json.ok) { alert('خطا: ' + (json.msg || 'نامشخص')); return; }
            const v = json.visit;
            const statusLabels = { waiting:'در انتظار', in_progress:'در حال انجام', ready:'آماده تحویل', delivered:'تحویل شده', canceled:'لغو شده' };
            const payLabels = { unpaid:'پرداخت نشده', paid:'پرداخت شده', partial:'جزئی' };
            const methodLabels = { cash:'نقد', POS:'پوز', C2C:'کارت به کارت' };

            document.getElementById('detailContent').innerHTML = `
                <div class="detail-grid">
                    <div class="detail-item"><span class="dl">پلاک</span><span class="dv">${esc(v.plate_number)}</span></div>
                    <div class="detail-item"><span class="dl">وضعیت</span><span class="dv">${statusLabels[v.status] || v.status}</span></div>
                    <div class="detail-item"><span class="dl">مدل</span><span class="dv">${esc(v.model || '—')}</span></div>
                    <div class="detail-item"><span class="dl">رنگ</span><span class="dv">${esc(v.color || '—')}</span></div>
                    <div class="detail-item"><span class="dl">مالک</span><span class="dv">${esc(v.owner_name || '—')}</span></div>
                    <div class="detail-item"><span class="dl">تلفن</span><span class="dv">${esc(v.phone_number || '—')}</span></div>
                    <hr class="detail-divider">
                    <div class="detail-item detail-full"><span class="dl">سرویس</span><span class="dv">${esc(v.service_type)}</span></div>
                    <div class="detail-item"><span class="dl">مبلغ سرویس</span><span class="dv">${Number(v.service_cost).toLocaleString('fa-IR')} تومان</span></div>
                    <div class="detail-item"><span class="dl">مبلغ پرداختی</span><span class="dv">${v.paid_amount ? Number(v.paid_amount).toLocaleString('fa-IR') + ' تومان' : '—'}</span></div>
                    <div class="detail-item"><span class="dl">وضعیت پرداخت</span><span class="dv">${payLabels[v.payment_status] || '—'}${v.payment_method ? ' (' + (methodLabels[v.payment_method] || v.payment_method) + ')' : ''}</span></div>
                    <div class="detail-item"><span class="dl">زمان ورود</span><span class="dv">${v.visit_date_shamsi || '—'}</span></div>
                    ${v.estimated_completion_time_shamsi ? `<div class="detail-item"><span class="dl">زمان تخمینی</span><span class="dv">${v.estimated_completion_time_shamsi}</span></div>` : ''}
                    ${v.actual_completion_time_shamsi ? `<div class="detail-item"><span class="dl">زمان واقعی اتمام</span><span class="dv">${v.actual_completion_time_shamsi}</span></div>` : ''}
                    ${v.notes ? `<hr class="detail-divider"><div class="detail-item detail-full"><span class="dl">توضیحات</span><span class="dv">${esc(v.notes)}</span></div>` : ''}
                </div>`;
            document.getElementById('detailModal').style.display = 'flex';
        });
    }

    /* --- Edit Modal --- */
    function editVisit(visitId) {
        apiPost({ visit_id: visitId, action: 'get' }).then(json => {
            if (!json.ok) { alert('خطا: ' + (json.msg || 'نامشخص')); return; }
            const visit = json.visit;
            const currentServices = visit.service_type.split(':').map(s => s.trim());
            let html = '';
            allServices.forEach(srv => {
                const checked = currentServices.includes(srv.service_name) ? 'checked' : '';
                html += `<label>
                    <input type="checkbox" name="service_type" value="${srv.service_name}" data-price="${srv.price}" ${checked}>
                    ${srv.service_name} (${Number(srv.price).toLocaleString()} تومان)
                </label>`;
            });
            document.getElementById('editServicesContainer').innerHTML = html;
            updateEditTotal();
            document.querySelectorAll('#editServicesContainer input[type=checkbox]').forEach(cb => {
                cb.addEventListener('change', updateEditTotal);
            });
            document.getElementById('editModal').style.display = 'flex';

            document.getElementById('saveEditBtn').onclick = function() {
                const selected = Array.from(document.querySelectorAll('#editServicesContainer input[type=checkbox]:checked'))
                    .map(cb => cb.value);
                if (selected.length === 0) { alert('حداقل یک سرویس انتخاب کنید'); return; }
                apiPost({ visit_id: visitId, action: 'edit_service', service_type: selected.join(':') }).then(json => {
                    if (json.ok) { closeModal('editModal'); loadQueue(); }
                    else alert('خطا: ' + (json.msg || 'نامشخص'));
                });
            };
        });
    }

    function updateEditTotal() {
        let total = 0;
        document.querySelectorAll('#editServicesContainer input[type=checkbox][data-price]').forEach(cb => {
            if (cb.checked) total += parseInt(cb.dataset.price);
        });
        document.getElementById('editTotalCost').value = total.toLocaleString('fa-IR');
    }

    /* --- Payment Modal --- */
    function showPaymentModal(visitId) {
        const card = document.querySelector(`.q-card[data-id="${visitId}"]`);
        const modal = document.getElementById('paymentModal');
        const amountInput = document.getElementById('paidAmountInput');

        if (card) {
            const priceEl = card.querySelector('.q-card-price');
            if (priceEl) {
                amountInput.value = priceEl.textContent.replace(/[^\d]/g, '') || 0;
            }
        } else {
            amountInput.value = 0;
        }

        const oldForm = document.getElementById('paymentForm');
        const newForm = oldForm.cloneNode(true);
        oldForm.parentNode.replaceChild(newForm, oldForm);

        document.getElementById('paymentForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const method = document.querySelector('input[name="payment_method"]:checked');
            if (!method) { alert('لطفاً روش پرداخت را انتخاب کنید.'); return; }
            apiPost({
                visit_id: visitId,
                action: 'pay',
                paid_amount: document.getElementById('paidAmountInput').value,
                payment_method: method.value
            }).then(json => {
                if (json.ok) { closeModal('paymentModal'); loadQueue(); }
                else alert('خطا: ' + (json.msg || 'نامشخص'));
            });
        });

        modal.style.display = 'flex';
    }

    /* --- Init --- */
    loadQueue();
    initKanbanDragDrop();
    initSearch();
    setInterval(loadQueue, 15000);

})();
