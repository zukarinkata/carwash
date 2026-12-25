<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/telegram.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'msg' => 'POST required']);
    exit;
}

$json = json_decode(file_get_contents('php://input'), true);
if (!is_array($json)) {
    echo json_encode(['ok' => false, 'msg' => 'Invalid JSON']);
    exit;
}

$enabled = !empty($json['telegram_botgate_enabled']) ? '1' : '0';
$botId = trim($json['telegram_botgate_bot_id'] ?? '');
$apiKey = trim($json['telegram_botgate_api_key'] ?? '');

tgSaveSetting('telegram_botgate_enabled', $enabled);
tgSaveSetting('telegram_botgate_bot_id', $botId);
tgSaveSetting('telegram_botgate_api_key', $apiKey);

echo json_encode(['ok' => true, 'msg' => 'ذخیره شد']);
