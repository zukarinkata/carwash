-- ============================================================
-- مهاجرت مشتریان (پشتیبانی از مشتریان چند خودرویی)
-- اجرای این فایل روی دیتابیس‌های موجود بی‌خطر است (تکرارپذیر).
-- اتصال خودروهای موجود به مشتریان توسط اسکریپت انجام می‌شود:
--   php scripts/migrate_customers.php
-- یا از طریق اجرای دوباره install.php
-- نکته: کلید خارجی cars.customer_id توسط ensureCustomersSchema() در همان اسکریپت/نصب
--       اضافه می‌شود (ADD CONSTRAINT IF NOT EXISTS در MariaDB پشتیبانی نمی‌شود).
-- ============================================================

SET NAMES utf8mb4;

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

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
('loyalty_scope', 'customer', 'loyalty', 'دامنه شمارش وفاداری: customer=همه خودروهای مشتری، car=هر خودرو جداگانه');
