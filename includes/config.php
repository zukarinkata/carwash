<?php
// تنظیم منطقه زمانی
date_default_timezone_set('Asia/Tehran');

// اطلاعات اتصال دیتابیس
define('DB_HOST', getenv('CARWASH_DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('CARWASH_DB_NAME') ?: 'carwash');
define('DB_USER', getenv('CARWASH_DB_USER') ?: 'root');
define('DB_PASS', getenv('CARWASH_DB_PASS') ?: '');

// مسیر پایه ثابت (همیشه به ریشه public اشاره کند)
// راه‌حل: مسیر دایرکتوری public را نسبت به ریشه پروژه محاسبه می‌کنیم
// فرض: فایل config.php در /includes قرار دارد و public در کنار آن است.
$publicPath = dirname(__DIR__) . '/public';
$scriptName = $_SERVER['SCRIPT_NAME']; // مثلاً /carwash/public/admin/services.php
$basePath = rtrim(dirname($scriptName), '/\\');

// اما ما باید همیشه مسیر /carwash/public را داشته باشیم
// چون public همیشه در سطح اول است، می‌توانیم با حذف بخش admin از مسیر جاری به آن برسیم
if (strpos($basePath, '/admin') !== false) {
    $basePath = preg_replace('#/admin.*#', '', $basePath);
}
// اگر مسیر خالی بود (مثلاً root)، آن را خالی بگذارید
define('BASE_URL', $basePath === '' ? '' : $basePath);

// تنظیمات پیامک (مثال برای کاوه‌نگار)
define('SMS_API_KEY', 'YOUR_API_KEY_HERE');           // کلید API از پنل کاوه‌نگار
define('SMS_SENDER', '10008663');                     // شماره فرستنده
define('SMS_WELCOME_TEMPLATE', 'carwash-welcome');    // نام الگوی پیامک خوش‌آمدگویی
define('SMS_READY_TEMPLATE', 'carwash-ready');        // نام الگوی پیامک آماده شدن

$debug = getenv('CARWASH_DEBUG') === '1';
ini_set('display_errors', $debug ? '1' : '0');
ini_set('display_startup_errors', $debug ? '1' : '0');
error_reporting(E_ALL);