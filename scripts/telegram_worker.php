<?php
/**
 * Worker دائمی ربات تلگرام.
 * این فایل توسط سامانه در پس‌زمینه اجرا می‌شود و جایگزین اجرای دستی run_bot_loop است.
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/telegram.php';
require_once __DIR__ . '/../controllers/bot_controller.php';

set_time_limit(0);
ini_set('display_errors', '0');
error_reporting(E_ALL);

function tgWorkerStatusFile(): string {
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'carwash_telegram_worker_status.json';
}

function tgWorkerWriteStatus(string $message, ?string $error = null): void {
    $data = [
        'pid' => function_exists('getmypid') ? getmypid() : null,
        'updated_at' => time(),
        'message' => $message,
        'error' => $error,
    ];
    @file_put_contents(tgWorkerStatusFile(), json_encode($data, JSON_UNESCAPED_UNICODE));
}

function tgWorkerLock(string $name) {
    $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $name;
    $fp = @fopen($file, 'c+');
    if (!$fp) return null;
    if (!flock($fp, LOCK_EX | LOCK_NB)) {
        fclose($fp);
        return null;
    }
    ftruncate($fp, 0);
    fwrite($fp, (string)getmypid());
    return $fp;
}

function tgWorkerPollCycle(): void {
    $pollLock = tgWorkerLock('carwash_telegram_poll.lock');
    if (!$pollLock) {
        tgWorkerWriteStatus('poll skipped: another poll is running');
        return;
    }

    try {
        if (!isTelegramEnabled()) {
            tgWorkerWriteStatus('telegram disabled');
            return;
        }

        if (!tgGetToken()) {
            tgWorkerWriteStatus('telegram token not set');
            return;
        }

        $flushedBeforePoll = tgFlushOutbox(20);

        $offset = tgGetLastOffset() + 1;
        $updates = tgGetUpdates($offset, 30);
        $processed = 0;
        $maxUpdateId = 0;

        foreach ($updates as $update) {
            try {
                tgHandleUpdate($update);
                $processed++;
            } catch (Throwable $e) {
                error_log('telegram_worker update error: ' . $e->getMessage());
            }
            if (isset($update['update_id'])) {
                $maxUpdateId = max($maxUpdateId, (int)$update['update_id']);
            }
        }

        if ($maxUpdateId > 0) {
            tgSetLastOffset($maxUpdateId);
        }

        $flushedAfterPoll = tgFlushOutbox(20);
        if (tgIsDailySummaryTime() && !tgIsDailySummarySent()) {
            tgSendDailySummary();
        }

        $flushed = $flushedBeforePoll + $flushedAfterPoll;
        tgWorkerWriteStatus("poll complete: processed={$processed}, flushed={$flushed}, offset={$maxUpdateId}");
    } catch (Throwable $e) {
        error_log('telegram_worker error: ' . $e->getMessage());
        tgWorkerWriteStatus('poll error', $e->getMessage());
    } finally {
        @flock($pollLock, LOCK_UN);
        @fclose($pollLock);
    }
}

$workerLock = tgWorkerLock('carwash_telegram_worker.lock');
if (!$workerLock) {
    tgWorkerWriteStatus('worker already running');
    exit(0);
}

tgWorkerWriteStatus('worker started');

while (true) {
    tgWorkerPollCycle();
    sleep(5);
}
