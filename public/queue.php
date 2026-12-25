<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../controllers/visit_controller.php';

// در صورت ارسال فرم پذیرش سریع
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'quick_admit') {
    $visitData = [
        'car_id' => $_POST['car_id'],
        'lane_number' => $_POST['lane_number'],
        'services' => $_POST['services'] ?? [],
        'notes' => $_POST['notes'] ?? ''
    ];
    createVisit($visitData);
    header('Location: queue.php');
    exit;
}

$page_title = 'صف مراجعات امروز';
require_once __DIR__ . '/../includes/header.php';

$all_visits = getTodayQueue();
$queueStats = [
    'waiting' => 0,
    'in_progress' => 0,
    'ready' => 0,
    'delivered' => 0,
    'canceled' => 0,
    'income_today' => 0,
    'total_cost_today' => 0,
    'remaining_today' => 0,
];
foreach ($all_visits as $v) {
    if (isset($queueStats[$v['status']])) $queueStats[$v['status']]++;
    $queueStats['total_cost_today'] += (int)($v['total_cost'] ?? 0);
    $queueStats['income_today'] += (int)($v['paid_amount'] ?? 0);
}
$queueStats['remaining_today'] = max(0, $queueStats['total_cost_today'] - $queueStats['income_today']);
?>

<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/queue.css">

<div class="queue-header">
    <h2> صف مراجعات امروز</h2>
    <div class="queue-stats">
        <span class="stat-pill pill-wait"><span class="num" id="sW"><?= $queueStats['waiting'] ?></span> در انتظار</span>
        <span class="stat-pill pill-prog"><span class="num" id="sP"><?= $queueStats['in_progress'] ?></span> در حال انجام</span>
        <span class="stat-pill pill-ready"><span class="num" id="sR"><?= $queueStats['ready'] ?></span> آماده</span>
        <span class="stat-pill pill-done"><span class="num" id="sD"><?= $queueStats['delivered'] ?></span> تحویل شده</span>
        <span class="stat-pill pill-income"><span class="num" id="sI"><?= number_format($queueStats['income_today']) ?></span> دریافتی</span>
        <span class="stat-pill pill-remain"><span class="num" id="sRemain"><?= number_format($queueStats['remaining_today']) ?></span> مانده</span>
    </div>
</div>

<div class="queue-toolbar">
    <div class="search-box">
        <span class="icon"><i class="fas fa-magnifying-glass"></i></span>
        <input type="text" id="qSearch" placeholder="جستجوی پلاک، مدل، مالک...">
    </div>
    <div class="refresh-info">
        <span class="refresh-dot" id="refreshDot"></span>
        <span id="lastRefresh">بروزرسانی خودکار</span>
    </div>
</div>

<div class="kanban-board" id="kanbanBoard">
    <!-- Columns rendered by JS -->
</div>

<!-- Payment Modal -->
<div class="modal-overlay" id="payModal">
    <div class="modal-box">
        <h3><i class="fas fa-credit-card"></i> ثبت پرداخت — مراجعه <span id="pmVisitId"></span></h3>
        <div style="margin:0 0 12px;font-size:0.85rem;color:var(--gray-600);">
            <div>مبلغ فاکتور: <strong id="pmTotalCost" data-raw="0"></strong> تومان</div>
            <div>پرداخت شده: <strong id="pmPaidAmount" data-raw="0" style="color:#16a34a;"></strong> تومان</div>
            <div style="font-weight:700;color:#dc2626;">باقیمانده: <strong id="pmRemaining" data-raw="0"></strong> تومان</div>
        </div>
        <form id="payForm" data-no-loading="1">
            <input type="hidden" id="pmId">
            <div style="background:var(--success-light);border:1px solid #bbf7d0;border-radius:10px;padding:10px;margin-bottom:10px;">
                <label style="font-weight:600;color:#34d399;display:block;margin-bottom:4px;"><i class="fas fa-wallet"></i> کیف پول مشتری: <span id="pmWalletBalance"></span> تومان</label>
                <input type="number" id="pmWalletAmount" min="0" step="1000" readonly aria-readonly="true" placeholder="مبلغ کسر خودکار از کیف پول" style="width:100%;">
            </div>
            <div style="background:rgba(59,130,246,.08);border:1px solid rgba(59,130,246,.3);border-radius:10px;padding:10px;margin-bottom:10px;">
                <label style="font-weight:600;color:#60a5fa;display:block;margin-bottom:4px;"><i class="fas fa-tag"></i> کد تخفیف</label>
                <div style="display:flex;gap:6px;">
                    <input type="text" id="pmDiscountCode" placeholder="کد تخفیف" style="flex:1;direction:ltr;text-transform:uppercase;">
                    <button type="button" id="pmApplyDiscount" class="btn-confirm" style="padding:6px 12px;font-size:0.8rem;">اعمال</button>
                </div>
                <div id="pmDiscountMsg" style="font-size:0.8rem;margin-top:4px;"></div>
                <input type="hidden" id="pmDiscountAmount" value="0">
                <input type="hidden" id="pmDiscountId" value="0">
            </div>
            <label>مبلغ پرداختی (تومان)<input type="number" id="pmAmount" required></label>
            <label>روش پرداخت
                <select id="pmMethod" required>
                    <option value="POS">کارتخوان</option>
                    <option value="cash">نقدی</option>
                    <option value="C2C">کارت به کارت</option>
                </select>
            </label>
            <label>شماره پیگیری<input type="text" id="pmRef" placeholder="اختیاری"></label>
            <div id="pmPaymentReview" class="financial-confirm">مبلغ پرداختی را وارد کنید تا خلاصه ثبت نمایش داده شود.</div>
            <div class="modal-btns">
                <button type="submit" class="btn-confirm">ثبت پرداخت</button>
                <button type="button" class="btn-close" onclick="closeModal('payModal')">انصراف</button>
            </div>
        </form>
    </div>
</div>

<!-- Detail Modal -->
<div class="modal-overlay" id="detailModal">
    <div class="modal-box" style="max-width:500px;">
        <h3><i class="fas fa-clipboard-list"></i> جزئیات مراجعه</h3>
        <div id="detailContent"></div>
        <div class="modal-btns" style="margin-top:1rem;">
            <button class="btn-close" onclick="closeModal('detailModal')">بستن</button>
        </div>
    </div>
</div>

<!-- Add Service Modal -->
<div class="modal-overlay" id="addServiceModal">
    <div class="modal-box" style="max-width:500px;">
        <h3><i class="fas fa-plus-circle"></i> افزودن سرویس — مراجعه <span id="asmVisitId"></span></h3>
        <div id="asmInfo" style="margin-bottom:0.8rem;font-size:0.85rem;color:var(--gray-600);"></div>
        <div id="asmServices" style="max-height:40vh;overflow-y:auto;"></div>
        <div style="background:var(--success-light);padding:8px 12px;border-radius:8px;margin-top:0.8rem;font-weight:600;color:#34d399;border:1px solid rgba(52,211,153,.35);">
            مبلغ سرویس‌های جدید: <span id="asmTotal">0</span> تومان
        </div>
        <div class="modal-btns" style="margin-top:1rem;">
            <button class="btn-confirm" id="asmSubmit">افزودن سرویس</button>
            <button class="btn-close" onclick="closeModal('addServiceModal')">انصراف</button>
        </div>
    </div>
</div>

<!-- Set Final Price Modal -->
<div class="modal-overlay" id="setPriceModal">
    <div class="modal-box" style="max-width:480px;">
        <h3><i class="fas fa-tag"></i> ثبت قیمت نهایی — مراجعه <span id="spVisitId"></span></h3>
        <div style="margin:0 0 12px;font-size:0.85rem;color:var(--gray-600);">
            قیمت خدمات قیمت‌دستی (مانند صافکاری و نقاشی) پس از انجام کار توسط اپراتور اعلام می‌شود.
        </div>
        <form id="setPriceForm" data-no-loading="1">
            <input type="hidden" id="spVisitIdInput">
            <div id="spServices" style="display:flex;flex-direction:column;gap:8px;max-height:40vh;overflow-y:auto;"></div>
            <div style="background:var(--success-light);padding:8px 12px;border-radius:8px;margin-top:0.8rem;font-weight:700;color:#34d399;border:1px solid rgba(52,211,153,.35);display:flex;justify-content:space-between;">
                <span>جمع کل فاکتور:</span><span id="spTotal">0</span>
            </div>
            <div class="modal-btns" style="margin-top:1rem;">
                <button type="submit" class="btn-confirm">ثبت قیمت‌ها</button>
                <button type="button" class="btn-close" onclick="closeModal('setPriceModal')">انصراف</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal-overlay" id="editModal">
    <div class="modal-box" style="max-width:550px;">
        <h3><i class="fas fa-pencil"></i> ویرایش مراجعه <span id="emVisitId"></span></h3>
        <form id="editForm" data-no-loading="1">
            <input type="hidden" id="emId">
            <div style="max-height:50vh;overflow-y:auto;">
                <div id="emServices"></div>
                <label>مبلغ سرویس (تومان)<input type="number" id="emCost" required></label>
                <label>مبلغ پرداختی (تومان)<input type="number" id="emPaid"></label>
                <label>روش پرداخت
                    <select id="emMethod">
                        <option value="">بدون پرداخت</option>
                        <option value="POS">کارتخوان</option>
                        <option value="cash">نقدی</option>
                        <option value="wallet">کیف پول</option>
                        <option value="C2C">کارت به کارت</option>
                    </select>
                </label>
                <label>زمان تحویل تخمینی (برای خدمات چندروزه تاریخ تحویل را انتخاب کنید)<input type="datetime-local" id="emEta"></label>
                <label>توضیحات<textarea id="emNotes" rows="3" placeholder="توضیحات..."></textarea></label>
            </div>
            <div class="modal-btns">
                <button type="submit" class="btn-confirm">ذخیره</button>
                <button type="button" class="btn-close" onclick="closeModal('editModal')">انصراف</button>
            </div>
        </form>
    </div>
</div>

<script>
const QUEUE_DATA = <?= json_encode($all_visits) ?>;
const ALL_SERVICES = <?= json_encode(
    $pdo->query('SELECT service_id, service_name FROM services WHERE is_active = 1 ORDER BY category, service_name')->fetchAll()
) ?>;

function escapeHtml(text) {
    if (!text && text !== 0) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}
function closeModal(id) {
    var el = document.getElementById(id);
    if (el) { el.classList.remove('active'); el.style.display = 'none'; }
}
const STATUS_MAP = {
    waiting: { icon: '<i class="fas fa-clock" style="color:#f59e0b"></i>', label: 'در انتظار', cls: 'col-wait', next: 'to_in_progress', btnClass: 'btn-start', btnText: '<i class="fas fa-play"></i> شروع' },
    in_progress: { icon: '<i class="fas fa-wrench" style="color:#3b82f6"></i>', label: 'در حال انجام', cls: 'col-prog', next: 'to_ready', btnClass: 'btn-ready', btnText: '<i class="fas fa-check"></i> اتمام' },
    ready: { icon: '<i class="fas fa-circle-check" style="color:#22c55e"></i>', label: 'آماده تحویل', cls: 'col-ready', next: 'to_delivered', btnClass: 'btn-deliver', btnText: '<i class="fas fa-car"></i> تحویل' },
    delivered: { icon: '<i class="fas fa-check-double" style="color:var(--gray-500)"></i>', label: 'تحویل شده', cls: 'col-done', next: null, btnClass: null, btnText: null }
};
let searchQuery = '';
let QUEUE_STATS = <?= json_encode($queueStats) ?>;

function formatMoney(value) {
    return Number(value || 0).toLocaleString('fa-IR');
}

function shortTime(value) {
    if (!value) return '';
    const date = new Date(String(value).replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) return '';
    return date.toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' });
}

/* نمایش زمان تحویل: همان‌روز / فردا / چند روز دیگر (تاریخ شمسی) */
function buildEtaHtml(v) {
    if (!v.estimated_completion_time || v.status === 'delivered') return '';
    const date = new Date(String(v.estimated_completion_time).replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) return '';
    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const targetDay = new Date(date.getFullYear(), date.getMonth(), date.getDate());
    const diffDays = Math.round((targetDay - today) / 86400000);

    // همان روز → فقط ساعت
    if (diffDays <= 0) {
        return `<span class="q-eta"><i class="fas fa-hourglass-half"></i> آماده حدود ${date.toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' })}</span>`;
    }

    // تاریخ شمسی هدف
    let jalaliTxt = '';
    try {
        if (typeof window.gregorianToJalali === 'function') {
            const j = window.gregorianToJalali(date.getFullYear(), date.getMonth() + 1, date.getDate());
            jalaliTxt = j[0] + '/' + String(j[1]).padStart(2, '0') + '/' + String(j[2]).padStart(2, '0');
        }
    } catch (e) { /* noop */ }
    if (!jalaliTxt) jalaliTxt = date.toLocaleDateString('fa-IR');

    let daysTxt;
    if (diffDays === 1) daysTxt = 'فردا';
    else daysTxt = diffDays + ' روز دیگر';

    return `<span class="q-eta q-eta-days"><i class="fas fa-hourglass-half"></i> تحویل ${daysTxt} (${jalaliTxt})</span>`;
}

function render() {
    const board = document.getElementById('kanbanBoard');
    const groups = { waiting: [], in_progress: [], ready: [], delivered: [] };
    QUEUE_DATA.forEach(v => { if (groups[v.status]) groups[v.status].push(v); });
    let html = '';
    for (const [status, info] of Object.entries(STATUS_MAP)) {
        const items = groups[status] || [];
        const filtered = searchQuery ? items.filter(v =>
            (v.plate_number||'').toLowerCase().includes(searchQuery) ||
            (v.model||'').toLowerCase().includes(searchQuery) ||
            (v.owner_name||'').toLowerCase().includes(searchQuery) ||
            (v.services_list||'').toLowerCase().includes(searchQuery)
        ) : items;
        html += `<div class="kanban-col"><div class="col-header ${info.cls}"><span class="icon">${info.icon}</span> ${info.label}<span class="badge">${filtered.length}</span></div><div class="kanban-cards" data-status="${status}">`;
        if (filtered.length === 0) html += `<div class="kanban-empty"><span class="ke-icon">${info.icon}</span>خودرویی نیست</div>`;
        filtered.forEach(v => { html += cardHtml(v, info); });
        html += '</div></div>';
    }
    board.innerHTML = html;
    updateStats(groups);
}

function cardHtml(v, info) {
    const visitDate = v.visit_date ? new Date(String(v.visit_date).replace(' ', 'T')) : null;
    const elapsed = visitDate && !Number.isNaN(visitDate.getTime()) ? Math.floor((Date.now() - visitDate.getTime()) / 60000) : 0;
    const hot = elapsed > 30;
    const timerHtml = v.status !== 'delivered' ? `<span class="q-timer${hot?' hot':''}"><i class="fas fa-clock"></i> ${elapsed > 60 ? Math.floor(elapsed/60)+'س '+elapsed%60+'د' : elapsed+' دقیقه'}</span>` : '';
    const etaHtml = buildEtaHtml(v);
    const remaining = Math.max(0, Number(v.total_cost || 0) - Number(v.paid_amount || 0));

    // آیا خدمت قیمت‌دستی (مانند صافکاری و نقاشی) بدون قیمت نهایی وجود دارد؟
    const hasUnpricedManual = Array.isArray(v.services_detail) && v.services_detail.some(s => !!(s.requires_manual_price && Number(s.final_price || 0) <= 0));
    const unpricedHint = hasUnpricedManual ? `<span class="q-unpriced"><i class="fas fa-tag"></i> قیمت نهایی ثبت نشده</span>` : `${formatMoney(v.total_cost)} <small>تومان</small>`;

    let actions = '';
    if (info.next) {
        actions += `<button class="${info.btnClass} q-primary-action" data-action="${info.next}" data-id="${v.visit_id}" draggable="false">${info.btnText}</button>`;
    } else {
        actions += `<button class="btn-detail q-primary-action" data-action="detail" data-id="${v.visit_id}" draggable="false"><i class="fas fa-clipboard-list"></i> جزئیات</button>`;
    }
    if (hasUnpricedManual) {
        actions += `<button class="btn-price" data-action="set_price" data-id="${v.visit_id}" draggable="false"><i class="fas fa-tag"></i> ثبت قیمت نهایی</button>`;
    }
    if (remaining > 0) {
        actions += `<button class="btn-pay" data-action="pay" data-id="${v.visit_id}" data-cost="${v.total_cost}" draggable="false"><i class="fas fa-credit-card"></i> پرداخت</button>`;
    }
    actions += `<div class="q-more" draggable="false">
        <button type="button" class="btn-detail q-more-toggle" aria-label="گزینه‌های بیشتر" aria-expanded="false" draggable="false"><i class="fas fa-ellipsis"></i></button>
        <div class="q-more-menu" draggable="false">
            <button type="button" data-action="detail" data-id="${v.visit_id}" draggable="false"><i class="fas fa-clipboard-list"></i> جزئیات</button>
            <button type="button" data-action="edit" data-id="${v.visit_id}" draggable="false"><i class="fas fa-pencil"></i> ویرایش</button>
            <button type="button" data-action="add_service" data-id="${v.visit_id}" draggable="false"><i class="fas fa-plus"></i> افزودن سرویس</button>
            <a href="invoice_preview.php?visit_id=${v.visit_id}" draggable="false"><i class="fas fa-receipt"></i> پیش‌فاکتور</a>
            <a href="print_receipt.php?visit_id=${v.visit_id}" target="_blank" draggable="false"><i class="fas fa-print"></i> چاپ رسید</a>
            <button type="button" class="danger" data-action="delete" data-id="${v.visit_id}" draggable="false"><i class="fas fa-trash"></i> حذف</button>
        </div>
    </div>`;
    const paidAmount = formatMoney(v.paid_amount);
    return `<div class="q-card" draggable="true" data-vid="${v.visit_id}" data-status="${v.status}">
        <div class="q-card-top" draggable="false">${plateBox(v.plate_number||'','sm')}<span class="q-pos" title="لاین ${v.lane_number || 1}">${v.queue_position||''}</span>${timerHtml}</div>
        <div class="q-body" draggable="false"><div class="q-row"><span class="icon"><i class="fas fa-car"></i></span><strong>${escapeHtml(v.model||'—')}</strong> ${escapeHtml(v.color||'')}</div>${v.owner_name ? `<div class="q-row"><span class="icon"><i class="fas fa-user"></i></span>${escapeHtml(v.owner_name)}</div>` : ''}</div>
        <div class="q-srv" draggable="false"><i class="fas fa-soap"></i> ${escapeHtml(v.services_list || 'بدون سرویس')}</div>
        ${etaHtml}
        <div class="q-footer" draggable="false"><span class="q-price">${unpricedHint}</span><span class="q-paid ${v.payment_status}">${v.payment_status==='paid'?'پرداخت شده':v.payment_status==='partial'?'جزئی':'پرداخت نشده'}</span></div>
        <div class="q-row" draggable="false" style="font-size:0.72rem;color:var(--gray-500);justify-content:space-between;"><span><i class="fas fa-coins"></i> پرداختی: ${paidAmount}</span><span>مانده: ${formatMoney(remaining)}</span></div>
        <div class="q-actions" draggable="false">${actions}</div>
    </div>`;
}

function setText(id, val) { const el=document.getElementById(id); if(el) el.textContent=val; }
function updateStats(groups) {
    setText('sW', groups.waiting.length);
    setText('sP', groups.in_progress.length);
    setText('sR', groups.ready.length);
    setText('sD', groups.delivered.length);
    if (QUEUE_STATS) {
        setText('sI', formatMoney(QUEUE_STATS.income_today));
        setText('sRemain', formatMoney(QUEUE_STATS.remaining_today));
    }
}

function plateBox(raw, size) {
    try {
        if (!raw) return '<span style="color:#94a3b8">—</span>';
        var s = String(raw).replace(/[\u06F0-\u06F9]/g, function(d){return '\u06F0\u06F1\u06F2\u06F3\u06F4\u06F5\u06F6\u06F7\u06F8\u06F9'.indexOf(d)}).replace(/[\u0660-\u0669]/g, function(d){return '\u0660\u0661\u0662\u0663\u0664\u0665\u0666\u0667\u0668\u0669'.indexOf(d)}).replace(/[\s\-_\.\/\\\u060C]+/g,'');
        var d1='',lt='',d2='',d3='';
        var m = s.match(/^(\d{1,2})([A-Za-z\u0627-\u06CC]{1,2})(\d+)$/);
        if (m) {
            d1 = m[1].length < 2 ? '0'+m[1] : m[1];
            lt = m[2].replace(/\u0643/g,'\u06A9').replace(/\u064A/g,'\u06CC');
            var rest = m[3];
            if (rest.length >= 5) { d2 = rest.substring(0,3); d3 = rest.substring(rest.length-2); }
            else if (rest.length === 4) { d2 = rest.substring(0,2); d3 = rest.substring(2); }
            else if (rest.length === 3) { d2 = rest; }
            else { d3 = rest; }
        } else {
            var p = raw.replace(/\s+/g,' ').trim().split(' ');
            if (p.length >= 3) { d1=p[0]||''; lt=p[1]||''; d2=p[2]||''; d3=p[3]||''; }
            else { d1 = raw; }
        }
        var cls = 'plate-box plate-' + (size||'md');
        return '<span class="'+cls+'" title="'+escapeHtml(raw)+'"><span class="plate-seg digits">'+escapeHtml(d1)+'</span><span class="plate-seg letter">'+escapeHtml(lt)+'</span><span class="plate-seg digits">'+escapeHtml(d2)+'</span><span class="plate-seg area digits">'+escapeHtml(d3)+'</span></span>';
    } catch(e) { return '<span style="direction:ltr;font-weight:700">'+escapeHtml(raw)+'</span>'; }
}

function closeMoreMenus(except) {
    document.querySelectorAll('.q-more.open').forEach(function(menu) {
        if (menu !== except) {
            menu.classList.remove('open');
            const toggle = menu.querySelector('.q-more-toggle');
            if (toggle) toggle.setAttribute('aria-expanded', 'false');
        }
    });
}

async function queuePost(payload) {
    const response = await fetch('<?= BASE_URL ?>/api_queue.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
    });
    const json = await response.json().catch(() => ({ ok: false, msg: 'پاسخ سرور نامعتبر است' }));
    if (!response.ok && !json.msg) json.msg = 'خطای سرور';
    return json;
}

/* --- Event Delegation: all clicks on #kanbanBoard --- */
document.getElementById('kanbanBoard').addEventListener('click', function(e) {
    const moreToggle = e.target.closest('.q-more-toggle');
    if (moreToggle) {
        e.preventDefault();
        e.stopPropagation();
        const menu = moreToggle.closest('.q-more');
        const isOpen = menu.classList.contains('open');
        closeMoreMenus(menu);
        menu.classList.toggle('open', !isOpen);
        moreToggle.setAttribute('aria-expanded', !isOpen ? 'true' : 'false');
        return;
    }

    if (e.target.closest('a[href]')) {
        closeMoreMenus();
        return;
    }

    const btn = e.target.closest('[data-action]');
    if (!btn) {
        const card = e.target.closest('.q-card');
        if (card) { e.preventDefault(); }
        closeMoreMenus();
        return;
    }
    e.preventDefault();
    e.stopPropagation();
    closeMoreMenus();
    const action = btn.dataset.action;
    const id = parseInt(btn.dataset.id);
    if (action === 'pay') openPayModal(id, parseInt(btn.dataset.cost));
    else if (action === 'detail') openDetail(id, btn);
    else if (action === 'edit') openEditModal(id, btn);
    else if (action === 'add_service') openAddServiceModal(id);
    else if (action === 'set_price') openSetPriceModal(id);
    else if (action === 'delete') deleteVisit(id, btn);
    else if (action) changeStatus(id, action, btn);
});

document.addEventListener('click', function(e) {
    if (!e.target.closest('.q-more')) closeMoreMenus();
});

/* --- Drag & Drop via delegation --- */
document.getElementById('kanbanBoard').addEventListener('dragstart', function(e) {
    const card = e.target.closest('.q-card');
    if (card) { card.classList.add('dragging'); e.dataTransfer.setData('text/plain', card.dataset.vid); }
    const btn = e.target.closest('[data-action]');
    if (btn) { e.preventDefault(); return false; }
});
document.getElementById('kanbanBoard').addEventListener('dragend', function(e) {
    const card = e.target.closest('.q-card');
    if (card) card.classList.remove('dragging');
    this.querySelectorAll('.kanban-cards').forEach(c => c.classList.remove('drag-over'));
});
document.getElementById('kanbanBoard').addEventListener('dragover', function(e) {
    const col = e.target.closest('.kanban-cards');
    if (col) { e.preventDefault(); col.classList.add('drag-over'); }
});
document.getElementById('kanbanBoard').addEventListener('dragleave', function(e) {
    const col = e.target.closest('.kanban-cards');
    if (col && !col.contains(e.relatedTarget)) col.classList.remove('drag-over');
});
document.getElementById('kanbanBoard').addEventListener('drop', function(e) {
    const col = e.target.closest('.kanban-cards');
    if (!col) return;
    e.preventDefault();
    col.classList.remove('drag-over');
    const vid = parseInt(e.dataTransfer.getData('text/plain'));
    const target = col.dataset.status;
    const card = QUEUE_DATA.find(v => v.visit_id == vid);
    if (!card || card.status === target) return;
    const actionMap = { waiting:'to_waiting', in_progress:'to_in_progress', ready:'to_ready' };
    if (actionMap[target]) changeStatus(vid, actionMap[target]);
});

async function changeStatus(id, action, btn) {
    // اگر دکمه «اتمام» یا «تحویل» زده شود ولی قیمت نهایی خدمت قیمت‌دستی ثبت نشده باشد، مسدود کن
    if (action === 'to_ready' || action === 'to_delivered') {
        const v = QUEUE_DATA.find(x => x.visit_id == id);
        if (v && Array.isArray(v.services_detail) && v.services_detail.some(s => !!(s.requires_manual_price && Number(s.final_price || 0) <= 0))) {
            showToast('ابتدا «قیمت نهایی» سرویس را ثبت کنید', 'warning');
            return;
        }
    }
    setButtonLoading(btn, true, 'ثبت وضعیت');
    try {
        const json = await queuePost({ visit_id: id, action: action });
        if (json.ok) {
            showToast(json.msg || 'وضعیت تغییر کرد', 'success');
            await loadData();
        } else {
            showToast(json.msg || 'خطا در تغییر وضعیت', 'error');
        }
    } catch (error) {
        showToast('خطا در ارتباط با سرور', 'error');
    } finally {
        setButtonLoading(btn, false);
    }
}

/* --- Pay Modal --- */
function openPayModal(id, cost) {
    const v = QUEUE_DATA.find(x => x.visit_id == id);
    const paid = v ? Number(v.paid_amount || 0) : 0;
    const remaining = Math.max(0, Number(cost) - paid);
    const wallet = v ? Number(v.wallet_balance || 0) : 0;
    
    document.getElementById('pmId').value = id;
    document.getElementById('pmVisitId').textContent = id;
    document.getElementById('pmTotalCost').textContent = Number(cost).toLocaleString('fa-IR');
    document.getElementById('pmTotalCost').dataset.raw = Number(cost);
    document.getElementById('pmPaidAmount').textContent = paid.toLocaleString('fa-IR');
    document.getElementById('pmPaidAmount').dataset.raw = paid;
    document.getElementById('pmRemaining').textContent = remaining.toLocaleString('fa-IR');
    document.getElementById('pmRemaining').dataset.raw = remaining;
    document.getElementById('pmWalletBalance').textContent = wallet.toLocaleString('fa-IR');
    document.getElementById('pmWalletAmount').value = Math.min(wallet, remaining);
    document.getElementById('pmWalletAmount').max = Math.min(wallet, remaining);
    document.getElementById('pmAmount').value = Math.max(0, remaining - Math.min(wallet, remaining));
    document.getElementById('pmDiscountCode').value = '';
    document.getElementById('pmDiscountMsg').innerHTML = '';
    document.getElementById('pmDiscountAmount').value = 0;
    document.getElementById('pmDiscountId').value = 0;
    updatePaymentReview();
    
    var el = document.getElementById('payModal');
    el.style.display = '';
    el.classList.add('active');
}

/* --- Detail Modal --- */
function openDetail(id) {
    const modal = document.getElementById('detailModal');
    fetch('<?= BASE_URL ?>/api_queue.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ visit_id: id, action: 'get' })
    }).then(r=>r.json()).then(json => {
        if (!json.ok) { showToast(json.msg || 'خطا در دریافت جزئیات', 'error'); return; }
        const v = json.visit;
        const labels = { waiting:'در انتظار', in_progress:'در حال انجام', ready:'آماده تحویل', delivered:'تحویل شده', canceled:'لغو شده' };
        const payLabels = { unpaid:'پرداخت نشده', paid:'پرداخت شده', partial:'جزئی' };
        const methodLabels = { cash:'نقد', POS:'پوز', C2C:'کارت به کارت', wallet:'کیف پول' };
        document.getElementById('detailContent').innerHTML = `<div class="detail-grid">
            <div class="detail-item"><span class="dl">پلاک</span><span class="dv">${plateBox(v.plate_number||'','sm')}</span></div>
            <div class="detail-item"><span class="dl">وضعیت</span><span class="dv">${labels[v.status]||v.status}</span></div>
            <div class="detail-item"><span class="dl">مدل</span><span class="dv">${escapeHtml(v.model||'—')}</span></div>
            <div class="detail-item"><span class="dl">رنگ</span><span class="dv">${escapeHtml(v.color||'—')}</span></div>
            <div class="detail-item"><span class="dl">مالک</span><span class="dv">${escapeHtml(v.owner_name||'—')}</span></div>
            <div class="detail-item"><span class="dl">تلفن</span><span class="dv">${escapeHtml(v.phone_number||'—')}</span></div>
            <hr class="detail-hr">
            <div class="detail-item detail-full"><span class="dl">سرویس</span><span class="dv">${escapeHtml(v.services_list||v.service_type||'—')}</span></div>
            <div class="detail-item"><span class="dl">مبلغ سرویس</span><span class="dv">${Number(v.total_cost||0).toLocaleString('fa-IR')} تومان</span></div>
            <div class="detail-item"><span class="dl">مبلغ پرداختی</span><span class="dv">${v.paid_amount ? Number(v.paid_amount).toLocaleString('fa-IR') + ' تومان' : '—'}</span></div>
            <div class="detail-item"><span class="dl">وضعیت پرداخت</span><span class="dv">${payLabels[v.payment_status]||'—'}${v.payment_method ? ' (' + (methodLabels[v.payment_method]||v.payment_method) + ')' : ''}</span></div>
            <div class="detail-item"><span class="dl">زمان ورود</span><span class="dv">${v.visit_date||'—'}</span></div>
            ${v.estimated_completion_time ? `<div class="detail-item"><span class="dl">زمان تخمینی</span><span class="dv">${escapeHtml(v.estimated_completion_time_shamsi || v.estimated_completion_time)}</span></div>` : ''}
            ${v.actual_completion_time ? `<div class="detail-item"><span class="dl">زمان واقعی</span><span class="dv">${v.actual_completion_time}</span></div>` : ''}
            ${v.notes ? `<hr class="detail-hr"><div class="detail-item detail-full"><span class="dl">توضیحات</span><span class="dv">${escapeHtml(v.notes)}</span></div>` : ''}
        </div>`;
        modal.style.display = '';
        modal.classList.add('active');
    }).catch(() => showToast('خطا در دریافت جزئیات', 'error'));
}

/* --- Set Final Price Modal (برای خدمات قیمت‌دستی مانند صافکاری و نقاشی) --- */
function openSetPriceModal(id) {
    const modal = document.getElementById('setPriceModal');
    const v = QUEUE_DATA.find(x => x.visit_id == id);
    if (!v) return;
    const unpriced = Array.isArray(v.services_detail) ? v.services_detail.filter(s => !!(s.requires_manual_price && Number(s.final_price || 0) <= 0)) : [];
    if (!unpriced.length) { showToast('سرویس بدون قیمت نهایی وجود ندارد', 'warning'); return; }

    document.getElementById('spVisitId').textContent = id;
    document.getElementById('spVisitIdInput').value = id;
    let html = '';
    unpriced.forEach((s, i) => {
        html += `<div style="display:flex;align-items:center;gap:8px;background:var(--gray-50);border:1px solid var(--border);border-radius:8px;padding:6px 10px;">
            <span style="flex:1;font-weight:600;font-size:0.85rem;color:var(--gray-800);">${escapeHtml(s.service_name)}</span>
            <input type="number" data-sid="${s.service_id}" class="sp-price-input" min="0" step="1000" placeholder="قیمت (تومان)" required style="width:140px;padding:6px 8px;border:1px solid #33456e;border-radius:6px;background:var(--surface-raised);color:var(--gray-800);direction:ltr;text-align:left;">
        </div>`;
    });
    document.getElementById('spServices').innerHTML = html;
    document.getElementById('spTotal').textContent = '—';
    modal.style.display = '';
    modal.classList.add('active');

    // به‌روزرسانی جمع با تایپ
    document.querySelectorAll('.sp-price-input').forEach(inp => {
        inp.addEventListener('input', () => recalcSpTotal());
    });
}

function recalcSpTotal() {
    let total = 0;
    document.querySelectorAll('.sp-price-input').forEach(inp => {
        const val = parseInt(String(inp.value).replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)), 10);
        if (!Number.isNaN(val)) total += val;
    });
    document.getElementById('spTotal').textContent = total.toLocaleString('fa-IR') + ' تومان';
}

document.getElementById('setPriceForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const submitBtn = e.submitter || this.querySelector('button[type="submit"]');
    const id = parseInt(document.getElementById('spVisitIdInput').value);
    const prices = {};
    let any = false;
    document.querySelectorAll('.sp-price-input').forEach(inp => {
        const sid = parseInt(inp.dataset.sid);
        const raw = String(inp.value).replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[,،٬\s]/g, '').replace('٫', '.');
        const val = parseInt(raw, 10);
        if (!Number.isNaN(val) && val >= 0) { prices[sid] = val; any = true; }
    });
    if (!any) { showToast('حداقل یک قیمت وارد کنید', 'warning'); return; }

    setButtonLoading(submitBtn, true, 'در حال ثبت');
    try {
        const json = await queuePost({ visit_id: id, action: 'set_price', service_prices: prices });
        if (json.ok) {
            showToast(json.msg || 'قیمت نهایی ثبت شد', 'success');
            closeModal('setPriceModal');
            await loadData();
        } else {
            showToast(json.msg || 'خطا در ثبت قیمت', 'error');
        }
    } catch (error) {
        showToast('خطا در ارتباط با سرور', 'error');
    } finally {
        setButtonLoading(submitBtn, false);
    }
});

/* --- Add Service Modal --- */
function openAddServiceModal(id) {
    const modal = document.getElementById('addServiceModal');
    const v = QUEUE_DATA.find(x => x.visit_id == id);
    if (!v) return;
    document.getElementById('asmVisitId').textContent = id;
    document.getElementById('asmInfo').innerHTML = `<strong>${escapeHtml(v.plate_number||'')}</strong> — ${escapeHtml(v.model||'')} | گروه: ${escapeHtml(v.type_group||'')}`;
    
    const currentServices = (v.services_list || '').split(' + ').map(s => s.trim());
    let html = '<div style="display:flex;flex-wrap:wrap;gap:6px;">';
    ALL_SERVICES.forEach(s => {
        const alreadyAdded = currentServices.includes(s.service_name);
        html += `<label style="display:flex;align-items:center;gap:4px;background:var(--gray-50);border:1px solid var(--border);border-radius:8px;padding:4px 10px;font-size:0.8rem;cursor:${alreadyAdded ? 'not-allowed' : 'pointer'};opacity:${alreadyAdded ? '0.5' : '1'};">
            <input type="checkbox" name="asm_srv[]" value="${s.service_id}" data-name="${escapeHtml(s.service_name)}" ${alreadyAdded ? 'disabled' : ''}> ${escapeHtml(s.service_name)}
        </label>`;
    });
    html += '</div>';
    document.getElementById('asmServices').innerHTML = html;

    fetch(`<?= BASE_URL ?>/api_get_model_pricing.php?model=${encodeURIComponent(v.model||'')}&tier_id=${v.tier_id||''}`)
        .then(r => r.json()).then(pr => {
            if (!pr.ok || !pr.found) return;
            const priceMap = {};
            pr.prices.forEach(p => priceMap[p.service_name] = p.price);
            document.querySelectorAll('#asmServices input[type=checkbox]:not(:disabled)').forEach(cb => {
                cb.addEventListener('change', () => {
                    let total = 0;
                    document.querySelectorAll('#asmServices input[type=checkbox]:checked').forEach(c => {
                        total += priceMap[c.dataset.name] || 0;
                    });
                    document.getElementById('asmTotal').textContent = total.toLocaleString('fa-IR');
                });
            });
        });

    document.getElementById('asmSubmit').onclick = async function() {
        const selected = Array.from(document.querySelectorAll('#asmServices input[type=checkbox]:checked')).map(cb => parseInt(cb.value));
        if (selected.length === 0) { showToast('حداقل یک سرویس انتخاب کنید', 'warning'); return; }
        setButtonLoading(this, true, 'در حال افزودن');
        try {
            const json = await queuePost({ visit_id: id, action: 'add_service', service_ids: selected });
            if (json.ok) {
                showToast(json.msg || 'سرویس اضافه شد', 'success');
                closeModal('addServiceModal');
                await loadData();
            } else {
                showToast(json.msg || 'خطا در افزودن سرویس', 'error');
            }
        } catch (error) {
            showToast('خطا در ارتباط با سرور', 'error');
        } finally {
            setButtonLoading(this, false);
        }
    };

    modal.style.display = '';
    modal.classList.add('active');
}

/* --- Edit Modal with auto-calculate --- */
function openEditModal(id) {
    const modal = document.getElementById('editModal');
    fetch('<?= BASE_URL ?>/api_queue.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ visit_id: id, action: 'get' })
    }).then(r=>r.json()).then(json => {
        if (!json.ok) { showToast(json.msg || 'خطا در دریافت جزئیات', 'error'); return; }
        const v = json.visit;
        document.getElementById('emId').value = v.visit_id;
        document.getElementById('emVisitId').textContent = v.visit_id;
        document.getElementById('emCost').value = v.total_cost || 0;
        document.getElementById('emPaid').value = v.paid_amount || 0;
        document.getElementById('emMethod').value = v.payment_method || '';
        document.getElementById('emNotes').value = v.notes || '';
        document.getElementById('emEta').value = v.estimated_completion_time ? String(v.estimated_completion_time).replace(' ', 'T').substring(0, 16) : '';
        const currentServices = (v.services_list || v.service_type || '').split(' + ').map(s => s.trim());
        const typeGroup = v.type_group || 'passenger_domestic';
        const tierId = v.tier_id || null;

        let html = '<label style="font-weight:600;margin-bottom:4px;display:block;">سرویس‌ها:</label><div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px;" id="emServiceChecks">';
        ALL_SERVICES.forEach(s => {
            const checked = currentServices.includes(s.service_name) ? 'checked' : '';
            html += `<label style="display:flex;align-items:center;gap:4px;background:var(--gray-50);border:1px solid var(--border);border-radius:8px;padding:4px 10px;font-size:0.8rem;cursor:pointer;">
                <input type="checkbox" name="em_srv[]" value="${s.service_name}" data-sid="${s.service_id}" ${checked}> ${escapeHtml(s.service_name)}
            </label>`;
        });
        html += '</div>';
        html += '<div style="background:var(--success-light);padding:6px 10px;border-radius:8px;font-size:0.85rem;font-weight:600;color:#34d399;border:1px solid rgba(52,211,153,.35);">مبلغ خودکار: <span id="emAutoTotal">0</span> تومان</div>';
        document.getElementById('emServices').innerHTML = html;

        // قیمت سرویس‌ها را از سرور بگیر
        fetch(`<?= BASE_URL ?>/api_get_model_pricing.php?model=${encodeURIComponent(v.model||'')}&tier_id=${tierId||''}`)
            .then(r=>r.json()).then(pr => {
                if (pr.ok && pr.found) {
                    const priceMap = {};
                    pr.prices.forEach(p => priceMap[p.service_name] = p.price);
                    recalcEditTotal(priceMap);
                    document.querySelectorAll('#emServiceChecks input[type=checkbox]').forEach(cb => {
                        cb.addEventListener('change', () => recalcEditTotal(priceMap));
                    });
                } else {
                    // fallback: use base prices
                    const fallbackMap = {};
                    ALL_SERVICES.forEach(s => fallbackMap[s.service_name] = 0);
                    recalcEditTotal(fallbackMap);
                    document.querySelectorAll('#emServiceChecks input[type=checkbox]').forEach(cb => {
                        cb.addEventListener('change', () => recalcEditTotal(fallbackMap));
                    });
                }
            }).catch(() => {});

        modal.style.display = '';
        modal.classList.add('active');
    });
}

function recalcEditTotal(priceMap) {
    let total = 0;
    document.querySelectorAll('#emServiceChecks input[type=checkbox]:checked').forEach(cb => {
        total += priceMap[cb.value] || 0;
    });
    const el = document.getElementById('emAutoTotal');
    if (el) el.textContent = total.toLocaleString('fa-IR');
    document.getElementById('emCost').value = total;
}

document.getElementById('editForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const submitBtn = e.submitter || this.querySelector('button[type="submit"]');
    const id = parseInt(document.getElementById('emId').value);
    const services = Array.from(document.querySelectorAll('input[name="em_srv[]"]:checked')).map(cb => cb.value);
    setButtonLoading(submitBtn, true, 'در حال ذخیره');
    try {
        const json = await queuePost({
            visit_id: id, action: 'edit_visit',
            total_cost: parseInt(document.getElementById('emCost').value),
            paid_amount: parseInt(document.getElementById('emPaid').value),
            payment_method: document.getElementById('emMethod').value || null,
            notes: document.getElementById('emNotes').value,
            estimated_completion_time: document.getElementById('emEta').value || null,
            service_type: services.join(':')
        });
        if (json.ok) {
            showToast(json.msg || 'مراجعه ویرایش شد', 'success');
            closeModal('editModal');
            await loadData();
        } else {
            showToast(json.msg || 'خطا در ویرایش مراجعه', 'error');
        }
    } catch (error) {
        showToast('خطا در ارتباط با سرور', 'error');
    } finally {
        setButtonLoading(submitBtn, false);
    }
});

/* --- Delete --- */
async function deleteVisit(id, btn) {
    const ok = await confirmAction({
        title: 'حذف مراجعه',
        message: 'این مراجعه و سرویس‌های ثبت‌شده آن حذف می‌شود. ادامه می‌دهید؟',
        confirmText: 'حذف',
        danger: true
    });
    if (!ok) return;
    setButtonLoading(btn, true, 'حذف');
    try {
        const json = await queuePost({ visit_id: id, action: 'delete' });
        if (json.ok) {
            showToast(json.msg || 'مراجعه حذف شد', 'success');
            await loadData();
        } else {
            showToast(json.msg || 'خطا در حذف مراجعه', 'error');
        }
    } catch (error) {
        showToast('خطا در ارتباط با سرور', 'error');
    } finally {
        setButtonLoading(btn, false);
    }
}

/* --- Discount Code Validation --- */
document.getElementById('pmApplyDiscount').addEventListener('click', async function() {
    const code = document.getElementById('pmDiscountCode').value.trim();
    const totalCost = parseInt(document.getElementById('pmTotalCost').dataset.raw) || 0;
    if (!code || !totalCost) { showToast('کد تخفیف را وارد کنید', 'warning'); return; }
    setButtonLoading(this, true, 'بررسی');
    try {
        const visitId = parseInt(document.getElementById('pmId').value) || 0;
        const response = await fetch(`<?= BASE_URL ?>/api_discounts.php?action=validate&code=${encodeURIComponent(code)}&total=${totalCost}&visit_id=${visitId}`);
        const json = await response.json();
        const msgEl = document.getElementById('pmDiscountMsg');
        if (json.ok) {
            const d = json.data;
            msgEl.innerHTML = `<span style="color:#16a34a;"><i class="fas fa-circle-check"></i> ${escapeHtml(d.msg)} — ${Number(d.amount).toLocaleString('fa-IR')} تومان تخفیف</span>`;
            document.getElementById('pmDiscountAmount').value = d.amount;
            document.getElementById('pmDiscountId').value = d.discount_id || 0;
            const paid = parseInt(document.getElementById('pmPaidAmount').dataset.raw) || 0;
            const remaining = Math.max(0, totalCost - d.amount - paid);
            document.getElementById('pmRemaining').textContent = remaining.toLocaleString('fa-IR');
            document.getElementById('pmRemaining').dataset.raw = remaining;
            const wallet = parseInt(document.getElementById('pmWalletBalance').textContent.replace(/[^\u06F0-\u06F90-9]/g, '').replace(/[\u06F0-\u06F9]/g, d => '0123456789'['\u06F0\u06F1\u06F2\u06F3\u06F4\u06F5\u06F6\u06F7\u06F8\u06F9'.indexOf(d)])) || 0;
            document.getElementById('pmWalletAmount').value = Math.min(wallet, remaining);
            document.getElementById('pmAmount').value = Math.max(0, remaining - Math.min(wallet, remaining));
            showToast('کد تخفیف اعمال شد', 'success');
        } else {
            msgEl.innerHTML = `<span style="color:#dc2626;"><i class="fas fa-circle-exclamation"></i> ${escapeHtml(json.msg || 'کد معتبر نیست')}</span>`;
            document.getElementById('pmDiscountAmount').value = 0;
            document.getElementById('pmDiscountId').value = 0;
            showToast(json.msg || 'کد تخفیف معتبر نیست', 'error');
        }
        updatePaymentReview();
    } catch (error) {
        showToast('خطا در بررسی کد تخفیف', 'error');
    } finally {
        setButtonLoading(this, false);
    }
});

/* --- Pay Form --- */
function paymentSummaryText() {
    const remaining = parseInt(document.getElementById('pmRemaining').dataset.raw) || 0;
    const walletAmount = parseInt(document.getElementById('pmWalletAmount').value) || 0;
    const amount = parseInt(document.getElementById('pmAmount').value) || 0;
    const discountAmount = parseInt(document.getElementById('pmDiscountAmount').value) || 0;
    const methodSelect = document.getElementById('pmMethod');
    const method = methodSelect.selectedOptions && methodSelect.selectedOptions[0] ? methodSelect.selectedOptions[0].textContent : methodSelect.value;
    const after = Math.max(0, remaining - walletAmount - amount);
    return `کیف پول: ${formatMoney(walletAmount)} تومان، ${method}: ${formatMoney(amount)} تومان، تخفیف: ${formatMoney(discountAmount)} تومان، مانده بعد از ثبت: ${formatMoney(after)} تومان`;
}

function updatePaymentReview() {
    const review = document.getElementById('pmPaymentReview');
    if (!review) return;
    review.innerHTML = `<strong>خلاصه ثبت:</strong> ${escapeHtml(paymentSummaryText())}`;
}

['pmWalletAmount', 'pmAmount', 'pmMethod'].forEach(function(id) {
    const el = document.getElementById(id);
    if (el) el.addEventListener('input', updatePaymentReview);
    if (el) el.addEventListener('change', updatePaymentReview);
});

document.getElementById('payForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const submitBtn = e.submitter || this.querySelector('button[type="submit"]');
    const id = parseInt(document.getElementById('pmId').value);
    const walletAmount = parseInt(document.getElementById('pmWalletAmount').value) || 0;
    const amount = parseInt(document.getElementById('pmAmount').value) || 0;
    const method = document.getElementById('pmMethod').value;
    const ref = document.getElementById('pmRef').value;

    if (walletAmount === 0 && amount === 0) {
        showToast('مبلغ پرداختی را وارد کنید', 'warning');
        return;
    }

    const confirmed = await confirmAction({
        title: 'ثبت پرداخت',
        message: paymentSummaryText(),
        confirmText: 'ثبت پرداخت'
    });
    if (!confirmed) return;

    const discountAmount = parseInt(document.getElementById('pmDiscountAmount').value) || 0;
    const discountId = parseInt(document.getElementById('pmDiscountId').value) || 0;
    const discountCode = document.getElementById('pmDiscountCode').value.trim();
    setButtonLoading(submitBtn, true, 'ثبت پرداخت');
    try {
        const json = await queuePost({
            visit_id: id,
            action: 'pay_split',
            paid_amount: amount,
            payment_method: method,
            reference_number: ref || null,
            discount_amount: discountAmount,
            discount_id: discountId,
            discount_code: discountCode || null
        });
        if (json.ok) {
            showToast(json.msg || 'پرداخت ثبت شد', 'success');
            closeModal('payModal');
            await loadData();
        } else {
            showToast(json.msg || 'خطا در ثبت پرداخت', 'error');
        }
    } catch (error) {
        showToast('خطا در ارتباط با سرور', 'error');
    } finally {
        setButtonLoading(submitBtn, false);
    }
});

/* --- Search --- */
document.getElementById('qSearch').addEventListener('input', function() { searchQuery = this.value.trim().toLowerCase(); render(); });

/* --- Load & Refresh --- */
async function loadData(silent) {
    silent = silent !== false;
    try {
        const response = await fetch('<?= BASE_URL ?>/api_queue.php');
        const json = await response.json();
        if (json.ok) {
            QUEUE_DATA.length = 0;
            (json.data||[]).forEach(v => QUEUE_DATA.push(v));
            if (json.stats) QUEUE_STATS = json.stats;
            render();
            document.getElementById('lastRefresh').textContent = new Date().toLocaleTimeString('fa-IR',{hour:'2-digit',minute:'2-digit'});
        } else if (!silent) {
            showToast(json.msg || 'خطا در بروزرسانی صف', 'error');
        }
    } catch (error) {
        if (!silent) showToast('خطا در ارتباط با سرور', 'error');
    }
}

/* --- Close modal on overlay click --- */
document.addEventListener('click', function(e) { if (e.target.classList.contains('modal-overlay')) { e.target.classList.remove('active'); e.target.style.display = 'none'; } });

/* --- Init --- */
render();
setInterval(loadData, 15000);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
