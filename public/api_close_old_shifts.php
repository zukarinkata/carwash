<?php
require_once __DIR__ . '/../includes/auth.php';
requireAccountant();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'متد مجاز نیست'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $result = closeOldShifts();
    echo json_encode(['ok' => $result['errors'] === 0, 'msg' => $result['message']]);
} catch (Throwable $e) {
    error_log('api_close_old_shifts error: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'msg' => 'خطا در بستن شیفت‌های قدیمی.']);
}
