<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../includes/plate_helper.php';
require_once __DIR__ . '/../controllers/visit_controller.php';
$page_title = 'جزئیات مراجعه';
require_once __DIR__ . '/../includes/header.php';

$visit_id = (int)($_GET['visit_id'] ?? 0);
$visit = $visit_id ? getVisitById($visit_id) : null;

if (!$visit) {
    echo '<div class="alert error">مراجعه مورد نظر یافت نشد.</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$servicesStmt = $pdo->prepare('SELECT s.service_name, vs.final_price FROM visit_services vs JOIN services s ON vs.service_id = s.service_id WHERE vs.visit_id = ?');
$servicesStmt->execute([$visit_id]);
$visitServices = $servicesStmt->fetchAll();

$status_labels = [
    'waiting'   => 'در انتظار',
    'in_progress' => 'در حال انجام',
    'ready'     => 'آماده تحویل',
    'delivered' => 'تحویل داده شده',
    'canceled'  => 'لغو شده',
];
$payment_labels = [
    'unpaid'  => 'پرداخت نشده',
    'paid'    => 'پرداخت شده',
    'partial' => 'پرداخت جزئی',
];
$payment_method_labels = [
    'cash' => 'نقد',
    'POS'  => 'کارتخوان',
    'C2C'  => 'کارت به کارت',
    'wallet' => 'کیف پول',
];

$paymentsStmt = $pdo->prepare('SELECT * FROM visit_payments WHERE visit_id = ? ORDER BY payment_id');
$paymentsStmt->execute([$visit_id]);
$paymentList = $paymentsStmt->fetchAll();
?>

<div class="page-header">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;">
        <h2><i class="fas fa-receipt"></i> مراجعه #<?= $visit_id ?></h2>
        <div style="display:flex;gap:0.5rem;">
            <a class="btn btn-outline btn-sm" href="queue.php">بازگشت به صف</a>
            <a class="btn btn-outline btn-sm" href="invoice_preview.php?visit_id=<?= $visit_id ?>"><i class="fas fa-receipt"></i> پیش‌نمایش</a>
            <a class="btn btn-success btn-sm" href="print_receipt.php?visit_id=<?= $visit_id ?>" target="_blank"><i class="fas fa-print"></i> چاپ فاکتور</a>
        </div>
    </div>
</div>

<!-- کارت وضعیت -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem;margin-bottom:1.5rem;">
    <div class="stat-card" style="border-right-color:<?= $visit['status'] === 'ready' ? 'var(--success)' : ($visit['status'] === 'in_progress' ? 'var(--info)' : 'var(--warning)') ?>;">
        <span class="stat-icon"><?= $visit['status'] === 'ready' ? '<i class="fas fa-circle-check" style="color:#22c55e"></i>' : ($visit['status'] === 'in_progress' ? '<i class="fas fa-wrench" style="color:#3b82f6"></i>' : '<i class="fas fa-hourglass-half" style="color:#f59e0b"></i>') ?></span>
        <div class="stat-info">
            <span class="stat-number" style="font-size:1rem;"><?= $status_labels[$visit['status']] ?? $visit['status'] ?></span>
            <span class="stat-label">وضعیت سرویس</span>
        </div>
    </div>
    <div class="stat-card" style="border-right-color:<?= $visit['payment_status'] === 'paid' ? 'var(--success)' : 'var(--danger)' ?>;">
        <span class="stat-icon"><i class="fas fa-coins"></i></span>
        <div class="stat-info">
            <span class="stat-number" style="font-size:1rem;"><?= $payment_labels[$visit['payment_status']] ?? $visit['payment_status'] ?></span>
            <span class="stat-label">وضعیت پرداخت</span>
        </div>
    </div>
    <div class="stat-card total-income">
        <span class="stat-icon"><i class="fas fa-money-bill"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($visit['total_cost']) ?></span>
            <span class="stat-label">مبلغ کل (تومان)</span>
        </div>
    </div>
    <div class="stat-card" style="border-right-color:var(--info);">
        <span class="stat-icon"><i class="fas fa-clock"></i></span>
        <div class="stat-info">
            <span class="stat-number" style="font-size:1rem;"><?= jdate('H:i', strtotime($visit['visit_date'])) ?></span>
            <span class="stat-label"><?= jdate('Y/m/d', strtotime($visit['visit_date'])) ?></span>
        </div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;">
    <!-- اطلاعات خودرو -->
    <div class="box">
        <h3><i class="fas fa-car-side"></i> اطلاعات خودرو</h3>
        <div style="display:grid;gap:0.8rem;">
            <div style="display:flex;justify-content:space-between;padding:0.5rem 0;border-bottom:1px solid var(--gray-100);">
                <span class="text-muted" style="font-size:0.85rem;">پلاک</span>
                <?= plateHtml($visit['plate_number'] ?? '', 'sm') ?>
            </div>
            <div style="display:flex;justify-content:space-between;padding:0.5rem 0;border-bottom:1px solid var(--gray-100);">
                <span class="text-muted" style="font-size:0.85rem;">مدل</span>
                <span style="font-weight:600;"><?= htmlspecialchars($visit['model'] ?: '—') ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;padding:0.5rem 0;border-bottom:1px solid var(--gray-100);">
                <span class="text-muted" style="font-size:0.85rem;">رنگ</span>
                <span style="font-weight:600;"><?= htmlspecialchars($visit['color'] ?: '—') ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;padding:0.5rem 0;border-bottom:1px solid var(--gray-100);">
                <span class="text-muted" style="font-size:0.85rem;">مالک</span>
                <span style="font-weight:600;"><?= htmlspecialchars($visit['owner_name'] ?: '—') ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;padding:0.5rem 0;">
                <span class="text-muted" style="font-size:0.85rem;">تلفن</span>
                <span style="font-weight:600;direction:ltr;"><?= htmlspecialchars($visit['phone_number'] ?: '—') ?></span>
            </div>
        </div>
    </div>

    <!-- اطلاعات سرویس -->
    <div class="box">
        <h3><i class="fas fa-soap"></i> اطلاعات سرویس</h3>
        <div style="display:grid;gap:0.6rem;">
            <?php foreach ($visitServices as $srv): ?>
            <div style="display:flex;justify-content:space-between;padding:0.5rem 0.8rem;background:var(--gray-50);border-radius:8px;">
                <span style="font-weight:500;"><?= htmlspecialchars($srv['service_name']) ?></span>
                <span style="font-weight:700;color:var(--primary);"><?= number_format($srv['final_price']) ?> ت</span>
            </div>
            <?php endforeach; ?>
            <div style="display:flex;justify-content:space-between;padding:0.6rem 0.8rem;background:var(--primary-light);border-radius:8px;font-weight:700;">
                <span>جمع کل</span>
                <span style="color:var(--primary);"><?= number_format($visit['total_cost']) ?> تومان</span>
            </div>
        </div>

        <?php if ($visit['paid_amount'] > 0): ?>
        <div style="margin-top:1rem;padding:0.6rem;background:var(--success-light);border-radius:8px;display:flex;justify-content:space-between;">
            <span style="font-weight:600;color:var(--success);">پرداخت شده</span>
            <span style="font-weight:700;color:var(--success);"><?= number_format($visit['paid_amount']) ?> تومان</span>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- زمان‌ها -->
<div class="box">
    <h3><i class="fas fa-clock"></i> زمان‌بندی</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem;">
        <div style="padding:1rem;background:var(--gray-50);border-radius:10px;">
            <div style="font-size:0.8rem;color:var(--gray-400);margin-bottom:0.3rem;">زمان ورود</div>
            <div style="font-weight:700;"><?= jdate('Y/m/d H:i', strtotime($visit['visit_date'])) ?></div>
        </div>
        <?php if (!empty($visit['estimated_completion_time'])): ?>
        <div style="padding:1rem;background:var(--warning-light);border-radius:10px;">
            <div style="font-size:0.8rem;color:var(--warning);margin-bottom:0.3rem;">زمان تخمینی اتمام</div>
            <div style="font-weight:700;"><?= jdate('Y/m/d H:i', strtotime($visit['estimated_completion_time'])) ?></div>
        </div>
        <?php endif; ?>
        <?php if (!empty($visit['actual_completion_time'])): ?>
        <div style="padding:1rem;background:var(--success-light);border-radius:10px;">
            <div style="font-size:0.8rem;color:var(--success);margin-bottom:0.3rem;">زمان واقعی اتمام</div>
            <div style="font-weight:700;"><?= jdate('Y/m/d H:i', strtotime($visit['actual_completion_time'])) ?></div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- پرداخت‌ها -->
<?php if (!empty($paymentList)): ?>
<div class="box">
    <h3><i class="fas fa-credit-card"></i> تاریخچه پرداخت‌ها</h3>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr><th>زمان</th><th>روش پرداخت</th><th>مبلغ</th><th>شماره پیگیری</th></tr>
            </thead>
            <tbody>
            <?php foreach ($paymentList as $p): ?>
                <tr>
                    <td><?= jdate('Y/m/d H:i', strtotime($p['payment_date'])) ?></td>
                    <td><?= $payment_method_labels[$p['payment_method']] ?? $p['payment_method'] ?></td>
                    <td style="font-weight:700;color:var(--success);"><?= number_format($p['amount']) ?> تومان</td>
                    <td><?= htmlspecialchars($p['reference_number'] ?? '—') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($visit['notes'])): ?>
<div class="box">
    <h3><i class="fas fa-file-pen"></i> یادداشت</h3>
    <p style="color:var(--gray-600);line-height:1.8;"><?= nl2br(htmlspecialchars($visit['notes'])) ?></p>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
