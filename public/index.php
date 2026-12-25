<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';

// ── شروع خودکار ربات تلگرام در پس‌زمینه ──
require_once __DIR__ . '/../includes/telegram.php';
if (isTelegramEnabled()) {
    require_once __DIR__ . '/../includes/telegram_runner.php';
    $runnerStatus = tgRunnerStatus();
    if (!$runnerStatus['running'] && $runnerStatus['supported']) {
        tgRunnerStart();
    }
}

// جلوگیری از کش مرورگر
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$page_title = 'داشبورد';
require_once __DIR__ . '/../includes/header.php';

$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));

// تعداد در صف (منتظر + در حال انجام — شامل روزهای قبل هم)
$stmt = $pdo->prepare('SELECT COUNT(*) AS c
                       FROM car_visits
                       WHERE DATE(visit_date) = ?
                          OR (status IN ("waiting","in_progress") AND DATE(visit_date) < ?)');
$stmt->execute([$today, $today]);
$inQueue = (int)($stmt->fetch()['c'] ?? 0);

// تعداد آماده تحویل
$stmt = $pdo->prepare('SELECT COUNT(*) AS c 
                       FROM car_visits 
                       WHERE DATE(visit_date) = ? 
                         AND status = "ready"');
$stmt->execute([$today]);
$ready = (int)($stmt->fetch()['c'] ?? 0);

// درآمد امروز (پرداخت‌شده) — از visit_payments برای تطابق دقیق با صندوق
$stmt = $pdo->prepare('SELECT COALESCE(SUM(vp.amount),0) AS s
                       FROM visit_payments vp
                       JOIN car_visits v ON vp.visit_id = v.visit_id
                       WHERE DATE(v.visit_date) = ?');
$stmt->execute([$today]);
$income = (float)($stmt->fetch()['s'] ?? 0);

// مراجعات امروز (کل)
$stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM car_visits WHERE DATE(visit_date) = ?');
$stmt->execute([$today]);
$totalToday = (int)($stmt->fetch()['c'] ?? 0);

// تعداد کل خودروهای ثبت شده
$stmt = $pdo->query('SELECT COUNT(*) AS c FROM cars');
$totalCars = (int)($stmt->fetch()['c'] ?? 0);

// مراجعات دیروز برای مقایسه
$stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM car_visits WHERE DATE(visit_date) = ?');
$stmt->execute([$yesterday]);
$totalYesterday = (int)($stmt->fetch()['c'] ?? 0);

// درآمد دیروز
$stmt = $pdo->prepare('SELECT COALESCE(SUM(vp.amount),0) AS s
                       FROM visit_payments vp
                       JOIN car_visits v ON vp.visit_id = v.visit_id
                       WHERE DATE(v.visit_date) = ?');
$stmt->execute([$yesterday]);
$incomeYesterday = (float)($stmt->fetch()['s'] ?? 0);

// محاسبه درصد تغییرات
$visitChange = $totalYesterday > 0 ? round(($totalToday - $totalYesterday) / $totalYesterday * 100) : 0;
$incomeChange = $incomeYesterday > 0 ? round(($income - $incomeYesterday) / $incomeYesterday * 100) : 0;

// میانگین مبلغ سرویس امروز
$stmt = $pdo->prepare('SELECT AVG(total_cost) AS avg_cost FROM car_visits WHERE DATE(visit_date) = ? AND payment_status = "paid"');
$stmt->execute([$today]);
$avgServiceCost = (float)($stmt->fetch()['avg_cost'] ?? 0);

// درآمد ۷ روز گذشته برای نمودار
$chartLabels = [];
$chartIncome = [];
$chartVisits = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $chartLabels[] = date('m/d', strtotime($date));
    
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(vp.amount),0) AS s
                           FROM visit_payments vp
                           JOIN car_visits v ON vp.visit_id = v.visit_id
                           WHERE DATE(v.visit_date) = ?');
    $stmt->execute([$date]);
    $chartIncome[] = (float)($stmt->fetch()['s'] ?? 0);
    
    $stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM car_visits WHERE DATE(visit_date) = ?');
    $stmt->execute([$date]);
    $chartVisits[] = (int)($stmt->fetch()['c'] ?? 0);
}

// توزیع سرویس‌ها امروز
$stmt = $pdo->prepare('SELECT s.service_name, COUNT(*) AS c FROM visit_services vs
                        JOIN services s ON vs.service_id = s.service_id
                        JOIN car_visits v ON vs.visit_id = v.visit_id
                        WHERE DATE(v.visit_date) = ?
                        GROUP BY s.service_name');
$stmt->execute([$today]);
$serviceDistribution = $stmt->fetchAll();
$serviceLabels = [];
$serviceCounts = [];
foreach ($serviceDistribution as $s) {
    $serviceLabels[] = $s['service_name'];
    $serviceCounts[] = $s['c'];
}

// وضعیت پرداخت امروز
$stmt = $pdo->prepare('SELECT payment_status, COUNT(*) AS c FROM car_visits WHERE DATE(visit_date) = ? GROUP BY payment_status');
$stmt->execute([$today]);
$paymentStats = $stmt->fetchAll();
$paymentLabels = [];
$paymentCounts = [];
foreach ($paymentStats as $p) {
    $paymentLabels[] = $p['payment_status'] === 'paid' ? 'پرداخت شده' : ($p['payment_status'] === 'unpaid' ? 'پرداخت نشده' : 'جزئی');
    $paymentCounts[] = $p['c'];
}

// وضعیت شیفت فعلی
require_once __DIR__ . '/../controllers/settlement_controller.php';
$openShift = getOpenShift();

// خلاصه بدهکاران (هشدار برای داشبورد)
$debtSummary = getDebtorsSummary();
$shiftStatus = null;
if ($openShift) {
    $shiftDuration = (int)((time() - strtotime($openShift['start_time'])) / 60);
    $shiftStatus = [
        'type' => $openShift['shift_type'] === 'morning' ? 'صبح' : ($openShift['shift_type'] === 'evening' ? 'عصر' : 'تمام‌وقت'),
        'operator' => $openShift['username'],
        'hours' => floor($shiftDuration / 60),
        'mins' => $shiftDuration % 60,
        'opening_cash' => $openShift['opening_cash']
    ];
}

// خودروهای منتظر طولانی (بیش از ۳۰ دقیقه)
$stmt = $pdo->prepare('SELECT v.visit_id, c.plate_number, c.model, c.owner_name,
                       TIMESTAMPDIFF(MINUTE, v.visit_date, NOW()) AS wait_minutes
                       FROM car_visits v
                       JOIN cars c ON v.car_id = c.car_id
                       WHERE DATE(v.visit_date) = ? AND v.status IN ("waiting", "in_progress")
                       HAVING wait_minutes > 30
                       ORDER BY wait_minutes DESC
                       LIMIT 5');
$stmt->execute([$today]);
$longWaiters = $stmt->fetchAll();

// آخرین ۵ مراجعه
$stmt = $pdo->prepare('SELECT v.visit_id, v.status, v.total_cost, v.visit_date, v.payment_status,
                       c.plate_number, c.model,
                       (SELECT GROUP_CONCAT(s.service_name SEPARATOR " + ") FROM visit_services vs JOIN services s ON vs.service_id = s.service_id WHERE vs.visit_id = v.visit_id) AS services_list
                       FROM car_visits v
                       JOIN cars c ON v.car_id = c.car_id
                       WHERE DATE(v.visit_date) = ?
                       ORDER BY v.visit_id DESC
                       LIMIT 5');
$stmt->execute([$today]);
$recentVisits = $stmt->fetchAll();
?>

<div class="page-header">
    <h2>داشبورد مدیریت</h2>
</div>

<?php
$role = getCurrentRole();
if ($role === 'accountant') {
    $focusTitle = 'تمرکز امروز: دریافت و تسویه';
    $focusText = 'پرداخت‌ها، بدهکاران و وضعیت صندوق را از همین مسیر کنترل کنید.';
    $focusActions = [
        ['href' => BASE_URL . '/settlement.php', 'class' => 'btn btn-success', 'icon' => 'fa-coins', 'label' => 'صندوق'],
        ['href' => BASE_URL . '/debtors.php', 'class' => 'btn', 'icon' => 'fa-scale-balanced', 'label' => 'بدهکاران'],
        ['href' => BASE_URL . '/wallet.php', 'class' => 'btn', 'icon' => 'fa-wallet', 'label' => 'کیف پول'],
        ['href' => BASE_URL . '/reports.php', 'class' => 'btn btn-outline', 'icon' => 'fa-chart-bar', 'label' => 'گزارش'],
    ];
} elseif ($role === 'operator') {
    $focusTitle = 'تمرکز امروز: پذیرش و صف';
    $focusText = 'ثبت سریع، پیگیری صف و نوبت‌ها مسیرهای اصلی شیفت شما هستند.';
    $focusActions = [
        ['href' => BASE_URL . '/reception.php?tab=fast', 'class' => 'btn btn-success', 'icon' => 'fa-bolt', 'label' => 'پذیرش سریع'],
        ['href' => BASE_URL . '/reception.php?tab=visit', 'class' => 'btn', 'icon' => 'fa-plus', 'label' => 'مراجعه جدید'],
        ['href' => BASE_URL . '/queue.php', 'class' => 'btn', 'icon' => 'fa-clipboard-list', 'label' => 'مدیریت صف'],
        ['href' => BASE_URL . '/appointments.php', 'class' => 'btn btn-outline', 'icon' => 'fa-calendar-check', 'label' => 'نوبت‌ها'],
    ];
} elseif ($role === 'admin') {
    $focusTitle = 'تمرکز امروز: کنترل عملیات';
    $focusText = 'صف، صندوق و تنظیمات کلیدی سامانه را از همین بخش دنبال کنید.';
    $focusActions = [
        ['href' => BASE_URL . '/queue.php', 'class' => 'btn btn-success', 'icon' => 'fa-clipboard-list', 'label' => 'صف'],
        ['href' => BASE_URL . '/reception.php?tab=fast', 'class' => 'btn', 'icon' => 'fa-bolt', 'label' => 'ثبت سریع'],
        ['href' => BASE_URL . '/settlement.php', 'class' => 'btn', 'icon' => 'fa-coins', 'label' => 'صندوق'],
        ['href' => BASE_URL . '/admin/settings.php', 'class' => 'btn btn-outline', 'icon' => 'fa-gear', 'label' => 'تنظیمات'],
    ];
} else {
    $focusTitle = 'تمرکز امروز: پیگیری کارهای مجاز';
    $focusText = 'دسترسی‌های عمومی و اطلاعات عملیاتی در دسترس شما هستند.';
    $focusActions = [
        ['href' => BASE_URL . '/queue.php', 'class' => 'btn btn-success', 'icon' => 'fa-clipboard-list', 'label' => 'صف'],
        ['href' => BASE_URL . '/all_cars.php', 'class' => 'btn', 'icon' => 'fa-database', 'label' => 'بانک خودرو'],
        ['href' => BASE_URL . '/price_check.php', 'class' => 'btn', 'icon' => 'fa-tags', 'label' => 'قیمت'],
        ['href' => BASE_URL . '/guide.php', 'class' => 'btn btn-outline', 'icon' => 'fa-circle-question', 'label' => 'راهنما'],
    ];
}
?>
<div class="role-focus">
    <div>
        <h3><i class="fas fa-location-arrow"></i> <?= htmlspecialchars($focusTitle) ?></h3>
        <p><?= htmlspecialchars($focusText) ?></p>
    </div>
    <div class="role-focus-actions">
        <?php foreach ($focusActions as $action): ?>
            <a class="<?= htmlspecialchars($action['class']) ?>" href="<?= htmlspecialchars($action['href']) ?>"><i class="fas <?= htmlspecialchars($action['icon']) ?>"></i> <?= htmlspecialchars($action['label']) ?></a>
        <?php endforeach; ?>
    </div>
</div>

<!-- آمار کلی -->
<div class="stats-dashboard">
    <div class="stat-card waiting">
        <span class="stat-icon"><i class="fas fa-car"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= $inQueue ?></span>
            <span class="stat-label">در صف</span>
        </div>
    </div>
    <div class="stat-card ready">
        <span class="stat-icon"><i class="fas fa-circle-check" style="color:#22c55e"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= $ready ?></span>
            <span class="stat-label">آماده تحویل</span>
        </div>
    </div>
    <div class="stat-card total-income">
        <span class="stat-icon"><i class="fas fa-coins" style="color:#8b5cf6"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($income) ?></span>
            <span class="stat-label">درآمد امروز (تومان)</span>
            <?php if ($incomeChange != 0): ?>
                <span style="font-size:0.75rem; color: <?= $incomeChange > 0 ? '#16a34a' : '#dc2626' ?>">
                    <?= $incomeChange > 0 ? '▲' : '▼' ?> <?= abs($incomeChange) ?>%
                </span>
            <?php endif; ?>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><i class="fas fa-chart-bar" style="color:#6366f1"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= $totalToday ?></span>
            <span class="stat-label">مراجعات امروز</span>
            <?php if ($visitChange != 0): ?>
                <span style="font-size:0.75rem; color: <?= $visitChange > 0 ? '#16a34a' : '#dc2626' ?>">
                    <?= $visitChange > 0 ? '▲' : '▼' ?> <?= abs($visitChange) ?>%
                </span>
            <?php endif; ?>
        </div>
    </div>
    <div class="stat-card total-cars">
        <span class="stat-icon"><i class="fas fa-car-side" style="color:#14b8a6"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($totalCars) ?></span>
            <span class="stat-label">کل خودروها</span>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><i class="fas fa-chart-line" style="color:#f59e0b"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($avgServiceCost) ?></span>
            <span class="stat-label">میانگین سرویس (تومان)</span>
        </div>
    </div>
</div>

<!-- وضعیت شیفت و هشدارها -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:1rem;margin-bottom:1.5rem;">
    <!-- وضعیت شیفت -->
    <div style="background:<?= $shiftStatus ? 'var(--success-light)' : 'var(--warning-light)' ?>;border:1px solid <?= $shiftStatus ? 'rgba(52,211,153,.35)' : 'rgba(251,191,36,.35)' ?>;border-radius:12px;padding:1rem;">
        <h3 style="margin:0 0 0.5rem 0;font-size:0.95rem;"><?= $shiftStatus ? '<i class="fas fa-clock" style="color:#16a34a;"></i> شیفت فعال' : '<i class="fas fa-clock" style="color:#fbbf24;"></i> شیفت فعال نیست' ?></h3>
        <?php if ($shiftStatus): ?>
            <p style="margin:0.2rem 0;font-size:0.85rem;"><strong>نوع:</strong> <?= $shiftStatus['type'] ?> | <strong>اپراتور:</strong> <?= htmlspecialchars($shiftStatus['operator']) ?></p>
            <p style="margin:0.2rem 0;font-size:0.85rem;"><strong>مدت:</strong> <?= $shiftStatus['hours'] > 0 ? $shiftStatus['hours'] . ' ساعت و ' : '' ?><?= $shiftStatus['mins'] ?> دقیقه | <strong>موجودی:</strong> <?= number_format($shiftStatus['opening_cash']) ?> ت</p>
        <?php else: ?>
            <p style="margin:0;font-size:0.85rem;color:#fbbf24;">شیفتی باز نیست. <a href="<?= BASE_URL ?>/settlement.php" style="color:#34d399;">باز کردن شیفت</a></p>
        <?php endif; ?>
    </div>

    <!-- هشدار انتظار طولانی -->
    <div style="background:<?= !empty($longWaiters) ? 'var(--danger-light)' : 'var(--gray-50)' ?>;border:1px solid <?= !empty($longWaiters) ? 'rgba(248,113,113,.35)' : 'var(--border)' ?>;border-radius:12px;padding:1rem;">
        <h3 style="margin:0 0 0.5rem 0;font-size:0.95rem;"><?= !empty($longWaiters) ? '<i class="fas fa-exclamation-triangle" style="color:#dc2626;"></i> انتظار طولانی' : '<i class="fas fa-check-circle" style="color:#22c55e;"></i> بدون هشدار' ?></h3>
        <?php if (!empty($longWaiters)): ?>
            <?php foreach ($longWaiters as $lw): ?>
                <p style="margin:0.2rem 0;font-size:0.85rem;"><?= htmlspecialchars($lw['plate_number']) ?> - <?= htmlspecialchars($lw['model'] ?? '') ?> (<?= $lw['wait_minutes'] ?> دقیقه)</p>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="margin:0;font-size:0.85rem;color:var(--gray-500);">همه خودروها در زمان مناسب سرویس داده می‌شوند.</p>
        <?php endif; ?>
    </div>

    <!-- هشدار بدهکاران -->
    <div style="background:<?= $debtSummary['total_remaining'] > 0 ? 'var(--danger-light)' : 'var(--success-light)' ?>;border:1px solid <?= $debtSummary['total_remaining'] > 0 ? 'rgba(248,113,113,.35)' : 'rgba(52,211,153,.35)' ?>;border-radius:12px;padding:1rem;">
        <h3 style="margin:0 0 0.5rem 0;font-size:0.95rem;">
            <?php if ($debtSummary['total_remaining'] > 0): ?>
                <i class="fas fa-scale-balance" style="color:#dc2626;"></i> بدهکاران
            <?php else: ?>
                <i class="fas fa-check-circle" style="color:#22c55e;"></i> بدون بدهکار
            <?php endif; ?>
        </h3>
        <?php if ($debtSummary['total_remaining'] > 0): ?>
            <p style="margin:0.2rem 0;font-size:0.85rem;color:#f87171;"><strong><?= $debtSummary['debtor_count'] ?></strong> مشتری بدهکار</p>
            <p style="margin:0.2rem 0;font-size:0.85rem;color:#dc2626;font-weight:700;"><?= number_format($debtSummary['total_remaining']) ?> تومان باقی‌مانده</p>
            <a href="<?= BASE_URL ?>/debtors.php" style="font-size:0.85rem;color:#dc2626;font-weight:600;">مشاهده لیست ←</a>
        <?php else: ?>
            <p style="margin:0;font-size:0.85rem;color:#34d399;">همه مراجعات تسویه شده‌اند.</p>
        <?php endif; ?>
    </div>
</div>

<!-- آخرین فعالیت‌ها -->
<?php if (!empty($recentVisits)): ?>
<div class="box" style="margin-bottom:1.5rem;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.8rem;">
        <h3 style="margin:0;"><i class="fas fa-clock-rotate-left"></i> آخرین مراجعات امروز</h3>
        <a href="<?= BASE_URL ?>/queue.php" style="font-size:0.85rem;color:#3b82f6;">مشاهده صف <i class="fas fa-arrow-left"></i></a>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px;">
        <?php
        $statusColors = ['waiting' => '#f59e0b', 'in_progress' => '#3b82f6', 'ready' => '#22c55e', 'delivered' => '#94a3b8', 'canceled' => '#dc2626'];
        $statusLabels = ['waiting' => 'در انتظار', 'in_progress' => 'در حال انجام', 'ready' => 'آماده', 'delivered' => 'تحویل شده', 'canceled' => 'لغو شده'];
        foreach ($recentVisits as $rv):
            $sc = $statusColors[$rv['status']] ?? '#94a3b8';
        ?>
            <div style="background:var(--surface);border:1px solid var(--border);border-radius:8px;padding:8px 12px;border-right:3px solid <?= $sc ?>;">
                <div style="font-weight:600;font-size:0.85rem;"><?= htmlspecialchars($rv['plate_number']) ?></div>
                <div style="font-size:0.75rem;color:var(--gray-500);"><?= htmlspecialchars($rv['model'] ?? '') ?> | <?= $statusLabels[$rv['status']] ?? $rv['status'] ?></div>
                <div style="font-size:0.75rem;color:var(--gray-500);"><?= number_format($rv['total_cost']) ?> تومان</div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- نمودارها -->
<div class="dashboard-charts">
    <div class="chart-box">
        <h3><i class="fas fa-chart-line"></i> درآمد ۷ روز گذشته</h3>
        <canvas id="incomeChart"></canvas>
    </div>
    <div class="chart-box">
        <h3><i class="fas fa-chart-bar"></i> تعداد مراجعات ۷ روز گذشته</h3>
        <canvas id="visitsChart"></canvas>
    </div>
    <div class="chart-box">
        <h3><i class="fas fa-chart-pie"></i> وضعیت پرداخت امروز</h3>
        <canvas id="paymentChart"></canvas>
    </div>
    <div class="chart-box">
        <h3><i class="fas fa-wrench"></i> توزیع سرویس‌ها امروز</h3>
        <canvas id="serviceChart"></canvas>
    </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/chart.umd.min.js"></script>
<script>
jQueryReady(function($) {
    const incomeData = <?= json_encode($chartIncome) ?>;
    const visitsData = <?= json_encode($chartVisits) ?>;
    const labels = <?= json_encode($chartLabels) ?>;
    const serviceLabels = <?= json_encode($serviceLabels) ?>;
    const serviceCounts = <?= json_encode($serviceCounts) ?>;
    const paymentLabels = <?= json_encode($paymentLabels) ?>;
    const paymentCounts = <?= json_encode($paymentCounts) ?>;

    Chart.defaults.color = '#a9b7cf';
    Chart.defaults.borderColor = 'rgba(255, 255, 255, 0.08)';

    // نمودار درآمد
    new Chart(document.getElementById('incomeChart'), {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'درآمد (تومان)',
                data: incomeData,
                backgroundColor: 'rgba(249, 115, 22, 0.75)',
                borderColor: 'rgba(249, 115, 22, 1)',
                borderWidth: 1,
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { callback: v => v.toLocaleString('fa-IR') } }
            }
        }
    });

    // نمودار مراجعات
    new Chart(document.getElementById('visitsChart'), {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'تعداد مراجعه',
                data: visitsData,
                borderColor: 'rgba(249, 115, 22, 1)',
                backgroundColor: 'rgba(249, 115, 22, 0.12)',
                fill: true,
                tension: 0.4,
                pointRadius: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true } }
        }
    });

    // نمودار وضعیت پرداخت
    if (paymentLabels.length > 0) {
        new Chart(document.getElementById('paymentChart'), {
            type: 'doughnut',
            data: {
                labels: paymentLabels,
                datasets: [{
                    data: paymentCounts,
                    backgroundColor: ['#34d399', '#f87171', '#fbbf24']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }

    // نمودار توزیع سرویس‌ها
    if (serviceLabels.length > 0) {
        new Chart(document.getElementById('serviceChart'), {
            type: 'pie',
            data: {
                labels: serviceLabels,
                datasets: [{
                    data: serviceCounts,
                    backgroundColor: ['#3b82f6', '#a78bfa', '#38bdf8', '#f97316', '#34d399']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }
});

// بروزرسانی خودکار هر ۳۰ ثانیه با AJAX
setInterval(function() {
    $.getJSON('<?= BASE_URL ?>/api_dashboard.php')
        .done(function(json) {
            if (!json.ok) return;
            $('.stat-card').each(function() {
                const label = $(this).find('.stat-label').text();
                const $num = $(this).find('.stat-number');
                if (!$num.length) return;
                if (label.includes('در صف')) $num.text(json.in_queue);
                else if (label.includes('آماده')) $num.text(json.ready);
                else if (label.includes('درآمد')) $num.text(json.income_fmt);
                else if (label.includes('مراجعات امروز')) $num.text(json.total_today);
            });
        });
}, 30000);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
