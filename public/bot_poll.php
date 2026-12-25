<?php
/**
 * ربات تلگرام — اسکریپت long-polling
 *
 * نحوه اجرا (ویندوز XAMPP):
 *   C:\xampp\php\php.exe C:\xampp\htdocs\carwash\public\bot_poll.php
 *
 * اجرای خودکار: Windows Task Scheduler هر ۱ دقیقه run_bot.bat را اجرا می‌کند.
 * این اسکریپت با timeout=30 در getUpdates صبر می‌کند، پس هر اجرا ~۳۵ ثانیه طول می‌کشد.
 * فایل lock جلوی هم‌پوشانی اجراها را می‌گیرد.
 *
 * برای اجرای دائمی به‌جای Task Scheduler، می‌توانید این فایل را در یک حلقه اجرا کنید
 * (فایل run_bot_loop.bat را ببینید).
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/telegram.php';
require_once __DIR__ . '/../controllers/bot_controller.php';

set_time_limit(0);
ini_set('display_errors', '0');
error_reporting(E_ALL);

// ---------------------------------------------------------------
// فایل lock — جلوگیری از هم‌پوشانی اجراها توسط Task Scheduler
// ---------------------------------------------------------------
function botLock(): bool {
    $lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'carwash_telegram_poll.lock';
    $fp = @fopen($lockFile, 'c+');
    if (!$fp) return false;
    if (!flock($fp, LOCK_EX | LOCK_NB)) {
        fclose($fp);
        return false; // اجرای دیگری در حال کار است
    }
    // ثبت PID برای دیباگ
    ftruncate($fp, 0);
    fwrite($fp, (string)getmypid());
    // نگه‌داشتن fp باز تا انتهای اسکریپت (lock در پایان خودکار آزاد می‌شود)
    register_shutdown_function(function () use ($fp) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    });
    return true;
}

function botLog(string $msg): void {
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg;
    error_log($line);
}

// ---------------------------------------------------------------
// شروع
// ---------------------------------------------------------------
if (!isTelegramEnabled()) {
    botLog('Telegram bot disabled (telegram_enabled != 1). Exiting.');
    fwrite(STDERR, "ربات تلگرام غیرفعال است. در پنل تنظیمات، telegram_enabled را روی 1 بگذارید.\n");
    exit(0);
}

$token = tgGetToken();
if (!$token) {
    botLog('Telegram bot token not set. Exiting.');
    fwrite(STDERR, "توکن ربات تنظیم نشده. در پنل تنظیمات، telegram_bot_token را وارد کنید.\n");
    exit(1);
}

// تست اتصال اولیه
$me = tgTestConnection();
if (!$me || !($me['ok'] ?? false)) {
    botLog('Telegram connection test failed. Check token/proxy/network.');
    fwrite(STDERR, "اتصال به تلگرام ناموفق بود. توکن، پروکسی (VPN) و اتصال اینترنت را بررسی کنید.\n");
    // با کد ۱ خارج شو تا Task Scheduler دوباره تلاش کند
    exit(1);
}
$botUser = ($me['username'] ?? 'bot');
botLog("Bot connected as @{$botUser}. Starting poll cycle.");

if (!botLock()) {
    botLog('Another poll instance is running. Exiting.');
    fwrite(STDERR, "اجرای دیگری از ربات در حال کار است.\n");
    exit(0);
}

// قبل از انتظار long-polling، پیام‌های معلق را ارسال کن تا اعلان‌های وضعیت صف عقب نیفتند.
$flushedBeforePoll = tgFlushOutbox(20);
if ($flushedBeforePoll > 0) {
    botLog("Flushed {$flushedBeforePoll} outbox message(s) before polling.");
}

// ---------------------------------------------------------------
// چرخه long-polling
// یک چرخه انجام می‌دهیم (timeout=30) تا اجرا سریع تمام شود
// برای چرخه بی‌نهایت، فایل run_bot_loop.bat را اجرا کنید.
// ---------------------------------------------------------------
$offset = tgGetLastOffset() + 1;
botLog("Fetching updates from offset={$offset} (timeout=30)...");
$updates = tgGetUpdates($offset, 30);

$processed = 0;
$maxUpdateId = 0;
foreach ($updates as $update) {
    try {
        tgHandleUpdate($update);
        $processed++;
    } catch (Throwable $e) {
        botLog('Error handling update: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    }
    if (isset($update['update_id'])) {
        $maxUpdateId = max($maxUpdateId, (int)$update['update_id']);
    }
}

if ($maxUpdateId > 0) {
    tgSetLastOffset($maxUpdateId);
    botLog("Processed {$processed} update(s). Offset advanced to {$maxUpdateId}.");
} else {
    botLog('No updates received (timeout).');
}

// ---------------------------------------------------------------
// ارسال پیام‌های معلق در outbox (اگر پیام‌هایی قبلاً ارسال نشده‌اند)
// ---------------------------------------------------------------
$flushed = tgFlushOutbox(20);
if ($flushed > 0) {
    botLog("Flushed {$flushed} outbox message(s).");
}

// ---------------------------------------------------------------
// خلاصه روزانه خودکار (جایگزین cron در محیط ویندوز)
// اگر ساعت فعلی >= work_end و امروز هنوز خلاصه نفرستاده، ارسال کن
// ---------------------------------------------------------------
if (tgIsDailySummaryTime() && !tgIsDailySummarySent()) {
    botLog('Daily summary time reached and not yet sent. Sending...');
    if (tgSendDailySummary()) {
        botLog('Daily summary sent to admins.');
    } else {
        botLog('Daily summary failed (no admins or send error).');
    }
}

botLog('Poll cycle complete.');
exit(0);
