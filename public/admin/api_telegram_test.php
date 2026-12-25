<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/telegram.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'msg' => 'متد مجاز نیست']);
    exit;
}

$token = tgGetToken();
if (!$token) {
    echo json_encode(['ok' => false, 'msg' => 'توکن ربات تنظیم نشده']);
    exit;
}

$errDetails = null;
$result = tgTestConnection($errDetails);
if ($result && ($result['ok'] ?? false)) {
    // ذخیره یوزرنیم اگر تنظیم نشده
    $username = $result['username'] ?? '';
    if ($username) {
        $current = tgSetting('telegram_bot_username', '');
        if (!$current) {
            tgSaveSetting('telegram_bot_username', $username);
        }
    }
    echo json_encode([
        'ok' => true,
        'id' => $result['id'] ?? null,
        'username' => $username,
        'first_name' => $result['first_name'] ?? null,
    ]);
} else {
    $msg = 'اتصال ناموفق';
    if ($errDetails) {
        $msg = $errDetails;
    } elseif (!$result) {
        $msg = 'پاسخی از تلگرام دریافت نشد. VPN/پروکسی و توکن را بررسی کنید.';
    }
    echo json_encode(['ok' => false, 'msg' => $msg]);
}
