<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../includes/plate_helper.php';
require_once __DIR__ . '/../controllers/car_controller.php';
require_once __DIR__ . '/../controllers/customer_controller.php';
require_once __DIR__ . '/../controllers/loyalty_controller.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';

$page_title = 'پروفایل مشتری';

function customerH($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$canEdit = isOperator();
$canWallet = isAccountant();

$message = '';
$error = '';

$customer_id = (int)($_GET['customer_id'] ?? 0);
$customer = $customer_id > 0 ? getCustomerById($customer_id) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $customer_id > 0 && $customer) {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'transfer') {
            if (!$canWallet) throw new RuntimeException('شما دسترسی مدیریت کیف پول ندارید.');
            $fromCar = (int)($_POST['from_car_id'] ?? 0);
            $toCar = (int)($_POST['to_car_id'] ?? 0);
            $amount = (int)($_POST['amount'] ?? 0);
            $result = transferCustomerWallet($fromCar, $toCar, $amount, (int)($_SESSION['user_id'] ?? 0));
            if ($result === true) {
                $message = 'مبلغ ' . number_format($amount) . ' تومان بین خودروهای مشتری منتقل شد.';
            } else {
                throw new RuntimeException((string)$result);
            }
        } elseif ($action === 'add_car') {
            // افزودن خودروی کاملاً جدید به همین مشتری (بدون ساخت پروفایل تکراری)
            if (!$canEdit) throw new RuntimeException('شما دسترسی ویرایش ندارید.');
            $plate = trim($_POST['plate_number'] ?? '');
            if ($plate === '') throw new RuntimeException('شماره پلاک الزامی است.');
            if (getCarByPlate($plate)) throw new RuntimeException('این پلاک قبلاً ثبت شده است.');
            $modelName = trim($_POST['model'] ?? '');
            $modelInfo = getVehicleModelByName($modelName);
            $postedPhone = trim($_POST['phone_number'] ?? '');
            $carId = createCar([
                'plate_number' => $plate,
                'model' => $modelName,
                'color' => trim($_POST['color'] ?? ''),
                'owner_name' => trim($_POST['owner_name'] ?? '') !== '' ? trim($_POST['owner_name'] ?? '') : trim((string)($customer['full_name'] ?? '')),
                'phone_number' => $postedPhone !== '' ? $postedPhone : (getCustomerPrimaryPhone($customer_id) ?: ''),
                'notes' => trim($_POST['notes'] ?? ''),
                'tier_id' => $_POST['tier_id'] ?? null,
                'type_group' => $modelInfo['type_group'] ?? ($_POST['type_group'] ?? 'passenger_domestic'),
            ], $customer_id);
            if ($carId <= 0) throw new RuntimeException('خطا در ثبت خودرو.');
            $message = 'خودروی جدید به این مشتری متصل شد.';
        } elseif ($action === 'add_phone') {
            if (!$canEdit) throw new RuntimeException('شما دسترسی ویرایش ندارید.');
            $phone = trim($_POST['phone_number'] ?? '');
            if (normalizeCustomerPhone($phone) === '') throw new RuntimeException('شماره تلفن معتبر نیست.');
            $label = trim($_POST['phone_label'] ?? '');
            $makePrimary = ($_POST['is_primary'] ?? '') === '1';
            if (!addCustomerPhone($customer_id, $phone, $label, $makePrimary)) {
                throw new RuntimeException('ثبت شماره انجام نشد؛ شاید این شماره متعلق به مشتری دیگری باشد.');
            }
            $message = 'شماره تماس ثبت شد.';
        } elseif ($action === 'remove_phone') {
            if (!$canEdit) throw new RuntimeException('شما دسترسی ویرایش ندارید.');
            $phoneId = (int)($_POST['phone_id'] ?? 0);
            if (!removeCustomerPhone($customer_id, $phoneId)) throw new RuntimeException('حذف شماره انجام نشد.');
            $message = 'شماره حذف شد.';
        } elseif ($action === 'primary_phone') {
            if (!$canEdit) throw new RuntimeException('شما دسترسی ویرایش ندارید.');
            $phoneId = (int)($_POST['phone_id'] ?? 0);
            if (!setPrimaryCustomerPhone($customer_id, $phoneId)) throw new RuntimeException('تغییر شماره اصلی انجام نشد.');
            $message = 'شماره اصلی تغییر کرد.';
        } elseif ($action === 'assign_car') {
            if (!$canEdit) throw new RuntimeException('شما دسترسی ویرایش ندارید.');
            $carId = (int)($_POST['car_id'] ?? 0);
            if ($carId <= 0) throw new RuntimeException('خودرو را انتخاب کنید.');
            if (!assignCarToCustomer($carId, $customer_id)) {
                throw new RuntimeException('اتصال خودرو به مشتری انجام نشد.');
            }
            $message = 'خودرو به این مشتری متصل شد.';
        } elseif ($action === 'unlink_car') {
            if (!$canEdit) throw new RuntimeException('شما دسترسی ویرایش ندارید.');
            $carId = (int)($_POST['car_id'] ?? 0);
            if ($carId <= 0) throw new RuntimeException('خودرو مشخص نیست.');
            if (!detachCarFromCustomer($carId)) {
                throw new RuntimeException('جداسازی خودرو انجام نشد.');
            }
            $message = 'خودرو از این مشتری جدا شد.';
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
    // در صورت خطای اعتبارسنجی، اطلاعات مشتری دوباره خوانده می‌شود
    $customer = getCustomerById($customer_id);
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fas fa-user"></i> پروفایل مشتری</h2>
        <p style="color:var(--gray-500);margin-top:0.25rem;">همه خودروها، سوابق و کیف پول یک مشتری در یک صفحه.</p>
    </div>
    <a class="btn-outline btn-sm" href="customers.php"><i class="fas fa-users"></i> بازگشت به بانک مشتریان</a>
</div>

<?php if ($message): ?><div class="alert success"><?= customerH($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error"><?= customerH($error) ?></div><?php endif; ?>

<?php if (!$customer): ?>
    <div class="alert error">مشتری یافت نشد. <a href="customers.php">بازگشت به فهرست مشتریان</a></div>
<?php else:
    $cars = getCustomerCars($customer_id);
    $stats = getCustomerStats($customer_id);
    $visits = getCustomerVisits($customer_id, 50);
    $loyaltyFree = getLoyaltyFreeCount();
    $loyaltyCount = $stats['paid_visits'];
    $loyaltyCurrent = ($loyaltyFree > 0 && $loyaltyCount > 0) ? ($loyaltyCount % $loyaltyFree) : 0;
    if ($loyaltyCurrent === 0 && $loyaltyCount > 0 && $loyaltyFree > 0) $loyaltyCurrent = $loyaltyFree;
    $loyaltyPercent = $loyaltyFree > 0 ? (int)round(($loyaltyCurrent / $loyaltyFree) * 100) : 0;
    $scope = getLoyaltyScope();

    $candidateCars = [];
    if ($canEdit) {
        $stmt = $pdo->prepare("SELECT car_id, plate_number, model, owner_name, phone_number, customer_id
                               FROM cars
                               WHERE customer_id IS NULL OR customer_id <> ?
                               ORDER BY registration_date DESC LIMIT 100");
        $stmt->execute([$customer_id]);
        $candidateCars = $stmt->fetchAll();
    }

    $customerPhones = getCustomerPhones($customer_id);
    $primaryPhone = getCustomerPrimaryPhone($customer_id);
    $groups = $pdo->query('SELECT * FROM vehicle_type_groups WHERE is_active = 1 ORDER BY sort_order')->fetchAll();
    $groupTitles = [];
    foreach ($groups as $g) { $groupTitles[$g['type_group']] = $g['title']; }
    $showTiers = isTierPricingActive();
    $tiers = $showTiers ? getAllTiers() : [];
?>

<!-- خلاصه مشتری -->
<div class="box">
    <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:flex-start;">
        <div>
            <h3 style="margin-bottom:0.3rem;">
                <?= $customer['full_name'] !== null && $customer['full_name'] !== '' ? customerH($customer['full_name']) : '<span style="color:var(--gray-400);">بدون نام</span>' ?>
            </h3>
            <div style="direction:ltr;text-align:right;color:var(--gray-600);font-weight:700;">
                <?= customerH($customer['phone_number'] ?? 'بدون تلفن') ?>
            </div>
            <?php if (empty($customer['phone_number'])): ?>
                <div style="font-size:0.8rem;color:var(--gray-500);margin-top:0.3rem;">این مشتری شماره تلفن ثبت‌شده‌ای ندارد؛ گروه‌بندی خودروها باید دستی انجام شود.</div>
            <?php endif; ?>
        </div>
        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
            <?php if (!empty($cars)): ?>
                <a class="btn-sm btn-success" href="reception.php?tab=visit&car_id=<?= (int)$cars[0]['car_id'] ?>"><i class="fas fa-plus"></i> ثبت مراجعه</a>
            <?php endif; ?>
            <?php if ($canWallet): ?>
                <a class="btn-sm btn-outline" href="wallet.php?car_id=<?= (int)($cars[0]['car_id'] ?? 0) ?>"><i class="fas fa-wallet"></i> کیف پول</a>
            <?php endif; ?>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:0.8rem;margin-top:1rem;">
        <div style="background:var(--gray-50);border:1px solid var(--gray-200);border-radius:10px;padding:0.9rem;text-align:center;">
            <div style="font-size:0.78rem;color:var(--gray-500);">تعداد خودرو</div>
            <div style="font-size:1.4rem;font-weight:800;color:var(--primary);"><?= (int)$stats['car_count'] ?></div>
        </div>
        <div style="background:var(--gray-50);border:1px solid var(--gray-200);border-radius:10px;padding:0.9rem;text-align:center;">
            <div style="font-size:0.78rem;color:var(--gray-500);">جمع کیف پول</div>
            <div style="font-size:1.4rem;font-weight:800;color:var(--success);"><?= number_format((int)$stats['total_wallet']) ?></div>
            <div style="font-size:0.7rem;color:var(--gray-400);">تومان</div>
        </div>
        <div style="background:var(--gray-50);border:1px solid var(--gray-200);border-radius:10px;padding:0.9rem;text-align:center;">
            <div style="font-size:0.78rem;color:var(--gray-500);">تعداد مراجعات</div>
            <div style="font-size:1.4rem;font-weight:800;color:var(--gray-800);"><?= number_format((int)$stats['visit_count']) ?></div>
        </div>
        <div style="background:var(--gray-50);border:1px solid var(--gray-200);border-radius:10px;padding:0.9rem;text-align:center;">
            <div style="font-size:0.78rem;color:var(--gray-500);">آخرین مراجعه</div>
            <div style="font-size:1rem;font-weight:700;color:var(--gray-800);"><?= $stats['last_visit'] ? jdate('Y/m/d', strtotime($stats['last_visit'])) : '—' ?></div>
        </div>
        <div style="background:var(--gray-50);border:1px solid var(--gray-200);border-radius:10px;padding:0.9rem;text-align:center;">
            <div style="font-size:0.78rem;color:var(--gray-500);">مبلغ پرداخت‌شده</div>
            <div style="font-size:1.4rem;font-weight:800;color:var(--gray-800);"><?= number_format((int)$stats['total_spent']) ?></div>
            <div style="font-size:0.7rem;color:var(--gray-400);">تومان</div>
        </div>
        <div style="background:var(--gray-50);border:1px solid var(--gray-200);border-radius:10px;padding:0.9rem;text-align:center;">
            <div style="font-size:0.78rem;color:var(--gray-500);">وفاداری (مراجعات کامل)</div>
            <div style="font-size:1.4rem;font-weight:800;color:var(--warning);"><?= $loyaltyCount ?> / <?= $loyaltyFree ?></div>
            <div style="font-size:0.68rem;color:var(--gray-400);"><?= $scope === 'customer' ? 'شمارش مشترک بین خودروها' : 'شمارش جدا برای هر خودرو' ?></div>
        </div>
    </div>
</div>

<!-- شماره‌های تماس مشتری -->
<div class="box">
    <h3><i class="fas fa-phone"></i> شماره‌های تماس (<?= count($customerPhones) ?>)</h3>
    <p style="color:var(--gray-500);font-size:0.85rem;margin-bottom:0.8rem;">
        هر مشتری می‌تواند چند شماره داشته باشد؛ شماره اصلی برای جستجوها و پیامک‌ها استفاده می‌شود.
        شماره‌های ثبت‌شدهٔ خودروها هم خودکار به همین لیست اضافه می‌شوند.
    </p>

    <?php if (empty($customerPhones)): ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">شماره‌ای ثبت نشده است.</p>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr><th>شماره</th><th>برچسب</th><th>وضعیت</th><th>عملیات</th></tr>
                </thead>
                <tbody>
                <?php foreach ($customerPhones as $p): ?>
                    <tr>
                        <td style="direction:ltr;text-align:right;font-weight:700;"><?= customerH($p['phone_number']) ?></td>
                        <td><?= customerH($p['label'] ?? '—') ?></td>
                        <td>
                            <?php if (!empty($p['is_primary'])): ?>
                                <span class="mini-badge primary">اصلی</span>
                            <?php else: ?>
                                <span style="font-size:0.78rem;color:var(--gray-500);">فرعی</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <?php if ($canEdit && empty($p['is_primary'])): ?>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="action" value="primary_phone">
                                        <input type="hidden" name="phone_id" value="<?= (int)$p['phone_id'] ?>">
                                        <button type="submit" class="btn-sm btn-outline">اصلی شود</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canEdit): ?>
                                    <form method="post" style="display:inline;" onsubmit="return confirm('این شماره حذف شود؟');">
                                        <input type="hidden" name="action" value="remove_phone">
                                        <input type="hidden" name="phone_id" value="<?= (int)$p['phone_id'] ?>">
                                        <button type="submit" class="btn-sm btn-outline" style="color:var(--danger);border-color:var(--danger);">حذف</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($canEdit): ?>
    <form method="post" class="form-inline" style="gap:0.6rem;flex-wrap:wrap;align-items:flex-end;margin-top:0.9rem;">
        <input type="hidden" name="action" value="add_phone">
        <div style="flex:1;min-width:170px;">
            <label style="display:block;font-size:0.8rem;color:var(--gray-500);">شماره جدید</label>
            <input type="text" name="phone_number" placeholder="09xxxxxxxxx" required style="direction:ltr;text-align:left;width:100%;">
        </div>
        <div style="flex:1;min-width:140px;">
            <label style="display:block;font-size:0.8rem;color:var(--gray-500);">برچسب (اختیاری)</label>
            <input type="text" name="phone_label" placeholder="موبایل، منزل، محل کار..." style="width:100%;">
        </div>
        <label style="display:flex;align-items:center;gap:0.35rem;font-size:0.82rem;color:var(--gray-600);">
            <input type="checkbox" name="is_primary" value="1"> به‌عنوان شماره اصلی
        </label>
        <button type="submit" class="btn-primary"><i class="fas fa-plus"></i> افزودن شماره</button>
    </form>
    <?php endif; ?>
</div>

<!-- خودروهای مشتری -->
<div class="box">
    <h3><i class="fas fa-car-side"></i> خودروهای این مشتری (<?= count($cars) ?>)</h3>
    <?php if (empty($cars)): ?>
        <p style="color:var(--gray-500);">خودرویی برای این مشتری ثبت نشده است.</p>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>پلاک</th><th>مدل و رنگ</th><th>گروه</th><th>کیف پول</th><th>مراجعات</th><th>آخرین مراجعه</th><th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($cars as $c): ?>
                    <tr>
                        <td><?= plateHtml($c['plate_number'] ?? '', 'sm') ?></td>
                        <td>
                            <?php if (($c['model'] ?? '') !== ''): ?>
                                <span style="font-weight:600;"><?= customerH($c['model']) ?></span>
                            <?php else: ?>
                                <span style="color:var(--gray-400);">—</span>
                            <?php endif; ?>
                            <?php if (($c['color'] ?? '') !== ''): ?>
                                <div style="font-size:0.75rem;color:var(--gray-500);">رنگ: <?= customerH($c['color']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span style="background:var(--primary-light);color:var(--primary);padding:2px 8px;border-radius:6px;font-size:0.72rem;font-weight:600;"><?= !empty($c['type_group']) ? customerH($groupTitles[$c['type_group']] ?? $c['type_group']) : '—' ?></span></td>
                        <td style="font-weight:700;color:var(--success);"><?= number_format((int)($c['wallet_balance'] ?? 0)) ?></td>
                        <td><?= number_format((int)($c['visit_count'] ?? 0)) ?></td>
                        <td style="font-size:0.82rem;"><?= !empty($c['last_visit']) ? jdate('Y/m/d', strtotime($c['last_visit'])) : '—' ?></td>
                        <td>
                            <div class="action-buttons">
                                <a href="reception.php?tab=visit&car_id=<?= (int)$c['car_id'] ?>" class="btn-sm btn-success">مراجعه</a>
                                <a href="car_history.php?car_id=<?= (int)$c['car_id'] ?>" class="btn-sm btn-outline">سوابق</a>
                                <?php if ($canWallet): ?>
                                    <a href="wallet.php?car_id=<?= (int)$c['car_id'] ?>" class="btn-sm btn-outline">کیف پول</a>
                                <?php endif; ?>
                                <a href="all_cars.php" class="btn-sm btn-outline">ویرایش</a>
                                <?php if ($canEdit && count($cars) > 1): ?>
                                    <form method="post" style="display:inline;" onsubmit="return confirm('این خودرو از مشتری جدا شود؟');">
                                        <input type="hidden" name="action" value="unlink_car">
                                        <input type="hidden" name="car_id" value="<?= (int)$c['car_id'] ?>">
                                        <button type="submit" class="btn-sm btn-outline" style="color:var(--danger);border-color:var(--danger);">جداسازی</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if ($canWallet && count($cars) >= 2): ?>
<!-- انتقال کیف پول بین خودروهای یک مشتری -->
<div class="box">
    <h3><i class="fas fa-right-left"></i> انتقال موجودی بین خودروهای این مشتری</h3>
    <p style="color:var(--gray-500);font-size:0.85rem;margin-bottom:0.8rem;">
        موجودی کیف پول هر خودرو جدا نگهداری می‌شود؛ با این فرم می‌توانید مبلغ را بین خودروهای همین مشتری جابه‌جا کنید.
    </p>
    <form method="post" class="form-inline" style="gap:0.6rem;flex-wrap:wrap;align-items:flex-end;" onsubmit="return confirm('انتقال موجودی ثبت شود؟');">
        <input type="hidden" name="action" value="transfer">
        <div>
            <label style="display:block;font-size:0.8rem;color:var(--gray-500);">از خودرو</label>
            <select name="from_car_id" required>
                <?php foreach ($cars as $c): ?>
                    <option value="<?= (int)$c['car_id'] ?>">
                        <?= customerH($c['plate_number']) ?> — موجودی: <?= number_format((int)$c['wallet_balance']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:var(--gray-500);">به خودرو</label>
            <select name="to_car_id" required>
                <?php foreach ($cars as $c): ?>
                    <option value="<?= (int)$c['car_id'] ?>">
                        <?= customerH($c['plate_number']) ?> — موجودی: <?= number_format((int)$c['wallet_balance']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:var(--gray-500);">مبلغ (تومان)</label>
            <input type="number" name="amount" min="1000" step="1000" required placeholder="مبلغ انتقال" style="min-width:140px;">
        </div>
        <button type="submit" class="btn-primary">انتقال</button>
    </form>
</div>
<?php endif; ?>

<?php if ($canEdit): ?>
<!-- افزودن خودروی جدید برای این مشتری -->
<div class="box">
    <h3><i class="fas fa-car"></i> افزودن خودروی جدید به این مشتری</h3>
    <p style="color:var(--gray-500);font-size:0.85rem;margin-bottom:0.8rem;">
        خودرو مستقیماً زیر همین مشتری ثبت می‌شود و پروفایل تکراری ساخته نمی‌شود.
        تلفن پیش‌فرض، شماره اصلی مشتری است.
    </p>
    <form method="post" data-loading-text="در حال ثبت خودرو">
        <input type="hidden" name="action" value="add_car">
        <input type="hidden" name="customer_id" value="<?= (int)$customer_id ?>">
        <div class="form-row">
            <div class="form-col">
                <label>شماره پلاک *</label>
                <input type="text" name="plate_number" required placeholder="مثال: ۱۲۳ ایران ۴۵" style="direction:ltr;text-align:center;font-weight:700;">
            </div>
            <div class="form-col">
                <label>مدل خودرو</label>
                <input type="text" name="model" list="model-list" data-model-input placeholder="نام مدل را تایپ کنید">
            </div>
            <div class="form-col">
                <label>رنگ</label>
                <input type="text" name="color" placeholder="سفید، مشکی...">
            </div>
        </div>
        <div class="form-row">
            <div class="form-col">
                <label>گروه خودرو</label>
                <select name="type_group" data-type-group>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?= customerH($g['type_group']) ?>"><?= customerH($g['title']) ?> (×<?= customerH($g['price_multiplier']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($showTiers): ?>
            <div class="form-col">
                <label>تیپ</label>
                <select name="tier_id" data-tier-select>
                    <option value="">بدون تیپ</option>
                    <?php foreach ($tiers as $t): ?>
                        <option value="<?= (int)$t['tier_id'] ?>"><?= customerH($t['name']) ?> (×<?= customerH($t['multiplier']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="form-col">
                <label>نام مالک</label>
                <input type="text" name="owner_name" value="<?= customerH($customer['full_name'] ?? '') ?>" placeholder="نام مالک">
            </div>
            <div class="form-col">
                <label>تلفن</label>
                <input type="text" name="phone_number" value="<?= customerH($primaryPhone) ?>" placeholder="09xxxxxxxxx" style="direction:ltr;text-align:left;">
            </div>
        </div>
        <div class="form-col mb-2">
            <label>یادداشت</label>
            <input type="text" name="notes" placeholder="خط و خش، توضیحات ظاهری...">
        </div>
        <button type="submit" class="btn-success"><i class="fas fa-save"></i> ثبت خودرو</button>
    </form>
</div>
<?php endif; ?>

<?php if ($canEdit && !empty($candidateCars)): ?>
<!-- اتصال خودروی دیگر به این مشتری -->
<div class="box">
    <h3><i class="fas fa-link"></i> اتصال خودروی موجود به این مشتری</h3>
    <p style="color:var(--gray-500);font-size:0.85rem;margin-bottom:0.8rem;">
        برای خودروهایی که شماره تلفن ندارند یا به اشتباه زیر مشتری دیگری ثبت شده‌اند.
        (برای ساخت خودروی تازه از فرم بالا استفاده کنید.)
    </p>
    <form method="post" class="form-inline" style="gap:0.6rem;flex-wrap:wrap;align-items:flex-end;">
        <input type="hidden" name="action" value="assign_car">
        <div style="flex:1;min-width:260px;">
            <label style="display:block;font-size:0.8rem;color:var(--gray-500);">خودرو</label>
            <select name="car_id" required style="width:100%;">
                <?php foreach ($candidateCars as $cc): ?>
                    <option value="<?= (int)$cc['car_id'] ?>">
                        <?= customerH($cc['plate_number']) ?> — <?= customerH($cc['model'] ?? '') ?> — <?= customerH($cc['owner_name'] ?? 'بدون نام') ?>
                        <?= $cc['phone_number'] ? ' (' . customerH($cc['phone_number']) . ')' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn-primary">اتصال خودرو</button>
    </form>
</div>
<?php endif; ?>

<!-- پیشرفت وفاداری -->
<div class="box">
    <h3><i class="fas fa-star"></i> امتیاز وفاداری</h3>
    <div style="background:var(--gray-50);border:1px solid var(--gray-200);border-radius:10px;padding:1rem;">
        <div style="display:flex;justify-content:space-between;margin-bottom:0.5rem;font-size:0.9rem;">
            <span><?= $loyaltyCount ?> مراجعه کامل از <?= $loyaltyFree ?> مراجعه برای سرویس رایگان</span>
            <strong><?= $loyaltyPercent ?>٪</strong>
        </div>
        <div style="background:var(--gray-200);border-radius:99px;height:10px;overflow:hidden;">
            <div style="background:var(--primary);height:100%;width:<?= min(100, $loyaltyPercent) ?>%;transition:width .3s;"></div>
        </div>
        <?php if ($loyaltyFree > 0 && $loyaltyCount > 0 && $loyaltyCount % $loyaltyFree === 0): ?>
            <div class="alert success" style="margin-top:0.8rem;margin-bottom:0;">این مشتری هم‌اکنون واجد دریافت سرویس رایگان است.</div>
        <?php endif; ?>
        <?php if ($scope === 'customer' && (int)$stats['car_count'] > 1): ?>
            <div style="font-size:0.8rem;color:var(--gray-500);margin-top:0.6rem;">مراجعات همه خودروهای این مشتری با هم شمرده می‌شود.</div>
        <?php endif; ?>
    </div>
</div>

<!-- تاریخچه مراجعات -->
<div class="box">
    <h3><i class="fas fa-clock-rotate-left"></i> آخرین مراجعات همه خودروها</h3>
    <?php if (empty($visits)): ?>
        <p style="color:var(--gray-500);">مراجعه‌ای ثبت نشده است.</p>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr><th>تاریخ</th><th>پلاک</th><th>سرویس‌ها</th><th>مبلغ</th><th>وضعیت</th><th>پرداخت</th><th>عملیات</th></tr>
                </thead>
                <tbody>
                <?php
                $statusLabels = ['waiting' => 'در انتظار', 'in_progress' => 'در حال انجام', 'ready' => 'آماده تحویل', 'delivered' => 'تحویل شده', 'canceled' => 'لغو شده'];
                $payLabels = ['unpaid' => 'پرداخت نشده', 'paid' => 'پرداخت شده', 'partial' => 'پرداخت جزئی'];
                foreach ($visits as $v): ?>
                    <tr>
                        <td style="font-size:0.82rem;"><?= customerH($v['visit_date_shamsi'] ?? '') ?></td>
                        <td><?= plateHtml($v['plate_number'] ?? '', 'sm') ?></td>
                        <td style="font-size:0.82rem;"><?= customerH($v['services_list'] ?? '—') ?></td>
                        <td style="font-weight:700;"><?= number_format((int)($v['total_cost'] ?? 0)) ?></td>
                        <td><span class="mini-badge primary"><?= customerH($statusLabels[$v['status']] ?? $v['status']) ?></span></td>
                        <td style="font-size:0.8rem;"><?= customerH($payLabels[$v['payment_status']] ?? $v['payment_status']) ?></td>
                        <td><a href="visit_details.php?visit_id=<?= (int)$v['visit_id'] ?>" class="btn-sm btn-outline">جزئیات</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php endif; ?>

<style>
.mini-badge { display:inline-flex; padding:2px 8px; border-radius:6px; font-size:0.72rem; font-weight:700; }
.mini-badge.primary { background:var(--primary-light); color:var(--primary); }
.page-header { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; flex-wrap:wrap; }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
