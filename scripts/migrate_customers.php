<?php
/**
 * مهاجرت مشتریان (چند خودرویی)
 *
 * کارها:
 *   ۱) ساخت جدول customers و ستون cars.customer_id در صورت نبود
 *   ۲) اتصال خودروهای بدون مشتری به مشتری (بر اساس شماره تلفن نرمال‌شده)
 *   ۳) درج تنظیم loyalty_scope
 *
 * اجرای مکرر بی‌خطر است.
 *
 * اجرا:  php scripts/migrate_customers.php
 */

if (PHP_SAPI !== 'cli') {
    // اجرای وبی فقط برای کاربر ادمین مجاز است
    require __DIR__ . '/../includes/auth.php';
    requireAdmin();
}

require_once __DIR__ . '/../includes/config.php';

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
    $GLOBALS['pdo'] = $pdo;

    require __DIR__ . '/../controllers/customer_controller.php';

    echo "== مهاجرت مشتریان ==\n";

    ensureCustomersSchema($pdo);
    echo "ساختار جدول مشتریان آماده شد.\n";

    $settingsStmt = $pdo->prepare("INSERT IGNORE INTO settings (setting_key, setting_value, setting_group, description)
                                   VALUES ('loyalty_scope', 'customer', 'loyalty', 'دامنه شمارش وفاداری')");
    $settingsStmt->execute();

    $stats = backfillCarCustomers();
    if (!empty($stats['error'])) {
        echo 'خطا: ' . $stats['error'] . "\n";
        exit(1);
    }

    $customers = (int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
    $linked = (int)$pdo->query('SELECT COUNT(*) FROM cars WHERE customer_id IS NOT NULL')->fetchColumn();
    $cars = (int)$pdo->query('SELECT COUNT(*) FROM cars')->fetchColumn();

    echo "خودروهای بررسی‌شده : {$stats['cars_total']}\n";
    echo "لینک‌شده در این اجرا : {$stats['cars_linked']}\n";
    echo "از قبل لینک‌شده     : {$stats['skipped']}\n";
    echo "مشتریان ساخته‌شده   : {$stats['customers_created']}\n";
    echo "شماره‌های جدید       : " . (int)($stats['phones_backfilled'] ?? 0) . "\n";
    echo "--------------------\n";
    echo "کل خودروها          : {$cars}\n";
    echo "خودروهای دارای مشتری: {$linked}\n";
    echo "کل مشتریان          : {$customers}\n";
    $phonesTotal = (int)$pdo->query('SELECT COUNT(*) FROM customer_phones')->fetchColumn();
    echo "کل شماره‌های تماس    : {$phonesTotal}\n";

    // گزارش خودروهای بدون مشتری (معمولاً بدون تلفن و بدون نام)
    $orphans = $pdo->query("SELECT plate_number, owner_name, phone_number FROM cars WHERE customer_id IS NULL LIMIT 20")->fetchAll();
    if ($orphans) {
        echo "\nخودروهای بدون مشتری (بررسی کنید):\n";
        foreach ($orphans as $o) {
            echo '  - ' . $o['plate_number'] . ' | ' . ($o['owner_name'] ?? '—') . ' | ' . ($o['phone_number'] ?? '—') . "\n";
        }
    }

    echo "\nانجام شد.\n";
} catch (Throwable $e) {
    echo 'ERROR: ' . $e->getMessage() . "\n";
    exit(1);
}
