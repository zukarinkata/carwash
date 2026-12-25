<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../includes/plate_helper.php';
require_once __DIR__ . '/../controllers/car_controller.php';
$page_title = 'تاریخچه خودرو';
require_once __DIR__ . '/../includes/header.php';

$car_id = (int)($_GET['car_id'] ?? 0);
$car = $car_id ? getCarById($car_id) : null;

if (!$car) {
    echo '<div class="alert error">خودرو یافت نشد.</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$visits = getCarVisits($car_id);
$totalSpent = array_sum(array_column($visits, 'total_cost'));
$visitCount = count($visits);
?>

<div class="page-header">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;">
        <h2>📜 تاریخچه خودرو</h2>
        <div style="display:flex;gap:0.5rem;">
            <a class="btn btn-outline btn-sm" href="reception.php?tab=cars">بازگشت</a>
            <a class="btn btn-success btn-sm" href="reception.php?tab=visit&car_id=<?= $car_id ?>"><i class="fas fa-plus"></i> مراجعه جدید</a>
        </div>
    </div>
</div>

<!-- اطلاعات خودرو -->
<div class="box">
    <div style="display:flex;align-items:center;gap:1.5rem;flex-wrap:wrap;">
        <?= plateHtml($car['plate_number'], 'lg') ?>
        <div>
            <div style="font-weight:700;font-size:1.1rem;"><?= htmlspecialchars($car['model'] ?? '—') ?> <?= $car['color'] ? '· ' . htmlspecialchars($car['color']) : '' ?></div>
            <div style="color:var(--gray-400);font-size:0.85rem;">
                <?= htmlspecialchars($car['owner_name'] ?? '—') ?>
                <?php if ($car['phone_number']): ?>
                    · <span style="direction:ltr;"><?= htmlspecialchars($car['phone_number']) ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div style="margin-right:auto;display:flex;gap:1rem;">
            <div style="text-align:center;padding:0.5rem 1rem;background:var(--primary-light);border-radius:10px;">
                <div style="font-size:1.5rem;font-weight:800;color:var(--primary);"><?= $visitCount ?></div>
                <div style="font-size:0.75rem;color:var(--gray-400);">مراجعه</div>
            </div>
            <div style="text-align:center;padding:0.5rem 1rem;background:var(--success-light);border-radius:10px;">
                <div style="font-size:1.5rem;font-weight:800;color:var(--success);"><?= number_format($totalSpent) ?></div>
                <div style="font-size:0.75rem;color:var(--gray-400);">تومان خرج شده</div>
            </div>
            <div style="text-align:center;padding:0.5rem 1rem;background:var(--purple-light);border-radius:10px;">
                <div style="font-size:1.5rem;font-weight:800;color:var(--purple);"><?= number_format($car['wallet_balance'] ?? 0) ?></div>
                <div style="font-size:0.75rem;color:var(--gray-400);">موجودی کیف پول</div>
            </div>
        </div>
    </div>
</div>

<?php if (empty($visits)): ?>
    <div class="alert info">تاکنون مراجعه‌ای برای این خودرو ثبت نشده است.</div>
<?php else: ?>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>تاریخ</th>
                    <th>سرویس</th>
                    <th>مبلغ</th>
                    <th>وضعیت</th>
                    <th>پرداخت</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($visits as $i => $v): ?>
                <tr>
                    <td class="text-muted" style="font-size:0.8rem;"><?= $i + 1 ?></td>
                    <td style="font-weight:600;"><?= htmlspecialchars($v['visit_date_shamsi'] ?? '') ?></td>
                    <td><span style="background:var(--gray-100);padding:3px 10px;border-radius:6px;font-size:0.8rem;"><?= htmlspecialchars($v['services_list'] ?? '—') ?></span></td>
                    <td style="font-weight:700;"><?= number_format($v['total_cost']) ?> ت</td>
                    <td>
                        <?php
                        $statusClass = $v['status'] === 'delivered' ? 'delivered' : ($v['status'] === 'ready' ? 'ready' : ($v['status'] === 'in_progress' ? 'in_progress' : 'waiting'));
                        $statusText = ['waiting' => 'در انتظار', 'in_progress' => 'در حال', 'ready' => 'آماده', 'delivered' => 'تحویل', 'canceled' => 'لغو'];
                        ?>
                        <span class="status-badge <?= $statusClass ?>"><?= $statusText[$v['status']] ?? $v['status'] ?></span>
                    </td>
                    <td><span class="payment-badge <?= $v['payment_status'] ?>"><?= $v['payment_status'] === 'paid' ? '✓ پرداخت شده' : ($v['payment_status'] === 'partial' ? '◐ جزئی' : '✗ پرداخت نشده') ?></span></td>
                    <td>
                        <div class="action-buttons">
                            <a href="visit_details.php?visit_id=<?= $v['visit_id'] ?>" class="btn-sm btn-outline">جزئیات</a>
                            <a href="print_receipt.php?visit_id=<?= $v['visit_id'] ?>" class="btn-sm btn-outline" target="_blank"><i class="fas fa-print"></i></a>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
