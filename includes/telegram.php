<?php
require_once __DIR__ . '/config.php';

/**
 * کلاینت ربات تلگرام (با raw curl — هماهنگ با سبک sms.php)
 *
 * تمام فراخوانی‌ها از جدول settings خوانده می‌شوند:
 *   telegram_bot_token, telegram_bot_username, telegram_enabled, telegram_proxy,
 *   telegram_api_base_url
 *
 * برای long-polling از توابع getUpdates / setLastOffset / getLastOffset استفاده می‌شود.
 */

define('TELEGRAM_API_BASE', 'https://api.telegram.org/bot');

/**
 * آیا ربات تلگرام فعال است؟ (بر اساس تنظیمات)
 */
function isTelegramEnabled(): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    $val = tgSetting('telegram_enabled');
    return $val === '1';
}

/**
 * خواندن یک کلید تنظیمات تلگرام (با cache ساده در طول اجرا)
 */
function tgSetting(string $key, ?string $default = null): ?string {
    static $cache = [];
    if (array_key_exists($key, $cache)) return $cache[$key];
    if (!isset($GLOBALS['pdo'])) return $default;
    try {
        $stmt = $GLOBALS['pdo']->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $stmt->execute([$key]);
        $v = $stmt->fetchColumn();
        $cache[$key] = ($v === false || $v === null) ? $default : $v;
    } catch (Throwable $e) {
        $cache[$key] = $default;
    }
    return $cache[$key];
}

/**
 * ذخیره/به‌روزرسانی یک کلید تنظیمات تلگرام
 */
function tgSaveSetting(string $key, string $value): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $stmt = $GLOBALS['pdo']->prepare(
            'INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, "telegram")
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), setting_group = VALUES(setting_group)'
        );
        return $stmt->execute([$key, $value]);
    } catch (Throwable $e) {
        error_log('tgSaveSetting error: ' . $e->getMessage());
        return false;
    }
}

/**
 * توکن ربات
 */
function tgGetToken(): ?string {
    $t = tgSetting('telegram_bot_token');
    $t = $t ? trim($t) : '';
    return $t !== '' ? $t : null;
}

/**
 * چک کردن باز بودن یک پورت TCP
 */
function tgIsPortOpen(string $host, int $port, int $timeoutMs = 200): bool {
    $fp = @fsockopen($host, $port, $errno, $errstr, $timeoutMs / 1000);
    if ($fp) {
        fclose($fp);
        return true;
    }
    return false;
}

/**
 * تشخیص خودکار پروکسی از کلاینت‌های رایج (v2rayN, Clash, NekoBox, V2Ray)
 * اولویت: HTTP Proxy > SOCKS5 Proxy
 */
function tgDetectProxy(): string {
    $candidates = [
        // v2rayN / NekoBox
        ['type' => 'http',  'host' => '127.0.0.1', 'port' => 10809],
        ['type' => 'socks', 'host' => '127.0.0.1', 'port' => 10808],
        // Clash
        ['type' => 'http',  'host' => '127.0.0.1', 'port' => 7890],
        ['type' => 'socks', 'host' => '127.0.0.1', 'port' => 7891],
        // V2Ray پیش‌فرض
        ['type' => 'http',  'host' => '127.0.0.1', 'port' => 10801],
        ['type' => 'socks', 'host' => '127.0.0.1', 'port' => 10800],
    ];
    foreach ($candidates as $c) {
        if (tgIsPortOpen($c['host'], $c['port'])) {
            $scheme = $c['type'] === 'socks' ? 'socks5' : 'http';
            $proxy = "{$scheme}://{$c['host']}:{$c['port']}";
            error_log("Telegram: auto-detected proxy {$proxy}");
            return $proxy;
        }
    }
    return '';
}

/**
 * رشته پروکسی (مثال: socks5://127.0.0.1:1080) یا خالی
 * ابتدا از دیتابیس می‌خواند، اگر خالی بود خودکار تشخیص می‌دهد
 */
function tgGetProxy(): string {
    $dbProxy = trim((string)tgSetting('telegram_proxy', ''));
    if ($dbProxy !== '') return $dbProxy;

    $detected = tgDetectProxy();
    if ($detected !== '') {
        tgSaveSetting('telegram_proxy', $detected);
        return $detected;
    }
    return '';
}

/**
 * Base URL تلگرام. برای api رسمی مقدار پیش‌فرض کافی است.
 * برای Bot API Server/bridge محلی می‌توان مثلاً http://127.0.0.1:8081/bot وارد کرد.
 */
function tgGetApiBaseUrl(): string {
    $base = trim((string)tgSetting('telegram_api_base_url', TELEGRAM_API_BASE));
    if ($base === '') $base = TELEGRAM_API_BASE;
    return rtrim($base, '/');
}

/**
 * آیا ارسال پیام از طریق BotGate.ru فعال است؟
 */
function isBotGateEnabled(): bool {
    return tgSetting('telegram_botgate_enabled') === '1';
}

/**
 * شناسه بات در BotGate
 */
function tgGetBotGateBotId(): string {
    return trim((string)tgSetting('telegram_botgate_bot_id', ''));
}

/**
 * کلید API BotGate
 */
function tgGetBotGateApiKey(): string {
    return trim((string)tgSetting('telegram_botgate_api_key', ''));
}

/**
 * آدرس پایه BotGate API
 */
function tgGetBotGateBaseUrl(): string {
    $id = tgGetBotGateBotId();
    return $id !== '' ? 'https://bot-gate.ru/api/v1/bots/' . $id : '';
}

/**
 * ساخت URL ارسال پیام (outbound) — از BotGate اگر فعال باشد
 */
function tgApiUrlOutbound(string $method): string {
    if (isBotGateEnabled()) {
        $base = tgGetBotGateBaseUrl();
        if ($base !== '') return $base . '/' . $method;
    }
    return tgGetApiBaseUrl() . tgGetToken() . '/' . $method;
}

/**
 * ساخت URL دریافت پیام (inbound) — همیشه مستقیم از تلگرام
 */
function tgApiUrlInbound(string $method): string {
    return tgGetApiBaseUrl() . tgGetToken() . '/' . $method;
}

/**
 * ساخت URL یک متد API (پیش‌فرض: outbound)
 */
function tgApiUrl(string $method): string {
    return tgApiUrlOutbound($method);
}

function tgCloseCurlHandle($ch): void {
    if (PHP_VERSION_ID < 80500) {
        curl_close($ch);
    }
}

/**
 * فراخوانی یک متد API تلگرام با raw curl.
 *
 * @param string $method   نام متد (sendMessage, getUpdates, answerCallbackQuery, ...)
 * @param array  $params   پارامترها
 * @param string|null &$errorOut برای دریافت جزئیات دقیق خطای cURL یا پاسخ تلگرام
 * @return array|null      پاسخ decode شده JSON یا null در صورت خطا
 */
function tgCall(string $method, array $params = [], ?string &$errorOut = null): ?array {
    $errorOut = null;
    $token = tgGetToken();
    if (!$token) {
        $errorOut = 'توکن ربات تنظیم نشده است';
        error_log('Telegram: bot token not set');
        return null;
    }
    $url = tgApiUrl($method);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    // JSON payload برای پشتیبانی از یونیکد و ساختارهای تو در تو
    $json = json_encode($params, JSON_UNESCAPED_UNICODE);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $connectTimeout = 8;
    $requestTimeout = 35;
    if ($method === 'getUpdates') {
        $pollTimeout = max(0, (int)($params['timeout'] ?? 0));
        $connectTimeout = 4;
        $requestTimeout = max(5, $pollTimeout + 5);
    }
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $connectTimeout);
    curl_setopt($ch, CURLOPT_TIMEOUT, $requestTimeout);
    $httpHeaders = [
        'Content-Type: application/json',
        'Content-Length: ' . strlen($json),
    ];
    if (isBotGateEnabled()) {
        $apiKey = tgGetBotGateApiKey();
        if ($apiKey !== '') {
            $httpHeaders[] = 'Authorization: Bearer ' . $apiKey;
        }
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $httpHeaders);

    $proxy = tgGetProxy();
    if ($proxy !== '') {
        // پشتیبانی از socks5://host:port و http://host:port
        curl_setopt($ch, CURLOPT_PROXY, $proxy);
        if (str_starts_with($proxy, 'socks')) {
            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5_HOSTNAME);
        }
    }

    $response = curl_exec($ch);
    $errno = curl_errno($ch);
    $errmsg = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    tgCloseCurlHandle($ch);

    if ($errno) {
        $errorOut = "خطای ارتباط شبکه (cURL error {$errno}: {$errmsg})";
        error_log('Telegram curl error (' . $method . '): ' . $errmsg);
        return null;
    }
    if (!is_string($response) || $response === '') {
        $errorOut = "پاسخ خالی از سرور دریافت شد (HTTP Status {$httpCode})";
        error_log('Telegram empty response (' . $method . ')');
        return null;
    }
    $data = json_decode($response, true);
    if (!is_array($data)) {
        $errorOut = "پاسخ دریافتی فرمت JSON معتبر ندارد (HTTP {$httpCode})";
        error_log('Telegram invalid JSON (' . $method . '): ' . substr($response, 0, 300));
        return null;
    }
    if (!($data['ok'] ?? false)) {
        $desc = $data['description'] ?? 'خطای نامشخص از تلگرام';
        $errorOut = "خطای تلگرام: {$desc} (کد {$httpCode})";
        error_log('Telegram API error (' . $method . '): ' . substr($response, 0, 500));
    }
    return $data;
}

/**
 * تست اتصال به تلگرام با getMe — برمی‌گرداند: ['ok'=>bool,'username'=>...,'first_name'=>..., 'error'=>...] یا null
 */
function tgTestConnection(?string &$errDetails = null): ?array {
    $data = tgCall('getMe', [], $errDetails);
    if (!$data || !($data['ok'] ?? false)) return $data;
    $r = $data['result'] ?? [];
    return [
        'ok'        => true,
        'id'        => $r['id'] ?? null,
        'username'  => $r['username'] ?? null,
        'first_name'=> $r['first_name'] ?? null,
    ];
}

/**
 * ارسال پیام متنی ساده
 * @return int|null message_id ارسال شده یا null
 */
function tgSendMessage(int|string $chatId, string $text, ?array $keyboard = null, ?string $parseMode = null): ?int {
    $params = [
        'chat_id' => $chatId,
        'text'    => $text,
    ];
    if ($parseMode) $params['parse_mode'] = $parseMode;
    if ($keyboard !== null) $params['reply_markup'] = $keyboard;

    $data = tgCall('sendMessage', $params);
    if ($data && ($data['ok'] ?? false)) {
        return $data['result']['message_id'] ?? null;
    }
    return null;
}

/**
 * پاسخ به callback query (برای حذف loading روی دکمه شیشه‌ای)
 */
function tgAnswerCallback(string $callbackQueryId, ?string $text = null, bool $showAlert = false): void {
    $params = ['callback_query_id' => $callbackQueryId];
    if ($text !== null) $params['text'] = $text;
    if ($showAlert) $params['show_alert'] = true;
    tgCall('answerCallbackQuery', $params);
}

/**
 * ویرایش متن (و کیبورد) یک پیام موجود — برای تجربه روان‌تر در callback‌ها.
 * @return bool موفقیت
 */
function tgEditMessageText(int $chatId, int $messageId, string $text, ?array $keyboard = null, ?string $parseMode = null): bool {
    $params = [
        'chat_id'    => $chatId,
        'message_id' => $messageId,
        'text'       => $text,
    ];
    if ($parseMode) $params['parse_mode'] = $parseMode;
    if ($keyboard !== null) $params['reply_markup'] = $keyboard;
    $data = tgCall('editMessageText', $params);
    return $data && ($data['ok'] ?? false);
}

/**
 * دریافت آپدیت‌ها (long-polling)
 * @param int $offset   آفست (first update_id + 1)
 * @param int $timeout  ثانیه‌های long-polling تلگرام
 * @return array        لیست آپدیت‌ها (ممکن است خالی باشد)
 */
function tgGetUpdates(int $offset, int $timeout = 30, int $limit = 100): array {
    $params = [
        'offset'  => $offset,
        'timeout'  => $timeout,
        'limit' => max(1, min(100, $limit)),
        'allowed_updates' => ['message', 'callback_query'],
    ];
    // getUpdates همیشه مستقیم از تلگرام (VPN لازم دارد)
    $token = tgGetToken();
    if (!$token) return [];
    $url = tgApiUrlInbound('getUpdates');
    $json = json_encode($params, JSON_UNESCAPED_UNICODE);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $pollTimeout = max(0, $timeout);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
    curl_setopt($ch, CURLOPT_TIMEOUT, max(5, $pollTimeout + 5));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Content-Length: ' . strlen($json),
    ]);
    $proxy = tgGetProxy();
    if ($proxy !== '') {
        curl_setopt($ch, CURLOPT_PROXY, $proxy);
        if (str_starts_with($proxy, 'socks')) {
            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5_HOSTNAME);
        }
    }
    $response = curl_exec($ch);
    $errno = curl_errno($ch);
    $errmsg = curl_error($ch);
    tgCloseCurlHandle($ch);
    if ($errno) {
        error_log('Telegram getUpdates curl error: ' . $errmsg);
        return [];
    }
    if (!is_string($response) || $response === '') return [];
    $data = json_decode($response, true);
    if (!is_array($data) || !($data['ok'] ?? false)) return [];
    return $data['result'] ?? [];
}

// ---------------------------------------------------------------
// مدیریت آفست (در دیتابیس) — برای long-polling مقاوم در برابر ری‌استارت
// ---------------------------------------------------------------

function tgGetLastOffset(): int {
    if (!isset($GLOBALS['pdo'])) return 0;
    try {
        $stmt = $GLOBALS['pdo']->query('SELECT last_offset FROM telegram_update_offset WHERE id = 1');
        $v = $stmt ? $stmt->fetchColumn() : false;
        return $v === false ? 0 : (int)$v;
    } catch (Throwable $e) {
        error_log('tgGetLastOffset error: ' . $e->getMessage());
        return 0;
    }
}

function tgSetLastOffset(int $offset): void {
    if (!isset($GLOBALS['pdo'])) return;
    try {
        $stmt = $GLOBALS['pdo']->prepare(
            'INSERT INTO telegram_update_offset (id, last_offset) VALUES (1, ?)
             ON DUPLICATE KEY UPDATE last_offset = VALUES(last_offset)'
        );
        $stmt->execute([$offset]);
    } catch (Throwable $e) {
        error_log('tgSetLastOffset error: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------
// سازنده‌های کیبورد (تلگرام Inline Keyboard Markup)
// ---------------------------------------------------------------

/**
 * ساخت inline keyboard از یک آرایه دوبعدی.
 * هر دکمه: ['text' => 'عنوان', 'callback_data' => 'payload']
 * همچنین پشتیبانی از request_contact: ['text'=>'ارسال شماره','request_contact'=>true]
 */
function tgInlineKeyboard(array $rows): array {
    return ['inline_keyboard' => $rows];
}

/**
 * کیبورد Reply معمولی (برای request_contact). one_time برای مخفی شدن بعد از انتخاب.
 */
function tgReplyKeyboard(array $rows, bool $oneTime = true, bool $resize = true): array {
    $kb = ['keyboard' => $rows];
    if ($oneTime) $kb['one_time_keyboard'] = true;
    if ($resize) $kb['resize_keyboard'] = true;
    return $kb;
}

/**
 * حذف کیبورد reply از چت کاربر
 */
function tgRemoveKeyboard(): array {
    return ['remove_keyboard' => true];
}

// ---------------------------------------------------------------
// Outbox — صف پیام‌های ارسالی (مقاوم در برابر قطعی موقت تلگرام)
// ---------------------------------------------------------------

/**
 * افزودن یک پیام به صف ارسال (اگر همین حالا نتوانست ارسال کند، بعداً ارسال می‌شود)
 * اگر ارسال موفق بود، sent_at را پر می‌کند و true برمی‌گرداند.
 */
function tgEnqueue(int $chatId, string $text, ?array $keyboard = null, ?string $parseMode = null): bool {
    // ابتدا تلاش مستقیم
    $mid = tgSendMessage($chatId, $text, $keyboard, $parseMode);
    if ($mid !== null) {
        tgLogMessage($chatId, 'out', $text);
        return true;
    }
    // در صف
    tgQueueOutbox($chatId, $text, $keyboard, $parseMode);
    return false;
}

/**
 * افزودن یک پیام به صف outbox بدون تلاش ارسال مستقیم (deferred).
 * مناسب برای اطلاع‌رسانی‌های خودکار (مثل تغییر وضعیت خودرو) که نباید
 * رابط کاربری اپراتور را به تأخیر بیندازند. poller در چرخه بعدی آن را ارسال می‌کند.
 */
function tgQueueOutbox(int $chatId, string $text, ?array $keyboard = null, ?string $parseMode = null): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $stmt = $GLOBALS['pdo']->prepare(
            'INSERT INTO telegram_outbox (chat_id, text, keyboard, parse_mode) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $chatId,
            $text,
            $keyboard ? json_encode($keyboard, JSON_UNESCAPED_UNICODE) : null,
            $parseMode,
        ]);
        return true;
    } catch (Throwable $e) {
        error_log('tgQueueOutbox error: ' . $e->getMessage());
        return false;
    }
}

/**
 * ارسال پیام‌های معلق در outbox (حداکثر $limit مورد). در poller فراخوانی می‌شود.
 * @return int تعداد پیام‌های با موفقیت ارسال شده
 */
function tgFlushOutbox(int $limit = 20): int {
    if (!isset($GLOBALS['pdo'])) return 0;
    $maxAttempts = 5;
    try {
        $stmt = $GLOBALS['pdo']->prepare(
            'SELECT * FROM telegram_outbox WHERE sent_at IS NULL AND attempts < ? ORDER BY id ASC LIMIT ?'
        );
        $stmt->bindValue(1, $maxAttempts, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('tgFlushOutbox fetch error: ' . $e->getMessage());
        return 0;
    }
    $sent = 0;
    foreach ($rows as $row) {
        $kb = $row['keyboard'] ? json_decode($row['keyboard'], true) : null;
        $mid = tgSendMessage((int)$row['chat_id'], (string)$row['text'], $kb, $row['parse_mode']);
        try {
            if ($mid !== null) {
                $upd = $GLOBALS['pdo']->prepare('UPDATE telegram_outbox SET sent_at = NOW(), attempts = attempts + 1 WHERE id = ?');
                $upd->execute([$row['id']]);
                $sent++;
                tgLogMessage((int)$row['chat_id'], 'out', (string)$row['text']);
            } else {
                $upd = $GLOBALS['pdo']->prepare("UPDATE telegram_outbox SET attempts = attempts + 1, error = CASE WHEN attempts + 1 >= 5 THEN 'max-attempts-reached' ELSE 'retry-failed' END WHERE id = ?");
                $upd->execute([$row['id']]);
            }
        } catch (Throwable $e) {
            error_log('tgFlushOutbox update error: ' . $e->getMessage());
        }
    }
    return $sent;
}

// ---------------------------------------------------------------
// لاگ پیام‌ها (اختیاری)
// ---------------------------------------------------------------

function tgLogMessage(int $chatId, string $direction, ?string $text, ?array $payload = null): void {
    if (!isset($GLOBALS['pdo'])) return;
    try {
        $stmt = $GLOBALS['pdo']->prepare(
            'INSERT INTO telegram_messages (chat_id, direction, text, payload) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $chatId,
            $direction,
            mb_substr((string)$text, 0, 5000),
            $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null,
        ]);
    } catch (Throwable $e) {
        // لاگ خود نباید اجرای برنامه را بشکند
        error_log('tgLogMessage error: ' . $e->getMessage());
    }
}

// ================================================================
// فاز ۵ — قالب‌های پیام قابل ویرایش
// ================================================================

/**
 * قالب‌های پیش‌فرض (fallback) — اگر رکوردی در DB نبود.
 */
function tgDefaultTemplates(): array {
    return [
        'welcome' => '👋 به ربات {{shop_name}} خوش آمدید!\n\nبرای ادامه، لطفاً شماره موبایل خود را ارسال کنید تا خودروهای ثبت‌شده شما را پیدا کنیم.\n\nدکمه «📱 ارسال شماره موبایل» را لمس کنید 👇',
        'status_waiting' => '🟡 خودروی شما در صف ثبت شد\n\n🚗 خودرو: {{plate}}{{model_line}}\n{{services_line}}{{queue_line}}{{eta_line}}💰 مبلغ: {{amount}}\n\n{{shop_name}}',
        'status_in_progress' => '🔵 شستشوی خودروی شما شروع شد\n\n🚗 خودرو: {{plate}}{{model_line}}\n{{services_line}}\nکمی بعد برای تحویل مراجعه کنید. ⏳\n\n{{shop_name}}',
        'status_ready' => '✅ خودروی شما آماده تحویل است\n\n🚗 خودرو: {{plate}}{{model_line}}\n{{services_line}}💰 مبلغ: {{amount}}\n\nلطفاً برای پرداخت و تحویل مراجعه کنید. 🚗\n\n{{shop_name}}',
        'status_delivered' => '✅ خودروی شما تحویل داده شد\n\n🚗 خودرو: {{plate}}{{model_line}}\n{{services_line}}\n از انتخاب ما سپاسگزاریم. 🙏\n منتظر دیدار دوباره شما هستیم.',
        'status_canceled' => '❌ بازدید خودروی شما لغو شد\n\n🚗 خودرو: {{plate}}{{model_line}}\n{{services_line}}\nدر صورت نیاز مجدداً مراجعه کنید. 🙏',
        'closed' => '🔧 ربات {{shop_name}} در حال حاضر غیرفعال است.\n\nساعات کاری: از {{work_start}} تا {{work_end}}\n\nلطفاً در ساعات کاری مراجعه کنید. 🙏',
        'booking_confirmed' => '✅ نوبت شما با موفقیت ثبت شد!\n\n🛠 سرویس: {{services}}\n📅 تاریخ: {{date}}\n⏰ ساعت: {{time}}\n\n⏳ وضعیت: در انتظار تأیید اپراتور\n\nبه‌زودی وضعیت نوبت شما توسط کارواش تأیید خواهد شد.',
        'discount_assigned' => '🎁 کد تخفیف ویژه شما\n\nکد: {{code}}\nمقدار: {{value}}\n{{validity_line}}\nبرای استفاده، هنگام پرداخت این کد را اعلام کنید.\n\n{{shop_name}}',
        'discount_applied' => '✅ کد تخفیف شما اعمال شد\n\nکد: {{code}}\nخودرو: {{plate}}{{model_line}}\nمبلغ تخفیف: {{amount}}\nمبلغ قابل پرداخت جدید: {{total}}\n\n{{shop_name}}',
        'broadcast_message' => '{{message}}\n\n{{shop_name}}',
    ];
}

/**
 * خواندن بدنه یک قالب از دیتابیس (با fallback به پیش‌فرض).
 * توجه: رشته در دیتابیس به‌صورت literal ذخیره شده، پس \n باید به newline واقعی تبدیل شود.
 */
function tgGetTemplate(string $key): string {
    static $cache = [];
    if (array_key_exists($key, $cache)) return $cache[$key];

    $body = null;
    if (isset($GLOBALS['pdo'])) {
        try {
            $stmt = $GLOBALS['pdo']->prepare('SELECT body FROM telegram_templates WHERE template_key = ?');
            $stmt->execute([$key]);
            $body = $stmt->fetchColumn();
        } catch (Throwable $e) {
            // ignore
        }
    }
    if ($body === false || $body === null || $body === '') {
        $defaults = tgDefaultTemplates();
        $body = $defaults[$key] ?? '';
    }
    // تبدیل \n در رشته به newline واقعی (چون در SQL به‌صورت literal ذخیره شده)
    $body = str_replace(['\n', '\t'], ["\n", "\t"], $body);
    $cache[$key] = $body;
    return $body;
}

/**
 * ذخیره/به‌روزرسانی یک قالب در دیتابیس.
 */
function tgSaveTemplate(string $key, string $title, string $body): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        // تبدیل newline واقعی به \n برای ذخیره (حفظ یکپارچگی در SQL)
        $bodyStore = str_replace(["\r\n", "\n", "\r"], '\n', $body);
        $stmt = $GLOBALS['pdo']->prepare(
            'INSERT INTO telegram_templates (template_key, title, body) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE title = VALUES(title), body = VALUES(body)'
        );
        $ok = $stmt->execute([$key, $title, $bodyStore]);
        // پاک کردن cache
        $GLOBALS['tgTemplateCacheCleared'] = true;
        return $ok;
    } catch (Throwable $e) {
        error_log('tgSaveTemplate error: ' . $e->getMessage());
        return false;
    }
}

/**
 * بازگردانی یک قالب به مقدار پیش‌فرض.
 */
function tgResetTemplate(string $key): bool {
    $defaults = tgDefaultTemplates();
    if (!isset($defaults[$key])) return false;
    $titles = [
        'welcome' => 'خوش‌آمدگویی', 'status_waiting' => 'ثبت در صف',
        'status_in_progress' => 'شروع شستشو', 'status_ready' => 'آماده تحویل',
        'status_delivered' => 'تحویل داده شد', 'status_canceled' => 'لغو بازدید',
        'closed' => 'تعطیلی', 'booking_confirmed' => 'تأیید نوبت',
        'discount_assigned' => 'ارسال کد تخفیف', 'discount_applied' => 'اعمال کد تخفیف',
        'broadcast_message' => 'پیام اطلاع‌رسانی',
    ];
    return tgSaveTemplate($key, $titles[$key] ?? $key, $defaults[$key]);
}

/**
 * رندر یک قالب با جایگزینی متغیرها.
 * متغیرها به شکل {{name}} در قالب هستند.
 * @param string $key  کلید قالب
 * @param array  $vars متغیرهای جایگزین ['name'=>'value', ...]
 * @return string متن نهایی
 */
function tgRenderTemplate(string $key, array $vars = []): string {
    $body = tgGetTemplate($key);
    if ($body === '') return '';
    foreach ($vars as $name => $value) {
        // مقدار خالی را به رشته خالی تبدیل کن (نه null)
        $body = str_replace('{{' . $name . '}}', (string)($value ?? ''), $body);
    }
    // پاک‌سازی متغیرهای جایگزین‌نشده (مثلاً {{services_line}} وقتی سرویس خالی است)
    $body = preg_replace('/\{\{[a-z_]+\}\}/i', '', $body);
    // حذف خطوط خالی اضافی (بیش از دو newline پشت سر هم)
    $body = preg_replace("/\n{3,}/", "\n\n", $body);
    return $body;
}
