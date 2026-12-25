<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/telegram.php';
require_once __DIR__ . '/../controllers/bot_controller.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'متد مجاز نیست']);
    exit;
}

if (!isTelegramEnabled() || !tgGetToken()) {
    echo json_encode(['ok' => true, 'enabled' => false, 'processed' => 0, 'flushed' => 0]);
    exit;
}

$lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'carwash_telegram_poll.lock';
$fp = @fopen($lockFile, 'c+');
if (!$fp) {
    echo json_encode(['ok' => false, 'msg' => 'قفل poll ساخته نشد']);
    exit;
}

if (!flock($fp, LOCK_EX | LOCK_NB)) {
    fclose($fp);
    echo json_encode(['ok' => true, 'busy' => true, 'processed' => 0, 'flushed' => 0]);
    exit;
}

register_shutdown_function(function () use ($fp) {
    @flock($fp, LOCK_UN);
    @fclose($fp);
});

$processed = 0;
$maxUpdateId = 0;
$errors = 0;

try {
    $offset = tgGetLastOffset() + 1;
    $updates = tgGetUpdates($offset, 0, 20);

    foreach ($updates as $update) {
        try {
            tgHandleUpdate($update);
            $processed++;
        } catch (Throwable $e) {
            $errors++;
            error_log('api_telegram_poll update error: ' . $e->getMessage());
        }
        if (isset($update['update_id'])) {
            $maxUpdateId = max($maxUpdateId, (int)$update['update_id']);
        }
    }

    if ($maxUpdateId > 0) {
        tgSetLastOffset($maxUpdateId);
    }

    $flushed = tgFlushOutbox(10);

    if (tgIsDailySummaryTime() && !tgIsDailySummarySent()) {
        tgSendDailySummary();
    }

    echo json_encode([
        'ok' => true,
        'enabled' => true,
        'processed' => $processed,
        'flushed' => $flushed,
        'errors' => $errors,
        'offset' => $maxUpdateId,
    ]);
} catch (Throwable $e) {
    error_log('api_telegram_poll error: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'msg' => 'خطا در poll تلگرام']);
}
