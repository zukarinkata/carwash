-- -----------------------------------------------------------
-- مهاجرت: قیمت دستی (توافقی) برای خدمات مانند «صافکاری و نقاشی»
-- برای نصب‌های موجود؛ روی نصب‌های جدید schema.sql این تغییر اعمال شده است.
-- اجرا: php scripts/fix_manual_price_column.php
-- (سینتکس ADD COLUMN IF NOT EXISTS در MySQL پشتیبانی نمی‌شود؛
--  اسکریپت PHP بالا ستون را به‌صورت idempotent اضافه می‌کند.)
-- -----------------------------------------------------------

ALTER TABLE `services`
    ADD COLUMN `requires_manual_price` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`;

UPDATE `services` SET `requires_manual_price` = 1 WHERE `service_name` = 'صافکاری و نقاشی';