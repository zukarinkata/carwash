<?php
require_once __DIR__.'/config.php';
require_once __DIR__.'/auth.php';
require_once __DIR__.'/db.php';
require_once __DIR__.'/notifications.php';

$shopName = 'کارواش';
$userAvatar = null;
$userInitial = '';
$userRoleLabel = '';
$selectedFont = 'IREntezar';
if (isset($pdo)) {
    $stmtShop = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $stmtShop->execute(['shop_name']);
    $shopName = $stmtShop->fetchColumn() ?: 'کارواش';

    // خواندن فونت انتخابی
    $stmtFont = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $stmtFont->execute(['font_family']);
    $fontVal = $stmtFont->fetchColumn();
    if ($fontVal) $selectedFont = $fontVal;

    // دریافت آواتار کاربر فعلی
    if (isLoggedIn()) {
        $stmtUser = $pdo->prepare('SELECT username, avatar FROM users WHERE user_id = ?');
        $stmtUser->execute([$_SESSION['user_id']]);
        $u = $stmtUser->fetch();
        if ($u) {
            $_SESSION['username'] = $u['username'];
            $userInitial = mb_substr($u['username'], 0, 1, 'UTF-8');
            if (!empty($u['avatar'])) {
                $userAvatar = BASE_URL . '/uploads/avatars/' . $u['avatar'];
            }
        }
    }
}

// برچسب فارسی نقش کاربر
$roleLabels = ['admin' => 'مدیر', 'operator' => 'اپراتور', 'technician' => 'تکنسین', 'accountant' => 'حسابدار'];
$userRoleLabel = $roleLabels[getCurrentRole()] ?? '';

// تشخیص صفحه فعلی
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$adminPage = '';
if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/admin/') !== false) {
    $adminPage = basename($_SERVER['SCRIPT_NAME']);
}
$flashMessages = function_exists('consumeFlashMessages') ? consumeFlashMessages() : [];

/**
 * ساخت ساختار ناوبری بر اساس نقش کاربر جاری.
 * هر آیتم: [عنوان, مسیر نسبت به BASE_URL, آیکون FA, صفحات هم‌خانواده]
 * گروه‌ها با کلید 'items' منوی کشویی می‌سازند.
 */
function navStructure(): array {
    $nav = [];

    // --- آیتم‌های اصلی (همیشه در نوار اصلی) ---
    $nav[] = ['type' => 'link', 'title' => 'داشبورد', 'page' => 'index.php', 'icon' => 'fa-gauge-high', 'primary' => true];
    $nav[] = ['type' => 'link', 'title' => 'صف', 'page' => 'queue.php', 'icon' => 'fa-list-ol', 'primary' => true];
    $nav[] = [
        'type' => 'link', 'title' => 'پذیرش', 'page' => 'reception.php', 'icon' => 'fa-car-side', 'primary' => true,
        'aliases' => ['reception.php', 'new_visit.php', 'fast_visit.php', 'cars.php'],
    ];

    // --- گروه مالی (حسابدار/مدیر) ---
    if (isAccountant()) {
        $nav[] = ['type' => 'group', 'title' => 'مالی', 'icon' => 'fa-wallet', 'key' => 'finance', 'items' => [
            ['title' => 'صندوق و تسویه', 'page' => 'settlement.php', 'icon' => 'fa-cash-register'],
            ['title' => 'کیف پول', 'page' => 'wallet.php', 'icon' => 'fa-credit-card'],
            ['title' => 'بدهکاران', 'page' => 'debtors.php', 'icon' => 'fa-hand-holding-dollar'],
            ['title' => 'گزارش‌ها', 'page' => 'reports.php', 'icon' => 'fa-chart-line'],
            ['title' => 'خروجی اکسل', 'page' => 'export.php', 'icon' => 'fa-file-excel', 'aliases' => ['export.php', 'export_view.php']],
        ]];
    }

    // --- نوبت‌دهی (اپراتور/مدیر) ---
    if (isOperator()) {
        $nav[] = ['type' => 'link', 'title' => 'نوبت‌دهی', 'page' => 'appointments.php', 'icon' => 'fa-calendar-check'];
    }

    // --- گروه اطلاعات (همه کاربران) ---
    $nav[] = ['type' => 'group', 'title' => 'اطلاعات', 'icon' => 'fa-database', 'key' => 'info', 'items' => [
        ['title' => 'بانک مشتریان', 'page' => 'customers.php', 'icon' => 'fa-users', 'aliases' => ['customers.php', 'customer.php']],
        ['title' => 'بانک خودرو', 'page' => 'all_cars.php', 'icon' => 'fa-warehouse', 'aliases' => ['all_cars.php', 'car_history.php']],
        ['title' => 'استعلام قیمت', 'page' => 'price_check.php', 'icon' => 'fa-tags'],
        ['title' => 'راهنما', 'page' => 'guide.php', 'icon' => 'fa-circle-question'],
    ]];

    // --- گروه منابع انسانی و هزینه‌ها (فقط مدیر) ---
    if (isAdmin()) {
        $nav[] = ['type' => 'group', 'title' => 'کارکنان و هزینه‌ها', 'icon' => 'fa-user-tie', 'key' => 'hr', 'items' => [
            ['title' => 'مدیریت کارکنان', 'page' => 'admin/employees.php', 'icon' => 'fa-users-gear'],
            ['title' => 'حضور و غیاب', 'page' => 'admin/attendance.php', 'icon' => 'fa-calendar-check'],
            ['title' => 'هزینه‌ها', 'page' => 'admin/expenses.php', 'icon' => 'fa-receipt'],
        ]];
    }

    // --- گروه مدیریت (فقط مدیر) ---
    if (isAdmin()) {
        $nav[] = ['type' => 'group', 'title' => 'مدیریت', 'icon' => 'fa-gear', 'key' => 'admin', 'variant' => 'admin', 'items' => [
            ['title' => 'خدمات', 'page' => 'admin/services.php', 'icon' => 'fa-spray-can-sparkles'],
            ['title' => 'قیمت‌گذاری', 'page' => 'admin/pricing.php', 'icon' => 'fa-money-bill-wave'],
            ['title' => 'گروه خودرو', 'page' => 'admin/vehicle_groups.php', 'icon' => 'fa-layer-group'],
            ['title' => 'مدل‌های خودرو', 'page' => 'admin/models.php', 'icon' => 'fa-car'],
            ['title' => 'تیپ‌ها', 'page' => 'admin/tiers.php', 'icon' => 'fa-sliders'],
            ['divider' => true],
            ['title' => 'کاربران', 'page' => 'admin/users.php', 'icon' => 'fa-users'],
            ['title' => 'موجودی انبار', 'page' => 'admin/inventory.php', 'icon' => 'fa-boxes-stacked'],
            ['title' => 'کدهای تخفیف', 'page' => 'admin/discounts.php', 'icon' => 'fa-percent'],
            ['divider' => true],
            ['title' => 'ربات تلگرام', 'page' => 'admin/telegram.php', 'icon' => 'fa-paper-plane'],
            ['title' => 'تنظیمات', 'page' => 'admin/settings.php', 'icon' => 'fa-wrench'],
            ['title' => 'نگهداری سیستم', 'page' => 'admin/maintenance.php', 'icon' => 'fa-screwdriver-wrench'],
            ['title' => 'لاگ ممیزی', 'page' => 'admin/audit_log.php', 'icon' => 'fa-clipboard-list'],
        ]];
    }

    return $nav;
}

/**
 * آیا آیتم داده‌شده صفحه جاری است؟
 */
function navIsActive(array $item, string $currentPage, string $adminPage): bool {
    $target = $item['page'] ?? '';
    if ($target === '') return false;

    $aliases = $item['aliases'] ?? [basename($target)];
    $isAdminTarget = strpos($target, 'admin/') === 0;

    if ($isAdminTarget) {
        return $adminPage !== '' && $adminPage === basename($target);
    }
    // صفحات admin نباید آیتم‌های غیر admin را فعال کنند
    if ($adminPage !== '') return false;

    return in_array($currentPage, $aliases, true);
}

/**
 * آیا یکی از آیتم‌های گروه فعال است؟
 */
function navGroupHasActive(array $group, string $currentPage, string $adminPage): bool {
    foreach ($group['items'] ?? [] as $item) {
        if (!empty($item['divider'])) continue;
        if (navIsActive($item, $currentPage, $adminPage)) return true;
    }
    return false;
}

$navItems = isLoggedIn() ? navStructure() : [];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <?= csrfMetaTag() . "\n" ?>
    <meta name="viewport" content="width=1180">
    <meta name="theme-color" content="#0b1220">
    <title><?= isset($page_title) ? htmlspecialchars($page_title) . ' | ' : '' ?><?= htmlspecialchars($shopName) ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/fa-custom.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/all.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/plate.css">
    <?php if ($selectedFont): ?>
    <style>
        @font-face { font-family: '<?= $selectedFont ?>'; src: url('<?= BASE_URL ?>/assets/font/<?= $selectedFont ?>.ttf') format('truetype'); font-display: swap; }
        body { font-family: '<?= $selectedFont ?>', 'Segoe UI', Tahoma, sans-serif !important; }
        body * { font-family: inherit; }
    </style>
    <?php endif; ?>
    <script>
        window.jQueryReady = window.jQueryReady || function (callback) {
            if (window.jQuery) {
                window.jQuery(function () { callback(window.jQuery); });
                return;
            }
            (window.__jqueryReadyQueue = window.__jqueryReadyQueue || []).push(callback);
        };
    </script>
    <script type="module" src="<?= BASE_URL ?>/assets/js/jquery-global.js"></script>
    <script>
        window.BASE_URL = '<?= BASE_URL ?>';
        window.CSRF_TOKEN = '<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>';
        window.FLASH_MESSAGES = <?= json_encode($flashMessages, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        (function () {
            var nativeFetch = window.fetch;
            window.fetch = function (resource, options) {
                options = options || {};
                var method = String(options.method || 'GET').toUpperCase();
                if (['POST', 'PUT', 'PATCH', 'DELETE'].indexOf(method) !== -1) {
                    var headers = new Headers(options.headers || {});
                    if (!headers.has('X-CSRF-Token')) {
                        headers.set('X-CSRF-Token', window.CSRF_TOKEN || '');
                    }
                    options.headers = headers;
                    if (!options.credentials) {
                        options.credentials = 'same-origin';
                    }
                }
                return nativeFetch(resource, options);
            };
            document.addEventListener('submit', function (event) {
                var form = event.target;
                if (!form || !form.matches || !form.matches('form')) return;
                if (String(form.method || 'GET').toUpperCase() !== 'POST') return;
                if (form.querySelector('input[name="csrf_token"]')) return;
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'csrf_token';
                input.value = window.CSRF_TOKEN || '';
                form.appendChild(input);
            }, true);
        })();
    </script>
    <script src="<?= BASE_URL ?>/assets/js/plate.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/jalali.js"></script>
</head>
<body>
<header class="app-header">
    <!-- ردیف بالا: برند + کاربر + ابزارها -->
    <div class="app-header-top">
        <a href="<?= BASE_URL ?>/index.php" class="app-brand">
            <span class="app-brand-mark"><i class="fas fa-droplet"></i></span>
            <span class="app-brand-text"><?= htmlspecialchars($shopName) ?></span>
        </a>

        <div class="app-header-actions">
            <?php if (isLoggedIn()): ?>
                <div class="notification-container" id="notificationContainer">
                    <button class="notification-bell" id="notificationBell" type="button" title="نوتیفیکیشن‌ها" aria-label="نوتیفیکیشن‌ها" aria-expanded="false">
                        <i class="fas fa-bell"></i>
                        <span class="notification-badge" id="notificationBadge" style="display:none;">0</span>
                    </button>
                    <div class="notification-dropdown" id="notificationDropdown">
                        <div class="notification-header">
                            <strong>نوتیفیکیشن‌ها</strong>
                            <button class="notification-mark-all" id="markAllRead" type="button" title="خواندن همه">✓ خواندن همه</button>
                        </div>
                        <div class="notification-list" id="notificationList">
                            <div class="notification-empty">نوتیفیکیشن جدیدی وجود ندارد</div>
                        </div>
                    </div>
                </div>

                <div class="app-user-menu-wrap" id="userMenuWrap">
                    <button type="button" class="app-user-trigger" id="userMenuBtn" aria-haspopup="true" aria-expanded="false" title="حساب کاربری">
                        <?php if ($userAvatar): ?>
                            <?php $avatarFile = __DIR__ . '/../public/uploads/avatars/' . ($u['avatar'] ?? ''); ?>
                            <img src="<?= htmlspecialchars($userAvatar) ?>?v=<?= file_exists($avatarFile) ? filemtime($avatarFile) : time() ?>" alt="" class="app-user-avatar">
                        <?php else: ?>
                            <span class="app-user-avatar app-user-initial"><?= htmlspecialchars($userInitial) ?></span>
                        <?php endif; ?>
                        <span class="app-user-meta">
                            <span class="app-user-name"><?= htmlspecialchars($_SESSION['username'] ?? '') ?></span>
                        </span>
                        <i class="fas fa-chevron-down app-user-caret"></i>
                    </button>
                    <div class="app-user-menu" id="userMenu" role="menu">
                        <div class="app-user-menu-head">
                            <?php if ($userAvatar): ?>
                                <img src="<?= htmlspecialchars($userAvatar) ?>?v=<?= file_exists($avatarFile) ? filemtime($avatarFile) : time() ?>" alt="" class="app-user-menu-avatar">
                            <?php else: ?>
                                <span class="app-user-menu-avatar app-user-initial"><?= htmlspecialchars($userInitial) ?></span>
                            <?php endif; ?>
                            <span class="app-user-menu-meta">
                                <span class="app-user-menu-name"><?= htmlspecialchars($_SESSION['username'] ?? '') ?></span>
                                <?php if ($userRoleLabel !== ''): ?><span class="app-user-menu-role"><?= htmlspecialchars($userRoleLabel) ?></span><?php endif; ?>
                            </span>
                        </div>
                        <a href="<?= BASE_URL ?>/profile.php" role="menuitem" class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>">
                            <i class="fas fa-id-card"></i><span>پروفایل من</span>
                        </a>
                        <a href="<?= BASE_URL ?>/logout.php" role="menuitem" class="is-danger">
                            <i class="fas fa-right-from-bracket"></i><span>خروج از حساب</span>
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <a href="<?= BASE_URL ?>/login.php" class="app-login <?= $currentPage === 'login.php' ? 'active' : '' ?>">
                    <i class="fas fa-right-to-bracket"></i> ورود
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (isLoggedIn()): ?>
    <!-- ردیف پایین: ناوبری اصلی -->
    <nav class="app-nav" id="mainNav" aria-label="ناوبری اصلی">
        <div class="app-nav-scroll">
            <?php foreach ($navItems as $item): ?>
                <?php if ($item['type'] === 'link'): ?>
                    <a href="<?= BASE_URL ?>/<?= $item['page'] ?>" class="app-nav-link <?= navIsActive($item, $currentPage, $adminPage) ? 'active' : '' ?>">
                        <i class="fas <?= $item['icon'] ?>"></i><span><?= htmlspecialchars($item['title']) ?></span>
                    </a>
                <?php else: ?>
                    <?php $groupActive = navGroupHasActive($item, $currentPage, $adminPage); ?>
                    <div class="app-nav-group" data-nav-group="<?= $item['key'] ?>">
                        <button type="button"
                                class="app-nav-link app-nav-trigger <?= $groupActive ? 'active' : '' ?> <?= ($item['variant'] ?? '') === 'admin' ? 'is-admin' : '' ?>"
                                aria-expanded="false" aria-haspopup="true">
                            <i class="fas <?= $item['icon'] ?>"></i><span><?= htmlspecialchars($item['title']) ?></span>
                            <i class="fas fa-chevron-down app-nav-caret"></i>
                        </button>
                        <div class="app-nav-menu" role="menu">
                            <?php foreach ($item['items'] as $sub): ?>
                                <?php if (!empty($sub['divider'])): ?>
                                    <span class="app-nav-menu-divider" role="separator"></span>
                                <?php else: ?>
                                    <a href="<?= BASE_URL ?>/<?= $sub['page'] ?>" role="menuitem"
                                       class="<?= navIsActive($sub, $currentPage, $adminPage) ? 'active' : '' ?>">
                                        <i class="fas <?= $sub['icon'] ?>"></i><span><?= htmlspecialchars($sub['title']) ?></span>
                                    </a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </nav>
    <?php endif; ?>
</header>

<main class="container">
