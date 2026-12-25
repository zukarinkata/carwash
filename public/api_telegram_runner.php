<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/telegram.php';
require_once __DIR__ . '/../includes/telegram_runner.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'متد مجاز نیست'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isTelegramEnabled() || !tgGetToken()) {
    echo json_encode([
        'ok' => true,
        'enabled' => false,
        'started' => false,
        'status' => tgRunnerStatus(),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$result = tgRunnerStart();
$result['enabled'] = true;
echo json_encode($result, JSON_UNESCAPED_UNICODE);
