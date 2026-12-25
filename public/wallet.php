<?php
require_once __DIR__ . '/../includes/auth.php';
requireAccountant();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../controllers/car_controller.php';
require_once __DIR__ . '/../controllers/customer_controller.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';

$page_title = 'مدیریت کیف پول';

$openShift = getOpenShift();

require_once __DIR__ . '/../includes/header.php';

$message = '';
$error = '';

$car_id = (int)($_GET['car_id'] ?? 0);
$car = $car_id ? getCarById($car_id) : null;

// خودروهای دیگر همین مشتری (مشتریان چند خودرویی)
$siblingCars = [];
$carCustomer = null;
if ($car) {
    $carCustomerId = (int)($car['customer_id'] ?? 0) ?: (int)(getCustomerIdForCar((int)$car['car_id']) ?? 0);
    if ($carCustomerId > 0) {
        $carCustomer = getCustomerById($carCustomerId);
        $siblingCars = array_values(array_filter(
            getCustomerCars($carCustomerId),
            fn($c) => (int)$c['car_id'] !== (int)$car['car_id']
        ));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // شیفت باز فعلی (برای سند)
    $currentShiftId = $openShift['shift_id'] ?? null;
    $operatorId = (int)($_SESSION['user_id'] ?? 0);

    if ($action === 'topup') {
        $target_car_id = (int)($_POST['car_id'] ?? 0);
        $amount = (int)($_POST['amount'] ?? 0);
        if ($target_car_id && $amount > 0) {
            if (topUpWallet($target_car_id, $amount, $_POST['note'] ?? null, $operatorId, $currentShiftId)) {
                $message = "مبلغ " . number_format($amount) . " تومان به کیف پول اضافه شد.";
                $car = getCarById($target_car_id);
            } else {
                $error = 'خطا در افزودن موجودی.';
            }
        } else {
            $error = 'مبلغ باید بزرگتر از صفر باشد.';
        }
    } elseif ($action === 'deduct') {
        $target_car_id = (int)($_POST['car_id'] ?? 0);
        $amount = (int)($_POST['amount'] ?? 0);
        if ($target_car_id && $amount > 0) {
            if (deductWallet($target_car_id, $amount, 'adjustment', null, $operatorId, $_POST['note'] ?? null)) {
                $message = "مبلغ " . number_format($amount) . " تومان از کیف پول کسر شد.";
                $car = getCarById($target_car_id);
            } else {
                $error = 'موجودی کیف پول کافی نیست.';
            }
        } else {
            $error = 'مبلغ باید بزرگتر از صفر باشد.';
        }
    }
}

$topCars = $pdo->query('SELECT car_id, plate_number, model, owner_name, wallet_balance FROM cars WHERE wallet_balance > 0 ORDER BY wallet_balance DESC LIMIT 20')->fetchAll();
?>

<div class="page-header">
    <h2><i class="fas fa-wallet"></i> مدیریت کیف پول مشتریان</h2>
</div>

<?php if ($message): ?><div class="alert success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<!-- جستجوی خودرو -->
<div class="box">
    <h3><i class="fas fa-magnifying-glass"></i> جستجوی خودرو</h3>
    <form method="get" class="form-inline">
        <input type="text" name="q" placeholder="پلاک خودرو..." value="<?= htmlspecialchars($_GET['q'] ?? '') ?>">
        <button type="submit" class="btn-secondary">جستجو</button>
    </form>
    <?php
    $q = trim($_GET['q'] ?? '');
    if ($q !== '') {
        $searchResults = searchCars($q);
        if (!empty($searchResults)): ?>
            <div style="margin-top:1rem;">
                <?php foreach ($searchResults as $sc): ?>
                    <a href="?car_id=<?= $sc['car_id'] ?>" style="display:inline-block;padding:6px 12px;margin:4px;background:var(--gray-50);border:1px solid var(--border);border-radius:8px;text-decoration:none;color:var(--gray-800);">
                        <?= htmlspecialchars($sc['plate_number']) ?> — <?= htmlspecialchars($sc['model'] ?? '') ?>
                        (موجودی: <?= number_format($sc['wallet_balance']) ?> ت)
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; }
    ?>
</div>

<?php if ($car): ?>
<!-- مدیریت کیف پول -->
<div class="box">
    <h3><i class="fas fa-wallet"></i> کیف پول: <?= htmlspecialchars($car['plate_number']) ?> — <?= htmlspecialchars($car['model'] ?? '') ?></h3>
    <p style="font-size:1.2rem;font-weight:800;color:#059669;margin:1rem 0;">
        موجودی فعلی: <?= number_format($car['wallet_balance']) ?> تومان
    </p>

    <div class="form-row">
        <div class="form-col" style="background:var(--success-light);border-radius:12px;padding:1rem;">
            <h4 style="color:#34d399;margin-bottom:0.5rem;"><i class="fas fa-plus"></i> افزودن موجودی</h4>
            <form method="post" class="wallet-confirm-form" data-wallet-action="topup" data-car-label="<?= htmlspecialchars(($car['plate_number'] ?? '') . ' — ' . ($car['model'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-no-loading="1">
                <input type="hidden" name="action" value="topup">
                <input type="hidden" name="car_id" value="<?= $car['car_id'] ?>">
                <label>مبلغ (تومان):</label>
                <input type="number" name="amount" required min="1000" step="1000" placeholder="مبلغ شارژ">
                <label>یادداشت (اختیاری):</label>
                <input type="text" name="note" placeholder="مثلاً: شارژ حضوری">
                <button type="submit" class="btn-success" style="margin-top:8px;">شارژ کیف پول</button>
            </form>
        </div>
        <div class="form-col" style="background:var(--danger-light);border:1px solid rgba(248,113,113,.3);border-radius:12px;padding:1rem;">
            <h4 style="color:#f87171;margin-bottom:0.5rem;">➖ کسر از موجودی</h4>
            <form method="post" class="wallet-confirm-form" data-wallet-action="deduct" data-car-label="<?= htmlspecialchars(($car['plate_number'] ?? '') . ' — ' . ($car['model'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-current-balance="<?= (int)($car['wallet_balance'] ?? 0) ?>" data-no-loading="1">
                <input type="hidden" name="action" value="deduct">
                <input type="hidden" name="car_id" value="<?= $car['car_id'] ?>">
                <label>مبلغ (تومان):</label>
                <input type="number" name="amount" required min="1000" step="1000" placeholder="مبلغ کسر">
                <label>یادداشت (اختیاری):</label>
                <input type="text" name="note" placeholder="دلیل کسر">
                <button type="submit" class="btn-danger" style="margin-top:8px;">کسر از کیف پول</button>
            </form>
        </div>
    </div>
</div>

<?php if (!empty($siblingCars)): ?>
<!-- خودروهای دیگر همین مشتری -->
<div class="box">
    <h3><i class="fas fa-users"></i> خودروهای دیگر همین مشتری (<?= count($siblingCars) ?> خودروی دیگر)</h3>
    <?php if ($carCustomer && trim((string)($carCustomer['full_name'] ?? '')) !== ''): ?>
        <p style="color:var(--gray-600);font-size:0.85rem;margin-bottom:0.6rem;">
            مشتری: <strong><?= htmlspecialchars($carCustomer['full_name']) ?></strong>
            — جمع کیف پول همه خودروها:
            <strong style="color:var(--success);"><?= number_format((int)$car['wallet_balance'] + array_sum(array_map(fn($c) => (int)$c['wallet_balance'], $siblingCars))) ?> تومان</strong>
        </p>
    <?php endif; ?>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr><th>پلاک</th><th>مدل</th><th>موجودی</th><th>عملیات</th></tr>
            </thead>
            <tbody>
            <?php foreach ($siblingCars as $sc): ?>
                <tr>
                    <td><?= htmlspecialchars($sc['plate_number'] ?? '') ?></td>
                    <td><?= htmlspecialchars($sc['model'] ?? '—') ?></td>
                    <td style="font-weight:700;color:var(--success);"><?= number_format((int)($sc['wallet_balance'] ?? 0)) ?> تومان</td>
                    <td><a href="?car_id=<?= (int)$sc['car_id'] ?>" class="btn-sm btn-success">مدیریت</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($carCustomer): ?>
        <p style="margin-top:0.7rem;font-size:0.85rem;">
            برای انتقال موجودی بین خودروهای این مشتری به
            <a href="customer.php?customer_id=<?= (int)$carCustomer['customer_id'] ?>" style="color:var(--primary);font-weight:700;">پروفایل مشتری</a>
            بروید.
        </p>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- تاریخچه تراکنش‌های کیف پول -->
<?php
$walletHistory = $car ? getWalletHistory($car['car_id']) : [];
if (!empty($walletHistory)):
?>
<div class="box">
    <h3><i class="fas fa-receipt"></i> تاریخچه تراکنش‌های کیف پول</h3>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>تاریخ</th>
                    <th>نوع</th>
                    <th>دلیل</th>
                    <th>مراجعه</th>
                    <th>مبلغ</th>
                    <th>موجودی پس از</th>
                    <th>یادداشت</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($walletHistory as $wh):
                $isCredit = $wh['type'] === 'credit';
                $reasonLabels = ['topup'=>'شارژ','payment'=>'پرداخت','refund'=>'بازگشت','adjustment'=>'تعدیل'];
            ?>
                <tr>
                    <td><?= jdate('Y/m/d H:i', strtotime($wh['created_at'])) ?></td>
                    <td>
                        <span style="color:<?= $isCredit ? '#16a34a' : '#dc2626' ?>;font-weight:700;">
                            <?= $isCredit ? 'واریز' : 'برداشت' ?>
                        </span>
                    </td>
                    <td><?= $reasonLabels[$wh['reason']] ?? $wh['reason'] ?></td>
                    <td><?= $wh['visit_id'] ? '#' . $wh['visit_id'] : '—' ?></td>
                    <td style="color:<?= $isCredit ? '#16a34a' : '#dc2626' ?>;font-weight:700;">
                        <?= $isCredit ? '+' : '-' ?><?= number_format($wh['amount']) ?> تومان
                    </td>
                    <td><?= number_format($wh['balance_after']) ?> تومان</td>
                    <td><?= htmlspecialchars($wh['notes'] ?? '—') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- لیست خودروهای دارای موجودی -->
<div class="box">
    <h3><i class="fas fa-coins"></i> خودروهای دارای موجودی کیف پول</h3>
    <?php if (empty($topCars)): ?>
        <p style="color:#94a3b8;">هیچ خودرویی موجودی ندارد.</p>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>پلاک</th>
                        <th>مدل</th>
                        <th>مالک</th>
                        <th>موجودی</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($topCars as $tc): ?>
                    <tr>
                        <td><?= htmlspecialchars($tc['plate_number']) ?></td>
                        <td><?= htmlspecialchars($tc['model'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($tc['owner_name'] ?? '—') ?></td>
                        <td style="font-weight:700;color:#059669;"><?= number_format($tc['wallet_balance']) ?> تومان</td>
                        <td>
                            <a href="?car_id=<?= $tc['car_id'] ?>" class="btn-sm btn-success">مدیریت</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>



<script>
jQueryReady(function($) {
    function moneyFa(value) {
        return (parseInt(value, 10) || 0).toLocaleString('fa-IR') + ' تومان';
    }

    $('.wallet-confirm-form').on('submit', async function(event) {
            var form = this;
            if (form.dataset.confirmed === '1') return;
            event.preventDefault();
            var amount = parseInt($(form).find('[name="amount"]').val() || '0', 10) || 0;
            var action = form.dataset.walletAction;
            var carLabel = form.dataset.carLabel || 'خودرو';
            var currentBalance = parseInt(form.dataset.currentBalance || '0', 10) || 0;
            if (amount <= 0) {
                showToast('مبلغ باید بزرگتر از صفر باشد', 'warning');
                return;
            }
            if (action === 'deduct' && amount > currentBalance) {
                showToast('مبلغ کسر بیشتر از موجودی فعلی است', 'error');
                return;
            }
            var title = action === 'deduct' ? 'کسر از کیف پول' : 'شارژ کیف پول';
            var message = (action === 'deduct' ? 'کسر ' : 'افزودن ') + moneyFa(amount) + ' برای ' + carLabel + ' ثبت شود؟';
            var ok = await confirmAction({ title: title, message: message, confirmText: 'تایید و ثبت', danger: action === 'deduct' });
            if (!ok) return;
            form.dataset.confirmed = '1';
            var btn = event.submitter || form.querySelector('button[type="submit"]');
            setButtonLoading(btn, true, 'در حال ثبت');
            form.submit();
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
