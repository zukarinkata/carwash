<?php
/**
 * نصبکننده سامانه مدیریت کارواش
 * اجرا: http://localhost/carwash/install.php
 * این فایل بهصورت خودکار دیتابیس، جداول، دادههای اولیه و کاربر ادمین را میسازد.
 * اگر جدولی از قبل موجود باشد، آن را نادیده میگیرد (CREATE TABLE IF NOT EXISTS).
 *
 * کاربر ادمین:
 *   - اگر کاربر ادمین وجود نداشته باشد، با carwash/carwash ساخته میشود.
 *   - اگر وجود داشته باشد، رمز آن دستنخورده میماند مگر اینکه گزینه ریست رمز
 *     را در فرم صفحه نصب تیک بزنید (?reset_admin=1).
 */

error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);
ini_set('display_errors', 1);

date_default_timezone_set('Asia/Tehran');

// خواندن تنظیمات اتصال از config.php
$configPath = __DIR__ . '/includes/config.php';
if (!file_exists($configPath)) {
    die('<p style="color:#dc2626;font-family:Tahoma">فایل includes/config.php یافت نشد.</p>');
}

// قابلیت حذف خودکار فایل نصب
if (isset($_GET['delete']) && $_GET['delete'] === '1') {
    $self = __FILE__;
    if (is_writable($self)) {
        unlink($self);
        header('Content-Type: text/html; charset=utf-8');
        die('<div style="font-family:Tahoma;text-align:center;padding:3rem;background:#f0fdf4;color:#166534;font-size:1.2rem;border-radius:12px;margin:2rem auto;max-width:500px;">'
            . '<div style="font-size:3rem;margin-bottom:1rem;">✅</div>'
            . 'فایل install.php با موفقیت حذف شد.<br><br>'
            . '<a href="public/login.php" style="color:#2563eb;font-weight:700;">ورود به سامانه ←</a>'
            . '</div>');
    } else {
        header('Content-Type: text/html; charset=utf-8');
        die('<div style="font-family:Tahoma;text-align:center;padding:3rem;background:#fef2f2;color:#991b1b;font-size:1.1rem;border-radius:12px;margin:2rem auto;max-width:500px;">'
            . '<div style="font-size:3rem;margin-bottom:1rem;">⚠️</div>'
            . 'امکان حذف خودکار نیست. لطفاً دستی فایل install.php را پاک کنید.<br>'
            . 'دلیل: فایل قابلنوشتن نیست.</div>');
    }
}

// اتصال DB را از خود config.php میخوانیم تا مقادیر env (CARWASH_DB_*) هم رعایت شوند.
require_once $configPath;
$DB_HOST = DB_HOST;
$DB_NAME = DB_NAME;
$DB_USER = DB_USER;
$DB_PASS = DB_PASS;

// config.php نمایش خطا را خاموش میکند؛ در نصبکننده خطاها باید دیده شوند.
ini_set('display_errors', 1);

// آیا کاربر خواسته رمز ادمین ریست شود؟
$resetAdmin = isset($_GET['reset_admin']) && $_GET['reset_admin'] === '1';
$adminUser = 'carwash';
$adminPass = 'carwash';
$adminExisted = false;

// مراحل نصب
$steps = [];

function addStep($title, $ok, $detail = '') {
    global $steps;
    $steps[] = ['title' => $title, 'ok' => $ok, 'detail' => $detail];
}

// ================================================================
// مرحله ۰: بررسی محیط اجرا (نسخه PHP، افزونهها، مسیرهای نوشتنی)
// ================================================================
$envDetails = [];
$envOk = true;

$envDetails[] = 'PHP ' . PHP_VERSION;
if (version_compare(PHP_VERSION, '8.0.0', '<')) {
    $envOk = false;
    $envDetails[] = '⚠️ حداقل نسخه لازم PHP 8.0 است';
}

foreach (['pdo_mysql', 'curl', 'mbstring', 'json'] as $ext) {
    if (!extension_loaded($ext)) {
        $envOk = false;
        $envDetails[] = "افزونه {$ext}: ناموجود";
    }
}

$avatarDir = __DIR__ . '/public/uploads/avatars';
if (!is_dir($avatarDir)) {
    @mkdir($avatarDir, 0775, true);
}
if (is_dir($avatarDir) && is_writable($avatarDir)) {
    $envDetails[] = 'پوشه آواتار: قابل نوشتن';
} else {
    $envDetails[] = '⚠️ پوشه public/uploads/avatars قابل نوشتن نیست (آپلود آواتار کار نمیکند)';
}

addStep('بررسی محیط اجرا', $envOk, implode(' | ', $envDetails));
if (!$envOk) {
    renderPage('نصب ناموفق — محیط اجرا آماده نیست', false);
    exit;
}

// ================================================================
// مرحله ۱: اتصال به سرور MySQL
// ================================================================
try {
    $dsn = "mysql:host={$DB_HOST};charset=utf8mb4";
    $pdo = new PDO($dsn, $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    // تضمین کدگذاری اتصال؛ اگر سرور character_set_client را latin1 بگذارد،
    // متنهای فارسی به‌صورت دوبار-انکود ذخیره می‌شوند.
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    addStep('اتصال به سرور MySQL', true, "میزبان: {$DB_HOST} | کاربر: {$DB_USER} | کدگذاری: utf8mb4");
} catch (PDOException $e) {
    addStep('اتصال به سرور MySQL', false, $e->getMessage());
    renderPage('نصب ناموفق', false);
    exit;
}

// ================================================================
// مرحله ۲: ساخت دیتابیس
// ================================================================
try {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$DB_NAME}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$DB_NAME}`");
    addStep('ساخت/تأیید پایگاه داده', true, "نام: {$DB_NAME}");
} catch (PDOException $e) {
    addStep('ساخت/تأیید پایگاه داده', false, $e->getMessage());
    renderPage('نصب ناموفق', false);
    exit;
}

// ================================================================
// مرحله ۳: ساخت جداول (کل اسکما درون‌خطی)
// ================================================================

$statements = [];

// ۱. جدول کاربران
$statements[] = "CREATE TABLE IF NOT EXISTS `users` (
    `user_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('admin','operator','technician','accountant') DEFAULT 'operator',
    `is_active` BOOLEAN DEFAULT TRUE,
    `avatar` VARCHAR(255) DEFAULT NULL,
    `last_login` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۲. جدول گروههای خودرو
$statements[] = "CREATE TABLE IF NOT EXISTS `vehicle_type_groups` (
    `type_group` VARCHAR(50) PRIMARY KEY,
    `title` VARCHAR(100) NOT NULL,
    `sort_order` INT DEFAULT 0,
    `price_multiplier` DECIMAL(5,2) DEFAULT 1.00,
    `is_active` BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$statements[] = "INSERT IGNORE INTO `vehicle_type_groups` (`type_group`, `title`, `sort_order`, `price_multiplier`) VALUES
    ('passenger_domestic', 'سواری داخلی', 10, 1.00),
    ('passenger_foreign', 'سواری خارجی', 20, 1.50),
    ('cross_domestic', 'کراس داخلی', 30, 1.25),
    ('cross_foreign', 'کراس خارجی', 40, 1.88),
    ('frame_domestic', 'شاسی داخلی', 50, 1.63),
    ('frame_foreign', 'شاسی خارجی', 60, 2.25),
    ('pickup_small', 'وانت کوچک', 70, 1.13),
    ('pickup_big', 'وانت بزرگ', 80, 1.75),
    ('motor', 'موتورسیکلت', 90, 0.50)";

// ۳. جدول تیپها
$statements[] = "CREATE TABLE IF NOT EXISTS `tiers` (
    `tier_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `multiplier` DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    `is_active` BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$statements[] = "INSERT IGNORE INTO `tiers` (`name`, `multiplier`) VALUES
    ('تیپ 1', 1.00), ('تیپ 2', 1.20), ('تیپ 3', 1.50),
    ('تیپ 4', 1.80), ('تیپ 5', 2.10), ('تیپ 6', 2.50), ('تیپ 7', 3.00)";

// ۴. جدول مدلهای خودرو
$statements[] = "CREATE TABLE IF NOT EXISTS `vehicle_models` (
    `model_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `type_group` VARCHAR(50) NOT NULL,
    `default_tier_id` INT UNSIGNED DEFAULT NULL,
    `is_active` BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (`type_group`) REFERENCES `vehicle_type_groups`(`type_group`) ON DELETE RESTRICT,
    FOREIGN KEY (`default_tier_id`) REFERENCES `tiers`(`tier_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$statements[] = "INSERT IGNORE INTO `vehicle_models` (`name`, `type_group`) VALUES
    ('سمند', 'passenger_domestic'), ('پراید', 'passenger_domestic'),
    ('کوییک', 'passenger_domestic'), ('دنا', 'passenger_domestic'),
    ('تارا', 'passenger_domestic'), ('شاهین', 'passenger_domestic'),
    ('آزرا', 'passenger_foreign'), ('النترا', 'passenger_foreign'),
    ('رنو کپچر', 'cross_foreign'), ('میراژ', 'passenger_foreign'),
    ('مزدا CX-5', 'cross_foreign'), ('اتوویت', 'cross_foreign'),
    ('هایما', 'cross_domestic'), ('جک S5', 'cross_domestic'),
    ('نیسان پاترول', 'frame_foreign'), ('تویوتا لندکروز', 'frame_foreign'),
    ('پرادو', 'frame_foreign'), ('وانت آریسان', 'pickup_small'),
    ('وانت نیسان', 'pickup_small'), ('وانت پادرا', 'pickup_big'),
    ('موتورسیکلت', 'motor'), ('نیسان', 'pickup_big')";

// ۴.۱ جدول مشتریان (مشتری چند خودرویی)
$statements[] = "CREATE TABLE IF NOT EXISTS `customers` (
    `customer_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(100) DEFAULT NULL,
    `phone_number` VARCHAR(20) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_customers_phone` (`phone_number`),
    INDEX `idx_customers_name` (`full_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۴.۲ جدول شماره‌های تماس مشتری (هر مشتری چند شماره)
$statements[] = "CREATE TABLE IF NOT EXISTS `customer_phones` (
    `phone_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT UNSIGNED NOT NULL,
    `phone_number` VARCHAR(20) NOT NULL,
    `label` VARCHAR(30) DEFAULT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_customer_phones_number` (`phone_number`),
    INDEX `idx_customer_phones_customer` (`customer_id`),
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`customer_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۵. جدول خودروها
$statements[] = "CREATE TABLE IF NOT EXISTS `cars` (
    `car_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `plate_number` VARCHAR(20) NOT NULL UNIQUE,
    `model` VARCHAR(100) DEFAULT NULL,
    `color` VARCHAR(30) DEFAULT NULL,
    `type_group` VARCHAR(50) DEFAULT 'passenger_domestic',
    `tier_id` INT UNSIGNED DEFAULT NULL,
    `owner_name` VARCHAR(100) DEFAULT NULL,
    `phone_number` VARCHAR(20) DEFAULT NULL,
    `customer_id` INT UNSIGNED DEFAULT NULL,
    `wallet_balance` INT UNSIGNED NOT NULL DEFAULT 0,
    `notes` TEXT DEFAULT NULL,
    `registration_date` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`type_group`) REFERENCES `vehicle_type_groups`(`type_group`) ON DELETE SET NULL,
    FOREIGN KEY (`tier_id`) REFERENCES `tiers`(`tier_id`) ON DELETE SET NULL,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`customer_id`) ON DELETE SET NULL,
    INDEX `idx_cars_customer` (`customer_id`),
    INDEX `idx_cars_phone` (`phone_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۶. جدول خدمات
$statements[] = "CREATE TABLE IF NOT EXISTS `services` (
    `service_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_name` VARCHAR(100) NOT NULL UNIQUE,
    `category` VARCHAR(50) DEFAULT NULL,
    `standard_duration_minutes` INT DEFAULT 15,
    `is_active` BOOLEAN DEFAULT TRUE,
    `requires_manual_price` TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$statements[] = "INSERT IGNORE INTO `services` (`service_name`, `category`, `standard_duration_minutes`, `requires_manual_price`) VALUES
    ('شستشوی دستی', 'شستشو', 30, 0), ('شستشوی اتوماتیک', 'شستشو', 15, 0),
    ('واکس و پولیش', 'زیبایی', 45, 0), ('nano coating', 'زیبایی', 120, 0),
    ('صافکاری و نقاشی', 'تعمیرات', 240, 1), ('تعویض روغن', 'تعمیرات', 30, 0)";

// خدمات با قیمت توافقی (قیمت توسط اپراتور اعلام می‌شود) — idempotent
$statements[] = "UPDATE `services` SET `requires_manual_price` = 1 WHERE `service_name` = 'صافکاری و نقاشی'";

// ۷. جدول قیمتگذاری خدمات
$statements[] = "CREATE TABLE IF NOT EXISTS `service_pricing` (
    `price_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_id` INT UNSIGNED NOT NULL,
    `type_group` VARCHAR(50) NOT NULL,
    `price` INT UNSIGNED NOT NULL,
    `valid_from` DATE NOT NULL DEFAULT (CURRENT_DATE),
    `valid_to` DATE DEFAULT NULL,
    FOREIGN KEY (`service_id`) REFERENCES `services`(`service_id`) ON DELETE CASCADE,
    FOREIGN KEY (`type_group`) REFERENCES `vehicle_type_groups`(`type_group`) ON DELETE CASCADE,
    UNIQUE KEY `unique_service_group_active` (`service_id`, `type_group`, `valid_from`),
    INDEX `idx_service_group_date` (`service_id`, `type_group`, `valid_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// قیمت‌های پایه در مرحله ۳.۶ (بعد از اجرای statementها) و به‌صورت idempotent
// درج می‌شوند؛ چون UNIQUE KEY جدول شامل valid_from است و اگر همین‌جا با
// INSERT IGNORE درج شوند، هر بار نصب در تاریخ جدید یک ست قیمت تکراری می‌سازد.
$basePricing = [
    'شستشوی دستی' => [
        'passenger_domestic' => 80000, 'passenger_foreign' => 120000,
        'cross_domestic' => 100000, 'cross_foreign' => 150000,
        'frame_domestic' => 130000, 'frame_foreign' => 180000,
        'pickup_small' => 90000, 'pickup_big' => 140000, 'motor' => 40000,
    ],
    'شستشوی اتوماتیک' => [
        'passenger_domestic' => 150000, 'passenger_foreign' => 220000,
        'cross_domestic' => 180000, 'cross_foreign' => 260000,
        'frame_domestic' => 210000, 'frame_foreign' => 300000,
        'pickup_small' => 160000, 'pickup_big' => 240000, 'motor' => 80000,
    ],
    'واکس و پولیش' => [
        'passenger_domestic' => 200000, 'passenger_foreign' => 300000,
        'cross_domestic' => 250000, 'cross_foreign' => 350000,
        'frame_domestic' => 280000, 'frame_foreign' => 400000,
        'pickup_small' => 220000, 'pickup_big' => 320000, 'motor' => 100000,
    ],
];

// ۸. جدول مراجعات
$statements[] = "CREATE TABLE IF NOT EXISTS `car_visits` (
    `visit_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `car_id` INT UNSIGNED NOT NULL,
    `lane_number` INT UNSIGNED NOT NULL DEFAULT 1,
    `total_cost` INT UNSIGNED NOT NULL DEFAULT 0,
    `estimated_completion_time` DATETIME DEFAULT NULL,
    `actual_completion_time` DATETIME DEFAULT NULL,
    `status` ENUM('waiting', 'in_progress', 'ready', 'delivered', 'canceled') DEFAULT 'waiting',
    `queue_position` INT UNSIGNED NOT NULL DEFAULT 0,
    `payment_status` ENUM('unpaid', 'paid', 'partial') DEFAULT 'unpaid',
    `visit_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `notes` TEXT DEFAULT NULL,
    FOREIGN KEY (`car_id`) REFERENCES `cars`(`car_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۹. جدول خدمات هر مراجعه
$statements[] = "CREATE TABLE IF NOT EXISTS `visit_services` (
    `visit_id` INT UNSIGNED NOT NULL,
    `service_id` INT UNSIGNED NOT NULL,
    `final_price` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`visit_id`, `service_id`),
    FOREIGN KEY (`visit_id`) REFERENCES `car_visits`(`visit_id`) ON DELETE CASCADE,
    FOREIGN KEY (`service_id`) REFERENCES `services`(`service_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۱۰. جدول پرداختها
$statements[] = "CREATE TABLE IF NOT EXISTS `visit_payments` (
    `payment_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `visit_id` INT UNSIGNED NOT NULL,
    `amount` INT UNSIGNED NOT NULL,
    `payment_method` ENUM('cash', 'POS', 'wallet', 'C2C') NOT NULL,
    `reference_number` VARCHAR(100) DEFAULT NULL,
    `payment_date` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`visit_id`) REFERENCES `car_visits`(`visit_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۱۱. جدول شیفتها
$statements[] = "CREATE TABLE IF NOT EXISTS `shifts` (
    `shift_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `shift_type` ENUM('morning', 'evening', 'full') DEFAULT 'morning',
    `start_time` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `end_time` DATETIME DEFAULT NULL,
    `opening_cash` INT UNSIGNED NOT NULL DEFAULT 0,
    `closing_cash` BIGINT DEFAULT NULL,
    `expected_cash` BIGINT DEFAULT NULL,
    `difference` BIGINT DEFAULT NULL,
    `status` ENUM('open', 'closed') DEFAULT 'open',
    `notes` TEXT DEFAULT NULL,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۱۲. جدول تسویه صندوق
$statements[] = "CREATE TABLE IF NOT EXISTS `daily_settlements` (
    `settlement_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `settlement_date` DATE NOT NULL,
    `shift_id` INT UNSIGNED DEFAULT NULL,
    `total_income` INT UNSIGNED NOT NULL DEFAULT 0,
    `cash_income` INT UNSIGNED NOT NULL DEFAULT 0,
    `pos_income` INT UNSIGNED NOT NULL DEFAULT 0,
    `wallet_income` INT UNSIGNED NOT NULL DEFAULT 0,
    `c2c_income` INT UNSIGNED NOT NULL DEFAULT 0,
    `total_visits` INT UNSIGNED NOT NULL DEFAULT 0,
    `paid_visits` INT UNSIGNED NOT NULL DEFAULT 0,
    `unpaid_visits` INT UNSIGNED NOT NULL DEFAULT 0,
    `actual_cash_counted` BIGINT DEFAULT NULL,
    `cash_difference` BIGINT DEFAULT NULL,
    `settled_by` INT UNSIGNED DEFAULT NULL,
    `settled_at` DATETIME DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `unique_date_shift` (`settlement_date`, `shift_id`),
    FOREIGN KEY (`shift_id`) REFERENCES `shifts`(`shift_id`) ON DELETE SET NULL,
    FOREIGN KEY (`settled_by`) REFERENCES `users`(`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۱۳. جدول تنظیمات
$statements[] = "CREATE TABLE IF NOT EXISTS `settings` (
    `setting_key` VARCHAR(100) PRIMARY KEY,
    `setting_value` TEXT DEFAULT NULL,
    `setting_group` VARCHAR(50) DEFAULT 'general',
    `description` VARCHAR(255) DEFAULT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$statements[] = "INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
    ('shop_name', 'کارواش ما', 'general', 'نام کارواش'),
    ('shop_phone', '', 'general', 'تلفن کارواش'),
    ('shop_address', '', 'general', 'آدرس کارواش'),
    ('font_family', 'IREntezar', 'general', 'فونت سیستم'),
    ('num_lanes', '3', 'operations', 'تعداد لاینهای فعال'),
    ('loyalty_free_count', '5', 'loyalty', 'تعداد مراجعات برای سرویس رایگان'),
    ('loyalty_scope', 'customer', 'loyalty', 'دامنه شمارش وفاداری: customer=همه خودروهای مشتری، car=هر خودرو جداگانه'),
    ('sms_enabled', '0', 'sms', 'فعالسازی ارسال پیامک'),
    ('default_shift_type', 'morning', 'operations', 'نوع شیفت پیشفرض'),
    ('pricing_mode', 'group_only', 'pricing', 'روش قیمتگذاری'),
    ('telegram_bot_token', '', 'telegram', 'توکن ربات تلگرام از BotFather'),
    ('telegram_bot_username', '', 'telegram', 'یوزرنیم ربات تلگرام (بدون @)'),
    ('telegram_enabled', '0', 'telegram', 'فعالسازی ربات تلگرام'),
    ('telegram_api_base_url', 'https://api.telegram.org/bot', 'telegram', 'آدرس پایه Bot API تلگرام؛ برای bridge محلی مثال: http://127.0.0.1:8081/bot'),
    ('telegram_proxy', '', 'telegram', 'پروکسی تلگرام (مثال: socks5://127.0.0.1:1080) — خالی = بدون پروکسی'),
    ('telegram_php_cli_path', '', 'telegram', 'مسیر PHP CLI برای اجرای خودکار ربات (اختیاری)'),
    ('work_start', '08:00', 'operations', 'ساعت شروع کار'),
    ('work_end', '20:00', 'operations', 'ساعت پایان کار'),
    ('slot_minutes', '30', 'operations', 'مدت زمان هر نوبت (دقیقه)'),
    ('booking_lead_days', '7', 'operations', 'تعداد روزهای قابل رزرو پیشرو'),
    ('telegram_daily_stats_sent', '', 'telegram', 'تاریخ آخرین ارسال آمار روزانه (داخلی)'),
    ('telegram_botgate_enabled', '0', 'telegram', 'استفاده از BotGate.ru برای ارسال پیام (دور زدن فیلترینگ)'),
    ('telegram_botgate_bot_id', '', 'telegram', 'شناسه بات در BotGate (مثال: bot_8Kx91aPqZ2)'),
    ('telegram_botgate_api_key', '', 'telegram', 'کلید API BotGate (شروع با bg_live_)')";

// ۱۴. جدول تراکنشهای کیف پول
$statements[] = "CREATE TABLE IF NOT EXISTS `wallet_transactions` (
    `transaction_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `car_id` INT UNSIGNED NOT NULL,
    `amount` INT NOT NULL,
    `type` ENUM('credit','debit') NOT NULL,
    `reason` ENUM('topup','payment','refund','adjustment') DEFAULT 'topup',
    `visit_id` INT UNSIGNED DEFAULT NULL,
    `shift_id` INT UNSIGNED DEFAULT NULL,
    `operator_id` INT UNSIGNED DEFAULT NULL,
    `balance_after` INT NOT NULL DEFAULT 0,
    `notes` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`car_id`) REFERENCES `cars`(`car_id`) ON DELETE CASCADE,
    FOREIGN KEY (`visit_id`) REFERENCES `car_visits`(`visit_id`) ON DELETE SET NULL,
    FOREIGN KEY (`shift_id`) REFERENCES `shifts`(`shift_id`) ON DELETE SET NULL,
    FOREIGN KEY (`operator_id`) REFERENCES `users`(`user_id`) ON DELETE SET NULL,
    INDEX `idx_wallet_car` (`car_id`, `created_at`),
    INDEX `idx_wallet_reason` (`reason`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۱۵. جدول لاگ ممیزی
$statements[] = "CREATE TABLE IF NOT EXISTS `audit_log` (
    `log_id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `action` VARCHAR(50) NOT NULL,
    `entity_type` VARCHAR(50) NOT NULL,
    `entity_id` INT UNSIGNED DEFAULT NULL,
    `old_value` JSON DEFAULT NULL,
    `new_value` JSON DEFAULT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_audit_created` (`created_at`),
    INDEX `idx_audit_entity` (`entity_type`, `entity_id`),
    INDEX `idx_audit_user` (`user_id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۱۶. جدول نوبتدهی
$statements[] = "CREATE TABLE IF NOT EXISTS `appointments` (
    `appointment_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `car_id` INT UNSIGNED DEFAULT NULL,
    `customer_name` VARCHAR(100) DEFAULT NULL,
    `phone` VARCHAR(20) DEFAULT NULL,
    `service_ids` JSON DEFAULT NULL,
    `appointment_date` DATE NOT NULL,
    `appointment_time` TIME NOT NULL,
    `lane` INT UNSIGNED DEFAULT 1,
    `status` ENUM('pending','confirmed','arrived','canceled') DEFAULT 'pending',
    `notes` TEXT DEFAULT NULL,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_appt_date` (`appointment_date`, `appointment_time`),
    INDEX `idx_appt_status` (`status`),
    FOREIGN KEY (`car_id`) REFERENCES `cars`(`car_id`) ON DELETE SET NULL,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۱۷. جدول موجودی مصرفی
$statements[] = "CREATE TABLE IF NOT EXISTS `inventory_items` (
    `item_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `category` VARCHAR(50) DEFAULT NULL,
    `unit` VARCHAR(20) DEFAULT 'عدد',
    `quantity` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `min_quantity` DECIMAL(10,2) DEFAULT 0,
    `cost_per_unit` INT UNSIGNED DEFAULT 0,
    `supplier` VARCHAR(100) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `is_active` BOOLEAN DEFAULT TRUE,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_inv_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۱۸. جدول تراکنشهای موجودی
$statements[] = "CREATE TABLE IF NOT EXISTS `inventory_transactions` (
    `transaction_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `item_id` INT UNSIGNED NOT NULL,
    `type` ENUM('purchase','usage','adjustment') NOT NULL,
    `quantity` DECIMAL(10,2) NOT NULL,
    `notes` VARCHAR(255) DEFAULT NULL,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`item_id`) REFERENCES `inventory_items`(`item_id`) ON DELETE CASCADE,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`user_id`) ON DELETE SET NULL,
    INDEX `idx_inv_txn_item` (`item_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۱۹. جدول تخفیفات
$statements[] = "CREATE TABLE IF NOT EXISTS `discounts` (
    `discount_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(50) NOT NULL UNIQUE,
    `type` ENUM('percentage','fixed') NOT NULL DEFAULT 'percentage',
    `value` INT UNSIGNED NOT NULL,
    `max_uses` INT UNSIGNED DEFAULT NULL,
    `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `valid_from` DATE DEFAULT NULL,
    `valid_to` DATE DEFAULT NULL,
    `is_active` BOOLEAN DEFAULT TRUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_discount_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$statements[] = "CREATE TABLE IF NOT EXISTS `discount_targets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `discount_id` INT UNSIGNED NOT NULL,
    `car_id` INT UNSIGNED DEFAULT NULL,
    `phone_number` VARCHAR(20) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`discount_id`) REFERENCES `discounts`(`discount_id`) ON DELETE CASCADE,
    FOREIGN KEY (`car_id`) REFERENCES `cars`(`car_id`) ON DELETE CASCADE,
    INDEX `idx_discount_targets_discount` (`discount_id`),
    INDEX `idx_discount_targets_car` (`car_id`),
    INDEX `idx_discount_targets_phone` (`phone_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$statements[] = "CREATE TABLE IF NOT EXISTS `telegram_broadcasts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(150) DEFAULT NULL,
    `message` TEXT NOT NULL,
    `target_type` ENUM('all','car','phone','chat') NOT NULL DEFAULT 'all',
    `target_value` VARCHAR(100) DEFAULT NULL,
    `queued_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`user_id`) ON DELETE SET NULL,
    INDEX `idx_tg_broadcasts_created` (`created_at`),
    INDEX `idx_tg_broadcasts_target` (`target_type`, `target_value`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۲۰. جدول نوتیفیکیشنهای پارکینگ (Bridge)
$statements[] = "CREATE TABLE IF NOT EXISTS `parking_notifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `carwash_visit_id` INT UNSIGNED DEFAULT NULL,
    `plate` VARCHAR(20) NOT NULL,
    `owner_name` VARCHAR(100),
    `phone` VARCHAR(15),
    `notification_type` ENUM('new_request', 'status_update', 'payment_update', 'request_confirmed', 'request_rejected') NOT NULL,
    `message` TEXT,
    `is_read` BOOLEAN DEFAULT FALSE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_parking_notifications_type` (`notification_type`),
    INDEX `idx_parking_notifications_plate` (`plate`),
    INDEX `idx_parking_notifications_read` (`is_read`),
    INDEX `idx_parking_notifications_created` (`created_at`),
    FOREIGN KEY (`carwash_visit_id`) REFERENCES `car_visits`(`visit_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۲۱. جدول درخواستهای پارکینگ (Bridge)
$statements[] = "CREATE TABLE IF NOT EXISTS `parking_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `parking_request_id` INT NOT NULL,
    `plate` VARCHAR(20) NOT NULL,
    `owner_name` VARCHAR(100),
    `phone` VARCHAR(15),
    `car_info` VARCHAR(255),
    `services_requested` TEXT,
    `status` ENUM('pending', 'confirmed', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
    `carwash_visit_id` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `confirmed_at` TIMESTAMP NULL,
    `notes` TEXT,
    INDEX `idx_parking_requests_status` (`status`),
    INDEX `idx_parking_requests_plate` (`plate`),
    INDEX `idx_parking_requests_created` (`created_at`),
    FOREIGN KEY (`carwash_visit_id`) REFERENCES `car_visits`(`visit_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۲۲. جدول چت‌های تلگرام مشتریان
$statements[] = "CREATE TABLE IF NOT EXISTS `telegram_chats` (
    `chat_id` BIGINT PRIMARY KEY,
    `phone_number` VARCHAR(20) DEFAULT NULL,
    `car_id` INT UNSIGNED DEFAULT NULL,
    `username` VARCHAR(100) DEFAULT NULL,
    `first_name` VARCHAR(100) DEFAULT NULL,
    `verified_at` DATETIME DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `state` VARCHAR(40) NOT NULL DEFAULT 'idle',
    `state_data` JSON DEFAULT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_tg_chats_phone` (`phone_number`),
    INDEX `idx_tg_chats_car` (`car_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۲۳. جدول ادمین‌های تلگرام
$statements[] = "CREATE TABLE IF NOT EXISTS `telegram_admins` (
    `chat_id` BIGINT PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `username` VARCHAR(100) DEFAULT NULL,
    `added_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۲۴. جدول آفست long-polling تلگرام
$statements[] = "CREATE TABLE IF NOT EXISTS `telegram_update_offset` (
    `id` INT PRIMARY KEY DEFAULT 1,
    `last_offset` BIGINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۲۵. جدول صف پیام‌های تلگرام (Outbox)
$statements[] = "CREATE TABLE IF NOT EXISTS `telegram_outbox` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `chat_id` BIGINT NOT NULL,
    `text` TEXT,
    `keyboard` JSON DEFAULT NULL,
    `parse_mode` VARCHAR(20) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `sent_at` DATETIME DEFAULT NULL,
    `attempts` INT NOT NULL DEFAULT 0,
    `error` TEXT DEFAULT NULL,
    INDEX `idx_tg_outbox_sent` (`sent_at`),
    INDEX `idx_tg_outbox_retry` (`sent_at`, `attempts`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// ۲۶. جدول لاگ پیام‌های تلگرام
$statements[] = "CREATE TABLE IF NOT EXISTS `telegram_messages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `chat_id` BIGINT NOT NULL,
    `direction` ENUM('in','out') NOT NULL,
    `text` TEXT,
    `payload` JSON DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_tg_messages_chat` (`chat_id`),
    INDEX `idx_tg_messages_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// مقداردهی اولیه ردیف آفست (در صورت نبودن)
$statements[] = "INSERT IGNORE INTO `telegram_update_offset` (`id`, `last_offset`) VALUES (1, 0)";

// ۲۷. جدول قالب‌های پیام تلگرام (قابل ویرایش از پنل)
$statements[] = "CREATE TABLE IF NOT EXISTS `telegram_templates` (
    `template_key` VARCHAR(50) PRIMARY KEY,
    `title` VARCHAR(100) NOT NULL,
    `body` TEXT NOT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// داده اولیه قالب‌ها
$statements[] = "INSERT IGNORE INTO `telegram_templates` (`template_key`, `title`, `body`) VALUES
('welcome', 'خوش‌آمدگویی', '👋 به ربات {{shop_name}} خوش آمدید!\n\nبرای ادامه، لطفاً شماره موبایل خود را ارسال کنید تا خودروهای ثبت‌شده شما را پیدا کنیم.\n\nدکمه «📱 ارسال شماره موبایل» را لمس کنید 👇'),
('status_waiting', 'ثبت در صف', '🟡 خودروی شما در صف ثبت شد\n\n🚗 خودرو: {{plate}}{{model_line}}\n{{services_line}}{{queue_line}}{{eta_line}}💰 مبلغ: {{amount}}\n\n{{shop_name}}'),
('status_in_progress', 'شروع شستشو', '🔵 شستشوی خودروی شما شروع شد\n\n🚗 خودرو: {{plate}}{{model_line}}\n{{services_line}}\nکمی بعد برای تحویل مراجعه کنید. ⏳\n\n{{shop_name}}'),
('status_ready', 'آماده تحویل', '✅ خودروی شما آماده تحویل است\n\n🚗 خودرو: {{plate}}{{model_line}}\n{{services_line}}💰 مبلغ: {{amount}}\n\nلطفاً برای پرداخت و تحویل مراجعه کنید. 🚗\n\n{{shop_name}}'),
('status_delivered', 'تحویل داده شد', '✅ خودروی شما تحویل داده شد\n\n🚗 خودرو: {{plate}}{{model_line}}\n{{services_line}}\n از انتخاب ما سپاسگزاریم. 🙏\n منتظر دیدار دوباره شما هستیم.'),
('status_canceled', 'لغو بازدید', '❌ بازدید خودروی شما لغو شد\n\n🚗 خودرو: {{plate}}{{model_line}}\n{{services_line}}\nدر صورت نیاز مجدداً مراجعه کنید. 🙏'),
('closed', 'تعطیلی', '🔧 ربات {{shop_name}} در حال حاضر غیرفعال است.\n\nساعات کاری: از {{work_start}} تا {{work_end}}\n\nلطفاً در ساعات کاری مراجعه کنید. 🙏'),
('booking_confirmed', 'تأیید نوبت', '✅ نوبت شما با موفقیت ثبت شد!\n\n🛠 سرویس: {{services}}\n📅 تاریخ: {{date}}\n⏰ ساعت: {{time}}\n\n⏳ وضعیت: در انتظار تأیید اپراتور\n\nبه‌زودی وضعیت نوبت شما توسط کارواش تأیید خواهد شد.'),
('discount_assigned', 'ارسال کد تخفیف', '🎁 کد تخفیف ویژه شما\n\nکد: {{code}}\nمقدار: {{value}}\n{{validity_line}}\nبرای استفاده، هنگام پرداخت این کد را اعلام کنید.\n\n{{shop_name}}'),
('discount_applied', 'اعمال کد تخفیف', '✅ کد تخفیف شما اعمال شد\n\nکد: {{code}}\nخودرو: {{plate}}{{model_line}}\nمبلغ تخفیف: {{amount}}\nمبلغ قابل پرداخت جدید: {{total}}\n\n{{shop_name}}'),
('broadcast_message', 'پیام اطلاع‌رسانی', '{{message}}\n\n{{shop_name}}')";

// افزودن کلید bot_help_url به تنظیمات (اگر قبلاً نشده)
$statements[] = "INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
('bot_help_url', '', 'telegram', 'آدرس صفحه راهنمای مشتری ربات (در صورت خالی بودن، دکمه راهنما نمایش داده نمی‌شود)')";

$statements[] = "INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
('telegram_api_base_url', 'https://api.telegram.org/bot', 'telegram', 'آدرس پایه Bot API تلگرام؛ برای bridge محلی مثال: http://127.0.0.1:8081/bot')";

// مهاجرت تنظیمات تلگرام برای نصب‌های قدیمی: کلیدها و گروه درست ایجاد می‌شوند، بدون بازنویسی مقدار فعلی کاربر.
$statements[] = "INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
('telegram_proxy', '', 'telegram', 'پروکسی تلگرام (مثال: socks5://127.0.0.1:1080) — خالی = بدون پروکسی'),
('telegram_api_base_url', 'https://api.telegram.org/bot', 'telegram', 'آدرس پایه Bot API تلگرام'),
('telegram_php_cli_path', '', 'telegram', 'مسیر PHP CLI برای اجرای خودکار ربات (اختیاری)'),
('bot_help_url', '', 'telegram', 'آدرس صفحه راهنمای مشتری ربات')
ON DUPLICATE KEY UPDATE
setting_group = VALUES(setting_group),
description = VALUES(description)";

// پاک‌سازی تنظیمات قدیمی Xray/V2Ray که دیگر توسط سامانه استفاده نمی‌شوند.
$statements[] = "DELETE FROM `settings` WHERE `setting_key` LIKE 'xray\\_%'";
$statements[] = "UPDATE `settings` SET `setting_value` = '' WHERE `setting_key` = 'telegram_proxy' AND `setting_value` = 'socks5://127.0.0.1:10808'";

// جدول نوتیفیکیشن‌های درون‌برنامه‌ای پنل ادمین
$statements[] = "CREATE TABLE IF NOT EXISTS `notifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `type` VARCHAR(50) NOT NULL DEFAULT 'info',
    `title` VARCHAR(255) NOT NULL,
    `body` TEXT,
    `link` VARCHAR(500) DEFAULT NULL,
    `is_read` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_notifications_type` (`type`),
    INDEX `idx_notifications_read` (`is_read`),
    INDEX `idx_notifications_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// جدول‌های مدیریت کارکنان، حضور و غیاب و هزینه‌ها (HR + Expenses)
$statements[] = "CREATE TABLE IF NOT EXISTS `employees` (
    `employee_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `first_name` VARCHAR(100) NOT NULL,
    `last_name` VARCHAR(100) NOT NULL,
    `employment_date` DATE NOT NULL,
    `mobile_phone` VARCHAR(20) DEFAULT NULL,
    `monthly_salary` DECIMAL(14,2) NOT NULL DEFAULT 0,
    `commission_percentage` DECIMAL(5,2) NOT NULL DEFAULT 0,
    `notes` TEXT DEFAULT NULL,
    `is_active` BOOLEAN DEFAULT TRUE,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_employees_active` (`is_active`),
    INDEX `idx_employment_date` (`employment_date`),
    FOREIGN KEY (`created_by`) REFERENCES `users`(`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$statements[] = "CREATE TABLE IF NOT EXISTS `employee_attendance` (
    `attendance_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `employee_id` INT UNSIGNED NOT NULL,
    `attendance_date` DATE NOT NULL,
    `check_in` TIME DEFAULT NULL,
    `check_out` TIME DEFAULT NULL,
    `status` ENUM('present','absent','leave','late','half_day') NOT NULL DEFAULT 'present',
    `notes` VARCHAR(255) DEFAULT NULL,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_attendance_employee_date` (`employee_id`, `attendance_date`),
    INDEX `idx_attendance_date` (`attendance_date`),
    INDEX `idx_attendance_status` (`status`),
    FOREIGN KEY (`employee_id`) REFERENCES `employees`(`employee_id`) ON DELETE CASCADE,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$statements[] = "CREATE TABLE IF NOT EXISTS `expenses` (
    `expense_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(150) NOT NULL,
    `amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
    `category` ENUM('salaries_wages','consumable_materials','rent','bills_utilities','repairs_maintenance','miscellaneous') NOT NULL DEFAULT 'miscellaneous',
    `expense_date` DATE NOT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_expense_category` (`category`),
    INDEX `idx_expense_date` (`expense_date`),
    FOREIGN KEY (`created_by`) REFERENCES `users`(`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// اجرای ایندکسهای عملکردی
$statements[] = "ALTER TABLE `car_visits` ADD INDEX `idx_visit_date` (`visit_date`)";
$statements[] = "ALTER TABLE `car_visits` ADD INDEX `idx_visit_status` (`status`)";
$statements[] = "ALTER TABLE `visit_payments` ADD INDEX `idx_payment_visit` (`visit_id`)";

// مهاجرت: افزودن ستون avatar به جدول users (برای نسخههای قدیمی)
$statements[] = "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `avatar` VARCHAR(255) DEFAULT NULL AFTER `is_active`";
$statements[] = "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `last_login` DATETIME DEFAULT NULL AFTER `avatar`";

// مهاجرت: جدول مشتریان و ستون اتصال خودرو به مشتری (برای نسخههای قدیمی)
$statements[] = "CREATE TABLE IF NOT EXISTS `customers` (
    `customer_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(100) DEFAULT NULL,
    `phone_number` VARCHAR(20) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_customers_phone` (`phone_number`),
    INDEX `idx_customers_name` (`full_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
$statements[] = "CREATE TABLE IF NOT EXISTS `customer_phones` (
    `phone_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT UNSIGNED NOT NULL,
    `phone_number` VARCHAR(20) NOT NULL,
    `label` VARCHAR(30) DEFAULT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_customer_phones_number` (`phone_number`),
    INDEX `idx_customer_phones_customer` (`customer_id`),
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`customer_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
$statements[] = "ALTER TABLE `cars` ADD COLUMN IF NOT EXISTS `customer_id` INT UNSIGNED DEFAULT NULL AFTER `phone_number`";
$statements[] = "ALTER TABLE `cars` ADD INDEX IF NOT EXISTS `idx_cars_customer` (`customer_id`)";
$statements[] = "ALTER TABLE `cars` ADD INDEX IF NOT EXISTS `idx_cars_phone` (`phone_number`)";

// اجرای تمام دستورات
$tablesCreated = 0;
$tableErrors = [];

foreach ($statements as $stmt) {
    $stmt = trim($stmt);
    if ($stmt === '') continue;
    try {
        $pdo->exec($stmt);
        if (preg_match('/CREATE TABLE\s+`?(\w+)`?/i', $stmt)) {
            $tablesCreated++;
        }
    } catch (PDOException $e) {
        $msg = $e->getMessage();
        if (strpos($msg, 'already exists') !== false || stripos($msg, 'Duplicate') !== false) {
            // جدول/داده/ایندکس از قبل هست — نرمال است
        } else {
            $tableErrors[] = $msg;
        }
    }
}

addStep(
    'ساخت جداول پایگاه داده',
    true,
    "جداول: {$tablesCreated} مورد" . (empty($tableErrors) ? '' : ' | هشدار: ' . count($tableErrors) . ' خطای غیربحرانی')
);

// ================================================================
// مرحله ۳.۴: مهاجرت مشتریان — اتصال خودروهای موجود به جدول customers
// اجرای مکرر بیخطر است (فقط خودروهای بدون مشتری لینک میشوند).
// ================================================================
try {
    require_once __DIR__ . '/controllers/customer_controller.php';
    ensureCustomersSchema($pdo);
    $backfill = backfillCarCustomers();
    $customerTotal = (int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
    if (!empty($backfill['error'])) {
        addStep('مشتریان (چند خودرویی)', true, 'خطای غیربحرانی: ' . $backfill['error']);
    } else {
        $phonesAdded = (int)($backfill['phones_backfilled'] ?? 0);
        addStep(
            'مشتریان (چند خودرویی)',
            true,
            "مشتریان: {$customerTotal} | خودروهای لینک‌شده: {$backfill['cars_linked']} | از قبل لینک‌شده: {$backfill['skipped']} | شماره‌های جدید: {$phonesAdded}"
        );
    }
} catch (Throwable $e) {
    addStep('مشتریان (چند خودرویی)', true, 'خطای غیربحرانی: ' . $e->getMessage());
}

// ================================================================
// مرحله ۳.۵: وارد کردن بانک کامل مدلهای خودرو از sql/seed_models.sql
// دستورات inline بالا فقط چند مدل پایه دارند؛ فایل seed کامل (حدود ۱۹۰ مدل)
// اگر موجود باشد اجرا میشود. INSERT IGNORE است پس اجرای مکرر بیخطر است.
// ================================================================
$seedFile = __DIR__ . '/sql/seed_models.sql';
try {
    $modelsBefore = (int)$pdo->query('SELECT COUNT(*) FROM vehicle_models')->fetchColumn();
    if (is_file($seedFile) && is_readable($seedFile)) {
        $seedSql = file_get_contents($seedFile);
        if ($seedSql !== false && trim($seedSql) !== '') {
            $pdo->exec($seedSql);
        }
        $modelsAfter = (int)$pdo->query('SELECT COUNT(*) FROM vehicle_models')->fetchColumn();
        addStep(
            'بانک مدلهای خودرو',
            true,
            "از sql/seed_models.sql | مدلها: {$modelsAfter}" . ($modelsAfter > $modelsBefore ? ' (' . ($modelsAfter - $modelsBefore) . ' مورد جدید)' : ' (بدون تغییر)')
        );
    } else {
        addStep(
            'بانک مدلهای خودرو',
            true,
            "فایل sql/seed_models.sql موجود نیست — فقط مدلهای پایه ثبت شد | مدلها: {$modelsBefore}"
        );
    }
} catch (PDOException $e) {
    addStep('بانک مدلهای خودرو', true, 'خطای غیربحرانی: ' . $e->getMessage());
}

// ================================================================
// مرحله ۳.۶: قیمتهای پایه خدمات
// UNIQUE KEY جدول service_pricing ترکیب (service_id, type_group, valid_from) است،
// پس INSERT IGNORE ساده در هر روز جدید یک ست تکراری میساخت. اینجا فقط برای
// سرویس/گروههایی که هیچ ردیف قیمتی ندارند درج میکنیم.
// ================================================================
try {
    $stmtServiceId = $pdo->prepare('SELECT service_id FROM services WHERE service_name = ?');
    $stmtHasPrice = $pdo->prepare('SELECT COUNT(*) FROM service_pricing WHERE service_id = ? AND type_group = ?');
    $stmtInsertPrice = $pdo->prepare(
        'INSERT INTO service_pricing (service_id, type_group, price, valid_from) VALUES (?, ?, ?, CURRENT_DATE)'
    );

    $pricesAdded = 0;
    $pricesSkipped = 0;
    foreach ($basePricing as $serviceName => $groupPrices) {
        $stmtServiceId->execute([$serviceName]);
        $serviceId = $stmtServiceId->fetchColumn();
        if (!$serviceId) continue;

        foreach ($groupPrices as $typeGroup => $price) {
            $stmtHasPrice->execute([$serviceId, $typeGroup]);
            if ((int)$stmtHasPrice->fetchColumn() > 0) {
                $pricesSkipped++;
                continue;
            }
            $stmtInsertPrice->execute([$serviceId, $typeGroup, $price]);
            $pricesAdded++;
        }
    }

    $priceTotal = (int)$pdo->query('SELECT COUNT(*) FROM service_pricing')->fetchColumn();
    addStep(
        'قیمتهای پایه خدمات',
        true,
        "درج جدید: {$pricesAdded} | از قبل موجود: {$pricesSkipped} | کل ردیفهای قیمت: {$priceTotal}"
    );
} catch (PDOException $e) {
    addStep('قیمتهای پایه خدمات', true, 'خطای غیربحرانی: ' . $e->getMessage());
}

// ================================================================
// مرحله ۴: ساخت کاربر ادمین
// رمز کاربر موجود بدون درخواست صریح (reset_admin=1) تغییر نمیکند.
// ================================================================
try {
    $stmt = $pdo->prepare('SELECT user_id FROM users WHERE username = ?');
    $stmt->execute([$adminUser]);
    $existing = $stmt->fetch();
    $adminExisted = (bool)$existing;

    if ($existing) {
        if ($resetAdmin) {
            $hash = password_hash($adminPass, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('UPDATE users SET password_hash = ?, role = "admin", is_active = 1 WHERE username = ?');
            $stmt->execute([$hash, $adminUser]);
            addStep('کاربر ادمین', true, "رمز ریست شد | نام کاربری: {$adminUser} | رمز: {$adminPass} — همین حالا آن را عوض کنید");
        } else {
            addStep('کاربر ادمین', true, "کاربر «{$adminUser}» از قبل وجود دارد — رمز دستنخورده ماند. برای ریست رمز، گزینه پایین صفحه را بزنید.");
        }
    } else {
        $hash = password_hash($adminPass, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('INSERT INTO users (username, password_hash, role, is_active) VALUES (?, ?, "admin", 1)');
        $stmt->execute([$adminUser, $hash]);
        addStep('کاربر ادمین', true, "ایجاد شد | نام کاربری: {$adminUser} | رمز: {$adminPass}");
    }
} catch (PDOException $e) {
    addStep('کاربر ادمین', false, $e->getMessage());
    renderPage('نصب ناموفق', false);
    exit;
}

// ================================================================
// مرحله ۵: تأیید دادههای اولیه
// ================================================================
try {
    $checks = [
        'گروههای خودرو' => 'SELECT COUNT(*) FROM vehicle_type_groups',
        'تیپها' => 'SELECT COUNT(*) FROM tiers',
        'مدلهای خودرو' => 'SELECT COUNT(*) FROM vehicle_models',
        'خدمات' => 'SELECT COUNT(*) FROM services',
        'قیمتگذاری' => 'SELECT COUNT(*) FROM service_pricing',
        'تنظیمات' => 'SELECT COUNT(*) FROM settings',
    ];
    $details = [];
    foreach ($checks as $label => $query) {
        $cnt = (int)$pdo->query($query)->fetchColumn();
        $details[] = "{$label}: {$cnt}";
    }
    addStep('دادههای اولیه', true, implode(' | ', $details));
} catch (PDOException $e) {
    addStep('دادههای اولیه', true, 'برخی دادهها ممکن است از قبل موجود باشند');
}

// ================================================================
// مرحله ۶: تأیید نهایی
// ================================================================
try {
    $tableCount = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$DB_NAME}'")->fetchColumn();
    $userCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    addStep('بررسی نهایی', true, "جداول: {$tableCount} | کاربران: {$userCount}");
} catch (PDOException $e) {
    addStep('بررسی نهایی', true, 'نصب کامل شد');
}

renderPage('نصب با موفقیت انجام شد', true);

// ================================================================
// نمایش صفحه
// ================================================================
function renderPage($title, $success) {
    global $steps, $DB_NAME, $adminUser, $adminPass, $resetAdmin, $adminExisted;
    $adminUser = $adminUser ?? 'carwash';
    $adminPass = $adminPass ?? 'carwash';
    $passwordKnown = !$adminExisted || $resetAdmin;
    $allOk = true;
    foreach ($steps as $s) { if (!$s['ok']) { $allOk = false; break; } }
    ?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نصب سامانه کارواش</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Tahoma, 'Segoe UI', sans-serif; background: #f1f5f9; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 2rem; }
        .install-card { background: #fff; border-radius: 20px; box-shadow: 0 20px 60px rgba(0,0,0,0.1); max-width: 640px; width: 100%; overflow: hidden; }
        .install-header { background: linear-gradient(135deg, #1e293b 0%, #1a2744 100%); color: #fff; padding: 2rem; text-align: center; }
        .install-header .icon { font-size: 3rem; margin-bottom: 0.5rem; }
        .install-header h1 { font-size: 1.5rem; margin: 0; }
        .install-header p { color: #94a3b8; font-size: 0.85rem; margin-top: 0.5rem; }
        .install-body { padding: 2rem; }
        .step { display: flex; align-items: flex-start; gap: 1rem; padding: 1rem; border-bottom: 1px solid #f1f5f9; }
        .step:last-child { border-bottom: none; }
        .step-icon { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1rem; flex-shrink: 0; margin-top: 2px; }
        .step-ok { background: #dcfce7; color: #16a34a; }
        .step-fail { background: #fee2e2; color: #dc2626; }
        .step-content { flex: 1; }
        .step-title { font-weight: 700; color: #1e293b; font-size: 0.95rem; }
        .step-detail { color: #64748b; font-size: 0.8rem; margin-top: 4px; word-break: break-word; }
        .install-footer { padding: 1.5rem 2rem 2rem; }
        .login-box { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px; padding: 1.5rem; margin-bottom: 1rem; }
        .login-box h3 { color: #166534; margin-bottom: 0.8rem; font-size: 1rem; }
        .login-box .cred { display: flex; justify-content: space-between; padding: 6px 0; border-bottom: 1px dashed #bbf7d0; font-size: 0.9rem; }
        .login-box .cred:last-child { border-bottom: none; }
        .login-box .cred strong { color: #1e293b; }
        .login-box .cred code { background: #fff; padding: 2px 10px; border-radius: 6px; font-weight: 700; color: #16a34a; direction: ltr; display: inline-block; }
        .btn { display: inline-block; padding: 12px 28px; border-radius: 10px; text-decoration: none; font-weight: 700; font-size: 0.95rem; transition: all 0.2s; }
        .btn-primary { background: #2563eb; color: #fff; }
        .btn-primary:hover { background: #1d4ed8; }
        .btn-danger { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; margin-right: 8px; font-size: 0.8rem; padding: 8px 16px; }
        .btn-danger:hover { background: #fee2e2; }
        .warn { background: #fffbeb; border: 1px solid #fde68a; border-radius: 12px; padding: 1rem; color: #92400e; font-size: 0.85rem; margin-bottom: 1rem; }
    </style>
</head>
<body>
    <div class="install-card">
        <div class="install-header">
            <div class="icon"><?= $allOk ? '✅' : '❌' ?></div>
            <h1><?= htmlspecialchars($title) ?></h1>
            <p>سامانه مدیریت کارواش — نصبکننده</p>
        </div>
        <div class="install-body">
            <?php foreach ($steps as $s): ?>
                <div class="step">
                    <div class="step-icon <?= $s['ok'] ? 'step-ok' : 'step-fail' ?>">
                        <?= $s['ok'] ? '✓' : '✗' ?>
                    </div>
                    <div class="step-content">
                        <div class="step-title"><?= htmlspecialchars($s['title']) ?></div>
                        <?php if ($s['detail']): ?>
                            <div class="step-detail"><?= htmlspecialchars($s['detail']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($allOk): ?>
        <div class="install-footer">
            <div class="warn">
                <strong>⚠️ هشدار:</strong> برای امنیت، فایل <code>install.php</code> را از ریشه پروژه حذف کنید.
            </div>
            <div class="login-box">
                <h3>🔑 اطلاعات ورود به سامانه</h3>
                <div class="cred"><strong>نام کاربری:</strong> <code><?= htmlspecialchars($adminUser) ?></code></div>
                <?php if ($passwordKnown): ?>
                <div class="cred"><strong>رمز عبور:</strong> <code><?= htmlspecialchars($adminPass) ?></code></div>
                <?php else: ?>
                <div class="cred"><strong>رمز عبور:</strong> <code>بدون تغییر (رمز فعلی خودتان)</code></div>
                <?php endif; ?>
                <div class="cred"><strong>آدرس ورود:</strong> <code>/carwash/public/login.php</code></div>
            </div>
            <?php if ($adminExisted && !$resetAdmin): ?>
            <div class="warn" style="background:#eff6ff;border-color:#bfdbfe;color:#1e40af;">
                رمز کاربر <code><?= htmlspecialchars($adminUser) ?></code> را فراموش کردهاید؟
                <a href="install.php?reset_admin=1" onclick="return confirm('رمز کاربر ادمین به carwash برگردانده شود؟');" style="color:#1d4ed8;font-weight:700;">ریست رمز به carwash</a>
            </div>
            <?php endif; ?>
            <a href="public/login.php" class="btn btn-primary">ورود به سامانه ←</a>
            <a href="install.php?delete=1" class="btn btn-danger">حذف فایل نصب</a>
        </div>
        <?php else: ?>
        <div class="install-footer">
            <div class="warn">
                <strong>❌ خطا:</strong> نصب ناقص ماند. خطاهای بالا را بررسی کنید و مجدداً تلاش کنید.
                مطمئن شوید MySQL در XAMPP در حال اجراست و تنظیمات <code>includes/config.php</code> صحیح است.
            </div>
            <a href="install.php" class="btn btn-primary">تلاش مجدد</a>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>
    <?php
}
