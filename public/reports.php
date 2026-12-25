<?php
require_once __DIR__ . '/../includes/auth.php';
requireAccountant();
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../controllers/visit_controller.php';
$page_title = 'گزارش‌های تحلیلی';
require_once __DIR__ . '/../includes/header.php';
$from_default = date('Y-m-01');
$to_default = date('Y-m-d');
?>

<div class="page-header">
    <h2>گزارش‌های مدیریتی</h2>
</div>

<div class="box">
    <form id="report-filter-form" class="form-inline" data-no-loading="1">
        <label>از تاریخ:</label>
        <input type="date" name="from" id="report-from" value="<?= htmlspecialchars($from_default) ?>">
        <label>تا تاریخ:</label>
        <input type="date" name="to" id="report-to" value="<?= htmlspecialchars($to_default) ?>">
        <button type="submit" class="btn-primary">اعمال بازه</button>
        <button type="button" class="btn-secondary" onclick="window.print()"><i class="fas fa-print"></i> چاپ گزارش</button>
    </form>
</div>

<!-- مقایسه بازه زمانی -->
<div class="box" id="comparison-box" style="display:none;">
    <h3><i class="fas fa-scale-balanced"></i> مقایسه بازه زمانی</h3>
    <div id="comparison-content"></div>
</div>

<div class="tabs">
    <button class="tab-btn active" data-tab="tab-summary">خلاصه</button>
    <button class="tab-btn" data-tab="tab-income">درآمد</button>
    <button class="tab-btn" data-tab="tab-popular">خدمات</button>
    <button class="tab-btn" data-tab="tab-peak">ساعات</button>
</div>

<div id="tab-summary" class="tab-content active">
    <div id="report-summary" class="box">در حال بارگذاری...</div>
    <div id="report-table-container"></div>
</div>

<div id="tab-income" class="tab-content">
    <div class="box">
        <label>نوع نمایش:
            <select id="income-period" class="form-control" style="width:auto; display:inline-block;">
                <option value="daily">روزانه</option>
                <option value="weekly">هفتگی</option>
                <option value="monthly">ماهانه</option>
            </select>
        </label>
    </div>
    <div style="height:300px; background:var(--surface);border:1px solid var(--border); border-radius:16px; padding:1rem; margin-bottom:1.5rem;">
        <canvas id="incomeChart"></canvas>
    </div>
    <div id="income-table-container"></div>
</div>

<div id="tab-popular" class="tab-content">
    <div style="display:flex; flex-wrap:wrap; gap:20px;">
        <div style="flex:1; min-width:300px; background:var(--surface);border:1px solid var(--border); border-radius:16px; padding:1rem;">
            <canvas id="popularChart"></canvas>
        </div>
        <div style="flex:1; min-width:300px;" id="popular-table-container"></div>
    </div>
</div>

<div id="tab-peak" class="tab-content">
    <div style="display:flex; flex-wrap:wrap; gap:20px;">
        <div style="flex:1; min-width:300px; background:var(--surface);border:1px solid var(--border); border-radius:16px; padding:1rem;">
            <h3>ساعات اوج</h3>
            <canvas id="hourlyChart"></canvas>
        </div>
        <div style="flex:1; min-width:300px; background:var(--surface);border:1px solid var(--border); border-radius:16px; padding:1rem;">
            <h3>روزهای هفته</h3>
            <canvas id="weekdayChart"></canvas>
        </div>
    </div>
</div>

<style>
.tabs { display: flex; gap: 5px; margin-bottom: 15px; flex-wrap: wrap; }
.tab-btn { padding: 8px 16px; background: #b9abab; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition:0.2s; }
.tab-btn.active { background: #2563eb; color: white; }
.tab-btn:hover:not(.active) { background: var(--gray-200); }
.tab-content { display: none; }
.tab-content.active { display: block; }
.report-kpi-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:10px; }
.report-kpi { background:var(--gray-50); border:1px solid var(--border); border-radius:10px; padding:10px 12px; min-height:74px; display:flex; flex-direction:column; justify-content:center; }
.report-kpi strong { font-size:1.15rem; color:var(--gray-900); line-height:1.3; }
.report-kpi span { color:var(--gray-500); font-size:0.78rem; }
@media print {
    .tabs, .tab-btn, #report-filter-form button, .btn-secondary { display: none !important; }
    .tab-content { display: block !important; page-break-inside: avoid; }
    .box { break-inside: avoid; }
    body { font-size: 12pt; }
    .stats-dashboard { gap: 10px; }
}
</style>

<script src="<?= BASE_URL ?>/assets/js/chart.umd.min.js"></script>
<script>
jQueryReady(function($) {
    Chart.defaults.color = '#a9b7cf';
    Chart.defaults.borderColor = 'rgba(255, 255, 255, 0.08)';
    const $tabs = $('.tab-btn');
    const $contents = $('.tab-content');
    const $fromInput = $('#report-from');
    const $toInput = $('#report-to');
    const $summaryBox = $('#report-summary');
    const $tableContainer = $('#report-table-container');
    const $incomePeriod = $('#income-period');
    const $popularTable = $('#popular-table-container');

    let incomeChart, popularChart, hourlyChart, weekdayChart;

    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function formatMoney(value) {
        return Number(value || 0).toLocaleString('fa-IR');
    }

    function formatMinutes(value) {
        if (value === null || value === undefined || value === '') return '—';
        const minutes = Number(value) || 0;
        if (minutes < 60) return minutes.toLocaleString('fa-IR') + ' دقیقه';
        return Math.floor(minutes / 60).toLocaleString('fa-IR') + ' ساعت و ' + (minutes % 60).toLocaleString('fa-IR') + ' دقیقه';
    }

    function getFromTo() {
        return { from: $fromInput.val(), to: $toInput.val() };
    }

    function activateTab(tabId) {
        $tabs.removeClass('active');
        $contents.removeClass('active');
        $('[data-tab="' + tabId + '"]').addClass('active');
        $('#' + tabId).addClass('active');

        requestAnimationFrame(() => {
            if (tabId === 'tab-summary') loadSummary();
            else if (tabId === 'tab-income') loadIncome();
            else if (tabId === 'tab-popular') loadPopular();
            else if (tabId === 'tab-peak') loadPeak();
        });
    }

    $tabs.on('click', function() { activateTab($(this).data('tab')); });

    function loadSummary() {
        const { from, to } = getFromTo();
        $summaryBox.text('در حال بارگذاری...');
        $tableContainer.empty();
        $.getJSON('api_reports.php', { action: 'list', from: from, to: to })
            .done(function(json) {
                if (!json.ok) {
                    $summaryBox.html(`<div class="alert error">${escapeHtml(json.msg)}</div>`);
                    return;
                }
                const s = json.summary || {};
                const list = json.list || [];
                $summaryBox.html(`
                    <div class="report-kpi-grid">
                        <div class="report-kpi"><strong>${Number(s.visit_count || 0).toLocaleString('fa-IR')}</strong><span>تعداد مراجعات</span></div>
                        <div class="report-kpi"><strong>${formatMoney(s.total_cost)}</strong><span>جمع مبالغ سرویس</span></div>
                        <div class="report-kpi"><strong>${formatMoney(s.total_income)}</strong><span>جمع دریافتی</span></div>
                        <div class="report-kpi"><strong>${formatMoney(s.avg_ticket)}</strong><span>میانگین فاکتور</span></div>
                        <div class="report-kpi"><strong>${Number(s.collection_rate || 0).toLocaleString('fa-IR')}٪</strong><span>درصد وصول</span></div>
                        <div class="report-kpi"><strong>${Number((s.unpaid_count || 0) + (s.partial_count || 0)).toLocaleString('fa-IR')}</strong><span>پرونده باز مالی</span></div>
                        <div class="report-kpi"><strong>${formatMinutes(s.avg_completion_minutes)}</strong><span>میانگین زمان انجام</span></div>
                        <div class="report-kpi"><strong>${Number(s.canceled_count || 0).toLocaleString('fa-IR')}</strong><span>لغو شده</span></div>
                    </div>
                `);
                if (!list.length) {
                    $tableContainer.html('<p class="alert info">مراجعه‌ای یافت نشد</p>');
                    return;
                }
                let html = `<div class="table-wrapper"><table><thead><tr>
                    <th>تاریخ</th><th>پلاک</th><th>مدل/رنگ</th><th>مالک</th>
                    <th>سرویس</th><th>مبلغ سرویس</th><th>مبلغ پرداختی</th>
                    <th>وضعیت پرداخت</th><th>توضیحات</th></tr></thead><tbody>`;
                list.forEach(v => {
                    const modelColor = (v.model || '') + (v.color ? '/' + v.color : '');
                    const payLabels = {cash: 'نقد', POS: 'کارتخوان', wallet: 'کیف پول', C2C: 'کارت به کارت'};
                    let payStatus = 'پرداخت نشده';
                    if (v.payment_status === 'paid' && v.payment_method) {
                        payStatus = 'پرداخت شده (' + (payLabels[v.payment_method] || v.payment_method) + ')';
                    } else if (v.payment_status === 'paid') {
                        payStatus = 'پرداخت شده';
                    } else if (v.payment_status === 'partial') {
                        payStatus = v.payment_method ? 'جزئی (' + (payLabels[v.payment_method] || v.payment_method) + ')' : 'جزئی';
                    }
                    html += `<tr>
                        <td>${escapeHtml(v.visit_date_shamsi || v.visit_date)}</td>
                        <td>${escapeHtml(v.plate_number)}</td>
                        <td>${escapeHtml(modelColor)}</td>
                        <td>${escapeHtml(v.owner_name)}</td>
                        <td>${escapeHtml(v.services_list || v.service_type || '—')}</td>
                        <td>${Number(v.total_cost || 0).toLocaleString('fa-IR')}</td>
                        <td>${v.paid_amount ? Number(v.paid_amount).toLocaleString('fa-IR') : '—'}</td>
                        <td>${escapeHtml(payStatus)}</td>
                        <td>${escapeHtml(v.notes || '—')}</td>
                    </tr>`;
                });
                html += '</tbody></table></div>';
                $tableContainer.html(html);
            })
            .fail(function() { $summaryBox.text('خطا در ارتباط'); });
    }

    function loadIncome() {
        const { from, to } = getFromTo();
        const period = $incomePeriod.val();
        $('#income-table-container').html('<p style="color:#94a3b8;">در حال بارگذاری...</p>');
        $.getJSON('api_reports.php', { action: 'income', period: period, from: from, to: to })
            .done(function(json) {
                if (!json.ok) {
                    $('#income-table-container').html('<div class="alert error">' + escapeHtml(json.msg || 'خطا در دریافت اطلاعات') + '</div>');
                    return;
                }
                const data = json.data;
                const labels = data.map(d => d.period_label_shamsi || d.period_label);
                const incomeData = data.map(d => d.total_income);
                const costData = data.map(d => d.total_cost);
                const ctx = document.getElementById('incomeChart').getContext('2d');
                if (incomeChart) incomeChart.destroy();
                incomeChart = new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [
                            { label: 'درآمد (تومان)', data: incomeData, backgroundColor: '#f97316' },
                            { label: 'مبلغ سرویس', data: costData, backgroundColor: '#3b82f6' }
                        ]
                    },
                    options: { responsive: true, maintainAspectRatio: false }
                });
                let html = `<div class="table-wrapper"><table><thead><tr><th>دوره</th><th>تعداد</th><th>مبلغ کل</th><th>دریافتی</th></tr></thead><tbody>`;
                data.forEach(d => {
                    html += `<tr><td>${d.period_label_shamsi || d.period_label}</td><td>${d.visit_count}</td><td>${Number(d.total_cost).toLocaleString()}</td><td>${Number(d.total_income).toLocaleString()}</td></tr>`;
                });
                html += '</tbody></table></div>';
                $('#income-table-container').html(html);
            });
    }

    function loadPopular() {
        const { from, to } = getFromTo();
        $popularTable.html('<p style="color:#94a3b8;">در حال بارگذاری...</p>');
        $.getJSON('api_reports.php', { action: 'popular_services', from: from, to: to })
            .done(function(json) {
                if (!json.ok) {
                    $popularTable.html('<div class="alert error">' + escapeHtml(json.msg || 'خطا در دریافت اطلاعات') + '</div>');
                    return;
                }
                const data = json.data;
                const labels = data.map(d => d.service_name);
                const counts = data.map(d => d.count);
                const ctx = document.getElementById('popularChart').getContext('2d');
                if (popularChart) popularChart.destroy();
                popularChart = new Chart(ctx, {
                    type: 'pie',
                    data: {
                        labels: labels,
                        datasets: [{ data: counts, backgroundColor: ['#f97316', '#3b82f6', '#fbbf24', '#34d399', '#a78bfa', '#38bdf8'] }]
                    },
                    options: { responsive: true, plugins: { tooltip: { callbacks: { label: (ctx) => `${ctx.label}: ${ctx.raw} بار` } } } }
                });
                let html = `<div class="table-wrapper"><table><thead><tr><th>سرویس</th><th>تعداد</th><th>درآمد (تومان)</th></tr></thead><tbody>`;
                data.forEach(d => {
                    html += `<tr><td>${escapeHtml(d.service_name)}</td><td>${d.count}</td><td>${Number(d.total_income).toLocaleString()}</td></tr>`;
                });
                html += '</tbody></table></div>';
                $popularTable.html(html);
            });
    }

    function loadPeak() {
        const { from, to } = getFromTo();
        $.getJSON('api_reports.php', { action: 'peak_hours', from: from, to: to })
            .done(function(json) {
                if (!json.ok) {
                    $('#hourlyChart').parent().html('<div class="alert error">' + escapeHtml(json.msg || 'خطا در دریافت اطلاعات') + '</div>');
                    return;
                }
                const hourly = json.data.hourly;
                const weekday = json.data.weekday;
                const hourLabels = hourly.map(h => h.hour + ':00');
                const hourCounts = hourly.map(h => h.count);
                const ctxHour = document.getElementById('hourlyChart').getContext('2d');
                if (hourlyChart) hourlyChart.destroy();
                hourlyChart = new Chart(ctxHour, {
                    type: 'bar',
                    data: { labels: hourLabels, datasets: [{ label: 'تعداد مراجعه', data: hourCounts, backgroundColor: '#f97316' }] },
                    options: { responsive: true }
                });
                const dayLabels = weekday.map(d => d.day_name);
                const dayCounts = weekday.map(d => d.count);
                const ctxDay = document.getElementById('weekdayChart').getContext('2d');
                if (weekdayChart) weekdayChart.destroy();
                weekdayChart = new Chart(ctxDay, {
                    type: 'bar',
                    data: { labels: dayLabels, datasets: [{ label: 'تعداد مراجعه', data: dayCounts, backgroundColor: '#38bdf8' }] },
                    options: { responsive: true }
                });
            });
    }

    $('#report-filter-form').on('submit', function(e) {
        e.preventDefault();
        const activeTab = $('.tab-btn.active').data('tab');
        if (activeTab) activateTab(activeTab);
        loadComparison();
    });

    $incomePeriod.on('change', loadIncome);

    function loadComparison() {
        const from = $fromInput.val();
        const to = $toInput.val();
        if (!from || !to) return;

        const fromDate = new Date(from);
        const toDate = new Date(to);
        const diffDays = Math.ceil((toDate - fromDate) / (1000 * 60 * 60 * 24)) + 1;
        const prevToDate = new Date(fromDate);
        prevToDate.setDate(prevToDate.getDate() - 1);
        const prevFromDate = new Date(prevToDate);
        prevFromDate.setDate(prevFromDate.getDate() - diffDays + 1);

        const prevFrom = prevFromDate.toISOString().split('T')[0];
        const prevTo = prevToDate.toISOString().split('T')[0];

        $.when(
            $.getJSON('api_reports.php', { action: 'list', from: from, to: to }),
            $.getJSON('api_reports.php', { action: 'list', from: prevFrom, to: prevTo })
        ).done(function(currentResponse, previousResponse) {
            const current = currentResponse[0];
            const previous = previousResponse[0];
            if (!current.ok || !previous.ok) return;

            $('#comparison-box').show();

            const cur = current.summary || {};
            const prev = previous.summary || {};

            function pctChange(curVal, prevVal) {
                const c = Number(curVal) || 0;
                const p = Number(prevVal) || 0;
                if (p === 0) return c > 0 ? '<span style="color:#16a34a;">+∞</span>' : '—';
                const pct = ((c - p) / p * 100).toFixed(1);
                if (pct > 0) return '<span style="color:#16a34a;">+' + pct + '%</span>';
                if (pct < 0) return '<span style="color:#dc2626;">' + pct + '%</span>';
                return '<span style="color:#94a3b8;">0%</span>';
            }

            $('#comparison-content').html(`
                <div class="stats-dashboard">
                    <div class="stat-card">
                        <div class="stat-info">
                            <span class="stat-number">${Number(cur.visit_count || 0).toLocaleString('fa-IR')}</span>
                            <span class="stat-label">مراجعات فعلی</span>
                            <small>${pctChange(cur.visit_count, prev.visit_count)}</small>
                        </div>
                    </div>
                    <div class="stat-card total-income">
                        <div class="stat-info">
                            <span class="stat-number">${formatMoney(cur.total_income)}</span>
                            <span class="stat-label">دریافتی فعلی</span>
                            <small>${pctChange(cur.total_income, prev.total_income)}</small>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-info">
                            <span class="stat-number">${formatMoney(cur.avg_ticket)}</span>
                            <span class="stat-label">میانگین فاکتور</span>
                            <small>${pctChange(cur.avg_ticket, prev.avg_ticket)}</small>
                        </div>
                    </div>
                    <div class="stat-card ready">
                        <div class="stat-info">
                            <span class="stat-number">${Number(cur.collection_rate || 0).toLocaleString('fa-IR')}٪</span>
                            <span class="stat-label">درصد وصول</span>
                            <small>${pctChange(cur.collection_rate, prev.collection_rate)}</small>
                        </div>
                    </div>
                </div>
                <p style="color:#94a3b8;font-size:0.85rem;">بازه مقایسه: ${prevFrom} تا ${prevTo}</p>
            `);
        });
    }

    loadSummary();
    loadComparison();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
