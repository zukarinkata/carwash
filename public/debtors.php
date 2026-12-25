<?php
require_once __DIR__ . '/../includes/auth.php';
requireAccountant();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../includes/plate_helper.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';
require_once __DIR__ . '/../controllers/visit_controller.php';

$from = $_GET['from'] ?? null;
$to   = $_GET['to']   ?? null;
// نرمال‌سازی تاریخ‌های شمسی دریافتی از تقویم
if ($from !== null && $from !== '') $from = normalize_date_input($from);
if ($to !== null && $to !== '')     $to   = normalize_date_input($to);

// ---------------------------------------------------------------
// ثبت پرداخت بدهی مستقیماً از صفحه بدهکاران
// با ثبت پرداخت تا سقف مبلغ فاکتور، وضعیت پرداخت «paid» می‌شود و
// مراجعه به‌طور خودکار از لیست بدهکاران خارج می‌گردد.
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register_payment') {
    $visitId = (int)($_POST['visit_id'] ?? 0);
    $amount  = (int)normalizeNumericInput($_POST['amount'] ?? '0');
    $method  = $_POST['payment_method'] ?? 'cash';
    $ref     = trim($_POST['reference_number'] ?? '') ?: null;

    try {
        if (!$visitId) {
            throw new RuntimeException('شناسه مراجعه مشخص نیست.');
        }
        $stmt = $pdo->prepare('SELECT v.total_cost, v.payment_status,
                COALESCE((SELECT SUM(vp.amount) FROM visit_payments vp WHERE vp.visit_id = v.visit_id), 0) AS paid_amount
                FROM car_visits v WHERE v.visit_id = ?');
        $stmt->execute([$visitId]);
        $visit = $stmt->fetch();
        if (!$visit) {
            throw new RuntimeException('مراجعه یافت نشد.');
        }
        if (!in_array($visit['payment_status'], ['unpaid', 'partial'], true)) {
            throw new RuntimeException('این فاکتور قبلاً تسویه شده است.');
        }
        $remaining = (int)$visit['total_cost'] - (int)$visit['paid_amount'];
        if ($amount <= 0) {
            throw new RuntimeException('مبلغ پرداخت باید بزرگ‌تر از صفر باشد.');
        }
        if ($amount > $remaining) {
            throw new RuntimeException('مبلغ واردشده بیشتر از باقی‌مانده بدهی است (' . number_format($remaining) . ' تومان).');
        }
        if (!in_array($method, ['cash', 'POS', 'wallet', 'C2C'], true)) {
            throw new RuntimeException('روش پرداخت نامعتبر است.');
        }
        if (!addVisitPayment($visitId, $amount, $method, $ref)) {
            throw new RuntimeException('خطا در ثبت پرداخت. لطفاً دوباره تلاش کنید.');
        }
        $paidOff = ($amount >= $remaining);
        setFlash('success', $paidOff
            ? 'بدهی مراجعه #' . $visitId . ' به‌طور کامل تسویه شد و از لیست بدهکاران خارج شد.'
            : 'پرداخت ' . number_format($amount) . ' تومانی برای مراجعه #' . $visitId . ' ثبت شد (باقی‌مانده: ' . number_format($remaining - $amount) . ' تومان).');
    } catch (Throwable $e) {
        setFlash('error', $e->getMessage());
    }

    // بازگشت به همان صفحه با حفظ فیلتر بازه
    $qs = [];
    if (!empty($from)) $qs[] = 'from=' . urlencode($from);
    if (!empty($to))   $qs[] = 'to=' . urlencode($to);
    header('Location: debtors.php' . ($qs ? '?' . implode('&', $qs) : ''));
    exit;
}

$page_title = 'بدهکاران و لغوشده‌ها';
require_once __DIR__ . '/../includes/header.php';

$debtors = getDebtors($from, $to);
$debtSummary = getDebtorsSummary($from, $to);
$canceled = getCanceledVisits($from, $to);
$canceledSummary = getCanceledSummary($from, $to);
?>

<div class="page-header">
    <h2><i class="fas fa-scale-balanced"></i> بدهکاران و مراجعات لغوشده</h2>
</div>

<div class="box">
    <form method="get" class="form-inline">
        <label>از تاریخ:</label>
        <input type="date" name="from" value="<?= htmlspecialchars($from ?? '') ?>">
        <label>تا تاریخ:</label>
        <input type="date" name="to" value="<?= htmlspecialchars($to ?? '') ?>">
        <button type="submit" class="btn-primary">اعمال بازه</button>
        <a href="debtors.php" class="btn" style="margin-right:8px;">حذف فیلتر</a>
    </form>
</div>

<!-- خلاصه بدهکاران -->
<div class="stats-dashboard">
    <div class="stat-card" style="border-right-color:#dc2626;">
        <span class="stat-icon"><i class="fas fa-users" style="color:#dc2626"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($debtSummary['debtor_count']) ?></span>
            <span class="stat-label">بدهکار</span>
        </div>
    </div>
    <div class="stat-card" style="border-right-color:#f59e0b;">
        <span class="stat-icon"><i class="fas fa-coins" style="color:#f59e0b"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($debtSummary['total_debt']) ?></span>
            <span class="stat-label">بدهی کل (تومان)</span>
        </div>
    </div>
    <div class="stat-card" style="border-right-color:#dc2626;">
        <span class="stat-icon"><i class="fas fa-money-bill-wave" style="color:#dc2626"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($debtSummary['total_remaining']) ?></span>
            <span class="stat-label">باقی‌مانده (تومان)</span>
        </div>
    </div>
    <div class="stat-card" style="border-right-color:#94a3b8;">
        <span class="stat-icon"><i class="fas fa-ban" style="color:#94a3b8"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($canceledSummary['canceled_count']) ?></span>
            <span class="stat-label">مراجعات لغوشده</span>
        </div>
    </div>
    <div class="stat-card" style="border-right-color:#94a3b8;">
        <span class="stat-icon"><i class="fas fa-coins" style="color:#94a3b8"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($canceledSummary['lost_value']) ?></span>
            <span class="stat-label">ارزش از دست رفته (تومان)</span>
        </div>
    </div>
</div>

<!-- لیست بدهکاران -->
<div class="box">
    <h3><i class="fas fa-user-minus"></i> لیست بدهکاران (تحویل‌شده ولی پرداخت‌نشده)</h3>
    <?php if (empty($debtors)): ?>
        <p class="alert success" style="background:var(--success-light);border:1px solid rgba(52,211,153,.35);color:#34d399;padding:1rem;border-radius:12px;">
            <i class="fas fa-check-circle"></i> بدهکاری وجود ندارد. همه‌چیز مرتب است!
        </p>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>تاریخ مراجعه</th>
                        <th>پلاک</th>
                        <th>مدل</th>
                        <th>مالک</th>
                        <th>تلفن</th>
                        <th>مبلغ کل</th>
                        <th>پرداخت‌شده</th>
                        <th>باقی‌مانده</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($debtors as $d): ?>
                    <tr>
                        <td><?= jdate('Y/m/d H:i', strtotime($d['visit_date'])) ?></td>
                        <td><?= plateHtml($d['plate_number'], 'sm') ?></td>
                        <td><?= htmlspecialchars($d['model'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($d['owner_name'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($d['phone_number'] ?? '—') ?></td>
                        <td><?= number_format($d['total_cost']) ?></td>
                        <td style="color:#16a34a;"><?= number_format($d['paid_amount']) ?></td>
                        <td style="color:#dc2626;font-weight:700;"><?= number_format($d['remaining']) ?></td>
                        <td>
                            <?php if ($d['payment_status'] === 'unpaid'): ?>
                                <span style="background:var(--danger-light);color:#f87171;padding:2px 8px;border-radius:12px;font-size:0.75rem;font-weight:600;">پرداخت‌نشده</span>
                            <?php else: ?>
                                <span style="background:var(--warning-light);color:#fbbf24;padding:2px 8px;border-radius:12px;font-size:0.75rem;font-weight:600;">جزئی</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <button type="button" class="btn-sm" style="background:var(--success-light);color:#047857;font-weight:700;"
                                    onclick="openPayDebtModal(this)"
                                    data-visit-id="<?= (int)$d['visit_id'] ?>"
                                    data-remaining="<?= (int)$d['remaining'] ?>"
                                    data-owner="<?= htmlspecialchars($d['owner_name'] ?? '—') ?>">
                                <i class="fas fa-credit-card"></i> ثبت پرداخت
                            </button>
                            <a href="visit_details.php?visit_id=<?= $d['visit_id'] ?>" class="btn-sm">جزئیات</a>
                            <a href="wallet.php?car_id=<?= $d['car_id'] ?>" class="btn-sm">کیف پول</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr style="background:var(--danger-light);font-weight:700;">
                        <td colspan="6">جمع کل:</td>
                        <td style="color:#16a34a;"><?= number_format(array_sum(array_column($debtors, 'paid_amount'))) ?></td>
                        <td style="color:#dc2626;"><?= number_format(array_sum(array_column($debtors, 'remaining'))) ?></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- لیست مراجعات لغوشده -->
<div class="box">
    <h3><i class="fas fa-ban"></i> مراجعات لغوشده</h3>
    <?php if (empty($canceled)): ?>
        <p style="color:var(--gray-500);padding:1rem;">مراجعه لغوشده‌ای وجود ندارد.</p>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>تاریخ</th>
                        <th>پلاک</th>
                        <th>مدل</th>
                        <th>مالک</th>
                        <th>مبلغ فاکتور</th>
                        <th>پرداخت‌شده</th>
                        <th>وضعیت پرداخت</th>
                        <th>توضیحات</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($canceled as $c): ?>
                    <tr>
                        <td><?= jdate('Y/m/d H:i', strtotime($c['visit_date'])) ?></td>
                        <td><?= plateHtml($c['plate_number'], 'sm') ?></td>
                        <td><?= htmlspecialchars($c['model'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($c['owner_name'] ?? '—') ?></td>
                        <td><?= number_format($c['total_cost']) ?></td>
                        <td><?= $c['paid_amount'] > 0 ? number_format($c['paid_amount']) : '—' ?></td>
                        <td>
                            <?php
                            $payLabels = ['unpaid'=>'پرداخت‌نشده','paid'=>'پرداخت‌شده','partial'=>'جزئی'];
                            $color = $c['payment_status'] === 'paid' ? '#16a34a' : ($c['payment_status'] === 'partial' ? '#f59e0b' : '#94a3b8');
                            ?>
                            <span style="color:<?= $color ?>;font-weight:600;"><?= $payLabels[$c['payment_status']] ?? $c['payment_status'] ?></span>
                        </td>
                        <td><?= htmlspecialchars(mb_substr($c['notes'] ?? '—', 0, 40)) ?><?= !empty($c['notes']) && mb_strlen($c['notes']) > 40 ? '...' : '' ?></td>
                        <td>
                            <a href="visit_details.php?visit_id=<?= $c['visit_id'] ?>" class="btn-sm">جزئیات</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- مودال ثبت پرداخت بدهی -->
<div class="modal-overlay" id="payDebtModal">
    <div class="modal-box">
        <h3><i class="fas fa-credit-card"></i> ثبت پرداخت بدهی — مراجعه <span id="pdVisitId"></span></h3>
        <p id="pdInfo" style="margin:0 0 12px;font-size:0.85rem;color:var(--gray-600);"></p>
        <form method="post" action="<?= BASE_URL ?>/debtors.php<?= !empty($from) || !empty($to) ? '?' . http_build_query(array_filter(['from' => $from, 'to' => $to])) : '' ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="register_payment">
            <input type="hidden" name="visit_id" id="pdVisitIdInput">
            <label>مبلغ پرداخت (تومان)<input type="number" name="amount" id="pdAmount" min="1" step="1000" required style="width:100%;"></label>
            <label>روش پرداخت
                <select name="payment_method" id="pdMethod" style="width:100%;">
                    <option value="cash">نقد</option>
                    <option value="POS">کارتخوان</option>
                    <option value="C2C">کارت به کارت</option>
                    <option value="wallet">کیف پول مشتری</option>
                </select>
            </label>
            <label>شماره پیگیری (اختیاری)<input type="text" name="reference_number" id="pdRef" style="width:100%;direction:ltr;"></label>
            <div class="modal-btns">
                <button type="submit" class="btn-confirm">ثبت پرداخت</button>
                <button type="button" class="btn-close" onclick="closeModal('payDebtModal')">انصراف</button>
            </div>
        </form>
    </div>
</div>

<script>
function openPayDebtModal(btn) {
    var d = btn.dataset;
    document.getElementById('pdVisitId').textContent = '#' + d.visitId;
    document.getElementById('pdVisitIdInput').value = d.visitId;
    document.getElementById('pdInfo').textContent =
        'مالک: ' + d.owner + ' — باقی‌مانده بدهی: ' + Number(d.remaining).toLocaleString('fa-IR') + ' تومان';
    var amountInput = document.getElementById('pdAmount');
    amountInput.value = d.remaining;
    amountInput.max = d.remaining;
    document.getElementById('pdRef').value = '';
    var modal = document.getElementById('payDebtModal');
    modal.style.display = 'flex';
    modal.classList.add('active');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
