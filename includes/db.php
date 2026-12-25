<?php
require_once __DIR__ . '/config.php';

if (defined('CARWASH_TEST_MODE') && CARWASH_TEST_MODE && isset($GLOBALS['pdo'])) {
    $pdo = $GLOBALS['pdo'];
    return;
}

try {
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    $GLOBALS['pdo'] = $pdo;
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    die('خطا در اتصال به پایگاه داده. لطفاً بعداً تلاش کنید.');
}

/**
 * خواندن و decode کردن بدنه JSON درخواست‌های API.
 *
 * @return array داده‌های decoded (آرایه خالی در صورت عدم وجود/خطا)
 */
function getJsonBody(): array {
    static $cache = null;
    if ($cache === null) {
        $raw = function_exists('getRawRequestBody') ? getRawRequestBody() : file_get_contents('php://input');
        $cache = $raw !== '' ? (json_decode($raw, true) ?? []) : [];
    }
    return $cache;
}