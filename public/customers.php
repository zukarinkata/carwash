<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../includes/plate_helper.php';
require_once __DIR__ . '/../controllers/customer_controller.php';

$page_title = 'بانک مشتریان';

$schemaReady = customersSchemaReady();

$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

$customers = [];
$total = 0;
if ($schemaReady) {
    $customers = searchCustomers($q, $perPage, ($page - 1) * $perPage);
    $total = countCustomers($q);
}
$totalPages = $perPage > 0 ? (int)ceil($total / $perPage) : 0;
$overview = getCustomersOverview(array_map(fn($c) => (int)($c['customer_id'] ?? 0), $customers));

$groupTitles = [];
try {
    foreach ($pdo->query('SELECT type_group, title FROM vehicle_type_groups WHERE is_active=1 ORDER BY sort_order')->fetchAll() as $g) {
        $groupTitles[$g['type_group']] = $g['title'];
    }
} catch (Throwable $e) {
    error_log('customers.php groups: ' . $e->getMessage());
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fas fa-users"></i> بانک مشتریان (<?= number_format($total) ?> مشتری)</h2>
        <p style="color:var(--gray-500);margin-top:0.25rem;">هر ردیف یک خودرو است؛ خودروهای یک مشتری در ردیف‌های جدا با پلاک، نام خودرو، رنگ و گروه دیده می‌شوند.</p>
    </div>
    <div class="action-buttons">
        <a href="all_cars.php" class="btn-outline btn-sm"><i class="fas fa-car-side"></i> بانک خودروها</a>
        <a href="reception.php?tab=cars" class="btn-success btn-sm"><i class="fas fa-plus"></i> افزودن خودرو</a>
    </div>
</div>

<?php if (!$schemaReady): ?>
    <div class="alert error">
        ساختار جدول مشتریان هنوز مهاجرت داده نشده است. برای فعال‌سازی، یکی از موارد زیر را انجام دهید:
        <br>اجرای دوباره <code>install.php</code> یا <code>php scripts/migrate_customers.php</code>
    </div>
<?php endif; ?>

<div class="box">
    <h3><i class="fas fa-magnifying-glass"></i> جستجوی مشتری</h3>
    <form method="get" class="form-inline">
        <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="نام، شماره تلفن یا پلاک خودرو..." style="flex:1;min-width:240px;">
        <button type="submit" class="btn-primary"><i class="fas fa-search"></i> جستجو</button>
        <?php if ($q !== ''): ?><a href="customers.php" class="btn-secondary">پاک کردن</a><?php endif; ?>
    </form>
</div>

<?php if (empty($customers)): ?>
    <div class="alert info">مشتری‌ای یافت نشد.</div>
<?php else: ?>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>مشتری</th>
                <th>تلفن</th>
                <th>پلاک</th>
                <th>نام خودرو</th>
                <th>رنگ</th>
                <th>گروه خودرو</th>
                <th>تعداد خودرو</th>
                <th>جمع کیف پول</th>
                <th>مراجعات</th>
                <th>آخرین مراجعه</th>
                <th>عملیات</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($customers as $i => $c):
            $cid = (int)($c['customer_id'] ?? 0);
            $info = $overview[$cid] ?? ['plates' => [], 'cars' => [], 'visit_count' => 0, 'last_visit' => null];
            $carCount = (int)($c['car_count'] ?? 0);
            $name = trim((string)($c['full_name'] ?? ''));
            $cars = !empty($info['cars']) ? array_values($info['cars']) : [null];
            $rowspan = count($cars);
            ?>
            <?php foreach ($cars as $k => $car): ?>
            <tr>
                <?php if ($k === 0): ?>
                <td rowspan="<?= $rowspan ?>" class="text-muted" style="font-size:0.8rem;"><?= ($page - 1) * $perPage + $i + 1 ?></td>
                <td rowspan="<?= $rowspan ?>" style="font-weight:700;"><?= $name !== '' ? htmlspecialchars($name) : '<span style="color:var(--gray-400);">بدون نام</span>' ?></td>
                <td rowspan="<?= $rowspan ?>" style="direction:ltr;text-align:left;"><?= htmlspecialchars($c['phone_number'] ?? '—') ?></td>
                <?php endif; ?>
                <td>
                    <?php if ($car === null || ($car['plate_number'] ?? '') === ''): ?>
                        <span style="color:var(--gray-400);">—</span>
                    <?php else: ?>
                        <?= plateHtml($car['plate_number'], 'sm') ?>
                    <?php endif; ?>
                </td>
                <td style="font-weight:600;"><?= $car !== null && ($car['model'] ?? '') !== '' ? htmlspecialchars($car['model']) : '<span style="color:var(--gray-400);">—</span>' ?></td>
                <td><?= $car !== null && ($car['color'] ?? '') !== '' ? htmlspecialchars($car['color']) : '<span style="color:var(--gray-400);">—</span>' ?></td>
                <td>
                    <?php if ($car !== null && ($car['type_group'] ?? '') !== ''): ?>
                        <span style="background:var(--primary-light);color:var(--primary);padding:2px 8px;border-radius:6px;font-size:0.72rem;font-weight:600;"><?= htmlspecialchars($groupTitles[$car['type_group']] ?? $car['type_group']) ?></span>
                    <?php else: ?>
                        <span style="color:var(--gray-400);">—</span>
                    <?php endif; ?>
                </td>
                <?php if ($k === 0): ?>
                <td rowspan="<?= $rowspan ?>">
                    <span style="background:var(--primary-light);color:var(--primary);padding:2px 10px;border-radius:6px;font-size:0.78rem;font-weight:700;"><?= $carCount ?></span>
                    <?php if ($carCount > 1): ?>
                        <span style="background:var(--warning-light);color:#b45309;padding:2px 8px;border-radius:6px;font-size:0.7rem;font-weight:700;">چند خودرویی</span>
                    <?php endif; ?>
                </td>
                <td rowspan="<?= $rowspan ?>" style="font-weight:700;color:var(--success);"><?= number_format((int)($c['total_wallet'] ?? 0)) ?></td>
                <td rowspan="<?= $rowspan ?>"><?= number_format((int)($info['visit_count'] ?? 0)) ?></td>
                <td rowspan="<?= $rowspan ?>" style="font-size:0.82rem;color:var(--gray-500);"><?= $info['last_visit'] ? jdate('Y/m/d', strtotime($info['last_visit'])) : '—' ?></td>
                <td rowspan="<?= $rowspan ?>">
                    <div class="action-buttons">
                        <a href="customer.php?customer_id=<?= $cid ?>" class="btn-sm btn-success">پروفایل</a>
                        <?php if (!empty($info['plates'])): ?>
                            <a href="customers.php?q=<?= urlencode($info['plates'][0]) ?>" class="btn-sm btn-outline">خودروها</a>
                        <?php endif; ?>
                    </div>
                </td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($totalPages > 1): ?>
<div class="pagination">
    <?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>">« قبلی</a><?php endif; ?>
    <?php
    $start = max(1, $page - 3);
    $end = min($totalPages, $page + 3);
    if ($start > 1): ?><a href="?page=1<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>">۱</a><?php if ($start > 2): ?><span style="padding:0.4rem;color:var(--gray-400);">...</span><?php endif; endif;
    for ($i = $start; $i <= $end; $i++): ?>
        <a href="?page=<?= $i ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="<?= $i == $page ? 'active' : '' ?>"><?= $i ?></a>
    <?php endfor;
    if ($end < $totalPages): ?><?php if ($end < $totalPages - 1): ?><span style="padding:0.4rem;color:var(--gray-400);">...</span><?php endif; ?><a href="?page=<?= $totalPages ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>"><?= $totalPages ?></a><?php endif; ?>
    <?php if ($page < $totalPages): ?><a href="?page=<?= $page + 1 ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>">بعدی »</a><?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
