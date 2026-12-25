<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/plate_helper.php';
require_once __DIR__ . '/../controllers/car_controller.php';
require_once __DIR__ . '/../controllers/visit_controller.php';
require_once __DIR__ . '/../controllers/loyalty_controller.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';
require_once __DIR__ . '/../controllers/appointment_controller.php';
require_once __DIR__ . '/../controllers/customer_controller.php';

$page_title = 'پذیرش';
$allowedTabs = ['visit', 'fast', 'cars'];
$tab = $_GET['tab'] ?? 'visit';
$appointmentId = isset($_GET['appointment_id']) ? (int)$_GET['appointment_id'] : 0;
if ($appointmentId > 0 && !isset($_GET['tab'])) {
    $tab = 'fast';
}
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'visit';
}

function receptionH($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function receptionNormalizeDateTime(?string $value): ?string {
    $value = trim((string)$value);
    if ($value === '') return null;
    $value = str_replace('T', ' ', $value);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
        return $value . ':00';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
        return $value;
    }
    return null;
}

function receptionSelectedServiceIds(array $selectedServices): array {
    global $pdo;
    $serviceIds = [];
    foreach ($selectedServices as $srv) {
        $srv = trim((string)$srv);
        if ($srv === '') continue;
        $stmt = $pdo->prepare('SELECT service_id FROM services WHERE service_name = ? AND is_active = 1');
        $stmt->execute([$srv]);
        $sid = $stmt->fetchColumn();
        if ($sid) $serviceIds[] = (int)$sid;
    }
    return array_values(array_unique($serviceIds));
}

function receptionCreateVisitForCar(int $carId, array $selectedServices, ?string $estimatedTime, ?string $notes, array $manualPrices = [], array $serviceDays = []): int {
    $car = getCarById($carId);
    if (!$car) {
        throw new RuntimeException('خودرو یافت نشد.');
    }
    $serviceIds = receptionSelectedServiceIds($selectedServices);
    if (empty($serviceIds)) {
        throw new RuntimeException('حداقل یک سرویس انتخاب کنید.');
    }

    return createVisit([
        'car_id' => $carId,
        'vehicle_type_group' => $car['type_group'] ?? 'passenger_domestic',
        'service_type' => implode(':', array_map('trim', $selectedServices)),
        'services' => $serviceIds,
        'service_prices' => $manualPrices,
        'service_days' => $serviceDays,
        'estimated_completion_time' => $estimatedTime,
        'notes' => $notes,
        'force_free_service' => isEligibleForFreeService($carId),
    ]);
}

function receptionRenderServices(array $services, string $prefix, string $typeGroup = 'passenger_domestic', $tierId = null, bool $includeEta = true): void {
    ?>
    <div class="reception-services" data-service-box="<?= receptionH($prefix) ?>">
        <div class="reception-service-head">
            <h3><i class="fas fa-wrench"></i> انتخاب سرویس</h3>
            <span class="reception-group-info">گروه: <strong data-group-label><?= receptionH($typeGroup) ?></strong></span>
        </div>
        <div class="reception-service-grid">
            <?php foreach ($services as $srv): ?>
                <?php $price = getServicePrice($srv['service_name'], $typeGroup, $tierId ? (int)$tierId : null); ?>
                <?php if (!empty($srv['requires_manual_price'])): ?>
                    <!-- خدمت توافقی: قیمت را اپراتور بسته به شرایط خودرو اعلام می‌کند -->
                    <div class="reception-service-item service-manual-item">
                        <input type="checkbox" name="service_type[]" value="<?= receptionH($srv['service_name']) ?>" data-service-id="<?= (int)$srv['service_id'] ?>" data-price="0" data-manual="1">
                        <span class="service-name"><?= receptionH($srv['service_name']) ?> <span class="manual-price-hint">قیمت توافقی</span></span>
                        <input type="number" class="service-manual-price" name="manual_price[<?= (int)$srv['service_id'] ?>]" min="0" step="1000" placeholder="قیمت (تومان)" title="قیمت اعلامی اپراتور بسته به شرایط خودرو">
                        <span class="service-manual-days-wrap" title="مدت انجام (روز) — برای کارهای چندروزه مانند صافکاری و نقاشی">
                            <input type="number" class="service-manual-days" name="duration_days[<?= (int)$srv['service_id'] ?>]" min="0" max="60" value="1">
                            <span>روز</span>
                        </span>
                    </div>
                <?php else: ?>
                    <label class="reception-service-item">
                        <input type="checkbox" name="service_type[]" value="<?= receptionH($srv['service_name']) ?>" data-service-id="<?= (int)$srv['service_id'] ?>" data-price="<?= (int)$price ?>">
                        <span class="service-name"><?= receptionH($srv['service_name']) ?></span>
                        <span class="service-price"><?= number_format($price) ?> تومان</span>
                    </label>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <div class="reception-total-row">
            <span>جمع سرویس‌ها</span>
            <strong data-total>0 تومان</strong>
        </div>
        <?php if ($includeEta): ?>
            <div class="form-row">
                <div class="form-col">
                    <label>زمان تحویل تقریبی</label>
                    <input type="datetime-local" name="estimated_completion_time">
                </div>
                <div class="form-col">
                    <label>یادداشت مراجعه</label>
                    <textarea name="visit_notes" rows="2" placeholder="توضیحات پذیرش..."></textarea>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

$canCreateVisit = isOperator();
$openShift = $canCreateVisit ? getOpenShift() : null;
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save_car') {
            $plate = trim($_POST['plate_number'] ?? '');
            if ($plate === '') {
                throw new RuntimeException('شماره پلاک الزامی است.');
            }
            if (getCarByPlate($plate)) {
                throw new RuntimeException('این پلاک قبلاً ثبت شده است.');
            }
            $modelName = trim($_POST['model'] ?? '');
            $modelInfo = getVehicleModelByName($modelName);
            $linkedCustomerId = (int)($_POST['customer_id'] ?? 0);
            createCar([
                'plate_number' => $plate,
                'model' => $modelName,
                'color' => trim($_POST['color'] ?? ''),
                'owner_name' => trim($_POST['owner_name'] ?? ''),
                'phone_number' => trim($_POST['phone_number'] ?? ''),
                'notes' => trim($_POST['notes'] ?? ''),
                'tier_id' => $_POST['tier_id'] ?? null,
                'type_group' => $modelInfo['type_group'] ?? ($_POST['type_group'] ?? 'passenger_domestic'),
            ], $linkedCustomerId > 0 ? $linkedCustomerId : null);
            header('Location: ' . BASE_URL . '/reception.php?tab=cars&saved=1');
            exit;
        }

        if ($action === 'update_car') {
            $carId = (int)($_POST['edit_car_id'] ?? 0);
            if ($carId <= 0) {
                throw new RuntimeException('خودرو برای ویرایش مشخص نیست.');
            }
            updateCar($carId, [
                'plate_number' => trim($_POST['plate_number'] ?? ''),
                'model' => trim($_POST['model'] ?? ''),
                'color' => trim($_POST['color'] ?? ''),
                'owner_name' => trim($_POST['owner_name'] ?? ''),
                'phone_number' => trim($_POST['phone_number'] ?? ''),
                'notes' => trim($_POST['notes'] ?? ''),
                'tier_id' => $_POST['tier_id'] ?? null,
                'type_group' => $_POST['type_group'] ?? null,
                'customer_id' => (int)($_POST['customer_id'] ?? 0),
            ]);
            $q = trim($_POST['return_q'] ?? '');
            header('Location: ' . BASE_URL . '/reception.php?tab=cars&updated=1' . ($q !== '' ? '&q=' . urlencode($q) : ''));
            exit;
        }

        if ($action === 'create_visit') {
            $workflow = ($_POST['workflow'] ?? 'visit') === 'fast' ? 'fast' : 'visit';
            $tab = $workflow;
            if (!$canCreateVisit) {
                throw new RuntimeException('شما دسترسی ثبت مراجعه ندارید.');
            }
            if (!$openShift) {
                throw new RuntimeException('برای ثبت مراجعه ابتدا باید شیفت کاری باز شود.');
            }

            $carId = (int)($_POST['car_id'] ?? 0);
            $plate = trim($_POST['plate_number'] ?? '');
            $car = $carId > 0 ? getCarById($carId) : null;
            if (!$car && $plate !== '') {
                $car = getCarByPlate($plate);
                if ($car) {
                    $carId = (int)$car['car_id'];
                }
            }

            if (!$car) {
                if ($plate === '') {
                    throw new RuntimeException('شماره پلاک الزامی است.');
                }
                $modelName = trim($_POST['model'] ?? '');
                $modelInfo = getVehicleModelByName($modelName);
                $linkedCustomerId = (int)($_POST['customer_id'] ?? 0);
                $carId = createCar([
                    'plate_number' => $plate,
                    'model' => $modelName,
                    'color' => trim($_POST['color'] ?? ''),
                    'owner_name' => trim($_POST['owner_name'] ?? ''),
                    'phone_number' => trim($_POST['phone_number'] ?? ''),
                    'notes' => trim($_POST['notes'] ?? ''),
                    'tier_id' => $_POST['tier_id'] ?? null,
                    'type_group' => $modelInfo['type_group'] ?? ($_POST['type_group'] ?? 'passenger_domestic'),
                ], $linkedCustomerId > 0 ? $linkedCustomerId : null);
                $car = getCarById($carId);
            }

            if (!$car || $carId <= 0) {
                throw new RuntimeException('خطا در دریافت اطلاعات خودرو.');
            }

            $selectedServices = $_POST['service_type'] ?? [];
            if (!is_array($selectedServices)) $selectedServices = [$selectedServices];
            $selectedServices = array_values(array_filter(array_map('trim', $selectedServices)));

            // قیمت‌های دستی اعلامی اپراتور برای خدمات توافقی (مانند صافکاری و نقاشی)
            $manualPrices = [];
            $postedManual = $_POST['manual_price'] ?? [];
            if (is_array($postedManual)) {
                foreach ($postedManual as $sid => $p) {
                    $sid = (int)$sid;
                    $p = normalizeNumericInput($p);
                    if ($sid > 0 && $p !== '' && is_numeric($p) && (float)$p >= 0) {
                        $manualPrices[$sid] = (int)$p;
                    }
                }
            }

            // مدت انجام (روز) خدمات چندروزه مانند صافکاری و نقاشی
            $serviceDays = [];
            $postedDays = $_POST['duration_days'] ?? [];
            if (is_array($postedDays)) {
                foreach ($postedDays as $sid => $d) {
                    $sid = (int)$sid;
                    $d = normalizeNumericInput($d);
                    if ($sid > 0 && $d !== '' && is_numeric($d)) {
                        $d = (int)$d;
                        if ($d > 0 && $d <= 60) {
                            $serviceDays[$sid] = $d;
                        }
                    }
                }
            }

            $estimatedTime = receptionNormalizeDateTime($_POST['estimated_completion_time'] ?? null);
            $visitId = receptionCreateVisitForCar($carId, $selectedServices, $estimatedTime, trim($_POST['visit_notes'] ?? ''), $manualPrices, $serviceDays);

            $postedAppointmentId = (int)($_POST['appointment_id'] ?? 0);
            if ($postedAppointmentId > 0) {
                updateAppointmentStatus($postedAppointmentId, 'arrived');
            }

            header('Location: ' . BASE_URL . '/invoice_preview.php?visit_id=' . $visitId);
            exit;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

if (isset($_GET['saved'])) $success = 'خودرو با موفقیت ثبت شد.';
if (isset($_GET['updated'])) $success = 'اطلاعات خودرو به‌روزرسانی شد.';

$showTiers = isTierPricingActive();
$tiers = getAllTiers();
$groups = $pdo->query('SELECT * FROM vehicle_type_groups WHERE is_active = 1 ORDER BY sort_order')->fetchAll();
$groupTitles = [];
foreach ($groups as $g) { $groupTitles[$g['type_group']] = $g['title']; }
$models = getAllVehicleModels();
$services = $pdo->query('SELECT * FROM services WHERE is_active = 1 ORDER BY category, service_name')->fetchAll();

$appointment = $appointmentId ? getAppointmentById($appointmentId) : null;
$prefillPlate = trim($_GET['plate'] ?? '');
if ($appointment && $prefillPlate === '' && !empty($appointment['plate_number'])) {
    $prefillPlate = $appointment['plate_number'];
}

$selectedCarId = (int)($_GET['car_id'] ?? 0);
$selectedPlate = trim($_GET['plate'] ?? '');
$selectedCar = null;
if ($selectedCarId > 0) {
    $selectedCar = getCarById($selectedCarId);
} elseif ($selectedPlate !== '' && $tab === 'visit') {
    $selectedCar = getCarByPlate($selectedPlate);
}
$fastCar = $prefillPlate !== '' ? getCarByPlate($prefillPlate) : null;

// خودروهای همین مشتری + وضعیت وفاداری (مشتریان چند خودرویی)
$siblingCars = [];
$selectedCustomer = null;
$selectedLoyalty = null;
if ($selectedCar) {
    $selectedCustomerId = (int)($selectedCar['customer_id'] ?? 0) ?: (int)(getCustomerIdForCar((int)$selectedCar['car_id']) ?? 0);
    $selectedCustomer = $selectedCustomerId > 0 ? getCustomerById($selectedCustomerId) : null;
    $siblingCars = $selectedCustomerId > 0 ? array_values(array_filter(getCustomerCars($selectedCustomerId), fn($c) => (int)$c['car_id'] !== (int)$selectedCar['car_id'])) : [];
    $selectedLoyalty = getLoyaltyProgress((int)$selectedCar['car_id']);
}

$q = trim($_GET['q'] ?? '');
$searchResults = $q !== '' ? searchCars($q) : [];

// جستجوی مشتری بر اساس شماره تلفن (مشتریان چند خودرویی)
$phoneQuery = trim($_GET['phone'] ?? '');
$phoneCars = [];
$phoneCustomer = null;
if ($phoneQuery !== '' && $tab === 'visit') {
    $phoneCars = findCarsByPhoneInput($phoneQuery);
    $phoneCustomer = findCustomerByPhone($phoneQuery);
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header reception-header">
    <div>
        <h2><i class="fas fa-right-to-bracket"></i> پذیرش</h2>
        <p>ثبت مراجعه، پذیرش سریع و مدیریت خودروها در یک مسیر انجام می‌شود.</p>
    </div>
    <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>/all_cars.php"><i class="fas fa-database"></i> بانک مشتریان</a>
</div>

<?php if ($error): ?><div class="alert error"><?= receptionH($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert success"><?= receptionH($success) ?></div><?php endif; ?>

<div class="tabs reception-tabs">
    <a class="tab-btn <?= $tab === 'visit' ? 'active' : '' ?>" href="<?= BASE_URL ?>/reception.php?tab=visit"><i class="fas fa-clipboard-check"></i> ثبت مراجعه</a>
    <a class="tab-btn <?= $tab === 'fast' ? 'active' : '' ?>" href="<?= BASE_URL ?>/reception.php?tab=fast"><i class="fas fa-bolt"></i> پذیرش سریع</a>
    <a class="tab-btn <?= $tab === 'cars' ? 'active' : '' ?>" href="<?= BASE_URL ?>/reception.php?tab=cars"><i class="fas fa-car-side"></i> خودروها</a>
</div>

<?php if (!$canCreateVisit && in_array($tab, ['visit', 'fast'], true)): ?>
    <div class="alert error">شما دسترسی ثبت مراجعه ندارید. بخش خودروها همچنان قابل استفاده است.</div>
<?php elseif (!$openShift && in_array($tab, ['visit', 'fast'], true)): ?>
    <div class="alert info">
        شیفت کاری باز نیست. برای ثبت مراجعه ابتدا شیفت را باز کنید.
        <a class="btn btn-success btn-sm" href="<?= BASE_URL ?>/settlement.php"><i class="fas fa-door-open"></i> باز کردن شیفت</a>
    </div>
<?php endif; ?>

<?php if ($tab === 'visit'): ?>
    <div class="box">
        <h3><i class="fas fa-magnifying-glass"></i> انتخاب خودرو</h3>
        <form method="get" class="form-inline">
            <input type="hidden" name="tab" value="visit">
            <input type="text" name="plate" value="<?= receptionH($selectedPlate) ?>" placeholder="پلاک خودرو" style="flex:1;min-width:180px;direction:ltr;text-align:center;font-weight:700;">
            <input type="text" name="phone" value="<?= receptionH($phoneQuery) ?>" placeholder="تلفن مشتری (برای دیدن همه خودروها)" style="flex:1;min-width:200px;direction:ltr;text-align:left;">
            <button type="submit" class="btn-primary"><i class="fas fa-search"></i> جستجو</button>
            <a class="btn-secondary" href="<?= BASE_URL ?>/reception.php?tab=visit"><i class="fas fa-eraser"></i> پاک کردن</a>
        </form>
        <p style="color:var(--gray-500);font-size:0.78rem;margin-top:0.5rem;">برای مشتریان چند خودرو: با شماره تلفن، همه خودروهای او نمایش داده می‌شود.</p>
    </div>

    <?php if ($phoneQuery !== ''): ?>
        <div class="box">
            <h3><i class="fas fa-users"></i> خودروهای مشتری با شماره <?= receptionH($phoneQuery) ?>
                <?php if ($phoneCustomer): ?>
                    <span class="mini-badge primary"><?= count($phoneCars) ?> خودرو</span>
                <?php endif; ?>
            </h3>
            <?php if (empty($phoneCars)): ?>
                <div class="alert info">خودرویی با این شماره تلفن ثبت نشده است. می‌توانید پلاک را جستجو کنید یا خودروی جدید ثبت کنید.</div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr><th>پلاک</th><th>مدل</th><th>مالک</th><th>کیف پول</th><th>عملیات</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($phoneCars as $pc): ?>
                            <tr>
                                <td><?= plateHtml($pc['plate_number'] ?? '', 'sm') ?></td>
                                <td><?= receptionH($pc['model'] ?? '—') ?></td>
                                <td><?= receptionH($pc['owner_name'] ?? '—') ?></td>
                                <td style="font-weight:700;color:var(--success);"><?= number_format((int)($pc['wallet_balance'] ?? 0)) ?></td>
                                <td>
                                    <a href="<?= BASE_URL ?>/reception.php?tab=visit&car_id=<?= (int)$pc['car_id'] ?>" class="btn-sm btn-success">انتخاب</a>
                                    <a href="<?= BASE_URL ?>/car_history.php?car_id=<?= (int)$pc['car_id'] ?>" class="btn-sm btn-outline">سوابق</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($phoneCustomer): ?>
                    <a class="btn-sm btn-outline" style="margin-top:0.6rem;" href="<?= BASE_URL ?>/customer.php?customer_id=<?= (int)$phoneCustomer['customer_id'] ?>"><i class="fas fa-user"></i> پروفایل کامل مشتری</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($selectedCar): ?>
        <div class="reception-grid two">
            <div class="box">
                <h3><i class="fas fa-car"></i> اطلاعات خودرو</h3>
                <div class="reception-car-summary">
                    <?= plateHtml($selectedCar['plate_number'], 'lg') ?>
                    <div>
                        <strong><?= receptionH($selectedCar['model'] ?: 'مدل ثبت نشده') ?></strong>
                        <span><?= receptionH($selectedCar['color'] ?: 'رنگ ثبت نشده') ?> | <?= receptionH($selectedCar['owner_name'] ?: 'مالک ثبت نشده') ?></span>
                        <span style="direction:ltr;text-align:right;display:block;"><?= receptionH($selectedCar['phone_number'] ?: '') ?></span>
                    </div>
                </div>
                <div class="action-buttons mt-2">
                    <a class="btn-sm btn-outline" href="<?= BASE_URL ?>/car_history.php?car_id=<?= (int)$selectedCar['car_id'] ?>"><i class="fas fa-clock-rotate-left"></i> سوابق</a>
                    <a class="btn-sm btn-outline" href="<?= BASE_URL ?>/reception.php?tab=cars&q=<?= urlencode($selectedCar['plate_number']) ?>"><i class="fas fa-pencil"></i> ویرایش</a>
                    <?php if ($selectedCustomer): ?>
                        <a class="btn-sm btn-outline" href="<?= BASE_URL ?>/customer.php?customer_id=<?= (int)$selectedCustomer['customer_id'] ?>"><i class="fas fa-user"></i> پروفایل مشتری</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="box">
                <form method="post" class="reception-form" data-pricing-form data-loading-text="در حال ثبت مراجعه">
                    <input type="hidden" name="action" value="create_visit">
                    <input type="hidden" name="workflow" value="visit">
                    <input type="hidden" name="car_id" value="<?= (int)$selectedCar['car_id'] ?>">
                    <?php receptionRenderServices($services, 'visit_existing', $selectedCar['type_group'] ?? 'passenger_domestic', $selectedCar['tier_id'] ?? null); ?>
                    <div class="sticky-action-bar"><button type="submit" class="btn-success" <?= (!$canCreateVisit || !$openShift) ? 'disabled' : '' ?>><i class="fas fa-check"></i> ثبت مراجعه</button></div>
                </form>
            </div>
        </div>

        <?php if (!empty($siblingCars) || $selectedLoyalty): ?>
        <div class="box">
            <h3><i class="fas fa-users"></i> مشتری این خودرو
                <?php if ($selectedCustomer && trim((string)($selectedCustomer['full_name'] ?? '')) !== ''): ?>
                    <span class="mini-badge primary"><?= receptionH($selectedCustomer['full_name']) ?></span>
                <?php endif; ?>
            </h3>

            <?php if (!empty($siblingCars)): ?>
                <p style="color:var(--gray-600);font-size:0.85rem;margin-bottom:0.6rem;">
                    این مشتری <?= count($siblingCars) + 1 ?> خودرو دارد. برای پذیرش خودروی دیگر او، یکی را انتخاب کنید:
                </p>
                <div style="display:flex;gap:0.5rem;flex-wrap:wrap;margin-bottom:0.6rem;">
                    <?php foreach ($siblingCars as $sc): ?>
                        <a href="<?= BASE_URL ?>/reception.php?tab=visit&car_id=<?= (int)$sc['car_id'] ?>" class="btn-sm btn-outline">
                            <?= plateHtml($sc['plate_number'] ?? '', 'sm') ?>
                            <span style="font-size:0.72rem;color:var(--gray-500);"><?= receptionH($sc['model'] ?? '') ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <div style="display:flex;gap:1.2rem;flex-wrap:wrap;font-size:0.82rem;color:var(--gray-600);">
                    <span><i class="fas fa-wallet" style="color:var(--success);"></i> جمع کیف پول:
                        <strong style="color:var(--success);"><?= number_format((int)($selectedCar['wallet_balance'] ?? 0) + array_sum(array_map(fn($c) => (int)($c['wallet_balance'] ?? 0), $siblingCars))) ?> تومان</strong>
                    </span>
                    <a href="<?= BASE_URL ?>/customer.php?customer_id=<?= (int)($selectedCustomer['customer_id'] ?? 0) ?>" style="color:var(--primary);font-weight:700;">مشاهده پروفایل کامل مشتری</a>
                </div>
            <?php endif; ?>

            <?php if ($selectedLoyalty): ?>
                <div style="margin-top:0.7rem;background:var(--gray-50);border:1px solid var(--gray-200);border-radius:8px;padding:0.6rem 0.8rem;font-size:0.82rem;color:var(--gray-600);">
                    <i class="fas fa-star" style="color:var(--warning);"></i>
                    وفاداری: <strong><?= (int)$selectedLoyalty['visit_count'] ?></strong> از <strong><?= (int)$selectedLoyalty['free_count'] ?></strong> مراجعه کامل
                    <?php if (!empty($selectedLoyalty['eligible'])): ?>
                        <span class="mini-badge primary" style="margin-right:6px;">سرویس رایگان فعال است</span>
                    <?php endif; ?>
                    <span style="color:var(--gray-400);">(<?= $selectedLoyalty['scope'] === 'customer' ? 'شمارش مشترک بین خودروهای همین مشتری' : 'شمارش جدا برای هر خودرو' ?>)</span>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

    <?php elseif ($selectedPlate !== ''): ?>
        <div class="box">
            <h3><i class="fas fa-car-side"></i> پلاک یافت نشد؛ ثبت خودرو و مراجعه</h3>
            <form method="post" class="reception-form" data-pricing-form data-loading-text="در حال ثبت مراجعه">
                <input type="hidden" name="action" value="create_visit">
                <input type="hidden" name="workflow" value="visit">
                <div class="form-row">
                    <div class="form-col">
                        <label>پلاک</label>
                        <input type="text" name="plate_number" value="<?= receptionH($selectedPlate) ?>" required style="direction:ltr;text-align:center;font-weight:700;">
                    </div>
                    <div class="form-col">
                        <label>مدل خودرو</label>
                        <input type="text" name="model" list="model-list" data-model-input placeholder="مثلاً پژو 206" required>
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
                                <option value="<?= receptionH($g['type_group']) ?>"><?= receptionH($g['title']) ?> (×<?= receptionH($g['price_multiplier']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($showTiers): ?>
                    <div class="form-col">
                        <label>تیپ</label>
                        <select name="tier_id" data-tier-select>
                            <option value="">بدون تیپ</option>
                            <?php foreach ($tiers as $t): ?>
                                <option value="<?= (int)$t['tier_id'] ?>"><?= receptionH($t['name']) ?> (×<?= receptionH($t['multiplier']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div class="form-col">
                        <label>مالک</label>
                        <input type="text" name="owner_name" placeholder="نام مالک" required>
                    </div>
                    <div class="form-col">
                        <label>تلفن</label>
                        <input type="text" name="phone_number" placeholder="09xxxxxxxxx" style="direction:ltr;text-align:left;">
                    </div>
                </div>
                <input type="hidden" name="customer_id" data-customer-id value="">
                <div data-customer-lookup></div>
                <div class="form-col mb-2">
                    <label>یادداشت خودرو</label>
                    <input type="text" name="notes" placeholder="خط و خش، توضیحات ظاهری...">
                </div>
                <?php receptionRenderServices($services, 'visit_new'); ?>
                <div class="sticky-action-bar"><button type="submit" class="btn-success" <?= (!$canCreateVisit || !$openShift) ? 'disabled' : '' ?>><i class="fas fa-check"></i> ثبت خودرو و مراجعه</button></div>
            </form>
        </div>
    <?php endif; ?>

<?php elseif ($tab === 'fast'): ?>
    <?php if ($appointment): ?>
        <div class="alert info">
            پذیرش از نوبت #<?= (int)$appointment['appointment_id'] ?>
            <?php if (!empty($appointment['customer_name'])): ?> - <?= receptionH($appointment['customer_name']) ?><?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="box">
        <h3><i class="fas fa-bolt"></i> پذیرش سریع</h3>
        <form method="post" class="reception-form" data-pricing-form id="fastReceptionForm" data-loading-text="در حال ثبت سریع">
            <input type="hidden" name="action" value="create_visit">
            <input type="hidden" name="workflow" value="fast">
            <input type="hidden" name="appointment_id" value="<?= (int)$appointmentId ?>">
            <input type="hidden" name="car_id" data-car-id value="<?= $fastCar ? (int)$fastCar['car_id'] : '' ?>">
            <div class="form-row">
                <div class="form-col">
                    <label>پلاک</label>
                    <input type="text" name="plate_number" data-plate-lookup value="<?= receptionH($prefillPlate) ?>" required style="direction:ltr;text-align:center;font-weight:700;">
                    <div class="plate-lookup-status" data-plate-msg></div>
                    <div data-customer-hint></div>
                </div>
                <div class="form-col">
                    <label>مدل</label>
                    <input type="text" name="model" list="model-list" data-model-input value="<?= receptionH($fastCar['model'] ?? '') ?>">
                </div>
                <div class="form-col">
                    <label>رنگ</label>
                    <input type="text" name="color" value="<?= receptionH($fastCar['color'] ?? '') ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-col">
                    <label>گروه خودرو</label>
                    <select name="type_group" data-type-group>
                        <?php foreach ($groups as $g): ?>
                            <option value="<?= receptionH($g['type_group']) ?>" <?= (($fastCar['type_group'] ?? 'passenger_domestic') === $g['type_group']) ? 'selected' : '' ?>><?= receptionH($g['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($showTiers): ?>
                <div class="form-col">
                    <label>تیپ</label>
                    <select name="tier_id" data-tier-select>
                        <option value="">بدون تیپ</option>
                        <?php foreach ($tiers as $t): ?>
                            <option value="<?= (int)$t['tier_id'] ?>" <?= ((string)($fastCar['tier_id'] ?? '') === (string)$t['tier_id']) ? 'selected' : '' ?>><?= receptionH($t['name']) ?> (×<?= receptionH($t['multiplier']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="form-col">
                    <label>مالک</label>
                    <input type="text" name="owner_name" value="<?= receptionH($fastCar['owner_name'] ?? '') ?>">
                </div>
                <div class="form-col">
                    <label>تلفن</label>
                    <input type="text" name="phone_number" value="<?= receptionH($fastCar['phone_number'] ?? '') ?>" style="direction:ltr;text-align:left;">
                </div>
            </div>
            <input type="hidden" name="customer_id" data-customer-id value="">
            <div data-customer-lookup></div>
            <div class="form-col mb-2">
                <label>یادداشت خودرو</label>
                <input type="text" name="notes" value="<?= receptionH($fastCar['notes'] ?? '') ?>" placeholder="خط و خش...">
            </div>
            <?php receptionRenderServices($services, 'fast', $fastCar['type_group'] ?? 'passenger_domestic', $fastCar['tier_id'] ?? null); ?>
            <div class="sticky-action-bar"><button type="submit" class="btn-success" <?= (!$canCreateVisit || !$openShift) ? 'disabled' : '' ?>><i class="fas fa-check"></i> ثبت مراجعه</button></div>
        </form>
    </div>

<?php elseif ($tab === 'cars'): ?>
    <div class="box">
        <h3><i class="fas fa-plus"></i> افزودن خودروی جدید</h3>
        <form method="post" data-pricing-form data-loading-text="در حال ثبت خودرو">
            <input type="hidden" name="action" value="save_car">
            <div class="form-row">
                <div class="form-col">
                    <label>شماره پلاک *</label>
                    <input type="text" name="plate_number" data-plate-lookup required placeholder="مثال: ۱۲۳ ایران ۴۵" style="direction:ltr;text-align:center;font-weight:700;">
                    <div class="plate-lookup-status" data-plate-msg></div>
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
                            <option value="<?= receptionH($g['type_group']) ?>"><?= receptionH($g['title']) ?> (ضریب: <?= receptionH($g['price_multiplier']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($showTiers): ?>
                <div class="form-col">
                    <label>تیپ خودرو</label>
                    <select name="tier_id" data-tier-select>
                        <option value="">بدون تیپ</option>
                        <?php foreach ($tiers as $t): ?>
                            <option value="<?= (int)$t['tier_id'] ?>"><?= receptionH($t['name']) ?> (×<?= receptionH($t['multiplier']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="form-col">
                    <label>نام مالک</label>
                    <input type="text" name="owner_name" placeholder="نام و نام خانوادگی">
                </div>
                <div class="form-col">
                    <label>شماره تلفن</label>
                    <input type="text" name="phone_number" placeholder="0912..." style="direction:ltr;text-align:left;">
                </div>
            </div>
            <input type="hidden" name="customer_id" data-customer-id value="">
            <div data-customer-lookup></div>
            <div class="form-col mb-2">
                <label>یادداشت</label>
                <input type="text" name="notes" placeholder="خط و خش، توضیحات ظاهری...">
            </div>
            <div class="sticky-action-bar"><button type="submit" class="btn-success"><i class="fas fa-save"></i> ثبت خودرو</button></div>
        </form>
    </div>

    <div class="box">
        <h3><i class="fas fa-magnifying-glass"></i> جستجوی خودرو</h3>
        <form method="get" class="form-inline">
            <input type="hidden" name="tab" value="cars">
            <input type="text" name="q" placeholder="جستجو بر اساس پلاک، مالک یا تلفن..." value="<?= receptionH($q) ?>" style="flex:1;min-width:220px;">
            <button type="submit" class="btn-primary"><i class="fas fa-search"></i> جستجو</button>
            <?php if ($q !== ''): ?><a href="<?= BASE_URL ?>/reception.php?tab=cars" class="btn-secondary">پاک کردن</a><?php endif; ?>
        </form>
    </div>

    <?php if ($q !== '' && count($searchResults) > 0): ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>پلاک</th><th>مدل</th><th>رنگ</th><th>گروه</th><?php if ($showTiers): ?><th>تیپ</th><?php endif; ?><th>مالک</th><th>تلفن</th><th>کیف پول</th><th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($searchResults as $car): ?>
                    <tr>
                        <td><?= plateHtml($car['plate_number'] ?? '', 'sm') ?></td>
                        <td><?= receptionH($car['model'] ?? '') ?></td>
                        <td><?= receptionH($car['color'] ?? '—') ?></td>
                        <td><span class="mini-badge primary"><?= receptionH($groupTitles[$car['type_group']] ?? $car['type_group'] ?? '—') ?></span></td>
                        <?php if ($showTiers): ?><td><span class="mini-badge purple"><?= receptionH($car['tier_name'] ?? ($car['tier_id'] ? 'تیپ ' . $car['tier_id'] : '—')) ?></span></td><?php endif; ?>
                        <td><?= receptionH($car['owner_name'] ?? '—') ?></td>
                        <td style="direction:ltr;text-align:left;"><?= receptionH($car['phone_number'] ?? '—') ?></td>
                        <td style="font-weight:700;color:var(--success);"><?= number_format($car['wallet_balance'] ?? 0) ?></td>
                        <td>
                            <div class="action-buttons">
                                <a href="<?= BASE_URL ?>/reception.php?tab=visit&car_id=<?= (int)$car['car_id'] ?>" class="btn-sm btn-success">مراجعه</a>
                                <a href="<?= BASE_URL ?>/car_history.php?car_id=<?= (int)$car['car_id'] ?>" class="btn-sm btn-outline">سوابق</a>
                                <button type="button" class="action-btn edit" data-car="<?= receptionH(json_encode($car, JSON_UNESCAPED_UNICODE)) ?>" title="ویرایش"><i class="fas fa-pencil"></i></button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($q !== ''): ?>
        <div class="alert info">نتیجه‌ای یافت نشد.</div>
    <?php endif; ?>
<?php endif; ?>

<datalist id="model-list">
    <?php foreach ($models as $m): ?>
        <option value="<?= receptionH($m['name']) ?>">
    <?php endforeach; ?>
</datalist>

<div id="editCarModal" class="modal-overlay" style="display:none;">
    <div class="modal-box" style="max-width:560px;">
        <div class="modal-header">
            <h3><i class="fas fa-pencil"></i> ویرایش خودرو</h3>
            <button class="modal-close" onclick="closeModal('editCarModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form method="post" id="editCarForm" data-loading-text="در حال ذخیره خودرو">
                <input type="hidden" name="action" value="update_car">
                <input type="hidden" name="edit_car_id" id="edit_car_id">
                <input type="hidden" name="return_q" value="<?= receptionH($q) ?>">
                <div class="form-group">
                    <label>پلاک</label>
                    <input type="text" name="plate_number" id="edit_plate" required style="direction:ltr;text-align:center;">
                </div>
                <div class="form-group">
                    <label>مدل</label>
                    <input type="text" name="model" id="edit_model" list="model-list">
                </div>
                <div class="form-row">
                    <div class="form-col"><label>رنگ</label><input type="text" name="color" id="edit_color"></div>
                    <div class="form-col"><label>گروه خودرو</label><select name="type_group" id="edit_type_group"><?php foreach ($groups as $g): ?><option value="<?= receptionH($g['type_group']) ?>"><?= receptionH($g['title']) ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="form-row">
                    <?php if ($showTiers): ?>
                    <div class="form-col"><label>تیپ</label><select name="tier_id" id="edit_tier"><option value="">بدون تیپ</option><?php foreach ($tiers as $t): ?><option value="<?= (int)$t['tier_id'] ?>"><?= receptionH($t['name']) ?> (×<?= receptionH($t['multiplier']) ?>)</option><?php endforeach; ?></select></div>
                    <?php endif; ?>
                    <div class="form-col"><label>مالک</label><input type="text" name="owner_name" id="edit_owner"></div>
                </div>
                <div class="form-group"><label>تلفن</label><input type="text" name="phone_number" id="edit_phone" style="direction:ltr;text-align:left;"></div>
                <input type="hidden" name="customer_id" data-customer-id value="">
                <div data-customer-lookup></div>
                <div class="form-group"><label>یادداشت</label><textarea name="notes" id="edit_notes" rows="2"></textarea></div>
                <div class="modal-footer">
                    <button type="submit" class="btn-primary">ذخیره</button>
                    <button type="button" class="btn-secondary" onclick="closeModal('editCarModal')">انصراف</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.reception-header { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; flex-wrap:wrap; }
.reception-header p { color:var(--gray-500); margin-top:0.25rem; }
.reception-tabs .tab-btn { text-decoration:none; display:inline-flex; align-items:center; gap:0.4rem; }
.reception-grid.two { display:grid; grid-template-columns:minmax(280px, 0.8fr) minmax(320px, 1.2fr); gap:1rem; align-items:start; }
.reception-car-summary { display:flex; align-items:center; gap:1rem; flex-wrap:wrap; }
.reception-car-summary strong { display:block; font-size:1.05rem; color:var(--gray-800); }
.reception-car-summary span { color:var(--gray-500); font-size:0.85rem; }
.reception-service-head { display:flex; align-items:center; justify-content:space-between; gap:1rem; flex-wrap:wrap; margin-bottom:0.8rem; }
.reception-service-head h3 { margin:0; }
.reception-group-info { color:var(--gray-500); font-size:0.82rem; }
.reception-service-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(210px, 1fr)); gap:0.75rem; margin-bottom:1rem; }
.reception-service-item { display:flex; align-items:center; gap:0.5rem; padding:0.65rem 0.8rem; background:var(--gray-50); border:1px solid var(--gray-200); border-radius:8px; cursor:pointer; min-height:48px; }
.reception-service-item:hover { border-color:var(--primary); background:var(--primary-light); }
.reception-service-item input { width:18px; height:18px; accent-color:var(--primary); flex:0 0 auto; }
.reception-service-item .service-name { flex:1; font-weight:600; min-width:0; }
.reception-service-item .service-price { color:var(--gray-500); font-size:0.78rem; white-space:nowrap; }
.reception-service-item:has(input:checked) { border-color:var(--primary); background:var(--primary-light); box-shadow:0 0 0 2px rgba(37,99,235,0.08); }
.reception-service-item .manual-price-hint { display:inline-block; background:var(--warning-light); color:#b45309; border-radius:6px; padding:1px 6px; font-size:0.68rem; font-weight:700; margin-right:4px; }
.reception-service-item .service-manual-price { width:100px; padding:6px 8px; border:1px solid var(--gray-300); border-radius:6px; font-size:0.8rem; direction:ltr; text-align:left; flex:0 0 auto; background:#fff; }
.reception-service-item .service-manual-price:focus { outline:none; border-color:var(--primary); box-shadow:0 0 0 2px rgba(37,99,235,0.12); }
.reception-service-item .service-manual-days-wrap { display:inline-flex; align-items:center; gap:3px; flex:0 0 auto; font-size:0.65rem; color:var(--gray-500); white-space:nowrap; }
.reception-service-item .service-manual-days { width:52px; padding:6px 6px; border:1px solid var(--gray-300); border-radius:6px; font-size:0.78rem; direction:ltr; text-align:center; background:#fff; flex:0 0 auto; }
.reception-service-item .service-manual-days:focus { outline:none; border-color:var(--primary); box-shadow:0 0 0 2px rgba(37,99,235,0.12); }
.reception-form .sticky-action-bar .btn-success { min-width:180px; justify-content:center; }
.reception-total-row { display:flex; align-items:center; justify-content:space-between; background:var(--gray-100); border-radius:8px; padding:0.8rem 1rem; margin-bottom:1rem; }
.reception-total-row strong { color:var(--primary); font-size:1.05rem; }
.mini-badge { display:inline-flex; padding:2px 8px; border-radius:6px; font-size:0.72rem; font-weight:700; }
.mini-badge.primary { background:var(--primary-light); color:var(--primary); }
.mini-badge.purple { background:var(--purple-light); color:var(--purple); }
button:disabled, .btn-success:disabled { opacity:0.55; cursor:not-allowed; transform:none; box-shadow:none; }
.customer-multi-hint { margin-top:6px; background:var(--warning-light); border:1px solid rgba(251,191,36,.45); color:#92400e; border-radius:8px; padding:7px 10px; font-size:0.8rem; line-height:1.8; }
.customer-multi-hint a { color:var(--primary); font-weight:700; text-decoration:none; margin-left:8px; display:inline-block; }
.customer-multi-hint .customer-profile-link { color:#b45309; }
.customer-lookup-ok { margin-top:6px; background:var(--success-light, #ecfdf5); border:1px solid rgba(16,185,129,.35); color:#065f46; border-radius:8px; padding:7px 10px; font-size:0.78rem; line-height:1.7; }
@media (max-width: 900px) { .reception-grid.two { grid-template-columns:1fr; } .reception-service-grid { grid-template-columns:1fr; } .reception-form .sticky-action-bar .btn-success { width:100%; } }
</style>

<script>
jQueryReady(function($) {
    function toFaMoney(amount) {
        amount = parseInt(amount, 10) || 0;
        return amount.toLocaleString('fa-IR') + ' تومان';
    }

    function recalc(form) {
        var total = 0;
        $(form).find('input[name="service_type[]"][data-price]').each(function() {
            if (!this.checked) return;
            var $cb = $(this);
            if ($cb.data('manual')) {
                // خدمات توافقی: قیمت از فیلد دستی اپراتور خوانده می‌شود
                var $priceInput = $cb.closest('.reception-service-item').find('.service-manual-price');
                total += parseInt($priceInput.val(), 10) || 0;
            } else {
                total += parseInt($cb.data('price'), 10) || 0;
            }
        });
        $(form).find('[data-total]').text(toFaMoney(total));
    }

    function updatePrices(form, data) {
        if (!data || !data.ok || !data.prices) return;
        var $form = $(form);
        if (data.type_group) $form.find('[data-group-label]').text(data.type_group);
        data.prices.forEach(function(p) {
            var $cb = $form.find('input[data-service-id="' + p.service_id + '"]');
            if (!$cb.length || $cb.data('manual')) return; // خدمات توافقی قیمت ثابت ندارند
            $cb.data('price', p.price).attr('data-price', p.price);
            $cb.closest('.reception-service-item').find('.service-price').text(toFaMoney(p.price));
        });
        recalc(form);
    }

    function fetchPricing(form) {
        var $form = $(form);
        var $modelInput = $form.find('[data-model-input]');
        var $groupSelect = $form.find('[data-type-group]');
        var $tierSelect = $form.find('[data-tier-select]');
        $.getJSON(window.BASE_URL + '/api_get_model_pricing.php', {
            model: $modelInput.length ? $modelInput.val().trim() : '',
            type_group: $groupSelect.length ? $groupSelect.val() : 'passenger_domestic',
            tier_id: $tierSelect.length ? $tierSelect.val() : ''
        }).done(function(data) {
            if (data && data.type_group && $groupSelect.length) $groupSelect.val(data.type_group);
            if (data && data.tier_id && $tierSelect.length) $tierSelect.val(data.tier_id);
            updatePrices(form, data);
        });
    }

    $('[data-pricing-form]').each(function() {
        var form = this;
        var $form = $(form);
        if ($form.find('input[name="service_type[]"]').length) {
            $form.on('submit', function(event) {
                var action = $form.find('input[name="action"]').val();
                var needsService = action === 'create_visit';
                var checked = $form.find('input[name="service_type[]"]:checked').length;
                if (needsService && !checked) {
                    event.preventDefault();
                    if (typeof showToast === 'function') showToast('حداقل یک سرویس انتخاب کنید', 'warning');
                    var btn = event.submitter || $form.find('button[type="submit"]')[0];
                    if (typeof setButtonLoading === 'function') setButtonLoading(btn, false);
                    return;
                }
                // خدمات قیمت‌دستی (مانند صافکاری و نقاشی): قیمت از قبل تعیین نمی‌شود؛
                // بعد از انجام کار، قیمت نهایی در صف یا تحویل اعلام و ثبت می‌شود.
            });
        }
        $form.find('input[name="service_type[]"]').on('change', function() { recalc(form); });
        // در خدمات توافقی، کلیک روی نام سرویس هم چک‌باکس را فعال کند
        $(document).on('click', '.service-manual-item .service-name', function(e) {
            if ($(e.target).hasClass('service-manual-price')) return;
            var $cb = $(this).closest('.reception-service-item').find('input[name="service_type[]"]');
            $cb.prop('checked', !$cb.prop('checked')).trigger('change');
        });
        // تغییر قیمت دستی نیز باید جمع را به‌روزرسانی کند
        $(document).on('input change', '.service-manual-price', function() {
            recalc($(this).closest('form')[0]);
        });
        recalc(form);

        var $modelInput = $form.find('[data-model-input]');
        var $groupSelect = $form.find('[data-type-group]');
        var $tierSelect = $form.find('[data-tier-select]');
        var timer;
        if ($modelInput.length) {
            $modelInput.on('input', function() {
                clearTimeout(timer);
                timer = setTimeout(function() { fetchPricing(form); }, 350);
            });
            $modelInput.on('change', function() { fetchPricing(form); });
        }
        $groupSelect.on('change', function() { fetchPricing(form); });
        $tierSelect.on('change', function() { fetchPricing(form); });
        if ($groupSelect.length || $modelInput.length || $tierSelect.length) fetchPricing(form);
    });

    $('[data-plate-lookup]').each(function() {
        var input = this;
        var $form = $(input).closest('form');
        var $msg = $form.find('[data-plate-msg]');
        var $carId = $form.find('[data-car-id]');
        var timer;
        function fill(id, value) {
            if (value !== null && value !== undefined) $form.find('[name="' + id + '"]').val(value);
        }
        $(input).on('input', function() {
            clearTimeout(timer);
            var plate = $(input).val().trim();
            $carId.val('');
            $form.find('[data-customer-hint]').empty();
            if (!$msg.length || plate.length < 3) { $msg.attr('class', 'plate-lookup-status'); return; }
            timer = setTimeout(function() {
                $.getJSON(window.BASE_URL + '/api_check_plate.php', { plate: plate })
                    .done(function(json) {
                        if (json.ok && json.exists && json.car) {
                            $carId.val(json.car.car_id || '');
                            fill('model', json.car.model || '');
                            fill('color', json.car.color || '');
                            fill('owner_name', json.car.owner_name || '');
                            fill('phone_number', json.car.phone_number || '');
                            fill('notes', json.car.notes || '');
                            fill('type_group', json.car.type_group || 'passenger_domestic');
                            fill('tier_id', json.car.tier_id || '');
                            $msg.text($carId.length ? 'پلاک موجود است؛ اطلاعات برای پذیرش بارگذاری شد.' : 'این پلاک قبلاً ثبت شده است.');
                            $msg.attr('class', 'plate-lookup-status ' + ($carId.length ? 'success' : 'error'));
                            if ($form.length) fetchPricing($form[0]);
                            loadCustomerHint($form, json.car.car_id);
                        } else {
                            $msg.attr('class', 'plate-lookup-status');
                        }
                    });
            }, 350);
        });
        if ($(input).val().trim().length >= 3) $(input).trigger('input');
    });

    // نمایش خودروهای دیگر همین مشتری در پذیرش سریع (مشتریان چند خودرویی)
    function loadCustomerHint($form, carId) {
        var $hint = $form.find('[data-customer-hint]');
        if (!$hint.length || !carId) return;
        $.getJSON(window.BASE_URL + '/api_customer_cars.php', { car_id: carId })
            .done(function(res) {
                if (!res || !res.ok || !res.found || (res.car_count || 0) <= 1) { $hint.empty(); return; }
                var html = '<div class="customer-multi-hint">⚠ این مشتری ' + res.car_count + ' خودرو دارد: ';
                (res.cars || []).forEach(function(c) {
                    if (c.car_id === carId) return;
                    var label = c.plate_number || '';
                    if (c.model) label += ' ' + c.model;
                    if (c.color) label += ' (' + c.color + ')';
                    html += '<a href="' + window.BASE_URL + '/reception.php?tab=visit&car_id=' + c.car_id + '">' + label + '</a> ';
                });
                if (res.customer && res.customer.customer_id) {
                    html += ' <a class="customer-profile-link" href="' + window.BASE_URL + '/customer.php?customer_id=' + res.customer.customer_id + '">پروفایل مشتری</a>';
                }
                html += '</div>';
                $hint.html(html);
            });
    }

    // تشخیص زندهٔ مشتری قدیمی هنگام ثبت خودرو/مراجعه (جلوگیری از پروفایل تکراری)
    function initCustomerLookup(form) {
        var $form = $(form);
        var $box = $form.find('[data-customer-lookup]').first();
        if (!$box.length || $box.data('bound')) return;
        $box.data('bound', 1);
        var $cid = $form.find('input[data-customer-id]').first();
        var $phone = $form.find('input[name="phone_number"]').first();
        var $owner = $form.find('input[name="owner_name"]').first();
        var timer;

        function clearSelection() {
            $cid.val('');
            $box.empty();
        }

        function selectMatch(m, auto) {
            $cid.val(m.customer_id || '');
            if ($owner.length && m.full_name && !$owner.val().trim()) $owner.val(m.full_name);
            var $div = $('<div class="customer-multi-hint"></div>');
            $div.append(document.createTextNode('مشتری موجود: '));
            $div.append($('<strong></strong>').text(m.full_name || 'بدون نام'));
            $div.append(document.createTextNode(' — ' + (m.car_count || 0) + ' خودرو'));
            if (m.cars && m.cars.length) {
                $div.append(document.createTextNode(' (' + m.cars.map(function(c) {
                    var t = c.plate_number || '';
                    if (c.model) t += ' ' + c.model;
                    if (c.color) t += ' (' + c.color + ')';
                    return t;
                }).join('، ') + ')'));
            } else if (m.plates && m.plates.length) {
                $div.append(document.createTextNode(' (' + m.plates.join('، ') + ')'));
            }
            $div.append(document.createTextNode(auto ? ' — اتصال خودکار با شماره تلفن' : ' — اتصال صریح'));
            $div.append(' ');
            $div.append($('<a href="#"></a>').text('تغییر').on('click', function(e) {
                e.preventDefault();
                clearSelection();
                $phone.trigger('focus');
            }));
            $box.empty().append($div);
        }

        function render(res) {
            var matches = (res && res.matches) || [];
            if (!matches.length) {
                clearSelection();
                var $new = $('<div class="customer-lookup-ok"></div>').text(
                    $phone.val().trim().replace(/\D/g, '').length >= 6
                        ? 'مشتری با این شماره پیدا نشد؛ با ثبت فرم، مشتری جدید ساخته می‌شود.'
                        : 'مشتری پیدا نشد؛ با ثبت فرم، مشتری جدید ساخته می‌شود.'
                );
                $box.empty().append($new);
                return;
            }
            if (res.exact && matches.length === 1) {
                selectMatch(matches[0], true);
                return;
            }
            clearSelection();
            var $div = $('<div class="customer-multi-hint"></div>');
            $div.append(document.createTextNode('مشتریان موجود: '));
            matches.forEach(function(m, i) {
                if (i > 0) $div.append(document.createTextNode(' ، '));
                $div.append(
                    $('<a href="#"></a>')
                        .text((m.full_name || 'بدون نام') + ' (' + (m.car_count || 0) + ' خودرو)')
                        .on('click', function(e) {
                            e.preventDefault();
                            selectMatch(m, false);
                        })
                );
            });
            $div.append($('<div style="font-size:0.76rem;"></div>').text(
                'برای اتصال، روی نام بزنید؛ در غیر این صورت مشتری جدید ساخته می‌شود.'
            ));
            $box.empty().append($div);
        }

        function lookup() {
            var phone = ($phone.val() || '').trim();
            var digits = phone.replace(/\D/g, '');
            var name = ($owner.val() || '').trim();
            if (digits.length < 6 && name.length < 3) { clearSelection(); return; }
            $.getJSON(window.BASE_URL + '/api_customer_lookup.php', { phone: phone, q: name })
                .done(render)
                .fail(function() { clearSelection(); });
        }

        $phone.on('input', function() {
            clearTimeout(timer);
            timer = setTimeout(lookup, 350);
        });
        $owner.on('input', function() {
            clearTimeout(timer);
            timer = setTimeout(lookup, 350);
        });
        if (($phone.val() || '').trim().length >= 6 || ($owner.val() || '').trim().length >= 3) lookup();
    }

    $('form').each(function() {
        if ($(this).find('[data-customer-lookup]').length) initCustomerLookup(this);
    });

    $('.action-btn.edit').on('click', function() {
        var car = JSON.parse($(this).attr('data-car'));
        $('#edit_car_id').val(car.car_id || '');
        $('#edit_plate').val(car.plate_number || '');
        $('#edit_model').val(car.model || '');
        $('#edit_color').val(car.color || '');
        $('#edit_type_group').val(car.type_group || 'passenger_domestic');
        $('#edit_tier').val(car.tier_id || '');
        $('#edit_owner').val(car.owner_name || '');
        $('#edit_phone').val(car.phone_number || '');
        $('#edit_notes').val(car.notes || '');
        $('#editCarModal').css('display', 'flex');
        var $editForm = $('#editCarForm');
        $editForm.find('input[data-customer-id]').val(car.customer_id || '');
        $editForm.find('[data-customer-lookup]').removeData('bound').empty();
        initCustomerLookup($editForm[0]);
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
