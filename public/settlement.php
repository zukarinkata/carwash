<?php
require_once __DIR__ . '/../includes/auth.php';
requireAccountant();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../includes/plate_helper.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';

$page_title = 'تسویه صندوق';
require_once __DIR__ . '/../includes/header.php';

$date = normalize_date_input($_GET['date'] ?? date('Y-m-d'));
$income = getDailyIncome($date);
$settlement = getSettlement($date);
$payments = getPaymentsByMethod($date);
$openShift = getOpenShift();
$recentSettlements = getRecentSettlements(7);
$recentShifts = getRecentShifts(10);

// خودروهای واقعاً در صف (waiting/in_progress) — تحویل‌شده‌ها شمرده نمی‌شوند
// و خدمات چندروزه (صافکاری/نقاشی) از روزهای قبل هم شامل می‌شوند.
$queueCars = getActiveQueueCars();
$carsInQueue = count($queueCars);

// تعداد شیفت‌های باز
$stmtOpenShifts = $pdo->query('SELECT COUNT(*) as cnt FROM shifts WHERE status = "open"');
$openShiftCount = (int)$stmtOpenShifts->fetch()['cnt'];

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'settle') {
        $actual_cash = (int)($_POST['actual_cash'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        $shift_id = $openShift ? $openShift['shift_id'] : null;
        createSettlement($date, $shift_id, $actual_cash, $_SESSION['user_id'], $notes);
        $message = 'تسویه صندوق با موفقیت انجام شد.';
        $settlement = getSettlement($date);
    } elseif ($action === 'open_shift') {
        $shift_type = $_POST['shift_type'] ?? 'morning';
        $opening_cash = (int)($_POST['opening_cash'] ?? 0);
        openShift($_SESSION['user_id'], $shift_type, $opening_cash);
        $message = 'شیفت جدید باز شد.';
        $openShift = getOpenShift($_SESSION['user_id']);
    } elseif ($action === 'close_shift') {
        $shift_id = (int)($_POST['shift_id'] ?? 0);
        $closing_cash = (int)($_POST['closing_cash'] ?? 0);
        $notes = trim($_POST['close_notes'] ?? '');
        $carryOver = !empty($_POST['carry_over']);

        if ($carsInQueue > 0 && !$carryOver) {
            // خودرویی هنوز در صف است؛ بستن شیفت فقط با تأیید انتقال صریح ممکن است
            $plates = [];
            foreach ($queueCars as $qc) {
                $plates[] = $qc['plate_number'];
            }
            $error = 'بستن شیفت نیاز به تأیید دارد. خودروهای باقی‌مانده در صف: '
                   . htmlspecialchars(implode('، ', array_slice($plates, 0, 5)))
                   . (count($plates) > 5 ? ' و ' . (count($plates) - 5) . ' خودروی دیگر' : '')
                   . ' — این خودروها به شیفت بعد منتقل می‌شوند. لطفاً چک‌باکس انتقال به شیفت بعد را علامت بزنید.';
        } else {
            closeShift($shift_id, $closing_cash, $notes);
            $message = 'شیفت بسته شد.'
                     . ($carsInQueue > 0 ? ' ' . $carsInQueue . ' خودروی در صف به شیفت بعد منتقل شد.' : '');
            $openShift = getOpenShift();
            $queueCars = getActiveQueueCars();
            $carsInQueue = count($queueCars);
        }
    }
}
?>

<div class="page-header">
    <h2><i class="fas fa-coins"></i> تسویه صندوق روزانه</h2>
</div>

<?php if ($message): ?>
    <div class="alert success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<!-- انتخاب تاریخ -->
<div class="box">
    <form method="get" class="form-inline">
        <label>تاریخ:</label>
        <input type="date" name="date" value="<?= htmlspecialchars($date) ?>">
        <button type="submit" class="btn-primary">نمایش</button>
    </form>
</div>

<!-- وضعیت شیفت -->
<div class="box">
    <h3><i class="fas fa-clock"></i> وضعیت شیفت</h3>
    <?php if ($openShiftCount > 1): ?>
        <div style="background:var(--danger-light);border:1px solid rgba(248,113,113,.35);border-radius:12px;padding:1rem;margin-bottom:1rem;">
            <p style="color:#f87171;font-size:0.85rem;margin:0;"><i class="fas fa-exclamation-triangle"></i> <strong><?= $openShiftCount ?> شیفت باز</strong> وجود دارد. فقط باید یک شیفت فعال باشد.</p>
            <button onclick="closeOldShifts()" class="btn btn-danger" style="margin-top:8px;font-size:0.85rem;"><i class="fas fa-broom"></i> بستن شیفت‌های قدیمی</button>
        </div>
    <?php endif; ?>
    <?php if ($openShift): ?>
        <div style="background:var(--success-light);border:1px solid #bbf7d0;border-radius:12px;padding:1rem;">
            <p><strong>شیفت باز:</strong> <?= htmlspecialchars($openShift['shift_type'] === 'morning' ? 'صبح' : ($openShift['shift_type'] === 'evening' ? 'عصر' : 'تمام‌وقت')) ?></p>
            <p><strong>اپراتور:</strong> <?= htmlspecialchars($openShift['username']) ?></p>
            <p><strong>شروع:</strong> <?= jdate('H:i', strtotime($openShift['start_time'])) ?></p>
            <?php
            $shiftDuration = (int)((time() - strtotime($openShift['start_time'])) / 60);
            $hours = floor($shiftDuration / 60);
            $mins = $shiftDuration % 60;
            ?>
            <p><strong>مدت زمان:</strong> <?= $hours > 0 ? $hours . ' ساعت و ' : '' ?><?= $mins ?> دقیقه</p>
            <p><strong>موجودی اولیه:</strong> <?= number_format($openShift['opening_cash']) ?> تومان</p>
            <?php if ($carsInQueue > 0): ?>
                <div style="background:var(--warning-light);border:1px solid rgba(251,191,36,.35);border-radius:8px;padding:10px 12px;margin:0.5rem 0;">
                    <p style="margin:0 0 6px;color:#b45309;font-size:0.85rem;"><i class="fas fa-car-side"></i> <strong><?= $carsInQueue ?></strong> خودرو هنوز در صف است (شامل خدمات چندروزه مانند صافکاری و نقاشی):</p>
                    <ul style="margin:0;padding-right:1.2rem;font-size:0.8rem;color:#92400e;">
                        <?php foreach ($queueCars as $qc): ?>
                            <li>
                                <strong><?= htmlspecialchars($qc['plate_number']) ?></strong>
                                <?= htmlspecialchars($qc['owner_name'] ?? '') ?>
                                — <?= $qc['status'] === 'in_progress' ? 'در حال انجام' : 'در انتظار' ?>
                                — ثبت: <?= $qc['visit_date_shamsi'] ?>
                                <?php if ($qc['days_in_queue'] > 0): ?>
                                    (<?= $qc['days_in_queue'] ?> روز در صف)
                                <?php endif; ?>
                                <?php if (!empty($qc['services_list'])): ?>
                                    — <?= htmlspecialchars($qc['services_list']) ?>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p style="margin:6px 0 0;color:#92400e;font-size:0.8rem;">با بستن شیفت، این خودروها به‌صورت خودکار در صف شیفت‌های بعدی باقی می‌مانند.</p>
                </div>
            <?php endif; ?>
            <form method="post" style="margin-top:1rem;" class="financial-confirm-form" data-confirm-kind="close_shift" data-no-loading="1">
                <input type="hidden" name="action" value="close_shift">
                <input type="hidden" name="shift_id" value="<?= $openShift['shift_id'] ?>">
                <?php if ($carsInQueue > 0): ?>
                    <label style="display:flex;align-items:flex-start;gap:8px;background:rgba(251,191,36,.12);border:1px dashed rgba(251,191,36,.5);border-radius:8px;padding:8px 10px;margin-bottom:0.75rem;font-size:0.85rem;color:#92400e;cursor:pointer;">
                        <input type="checkbox" name="carry_over" value="1" style="margin-top:3px;">
                        <span><strong>تأیید می‌کنم</strong> که <?= $carsInQueue ?> خودروی باقی‌مانده در صف به شیفت بعد منتقل می‌شوند و در صف حضور خواهند داشت.</span>
                    </label>
                <?php endif; ?>
                <div class="form-row">
                    <div class="form-col">
                        <label>موجودی نهایی صندوق (تومان):</label>
                        <input type="number" name="closing_cash" required min="0">
                    </div>
                    <div class="form-col">
                        <label>یادداشت:</label>
                        <input type="text" name="close_notes">
                    </div>
                </div>
                <button type="submit" class="btn-danger">بستن شیفت</button>
            </form>
        </div>
    <?php else: ?>
        <div style="background:var(--warning-light);border:1px solid rgba(251,191,36,.35);border-radius:12px;padding:1rem;">
            <p style="color:#fbbf24;">هیچ شیفت بازی وجود ندارد.</p>
            <form method="post" class="form-inline financial-confirm-form" data-confirm-kind="open_shift" data-no-loading="1" style="margin-top:0.5rem;">
                <input type="hidden" name="action" value="open_shift">
                <select name="shift_type">
                    <option value="morning">شیفت صبح</option>
                    <option value="evening">شیفت عصر</option>
                    <option value="full">تمام‌وقت</option>
                </select>
                <input type="number" name="opening_cash" placeholder="موجودی اولیه صندوق" min="0" value="0">
                <button type="submit" class="btn-success">باز کردن شیفت</button>
            </form>
        </div>
    <?php endif; ?>
</div>

<!-- خلاصه درآمد -->
<div class="stats-dashboard">
    <div class="stat-card total-income">
        <span class="stat-icon"><i class="fas fa-coins"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($income['total_income']) ?></span>
            <span class="stat-label">کل دریافتی</span>
        </div>
    </div>
    <div class="stat-card" style="border-right-color:#22c55e;">
        <span class="stat-icon"><i class="fas fa-money-bill"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($income['cash_income']) ?></span>
            <span class="stat-label">نقدی</span>
        </div>
    </div>
    <div class="stat-card" style="border-right-color:#3b82f6;">
        <span class="stat-icon"><i class="fas fa-credit-card"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($income['pos_income']) ?></span>
            <span class="stat-label">کارتخوان</span>
        </div>
    </div>
    <div class="stat-card" style="border-right-color:#8b5cf6;">
        <span class="stat-icon"><i class="fas fa-wallet"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($income['wallet_income']) ?></span>
            <span class="stat-label">کیف پول</span>
        </div>
    </div>
    <div class="stat-card" style="border-right-color:#06b6d4;">
        <span class="stat-icon"><i class="fas fa-building-columns"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= number_format($income['c2c_income']) ?></span>
            <span class="stat-label">کارت به کارت</span>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon"><i class="fas fa-chart-bar"></i></span>
        <div class="stat-info">
            <span class="stat-number"><?= (int)$income['total_visits'] ?></span>
            <span class="stat-label">کل مراجعات</span>
        </div>
    </div>
</div>

<!-- جزئیات پرداخت‌ها -->
<div class="box">
    <h3><i class="fas fa-clipboard-list"></i> جزئیات پرداخت‌ها</h3>
    <?php if (empty($payments)): ?>
        <p style="color:#94a3b8;">پرداختی ثبت نشده است.</p>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>زمان</th>
                        <th>پلاک</th>
                        <th>مالک</th>
                        <th>مراجعه</th>
                        <th>روش پرداخت</th>
                        <th>مبلغ</th>
                        <th>شماره پیگیری</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $methodLabels = ['cash' => 'نقد', 'POS' => 'کارتخوان', 'wallet' => 'کیف پول', 'C2C' => 'کارت به کارت'];
                foreach ($payments as $p): ?>
                    <tr>
                        <td><?= jdate('H:i', strtotime($p['payment_date'])) ?></td>
                        <td><?= plateHtml($p['plate_number'], 'sm') ?></td>
                        <td><?= htmlspecialchars($p['owner_name'] ?? '—') ?></td>
                        <td>#<?= $p['visit_id'] ?></td>
                        <td><?= $methodLabels[$p['payment_method']] ?? $p['payment_method'] ?></td>
                        <td style="font-weight:700;"><?= number_format($p['amount']) ?></td>
                        <td><?= htmlspecialchars($p['reference_number'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- ثبت تسویه -->
<div class="box">
    <h3><i class="fas fa-file-pen"></i> ثبت تسویه صندوق</h3>
    <?php if ($settlement): ?>
        <div style="background:var(--success-light);border:1px solid #bbf7d0;border-radius:12px;padding:1rem;">
            <p><strong>تسویه شده در:</strong> <?= jdate('Y/m/d H:i', strtotime($settlement['settled_at'])) ?></p>
            <p><strong>توسط:</strong> <?= htmlspecialchars($settlement['settler_name'] ?? '—') ?></p>
            <p><strong>مبلغ شمارش شده:</strong> <?= number_format($settlement['actual_cash_counted']) ?> تومان</p>
            <p><strong>اختلاف صندوق:</strong>
                <span style="color: <?= $settlement['cash_difference'] >= 0 ? '#16a34a' : '#dc2626' ?>; font-weight:700;">
                    <?= number_format($settlement['cash_difference']) ?> تومان
                    <?= $settlement['cash_difference'] >= 0 ? '(مثبت)' : '(منفی)' ?>
                </span>
            </p>
        </div>
    <?php elseif ($openShift): ?>
        <div style="background:var(--warning-light);border:1px solid rgba(251,191,36,.35);border-radius:12px;padding:1rem;">
            <p style="color:#fbbf24;"><i class="fas fa-exclamation-triangle"></i> ابتدا شیفت را ببندید، سپس تسویه صندوق را ثبت کنید.</p>
        </div>
    <?php else: ?>
        <form method="post" class="financial-confirm-form" data-confirm-kind="settle" data-expected-cash="<?= (int)$income['cash_income'] ?>" data-settle-date="<?= htmlspecialchars($date) ?>" data-no-loading="1">
            <input type="hidden" name="action" value="settle">
            <div class="form-row">
                <div class="form-col">
                    <label>مبلغ نقدی شمارش شده (تومان):</label>
                    <input type="number" name="actual_cash" required min="0" placeholder="<?= number_format($income['cash_income']) ?>">
                    <small style="color:#94a3b8;">مبلغ نقدی انتظاری: <?= number_format($income['cash_income']) ?> تومان</small>
                </div>
                <div class="form-col">
                    <label>یادداشت:</label>
                    <input type="text" name="notes">
                </div>
            </div>
            <div class="financial-confirm">پیش از ثبت، مبلغ نقدی شمارش‌شده با مبلغ نقدی انتظاری مقایسه می‌شود.</div>
            <button type="submit" class="btn-primary">ثبت تسویه</button>
        </form>
    <?php endif; ?>
</div>

<!-- تاریخچه تسویه‌ها -->
<?php if (!empty($recentSettlements)): ?>
<div class="box">
    <h3><i class="fas fa-history"></i> تسویه‌های اخیر</h3>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>تاریخ</th>
                    <th>توسط</th>
                    <th>درآمد نقدی</th>
                    <th>شمارش شده</th>
                    <th>اختلاف</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recentSettlements as $rs): ?>
                <tr style="cursor:pointer;" onclick="window.location='?date=<?= $rs['settlement_date'] ?>'">
                    <td><?= jdate('Y/m/d', strtotime($rs['settlement_date'])) ?></td>
                    <td><?= htmlspecialchars($rs['settler_name'] ?? '—') ?></td>
                    <td><?= number_format($rs['cash_income']) ?></td>
                    <td><?= number_format($rs['actual_cash_counted']) ?></td>
                    <td style="color:<?= $rs['cash_difference'] >= 0 ? '#16a34a' : '#dc2626' ?>;font-weight:700;">
                        <?= number_format($rs['cash_difference']) ?> تومان
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- تاریخچه شیفت‌ها -->
<?php if (!empty($recentShifts)): ?>
<div class="box">
    <h3><i class="fas fa-clock-rotate-left"></i> شیفت‌های اخیر</h3>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>تاریخ شروع</th>
                    <th>نوع</th>
                    <th>اپراتور</th>
                    <th>مدت</th>
                    <th>وضعیت</th>
                    <th>اختلاف</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recentShifts as $rs): ?>
                <tr>
                    <td><?= jdate('Y/m/d H:i', strtotime($rs['start_time'])) ?></td>
                    <td><?= $rs['shift_type'] === 'morning' ? 'صبح' : ($rs['shift_type'] === 'evening' ? 'عصر' : 'تمام‌وقت') ?></td>
                    <td><?= htmlspecialchars($rs['username']) ?></td>
                    <td>
                        <?php
                        $dur = (int)($rs['duration_minutes'] ?? 0);
                        $h = floor($dur / 60);
                        $m = $dur % 60;
                        echo $h > 0 ? $h . 'ساعت و ' . $m . 'دقیقه' : $m . ' دقیقه';
                        ?>
                    </td>
                    <td>
                        <?php if ($rs['status'] === 'open'): ?>
                            <span style="color:#16a34a;font-weight:700;">باز</span>
                        <?php else: ?>
                            <span style="color:#94a3b8;">بسته</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($rs['difference'] !== null): ?>
                            <span style="color:<?= $rs['difference'] >= 0 ? '#16a34a' : '#dc2626' ?>;font-weight:700;">
                                <?= number_format($rs['difference']) ?> تومان
                            </span>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<script>
function moneyInputValue(form, name) {
    var input = form.querySelector('[name="' + name + '"]');
    return parseInt(input && input.value ? input.value : '0', 10) || 0;
}
function moneyFa(value) {
    return (parseInt(value, 10) || 0).toLocaleString('fa-IR') + ' تومان';
}
function shiftTypeLabel(value) {
    return value === 'evening' ? 'عصر' : (value === 'full' ? 'تمام‌وقت' : 'صبح');
}

jQueryReady(function($) {
    $('.financial-confirm-form').on('submit', async function(event) {
            var form = this;
            if (form.dataset.confirmed === '1') return;
            event.preventDefault();
            var kind = form.dataset.confirmKind;
            var title = 'تایید عملیات مالی';
            var message = 'ادامه می‌دهید؟';
            var danger = false;

            if (kind === 'close_shift') {
                title = 'بستن شیفت';
                var carryOver = form.querySelector('[name="carry_over"]');
                if (carryOver && carryOver.checked) {
                    message = 'موجودی نهایی اعلام‌شده: ' + moneyFa(moneyInputValue(form, 'closing_cash')) + '. خودروهای باقی‌مانده در صف به شیفت بعد منتقل می‌شوند. ادامه می‌دهید؟';
                } else {
                    message = 'موجودی نهایی اعلام‌شده: ' + moneyFa(moneyInputValue(form, 'closing_cash')) + '. بعد از بستن، ثبت مراجعه وابسته به این شیفت متوقف می‌شود.';
                }
                danger = true;
            } else if (kind === 'open_shift') {
                var type = $(form).find('[name="shift_type"]').val() || 'morning';
                title = 'باز کردن شیفت';
                message = 'شیفت ' + shiftTypeLabel(type) + ' با موجودی اولیه ' + moneyFa(moneyInputValue(form, 'opening_cash')) + ' باز شود؟';
            } else if (kind === 'settle') {
                var expected = parseInt(form.dataset.expectedCash || '0', 10) || 0;
                var actual = moneyInputValue(form, 'actual_cash');
                var diff = actual - expected;
                title = 'ثبت تسویه صندوق';
                message = 'نقدی انتظاری: ' + moneyFa(expected) + '، شمارش‌شده: ' + moneyFa(actual) + '، اختلاف: ' + moneyFa(diff) + '. ثبت شود؟';
                danger = diff !== 0;
            }

            var ok = await confirmAction({ title: title, message: message, confirmText: 'تایید و ثبت', danger: danger });
            if (!ok) return;
            form.dataset.confirmed = '1';
            var btn = event.submitter || form.querySelector('button[type="submit"]');
            setButtonLoading(btn, true, 'در حال ثبت');
            form.submit();
    });
});

async function closeOldShifts() {
    var ok = await confirmAction({
        title: 'بستن شیفت‌های قدیمی',
        message: 'تمام شیفت‌های باز قدیمی بسته می‌شوند. ادامه می‌دهید؟',
        confirmText: 'بستن شیفت‌ها',
        danger: true
    });
    if (!ok) return;
    try {
        const json = await $.post('<?= BASE_URL ?>/api_close_old_shifts.php');
        if (json.ok) {
            showToast(json.msg || 'شیفت‌های قدیمی بسته شدند', 'success');
            setTimeout(function() { location.reload(); }, 700);
        } else {
            showToast(json.msg || 'خطا در بستن شیفت‌ها', 'error');
        }
    } catch (error) {
        showToast('خطا در ارتباط با سرور', 'error');
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
