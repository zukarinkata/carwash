-- ============================================================
-- پایگاه داده کارواش - نسخه جامع
-- اجرای این فایل تمامی جداول و داده‌های اولیه را می‌سازد
-- در صورت وجود جداول، ایگنور می‌شود
-- ============================================================

-- مهم: بدون این خط، اگر character_set_client سرور latin1 باشد متن‌های فارسی
-- به‌صورت دوبار-انکود (mojibake) ذخیره می‌شوند.
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `carwash` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `carwash`;

-- -----------------------------------------------------------
-- ۱. جدول کاربران
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `user_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('admin','operator','technician','accountant') DEFAULT 'operator',
    `is_active` BOOLEAN DEFAULT TRUE,
    `avatar` VARCHAR(255) DEFAULT NULL,
    `last_login` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- کاربر پیش‌فرض ادمین (رمز: carwash)
-- هش زیر با password_hash('carwash', PASSWORD_DEFAULT) تولید شده است
-- اگر از طریق install.php نصب می‌کنید، هش به‌صورت پویا تولید می‌شود
INSERT IGNORE INTO `users` (`username`, `password_hash`, `role`, `is_active`) VALUES
('carwash', '$2b$10$POyiAm9/5XoCdT6bhJpmdevrQRDYPmpieh8CVqPBTs2f.h7UrRMMS', 'admin', TRUE);

-- -----------------------------------------------------------
-- ۲. جدول گروه‌های خودرو
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `vehicle_type_groups` (
    `type_group` VARCHAR(50) PRIMARY KEY,
    `title` VARCHAR(100) NOT NULL,
    `sort_order` INT DEFAULT 0,
    `price_multiplier` DECIMAL(5,2) DEFAULT 1.00,
    `is_active` BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `vehicle_type_groups` (`type_group`, `title`, `sort_order`, `price_multiplier`) VALUES
('passenger_domestic', 'سواری داخلی', 10, 1.00),
('passenger_foreign', 'سواری خارجی', 20, 1.50),
('cross_domestic', 'کراس داخلی', 30, 1.25),
('cross_foreign', 'کراس خارجی', 40, 1.88),
('frame_domestic', 'شاسی داخلی', 50, 1.63),
('frame_foreign', 'شاسی خارجی', 60, 2.25),
('pickup_small', 'وانت کوچک', 70, 1.13),
('pickup_big', 'وانت بزرگ', 80, 1.75),
('motor', 'موتورسیکلت', 90, 0.50);

-- -----------------------------------------------------------
-- ۳. جدول تیپ‌ها (ضرایب قیمت)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tiers` (
    `tier_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `multiplier` DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    `is_active` BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `tiers` (`name`, `multiplier`) VALUES
('تیپ 1', 1.00),
('تیپ 2', 1.20),
('تیپ 3', 1.50),
('تیپ 4', 1.80),
('تیپ 5', 2.10),
('تیپ 6', 2.50),
('تیپ 7', 3.00);

-- -----------------------------------------------------------
-- ۴. جدول مدل‌های خودرو
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `vehicle_models` (
    `model_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `type_group` VARCHAR(50) NOT NULL,
    `default_tier_id` INT UNSIGNED DEFAULT NULL,
    `is_active` BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (`type_group`) REFERENCES `vehicle_type_groups`(`type_group`) ON DELETE RESTRICT,
    FOREIGN KEY (`default_tier_id`) REFERENCES `tiers`(`tier_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `vehicle_models` (`name`, `type_group`) VALUES
('سمند', 'passenger_domestic'),
('پراید', 'passenger_domestic'),
('کوییک', 'passenger_domestic'),
('دنا', 'passenger_domestic'),
('تارا', 'passenger_domestic'),
('شاهین', 'passenger_domestic'),
('آزرا', 'passenger_foreign'),
('النترا', 'passenger_foreign'),
('رنو کپچر', 'cross_foreign'),
('میراژ', 'passenger_foreign'),
('مزدا CX-5', 'cross_foreign'),
('اتوویت', 'cross_foreign'),
('هایما', 'cross_domestic'),
('جک S5', 'cross_domestic'),
('نیسان پاترول', 'frame_foreign'),
('تویوتا لندکروز', 'frame_foreign'),
('پرادو', 'frame_foreign'),
('وانت آریسان', 'pickup_small'),
('وانت نیسان', 'pickup_small'),
('وانت پادرا', 'pickup_big'),
('موتورسیکلت', 'motor'),
('نیسان', 'pickup_big');

-- -----------------------------------------------------------
-- ۴.۱ جدول مشتریان (هویت مشتری چند خودرویی)
-- مشتری با شماره تلفن نرمال‌شده یکتا می‌شود؛ خودروهای بدون تلفن
-- هر کدام مشتری اختصاصی خودشان را دارند.
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customers` (
    `customer_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(100) DEFAULT NULL,
    `phone_number` VARCHAR(20) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_customers_phone` (`phone_number`),
    INDEX `idx_customers_name` (`full_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۴.۲ شماره‌های تماس مشتری (هر مشتری چند شماره)
-- شماره اصلی در customers.phone_number هم نگه داشته می‌شود تا
-- کدهای قدیمی و جستجوهای موجود بدون تغییر کار کنند.
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customer_phones` (
    `phone_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT UNSIGNED NOT NULL,
    `phone_number` VARCHAR(20) NOT NULL,
    `label` VARCHAR(30) DEFAULT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_customer_phones_number` (`phone_number`),
    INDEX `idx_customer_phones_customer` (`customer_id`),
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`customer_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۵. جدول خودروها
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cars` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۶. جدول خدمات
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `services` (
    `service_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_name` VARCHAR(100) NOT NULL UNIQUE,
    `category` VARCHAR(50) DEFAULT NULL,
    `standard_duration_minutes` INT DEFAULT 15,
    `is_active` BOOLEAN DEFAULT TRUE,
    `requires_manual_price` TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `services` (`service_name`, `category`, `standard_duration_minutes`, `requires_manual_price`) VALUES
('شستشوی دستی', 'شستشو', 30, 0),
('شستشوی اتوماتیک', 'شستشو', 15, 0),
('واکس و پولیش', 'زیبایی', 45, 0),
('nano coating', 'زیبایی', 120, 0),
('صافکاری و نقاشی', 'تعمیرات', 240, 1),
('تعویض روغن', 'تعمیرات', 30, 0);

-- خدمات با قیمت توافقی (قیمت بسته به شرایط خودرو توسط اپراتور اعلام می‌شود)
UPDATE `services` SET `requires_manual_price` = 1 WHERE `service_name` = 'صافکاری و نقاشی';

-- -----------------------------------------------------------
-- ۷. جدول قیمت‌گذاری خدمات
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_pricing` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `service_pricing` (`service_id`, `type_group`, `price`) VALUES
(1, 'passenger_domestic', 80000),
(1, 'passenger_foreign', 120000),
(1, 'cross_domestic', 100000),
(1, 'cross_foreign', 150000),
(1, 'frame_domestic', 130000),
(1, 'frame_foreign', 180000),
(1, 'pickup_small', 90000),
(1, 'pickup_big', 140000),
(1, 'motor', 40000),
(2, 'passenger_domestic', 150000),
(2, 'passenger_foreign', 220000),
(2, 'cross_domestic', 180000),
(2, 'cross_foreign', 260000),
(2, 'frame_domestic', 210000),
(2, 'frame_foreign', 300000),
(2, 'pickup_small', 160000),
(2, 'pickup_big', 240000),
(2, 'motor', 80000),
(3, 'passenger_domestic', 200000),
(3, 'passenger_foreign', 300000),
(3, 'cross_domestic', 250000),
(3, 'cross_foreign', 350000),
(3, 'frame_domestic', 280000),
(3, 'frame_foreign', 400000),
(3, 'pickup_small', 220000),
(3, 'pickup_big', 320000),
(3, 'motor', 100000);

-- -----------------------------------------------------------
-- ۸. جدول مراجعات
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `car_visits` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۹. جدول خدمات هر مراجعه
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `visit_services` (
    `visit_id` INT UNSIGNED NOT NULL,
    `service_id` INT UNSIGNED NOT NULL,
    `final_price` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`visit_id`, `service_id`),
    FOREIGN KEY (`visit_id`) REFERENCES `car_visits`(`visit_id`) ON DELETE CASCADE,
    FOREIGN KEY (`service_id`) REFERENCES `services`(`service_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۱۰. جدول پرداخت‌ها
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `visit_payments` (
    `payment_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `visit_id` INT UNSIGNED NOT NULL,
    `amount` INT UNSIGNED NOT NULL,
    `payment_method` ENUM('cash', 'POS', 'wallet', 'C2C') NOT NULL,
    `reference_number` VARCHAR(100) DEFAULT NULL,
    `payment_date` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`visit_id`) REFERENCES `car_visits`(`visit_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۱۱. جدول شیفت‌ها
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `shifts` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۱۲. جدول تسویه صندوق
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `daily_settlements` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۱۳. جدول تنظیمات
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
    `setting_key` VARCHAR(100) PRIMARY KEY,
    `setting_value` TEXT DEFAULT NULL,
    `setting_group` VARCHAR(50) DEFAULT 'general',
    `description` VARCHAR(255) DEFAULT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
('shop_name', 'کارواش ما', 'general', 'نام کارواش'),
('shop_phone', '', 'general', 'تلفن کارواش'),
('shop_address', '', 'general', 'آدرس کارواش'),
('num_lanes', '3', 'operations', 'تعداد لاین‌های فعال'),
('loyalty_free_count', '5', 'loyalty', 'تعداد مراجعات برای سرویس رایگان'),
('loyalty_scope', 'customer', 'loyalty', 'دامنه شمارش وفاداری: customer=همه خودروهای مشتری، car=هر خودرو جداگانه'),
('sms_enabled', '0', 'sms', 'فعال‌سازی ارسال پیامک'),
    ('default_shift_type', 'morning', 'operations', 'نوع شیفت پیش‌فرض'),
    ('pricing_mode', 'group_only', 'pricing', 'روش قیمت‌گذاری'),
    ('telegram_bot_token', '', 'telegram', 'توکن ربات تلگرام از BotFather'),
    ('telegram_bot_username', '', 'telegram', 'یوزرنیم ربات تلگرام (بدون @)'),
    ('telegram_enabled', '0', 'telegram', 'فعال‌سازی ربات تلگرام'),
    ('telegram_proxy', '', 'telegram', 'پروکسی تلگرام (مثال: socks5://127.0.0.1:1080) — خالی = بدون پروکسی'),
    ('work_start', '08:00', 'operations', 'ساعت شروع کار'),
    ('work_end', '20:00', 'operations', 'ساعت پایان کار'),
    ('slot_minutes', '30', 'operations', 'مدت زمان هر نوبت (دقیقه)'),
    ('booking_lead_days', '7', 'operations', 'تعداد روزهای قابل رزرو پیش‌رو'),
    ('telegram_daily_stats_sent', '', 'telegram', 'تاریخ آخرین ارسال آمار روزانه (داخلی)'),
    ('telegram_botgate_enabled', '0', 'telegram', 'استفاده از BotGate.ru برای ارسال پیام (دور زدن فیلترینگ)'),
    ('telegram_botgate_bot_id', '', 'telegram', 'شناسه بات در BotGate (مثال: bot_8Kx91aPqZ2)'),
    ('telegram_botgate_api_key', '', 'telegram', 'کلید API BotGate (شروع با bg_live_)');
-- -----------------------------------------------------------
-- ۲۸. جدول کارکنان (Employee Management)
-- توسط controllers/employee_controller.php و public/api_employees.php استفاده می‌شود.
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `employees` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۲۹. جدول حضور و غیاب کارکنان (Employee Attendance Management)
-- توسط controllers/attendance_controller.php و public/api_attendance.php استفاده می‌شود.
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `employee_attendance` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۳۰. جدول هزینه‌ها (Expenses Management)
-- توسط controllers/expense_controller.php و public/api_expenses.php استفاده می‌شود.
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `expenses` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- تنظیمات تکمیلی (فونت، آدرس Bot API، مسیر PHP CLI برای worker)
-- -----------------------------------------------------------

-- -----------------------------------------------------------
-- ۱۴. جدول تراکنش‌های کیف پول (سند واریز/کسر)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wallet_transactions` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ارتقای ساختار برای نسخه‌های قدیمی‌تر
-- (این بخش خطاها را نادیده می‌گیرد اگر ستون‌ها از قبل وجود داشته باشند)
-- -----------------------------------------------------------

-- ارتقای فیلدهای مالی شیفت به BIGINT
ALTER TABLE `shifts` 
    MODIFY COLUMN `closing_cash` BIGINT DEFAULT NULL,
    MODIFY COLUMN `expected_cash` BIGINT DEFAULT NULL,
    MODIFY COLUMN `difference` BIGINT DEFAULT NULL;

-- افزودن ستون avatar به جدول users (برای نسخه‌های قدیمی)
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `avatar` VARCHAR(255) DEFAULT NULL AFTER `is_active`;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `last_login` DATETIME DEFAULT NULL AFTER `avatar`;

-- مهاجرت مشتریان: جدول customers + اتصال خودروها (برای نسخه‌های قدیمی)
CREATE TABLE IF NOT EXISTS `customer_phones` (
    `phone_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT UNSIGNED NOT NULL,
    `phone_number` VARCHAR(20) NOT NULL,
    `label` VARCHAR(30) DEFAULT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_customer_phones_number` (`phone_number`),
    INDEX `idx_customer_phones_customer` (`customer_id`),
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`customer_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE `cars` ADD COLUMN IF NOT EXISTS `customer_id` INT UNSIGNED DEFAULT NULL AFTER `phone_number`;
ALTER TABLE `cars` ADD INDEX IF NOT EXISTS `idx_cars_customer` (`customer_id`);
ALTER TABLE `cars` ADD INDEX IF NOT EXISTS `idx_cars_phone` (`phone_number`);

-- ============================================================
-- پایان اسکریپت
-- ============================================================

-- -----------------------------------------------------------
-- ۱۴. جدول لاگ ممیزی
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_log` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۱۵. جدول نوبتدهی
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointments` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۱۶. جدول موجودی مصرفی
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `inventory_items` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۱۷. جدول تراکنشهای موجودی
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `inventory_transactions` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۱۸. جدول تخفیفات
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `discounts` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `discount_targets` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `telegram_broadcasts` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۱۹. جدول نوتیفیکیشنهای پارکینگ (Bridge)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `parking_notifications` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۲۰. جدول درخواستهای پارکینگ (Bridge)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `parking_requests` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۲۱. جدول چت‌های تلگرام مشتریان
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `telegram_chats` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۲۲. جدول ادمین‌های تلگرام (دریافت‌کنندگان آمار و اطلاع‌رسانی)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `telegram_admins` (
    `chat_id` BIGINT PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `username` VARCHAR(100) DEFAULT NULL,
    `added_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۲۳. جدول آفست long-polling تلگرام
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `telegram_update_offset` (
    `id` INT PRIMARY KEY DEFAULT 1,
    `last_offset` BIGINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۲۴. جدول صف پیام‌های تلگرام (خروجی / Outbox)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `telegram_outbox` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- ۲۵. جدول لاگ پیام‌های تلگرام (اختیاری - برای دیباگ)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `telegram_messages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `chat_id` BIGINT NOT NULL,
    `direction` ENUM('in','out') NOT NULL,
    `text` TEXT,
    `payload` JSON DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_tg_messages_chat` (`chat_id`),
    INDEX `idx_tg_messages_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- مقداردهی اولیه ردیف آفست long-polling
INSERT IGNORE INTO `telegram_update_offset` (`id`, `last_offset`) VALUES (1, 0);

-- -----------------------------------------------------------
-- ۲۶. جدول قالب‌های پیام تلگرام (قابل ویرایش از پنل)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `telegram_templates` (
    `template_key` VARCHAR(50) PRIMARY KEY,
    `title` VARCHAR(100) NOT NULL,
    `body` TEXT NOT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- داده اولیه قالب‌ها
INSERT IGNORE INTO `telegram_templates` (`template_key`, `title`, `body`) VALUES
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
('broadcast_message', 'پیام اطلاع‌رسانی', '{{message}}\n\n{{shop_name}}');

-- افزودن کلید bot_help_url به تنظیمات
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
('bot_help_url', '', 'telegram', 'آدرس صفحه راهنمای مشتری ربات (در صورت خالی بودن، دکمه راهنما نمایش داده نمی‌شود)');

-- -----------------------------------------------------------
-- ۲۷. جدول نوتیفیکیشن‌های درون‌برنامه‌ای پنل (زنگ هدر)
-- توسط includes/notifications.php و public/api_notifications.php استفاده می‌شود.
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- تنظیمات تکمیلی (فونت، آدرس Bot API، مسیر PHP CLI برای worker)
-- -----------------------------------------------------------
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
('font_family', 'IREntezar', 'general', 'فونت سیستم'),
('telegram_api_base_url', 'https://api.telegram.org/bot', 'telegram', 'آدرس پایه Bot API تلگرام؛ برای bridge محلی مثال: http://127.0.0.1:8081/bot'),
('telegram_php_cli_path', '', 'telegram', 'مسیر PHP CLI برای اجرای خودکار worker ربات (اختیاری)');

-- -----------------------------------------------------------
-- ایندکس‌های عملکردی (در صورت وجود، خطا نادیده گرفته می‌شود)
-- -----------------------------------------------------------
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `avatar` VARCHAR(255) DEFAULT NULL AFTER `is_active`;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `last_login` DATETIME DEFAULT NULL AFTER `avatar`;
